<?php
/**
 * Footer Layout Dashboard & CDN Script Loader
 * PT. SOLUSI GLOBAL MANAJEMEN
 */

declare(strict_types=1);
?>
        </main>

        <footer class="sgm-footer d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <div>
                &copy; <?= date('Y') ?> <strong><?= e(COMPANY_NAME) ?></strong> &mdash; Sistem Pendukung Keputusan Pemilihan Best Employee Metode SAW.
            </div>
            <div class="text-muted">
                PHP Native + PDO MySQL &bull; Skema 3NF
            </div>
        </footer>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sgmSidebar');
    const backdrop = document.getElementById('sgmBackdrop');

    if (toggleBtn && sidebar && backdrop) {
        const closeDrawer = () => {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
        };
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', closeDrawer);
    }

    // Konfigurasi bahasa Indonesia global untuk seluruh tabel DataTables
    window.SGM_DT_LANG = {
        search: 'Cari:',
        lengthMenu: 'Tampilkan _MENU_ data',
        info: 'Menampilkan _START_ s.d. _END_ dari _TOTAL_ data',
        infoEmpty: 'Tidak ada data tersedia',
        infoFiltered: '(difilter dari total _MAX_ data)',
        zeroRecords: 'Tidak ditemukan data yang sesuai',
        paginate: {
            first: 'Awal',
            last: 'Akhir',
            next: 'Berikutnya',
            previous: 'Sebelumnya'
        }
    };
})();
</script>
<?php if (!empty($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
