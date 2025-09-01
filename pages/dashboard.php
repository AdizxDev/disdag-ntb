<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php';

/* ====== Query data ringkasan ====== */
$nowYm     = date('Y-m');
$prevYm    = date('Y-m', strtotime('first day of -1 month'));

/* Rata-rata harga beras bulan ini & lalu */
$q = "
SELECT
  DATE_FORMAT(price_date,'%Y-%m') ym,
  AVG(price) avg_price
FROM prices p
JOIN commodities c ON c.id = p.commodity_id
WHERE c.name='Beras' AND DATE_FORMAT(price_date,'%Y-%m') IN (?,?)
GROUP BY ym";
$stmt = $mysqli->prepare($q);
$stmt->bind_param('ss', $nowYm, $prevYm);
$stmt->execute();
$avgBeras = ['this'=>null,'prev'=>null];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
  if ($r['ym']===$nowYm) $avgBeras['this'] = (int) $r['avg_price'];
  if ($r['ym']===$prevYm) $avgBeras['prev'] = (int) $r['avg_price'];
}
$avgVal = $avgBeras['this'] ?? 0;
$delta  = ($avgBeras['prev']>0) ? round(100*($avgVal-$avgBeras['prev'])/$avgBeras['prev'],2) : 0;

/* Jumlah pasar terpantau */
$cntMarket = (int)($mysqli->query("SELECT COUNT(*) c FROM markets")->fetch_assoc()['c']);

/* Alert aktif */
$actAlert = $mysqli->query("SELECT 
  SUM(level='kritis' AND is_active=1) kritis,
  SUM(level='moderat' AND is_active=1) moderat,
  SUM(is_active=1) total
FROM alerts")->fetch_assoc();

/* Efektivitas kebijakan (rata-rata 0-1) */
$eff = $mysqli->query("SELECT ROUND(AVG(effectiveness),2) eff FROM policies")->fetch_assoc();
$effScore = (float)$eff['eff'];

/* ====== Data tren bulanan untuk Chart.js ====== */
$trend = $mysqli->query("
SELECT c.name commodity, DATE_FORMAT(price_date,'%Y-%m') ym, ROUND(AVG(price)) avg_price
FROM prices p
JOIN commodities c ON c.id=p.commodity_id
WHERE price_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
GROUP BY commodity, ym
ORDER BY ym");
$labels = []; $series = [];
while ($row = $trend->fetch_assoc()) {
  $labels[$row['ym']] = true;
  $series[$row['commodity']][$row['ym']] = (int)$row['avg_price'];
}
$labels = array_keys($labels);
sort($labels);
$datasets = [];
$idx = 0;
foreach ($series as $name=>$points) {
  $data = [];
  foreach ($labels as $ym) $data[] = $points[$ym] ?? null;
  $datasets[] = ['label'=>$name, 'data'=>$data, 'tension'=>0.3];
  $idx++;
}
?>
<div class="row g-3">
  <div class="col-12 col-lg-3">
    <div class="card card-metric p-3">
      <div class="metric-title mb-1">Rata-rata Harga Beras</div>
      <div class="metric-value">Rp<?= number_format($avgVal,0,',','.') ?></div>
      <div class="text-subtle"><?= ($delta>=0?'+':'').$delta ?>% vs bulan lalu</div>
    </div>
  </div>
  <div class="col-12 col-lg-3">
    <div class="card card-metric p-3">
      <div class="metric-title mb-1">Pasar Terpantau</div>
      <div class="metric-value"><?= $cntMarket ?></div>
      <div class="text-subtle">kab/kota: 7</div>
    </div>
  </div>
  <div class="col-12 col-lg-3">
    <div class="card card-metric p-3">
      <div class="metric-title mb-1">Alert Aktif</div>
      <div class="metric-value"><?= (int)$actAlert['total'] ?></div>
      <div class="text-subtle"><?= (int)$actAlert['kritis'] ?> kritis, <?= (int)$actAlert['moderat'] ?> moderat</div>
    </div>
  </div>
  <div class="col-12 col-lg-3">
    <div class="card card-metric p-3">
      <div class="metric-title mb-1">Efektivitas Kebijakan</div>
      <div class="metric-value"><?= number_format($effScore,2) ?></div>
      <div class="text-subtle">Skala 0–1 (estimasi)</div>
    </div>
  </div>
</div>

<div class="card mt-3">
  <div class="card-body">
    <h6 class="mb-1">Tren Harga Komoditas Utama</h6>
    <div class="text-subtle mb-3">Pergerakan harga rata-rata bulanan (Rp/kg)</div>
    <canvas id="trendChart" height="90"></canvas>
  </div>
</div>

<script>
const labels = <?= json_encode($labels) ?>;
const datasets = <?= json_encode($datasets) ?>;
new Chart(document.getElementById('trendChart'), {
  type: 'line',
  data: { labels, datasets },
  options: {
    maintainAspectRatio:false,
    plugins:{ legend:{ position:'bottom' } },
    scales:{
      y:{ ticks:{ callback:v=>'Rp'+v.toLocaleString('id-ID') } }
    }
  }
});
</script>
<?php include __DIR__.'/../includes/footer.php'; ?>
