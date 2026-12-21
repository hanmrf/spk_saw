<?php
/**
 * Konfigurasi Database PDO MySQL & Konstanta Aplikasi
 * Sistem Pendukung Keputusan (SPK) Pemilihan Best Employee Metode SAW
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'SPK Best Employee — Metode SAW');
}
if (!defined('COMPANY_NAME')) {
    define('COMPANY_NAME', 'PT. SOLUSI GLOBAL MANAJEMEN');
}
if (!defined('COMPANY_ADDRESS')) {
    define('COMPANY_ADDRESS', 'Jl. Nusantara Raya No. 247, Depok 16421');
}
if (!defined('COMPANY_CONTACT')) {
    define('COMPANY_CONTACT', 'Telp. 021-7721 8631, Fax. 021-7721 8631');
}
if (!defined('COMPANY_CITY')) {
    define('COMPANY_CITY', 'Depok');
}
if (!defined('COMPANY_DIRECTOR')) {
    define('COMPANY_DIRECTOR', 'Aris Aviantara, S.H., S.E., Ak., M.Ak.');
}
if (!defined('PERIODE_AKTIF')) {
    define('PERIODE_AKTIF', '2026');
}

// Konfigurasi Koneksi Database (Standar XAMPP Windows)
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('SPK_DB_HOST') ?: '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('SPK_DB_PORT') ?: '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('SPK_DB_NAME') ?: 'db_spk_best_employee');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('SPK_DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('SPK_DB_PASS') !== false ? (string) getenv('SPK_DB_PASS') : '');
}

// Base URL otomatis (mendukung http://localhost/spk_saw_sgm atau virtual host)
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', '/spk_saw_sgm');
    } else {
        $docRoot = str_replace('\\', '/', realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '');
        $appRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: '');
        $basePath = '/spk_saw_sgm';
        if ($docRoot !== '' && $appRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            $rel = substr($appRoot, strlen($docRoot));
            $basePath = '/' . trim($rel, '/');
            if ($basePath === '/') {
                $basePath = '';
            }
        }
        define('BASE_URL', $basePath);
    }
}

/**
 * Mengembalikan instance koneksi PDO MySQL (singleton).
 *
 * @param bool $withDatabase Jika false, koneksi tanpa memilih nama database (berguna untuk seeder awal).
 * @return PDO
 */
function getPDO(bool $withDatabase = true): PDO
{
    static $instances = [];
    $key = $withDatabase ? 'db' : 'server';

    if (isset($instances[$key]) && $instances[$key] instanceof PDO) {
        return $instances[$key];
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;%scharset=utf8mb4',
        DB_HOST,
        DB_PORT,
        $withDatabase ? 'dbname=' . DB_NAME . ';' : ''
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $instances[$key] = $pdo;
        return $pdo;
    } catch (PDOException $e) {
        if (PHP_SAPI === 'cli') {
            throw $e;
        }
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Kesalahan Koneksi Database</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">'
            . '<div class="card shadow-sm border-0" style="max-width:560px;"><div class="card-body p-4">'
            . '<h5 class="text-danger fw-bold mb-2">Koneksi Database Gagal</h5>'
            . '<p class="text-muted mb-3">Aplikasi tidak dapat terhubung ke server MySQL/MariaDB <code>'
            . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code>.</p>'
            . '<div class="alert alert-secondary small mb-3">Pastikan layanan <strong>MySQL</strong> di XAMPP Control Panel aktif dan database telah diimpor dari <code>database/db_spk_best_employee.sql</code>.</div>'
            . '<small class="text-muted">Detail teknis: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small>'
            . '</div></div></body></html>';
        exit;
    }
}

/**
 * Helper pembuat URL absolut internal aplikasi.
 */
function appUrl(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return BASE_URL . ($clean !== '' ? '/' . $clean : '/');
}
