<?php
/**
 * Sign in.
 * Security: CSRF token, per-email/IP throttle, constant-ish timing for unknown emails,
 * session ID rotation on success (done inside nk_login_user()).
 */
require_once __DIR__ . '/includes/auth.php';

if (nk_is_logged_in()) {
    redirect('dashboard');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = nk_str($_POST['email'] ?? '');
    $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';

    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($email === '' || $password === '' || strlen($email) > 255 || strlen($password) > 1024) {
        $error = 'Invalid email or password.';
    } elseif (nk_login_blocked($email)) {
        http_response_code(429);
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } else {
        $stmt = db()->prepare('SELECT id, business_id, name, password FROM users WHERE email = ? LIMIT 1');
        $stmt->execute(array($email));
        $user = $stmt->fetch();

        if ($user) {
            $ok = password_verify($password, $user['password']);
        } else {
            password_hash($password, PASSWORD_DEFAULT); // burn comparable time: no user enumeration by timing
            $ok = false;
        }

        if ($ok) {
            nk_login_clear($email);
            nk_login_user($user);
            redirect('dashboard');
        }

        nk_login_record_failure($email);
        $error = 'Invalid email or password.';
    }
}

$page_title = 'Sign In';
require_once __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto bg-white p-8 rounded-2xl shadow-sm border border-slate-200 mt-10">
    <h2 class="text-2xl font-bold mb-6 text-center text-slate-800">Sign In</h2>
    <?php if (isset($_GET['success'])): ?><div class="bg-emerald-50 text-emerald-700 border border-emerald-200 p-3 rounded-lg mb-4 text-sm font-medium">Registration successful. Please sign in.</div><?php endif; ?>
    <?php if ($error !== null): ?><div class="bg-red-50 text-red-700 border border-red-200 p-3 rounded-lg mb-4 text-sm font-medium"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="login" class="space-y-4">
        <?= csrf_field() ?>
        <div>
            <label for="email" class="block text-sm font-semibold text-slate-700 mb-1.5">Email Address</label>
            <input type="email" id="email" name="email" required maxlength="255" autocomplete="username" value="<?= e($email ?? '') ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <div>
            <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <button type="submit" class="w-full bg-primary text-white p-3 rounded-lg font-bold hover:bg-primaryHover transition-colors mt-2 shadow-md shadow-indigo-200">Sign In</button>
    </form>
    <div class="mt-6 text-center text-sm text-slate-500">
        Don't have an account? <a href="register" class="text-primary font-bold hover:underline">Create for free</a>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
