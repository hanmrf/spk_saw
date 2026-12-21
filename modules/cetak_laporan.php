<?php
/**
 * Generator Cetak Resmi 4 Jenis Laporan & SK Best Employee (Layout A4 Print / Save as PDF)
 * Dilengkapi Kop Surat PT. SOLUSI GLOBAL MANAJEMEN, Tanggal Bahasa Indonesia,
 * serta Blok Tanda Tangan Direktur & Manager HRD.
 *
 * Jenis Laporan (?jenis=):
 *   1. karyawan  -> Laporan Data Karyawan (100 Data / per Divisi)
 *   2. divisi    -> Laporan Data Divisi
 *   3. kriteria  -> Laporan Data Kriteria & Bobot SAW
 *   4. keputusan -> Laporan Hasil Keputusan & SK Penetapan Best Employee (Top 5 + Lampiran Lengkap)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/saw_engine.php';

requireLogin();

$pdo = getPDO();
$jenis = strtolower(trim((string) ($_GET['jenis'] ?? 'keputusan')));
$allowedJenis = ['karyawan', 'divisi', 'kriteria', 'keputusan'];
if (!in_array($jenis, $allowedJenis, true)) {
    $jenis = 'keputusan';
}

// Nama penandatangan resmi pada Surat Keputusan & Laporan
$namaDirektur = defined('COMPANY_DIRECTOR') ? COMPANY_DIRECTOR : 'Aris Aviantara, S.H., S.E., Ak., M.Ak.';
$namaHrd      = (string) ($pdo->query("SELECT nama_lengkap FROM pengguna WHERE peran = 'Admin HRD' ORDER BY id_pengguna ASC LIMIT 1")->fetchColumn() ?: 'Sari Wulandari, S.Psi.');

$tanggalCetak = tanggalIndonesia();
$nomorSurat = '';
$judulLaporan = '';
$subJudulLaporan = '';

// Siapkan data berdasarkan jenis laporan
$dataKaryawan = [];
$dataDivisi = [];
$dataKriteria = [];
$dataHasil = [];
$filterDivisiNama = null;

if ($jenis === 'karyawan') {
    $filterDiv = trim((string) ($_GET['divisi'] ?? ''));
    if ($filterDiv !== '') {
        $stmtDiv = $pdo->prepare('SELECT nama_divisi FROM divisi WHERE id_divisi = :id');
        $stmtDiv->execute([':id' => $filterDiv]);
        $filterDivisiNama = $stmtDiv->fetchColumn() ?: null;

        $stmt = $pdo->prepare(
            'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi
             FROM karyawan k
             INNER JOIN divisi d ON d.id_divisi = k.id_divisi
             WHERE k.id_divisi = :divisi
             ORDER BY k.id_karyawan ASC'
        );
        $stmt->execute([':divisi' => $filterDiv]);
        $dataKaryawan = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $dataKaryawan = $pdo->query(
            'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi
             FROM karyawan k
             INNER JOIN divisi d ON d.id_divisi = k.id_divisi
             ORDER BY k.id_karyawan ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    $judulLaporan = 'LAPORAN DATA KARYAWAN';
    $subJudulLaporan = $filterDivisiNama
        ? 'Divisi: ' . $filterDivisiNama . ' (' . count($dataKaryawan) . ' Karyawan)'
        : 'Seluruh Divisi Operasional (' . count($dataKaryawan) . ' Karyawan) — Periode ' . PERIODE_AKTIF;
    $nomorSurat = 'Nomor: 014/HRD-SGM/LAP-KYW/' . PERIODE_AKTIF;
} elseif ($jenis === 'divisi') {
    $dataDivisi = $pdo->query(
        'SELECT d.id_divisi, d.nama_divisi, d.nama_manajer,
                COUNT(k.id_karyawan) AS jumlah_karyawan,
                COALESCE(ROUND(AVG(h.nilai_preferensi), 4), 0) AS rata_preferensi,
                COALESCE(MAX(h.nilai_preferensi), 0) AS max_preferensi
         FROM divisi d
         LEFT JOIN karyawan k ON k.id_divisi = d.id_divisi
         LEFT JOIN hasil_keputusan h ON h.id_karyawan = k.id_karyawan
         GROUP BY d.id_divisi, d.nama_divisi, d.nama_manajer
         ORDER BY d.id_divisi ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $judulLaporan = 'LAPORAN DATA DIVISI & REKAPITULASI KINERJA';
    $subJudulLaporan = 'Unit Kerja Aktif PT. Solusi Global Manajemen — Periode ' . PERIODE_AKTIF;
    $nomorSurat = 'Nomor: 015/HRD-SGM/LAP-DIV/' . PERIODE_AKTIF;
} elseif ($jenis === 'kriteria') {
    $dataKriteria = getKriteriaTerurut($pdo);
    $judulLaporan = 'LAPORAN KRITERIA & BOBOT PENILAIAN METODE SAW';
    $subJudulLaporan = 'Standar Evaluasi Best Employee (10 Kriteria Objektif) — Periode ' . PERIODE_AKTIF;
    $nomorSurat = 'Nomor: 016/HRD-SGM/LAP-KRT/' . PERIODE_AKTIF;
} else {
    $dataHasil = $pdo->query(
        'SELECT h.peringkat, h.nilai_preferensi, h.status, h.catatan_tiebreaker, h.periode, h.updated_at,
                k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, d.nama_divisi
         FROM hasil_keputusan h
         INNER JOIN karyawan k ON k.id_karyawan = h.id_karyawan
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         ORDER BY h.peringkat ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $judulLaporan = 'SURAT KEPUTUSAN & LAPORAN HASIL PENETAPAN BEST EMPLOYEE';
    $subJudulLaporan = 'Metode Simple Additive Weighting (SAW) — Periode Penilaian Tahun ' . PERIODE_AKTIF;
    $nomorSurat = 'Nomor: SK-001/DIR-SGM/BE/' . PERIODE_AKTIF;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judulLaporan) ?> — <?= e(COMPANY_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 15mm 16mm 15mm;
        }
        body {
            font-family: 'Times New Roman', Georgia, serif;
            color: #111827;
            background-color: #E5E7EB;
            font-size: 11pt;
            line-height: 1.45;
        }
        .print-toolbar {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #0F2942;
            color: #fff;
            padding: 0.75rem 1.25rem;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }
        .sheet-a4 {
            background: #FFFFFF;
            width: 210mm;
            min-height: 297mm;
            margin: 18px auto 32px;
            padding: 16mm 16mm 18mm;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.14);
        }
        .kop-surat {
            display: flex;
            align-items: center;
            gap: 16px;
            padding-bottom: 10px;
            border-bottom: 3.5px double #0F2942;
            margin-bottom: 18px;
        }
        .kop-logo-img {
            height: 48px;
            width: auto;
            max-width: 195px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .kop-text {
            flex: 1;
            text-align: center;
        }
        .kop-company {
            font-size: 16pt;
            font-weight: 700;
            color: #0F2942;
            letter-spacing: 0.6px;
            margin: 0;
        }
        .kop-tagline {
            font-size: 9.5pt;
            font-style: italic;
            color: #374151;
            margin: 1px 0 3px;
        }
        .kop-address {
            font-size: 8.5pt;
            color: #4B5563;
            margin: 0;
        }
        .doc-header {
            text-align: center;
            margin-bottom: 16px;
        }
        .doc-title {
            font-size: 13pt;
            font-weight: 700;
            text-decoration: underline;
            margin: 0;
            color: #0F2942;
        }
        .doc-number {
            font-size: 10pt;
            margin-top: 3px;
        }
        .doc-subtitle {
            font-size: 10pt;
            color: #374151;
            margin-top: 2px;
        }
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.2pt;
            margin-bottom: 14px;
        }
        table.report-table th,
        table.report-table td {
            border: 1px solid #374151;
            padding: 4px 6px;
            vertical-align: middle;
        }
        table.report-table thead th {
            background-color: #0F2942 !important;
            color: #FFFFFF !important;
            font-weight: 700;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        table.report-table tbody tr:nth-child(even) {
            background-color: #F8FAFC;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .winner-box {
            border: 2px solid #0F2942;
            background-color: #FFFBEB;
            padding: 12px 16px;
            border-radius: 6px;
            margin: 12px 0 16px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .signature-block {
            margin-top: 28px;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .page-break {
            margin-top: 48px;
            margin-bottom: 36px;
            border-top: 2px dashed #CBD5E1;
            page-break-before: always;
            break-before: page;
        }
        @media print {
            body {
                background: #FFFFFF;
                margin: 0;
            }
            .print-toolbar {
                display: none !important;
            }
            .sheet-a4 {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
            .page-break {
                margin: 0;
                border-top: none;
                page-break-before: always;
                break-before: page;
            }
        }
    </style>
</head>
<body>

<div class="print-toolbar d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-3">
        <span class="fw-bold"><i class="bi bi-file-earmark-text me-2"></i>Pratinjau Cetak Resmi (A4)</span>
        <span class="badge bg-success bg-opacity-25 text-white border border-success border-opacity-50"><?= e($judulLaporan) ?></span>
    </div>
    <div class="d-flex gap-2">
        <button type="button" onclick="window.print()" class="btn btn-success btn-sm fw-semibold">
            <i class="bi bi-printer-fill me-1"></i>Cetak / Simpan sebagai PDF
        </button>
        <a href="<?= e(appUrl('modules/laporan.php')) ?>" class="btn btn-outline-light btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali
        </a>
    </div>
</div>

<div class="sheet-a4">
    <!-- KOP SURAT RESMI -->
    <div class="kop-surat">
        <img src="<?= e(appUrl('assets/img/logo_sigma.png')) ?>" alt="Logo <?= e(COMPANY_NAME) ?>" class="kop-logo-img">
        <div class="kop-text">
            <h1 class="kop-company"><?= e(COMPANY_NAME) ?></h1>
            <p class="kop-tagline">Konsultan Manajemen, Solusi Bisnis &amp; Pengembangan Sumber Daya Manusia</p>
            <p class="kop-address"><?= e(COMPANY_ADDRESS) ?><br><?= e(COMPANY_CONTACT) ?></p>
        </div>
    </div>

    <!-- JUDUL DOKUMEN -->
    <div class="doc-header">
        <h2 class="doc-title"><?= e($judulLaporan) ?></h2>
        <div class="doc-number"><?= e($nomorSurat) ?></div>
        <div class="doc-subtitle"><?= e($subJudulLaporan) ?></div>
    </div>

    <!-- KONTEN BERDASARKAN JENIS LAPORAN -->
    <?php if ($jenis === 'karyawan'): ?>
        <p style="text-align: justify;">
            Berikut adalah daftar resmi karyawan <strong><?= e(COMPANY_NAME) ?></strong> yang tercatat dalam Sistem Pendukung Keputusan (SPK) Pemilihan <em>Best Employee</em> periode <?= e(PERIODE_AKTIF) ?>:
        </p>
        <table class="report-table">
            <thead>
            <tr>
                <th style="width:36px;">No</th>
                <th style="width:72px;">ID</th>
                <th style="width:105px;">NIK</th>
                <th>Nama Lengkap Karyawan</th>
                <th>Jabatan</th>
                <th>Divisi</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($dataKaryawan as $idx => $kar): ?>
                <tr>
                    <td class="text-center"><?= $idx + 1 ?></td>
                    <td class="text-center"><?= e($kar['id_karyawan']) ?></td>
                    <td class="text-center"><?= e($kar['nik']) ?></td>
                    <td><?= e($kar['nama_karyawan']) ?></td>
                    <td><?= e($kar['jabatan']) ?></td>
                    <td><?= e($kar['nama_divisi']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="small"><strong>Total Data Karyawan:</strong> <?= count($dataKaryawan) ?> orang.</p>

    <?php elseif ($jenis === 'divisi'): ?>
        <p style="text-align: justify;">
            Berikut adalah rekapitulasi struktur divisi operasional <strong><?= e(COMPANY_NAME) ?></strong> beserta jumlah personel dan capaian nilai preferensi SAW periode <?= e(PERIODE_AKTIF) ?>:
        </p>
        <table class="report-table">
            <thead>
            <tr>
                <th style="width:36px;">No</th>
                <th style="width:75px;">Kode</th>
                <th>Nama Divisi</th>
                <th>Nama Manajer</th>
                <th style="width:80px;">Jumlah Karyawan</th>
                <th style="width:95px;">Rata-rata V<sub>i</sub></th>
                <th style="width:95px;">V<sub>i</sub> Tertinggi</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $totalPersonel = 0;
            foreach ($dataDivisi as $idx => $d):
                $totalPersonel += (int) $d['jumlah_karyawan'];
            ?>
                <tr>
                    <td class="text-center"><?= $idx + 1 ?></td>
                    <td class="text-center"><?= e($d['id_divisi']) ?></td>
                    <td><strong><?= e($d['nama_divisi']) ?></strong></td>
                    <td><?= e($d['nama_manajer']) ?></td>
                    <td class="text-center"><?= (int) $d['jumlah_karyawan'] ?> orang</td>
                    <td class="text-end"><?= e(number_format((float) $d['rata_preferensi'], 4)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $d['max_preferensi'], 4)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <th colspan="4" class="text-end">TOTAL KESELURUHAN</th>
                <th class="text-center"><?= $totalPersonel ?> orang</th>
                <th colspan="2" class="text-center"><?= count($dataDivisi) ?> Divisi Aktif</th>
            </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'kriteria'): ?>
        <p style="text-align: justify;">
            Penilaian <em>Best Employee</em> di lingkungan <strong><?= e(COMPANY_NAME) ?></strong> mengacu pada 10 kriteria objektif dengan total bobot 1.00 (100%) menggunakan metode <em>Simple Additive Weighting (SAW)</em>:
        </p>
        <table class="report-table">
            <thead>
            <tr>
                <th style="width:36px;">No</th>
                <th style="width:55px;">Kode</th>
                <th style="width:190px;">Nama Kriteria</th>
                <th style="width:70px;">Sifat</th>
                <th style="width:65px;">Bobot</th>
                <th>Keterangan / Indikator Penilaian</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $sumBobot = 0.0;
            foreach ($dataKriteria as $idx => $k):
                $sumBobot += (float) $k['bobot'];
            ?>
                <tr>
                    <td class="text-center"><?= $idx + 1 ?></td>
                    <td class="text-center"><strong><?= e($k['id_kriteria']) ?></strong></td>
                    <td><?= e($k['nama_kriteria']) ?></td>
                    <td class="text-center"><?= e($k['sifat']) ?></td>
                    <td class="text-end"><?= e(number_format((float) $k['bobot'], 2)) ?></td>
                    <td><?= e($k['keterangan']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <th colspan="4" class="text-end">TOTAL BOBOT PREFERENSI</th>
                <th class="text-end"><?= e(number_format($sumBobot, 2)) ?></th>
                <th>100% (Valid Sesuai Ketentuan SAW)</th>
            </tr>
            </tfoot>
        </table>

        <h6 style="font-weight:700; margin-top:16px; color:#0F2942;">Lampiran Rubrik Konversi Nilai Mentah (0&ndash;100) ke Skala Ordinal (1&ndash;5)</h6>
        <div class="row g-3">
            <div class="col-6">
                <table class="report-table">
                    <thead><tr><th colspan="3">Atribut Benefit (C1, C2, C3, C5&ndash;C9)</th></tr><tr><th>Nilai Mentah</th><th>Skala</th><th>Kategori</th></tr></thead>
                    <tbody>
                    <tr><td>90.00 &ndash; 100.00</td><td class="text-center">5</td><td>Sangat Baik</td></tr>
                    <tr><td>80.00 &ndash; 89.99</td><td class="text-center">4</td><td>Baik</td></tr>
                    <tr><td>70.00 &ndash; 79.99</td><td class="text-center">3</td><td>Cukup</td></tr>
                    <tr><td>60.00 &ndash; 69.99</td><td class="text-center">2</td><td>Kurang</td></tr>
                    <tr><td>&lt; 60.00</td><td class="text-center">1</td><td>Sangat Kurang</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="col-6">
                <table class="report-table">
                    <thead><tr><th colspan="3">Atribut Cost (C4 &amp; C10)</th></tr><tr><th>Nilai Penalti/Error</th><th>Skala</th><th>Kategori</th></tr></thead>
                    <tbody>
                    <tr><td>0.00 &ndash; 5.00</td><td class="text-center">1</td><td>Sangat Rendah (Terbaik)</td></tr>
                    <tr><td>5.01 &ndash; 10.00</td><td class="text-center">2</td><td>Rendah</td></tr>
                    <tr><td>10.01 &ndash; 20.00</td><td class="text-center">3</td><td>Sedang</td></tr>
                    <tr><td>20.01 &ndash; 30.00</td><td class="text-center">4</td><td>Tinggi</td></tr>
                    <tr><td>&gt; 30.00</td><td class="text-center">5</td><td>Sangat Tinggi (Terburuk)</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    <?php else: /* KEPUTUSAN & SK BEST EMPLOYEE */ ?>
        <?php $winner = $dataHasil[0] ?? null; ?>
        <?php if ($winner !== null): ?>
            <p style="text-align: justify;">
                Berdasarkan hasil evaluasi kinerja objektif seluruh karyawan (<strong><?= count($dataHasil) ?> kandidat</strong>) lintas 6 divisi di lingkungan <strong><?= e(COMPANY_NAME) ?></strong> periode <?= e(PERIODE_AKTIF) ?> menggunakan metode <em>Simple Additive Weighting (SAW)</em> terhadap 10 kriteria terukur, Direksi bersama Manajemen SDM dengan ini memutuskan dan menetapkan:
            </p>

            <div class="winner-box">
                <div style="text-align:center; font-weight:700; color:#0F2942; font-size:11.5pt; margin-bottom:8px;">
                    KARYAWAN TERBAIK (BEST EMPLOYEE) PERIODE <?= e($winner['periode']) ?>
                </div>
                <table style="width:100%; font-size:10.5pt;">
                    <tr><td style="width:185px;"><strong>Nama Karyawan</strong></td><td style="width:15px;">:</td><td><strong><?= e($winner['nama_karyawan']) ?></strong></td></tr>
                    <tr><td><strong>ID / NIK</strong></td><td>:</td><td><?= e($winner['id_karyawan']) ?> / <?= e($winner['nik']) ?></td></tr>
                    <tr><td><strong>Jabatan</strong></td><td>:</td><td><?= e($winner['jabatan']) ?></td></tr>
                    <tr><td><strong>Divisi</strong></td><td>:</td><td><?= e($winner['nama_divisi']) ?></td></tr>
                    <tr><td><strong>Nilai Preferensi (V<sub>i</sub>)</strong></td><td>:</td><td><strong><?= e(number_format((float) $winner['nilai_preferensi'], 4)) ?></strong> (Peringkat #1 dari <?= count($dataHasil) ?> Karyawan)</td></tr>
                    <tr><td><strong>Status Penetapan</strong></td><td>:</td><td><strong>BEST EMPLOYEE TERPILIH</strong></td></tr>
                </table>
            </div>

            <h6 style="font-weight:700; color:#0F2942; margin-bottom:6px;">A. Ringkasan 5 Besar Kandidat Terbaik (Top 5 Best Employee)</h6>
            <table class="report-table">
                <thead>
                <tr>
                    <th style="width:55px;">Rank</th>
                    <th style="width:72px;">ID</th>
                    <th style="width:100px;">NIK</th>
                    <th>Nama Karyawan</th>
                    <th>Jabatan</th>
                    <th>Divisi</th>
                    <th style="width:78px;">Nilai V<sub>i</sub></th>
                    <th style="width:95px;">Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach (array_slice($dataHasil, 0, 5) as $r): ?>
                    <tr <?= (int) $r['peringkat'] === 1 ? 'style="background-color:#FEF3C7;font-weight:700;"' : '' ?>>
                        <td class="text-center">#<?= (int) $r['peringkat'] ?></td>
                        <td class="text-center"><?= e($r['id_karyawan']) ?></td>
                        <td class="text-center"><?= e($r['nik']) ?></td>
                        <td><?= e($r['nama_karyawan']) ?></td>
                        <td><?= e($r['jabatan']) ?></td>
                        <td><?= e($r['nama_divisi']) ?></td>
                        <td class="text-end"><?= e(number_format((float) $r['nilai_preferensi'], 4)) ?></td>
                        <td class="text-center"><?= e($r['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <p style="text-align: justify; font-size: 10pt;">
                Demikian Surat Keputusan ini ditetapkan untuk dipergunakan sebagaimana mestinya. Daftar peringkat lengkap seluruh <?= count($dataHasil) ?> karyawan terlampir pada halaman berikut sebagai bagian tidak terpisahkan dari keputusan ini.
            </p>

            <!-- Tanda Tangan Utama di Halaman 1 SK -->
            <div class="signature-block">
                <div class="row text-center">
                    <div class="col-6">
                        <p class="mb-1">Mengetahui / Diusulkan Oleh,</p>
                        <p class="fw-bold mb-5">Manager HRD</p>
                        <div style="height: 28px;"></div>
                        <p class="fw-bold text-decoration-underline mb-0"><?= e($namaHrd) ?></p>
                        <p class="small text-muted mb-0">Divisi Sumber Daya Manusia</p>
                    </div>
                    <div class="col-6">
                        <p class="mb-1">Ditetapkan di <?= e(COMPANY_CITY) ?>, <?= e($tanggalCetak) ?></p>
                        <p class="fw-bold mb-5">Direktur <?= e(COMPANY_NAME) ?></p>
                        <div style="height: 28px;"></div>
                        <p class="fw-bold text-decoration-underline mb-0"><?= e($namaDirektur) ?></p>
                        <p class="small text-muted mb-0">Direktur</p>
                    </div>
                </div>
            </div>

            <!-- LAMPIRAN PERINGKAT LENGKAP 1-100 -->
            <div class="page-break"></div>
            <div class="doc-header">
                <h2 class="doc-title" style="font-size:11.5pt;">LAMPIRAN: DAFTAR PERINGKAT LENGKAP HASIL PERHITUNGAN SAW (1 &ndash; <?= count($dataHasil) ?>)</h2>
                <div class="doc-subtitle"><?= e($nomorSurat) ?> &bull; <?= e(COMPANY_NAME) ?></div>
            </div>

            <table class="report-table" style="font-size:8.4pt;">
                <thead>
                <tr>
                    <th style="width:42px;">Rank</th>
                    <th style="width:62px;">ID</th>
                    <th>Nama Karyawan</th>
                    <th>Divisi</th>
                    <th style="width:68px;">Nilai V<sub>i</sub></th>
                    <th style="width:84px;">Status</th>
                    <th>Catatan Tie-Breaker</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($dataHasil as $r): ?>
                    <tr>
                        <td class="text-center"><?= (int) $r['peringkat'] ?></td>
                        <td class="text-center"><?= e($r['id_karyawan']) ?></td>
                        <td><?= e($r['nama_karyawan']) ?></td>
                        <td><?= e($r['nama_divisi']) ?></td>
                        <td class="text-end"><?= e(number_format((float) $r['nilai_preferensi'], 4)) ?></td>
                        <td class="text-center"><?= e($r['status']) ?></td>
                        <td><?= $r['catatan_tiebreaker'] !== null ? e($r['catatan_tiebreaker']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="alert alert-warning">Belum ada data hasil keputusan SAW yang tersimpan. Silakan jalankan perhitungan SAW terlebih dahulu.</div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Blok Tanda Tangan untuk Laporan 1, 2, 3 (dan Penutup Lampiran) -->
    <?php if ($jenis !== 'keputusan'): ?>
        <div class="signature-block">
            <div class="row text-center">
                <div class="col-6">
                    <p class="mb-1">Disiapkan Oleh,</p>
                    <p class="fw-bold mb-5">Manager HRD</p>
                    <div style="height: 28px;"></div>
                    <p class="fw-bold text-decoration-underline mb-0"><?= e($namaHrd) ?></p>
                    <p class="small text-muted mb-0">Divisi Sumber Daya Manusia</p>
                </div>
                <div class="col-6">
                    <p class="mb-1"><?= e(COMPANY_CITY) ?>, <?= e($tanggalCetak) ?></p>
                    <p class="fw-bold mb-5">Menyetujui, Direktur</p>
                    <div style="height: 28px;"></div>
                    <p class="fw-bold text-decoration-underline mb-0"><?= e($namaDirektur) ?></p>
                    <p class="small text-muted mb-0"><?= e(COMPANY_NAME) ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
