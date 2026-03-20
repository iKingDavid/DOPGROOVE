<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
csrf_check();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
  flash_set('err', 'Invalid registration.');
  header('Location: marriages.php'); exit;
}

try {
    $res = queue_certificate_reminder_now($conn, $id);
    if (!$res['ok']) {
      flash_set('err', 'Could not queue reminder: ' . ($res['error'] ?? 'Unknown error'));
      header('Location: marriage_view.php?id=' . $id); exit;
    }

    $queued = (int)($res['queued'] ?? 0);
    flash_set('ok', "Reminder queued for WhatsApp Outbox. Messages created: {$queued}.");
} catch (Throwable $e) {
    if (function_exists('app_log')) app_log('REMINDER_ERROR', $e->getMessage());
    flash_set('err', 'System error while queuing reminder.');
}

header('Location: marriage_view.php?id=' . $id);
exit;
?>
