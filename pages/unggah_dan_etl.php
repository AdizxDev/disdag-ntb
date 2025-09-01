<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php';

/* ===================== Helpers ===================== */
function norm($s){
  $s = mb_strtolower(trim($s));
  $s = preg_replace('/\s+/', ' ', $s);
  $s = str_replace(['-', '/', '\\', '.', ',', '  '], ' ', $s);
  return trim($s);
}
function parse_price($v){
  // terima "12.500", "12,500", "12 500", "12500"
  $v = str_replace(['.', ' ', "\xc2\xa0"], '', $v);
  $v = str_replace(',', '', $v);
  $v = preg_replace('/[^\d\-]/', '', $v);
  return (int)$v;
}
function parse_date_generic($s){
  $s = trim($s);
  if (!$s) return null;
  $fmts = ['Y-m-d','d/m/Y','Y/m/d','d-m-Y','m/d/Y','Y-m','Y/m','m-Y'];
  foreach($fmts as $f){
    $dt = DateTime::createFromFormat($f, $s);
    if ($dt) {
      // jika hanya YM, pakai tanggal 1
      if ($f==='Y-m' || $f==='Y/m' || $f==='m-Y') { $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), 1); }
      return $dt->format('Y-m-d');
    }
  }
  // fallback: coba strtotime
  $ts = strtotime($s);
  return $ts ? date('Y-m-d', $ts) : null;
}
function ensure_dir($path){ if(!is_dir($path)) @mkdir($path, 0775, true); }

/* ===================== Template CSV ===================== */
if (isset($_GET['download']) && $_GET['download']==='template') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=template_harga_disdag.csv');
  $out = fopen('php://output','w');
  fputcsv($out, ['komoditas','pasar','kabupaten','tanggal','harga']);
  // contoh baris
  fputcsv($out, ['Beras','Pasar Mandalika','Kota Mataram', date('Y-m-01'), '13000']);
  fputcsv($out, ['Gula Pasir','Pasar Selong','Lombok Timur', date('Y-m-01'), '16500']);
  fclose($out); exit;
}

/* ===================== Master data (mapping cepat) ===================== */
$commodities = $mysqli->query("SELECT id,name FROM commodities WHERE is_active=1")->fetch_all(MYSQLI_ASSOC);
$markets     = $mysqli->query("SELECT id,name,regency FROM markets")->fetch_all(MYSQLI_ASSOC);

$comMap = []; // "beras" => id
foreach($commodities as $c){ $comMap[mb_strtolower($c['name'])] = (int)$c['id']; }

$marketMap = []; // "pasar mandalika|kota mataram" => id ; "pasar mandalika|" juga dicatat
foreach($markets as $m){
  $key1 = mb_strtolower($m['name']).'|'.mb_strtolower($m['regency']);
  $key2 = mb_strtolower($m['name']).'|';
  $marketMap[$key1] = (int)$m['id'];
  if (!isset($marketMap[$key2])) $marketMap[$key2] = (int)$m['id']; // fallback jika kabupaten kosong
}

/* ===================== State ===================== */
$step = 'form';
$preview = [];
$stats = ['rows'=>0,'ok'=>0,'bad'=>0];
$errors = [];
$summary = ['inserted'=>0,'updated'=>0,'skipped'=>0];
$mode = $_POST['mode'] ?? 'append'; // append | upsert
$delimiter = $_POST['delimiter'] ?? ',';
$hasHeader = isset($_POST['has_header']) ? (bool)$_POST['has_header'] : true;
$fileToken = $_POST['file_token'] ?? '';

/* ===================== Upload & Preview ===================== */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='upload') {
  if (!isset($_FILES['csv']) || $_FILES['csv']['error']!==UPLOAD_ERR_OK){
    $errors[] = 'Gagal mengunggah file.';
  } else {
    $tmp = $_FILES['csv']['tmp_name'];
    $store = __DIR__.'/../storage/uploads';
    ensure_dir($store);
    $token = 'etl_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.csv';
    $dest  = $store.'/'.$token;
    if (!move_uploaded_file($tmp, $dest)){
      $errors[] = 'Tidak bisa menyimpan file yang diunggah.';
    } else {
      $fileToken = $token;
      // Baca beberapa baris untuk preview + validasi cepat
      $fh = fopen($dest, 'r');
      if (!$fh) { $errors[] = 'Tidak bisa membaca file.'; }
      else {
        $del = $delimiter === ';' ? ';' : ($delimiter === '\t' ? "\t" : ',');
        $header = $hasHeader ? fgetcsv($fh, 0, $del) : ['komoditas','pasar','kabupaten','tanggal','harga'];
        if (!$header) $header = [];
        $hnorm = array_map('norm', $header);

        // cari index kolom penting
        $aliases = [
          'commodity' => ['komoditas','commodity','barang','komoditi','nama komoditas'],
          'market'    => ['pasar','market','nama pasar'],
          'regency'   => ['kabupaten','kota','kab/kota','regency'],
          'date'      => ['tanggal','date','price date','tgl','bulan','periode'],
          'price'     => ['harga','price','nilai','rata','rata2','avg']
        ];
        $idx = ['commodity'=>null,'market'=>null,'regency'=>null,'date'=>null,'price'=>null];
        foreach ($idx as $k=>$v){
          foreach ($aliases[$k] as $cand){
            $pos = array_search(norm($cand), $hnorm, true);
            if ($pos !== false){ $idx[$k] = $pos; break; }
          }
        }
        if ($idx['commodity']===null || $idx['market']===null || $idx['date']===null || $idx['price']===null){
          $errors[] = 'Kolom wajib tidak ditemukan. Pastikan ada kolom: Komoditas, Pasar, Tanggal, Harga (Kabupaten opsional).';
        } else {
          $rowsPreview = 0;
          while(($row = fgetcsv($fh, 0, $del)) !== false){
            if (count(array_filter($row, fn($x)=>$x!==null && $x!=='', ARRAY_FILTER_USE_BOTH))==0) continue;
            $rowsPreview++;
            $kom = trim($row[$idx['commodity']] ?? '');
            $pas = trim($row[$idx['market']] ?? '');
            $kab = trim($row[$idx['regency']] ?? '');
            $tgl = parse_date_generic($row[$idx['date']] ?? '');
            $hrg = parse_price($row[$idx['price']] ?? '');
            $preview[] = [
              'komoditas'=>$kom, 'pasar'=>$pas, 'kabupaten'=>$kab, 'tanggal'=>$tgl, 'harga'=>$hrg
            ];
            if ($rowsPreview>=8) break;
          }
          $stats['rows'] = (int)max($rowsPreview, 0);
          fclose($fh);
          $step = 'preview';
        }
      }
    }
  }
}

/* ===================== Process ETL ===================== */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='process' && $fileToken){
  $store = __DIR__.'/../storage/uploads';
  $path  = realpath($store.'/'.$fileToken);
  if (!$path || !is_file($path)){
    $errors[] = 'File sementara tidak ditemukan. Silakan unggah ulang.';
  } else {
    $fh = fopen($path, 'r');
    if (!$fh) { $errors[] = 'Tidak bisa membuka file untuk diproses.'; }
    else {
      $del = $delimiter === ';' ? ';' : ($delimiter === '\t' ? "\t" : ',');
      $header = $hasHeader ? fgetcsv($fh, 0, $del) : ['komoditas','pasar','kabupaten','tanggal','harga'];
      if (!$header) $header = [];
      $hnorm = array_map('norm', $header);
      $aliases = [
        'commodity' => ['komoditas','commodity','barang','komoditi','nama komoditas'],
        'market'    => ['pasar','market','nama pasar'],
        'regency'   => ['kabupaten','kota','kab/kota','regency'],
        'date'      => ['tanggal','date','price date','tgl','bulan','periode'],
        'price'     => ['harga','price','nilai','rata','rata2','avg']
      ];
      $idx = ['commodity'=>null,'market'=>null,'regency'=>null,'date'=>null,'price'=>null];
      foreach ($idx as $k=>$v){
        foreach ($aliases[$k] as $cand){
          $pos = array_search(norm($cand), $hnorm, true);
          if ($pos !== false){ $idx[$k] = $pos; break; }
        }
      }
      if ($idx['commodity']===null || $idx['market']===null || $idx['date']===null || $idx['price']===null){
        $errors[] = 'Kolom wajib tidak ditemukan. Pastikan ada kolom: Komoditas, Pasar, Tanggal, Harga.';
      } else {
        // siapkan statement insert
        if ($mode==='upsert'){
          $sql = "INSERT INTO prices (commodity_id, market_id, price, price_date)
                  VALUES (?,?,?,?)
                  ON DUPLICATE KEY UPDATE price=VALUES(price)";
        } else {
          $sql = "INSERT IGNORE INTO prices (commodity_id, market_id, price, price_date) VALUES (?,?,?,?)";
        }
        $ins = $mysqli->prepare($sql);

        $line=0;
        while(($row = fgetcsv($fh, 0, $del)) !== false){
          $line++;
          if (count(array_filter($row, fn($x)=>$x!==null && $x!=='', ARRAY_FILTER_USE_BOTH))==0) continue;

          $kom = trim($row[$idx['commodity']] ?? '');
          $pas = trim($row[$idx['market']] ?? '');
          $kab = trim($row[$idx['regency']] ?? '');
          $tgl = parse_date_generic($row[$idx['date']] ?? '');
          $hrg = parse_price($row[$idx['price']] ?? '');

          if (!$kom || !$pas || !$tgl || $hrg<=0){ $summary['skipped']++; continue; }

          $cid = $comMap[mb_strtolower($kom)] ?? null;
          // cari pasar: prioritas "nama|kab", lalu "nama|"
          $mid = $marketMap[mb_strtolower($pas).'|'.mb_strtolower($kab)] ?? $marketMap[mb_strtolower($pas).'|'] ?? null;

          if (!$cid || !$mid) { $summary['skipped']++; continue; }

          $ins->bind_param('iiis', $cid, $mid, $hrg, $tgl);
          $ok = $ins->execute();
          if ($ok){
            // affected_rows: 1 insert baru, 2 upsert update, 0 ignore
            if ($ins->affected_rows === 1) $summary['inserted']++;
            elseif ($ins->affected_rows === 2) $summary['updated']++;
            else $summary['skipped']++; // duplicate ignored
          } else {
            $summary['skipped']++;
          }
        }
        fclose($fh);
        $step = 'done';
      }
    }
  }
}
?>
<style>
  .dropcard { border:1px dashed #cbd5e1; border-radius:14px; padding:18px; background:#f8fafc }
  .card-fine{ border:1px solid #eef2f7; border-radius:16px }
  .muted{ color:#64748b }
  .code{ font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; background:#f1f5f9; padding:.2rem .45rem; border-radius:6px }
</style>

<div class="d-flex align-items-center justify-content-between mb-2">
  <h4 class="mb-0"><i class="bi bi-cloud-upload me-2"></i>Unggah Data & ETL</h4>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-secondary" href="?download=template">
      <i class="bi bi-download me-1"></i>Template CSV
    </a>
  </div>
</div>
<p class="text-muted">Unggah CSV harga harian untuk diproses ke tabel <span class="code">prices</span>. Kolom yang didukung: <span class="code">komoditas</span>, <span class="code">pasar</span>, <span class="code">kabupaten</span> (opsional), <span class="code">tanggal</span>, <span class="code">harga</span>.</p>

<?php if ($errors): ?>
  <div class="alert alert-danger">
    <strong>Gagal:</strong>
    <ul class="mb-0">
      <?php foreach($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if ($step==='form'): ?>
  <div class="card card-fine p-3">
    <form method="post" enctype="multipart/form-data" class="row g-3">
      <input type="hidden" name="action" value="upload">
      <div class="col-lg-6">
        <div class="dropcard h-100">
          <label class="form-label">Pilih file CSV</label>
          <input type="file" name="csv" class="form-control" accept=".csv" required>
          <div class="small muted mt-2">Ukuran file besar? Tidak masalah—pemrosesan dilakukan baris per baris.</div>
        </div>
      </div>
      <div class="col-lg-3">
        <div class="card h-100 card-fine p-3">
          <label class="form-label">Delimiter</label>
          <select class="form-select" name="delimiter">
            <option value="," <?= $delimiter===','?'selected':'' ?>>Koma (,)</option>
            <option value=";" <?= $delimiter===';'?'selected':'' ?>>Titik koma (;)</option>
            <option value="\t" <?= $delimiter==="\t"?'selected':'' ?>>Tab</option>
          </select>
          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="has_header" id="has_header" <?= $hasHeader?'checked':'' ?>>
            <label class="form-check-label" for="has_header">Baris pertama adalah header</label>
          </div>
        </div>
      </div>
      <div class="col-lg-3">
        <div class="card h-100 card-fine p-3">
          <label class="form-label">Mode ETL</label>
          <select class="form-select" name="mode">
            <option value="append" <?= $mode==='append'?'selected':'' ?>>Append (abaikan duplikat)</option>
            <option value="upsert" <?= $mode==='upsert'?'selected':'' ?>>Upsert (update jika ada)</option>
          </select>
          <button class="btn btn-primary w-100 mt-3"><i class="bi bi-eye me-1"></i>Unggah & Preview</button>
        </div>
      </div>
    </form>
  </div>

<?php elseif ($step==='preview'): ?>
  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card card-fine p-3">
        <h6 class="mb-2">Preview 8 baris pertama</h6>
        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle">
            <thead class="table-light">
              <tr><th>Komoditas</th><th>Pasar</th><th>Kab/Kota</th><th>Tanggal</th><th class="text-end">Harga</th></tr>
            </thead>
            <tbody>
              <?php foreach($preview as $r): ?>
              <tr>
                <td><?= htmlspecialchars($r['komoditas']) ?></td>
                <td><?= htmlspecialchars($r['pasar']) ?></td>
                <td><?= htmlspecialchars($r['kabupaten']) ?></td>
                <td><?= htmlspecialchars($r['tanggal']) ?></td>
                <td class="text-end">Rp<?= number_format($r['harga'],0,',','.') ?></td>
              </tr>
              <?php endforeach; if (!$preview): ?>
              <tr><td colspan="5" class="text-muted">Tidak ada baris terbaca.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <div class="small muted">Jika nama pasar sama, sisipkan kolom <span class="code">kabupaten</span> agar tepat.</div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card card-fine p-3">
        <h6 class="mb-2">Siap diproses</h6>
        <ul class="mb-2 muted">
          <li>Mode: <strong><?= $mode==='upsert'?'Upsert (update jika ada)':'Append (abaikan duplikat)' ?></strong></li>
          <li>Delimiter: <strong><?= $delimiter===';'?';':($delimiter==="\t"?'TAB':',') ?></strong></li>
          <li>Header: <strong><?= $hasHeader?'Ya':'Tidak' ?></strong></li>
        </ul>
        <form method="post">
          <input type="hidden" name="action" value="process">
          <input type="hidden" name="file_token" value="<?= htmlspecialchars($fileToken) ?>">
          <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
          <input type="hidden" name="delimiter" value="<?= htmlspecialchars($delimiter) ?>">
          <input type="hidden" name="has_header" value="<?= $hasHeader?1:0 ?>">
          <button class="btn btn-success w-100"><i class="bi bi-gear-wide-connected me-1"></i>Proses ETL</button>
        </form>
        <a class="btn btn-outline-secondary w-100 mt-2" href="<?= BASE_URL.'/pages/unggah_etl.php' ?>">Batal</a>
      </div>
    </div>
  </div>

<?php elseif ($step==='done'): ?>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card card-fine p-3">
        <h6 class="mb-2">Hasil ETL</h6>
        <div class="row text-center">
          <div class="col-4">
            <div class="muted">Inserted</div>
            <div class="fs-4 fw-bold text-success"><?= (int)$summary['inserted'] ?></div>
          </div>
          <div class="col-4">
            <div class="muted">Updated</div>
            <div class="fs-4 fw-bold text-primary"><?= (int)$summary['updated'] ?></div>
          </div>
          <div class="col-4">
            <div class="muted">Skipped</div>
            <div class="fs-4 fw-bold text-warning"><?= (int)$summary['skipped'] ?></div>
          </div>
        </div>
        <canvas id="resChart" height="100" class="mt-3"></canvas>
        <div class="d-flex gap-2 mt-3">
          <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL.'/pages/analisis_harga.php' ?>"><i class="bi bi-graph-up me-1"></i>Analisis Harga</a>
          <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL.'/pages/perbandingan_pasar.php' ?>"><i class="bi bi-geo me-1"></i>Perbandingan Pasar</a>
          <a class="btn btn-outline-secondary btn-sm" href="<?= BASE_URL.'/pages/unggah_etl.php' ?>"><i class="bi bi-arrow-repeat me-1"></i>Unggah Lagi</a>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card card-fine p-3">
        <h6 class="mb-2">Tips Data</h6>
        <ul class="mb-0 muted">
          <li>Gunakan format tanggal <span class="code">YYYY-MM-DD</span> atau <span class="code">DD/MM/YYYY</span>.</li>
          <li>Jika nama pasar sama di beberapa kabupaten, sertakan kolom <span class="code">kabupaten</span>.</li>
          <li><strong>Append</strong> = duplikat diabaikan. <strong>Upsert</strong> = duplikat di-update (butuh index unik di <span class="code">prices</span>).</li>
        </ul>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script>
  const r = <?= json_encode($summary) ?>;
  new Chart(document.getElementById('resChart'), {
    type:'bar',
    data:{ labels:['Inserted','Updated','Skipped'], datasets:[{ data:[r.inserted,r.updated,r.skipped] }]},
    options:{ maintainAspectRatio:false, plugins:{ legend:{display:false} } }
  });
  </script>
<?php endif; ?>

<?php include __DIR__.'/../includes/footer.php'; ?>
