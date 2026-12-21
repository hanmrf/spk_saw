<?php
/**
 * Modul CRUD Data Divisi (RBAC: Admin HRD)
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
requireRole(['Admin HRD']);

$pdo = getPDO();
$selfUrl = appUrl('modules/divisi.php');

// Handle POST Actions (Create, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf($selfUrl);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $idDivisi = strtoupper(trim((string) ($_POST['id_divisi'] ?? '')));
            $namaDivisi = trim((string) ($_POST['nama_divisi'] ?? ''));
            $namaManajer = trim((string) ($_POST['nama_manajer'] ?? ''));

            if (!preg_match('/^DIV[0-9]{2,6}$/', $idDivisi)) {
                throw new InvalidArgumentException('Kode Divisi harus berformat DIV diikuti angka (contoh: DIV07).');
            }
            if ($namaDivisi === '' || $namaManajer === '') {
                throw new InvalidArgumentException('Nama divisi dan nama manajer wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO divisi (id_divisi, nama_divisi, nama_manajer) VALUES (:id, :nama, :manajer)'
            );
            $stmt->execute([
                ':id'      => $idDivisi,
                ':nama'    => $namaDivisi,
                ':manajer' => $namaManajer,
            ]);

            setFlash('success', "Divisi {$idDivisi} ({$namaDivisi}) berhasil ditambahkan.");
        } elseif ($action === 'update') {
            $idDivisi = trim((string) ($_POST['id_divisi'] ?? ''));
            $namaDivisi = trim((string) ($_POST['nama_divisi'] ?? ''));
            $namaManajer = trim((string) ($_POST['nama_manajer'] ?? ''));

            if ($idDivisi === '' || $namaDivisi === '' || $namaManajer === '') {
                throw new InvalidArgumentException('Seluruh field divisi wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'UPDATE divisi SET nama_divisi = :nama, nama_manajer = :manajer WHERE id_divisi = :id'
            );
            $stmt->execute([
                ':nama'    => $namaDivisi,
                ':manajer' => $namaManajer,
                ':id'      => $idDivisi,
            ]);

            setFlash('success', "Data divisi {$idDivisi} berhasil diperbarui.");
        } elseif ($action === 'delete') {
            $idDivisi = trim((string) ($_POST['id_divisi'] ?? ''));

            // Cegah penghapusan jika masih memiliki karyawan (Integritas Referensial 3NF)
            $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM karyawan WHERE id_divisi = :id');
            $stmtCount->execute([':id' => $idDivisi]);
            $jumlahKaryawan = (int) $stmtCount->fetchColumn();

            if ($jumlahKaryawan > 0) {
                throw new RuntimeException(
                    "Divisi {$idDivisi} tidak dapat dihapus karena masih memiliki {$jumlahKaryawan} karyawan aktif. Pindahkan karyawan terlebih dahulu."
                );
            }

            $stmtDel = $pdo->prepare('DELETE FROM divisi WHERE id_divisi = :id');
            $stmtDel->execute([':id' => $idDivisi]);

            setFlash('success', "Divisi {$idDivisi} berhasil dihapus.");
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            setFlash('danger', 'Gagal menyimpan data: Kode Divisi atau Nama Divisi sudah terdaftar, atau masih terhubung dengan data karyawan.');
        } else {
            setFlash('danger', 'Kesalahan database: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: ' . $selfUrl);
    exit;
}

// Ambil seluruh divisi beserta jumlah karyawan
$stmt = $pdo->query(
    'SELECT d.id_divisi, d.nama_divisi, d.nama_manajer, COUNT(k.id_karyawan) AS jumlah_karyawan
     FROM divisi d
     LEFT JOIN karyawan k ON k.id_divisi = d.id_divisi
     GROUP BY d.id_divisi, d.nama_divisi, d.nama_manajer
     ORDER BY d.id_divisi ASC'
);
$divisiList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Generate saran kode DIV berikutnya
$maxNum = 0;
foreach ($divisiList as $d) {
    if (preg_match('/^DIV(\d+)$/', (string) $d['id_divisi'], $m)) {
        $maxNum = max($maxNum, (int) $m[1]);
    }
}
$nextDivId = sprintf('DIV%02d', $maxNum + 1);

$pageTitle = 'Master Data Divisi';
$activeMenu = 'divisi';
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h5 class="fw-semibold text-navy mb-1">Manajemen Divisi Perusahaan</h5>
        <p class="text-muted small mb-0">Kelola unit kerja dan kepala divisi PT. Solusi Global Manajemen. Divisi yang masih memiliki karyawan tidak dapat dihapus.</p>
    </div>
    <button type="button" class="btn btn-navy btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahDivisi">
        <i class="bi bi-plus-lg me-1"></i>Tambah Divisi
    </button>
</div>

<div class="card card-corporate">
    <div class="card-body">
        <div class="table-responsive">
            <table id="tableDivisi" class="table table-corporate align-middle w-100">
                <thead>
                <tr>
                    <th style="width:100px;">Kode</th>
                    <th>Nama Divisi</th>
                    <th>Nama Manajer</th>
                    <th class="text-end" style="width:150px;">Jumlah Karyawan</th>
                    <th class="text-center" style="width:140px;">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($divisiList as $row): ?>
                    <?php $jml = (int) $row['jumlah_karyawan']; ?>
                    <tr>
                        <td><span class="id-mono"><?= e($row['id_divisi']) ?></span></td>
                        <td class="fw-medium text-navy"><?= e($row['nama_divisi']) ?></td>
                        <td class="text-muted"><?= e($row['nama_manajer']) ?></td>
                        <td class="text-end tabular-nums text-navy"><?= $jml ?> karyawan</td>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-outline-enterprise btn-edit-divisi me-1"
                                    data-id="<?= e($row['id_divisi']) ?>"
                                    data-nama="<?= e($row['nama_divisi']) ?>"
                                    data-manajer="<?= e($row['nama_manajer']) ?>"
                                    title="Edit Divisi">
                                <i class="bi bi-pencil-square"></i>
                            </button>

                            <?php if ($jml > 0): ?>
                                <button type="button" class="btn btn-sm btn-outline-enterprise text-muted" disabled
                                        title="Tidak dapat dihapus: masih memiliki <?= $jml ?> karyawan">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php else: ?>
                                <form method="POST" action="<?= e($selfUrl) ?>" class="d-inline form-delete-divisi"
                                      data-confirm-name="<?= e($row['nama_divisi']) ?>">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_divisi" value="<?= e($row['id_divisi']) ?>">
                                    <button type="submit" class="btn btn-sm btn-ghost-danger" title="Hapus Divisi">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Tambah Divisi -->
<div class="modal fade" id="modalTambahDivisi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e($selfUrl) ?>" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Tambah Divisi Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="add_id_divisi" class="form-label fw-semibold small">Kode Divisi</label>
                    <input type="text" class="form-control" id="add_id_divisi" name="id_divisi"
                           value="<?= e($nextDivId) ?>" pattern="^DIV[0-9]{2,6}$" required>
                    <div class="form-text">Format: <code>DIV07</code>, <code>DIV08</code>, dst.</div>
                </div>
                <div class="mb-3">
                    <label for="add_nama_divisi" class="form-label fw-semibold small">Nama Divisi</label>
                    <input type="text" class="form-control" id="add_nama_divisi" name="nama_divisi" maxlength="100" required>
                </div>
                <div class="mb-0">
                    <label for="add_nama_manajer" class="form-label fw-semibold small">Nama Manajer Divisi</label>
                    <input type="text" class="form-control" id="add_nama_manajer" name="nama_manajer" maxlength="100" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-enterprise btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-save me-1"></i>Simpan Divisi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Divisi -->
<div class="modal fade" id="modalEditDivisi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e($selfUrl) ?>" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Edit Data Divisi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="edit_id_divisi" class="form-label fw-semibold small">Kode Divisi</label>
                    <input type="text" class="form-control bg-light" id="edit_id_divisi" name="id_divisi" readonly required>
                </div>
                <div class="mb-3">
                    <label for="edit_nama_divisi" class="form-label fw-semibold small">Nama Divisi</label>
                    <input type="text" class="form-control" id="edit_nama_divisi" name="nama_divisi" maxlength="100" required>
                </div>
                <div class="mb-0">
                    <label for="edit_nama_manajer" class="form-label fw-semibold small">Nama Manajer Divisi</label>
                    <input type="text" class="form-control" id="edit_nama_manajer" name="nama_manajer" maxlength="100" required>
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
    $('#tableDivisi').DataTable({
        language: window.SGM_DT_LANG,
        pageLength: 10,
        order: [[0, 'asc']],
        columnDefs: [{ orderable: false, targets: [4] }]
    });

    const editModal = new bootstrap.Modal(document.getElementById('modalEditDivisi'));
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-divisi');
        if (!btn) return;
        document.getElementById('edit_id_divisi').value = btn.dataset.id;
        document.getElementById('edit_nama_divisi').value = btn.dataset.nama;
        document.getElementById('edit_nama_manajer').value = btn.dataset.manajer;
        editModal.show();
    });

    document.addEventListener('submit', function (e) {
        const form = e.target.closest('.form-delete-divisi');
        if (!form) return;
        const nama = form.dataset.confirmName || '';
        if (!confirm('Hapus divisi ' + nama + '?')) {
            e.preventDefault();
        }
    });
});
</script>
HTML;

require dirname(__DIR__) . '/includes/footer.php';
