<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

// Only admin should see full list eventually, but allow clerks for now?
// require_role('ADMIN'); 

$GLOBALS['page_title'] = 'Online Users';
$GLOBALS['page_subtitle'] = 'Manage public client accounts';

// Handle Actions (Reset Password, Delete?)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['client_id'] ?? 0);
        
        if ($id > 0) {
            if ($action === 'reset_password') {
                $new_pass = $_POST['new_password'] ?? '';
                if(strlen($new_pass) < 6) throw new Exception("Password too short");
                
                $hash = password_hash($new_pass, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE clients SET password_hash = ? WHERE id = ?");
                $stmt->bind_param("si", $hash, $id);
                $stmt->execute();
                
                flash_set('ok', "Password reset successfully for user #$id");
            }
            
            if ($action === 'delete_user') {
                $stmt = $conn->prepare("DELETE FROM clients WHERE id = ?");
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    flash_set('ok', "User #$id deleted successfully.");
                } else {
                    throw new Exception("Failed to delete user: " . $conn->error);
                }
            }
        }
        
    } catch (Exception $e) {
        flash_set('danger', $e->getMessage());
    }
    header("Location: online_users.php");
    exit;
}

require_once __DIR__ . '/includes/header.php';

// Fetch users with pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

$search = trim($_GET['q'] ?? '');
$where = "WHERE 1=1";
$params = [];
$types = "";

if ($search) {
    $where .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $like = "%$search%";
    $params = [$like, $like, $like];
    $types = "sss";
}

// Count total
$count_sql = "SELECT COUNT(*) FROM clients $where";
$stmt = $conn->prepare($count_sql);
if(!empty($params)) $stmt->bind_param($types, ...$params);
$stmt->execute();
$total_rows = $stmt->get_result()->fetch_row()[0];
$total_pages = ceil($total_rows / $limit);

// Fetch data
$sql = "SELECT * FROM clients $where ORDER BY created_at DESC LIMIT ?, ?";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $types .= "ii";
    $params[] = $offset;
    $params[] = $limit;
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param("ii", $offset, $limit);
}
$stmt->execute();
$clients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
        <form style="display:flex;gap:10px;width:100%;max-width:400px">
            <input class="input" nam="q" value="<?= e($search) ?>" placeholder="Search name, email, phone...">
            <button class="btn">Search</button>
        </form>
    </div>

    <table class="table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Contact</th>
                <th>Provider</th>
                <th>Joined</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($clients)): ?>
                <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--muted)">No users found</td></tr>
            <?php else: ?>
                <?php foreach($clients as $c): ?>
                <tr>
                    <td>#<?= e($c['id']) ?></td>
                    <td>
                        <div style="font-weight:600"><?= e($c['name']) ?></div>
                    </td>
                    <td>
                        <div style="font-size:13px"><?= e($c['email']) ?></div>
                        <div style="font-size:11px;color:var(--muted)"><?= e($c['phone']) ?></div>
                    </td>
                    <td><span class="badge"><?= e($c['auth_provider']) ?></span></td>
                    <td><?= date('d M Y H:i', strtotime($c['created_at'])) ?></td>
                    <td>
                        <button class="btn small ghost" onclick="openResetModal(<?= $c['id'] ?>, '<?= e($c['name']) ?>')">Reset Password</button>
<button class="btn small danger" onclick="openDeleteModal(<?= $c['id'] ?>, '<?= e($c['name']) ?>')">Delete</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div style="margin-top:20px;display:flex;gap:5px;justify-content:center">
        <?php for($i=1; $i<=$total_pages; $i++): ?>
            <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>" class="btn small <?= ($i==$page)?'primary':'ghost' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Reset Password Modal -->
<div class="modal-overlay" id="resetModal">
    <div class="modal-card">
        <h3>Reset Password</h3>
        <p>Set a new password for <b id="resetUserName">User</b></p>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="client_id" id="resetUserId">
            
            <label>New Password</label>
            <input class="input" type="password" name="new_password" required minlength="6" placeholder="Minimum 6 chars">
            <div style="height:15px"></div>
            
            <div style="display:flex;justify-content:flex-end;gap:10px">
                <button type="button" class="btn" onclick="document.getElementById('resetModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn primary">Update Password</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal-card">
        <h3 style="color:var(--danger)">Delete User Account</h3>
        <p>Are you sure you want to delete <b id="deleteUserName">User</b>? <br>This action cannot be undone.</p>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_user">
            <input type="hidden" name="client_id" id="deleteUserId">
            
            <div style="height:15px"></div>
            
            <div style="display:flex;justify-content:flex-end;gap:10px">
                <button type="button" class="btn" onclick="document.getElementById('deleteModal').classList.remove('open')">Cancel</button>
                <button type="submit" class="btn danger">Delete User</button>
            </div>
        </form>
    </div>
</div>

<script>
function openResetModal(id, name) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetUserName').innerText = name;
    document.getElementById('resetModal').classList.add('open');
}

function openDeleteModal(id, name) {
    document.getElementById('deleteUserId').value = id;
    document.getElementById('deleteUserName').innerText = name;
    document.getElementById('deleteModal').classList.add('open');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
