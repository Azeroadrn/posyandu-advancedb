<?php
declare(strict_types=1);

/**
 * Modul Master Data Balita (HTML Polos Standar Tanpa CSS).
 * - Menampilkan daftar balita (JOIN warga + stored function hitungumur_bulan & hitung_jumlah_imunisasi).
 * - Menyediakan form tambah balita dengan validasi berat_lahir (1.00 - 6.00 kg, selaras trigger validasi_berat_lahir),
 *   prepared statement, dan penanganan try-catch PDOException.
 */

ob_start();
require_once __DIR__ . '/includes/auth_check.php';
$navHtml = (string) ob_get_clean();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/master_data.php';

$errors = [];
$successMessage = '';
if (!empty($_SESSION['flash_balita']) && is_string($_SESSION['flash_balita'])) {
    $successMessage = $_SESSION['flash_balita'];
    unset($_SESSION['flash_balita']);
}

$oldInput = [
    'id_balita' => '',
    'nik_ibu' => '',
    'nama_balita' => '',
    'tgl_lahir' => '',
    'jk' => '',
    'berat_lahir' => '',
    'panjang_lahir' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($oldInput) as $field) {
        $oldInput[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errors[] = 'Permintaan ditolak: token keamanan (CSRF) tidak valid.';
    } else {
        $validation = validateBalitaInput($_POST);
        if (!$validation['valid']) {
            http_response_code(400);
            $errors = $validation['errors'];
        } else {
            try {
                insertBalita($pdo, $validation['data']);
                $_SESSION['flash_balita'] = 'Data balita berhasil ditambahkan.';
                header('Location: balita.php');
                exit;
            } catch (PDOException $e) {
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                if ($driverCode === 1142) {
                    http_response_code(403);
                    $errors[] = 'Akses ditolak oleh database untuk role aktif saat ini: ' . $e->getMessage();
                } elseif ($driverCode === 1062) {
                    http_response_code(400);
                    $errors[] = 'Gagal menyimpan data balita: ID Balita sudah digunakan. Detail: ' . $e->getMessage();
                } elseif ($driverCode === 1452) {
                    http_response_code(400);
                    $errors[] = 'Gagal menyimpan data balita: NIK Ibu tidak ditemukan pada tabel warga. Detail: ' . $e->getMessage();
                } elseif ($driverCode === 1644 || (string) $e->getCode() === '45000') {
                    http_response_code(400);
                    $errors[] = 'Gagal menyimpan data balita (ditolak Trigger validasi_berat_lahir): ' . $e->getMessage();
                } else {
                    http_response_code(400);
                    $errors[] = 'Gagal menyimpan data balita (PDOException): ' . $e->getMessage();
                }
            }
        }
    }
}

$wargaOptions = [];
$balitaList = [];
try {
    $wargaOptions = fetchWargaOptions($pdo);
    $balitaList = fetchBalitaWithMotherAndAge($pdo);
} catch (PDOException $e) {
    http_response_code(500);
    $errors[] = 'Gagal memuat data balita/warga: ' . $e->getMessage();
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Balita - Sistem Informasi Posyandu</title>
    <link rel="stylesheet" href="css/gaya.css">
</head>
<body>
<?= $navHtml ?>
    <h1>Data Master Balita</h1>

<?php if ($successMessage !== ''): ?>
    <p><strong>Sukses:</strong> <?= escapeHtml($successMessage) ?></p>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <p><strong>Terjadi Kesalahan:</strong></p>
    <ul>
<?php foreach ($errors as $err): ?>
        <li><?= escapeHtml($err) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

    <h2>Tambah Data Balita</h2>
    <form method="post" action="balita.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <p>
            <label for="id_balita">ID Balita:</label><br>
            <input type="number" name="id_balita" id="id_balita" min="1" required value="<?= escapeHtml($oldInput['id_balita']) ?>">
        </p>
        <p>
            <label for="nik_ibu">Ibu (NIK - Nama Ibu):</label><br>
            <select name="nik_ibu" id="nik_ibu" required>
                <option value="">-- Pilih Ibu --</option>
<?php foreach ($wargaOptions as $warga): ?>
<?php
    $nik = (string) $warga['nik_ibu'];
    $namaIbu = (string) $warga['nama_ibu'];
    $selected = ($oldInput['nik_ibu'] === $nik) ? ' selected' : '';
?>
                <option value="<?= escapeHtml($nik) ?>"<?= $selected ?>><?= escapeHtml($nik . ' - ' . $namaIbu) ?></option>
<?php endforeach; ?>
            </select>
        </p>
        <p>
            <label for="nama_balita">Nama Balita:</label><br>
            <input type="text" name="nama_balita" id="nama_balita" maxlength="100" required value="<?= escapeHtml($oldInput['nama_balita']) ?>">
        </p>
        <p>
            <label for="tgl_lahir">Tanggal Lahir:</label><br>
            <input type="date" name="tgl_lahir" id="tgl_lahir" required value="<?= escapeHtml($oldInput['tgl_lahir']) ?>">
        </p>
        <p>
            <label for="jk">Jenis Kelamin:</label><br>
            <select name="jk" id="jk" required>
                <option value="">-- Pilih Jenis Kelamin --</option>
                <option value="L"<?= $oldInput['jk'] === 'L' ? ' selected' : '' ?>>Laki-laki (L)</option>
                <option value="P"<?= $oldInput['jk'] === 'P' ? ' selected' : '' ?>>Perempuan (P)</option>
            </select>
        </p>
        <p>
            <label for="berat_lahir">Berat Lahir (1.00 - 6.00 kg):</label><br>
            <input type="number" name="berat_lahir" id="berat_lahir" step="0.01" min="1.00" max="6.00" required value="<?= escapeHtml($oldInput['berat_lahir']) ?>">
        </p>
        <p>
            <label for="panjang_lahir">Panjang Lahir (cm):</label><br>
            <input type="number" name="panjang_lahir" id="panjang_lahir" step="0.1" min="1" max="150" value="<?= escapeHtml($oldInput['panjang_lahir']) ?>">
        </p>
        <p>
            <button type="submit">Tambah Balita</button>
        </p>
    </form>

    <hr>

    <h2>Daftar Balita</h2>
    <table border="1">
        <thead>
            <tr>
                <th>ID Balita</th>
                <th>Nama Balita</th>
                <th>NIK Ibu</th>
                <th>Nama Ibu</th>
                <th>Tanggal Lahir</th>
                <th>Umur (Bulan)</th>
                <th>JK</th>
                <th>Berat Lahir (kg)</th>
                <th>Panjang Lahir (cm)</th>
                <th>Jumlah Imunisasi</th>
            </tr>
        </thead>
        <tbody>
<?php if ($balitaList === []): ?>
            <tr>
                <td colspan="10">Belum ada data balita.</td>
            </tr>
<?php else: ?>
<?php foreach ($balitaList as $balita): ?>
            <tr>
                <td><?= escapeHtml((string) ($balita['id_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['nama_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['nik_ibu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['nama_ibu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['tgl_lahir'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['umur_bulan'] ?? '0')) ?></td>
                <td><?= escapeHtml((string) ($balita['jk'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($balita['berat_lahir'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($balita['panjang_lahir'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($balita['jumlah_imunisasi'] ?? '0')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>
</body>
</html>
