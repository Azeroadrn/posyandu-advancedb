<?php
declare(strict_types=1);

/**
 * Modul Transaksi Pelayanan Posyandu Atomik.
 * - Menampilkan tabel pemantauan stok_batch (JOIN barang dan posyandu) setelah form.
 * - Menyediakan form input kunjungan pelayanan + opsional imunisasi.
 * - Mode 1: transaksi atomik di PHP (beginTransaction -> commit / rollBack), status gizi dari sp_cek_status_gizi.
 * - Mode 2: memanggil Stored Procedure sp_catat_layanan_posyandu.
 * - Pengurangan stok vaksin dilakukan otomatis oleh trigger krgi_stok_imunisasi.
 */

ob_start();
require_once __DIR__ . '/includes/auth_check.php';
$navHtml = (string) ob_get_clean();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/layanan_data.php';

$errors = [];
$transactionResult = null;
$procedureMessage = '';
$procedureGizi = null;

$oldInput = [
    'id_balita' => '',
    'id_posyandu' => '',
    'id_kader' => '',
    'tgl_periksa' => date('Y-m-d'),
    'bb' => '',
    'tb' => '',
    'lk' => '',
    'id_jenis_imunisasi' => '',
    'dosis_ke' => '',
    'nomor_batch' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($oldInput) as $field) {
        $oldInput[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errors[] = 'Permintaan ditolak: token keamanan (CSRF) tidak valid.';
    } else {
        $validation = validateLayananInput($_POST);
        if (!$validation['valid']) {
            http_response_code(400);
            $errors = $validation['errors'];
        } else {
            try {
                if (($_POST['mode'] ?? '') === 'procedure') {
                    callCatatLayananProcedure($pdo, $validation['data']);
                    $procedureMessage = 'Pelayanan tercatat lewat stored procedure sp_catat_layanan_posyandu (tanggal periksa = hari ini).';
                    try {
                        $procedureGizi = callStatusGiziProcedure($pdo, (int) $validation['data']['id_balita']);
                    } catch (Throwable $e) {
                        $procedureGizi = null;
                    }
                } else {
                    $transactionResult = processAtomicServiceVisit($pdo, $validation['data']);
                }
                // Reset input pengukuran setelah COMMIT berhasil
                $oldInput['bb'] = '';
                $oldInput['tb'] = '';
                $oldInput['lk'] = '';
                $oldInput['id_jenis_imunisasi'] = '';
                $oldInput['dosis_ke'] = '';
                $oldInput['nomor_batch'] = '';
            } catch (PDOException $e) {
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                if ($driverCode === 1142) {
                    http_response_code(403);
                    $errors[] = 'Transaksi dibatalkan (ROLLBACK): Akses ditolak oleh database untuk role aktif. Detail: '
                        . $e->getMessage();
                } elseif ($driverCode === 1062) {
                    http_response_code(400);
                    $errors[] = 'Transaksi dibatalkan (ROLLBACK - Duplikat UNIQUE): Balita sudah diperiksa pada tanggal tersebut '
                        . 'atau dosis imunisasi yang sama sudah pernah tercatat. Detail: ' . $e->getMessage();
                } else {
                    http_response_code(400);
                    $errors[] = 'Transaksi dibatalkan (ROLLBACK - PDOException): ' . $e->getMessage();
                }
            } catch (Throwable $e) {
                http_response_code(400);
                $errors[] = 'Transaksi dibatalkan (ROLLBACK): ' . $e->getMessage();
            }
        }
    }
}

$stokBatches = [];
$options = [
    'balita' => [],
    'posyandu' => [],
    'kader' => [],
    'jenis_imunisasi' => [],
    'batch_vaksin' => [],
];

try {
    $stokBatches = fetchStokBatchMonitoring($pdo);
    $options = fetchFormMasterOptions($pdo);
} catch (PDOException $e) {
    http_response_code(500);
    $errors[] = 'Gagal memuat data referensi pelayanan: ' . $e->getMessage();
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pelayanan Posyandu - Sistem Informasi Posyandu</title>
    <link rel="stylesheet" href="css/gaya.css">
</head>
<body>
<?= $navHtml ?>
    <h1>Catat Kunjungan Balita</h1>

<?php if ($transactionResult !== null): ?>
    <h2>Kunjungan berhasil disimpan</h2>
    <ul>
        <li>ID Pemeriksaan: <strong><?= escapeHtml((string) $transactionResult['id_pemeriksaan']) ?></strong></li>
        <li>Nama Balita: <strong><?= escapeHtml((string) $transactionResult['nama_balita']) ?></strong> (Umur: <?= escapeHtml((string) $transactionResult['umur_bulan']) ?> bulan)</li>
        <li>Tanggal Periksa: <?= escapeHtml((string) $transactionResult['tgl_periksa']) ?></li>
        <li>Pengukuran: BB = <?= escapeHtml(number_format((float) $transactionResult['bb'], 1, '.', '')) ?> kg, TB = <?= escapeHtml(number_format((float) $transactionResult['tb'], 1, '.', '')) ?> cm, LK = <?= $transactionResult['lk'] !== null ? escapeHtml(number_format((float) $transactionResult['lk'], 1, '.', '')) . ' cm' : '-' ?></li>
        <li>Z-Score BB/U (stored procedure sp_cek_status_gizi): <strong><?= escapeHtml(number_format((float) $transactionResult['z_score'], 2, '.', '')) ?></strong></li>
        <li>Status Gizi BB/U: <strong><?= escapeHtml((string) $transactionResult['status_gizi']) ?></strong></li>
<?php if ($transactionResult['id_imunisasi'] !== null): ?>
        <li>Imunisasi Tercatat: ID Imunisasi #<?= escapeHtml((string) $transactionResult['id_imunisasi']) ?> (Batch: <strong><?= escapeHtml((string) $transactionResult['nomor_batch']) ?></strong>, Dosis ke-<?= escapeHtml((string) $transactionResult['dosis_ke']) ?>). Stok batch dikurangi otomatis oleh trigger.</li>
<?php else: ?>
        <li>Imunisasi: Tidak dilakukan pada kunjungan ini.</li>
<?php endif; ?>
    </ul>
    <hr>
<?php endif; ?>

<?php if ($procedureMessage !== ''): ?>
    <p class="ok"><strong>Sukses:</strong> <?= escapeHtml($procedureMessage) ?></p>
<?php if ($procedureGizi !== null): ?>
    <ul>
        <li>Nama Balita: <strong><?= escapeHtml((string) $procedureGizi['nama_balita']) ?></strong> (Umur: <?= escapeHtml((string) $procedureGizi['umur_bulan']) ?> bulan)</li>
        <li>Z-Score BB/U: <strong><?= escapeHtml(number_format((float) $procedureGizi['z_score'], 2, '.', '')) ?></strong></li>
        <li>Status Gizi BB/U: <strong><?= escapeHtml((string) $procedureGizi['status_gizi']) ?></strong></li>
    </ul>
<?php endif; ?>
    <hr>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <h2>Kunjungan belum bisa disimpan</h2>
    <ul class="err">
<?php foreach ($errors as $err): ?>
        <li><strong><?= escapeHtml($err) ?></strong></li>
<?php endforeach; ?>
    </ul>
    <hr>
<?php endif; ?>

    <h2>Data Pemeriksaan</h2>
    <form method="post" action="layanan.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">

        <fieldset>
            <legend>Data Pemeriksaan Balita (Wajib)</legend>
            <p>
                <label for="id_balita">Pilih Balita:</label><br>
                <select name="id_balita" id="id_balita" required>
                    <option value="">-- Pilih Balita --</option>
<?php foreach ($options['balita'] as $b): ?>
<?php
    $idB = (string) $b['id_balita'];
    $selB = ($oldInput['id_balita'] === $idB) ? ' selected' : '';
    $labelB = sprintf('%s - %s (%s, Lahir: %s)', $idB, (string) $b['nama_balita'], (string) $b['jk'], (string) $b['tgl_lahir']);
?>
                    <option value="<?= escapeHtml($idB) ?>"<?= $selB ?>><?= escapeHtml($labelB) ?></option>
    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="id_posyandu">Pilih Posyandu:</label><br>
                <select name="id_posyandu" id="id_posyandu" required>
                    <option value="">-- Pilih Posyandu --</option>
                    <?php foreach ($options['posyandu'] as $p): ?>
                        <?php $idPosyandu = (string) $p['id_posyandu']; ?>
                        <option value="<?= escapeHtml($idPosyandu) ?>"
                            <?= $oldInput['id_posyandu'] === $idPosyandu ? 'selected' : '' ?>>
                            <?= escapeHtml($p['nama_posyandu']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="id_kader">Pilih Kader Pemeriksa:</label><br>
                <select name="id_kader" id="id_kader" required>
                    <option value="">-- Pilih Kader --</option>
<?php foreach ($options['kader'] as $k): ?>
<?php
    $idK = (string) $k['id_kader'];
    $selK = ($oldInput['id_kader'] === $idK) ? ' selected' : '';
?>
                    <option value="<?= escapeHtml($idK) ?>"<?= $selK ?>><?= escapeHtml($idK . ' - ' . (string) $k['nama_kader']) ?></option>
<?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="tgl_periksa">Tanggal Periksa (mode stored procedure memakai tanggal hari ini):</label><br>
                <input type="date" name="tgl_periksa" id="tgl_periksa" required value="<?= escapeHtml($oldInput['tgl_periksa']) ?>">
            </p>
            <p>
                <label for="bb">Berat Badan / BB (0.5 - 30.0 kg):</label><br>
                <input type="number" name="bb" id="bb" step="0.1" min="0.5" max="30.0" required value="<?= escapeHtml($oldInput['bb']) ?>">
            </p>
            <p>
                <label for="tb">Tinggi / Panjang Badan / TB (cm):</label><br>
                <input type="number" name="tb" id="tb" step="0.1" min="1" max="200" required value="<?= escapeHtml($oldInput['tb']) ?>">
            </p>
            <p>
                <label for="lk">Lingkar Kepala / LK (cm, opsional):</label><br>
                <input type="number" name="lk" id="lk" step="0.1" min="1" max="100" value="<?= escapeHtml($oldInput['lk']) ?>">
            </p>
        </fieldset>

        <fieldset>
            <legend>Data Imunisasi (Opsional - kosongkan ketiganya jika tanpa imunisasi)</legend>
            <p>
                <label for="id_jenis_imunisasi">Jenis Imunisasi:</label><br>
                <select name="id_jenis_imunisasi" id="id_jenis_imunisasi">
                    <option value="">-- Tanpa Imunisasi --</option>
<?php foreach ($options['jenis_imunisasi'] as $ji): ?>
<?php
    $idJi = (string) $ji['id_jenis_imunisasi'];
    $selJi = ($oldInput['id_jenis_imunisasi'] === $idJi) ? ' selected' : '';
    $labelJi = sprintf('%s - %s (Maks %s dosis)', $idJi, (string) $ji['nama_vaksin'], (string) $ji['jumlah_dosis']);
?>
                    <option value="<?= escapeHtml($idJi) ?>"<?= $selJi ?>><?= escapeHtml($labelJi) ?></option>
<?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="dosis_ke">Dosis Ke-:</label><br>
                <input type="number" name="dosis_ke" id="dosis_ke" min="1" max="10" value="<?= escapeHtml($oldInput['dosis_ke']) ?>">
            </p>
            <p>
                <label for="nomor_batch">Nomor Batch Vaksin:</label><br>
                <select name="nomor_batch" id="nomor_batch">
                    <option value="" data-id-posyandu="">-- Tanpa Batch Vaksin --</option>
<?php foreach ($options['batch_vaksin'] as $bv): ?>
<?php
    $kodeBatch = (string) $bv['nomor_batch'];
    $idPosBatch = (string) ($bv['id_posyandu'] ?? '');
    $selBatch = ($oldInput['nomor_batch'] === $kodeBatch) ? ' selected' : '';
    $labelBatch = sprintf(
        '%s - %s (%s, Sisa: %s)',
        $kodeBatch,
        (string) $bv['nama_barang'],
        (string) $bv['nama_posyandu'],
        (string) $bv['jumlah_sisa']
    );
?>
                    <option value="<?= escapeHtml($kodeBatch) ?>" data-id-posyandu="<?= escapeHtml($idPosBatch) ?>"<?= $selBatch ?>><?= escapeHtml($labelBatch) ?></option>
<?php endforeach; ?>
                </select>
            </p>
        </fieldset>

        <p>
            <button type="submit">Simpan (Transaksi PHP)</button>
            <button type="submit" name="mode" value="procedure">Simpan via Stored Procedure</button>
        </p>
    </form>

    <h2>Stok Barang dan Vaksin</h2>
    <table border="1">
        <thead>
            <tr>
                <th>ID Batch</th>
                <th>Nomor Batch</th>
                <th>Nama Barang</th>
                <th>Jenis</th>
                <th>Posyandu</th>
                <th>Tanggal Kedaluwarsa</th>
                <th>Jumlah Sisa</th>
            </tr>
        </thead>
        <tbody>
<?php if ($stokBatches === []): ?>
            <tr>
                <td colspan="7">Belum ada data stok batch.</td>
            </tr>
<?php else: ?>
<?php foreach ($stokBatches as $sb): ?>
            <tr>
                <td><?= escapeHtml((string) ($sb['id_stok_batch'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['nomor_batch'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['nama_barang'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['jenis'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['nama_posyandu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['tgl_kedaluwarsa'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($sb['jumlah_sisa'] ?? '0')) ?> <?= escapeHtml((string) ($sb['satuan'] ?? '')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>

<script>
(function () {
    const posyanduSelect = document.getElementById('id_posyandu');
    const batchSelect = document.getElementById('nomor_batch');
    if (!posyanduSelect || !batchSelect) return;

    function syncBatchOptions() {
        const selectedPos = posyanduSelect.value;
        let currentSelectionValid = false;

        Array.from(batchSelect.options).forEach((opt) => {
            if (opt.value === '') {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }

            const optPos = opt.dataset.idPosyandu || '';
            const matches = selectedPos !== '' && optPos === selectedPos;
            opt.hidden = !matches;
            opt.disabled = !matches;

            if (matches && opt.value === batchSelect.value) {
                currentSelectionValid = true;
            }
        });

        if (!currentSelectionValid) {
            batchSelect.value = '';
        }
    }

    posyanduSelect.addEventListener('change', syncBatchOptions);
    syncBatchOptions();
})();
</script>
</body>
</html>