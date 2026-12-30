<?php
/**
 * NicheKit - Bootstrap: session lifecycle, authentication, CSRF, request helpers.
 *
 * Every page includes this file (directly or through header.php).
 *
 * SESSION LOCK RULE (this is the freeze fix)
 * ------------------------------------------
 * PHP's default file session handler takes an exclusive lock from session_start()
 * until the script ends or session_write_close() is called. Every other request
 * with the same cookie waits for that lock.
 *
 * nk_session_boot() therefore does everything that needs to WRITE to the session
 * (cookie params, timeout check, CSRF token creation) and then calls
 * session_write_close() before any template, query or API work happens.
 * $_SESSION stays readable afterwards. The only code allowed to re-open the
 * session is nk_login_user() and nk_logout(), which run before any output and
 * hold the lock for microseconds.
 *
 * Optional page-level switches, define BEFORE including this file:
 *   NK_NO_SESSION_CREATE  do not create a session for visitors without a cookie
 *   NK_JSON_ENDPOINT      errors are returned as JSON instead of HTML
 */

if (defined('NK_AUTH_LOADED')) {
    return;
}
define('NK_AUTH_LOADED', true);

// db.php is safe to load first: it defines db() but does NOT connect or touch sessions.
require_once __DIR__ . '/db.php';

define('NK_SESSION_NAME', 'NKSESSID');
define('NK_SESSION_MAX_AGE', defined('SESSION_MAX_AGE') ? (int) SESSION_MAX_AGE : 43200); // 12 h absolute

/* ===========================================================================
 * Output helpers
 * ========================================================================= */

/** Escape for HTML text and attribute context. Use for EVERY dynamic value. */
function e($value): string
{
    return htmlspecialchars((string) ($value === null ? '' : $value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL for a static asset with a cache-busting version (file mtime). */
function nk_asset(string $relative): string
{
    $file = dirname(__DIR__) . '/' . $relative;
    $v = @filemtime($file);
    return $relative . ($v ? '?v=' . $v : '');
}

function nk_wants_json(): bool
{
    return defined('NK_JSON_ENDPOINT')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
}

/** Redirect and stop. Discards any buffered output so no body is sent with the 3xx. */
function redirect(string $to, int $status = 302): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . $to, true, $status);
    exit;
}

/** Send a JSON response and stop. */
function json_out(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/* ===========================================================================
 * Global error handling: never a white screen, never a stack trace in production
 * ========================================================================= */

function nk_handle_exception($e): void
{
    error_log('[NicheKit] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

    $unavailable = ($e instanceof NkServiceUnavailable);
    $status = $unavailable ? 503 : 500;

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code($status);
        header('Cache-Control: no-store');
        if ($unavailable) {
            header('Retry-After: 2');
        }
    }

    $message = $unavailable
        ? 'The service is busy. Please try again in a moment.'
        : 'Something went wrong on our side. Please try again.';

    if (nk_wants_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array('error' => $unavailable ? 'unavailable' : 'server_error', 'message' => $message));
        return;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>NicheKit</title></head>'
        . '<body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:flex;'
        . 'align-items:center;justify-content:center;min-height:100vh;margin:0">'
        . '<div style="max-width:420px;padding:32px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;text-align:center">'
        . '<h1 style="font-size:20px;margin:0 0 8px">' . ($unavailable ? 'Please try again' : 'Something went wrong') . '</h1>'
        . '<p style="color:#64748b;margin:0 0 20px">' . e($message) . '</p>'
        . '<a href="javascript:location.reload()" style="display:inline-block;background:#4f46e5;color:#fff;'
        . 'padding:10px 20px;border-radius:10px;text-decoration:none;font-weight:600">Reload</a>';
    if (nk_debug()) {
        echo '<pre style="text-align:left;font-size:11px;overflow:auto;margin-top:20px;color:#b91c1c">'
            . e(get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()) . '</pre>';
    }
    echo '</div></body></html>';
}

set_exception_handler('nk_handle_exception');

/* ===========================================================================
 * Security headers
 * ========================================================================= */

function nk_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    // Behind a TLS-terminating proxy / CDN
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function nk_send_security_headers(): void
{
    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    if (nk_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/* ===========================================================================
 * Session lifecycle
 * ========================================================================= */

function nk_session_configure(): void
{
    ini_set('session.use_strict_mode', '1');      // reject attacker-chosen session IDs
    ini_set('session.use_cookies', '1');
    ini_set('session.use_only_cookies', '1');     // never accept IDs from the URL
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    ini_set('session.gc_maxlifetime', (string) NK_SESSION_MAX_AGE);

    // Own, private save path when the host lets us (avoids the shared /tmp and its GC).
    if (defined('SESSION_SAVE_PATH') && @is_dir(SESSION_SAVE_PATH) && @is_writable(SESSION_SAVE_PATH)) {
        session_save_path(SESSION_SAVE_PATH);
    }

    // We send our own Cache-Control, so stop PHP from adding a second set on every session_start().
    session_cache_limiter('');

    session_name(NK_SESSION_NAME);
    session_set_cookie_params(array(
        'lifetime' => 0,                 // browser-session cookie
        'path'     => '/',
        'domain'   => '',
        'secure'   => nk_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

/**
 * Open the session, do every write we will need, then RELEASE THE LOCK.
 * Called once, automatically, at the bottom of this file.
 */
function nk_session_boot(bool $create = true): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (PHP_SAPI === 'cli') {
        $_SESSION = array();
        return;
    }

    // Someone else already started it (should not happen): just release it.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
        return;
    }

    // Anonymous visitor without a cookie on a page that does not need a session
    // (landing page, JSON API): do not create a session file at all.
    if (!$create && !isset($_COOKIE[NK_SESSION_NAME])) {
        $_SESSION = array();
        return;
    }

    nk_session_configure();

    if (!session_start()) {                       // <-- lock acquired here
        error_log('[NicheKit] session_start() failed');
        $_SESSION = array();
        return;
    }

    // Absolute lifetime. Checked while the session is open so we can rotate it.
    if (isset($_SESSION['login_at']) && (time() - (int) $_SESSION['login_at']) > NK_SESSION_MAX_AGE) {
        $_SESSION = array();
        session_regenerate_id(true);
    }

    // The CSRF token is created HERE (before any output, lock already held),
    // so templates never need to re-open the session.
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    session_write_close();                        // <-- lock released here; $_SESSION stays readable
}

/** Re-open the session for a write. Only valid before any output is sent. */
function nk_session_reopen(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (headers_sent($file, $line)) {
        throw new RuntimeException("Cannot open session: output already started at {$file}:{$line}");
    }
    nk_session_configure();
    if (!session_start()) {
        throw new RuntimeException('Cannot open session for writing.');
    }
}

/** Log a user in: new session ID (fixation defence), fresh CSRF token, minimal data. */
function nk_login_user(array $user): void
{
    nk_session_reopen();
    session_regenerate_id(true);
    $_SESSION = array(
        'user_id'     => (int) $user['id'],
        'business_id' => (int) $user['business_id'],
        'user_name'   => (string) $user['name'],
        'login_at'    => time(),
        'csrf_token'  => bin2hex(random_bytes(32)),
    );
    session_write_close();
}

/** Log out: rotate, wipe, destroy, expire the cookie. */
function nk_logout(): void
{
    nk_session_reopen();
    session_regenerate_id(true);
    $_SESSION = array();
    $p = session_get_cookie_params();
    session_destroy();
    setcookie(NK_SESSION_NAME, '', array(
        'expires'  => time() - 42000,
        'path'     => $p['path'],
        'domain'   => $p['domain'],
        'secure'   => $p['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

function nk_is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['business_id']);
}

function require_login(bool $json = false): void
{
    if (nk_is_logged_in()) {
        return;
    }
    if ($json) {
        json_out(array('error' => 'unauthorized'), 401);
    }
    redirect('login');
}

/** Tenant id of the logged-in user. EVERY tenant query must filter on this. */
function get_business_id(): int
{
    return (int) ($_SESSION['business_id'] ?? 0);
}

/* ===========================================================================
 * CSRF
 * ========================================================================= */

function csrf_token(): string
{
    return (string) ($_SESSION['csrf_token'] ?? '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Validate the token from POST body or the X-CSRF-Token header. */
function csrf_verify(): bool
{
    $given = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = csrf_token();
    return is_string($given) && $expected !== '' && hash_equals($expected, $given);
}

/** Hard-stop variant for endpoints with no form to re-render. */
function csrf_require(): void
{
    if (!csrf_verify()) {
        if (nk_wants_json()) {
            json_out(array('error' => 'csrf'), 403);
        }
        http_response_code(403);
        exit('Invalid or expired request. Please go back, reload the page and try again.');
    }
}

/* ===========================================================================
 * Login throttling (fails OPEN if the table is missing, so it can never lock everyone out)
 * ========================================================================= */

function nk_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function nk_login_key(string $email): string
{
    return hash('sha256', strtolower(trim($email)));
}

function nk_login_blocked(string $email): bool
{
    try {
        $stmt = db()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)) AS by_ip,
                (SELECT COUNT(*) FROM login_attempts WHERE email_hash = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)) AS by_email'
        );
        $stmt->execute(array(nk_client_ip(), nk_login_key($email)));
        $row = $stmt->fetch();
        return $row && ((int) $row['by_ip'] >= 30 || (int) $row['by_email'] >= 8);
    } catch (PDOException $e) {
        return false;
    }
}

function nk_login_record_failure(string $email): void
{
    try {
        db()->prepare('INSERT INTO login_attempts (ip, email_hash) VALUES (?, ?)')
            ->execute(array(nk_client_ip(), nk_login_key($email)));
        if (mt_rand(1, 50) === 1) { // opportunistic cleanup
            db()->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
        }
    } catch (PDOException $e) {
        // fail open
    }
}

function nk_login_clear(string $email): void
{
    try {
        db()->prepare('DELETE FROM login_attempts WHERE email_hash = ?')->execute(array(nk_login_key($email)));
    } catch (PDOException $e) {
        // fail open
    }
}

/* ===========================================================================
 * Input validation helpers
 * ========================================================================= */

/** Trimmed string or '' when the value is missing / not a string (e.g. name[]=x). */
function nk_str($value): string
{
    return is_string($value) ? trim($value) : '';
}

/** Money as "12.50" (max 99,999,999.99, >= 0) or null when invalid. */
function nk_parse_money($value): ?string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }
    $v = trim((string) $value);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v)) {
        return null;
    }
    return number_format((float) $v, 2, '.', '');
}

/** Integer within [min, max] or null. */
function nk_parse_int($value, int $min = 0, int $max = 2000000000): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $r = filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => $min, 'max_range' => $max)));
    return $r === false ? null : (int) $r;
}

function nk_page_param(): int
{
    $p = nk_parse_int($_GET['page'] ?? '1', 1, 100000);
    return $p === null ? 1 : $p;
}

/** Previous / Next pager markup. $base is a constant route such as "products". */
function nk_pager(int $page, int $pages, string $base): string
{
    if ($pages <= 1) {
        return '';
    }
    $btn = function (int $p, string $label, bool $enabled) use ($base) {
        if (!$enabled) {
            return '<span class="px-3 py-1.5 rounded-lg text-sm font-medium text-slate-300 bg-slate-50 border border-slate-200 cursor-not-allowed">' . $label . '</span>';
        }
        return '<a href="' . e($base) . '?page=' . $p . '" class="px-3 py-1.5 rounded-lg text-sm font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-50">' . $label . '</a>';
    };
    return '<nav class="flex items-center justify-between px-5 py-3 border-t border-slate-100 bg-slate-50/50" aria-label="Pagination">'
        . '<span class="text-xs text-slate-500 font-medium">Page ' . $page . ' of ' . $pages . '</span>'
        . '<div class="flex gap-2">' . $btn($page - 1, '&larr; Prev', $page > 1) . $btn($page + 1, 'Next &rarr;', $page < $pages) . '</div>'
        . '</nav>';
}

/* ===========================================================================
 * Boot: runs on include. Order matters: headers, then session (open, write, CLOSE).
 * No database connection exists yet; db() connects lazily on first query.
 * ========================================================================= */
nk_send_security_headers();
nk_session_boot(!defined('NK_NO_SESSION_CREATE'));
