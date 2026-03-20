<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$GLOBALS['page_title'] = 'Audit Logs';
$GLOBALS['page_subtitle'] = 'Track key actions (reminders, deletes, edits)';

$q = trim($_GET['q'] ?? '');
$sql = "SELECT a.*, u.username, u.name
        FROM audit_logs a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE 1=1";
$params = [];
$types = "";
if ($q !== '') {
  $sql .= " AND (a.action LIKE ? OR a.entity LIKE ? OR a.details LIKE ? OR u.username LIKE ?)";
  $like = "%" . $q . "%";
  $params = [$like, $like, $like, $like];
  $types = "ssss";
}
$sql .= " ORDER BY a.id DESC LIMIT 500";

$stmt = $types ? db_prepare($conn, $sql, $types, $params) : db_prepare($conn, $sql);
$rows = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <form class="no-print" method="get" style="display:flex;gap:10px;align-items:center">
    <input class="input" name="q" value="<?= e($q) ?>" placeholder="Search action, details, user...">
    <button class="btn" type="submit">Search</button>
  </form>
  <div class="hr"></div>

  <div style="overflow:auto">
    <table class="table">
      <thead>
        <tr>
          <th>#</th>
          <th>Time</th>
          <th>User</th>
          <th>Action</th>
          <th>Entity</th>
          <th>Entity ID</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($rows as $r): ?>
          <tr>
            <td><?= (int)$r['id'] ?></td>
            <td><?= e($r['created_at']) ?></td>
            <td><?= e(($r['username'] ?? '') ?: '-') ?></td>
            <td><span class="badge info"><?= e($r['action']) ?></span></td>
            <td><?= e($r['entity']) ?></td>
            <td><?= e((string)($r['entity_id'] ?? '')) ?></td>
            <td><?= e($r['details'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="7" style="color:var(--muted)">No logs found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
