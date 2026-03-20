<?php
require_once __DIR__ . '/includes/public_header.php';

if (is_client_logged_in()) {
    header("Location: index.php");
    exit;
}

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT * FROM clients WHERE email = ? AND auth_provider = 'LOCAL'");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user && password_verify($password, $user['password_hash'])) {
        // Login success
        session_regenerate_id(true);
        $_SESSION['client'] = $user;
        
        // redirect
        $next = $_GET['next'] ?? 'index.php';
        header("Location: $next");
        exit;
    } else {
        $err = "Invalid email or password.";
    }
}
?>

<div class="login-wrap">
  <div class="login-card" style="width:400px">
    <div style="text-align:center;margin-bottom:24px">
        <h2 style="font-size:24px">Public Login</h2>
        <p style="color:var(--muted)">Sign in to manage your appointments</p>
    </div>

    <?php if ($err): ?>
      <div class="alert danger"><?= e($err) ?></div>
      <div style="height:14px"></div>
    <?php endif; ?>
    


    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <label>Email Address</label>
      <input class="input" type="email" name="email" required placeholder="you@example.com">
      <div style="height:12px"></div>
      
      <label>Password</label>
      <input class="input" type="password" name="password" required placeholder="••••••••">
      <div style="height:20px"></div>
      
      <button class="btn primary" type="submit" style="width:100%;padding:12px;font-size:15px">Sign In</button>
    </form>

    <div style="text-align:center;margin:20px 0;position:relative">
         <span style="background:var(--panel);padding:0 10px;color:var(--muted);font-size:12px;position:relative;z-index:1">OR</span>
         <div style="position:absolute;top:50%;left:0;width:100%;height:1px;background:var(--line);z-index:0"></div>
    </div>

    <div style="display:flex;flex-direction:column;gap:10px">
        <a href="social_callback.php?provider=google" class="btn" style="width:100%;background:#fff;color:#333;border:none">
            <svg width="18" height="18" viewBox="0 0 24 24" style="margin-right:8px"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.26.81-.58z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
            Continue with Google
        </a>
        <a href="social_callback.php?provider=facebook" class="btn" style="width:100%;background:#1877F2;color:#fff;border:none">
             <svg width="18" height="18" viewBox="0 0 24 24" style="margin-right:8px"><path d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036c-2.048 0-2.606.492-2.606 1.691v2.28h3.907l-.397 3.667h-3.51v7.98h-5.208Z" fill="#fff"/></svg>
            Continue with Facebook
        </a>
         <a href="social_callback.php?provider=apple" class="btn" style="width:100%;background:#000;color:#fff;border:none">
             <svg width="18" height="18" viewBox="0 0 24 24" style="margin-right:8px"><path d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.127 3.688-.543 9.13 1.535 12.125 1.013 1.46 2.22 3.093 3.867 3.03 1.552-.06 2.156-1.006 4.022-1.006 1.95 0 2.51.996 4.068 0.975 1.688-.024 2.766-1.527 3.805-3.047 1.19-1.745 1.678-3.435 1.695-3.52-.034-.022-3.238-1.248-3.27-4.97-.03-3.09 2.525-4.57 2.64-4.63-1.455-2.125-3.708-2.355-4.516-2.39-2.054-.155-3.77 1.19-4.809 1.408zm3.208-3.64c.854-1.05 1.428-2.51 1.256-3.98-1.228.05-2.72.84-3.6 1.874-.78.914-1.467 2.37-1.28 3.864 1.37.106 2.768-.718 3.624-1.758z" fill="#fff"/></svg>
            Continue with Apple
        </a>
    </div>

    <div style="margin-top:20px;text-align:center;font-size:13px">
        Don't have an account? <a href="client_signup.php">Sign up</a>
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--line)">
            <a href="login.php" style="color:var(--muted);text-decoration:none">Staff Portal &rarr;</a>
        </div>
    </div>
  </div>
</div>

<?php 
// No footer needed for login page really, but helps consistency
?>
</body>
</html>
