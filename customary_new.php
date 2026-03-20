<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Customary Registration';
$GLOBALS['page_subtitle'] = 'Record a customary registration.';

$err = '';
$ok = '';
$reg_no = next_code($conn, 'marriages', 'reg_no', 'CUS');
$record_type = 'CUSTOMARY';

// Sticky defaults
$gcr_number = '';
$notice_number = '';
$marriage_date = '';

$groom_name = $bride_name = $groom_phone = $bride_phone = '';
$groom_dob = $bride_dob = '';
$groom_status = $bride_status = '';
$groom_profession = $bride_profession = '';
$groom_address = $bride_address = '';
$groom_father = $bride_father = '';
$groom_father_occupation = $bride_father_occupation = '';
$venue = $officiant = '';
$notes = '';

$groom_id_path = $bride_id_path = null;

function upload_id_doc($file, $reg_no, $role) {
  if (!$file || !isset($file['tmp_name']) || $file['tmp_name'] === '') return null;
  if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) return null;

  $allowed = ['jpg','jpeg','png','pdf'];
  $name = (string)($file['name'] ?? '');
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!in_array($ext, $allowed, true)) return null;

  $dir = __DIR__ . '/uploads';
  if (!is_dir($dir)) @mkdir($dir, 0777, true);

  $safe = preg_replace('/[^A-Za-z0-9\-_\.]/', '_', $reg_no);
  $fn = $safe . '_' . $role . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
  $dest = $dir . '/' . $fn;

  if (!@move_uploaded_file($file['tmp_name'], $dest)) return null;
  return 'uploads/' . $fn;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();

  $gcr_number = trim($_POST['gcr_number'] ?? '');
  $notice_number = trim($_POST['notice_number'] ?? '');
  $marriage_date = trim($_POST['marriage_date'] ?? '');

  $groom_name = trim($_POST['groom_name'] ?? '');
  $bride_name = trim($_POST['bride_name'] ?? '');
  $groom_phone = trim($_POST['groom_phone'] ?? '');
  $bride_phone = trim($_POST['bride_phone'] ?? '');
  $groom_dob = trim($_POST['groom_dob'] ?? '');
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

  $groom_status = trim($_POST['groom_status'] ?? '');
  $bride_status = trim($_POST['bride_status'] ?? '');
  $groom_profession = trim($_POST['groom_profession'] ?? '');
  $bride_profession = trim($_POST['bride_profession'] ?? '');

  $groom_address = trim($_POST['groom_address'] ?? '');
  $bride_address = trim($_POST['bride_address'] ?? '');
  $groom_father = trim($_POST['groom_father'] ?? '');
  $bride_father = trim($_POST['bride_father'] ?? '');
  $groom_father_occupation = trim($_POST['groom_father_occupation'] ?? '');
  $bride_father_occupation = trim($_POST['bride_father_occupation'] ?? '');

  $venue = trim($_POST['venue'] ?? '');
  $officiant = trim($_POST['officiant'] ?? '');
  $notes = trim($_POST['notes'] ?? '');

  if ($groom_name === '' || $bride_name === '') {
    $err = 'Please enter Groom and Bride full names.';
  }

  if (!$err) {
    $groom_id_path = upload_id_doc($_FILES['groom_id'] ?? null, $reg_no, 'groom');
    $bride_id_path = upload_id_doc($_FILES['bride_id'] ?? null, $reg_no, 'bride');

    $stmt = db_prepare($conn,
      "INSERT INTO marriages
      (reg_no, gcr_number, notice_number, status, record_type,
       groom_name, groom_phone, groom_dob, groom_status, groom_profession, groom_address, groom_father, groom_father_occupation, groom_id_path,
       bride_name, bride_phone, bride_dob, bride_status, bride_profession, bride_address, bride_father, bride_father_occupation, bride_id_path,
       marriage_date, venue, officiant, notes, created_by, created_at)
      VALUES (?, ?, ?, 'PENDING', ?,
       ?, ?, ?, ?, ?, ?, ?, ?, ?,
       ?, ?, ?, ?, ?, ?, ?, ?, ?,
       ?, ?, ?, ?, ?, NOW())",
      "ssssssssssssssssssssssssssi",
      [
        $reg_no,
        ($gcr_number !== '' ? $gcr_number : null),
        ($notice_number !== '' ? $notice_number : null),
        $record_type,

        $groom_name,
        ($groom_phone !== '' ? $groom_phone : null),
        ($groom_dob !== '' ? $groom_dob : null),
        ($groom_status !== '' ? $groom_status : null),
        ($groom_profession !== '' ? $groom_profession : null),
        ($groom_address !== '' ? $groom_address : null),
        ($groom_father !== '' ? $groom_father : null),
        ($groom_father_occupation !== '' ? $groom_father_occupation : null),
        $groom_id_path,

        $bride_name,
        ($bride_phone !== '' ? $bride_phone : null),
        ($bride_dob !== '' ? $bride_dob : null),
        ($bride_status !== '' ? $bride_status : null),
        ($bride_profession !== '' ? $bride_profession : null),
        ($bride_address !== '' ? $bride_address : null),
        ($bride_father !== '' ? $bride_father : null),
        ($bride_father_occupation !== '' ? $bride_father_occupation : null),
        $bride_id_path,

        ($marriage_date !== '' ? $marriage_date : null),
        ($venue !== '' ? $venue : null),
        ($officiant !== '' ? $officiant : null),
        ($notes !== '' ? $notes : null),
        (int)(current_user()['id'] ?? 0),
      ]
    );
    $id = $stmt ? $stmt->insert_id : 0;

    audit_log($conn, 'CUSTOMARY_CREATED', 'marriages', $id, "Customary Registration recorded: $reg_no");

    // Queue WhatsApp (optional)
    $msg = "Customary Registration recorded: $reg_no" .
      ($gcr_number ? " (GCR: $gcr_number)" : "") .
      ($notice_number ? " (Customary Registration: $notice_number)" : "") .
      ". Thank you. Please keep this reference for your records.";

    $gp = trim($groom_phone);
    $bp = trim($bride_phone);
    if ($gp) notif_queue($conn, $gp, 'WHATSAPP', $msg, 'none');
    if ($bp && $bp !== $gp) notif_queue($conn, $bp, 'WHATSAPP', $msg, 'none');

    header("Location: marriage_view.php?id=" . urlencode((string)$id));
    exit;
  }
}

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($err): ?>
  <div class="alert danger"><?= e($err) ?></div>
  <div style="height:10px"></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

  <div class="card">
    <h3>Customary Registration Details</h3>

    <div class="form-row">
      <div>
        <label>Customary Registration ref (auto)</label>
        <input class="input" value="<?= e($reg_no) ?>" disabled>
      </div>
      <div></div>
    </div>

    <div style="height:12px"></div>

    <div class="form-row-3">
      <div>
        <label>GCR Number</label>
        <input class="input" name="gcr_number" value="<?= e($gcr_number) ?>" placeholder="e.g. GCR/2026/001">
      </div>
      <div>
        <label>Customary Registration Number</label>
        <input class="input" name="notice_number" value="<?= e($notice_number) ?>" placeholder="e.g. NOTICE/2026/001">
      </div>
      <div>
        <label>Customary Registration date</label>
        <input class="input" type="date" name="marriage_date" value="<?= e($marriage_date) ?>">
      </div>
    </div>
  </div>

  <div style="height:12px"></div>

  <div class="card">
    <h3>Couple Details</h3>

    <div class="form-row-3">
      <div>
        <label>Groom full name *</label>
        <input class="input" name="groom_name" required value="<?= e($groom_name) ?>" placeholder="e.g. Kwame Mensah">
      </div>
      <div>
        <label>Groom phone</label>
        <input class="input" name="groom_phone" value="<?= e($groom_phone) ?>" placeholder="+233...">
      </div>
      <div>
        <label>Groom date of birth (18+)</label>
        <input class="input" type="date" name="groom_dob" value="<?= e($groom_dob) ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>">
      </div>
    </div>

    <div style="height:12px"></div>

    <div class="form-row-3">
      <div>
        <label>Bride full name *</label>
        <input class="input" name="bride_name" required value="<?= e($bride_name) ?>" placeholder="e.g. Akosua Asare">
      </div>
      <div>
        <label>Bride phone</label>
        <input class="input" name="bride_phone" value="<?= e($bride_phone) ?>" placeholder="+233...">
      </div>
      <div>
        <label>Bride date of birth (18+)</label>
        <input class="input" type="date" name="bride_dob" value="<?= e($bride_dob) ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>">
      </div>
    </div>
  </div>

  <div style="height:12px"></div>

  <div class="grid grid-2">
    <div class="card">
      <h3>Groom Profile (optional)</h3>
      <div class="form-row">
        <div>
          <label>Civil status</label>
          <select class="input" name="groom_status">
            <option value="">Select</option>
            <option <?= ($groom_status==='Bachelor'?'selected':'') ?>>Bachelor</option>
            <option <?= ($groom_status==='Divorced'?'selected':'') ?>>Divorced</option>
            <option <?= ($groom_status==='Widower'?'selected':'') ?>>Widower</option>
            <option <?= ($groom_status==='MUCL'?'selected':'') ?>>MUCL</option>
          </select>
        </div>
        <div>
          <label>Profession</label>
          <input class="input" name="groom_profession" value="<?= e($groom_profession) ?>">
        </div>
      </div>
      <div style="height:12px"></div>
      <div class="form-row">
        <div>
          <label>Father name</label>
          <input class="input" name="groom_father" value="<?= e($groom_father) ?>">
        </div>
        <div>
          <label>Father occupation</label>
          <input class="input" name="groom_father_occupation" value="<?= e($groom_father_occupation) ?>">
        </div>
      </div>
      <div style="height:12px"></div>
      <label>Address</label>
      <textarea class="input" name="groom_address"><?= e($groom_address) ?></textarea>
      <div style="height:12px"></div>
      <label>ID document (JPG/PNG/PDF)</label>
      <input class="input" type="file" name="groom_id" accept=".jpg,.jpeg,.png,.pdf">
      <div style="height:6px"></div>
      <div style="color:var(--muted);font-size:12px">Stored locally in <code>uploads/</code>.</div>
    </div>

    <div class="card">
      <h3>Bride Profile (optional)</h3>
      <div class="form-row">
        <div>
          <label>Civil status</label>
          <select class="input" name="bride_status">
            <option value="">Select</option>
            <option <?= ($bride_status==='Spinster'?'selected':'') ?>>Spinster</option>
            <option <?= ($bride_status==='Divorced'?'selected':'') ?>>Divorced</option>
            <option <?= ($bride_status==='Widow'?'selected':'') ?>>Widow</option>
            <option <?= ($bride_status==='MUCL'?'selected':'') ?>>MUCL</option>
          </select>
        </div>
        <div>
          <label>Profession</label>
          <input class="input" name="bride_profession" value="<?= e($bride_profession) ?>">
        </div>
      </div>
      <div style="height:12px"></div>
      <div class="form-row">
        <div>
          <label>Father name</label>
          <input class="input" name="bride_father" value="<?= e($bride_father) ?>">
        </div>
        <div>
          <label>Father occupation</label>
          <input class="input" name="bride_father_occupation" value="<?= e($bride_father_occupation) ?>">
        </div>
      </div>
      <div style="height:12px"></div>
      <label>Address</label>
      <textarea class="input" name="bride_address"><?= e($bride_address) ?></textarea>
      <div style="height:12px"></div>
      <label>ID document (JPG/PNG/PDF)</label>
      <input class="input" type="file" name="bride_id" accept=".jpg,.jpeg,.png,.pdf">
      <div style="height:6px"></div>
      <div style="color:var(--muted);font-size:12px">Stored locally in <code>uploads/</code>.</div>
    </div>
  </div>

  <div style="height:12px"></div>

  <div class="card">
    <h3>Office</h3>
    <div class="form-row">
      <div>
        <label>Venue / Office</label>
        <input class="input" name="venue" value="<?= e($venue) ?>">
      </div>
      <div>
        <label>Officiant / Chief</label>
        <input class="input" name="officiant" value="<?= e($officiant) ?>">
      </div>
    </div>
    <div style="height:12px"></div>
    <label>Notes</label>
    <textarea class="input" name="notes"><?= e($notes) ?></textarea>
  </div>

  <div style="height:12px"></div>

  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn primary" type="submit">Save Customary Registration</button>
    <a class="btn" href="marriages.php" data-confirm="Discard changes?">Cancel</a>
  </div>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
