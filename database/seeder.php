<?php
/**
 * Seeder Deterministik & Generator SQL Dump phpMyAdmin
 * Sistem Pendukung Keputusan (SPK) Pemilihan Best Employee Metode SAW
 * PT. SOLUSI GLOBAL MANAJEMEN
 *
 * Penggunaan CLI:
 *   php database/seeder.php              -> Seed langsung ke MySQL + generate database/db_spk_best_employee.sql
 *   php database/seeder.php --dump-only  -> Hanya generate database/db_spk_best_employee.sql tanpa koneksi MySQL
 *
 * Penggunaan Browser:
 *   Buka http://localhost/spk_saw_sgm/database/seeder.php dan konfirmasi eksekusi.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/saw_engine.php';

/**
 * Mengembalikan seluruh dataset deterministik (pengguna, divisi, kriteria, 100 karyawan, 1.000 penilaian).
 * Menggunakan seed tetap mt_srand(20260401) agar hasil 100% konsisten setiap kali dijalankan.
 *
 * @return array<string, mixed>
 */
function buildDeterministicSeedData(): array
{
    mt_srand(20260401);

    // Password default: "password123" (Bcrypt cost 10 — dapat diverifikasi via password_verify())
    $defaultPasswordHash = password_hash('password123', PASSWORD_BCRYPT);

    $pengguna = [
        [
            'id_pengguna'  => 1,
            'username'     => 'admin_hrd',
            'password'     => $defaultPasswordHash,
            'nama_lengkap' => 'Sari Wulandari, S.Psi.',
            'peran'        => 'Admin HRD',
        ],
        [
            'id_pengguna'  => 2,
            'username'     => 'direktur',
            'password'     => $defaultPasswordHash,
            'nama_lengkap' => 'Aris Aviantara, S.H., S.E., Ak., M.Ak.',
            'peran'        => 'Direktur',
        ],
    ];

    // 6 Divisi Realistis PT. Solusi Global Manajemen
    $divisi = [
        ['id_divisi' => 'DIV01', 'nama_divisi' => 'Operasional & Layanan',            'nama_manajer' => 'Irwan Setiadi'],
        ['id_divisi' => 'DIV02', 'nama_divisi' => 'Keuangan & Akuntansi',             'nama_manajer' => 'Ratna Kusuma'],
        ['id_divisi' => 'DIV03', 'nama_divisi' => 'Sumber Daya Manusia & Umum',       'nama_manajer' => 'Bambang Haryanto'],
        ['id_divisi' => 'DIV04', 'nama_divisi' => 'Pemasaran & Pengembangan Bisnis',  'nama_manajer' => 'Yulia Puspitasari'],
        ['id_divisi' => 'DIV05', 'nama_divisi' => 'Teknologi Informasi & Sistem',     'nama_manajer' => 'Adi Kurniawan'],
        ['id_divisi' => 'DIV06', 'nama_divisi' => 'Pengadaan & Logistik',             'nama_manajer' => 'Teguh Santoso'],
    ];

    // 10 Kriteria Objektif (8 Benefit, 2 Cost, Total Bobot = 1.00)
    $kriteria = [
        ['id_kriteria' => 'C1',  'nama_kriteria' => 'Pencapaian Target Kerja (KPI)',        'sifat' => 'Benefit', 'bobot' => 0.20, 'keterangan' => 'Persentase realisasi target KPI individu dibandingkan target tahunan perusahaan.'],
        ['id_kriteria' => 'C2',  'nama_kriteria' => 'Kualitas & Akurasi Kerja',             'sifat' => 'Benefit', 'bobot' => 0.15, 'keterangan' => 'Tingkat ketepatan, kerapian, dan kesesuaian hasil kerja terhadap standar mutu.'],
        ['id_kriteria' => 'C3',  'nama_kriteria' => 'Kedisiplinan & Kepatuhan SOP',         'sifat' => 'Benefit', 'bobot' => 0.15, 'keterangan' => 'Kepatuhan terhadap prosedur operasional standar, jadwal kerja, dan tata tertib.'],
        ['id_kriteria' => 'C4',  'nama_kriteria' => 'Tingkat Ketidakhadiran & Terlambat',   'sifat' => 'Cost',    'bobot' => 0.15, 'keterangan' => 'Indeks penalti absensi tanpa keterangan dan keterlambatan (semakin kecil semakin baik).'],
        ['id_kriteria' => 'C5',  'nama_kriteria' => 'Kerjasama Tim (Teamwork)',             'sifat' => 'Benefit', 'bobot' => 0.06, 'keterangan' => 'Kemampuan kolaborasi lintas fungsi, kontribusi dalam tim, dan dukungan rekan kerja.'],
        ['id_kriteria' => 'C6',  'nama_kriteria' => 'Inisiatif & Pemecahan Masalah',        'sifat' => 'Benefit', 'bobot' => 0.06, 'keterangan' => 'Keaktifan mengusulkan perbaikan kerja serta kecepatan menyelesaikan kendala operasional.'],
        ['id_kriteria' => 'C7',  'nama_kriteria' => 'Kompetensi Teknis (Hard Skill)',       'sifat' => 'Benefit', 'bobot' => 0.06, 'keterangan' => 'Penguasaan keterampilan teknis, perangkat kerja, dan keahlian sesuai jabatan.'],
        ['id_kriteria' => 'C8',  'nama_kriteria' => 'Komunikasi & Layanan Klien',           'sifat' => 'Benefit', 'bobot' => 0.06, 'keterangan' => 'Efektivitas komunikasi tertulis/lisan serta kualitas pelayanan kepada klien internal/eksternal.'],
        ['id_kriteria' => 'C9',  'nama_kriteria' => 'Adaptabilitas & Loyalitas',            'sifat' => 'Benefit', 'bobot' => 0.06, 'keterangan' => 'Fleksibilitas menghadapi perubahan proses bisnis serta dedikasi terhadap perusahaan.'],
        ['id_kriteria' => 'C10', 'nama_kriteria' => 'Tingkat Kesalahan Kerja (Error Rate)', 'sifat' => 'Cost',    'bobot' => 0.05, 'keterangan' => 'Persentase revisi atau kesalahan dokumen/proses kerja (semakin kecil semakin baik).'],
    ];

    // 100 Nama Lengkap Karyawan Unik & Sehari-hari (Non-Selebriti, Non-Duplikat)
    $namaKaryawanList = [
        'Agung Prasetyo',
        'Rina Kartika',
        'Hendra Wijaya',
        'Siti Nurhalimah',
        'Bagus Setiawan',
        'Dewi Anggraini',
        'Fajar Nugroho',
        'Fitri Rahmawati',
        'Dimas Saputra',
        'Lestari Wulandari',
        'Arif Setyawan',
        'Nurul Hidayah',
        'Eko Purnomo',
        'Maya Kartikasari',
        'Rizky Pratama',
        'Indah Rahayu',
        'Wahyu Hidayat',
        'Kartika Wardhani',
        'Dedi Supriyadi',
        'Sri Wahyuni',
        'Yudi Hartono',
        'Putri Amelia',
        'Gunawan Wibisono',
        'Nisa Aulia',
        'Toni Hermawan',
        'Ratih Purwanti',
        'Agus Salimuddin',
        'Dian Kusumawati',
        'Bayu Aji Prakarsa',
        'Ani Suryani',
        'Sigit Pramono',
        'Mega Utami',
        'Rudi Hartawan',
        'Wulan Oktaviani',
        'Joko Priyanto',
        'Tri Handayani',
        'Ilham Maulana',
        'Novita Anggraeni',
        'Reza Firmansyah',
        'Eka Yuliana',
        'Andi Rahman',
        'Desi Puspita',
        'Cahyo Utomo',
        'Lia Safitri',
        'Lukmanul Hasyim',
        'Melati Kusumawardani',
        'Deni Kurnia',
        'Rini Susanti',
        'Slamet Budiono',
        'Yuniarti Ningsih',
        'Taufik Ramadhan',
        'Vina Oktavia',
        'Yoga Permana',
        'Hesti Wulansari',
        'Mulyadi Santosa',
        'Sinta Dewi Lestari',
        'Galih Prakoso',
        'Diah Ayu Ningrum',
        'Heri Setianto',
        'Retno Palupi',
        'Feri Gunadi',
        'Ayu Rahmadani',
        'Surya Darmawan',
        'Intan Cahyani',
        'Bima Mahendra',
        'Laila Maghfiroh',
        'Kiki Adrianto',
        'Tia Mariani',
        'Nanang Kosasih',
        'Endah Sulistyowati',
        'Pandu Wicaksono',
        'Rosita Febriani',
        'Hariyanto Saputro',
        'Nita Kusumaningtyas',
        'Roni Oktavianus',
        'Citra Melani',
        'Asep Saepudin',
        'Erna Fatmawati',
        'Ridwan Darma',
        'Siska Damayanti',
        'Ardiansyah Putra',
        'Yanti Kurniasih',
        'Gilang Baskoro',
        'Nadia Khairunnisa',
        'Hendriawan Susanto',
        'Lilis Suryati',
        'Darmawan Putra',
        'Vera Natalia',
        'Iqbal Fathurrahman',
        'Septi Wulandari',
        'Aditya Nurcholis',
        'Rismawati Putri',
        'Doni Triyanto',
        'Widya Astuti',
        'Imam Fauzi',
        'Yunita Sari',
        'Robi Iskandar',
        'Elly Rahmawati',
        'Andika Nugraha',
        'Zahra Maulida',
    ];

    // Daftar jabatan operasional realistis per divisi
    $jabatanPerDivisi = [
        'DIV01' => [
            'Koordinator Operasional',
            'Senior Staf Layanan',
            'Spesialis Kontrol Mutu',
            'Analis Operasional',
            'Staf Layanan Pelanggan',
            'Administrator Operasional',
        ],
        'DIV02' => [
            'Analis Keuangan Senior',
            'Spesialis Perpajakan',
            'Koordinator Akuntansi',
            'Senior Staf Keuangan',
            'Staf Akuntansi',
            'Administrator Kas & Bank',
        ],
        'DIV03' => [
            'Spesialis Rekrutmen & Pelatihan',
            'Analis Hubungan Industrial',
            'Koordinator HRD & Payroll',
            'Senior Staf Personalia',
            'Staf Umum & Aset',
            'Administrator Kepegawaian',
        ],
        'DIV04' => [
            'Koordinator Pengembangan Bisnis',
            'Analis Pemasaran Digital',
            'Spesialis Kemitraan Klien',
            'Senior Staf Pemasaran',
            'Staf Riset Pasar',
            'Administrator Penjualan',
        ],
        'DIV05' => [
            'Spesialis Sistem Informasi',
            'Analis Data & Aplikasi',
            'Koordinator Infrastruktur TI',
            'Senior Staf Dukungan Teknis',
            'Staf Pemeliharaan Jaringan',
            'Administrator Basis Data',
        ],
        'DIV06' => [
            'Koordinator Pengadaan',
            'Analis Rantai Pasok',
            'Spesialis Manajemen Vendor',
            'Senior Staf Logistik',
            'Staf Pengendalian Persediaan',
            'Administrator Gudang & Distribusi',
        ],
    ];

    // Sebar 100 karyawan secara merata ke 6 divisi (17, 17, 17, 17, 16, 16)
    $divisiIds = ['DIV01', 'DIV02', 'DIV03', 'DIV04', 'DIV05', 'DIV06'];
    $divisiNamaMap = [];
    foreach ($divisi as $d) {
        $divisiNamaMap[$d['id_divisi']] = $d['nama_divisi'];
    }

    $karyawan = [];
    for ($i = 0; $i < 100; $i++) {
        $num = $i + 1;
        $idKar = sprintf('KYW%03d', $num);
        $nik = sprintf('SGM-2026-%03d', $num);
        $idDiv = $divisiIds[$i % 6];
        $jabatanPool = $jabatanPerDivisi[$idDiv];
        $jabatan = $jabatanPool[(int) floor($i / 6) % count($jabatanPool)];

        $karyawan[] = [
            'id_karyawan'   => $idKar,
            'nik'           => $nik,
            'nama_karyawan' => $namaKaryawanList[$i],
            'jabatan'       => $jabatan,
            'id_divisi'     => $idDiv,
            'nama_divisi'   => $divisiNamaMap[$idDiv],
        ];
    }

    // Helper deterministik menghasilkan nilai float 2 desimal dalam rentang [min, max]
    $randFloat = static function (float $min, float $max): float {
        $minInt = (int) round($min * 100);
        $maxInt = (int) round($max * 100);
        return round(mt_rand($minInt, $maxInt) / 100, 2);
    };

    // Profil performa deterministik agar:
    // - Peringkat 1 (Best Employee) tunggal, realistis, bukan semua 100 artifisial (V_i ~ 0.9880)
    // - Top 2..8 merupakan kandidat unggulan (skor Benefit ~86-97, Cost ~1.5-8)
    // - Mayoritas karyawan berada pada Benefit 65-94 & Cost 3-28
    // - Terdapat beberapa skor seri di peringkat tengah untuk mendemonstrasikan mekanisme Tie-Breaker
    $profilKhusus = [
        // Peringkat 1 (Best Employee Tunggal — tidak semua kriteria sempurna 100, C9 = 87.40 -> konversi 4)
        'KYW014' => [
            'C1' => 96.40, 'C2' => 94.80, 'C3' => 95.20, 'C4' => 1.80, 'C5' => 92.60,
            'C6' => 93.10, 'C7' => 94.50, 'C8' => 91.80, 'C9' => 87.40, 'C10' => 2.10,
        ],
        // Kontender Top 2 (V_i sedikit di bawah Peringkat 1: C7 & C8 konversi 4 -> V_i = 0.9760)
        'KYW039' => [
            'C1' => 94.20, 'C2' => 93.50, 'C3' => 92.80, 'C4' => 2.40, 'C5' => 91.40,
            'C6' => 90.80, 'C7' => 88.20, 'C8' => 87.90, 'C9' => 91.20, 'C10' => 2.60,
        ],
        // Kontender Top 3 (V_i = 0.9640)
        'KYW006' => [
            'C1' => 93.60, 'C2' => 92.10, 'C3' => 91.40, 'C4' => 3.10, 'C5' => 88.70,
            'C6' => 87.50, 'C7' => 92.40, 'C8' => 89.10, 'C9' => 90.60, 'C10' => 3.40,
        ],
        // Kontender Top 4 (V_i = 0.9580)
        'KYW057' => [
            'C1' => 92.80, 'C2' => 91.60, 'C3' => 88.40, 'C4' => 2.90, 'C5' => 91.20,
            'C6' => 90.40, 'C7' => 88.90, 'C8' => 91.50, 'C9' => 90.80, 'C10' => 3.80,
        ],
        // Kontender Top 5 (V_i = 0.9450)
        'KYW071' => [
            'C1' => 91.90, 'C2' => 88.60, 'C3' => 92.30, 'C4' => 3.50, 'C5' => 90.50,
            'C6' => 91.20, 'C7' => 90.90, 'C8' => 90.10, 'C9' => 91.40, 'C10' => 5.60,
        ],
        // Kontender Top 6 & 7 (Contoh kandidat kuat)
        'KYW024' => [
            'C1' => 91.20, 'C2' => 90.40, 'C3' => 87.80, 'C4' => 4.10, 'C5' => 86.50,
            'C6' => 88.20, 'C7' => 91.00, 'C8' => 90.40, 'C9' => 86.90, 'C10' => 4.20,
        ],
        'KYW084' => [
            'C1' => 90.80, 'C2' => 87.40, 'C3' => 90.90, 'C4' => 4.40, 'C5' => 88.10,
            'C6' => 87.30, 'C7' => 90.20, 'C8' => 88.60, 'C9' => 90.10, 'C10' => 4.80,
        ],
    ];

    $penilaianRows = [];
    $penilaianMap = [];

    foreach ($karyawan as $idx => $kar) {
        $idKar = $kar['id_karyawan'];

        if (isset($profilKhusus[$idKar])) {
            foreach ($kriteria as $k) {
                $idK = $k['id_kriteria'];
                $sifat = $k['sifat'];
                $raw = $profilKhusus[$idKar][$idK];
                $konv = konversiSkala($raw, $sifat);

                $penilaianRows[] = [
                    'id_karyawan'    => $idKar,
                    'id_kriteria'    => $idK,
                    'nilai_mentah'   => $raw,
                    'nilai_konversi' => $konv,
                ];
                $penilaianMap[$idKar][$idK] = [
                    'nilai_mentah'   => $raw,
                    'nilai_konversi' => $konv,
                ];
            }
            continue;
        }

        // Tentukan band performa umum karyawan lainnya (High-Mid, Mid, Standard, Developing)
        $roll = mt_rand(1, 100);
        if ($roll <= 18) {
            // Performa tinggi
            $benMin = 81.0;
            $benMax = 94.5;
            $costMin = 3.2;
            $costMax = 12.5;
        } elseif ($roll <= 62) {
            // Performa baik / menengah atas
            $benMin = 73.0;
            $benMax = 89.5;
            $costMin = 6.0;
            $costMax = 19.5;
        } elseif ($roll <= 90) {
            // Performa cukup
            $benMin = 65.0;
            $benMax = 83.5;
            $costMin = 10.5;
            $costMax = 26.5;
        } else {
            // Performa perlu pembinaan
            $benMin = 56.0;
            $benMax = 75.5;
            $costMin = 16.0;
            $costMax = 33.5;
        }

        // Pastikan tidak ada karyawan non-khusus yang melebihi Top 5 (batasi kombinasi maksimal 92.5 untuk Benefit utama)
        foreach ($kriteria as $k) {
            $idK = $k['id_kriteria'];
            $sifat = $k['sifat'];

            if ($sifat === 'Benefit') {
                $localMax = ($idK === 'C1' || $idK === 'C2') ? min($benMax, 91.5) : $benMax;
                $raw = $randFloat($benMin, $localMax);
            } else {
                // Cost: hindari skor sangat rendah bersamaan dengan semua Benefit > 90
                $localMin = ($idK === 'C4') ? max($costMin, 5.20) : $costMin;
                $raw = $randFloat($localMin, $costMax);
            }

            $konv = konversiSkala($raw, $sifat);

            $penilaianRows[] = [
                'id_karyawan'    => $idKar,
                'id_kriteria'    => $idK,
                'nilai_mentah'   => $raw,
                'nilai_konversi' => $konv,
            ];
            $penilaianMap[$idKar][$idK] = [
                'nilai_mentah'   => $raw,
                'nilai_konversi' => $konv,
            ];
        }
    }

    // Hitung hasil SAW awal langsung menggunakan engine resmi
    $kalkulasiSAW = kalkulasiSAWCore($kriteria, $karyawan, $penilaianMap);

    return [
        'pengguna'      => $pengguna,
        'divisi'        => $divisi,
        'kriteria'      => $kriteria,
        'karyawan'      => $karyawan,
        'penilaian'     => $penilaianRows,
        'penilaian_map' => $penilaianMap,
        'kalkulasi_saw' => $kalkulasiSAW,
    ];
}

/**
 * Helper escape string untuk file SQL dump.
 */
function sqlQuote(?string $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    $escaped = str_replace(
        ['\\', "'", "\r", "\n"],
        ['\\\\', "\\'", '\\r', '\\n'],
        $value
    );
    return "'" . $escaped . "'";
}

/**
 * Menghasilkan file database/db_spk_best_employee.sql lengkap siap impor phpMyAdmin
 * (berisi CREATE DATABASE, CREATE TABLE 3NF, 2 pengguna, 6 divisi, 10 kriteria, 100 karyawan,
 * 1.000 penilaian, dan 100 hasil_keputusan awal SAW).
 */
function generateSqlDumpFile(array $seedData, string $outputPath): void
{
    $schemaPath = __DIR__ . '/schema.sql';
    if (!is_file($schemaPath)) {
        throw new RuntimeException('File schema.sql tidak ditemukan di ' . $schemaPath);
    }

    $schemaContent = trim((string) file_get_contents($schemaPath));
    $lines = [];
    $lines[] = '-- ============================================================================';
    $lines[] = '-- FULL DATABASE DUMP (SIAP IMPOR phpMyAdmin)';
    $lines[] = '-- SISTEM PENDUKUNG KEPUTUSAN (SPK) PEMILIHAN BEST EMPLOYEE METODE SAW';
    $lines[] = '-- PT. SOLUSI GLOBAL MANAJEMEN';
    $lines[] = '-- Generated deterministically with mt_srand(20260401)';
    $lines[] = '-- Default Login: admin_hrd / password123 | direktur / password123';
    $lines[] = '-- ============================================================================';
    $lines[] = '';
    $lines[] = $schemaContent;
    $lines[] = '';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 1. DATA PENGGUNA (2 Akun RBAC: Admin HRD & Direktur, password: password123)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = 'INSERT INTO `pengguna` (`id_pengguna`, `username`, `password`, `nama_lengkap`, `peran`) VALUES';

    $vals = [];
    foreach ($seedData['pengguna'] as $u) {
        $vals[] = sprintf(
            '  (%d, %s, %s, %s, %s)',
            (int) $u['id_pengguna'],
            sqlQuote($u['username']),
            sqlQuote($u['password']),
            sqlQuote($u['nama_lengkap']),
            sqlQuote($u['peran'])
        );
    }
    $lines[] = implode(",\n", $vals) . ';';
    $lines[] = '';

    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 2. DATA DIVISI (6 Divisi Operasional)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = 'INSERT INTO `divisi` (`id_divisi`, `nama_divisi`, `nama_manajer`) VALUES';

    $vals = [];
    foreach ($seedData['divisi'] as $d) {
        $vals[] = sprintf(
            '  (%s, %s, %s)',
            sqlQuote($d['id_divisi']),
            sqlQuote($d['nama_divisi']),
            sqlQuote($d['nama_manajer'])
        );
    }
    $lines[] = implode(",\n", $vals) . ';';
    $lines[] = '';

    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 3. DATA KRITERIA SAW (10 Kriteria: 8 Benefit, 2 Cost, Total Bobot = 1.00)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = 'INSERT INTO `kriteria` (`id_kriteria`, `nama_kriteria`, `sifat`, `bobot`, `keterangan`) VALUES';

    $vals = [];
    foreach ($seedData['kriteria'] as $k) {
        $vals[] = sprintf(
            '  (%s, %s, %s, %s, %s)',
            sqlQuote($k['id_kriteria']),
            sqlQuote($k['nama_kriteria']),
            sqlQuote($k['sifat']),
            number_format((float) $k['bobot'], 2, '.', ''),
            sqlQuote($k['keterangan'])
        );
    }
    $lines[] = implode(",\n", $vals) . ';';
    $lines[] = '';

    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 4. DATA KARYAWAN (100 Karyawan Unik)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = 'INSERT INTO `karyawan` (`id_karyawan`, `nik`, `nama_karyawan`, `jabatan`, `id_divisi`) VALUES';

    $vals = [];
    foreach ($seedData['karyawan'] as $kar) {
        $vals[] = sprintf(
            '  (%s, %s, %s, %s, %s)',
            sqlQuote($kar['id_karyawan']),
            sqlQuote($kar['nik']),
            sqlQuote($kar['nama_karyawan']),
            sqlQuote($kar['jabatan']),
            sqlQuote($kar['id_divisi'])
        );
    }
    $lines[] = implode(",\n", $vals) . ';';
    $lines[] = '';

    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 5. DATA PENILAIAN (1.000 Baris = 100 Karyawan x 10 Kriteria)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $chunks = array_chunk($seedData['penilaian'], 100);
    foreach ($chunks as $chunk) {
        $lines[] = 'INSERT INTO `penilaian` (`id_karyawan`, `id_kriteria`, `nilai_mentah`, `nilai_konversi`) VALUES';
        $vals = [];
        foreach ($chunk as $p) {
            $vals[] = sprintf(
                '  (%s, %s, %s, %d)',
                sqlQuote($p['id_karyawan']),
                sqlQuote($p['id_kriteria']),
                number_format((float) $p['nilai_mentah'], 2, '.', ''),
                (int) $p['nilai_konversi']
            );
        }
        $lines[] = implode(",\n", $vals) . ';';
        $lines[] = '';
    }

    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = '-- 6. DATA HASIL KEPUTUSAN AWAL SAW (100 Peringkat, Periode 2026)';
    $lines[] = '-- ----------------------------------------------------------------------------';
    $lines[] = 'INSERT INTO `hasil_keputusan` (`id_karyawan`, `nilai_preferensi`, `peringkat`, `status`, `catatan_tiebreaker`, `periode`, `diproses_oleh`) VALUES';

    $vals = [];
    foreach ($seedData['kalkulasi_saw']['hasil'] as $h) {
        $vals[] = sprintf(
            '  (%s, %s, %d, %s, %s, %s, %d)',
            sqlQuote($h['id_karyawan']),
            $h['nilai_preferensi_str'],
            (int) $h['peringkat'],
            sqlQuote($h['status']),
            sqlQuote($h['catatan_tiebreaker']),
            sqlQuote(PERIODE_AKTIF),
            1
        );
    }
    $lines[] = implode(",\n", $vals) . ';';
    $lines[] = '';

    $written = file_put_contents($outputPath, implode("\n", $lines));
    if ($written === false) {
        throw new RuntimeException('Gagal menulis file SQL dump ke: ' . $outputPath);
    }
}

/**
 * Menjalankan seeding langsung ke server MySQL/MariaDB menggunakan PDO.
 */
function seedToMySQL(array $seedData): array
{
    $serverPdo = getPDO(false);
    $schemaPath = __DIR__ . '/schema.sql';
    $schemaSql = (string) file_get_contents($schemaPath);

    // Eksekusi statement DDL dari schema.sql
    $statements = array_filter(
        array_map('trim', explode(';', preg_replace('/^\s*--.*$/m', '', $schemaSql) ?? '')),
        static fn(string $s): bool => $s !== ''
    );

    foreach ($statements as $stmtSql) {
        $serverPdo->exec($stmtSql);
    }

    $pdo = getPDO(true);
    $pdo->beginTransaction();

    try {
        // 1. Insert pengguna
        $stmtUser = $pdo->prepare(
            'INSERT INTO pengguna (id_pengguna, username, password, nama_lengkap, peran)
             VALUES (:id_pengguna, :username, :password, :nama_lengkap, :peran)'
        );
        foreach ($seedData['pengguna'] as $u) {
            $stmtUser->execute([
                ':id_pengguna'  => $u['id_pengguna'],
                ':username'     => $u['username'],
                ':password'     => $u['password'],
                ':nama_lengkap' => $u['nama_lengkap'],
                ':peran'        => $u['peran'],
            ]);
        }

        // 2. Insert divisi
        $stmtDiv = $pdo->prepare(
            'INSERT INTO divisi (id_divisi, nama_divisi, nama_manajer)
             VALUES (:id_divisi, :nama_divisi, :nama_manajer)'
        );
        foreach ($seedData['divisi'] as $d) {
            $stmtDiv->execute([
                ':id_divisi'    => $d['id_divisi'],
                ':nama_divisi'  => $d['nama_divisi'],
                ':nama_manajer' => $d['nama_manajer'],
            ]);
        }

        // 3. Insert kriteria
        $stmtKrit = $pdo->prepare(
            'INSERT INTO kriteria (id_kriteria, nama_kriteria, sifat, bobot, keterangan)
             VALUES (:id_kriteria, :nama_kriteria, :sifat, :bobot, :keterangan)'
        );
        foreach ($seedData['kriteria'] as $k) {
            $stmtKrit->execute([
                ':id_kriteria'   => $k['id_kriteria'],
                ':nama_kriteria' => $k['nama_kriteria'],
                ':sifat'         => $k['sifat'],
                ':bobot'         => number_format((float) $k['bobot'], 2, '.', ''),
                ':keterangan'    => $k['keterangan'],
            ]);
        }

        // 4. Insert karyawan
        $stmtKar = $pdo->prepare(
            'INSERT INTO karyawan (id_karyawan, nik, nama_karyawan, jabatan, id_divisi)
             VALUES (:id_karyawan, :nik, :nama_karyawan, :jabatan, :id_divisi)'
        );
        foreach ($seedData['karyawan'] as $kar) {
            $stmtKar->execute([
                ':id_karyawan'   => $kar['id_karyawan'],
                ':nik'           => $kar['nik'],
                ':nama_karyawan' => $kar['nama_karyawan'],
                ':jabatan'       => $kar['jabatan'],
                ':id_divisi'     => $kar['id_divisi'],
            ]);
        }

        // 5. Insert penilaian (1.000 baris)
        $stmtPen = $pdo->prepare(
            'INSERT INTO penilaian (id_karyawan, id_kriteria, nilai_mentah, nilai_konversi)
             VALUES (:id_karyawan, :id_kriteria, :nilai_mentah, :nilai_konversi)'
        );
        foreach ($seedData['penilaian'] as $p) {
            $stmtPen->execute([
                ':id_karyawan'    => $p['id_karyawan'],
                ':id_kriteria'    => $p['id_kriteria'],
                ':nilai_mentah'   => number_format((float) $p['nilai_mentah'], 2, '.', ''),
                ':nilai_konversi' => $p['nilai_konversi'],
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // 6. Jalankan mesin SAW penuh via DB untuk mengisi hasil_keputusan
    return jalankanProsesSAW($pdo, 1, PERIODE_AKTIF);
}

// ============================================================================
// EKSEKUSI LANGSUNG (CLI ATAU BROWSER DENGAN KONFIRMASI)
// ============================================================================
$isDirectExecution = (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__);

if ($isDirectExecution && PHP_SAPI === 'cli') {
    $args = $argv ?? [];
    $dumpOnly = in_array('--dump-only', $args, true);
    $dumpPath = __DIR__ . '/db_spk_best_employee.sql';

    echo "====================================================================\n";
    echo " SEEDER SPK BEST EMPLOYEE METODE SAW - PT. SOLUSI GLOBAL MANAJEMEN  \n";
    echo "====================================================================\n";

    $seedData = buildDeterministicSeedData();
    generateSqlDumpFile($seedData, $dumpPath);
    echo "[OK] File SQL dump siap phpMyAdmin berhasil dibuat: {$dumpPath}\n";

    if (!$dumpOnly) {
        try {
            $sawResult = seedToMySQL($seedData);
            echo "[OK] Seeding ke database MySQL '" . DB_NAME . "' berhasil!\n";
        } catch (Throwable $e) {
            fwrite(STDERR, "[PERINGATAN] Gagal terhubung/seed ke MySQL: " . $e->getMessage() . "\n");
            fwrite(STDERR, "             File SQL dump tetap berhasil dibuat di {$dumpPath}.\n");
            $sawResult = $seedData['kalkulasi_saw'];
        }
    } else {
        echo "[INFO] Mode --dump-only aktif (melewati koneksi MySQL langsung).\n";
        $sawResult = $seedData['kalkulasi_saw'];
    }

    // Ringkasan Verifikasi
    $uniqueNames = count(array_unique(array_column($seedData['karyawan'], 'nama_karyawan')));
    $tieCount = count(array_filter(
        $sawResult['hasil'],
        static fn(array $r): bool => $r['catatan_tiebreaker'] !== null
    ));

    echo "\n--- RINGKASAN DATASET ---\n";
    echo "Jumlah Pengguna       : " . count($seedData['pengguna']) . " (admin_hrd & direktur)\n";
    echo "Jumlah Divisi         : " . count($seedData['divisi']) . "\n";
    echo "Jumlah Kriteria       : " . count($seedData['kriteria']) . " (Total Bobot: " . number_format($sawResult['total_bobot'], 2) . ")\n";
    echo "Jumlah Karyawan Unik  : {$uniqueNames} / " . count($seedData['karyawan']) . "\n";
    echo "Jumlah Baris Penilaian: " . count($seedData['penilaian']) . "\n";
    echo "Jumlah Baris Tie-Break: {$tieCount}\n";

    echo "\n--- TOP 5 BEST EMPLOYEE (HASIL SEEDER SAW) ---\n";
    foreach (array_slice($sawResult['hasil'], 0, 5) as $top) {
        printf(
            "  #%d | %s | %-24s | %-32s | V_i = %s | %s\n",
            $top['peringkat'],
            $top['id_karyawan'],
            $top['nama_karyawan'],
            $top['nama_divisi'],
            $top['nilai_preferensi_str'],
            $top['status']
        );
    }
    echo "====================================================================\n";
    exit(0);
}

if ($isDirectExecution && PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/includes/auth.php';
    requireRole(['Admin HRD']);

    $message = null;
    $error = null;
    $top5 = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            $error = 'Token CSRF tidak valid. Muat ulang halaman lalu coba kembali.';
        } elseif (empty($_POST['confirm_reset'])) {
            $error = 'Centang kotak konfirmasi terlebih dahulu sebelum menjalankan seeder.';
        } else {
            try {
                $seedData = buildDeterministicSeedData();
                generateSqlDumpFile($seedData, __DIR__ . '/db_spk_best_employee.sql');
                $sawResult = seedToMySQL($seedData);
                $top5 = array_slice($sawResult['hasil'], 0, 5);
                $message = 'Database db_spk_best_employee berhasil di-seed ulang (100 karyawan, 1.000 penilaian, 100 hasil SAW) dan file db_spk_best_employee.sql telah diperbarui.';
            } catch (Throwable $e) {
                $error = 'Terjadi kesalahan saat seeding: ' . $e->getMessage();
            }
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Seeder — <?= e(COMPANY_NAME) ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    </head>
    <body class="bg-light py-5">
    <div class="container" style="max-width: 720px;">
        <div class="card shadow-sm border-0">
            <div class="card-header text-white py-3" style="background-color: #0F2942;">
                <h5 class="mb-0 fw-bold"><i class="bi bi-database-fill-gear me-2"></i>Database Seeder — <?= e(COMPANY_NAME) ?></h5>
            </div>
            <div class="card-body p-4">
                <p class="text-muted">Utilitas ini akan membangun ulang skema <code><?= e(DB_NAME) ?></code> (3NF) dan mengisi <strong>2 akun pengguna</strong>, <strong>6 divisi</strong>, <strong>10 kriteria</strong>, <strong>100 karyawan</strong>, <strong>1.000 penilaian</strong>, serta menjalankan perhitungan awal SAW.</p>

                <?php if ($message !== null): ?>
                    <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= e($message) ?></div>
                    <?php if (!empty($top5)): ?>
                        <h6 class="fw-bold mt-3">Top 5 Best Employee Hasil Seeder:</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle">
                                <thead class="table-light">
                                <tr><th>Rank</th><th>ID</th><th>Nama Karyawan</th><th>Divisi</th><th class="text-end">Nilai V<sub>i</sub></th></tr>
                                </thead>
                                <tbody>
                                <?php foreach ($top5 as $r): ?>
                                    <tr>
                                        <td class="fw-bold">#<?= (int) $r['peringkat'] ?></td>
                                        <td><code><?= e($r['id_karyawan']) ?></code></td>
                                        <td><?= e($r['nama_karyawan']) ?></td>
                                        <td><?= e($r['nama_divisi']) ?></td>
                                        <td class="text-end fw-semibold"><?= e($r['nilai_preferensi_str']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    <a href="<?= e(appUrl('auth/login.php')) ?>" class="btn btn-primary mt-2"><i class="bi bi-box-arrow-in-right me-1"></i>Menuju Halaman Login</a>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" class="mt-3">
                    <?= csrfField() ?>
                    <div class="alert alert-warning small">
                        <i class="bi bi-exclamation-circle-fill me-1"></i>
                        <strong>Perhatian:</strong> Seluruh data lama di database <code><?= e(DB_NAME) ?></code> akan dihapus dan diganti dengan dataset awal deterministik (<code>mt_srand(20260401)</code>).
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="confirm_reset" name="confirm_reset" value="1" required>
                        <label class="form-check-label" for="confirm_reset">
                            Saya memahami bahwa data lama akan di-reset dan ingin menjalankan seeder sekarang.
                        </label>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-danger"><i class="bi bi-play-circle-fill me-1"></i>Jalankan Seeder Database</button>
                        <a href="<?= e(appUrl('index.php')) ?>" class="btn btn-outline-secondary">Kembali ke Aplikasi</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
}
