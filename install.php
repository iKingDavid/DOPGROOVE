<?php
require_once __DIR__ . '/includes/bootstrap.php';

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$errors = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
    $conn->set_charset('utf8mb4');

    // Create DB if not exists
    $conn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->select_db(DB_NAME);

    // Check if installed
    $conn->select_db(DB_NAME);
    $res = $conn->query("SHOW TABLES LIKE 'users'");
    if ($res && $res->num_rows > 0) {
        $cnt = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
        if ($cnt > 0) {
             die("<h1>System Already Installed</h1><p>The system is already installed. For security, please delete <code>install.php</code> or rename it.</p><p><a href='login.php'>Go to Login</a></p>");
        }
    }

    // Run schema
    $sql = file_get_contents(__DIR__ . '/database/schema.sql');
    if (!$sql) throw new Exception("schema.sql not found.");

    // Remove comments and split by ; (simple splitter)
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $chunks = array_filter(array_map('trim', explode(";", $sql)));

    foreach ($chunks as $q) {
      if (!$q) continue;
      try {
        $conn->query($q);
      } catch (mysqli_sql_exception $ex) {
        // Make installer idempotent (ignore duplicate index errors on re-run)
        // 1061 = Duplicate key name
        if ((int)$ex->getCode() === 1061 || stripos($ex->getMessage(), 'Duplicate key name') !== false) {
          continue;
        }
        throw $ex;
      }
    }

    // Create admin if no users
    $count = $conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'] ?? 0;
    if ((int)$count === 0) {
      $adminUser = 'admin';
      $adminPass = 'admin123';
      $hash = password_hash($adminPass, PASSWORD_BCRYPT);
      $stmt = $conn->prepare("INSERT INTO users (name, username, password_hash, role) VALUES (?,?,?, 'ADMIN')");
      $name = 'System Admin';
      $stmt->bind_param('sss', $name, $adminUser, $hash);
      $stmt->execute();
      $stmt->close();
    }

    $done = true;
  } catch (Throwable $e) {
    $errors[] = $e->getMessage();
  }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png">
  <link rel="icon" href="assets/favicon.ico">
  <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <h2>Install / Setup</h2>
    <p>This will create the database tables and a default admin user on this computer.</p>

    <?php if ($errors): ?>
      <div class="alert danger">
        <b>Install failed:</b><br>
        <?= e(implode(" | ", $errors)) ?>
      </div>
      <div style="height:10px"></div>
    <?php endif; ?>

    <?php if ($done): ?>
      <div class="alert ok">
        ✅ Installation completed.
      </div>
      <div style="height:10px"></div>
      <div class="card">
        <div style="font-weight:700;margin-bottom:6px">Default login</div>
        <div style="color:var(--muted);font-size:13px">
          Username: <b>admin</b><br>
          Password: <b>admin123</b><br>
          <span style="color:var(--warn)">Change the password immediately after login.</span>
        </div>
      </div>
      <div style="height:12px"></div>
      <a class="btn primary" href="index.php">Go to Login</a>
    <?php else: ?>
      <div class="card">
        <div style="color:var(--muted);font-size:13px">
          <b>DB Host:</b> <?= e(DB_HOST) ?><br>
          <b>DB User:</b> <?= e(DB_USER) ?><br>
          <b>DB Name:</b> <?= e(DB_NAME) ?>
        </div>
      </div>
      <div style="height:12px"></div>
      <form method="post">
        <button class="btn primary" type="submit">Run Install</button>
      </form>
      <div style="height:10px"></div>
      <div style="color:var(--muted);font-size:12px">
        If this fails, confirm your MySQL is running and that your credentials in <code>config/app.php</code> are correct.
      </div>
    <?php endif; ?>
  </div>
</div>
<script src="assets/app.js"></script>
</body>
</html>
