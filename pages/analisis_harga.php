<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php';

/* =========================
   Helpers & Default Filter
   ========================= */
function ym_first($ym){ return date('Y-m-01', strtotime($ym.'-01')); }
function ym_last($ym){ return date('Y-m-t', strtotime($ym.'-01')); }

$commodities = $mysqli->query("SELECT id, name FROM commodities WHERE is_active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$markets     = $mysqli->query("SELECT id, CONCAT(name,' (',regency,')') label FROM markets ORDER BY regency, name")->fetch_all(MYSQLI_ASSOC);

$defFrom = date('Y-m', strtotime('first day of -5 months'));
$defTo   = date('Y-m');

$c1 = (int)($_GET['commodity_id'] ?? ($commodities[0]['id'] ?? 0));
$c2 = isset($_GET['compare_id']) && $_GET['compare_id'] !== '' ? (int)$_GET['compare_id'] : null;
$mkt = isset($_GET['market_id']) && $_GET['market_id'] !== '' ? (int)$_GET['market_id'] : null;
$fromYm = $_GET['from'] ?? $defFrom;
$toYm   = $_GET['to']   ?? $defTo;

/* ============== Export CSV ============== */
if (isset($_GET['export']) && $_GET['export']==='csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=analisis_harga_'.$fromYm.'_to_'.$toYm.'.csv');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['Komoditas','Pasar','Kab/Kota','Tanggal','Harga']);
  $sql = "SELECT c.name commodity, m.name market, m.regency, p.price_date, p.price
          FROM prices p 
          JOIN commodities c ON c.id=p.commodity_id
          JOIN markets m ON m.id=p.market_id
          WHERE p.price_date BETWEEN ? AND ? AND p.commodity_id IN (".($c2? '?,?':'?').")".
          ($mkt? " AND p.market_id=?":"")." ORDER BY p.price_date, c.name, m.regency, m.name";
  $stmt = $mysqli->prepare($sql);
  $from = ym_first($fromYm); $to = ym_last($toYm);
  if ($mkt && $c2){
    $stmt->bind_param('sssii', $from, $to, $c1, $c2, $mkt);
  } elseif ($c2) {
    $stmt->bind_param('sssii', $from, $to, $c1, $c2, $dummy=0); // placeholder, not used
  } elseif ($mkt) {
    $stmt->bind_param('ssii', $from, $to, $c1, $mkt);
  } else {
    $stmt->bind_param('ssi', $from, $to, $c1);
  }
  $stmt->execute();
  $res = $stmt->get_result();
  while($r=$res->fetch_assoc()){
    fputcsv($out, [$r['commodity'],$r['market'],$r['regency'],$r['price_date'],$r['price']]);
  }
  fclose($out); exit;
}

/* =====================
   Query: KPI & Datasets
   ===================== */
$from = ym_first($fromYm);
$to   = ym_last($toYm);
$prevMonth = date('Y-m', strtotime($toYm.'-01 -1 month'));
$prevFrom  = ym_first($prevMonth);
$prevTo    = ym_last($prevMonth);

/* KPI avg this month & prev */
$baseWhere = "p.commodity_id=? AND p.price_date BETWEEN ? AND ?";
$params = [$c1, $prevFrom, $prevTo, $c1, ym_first($toYm), ym_last($toYm)];
$types  = 'ississ';
if ($mkt) {
  $baseWhere .= " AND p.market_id=?";
  $params = [$c1,$prevFrom,$prevTo,$mkt,$c1,ym_first($toYm),ym_last($toYm),$mkt];
  $types  = 'issiissi';
}
$sqlAvg = "SELECT 
  (SELECT ROUND(AVG(price)) FROM prices p WHERE $baseWhere LIMIT 1) AS avg_prev,
  (SELECT ROUND(AVG(price)) FROM prices p WHERE ".str_replace([$prevFrom,$prevTo], [ym_first($toYm),ym_last($toYm)], $baseWhere)." LIMIT 1) AS avg_now";
$stmt = $mysqli->prepare($sqlAvg);
$stmt->bind_param($types, ...$params);
$stmt->execute(); $avgRow = $stmt->get_result()->fetch_assoc();
$avg_now  = (int)$avgRow['avg_now'];
$avg_prev = (int)$avgRow['avg_prev'];
$delta    = $avg_prev>0 ? round((($avg_now-$avg_prev)/$avg_prev)*100,2) : 0;

/* Volatility (StdDev) in range */
if ($mkt){
  $stmt = $mysqli->prepare("SELECT ROUND(STDDEV_SAMP(price)) vol FROM prices p WHERE p.commodity_id=? AND p.market_id=? AND p.price_date BETWEEN ? AND ?");
  $stmt->bind_param('iiss', $c1, $mkt, $from, $to);
} else {
  $stmt = $mysqli->prepare("SELECT ROUND(STDDEV_SAMP(price)) vol FROM prices p WHERE p.commodity_id=? AND p.price_date BETWEEN ? AND ?");
  $stmt->bind_param('iss', $c1, $from, $to);
}
$stmt->execute(); $vol = (int)($stmt->get_result()->fetch_assoc()['vol'] ?? 0);

/* Markets covered */
if ($mkt){
  $marketsCovered = 1;
} else {
  $stmt = $mysqli->prepare("SELECT COUNT(DISTINCT market_id) c FROM prices WHERE commodity_id=? AND price_date BETWEEN ? AND ?");
  $stmt->bind_param('iss', $c1, $from, $to);
  $stmt->execute(); $marketsCovered = (int)$stmt->get_result()->fetch_assoc()['c'];
}

/* Trend dataset (monthly avg) for c1 (+ c2 if any) */
function trend_data($mysqli, $commodity_id, $from, $to, $mkt=null){
  if ($mkt){
    $sql = "SELECT DATE_FORMAT(price_date,'%Y-%m') ym, ROUND(AVG(price)) avgp
            FROM prices WHERE commodity_id=? AND market_id=? AND price_date BETWEEN ? AND ?
            GROUP BY ym ORDER BY ym";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('iiss',$commodity_id,$mkt,$from,$to);
  } else {
    $sql = "SELECT DATE_FORMAT(price_date,'%Y-%m') ym, ROUND(AVG(price)) avgp
            FROM prices WHERE commodity_id=? AND price_date BETWEEN ? AND ?
            GROUP BY ym ORDER BY ym";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('iss',$commodity_id,$from,$to);
  }
  $stmt->execute(); $res = $stmt->get_result();
  $labels = []; $vals=[];
  while($r=$res->fetch_assoc()){ $labels[]=$r['ym']; $vals[]=(int)$r['avgp']; }
  return [$labels,$vals];
}
[$labels,$vals1] = trend_data($mysqli,$c1,$from,$to,$mkt);
$vals2 = []; if ($c2){ [, $vals2] = trend_data($mysqli,$c2,$from,$to,$mkt); }

/* Top 5 Pasar (latest month) */
if ($mkt){
  $topRows = [];
} else {
  $sqlTop = "SELECT m.name market, m.regency, ROUND(AVG(p.price)) avgp
             FROM prices p JOIN markets m ON m.id=p.market_id
             WHERE p.commodity_id=? AND DATE_FORMAT(p.price_date,'%Y-%m')=?
             GROUP BY p.market_id ORDER BY avgp DESC LIMIT 5";
  $stmt = $mysqli->prepare($sqlTop);
  $stmt->bind_param('is',$c1,$toYm);
  $stmt->execute(); $topRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/* Scatter & Pearson correlation (if compare commodity selected) */
$pearson = null; $scatter=[]; $c1name=''; $c2name='';
if ($c2){
  $c1name = $mysqli->query("SELECT name FROM commodities WHERE id=$c1")->fetch_row()[0] ?? 'A';
  $c2name = $mysqli->query("SELECT name FROM commodities WHERE id=$c2")->fetch_row()[0] ?? 'B';
  // Build monthly pairs (avg per month)
  $sqlPair = "WITH cte AS (
    SELECT commodity_id, DATE_FORMAT(price_date,'%Y-%m') ym, AVG(price) avgp
    FROM prices
    WHERE commodity_id IN (?,?) ".($mkt?'AND market_id='.$mkt:'')." AND price_date BETWEEN ? AND ?
    GROUP BY commodity_id, ym
  )
  SELECT a.ym, a.avgp a1, b.avgp a2
  FROM cte a JOIN cte b ON a.ym=b.ym AND a.commodity_id=? AND b.commodity_id=? 
  ORDER BY a.ym";
  $stmt = $mysqli->prepare($sqlPair);
  $stmt->bind_param('iissii',$c1,$c2,$from,$to,$c1,$c2);
  $stmt->execute(); $pairs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  foreach($pairs as $p){ $scatter[] = ['x'=>round($p['a1']), 'y'=>round($p['a2'])]; }
  // Pearson
  $n = count($pairs);
  if ($n>=2){
    $sx=$sy=$sxx=$syy=$sxy=0;
    foreach($pairs as $p){ $x=(float)$p['a1']; $y=(float)$p['a2']; $sx+=$x; $sy+=$y; $sxx+=$x*$x; $syy+=$y*$y; $sxy+=$x*$y; }
    $num = $n*$sxy - $sx*$sy;
    $den = sqrt( max(1e-9, ($n*$sxx - $sx*$sx) * ($n*$syy - $sy*$sy)) );
    $pearson = $den>0 ? round($num/$den, 3) : null;
  }
}
?>
<style>
  .kpi .card{ border:1px solid #eef2f7; border-radius:16px }
  .kpi .value{ font-size:1.8rem; font-weight:800 }
  .kpi .sub{ color:#64748b; font-size:.9rem }
  .section-title{ font-weight:700 }
</style>

<div class="d-flex align-items-center justify-content-between mb-2">
  <h4 class="section-title mb-0"><i class="bi bi-graph-up-arrow me-2"></i>Analisis Harga</h4>
  <div>
    <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_merge($_GET,['export'=>'csv'])) ?>">
      <i class="bi bi-download me-1"></i> Ekspor CSV
    </a>
  </div>
</div>
<p class="text-muted mb-3">Analitik lanjutan untuk pemantauan harga komoditas—tren, volatilitas, perbandingan antar-komoditas, dan pasar dominan.</p>

<!-- Filters -->
<form method="get" class="row g-2 align-items-end" id="filterForm">
  <div class="col-md-3">
    <label class="form-label">Komoditas</label>
    <select class="form-select" name="commodity_id" id="commodity_id" required>
      <?php foreach($commodities as $cm): ?>
        <option value="<?= $cm['id'] ?>" <?= $cm['id']==$c1?'selected':'' ?>><?= htmlspecialchars($cm['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label">Bandingkan dengan (opsional)</label>
    <select class="form-select" name="compare_id" id="compare_id">
      <option value="">— Tidak ada —</option>
      <?php foreach($commodities as $cm): if($cm['id']==$c1) continue; ?>
        <option value="<?= $cm['id'] ?>" <?= ($c2 && $cm['id']==$c2)?'selected':'' ?>><?= htmlspecialchars($cm['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label">Pasar/Kabupaten</label>
    <select class="form-select" name="market_id" id="market_id">
      <option value="">Semua Pasar</option>
      <?php foreach($markets as $mk): ?>
        <option value="<?= $mk['id'] ?>" <?= ($mkt && $mk['id']==$mkt)?'selected':'' ?>><?= htmlspecialchars($mk['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-1">
    <label class="form-label">Dari (YM)</label>
    <input type="month" class="form-control" name="from" value="<?= htmlspecialchars($fromYm) ?>" required>
  </div>
  <div class="col-md-1">
    <label class="form-label">Sampai (YM)</label>
    <input type="month" class="form-control" name="to" value="<?= htmlspecialchars($toYm) ?>" required>
  </div>
  <div class="col-md-1">
    <button class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Terapkan</button>
  </div>
</form>

<!-- KPI -->
<div class="row g-3 kpi mt-1">
  <div class="col-md-3">
    <div class="card p-3">
      <div class="text-muted">Rata-rata Bulan Ini</div>
      <div class="value">Rp<?= number_format($avg_now,0,',','.') ?></div>
      <div class="sub"><?= htmlspecialchars(date('F Y', strtotime($toYm.'-01'))) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card p-3">
      <div class="text-muted">Perubahan vs Bulan Lalu</div>
      <div class="value <?= $delta>=0?'text-success':'text-danger' ?>"><?= ($delta>=0?'+':'').$delta ?>%</div>
      <div class="sub">Rata-rata bulan lalu: Rp<?= number_format($avg_prev,0,',','.') ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card p-3">
      <div class="text-muted">Volatilitas (StdDev)</div>
      <div class="value">Rp<?= number_format($vol,0,',','.') ?></div>
      <div class="sub"><?= htmlspecialchars($fromYm) ?> → <?= htmlspecialchars($toYm) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card p-3">
      <div class="text-muted">Pasar Terpantau</div>
      <div class="value"><?= (int)$marketsCovered ?></div>
      <div class="sub"><?= $mkt?'Pasar terpilih':'Semua pasar' ?></div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="row g-3 mt-1">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-body">
        <h6 class="mb-1">Tren Harga Rata-rata Bulanan</h6>
        <div class="text-subtle mb-2">Per komoditas pada rentang periode terpilih.</div>
        <canvas id="lineChart" height="120"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-body">
        <h6 class="mb-1">Top 5 Pasar • <?= htmlspecialchars(date('F Y', strtotime($toYm.'-01'))) ?></h6>
        <div class="text-subtle mb-2">Berdasarkan rata-rata harga tertinggi.</div>
        <canvas id="barChart" height="120"></canvas>
        <?php if (!$topRows): ?>
          <div class="small text-muted mt-2">Data tidak tersedia (mungkin karena filter pasar spesifik).</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($c2): ?>
<div class="card mt-3">
  <div class="card-body">
    <h6 class="mb-1">Korelasi Harga: <span class="text-primary"><?= htmlspecialchars($c1name) ?></span> vs <span class="text-success"><?= htmlspecialchars($c2name) ?></span></h6>
    <div class="text-subtle mb-2">Pearson r = <strong><?= is_null($pearson)?'n/a':$pearson ?></strong> (berdasarkan rata-rata bulanan dalam periode).</div>
    <canvas id="scatterChart" height="100"></canvas>
  </div>
</div>
<?php endif; ?>

<!-- Tabel ringkas -->
<div class="card mt-3">
  <div class="card-body">
    <h6 class="mb-2">Ringkasan Data Bulanan</h6>
    <div class="table-responsive">
      <table class="table table-sm table-striped align-middle">
        <thead class="table-light">
          <tr>
            <th>Bulan</th>
            <th><?= htmlspecialchars($commodities[array_search($c1, array_column($commodities,'id'))]['name'] ?? 'Komoditas 1') ?></th>
            <?php if ($c2): ?>
              <th><?= htmlspecialchars($commodities[array_search($c2, array_column($commodities,'id'))]['name'] ?? 'Komoditas 2') ?></th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach($labels as $i=>$ym): ?>
            <tr>
              <td><?= htmlspecialchars($ym) ?></td>
              <td>Rp<?= number_format($vals1[$i] ?? 0,0,',','.') ?></td>
              <?php if ($c2): ?>
                <td>Rp<?= number_format($vals2[$i] ?? 0,0,',','.') ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
// Auto submit ketika filter berubah
['commodity_id','compare_id','market_id'].forEach(id=>{
  const el=document.getElementById(id); if(el){ el.addEventListener('change',()=>document.getElementById('filterForm').submit()); }
});

// Line chart
const labels = <?= json_encode($labels) ?>;
const data1  = <?= json_encode($vals1) ?>;
const data2  = <?= json_encode($vals2) ?>;
const ds = [{
  label: '<?= addslashes($mysqli->query("SELECT name FROM commodities WHERE id=$c1")->fetch_row()[0] ?? 'Komoditas') ?>',
  data: data1, tension:.35
}];
<?php if ($c2): ?>
ds.push({
  label: '<?= addslashes($mysqli->query("SELECT name FROM commodities WHERE id=$c2")->fetch_row()[0] ?? 'Komoditas 2') ?>',
  data: data2, tension:.35
});
<?php endif; ?>
new Chart(document.getElementById('lineChart'), {
  type:'line',
  data:{ labels, datasets: ds },
  options:{
    maintainAspectRatio:false,
    plugins:{ legend:{ position:'bottom' } },
    scales:{
      y:{ ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') } }
    }
  }
});

// Bar chart Top 5
const topData = <?= json_encode($topRows) ?>;
if (topData && topData.length){
  new Chart(document.getElementById('barChart'), {
    type:'bar',
    data:{
      labels: topData.map(r=>r.market+' ('+r.regency+')'),
      datasets:[{ label:'Rata-rata', data: topData.map(r=>r.avgp) }]
    },
    options:{
      maintainAspectRatio:false,
      indexAxis:'y',
      plugins:{ legend:{ display:false }},
      scales:{ x:{ ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') }}}
    }
  });
}
<?php if ($c2): ?>
// Scatter for correlation
const scat = <?= json_encode($scatter) ?>;
new Chart(document.getElementById('scatterChart'), {
  type:'scatter',
  data:{ datasets:[{label:'Bulan', data:scat, pointRadius:5}]},
  options:{
    maintainAspectRatio:false,
    plugins:{ legend:{ display:false }},
    scales:{
      x:{ title:{display:true, text:'<?= addslashes($c1name) ?>'}, ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') }},
      y:{ title:{display:true, text:'<?= addslashes($c2name) ?>'}, ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') }},
    }
  }
});
<?php endif; ?>
</script>

<?php include __DIR__.'/../includes/footer.php'; ?>
