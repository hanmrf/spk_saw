-- ============================================================================
-- SKEMA DATABASE 3NF (THIRD NORMAL FORM)
-- SISTEM PENDUKUNG KEPUTUSAN (SPK) PEMILIHAN BEST EMPLOYEE METODE SAW
-- PT. SOLUSI GLOBAL MANAJEMEN
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `db_spk_best_employee`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `db_spk_best_employee`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `hasil_keputusan`;
DROP TABLE IF EXISTS `penilaian`;
DROP TABLE IF EXISTS `karyawan`;
DROP TABLE IF EXISTS `kriteria`;
DROP TABLE IF EXISTS `divisi`;
DROP TABLE IF EXISTS `pengguna`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel pengguna (RBAC: Admin HRD & Direktur)
CREATE TABLE `pengguna` (
    `id_pengguna` INT NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `peran` ENUM('Admin HRD', 'Direktur') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_pengguna`),
    UNIQUE KEY `uk_pengguna_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel divisi (DIV01 s.d. DIV06)
CREATE TABLE `divisi` (
    `id_divisi` VARCHAR(10) NOT NULL,
    `nama_divisi` VARCHAR(100) NOT NULL,
    `nama_manajer` VARCHAR(100) NOT NULL,
    PRIMARY KEY (`id_divisi`),
    UNIQUE KEY `uk_divisi_nama` (`nama_divisi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel karyawan (KYW001 s.d. KYW100)
CREATE TABLE `karyawan` (
    `id_karyawan` VARCHAR(10) NOT NULL,
    `nik` VARCHAR(20) NOT NULL,
    `nama_karyawan` VARCHAR(100) NOT NULL,
    `jabatan` VARCHAR(60) NOT NULL,
    `id_divisi` VARCHAR(10) NOT NULL,
    PRIMARY KEY (`id_karyawan`),
    UNIQUE KEY `uk_karyawan_nik` (`nik`),
    KEY `idx_karyawan_divisi` (`id_divisi`),
    CONSTRAINT `fk_karyawan_divisi`
        FOREIGN KEY (`id_divisi`) REFERENCES `divisi` (`id_divisi`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel kriteria (C1 s.d. C10, total bobot = 1.00)
CREATE TABLE `kriteria` (
    `id_kriteria` VARCHAR(5) NOT NULL,
    `nama_kriteria` VARCHAR(100) NOT NULL,
    `sifat` ENUM('Benefit', 'Cost') NOT NULL,
    `bobot` DECIMAL(4,2) NOT NULL,
    `keterangan` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id_kriteria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel penilaian (Relasi karyawan x kriteria, 1.000 baris)
CREATE TABLE `penilaian` (
    `id_penilaian` INT NOT NULL AUTO_INCREMENT,
    `id_karyawan` VARCHAR(10) NOT NULL,
    `id_kriteria` VARCHAR(5) NOT NULL,
    `nilai_mentah` DECIMAL(5,2) NOT NULL,
    `nilai_konversi` TINYINT NOT NULL,
    PRIMARY KEY (`id_penilaian`),
    UNIQUE KEY `uk_karyawan_kriteria` (`id_karyawan`, `id_kriteria`),
    KEY `idx_penilaian_kriteria` (`id_kriteria`),
    CONSTRAINT `fk_penilaian_karyawan`
        FOREIGN KEY (`id_karyawan`) REFERENCES `karyawan` (`id_karyawan`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_penilaian_kriteria`
        FOREIGN KEY (`id_kriteria`) REFERENCES `kriteria` (`id_kriteria`)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel hasil_keputusan (Output perhitungan SAW transaksional)
CREATE TABLE `hasil_keputusan` (
    `id_hasil` INT NOT NULL AUTO_INCREMENT,
    `id_karyawan` VARCHAR(10) NOT NULL,
    `nilai_preferensi` DECIMAL(6,4) NOT NULL,
    `peringkat` INT NOT NULL,
    `status` ENUM('Best Employee', 'Kandidat') NOT NULL,
    `catatan_tiebreaker` VARCHAR(100) NULL DEFAULT NULL,
    `periode` VARCHAR(20) NOT NULL DEFAULT '2026',
    `diproses_oleh` INT NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_hasil`),
    UNIQUE KEY `uk_hasil_karyawan` (`id_karyawan`),
    KEY `idx_hasil_peringkat` (`peringkat`),
    KEY `idx_hasil_pengguna` (`diproses_oleh`),
    CONSTRAINT `fk_hasil_karyawan`
        FOREIGN KEY (`id_karyawan`) REFERENCES `karyawan` (`id_karyawan`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_hasil_pengguna`
        FOREIGN KEY (`diproses_oleh`) REFERENCES `pengguna` (`id_pengguna`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
