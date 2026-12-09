<?php require 'config.php'; head('Milestone 4: Transaksi, Hak Akses, Event'); 
$m = $_POST['aksi'] ?? ''; 
?>

<h2>1. Transaksi (START TRANSACTION, COMMIT, ROLLBACK)</h2>
<form method="post"><input type="hidden" name="aksi" value="trx">
  ID balita <input name="balita" type="number" value="5" size=4> ID jenis <input name="jenis" type="number" value="1" size=4>
  Dosis <input name="dosis" type="number" value="2" size=4> Batch <input name="batch" value="HB-2601">
  <label><input type="checkbox" name="gagal"> simulasi gagal (ROLLBACK)</label><button>Proses</button></form>
<?php
if ($m==='trx') {
  $pdo = db(); $b = $_POST['batch']; $dalam = null;
  $stok = fn() => $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE nomor_batch=".$pdo->quote($b))->fetchColumn();
  $sebelum = $stok();
  for ($try = 1; $try <= 3; $try++) {              // retry bila deadlock (error 1213)
    try {
      $pdo->beginTransaction();
      $id = $pdo->query("SELECT COALESCE(MAX(id_imunisasi),0)+1 FROM imunisasi")->fetchColumn();
      $pdo->prepare("INSERT INTO imunisasi (id_imunisasi,id_balita,id_jenis_imunisasi,tgl_imunisasi,dosis_ke,nomor_batch)
                     VALUES (?,?,?,CURDATE(),?,?)")->execute([$id,$_POST['balita'],$_POST['jenis'],$_POST['dosis'],$b]);
      $dalam = $stok();                             // trigger sudah mengurangi stok
      if (isset($_POST['gagal'])) throw new Exception('Simulasi kegagalan');
      $pdo->commit(); $status = 'COMMIT'; break;
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $status = 'ROLLBACK: '.$e->getMessage();
      if ($e instanceof PDOException && ($e->errorInfo[1] ?? 0) == 1213) continue;
      break;
    }
  }
  echo "<p>Stok sebelum: <b>$sebelum</b> | di dalam transaksi: <b>$dalam</b> | sesudah: <b>".$stok()."</b> | Status: <b>".h($status)."</b></p>";
}
?>

<p><i>Deadlock didemokan lewat 2 sesi CMD (script M4 1c). Di aplikasi, deadlock ditangani dengan rollback lalu retry otomatis maksimal 3 kali.</i></p>

<h2>2. Hak Akses (GRANT, REVOKE)</h2>
<p>Role aktif: <b><?= h($_SESSION['role']) ?></b></p>
<?= jalankan("SHOW GRANTS FOR CURRENT_USER()") ?>
<form method="post"><input type="hidden" name="aksi" value="uji">
  <button name="op" value="select">Coba SELECT stok_batch</button>
  <button name="op" value="update">Coba UPDATE stok_batch</button>
  <button name="op" value="delete">Coba DELETE imunisasi</button></form>
<?php 
  if ($m==='uji') { $op = $_POST['op'];
  if ($op==='select') echo jalankan("SELECT COUNT(*) jumlah_baris FROM stok_batch");
  if ($op==='update') echo aksi("UPDATE stok_batch SET jumlah_sisa=jumlah_sisa WHERE id_stok_batch=-1", [], 'UPDATE diizinkan.');
  if ($op==='delete') echo aksi("DELETE FROM imunisasi WHERE id_imunisasi=-1", [], 'DELETE diizinkan.');
} 
?>

<h2>3. Event Scheduler</h2>
<?= jalankan("SELECT EVENT_NAME, STATUS, INTERVAL_VALUE, INTERVAL_FIELD, STARTS, LAST_EXECUTED
              FROM information_schema.EVENTS WHERE EVENT_SCHEMA='db_posyandu'") ?>

<h3>Rekap harian</h3>
<?= jalankan("SELECT * FROM rekap_harian ORDER BY 1 DESC LIMIT 10") ?>

<h3>Arsip data lama (&gt; 30 hari)</h3>
<?= jalankan("SELECT (SELECT COUNT(*) FROM pemeriksaan_balita) tabel_utama,
              (SELECT COUNT(*) FROM arsip_pemeriksaan_balita) tabel_arsip") ?>