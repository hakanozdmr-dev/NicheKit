<?php
/**
 * Create a business + its first user.
 * Security: CSRF token, server-side validation, only a real duplicate-key error is reported
 * as "email in use" (the old code blamed every database error on that).
 */
require_once __DIR__ . '/includes/auth.php';

if (nk_is_logged_in()) {
    redirect('dashboard');
}

$error = null;
$business_name = $name = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $business_name = nk_str($_POST['business_name'] ?? '');
    $name          = nk_str($_POST['name'] ?? '');
    $email         = nk_str($_POST['email'] ?? '');
    $password      = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';

    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($business_name === '' || $name === '' || $email === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } elseif (mb_strlen($business_name) > 255 || mb_strlen($name) > 255) {
        $error = 'Business name and full name must be 255 characters or fewer.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) { // bcrypt only uses the first 72 bytes
        $error = 'Password must be between 8 and 72 characters.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO businesses (name) VALUES (?)');
            $stmt->execute(array($business_name));
            $business_id = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO users (business_id, name, email, password) VALUES (?, ?, ?, ?)');
            $stmt->execute(array($business_id, $name, $email, password_hash($password, PASSWORD_DEFAULT)));
            $pdo->commit();

            redirect('login?success=1');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (db_is_duplicate($e)) {
                $error = 'This email is already in use.';
            } else {
                error_log('[NicheKit] register failed: ' . $e->getMessage());
                $error = 'We could not create your account. Please try again.';
            }
        }
    }
}

$page_title = 'Create your Business';
require_once __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto bg-white p-8 rounded-2xl shadow-sm border border-slate-200 mt-10">
    <h2 class="text-2xl font-bold mb-6 text-center text-slate-800">Create your Business</h2>
    <?php if ($error !== null): ?><div class="bg-red-50 text-red-700 border border-red-200 p-3 rounded-lg mb-4 text-sm font-medium"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="register" class="space-y-4">
        <?= csrf_field() ?>
        <div>
            <label for="business_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Business Name</label>
            <input type="text" id="business_name" name="business_name" required maxlength="255" value="<?= e($business_name) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <div>
            <label for="name" class="block text-sm font-semibold text-slate-700 mb-1.5">Full Name</label>
            <input type="text" id="name" name="name" required maxlength="255" autocomplete="name" value="<?= e($name) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <div>
            <label for="email" class="block text-sm font-semibold text-slate-700 mb-1.5">Email Address</label>
            <input type="email" id="email" name="email" required maxlength="255" autocomplete="username" value="<?= e($email) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <div>
            <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password <span class="font-normal text-slate-400">(8-72 characters)</span></label>
            <input type="password" id="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
        </div>
        <button type="submit" class="w-full bg-primary text-white p-3 rounded-lg font-bold hover:bg-primaryHover transition-colors mt-2 shadow-md shadow-indigo-200">Sign Up</button>
    </form>
    <div class="mt-6 text-center text-sm text-slate-500">
        Already have an account? <a href="login" class="text-primary font-bold hover:underline">Sign In</a>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
