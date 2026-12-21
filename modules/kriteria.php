<?php
/**
 * Modul Manajemen Kriteria & Bobot SAW (RBAC: Admin HRD)
 * Validasi Keras: Total Bobot WAJIB = 1.00 di sisi Klien (JS) MAUPUN Server (PHP).
 * Menolak UPDATE ke database apabila total bobot != 1.00.
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/saw_engine.php';

requireRole(['Admin HRD']);

$pdo = getPDO();
$selfUrl = appUrl('modules/kriteria.php');

// Handle Bulk Update Kriteria & Bobot dengan Validasi Keras Server-Side
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf($selfUrl);

    try {
        $existing = getKriteriaTerurut($pdo);
        $postedKriteria = $_POST['kriteria'] ?? [];

        if (!is_array($postedKriteria) || count($postedKriteria) !== count($existing)) {
            throw new InvalidArgumentException('Data formulir kriteria tidak lengkap.');
        }

        $validated = [];
        $totalBobot = 0.0;

        foreach ($existing as $oldRow) {
            $idK = (string) $oldRow['id_kriteria'];
            if (!isset($postedKriteria[$idK]) || !is_array($postedKriteria[$idK])) {
                throw new InvalidArgumentException("Data kriteria {$idK} tidak ditemukan pada pengiriman.");
            }

            $item = $postedKriteria[$idK];
            $nama = trim((string) ($item['nama_kriteria'] ?? ''));
            $sifat = (string) ($item['sifat'] ?? '');
            $bobotRaw = str_replace(',', '.', trim((string) ($item['bobot'] ?? '')));
            $keterangan = trim((string) ($item['keterangan'] ?? ''));

            if ($nama === '' || $keterangan === '') {
                throw new InvalidArgumentException("Nama kriteria dan keterangan untuk {$idK} wajib diisi.");
            }
            if (!in_array($sifat, ['Benefit', 'Cost'], true)) {
                throw new InvalidArgumentException("Sifat kriteria {$idK} harus 'Benefit' atau 'Cost'.");
            }
            if (!is_numeric($bobotRaw)) {
                throw new InvalidArgumentException("Bobot kriteria {$idK} harus berupa angka desimal.");
            }

            $bobot = round((float) $bobotRaw, 2);
            if ($bobot <= 0.0 || $bobot >= 1.0) {
                throw new InvalidArgumentException("Bobot kriteria {$idK} harus berada di rentang 0.01 s.d. 0.99.");
            }

            $totalBobot += $bobot;
            $validated[$idK] = [
                'nama_kriteria' => $nama,
                'sifat'         => $sifat,
                'old_sifat'     => (string) $oldRow['sifat'],
                'bobot'         => $bobot,
                'keterangan'    => $keterangan,
            ];
        }

        $totalBobot = round($totalBobot, 4);

        // VALIDASI KERAS SERVER-SIDE: Tolak UPDATE jika total bobot != 1.00
        if (abs($totalBobot - 1.00) > 0.0001) {
            throw new RuntimeException(
                sprintf(
                    'PERUBAHAN DITOLAK! Total bobot yang dikirim adalah %.2f (%.0f%%). Sesuai aturan metode SAW, total bobot seluruh kriteria wajib tepat 1.00 (100%%). Database tidak diubah.',
                    $totalBobot,
                    $totalBobot * 100
                )
            );
        }

        // Simpan seluruh perubahan secara atomik dalam transaksi PDO
        $pdo->beginTransaction();

        $stmtUpd = $pdo->prepare(
            'UPDATE kriteria
             SET nama_kriteria = :nama, sifat = :sifat, bobot = :bobot, keterangan = :keterangan
             WHERE id_kriteria = :id'
        );

        $sifatBerubah = [];
        foreach ($validated as $idK => $v) {
            $stmtUpd->execute([
                ':nama'       => $v['nama_kriteria'],
                ':sifat'      => $v['sifat'],
                ':bobot'      => number_format($v['bobot'], 2, '.', ''),
                ':keterangan' => $v['keterangan'],
                ':id'         => $idK,
            ]);
            if ($v['sifat'] !== $v['old_sifat']) {
                $sifatBerubah[$idK] = $v['sifat'];
            }
        }

        // Jika sifat kriteria (Benefit <-> Cost) berubah, perbarui otomatis nilai_konversi penilaian agar tetap konsisten
        if (!empty($sifatBerubah)) {
            $stmtSelectPen = $pdo->prepare('SELECT id_penilaian, nilai_mentah FROM penilaian WHERE id_kriteria = :id_k');
            $stmtUpdPen = $pdo->prepare('UPDATE penilaian SET nilai_konversi = :konv WHERE id_penilaian = :id_p');

            foreach ($sifatBerubah as $idK => $newSifat) {
                $stmtSelectPen->execute([':id_k' => $idK]);
                while ($p = $stmtSelectPen->fetch(PDO::FETCH_ASSOC)) {
                    $newKonv = konversiSkala((float) $p['nilai_mentah'], $newSifat);
                    $stmtUpdPen->execute([
                        ':konv' => $newKonv,
                        ':id_p' => (int) $p['id_penilaian'],
                    ]);
                }
            }
        }

        $pdo->commit();
        setFlash('success', 'Seluruh kriteria dan bobot SAW berhasil diperbarui (Total Bobot = 1.00). Silakan jalankan ulang perhitungan SAW pada menu Perhitungan & Hasil SAW.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: ' . $selfUrl);
    exit;
}

$kriteriaList = getKriteriaTerurut($pdo);
$bobotStatus = validasiBobot($pdo);

$pageTitle = 'Kriteria & Bobot SAW';
$activeMenu = 'kriteria';
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h5 class="fw-semibold text-navy mb-1">Konfigurasi 10 Kriteria Objektif &amp; Bobot Preferensi</h5>
        <p class="text-muted small mb-0">Mode edit massal dengan validasi real-time &amp; validasi ketat server. Perubahan hanya dapat disimpan bila total bobot tepat <strong>1.00 (100%)</strong>.</p>
    </div>
    <div id="weightSummaryBadge" class="badge px-3 py-2 tabular-nums <?= $bobotStatus['valid'] ? 'badge-benefit' : 'badge-cost' ?>" style="font-size: 0.85rem;">
        Total Bobot: <span id="liveTotalBobot"><?= number_format($bobotStatus['total_bobot'], 2) ?></span>
        (<span id="liveTotalPersen"><?= number_format($bobotStatus['total_bobot'] * 100, 0) ?></span>%)
    </div>
</div>

<form method="POST" action="<?= e($selfUrl) ?>" id="formKriteria">
    <?= csrfField() ?>
    <div class="card card-corporate mb-4">
        <div class="card-header py-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <span class="fw-semibold text-navy">Tabel Konfigurasi Kriteria (C1 &ndash; C10)</span>
            <div id="weightAlertInline" class="small fw-semibold text-benefit">
                <i class="bi bi-check-circle-fill me-1"></i>Total bobot valid (1.00). Siap disimpan.
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-corporate align-middle mb-0">
                <thead>
                <tr>
                    <th style="width:70px;">Kode</th>
                    <th style="min-width:240px;">Nama Kriteria</th>
                    <th style="width:130px;">Sifat</th>
                    <th style="width:125px;">Bobot (0-1)</th>
                    <th style="min-width:280px;">Keterangan</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($kriteriaList as $k): ?>
                    <?php $idK = (string) $k['id_kriteria']; ?>
                    <tr>
                        <td>
                            <span class="id-mono fw-semibold"><?= e($idK) ?></span>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm fw-medium"
                                   name="kriteria[<?= e($idK) ?>][nama_kriteria]"
                                   value="<?= e($k['nama_kriteria']) ?>" maxlength="100" required>
                        </td>
                        <td>
                            <select class="form-select form-select-sm" name="kriteria[<?= e($idK) ?>][sifat]" required>
                                <option value="Benefit" <?= $k['sifat'] === 'Benefit' ? 'selected' : '' ?>>Benefit</option>
                                <option value="Cost" <?= $k['sifat'] === 'Cost' ? 'selected' : '' ?>>Cost</option>
                            </select>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0.01" max="0.99"
                                   class="form-control form-control-sm text-end fw-semibold bobot-input"
                                   name="kriteria[<?= e($idK) ?>][bobot]"
                                   value="<?= e(number_format((float) $k['bobot'], 2, '.', '')) ?>" required>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm"
                                   name="kriteria[<?= e($idK) ?>][keterangan]"
                                   value="<?= e($k['keterangan']) ?>" maxlength="255" required>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                <tr>
                    <th colspan="3" class="text-end text-navy small">TOTAL BOBOT PREFERENSI (WAJIB = 1.00):</th>
                    <th class="text-end tabular-nums">
                        <span id="footerTotalBobot" class="fw-bold text-benefit"><?= number_format($bobotStatus['total_bobot'], 2) ?></span>
                    </th>
                    <th class="small text-muted tabular-nums" id="footerDeltaInfo">Selisih terhadap 1.00: 0.00</th>
                </tr>
                </tfoot>
            </table>
        </div>
        <div class="card-footer py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">
                Validasi ganda aktif: tombol simpan terkunci di sisi klien dan ditolak di sisi server jika total bobot &ne; 1.00.
            </span>
            <button type="submit" id="btnSimpanKriteria" class="btn btn-navy btn-sm">
                <i class="bi bi-save me-1"></i>Simpan Perubahan Kriteria &amp; Bobot
            </button>
        </div>
    </div>
</form>

<!-- Rubrik Konversi Skala 1-5 -->
<div class="row g-4">
    <div class="col-md-6">
        <div class="card card-corporate h-100">
            <div class="card-header py-2 d-flex align-items-center justify-content-between">
                <span class="fw-semibold text-navy small">Rubrik Konversi Atribut Benefit (C1, C2, C3, C5&ndash;C9)</span>
                <span class="badge badge-benefit">Benefit</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-corporate table-sm mb-0 small">
                    <thead><tr><th class="ps-3">Rentang Nilai Mentah</th><th class="text-center">Skala</th><th>Kategori</th></tr></thead>
                    <tbody>
                    <tr><td class="ps-3 tabular-nums">90.00 &ndash; 100.00</td><td class="text-center fw-semibold tabular-nums text-benefit">5</td><td>Sangat Baik</td></tr>
                    <tr><td class="ps-3 tabular-nums">80.00 &ndash; 89.99</td><td class="text-center fw-semibold tabular-nums text-navy">4</td><td>Baik</td></tr>
                    <tr><td class="ps-3 tabular-nums">70.00 &ndash; 79.99</td><td class="text-center fw-semibold tabular-nums text-navy">3</td><td>Cukup</td></tr>
                    <tr><td class="ps-3 tabular-nums">60.00 &ndash; 69.99</td><td class="text-center fw-semibold tabular-nums text-muted">2</td><td>Kurang</td></tr>
                    <tr><td class="ps-3 tabular-nums">&lt; 60.00</td><td class="text-center fw-semibold tabular-nums text-cost">1</td><td>Sangat Kurang</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card card-corporate h-100">
            <div class="card-header py-2 d-flex align-items-center justify-content-between">
                <span class="fw-semibold text-navy small">Rubrik Konversi Atribut Cost (C4 &amp; C10 &mdash; Semakin Kecil Semakin Baik)</span>
                <span class="badge badge-cost">Cost</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-corporate table-sm mb-0 small">
                    <thead><tr><th class="ps-3">Rentang Nilai Penalti / Error</th><th class="text-center">Skala</th><th>Kategori</th></tr></thead>
                    <tbody>
                    <tr><td class="ps-3 tabular-nums">0.00 &ndash; 5.00</td><td class="text-center fw-semibold tabular-nums text-benefit">1</td><td>Sangat Rendah (Terbaik)</td></tr>
                    <tr><td class="ps-3 tabular-nums">5.01 &ndash; 10.00</td><td class="text-center fw-semibold tabular-nums text-navy">2</td><td>Rendah</td></tr>
                    <tr><td class="ps-3 tabular-nums">10.01 &ndash; 20.00</td><td class="text-center fw-semibold tabular-nums text-navy">3</td><td>Sedang</td></tr>
                    <tr><td class="ps-3 tabular-nums">20.01 &ndash; 30.00</td><td class="text-center fw-semibold tabular-nums text-muted">4</td><td>Tinggi</td></tr>
                    <tr><td class="ps-3 tabular-nums">&gt; 30.00</td><td class="text-center fw-semibold tabular-nums text-cost">5</td><td>Sangat Tinggi (Terburuk)</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = Array.from(document.querySelectorAll('.bobot-input'));
    const liveTotalEl = document.getElementById('liveTotalBobot');
    const livePersenEl = document.getElementById('liveTotalPersen');
    const footerTotalEl = document.getElementById('footerTotalBobot');
    const footerDeltaEl = document.getElementById('footerDeltaInfo');
    const badgeEl = document.getElementById('weightSummaryBadge');
    const alertInlineEl = document.getElementById('weightAlertInline');
    const btnSimpan = document.getElementById('btnSimpanKriteria');
    const form = document.getElementById('formKriteria');

    function recalculateWeights() {
        let sumCents = 0;
        let hasInvalidItem = false;

        inputs.forEach(inp => {
            const val = parseFloat(inp.value);
            if (isNaN(val) || val <= 0 || val >= 1) {
                hasInvalidItem = true;
            } else {
                sumCents += Math.round(val * 100);
            }
        });

        const total = sumCents / 100;
        const delta = (sumCents - 100) / 100;
        const isValid = (!hasInvalidItem && sumCents === 100);

        liveTotalEl.textContent = total.toFixed(2);
        livePersenEl.textContent = Math.round(total * 100);
        footerTotalEl.textContent = total.toFixed(2);
        footerDeltaEl.textContent = 'Selisih terhadap 1.00: ' + (delta > 0 ? '+' : '') + delta.toFixed(2);

        if (isValid) {
            badgeEl.className = 'badge px-3 py-2 tabular-nums badge-benefit';
            footerTotalEl.className = 'fw-bold text-benefit';
            alertInlineEl.className = 'small fw-semibold text-benefit';
            alertInlineEl.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Total bobot valid (1.00). Siap disimpan.';
            btnSimpan.disabled = false;
        } else {
            badgeEl.className = 'badge px-3 py-2 tabular-nums badge-cost';
            footerTotalEl.className = 'fw-bold text-cost';
            alertInlineEl.className = 'small fw-semibold text-cost';
            alertInlineEl.innerHTML = '<i class="bi bi-exclamation-octagon-fill me-1"></i>Total bobot wajib tepat 1.00! Saat ini: ' + total.toFixed(2);
            btnSimpan.disabled = true;
        }
    }

    inputs.forEach(inp => inp.addEventListener('input', recalculateWeights));
    form.addEventListener('submit', function (e) {
        recalculateWeights();
        if (btnSimpan.disabled) {
            e.preventDefault();
            alert('Perubahan ditolak: Total bobot seluruh kriteria wajib tepat 1.00 (100%).');
        }
    });

    recalculateWeights();
});
</script>
HTML;

require dirname(__DIR__) . '/includes/footer.php';
