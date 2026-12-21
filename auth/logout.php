<?php
/**
 * Proses Logout Pengguna
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken()) {
    setFlash('danger', 'Permintaan logout tidak valid.');
    header('Location: ' . appUrl('index.php'));
    exit;
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

session_start();
setFlash('info', 'Anda telah berhasil keluar dari sistem.');
header('Location: ' . appUrl('auth/login.php'));
exit;
