<?php
/**
 * Halaman Login — SPK Pemilihan Best Employee Metode SAW
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: ' . appUrl('index.php'));
    exit;
}

$error = null;
$usernameInput = '';

$maxLoginAttempts = 5;
$lockoutSeconds = 60;
$now = time();
$lockoutUntil = (int) ($_SESSION['login_lockout_until'] ?? 0);

if ($lockoutUntil > 0 && $now >= $lockoutUntil) {
    $_SESSION['login_attempts'] = 0;
    unset($_SESSION['login_lockout_until']);
    $lockoutUntil = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $error = 'Token keamanan formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($lockoutUntil > $now) {
        $sisaDetik = $lockoutUntil - $now;
        $error = "Terlalu banyak percobaan login gagal. Silakan tunggu {$sisaDetik} detik sebelum mencoba kembali.";
    } else {
        $usernameInput = trim((string) ($_POST['username'] ?? ''));
        $passwordInput = (string) ($_POST['password'] ?? '');

        if ($usernameInput === '' || $passwordInput === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            try {
                $pdo = getPDO();
                $stmt = $pdo->prepare(
                    'SELECT id_pengguna, username, password, nama_lengkap, peran
                     FROM pengguna
                     WHERE username = :username
                     LIMIT 1'
                );
                $stmt->execute([':username' => $usernameInput]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($passwordInput, (string) $user['password'])) {
                    unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until']);
                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id_pengguna'  => (int) $user['id_pengguna'],
                        'username'     => (string) $user['username'],
                        'nama_lengkap' => (string) $user['nama_lengkap'],
                        'peran'        => (string) $user['peran'],
                    ];
                    $_SESSION['last_activity'] = time();
                    // Regenerate CSRF token setelah login
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    setFlash('success', 'Selamat datang kembali, ' . $user['nama_lengkap'] . ' (' . $user['peran'] . ').');
                    header('Location: ' . appUrl('index.php'));
                    exit;
                }

                $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
                $_SESSION['login_attempts'] = $attempts;

                if ($attempts >= $maxLoginAttempts) {
                    $_SESSION['login_lockout_until'] = time() + $lockoutSeconds;
                    $error = "Terlalu banyak percobaan login gagal ({$maxLoginAttempts} kali). Akses login dikunci sementara selama {$lockoutSeconds} detik.";
                } else {
                    $sisaPercobaan = $maxLoginAttempts - $attempts;
                    $error = "Username atau password salah. Sisa percobaan sebelum penguncian sementara: {$sisaPercobaan} kali.";
                }
            } catch (Throwable $e) {
                error_log('[SPK Login Error] ' . $e->getMessage());
                $error = 'Terjadi gangguan sistem saat memproses login.';
            }
        }
    }
} elseif ($lockoutUntil > $now) {
    $sisaDetik = $lockoutUntil - $now;
    $error = "Akses login sedang dikunci sementara. Silakan tunggu {$sisaDetik} detik sebelum mencoba kembali.";
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk Sistem — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="login-page d-flex align-items-center justify-content-center p-3">
<div class="login-card p-4 p-sm-5">
    <div class="mb-4">
        <img src="<?= e(appUrl('assets/img/logo_sigma.png')) ?>" alt="Logo <?= e(COMPANY_NAME) ?>" class="mb-3 d-block" style="height: 44px; width: auto; max-width: 100%; object-fit: contain;">
        <h5 class="fw-bold text-navy mb-1"><?= e(COMPANY_NAME) ?></h5>
        <p class="text-muted small mb-0">Sistem Pendukung Keputusan Pemilihan Best Employee</p>
    </div>

    <hr class="my-4" style="border-color: #E2E8F0; opacity: 1;">

    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type']) ?> small py-2 mb-3">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger small py-2 mb-3">
            <i class="bi bi-exclamation-circle-fill me-1"></i><?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= e(appUrl('auth/login.php')) ?>" autocomplete="off">
        <?= csrfField() ?>
        <div class="mb-3">
            <label for="username" class="form-label fw-semibold small text-navy">Username</label>
            <input type="text" class="form-control" id="username" name="username"
                   value="<?= e($usernameInput) ?>" placeholder="Masukkan username" required autofocus>
        </div>

        <div class="mb-4">
            <label for="password" class="form-label fw-semibold small text-navy">Password</label>
            <input type="password" class="form-control" id="password" name="password"
                   placeholder="Masukkan password" required>
        </div>

        <button type="submit" class="btn btn-navy w-100 py-2">
            Masuk
        </button>
    </form>

    <div class="mt-4 pt-3 border-top text-center text-muted" style="font-size: 0.75rem;">
        Periode <?= e(PERIODE_AKTIF) ?>
    </div>
</div>
</body>
</html>
