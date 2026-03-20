<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$user = current_user();
$isAdmin = (($user['role'] ?? '') === 'ADMIN');

// Filters
$q = trim($_GET['q'] ?? '');
$st = $_GET['status'] ?? 'ALL';
$stage = $_GET['stage'] ?? '';
$type = $_GET['type'] ?? '';

$GLOBALS['page_title'] = 'Registrations';
if ($type === '' && $stage === 'notice') $type = 'NOTICE';
if ($type === '' && $stage === 'signing') $type = 'SIGNING';

if ($stage === 'notice') {
  $GLOBALS['page_title'] = 'Notice';
  $GLOBALS['page_subtitle'] = 'Records with Notice Number';
} elseif ($stage === 'signing') {
  $GLOBALS['page_title'] = 'Signing';
  $GLOBALS['page_subtitle'] = 'Approved records ready for signing/certificate process';
}

if (empty($GLOBALS['page_subtitle'])) $GLOBALS['page_subtitle'] = 'Search & manage marriage records';



$where = "1=1";
$params = [];
$types = "";

if ($q !== "") {
  $where .= " AND (reg_no LIKE ? OR groom_name LIKE ? OR bride_name LIKE ? OR groom_phone LIKE ? OR bride_phone LIKE ?)";
  $like = "%$q%";
  $params = array_merge($params, [$like,$like,$like,$like,$like]);
  $types .= "sssss";
}
if ($stage === 'notice') {
  $where .= " AND notice_number IS NOT NULL AND notice_number <> ''";
} elseif ($stage === 'signing') {
  $where .= " AND status='APPROVED'";
}

if ($type !== '' && in_array($type, ['SIGNING','NOTICE','COUNSELLING','CUSTOMARY'], true)) {
  $where .= " AND record_type = ?";
  $params[] = $type;
  $types .= "s";
}

if (in_array($st, ['PENDING','APPROVED','ISSUED'], true)) {
  $where .= " AND status = ?";
  $params[] = $st;
  $types .= "s";
}

$sql = "SELECT id, reg_no, record_type, gcr_number, notice_number, groom_name, bride_name, marriage_date, venue, status, cert_ready_date, cert_reminder_sent_at, created_at FROM marriages WHERE $where ORDER BY id DESC LIMIT 200";
$stmt = db_prepare($conn, $sql, $types, $params);
$rows = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:1;min-width:240px">
      <label>Search</label>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Reg no, names, phone...">
    </div>
    <div style="width:220px">
      <label>Type</label>
      <select name="type" class="input">
        <option value="">ALL</option>
        <?php foreach(['SIGNING','NOTICE','COUNSELLING','CUSTOMARY'] as $opt): ?>
          <option value="<?= e($opt) ?>" <?= ($type===$opt)?'selected':'' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="width:220px">
      <label>Status</label>
      <select name="status" class="input">
        <?php foreach(['ALL','PENDING','APPROVED','ISSUED'] as $opt): ?>
          <option value="<?= e($opt) ?>" <?= ($st===$opt)?'selected':'' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button class="btn primary" type="submit">Search</button>
      <a class="btn" href="marriage_new.php">+ Signing</a>
       <a class="btn" href="notice_new.php">+ Notice</a>
       <a class="btn" href="counselling_new.php">+ Counselling</a>
       <a class="btn" href="customary_new.php">+ Customary</a>
    </div>
  </form>
</div>

<div style="height:12px"></div>

<div class="card">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
    <h3 style="margin:0">Results (<?= e(count($rows)) ?>)</h3>
    <a class="btn small" href="export.php?type=marriages.csv">Export CSV</a>
  </div>
  <div style="height:10px"></div>

  <div class="table-responsive">
  <table class="table">
    <thead>
      <tr>
        <th>Reg No</th>
          <th>Type</th>
          <th>GCR</th>
          <th>Notice</th>
        <th>Couple</th>
        <th>Marriage Date</th>
        <th>Venue</th>
        <th>Cert Ready</th>
        <th>Reminder</th>
        <th>Status</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="11" style="color:var(--muted)">No matching records.</td></tr>
      <?php else: ?>
      <?php foreach($rows as $r): ?>
	    <?php $rowType = $r['record_type'] ?? 'SIGNING'; $isSigningRow = ($rowType === 'SIGNING'); ?>
        <tr>
          <td><b><?= e($r['reg_no']) ?></b><div style="color:var(--muted);font-size:12px;margin-top:2px"><?= e(date('d/m/y', strtotime($r['created_at']))) ?></div></td>
          <td><?= e($r['record_type'] ?? '') ?></td>
          <td><?= e($r['gcr_number'] ?: '-') ?></td>
          <td><?= e($r['notice_number'] ?: '-') ?></td>
          <td><?= e($r['groom_name']) ?> <span style="color:var(--muted)">&amp;</span> <?= e($r['bride_name']) ?></td>
          <td><?= e($r['marriage_date'] ? date('d/m/y', strtotime($r['marriage_date'])) : '-') ?></td>
          <td><?= e($r['venue'] ?: '-') ?></td>
	      <td><?= $isSigningRow ? e(($r['cert_ready_date'] ?? '') ? date('d/m/y', strtotime($r['cert_ready_date'])) : '-') : '-' ?></td>
<td>
	  <?php
	    if (!$isSigningRow) {
	      echo '<span class="badge info">N/A</span>';
	    } else {
	      $due = (!empty(($r['cert_ready_date'] ?? '') ?? null) && (($r['cert_ready_date'] ?? '') ?? '9999-12-31') <= date('Y-m-d'));
	      if (!empty($r['cert_reminder_sent_at'] ?? null)) {
	        echo '<span class="badge ok">Queued</span>';
	      } else if ($due) {
	        echo '<span class="badge warn">Due</span>';
	        if ($isAdmin) {
	          echo '<div style="margin-top:6px">';
	          echo '<form method="post" action="reminder_queue.php" style="display:inline">';
	          echo '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
	          echo '<input type="hidden" name="id" value="' . (int)$r['id'] . '">';
	          echo '<button class="btn small" type="submit">Queue</button>';
	          echo '</form>';
	          echo '</div>';
	        }
	      } else {
	        echo '<span class="badge info">Pending</span>';
	      }
	    }
	  ?>
</td>
          <td>
            <?php $cls = ($r['status']==='PENDING')?'warn':(($r['status']==='ISSUED')?'ok':'info'); ?>
            <span class="badge <?= e($cls) ?>"><?= e($r['status']) ?></span>
          </td>
	      <td class="actions">
	        <a class="btn small" href="marriage_view.php?id=<?= (int)$r['id'] ?>">Open</a>
	        <a class="btn small" href="marriage_edit.php?id=<?= (int)$r['id'] ?>">Edit</a>

	        <?php if ($isSigningRow): ?>
	          <form method="post" action="marriage_reminder_now.php" style="display:inline">
	            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
	            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
	            <button class="btn small warn" type="submit" data-confirm="Queue WhatsApp reminder to Outbox now?">Send reminder</button>
	          </form>

	          <a class="btn small" href="certificate.php?id=<?= (int)$r['id'] ?>">Certificate</a>
	        <?php endif; ?>

            <?php if ($isAdmin): ?>
              <form method="post" action="marriage_delete.php" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn small danger" type="submit" data-confirm="Delete this registration (and all its invoices/receipts)? This cannot be undone.">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
