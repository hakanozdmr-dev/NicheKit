<?php
/**
 * Logout. POST + CSRF token only: a plain GET link could be fired by any third-party page
 * (<img src="https://your-site/logout.php">) to sign your users out.
 * The session is rotated, wiped and destroyed and the cookie expired (see nk_logout()).
 */
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect(nk_is_logged_in() ? 'dashboard' : 'login');
}

nk_logout();
redirect('index.php');
