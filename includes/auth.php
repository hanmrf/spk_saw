<?php
/**
 * Modul Autentikasi, RBAC, CSRF Protection, Flash Message & Helper XSS
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if (!defined('SESSION_IDLE_TIMEOUT')) {
    define('SESSION_IDLE_TIMEOUT', 1800);
}

if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // Tetapkan 5 HTTP Security Headers setelah session_start() agar Cache-Control max-age=0 tidak tertimpa
    if (!headers_sent()) {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    // Idle session timeout: 30 menit (1800 detik)
    if (!empty($_SESSION['user']) && !empty($_SESSION['user']['id_pengguna'])) {
        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    $now - 42000,
                    $params['path'],
                    $params['domain'],
                    (bool) $params['secure'],
                    (bool) $params['httponly']
                );
            }
            session_destroy();
            session_start();
            $_SESSION['flash'] = [
                'type'    => 'warning',
                'message' => 'Sesi Anda telah berakhir karena tidak aktif selama lebih dari 30 menit. Silakan masuk kembali.',
            ];
            header('Location: ' . appUrl('auth/login.php'));
            exit;
        }
        $_SESSION['last_activity'] = $now;
    }
}

/**
 * Helper escaping XSS wajib untuk seluruh output HTML.
 */
function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan atau mengembalikan CSRF token aktif dalam sesi.
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Input hidden HTML untuk menyisipkan CSRF token pada setiap form POST.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generateCsrfToken()) . '">';
}

/**
 * Validasi CSRF token dari request POST menggunakan perbandingan timing-safe.
 */
function verifyCsrfToken(?string $token = null): bool
{
    $submitted = $token ?? (string) ($_POST['csrf_token'] ?? '');
    $stored = (string) ($_SESSION['csrf_token'] ?? '');

    if ($submitted === '' || $stored === '') {
        return false;
    }

    return hash_equals($stored, $submitted);
}

/**
 * Memastikan permintaan POST memiliki CSRF token yang valid; jika tidak, hentikan dengan redirect/error.
 */
function requireValidCsrf(?string $redirectUrl = null): void
{
    if (!verifyCsrfToken()) {
        setFlash('danger', 'Sesi formulir tidak valid atau kedaluwarsa (CSRF check gagal). Silakan muat ulang halaman dan coba lagi.');
        if ($redirectUrl !== null) {
            header('Location: ' . $redirectUrl);
            exit;
        }
        http_response_code(403);
        exit('403 Forbidden - Token CSRF tidak valid.');
    }
}

/**
 * Cek apakah pengguna sudah login.
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user']) && !empty($_SESSION['user']['id_pengguna']);
}

/**
 * Mengembalikan data pengguna yang sedang login.
 */
function currentUser(): ?array
{
    return isLoggedIn() ? $_SESSION['user'] : null;
}

/**
 * Cek apakah pengguna saat ini memiliki peran tertentu.
 */
function hasRole(string $role): bool
{
    $user = currentUser();
    return $user !== null && ($user['peran'] ?? '') === $role;
}

/**
 * Middleware wajib login.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('warning', 'Silakan masuk terlebih dahulu untuk mengakses sistem.');
        header('Location: ' . appUrl('auth/login.php'));
        exit;
    }
}

/**
 * Middleware Role-Based Access Control (RBAC).
 *
 * @param array<int, string> $allowedRoles Daftar peran yang diizinkan, mis. ['Admin HRD']
 */
function requireRole(array $allowedRoles): void
{
    requireLogin();
    $user = currentUser();
    $peran = (string) ($user['peran'] ?? '');

    if (!in_array($peran, $allowedRoles, true)) {
        setFlash('danger', 'Akses ditolak. Halaman atau tindakan tersebut hanya dapat diakses oleh: ' . implode(', ', $allowedRoles) . '.');
        header('Location: ' . appUrl('index.php'));
        exit;
    }
}

/**
 * Menyimpan pesan notifikasi sekali tampil (flash message).
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus flash message dari session.
 */
function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Format tanggal dalam Bahasa Indonesia resmi (contoh: 22 November 2026).
 */
function tanggalIndonesia(?string $dateStr = null): string
{
    $bulan = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    $ts = $dateStr ? strtotime($dateStr) : time();
    if ($ts === false) {
        $ts = time();
    }

    $d = (int) date('j', $ts);
    $m = (int) date('n', $ts);
    $y = date('Y', $ts);

    return sprintf('%d %s %s', $d, $bulan[$m] ?? '', $y);
}
