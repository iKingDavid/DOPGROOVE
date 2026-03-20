<?php
require_once __DIR__ . '/includes/public_header.php';

if (is_client_logged_in()) {
    header("Location: index.php");
    exit;
}

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $reg_loc = trim($_POST['registry_location'] ?? '');
    $password = $_POST['password'] ?? '';
    $passConfirm = $_POST['password_confirm'] ?? '';

    if ($password !== $passConfirm) {
        $err = "Passwords do not match";
    } elseif (strlen($password) < 6) {
        $err = "Password must be at least 6 characters";
    } elseif (empty($reg_loc)) {
        $err = "Please select a registry location.";
    } else {
        // Check email
        $check = $conn->prepare("SELECT id FROM clients WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $err = "Email already registered.";
        } else {
            // Create user
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO clients (name, email, phone, registry_location, password_hash, auth_provider, created_at) VALUES (?, ?, ?, ?, ?, 'LOCAL', NOW())");
            $stmt->bind_param("sssss", $name, $email, $phone, $reg_loc, $hash);
            if ($stmt->execute()) {
                // Auto login
                $id = $stmt->insert_id;
                $_SESSION['client'] = [
                    'id' => $id,
                    'name' => $name,
                    'email' => $email,
                    'registry_location' => $reg_loc,
                    'auth_provider' => 'LOCAL'
                ];
                header("Location: index.php");
                exit;
            } else {
                $err = "System error: " . $conn->error;
            }
        }
    }
}
?>

<div class="login-wrap">
  <div class="login-card" style="width:400px">
    <div style="text-align:center;margin-bottom:24px">
        <h2 style="font-size:24px">Create Account</h2>
        <p style="color:var(--muted)">Register to track your applications</p>
    </div>

    <?php if ($err): ?>
      <div class="alert danger"><?= e($err) ?></div>
      <div style="height:14px"></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      
      <label>Full Name</label>
      <input class="input" name="name" required placeholder="John Doe">
      <div style="height:12px"></div>
      
      <label>Email Address</label>
      <input class="input" type="email" name="email" required placeholder="you@example.com">
      <div style="height:12px"></div>
      
      <label>Phone Number</label>
      <input class="input" name="phone" placeholder="055..." required>
      <div style="height:12px"></div>
      
      <label>Registry Location</label>
      <select class="input" name="registry_location" required>
        <option value="">Select a location...</option>
        <?php 
            $locs = defined('REGISTRY_LOCATIONS') ? explode(',', REGISTRY_LOCATIONS) : ['Main Registry'];
            foreach($locs as $l): 
                $l = trim($l);
                if(!$l) continue;
        ?>
            <option value="<?= e($l) ?>"><?= e($l) ?></option>
        <?php endforeach; ?>
      </select>
      <div style="height:12px"></div>
      
      <label>Password</label>
      <input class="input" type="password" name="password" required placeholder="••••••••">
      <div style="height:12px"></div>
      
      <label>Confirm Password</label>
      <input class="input" type="password" name="password_confirm" required placeholder="••••••••">
      <div style="height:20px"></div>
      
      <button class="btn primary" type="submit" style="width:100%;padding:12px;font-size:15px">Sign Up</button>
    </form>
    
     <div style="margin-top:20px;text-align:center;font-size:13px">
        Already have an account? <a href="login.php">Log in</a>
    </div>
  </div>
</div>
</body>
</html>
