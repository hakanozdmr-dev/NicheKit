<?php
/**
 * NicheKit - Database layer
 *
 * WHAT CHANGED (freeze fix):
 *  - NO session_start() here any more. The old file re-opened the session after
 *    auth.php had closed it, re-acquiring the session lock for the whole request.
 *  - The PDO connection is LAZY: db() connects on first use. Requests that are
 *    waiting on anything else (or that redirect to /login) never hold a MySQL
 *    connection, which is what exhausted max_user_connections on shared hosting.
 *  - Persistent connections explicitly OFF (they pin one server slot per PHP
 *    worker and leak state on shared hosting).
 *  - Connect timeout, short InnoDB lock-wait timeout, and a tiny retry for the
 *    transient "too many connections" errors instead of an immediate white screen.
 *  - Credentials come from config (outside the web root if possible), never
 *    hard-coded; display_errors is OFF unless APP_DEBUG === true.
 */

if (defined('NK_DB_LOADED')) {
    return;
}
define('NK_DB_LOADED', true);

/* ---------------------------------------------------------------------------
 * 1. Configuration
 *    Preferred : /home/<user>/nichekit.config.php   (outside public_html)
 *    Fallback  : public_html/config.php              (blocked by .htaccess)
 * ------------------------------------------------------------------------ */
$nk_cfg_outside = dirname(__DIR__, 2) . '/nichekit.config.php';
$nk_cfg_inside  = dirname(__DIR__) . '/config.php';
if (@is_file($nk_cfg_outside)) {
    require_once $nk_cfg_outside;
} elseif (@is_file($nk_cfg_inside)) {
    require_once $nk_cfg_inside;
}
unset($nk_cfg_outside, $nk_cfg_inside);

/* ---------------------------------------------------------------------------
 * 2. Error policy: log everything, show nothing in production
 * ------------------------------------------------------------------------ */
function nk_debug(): bool
{
    return defined('APP_DEBUG') && APP_DEBUG === true;
}

ini_set('display_errors', nk_debug() ? '1' : '0');
ini_set('display_startup_errors', nk_debug() ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/** Thrown when the database cannot be reached right now (rendered as HTTP 503). */
class NkServiceUnavailable extends RuntimeException
{
}

/* ---------------------------------------------------------------------------
 * 3. Lazy PDO
 * ------------------------------------------------------------------------ */
final class NkDb
{
    private static $pdo = null;

    public static function get(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        foreach (array('DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS') as $const) {
            if (!defined($const)) {
                throw new RuntimeException("Database configuration constant {$const} is missing.");
            }
        }

        $dsn = 'mysql:host=' . DB_HOST
            . (defined('DB_PORT') ? ';port=' . (int) DB_PORT : '')
            . ';dbname=' . DB_NAME
            . ';charset=utf8mb4';

        $options = array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real server-side prepared statements
            PDO::ATTR_PERSISTENT         => false,   // never pin connections on shared hosting
            PDO::ATTR_TIMEOUT            => 5,       // connect timeout (seconds)
        );

        // Transient resource errors: 1040 too many connections, 1203/1226 per-user
        // limit, 2002/2003 cannot connect, 2006/2013 server gone away / lost.
        $transient = array(1040, 1203, 1226, 2002, 2003, 2006, 2013);
        $backoff   = array(0, 120000, 300000);       // microseconds: 0 / 120ms / 300ms

        $last = null;
        foreach ($backoff as $delay) {
            if ($delay > 0) {
                usleep($delay);
            }
            try {
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                $last = null;
                break;
            } catch (PDOException $e) {
                $last = $e;
                if (!in_array((int) $e->getCode(), $transient, true)) {
                    break; // wrong password / unknown DB: retrying will not help
                }
            }
        }

        if (!(self::$pdo instanceof PDO)) {
            // Log the cause (message never contains the password) and surface a clean 503.
            error_log('[NicheKit] DB connect failed: ' . ($last ? $last->getMessage() : 'unknown'));
            throw new NkServiceUnavailable('The database is temporarily unavailable.');
        }

        try {
            // Fail fast instead of piling up behind a row lock; free idle slots sooner.
            self::$pdo->exec('SET SESSION innodb_lock_wait_timeout = 5, wait_timeout = 60');
        } catch (PDOException $e) {
            // Non-fatal: some hosts restrict SET SESSION.
        }

        return self::$pdo;
    }
}

/** The shared PDO handle. Connects on first call only. */
function db(): PDO
{
    return NkDb::get();
}

/** Escape LIKE wildcards in user input. Use with: ... LIKE ? ESCAPE '!' */
function db_like(string $s): string
{
    return strtr($s, array('!' => '!!', '%' => '!%', '_' => '!_'));
}

/** True when a PDOException is a duplicate-key violation (MySQL 1062). */
function db_is_duplicate(PDOException $e): bool
{
    return isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062;
}
