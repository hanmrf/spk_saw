<?php
/**
 * Modul CRUD Data Karyawan (RBAC: Admin HRD)
 * Dilengkapi auto-generate KYWxxx, dropdown Divisi, filter Divisi, dan DataTables Bootstrap 5.
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
requireRole(['Admin HRD']);

$pdo = getPDO();
$selfUrl = appUrl('modules/karyawan.php');

// Fungsi generate ID karyawan berikutnya (KYW001 -> KYW101)
function getNextKaryawanIds(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT id_karyawan FROM karyawan ORDER BY id_karyawan DESC");
    $maxNum = 0;
    while ($id = $stmt->fetchColumn()) {
        if (preg_match('/^KYW(\d+)$/', (string) $id, $m)) {
            $maxNum = max($maxNum, (int) $m[1]);
        }
    }
    $nextNum = $maxNum + 1;
    return [
        'id_karyawan' => sprintf('KYW%03d', $nextNum),
        'nik'         => sprintf('SGM-%s-%03d', PERIODE_AKTIF, $nextNum),
    ];
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf($selfUrl);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nextIds = getNextKaryawanIds($pdo);
            $idKaryawan = strtoupper(trim((string) ($_POST['id_karyawan'] ?? $nextIds['id_karyawan'])));
            $nik = strtoupper(trim((string) ($_POST['nik'] ?? '')));
            $nama = trim((string) ($_POST['nama_karyawan'] ?? ''));
            $jabatan = trim((string) ($_POST['jabatan'] ?? ''));
            $idDivisi = trim((string) ($_POST['id_divisi'] ?? ''));

            if (!preg_match('/^KYW[0-9]{3,6}$/', $idKaryawan)) {
                throw new InvalidArgumentException('Format ID Karyawan harus KYW diikuti minimal 3 digit angka (contoh: KYW101).');
            }
            if ($nik === '' || $nama === '' || $jabatan === '' || $idDivisi === '') {
                throw new InvalidArgumentException('Seluruh kolom data karyawan wajib diisi.');
            }

            // Pastikan divisi ada
            $cekDiv = $pdo->prepare('SELECT COUNT(*) FROM divisi WHERE id_divisi = :id');
            $cekDiv->execute([':id' => $idDivisi]);
            if ((int) $cekDiv->fetchColumn() === 0) {
                throw new InvalidArgumentException('Divisi yang dipilih tidak ditemukan.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO karyawan (id_karyawan, nik, nama_karyawan, jabatan, id_divisi)
                 VALUES (:id, :nik, :nama, :jabatan, :divisi)'
            );
            $stmt->execute([
                ':id'      => $idKaryawan,
                ':nik'     => $nik,
                ':nama'    => $nama,
                ':jabatan' => $jabatan,
                ':divisi'  => $idDivisi,
            ]);

            setFlash('success', "Karyawan {$idKaryawan} - {$nama} berhasil ditambahkan. Silakan lengkapi 10 nilai kriteria pada menu Penilaian.");
        } elseif ($action === 'update') {
            $idKaryawan = trim((string) ($_POST['id_karyawan'] ?? ''));
            $nik = strtoupper(trim((string) ($_POST['nik'] ?? '')));
            $nama = trim((string) ($_POST['nama_karyawan'] ?? ''));
            $jabatan = trim((string) ($_POST['jabatan'] ?? ''));
            $idDivisi = trim((string) ($_POST['id_divisi'] ?? ''));

            if ($idKaryawan === '' || $nik === '' || $nama === '' || $jabatan === '' || $idDivisi === '') {
                throw new InvalidArgumentException('Seluruh kolom data karyawan wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'UPDATE karyawan
                 SET nik = :nik, nama_karyawan = :nama, jabatan = :jabatan, id_divisi = :divisi
                 WHERE id_karyawan = :id'
            );
            $stmt->execute([
                ':nik'     => $nik,
                ':nama'    => $nama,
                ':jabatan' => $jabatan,
                ':divisi'  => $idDivisi,
                ':id'      => $idKaryawan,
            ]);

            setFlash('success', "Data karyawan {$idKaryawan} ({$nama}) berhasil diperbarui.");
        } elseif ($action === 'delete') {
            $idKaryawan = trim((string) ($_POST['id_karyawan'] ?? ''));
            $stmtDel = $pdo->prepare('DELETE FROM karyawan WHERE id_karyawan = :id');
            $stmtDel->execute([':id' => $idKaryawan]);

            setFlash('warning', "Karyawan {$idKaryawan} beserta data penilaian terkait berhasil dihapus. Penting: silakan jalankan ulang \"Perhitungan SAW\" pada menu Perhitungan & Hasil SAW agar urutan nomor peringkat tidak berlubang.");
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            setFlash('danger', 'Gagal menyimpan: ID Karyawan atau NIK sudah digunakan oleh karyawan lain.');
        } else {
            setFlash('danger', 'Kesalahan database: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: ' . $selfUrl);
    exit;
}

// Ambil daftar divisi untuk dropdown & filter
$divisiList = $pdo->query('SELECT id_divisi, nama_divisi FROM divisi ORDER BY id_divisi ASC')->fetchAll(PDO::FETCH_ASSOC);
$totalSemuaKaryawan = (int) $pdo->query('SELECT COUNT(*) FROM karyawan')->fetchColumn();

// Filter divisi opsional via GET
$filterDivisi = trim((string) ($_GET['divisi'] ?? ''));

if ($filterDivisi !== '') {
    $stmtKar = $pdo->prepare(
        'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi,
                (SELECT COUNT(*) FROM penilaian p WHERE p.id_karyawan = k.id_karyawan) AS jml_nilai
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         WHERE k.id_divisi = :divisi
         ORDER BY k.id_karyawan ASC'
    );
    $stmtKar->execute([':divisi' => $filterDivisi]);
    $karyawanList = $stmtKar->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmtKar = $pdo->query(
        'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi,
                (SELECT COUNT(*) FROM penilaian p WHERE p.id_karyawan = k.id_karyawan) AS jml_nilai
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         ORDER BY k.id_karyawan ASC'
    );
    $karyawanList = $stmtKar->fetchAll(PDO::FETCH_ASSOC);
}

$nextIds = getNextKaryawanIds($pdo);

$pageTitle = 'Master Data Karyawan';
$activeMenu = 'karyawan';
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h5 class="fw-semibold text-navy mb-1">Data Karyawan (Alternatif SPK)</h5>
        <p class="text-muted small mb-0">Kelola data karyawan lintas divisi yang menjadi alternatif kandidat Best Employee.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form method="GET" action="<?= e($selfUrl) ?>" class="d-flex align-items-center gap-2">
            <select name="divisi" class="form-select form-select-sm" style="min-width: 220px;" onchange="this.form.submit()">
                <option value="">— Semua Divisi (<?= number_format($totalSemuaKaryawan) ?> Data) —</option>
                <?php foreach ($divisiList as $d): ?>
                    <option value="<?= e($d['id_divisi']) ?>" <?= $filterDivisi === $d['id_divisi'] ? 'selected' : '' ?>>
                        <?= e($d['id_divisi']) ?> - <?= e($d['nama_divisi']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($filterDivisi !== ''): ?>
                <a href="<?= e($selfUrl) ?>" class="btn btn-outline-enterprise btn-sm">Reset</a>
            <?php endif; ?>
        </form>
        <button type="button" class="btn btn-navy btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahKaryawan">
            <i class="bi bi-person-plus me-1"></i>Tambah Karyawan
        </button>
    </div>
</div>

<div class="card card-corporate">
    <div class="card-body">
        <div class="table-responsive">
            <table id="tableKaryawan" class="table table-corporate align-middle w-100">
                <thead>
                <tr>
                    <th style="width:90px;">ID</th>
                    <th style="width:130px;">NIK</th>
                    <th>Nama Karyawan</th>
                    <th>Jabatan</th>
                    <th>Divisi</th>
                    <th class="text-center" style="width:105px;">Penilaian</th>
                    <th class="text-center" style="width:115px;">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($karyawanList as $row): ?>
                    <?php $lengkap = ((int) $row['jml_nilai'] === 10); ?>
                    <tr>
                        <td><span class="id-mono"><?= e($row['id_karyawan']) ?></span></td>
                        <td><span class="id-mono text-muted"><?= e($row['nik']) ?></span></td>
                        <td class="fw-medium text-navy"><?= e($row['nama_karyawan']) ?></td>
                        <td class="small text-muted"><?= e($row['jabatan']) ?></td>
                        <td class="small text-muted"><?= e($row['nama_divisi']) ?></td>
                        <td class="text-center tabular-nums">
                            <span class="small fw-semibold <?= $lengkap ? 'text-benefit' : 'text-gold' ?>">
                                <?= (int) $row['jml_nilai'] ?>/10
                            </span>
                        </td>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-outline-enterprise btn-edit-karyawan me-1"
                                    data-id="<?= e($row['id_karyawan']) ?>"
                                    data-nik="<?= e($row['nik']) ?>"
                                    data-nama="<?= e($row['nama_karyawan']) ?>"
                                    data-jabatan="<?= e($row['jabatan']) ?>"
                                    data-divisi="<?= e($row['id_divisi']) ?>"
                                    title="Edit Karyawan">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="POST" action="<?= e($selfUrl) ?>" class="d-inline form-delete-karyawan"
                                  data-confirm-name="<?= e($row['nama_karyawan']) ?>">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id_karyawan" value="<?= e($row['id_karyawan']) ?>">
                                <button type="submit" class="btn btn-sm btn-ghost-danger" title="Hapus Karyawan">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Tambah Karyawan -->
<div class="modal fade" id="modalTambahKaryawan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e($selfUrl) ?>" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Tambah Karyawan Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="add_id_karyawan" class="form-label fw-semibold small">ID Karyawan (Auto)</label>
                        <input type="text" class="form-control bg-light" id="add_id_karyawan" name="id_karyawan"
                               value="<?= e($nextIds['id_karyawan']) ?>" readonly required>
                    </div>
                    <div class="col-md-6">
                        <label for="add_nik" class="form-label fw-semibold small">NIK Unik</label>
                        <input type="text" class="form-control" id="add_nik" name="nik"
                               value="<?= e($nextIds['nik']) ?>" maxlength="20" required>
                    </div>
                    <div class="col-12">
                        <label for="add_nama" class="form-label fw-semibold small">Nama Lengkap Karyawan</label>
                        <input type="text" class="form-control" id="add_nama" name="nama_karyawan" maxlength="100" required>
                    </div>
                    <div class="col-12">
                        <label for="add_jabatan" class="form-label fw-semibold small">Jabatan</label>
                        <input type="text" class="form-control" id="add_jabatan" name="jabatan" maxlength="60"
                               placeholder="Contoh: Analis Operasional" required>
                    </div>
                    <div class="col-12">
                        <label for="add_divisi" class="form-label fw-semibold small">Divisi</label>
                        <select class="form-select" id="add_divisi" name="id_divisi" required>
                            <option value="">-- Pilih Divisi --</option>
                            <?php foreach ($divisiList as $d): ?>
                                <option value="<?= e($d['id_divisi']) ?>"><?= e($d['id_divisi']) ?> — <?= e($d['nama_divisi']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-enterprise btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-save me-1"></i>Simpan Karyawan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Karyawan -->
<div class="modal fade" id="modalEditKaryawan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e($selfUrl) ?>" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Edit Data Karyawan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="edit_id_karyawan" class="form-label fw-semibold small">ID Karyawan</label>
                        <input type="text" class="form-control bg-light" id="edit_id_karyawan" name="id_karyawan" readonly required>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_nik" class="form-label fw-semibold small">NIK Unik</label>
                        <input type="text" class="form-control" id="edit_nik" name="nik" maxlength="20" required>
                    </div>
                    <div class="col-12">
                        <label for="edit_nama" class="form-label fw-semibold small">Nama Lengkap Karyawan</label>
                        <input type="text" class="form-control" id="edit_nama" name="nama_karyawan" maxlength="100" required>
                    </div>
                    <div class="col-12">
                        <label for="edit_jabatan" class="form-label fw-semibold small">Jabatan</label>
                        <input type="text" class="form-control" id="edit_jabatan" name="jabatan" maxlength="60" required>
                    </div>
                    <div class="col-12">
                        <label for="edit_divisi" class="form-label fw-semibold small">Divisi</label>
                        <select class="form-select" id="edit_divisi" name="id_divisi" required>
                            <?php foreach ($divisiList as $d): ?>
                                <option value="<?= e($d['id_divisi']) ?>"><?= e($d['id_divisi']) ?> — <?= e($d['nama_divisi']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-enterprise btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    $('#tableKaryawan').DataTable({
        language: window.SGM_DT_LANG,
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[0, 'asc']],
        columnDefs: [{ orderable: false, targets: [6] }]
    });

    const editModal = new bootstrap.Modal(document.getElementById('modalEditKaryawan'));
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-karyawan');
        if (!btn) return;
        document.getElementById('edit_id_karyawan').value = btn.dataset.id;
        document.getElementById('edit_nik').value = btn.dataset.nik;
        document.getElementById('edit_nama').value = btn.dataset.nama;
        document.getElementById('edit_jabatan').value = btn.dataset.jabatan;
        document.getElementById('edit_divisi').value = btn.dataset.divisi;
        editModal.show();
    });

    document.addEventListener('submit', function (e) {
        const form = e.target.closest('.form-delete-karyawan');
        if (!form) return;
        const nama = form.dataset.confirmName || '';
        if (!confirm('Hapus karyawan ' + nama + '? Data penilaian dan hasil SAW karyawan ini juga akan terhapus.')) {
            e.preventDefault();
        }
    });
});
</script>
HTML;

require dirname(__DIR__) . '/includes/footer.php';
