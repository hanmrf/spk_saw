<?php
/**
 * Pusat Laporan Resmi & Surat Keputusan Best Employee (Admin HRD & Direktur)
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();

$pdo = getPDO();
$totalKaryawan = (int) $pdo->query('SELECT COUNT(*) FROM karyawan')->fetchColumn();
$totalDivisi   = (int) $pdo->query('SELECT COUNT(*) FROM divisi')->fetchColumn();
$totalKriteria = (int) $pdo->query('SELECT COUNT(*) FROM kriteria')->fetchColumn();
$totalHasil    = (int) $pdo->query('SELECT COUNT(*) FROM hasil_keputusan')->fetchColumn();
$divisiList    = $pdo->query('SELECT id_divisi, nama_divisi FROM divisi ORDER BY id_divisi ASC')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Laporan & Cetak SK';
$activeMenu = 'laporan';
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="mb-4">
    <h5 class="fw-semibold text-navy mb-1">Pusat Laporan Resmi &amp; Dokumen Cetak (A4)</h5>
    <p class="text-muted small mb-0">Seluruh laporan dilengkapi Kop Surat resmi <strong><?= e(COMPANY_NAME) ?></strong>, tanggal cetak Bahasa Indonesia, dan blok tanda tangan Direktur &amp; Manager HRD (siap <em>Print</em> atau <em>Save as PDF</em>).</p>
</div>

<div class="row g-4">
    <!-- Laporan 1: Data Karyawan -->
    <div class="col-md-6">
        <div class="card card-corporate h-100">
            <div class="card-body p-4 d-flex flex-column">
                <div class="mb-2">
                    <div class="kpi-label mb-1">Laporan 01</div>
                    <h6 class="fw-semibold text-navy mb-0">Laporan Data Karyawan (<?= number_format($totalKaryawan) ?> Data)</h6>
                </div>
                <p class="text-muted small flex-grow-1 mb-3">
                    Daftar lengkap seluruh karyawan PT. Solusi Global Manajemen mencakup ID Karyawan, NIK, Nama Lengkap, Jabatan, dan Divisi penempatan. Dapat dicetak seluruhnya atau difilter per divisi.
                </p>
                <form method="GET" action="<?= e(appUrl('modules/cetak_laporan.php')) ?>" target="_blank" class="mt-auto">
                    <input type="hidden" name="jenis" value="karyawan">
                    <div class="input-group input-group-sm mb-3">
                        <span class="input-group-text bg-light text-muted">Filter Divisi</span>
                        <select name="divisi" class="form-select">
                            <option value="">Semua Divisi (<?= number_format($totalKaryawan) ?> Karyawan)</option>
                            <?php foreach ($divisiList as $d): ?>
                                <option value="<?= e($d['id_divisi']) ?>"><?= e($d['id_divisi']) ?> — <?= e($d['nama_divisi']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-outline-enterprise btn-sm w-100">
                        <i class="bi bi-printer me-1"></i>Buka Pratinjau &amp; Cetak Laporan Karyawan
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Laporan 2: Data Divisi -->
    <div class="col-md-6">
        <div class="card card-corporate h-100">
            <div class="card-body p-4 d-flex flex-column">
                <div class="mb-2">
                    <div class="kpi-label mb-1">Laporan 02</div>
                    <h6 class="fw-semibold text-navy mb-0">Laporan Data Divisi (<?= number_format($totalDivisi) ?> Divisi)</h6>
                </div>
                <p class="text-muted small flex-grow-1 mb-3">
                    Rekapitulasi struktur unit kerja/divisi, nama manajer penanggung jawab, jumlah karyawan di masing-masing divisi, serta rata-rata dan skor tertinggi hasil evaluasi SAW per divisi.
                </p>
                <div class="mt-auto">
                    <a href="<?= e(appUrl('modules/cetak_laporan.php?jenis=divisi')) ?>" target="_blank" class="btn btn-outline-enterprise btn-sm w-100">
                        <i class="bi bi-printer me-1"></i>Buka Pratinjau &amp; Cetak Laporan Divisi
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Laporan 3: Kriteria & Bobot SAW -->
    <div class="col-md-6">
        <div class="card card-corporate h-100">
            <div class="card-body p-4 d-flex flex-column">
                <div class="mb-2">
                    <div class="kpi-label mb-1">Laporan 03</div>
                    <h6 class="fw-semibold text-navy mb-0">Laporan Kriteria &amp; Bobot SAW (<?= number_format($totalKriteria) ?> Kriteria)</h6>
                </div>
                <p class="text-muted small flex-grow-1 mb-3">
                    Dokumentasi resmi 10 kriteria penilaian objektif (8 Benefit &amp; 2 Cost), bobot preferensi (total 1.00 / 100%), deskripsi indikator, serta tabel rubrik konversi skala ordinal 1&ndash;5.
                </p>
                <div class="mt-auto">
                    <a href="<?= e(appUrl('modules/cetak_laporan.php?jenis=kriteria')) ?>" target="_blank" class="btn btn-outline-enterprise btn-sm w-100">
                        <i class="bi bi-printer me-1"></i>Buka Pratinjau &amp; Cetak Laporan Kriteria
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Laporan 4: SK & Hasil Keputusan Best Employee -->
    <div class="col-md-6">
        <div class="card card-corporate h-100" style="border-left: 3px solid #0F2942;">
            <div class="card-body p-4 d-flex flex-column">
                <div class="mb-2 d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-1">Laporan 04 &middot; Dokumen Utama</div>
                        <h6 class="fw-semibold text-navy mb-0">Laporan Hasil Keputusan &amp; SK Penetapan Best Employee</h6>
                    </div>
                    <span class="badge badge-best-employee flex-shrink-0">SK Resmi</span>
                </div>
                <p class="text-muted small flex-grow-1 mb-3">
                    Surat Keputusan (SK) resmi penetapan <strong>Best Employee Periode <?= e(PERIODE_AKTIF) ?></strong> lengkap dengan sorotan <strong>Top 5 Karyawan Terbaik</strong> dan lampiran peringkat lengkap seluruh <?= number_format($totalHasil) ?> kandidat beserta catatan <em>Tie-Breaker</em>.
                </p>
                <div class="mt-auto">
                    <a href="<?= e(appUrl('modules/cetak_laporan.php?jenis=keputusan')) ?>" target="_blank" class="btn btn-navy btn-sm w-100">
                        <i class="bi bi-printer me-1"></i>Buka Pratinjau &amp; Cetak SK Best Employee
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require dirname(__DIR__) . '/includes/footer.php';
