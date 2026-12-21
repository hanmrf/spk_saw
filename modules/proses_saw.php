<?php
/**
 * Modul Proses Perhitungan SAW & Transparansi 4 Tab Matriks (Admin HRD & Direktur)
 * - Tombol "Jalankan Perhitungan SAW" khusus Admin HRD
 * - 4 Tab Interaktif untuk Audit & Dokumentasi Bab IV Skripsi:
 *   Tab 1: Matriks Nilai Mentah (100 x 10)
 *   Tab 2: Matriks Keputusan / Konversi Skala 1-5 (100 x 10) + Baris MAX/MIN di footer
 *   Tab 3: Matriks Ternormalisasi R (100 x 10)
 *   Tab 4: Hasil Akhir Nilai Preferensi (V_i), Peringkat 1-100, Status & Tie-Breaker
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/saw_engine.php';

requireLogin();

$pdo = getPDO();
$selfUrl = appUrl('modules/proses_saw.php');
$isAdmin = hasRole('Admin HRD');
$user = currentUser();

// Handle Eksekusi Perhitungan SAW (Khusus Admin HRD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'run_saw') {
    requireRole(['Admin HRD']);
    requireValidCsrf($selfUrl);

    try {
        $result = jalankanProsesSAW($pdo, (int) $user['id_pengguna'], PERIODE_AKTIF);
        $winner = $result['hasil'][0] ?? null;
        $winnerInfo = $winner
            ? sprintf('Best Employee Terpilih: %s (%s) dengan Nilai Preferensi V_i = %s.', $winner['nama_karyawan'], $winner['id_karyawan'], $winner['nilai_preferensi_str'])
            : '';
        setFlash('success', 'Perhitungan metode SAW berhasil dijalankan secara transaksional untuk ' . count($result['hasil']) . ' karyawan. ' . $winnerInfo);
    } catch (Throwable $e) {
        setFlash('danger', 'Perhitungan SAW gagal: ' . $e->getMessage());
    }

    header('Location: ' . $selfUrl);
    exit;
}

// Cek status bobot & hitung matriks real-time untuk ditampilkan di 4 tab
$bobotCheck = validasiBobot($pdo);
$sawError = null;
$matriksData = null;

try {
    $matriksData = muatDanHitungMatriksSAW($pdo);
} catch (Throwable $e) {
    $sawError = $e->getMessage();
}

// Ambil metadata hasil tersimpan terakhir di database
$stmtSaved = $pdo->query(
    "SELECT h.id_karyawan, h.nilai_preferensi, h.peringkat, h.status, h.catatan_tiebreaker,
            h.periode, h.updated_at, k.nik, k.nama_karyawan, k.jabatan, d.nama_divisi,
            p.nama_lengkap AS diproses_oleh_nama
     FROM hasil_keputusan h
     INNER JOIN karyawan k ON k.id_karyawan = h.id_karyawan
     INNER JOIN divisi d ON d.id_divisi = k.id_divisi
     INNER JOIN pengguna p ON p.id_pengguna = h.diproses_oleh
     ORDER BY h.peringkat ASC"
);
$savedHasil = $stmtSaved->fetchAll(PDO::FETCH_ASSOC);
$lastMeta = $savedHasil[0] ?? null;

// Cek sinkronisasi antara hasil kalkulasi live ($matriksData['hasil']) dan hasil tersimpan di DB ($savedHasil)
$isOutOfSync = false;
if ($matriksData !== null) {
    $liveCheck = $matriksData['hasil'];
    if (count($liveCheck) !== count($savedHasil)) {
        $isOutOfSync = true;
    } else {
        foreach ($liveCheck as $idx => $liveRow) {
            $savedRow = $savedHasil[$idx] ?? null;
            if (
                $savedRow === null
                || (string) $savedRow['id_karyawan'] !== (string) $liveRow['id_karyawan']
                || (int) $savedRow['peringkat'] !== (int) $liveRow['peringkat']
                || number_format((float) $savedRow['nilai_preferensi'], 4, '.', '') !== (string) $liveRow['nilai_preferensi_str']
            ) {
                $isOutOfSync = true;
                break;
            }
        }
    }
}

$pageTitle = 'Perhitungan & Hasil SAW';
$activeMenu = 'proses_saw';
require dirname(__DIR__) . '/includes/header.php';
?>

<!-- Header Kontrol Proses SAW -->
<div class="card card-corporate mb-4">
    <div class="card-body p-3 p-md-4 d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
        <div>
            <h5 class="fw-semibold text-navy mb-1">Mesin Perhitungan Simple Additive Weighting (SAW)</h5>
            <div class="small text-muted tabular-nums">
                Validasi Bobot:
                <span class="fw-semibold <?= $bobotCheck['valid'] ? 'text-benefit' : 'text-cost' ?>">
                    <?= number_format($bobotCheck['total_bobot'], 2) ?> (<?= $bobotCheck['valid'] ? 'Valid' : 'Tidak Valid' ?>)
                </span>
                &middot;
                <?php if ($lastMeta !== null): ?>
                    Disimpan terakhir: <strong class="text-navy"><?= e(date('d/m/Y H:i', strtotime((string) $lastMeta['updated_at']))) ?></strong> oleh <?= e($lastMeta['diproses_oleh_nama']) ?>
                <?php else: ?>
                    Belum pernah disimpan ke tabel <code>hasil_keputusan</code>.
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($isAdmin): ?>
                <form method="POST" action="<?= e($selfUrl) ?>" class="mb-0"
                      onsubmit="return confirm('Jalankan ulang perhitungan SAW dan simpan peringkat terbaru ke database?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="run_saw">
                    <button type="submit" class="btn btn-navy btn-sm" <?= ($sawError !== null || !$bobotCheck['valid']) ? 'disabled' : '' ?>>
                        <i class="bi bi-play-fill me-1"></i>Jalankan Perhitungan SAW
                    </button>
                </form>
            <?php else: ?>
                <span class="sgm-role-pill py-1 px-2">Mode Tinjauan Eksekutif (Direktur)</span>
            <?php endif; ?>

            <a href="<?= e(appUrl('modules/cetak_laporan.php?jenis=keputusan')) ?>" target="_blank" class="btn btn-outline-enterprise btn-sm">
                <i class="bi bi-printer me-1"></i>Cetak SK &amp; Hasil SAW
            </a>
        </div>
    </div>
</div>

<?php if ($isOutOfSync && $sawError === null): ?>
    <div class="alert alert-warning border-warning d-flex align-items-start gap-3 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 text-warning-emphasis flex-shrink-0 mt-1"></i>
        <div>
            <h6 class="fw-semibold mb-1 text-dark">Perhatian: Hasil Perhitungan SAW Belum Tersinkronisasi dengan Database</h6>
            <p class="mb-0 small text-dark">
                Terdapat perubahan terbaru pada data karyawan, penilaian, atau bobot kriteria sehingga hasil perhitungan <em>live</em> di bawah ini berbeda dengan data yang tersimpan di tabel <code>hasil_keputusan</code> (yang digunakan oleh Dashboard dan Laporan Cetak).
                <?php if ($isAdmin): ?>
                    Silakan tekan tombol <strong>"Jalankan Perhitungan SAW"</strong> di atas untuk menyimpan peringkat terbaru ke database.
                <?php else: ?>
                    Hubungi <strong>Admin HRD</strong> untuk menjalankan ulang tombol <strong>"Jalankan Perhitungan SAW"</strong> agar laporan resmi diperbarui.
                <?php endif; ?>
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if ($sawError !== null): ?>
    <div class="alert alert-danger border">
        <h6 class="fw-semibold mb-1"><i class="bi bi-exclamation-octagon-fill me-2"></i>Pra-Validasi Perhitungan SAW Gagal</h6>
        <p class="mb-0 small"><?= e($sawError) ?></p>
    </div>
<?php elseif ($matriksData !== null): ?>
    <?php
    $kriteriaList = $matriksData['kriteria'];
    $karyawanList = $matriksData['karyawan'];
    $penilaianMap = $matriksData['penilaian_map'];
    $pembagi      = $matriksData['pembagi'];
    $matriksR     = $matriksData['matriks_normalisasi'];
    $hasilLive    = $matriksData['hasil'];
    $tieBreakerCount = count(array_filter($hasilLive, static fn(array $r): bool => $r['catatan_tiebreaker'] !== null));
    ?>

    <!-- Navigasi 4 Tab Interaktif -->
    <div class="card card-corporate">
        <div class="card-header pb-0 pt-2 px-3">
            <ul class="nav nav-tabs nav-tabs-corporate" id="sawTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-hasil-btn" data-bs-toggle="tab" data-bs-target="#tab-hasil" type="button" role="tab">
                        4. Hasil Akhir &amp; Peringkat (V<sub>i</sub>)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-mentah-btn" data-bs-toggle="tab" data-bs-target="#tab-mentah" type="button" role="tab">
                        1. Matriks Nilai Mentah
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-konversi-btn" data-bs-toggle="tab" data-bs-target="#tab-konversi" type="button" role="tab">
                        2. Matriks Konversi (1&ndash;5)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-norm-btn" data-bs-toggle="tab" data-bs-target="#tab-norm" type="button" role="tab">
                        3. Matriks Normalisasi (R)
                    </button>
                </li>
            </ul>
        </div>

        <div class="card-body tab-content p-3 p-md-4">
            <!-- TAB 4: HASIL AKHIR NILAI PREFERENSI V_i -->
            <div class="tab-pane fade show active" id="tab-hasil" role="tabpanel">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                    <div>
                        <h6 class="fw-semibold text-navy mb-0">Tab 4 &mdash; Nilai Preferensi (V<sub>i</sub> = &Sigma; w<sub>j</sub> &middot; r<sub>ij</sub>) &amp; Pemeringkatan (1&ndash;<?= count($hasilLive) ?>)</h6>
                        <small class="text-muted">Aturan Tie-Breaker deterministik: Nilai Mentah C1 (DESC) &rarr; Nilai Mentah C2 (DESC) &rarr; ID Karyawan (ASC).</small>
                    </div>
                    <span class="small text-muted tabular-nums">
                        Tercatat <strong class="text-navy"><?= $tieBreakerCount ?></strong> baris seri V<sub>i</sub> diselesaikan oleh Tie-Breaker
                    </span>
                </div>

                <div class="table-responsive">
                    <table id="dtTabHasil" class="table table-bordered table-corporate table-matrix align-middle w-100">
                        <thead>
                        <tr>
                            <th class="text-center" style="width:70px;">Rank</th>
                            <th>ID</th>
                            <th>NIK</th>
                            <th>Nama Karyawan</th>
                            <th>Divisi</th>
                            <th class="text-end">Mentah C1</th>
                            <th class="text-end">Mentah C2</th>
                            <th class="text-end">Nilai V<sub>i</sub></th>
                            <th class="text-center">Status</th>
                            <th>Catatan Tie-Breaker</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($hasilLive as $row): ?>
                            <?php $isFirst = ((int) $row['peringkat'] === 1); ?>
                            <tr class="<?= $isFirst ? 'row-best-employee' : '' ?>">
                                <td class="text-center tabular-nums <?= $isFirst ? 'fw-bold text-gold' : 'fw-medium text-muted' ?>" data-order="<?= (int) $row['peringkat'] ?>">
                                    #<?= (int) $row['peringkat'] ?>
                                </td>
                                <td><span class="id-mono"><?= e($row['id_karyawan']) ?></span></td>
                                <td><span class="id-mono text-muted"><?= e($row['nik']) ?></span></td>
                                <td class="fw-medium text-navy"><?= e($row['nama_karyawan']) ?></td>
                                <td class="small text-muted"><?= e($row['nama_divisi']) ?></td>
                                <td class="matrix-num"><?= e(number_format((float) $row['raw_c1'], 2)) ?></td>
                                <td class="matrix-num"><?= e(number_format((float) $row['raw_c2'], 2)) ?></td>
                                <td class="matrix-num fw-semibold text-navy"><?= e($row['nilai_preferensi_str']) ?></td>
                                <td class="text-center">
                                    <?php if ($row['status'] === 'Best Employee'): ?>
                                        <span class="badge badge-best-employee">Best Employee</span>
                                    <?php else: ?>
                                        <span class="small text-muted">Kandidat</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted">
                                    <?php if ($row['catatan_tiebreaker'] !== null): ?>
                                        <?= e($row['catatan_tiebreaker']) ?>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 1: MATRIKS NILAI MENTAH (100 x 10) -->
            <div class="tab-pane fade" id="tab-mentah" role="tabpanel">
                <div class="mb-3">
                    <h6 class="fw-semibold text-navy mb-0">Tab 1 &mdash; Matriks Nilai Mentah Kinerja Karyawan (Skala 0 &ndash; 100)</h6>
                    <small class="text-muted">Data aktual hasil evaluasi HRD &amp; manajer divisi sebelum dikonversi ke skala ordinal 1&ndash;5.</small>
                </div>
                <div class="table-responsive">
                    <table id="dtTabMentah" class="table table-bordered table-corporate table-matrix align-middle w-100">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Karyawan</th>
                            <th>Divisi</th>
                            <?php foreach ($kriteriaList as $k): ?>
                                <th class="text-end" title="<?= e($k['nama_kriteria']) ?> (<?= e($k['sifat']) ?>)">
                                    <?= e($k['id_kriteria']) ?>
                                    <div style="font-size:0.64rem;" class="<?= $k['sifat'] === 'Benefit' ? 'text-benefit' : 'text-cost' ?>"><?= e($k['sifat']) ?></div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($karyawanList as $kar): ?>
                            <?php $idKar = (string) $kar['id_karyawan']; ?>
                            <tr>
                                <td><span class="id-mono"><?= e($idKar) ?></span></td>
                                <td class="fw-medium text-navy"><?= e($kar['nama_karyawan']) ?></td>
                                <td class="small text-muted"><?= e($kar['nama_divisi']) ?></td>
                                <?php foreach ($kriteriaList as $k): ?>
                                    <td class="matrix-num"><?= e(number_format($penilaianMap[$idKar][$k['id_kriteria']]['nilai_mentah'], 2)) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: MATRIKS KEPUTUSAN / KONVERSI SKALA 1-5 + BARIS MAX/MIN DI FOOTER -->
            <div class="tab-pane fade" id="tab-konversi" role="tabpanel">
                <div class="mb-3">
                    <h6 class="fw-semibold text-navy mb-0">Tab 2 &mdash; Matriks Keputusan X (Konversi Skala Ordinal 1 &ndash; 5) &amp; Nilai Pembagi MAX / MIN</h6>
                    <small class="text-muted">Seluruh nilai konversi &ge; 1 sehingga bebas dari kesalahan pembagian nol (<em>division by zero</em>) pada atribut Cost.</small>
                </div>
                <div class="table-responsive">
                    <table id="dtTabKonversi" class="table table-bordered table-corporate table-matrix align-middle w-100">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Karyawan</th>
                            <th>Divisi</th>
                            <?php foreach ($kriteriaList as $k): ?>
                                <th class="text-center" title="<?= e($k['nama_kriteria']) ?>">
                                    <?= e($k['id_kriteria']) ?>
                                    <div style="font-size:0.64rem;" class="<?= $k['sifat'] === 'Benefit' ? 'text-benefit' : 'text-cost' ?>"><?= e($k['sifat']) ?></div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($karyawanList as $kar): ?>
                            <?php $idKar = (string) $kar['id_karyawan']; ?>
                            <tr>
                                <td><span class="id-mono"><?= e($idKar) ?></span></td>
                                <td class="fw-medium text-navy"><?= e($kar['nama_karyawan']) ?></td>
                                <td class="small text-muted"><?= e($kar['nama_divisi']) ?></td>
                                <?php foreach ($kriteriaList as $k): ?>
                                    <td class="text-center fw-medium tabular-nums"><?= (int) $penilaianMap[$idKar][$k['id_kriteria']]['nilai_konversi'] ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                        <tr>
                            <th colspan="3" class="text-end text-navy small fw-semibold">NILAI PEMBAGI (MAX Benefit / MIN Cost):</th>
                            <?php foreach ($kriteriaList as $k): ?>
                                <?php $p = $pembagi[$k['id_kriteria']]; ?>
                                <th class="text-center tabular-nums">
                                    <span class="badge <?= $p['tipe'] === 'MAX' ? 'badge-benefit' : 'badge-cost' ?>">
                                        <?= e($p['tipe']) ?> = <?= (int) $p['nilai'] ?>
                                    </span>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- TAB 3: MATRIKS TERNORMALISASI R (100 x 10) -->
            <div class="tab-pane fade" id="tab-norm" role="tabpanel">
                <div class="mb-3">
                    <h6 class="fw-semibold text-navy mb-0">Tab 3 &mdash; Matriks Ternormalisasi R (r<sub>ij</sub>)</h6>
                    <small class="text-muted">Benefit: r<sub>ij</sub> = x<sub>ij</sub> / max(x<sub>ij</sub>) &nbsp;|&nbsp; Cost: r<sub>ij</sub> = min(x<sub>ij</sub>) / x<sub>ij</sub></small>
                </div>
                <div class="table-responsive">
                    <table id="dtTabNorm" class="table table-bordered table-corporate table-matrix align-middle w-100">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Karyawan</th>
                            <th>Divisi</th>
                            <?php foreach ($kriteriaList as $k): ?>
                                <th class="text-end" title="<?= e($k['nama_kriteria']) ?> | Bobot <?= e((string) $k['bobot']) ?>">
                                    <?= e($k['id_kriteria']) ?>
                                    <div style="font-size:0.64rem;" class="text-muted tabular-nums">w=<?= e(number_format((float) $k['bobot'], 2)) ?></div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($karyawanList as $kar): ?>
                            <?php $idKar = (string) $kar['id_karyawan']; ?>
                            <tr>
                                <td><span class="id-mono"><?= e($idKar) ?></span></td>
                                <td class="fw-medium text-navy"><?= e($kar['nama_karyawan']) ?></td>
                                <td class="small text-muted"><?= e($kar['nama_divisi']) ?></td>
                                <?php foreach ($kriteriaList as $k): ?>
                                    <td class="matrix-num"><?= e(number_format($matriksR[$idKar][$k['id_kriteria']], 4)) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                        <tr>
                            <th colspan="3" class="text-end text-navy small fw-semibold">BOBOT KRITERIA (w<sub>j</sub>):</th>
                            <?php foreach ($kriteriaList as $k): ?>
                                <th class="matrix-num text-navy fw-semibold"><?= e(number_format((float) $k['bobot'], 2)) ?></th>
                            <?php endforeach; ?>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const dtConfig = {
        language: window.SGM_DT_LANG,
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        scrollX: true
    };

    const tables = {};
    if (document.getElementById('dtTabHasil')) {
        tables.hasil = $('#dtTabHasil').DataTable({ ...dtConfig, order: [[0, 'asc']] });
    }
    if (document.getElementById('dtTabMentah')) {
        tables.mentah = $('#dtTabMentah').DataTable({ ...dtConfig, order: [[0, 'asc']] });
    }
    if (document.getElementById('dtTabKonversi')) {
        tables.konversi = $('#dtTabKonversi').DataTable({ ...dtConfig, order: [[0, 'asc']] });
    }
    if (document.getElementById('dtTabNorm')) {
        tables.norm = $('#dtTabNorm').DataTable({ ...dtConfig, order: [[0, 'asc']] });
    }

    // Sesuaikan lebar kolom DataTables saat berpindah tab Bootstrap
    document.querySelectorAll('#sawTabs button[data-bs-toggle="tab"]').forEach(tabBtn => {
        tabBtn.addEventListener('shown.bs.tab', function () {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        });
    });
});
</script>
HTML;

require dirname(__DIR__) . '/includes/footer.php';
