<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Verify';
$GLOBALS['page_subtitle'] = 'Check a registration number';

$reg = trim($_GET['reg'] ?? '');
$rec = null;
$type = 'REGISTRY'; // 'REGISTRY' or 'APP' (Appointment)

if ($reg !== '') {
  // Check Marriages
  $st = db_prepare($conn, "SELECT id, reg_no, status, groom_name, bride_name, marriage_date, venue, created_at FROM marriages WHERE reg_no=? LIMIT 1", "s", [$reg]);
  $rec = db_fetch_one($st);
  $st->close();
  
  if (!$rec) {
      // Check Bookings (by ID or Phone)
      $type = 'APP';
      $sql = "SELECT * FROM bookings WHERE id = ? OR client_phone = ? OR client_email = ? LIMIT 1";
      // Try ID if numeric
      $id = is_numeric($reg) ? $reg : 0;
      $st = db_prepare($conn, $sql, "iss", [$id, $reg, $reg]);
      $rec = db_fetch_one($st);
      $st->close();
  }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:1;min-width:260px">
      <label>Verify Number</label>
      <input class="input" name="reg" value="<?= e($reg) ?>" placeholder="Ref ID, Phone, Email, or REG No..." required>
    </div>
    <div>
      <button class="btn primary" type="submit">Verify</button>
    </div>
  </form>
</div>

<div style="height:12px"></div>

<?php if ($reg !== '' && !$rec): ?>
  <div class="alert danger">No record found for <b><?= e($reg) ?></b>.</div>
<?php endif; ?>

<?php if ($rec && $type === 'REGISTRY'): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
      <div>
        <h3 style="margin:0"><?= e($rec['reg_no']) ?></h3>
        <div style="color:var(--muted);font-size:12px">Registration Record</div>
      </div>
      <?php $cls = ($rec['status']==='PENDING')?'warn':(($rec['status']==='ISSUED')?'ok':'info'); ?>
      <span class="badge <?= e($cls) ?>"><?= e($rec['status']) ?></span>
    </div>

    <div class="hr"></div>

    <div class="grid grid-2">
      <div>
        <div style="color:var(--muted);font-size:12px">Couple</div>
        <div style="font-weight:800"><?= e($rec['groom_name']) ?> &amp; <?= e($rec['bride_name']) ?></div>
      </div>
      <div>
        <div style="color:var(--muted);font-size:12px">Marriage date</div>
        <div><?= e($rec['marriage_date'] ? date('d/m/Y', strtotime($rec['marriage_date'])) : '-') ?></div>
      </div>
    </div>
    <div class="hr"></div>
    <a class="btn" href="marriages.php?q=<?= e(urlencode($rec['reg_no'])) ?>">Open Record</a>
  </div>
<?php elseif ($rec && $type === 'APP'): ?>
   <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
      <div>
        <h3 style="margin:0">Appointment #<?= e($rec['id']) ?></h3>
        <div style="color:var(--muted);font-size:12px"><?= e($rec['type']) ?></div>
      </div>
      <?php 
        $st = $rec['status'];
        $cls = 'info';
        if($st==='CONFIRMED') $cls='ok';
        if($st==='CANCELLED') $cls='danger';
      ?>
      <span class="badge <?= e($cls) ?>"><?= e($st) ?></span>
    </div>

    <div class="hr"></div>

    <div class="grid grid-2">
      <div>
        <div style="color:var(--muted);font-size:12px">Client</div>
        <div style="font-weight:800"><?= e($rec['client_names']) ?></div>
        <div><?= e($rec['client_phone']) ?></div>
      </div>
      <div>
        <div style="color:var(--muted);font-size:12px">Scheduled For</div>
        <div style="font-size:18px;font-weight:700"><?= date('h:i A', strtotime($rec['booking_time'])) ?></div>
        <div><?= date('D, d M Y', strtotime($rec['booking_date'])) ?></div>
      </div>
    </div>
    
    <div class="hr"></div>
    <form method="post" action="online_bookings.php">
        <input type="hidden" name="booking_id" value="<?= $rec['id'] ?>">
        <?php if($st==='PENDING'): ?>
            <button name="action" value="CONFIRM" class="btn primary">Confirm</button>
            <button name="action" value="CANCEL" class="btn danger">Reject</button>
        <?php else: ?>
             <div style="font-size:12px;color:var(--muted)">Verified by Staff</div>
        <?php endif; ?>
    </form>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
