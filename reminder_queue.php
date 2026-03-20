<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
csrf_check();

$user = current_user();
$isAdmin = (($user['role'] ?? '') === 'ADMIN');
if (!$isAdmin) {
  http_response_code(403);
  die('Forbidden');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
  flash_set('error', 'Invalid registration.');
  header('Location: marriages.php');
  exit;
}

try {
// Fetch marriage
$stmt = db_prepare($conn, "SELECT * FROM marriages WHERE id=?", "i", [$id]);
$m = db_fetch_one($stmt);
$stmt->close();

if (!$m) {
  flash_set('error', 'Registration not found.');
  header('Location: marriages.php');
  exit;
}

// Reminders are only for Signing records
$recType = $m['record_type'] ?? 'SIGNING';
if ($recType !== 'SIGNING') {
  flash_set('error', 'Reminders can only be queued for Signing records.');
  header('Location: marriages.php');
  exit;
}

// Ensure cert_ready_date exists
if (empty($m['cert_ready_date'])) {
  $base = $m['marriage_date'] ?: substr((string)$m['created_at'], 0, 10);
  $days = (int)(defined('CERT_REMINDER_DAYS') ? CERT_REMINDER_DAYS : 21);
  $cert_ready_date = date('Y-m-d', strtotime($base . " +{$days} days"));
  $u = db_prepare($conn, "UPDATE marriages SET cert_ready_date=? WHERE id=?", "si", [$cert_ready_date, $id]);
  $u->close();
  $m['cert_ready_date'] = $cert_ready_date;
}

$msg = cert_ready_message($m);
$queued = 0;

if (!empty($m['groom_phone'])) {
  notif_queue($conn, $m['groom_phone'], CERT_REMINDER_CHANNEL, $msg, 'none', null, 'QUEUED');
  $queued++;
}
if (!empty($m['bride_phone']) && $m['bride_phone'] !== ($m['groom_phone'] ?? null)) {
  notif_queue($conn, $m['bride_phone'], CERT_REMINDER_CHANNEL, $msg, 'none', null, 'QUEUED');
  $queued++;
}

// Mark as queued
$u2 = db_prepare($conn, "UPDATE marriages SET cert_reminder_sent_at=? WHERE id=?", "si", [now(), $id]);
$u2->close();

flash_set('success', "Queued {$queued} WhatsApp reminder(s).");
} catch (Throwable $e) {
    if (function_exists('app_log')) app_log('QUEUE_ERROR', $e->getMessage());
    flash_set('error', 'System error: ' . $e->getMessage());
}
header('Location: marriages.php');
exit;
?>
