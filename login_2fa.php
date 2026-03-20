<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/Totp.php';

use App\Security\Totp;

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['partial_login_user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['partial_login_user_id'];
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $code = trim($_POST['code'] ?? '');
    
    // Fetch secret
    $stmt = db_prepare($conn, "SELECT * FROM users WHERE id = ?", "i", [$user_id]);
    $user = db_fetch_one($stmt);
    $stmt->close();
    
    if ($user) {
        $secret = $user['two_factor_secret'];
        if (Totp::verify($secret, $code)) {
            // Login Success
            unset($_SESSION['partial_login_user_id']);
            unset($user['password_hash']);
            unset($user['two_factor_secret']); // Don't store secret in session
            
            session_regenerate_id(true);
            $_SESSION['user'] = $user;
            
            flash_set('ok', 'Authentication successful.');
            header("Location: dashboard.php");
            exit;
        } else {
            $err = "Invalid authentication code.";
        }
    } else {
        // User disappeared?
        unset($_SESSION['partial_login_user_id']);
        header("Location: login.php");
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Two-Factor Authentication — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div style="text-align:center;margin-bottom:20px">
      <h3>Two-Factor Authentication</h3>
      <p style="color:var(--muted);font-size:13px">Please enter the code from your authenticator app.</p>
    </div>

    <?php if ($err): ?>
      <div class="alert danger"><?= e($err) ?></div>
      <div style="height:10px"></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <label>Authentication Code</label>
      <input class="input" name="code" placeholder="123456" required autofocus autocomplete="off" pattern="[0-9]*" inputmode="numeric">
      <div style="height:15px"></div>
      <button class="btn primary" type="submit" style="width:100%">Verify</button>
    </form>
    
    <div style="height:15px"></div>
    <div style="text-align:center">
        <a href="login.php" style="font-size:13px;color:var(--muted)">Cancel</a>
    </div>
  </div>
</div>
</body>
</html>
