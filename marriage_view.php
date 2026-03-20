<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = db_prepare($conn, "SELECT * FROM marriages WHERE id=?", "i", [$id]);
$m = db_fetch_one($stmt);
$stmt->close();
if (!$m) { http_response_code(404); die("Record not found"); }

$recType = $m['record_type'] ?? 'SIGNING';
$isSigning = ($recType === 'SIGNING');

$invStmt = db_prepare($conn, "SELECT * FROM invoices WHERE marriage_id=? ORDER BY id DESC LIMIT 1", "i", [$id]);
$inv = db_fetch_one($invStmt);
$invStmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'approve') {
    if (!$isSigning) { flash_set('err','Approve is only for Signing records.'); header("Location: marriage_view.php?id=$id"); exit; }
    db_prepare($conn, "UPDATE marriages SET status='APPROVED' WHERE id=?", "i", [$id])->close();
    $uname = (string)(current_user()['username'] ?? '');
    audit_log($conn, 'REGISTRATION_STATUS_APPROVED', 'marriages', $id, 'Approved by ' . $uname);
    flash_set('ok', 'Record approved.');
    header("Location: marriage_view.php?id=$id"); exit;
  }
  if ($action === 'issue') {
    if (!$isSigning) { flash_set('err','Issue is only for Signing records.'); header("Location: marriage_view.php?id=$id"); exit; }
    db_prepare($conn, "UPDATE marriages SET status='ISSUED' WHERE id=?", "i", [$id])->close();
    $uname = (string)(current_user()['username'] ?? '');
    audit_log($conn, 'REGISTRATION_STATUS_ISSUED', 'marriages', $id, 'Marked ISSUED by ' . $uname);
    flash_set('ok', 'Certificate marked as ISSUED.');
    header("Location: marriage_view.php?id=$id"); exit;
  }
}

$GLOBALS['page_title'] = 'Registration';
$GLOBALS['page_subtitle'] = $m['reg_no'] . ' • ' . $m['status'];

$certDays = (int)CERT_REMINDER_DAYS;
$leadDays = (defined('CERT_REMINDER_LEAD_DAYS') ? (int)CERT_REMINDER_LEAD_DAYS : 3);

if ($isSigning) {
$certDueDateRaw = $m['cert_ready_date'] ?? null;
if (!$certDueDateRaw) {
  $certBase = $m['marriage_date'] ?: substr((string)$m['created_at'], 0, 10);
  $certDueDateRaw = date('Y-m-d', strtotime($certBase . " +{$certDays} days"));
}
$certIsDue = (strtotime($certDueDateRaw) <= time());
$notifyOnRaw = date('Y-m-d', strtotime($certDueDateRaw . " -{$leadDays} days"));

$certNotifiedAt = $m['cert_reminder_sent_at'] ?? null;



}

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($isSigning): ?>
<div class="alert <?= $certNotifiedAt ? 'ok' : ($certIsDue ? 'warn' : 'info') ?>" style="margin-bottom:14px">
  <b>Certificate reminder</b> — Ready on <b><?= e(date('d/m/y', strtotime($certDueDateRaw))) ?></b>. Reminder will be sent on/after <b><?= e(date('d/m/y', strtotime($notifyOnRaw))) ?></b> (<?= e($leadDays) ?> days before).
  <?php if ($certNotifiedAt): ?>
    <span style="margin-left:6px">✅ Notified: <?= e(date('d/m/y, H:i', strtotime($certNotifiedAt))) ?></span>
  <?php else: ?>
    <span style="margin-left:6px">ℹ️ Not notified yet</span>
<span style="margin-left:10px"><a class="btn small" href="notifications.php">Open Outbox</a></span>
<form method="post" action="marriage_reminder_now.php" style="display:inline-block;margin-left:6px">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
      <button class="btn small warn" type="submit" data-confirm="Queue reminder to WhatsApp Outbox now?">Send reminder now</button>
	</form>
	<?php endif; ?>
</div>
<?php else: ?>
<div class="alert info" style="margin-bottom:14px">
  <b>Record type:</b> <?= e($recType) ?>
</div>
<?php endif; ?>

<div class="grid grid-2">
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
      <div>
        <h3 style="margin:0"><?= e($m['reg_no']) ?></h3>
        <div style="color:var(--muted);font-size:12px">Created <?= e(date('d/m/y, H:i', strtotime($m['created_at']))) ?>
<form method="post" action="marriage_delete.php" style="display:inline">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
    <button class="btn danger" type="submit" data-confirm="Delete this registration (and its invoices/receipts)? This cannot be undone.">Delete Registration</button>
  </form>
</div>
      </div>
      <?php $cls = ($m['status']==='PENDING')?'warn':(($m['status']==='ISSUED')?'ok':'info'); ?>
      <span class="badge <?= e($cls) ?>"><?= e($m['status']) ?></span>
    </div>

    <div class="hr"></div>

    <div class="grid" style="gap:10px">
      <div>
        <div style="color:var(--muted);font-size:12px">Couple</div>
        <div style="font-weight:700"><?= e($m['groom_name']) ?> &amp; <?= e($m['bride_name']) ?></div>
        <div style="color:var(--muted);font-size:12px">
          Groom: <?= e($m['groom_phone'] ?: '-') ?> • Bride: <?= e($m['bride_phone'] ?: '-') ?>
        </div>
      </div>

      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Type</div>
          <div><?= e($recType) ?></div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">GCR / Notice</div>
          <div><?= e(($m['gcr_number'] ?: '-') . ' / ' . ($m['notice_number'] ?: '-')) ?></div>
        </div>
      </div>
      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Groom DOB</div>
          <div><?= e($m['groom_dob'] ? date('d/m/y', strtotime($m['groom_dob'])) : '-') ?></div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">Bride DOB</div>
          <div><?= e($m['bride_dob'] ? date('d/m/y', strtotime($m['bride_dob'])) : '-') ?></div>
        </div>
      </div>

      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Marriage date</div>
          <div><?= e($m['marriage_date'] ? date('d/m/y', strtotime($m['marriage_date'])) : '-') ?></div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">Venue</div>
          <div><?= e($m['venue'] ?: '-') ?></div>
        </div>
      </div>
      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Officiant</div>
          <div><?= e($m['officiant'] ?: '-') ?></div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">Notes</div>
          <div><?= e($m['notes'] ?: '-') ?></div>
        </div>
      </div>
    </div>

    <div class="hr"></div>

	<div style="display:flex;gap:10px;flex-wrap:wrap">
	  <?php if ($isSigning): ?>
	    <a class="btn" href="certificate.php?id=<?= (int)$m['id'] ?>">Print Certificate</a>
	  <?php endif; ?>

	  <?php if ($inv): ?>
	    <a class="btn primary" href="invoice_view.php?no=<?= e($inv['invoice_no']) ?>">Open Invoice</a>
	  <?php endif; ?>

	  <?php if ($isSigning): ?>
	    <form method="post" style="display:inline-flex;gap:10px;flex-wrap:wrap">
	      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
	      <?php if ($m['status'] === 'PENDING'): ?>
	        <button class="btn" name="action" value="approve" type="submit">Approve</button>
	      <?php endif; ?>
	      <?php if ($m['status'] !== 'ISSUED'): ?>
	        <button class="btn" name="action" value="issue" type="submit">Mark Issued</button>
	      <?php endif; ?>
	    </form>
	  <?php endif; ?>
	</div>
    </div>
  </div>

  <div class="card">
    <h3>Documents</h3>
    <div class="grid" style="gap:10px">
      <div class="alert info">
        Files are stored locally in <code>uploads/</code>. If you need privacy, restrict LAN access with firewall rules.
      </div>

	      <div class="grid grid-2">
	        <div>
	          <div style="color:var(--muted);font-size:12px">Groom ID</div>
	          <?php if (!empty($m['groom_id_path'])): ?>
	            <a class="btn small" href="<?= e($m['groom_id_path']) ?>" target="_blank" rel="noopener">Open</a>
	          <?php else: ?>
	            <div style="color:var(--muted)">-</div>
	          <?php endif; ?>
	        </div>
	        <div>
	          <div style="color:var(--muted);font-size:12px">Bride ID</div>
	          <?php if (!empty($m['bride_id_path'])): ?>
	            <a class="btn small" href="<?= e($m['bride_id_path']) ?>" target="_blank" rel="noopener">Open</a>
	          <?php else: ?>
	            <div style="color:var(--muted)">-</div>
	          <?php endif; ?>
	        </div>
	      </div>

      <div class="hr"></div>

	      <?php if ($isSigning): ?>
	      <div class="hr"></div>
	      <h3>Witnesses</h3>
	      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Witness 1</div>
          <div><?= e($m['witness1_name'] ?: '-') ?></div>
          <div style="color:var(--muted);font-size:12px"><?= e($m['witness1_phone'] ?: '-') ?></div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">Witness 2</div>
          <div><?= e($m['witness2_name'] ?: '-') ?></div>
          <div style="color:var(--muted);font-size:12px"><?= e($m['witness2_phone'] ?: '-') ?></div>
        </div>
	      </div>
	      <?php endif; ?>

	      <div class="hr"></div>

      <h3>Profiles</h3>
      <div class="grid grid-2">
        <div>
          <div style="color:var(--muted);font-size:12px">Groom</div>
          <div style="font-size:13px">
            Address: <?= e($m['groom_address'] ?: '-') ?><br>
            Status: <?= e($m['groom_status'] ?: '-') ?><br>
            Profession: <?= e($m['groom_profession'] ?: '-') ?><br>
            Father: <?= e($m['groom_father'] ?: '-') ?> (<?= e($m['groom_father_occupation'] ?: '-') ?>)
          </div>
        </div>
        <div>
          <div style="color:var(--muted);font-size:12px">Bride</div>
          <div style="font-size:13px">
            Address: <?= e($m['bride_address'] ?: '-') ?><br>
            Status: <?= e($m['bride_status'] ?: '-') ?><br>
            Profession: <?= e($m['bride_profession'] ?: '-') ?><br>
            Father: <?= e($m['bride_father'] ?: '-') ?> (<?= e($m['bride_father_occupation'] ?: '-') ?>)
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
