<?php
/**
 * Mesin Perhitungan Simple Additive Weighting (SAW)
 * PT. SOLUSI GLOBAL MANAJEMEN
 *
 * Fitur Auditabel:
 * 1. Konversi otomatis nilai mentah (0-100) ke skala ordinal (1-5) untuk Benefit & Cost.
 * 2. Validasi ketat total bobot kriteria == 1.00 (toleransi 0.0001).
 * 3. Validasi kelengkapan matriks penilaian (seluruh karyawan memiliki lengkap 10 kriteria).
 * 4. Normalisasi Matriks R bebas division-by-zero (nilai_konversi >= 1).
 * 5. Perankingan Nilai Preferensi (V_i) + Tie-Breaker Deterministik (C1 -> C2 -> ID Karyawan).
 * 6. Penyimpanan transaksional PDO (beginTransaction / commit / rollBack).
 */

declare(strict_types=1);

/**
 * Mengonversi nilai mentah (0.00 - 100.00) ke skala ordinal (1 - 5).
 *
 * Atribut Benefit (C1, C2, C3, C5, C6, C7, C8, C9):
 *   90.00 - 100.00 => 5 (Sangat Baik)
 *   80.00 - 89.99  => 4 (Baik)
 *   70.00 - 79.99  => 3 (Cukup)
 *   60.00 - 69.99  => 2 (Kurang)
 *   < 60.00        => 1 (Sangat Kurang)
 *
 * Atribut Cost (C4, C10 — semakin rendah semakin baik):
 *   0.00  - 5.00   => 1 (Sangat Rendah / Terbaik)
 *   5.01  - 10.00  => 2 (Rendah)
 *   10.01 - 20.00  => 3 (Sedang)
 *   20.01 - 30.00  => 4 (Tinggi)
 *   > 30.00        => 5 (Sangat Tinggi / Terburuk)
 *
 * @param float  $nilaiMentah Nilai mentah 0-100
 * @param string $sifat       'Benefit' atau 'Cost'
 * @return int Skala 1..5
 */
function konversiSkala(float $nilaiMentah, string $sifat): int
{
    $nilai = round($nilaiMentah, 2);

    if ($nilai < 0.0 || $nilai > 100.0) {
        throw new InvalidArgumentException(
            sprintf('Nilai mentah (%.2f) di luar rentang yang diizinkan (0.00 - 100.00).', $nilai)
        );
    }

    if (strcasecmp($sifat, 'Benefit') === 0) {
        if ($nilai >= 90.00) {
            return 5;
        }
        if ($nilai >= 80.00) {
            return 4;
        }
        if ($nilai >= 70.00) {
            return 3;
        }
        if ($nilai >= 60.00) {
            return 2;
        }
        return 1;
    }

    if (strcasecmp($sifat, 'Cost') === 0) {
        if ($nilai <= 5.00) {
            return 1;
        }
        if ($nilai <= 10.00) {
            return 2;
        }
        if ($nilai <= 20.00) {
            return 3;
        }
        if ($nilai <= 30.00) {
            return 4;
        }
        return 5;
    }

    throw new InvalidArgumentException('Sifat kriteria tidak dikenali: ' . $sifat);
}

/**
 * Mengambil seluruh kriteria terurut secara natural (C1, C2, ..., C10).
 *
 * @return array<int, array<string, mixed>>
 */
function getKriteriaTerurut(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id_kriteria, nama_kriteria, sifat, bobot, keterangan FROM kriteria');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    usort($rows, static function (array $a, array $b): int {
        return strnatcmp((string) $a['id_kriteria'], (string) $b['id_kriteria']);
    });

    return $rows;
}

/**
 * Validasi total bobot kriteria harus sama dengan 1.00 (toleransi 0.0001).
 *
 * @return array{valid: bool, total_bobot: float, jumlah_kriteria: int, message: string}
 */
function validasiBobot(PDO $pdo): array
{
    $kriteria = getKriteriaTerurut($pdo);
    $jumlah = count($kriteria);

    if ($jumlah === 0) {
        return [
            'valid'           => false,
            'total_bobot'     => 0.0,
            'jumlah_kriteria' => 0,
            'message'         => 'Data kriteria masih kosong. Tidak dapat menjalankan perhitungan SAW.',
        ];
    }

    $totalBobot = 0.0;
    foreach ($kriteria as $k) {
        $b = (float) $k['bobot'];
        if ($b <= 0.0) {
            return [
                'valid'           => false,
                'total_bobot'     => round($totalBobot, 4),
                'jumlah_kriteria' => $jumlah,
                'message'         => sprintf('Bobot kriteria %s harus lebih besar dari 0.', $k['id_kriteria']),
            ];
        }
        $totalBobot += $b;
    }

    $totalBobot = round($totalBobot, 4);
    $isValid = abs($totalBobot - 1.00) <= 0.0001;

    return [
        'valid'           => $isValid,
        'total_bobot'     => $totalBobot,
        'jumlah_kriteria' => $jumlah,
        'message'         => $isValid
            ? 'Total bobot kriteria valid (1.00 / 100%).'
            : sprintf(
                'Validasi bobot gagal! Total bobot saat ini adalah %.2f (%.0f%%). Total bobot kriteria wajib tepat 1.00 (100%%).',
                $totalBobot,
                $totalBobot * 100
            ),
    ];
}

/**
 * Menghitung seluruh tahapan SAW secara murni dari array data (dapat diuji unit secara langsung maupun lewat DB).
 *
 * @param array<int, array<string, mixed>> $kriteriaList Daftar kriteria terurut (C1..C10)
 * @param array<int, array<string, mixed>> $karyawanList Daftar karyawan lengkap (id_karyawan, nik, nama_karyawan, jabatan, id_divisi, nama_divisi)
 * @param array<string, array<string, array{nilai_mentah: float, nilai_konversi: int}>> $penilaianMap Map [id_karyawan][id_kriteria]
 * @return array<string, mixed> Struktur lengkap matriks mentah, konversi, pembagi max/min, matriks R, dan ranking hasil akhir
 */
function kalkulasiSAWCore(array $kriteriaList, array $karyawanList, array $penilaianMap): array
{
    $jumlahKriteria = count($kriteriaList);
    if ($jumlahKriteria === 0) {
        throw new RuntimeException('Daftar kriteria kosong.');
    }
    if (count($karyawanList) === 0) {
        throw new RuntimeException('Data karyawan kosong. Tidak ada alternatif untuk dihitung.');
    }

    // 1. Validasi total bobot == 1.00
    $totalBobot = 0.0;
    $kriteriaById = [];
    foreach ($kriteriaList as $k) {
        $idK = (string) $k['id_kriteria'];
        $bobot = (float) $k['bobot'];
        if ($bobot <= 0.0) {
            throw new RuntimeException("Bobot kriteria {$idK} tidak valid (harus > 0).");
        }
        $totalBobot += $bobot;
        $kriteriaById[$idK] = $k;
    }

    if (abs($totalBobot - 1.00) > 0.0001) {
        throw new RuntimeException(
            sprintf('Total bobot kriteria adalah %.4f, wajib tepat 1.00 sebelum perhitungan SAW dijalankan.', $totalBobot)
        );
    }

    // 2. Validasi kelengkapan data penilaian (setiap karyawan wajib punya tepat seluruh kriteria)
    $tidakLengkap = [];
    foreach ($karyawanList as $kar) {
        $idKar = (string) $kar['id_karyawan'];
        $rowNilai = $penilaianMap[$idKar] ?? [];
        $kurang = [];
        foreach ($kriteriaById as $idK => $kInfo) {
            if (!isset($rowNilai[$idK])) {
                $kurang[] = $idK;
            }
        }
        if (!empty($kurang)) {
            $tidakLengkap[] = sprintf('%s (%s) kurang: %s', $idKar, $kar['nama_karyawan'], implode(', ', $kurang));
        }
    }

    if (!empty($tidakLengkap)) {
        $contoh = array_slice($tidakLengkap, 0, 5);
        $sisa = count($tidakLengkap) - count($contoh);
        $detail = implode('; ', $contoh) . ($sisa > 0 ? " (+{$sisa} karyawan lainnya)" : '');
        throw new RuntimeException(
            sprintf(
                'Data penilaian belum lengkap untuk %d karyawan. Setiap karyawan wajib memiliki lengkap %d nilai kriteria. Detail: %s',
                count($tidakLengkap),
                $jumlahKriteria,
                $detail
            )
        );
    }

    // 3. Cari Nilai Pembagi: max(x_ij) untuk Benefit, min(x_ij) untuk Cost pada nilai_konversi
    $pembagi = [];
    foreach ($kriteriaList as $k) {
        $idK = (string) $k['id_kriteria'];
        $sifat = (string) $k['sifat'];
        $kolomKonversi = [];

        foreach ($karyawanList as $kar) {
            $idKar = (string) $kar['id_karyawan'];
            $x = (int) $penilaianMap[$idKar][$idK]['nilai_konversi'];
            if ($x < 1 || $x > 5) {
                throw new RuntimeException(
                    sprintf('Nilai konversi tidak valid (%d) pada karyawan %s kriteria %s. Harus pada skala 1-5.', $x, $idKar, $idK)
                );
            }
            $kolomKonversi[] = $x;
        }

        if (strcasecmp($sifat, 'Benefit') === 0) {
            $val = max($kolomKonversi);
            if ($val <= 0) {
                throw new RuntimeException("Nilai maksimum kriteria Benefit {$idK} adalah 0 (division by zero).");
            }
            $pembagi[$idK] = [
                'tipe'  => 'MAX',
                'nilai' => (int) $val,
            ];
        } else {
            $val = min($kolomKonversi);
            if ($val <= 0) {
                throw new RuntimeException("Nilai minimum kriteria Cost {$idK} adalah 0 (division by zero).");
            }
            $pembagi[$idK] = [
                'tipe'  => 'MIN',
                'nilai' => (int) $val,
            ];
        }
    }

    // 4. Normalisasi Matriks (R) dan Kalkulasi Nilai Preferensi (V_i)
    $matriksNormalisasi = [];
    $hasilList = [];

    foreach ($karyawanList as $kar) {
        $idKar = (string) $kar['id_karyawan'];
        $rRow = [];
        $vTotal = 0.0;

        foreach ($kriteriaList as $k) {
            $idK = (string) $k['id_kriteria'];
            $sifat = (string) $k['sifat'];
            $bobot = (float) $k['bobot'];
            $x = (int) $penilaianMap[$idKar][$idK]['nilai_konversi'];
            $div = $pembagi[$idK]['nilai'];

            if (strcasecmp($sifat, 'Benefit') === 0) {
                $r = $x / $div;
            } else {
                // Cost: min(x_ij) / x_ij — x >= 1 selalu aman dari division by zero
                $r = $div / $x;
            }

            $rRow[$idK] = round($r, 4);
            $vTotal += ($bobot * $r);
        }

        $vRounded = round($vTotal, 4);
        $matriksNormalisasi[$idKar] = $rRow;

        $hasilList[] = [
            'id_karyawan'       => $idKar,
            'nik'               => (string) ($kar['nik'] ?? ''),
            'nama_karyawan'     => (string) ($kar['nama_karyawan'] ?? ''),
            'jabatan'           => (string) ($kar['jabatan'] ?? ''),
            'id_divisi'         => (string) ($kar['id_divisi'] ?? ''),
            'nama_divisi'       => (string) ($kar['nama_divisi'] ?? ''),
            'nilai_preferensi'  => $vRounded,
            'nilai_preferensi_str' => number_format($vRounded, 4, '.', ''),
            'raw_c1'            => isset($penilaianMap[$idKar]['C1']) ? (float) $penilaianMap[$idKar]['C1']['nilai_mentah'] : 0.0,
            'raw_c2'            => isset($penilaianMap[$idKar]['C2']) ? (float) $penilaianMap[$idKar]['C2']['nilai_mentah'] : 0.0,
            'peringkat'         => 0,
            'status'            => 'Kandidat',
            'catatan_tiebreaker'=> null,
        ];
    }

    // 5. Pengurutan DESC + Tie-Breaker Deterministik:
    //    1) nilai_preferensi (DESC)
    //    2) nilai_mentah C1 (DESC)
    //    3) nilai_mentah C2 (DESC)
    //    4) id_karyawan (ASC)
    usort($hasilList, static function (array $a, array $b): int {
        $cmpV = $b['nilai_preferensi'] <=> $a['nilai_preferensi'];
        if ($cmpV !== 0) {
            return $cmpV;
        }
        $cmpC1 = $b['raw_c1'] <=> $a['raw_c1'];
        if ($cmpC1 !== 0) {
            return $cmpC1;
        }
        $cmpC2 = $b['raw_c2'] <=> $a['raw_c2'];
        if ($cmpC2 !== 0) {
            return $cmpC2;
        }
        return strcmp($a['id_karyawan'], $b['id_karyawan']);
    });

    // 6. Penetapan Peringkat, Status Best Employee, dan Catatan Tie-Breaker Transparan
    $groupsByV = [];
    foreach ($hasilList as $idx => $item) {
        $keyV = $item['nilai_preferensi_str'];
        $groupsByV[$keyV][] = $idx;
    }

    foreach ($hasilList as $idx => &$item) {
        $item['peringkat'] = $idx + 1;
        $item['status'] = ($idx === 0) ? 'Best Employee' : 'Kandidat';
    }
    unset($item);

    foreach ($groupsByV as $keyV => $indices) {
        $countGroup = count($indices);
        if ($countGroup <= 1) {
            continue;
        }

        // Terdapat skor preferensi identik di antara >= 2 karyawan
        foreach ($indices as $pos => $idx) {
            $curr = $hasilList[$idx];
            if ($pos < $countGroup - 1) {
                $next = $hasilList[$indices[$pos + 1]];
                if ($curr['raw_c1'] > $next['raw_c1']) {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Unggul di Nilai Mentah C1 (%.2f vs %.2f)',
                        $curr['raw_c1'],
                        $next['raw_c1']
                    );
                } elseif ($curr['raw_c2'] > $next['raw_c2']) {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Unggul di Nilai Mentah C2 (%.2f vs %.2f)',
                        $curr['raw_c2'],
                        $next['raw_c2']
                    );
                } else {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Unggul urutan ID Karyawan (%s < %s)',
                        $curr['id_karyawan'],
                        $next['id_karyawan']
                    );
                }
            } else {
                $prev = $hasilList[$indices[$pos - 1]];
                if ($prev['raw_c1'] > $curr['raw_c1']) {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Seri V_i; kalah di Nilai Mentah C1 (%.2f)',
                        $curr['raw_c1']
                    );
                } elseif ($prev['raw_c2'] > $curr['raw_c2']) {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Seri V_i; kalah di Nilai Mentah C2 (%.2f)',
                        $curr['raw_c2']
                    );
                } else {
                    $hasilList[$idx]['catatan_tiebreaker'] = sprintf(
                        'Seri V_i; urutan ID Karyawan (%s)',
                        $curr['id_karyawan']
                    );
                }
            }
        }
    }

    return [
        'kriteria'            => $kriteriaList,
        'karyawan'            => $karyawanList,
        'penilaian_map'       => $penilaianMap,
        'pembagi'             => $pembagi,
        'matriks_normalisasi' => $matriksNormalisasi,
        'hasil'               => $hasilList,
        'total_bobot'         => round($totalBobot, 4),
    ];
}

/**
 * Mengambil seluruh data dari database dan menjalankan kalkulasi matriks SAW (tanpa menulis ke DB).
 * Berguna untuk menampilkan 4 Tab audit matriks secara real-time di halaman proses_saw.php.
 *
 * @return array<string, mixed>
 */
function muatDanHitungMatriksSAW(PDO $pdo): array
{
    $kriteriaList = getKriteriaTerurut($pdo);

    $stmtKar = $pdo->query(
        'SELECT k.id_karyawan, k.nik, k.nama_karyawan, k.jabatan, k.id_divisi, d.nama_divisi
         FROM karyawan k
         INNER JOIN divisi d ON d.id_divisi = k.id_divisi
         ORDER BY k.id_karyawan ASC'
    );
    $karyawanList = $stmtKar->fetchAll(PDO::FETCH_ASSOC);

    $stmtPen = $pdo->query(
        'SELECT id_karyawan, id_kriteria, nilai_mentah, nilai_konversi FROM penilaian'
    );
    $penilaianMap = [];
    while ($row = $stmtPen->fetch(PDO::FETCH_ASSOC)) {
        $penilaianMap[$row['id_karyawan']][$row['id_kriteria']] = [
            'nilai_mentah'   => (float) $row['nilai_mentah'],
            'nilai_konversi' => (int) $row['nilai_konversi'],
        ];
    }

    return kalkulasiSAWCore($kriteriaList, $karyawanList, $penilaianMap);
}

/**
 * Menjalankan proses SAW secara penuh dan menyimpannya ke tabel `hasil_keputusan` secara transaksional.
 *
 * @param PDO    $pdo          Koneksi PDO aktif
 * @param int    $diprosesOleh ID pengguna yang mengeksekusi proses
 * @param string $periode      Periode penilaian (default '2026')
 * @return array<string, mixed> Hasil lengkap kalkulasi SAW
 */
function jalankanProsesSAW(PDO $pdo, int $diprosesOleh, string $periode = '2026'): array
{
    // Pra-validasi bobot
    $cekBobot = validasiBobot($pdo);
    if (!$cekBobot['valid']) {
        throw new RuntimeException($cekBobot['message']);
    }

    // Hitung seluruh matriks & peringkat (memvalidasi kelengkapan 10 kriteria per karyawan)
    $kalkulasi = muatDanHitungMatriksSAW($pdo);
    $hasilList = $kalkulasi['hasil'];

    // Simpan ke tabel hasil_keputusan secara transaksional
    $startedTx = false;
    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $pdo->exec('DELETE FROM hasil_keputusan');

        $sqlInsert = 'INSERT INTO hasil_keputusan
            (id_karyawan, nilai_preferensi, peringkat, status, catatan_tiebreaker, periode, diproses_oleh)
            VALUES (:id_karyawan, :nilai_preferensi, :peringkat, :status, :catatan_tiebreaker, :periode, :diproses_oleh)';
        $stmt = $pdo->prepare($sqlInsert);

        foreach ($hasilList as $row) {
            $stmt->execute([
                ':id_karyawan'        => $row['id_karyawan'],
                ':nilai_preferensi'   => $row['nilai_preferensi_str'],
                ':peringkat'          => $row['peringkat'],
                ':status'             => $row['status'],
                ':catatan_tiebreaker' => $row['catatan_tiebreaker'],
                ':periode'            => $periode,
                ':diproses_oleh'      => $diprosesOleh,
            ]);
        }

        if ($startedTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $kalkulasi;
}
