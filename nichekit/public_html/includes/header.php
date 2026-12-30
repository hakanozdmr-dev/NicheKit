<?php
/**
 * NicheKit - Page header / navigation.
 *
 * Page contract: do your auth check, POST handling and queries FIRST, then set
 *   $page_title = 'Products';
 *   $page_scripts = ['assets/js/pos.js'];   // optional, loaded after app.js
 * and only then include this file, so redirects never hit "headers already sent".
 *
 * WHAT CHANGED:
 *  - No session handling here any more: auth.php already opened, wrote and RELEASED it.
 *  - ob_start() safety net so a late header()/redirect() can never produce a white screen.
 *  - Logout is a CSRF-protected POST form (a plain GET link can be triggered by any third-party page).
 *  - All dynamic output goes through e() with ENT_QUOTES | UTF-8.
 *  - Nav highlights the current page; preconnect hints; pinned icon library version;
 *    a top progress bar gives instant click feedback (the main reason users double-click).
 */
require_once __DIR__ . '/auth.php';

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}
ob_start();

$nk_logged_in = nk_is_logged_in();
$nk_title     = isset($page_title) ? $page_title . ' | NicheKit' : 'NicheKit - Business Management';
$nk_current   = basename((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '.php');
$nk_nav = array(
    'dashboard' => array('Overview',  'ph-squares-four'),
    'sales'     => array('POS',       'ph-shopping-cart'),
    'products'  => array('Products',  'ph-package'),
    'clients'   => array('Customers', 'ph-users'),
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
<?php if ($nk_logged_in): ?>
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?php endif; ?>
    <title><?= e($nk_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.tailwindcss.com">
    <link rel="preconnect" href="https://unpkg.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web@2.1.1" defer></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['DM Sans', 'sans-serif'] },
                    colors: { primary: '#4f46e5', primaryHover: '#4338ca', dark: '#0f172a' }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="<?= e(nk_asset('assets/css/style.css')) ?>">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
</head>
<body class="bg-slate-50 text-slate-800 antialiased">
<div id="nk-progress" class="nk-progress" aria-hidden="true"></div>
<?php if ($nk_logged_in): ?>
<nav class="bg-white border-b border-slate-200 sticky top-0 z-50 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex items-center gap-8">
                <a href="dashboard" class="text-2xl font-bold text-primary tracking-tight flex items-center gap-2">
                    <i class="ph-fill ph-storefront"></i> NicheKit
                </a>
                <div class="hidden sm:flex sm:space-x-2">
                    <?php foreach ($nk_nav as $route => $item):
                        $active = ($nk_current === $route); ?>
                    <a href="<?= e($route) ?>"<?= $active ? ' aria-current="page"' : '' ?> class="<?= $active ? 'bg-indigo-50 text-primary' : 'text-slate-600 hover:bg-slate-50 hover:text-primary' ?> px-3 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"><i class="ph <?= e($item[1]) ?> text-lg"></i> <?= e($item[0]) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="hidden md:flex items-center gap-2 text-sm font-medium text-slate-600 bg-slate-100 px-3 py-1.5 rounded-full">
                    <i class="ph-fill ph-user-circle text-lg"></i> <?= e($_SESSION['user_name'] ?? 'User') ?>
                </div>
                <form method="POST" action="logout" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-700 bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-md transition-colors">Logout</button>
                </form>
            </div>
        </div>
    </div>
</nav>
<div class="sm:hidden bg-white border-b border-slate-200 px-4 py-3 flex space-x-2 overflow-x-auto shadow-inner">
    <?php foreach ($nk_nav as $route => $item):
        $active = ($nk_current === $route); ?>
    <a href="<?= e($route) ?>"<?= $active ? ' aria-current="page"' : '' ?> class="text-sm font-medium <?= $active ? 'bg-primary text-white shadow-sm' : 'bg-slate-100 text-slate-700' ?> px-4 py-2 rounded-full whitespace-nowrap flex items-center gap-1"><i class="ph <?= e($item[1]) ?>"></i> <?= e($item[0]) ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
