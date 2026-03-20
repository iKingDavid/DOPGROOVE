<?php 
require_once __DIR__ . '/includes/public_header.php'; 
require_client_login(); 

$msg = null;

// Ensure upload directory exists
$uploadDir = __DIR__ . "/uploads";
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0777, true); }

function save_public_upload($field, $prefix) {
  if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
  $tmp = $_FILES[$field]['tmp_name'];
  $name = $_FILES[$field]['name'] ?? '';
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg','jpeg','png','pdf'], true)) {
    return null; // Skip invalid
  }

  $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix);
  $out = "uploads/" . $safe . "_" . bin2hex(random_bytes(5)) . "." . $ext;
  if (!move_uploaded_file($tmp, __DIR__ . "/" . $out)) {
    return null;
  }
  return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
      $type = $_POST['reg_type'] ?? 'ORDINANCE'; 
      $reg_loc = $_POST['registry_location'] ?? null;
      
      // Basic validations
      $g_name = trim($_POST['groom_name'] ?? '');
      $b_name = trim($_POST['bride_name'] ?? '');

      if (!$g_name || !$b_name) {
          throw new Exception("Groom and Bride names are required.");
      }

      // Age Validation
      $minAgeDate = new DateTime('-18 years');
      $gdob = !empty($_POST['groom_dob']) ? $_POST['groom_dob'] : null;
      $bdob = !empty($_POST['bride_dob']) ? $_POST['bride_dob'] : null;

      if ($gdob) {
          $gDate = new DateTime($gdob);
          if ($gDate > new DateTime('today')) throw new Exception("Groom's Date of Birth cannot be in the future.");
          if ($gDate > $minAgeDate) throw new Exception("Groom must be at least 18 years old.");
      }
      if ($bdob) {
          $bDate = new DateTime($bdob);
          if ($bDate > new DateTime('today')) throw new Exception("Bride's Date of Birth cannot be in the future.");
          if ($bDate > $minAgeDate) throw new Exception("Bride must be at least 18 years old.");
      }

      // File uploads common to both
      $g_id_path = save_public_upload('groom_id', 'remote_groom');
      $b_id_path = save_public_upload('bride_id', 'remote_bride');

      // Specific Logic per type
      $venue = null;
      $m_date = null;
      $m_place = null;
      $w1n = $w1p = $w1a = $w1id = null;
      $gfat = $gfatoc = $bfat = $bfatoc = null;

      if ($type === 'ORDINANCE') {
          $venue = $_POST['ordinance_venue'] ?? null;
          // Father info required for Ordinance
          $gfat = $_POST['groom_father'] ?? '';
          $gfatoc = $_POST['groom_father_occupation'] ?? '';
          $bfat = $_POST['bride_father'] ?? '';
          $bfatoc = $_POST['bride_father_occupation'] ?? '';
      } elseif ($type === 'CUSTOMARY') {
          $m_date = !empty($_POST['marriage_date']) ? $_POST['marriage_date'] : null;
          $m_place = $_POST['marriage_place'] ?? null;
          
          // Witness info required for Customary
          $w1n = $_POST['witness1_name'] ?? '';
          $w1a = $_POST['witness1_address'] ?? '';
          // Witness ID upload
          $w1id = save_public_upload('witness1_id', 'remote_witness1');
      } elseif ($type === 'COUNSELLING') {
           // Counseling requires basic couple info only.
           // You might want to capture more if needed, but basic profile is enough.
      }

      $cid = null;
      if (is_client_logged_in()) $cid = $_SESSION['client']['id'];
      
      // Common fields
      $gp = $_POST['groom_phone'] ?? '';
      $gst = $_POST['groom_status'] ?? '';
      $gprof = $_POST['groom_profession'] ?? '';
      $gaddr = $_POST['groom_address'] ?? '';
      
      $bp = $_POST['bride_phone'] ?? '';
      $bst = $_POST['bride_status'] ?? '';
      $bprof = $_POST['bride_profession'] ?? '';
      $baddr = $_POST['bride_address'] ?? '';

      $sql = "INSERT INTO pending_registrations (
        client_id, registration_type, registry_location, preferred_venue, marriage_date, marriage_place,
        groom_name, groom_phone, groom_dob, groom_status, groom_profession, groom_address, groom_father, groom_father_occupation, groom_id_path,
        bride_name, bride_phone, bride_dob, bride_status, bride_profession, bride_address, bride_father, bride_father_occupation, bride_id_path,
        witness1_name, witness1_address, witness1_id_path,
        status, created_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'SUBMITTED', NOW())";
      
      $stmt = $conn->prepare($sql);
      if (!$stmt) throw new Exception("DB Error: " . $conn->error);

      $stmt->bind_param("issssssssssssssssssssssssss", 
         $cid, $type, $reg_loc, $venue, $m_date, $m_place,
         $g_name, $gp, $gdob, $gst, $gprof, $gaddr, $gfat, $gfatoc, $g_id_path,
         $b_name, $bp, $bdob, $bst, $bprof, $baddr, $bfat, $bfatoc, $b_id_path,
         $w1n, $w1a, $w1id
      );
      
      if ($stmt->execute()) {
          $id = $stmt->insert_id;
          header("Location: pay.php?id=$id"); 
          exit;
      } else {
          throw new Exception("Database Error: " . $stmt->error);
      }

  } catch (Exception $e) {
      $msg = ['type'=>'danger', 'text'=>'Error: ' . $e->getMessage()];
  }
}
?>
<div class="container">
  <div class="public-form-card">
     <div style="text-align:center;margin-bottom:30px">
        <h2>Marriage Application</h2>
         <p style="color:var(--muted)">Select the type of service you wish to register for.</p>
    </div>
    
    <?php if($msg): ?>
        <div class="alert <?= $msg['type'] ?>"><?= e($msg['text']) ?></div>
        <div style="height:20px"></div>
    <?php endif; ?>
    
    <form method="post" enctype="multipart/form-data" id="mainForm">
        <!-- Type Selection -->
        <div style="display:flex;gap:15px;justify-content:center;margin-bottom:30px;flex-wrap:wrap">
            <label style="cursor:pointer;padding:15px;border:2px solid var(--line);border-radius:10px;text-align:center;width:180px;transition:0.2s" id="lbl_ordinance">
                <input type="radio" name="reg_type" value="ORDINANCE" checked onchange="toggleForm()" style="margin-bottom:10px;transform:scale(1.2)">
                <div style="font-weight:bold;margin-bottom:5px">Ordinance Marriage</div>
                <small style="color:var(--muted)">Sign at Church or Registry</small>
            </label>
            <label style="cursor:pointer;padding:15px;border:2px solid var(--line);border-radius:10px;text-align:center;width:180px;transition:0.2s" id="lbl_customary">
                <input type="radio" name="reg_type" value="CUSTOMARY" onchange="toggleForm()" style="margin-bottom:10px;transform:scale(1.2)">
                <div style="font-weight:bold;margin-bottom:5px">Customary Marriage</div>
                <small style="color:var(--muted)">Traditional Marriage</small>
            </label>
            <label style="cursor:pointer;padding:15px;border:2px solid var(--line);border-radius:10px;text-align:center;width:180px;transition:0.2s" id="lbl_counselling">
                <input type="radio" name="reg_type" value="COUNSELLING" onchange="toggleForm()" style="margin-bottom:10px;transform:scale(1.2)">
                <div style="font-weight:bold;margin-bottom:5px">Counseling</div>
                <small style="color:var(--muted)">Register for Counseling</small>
            </label>
        </div>
        
        <!-- Registry Location Selection -->
        <div style="margin-bottom:30px;text-align:center">
             <label style="display:block;margin-bottom:10px;font-weight:bold;color:var(--text-main)">Select Processing Branch / Location:</label>
             <?php 
                $clientLoc = $_SESSION['client']['registry_location'] ?? '';
                $isDisabled = !empty($clientLoc) ? 'disabled' : '';
             ?>
             <select class="input" name="registry_location_display" style="max-width:400px;margin:0 auto" required <?= $isDisabled ?>>
                <?php 
                    $locs = defined('REGISTRY_LOCATIONS') ? explode(',', REGISTRY_LOCATIONS) : ['Main Registry'];
                    foreach($locs as $l): 
                        $l = trim($l);
                        if(!$l) continue;
                        $sel = ($clientLoc === $l) ? 'selected' : '';
                ?>
                    <option value="<?= e($l) ?>" <?= $sel ?>><?= e($l) ?></option>
                <?php endforeach; ?>
             </select>
             <?php if($isDisabled): ?>
                <input type="hidden" name="registry_location" value="<?= e($clientLoc) ?>">
                <div style="font-size:12px;color:var(--muted);margin-top:5px">Your location is set based on your account settings.</div>
             <?php else: ?>
                <!-- If not disabled, we need the name attribute on the select to submit it -->
                <script>document.getElementsByName('registry_location_display')[0].name = 'registry_location';</script>
             <?php endif; ?>
        </div>

        <!-- Info Panels -->
        <div id="info_ordinance" style="background:rgba(var(--accent-rgb), 0.05);padding:20px;border-radius:10px;margin-bottom:30px;border-left:4px solid var(--accent)">
            <h3 style="margin-top:0;color:var(--accent);font-size:1.1rem;margin-bottom:10px">1. Requirements for Ordinance Marriage Certificate</h3>
            <p>A monogamous, voluntary union for life between one man and one woman.</p>
            <p style="font-weight:600;margin-top:10px">Registration Procedure:</p>
            <ol style="margin-left:20px;margin-top:5px;line-height:1.6">
                <li>Registration and Public Notice for 21 days is given by the registrar.</li>
                <li>If no objections are raised, applicants receive a Registrar’s Certificate and must marry within three months.</li>
            </ol>
        </div>

        <div id="info_customary" style="display:none;background:rgba(var(--accent-rgb), 0.05);padding:20px;border-radius:10px;margin-bottom:30px;border-left:4px solid var(--accent)">
            <h3 style="margin-top:0;color:var(--accent);font-size:1.1rem;margin-bottom:10px">2. Requirements for Customary Marriage Certificate</h3>
            <p>A marriage contracted in accordance with the applicable customary law of the parties to the marriage and it is polygamous in nature.</p>
            <p style="font-weight:600;margin-top:10px">Registration Requirements:</p>
            <ul style="margin-left:20px;margin-top:5px;line-height:1.6">
                <li>Certificate is signed after 28 days of registration.</li>
            </ul>
        </div>

        <div id="info_counselling" style="display:none;background:rgba(var(--accent-rgb), 0.05);padding:20px;border-radius:10px;margin-bottom:30px;border-left:4px solid var(--accent)">
            <h3 style="margin-top:0;color:var(--accent);font-size:1.1rem;margin-bottom:10px">3. Pre-Marital / Post-Marital Counseling</h3>
            <p>Register for official counseling sessions provided by the Department.</p>
            <p>Once registered, you will be able to schedule your sessions online or in-person.</p>
        </div>
        
        <!-- Common Sections -->
        
        <!-- Venue Selection (Ordinance Only) -->
<div id="section_venue_ordinance" style="margin-bottom:30px;background:rgba(255,255,255,0.03);padding:20px;border:1px solid var(--line);border-radius:10px">
            <label style="display:block;margin-bottom:10px;font-weight:bold;color:var(--accent)">Select Signing Location:</label>
            <select class="input" name="ordinance_venue">
                <option value="CHURCH">Signing at Church</option>
                <option value="REGISTRY">Signing at the Registry</option>
            </select>
        </div>

        <!-- Date & Place (Customary Only) -->
<div id="section_date_customary" style="display:none;margin-bottom:30px;background:rgba(255,255,255,0.03);padding:20px;border:1px solid var(--line);border-radius:10px">
            <h4 style="margin-top:0;margin-bottom:15px;color:var(--accent)">Marriage Details</h4>
            <div class="form-row">
                <div>
                     <label>Date of Marriage</label>
                     <input class="input" type="date" name="marriage_date">
                </div>
                <div>
                     <label>Place of Marriage</label>
                     <input class="input" name="marriage_place" placeholder="e.g. Family House, City">
                </div>
            </div>
        </div>

        <h3 style="color:var(--accent);border-bottom:1px solid var(--line);padding-bottom:10px;margin-bottom:20px;margin-top:40px">The information below should be provided by both couple</h3>

        <!-- Groom Section -->
<div style="background:rgba(255,255,255,0.03);border:1px solid var(--line);padding:20px;border-radius:10px;margin-bottom:20px">
            <h4 style="margin-top:0;margin-bottom:15px;color:var(--text-main)">Groom's Details</h4>
            <div class="form-row">
                <div>
                    <label>Full Name *</label>
                    <input class="input" name="groom_name" required placeholder="First Name Middle Name Surname">
                </div>
                <div>
                    <label>Date of Birth (Must be 18+)</label>
                    <input class="input" type="date" name="groom_dob" max="<?= date('Y-m-d', strtotime('-18 years')) ?>" required>
                </div>
            </div>
            <div style="height:15px"></div>
            <div class="form-row-3">
                 <div>
                    <label>Phone Number</label>
                    <input class="input" name="groom_phone">
                </div>
                 <div>
                    <label>Marital Status</label>
                    <select class="input" name="groom_status">
                        <option value="">Select...</option>
                        <option>Bachelor</option>
                        <option>Divorced</option>
                        <option>Widower</option>
                        <option>MUCL</option>
                    </select>
                </div>
                <div>
                    <label>Rank or Profession</label>
                    <input class="input" name="groom_profession">
                </div>
            </div>
            <div style="height:15px"></div>
            <div id="groom_father_section">
                <div class="form-row">
                    <div>
                        <label>Father's Name</label>
                        <input class="input" name="groom_father">
                    </div>
                    <div>
                        <label>Father's Occupation</label>
                        <input class="input" name="groom_father_occupation">
                    </div>
                </div>
                <div style="height:15px"></div>
            </div>
            <label>Residential Address</label>
            <textarea class="input" name="groom_address" style="min-height:60px"></textarea>
            <div style="height:15px"></div>
            <label>Upload ID (Ghana Card or Passport) - JPG/PNG/PDF</label>
            <input class="input" type="file" name="groom_id" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        
        <!-- Bride Section -->
<div style="background:rgba(255,255,255,0.03);border:1px solid var(--line);padding:20px;border-radius:10px;margin-bottom:20px">
            <h4 style="margin-top:0;margin-bottom:15px;color:var(--text-main)">Bride's Details</h4>
            <div class="form-row">
                <div>
                    <label>Full Name *</label>
                    <input class="input" name="bride_name" required placeholder="First Name Middle Name Surname">
                </div>
                <div>
                    <label>Date of Birth (Must be 18+)</label>
                    <input class="input" type="date" name="bride_dob" max="<?= date('Y-m-d', strtotime('-18 years')) ?>" required>
                </div>
            </div>
            <div style="height:15px"></div>
            <div class="form-row-3">
                 <div>
                    <label>Phone Number</label>
                    <input class="input" name="bride_phone">
                </div>
                 <div>
                    <label>Marital Status</label>
                    <select class="input" name="bride_status">
                        <option value="">Select...</option>
                        <option>Spinster</option>
                        <option>Divorced</option>
                        <option>Widow</option>
                        <option>MUCL</option>
                    </select>
                </div>
                <div>
                    <label>Rank or Profession</label>
                    <input class="input" name="bride_profession">
                </div>
            </div>
            <div style="height:15px"></div>
            <div id="bride_father_section">
                <div class="form-row">
                     <div>
                        <label>Father's Name</label>
                        <input class="input" name="bride_father">
                    </div>
                    <div>
                        <label>Father's Occupation</label>
                        <input class="input" name="bride_father_occupation">
                    </div>
                </div>
                <div style="height:15px"></div>
            </div>
            <label>Residential Address</label>
            <textarea class="input" name="bride_address" style="min-height:60px"></textarea>
            <div style="height:15px"></div>
            <label>Upload ID (Ghana Card or Passport) - JPG/PNG/PDF</label>
            <input class="input" type="file" name="bride_id" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        
        <!-- Witness Section (Customary Only) -->
<div id="section_witness_customary" style="display:none;background:rgba(255,255,255,0.03);border:1px solid var(--line);padding:20px;border-radius:10px;margin-bottom:20px">
             <h4 style="margin-top:0;margin-bottom:15px;color:var(--text-main)">Witness Details</h4>
             <div class="form-row">
                <div>
                    <label>Witness Name</label>
                    <input class="input" name="witness1_name" placeholder="First Name Middle Name Surname">
                </div>
                <div>
                    <label>Witness Residential Address</label>
                    <input class="input" name="witness1_address" placeholder="Address">
                </div>
            </div>
            <div style="height:15px"></div>
            <label>Witness Ghana Card (Upload)</label>
            <input class="input" type="file" name="witness1_id" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        
        <div style="height:40px"></div>
         <div class="alert info">
            Processing Fee: <b id="fee_display"><?= e(money(defined('FEE_ORDINANCE_REGISTRATION') ? FEE_ORDINANCE_REGISTRATION : 100)) ?></b><br>
            You will be redirected to the payment page after submission.
            <br>
            <small style="opacity:0.8;display:block;margin-top:5px">NOTE: The information provided must correspond with other information on your documents (i.e. birth cert, passport, ghana card, etc)</small>
        </div>
        <div style="height:20px"></div>
        
        <button class="btn primary" style="width:100%;padding:14px;font-size:16px">Proceed to Payment</button>
    </form>
  </div>
</div>

<script>
function toggleForm() {
    const radios = document.querySelectorAll('input[name="reg_type"]');
    let type = 'ORDINANCE';
    for(const r of radios) { if(r.checked) type = r.value; }
    
    const isOrd = (type === 'ORDINANCE');
    const isCus = (type === 'CUSTOMARY');
    const isCounselling = (type === 'COUNSELLING');
    
    // Fees
    const feeOrd = "<?= e(money(defined('FEE_ORDINANCE_REGISTRATION') ? FEE_ORDINANCE_REGISTRATION : 100)) ?>";
    const feeCus = "<?= e(money(defined('FEE_CUSTOMARY_REGISTRATION') ? FEE_CUSTOMARY_REGISTRATION : 100)) ?>";
    const feeCounselling = "<?= e(money(50.00)) ?>"; // Hardcoded specific fee for now
    
    const feeDisplay = document.getElementById('fee_display');
    if (isOrd && feeDisplay) feeDisplay.innerText = feeOrd;
    else if (isCus && feeDisplay) feeDisplay.innerText = feeCus;
    else if (isCounselling && feeDisplay) feeDisplay.innerText = feeCounselling;

    // Toggles
    const infoOrd = document.getElementById('info_ordinance');
    const infoCus = document.getElementById('info_customary');
    const infoCounsel = document.getElementById('info_counselling'); // New
    
    const secVenue = document.getElementById('section_venue_ordinance');
    const secDate = document.getElementById('section_date_customary');
    const secWit = document.getElementById('section_witness_customary');
    const groomFat = document.getElementById('groom_father_section');
    const brideFat = document.getElementById('bride_father_section');
    
    const lblOrd = document.getElementById('lbl_ordinance');
    const lblCus = document.getElementById('lbl_customary');
    const lblCounsel = document.getElementById('lbl_counselling');

    // Reset everything first
    if(infoOrd) infoOrd.style.display = 'none';
    if(infoCus) infoCus.style.display = 'none';
    if(infoCounsel) infoCounsel.style.display = 'none';
    
    if(secVenue) secVenue.style.display = 'none';
    if(secDate) secDate.style.display = 'none';
    if(secWit) secWit.style.display = 'none';
    if(groomFat) groomFat.style.display = 'none';
    if(brideFat) brideFat.style.display = 'none';
    
    const labels = [lblOrd, lblCus, lblCounsel];
    for (const l of labels) {
        if(l) {
            l.style.borderColor = 'var(--line)';
            l.style.background = 'transparent';
        }
    }

    // Apply specific Logic
    if (isOrd) {
        if(infoOrd) infoOrd.style.display = 'block';
        if(secVenue) secVenue.style.display = 'block';
        if(groomFat) groomFat.style.display = 'block';
        if(brideFat) brideFat.style.display = 'block';
        
        if(lblOrd) {
            lblOrd.style.borderColor = 'var(--accent)';
            lblOrd.style.background = 'rgba(var(--accent-rgb), 0.05)';
        }
        
    } else if (isCus) {
        if(infoCus) infoCus.style.display = 'block';
        if(secDate) secDate.style.display = 'block';
        if(secWit) secWit.style.display = 'block';
        
        if(lblCus) {
            lblCus.style.borderColor = 'var(--accent)';
            lblCus.style.background = 'rgba(var(--accent-rgb), 0.05)';
        }

    } else if (isCounselling) {
        if(infoCounsel) infoCounsel.style.display = 'block';
        
        if(lblCounsel) {
            lblCounsel.style.borderColor = 'var(--accent)';
            lblCounsel.style.background = 'rgba(var(--accent-rgb), 0.05)';
        }
    }
}
// Init
window.addEventListener('load', toggleForm);
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
