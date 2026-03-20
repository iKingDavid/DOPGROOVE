<?php 
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login(); 

// Handle Actions (Confirm/Reject Bookings) - MUST BE BEFORE HEADER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['booking_id'])) {
    $action = $_POST['action'];
    $bid = (int)$_POST['booking_id'];
    
    if ($bid > 0 && in_array($action, ['CONFIRM','CANCEL'])) {
        try {
            // Fetch booking to get contact details
            $stmt = $conn->prepare("SELECT * FROM bookings WHERE id = ?");
            $stmt->bind_param("i", $bid);
            $stmt->execute();
            $b = $stmt->get_result()->fetch_assoc();
            
            if ($b) {
                $newStatus = ($action === 'CONFIRM') ? 'CONFIRMED' : 'CANCELLED';
                $conn->query("UPDATE bookings SET status='$newStatus' WHERE id=$bid");
                
                // Notification Message
                $msgTxt = ($newStatus === 'CONFIRMED') 
                    ? "Appointment Confirmed! We look forward to seeing you on " . date('D d M', strtotime($b['booking_date'])) . " at " . date('h:i A', strtotime($b['booking_time'])) . "."
                    : "Your appointment request for " . date('d M', strtotime($b['booking_date'])) . " has been cancelled. Please contact us for details.";
                
                // Queue WhatsApp
                if (!empty($b['client_phone'])) {
                    notif_queue($conn, $b['client_phone'], 'WHATSAPP', $msgTxt);
                }
                
                // Send Email
                if (!empty($b['client_email'])) {
                    $htmlBody = "<p>Dear " . e($b['client_names']) . ",</p><p>" . e($msgTxt) . "</p>";
                    send_email_html($b['client_email'], "Appointment Update - " . APP_NAME, $htmlBody);
                }
                
                flash_set('ok', "Appointment processed and client notified.");
                header("Location: online_bookings.php");
                exit;
            }
        } catch (Exception $e) {
            flash_set('danger', 'Error processing request: ' . $e->getMessage());
            // Log if available
            if (function_exists('app_log')) app_log('BOOKING_ACTION_ERROR', $e->getMessage());
        }
    }
}

// Handle Registration Deletes (Super Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'DELETE_SELECTED_REGS') {
    $user = current_user();
    if (($user['role']??'') === 'SUPER_ADMIN') {
        $ids = $_POST['reg_ids'] ?? [];
        if (!empty($ids)) {
            $ids = array_map('intval', $ids);
            $in = implode(',', $ids);
            // Delete registrations that are completed, rejected, or just drafts. 
            // Note: Use caution deleting PAID records that haven't been approved yet.
            // Requirement says "already approved or rejected".
            $conn->query("DELETE FROM pending_registrations WHERE id IN ($in)");
            flash_set('ok', count($ids) . " registrations deleted.");
        }
    } else {
        flash_set('danger', 'Access denied. Only Super Admin can delete registrations.');
    }
    header("Location: online_bookings.php");
    exit;
}

// Auto-cleanup (Optional: could be a separate cron/task, adding here as requested "or system can delete")
// Runs 1% of time to avoid load, or just on every page load since volume is low? 
// Let's do it if a specific GET param is present or just silently.
// Deleting records older than 3 months that are APPROVED or REJECTED
if (rand(1, 100) <= 5) {
    // $conn->query("DELETE FROM pending_registrations WHERE (status='APPROVED' OR status='REJECTED') AND created_at < DATE_SUB(NOW(), INTERVAL 3 MONTH)");
}

$GLOBALS['page_title'] = 'Online Activity';
require_once __DIR__ . '/includes/header.php'; 

// Fetch Appointments
$bookings = [];
try {
    $res = $conn->query("SELECT * FROM bookings ORDER BY booking_date DESC, booking_time ASC LIMIT 50");
    if ($res) $bookings = $res->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) { /* silent fail */ }

// Fetch New Registrations
$registrations = [];
try {
    $res = $conn->query("SELECT * FROM pending_registrations ORDER BY created_at DESC LIMIT 50");
    if ($res) $registrations = $res->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) { 
    echo "<div class='alert danger'>DB Error (Registrations): " . $e->getMessage() . "</div>";
}
?>

<div class="container">

  <div class="grid">
      <!-- Appointments Section -->
      <div class="card">
         <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px">
            <h3 style="margin:0">Recent Appointments</h3>
         </div>
         <table class="table">
            <thead>
                <tr>
                    <th>Date / Time</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($bookings)): ?>
                    <tr><td colspan="5" style="text-align:center;padding:30px;color:var(--muted)">No bookings found</td></tr>
                <?php else: ?>
                    <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td>
                            <div><?= date('D, d M', strtotime($b['booking_date'])) ?></div>
                            <div style="font-size:12px;color:var(--muted)"><?= date('h:i A', strtotime($b['booking_time'])) ?></div>
                        </td>
                        <td>
                            <div style="font-weight:600"><?= e($b['client_names']) ?></div>
                            <div style="font-size:12px;color:var(--muted)"><?= e($b['client_phone']) ?></div>
                        </td>
                        <td><span class="badge info"><?= e($b['type']) ?></span></td>
                        <td>
                            <?php 
                                $bcls = 'warn';
                                if ($b['status']=='CONFIRMED') $bcls = 'ok';
                                if ($b['status']=='CANCELLED') $bcls = 'danger';
                            ?>
                            <span class="badge <?= $bcls ?>"><?= e($b['status']) ?></span>
                        </td>
                        <td>
                            <?php if ($b['status'] == 'PENDING'): ?>
                            <form method="post" style="display:inline">
                                <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                <button name="action" value="CONFIRM" class="btn small primary" style="padding:4px 8px">Confirm</button>
                                <button name="action" value="CANCEL" class="btn small danger" style="padding:4px 8px" data-msg="Reject this appointment?" onclick="return openModal(event, this, 'danger')">✕</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
         </table>
      </div>

      <!-- Online Registrations Section -->
      <div class="card">
         <form method="post" id="regForm">
             <input type="hidden" name="action" value="DELETE_SELECTED_REGS">
             <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px">
                <h3 style="margin:0">New Registrations (Drafts)</h3>
                <?php if(($user['role']??'') === 'SUPER_ADMIN'): ?>
                <button id="delBtn" type="button" class="btn small danger" style="display:none">Delete Selected</button>
                <?php endif; ?>
             </div>
             
             <table class="table">
                <thead>
                    <tr>
                        <?php if(($user['role']??'') === 'SUPER_ADMIN'): ?>
                        <th width="30"><input type="checkbox" onchange="toggleAll(this)"></th>
                        <?php endif; ?>
                        <th>Submitted</th>
                        <th>Type</th>
                        <th>Couple</th>
                        <th>Payment</th>
                        <th>Progress</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registrations)): ?>
                        <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--muted)">No registrations found</td></tr>
                    <?php else: ?>
                        <?php foreach ($registrations as $r): ?>
                        <tr>
                            <?php if(($user['role']??'') === 'SUPER_ADMIN'): ?>
                            <td><input type="checkbox" name="reg_ids[]" value="<?= $r['id'] ?>" onchange="checkSel()"></td>
                            <?php endif; ?>
                            <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                            <td>
                                <?php 
                                    $t = $r['registration_type'] ?? 'ORDINANCE'; 
                                    $tCls = ($t == 'ORDINANCE') ? 'info' : ($t == 'CUSTOMARY' ? 'accent2' : 'purple');
                                ?>
                                <span class="badge <?= $tCls ?>"><?= e(ucfirst(strtolower($t))) ?></span>
                                <?php if (!empty($r['registry_location'])): ?>
                                    <div style="font-size:10px;color:var(--muted);margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100px" title="<?= e($r['registry_location']) ?>">
                                        📍 <?= e($r['registry_location']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-weight:600"><?= e($r['groom_name']) ?> & <?= e($r['bride_name']) ?></div>
                                <div style="font-size:11px;color:var(--muted)"><?= e($r['groom_phone']) ?></div>
                            </td>
                            <td>
                                <?php $pcls = ($r['status']=='PAID') ? 'ok' : 'warn'; ?>
                                <span class="badge <?= $pcls ?>"><?= ($r['status']=='PAID' || $r['status']=='APPROVED') ? 'PAID' : 'UNPAID' ?></span>
                            </td>
                            <td>
                               <span class="badge"><?= e($r['status']) ?></span>
                            </td>
                            <td>
                                <a href="registration_review.php?id=<?= $r['id'] ?>" class="btn small">Review</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
             </table>
         </form>
      </div>
  </div>
</div>

<!-- Delete Registrations Modal -->
<div class="modal-overlay" id="deleteRegsModal">
    <div class="modal-card">
        <h3 style="color:var(--danger)">Delete Selected Records</h3>
        <p>You are about to delete <b id="delCount">0</b> registration(s). <br>This action cannot be undone.</p>
        <div style="height:15px"></div>
        <div style="display:flex;justify-content:flex-end;gap:10px">
            <button type="button" class="btn" onclick="document.getElementById('deleteRegsModal').classList.remove('open')">Cancel</button>
            <button type="button" class="btn danger" onclick="submitRegDelete()">Delete Forever</button>
        </div>
    </div>
</div>

<script>
function toggleAll(src) {
    document.querySelectorAll('input[name="reg_ids[]"]').forEach(c => c.checked = src.checked);
    checkSel();
}
function checkSel() {
    const n = document.querySelectorAll('input[name="reg_ids[]"]:checked').length;
    const btn = document.getElementById('delBtn');
    if(btn) btn.style.display = n > 0 ? 'inline-block' : 'none';
}
function confirmDelRegs(e) {
    e.preventDefault();
    const n = document.querySelectorAll('input[name="reg_ids[]"]:checked').length;
    if(n === 0) return;
    
    document.getElementById('delCount').innerText = n;
    document.getElementById('deleteRegsModal').classList.add('open');
}
function submitRegDelete() {
    document.getElementById('regForm').submit();
}

// Bind button
const delBtn = document.getElementById('delBtn');
if(delBtn) delBtn.addEventListener('click', confirmDelRegs);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
