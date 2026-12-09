<?php require 'config.php'; head('Milestone 3: Logika Basis Data'); 
$m = $_POST['aksi'] ?? ''; 
?>

<h2>Stored Procedure</h2>
<h3>sp_cek_status_gizi</h3>
<form method="post"><input type="hidden" name="aksi" value="gizi">
  ID balita <input name="id" type="number" value="4"><button>Cek</button></form>

<?php 
if ($m==='gizi') echo jalankan("CALL sp_cek_status_gizi(?)", [$_POST['id']]); 
?>

<h3>sp_rekap_imunisasi_bulanan</h3>
<form method="post"><input type="hidden" name="aksi" value="rekap">
  Bulan <input name="bulan" value="2026-07"> Posyandu <input name="pos" type="number" value="1"><button>Tampilkan</button></form>

<?php 
if ($m==='rekap') echo jalankan("CALL sp_rekap_imunisasi_bulanan(?,?)", [$_POST['bulan'], $_POST['pos']]); 
?>

<h3>sp_catat_layanan_posyandu</h3>
<form method="post"><input type="hidden" name="aksi" value="catat">

<?php 
$f=['balita'=>1,'posyandu'=>1,'kader'=>1,'bb'=>11.4,'tb'=>84.5,'lk'=>47.5,'jenis'=>3,'dosis'=>2,'batch'=>'OPV-2602'];
foreach ($f as $k=>$v) echo "$k <input name=$k value='$v' size=6> "; 
?>

<button>Catat</button></form>

<?php 
if ($m==='catat') echo aksi("CALL sp_catat_layanan_posyandu(?,?,?,?,?,?,?,?,?)",
  array_map(fn($k)=>$_POST[$k], array_keys($f)), 'Pemeriksaan dan imunisasi tercatat.'); 
?>

<h2>Stored Function</h2>
<?= jalankan("SELECT nama_balita, hitungumur_bulan(id_balita) umur_bulan,
   hitung_jumlah_imunisasi(id_balita) jml_imunisasi FROM balita") ?>
<?= jalankan("SELECT id_posyandu, total_stok_posyandu(id_posyandu) total_stok FROM posyandu") ?>

<h2>Trigger</h2>
<p>AFTER INSERT <code>krgi_stok_imunisasi</code>: lihat demo di halaman M4 (stok berkurang otomatis).</p>
<h3>BEFORE DELETE: cegah_hapus_kader</h3>
<form method="post"><input type="hidden" name="aksi" value="hapus">
  ID kader <input name="id" type="number" value="1"><button>Coba Hapus</button></form>
<?php 
if ($m==='hapus') echo aksi("DELETE FROM kader WHERE id_kader=?", [$_POST['id']], 'Kader terhapus.'); 
?>

<h3>BEFORE INSERT: validasi_berat_lahir (valid: 1.00 sampai 6.00 kg)</h3>
<form method="post"><input type="hidden" name="aksi" value="berat">
  Berat lahir <input name="bl" value="7.75"><button>Coba Insert Balita</button>
</form>

<?php 
if ($m==='berat') echo aksi("INSERT INTO balita (nik_ibu,nama_balita,tgl_lahir,jk,berat_lahir,panjang_lahir)
  SELECT nik_ibu,'Uji Trigger',CURDATE(),'L',?,50 FROM warga LIMIT 1", [$_POST['bl']], 'Insert berhasil.'); 
?>

<h2>Indexing dan Uji Waktu</h2>
<form method="post"><input type="hidden" name="aksi" value="idx">
  <button name="op" value="drop">DROP INDEX</button> <button name="op" value="create">CREATE INDEX</button>
  <button name="op" value="uji">Uji Query</button></form>

<?php
if ($m==='idx') {
  $op = $_POST['op'];
  if ($op==='drop')   echo aksi("DROP INDEX idx_tgl_periksa ON pemeriksaan_balita", [], 'Index dihapus.');
  if ($op==='create') echo aksi("CREATE INDEX idx_tgl_periksa ON pemeriksaan_balita (tgl_periksa)", [], 'Index dibuat.');
  $sql = "SELECT * FROM pemeriksaan_balita WHERE tgl_periksa BETWEEN '2026-09-10' AND '2026-10-14'";
  $t = microtime(true); db()->query($sql)->fetchAll(); $ms = round((microtime(true)-$t)*1000, 3);
  echo "<p>Waktu eksekusi: <b>$ms ms</b></p>".jalankan("EXPLAIN $sql");
}
echo jalankan("SHOW INDEX FROM pemeriksaan_balita");