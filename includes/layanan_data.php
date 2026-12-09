<?php
declare(strict_types=1);

/**
 * Fungsi Query, Validasi, Transaksi Pelayanan Atomik (ACID), Kalkulasi Z-Score WHO BB/U,
 * serta Rekapitulasi & Kandidat Pengarsipan (Step 3).
 */

/**
 * Mengambil daftar stok_batch (JOIN barang dan posyandu) untuk pemantauan nomor_batch & jumlah_sisa.
 *
 * @return list<array<string, mixed>>
 */
function fetchStokBatchMonitoring(PDO $pdo): array
{
    $sql = '
        SELECT sb.id_stok_batch,
               sb.nomor_batch,
               b.nama_barang,
               b.jenis,
               b.satuan,
               p.id_posyandu,
               p.nama_posyandu,
               sb.tgl_kedaluwarsa,
               sb.jumlah_sisa
        FROM stok_batch sb
        JOIN barang b ON sb.id_barang = b.id_barang
        JOIN posyandu p ON sb.id_posyandu = p.id_posyandu
        ORDER BY sb.id_stok_batch ASC
    ';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil seluruh data referensi dropdown untuk form input kunjungan pelayanan.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function fetchFormMasterOptions(PDO $pdo): array
{
    $balita = $pdo->query('SELECT id_balita, nama_balita, tgl_lahir, jk FROM balita ORDER BY id_balita ASC')
        ->fetchAll(PDO::FETCH_ASSOC);

    $posyandu = $pdo->query('SELECT id_posyandu, nama_posyandu FROM posyandu ORDER BY id_posyandu ASC')
        ->fetchAll(PDO::FETCH_ASSOC);

    $kader = $pdo->query('SELECT id_kader, nama_kader, jabatan_kader FROM kader ORDER BY id_kader ASC')
        ->fetchAll(PDO::FETCH_ASSOC);

    $jenisImunisasi = $pdo->query('SELECT id_jenis_imunisasi, nama_vaksin, jumlah_dosis FROM jenis_imunisasi ORDER BY id_jenis_imunisasi ASC')
        ->fetchAll(PDO::FETCH_ASSOC);

    $batchVaksin = $pdo->query("
        SELECT sb.id_stok_batch,
                sb.id_posyandu,
                sb.nomor_batch,
                b.nama_barang,
                p.nama_posyandu,
                sb.jumlah_sisa
        FROM stok_batch sb
        JOIN barang b ON sb.id_barang = b.id_barang
        JOIN posyandu p ON sb.id_posyandu = p.id_posyandu
        WHERE b.jenis = 'vaksin'
          AND sb.jumlah_sisa > 0
        ORDER BY sb.id_posyandu ASC, sb.id_stok_batch ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    return [
        'balita' => $balita,
        'posyandu' => $posyandu,
        'kader' => $kader,
        'jenis_imunisasi' => $jenisImunisasi,
        'batch_vaksin' => $batchVaksin,
    ];
}

/**
 * Memvalidasi input form kunjungan pelayanan & opsional imunisasi.
 *
 * @param array<string, mixed> $input
 * @return array{valid: bool, errors: list<string>, data: array<string, mixed>}
 */
function validateLayananInput(array $input): array
{
    $errors = [];

    $rawBalita = trim((string) ($input['id_balita'] ?? ''));
    if ($rawBalita === '' || preg_match('/^\d+$/', $rawBalita) !== 1 || (int) $rawBalita <= 0) {
        $errors[] = 'Balita wajib dipilih.';
    }

    $rawPosyandu = trim((string) ($input['id_posyandu'] ?? ''));
    if ($rawPosyandu === '' || preg_match('/^\d+$/', $rawPosyandu) !== 1 || (int) $rawPosyandu <= 0) {
        $errors[] = 'Posyandu wajib dipilih.';
    }

    $rawKader = trim((string) ($input['id_kader'] ?? ''));
    if ($rawKader === '' || preg_match('/^\d+$/', $rawKader) !== 1 || (int) $rawKader <= 0) {
        $errors[] = 'Kader pemeriksa wajib dipilih.';
    }

    $tglPeriksa = trim((string) ($input['tgl_periksa'] ?? ''));
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $tglPeriksa);
    if ($dt === false || $dt->format('Y-m-d') !== $tglPeriksa) {
        $errors[] = 'Tanggal periksa wajib berformat YYYY-MM-DD yang valid.';
    }

    $rawBb = trim((string) ($input['bb'] ?? ''));
    $bbFormatted = '0.0';
    if ($rawBb === '' || !is_numeric($rawBb)) {
        $errors[] = 'Berat badan (BB) wajib berupa angka (0.5 - 30.0 kg).';
    } else {
        $bbFloat = (float) $rawBb;
        if ($bbFloat < 0.5 || $bbFloat > 30.0) {
            $errors[] = 'Berat badan (BB) harus berada dalam rentang 0.5 - 30.0 kg.';
        } else {
            $bbFormatted = number_format($bbFloat, 1, '.', '');
        }
    }

    $rawTb = trim((string) ($input['tb'] ?? ''));
    $tbFormatted = '0.0';
    if ($rawTb === '' || !is_numeric($rawTb)) {
        $errors[] = 'Tinggi/panjang badan (TB) wajib berupa angka yang valid.';
    } else {
        $tbFloat = (float) $rawTb;
        if ($tbFloat <= 0.0 || $tbFloat > 200.0) {
            $errors[] = 'Tinggi/panjang badan (TB) harus lebih dari 0 dan maksimal 200.0 cm.';
        } else {
            $tbFormatted = number_format($tbFloat, 1, '.', '');
        }
    }

    $rawLk = trim((string) ($input['lk'] ?? ''));
    $lkFormatted = null;
    if ($rawLk !== '') {
        if (!is_numeric($rawLk)) {
            $errors[] = 'Lingkar kepala (LK) harus berupa angka yang valid.';
        } else {
            $lkFloat = (float) $rawLk;
            if ($lkFloat <= 0.0 || $lkFloat > 100.0) {
                $errors[] = 'Lingkar kepala (LK) harus lebih dari 0 dan maksimal 100.0 cm.';
            } else {
                $lkFormatted = number_format($lkFloat, 1, '.', '');
            }
        }
    }

    // Validasi opsional imunisasi: kosong semua -> tidak imunisasi; terisi sebagian -> error
    $rawJenisImun = trim((string) ($input['id_jenis_imunisasi'] ?? ''));
    $rawDosisKe = trim((string) ($input['dosis_ke'] ?? ''));
    $nomorBatch = trim((string) ($input['nomor_batch'] ?? ''));

    $withImunisasi = ($rawJenisImun !== '' || $rawDosisKe !== '' || $nomorBatch !== '');
    $idJenisImunisasi = null;
    $dosisKe = null;

    if ($withImunisasi) {
        if ($rawJenisImun === '' || preg_match('/^\d+$/', $rawJenisImun) !== 1 || (int) $rawJenisImun <= 0) {
            $errors[] = 'Jenis imunisasi wajib dipilih apabila melakukan pelayanan imunisasi.';
        } else {
            $idJenisImunisasi = (int) $rawJenisImun;
        }

        if ($rawDosisKe === '' || preg_match('/^\d+$/', $rawDosisKe) !== 1 || (int) $rawDosisKe <= 0) {
            $errors[] = 'Dosis ke- wajib berupa bilangan bulat positif apabila melakukan pelayanan imunisasi.';
        } else {
            $dosisKe = (int) $rawDosisKe;
        }

        if ($nomorBatch === '' || strlen($nomorBatch) > 30) {
            $errors[] = 'Nomor batch vaksin wajib dipilih apabila melakukan pelayanan imunisasi.';
        }
    }

    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'data' => [
            'id_balita' => (int) $rawBalita,
            'id_posyandu' => (int) $rawPosyandu,
            'id_kader' => (int) $rawKader,
            'tgl_periksa' => $tglPeriksa,
            'bb' => $bbFormatted,
            'tb' => $tbFormatted,
            'lk' => $lkFormatted,
            'with_imunisasi' => $withImunisasi,
            'id_jenis_imunisasi' => $idJenisImunisasi,
            'dosis_ke' => $dosisKe,
            'nomor_batch' => $withImunisasi ? $nomorBatch : null,
        ],
    ];
}

/**
 * Mengklasifikasikan status gizi BB/U berdasarkan nilai Z-Score (Standar Permenkes RI No. 2 Tahun 2020).
 */
function classifyBbuZScore(float $zScore): string
{
    if ($zScore < -3.0) {
        return 'Berat Badan Sangat Kurang (Gizi Buruk)';
    }
    if ($zScore < -2.0) {
        return 'Berat Badan Kurang (Gizi Kurang)';
    }
    if ($zScore <= 1.0) {
        return 'Berat Badan Normal (Gizi Baik)';
    }
    return 'Risiko Berat Badan Lebih (Gizi Lebih)';
}

/**
 * Menghitung Z-Score dan Status Gizi BB/U balita berdasarkan usia_bulan terdekat di tabel who_lms.
 *
 * @return array{
 *     nama_balita: string,
 *     jk: string,
 *     umur_bulan: int,
 *     ref_usia_bulan: int,
 *     median: float,
 *     sd: float,
 *     z_score: float,
 *     status_gizi: string
 * }
 */
function calculateNutritionalStatusBbu(PDO $pdo, int $idBalita, string $tglPeriksa, float $bb): array
{
    $stmtBalita = $pdo->prepare('
        SELECT nama_balita,
               jk,
               tgl_lahir,
               TIMESTAMPDIFF(MONTH, tgl_lahir, :tgl_periksa) AS umur_bulan
        FROM balita
        WHERE id_balita = :id_balita
    ');
    $stmtBalita->bindValue(':tgl_periksa', $tglPeriksa, PDO::PARAM_STR);
    $stmtBalita->bindValue(':id_balita', $idBalita, PDO::PARAM_INT);
    $stmtBalita->execute();

    $balita = $stmtBalita->fetch(PDO::FETCH_ASSOC);
    if ($balita === false) {
        throw new RuntimeException('Data balita tidak ditemukan untuk perhitungan status gizi.');
    }

    if ($tglPeriksa < (string) $balita['tgl_lahir']) {
        throw new RuntimeException('Tanggal periksa tidak boleh lebih awal dari tanggal lahir balita.');
    }

    $jk = (string) $balita['jk'];
    $umurBulan = max(0, (int) $balita['umur_bulan']);

    $stmtWho = $pdo->prepare("
        SELECT usia_bulan, median, sd
        FROM who_lms
        WHERE parameter = 'BB/U' AND jenis_kelamin = :jk
        ORDER BY ABS(usia_bulan - :umur_bulan) ASC, usia_bulan ASC
        LIMIT 1
    ");
    $stmtWho->bindValue(':jk', $jk, PDO::PARAM_STR);
    $stmtWho->bindValue(':umur_bulan', $umurBulan, PDO::PARAM_INT);
    $stmtWho->execute();

    $who = $stmtWho->fetch(PDO::FETCH_ASSOC);
    if ($who === false || (float) $who['sd'] <= 0.0) {
        throw new RuntimeException('Referensi WHO LMS (BB/U) tidak ditemukan.');
    }

    $median = (float) $who['median'];
    $sd = (float) $who['sd'];
    $zScore = round(($bb - $median) / $sd, 2);

    return [
        'nama_balita' => (string) $balita['nama_balita'],
        'jk' => $jk,
        'umur_bulan' => $umurBulan,
        'ref_usia_bulan' => (int) $who['usia_bulan'],
        'median' => $median,
        'sd' => $sd,
        'z_score' => $zScore,
        'status_gizi' => classifyBbuZScore($zScore),
    ];
}

/**
 * Menjalankan transaksi kunjungan pelayanan secara atomik (beginTransaction -> commit / rollBack).
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 * @throws Throwable Jika stok vaksin habis, duplikat UNIQUE, atau terjadi kegagalan database.
 */
function processAtomicServiceVisit(PDO $pdo, array $data): array
{
    $pdo->beginTransaction();

    try {
        // a. Hitung next id_pemeriksaan dengan penguncian baris dan INSERT ke pemeriksaan_balita
        $nextIdPemeriksaan = (int) $pdo
            ->query('SELECT COALESCE(MAX(id_pemeriksaan), 0) + 1 FROM pemeriksaan_balita FOR UPDATE')
            ->fetchColumn();

        $stmtPeriksa = $pdo->prepare('
            INSERT INTO pemeriksaan_balita (id_pemeriksaan, id_balita, id_posyandu, id_kader, tgl_periksa, bb, tb, lk)
            VALUES (:id_pemeriksaan, :id_balita, :id_posyandu, :id_kader, :tgl_periksa, :bb, :tb, :lk)
        ');
        $stmtPeriksa->bindValue(':id_pemeriksaan', $nextIdPemeriksaan, PDO::PARAM_INT);
        $stmtPeriksa->bindValue(':id_balita', (int) $data['id_balita'], PDO::PARAM_INT);
        $stmtPeriksa->bindValue(':id_posyandu', (int) $data['id_posyandu'], PDO::PARAM_INT);
        $stmtPeriksa->bindValue(':id_kader', (int) $data['id_kader'], PDO::PARAM_INT);
        $stmtPeriksa->bindValue(':tgl_periksa', (string) $data['tgl_periksa'], PDO::PARAM_STR);
        $stmtPeriksa->bindValue(':bb', (string) $data['bb'], PDO::PARAM_STR);
        $stmtPeriksa->bindValue(':tb', (string) $data['tb'], PDO::PARAM_STR);

        if ($data['lk'] === null || $data['lk'] === '') {
            $stmtPeriksa->bindValue(':lk', null, PDO::PARAM_NULL);
        } else {
            $stmtPeriksa->bindValue(':lk', (string) $data['lk'], PDO::PARAM_STR);
        }
        $stmtPeriksa->execute();

        // b. Jika imunisasi dipilih: cek stok_batch > 0 (FOR UPDATE) dan INSERT ke imunisasi
        //    (pengurangan jumlah_sisa 1 unit dieksekusi otomatis oleh trigger AFTER INSERT `krgi_stok_imunisasi`)
        $nextIdImunisasi = null;
        $usedBatch = null;

        if (!empty($data['with_imunisasi'])) {
            $nomorBatch = (string) $data['nomor_batch'];
            $stmtBatch = $pdo->prepare('
                SELECT id_stok_batch, nomor_batch, jumlah_sisa
                FROM stok_batch
                WHERE nomor_batch = :nomor_batch
                    AND id_posyandu = :id_posyandu
                ORDER BY id_stok_batch ASC
                LIMIT 1
                FOR UPDATE
            ');
            $stmtBatch->bindValue(':nomor_batch', $nomorBatch, PDO::PARAM_STR);
            $stmtBatch->bindValue(':id_posyandu', (int) $data['id_posyandu'], PDO::PARAM_INT);
            $stmtBatch->execute();

            $batchRow = $stmtBatch->fetch(PDO::FETCH_ASSOC);
            if ($batchRow === false) {
                throw new RuntimeException('Batch vaksin tidak terdaftar pada Posyandu yang dipilih.');
            }
            if ((int) $batchRow['jumlah_sisa'] <= 0) {
                throw new RuntimeException('Stok batch vaksin habis!');
            }

            $nextIdImunisasi = (int) $pdo
                ->query('SELECT COALESCE(MAX(id_imunisasi), 0) + 1 FROM imunisasi FOR UPDATE')
                ->fetchColumn();

            $stmtImun = $pdo->prepare('
                INSERT INTO imunisasi (id_imunisasi, id_balita, id_jenis_imunisasi, tgl_imunisasi, dosis_ke, nomor_batch)
                VALUES (:id_imunisasi, :id_balita, :id_jenis_imunisasi, :tgl_imunisasi, :dosis_ke, :nomor_batch)
            ');
            $stmtImun->bindValue(':id_imunisasi', $nextIdImunisasi, PDO::PARAM_INT);
            $stmtImun->bindValue(':id_balita', (int) $data['id_balita'], PDO::PARAM_INT);
            $stmtImun->bindValue(':id_jenis_imunisasi', (int) $data['id_jenis_imunisasi'], PDO::PARAM_INT);
            $stmtImun->bindValue(':tgl_imunisasi', (string) $data['tgl_periksa'], PDO::PARAM_STR);
            $stmtImun->bindValue(':dosis_ke', (int) $data['dosis_ke'], PDO::PARAM_INT);
            $stmtImun->bindValue(':nomor_batch', $nomorBatch, PDO::PARAM_STR);
            $stmtImun->execute();

            $usedBatch = $nomorBatch;
        }

        // c. Status gizi dihitung oleh Stored Procedure (masih di dalam transaksi, sebelum commit)
        $gizi = callStatusGiziProcedure($pdo, (int) $data['id_balita']);
        
        // d. Commit seluruh perubahan secara atomik
        $pdo->commit();

        return array_merge($gizi, [
            'id_pemeriksaan' => $nextIdPemeriksaan,
            'id_imunisasi' => $nextIdImunisasi,
            'nomor_batch' => $usedBatch,
            'dosis_ke' => $data['dosis_ke'] ?? null,
            'tgl_periksa' => (string) $data['tgl_periksa'],
            'bb' => (float) $data['bb'],
            'tb' => (float) $data['tb'],
            'lk' => ($data['lk'] === null || $data['lk'] === '') ? null : (float) $data['lk'],
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Mengambil angka simulasi rekapitulasi pelayanan dan sisa stok.
 *
 * @return array{
 *     tanggal_acuan: string,
 *     total_pemeriksaan: int,
 *     pemeriksaan_hari_ini: int,
 *     total_imunisasi: int,
 *     imunisasi_hari_ini: int,
 *     total_sisa_stok: int
 * }
 */
function fetchDailyRecapSimulation(PDO $pdo): array
{
    $tanggalAcuan = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    $totalPemeriksaan = (int) $pdo->query('SELECT COUNT(*) FROM pemeriksaan_balita')->fetchColumn();
    $pemeriksaanHariIni = (int) $pdo->query('SELECT COUNT(*) FROM pemeriksaan_balita WHERE tgl_periksa = CURDATE()')->fetchColumn();
    $totalImunisasi = (int) $pdo->query('SELECT COUNT(*) FROM imunisasi')->fetchColumn();
    $imunisasiHariIni = (int) $pdo->query('SELECT COUNT(*) FROM imunisasi WHERE tgl_imunisasi = CURDATE()')->fetchColumn();
    $totalSisaStok = (int) $pdo->query('SELECT COALESCE(SUM(jumlah_sisa), 0) FROM stok_batch')->fetchColumn();

    return [
        'tanggal_acuan' => $tanggalAcuan,
        'total_pemeriksaan' => $totalPemeriksaan,
        'pemeriksaan_hari_ini' => $pemeriksaanHariIni,
        'total_imunisasi' => $totalImunisasi,
        'imunisasi_hari_ini' => $imunisasiHariIni,
        'total_sisa_stok' => $totalSisaStok,
    ];
}

/**
 * Mengambil daftar riwayat pemeriksaan_balita yang berusia lebih dari 30 hari dari CURDATE()
 * sebagai kandidat pengarsipan.
 *
 * @return list<array<string, mixed>>
 */
function fetchArchiveCandidates(PDO $pdo): array
{
    $sql = '
        SELECT pb.id_pemeriksaan,
               pb.tgl_periksa,
               DATEDIFF(CURDATE(), pb.tgl_periksa) AS usia_hari,
               b.id_balita,
               b.nama_balita,
               p.nama_posyandu,
               k.nama_kader,
               pb.bb,
               pb.tb,
               pb.lk
        FROM pemeriksaan_balita pb
        JOIN balita b ON pb.id_balita = b.id_balita
        JOIN posyandu p ON pb.id_posyandu = p.id_posyandu
        JOIN kader k ON pb.id_kader = k.id_kader
        WHERE pb.tgl_periksa < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ORDER BY pb.tgl_periksa ASC, pb.id_pemeriksaan ASC
    ';

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil log rekapitulasi terjadwal dari tabel rekap_harian (diisi oleh Event `rekap_harian`).
 *
 * @return list<array<string, mixed>>
 */
function fetchRekapHarianLog(PDO $pdo): array
{
    $sql = '
        SELECT tanggal, total_pemeriksaan, total_imunisasi
        FROM rekap_harian
        WHERE tanggal = CURDATE()
        ORDER BY tanggal DESC
    ';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil daftar riwayat pemeriksaan yang telah dipindahkan ke tabel arsip_pemeriksaan_balita
 * oleh Event `arsip_dataold`.
 *
 * @return list<array<string, mixed>>
 */
function fetchArchivedPemeriksaan(PDO $pdo): array
{
    $sql = '
        SELECT apb.id_pemeriksaan,
               apb.tgl_periksa,
               b.id_balita,
               b.nama_balita,
               p.nama_posyandu,
               k.nama_kader,
               apb.bb,
               apb.tb,
               apb.lk
        FROM arsip_pemeriksaan_balita apb
        LEFT JOIN balita b ON apb.id_balita = b.id_balita
        LEFT JOIN posyandu p ON apb.id_posyandu = p.id_posyandu
        LEFT JOIN kader k ON apb.id_kader = k.id_kader
        ORDER BY apb.tgl_periksa DESC, apb.id_pemeriksaan DESC
    ';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Memanggil Stored Procedure sp_rekap_imunisasi_bulanan(p_bulan, p_id_posyandu).
 *
 * @return list<array<string, mixed>>
 */
function fetchMonthlyImmunizationRecap(PDO $pdo, string $bulan, int $idPosyandu): array
{
    $stmt = $pdo->prepare('CALL sp_rekap_imunisasi_bulanan(:bulan, :id_posyandu)');
    $stmt->bindValue(':bulan', $bulan, PDO::PARAM_STR);
    $stmt->bindValue(':id_posyandu', $idPosyandu, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    return $rows;
}

/** Memanggil Stored Procedure sp_cek_status_gizi (memakai pemeriksaan terbaru balita). */
function callStatusGiziProcedure(PDO $pdo, int $idBalita): array
{
    $stmt = $pdo->prepare('CALL sp_cek_status_gizi(:id_balita)');
    $stmt->bindValue(':id_balita', $idBalita, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    if ($row === false || !isset($row['status_gizi'])) {
        $alasan = is_array($row) ? (string) ($row['pesan'] ?? '') : '';
        throw new RuntimeException($alasan !== '' ? $alasan : 'Status gizi tidak dapat dihitung.');
    }

    return [
        'nama_balita' => (string) $row['nama_balita'],
        'umur_bulan' => (int) $row['usia_bulan'],
        'z_score' => (float) $row['z_score'],
        'status_gizi' => (string) $row['status_gizi'],
    ];
}

/** Memanggil Stored Procedure sp_catat_layanan_posyandu (tanggal periksa = CURDATE di procedure). */
function callCatatLayananProcedure(PDO $pdo, array $d): void
{
    $stmt = $pdo->prepare('CALL sp_catat_layanan_posyandu(:b, :p, :k, :bb, :tb, :lk, :jenis, :dosis, :batch)');
    $stmt->bindValue(':b', (int) $d['id_balita'], PDO::PARAM_INT);
    $stmt->bindValue(':p', (int) $d['id_posyandu'], PDO::PARAM_INT);
    $stmt->bindValue(':k', (int) $d['id_kader'], PDO::PARAM_INT);
    $stmt->bindValue(':bb', (string) $d['bb'], PDO::PARAM_STR);
    $stmt->bindValue(':tb', (string) $d['tb'], PDO::PARAM_STR);
    $stmt->bindValue(':lk', $d['lk'], $d['lk'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':jenis', $d['id_jenis_imunisasi'], $d['id_jenis_imunisasi'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':dosis', $d['dosis_ke'], $d['dosis_ke'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':batch', $d['nomor_batch'], $d['nomor_batch'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->execute();
    $stmt->closeCursor();
}