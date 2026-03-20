<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/Totp.php';
use App\Security\Totp;
require_login();

$user = current_user();
$msg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'avatar') {
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                    throw new Exception("Invalid image format.");
                }
                
                $newName = 'avatar_' . $user['id'] . '_' . time() . '.' . $ext;
                $target = __DIR__ . '/uploads/' . $newName;
                
                if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads');
                
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $target)) {
                    // Update DB
                    $path = 'uploads/' . $newName;
                    db_prepare($conn, "UPDATE users SET avatar_path=? WHERE id=?", "si", [$path, $user['id']])->close();
                    
                    // Update session
                    $_SESSION['user']['avatar_path'] = $path;
                    $user['avatar_path'] = $path;
                    
                    $msg = ['type'=>'ok', 'text'=>'Avatar updated successfully.'];
                } else {
                    throw new Exception("Failed to save image.");
                }
            }
        }
        
        if ($action === 'password') {
            $cur = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $conf = $_POST['confirm_password'] ?? '';
            
            // Verify current
            $stmt = db_prepare($conn, "SELECT password_hash FROM users WHERE id=?", "i", [$user['id']]);
            $hash = db_fetch_one($stmt)['password_hash'];
            $stmt->close();
            
            if (!password_verify($cur, $hash)) throw new Exception("Current password incorrect.");
            if (strlen($new) < 6) throw new Exception("New password must be 6+ chars.");
            if ($new !== $conf) throw new Exception("New passwords do not match.");
            
            $newHash = password_hash($new, PASSWORD_BCRYPT);
            db_prepare($conn, "UPDATE users SET password_hash=? WHERE id=?", "si", [$newHash, $user['id']])->close();
            $msg = ['type'=>'ok', 'text'=>'Password changed.'];
        }
        
        if ($action === 'enable_2fa') {
            $secret = $_POST['secret'] ?? '';
            $code = $_POST['code'] ?? '';
            
            if (empty($secret) || empty($code)) throw new Exception("Missing secret or code.");
            
            if (Totp::verify($secret, $code)) {
                db_prepare($conn, "UPDATE users SET two_factor_secret=?, two_factor_enabled=1 WHERE id=?", "si", [$secret, $user['id']])->close();
                $msg = ['type'=>'ok', 'text'=>'Two-Factor Authentication enabled!'];
                // clear temp secret from session if we stored it (optional, logic below handles it)
            } else {
                throw new Exception("Invalid verification code.");
            }
        }

        if ($action === 'disable_2fa') {
            $password = $_POST['password'] ?? '';
             // Verify password first
            $stmt = db_prepare($conn, "SELECT password_hash FROM users WHERE id=?", "i", [$user['id']]);
            $hash = db_fetch_one($stmt)['password_hash'];
            $stmt->close();
            
            if (!password_verify($password, $hash)) throw new Exception("Incorrect password.");
            
            db_prepare($conn, "UPDATE users SET two_factor_secret=NULL, two_factor_enabled=0 WHERE id=?", "i", [$user['id']])->close();
            $msg = ['type'=>'ok', 'text'=>'Two-Factor Authentication disabled.'];
        }
        
    } catch (Exception $e) {
        $msg = ['type'=>'danger', 'text'=>$e->getMessage()];
    }
}

// Fetch 2FA status
$is2fa = (int)db_scalar($conn, "SELECT two_factor_enabled FROM users WHERE id=?", "i", [$user['id']]);

$GLOBALS['page_title'] = 'My Profile';
$GLOBALS['page_subtitle'] = 'Manage account settings';
require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-2">
    <div class="card">
        <h3>Profile Picture</h3>
        <div style="text-align:center;margin:20px 0">
            <?php 
                $av = !empty($user['avatar_path']) ? $user['avatar_path'] : 'assets/avatar_default.png'; 
            ?>
            <img src="<?= e($av) ?>" style="width:120px;height:120px;border-radius:50%;object-fit:cover;border:4px solid var(--panel);box-shadow:var(--shadow)">
        </div>
        
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="avatar">
            <label>Change Avatar</label>
            <div style="display:flex;gap:10px">
                <input class="input" type="file" name="avatar" accept="image/*" required>
                <button class="btn primary">Upload</button>
            </div>
        </form>
    </div>
    
    <div class="card">
        <h3>Change Password</h3>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="password">
            
            <label>Current Password</label>
            <input class="input" type="password" name="current_password" required>
            <div style="height:15px"></div>
            
            <label>New Password</label>
            <input class="input" type="password" name="new_password" required>
            <div style="height:15px"></div>
            
            <label>Confirm New Password</label>
            <input class="input" type="password" name="confirm_password" required>
            <div style="height:20px"></div>
            
            <button class="btn warn">Update Password</button>
        </form>
    </div>
    
    <!-- 2FA Section -->
    <div class="card">
        <h3>Two-Factor Authentication</h3>
        
        <?php if ($is2fa): ?>
            <div class="alert ok">
                <b>Status: Enabled</b><br>
                Your account is protected with 2FA.
            </div>
            <div style="height:15px"></div>
            <form method="post">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="disable_2fa">
                <label>Confirm Password to Disable</label>
                <input class="input" type="password" name="password" required>
                <div style="height:10px"></div>
                <button class="btn danger" data-confirm="Are you sure you want to remove 2FA protection?">Disable 2FA</button>
            </form>
        <?php else: ?>
            <div class="alert info">
                <b>Status: Disabled</b><br>
                Add an extra layer of security to your account.
            </div>
            <div style="height:15px"></div>
            
            <?php 
            $setup = isset($_GET['setup_2fa']);
            if ($setup): 
                $secret = Totp::generateSecret();
                $qrUrl = Totp::getQrUrl($user['username'], $secret, APP_NAME);
            ?>
                <div style="text-align:center;background:#fff;padding:10px;border-radius:8px;display:inline-block">
                    <img src="<?= e($qrUrl) ?>" alt="QR Code">
                </div>
                <div style="margin-top:10px;font-family:monospace;background:rgba(0,0,0,0.2);padding:5px;border-radius:4px;word-break:break-all">
                    Secret: <?= e($secret) ?>
                </div>
                <p style="color:var(--muted);font-size:13px">Scan this QR code with Google Authenticator or Authy.</p>
                
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="enable_2fa">
                    <input type="hidden" name="secret" value="<?= e($secret) ?>">
                    
                    <label>Enter Verification Code</label>
                    <input class="input" name="code" placeholder="123456" required autocomplete="off">
                    <div style="height:10px"></div>
                    <button class="btn primary">Verify & Enable</button>
                    <a href="profile.php" class="btn text">Cancel</a>
                </form>
            <?php else: ?>
                <a href="?setup_2fa=1" class="btn primary">Setup 2FA</a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
