<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_super_admin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: users.php'); exit; }

$stmt = db_prepare($conn, "SELECT * FROM users WHERE id=?", "i", [$id]);
$u = db_fetch_one($stmt);
$stmt->close();
if (!$u) { die("User not found"); }

$GLOBALS['page_title'] = 'Edit User';
$GLOBALS['page_subtitle'] = $u['username'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
      // Check if this is just an upload to avoid clearing other fields if form submit is partial (though usually full submit)
      // We assume full form submit
      $name = trim($_POST['name'] ?? '');
      $role = $_POST['role'] ?? 'CLERK';
      $job_title = trim($_POST['job_title'] ?? '');
      $bio = trim($_POST['bio'] ?? '');
      $is_public = isset($_POST['is_public']) ? 1 : 0;
      $is_awarded = isset($_POST['is_awarded']) ? 1 : 0;

      if ($name === '') throw new Exception("Name is required.");

      // Handle Avatar Upload
      $avatar_path = $u['avatar_path'];
      if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
          $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
          if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) throw new Exception("Invalid image. Allowed: jpg, png, gif, webp");
          
          if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads');
          
          $newName = 'avatar_' . $id . '_' . time() . '.' . $ext;
          $dest = __DIR__ . '/uploads/' . $newName;
          
          if (move_uploaded_file($_FILES['avatar']['tmp_name'], $dest)) {
              $avatar_path = 'uploads/' . $newName;
          } else {
             throw new Exception("Failed to save uploaded file.");
          }
      }

      $sql = "UPDATE users SET name=?, role=?, job_title=?, bio=?, is_public_visible=?, is_awarded=?, avatar_path=? WHERE id=?";
      db_prepare($conn, $sql, "ssssiisi", [$name, $role, $job_title, $bio, $is_public, $is_awarded, $avatar_path, $id])->close();

      flash_set('ok', 'User updated successfully.');
      header("Location: user_edit.php?id=$id"); exit;
  } catch (Exception $e) {
      flash_set('danger', $e->getMessage());
  }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    
    <div style="display:flex;gap:30px;flex-wrap:wrap">
        <div style="text-align:center;min-width:200px">
             <?php $av = !empty($u['avatar_path']) ? $u['avatar_path'] : 'assets/avatar_default.png'; ?>
             <img src="<?= e($av) ?>" style="width:160px;height:160px;border-radius:50%;object-fit:cover;border:4px solid var(--panel);box-shadow:var(--shadow);margin-bottom:15px">
             <br>
             <div style="position:relative;overflow:hidden;display:inline-block">
                <button class="btn small" type="button">Change Photo</button>
                <input type="file" name="avatar" style="position:absolute;left:0;top:0;opacity:0;width:100%;height:100%;cursor:pointer">
             </div>
             <div style="font-size:11px;color:var(--muted);margin-top:5px">Click 'Save Changes' to apply</div>
        </div>
        
        <div style="flex:1;min-width:300px">
             <div class="grid grid-2">
                 <div>
                     <label class="label">Full Name</label>
                     <input class="input" name="name" value="<?= e($u['name']) ?>" required>
                 </div>
                 <div>
                     <label class="label">Username (Login)</label>
                     <input class="input" value="<?= e($u['username']) ?>" disabled style="opacity:0.7">
                 </div>
                 <div>
                     <label class="label">Job Title <span style="font-weight:400;color:var(--muted)">(Public)</span></label>
                     <input class="input" name="job_title" value="<?= e($u['job_title'] ?? '') ?>" placeholder="e.g. Senior Registrar">
                 </div>
                 <div>
                     <label class="label">System Role</label>
                     <select class="input" name="role">
                        <option value="CLERK" <?= $u['role']==='CLERK'?'selected':'' ?>>CLERK</option>
                        <option value="ADMIN" <?= $u['role']==='ADMIN'?'selected':'' ?>>ADMIN</option>
                        <option value="SUPER_ADMIN" <?= $u['role']==='SUPER_ADMIN'?'selected':'' ?>>SUPER ADMIN</option>
                     </select>
                 </div>
             </div>
             
             <div style="margin-top:15px">
                 <label class="label">Biography <span style="font-weight:400;color:var(--muted)">(Public)</span></label>
                 <textarea class="input" name="bio" rows="4" placeholder="Short bio for the About Us page..."><?= e($u['bio'] ?? '') ?></textarea>
             </div>
             
             <div style="margin-top:20px;display:flex;gap:25px;padding:15px;background:rgba(0,0,0,0.02);border-radius:10px;border:1px solid var(--line)">
                  <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
                     <input type="checkbox" name="is_public_visible" <?= ($u['is_public_visible'] ?? 0) ? 'checked' : '' ?> style="width:20px;height:20px">
                     <span>Show on "Our Team" page</span>
                  </label>
                  <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
                     <input type="checkbox" name="is_awarded" <?= ($u['is_awarded'] ?? 0) ? 'checked' : '' ?> style="width:20px;height:20px">
                     <span>Award "Best Staff" badge</span>
                  </label>
             </div>
             
             <div class="hr"></div>
             
             <div style="display:flex;gap:10px;align-items:center">
                 <button type="submit" class="btn primary">Save Changes</button>
                 <a href="users.php" class="btn text">Back to Users</a>
             </div>
        </div>
    </div>
  </form>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
