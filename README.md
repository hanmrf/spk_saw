# Sistem Pendukung Keputusan (SPK) Pemilihan Best Employee — Metode SAW

**Instansi:** PT. SOLUSI GLOBAL MANAJEMEN  
**Stack Teknologi:** PHP 8.1+ Native Modular (Zero Framework / Zero Composer), PDO MySQL, Bootstrap 5.3, Bootstrap Icons, Chart.js, DataTables Bootstrap 5  
**Database:** `db_spk_best_employee` (Skema Relasional 3NF — 6 Tabel Saling Berelasi)

---

## 1. Ringkasan Arsitektur Proyek

```text
spk_saw_sgm/
├── index.php                       # Dashboard Eksekutif (4 KPI Cards + 2 Chart.js + Top 5)
├── README.md                       # Dokumentasi instalasi & panduan sistem
├── assets/
│   └── css/
│       └── style.css               # Tema korporat Navy (#0F2942) + Slate (#F4F6F9)
├── auth/
│   ├── login.php                   # Autentikasi Bcrypt + session_regenerate_id + CSRF
│   └── logout.php                  # Logout aman dengan CSRF & penghapusan session
├── config/
│   └── database.php                # Koneksi PDO MySQL + auto-detect BASE_URL
├── database/
│   ├── schema.sql                  # DDL 6 tabel 3NF (pengguna, divisi, karyawan, kriteria, penilaian, hasil_keputusan)
│   ├── seeder.php                  # Seeder deterministik (mt_srand(20260401)) via CLI / Browser
│   └── db_spk_best_employee.sql    # Full SQL Dump siap impor langsung di phpMyAdmin
├── includes/
│   ├── auth.php                    # RBAC middleware, CSRF generator/validator, helper e()
│   ├── saw_engine.php              # Mesin SAW (Konversi 1-5, Normalisasi R, V_i, Tie-Breaker, Transaksi PDO)
│   ├── header.php                  # Header dashboard, topbar & flash alert
│   ├── sidebar.php                 # Navigasi responsif berbasis peran (Admin HRD / Direktur)
│   └── footer.php                  # CDN Bootstrap, DataTables BS5, Chart.js & lokalisasi ID
└── modules/
    ├── divisi.php                  # CRUD Data Divisi (cegah hapus jika masih ada karyawan)
    ├── karyawan.php                # CRUD 100 Data Karyawan (auto KYWxxx, filter divisi, DataTables)
    ├── kriteria.php                # Edit 10 Kriteria & Bobot (validasi keras total = 1.00 JS & PHP)
    ├── penilaian.php               # Matriks Pivot 100x10, Modal Edit, Download Template & Import CSV
    ├── proses_saw.php              # Eksekusi SAW & 4 Tab Audit Matriks (Mentah, Konversi, R, V_i)
    ├── laporan.php                 # Pusat Laporan Resmi
    └── cetak_laporan.php           # Cetak A4 (4 Laporan Resmi + SK Best Employee & Kop Surat)
```

---

## 2. Panduan Instalasi di Windows XAMPP

1. **Salin Folder Proyek**  
   Pastikan seluruh isi folder proyek berada di:
   ```text
   C:\xampp\htdocs\spk_saw_sgm\
   ```
2. **Aktifkan Layanan XAMPP**  
   Buka **XAMPP Control Panel**, lalu jalankan **Apache** dan **MySQL**.
3. **Siapkan Database (`db_spk_best_employee`)** — Pilih salah satu dari 2 cara berikut:
   - **Cara A (Direkomendasikan — Impor phpMyAdmin):**
     1. Buka `http://localhost/phpmyadmin`.
     2. Klik tab **Import**.
     3. Pilih file `database/db_spk_best_employee.sql`.
     4. Klik **Go / Import**. Database beserta 2 akun pengguna, 6 divisi, 10 kriteria, 100 karyawan, 1.000 penilaian, dan 100 hasil SAW langsung siap digunakan.
   - **Cara B (Seeder via CLI PHP XAMPP):**
     ```cmd
     cd C:\xampp\htdocs\spk_saw_sgm
     C:\xampp\php\php.exe database\seeder.php
     ```
     Atau melalui browser: buka `http://localhost/spk_saw_sgm/database/seeder.php` dan centang konfirmasi.
4. **Konfigurasi Koneksi (Opsional)**  
   Secara default `config/database.php` menggunakan kredensial XAMPP standar (`host: 127.0.0.1`, `user: root`, `password: ""`, `db: db_spk_best_employee`). Sesuaikan bila server MySQL Anda menggunakan password.
5. **Akses Aplikasi**  
   Buka browser dan kunjungi:
   ```text
   http://localhost/spk_saw_sgm/
   ```

---

## 3. Akun Login Default & Hak Akses (RBAC)

| Peran | Username | Password | Hak Akses |
| :--- | :--- | :--- | :--- |
| **Admin HRD** | `admin_hrd` | `password123` | Akses penuh: Dashboard, CRUD Divisi, CRUD Karyawan, Edit Kriteria & Bobot, Input/Import Penilaian, Jalankan Perhitungan SAW, Cetak 4 Laporan & SK. |
| **Direktur** | `direktur` | `password123` | Akses eksekutif (read-only): Dashboard, Tinjau 4 Tab Matriks & Hasil SAW, Cetak 4 Laporan Resmi & SK Best Employee. |

---

## 4. Ringkasan Kriteria SAW & Aturan Konversi

- **Total Kriteria:** 10 Kriteria (8 Benefit: `C1, C2, C3, C5, C6, C7, C8, C9` dan 2 Cost: `C4, C10`)
- **Total Bobot Wajib:** `1.00` (100%) — divalidasi di sisi klien (JS) dan ditolak di sisi server (PHP) apabila tidak tepat `1.00`.
- **Konversi Otomatis Nilai Mentah (0–100) ke Skala 1–5:** Menghindari risiko *division by zero* pada kriteria Cost (`C4`, `C10`) karena nilai konversi selalu berada pada rentang `1..5`.
- **Tie-Breaker Deterministik:** Apabila terdapat nilai preferensi (`V_i`) yang identik, peringkat ditentukan berurutan dari:
  1. `nilai_mentah` kriteria **C1** (DESC)
  2. `nilai_mentah` kriteria **C2** (DESC)
  3. `id_karyawan` (ASC)
  Catatan penyelesaian seri otomatis tersimpan pada kolom `catatan_tiebreaker`.
