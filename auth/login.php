<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
session_start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';

  $stmt = $mysqli->prepare("SELECT id, name, email, password FROM users WHERE email = ?");
  $stmt->bind_param('s', $email);
  $stmt->execute();
  $res = $stmt->get_result();

  if ($row = $res->fetch_assoc()) {
    if ($pass === $row['password']) {
      $_SESSION['user'] = [
        'id'    => (int)$row['id'],
        'name'  => $row['name'],
        'email' => $row['email']
      ];
      header('Location: ' . BASE_URL . '/pages/dashboard.php');
      exit;
    }
  }
  $error = 'Email atau password salah';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Login - Disdag NTB</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Bootstrap & Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <style>
    :root{
      --grad-1: #0ea5e9;   /* sky-500 */
      --grad-2: #2563eb;   /* indigo-600 */
      --grad-3: #7c3aed;   /* violet-600 */
      --glass-bg: 255,255,255;   /* rgb */
    }
    html,body{height:100%}
    body{
      background: radial-gradient(1200px 800px at 10% 10%, rgba(14,165,233,.25), transparent 50%),
                  radial-gradient(1000px 700px at 90% 90%, rgba(124,58,237,.25), transparent 50%),
                  linear-gradient(135deg, #f0f5ff 0%, #eef2f7 100%);
      display:flex; align-items:center; justify-content:center;
      font-feature-settings:"cv02","cv03","cv04","cv11";
    }
    .login-shell{
      width:min(1080px, 96vw);
      border-radius:24px;
      overflow:hidden;
      box-shadow: 0 20px 60px rgba(2,6,23,.18);
      display:grid;
      grid-template-columns: 1.1fr 1fr;
      background: transparent;
    }
    /* Left Hero */
    .hero{
      position:relative; color:#fff; padding:48px;
      background: linear-gradient(135deg, var(--grad-2), var(--grad-3));
      min-height:520px;
    }
    .hero .badge{
      background: rgba(255,255,255,.18); backdrop-filter: blur(6px);
      border:1px solid rgba(255,255,255,.25);
    }
    .hero h1{ font-weight:800; letter-spacing:.3px }
    .hero p{ opacity:.92 }
    .hero-blob{
      position:absolute; inset:auto -120px -120px auto; width:400px; height:400px;
      background: radial-gradient(circle at 30% 30%, rgba(255,255,255,.35), rgba(255,255,255,0) 60%);
      filter: blur(20px);
      pointer-events:none;
    }
    .wave{
      position:absolute; left:0; right:0; bottom:-1px; height:90px; opacity: .25;
    }
    /* Right Form (Glass Card) */
    .glass{
      background: rgba(var(--glass-bg), .82);
      backdrop-filter: blur(14px);
      border: 1px solid rgba(2,6,23,.06);
      padding: 40px 34px;
    }
    .brand{
      display:flex; align-items:center; gap:10px; margin-bottom:10px;
      color:#0f172a; text-decoration:none;
    }
    .brand .logo{
      width:44px; height:44px; border-radius:12px;
      display:grid; place-items:center;
      background: linear-gradient(135deg, var(--grad-1), var(--grad-2));
      color:#fff; box-shadow: 0 10px 24px rgba(37,99,235,.35);
    }
    .form-floating>.form-control{border-radius:12px}
    .input-group .form-control{border-right:0}
    .input-group .btn{border-left:0}
    .btn-primary{
      background: linear-gradient(135deg, var(--grad-2), var(--grad-1));
      border:0; box-shadow: 0 10px 24px rgba(37,99,235,.35);
    }
    .btn-primary:hover{ filter:brightness(1.05) }
    .muted{ color:#6b7280; font-size:.92rem }
    .divider{
      height:1px; background:rgba(2,6,23,.06); margin:18px 0 8px;
    }
    @media (max-width: 992px){
      .login-shell{ grid-template-columns: 1fr }
      .hero{ display:none }
    }
  </style>
</head>
<body>
  <div class="login-shell">

    <!-- LEFT: HERO -->
    <section class="hero">
      <span class="badge rounded-pill px-3 py-2 mb-4">
        <i class="bi bi-shield-lock me-1"></i> Portal Admin
      </span>
      <h1 class="display-6 mb-3">Dinas Perdagangan <br>Provinsi Nusa Tenggara Barat</h1>
      <p class="lead">Monitoring harga komoditas, kebijakan stabilisasi, dan insight pasar dalam satu dashboard terpadu.</p>

      <div class="mt-4 small opacity-75">
        <i class="bi bi-check2-circle me-1"></i> Keamanan terkontrol
        <span class="mx-2">•</span>
        <i class="bi bi-graph-up-arrow me-1"></i> Analitik harga real time
        <span class="mx-2">•</span>
        <i class="bi bi-cloud-arrow-up me-1"></i> ETL & Ekspor Data
      </div>

      <div class="hero-blob"></div>
      <!-- Decorative wave -->
      <svg class="wave" viewBox="0 0 1440 320"><path fill="#ffffff" d="M0,96L40,96C80,96,160,96,240,128C320,160,400,224,480,224C560,224,640,160,720,138.7C800,117,880,139,960,149.3C1040,160,1120,160,1200,154.7C1280,149,1360,139,1400,133.3L1440,128L1440,320L1400,320C1360,320,1280,320,1200,320C1120,320,1040,320,960,320C880,320,800,320,720,320C640,320,560,320,480,320C400,320,320,320,240,320C160,320,80,320,40,320L0,320Z"/></svg>
    </section>

    <!-- RIGHT: FORM -->
    <section class="glass">
      <a class="brand" href="#">
        <span class="logo"><i class="bi bi-shop-window fs-5"></i></span>
        <span class="fw-bold">Disdag NTB</span>
      </a>
      <div class="muted mb-3">Masuk untuk mengelola data & dashboard.</div>

      <?php if ($error): ?>
        <div class="alert alert-danger d-flex align-items-center py-2" role="alert">
          <i class="bi bi-x-circle me-2"></i>
          <div><?= htmlspecialchars($error) ?></div>
        </div>
      <?php endif; ?>

      <form method="post" autocomplete="off" id="loginForm">
        <div class="form-floating mb-3">
          <input type="email" class="form-control" id="email" name="email" placeholder="admin@disdag.ntb.go.id" required autofocus>
          <label for="email"><i class="bi bi-envelope me-1"></i> Email</label>
        </div>

        <div class="input-group mb-2">
          <div class="form-floating flex-grow-1">
            <input type="password" class="form-control border-end-0" id="password" name="password" placeholder="••••••••" required>
            <label for="password"><i class="bi bi-lock me-1"></i> Password</label>
          </div>
          <button class="btn btn-outline-secondary" type="button" id="togglePw" title="Tampilkan/Sembunyikan">
            <i class="bi bi-eye"></i>
          </button>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="remember" disabled>
            <label class="form-check-label muted" for="remember">Ingat saya</label>
          </div>
          <a class="small text-decoration-none" href="#" onclick="return false;" title="Hubungi admin untuk reset">Lupa password?</a>
        </div>

        <div class="d-grid">
          <button class="btn btn-primary btn-lg" id="btnSubmit" type="submit">
            <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
          </button>
        </div>
      </form>

      <div class="divider"></div>
      <div class="d-flex align-items-center justify-content-between">
        <span class="muted">© <?= date('Y') ?> Dinas Perdagangan NTB</span>
        <span class="muted"><i class="bi bi-shield-check me-1"></i> Secure Access</span>
      </div>
    </section>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Show / Hide password
    const pw = document.getElementById('password');
    const btn = document.getElementById('togglePw');
    btn.addEventListener('click', () => {
      const isText = pw.getAttribute('type') === 'text';
      pw.setAttribute('type', isText ? 'password' : 'text');
      btn.innerHTML = isText ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
      pw.focus();
    });
    // Loading state on submit
    const f = document.getElementById('loginForm');
    const submitBtn = document.getElementById('btnSubmit');
    f.addEventListener('submit', () => {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses...';
    });
  </script>
</body>
</html>
