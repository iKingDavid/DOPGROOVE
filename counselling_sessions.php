<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Counselling Sessions';
$GLOBALS['page_subtitle'] = 'Manage online counseling appointments';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';

  if ($action === 'schedule') {
    $marriage_id = (int)$_POST['marriage_id'];
    $date = $_POST['date'];
    $time = $_POST['time'];
    $duration = (int)$_POST['duration'];

    if ($marriage_id && $date && $time) {
      if ($duration < 60) $duration = 60; // Minimum 1 hour rule

      $ext_link = trim($_POST['external_link'] ?? '');
      $start_dt = $date . ' ' . $time . ':00';
      // Create a clean alphanumeric room ID (Jitsi likes these better)
      $room_id = 'marriage-' . bin2hex(random_bytes(6));

      // Check column exists for safety (though migration runs at boot)
      // Since migration runs in functions.php which is included at start, it should be fine.
      
      $stmt = db_prepare($conn, 
        "INSERT INTO counselling_sessions (marriage_id, room_id, scheduled_start, duration_minutes, status, external_link) VALUES (?, ?, ?, ?, 'SCHEDULED', ?)", 
        "issis", 
        [$marriage_id, $room_id, $start_dt, $duration, ($ext_link ?: null)]
      );
      
      flash_set('success', 'Session scheduled successfully.');
      header("Location: counselling_sessions.php");
      exit;
    }
  }

  if ($action === 'edit') {
    $id = (int)$_POST['id'];
    $date = $_POST['date'];
    $time = $_POST['time'];
    $duration = (int)$_POST['duration'];
    $ext_link = trim($_POST['external_link'] ?? '');

    if ($id && $date && $time) {
      if ($duration < 60) $duration = 60;
      $start_dt = $date . ' ' . $time . ':00';

      $stmt = db_prepare($conn, 
        "UPDATE counselling_sessions SET scheduled_start=?, duration_minutes=?, external_link=? WHERE id=?", 
        "sisi", 
        [$start_dt, $duration, ($ext_link ?: null), $id]
      );
      
      flash_set('success', 'Session updated successfully.');
      header("Location: counselling_sessions.php");
      exit;
    }
  }
}

// Fetch Sessions
$sql = "SELECT s.*, m.groom_name, m.bride_name, m.reg_no, m.groom_phone, m.bride_phone 
        FROM counselling_sessions s 
        JOIN marriages m ON s.marriage_id = m.id 
        ORDER BY s.scheduled_start ASC";
$sessions = db_fetch_all(db_prepare($conn, $sql));

// Fetch Counselling Cases (for the schedule modal)
$cases = db_fetch_all(db_prepare($conn, "SELECT id, reg_no, groom_name, bride_name FROM marriages WHERE record_type='COUNSELLING' ORDER BY id DESC"));

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <h3>Upcoming Sessions</h3>
    <div>
      <a class="btn" href="counselling_new.php" style="margin-right:10px">+ New Case</a>
      <button class="btn primary" onclick="document.getElementById('scheduleModal').style.display='block'">+ Schedule Session</button>
    </div>
  </div>
  
  <div style="height:15px"></div>

  <table class="table">
    <thead>
      <tr>
        <th>Date & Time</th>
        <th>Couple</th>
        <th>Duration</th>
        <th>Status</th>
        <th>Room / Link</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$sessions): ?>
        <tr><td colspan="6" style="color:var(--muted);text-align:center;padding:20px">No sessions scheduled.</td></tr>
      <?php else: ?>
        <?php foreach ($sessions as $s): ?>
          <?php 
            $start = strtotime($s['scheduled_start']);
            $end = $start + ($s['duration_minutes'] * 60);
            $now = time();
            $canJoin = ($now >= $start - 900 && $now <= $end); // Allow join 15m before until end
            
            // Build invite text
            $isExt = !empty($s['external_link']);
            
            // USE NATIVE SELF-HOSTED VIDEO (video_native.php)
            // Force replace localhost with actual LAN IP for mobile access
            $baseUrl = base_url();
            $lanIp = '10.0.1.33'; // Hardcoded as requested for QR/External links ONLY
            if (strpos($baseUrl, 'localhost') !== false) {
                $baseUrl = str_replace('localhost', $lanIp, $baseUrl);
            }
            
            $linkUrl = $isExt ? $s['external_link'] : ($baseUrl . '/video_native.php?room=' . $s['room_id']);
            
            if ($isExt) {
                // For external links, we just send the raw link without name params usually, or just append it if supported
                $joinLink = $linkUrl; 
            } else {
                $joinLink = $linkUrl . "&name="; // placeholder for appending
            }

            $msgGroom = "Hello " . e($s['groom_name']) . ", your online counseling session is " . date('D, d M h:i A', $start) . ". Join here: " . $joinLink . ($isExt ? "" : rawurlencode($s['groom_name']));
            $msgBride = "Hello " . e($s['bride_name']) . ", your online counseling session is " . date('D, d M h:i A', $start) . ". Join here: " . $joinLink . ($isExt ? "" : rawurlencode($s['bride_name']));
            
            $waGroom = whatsapp_url($s['groom_phone'], $msgGroom);
            $waBride = whatsapp_url($s['bride_phone'], $msgBride);

            // Data for edit
            $editData = json_encode([
              'id' => $s['id'],
              'date' => date('Y-m-d', $start),
              'time' => date('H:i', $start),
              'duration' => $s['duration_minutes'],
              'external_link' => $s['external_link'] ?? ''
            ]);
          ?>
          <tr>
            <td>
              <div style="font-weight:600"><?= date('M d, Y', $start) ?></div>
              <div style="color:var(--muted);font-size:12px"><?= date('h:i A', $start) ?></div>
            </td>
            <td>
              <div><?= e($s['groom_name']) ?> & <?= e($s['bride_name']) ?></div>
              <div style="font-size:11px;color:var(--muted)"><?= e($s['reg_no']) ?></div>
            </td>
            <td><?= e($s['duration_minutes']) ?> min</td>
            <td>
              <span class="badge <?= ($s['status']=='SCHEDULED'?'info':($s['status']=='COMPLETED'?'ok':'warn')) ?>">
                <?= e($s['status']) ?>
              </span>
            </td>
            <td>
                <?php if($isExt): ?>
                    <div style="max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($s['external_link']) ?>">
                        External Link
                    </div>
                <?php else: ?>
                    <code><?= e($s['room_id']) ?></code>
                <?php endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:5px;flex-wrap:wrap">
                <a href="<?= e($isExt ? $linkUrl : $linkUrl . '&name=Counselor') ?>" target="_blank" class="btn small <?= $canJoin ? 'primary' : '' ?>">
                    <?= $isExt ? 'Open' : 'Join' ?>
                </a>
                
                <button class="btn small" onclick='openEdit(<?= $editData ?>)'>Edit</button>

                <button class="btn small" title="Show QR Code" onclick="showQR('<?= e($waGroom ? $linkUrl . '&name=' . rawurlencode($s['groom_name']) : '#') ?>', '<?= e($s['groom_name']) ?>')">📱 Groom QR</button>
                <button class="btn small" title="Show QR Code" onclick="showQR('<?= e($waBride ? $linkUrl . '&name=' . rawurlencode($s['bride_name']) : '#') ?>', '<?= e($s['bride_name']) ?>')">📱 Bride QR</button>

                <?php if ($s['groom_phone'] && $waGroom !== '#'): ?>
                   <a href="<?= e($waGroom) ?>" target="_blank" class="btn small" style="background:#25D366;border-color:#25D366;color:#fff">WA Groom</a>
                <?php endif; ?>
                <?php if ($s['bride_phone'] && $waBride !== '#'): ?>
                   <a href="<?= e($waBride) ?>" target="_blank" class="btn small" style="background:#25D366;border-color:#25D366;color:#fff">WA Bride</a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- QR Modal -->
<div id="qrModal" class="modal">
  <div class="modal-content" style="max-width:350px; text-align:center">
    <div style="display:flex;justify-content:space-between;margin-bottom:15px">
      <h3>Scan to Join</h3>
      <span onclick="document.getElementById('qrModal').style.display='none'" style="cursor:pointer;font-size:20px">&times;</span>
    </div>
    <div id="qrContainer" style="background:#fff; padding:15px; border-radius:10px; display:inline-block">
        <img id="qrImage" src="" alt="QR Code" style="display:block; margin:0 auto">
    </div>
    <div style="margin-top:15px">
        <p id="qrName" style="font-weight:600; margin:5px 0"></p>
        <p style="font-size:12px; color:var(--muted)">Point your phone camera at the code to join the session instantly.</p>
    </div>
    <div style="margin-top:15px">
        <button class="btn" onclick="document.getElementById('qrModal').style.display='none'" style="width:100%">Close</button>
    </div>
  </div>
</div>

<!-- Schedule Modal -->
<div id="scheduleModal" class="modal">
  <div class="modal-content" style="max-width:500px">
    <div style="display:flex;justify-content:space-between;margin-bottom:15px">
      <h3>Schedule Counseling</h3>
      <span onclick="document.getElementById('scheduleModal').style.display='none'" style="cursor:pointer;font-size:20px">&times;</span>
    </div>
    
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="schedule">
      
      <label>Select Case</label>
      <select name="marriage_id" class="input" required>
        <option value="">Select Couple...</option>
        <?php foreach ($cases as $c): ?>
          <option value="<?= $c['id'] ?>">
            <?= e($c['groom_name']) ?> & <?= e($c['bride_name']) ?> (<?= e($c['reg_no']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
      
      <div style="height:12px"></div>
      
      <div class="grid-2">
        <div>
          <label>Date</label>
          <input type="date" name="date" class="input" required>
        </div>
        <div>
          <label>Time</label>
          <input type="time" name="time" class="input" required>
        </div>
      </div>
      
      <div style="height:12px"></div>
      
      <label>Duration (Minutes)</label>
      <input type="number" name="duration" class="input" value="60" min="60" required>
      <div style="font-size:11px;color:var(--muted)">Minimum of 60 minutes required.</div>

      <div style="height:12px"></div>
      <label>External Meeting Link (Optional)</label>
      <input class="input" name="external_link" placeholder="e.g. https://meet.google.com/xyz-abc">
      <div style="font-size:11px;color:var(--muted)">If set, auto-close and timer features will be disabled.</div>
      
      <div style="height:20px"></div>
      
      <button class="btn primary" type="submit" style="width:100%">Schedule Session</button>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
  <div class="modal-content" style="max-width:500px">
    <div style="display:flex;justify-content:space-between;margin-bottom:15px">
      <h3>Edit Session</h3>
      <span onclick="document.getElementById('editModal').style.display='none'" style="cursor:pointer;font-size:20px">&times;</span>
    </div>
    
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edit_id">
      
      <div class="grid-2">
        <div>
          <label>Date</label>
          <input type="date" name="date" id="edit_date" class="input" required>
        </div>
        <div>
          <label>Time</label>
          <input type="time" name="time" id="edit_time" class="input" required>
        </div>
      </div>
      
      <div style="height:12px"></div>
      
      <label>Duration (Minutes)</label>
      <input type="number" name="duration" id="edit_duration" class="input" min="60" required>
      <div style="font-size:11px;color:var(--muted)">Minimum of 60 minutes required.</div>

      <div style="height:12px"></div>
      <label>External Meeting Link (Optional)</label>
      <input class="input" name="external_link" id="edit_external_link" placeholder="e.g. https://meet.google.com/xyz-abc">
      <div style="font-size:11px;color:var(--muted)">If set, auto-close and timer features will be disabled.</div>
      
      <div style="height:20px"></div>
      
      <button class="btn primary" type="submit" style="width:100%">Update Session</button>
    </form>
  </div>
</div>

<script>
function openEdit(data) {
  document.getElementById('edit_id').value = data.id;
  document.getElementById('edit_date').value = data.date;
  document.getElementById('edit_time').value = data.time;
  document.getElementById('edit_duration').value = data.duration;
  document.getElementById('edit_external_link').value = data.external_link;
  document.getElementById('editModal').style.display='block';
}

function showQR(url, name) {
    if(url === '#') {
        alert("Invalid link. Please check if the session is configured correctly.");
        return;
    }
    const qrUrl = `https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=${encodeURIComponent(url)}`;
    document.getElementById('qrImage').src = qrUrl;
    document.getElementById('qrName').innerText = name + "'s Join Link";
    document.getElementById('qrModal').style.display = 'block';
}
</script>

<style>
.modal { display:none; position:fixed; z-index:999; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.6); backdrop-filter:blur(4px); }
.modal-content { background-color:#1e293b; margin:10% auto; padding:20px; border:1px solid #334155; border-radius:12px; box-shadow:0 10px 25px rgba(0,0,0,0.5); }
.grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
