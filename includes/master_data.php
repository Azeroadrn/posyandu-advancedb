<?php
declare(strict_types=1);

/**
 * Fungsi Query & Validasi untuk Modul Dashboard dan Master Data (Balita & Kader).
 */

/**
 * Mengambil seluruh baris dari view_laporan_transaksi_bulanan.
 *
 * @return list<array<string, mixed>>
 */
function fetchMonthlyTransactionReport(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM view_laporan_transaksi_bulanan');
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil total sisa stok per posyandu menggunakan stored function total_stok_posyandu().
 *
 * @return list<array<string, mixed>>
 */
function fetchStockSummaryPerPosyandu(PDO $pdo): array
{
    $sql = '
        SELECT p.id_posyandu,
               p.nama_posyandu,
               p.kelurahan,
               total_stok_posyandu(p.id_posyandu) AS total_sisa_stok
        FROM posyandu p
        ORDER BY p.id_posyandu ASC
    ';
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil daftar balita beserta nama_ibu (JOIN warga), umur bulan (hitungumur_bulan),
 * dan riwayat jumlah imunisasi (hitung_jumlah_imunisasi).
 *
 * @return list<array<string, mixed>>
 */
function fetchBalitaWithMotherAndAge(PDO $pdo): array
{
    $sql = '
        SELECT b.id_balita,
               b.nik_ibu,
               w.nama_ibu,
               b.nama_balita,
               b.tgl_lahir,
               hitungumur_bulan(b.id_balita) AS umur_bulan,
               hitung_jumlah_imunisasi(b.id_balita) AS jumlah_imunisasi,
               b.jk,
               b.berat_lahir,
               b.panjang_lahir
        FROM balita b
        JOIN warga w ON b.nik_ibu = w.nik_ibu
        ORDER BY b.id_balita ASC
    ';
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil daftar warga (ibu) untuk pilihan dropdown nik_ibu.
 *
 * @return list<array{nik_ibu: string, nama_ibu: string}>
 */
function fetchWargaOptions(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT nik_ibu, nama_ibu FROM warga ORDER BY nama_ibu ASC');
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Memvalidasi input form tambah balita termasuk rentang berat_lahir (1.00 - 6.00 kg,
 * selaras dengan trigger BEFORE INSERT `validasi_berat_lahir`).
 *
 * @param array<string, mixed> $input
 * @return array{valid: bool, errors: list<string>, data: array<string, mixed>}
 */
function validateBalitaInput(array $input): array
{
    $errors = [];

    $rawId = trim((string) ($input['id_balita'] ?? ''));
    if ($rawId === '' || preg_match('/^\d+$/', $rawId) !== 1 || (int) $rawId <= 0) {
        $errors[] = 'ID Balita wajib berupa bilangan bulat positif.';
    }
    $idBalita = (int) $rawId;

    $nikIbu = trim((string) ($input['nik_ibu'] ?? ''));
    if ($nikIbu === '' || strlen($nikIbu) > 16) {
        $errors[] = 'NIK Ibu wajib dipilih dari daftar warga.';
    }

    $namaBalita = trim((string) ($input['nama_balita'] ?? ''));
    $namaLen = function_exists('mb_strlen') ? mb_strlen($namaBalita, 'UTF-8') : strlen($namaBalita);
    if ($namaBalita === '' || $namaLen > 100) {
        $errors[] = 'Nama Balita wajib diisi (maksimal 100 karakter).';
    }

    $tglLahir = trim((string) ($input['tgl_lahir'] ?? ''));
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $tglLahir);
    if ($dt === false || $dt->format('Y-m-d') !== $tglLahir) {
        $errors[] = 'Tanggal lahir wajib berformat YYYY-MM-DD yang valid.';
    } elseif ($tglLahir > date('Y-m-d')) {
        $errors[] = 'Tanggal lahir tidak boleh melebihi tanggal hari ini.';
    }

    $jk = strtoupper(trim((string) ($input['jk'] ?? '')));
    if (!in_array($jk, ['L', 'P'], true)) {
        $errors[] = 'Jenis kelamin wajib dipilih (L atau P).';
    }

    $rawBerat = trim((string) ($input['berat_lahir'] ?? ''));
    $beratLahir = null;
    if ($rawBerat === '' || !is_numeric($rawBerat)) {
        $errors[] = 'Berat lahir wajib berupa angka antara 1.00 sampai 6.00 kg.';
    } else {
        $beratFloat = (float) $rawBerat;
        if ($beratFloat < 1.00 || $beratFloat > 6.00) {
            $errors[] = 'Berat lahir harus berada dalam rentang 1.00 - 6.00 kg.';
        } else {
            $beratLahir = number_format($beratFloat, 2, '.', '');
        }
    }

    $rawPanjang = trim((string) ($input['panjang_lahir'] ?? ''));
    $panjangLahir = null;
    if ($rawPanjang !== '') {
        if (!is_numeric($rawPanjang)) {
            $errors[] = 'Panjang lahir harus berupa angka yang valid.';
        } else {
            $panjangFloat = (float) $rawPanjang;
            if ($panjangFloat <= 0.0 || $panjangFloat > 150.0) {
                $errors[] = 'Panjang lahir harus lebih dari 0 dan maksimal 150.0 cm.';
            } else {
                $panjangLahir = number_format($panjangFloat, 1, '.', '');
            }
        }
    }

    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'data' => [
            'id_balita' => $idBalita,
            'nik_ibu' => $nikIbu,
            'nama_balita' => $namaBalita,
            'tgl_lahir' => $tglLahir,
            'jk' => $jk,
            'berat_lahir' => $beratLahir,
            'panjang_lahir' => $panjangLahir,
        ],
    ];
}

/**
 * Menyimpan baris balita baru menggunakan prepared statement.
 *
 * @param array<string, mixed> $data Data hasil validateBalitaInput()['data']
 * @throws PDOException
 */
function insertBalita(PDO $pdo, array $data): void
{
    $sql = '
        INSERT INTO balita (id_balita, nik_ibu, nama_balita, tgl_lahir, jk, berat_lahir, panjang_lahir)
        VALUES (:id_balita, :nik_ibu, :nama_balita, :tgl_lahir, :jk, :berat_lahir, :panjang_lahir)
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id_balita', (int) $data['id_balita'], PDO::PARAM_INT);
    $stmt->bindValue(':nik_ibu', (string) $data['nik_ibu'], PDO::PARAM_STR);
    $stmt->bindValue(':nama_balita', (string) $data['nama_balita'], PDO::PARAM_STR);
    $stmt->bindValue(':tgl_lahir', (string) $data['tgl_lahir'], PDO::PARAM_STR);
    $stmt->bindValue(':jk', (string) $data['jk'], PDO::PARAM_STR);
    $stmt->bindValue(':berat_lahir', (string) $data['berat_lahir'], PDO::PARAM_STR);

    if ($data['panjang_lahir'] === null) {
        $stmt->bindValue(':panjang_lahir', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':panjang_lahir', (string) $data['panjang_lahir'], PDO::PARAM_STR);
    }

    $stmt->execute();
}

/**
 * Mengambil seluruh daftar kader.
 *
 * @return list<array<string, mixed>>
 */
function fetchAllKader(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id_kader, nama_kader, jabatan_kader FROM kader ORDER BY id_kader ASC');
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Menghapus data kader berdasarkan id_kader menggunakan prepared statement.
 * Akan melempar PDOException jika kader masih terikat foreign key di penugasan_kader / pemeriksaan_balita.
 *
 * @throws PDOException
 */
function deleteKaderById(PDO $pdo, int $idKader): bool
{
    $stmt = $pdo->prepare('DELETE FROM kader WHERE id_kader = :id_kader');
    $stmt->bindValue(':id_kader', $idKader, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}
