<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM pending_registrations WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$reg = $stmt->get_result()->fetch_assoc();

if (!$reg) {
    die("Registration not found.");
}

$msg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'APPROVE') {
        // Promote to official Marriage Record
        $type = $reg['registration_type'] ?? 'ORDINANCE'; // Default for old records
        
        $code_prefix = 'REG';
        $record_type = 'SIGNING';
        
        if ($type === 'CUSTOMARY') {
            $code_prefix = 'CUS';
            $record_type = 'CUSTOMARY';
        } elseif ($type === 'COUNSELLING') {
            $code_prefix = 'CNS';
            $record_type = 'COUNSELLING';
        }
        
        $reg_no = next_code($conn, 'marriages', 'reg_no', $code_prefix);
        
        try {
            // Note: witness handling varies based on type. Ordinance typically has 2 witnesses at signing, Customary has family witnesses.
            // We map what we have.
            
            $m_date = $reg['marriage_date'] ?? null;
            $venue = ($type === 'ORDINANCE') ? ($reg['preferred_venue'] ?? null) : ($reg['marriage_place'] ?? null);
            $reg_loc = $reg['registry_location'] ?? null;

            $stmt = db_prepare($conn, "INSERT INTO marriages (
                reg_no, status, record_type, registry_location,
                groom_name, groom_phone, groom_dob, groom_status, groom_profession, groom_address, groom_father, groom_father_occupation, groom_id_path,
                bride_name, bride_phone, bride_dob, bride_status, bride_profession, bride_address, bride_father, bride_father_occupation, bride_id_path,
                witness1_name, marriage_date, venue, created_by, created_at
            ) VALUES (?, 'PENDING', ?, ?, ?,?,?,?,?,?,?,?, ?, ?,?,?,?,?,?,?,?, ?, ?, ?,?, ?, NOW())", 
            "ssssssssssssssssssssssssi", 
            [
                $reg_no, $record_type, $reg_loc,
                $reg['groom_name'], $reg['groom_phone'], $reg['groom_dob'], $reg['groom_status'], $reg['groom_profession'], $reg['groom_address'], $reg['groom_father']??null, $reg['groom_father_occupation']??null, $reg['groom_id_path']??null,
                $reg['bride_name'], $reg['bride_phone'], $reg['bride_dob'], $reg['bride_status'], $reg['bride_profession'], $reg['bride_address'], $reg['bride_father']??null, $reg['bride_father_occupation']??null, $reg['bride_id_path']??null,
                $reg['witness1_name']??null, 
                $m_date, $venue,
                $uid
            ]);
            
            if ($stmt->execute()) {
                $new_id = $stmt->insert_id;
                // Mark pending as approved
                $conn->query("UPDATE pending_registrations SET status='APPROVED' WHERE id=$id");
                
                // Notify
                if (!empty($reg['groom_phone'])) {
                    notif_queue($conn, $reg['groom_phone'], 'WHATSAPP', "Registration Approved! Your Reg No is $reg_no. Please visit the office to complete the process.");
                }
                
                // Fetch email if linked
                if ($reg['client_id']) {
                    $c = $conn->query("SELECT email FROM clients WHERE id=".$reg['client_id'])->fetch_assoc();
                    if ($c && $c['email']) {
                        send_email_html($c['email'], "Registration Approved", "<p>Your marriage registration application has been approved and moved to our official records.</p><p><b>Reg No:</b> $reg_no</p>");
                    }
                }
                
                flash_set('ok', "Registration approved and Record $reg_no created.");
                header("Location: marriage_view.php?id=$new_id");
                exit;
            } else {
                $msg = "Database Error: " . $stmt->error;
            }
        } catch (Exception $e) {
            $msg = "Error: " . $e->getMessage();
        }
    }
    
    if ($action === 'REJECT') {
        $conn->query("UPDATE pending_registrations SET status='REJECTED' WHERE id=$id");
        
        // Notify Groom (Primary contact)
        if (!empty($reg['groom_phone'])) {
            $msg = "Your Marriage Registration application has been declined. Please contact the registry office for more information.";
            notif_queue($conn, $reg['groom_phone'], 'WHATSAPP', $msg);
        }
        
        // Email Client
        if ($reg['client_id']) {
            $c = $conn->query("SELECT email FROM clients WHERE id=".$reg['client_id'])->fetch_assoc();
            if ($c && $c['email']) {
                $emailMsg = "<p>Dear Applicant,</p>";
                $emailMsg .= "<p>Your marriage registration application submitted on " . date('d M Y', strtotime($reg['created_at'])) . " has been <b>declined</b>.</p>";
                $emailMsg .= "<p>Please visit our office or contact us for further details regarding this decision.</p>";
                send_email_html($c['email'], "Application Status Update - " . APP_NAME, $emailMsg);
            }
        }
        
        flash_set('ok', "Registration rejected and applicant notified.");
        header("Location: online_bookings.php");
        exit;
    }
}

$GLOBALS['page_title'] = 'Review Registration';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
    <a href="online_bookings.php" class="btn small" style="margin-bottom:20px">&larr; Back to List</a>
    
    <?php if($msg): ?>
        <div class="alert danger"><?= e($msg) ?></div>
    <?php endif; ?>

    <div class="card" style="border-left: 4px solid var(--accent)">
        <div style="display:flex;justify-content:space-between;align-items:center">
            <div>
                <h3>Application Details</h3>
                <div style="color:var(--accent);font-weight:600">
                    <?= e($reg['registration_type'] ?? 'ORDINANCE') ?> Marriage
                    <?php if(!empty($reg['registry_location'])): ?>
                     <span style="color:var(--text-main);font-weight:400;font-size:0.9em"> at <?= e($reg['registry_location']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <span class="badge"><?= e($reg['status']) ?></span>
        </div>
        
        <!-- Registration Specifics -->
        <?php if(($reg['registration_type']??'') === 'ORDINANCE'): ?>
            <div style="margin-top:20px;padding:15px;background:rgba(255,255,255,0.03);border-radius:10px">
                <span style="color:var(--muted)">Preferred Venue:</span> <b><?= e($reg['preferred_venue'] ?? 'Not specified') ?></b>
            </div>
        <?php elseif(($reg['registration_type']??'') === 'CUSTOMARY'): ?>
            <div style="margin-top:20px;padding:15px;background:rgba(255,255,255,0.03);border-radius:10px;display:flex;gap:30px">
                <div><span style="color:var(--muted)">Marriage Date:</span> <b><?= e($reg['marriage_date'] ?? '-') ?></b></div>
                <div><span style="color:var(--muted)">Place:</span> <b><?= e($reg['marriage_place'] ?? '-') ?></b></div>
            </div>
        <?php endif; ?>
        
        <div class="grid grid-2" style="margin-top:20px;gap:40px">
            <!-- Groom -->
            <div>
                <h4 style="border-bottom:1px solid var(--line);padding-bottom:10px;color:var(--accent)">Groom</h4>
                <table class="table" style="background:transparent">
                    <tr><td width="120" style="color:var(--muted)">Name</td><td><b><?= e($reg['groom_name']) ?></b></td></tr>
                    <tr><td style="color:var(--muted)">Phone</td><td><?= e($reg['groom_phone']) ?></td></tr>
                    <tr><td style="color:var(--muted)">DOB</td><td><?= e($reg['groom_dob']) ?></td></tr>
                    <tr><td style="color:var(--muted)">Status</td><td><?= e($reg['groom_status']) ?></td></tr>
                    <tr><td style="color:var(--muted)">Profession</td><td><?= e($reg['groom_profession']) ?></td></tr>
                    <?php if(($reg['registration_type']??'') === 'ORDINANCE'): ?>
                        <tr><td style="color:var(--muted)">Father</td><td><?= e($reg['groom_father']) ?></td></tr>
                        <tr><td style="color:var(--muted)">Father Occ.</td><td><?= e($reg['groom_father_occupation']) ?></td></tr>
                    <?php endif; ?>
                    <tr><td style="color:var(--muted)">Address</td><td><?= e($reg['groom_address']) ?></td></tr>
                </table>
                <?php if($reg['groom_id_path']): ?>
                    <div style="margin-top:10px">
                        <a href="<?= e($reg['groom_id_path']) ?>" target="_blank" class="btn small">View Groom ID</a>
                    </div>
                <?php else: ?>
                    <div style="color:var(--warn);font-size:12px;margin-top:5px">No ID Uploaded</div>
                <?php endif; ?>
            </div>
            
            <!-- Bride -->
            <div>
                <h4 style="border-bottom:1px solid var(--line);padding-bottom:10px;color:var(--accent)">Bride</h4>
                <table class="table" style="background:transparent">
                    <tr><td width="120" style="color:var(--muted)">Name</td><td><b><?= e($reg['bride_name']) ?></b></td></tr>
                    <tr><td style="color:var(--muted)">Phone</td><td><?= e($reg['bride_phone']) ?></td></tr>
                    <tr><td style="color:var(--muted)">DOB</td><td><?= e($reg['bride_dob']) ?></td></tr>
                    <tr><td style="color:var(--muted)">Status</td><td><?= e($reg['bride_status']) ?></td></tr>
                    <tr><td style="color:var(--muted)">Profession</td><td><?= e($reg['bride_profession']) ?></td></tr>
                    <?php if(($reg['registration_type']??'') === 'ORDINANCE'): ?>
                        <tr><td style="color:var(--muted)">Father</td><td><?= e($reg['bride_father']) ?></td></tr>
                         <tr><td style="color:var(--muted)">Father Occ.</td><td><?= e($reg['bride_father_occupation']) ?></td></tr>
                    <?php endif; ?>
                    <tr><td style="color:var(--muted)">Address</td><td><?= e($reg['bride_address']) ?></td></tr>
                </table>
                <?php if($reg['bride_id_path']): ?>
                    <div style="margin-top:10px">
                        <a href="<?= e($reg['bride_id_path']) ?>" target="_blank" class="btn small">View Bride ID</a>
                    </div>
                <?php else: ?>
                    <div style="color:var(--warn);font-size:12px;margin-top:5px">No ID Uploaded</div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if(($reg['registration_type']??'') === 'CUSTOMARY'): ?>
        <div style="margin-top:30px">
            <h4 style="border-bottom:1px solid var(--line);padding-bottom:10px">Witnesses</h4>
            <div class="grid grid-2">
                <div>
                     <table class="table" style="background:transparent">
                        <tr><td style="color:var(--muted)">Name</td><td><?= e($reg['witness1_name']) ?></td></tr>
                        <tr><td style="color:var(--muted)">Address</td><td><?= e($reg['witness1_address']) ?></td></tr>
                    </table>
                     <?php if($reg['witness1_id_path']): ?>
                        <div style="margin-top:10px">
                            <a href="<?= e($reg['witness1_id_path']) ?>" target="_blank" class="btn small">View Witness ID</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php else: ?>
        <!-- Old witness display for backward compatibility -->
         <div style="margin-top:30px">
            <div style="font-size:13px;color:var(--muted)">Witnesses not captured online for Ordinance (signing phase).</div>
        </div>
        <?php endif; ?>
        
        <div class="hr"></div>
        
        <div style="display:flex;gap:15px;margin-top:20px;justify-content:flex-end">
            <?php if($reg['status'] !== 'APPROVED'): ?>
            <form method="post" style="display:inline">
                <button name="action" value="REJECT" class="btn danger" data-msg="Reject this registration application? This action cannot be undone." onclick="return openModal(event, this, 'danger')">Reject</button>
            </form>
            <form method="post" style="display:inline">
                <button name="action" value="APPROVE" class="btn ok" data-msg="Approve this application and create an official Marriage Record?" onclick="return openModal(event, this, 'ok')">Approve & Create Record</button>
            </form>
            <?php else: ?>
                <div class="alert ok">Already Approved</div>
            <?php endif; ?>
        </div>
        
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
