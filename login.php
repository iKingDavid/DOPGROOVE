<?php
require_once __DIR__ . '/includes/bootstrap.php';

$needsInstall = false;
try {
  mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
  $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
  $conn->set_charset('utf8mb4');
  if (session_status() === PHP_SESSION_NONE) session_start();
  // quick check
  $conn->query("SELECT 1 FROM users LIMIT 1");
} catch (Throwable $e) {
  $needsInstall = true;
}
if ($needsInstall) {
  header("Location: install.php");
  exit;
}

require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
  header("Location: dashboard.php");
  exit;
}

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db_prepare($conn, "SELECT id, name, username, password_hash, role, two_factor_enabled FROM users WHERE username = ? LIMIT 1", "s", [$username]);
    $user = db_fetch_one($stmt);
    $stmt->close();

    if (!$user || !password_verify($password, $user['password_hash'])) {
      $err = "Invalid username or password.";
    } else {
      if (!empty($user['two_factor_enabled'])) {
          $_SESSION['partial_login_user_id'] = $user['id'];
          header("Location: login_2fa.php");
          exit;
      }

      unset($user['password_hash']);
      unset($user['two_factor_enabled']);
      session_regenerate_id(true);
      $_SESSION['user'] = $user;
      flash_set('ok', 'Welcome back, ' . $user['name'] . '!');
      header("Location: dashboard.php");
      exit;
    }
  } catch (Throwable $e) {
    $err = "Login failed: " . $e->getMessage();
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(APP_NAME) ?> — Staff Portal</title>
  <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png">
  <link rel="icon" href="assets/favicon.ico">
  <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png">
  <link rel="manifest" href="site.webmanifest">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;justify-content:center">
      <img src="assets/avatar_default.png" style="width:60px;height:60px;border-radius:50%;box-shadow:var(--shadow)">
    </div>
    <div style="text-align:center;margin-bottom:20px">
      <div>
        <h2 style="margin:0"><?= e(APP_NAME) ?></h2>
        <p style="margin:0;color:var(--muted);font-size:13px"><?= e(ORG_NAME) ?></p>
      </div>
    </div>

    <?php if ($err): ?>
      <div class="alert danger"><?= e($err) ?></div>
      <div style="height:10px"></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <label>Username</label>
      <input class="input" name="username" placeholder="e.g. admin" required>
      <div style="height:10px"></div>
      <label>Password</label>
      <input class="input" type="password" name="password" placeholder="••••••••" required>
      <div style="height:14px"></div>
      <button class="btn primary" type="submit" style="width:100%">Staff Portal</button>
    </form>

    <div style="height:12px"></div>
    <div style="text-align:center;margin-bottom:10px;display:flex;justify-content:center;gap:15px">
        <a href="index.php" style="font-size:13px">&larr; Public Home</a>
        <a href="client_login.php" style="font-size:13px">Public Login &rarr;</a>
    </div>

  </div>
</div>
<script src="assets/app.js"></script>
</body>
</html>
