<?php
/**
 * Modul Penilaian Karyawan (Matriks Pivot 100 x 10, Modal Input/Edit, Download Template CSV & Import CSV)
 * RBAC: Admin HRD
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/saw_engine.php';

requireRole(['Admin HRD']);

$pdo = getPDO();
$selfUrl = appUrl('modules/penilaian.php');
$kriteriaList = getKriteriaTerurut($pdo);

$kriteriaMap = [];
foreach ($kriteriaList as $k) {
    $kriteriaMap[$k['id_kriteria']] = $k;
}

/**
 * Sanitasi nilai teks CSV untuk mencegah CSV Formula Injection (=, +, -, @).
 */
function sanitizeCsvCell(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
        return "'" . $value;
    }
    return $value;
}

// ----------------------------------------------------------------------------
// 1. DOWNLOAD TEMPLATE CSV (100 Karyawan beserta nilai saat ini)
// ----------------------------------------------------------------------------
if (isset($_GET['download_template']) && $_GET['download_template'] === '1') {
    $stmtKar = $pdo->query(
        'SELECT k.id_karyawan, k.nama_karyawan, d.nama_divisi
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         ORDER BY k.id_karyawan ASC'
    );
    $karRows = $stmtKar->fetchAll(PDO::FETCH_ASSOC);

    $stmtPen = $pdo->query('SELECT id_karyawan, id_kriteria, nilai_mentah FROM penilaian');
    $penMap = [];
    while ($p = $stmtPen->fetch(PDO::FETCH_ASSOC)) {
        $penMap[$p['id_karyawan']][$p['id_kriteria']] = number_format((float) $p['nilai_mentah'], 2, '.', '');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_penilaian_sgm_' . PERIODE_AKTIF . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'wb');
    // UTF-8 BOM agar Excel Windows membaca karakter dengan benar
    fwrite($out, "\xEF\xBB\xBF");

    $headerRow = ['id_karyawan', 'nama_karyawan', 'nama_divisi'];
    foreach ($kriteriaList as $k) {
        $headerRow[] = sanitizeCsvCell((string) $k['id_kriteria']);
    }
    fputcsv($out, $headerRow);

    foreach ($karRows as $kar) {
        $line = [
            sanitizeCsvCell((string) $kar['id_karyawan']),
            sanitizeCsvCell((string) $kar['nama_karyawan']),
            sanitizeCsvCell((string) $kar['nama_divisi']),
        ];
        foreach ($kriteriaList as $k) {
            $line[] = $penMap[$kar['id_karyawan']][$k['id_kriteria']] ?? '0.00';
        }
        fputcsv($out, $line);
    }

    fclose($out);
    exit;
}

// ----------------------------------------------------------------------------
// 2. HANDLE POST: SIMPAN NILAI PER KARYAWAN ATAU IMPORT CSV MASSAL
// ----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf($selfUrl);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_single') {
            $idKaryawan = trim((string) ($_POST['id_karyawan'] ?? ''));
            $nilaiInput = $_POST['nilai'] ?? [];

            if ($idKaryawan === '' || !is_array($nilaiInput)) {
                throw new InvalidArgumentException('Data karyawan atau nilai tidak valid.');
            }

            // Pastikan karyawan ada
            $cekKar = $pdo->prepare('SELECT nama_karyawan FROM karyawan WHERE id_karyawan = :id');
            $cekKar->execute([':id' => $idKaryawan]);
            $namaKaryawan = $cekKar->fetchColumn();
            if ($namaKaryawan === false) {
                throw new InvalidArgumentException("Karyawan {$idKaryawan} tidak ditemukan.");
            }

            $pdo->beginTransaction();
            $stmtUpsert = $pdo->prepare(
                'INSERT INTO penilaian (id_karyawan, id_kriteria, nilai_mentah, nilai_konversi)
                 VALUES (:id_karyawan, :id_kriteria, :nilai_mentah, :nilai_konversi)
                 ON DUPLICATE KEY UPDATE
                     nilai_mentah = VALUES(nilai_mentah),
                     nilai_konversi = VALUES(nilai_konversi)'
            );

            foreach ($kriteriaList as $k) {
                $idK = (string) $k['id_kriteria'];
                $rawStr = str_replace(',', '.', trim((string) ($nilaiInput[$idK] ?? '')));
                if ($rawStr === '' || !is_numeric($rawStr)) {
                    throw new InvalidArgumentException("Nilai kriteria {$idK} wajib berupa angka valid (0 - 100).");
                }
                $nilaiMentah = round((float) $rawStr, 2);
                if ($nilaiMentah < 0.0 || $nilaiMentah > 100.0) {
                    throw new InvalidArgumentException("Nilai kriteria {$idK} ({$nilaiMentah}) harus berada pada rentang 0.00 - 100.00.");
                }
                $nilaiKonversi = konversiSkala($nilaiMentah, (string) $k['sifat']);

                $stmtUpsert->execute([
                    ':id_karyawan'    => $idKaryawan,
                    ':id_kriteria'    => $idK,
                    ':nilai_mentah'   => number_format($nilaiMentah, 2, '.', ''),
                    ':nilai_konversi' => $nilaiKonversi,
                ]);
            }

            $pdo->commit();
            setFlash('success', "Penilaian 10 kriteria untuk {$idKaryawan} ({$namaKaryawan}) berhasil disimpan dan dikonversi otomatis ke skala 1-5.");
        } elseif ($action === 'import_csv') {
            if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file'])) {
                throw new InvalidArgumentException('File CSV tidak ditemukan pada unggahan.');
            }
            $uploadErr = (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE) {
                throw new InvalidArgumentException('Ukuran file CSV melebihi batas maksimal 2 MB.');
            }
            if ($uploadErr !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Gagal mengunggah file CSV (kode error: ' . $uploadErr . ').');
            }

            $maxCsvBytes = 2 * 1024 * 1024; // 2 MB
            $reportedSize = (int) ($_FILES['csv_file']['size'] ?? 0);
            if ($reportedSize <= 0 || $reportedSize > $maxCsvBytes) {
                throw new InvalidArgumentException('Ukuran file CSV tidak valid atau melebihi batas maksimal 2 MB.');
            }

            $origName = (string) ($_FILES['csv_file']['name'] ?? '');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext !== 'csv') {
                throw new InvalidArgumentException('Format file harus berupa .csv (Comma-Separated Values).');
            }

            $tmpPath = (string) ($_FILES['csv_file']['tmp_name'] ?? '');
            if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
                throw new InvalidArgumentException('File unggahan tidak valid.');
            }

            $actualSize = filesize($tmpPath);
            if ($actualSize === false || $actualSize <= 0 || $actualSize > $maxCsvBytes) {
                throw new InvalidArgumentException('Ukuran file CSV melebihi batas maksimal 2 MB.');
            }

            // Validasi MIME tipe file menggunakan finfo
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedMime = (string) $finfo->file($tmpPath);
            $allowedMimes = [
                'text/plain',
                'text/csv',
                'application/csv',
                'application/vnd.ms-excel',
                'text/x-csv',
                'application/x-csv',
                'text/comma-separated-values',
            ];
            if (!in_array($detectedMime, $allowedMimes, true)) {
                throw new InvalidArgumentException('Tipe file tidak diizinkan (' . $detectedMime . '). Unggah file CSV teks biasa yang valid.');
            }

            $handle = fopen($tmpPath, 'rb');
            if ($handle === false) {
                throw new RuntimeException('Tidak dapat membuka file CSV yang diunggah.');
            }

            // Deteksi & lewati UTF-8 BOM
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            // Deteksi pemisah koma atau titik koma (Excel regional Indonesia kadang memakai ';')
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                fclose($handle);
                throw new InvalidArgumentException('File CSV kosong.');
            }
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
            rewind($handle);
            $bomCheck = fread($handle, 3);
            if ($bomCheck !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            $header = fgetcsv($handle, 0, $delimiter);
            if (!is_array($header) || count($header) < 11) {
                fclose($handle);
                throw new InvalidArgumentException('Header CSV tidak sesuai. Gunakan format Template CSV yang tersedia.');
            }

            $headerIndex = [];
            foreach ($header as $idx => $colName) {
                $cleanCol = strtoupper(trim((string) $colName));
                $headerIndex[$cleanCol] = $idx;
            }

            if (!isset($headerIndex['ID_KARYAWAN'])) {
                fclose($handle);
                throw new InvalidArgumentException('Kolom wajib "id_karyawan" tidak ditemukan pada header CSV.');
            }
            foreach ($kriteriaList as $k) {
                $code = strtoupper((string) $k['id_kriteria']);
                if (!isset($headerIndex[$code])) {
                    fclose($handle);
                    throw new InvalidArgumentException("Kolom kriteria wajib \"{$code}\" tidak ditemukan pada header CSV.");
                }
            }

            // Daftar ID karyawan valid di database
            $validKarIds = array_flip(
                $pdo->query('SELECT id_karyawan FROM karyawan')->fetchAll(PDO::FETCH_COLUMN)
            );

            $recordsToSave = [];
            $lineNum = 1;

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $lineNum++;
                if (count($row) === 1 && trim((string) $row[0]) === '') {
                    continue;
                }

                $idKar = strtoupper(trim((string) ($row[$headerIndex['ID_KARYAWAN']] ?? '')));
                if ($idKar === '' || !isset($validKarIds[$idKar])) {
                    fclose($handle);
                    throw new InvalidArgumentException("Baris {$lineNum}: ID Karyawan '{$idKar}' tidak terdaftar di database.");
                }

                foreach ($kriteriaList as $k) {
                    $code = strtoupper((string) $k['id_kriteria']);
                    $rawVal = str_replace(',', '.', trim((string) ($row[$headerIndex[$code]] ?? '')));
                    if ($rawVal === '' || !is_numeric($rawVal)) {
                        fclose($handle);
                        throw new InvalidArgumentException("Baris {$lineNum} ({$idKar}): Nilai {$code} harus berupa angka (0 - 100).");
                    }
                    $numVal = round((float) $rawVal, 2);
                    if ($numVal < 0.0 || $numVal > 100.0) {
                        fclose($handle);
                        throw new InvalidArgumentException("Baris {$lineNum} ({$idKar}): Nilai {$code} ({$numVal}) di luar rentang 0.00 - 100.00.");
                    }

                    $recordsToSave[] = [
                        'id_karyawan'    => $idKar,
                        'id_kriteria'    => $k['id_kriteria'],
                        'nilai_mentah'   => number_format($numVal, 2, '.', ''),
                        'nilai_konversi' => konversiSkala($numVal, (string) $k['sifat']),
                    ];
                }
            }
            fclose($handle);

            if (empty($recordsToSave)) {
                throw new InvalidArgumentException('Tidak ada baris data yang valid untuk diimpor dari file CSV.');
            }

            // Simpan seluruh baris impor secara transaksional PDO
            $pdo->beginTransaction();
            $stmtUpsert = $pdo->prepare(
                'INSERT INTO penilaian (id_karyawan, id_kriteria, nilai_mentah, nilai_konversi)
                 VALUES (:id_karyawan, :id_kriteria, :nilai_mentah, :nilai_konversi)
                 ON DUPLICATE KEY UPDATE
                     nilai_mentah = VALUES(nilai_mentah),
                     nilai_konversi = VALUES(nilai_konversi)'
            );

            foreach ($recordsToSave as $rec) {
                $stmtUpsert->execute([
                    ':id_karyawan'    => $rec['id_karyawan'],
                    ':id_kriteria'    => $rec['id_kriteria'],
                    ':nilai_mentah'   => $rec['nilai_mentah'],
                    ':nilai_konversi' => $rec['nilai_konversi'],
                ]);
            }
            $pdo->commit();

            $jumlahKarImpor = (int) (count($recordsToSave) / count($kriteriaList));
            setFlash('success', "Import CSV berhasil! Sebanyak {$jumlahKarImpor} karyawan (" . count($recordsToSave) . " nilai penilaian) telah diperbarui dan dikonversi otomatis.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: ' . $selfUrl);
    exit;
}

// ----------------------------------------------------------------------------
// 3. LOAD DATA MATRIKS PIVOT 100 x 10
// ----------------------------------------------------------------------------
$divisiList = $pdo->query('SELECT id_divisi, nama_divisi FROM divisi ORDER BY id_divisi ASC')->fetchAll(PDO::FETCH_ASSOC);
$totalSemuaKaryawan = (int) $pdo->query('SELECT COUNT(*) FROM karyawan')->fetchColumn();
$filterDivisi = trim((string) ($_GET['divisi'] ?? ''));

if ($filterDivisi !== '') {
    $stmtKar = $pdo->prepare(
        'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         WHERE k.id_divisi = :divisi
         ORDER BY k.id_karyawan ASC'
    );
    $stmtKar->execute([':divisi' => $filterDivisi]);
    $karyawanList = $stmtKar->fetchAll(PDO::FETCH_ASSOC);
} else {
    $karyawanList = $pdo->query(
        'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         ORDER BY k.id_karyawan ASC'
    )->fetchAll(PDO::FETCH_ASSOC);
}

$stmtPen = $pdo->query('SELECT id_karyawan, id_kriteria, nilai_mentah, nilai_konversi FROM penilaian');
$penilaianMap = [];
while ($p = $stmtPen->fetch(PDO::FETCH_ASSOC)) {
    $penilaianMap[$p['id_karyawan']][$p['id_kriteria']] = [
        'nilai_mentah'   => (float) $p['nilai_mentah'],
        'nilai_konversi' => (int) $p['nilai_konversi'],
    ];
}

$pageTitle = 'Penilaian Kinerja Karyawan';
$activeMenu = 'penilaian';
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
    <div>
        <h5 class="fw-semibold text-navy mb-1">Matriks Penilaian Karyawan (<?= number_format($totalSemuaKaryawan) ?> &times; <?= count($kriteriaList) ?> Kriteria)</h5>
        <p class="text-muted small mb-0">Input nilai mentah (0&ndash;100) per karyawan atau impor massal via CSV. Skala ordinal (1&ndash;5) dihitung otomatis saat disimpan.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form method="GET" action="<?= e($selfUrl) ?>" class="d-flex align-items-center gap-2">
            <select name="divisi" class="form-select form-select-sm" style="min-width:210px;" onchange="this.form.submit()">
                <option value="">— Semua Divisi (<?= number_format($totalSemuaKaryawan) ?> Data) —</option>
                <?php foreach ($divisiList as $d): ?>
                    <option value="<?= e($d['id_divisi']) ?>" <?= $filterDivisi === $d['id_divisi'] ? 'selected' : '' ?>>
                        <?= e($d['id_divisi']) ?> - <?= e($d['nama_divisi']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <a href="<?= e($selfUrl) ?>?download_template=1" class="btn btn-outline-enterprise btn-sm">
            <i class="bi bi-download me-1"></i>Download Template CSV
        </a>
        <button type="button" class="btn btn-navy btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportCsv">
            <i class="bi bi-upload me-1"></i>Import CSV
        </button>
    </div>
</div>

<div class="card card-corporate">
    <div class="card-body">
        <div class="table-responsive">
            <table id="tablePenilaian" class="table table-bordered table-corporate table-matrix align-middle w-100">
                <thead>
                <tr>
                    <th>ID</th>
                    <th style="min-width:170px;">Nama Karyawan</th>
                    <th style="min-width:140px;">Divisi</th>
                    <?php foreach ($kriteriaList as $k): ?>
                        <th class="text-center" title="<?= e($k['nama_kriteria']) ?> (<?= e($k['sifat']) ?> | Bobot <?= e((string) $k['bobot']) ?>)">
                            <?= e($k['id_kriteria']) ?>
                            <div style="font-size:0.64rem;" class="<?= $k['sifat'] === 'Benefit' ? 'text-benefit' : 'text-cost' ?>">
                                <?= $k['sifat'] === 'Benefit' ? 'Benefit' : 'Cost' ?>
                            </div>
                        </th>
                    <?php endforeach; ?>
                    <th class="text-center">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($karyawanList as $kar): ?>
                    <?php
                    $idKar = (string) $kar['id_karyawan'];
                    $scoresForJson = [];
                    ?>
                    <tr>
                        <td><span class="id-mono"><?= e($idKar) ?></span></td>
                        <td class="fw-medium text-navy"><?= e($kar['nama_karyawan']) ?></td>
                        <td class="small text-muted"><?= e($kar['nama_divisi']) ?></td>
                        <?php foreach ($kriteriaList as $k): ?>
                            <?php
                            $idK = (string) $k['id_kriteria'];
                            $val = $penilaianMap[$idKar][$idK] ?? null;
                            $scoresForJson[$idK] = $val ? number_format($val['nilai_mentah'], 2, '.', '') : '';
                            ?>
                            <td class="text-end matrix-num">
                                <?php if ($val !== null): ?>
                                    <div class="fw-medium text-navy"><?= e(number_format($val['nilai_mentah'], 2)) ?></div>
                                    <div class="text-muted" style="font-size:0.68rem;">Skala <?= (int) $val['nilai_konversi'] ?></div>
                                <?php else: ?>
                                    <span class="small fw-medium text-cost">Kosong</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-outline-enterprise btn-edit-nilai"
                                    data-id="<?= e($idKar) ?>"
                                    data-nama="<?= e($kar['nama_karyawan']) ?>"
                                    data-divisi="<?= e($kar['nama_divisi']) ?>"
                                    data-scores="<?= e((string) json_encode($scoresForJson)) ?>"
                                    title="Input / Edit 10 Nilai Kriteria">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Input / Edit 10 Nilai Mentah per Karyawan -->
<div class="modal fade" id="modalEditNilai" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="<?= e($selfUrl) ?>" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_single">
            <input type="hidden" name="id_karyawan" id="nilai_id_karyawan">
            <div class="modal-header">
                <div>
                    <h6 class="modal-title fw-semibold mb-0">Input / Edit Penilaian Karyawan</h6>
                    <small class="text-muted" id="nilai_karyawan_label">—</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Masukkan nilai mentah pada rentang <strong>0.00 &ndash; 100.00</strong>. Nilai skala ordinal (1&ndash;5) dihitung otomatis berdasarkan sifat <em>Benefit</em> atau <em>Cost</em>.
                </p>
                <div class="row g-3">
                    <?php foreach ($kriteriaList as $k): ?>
                        <?php $idK = (string) $k['id_kriteria']; ?>
                        <div class="col-md-6">
                            <div class="p-2 border rounded h-100" style="background-color: #F8FAFC;">
                                <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                    <label for="input_<?= e($idK) ?>" class="form-label fw-medium small mb-0 text-navy">
                                        <span class="id-mono fw-semibold me-1"><?= e($idK) ?></span><?= e($k['nama_kriteria']) ?>
                                    </label>
                                    <span class="badge <?= $k['sifat'] === 'Benefit' ? 'badge-benefit' : 'badge-cost' ?>">
                                        <?= e($k['sifat']) ?>
                                    </span>
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="number" step="0.01" min="0" max="100"
                                           class="form-control tabular-nums nilai-mentah-input"
                                           id="input_<?= e($idK) ?>"
                                           name="nilai[<?= e($idK) ?>]"
                                           data-kriteria="<?= e($idK) ?>"
                                           data-sifat="<?= e($k['sifat']) ?>"
                                           required>
                                    <span class="input-group-text bg-white text-muted fw-medium tabular-nums" id="preview_<?= e($idK) ?>" style="min-width:85px;">Skala: -</span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-enterprise btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-save me-1"></i>Simpan 10 Nilai Penilaian</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import CSV -->
<div class="modal fade" id="modalImportCsv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="import_csv">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Import Penilaian Massal (CSV)</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Unggah file <code>.csv</code> sesuai format template (kolom wajib: <code>id_karyawan, C1, C2, ..., C10</code>, maksimal 2 MB). Seluruh angka divalidasi pada rentang <strong>0 &ndash; 100</strong> dalam transaksi PDO atomik.</p>
                <div class="mb-3">
                    <label for="csv_file" class="form-label fw-semibold small">Pilih File CSV</label>
                    <input type="file" class="form-control" id="csv_file" name="csv_file" accept=".csv,text/csv" required>
                </div>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    Jika terdapat 1 baris saja yang melanggar rentang 0&ndash;100 atau ID karyawan tidak valid, seluruh impor dibatalkan secara otomatis (rollback).
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-enterprise btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-upload me-1"></i>Proses Import CSV</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    $('#tablePenilaian').DataTable({
        language: window.SGM_DT_LANG,
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[0, 'asc']],
        scrollX: true,
        columnDefs: [{ orderable: false, targets: [-1] }]
    });

    function konversiPreview(val, sifat) {
        if (isNaN(val) || val < 0 || val > 100) return '-';
        if (sifat === 'Benefit') {
            if (val >= 90) return '5';
            if (val >= 80) return '4';
            if (val >= 70) return '3';
            if (val >= 60) return '2';
            return '1';
        } else {
            if (val <= 5) return '1';
            if (val <= 10) return '2';
            if (val <= 20) return '3';
            if (val <= 30) return '4';
            return '5';
        }
    }

    function updatePreviewInput(inp) {
        const val = parseFloat(inp.value);
        const skala = konversiPreview(val, inp.dataset.sifat);
        const target = document.getElementById('preview_' + inp.dataset.kriteria);
        if (target) {
            target.textContent = 'Skala: ' + skala;
        }
    }

    document.querySelectorAll('.nilai-mentah-input').forEach(inp => {
        inp.addEventListener('input', () => updatePreviewInput(inp));
    });

    const modalEl = document.getElementById('modalEditNilai');
    const modal = new bootstrap.Modal(modalEl);

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-nilai');
        if (!btn) return;
        document.getElementById('nilai_id_karyawan').value = btn.dataset.id;
        document.getElementById('nilai_karyawan_label').textContent = btn.dataset.id + ' — ' + btn.dataset.nama + ' (' + btn.dataset.divisi + ')';

        let scores = {};
        try {
            scores = JSON.parse(btn.dataset.scores || '{}');
        } catch (err) {
            scores = {};
        }

        document.querySelectorAll('.nilai-mentah-input').forEach(inp => {
            const k = inp.dataset.kriteria;
            inp.value = scores[k] !== undefined ? scores[k] : '';
            updatePreviewInput(inp);
        });

        modal.show();
    });
});
</script>
HTML;

require dirname(__DIR__) . '/includes/footer.php';
