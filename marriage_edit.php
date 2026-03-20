<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: marriages.php'); exit; }

$stmt = db_prepare($conn, "SELECT * FROM marriages WHERE id=? LIMIT 1", "i", [$id]);
$m = db_fetch_one($stmt);
$stmt->close();
if (!$m) { http_response_code(404); die("Registration not found"); }

$err = null;
$record_type = $m['record_type'] ?? 'SIGNING';

// Sticky defaults
$gcr_number = $m['gcr_number'] ?? '';
$notice_number = $m['notice_number'] ?? '';
$groom_name = $m['groom_name'] ?? '';
$groom_phone = $m['groom_phone'] ?? '';
$groom_dob = $m['groom_dob'] ?? '';
$bride_name = $m['bride_name'] ?? '';
$bride_phone = $m['bride_phone'] ?? '';
$bride_dob = $m['bride_dob'] ?? '';
$marriage_date = $m['marriage_date'] ?? '';
$venue = $m['venue'] ?? '';
$officiant = $m['officiant'] ?? '';
$notes = $m['notes'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();

  $gcr_number = trim($_POST['gcr_number'] ?? '');
  $notice_number = trim($_POST['notice_number'] ?? '');
  $groom_name = trim($_POST['groom_name'] ?? '');
  $groom_phone = trim($_POST['groom_phone'] ?? '');
    $groom_dob = trim($_POST['groom_dob'] ?? '');
  $bride_name = trim($_POST['bride_name'] ?? '');
  $bride_phone = trim($_POST['bride_phone'] ?? '');
    $bride_dob = trim($_POST['bride_dob'] ?? '');

    // Age Validation
    $minAgeDate = new DateTime('-18 years');
    if ($groom_dob) {
        $gDate = new DateTime($groom_dob);
        if ($gDate > new DateTime('today')) $err = "Groom's Date of Birth cannot be in the future.";
        else if ($gDate > $minAgeDate) $err = "Groom must be at least 18 years old.";
    }
    if (!$err && $bride_dob) {
        $bDate = new DateTime($bride_dob);
        if ($bDate > new DateTime('today')) $err = "Bride's Date of Birth cannot be in the future.";
        else if ($bDate > $minAgeDate) $err = "Bride must be at least 18 years old.";
    }
  $marriage_date = trim($_POST['marriage_date'] ?? ''); // YYYY-MM-DD
  $venue = trim($_POST['venue'] ?? '');
  $officiant = trim($_POST['officiant'] ?? '');
  $notes = trim($_POST['notes'] ?? '');

  if ($groom_name === '' || $bride_name === '') {
    $err = "Groom and Bride names are required.";
  }

  if (!$err) {
    $marriage_date_db = ($marriage_date !== '') ? $marriage_date : null;

    // Recompute cert_ready_date if marriage_date changed (or if missing)
    $days = (defined('CERT_REMINDER_DAYS') ? (int)CERT_REMINDER_DAYS : 21);
    $base = $marriage_date_db ?: substr((string)$m['created_at'], 0, 10);
    $cert_ready_date = date('Y-m-d', strtotime($base . " +{$days} days"));

    // Prepare audit diff
    $changes = [];
    $map = [
      'gcr_number' => $gcr_number,
      'notice_number' => $notice_number,
      'groom_name' => $groom_name,
      'groom_phone' => $groom_phone,
      'bride_name' => $bride_name,
      'bride_phone' => $bride_phone,
      'marriage_date' => $marriage_date_db,
      'venue' => $venue,
      'officiant' => $officiant,
      'notes' => $notes,
      'cert_ready_date' => $cert_ready_date,
    ];
    foreach ($map as $k => $newVal) {
      $oldVal = $m[$k] ?? null;
      if ((string)$oldVal !== (string)$newVal) {
        $changes[] = $k . ": '" . (string)$oldVal . "' → '" . (string)$newVal . "'";
      }
    }

    // Update
    // Update
$setCertSql = '';
$certParams = [];
$certTypes = '';
if ($record_type === 'SIGNING') {
  $setCertSql = ", cert_ready_date=?, cert_reminder_sent_at=NULL";
  $certParams[] = $cert_ready_date;
  $certTypes .= "s";
}

$sql = "UPDATE marriages
  SET gcr_number=?, notice_number=?, groom_name=?, groom_phone=?, groom_dob=?, bride_name=?, bride_phone=?, bride_dob=?,
      marriage_date=?, venue=?, officiant=?, notes=?{$setCertSql}
  WHERE id=?";

$types = "ssssssssssss" . $certTypes . "i";
$params = [
  $gcr_number,
  ($notice_number !== '' ? $notice_number : null),
  $groom_name,
  ($groom_phone !== '' ? $groom_phone : null),
  ($groom_dob !== '' ? $groom_dob : null),
  $bride_name,
  ($bride_phone !== '' ? $bride_phone : null),
  ($bride_dob !== '' ? $bride_dob : null),
  $marriage_date_db,
  ($venue !== '' ? $venue : null),
  ($officiant !== '' ? $officiant : null),
  ($notes !== '' ? $notes : null),
];
foreach($certParams as $cp) $params[] = $cp;
$params[] = $id;

$up = db_prepare($conn, $sql, $types, $params);
$up->close();


    $uname = (string)(current_user()['username'] ?? '');
    $detail = "Edited " . ($m['reg_no'] ?? '') . " by " . $uname;
    if ($changes) $detail .= " | " . implode("; ", $changes);
    audit_log($conn, 'REGISTRATION_EDITED', 'marriages', $id, $detail);

    flash_set('ok', 'Registration updated.');
    header("Location: marriage_view.php?id=" . $id);
    exit;
  }
}

$GLOBALS['page_title'] = 'Edit Registration';
$GLOBALS['page_subtitle'] = 'Correct mistakes (names, phone, dates, venue, officiant, notes)';

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <?php if ($err): ?>
    <div class="alert danger"><?= e($err) ?></div>
  <?php endif; ?>

  <form method="post">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

    <div class="grid2">
      <div>
        <label class="label">GCR Number</label>
        <input class="input" name="gcr_number" value="<?= e($gcr_number) ?>" placeholder="e.g. GCR/2026/001">
      </div>
      <div>
        <label class="label">Record type</label>
        <input class="input" value="<?= e($record_type) ?>" disabled>
      </div>
      <div>
        <label class="label">Notice Number</label>
        <input class="input" name="notice_number" value="<?= e($notice_number) ?>" placeholder="e.g. NOTICE/2026/001">
      </div>
      <div>
        <label class="label">Groom name *</label>
        <input class="input" name="groom_name" value="<?= e($groom_name) ?>" required>
      </div>
      <div>
        <label class="label">Groom phone</label>
        <input class="input" name="groom_phone" value="<?= e($groom_phone) ?>" placeholder="024XXXXXXX">
      </div>
      <div>
        <label class="label">Groom date of birth (18+)</label>
        <input class="input" type="date" name="groom_dob" value="<?= e($groom_dob) ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>">
      </div>
      <div>
        <label class="label">Bride name *</label>
        <input class="input" name="bride_name" value="<?= e($bride_name) ?>" required>
      </div>
      <div>
        <label class="label">Bride phone</label>
        <input class="input" name="bride_phone" value="<?= e($bride_phone) ?>" placeholder="024XXXXXXX">
      </div>
      <div>
        <label class="label">Bride date of birth (18+)</label>
        <input class="input" type="date" name="bride_dob" value="<?= e($bride_dob) ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>">
      </div>
      <div>
        <label class="label">Marriage date</label>
        <input class="input" type="date" name="marriage_date" value="<?= e($marriage_date) ?>">
      </div>
      <div>
        <label class="label">Venue</label>
        <input class="input" name="venue" value="<?= e($venue) ?>">
      </div>
      <div>
        <label class="label">Officiant</label>
        <input class="input" name="officiant" value="<?= e($officiant) ?>">
      </div>
      <div>
        <label class="label">Notes</label>
        <input class="input" name="notes" value="<?= e($notes) ?>">
      </div>
    </div>

    <div style="display:flex;gap:10px;margin-top:14px">
      <button class="btn" type="submit">Save changes</button>
      <a class="btn ghost" href="marriage_view.php?id=<?= (int)$id ?>">Cancel</a>
    </div>
  </form>

  <div class="hr"></div>
  <div style="color:var(--muted);font-size:13px">
    <b>Note:</b> If you change the marriage date, the system recalculates the certificate ready date and clears the previous reminder status, so a new reminder can be sent.
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
