<?php 
require 'config.php'; head('Dashboard Posyandu'); 

$pdo = db();
$gab = "(SELECT id_pemeriksaan, tgl_periksa FROM pemeriksaan_balita
         UNION ALL SELECT id_pemeriksaan, tgl_periksa FROM arsip_pemeriksaan_balita) x";
$balita  = $pdo->query("SELECT COUNT(*) FROM balita")->fetchColumn();
$imun    = $pdo->query("SELECT COUNT(*) FROM imunisasi")->fetchColumn();
$stok    = $pdo->query("SELECT COALESCE(SUM(jumlah_sisa),0) FROM stok_batch")->fetchColumn();
$periksa = $pdo->query("SELECT COUNT(*) FROM $gab")->fetchColumn();
$g = $pdo->query("SELECT DATE_FORMAT(tgl_periksa,'%Y-%m') bulan, COUNT(*) total FROM $gab GROUP BY bulan ORDER BY bulan")->fetchAll();
$s = $pdo->query("SELECT nama_posyandu, total_stok_posyandu(id_posyandu) stok FROM posyandu")->fetchAll(); // function
?>

<div class="kartu">
  <div>Balita<h2><?=$balita?></h2></div><div>Pemeriksaan<h2><?=$periksa?></h2></div>
  <div>Imunisasi<h2><?=$imun?></h2></div><div>Total Stok<h2><?=$stok?></h2></div>
</div>

<h3>Pemeriksaan per Bulan</h3><canvas id="c1" height="90"></canvas>
<h3>Stok Vaksin per Posyandu (stored function)</h3><canvas id="c2" height="90"></canvas>
<h3>Data Balita (stored function)</h3>

<?= jalankan("SELECT nama_balita, hitungumur_bulan(id_balita) umur_bulan,
              hitung_jumlah_imunisasi(id_balita) jml_imunisasi FROM balita") ?>
<script>
new Chart(c1,{type:'bar',data:{labels:<?=json_encode(array_column($g,'bulan'))?>,datasets:[{label:'Pemeriksaan',data:<?=json_encode(array_map('intval',array_column($g,'total')))?>}]}});
new Chart(c2,{type:'bar',data:{labels:<?=json_encode(array_column($s,'nama_posyandu'))?>,datasets:[{label:'Stok',data:<?=json_encode(array_map('intval',array_column($s,'stok')))?>}]}});
</script>