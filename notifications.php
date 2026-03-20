<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Outbox';
$GLOBALS['page_subtitle'] = 'Queued WhatsApp messages (manual send or Twilio optional)';

$st = $_GET['status'] ?? 'QUEUED';
if (!in_array($st, ['QUEUED','SENT','FAILED','ALL'], true)) $st='QUEUED';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'mark_sent') {
      db_prepare($conn, "UPDATE notifications SET status='SENT', sent_at=? WHERE id=?", "si", [now(), $id])->close();
      flash_set('ok', 'Marked as SENT.');
    }

    if ($action === 'retry') {
      $row = db_fetch_one(db_prepare($conn, "SELECT * FROM notifications WHERE id=?", "i", [$id]));
      if (!$row) throw new Exception("Message not found.");
      
      $driver = defined('SMS_DRIVER') ? SMS_DRIVER : 'none';
      if ($driver === 'none') {
          // Fallback to legacy check
          if (defined('NOTIFY_PROVIDER') && NOTIFY_PROVIDER === 'twilio') $driver = 'twilio';
      }
      
      if ($driver === 'none') throw new Exception("No SMS Driver configured.");

      $to = $row['to_phone'];
      $channel = $row['channel'];
      $msg = $row['message'];
      
      // Use the uniform sender
      $res = send_sms_via_driver($to, $msg, $channel);
      
      if ($res['ok']) {
        db_prepare($conn, "UPDATE notifications SET status='SENT', provider=?, provider_response=?, sent_at=? WHERE id=?",
          "sssi", [$driver, $res['response'] ?? '', now(), $id])->close();
        flash_set('ok', "Sent via $driver.");
      } else {
        db_prepare($conn, "UPDATE notifications SET status='FAILED', provider=?, provider_response=? WHERE id=?",
          "sssi", [$driver, $res['error'] ?? '', $id])->close();
        flash_set('warn', "Retry failed. {$res['error']}");
      }
    }

    header("Location: notifications.php?status=" . urlencode($st));
    exit;
  } catch (Throwable $e) {
    flash_set('danger', $e->getMessage());
    header("Location: notifications.php?status=" . urlencode($st));
    exit;
  }
}

$where = "1=1";
$params = [];
$types = "";
if ($st !== 'ALL') {
  $where = "status=?";
  $params[] = $st;
  $types = "s";
}

$stmt = db_prepare($conn, "SELECT * FROM notifications WHERE $where ORDER BY id DESC LIMIT 400", $types, $params);
$rows = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:10px;flex-wrap:wrap">
    <form method="get" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
      <div style="width:220px">
        <label>Status</label>
        <select name="status" class="input" onchange="this.form.submit()">
          <?php foreach(['QUEUED','SENT','FAILED','ALL'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($st===$opt)?'selected':'' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button class="btn" type="submit">Apply</button></noscript>
    </form>

    <div style="color:var(--muted);font-size:12px">
      Provider: <b><?= e(defined('SMS_DRIVER') ? SMS_DRIVER : NOTIFY_PROVIDER) ?></b>
    </div>
  </div>
</div>

<div style="height:12px"></div>

<div class="card">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
    <h3 style="margin:0">Messages (<?= e(count($rows)) ?>)</h3>
    <div style="color:var(--muted);font-size:12px">Click “Copy” then paste into WhatsApp, or click “Open WhatsApp”.</div>
  </div>
  <div style="height:10px"></div>

  <table class="table">
    <thead>
      <tr>
        <th>To</th>
        <th>Channel</th>
        <th>Status</th>
        <th>Message</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="5" style="color:var(--muted)">No messages.</td></tr>
      <?php endif; ?>

      <?php foreach($rows as $n): ?>
        <tr>
          <td><b><?= e($n['to_phone']) ?></b><div style="color:var(--muted);font-size:12px"><?= e(date('d/m/y, H:i', strtotime($n['created_at']))) ?></div></td>
          <td><?= e($n['channel']) ?></td>
          <td>
            <?php
              $cls = ($n['status']==='SENT')?'ok':(($n['status']==='FAILED')?'danger':'warn');
            ?>
            <span class="badge <?= e($cls) ?>"><?= e($n['status']) ?></span>
          </td>
          <td style="max-width:520px">
            <div style="white-space:pre-wrap;line-height:1.3"><?= e($n['message']) ?></div>
          </td>
          <td class="actions">
            <button class="btn small" type="button" data-copy="<?= e($n['message']) ?>">Copy</button>

            <?php
              // WhatsApp Outbox helper (works without an API)
              $wa = whatsapp_url($n['to_phone'], $n['message']);
            ?>
            <a class="btn small" target="_blank" rel="noopener" href="<?= e($wa) ?>">Open WhatsApp</a>

            <form method="post" style="display:inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button class="btn small" name="action" value="mark_sent" type="submit">Mark sent</button>
            </form>

            <?php if ((defined('SMS_DRIVER') && SMS_DRIVER !== 'none') || (defined('NOTIFY_PROVIDER') && NOTIFY_PROVIDER === 'twilio')): ?>
              <?php if ($n['status'] !== 'SENT'): ?>
              <form method="post" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <button class="btn small" name="action" value="retry" type="submit">Retry</button>
              </form>
              <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
