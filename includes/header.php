<?php
/**
 * Header Layout Dashboard
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requireLogin();

$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? 'dashboard';
$user = currentUser();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="<?= e(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="sgm-backdrop" id="sgmBackdrop"></div>
<div class="sgm-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="sgm-main">
        <header class="sgm-topbar">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <button class="btn btn-outline-enterprise btn-sm d-lg-none" type="button" id="sidebarToggle" aria-label="Buka Navigasi">
                    <i class="bi bi-list"></i>
                </button>
                <div class="min-w-0">
                    <h6 class="mb-0 fw-semibold text-navy text-truncate"><?= e($pageTitle) ?></h6>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                <div class="d-none d-md-flex align-items-center gap-2">
                    <span class="fw-medium small text-dark"><?= e($user['nama_lengkap'] ?? '') ?></span>
                    <span class="sgm-role-pill"><?= e($user['peran'] ?? '') ?></span>
                </div>
                <form action="<?= e(appUrl('auth/logout.php')) ?>" method="POST" class="mb-0">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-ghost-danger btn-sm" title="Keluar dari Sistem">
                        <i class="bi bi-box-arrow-right me-1"></i><span class="d-none d-sm-inline">Keluar</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="sgm-content">
            <?php if ($flash !== null): ?>
                <?php
                $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
                $iconMap = [
                    'success' => 'bi-check-circle-fill',
                    'danger'  => 'bi-exclamation-octagon-fill',
                    'warning' => 'bi-exclamation-triangle-fill',
                    'info'    => 'bi-info-circle-fill',
                ];
                ?>
                <div class="alert alert-<?= e($alertType) ?> alert-dismissible fade show border mb-4" role="alert">
                    <i class="bi <?= e($iconMap[$alertType]) ?> me-2"></i>
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>
