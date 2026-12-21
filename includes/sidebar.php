<?php
/**
 * Sidebar Navigasi Korporat dengan RBAC
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

$activeMenu = $activeMenu ?? 'dashboard';
$isAdmin = hasRole('Admin HRD');
?>
<aside class="sgm-sidebar" id="sgmSidebar">
    <div class="sgm-brand flex-column align-items-start justify-content-center gap-1 py-2" style="height: auto; min-height: 64px;">
        <img src="<?= e(appUrl('assets/img/logo_sigma.png')) ?>" alt="Logo <?= e(COMPANY_NAME) ?>" style="height: 30px; width: auto; max-width: 185px; object-fit: contain;">
        <div class="text-muted fw-medium" style="font-size: 0.72rem; line-height: 1.2;">SPK Metode SAW &middot; Best Employee</div>
    </div>

    <nav class="sgm-nav">
        <div class="sgm-nav-section">Ringkasan</div>
        <a href="<?= e(appUrl('index.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i>
            <span>Dashboard</span>
        </a>

        <?php if ($isAdmin): ?>
            <div class="sgm-nav-section">Master Data</div>
            <a href="<?= e(appUrl('modules/divisi.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'divisi' ? 'active' : '' ?>">
                <i class="bi bi-diagram-3"></i>
                <span>Data Divisi</span>
            </a>
            <a href="<?= e(appUrl('modules/karyawan.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'karyawan' ? 'active' : '' ?>">
                <i class="bi bi-people"></i>
                <span>Data Karyawan</span>
            </a>
            <a href="<?= e(appUrl('modules/kriteria.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'kriteria' ? 'active' : '' ?>">
                <i class="bi bi-sliders"></i>
                <span>Kriteria &amp; Bobot SAW</span>
            </a>

            <div class="sgm-nav-section">Evaluasi Kinerja</div>
            <a href="<?= e(appUrl('modules/penilaian.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'penilaian' ? 'active' : '' ?>">
                <i class="bi bi-clipboard2-data"></i>
                <span>Penilaian Karyawan</span>
            </a>
        <?php endif; ?>

        <div class="sgm-nav-section">Keputusan &amp; Pelaporan</div>
        <a href="<?= e(appUrl('modules/proses_saw.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'proses_saw' ? 'active' : '' ?>">
            <i class="bi bi-calculator"></i>
            <span>Perhitungan &amp; Hasil SAW</span>
        </a>
        <a href="<?= e(appUrl('modules/laporan.php')) ?>" class="sgm-nav-link <?= $activeMenu === 'laporan' ? 'active' : '' ?>">
            <i class="bi bi-printer"></i>
            <span>Laporan &amp; Cetak SK</span>
        </a>
    </nav>

    <div class="sgm-sidebar-footer">
        <div class="d-flex align-items-center justify-content-between">
            <span>Periode Aktif</span>
            <span class="fw-semibold text-dark tabular-nums"><?= e(PERIODE_AKTIF) ?></span>
        </div>
        <div class="mt-1 text-truncate">
            Akun: <span class="id-mono"><?= e(currentUser()['username'] ?? '-') ?></span>
        </div>
    </div>
</aside>
