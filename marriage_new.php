<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Signing';
$GLOBALS['page_subtitle'] = 'Capture couple details and auto-generate invoice';

$err = null;

// Sticky form defaults (avoid undefined variable warnings)
$gcr_number = '';
$notice_number = '';
$groom_name = $bride_name = $groom_phone = $bride_phone = '';
$groom_dob = $bride_dob = '';
$marriage_date = $venue = $officiant = $notes = '';


function save_upload($field, $prefix) {
  if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
  $tmp = $_FILES[$field]['tmp_name'];
  $name = $_FILES[$field]['name'] ?? '';
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg','jpeg','png','pdf'], true)) {
    throw new Exception("Invalid file type for $field. Allowed: JPG, PNG, PDF.");
  }
  // Ensure uploads directory exists
  $uploadDir = __DIR__ . "/uploads";
  if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0777, true); }

  $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix);
  $out = "uploads/" . $safe . "_" . bin2hex(random_bytes(5)) . "." . $ext;
  if (!move_uploaded_file($tmp, __DIR__ . "/" . $out)) {
    throw new Exception("Upload failed for $field.");
  }
  return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    $gcr_number = trim($_POST['gcr_number'] ?? '');
    $notice_number = trim($_POST['notice_number'] ?? '');
    $groom_name = trim($_POST['groom_name'] ?? '');
    $groom_dob = trim($_POST['groom_dob'] ?? '');
    $bride_name = trim($_POST['bride_name'] ?? '');
    $bride_dob = trim($_POST['bride_dob'] ?? '');

    // Age Validation
    $minAgeDate = new DateTime('-18 years');
    
    if ($groom_dob) {
        $gDate = new DateTime($groom_dob);
        if ($gDate > new DateTime('today')) throw new Exception("Groom's Date of Birth cannot be in the future.");
        if ($gDate > $minAgeDate) throw new Exception("Groom must be at least 18 years old.");
    }

    if ($bride_dob) {
        $bDate = new DateTime($bride_dob);
        if ($bDate > new DateTime('today')) throw new Exception("Bride's Date of Birth cannot be in the future.");
        if ($bDate > $minAgeDate) throw new Exception("Bride must be at least 18 years old.");
    }

    // Dates
    $marriage_date = trim($_POST['marriage_date'] ?? ''); // YYYY-MM-DD
    $marriage_date_db = ($marriage_date !== '') ? $marriage_date : null;
    // Certificate/Licence ready date = marriage date (or today) + N days
    $baseDateForCert = $marriage_date_db ?: date('Y-m-d');
    $cert_ready_date = date('Y-m-d', strtotime($baseDateForCert . ' +' . (int)CERT_REMINDER_DAYS . ' days'));

    if ($groom_name === '' || $bride_name === '') throw new Exception("Groom and Bride full names are required.");

    $reg_no = next_code($conn, 'marriages', 'reg_no', 'REG');
$record_type = 'SIGNING';

    $g_id = save_upload('groom_id', $reg_no . "_groom");
    $b_id = save_upload('bride_id', $reg_no . "_bride");

    $stmt = db_prepare($conn, "INSERT INTO marriages
      (reg_no, gcr_number, notice_number, status, record_type, groom_name, groom_phone, groom_dob, groom_status, groom_profession, groom_address, groom_father, groom_father_occupation, groom_id_path, bride_name, bride_phone, bride_dob, bride_status, bride_profession, bride_address, bride_father, bride_father_occupation, bride_id_path, witness1_name, witness1_phone, witness2_name, witness2_phone, marriage_date, cert_ready_date, venue, officiant, notes, created_by, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
      "ssssssssssssssssssssssssssssssssis",
      [
        $reg_no,
        ($gcr_number !== '' ? $gcr_number : null),
        ($notice_number !== '' ? $notice_number : null),
        'PENDING',
        $record_type,
        $groom_name,
        trim($_POST['groom_phone'] ?? ''),
        ($groom_dob !== '' ? $groom_dob : null),
        trim($_POST['groom_status'] ?? ''),
        trim($_POST['groom_profession'] ?? ''),
        trim($_POST['groom_address'] ?? ''),
        trim($_POST['groom_father'] ?? ''),
        trim($_POST['groom_father_occupation'] ?? ''),
        $g_id,
        $bride_name,
        trim($_POST['bride_phone'] ?? ''),
        ($bride_dob !== '' ? $bride_dob : null),
        trim($_POST['bride_status'] ?? ''),
        trim($_POST['bride_profession'] ?? ''),
        trim($_POST['bride_address'] ?? ''),
        trim($_POST['bride_father'] ?? ''),
        trim($_POST['bride_father_occupation'] ?? ''),
        $b_id,
        trim($_POST['witness1_name'] ?? ''),
        trim($_POST['witness1_phone'] ?? ''),
        trim($_POST['witness2_name'] ?? ''),
        trim($_POST['witness2_phone'] ?? ''),
        $marriage_date_db,
        $cert_ready_date,
        trim($_POST['venue'] ?? ''),
        trim($_POST['officiant'] ?? ''),
        trim($_POST['notes'] ?? ''),
        (int)(current_user()['id'] ?? 0),
        now()
      ]
    );
$marriage_id = $stmt->insert_id;
    $stmt->close();

    audit_log($conn, 'SIGNING_CREATED', 'marriages', $marriage_id, 'Signing created: ' . $reg_no);

    // Create invoice
    $invoice_no = next_code($conn, 'invoices', 'invoice_no', 'INV');
    $stmt2 = db_prepare($conn, "INSERT INTO invoices (invoice_no, marriage_id, status, subtotal, tax, total, created_at) VALUES (?,?, 'UNPAID', 0, 0, 0, ?)",
      "sis",
      [$invoice_no, $marriage_id, now()]
    );
    $invoice_id = $stmt2->insert_id;
    $stmt2->close();

    $items = json_decode(DEFAULT_INVOICE_ITEMS, true) ?: [];
    foreach($items as $it){
      $desc = $it['description'] ?? 'Service';
      $qty = (float)($it['qty'] ?? 1);
      $unit = (float)($it['unit_price'] ?? 0);
      $st = db_prepare($conn, "INSERT INTO invoice_items (invoice_id, description, qty, unit_price, created_at) VALUES (?,?,?,?,?)",
        "isdds", [$invoice_id, $desc, $qty, $unit, now()]);
      $st->close();
    }

    $calc = invoice_recalc($conn, $invoice_id);

    // Queue notifications
    $linkInv = base_url() . "/invoice_view.php?no=" . urlencode($invoice_no);
    $msg = "Signing registered: $reg_no" . ($gcr_number ? " (GCR: $gcr_number)" : "") . ($notice_number ? " (Notice: $notice_number)" : "") . ". Invoice " . CURRENCY . " " . money($calc['total']) . ". View: $linkInv";
    $gp = trim($_POST['groom_phone'] ?? '');
    $bp = trim($_POST['bride_phone'] ?? '');
    if ($gp) notif_queue($conn, $gp, 'WHATSAPP', $msg, 'none');
    if ($bp && $bp !== $gp) notif_queue($conn, $bp, 'WHATSAPP', $msg, 'none');

    flash_set('ok', "Saved registration $reg_no and generated invoice $invoice_no.");
    header("Location: marriage_view.php?id=" . (int)$marriage_id);
    exit;

  } catch (Throwable $e) {
    $err = $e->getMessage();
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


    <div style="height:12px"></div>

    <div style="height:12px"></div>

<div class="form-row-3">
  <div>
    <label>GCR Number</label>
    <input class="input" name="gcr_number" value="<?= e($gcr_number) ?>" placeholder="e.g. GCR/2026/001">
  </div>
  <div>
    <label>Notice Number</label>
    <input class="input" name="notice_number" value="<?= e($notice_number) ?>" placeholder="e.g. NOTICE/2026/001">
  </div>
  <div>
    <label>Marriage date</label>
    <input class="input" type="date" name="marriage_date" value="<?= e($marriage_date) ?>">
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
            <option>Bachelor</option>
            <option>Divorced</option>
            <option>Widower</option>
            <option>MUCL</option>
          </select>
        </div>
        <div>
          <label>Profession</label>
          <input class="input" name="groom_profession" placeholder="e.g. Teacher">
        </div>
      </div>
      <div style="height:12px"></div>
      <div class="form-row">
        <div>
          <label>Father name</label>
          <input class="input" name="groom_father">
        </div>
        <div>
          <label>Father occupation</label>
          <input class="input" name="groom_father_occupation">
        </div>
      </div>
      <div style="height:12px"></div>
      <label>Address</label>
      <textarea class="input" name="groom_address"></textarea>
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
            <option>Spinster</option>
            <option>Divorced</option>
            <option>Widow</option>
            <option>MUCL</option>
          </select>
        </div>
        <div>
          <label>Profession</label>
          <input class="input" name="bride_profession" placeholder="e.g. Nurse">
        </div>
      </div>
      <div style="height:12px"></div>
      <div class="form-row">
        <div>
          <label>Father name</label>
          <input class="input" name="bride_father">
        </div>
        <div>
          <label>Father occupation</label>
          <input class="input" name="bride_father_occupation">
        </div>
      </div>
      <div style="height:12px"></div>
      <label>Address</label>
      <textarea class="input" name="bride_address"></textarea>
      <div style="height:12px"></div>
      <label>ID document (JPG/PNG/PDF)</label>
      <input class="input" type="file" name="bride_id" accept=".jpg,.jpeg,.png,.pdf">
      <div style="height:6px"></div>
      <div style="color:var(--muted);font-size:12px">Stored locally in <code>uploads/</code>.</div>
    </div>
  </div>

  <div style="height:12px"></div>

  <div class="card">
    <h3>Witnesses (optional)</h3>
    <div class="form-row-3">
      <div>
        <label>Witness 1 Name</label>
        <input class="input" name="witness1_name">
      </div>
      <div>
        <label>Witness 2 Name</label>
        <input class="input" name="witness1_phone">
      </div>
      <div></div>
    </div>
    <div style="height:10px"></div>
    <div class="form-row-3">
      <div>
        <label>Witness 3 Name</label>
        <input class="input" name="witness2_name">
      </div>
      <div>
        <label>Witness 4 Name</label>
        <input class="input" name="witness2_phone">
      </div>
      <div></div>
    </div>
  </div>

  <div style="height:12px"></div>

  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn primary" type="submit">Save Signing</button>
    <a class="btn" href="marriages.php" data-confirm="Discard changes?">Cancel</a>
  </div>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
