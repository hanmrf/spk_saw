<?php
/**
 * Dashboard Eksekutif — SPK Pemilihan Best Employee Metode SAW
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/saw_engine.php';

requireLogin();

$pdo = getPDO();

// Statistik KPI Utama
$totalKaryawan = (int) $pdo->query('SELECT COUNT(*) FROM karyawan')->fetchColumn();
$totalDivisi   = (int) $pdo->query('SELECT COUNT(*) FROM divisi')->fetchColumn();
$totalKriteria = (int) $pdo->query('SELECT COUNT(*) FROM kriteria')->fetchColumn();
$totalPenilaian = (int) $pdo->query('SELECT COUNT(*) FROM penilaian')->fetchColumn();
$bobotCheck    = validasiBobot($pdo);

// Best Employee Terpilih (Peringkat 1)
$stmtBest = $pdo->query(
    "SELECT h.nilai_preferensi, h.peringkat, h.status, h.periode, h.updated_at,
            k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, d.nama_divisi,
            p.nama_lengkap AS diproses_oleh_nama
     FROM hasil_keputusan h
     INNER JOIN karyawan k ON k.id_karyawan = h.id_karyawan
     INNER JOIN divisi d ON d.id_divisi = k.id_divisi
     INNER JOIN pengguna p ON p.id_pengguna = h.diproses_oleh
     ORDER BY h.peringkat ASC
     LIMIT 1"
);
$bestEmployee = $stmtBest->fetch(PDO::FETCH_ASSOC) ?: null;

// Top 10 Karyawan Terbaik untuk Chart.js Horizontal Bar
$stmtTop10 = $pdo->query(
    "SELECT h.peringkat, h.nilai_preferensi, h.status, h.catatan_tiebreaker,
            k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, d.nama_divisi
     FROM hasil_keputusan h
     INNER JOIN karyawan k ON k.id_karyawan = h.id_karyawan
     INNER JOIN divisi d ON d.id_divisi = k.id_divisi
     ORDER BY h.peringkat ASC
     LIMIT 10"
);
$top10 = $stmtTop10->fetchAll(PDO::FETCH_ASSOC);

// Rata-rata Skor Preferensi per Divisi untuk Chart.js Bar Chart
$stmtDivAvg = $pdo->query(
    "SELECT d.id_divisi, d.nama_divisi,
            COUNT(k.id_karyawan) AS jumlah_karyawan,
            COALESCE(ROUND(AVG(h.nilai_preferensi), 4), 0) AS rata_preferensi,
            COALESCE(MAX(h.nilai_preferensi), 0) AS max_preferensi
     FROM divisi d
     LEFT JOIN karyawan k ON k.id_divisi = d.id_divisi
     LEFT JOIN hasil_keputusan h ON h.id_karyawan = k.id_karyawan
     GROUP BY d.id_divisi, d.nama_divisi
     ORDER BY rata_preferensi DESC, d.id_divisi ASC"
);
$divisiStats = $stmtDivAvg->fetchAll(PDO::FETCH_ASSOC);

$top10Labels = [];
$top10Scores = [];
foreach ($top10 as $row) {
    $top10Labels[] = '#' . $row['peringkat'] . ' ' . $row['nama_karyawan'] . ' (' . $row['id_karyawan'] . ')';
    $top10Scores[] = (float) $row['nilai_preferensi'];
}

$divLabels = [];
$divAvgScores = [];
$divCounts = [];
foreach ($divisiStats as $d) {
    $divLabels[] = $d['nama_divisi'];
    $divAvgScores[] = (float) $d['rata_preferensi'];
    $divCounts[] = (int) $d['jumlah_karyawan'];
}

$pageTitle = 'Dashboard Eksekutif';
$activeMenu = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card h-100">
            <div class="kpi-label">Total Karyawan</div>
            <div class="kpi-value"><?= number_format($totalKaryawan) ?></div>
            <div class="kpi-meta tabular-nums"><?= number_format($totalPenilaian) ?> data penilaian tercatat</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card h-100">
            <div class="kpi-label">Total Divisi</div>
            <div class="kpi-value"><?= number_format($totalDivisi) ?></div>
            <div class="kpi-meta">Unit kerja aktif perusahaan</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card h-100">
            <div class="kpi-label">Total Kriteria SAW</div>
            <div class="kpi-value"><?= number_format($totalKriteria) ?></div>
            <div class="kpi-meta tabular-nums <?= $bobotCheck['valid'] ? 'text-benefit' : 'text-cost' ?>">
                Total bobot: <strong><?= number_format($bobotCheck['total_bobot'], 2) ?></strong> (<?= number_format($bobotCheck['total_bobot'] * 100, 0) ?>%)
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card h-100">
            <div class="kpi-label">Best Employee Terpilih</div>
            <?php if ($bestEmployee !== null): ?>
                <div class="fw-bold text-navy fs-5 text-truncate" title="<?= e($bestEmployee['nama_karyawan']) ?>">
                    <?= e($bestEmployee['nama_karyawan']) ?>
                </div>
                <div class="kpi-meta text-truncate tabular-nums">
                    <span class="text-gold fw-semibold">V<sub>i</sub> = <?= e(number_format((float) $bestEmployee['nilai_preferensi'], 4)) ?></span>
                    &middot; <?= e($bestEmployee['nama_divisi']) ?>
                </div>
            <?php else: ?>
                <div class="fw-semibold text-muted fs-5">Belum Diproses</div>
                <div class="kpi-meta">Jalankan perhitungan SAW terlebih dahulu.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Banner Ringkasan Keputusan & Aksi Cepat -->
<?php if ($bestEmployee !== null): ?>
<div class="decision-banner p-3 p-md-4 mb-4 d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
    <div>
        <div class="kpi-label mb-1">Rekomendasi Keputusan SAW &middot; Periode <?= e($bestEmployee['periode']) ?></div>
        <div class="fw-semibold text-navy fs-6 mb-1">
            <?= e($bestEmployee['nama_karyawan']) ?>
            <span class="id-mono ms-1">(<?= e($bestEmployee['nik']) ?>)</span>
            <span class="text-muted fw-normal">&mdash; <?= e($bestEmployee['jabatan']) ?></span>
        </div>
        <div class="small text-muted tabular-nums">
            Divisi <?= e($bestEmployee['nama_divisi']) ?> &middot; Nilai Preferensi <strong class="text-navy"><?= e(number_format((float) $bestEmployee['nilai_preferensi'], 4)) ?></strong>
            &middot; Diproses oleh <?= e($bestEmployee['diproses_oleh_nama']) ?> (<?= e(date('d/m/Y H:i', strtotime((string) $bestEmployee['updated_at']))) ?>)
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 flex-shrink-0">
        <a href="<?= e(appUrl('modules/proses_saw.php')) ?>" class="btn btn-navy btn-sm">
            <i class="bi bi-calculator me-1"></i>Lihat 4 Matriks SAW
        </a>
        <a href="<?= e(appUrl('modules/cetak_laporan.php?jenis=keputusan')) ?>" target="_blank" class="btn btn-outline-enterprise btn-sm">
            <i class="bi bi-printer me-1"></i>Cetak SK Best Employee
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Grafik Chart.js -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card card-corporate h-100">
            <div class="card-header py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="fw-semibold text-navy mb-0">Top 10 Karyawan Terbaik (Nilai Preferensi V<sub>i</sub>)</h6>
                    <small class="text-muted">Peringkat tertinggi berdasarkan metode Simple Additive Weighting</small>
                </div>
                <span class="small text-muted fw-medium tabular-nums">Top 10</span>
            </div>
            <div class="card-body">
                <?php if (!empty($top10)): ?>
                    <div style="position: relative; height: 340px;">
                        <canvas id="chartTop10"></canvas>
                    </div>
                <?php else: ?>
                    <div class="text-center text-muted py-5">Belum ada hasil perhitungan SAW untuk ditampilkan.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-corporate h-100">
            <div class="card-header py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="fw-semibold text-navy mb-0">Rata-rata Skor V<sub>i</sub> per Divisi</h6>
                    <small class="text-muted">Perbandingan kinerja agregat <?= number_format($totalDivisi) ?> divisi operasional</small>
                </div>
                <span class="small text-muted fw-medium tabular-nums"><?= number_format($totalDivisi) ?> Divisi</span>
            </div>
            <div class="card-body">
                <?php if (!empty($divisiStats)): ?>
                    <div style="position: relative; height: 340px;">
                        <canvas id="chartDivisi"></canvas>
                    </div>
                <?php else: ?>
                    <div class="text-center text-muted py-5">Belum ada data divisi.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Ringkasan Top 5 & Statistik Divisi -->
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card card-corporate">
            <div class="card-header py-3 d-flex align-items-center justify-content-between">
                <h6 class="fw-semibold text-navy mb-0">Ringkasan 5 Besar Kandidat Terbaik</h6>
                <a href="<?= e(appUrl('modules/proses_saw.php')) ?>" class="btn btn-outline-enterprise btn-sm">Lihat Semua <?= number_format($totalKaryawan) ?> Peringkat</a>
            </div>
            <div class="table-responsive">
                <table class="table table-corporate align-middle mb-0">
                    <thead>
                    <tr>
                        <th class="text-center" style="width:65px;">Rank</th>
                        <th>Karyawan</th>
                        <th>Divisi</th>
                        <th class="text-end">Nilai V<sub>i</sub></th>
                        <th class="text-center">Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (array_slice($top10, 0, 5) as $r): ?>
                        <?php $isFirst = ((int) $r['peringkat'] === 1); ?>
                        <tr class="<?= $isFirst ? 'row-best-employee' : '' ?>">
                            <td class="text-center tabular-nums <?= $isFirst ? 'fw-bold text-gold' : 'fw-medium text-muted' ?>">
                                #<?= (int) $r['peringkat'] ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-navy"><?= e($r['nama_karyawan']) ?></div>
                                <div class="small text-muted"><span class="id-mono"><?= e($r['id_karyawan']) ?></span> &middot; <?= e($r['jabatan']) ?></div>
                            </td>
                            <td class="small text-muted"><?= e($r['nama_divisi']) ?></td>
                            <td class="text-end fw-semibold matrix-num text-navy"><?= e(number_format((float) $r['nilai_preferensi'], 4)) ?></td>
                            <td class="text-center">
                                <?php if ($r['status'] === 'Best Employee'): ?>
                                    <span class="badge badge-best-employee">Best Employee</span>
                                <?php else: ?>
                                    <span class="small text-muted">Kandidat</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($top10)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data hasil perhitungan SAW.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-corporate">
            <div class="card-header py-3">
                <h6 class="fw-semibold text-navy mb-0">Rekapitulasi Skor per Divisi</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-corporate align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Divisi</th>
                        <th class="text-end">Karyawan</th>
                        <th class="text-end">Rata-rata V<sub>i</sub></th>
                        <th class="text-end">Tertinggi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($divisiStats as $d): ?>
                        <tr>
                            <td>
                                <div class="fw-medium text-navy small"><?= e($d['nama_divisi']) ?></div>
                                <div class="id-mono" style="font-size:0.72rem;"><?= e($d['id_divisi']) ?></div>
                            </td>
                            <td class="text-end tabular-nums text-muted"><?= (int) $d['jumlah_karyawan'] ?></td>
                            <td class="text-end fw-semibold matrix-num text-navy"><?= e(number_format((float) $d['rata_preferensi'], 4)) ?></td>
                            <td class="text-end fw-medium matrix-num text-benefit"><?= e(number_format((float) $d['max_preferensi'], 4)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$top10LabelsJson = json_encode($top10Labels, $jsonFlags);
$top10ScoresJson = json_encode($top10Scores, $jsonFlags);
$divLabelsJson   = json_encode($divLabels, $jsonFlags);
$divAvgJson      = json_encode($divAvgScores, $jsonFlags);
$divCountsJson   = json_encode($divCounts, $jsonFlags);

$extraScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
    const top10Ctx = document.getElementById('chartTop10');
    if (top10Ctx) {
        const labels = {$top10LabelsJson};
        const scores = {$top10ScoresJson};
        const colors = scores.map((_, idx) => idx === 0 ? '#0F2942' : (idx < 3 ? '#334155' : '#94A3B8'));

        new Chart(top10Ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Nilai Preferensi (V_i)',
                    data: scores,
                    backgroundColor: colors,
                    borderRadius: 4,
                    maxBarThickness: 22
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ' Nilai Preferensi: ' + Number(ctx.raw).toFixed(4)
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: false,
                        min: Math.max(0, Math.floor((Math.min(...scores) - 0.05) * 10) / 10),
                        max: 1.0,
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B', font: { size: 11 } }
                    },
                    y: {
                        grid: { display: false },
                        ticks: { color: '#334155', font: { size: 11 } }
                    }
                }
            }
        });
    }

    const divCtx = document.getElementById('chartDivisi');
    if (divCtx) {
        const dLabels = {$divLabelsJson};
        const dScores = {$divAvgJson};
        const dCounts = {$divCountsJson};
        const maxDivScore = dScores.length > 0 ? Math.max(...dScores) : 0;
        const divColors = dScores.map(val => (maxDivScore > 0 && val === maxDivScore) ? '#0F2942' : '#94A3B8');

        new Chart(divCtx, {
            type: 'bar',
            data: {
                labels: dLabels.map(l => l.length > 20 ? l.slice(0, 18) + '…' : l),
                datasets: [{
                    label: 'Rata-rata Nilai Preferensi',
                    data: dScores,
                    backgroundColor: divColors,
                    borderRadius: 4,
                    maxBarThickness: 36
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            title: (items) => dLabels[items[0].dataIndex],
                            label: (ctx) => [
                                ' Rata-rata V_i: ' + Number(ctx.raw).toFixed(4),
                                ' Jumlah Karyawan: ' + dCounts[ctx.dataIndex] + ' orang'
                            ]
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        min: 0,
                        max: 1.0,
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B', font: { size: 11 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#334155', font: { size: 11 } }
                    }
                }
            }
        });
    }
});
</script>
HTML;

require __DIR__ . '/includes/footer.php';
