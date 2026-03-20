<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_super_admin();

$GLOBALS['page_title'] = 'Users';
$GLOBALS['page_subtitle'] = 'Create staff accounts (Admin/Clerk)';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
      $name = trim($_POST['name'] ?? '');
      $username = trim($_POST['username'] ?? '');
      $role = $_POST['role'] ?? 'CLERK';
      $password = $_POST['password'] ?? '';

      if ($name === '' || $username === '') throw new Exception("Name and username are required.");
      if (strlen($password) < 6) throw new Exception("Password must be at least 6 characters.");
      if (!in_array($role, ['ADMIN','CLERK','SUPER_ADMIN'], true)) $role='CLERK';

      $exists = db_scalar($conn, "SELECT COUNT(*) FROM users WHERE username=?", "s", [$username]);
      if ((int)$exists > 0) throw new Exception("Username already exists.");

      $hash = password_hash($password, PASSWORD_BCRYPT);
      db_prepare($conn, "INSERT INTO users (name, username, password_hash, role, created_at) VALUES (?,?,?,?,?)",
        "sssss", [$name, $username, $hash, $role, now()])->close();

      flash_set('ok', 'User created.');
      header("Location: users.php"); exit;
    }

    if ($action === 'reset') {
      $id = (int)($_POST['id'] ?? 0);
      $password = $_POST['password'] ?? '';
      if (strlen($password) < 6) throw new Exception("Password must be at least 6 characters.");
      $hash = password_hash($password, PASSWORD_BCRYPT);
      db_prepare($conn, "UPDATE users SET password_hash=? WHERE id=?", "si", [$hash, $id])->close();
      flash_set('ok', 'Password updated.');
      header("Location: users.php"); exit;
    }
  } catch (Throwable $e) {
    flash_set('danger', $e->getMessage());
    header("Location: users.php"); exit;
  }
}

$stmt = db_prepare($conn, "SELECT id, name, username, role, created_at FROM users ORDER BY id ASC");
$users = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-2">
  <div class="card">
    <h3>Create new user</h3>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <label>Full name</label>
      <input class="input" name="name" required>
      <div style="height:10px"></div>
      <div class="form-row">
        <div>
          <label>Username</label>
          <input class="input" name="username" required>
        </div>
        <div>
          <label>Role</label>
          <select class="input" name="role">
            <option value="CLERK">CLERK</option>
            <option value="ADMIN">ADMIN</option>
            <option value="SUPER_ADMIN">SUPER ADMIN</option>
          </select>
        </div>
      </div>
      <div style="height:10px"></div>
      <label>Temporary password</label>
      <input class="input" type="password" name="password" minlength="6" required>
      <div style="height:12px"></div>
      <button class="btn primary" type="submit">Create user</button>
    </form>
  </div>

  <div class="card">
    <h3>Security tips</h3>
    <div class="alert warn">
      • Change default admin password.<br>
      • Set a strong <code>SESSION_SECRET</code> if you add it later.<br>
      • Restrict LAN access via firewall rules.<br>
      • Back up the database regularly.
    </div>
  </div>
</div>

<div style="height:12px"></div>

<div class="card">
  <h3 style="margin:0">User list</h3>
  <div style="height:10px"></div>
  <table class="table">
    <thead>
      <tr>
        <th>Name</th>
        <th>Username</th>
        <th>Role</th>
        <th>Created</th>
        <th class="actions">Reset password</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($users as $u): ?>
        <tr>
          <td><?= e($u['name']) ?></td>
          <td><b><?= e($u['username']) ?></b></td>
          <td><span class="badge info"><?= e($u['role']) ?></span></td>
          <td><?= e(date('d/m/y', strtotime($u['created_at']))) ?></td>
          <td class="actions">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
              <a href="user_edit.php?id=<?= (int)$u['id'] ?>" class="btn small ghost">Edit</a>
              <form method="post" style="display:inline-flex;gap:8px;align-items:center">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="reset">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input class="input" style="width:140px;padding:6px;font-size:12px" type="password" name="password" minlength="6" placeholder="New password" required>
                <button class="btn small warn" type="submit" data-confirm="Reset password for <?= e($u['username']) ?>?">Reset</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
