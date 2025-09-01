<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php';

/* ========= Helpers ========= */
function ym_first($ym){ return date('Y-m-01', strtotime($ym.'-01')); }
function ym_last($ym){ return date('Y-m-t', strtotime($ym.'-01')); }
function arr_int($a){ return array_values(array_filter(array_map('intval',(array)$a), fn($v)=>$v>0)); }
function months_between($fromYm, $toYm){
  $out=[]; $cur=strtotime($fromYm.'-01'); $end=strtotime($toYm.'-01');
  while($cur <= $end){ $out[] = date('Y-m', $cur); $cur = strtotime('+1 month', $cur); }
  return $out;
}

/* ========= Master data ========= */
$commodities = $mysqli->query("SELECT id, name FROM commodities WHERE is_active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$regencies   = $mysqli->query("SELECT DISTINCT regency FROM markets ORDER BY regency")->fetch_all(MYSQLI_ASSOC);

$defFrom = date('Y-m', strtotime('first day of -5 months'));
$defTo   = date('Y-m');

/* ========= Filters ========= */
$c1      = (int)($_GET['commodity_id'] ?? ($commodities[0]['id'] ?? 0));
$regSel  = isset($_GET['regency']) ? (array)$_GET['regency'] : []; // array of names
$fromYm  = $_GET['from'] ?? $defFrom;
$toYm    = $_GET['to']   ?? $defTo;

/* Ambil daftar pasar sesuai kab/kota terpilih (atau semua bila kosong) */
if ($regSel){
  $ph = implode(',', array_fill(0, count($regSel), '?'));
  $stmt = $mysqli->prepare("SELECT id, name, regency FROM markets WHERE regency IN ($ph) ORDER BY regency, name");
  $types = str_repeat('s', count($regSel));
  $stmt->bind_param($types, ...$regSel);
  $stmt->execute();
  $markets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
  $markets = $mysqli->query("SELECT id, name, regency FROM markets ORDER BY regency, name")->fetch_all(MYSQLI_ASSOC);
}

/* Pasar terpilih (multi). Default: 6 pasar pertama dari daftar di atas */
$marketSel = arr_int($_GET['market_ids'] ?? []);
if (!$marketSel){
  $marketSel = array_map(fn($r)=> (int)$r['id'], array_slice($markets, 0, 6));
}

/* Buat peta label pasar */
$marketMap=[]; foreach($markets as $m){ $marketMap[(int)$m['id']] = $m['name'].' ('.$m['regency'].')'; }

/* ========= Export CSV ========= */
if (isset($_GET['export']) && $_GET['export']==='csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=perbandingan_pasar_'.$fromYm.'_to_'.$toYm.'.csv');

  $from = ym_first($fromYm); $to = ym_last($toYm);
  $ph = implode(',', array_fill(0, count($marketSel), '?'));

  $sql = "SELECT c.name commodity, m.name market, m.regency, DATE_FORMAT(p.price_date,'%Y-%m') bulan, ROUND(AVG(p.price)) avg_harga
          FROM prices p 
          JOIN commodities c ON c.id=p.commodity_id
          JOIN markets m     ON m.id=p.market_id
          WHERE p.price_date BETWEEN ? AND ?
            AND p.commodity_id=?
            AND p.market_id IN ($ph)
          GROUP BY c.name, m.name, m.regency, bulan
          ORDER BY bulan, m.regency, m.name";
  $stmt = $mysqli->prepare($sql);
  $types = 'ssi' . str_repeat('i', count($marketSel));
  $params = array_merge([$from,$to,$c1], $marketSel);
  $stmt->bind_param($types, ...$params);
  $stmt->execute(); $res = $stmt->get_result();

  $out = fopen('php://output', 'w');
  fputcsv($out, ['Komoditas','Pasar','Kab/Kota','Bulan','Rata-rata (Rp)']);
  while($r=$res->fetch_assoc()){
    fputcsv($out, [$r['commodity'],$r['market'],$r['regency'],$r['bulan'],$r['avg_harga']]);
  }
  fclose($out); exit;
}

/* ========= Data untuk KPI & Chart ========= */
$from = ym_first($fromYm);
$to   = ym_last($toYm);
$labels = months_between($fromYm, $toYm);

/* Bar (bulan terbaru) & KPI */
$ph = implode(',', array_fill(0, count($marketSel), '?'));
$stmt = $mysqli->prepare("
  SELECT m.id, m.name, m.regency, ROUND(AVG(p.price)) avgp
  FROM prices p
  JOIN markets m ON m.id=p.market_id
  WHERE p.commodity_id=? AND DATE_FORMAT(p.price_date,'%Y-%m')=? AND p.market_id IN ($ph)
  GROUP BY m.id, m.name, m.regency
  ORDER BY avgp DESC
");
$types = 'is'.str_repeat('i', count($marketSel));
$params = array_merge([$c1, $toYm], $marketSel);
$stmt->bind_param($types, ...$params);
$stmt->execute(); $barRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* KPI dihitung dari barRows (bulan terbaru) */
$kpi_avgProv = 0; $kpi_count=count($barRows);
$kpi_max = null; $kpi_min = null;
if ($kpi_count>0){
  $sum=0; foreach($barRows as $r){ $sum += (int)$r['avgp']; }
  $kpi_avgProv = round($sum/$kpi_count);
  $kpi_max = $barRows[0];
  $kpi_min = $barRows[array_key_last($barRows)];
  $kpi_spread = $kpi_max['avgp'] - $kpi_min['avgp'];
} else { $kpi_spread = 0; }

/* Line chart (tren setiap pasar) - satu query untuk semua */
$ph = implode(',', array_fill(0, count($marketSel), '?'));
$stmt = $mysqli->prepare("
  SELECT p.market_id, DATE_FORMAT(p.price_date,'%Y-%m') ym, ROUND(AVG(p.price)) avgp
  FROM prices p
  WHERE p.commodity_id=? AND p.price_date BETWEEN ? AND ? AND p.market_id IN ($ph)
  GROUP BY p.market_id, ym
  ORDER BY ym
");
$types = 'iss'.str_repeat('i', count($marketSel));
$params = array_merge([$c1,$from,$to], $marketSel);
$stmt->bind_param($types, ...$params);
$stmt->execute(); $res = $stmt->get_result();

$series=[]; // market_id => [ym=>avg]
while($r=$res->fetch_assoc()){
  $series[(int)$r['market_id']][$r['ym']] = (int)$r['avgp'];
}

/* Batasi dataset line max 8 pasar agar tetap terbaca (ambil 8 teratas dari barRows) */
$lineMarketIds = array_slice(array_map(fn($r)=>(int)$r['id'],$barRows) ?: $marketSel, 0, 8);

/* Siapkan datasets untuk chart line */
$lineDatasets=[];
foreach ($lineMarketIds as $mid){
  $vals=[]; foreach ($labels as $ym){ $vals[] = $series[$mid][$ym] ?? null; }
  $lineDatasets[] = ['id'=>$mid, 'name'=>$marketMap[$mid] ?? ('ID '.$mid), 'values'=>$vals];
}

/* Utility untuk form preselect */
function isSelected($val, $arr){ return in_array($val, $arr) ? 'selected':''; }
?>
<style>
  .kpi .card{ border:1px solid #eef2f7; border-radius:16px }
  .kpi .value{ font-size:1.2rem; font-weight:800 }
  .kpi .sub{ color:#64748b; font-size:.9rem }
  .section-title{ font-weight:700 }
  .sticky-actions{ position:sticky; top:8px; z-index:3; }
</style>

<div class="d-flex align-items-center justify-content-between mb-2">
  <h4 class="section-title mb-0"><i class="bi bi-geo-alt me-2"></i>Perbandingan Pasar</h4>
  <div class="sticky-actions">
    <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_merge($_GET,['export'=>'csv'])) ?>">
      <i class="bi bi-download me-1"></i> Ekspor CSV
    </a>
  </div>
</div>
<p class="text-muted mb-3">Bandingkan harga rata-rata antar pasar/kabupaten untuk komoditas pilihan, lengkap dengan tren per pasar.</p>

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
    <label class="form-label">Kab/Kota</label>
    <select class="form-select" name="regency[]" id="regency" multiple size="6">
      <?php foreach($regencies as $rg): $name=$rg['regency']; ?>
        <option value="<?= htmlspecialchars($name) ?>" <?= isSelected($name,$regSel) ?>><?= htmlspecialchars($name) ?></option>
      <?php endforeach; ?>
    </select>
    <div class="form-text">Kosongkan untuk semua kab/kota.</div>
  </div>
  <div class="col-md-4">
    <label class="form-label">Pasar (multi)</label>
    <select class="form-select" name="market_ids[]" id="market_ids" multiple size="6">
      <?php foreach($markets as $mk): ?>
        <option value="<?= $mk['id'] ?>" <?= isSelected((int)$mk['id'],$marketSel) ?>>
          <?= htmlspecialchars($mk['name'].' ('.$mk['regency'].')') ?>
        </option>
      <?php endforeach; ?>
    </select>
    <div class="form-text">Tips: pilih 3–8 pasar agar tren terbaca jelas.</div>
  </div>
  <div class="col-md-1">
    <label class="form-label">Dari</label>
    <input type="month" class="form-control" name="from" value="<?= htmlspecialchars($fromYm) ?>" required>
  </div>
  <div class="col-md-1">
    <label class="form-label">Sampai</label>
    <input type="month" class="form-control" name="to" value="<?= htmlspecialchars($toYm) ?>" required>
  </div>
  <div class="col-md-12 text-end">
    <button class="btn btn-outline-secondary me-2" type="button" id="btnSelectAll">Pilih Semua Pasar</button>
    <button class="btn btn-outline-secondary me-2" type="button" id="btnClear">Bersihkan Pilihan</button>
    <button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Terapkan</button>
  </div>
</form>

<!-- KPI -->
<div class="row g-3 kpi mt-1">
  <div class="col-lg-3 col-md-6">
    <div class="card p-3">
      <div class="text-muted">Rata-rata Provinsi (bulan ini)</div>
      <div class="value">Rp<?= number_format($kpi_avgProv,0,',','.') ?></div>
      <div class="sub"><?= htmlspecialchars(date('F Y', strtotime($toYm.'-01'))) ?> • <?= count($marketSel) ?> pasar</div>
    </div>
  </div>
  <div class="col-lg-3 col-md-6">
    <div class="card p-3">
      <div class="text-muted">Harga Tertinggi</div>
      <div class="value">
        <?php if($kpi_max): ?>Rp<?= number_format($kpi_max['avgp'],0,',','.') ?>
        <?php else: ?>n/a<?php endif; ?>
      </div>
      <div class="sub"><?= $kpi_max ? htmlspecialchars($kpi_max['name'].' ('.$kpi_max['regency'].')') : '-' ?></div>
    </div>
  </div>
  <div class="col-lg-3 col-md-6">
    <div class="card p-3">
      <div class="text-muted">Harga Terendah</div>
      <div class="value">
        <?php if($kpi_min): ?>Rp<?= number_format($kpi_min['avgp'],0,',','.') ?>
        <?php else: ?>n/a<?php endif; ?>
      </div>
      <div class="sub"><?= $kpi_min ? htmlspecialchars($kpi_min['name'].' ('.$kpi_min['regency'].')') : '-' ?></div>
    </div>
  </div>
  <div class="col-lg-3 col-md-6">
    <div class="card p-3">
      <div class="text-muted">Sebaran (Spread)</div>
      <div class="value">Rp<?= number_format($kpi_spread,0,',','.') ?></div>
      <div class="sub">Selisih tertinggi vs terendah</div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="row g-3 mt-1">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-body">
        <h6 class="mb-1">Perbandingan Harga per Pasar • <?= htmlspecialchars(date('F Y', strtotime($toYm.'-01'))) ?></h6>
        <div class="text-subtle mb-2">Rata-rata bulanan untuk komoditas terpilih.</div>
        <canvas id="barChart" height="120"></canvas>
        <?php if (!$barRows): ?>
          <div class="small text-muted mt-2">Data tidak tersedia untuk filter saat ini.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card">
      <div class="card-body">
        <h6 class="mb-1">Tren Harga per Pasar</h6>
        <div class="text-subtle mb-2">Periode <?= htmlspecialchars($fromYm) ?> → <?= htmlspecialchars($toYm) ?>.</div>
        <canvas id="lineChart" height="120"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Tabel ringkas -->
<div class="card mt-3">
  <div class="card-body">
    <h6 class="mb-2">Ringkasan Bulanan • <?= htmlspecialchars($commodities[array_search($c1, array_column($commodities,'id'))]['name'] ?? 'Komoditas') ?></h6>
    <div class="table-responsive">
      <table class="table table-sm table-striped align-middle">
        <thead class="table-light">
          <tr>
            <th>Bulan</th>
            <?php foreach ($lineDatasets as $ds): ?>
              <th><?= htmlspecialchars($ds['name']) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach($labels as $i=>$ym): ?>
            <tr>
              <td><?= htmlspecialchars($ym) ?></td>
              <?php foreach ($lineDatasets as $ds): ?>
                <td>Rp<?= number_format($ds['values'][$i] ?? 0,0,',','.') ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
// Auto submit on change
['commodity_id'].forEach(id=>{
  const el=document.getElementById(id); if(el){ el.addEventListener('change',()=>document.getElementById('filterForm').submit()); }
});
document.getElementById('regency')?.addEventListener('change',()=>document.getElementById('filterForm').submit());

// Helper buttons
const sel = document.getElementById('market_ids');
document.getElementById('btnSelectAll')?.addEventListener('click', ()=>{
  [...sel.options].forEach(o=>o.selected=true);
  document.getElementById('filterForm').submit();
});
document.getElementById('btnClear')?.addEventListener('click', ()=>{
  [...sel.options].forEach(o=>o.selected=false);
});

// Bar chart (bulan terbaru)
const barData = <?= json_encode($barRows) ?>;
if (barData && barData.length){
  new Chart(document.getElementById('barChart'), {
    type:'bar',
    data:{
      labels: barData.map(r=>r.name+' ('+r.regency+')'),
      datasets:[{ label:'Rata-rata', data: barData.map(r=>r.avgp) }]
    },
    options:{
      maintainAspectRatio:false,
      indexAxis:'y',
      plugins:{ legend:{ display:false }},
      scales:{ x:{ ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') }}}
    }
  });
}

// Line chart (tren per pasar)
const labels = <?= json_encode($labels) ?>;
const phpDatasets = <?= json_encode($lineDatasets, JSON_UNESCAPED_UNICODE) ?>;
const ds = phpDatasets.map(d=>({ label:d.name, data:d.values, tension:.35 }));
new Chart(document.getElementById('lineChart'), {
  type:'line',
  data:{ labels, datasets: ds },
  options:{
    maintainAspectRatio:false,
    plugins:{ legend:{ position:'bottom' } },
    scales:{ y:{ ticks:{ callback:v=>'Rp'+Number(v).toLocaleString('id-ID') }}}
  }
});
</script>

<?php include __DIR__.'/../includes/footer.php'; ?>
