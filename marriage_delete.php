<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: marriages.php');
  exit;
}

csrf_check();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
  flash_set('error', 'Invalid record.');
  header('Location: marriages.php');
  exit;
}

try {
// Fetch record to remove uploaded files (IDs)
$stmt = db_prepare($conn, "SELECT reg_no, groom_id_path, bride_id_path FROM marriages WHERE id=?", "i", [$id]);
$m = db_fetch_one($stmt);
$stmt->close();

if (!$m) {
  flash_set('error', 'Record not found.');
  header('Location: marriages.php');
  exit;
}

// Delete uploaded files if they exist
$paths = [];
if (!empty($m['groom_id_path'])) $paths[] = $m['groom_id_path'];
if (!empty($m['bride_id_path'])) $paths[] = $m['bride_id_path'];

foreach ($paths as $p) {
  $p = (string)$p;
  // Only allow deletes inside uploads/
  if (strpos($p, 'uploads/') === 0) {
    $full = __DIR__ . '/' . $p;
    if (is_file($full)) { @unlink($full); }
  }
}

// Audit
$uname = (string)(current_user()['username'] ?? '');
audit_log($conn, 'REGISTRATION_DELETED', 'marriages', $id, 'Deleted ' . ($m['reg_no'] ?? '') . ' by ' . $uname);

// Delete marriage (cascades invoices, payments, receipts, items)
$del = db_prepare($conn, "DELETE FROM marriages WHERE id=?", "i", [$id]);
$del->execute();
$del->close();

flash_set('success', 'Deleted registration ' . $m['reg_no'] . ' (and related invoices/receipts).');
} catch (Throwable $e) {
    if (function_exists('app_log')) app_log('DELETE_ERROR', $e->getMessage());
    flash_set('error', 'Failed to delete record: ' . $e->getMessage());
}

header('Location: marriages.php');
exit;
