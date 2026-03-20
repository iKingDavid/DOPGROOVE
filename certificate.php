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
if ($recType !== 'SIGNING') {
  flash_set('err', 'Certificate is only available for Signing records.');
  header('Location: marriage_view.php?id=' . $id);
  exit;
}

$GLOBALS['page_title'] = 'Certificate';
$GLOBALS['page_subtitle'] = certificate_no($m['reg_no']);

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="print-only" style="margin-bottom:12px;font-size:12px">
    <?= e(ORG_NAME) ?> • <?= e(ORG_ADDRESS) ?> • <?= e(ORG_PHONE) ?>
  </div>

  <div style="text-align:center">
    <div style="font-size:22px;font-weight:800;letter-spacing:.5px">MARRIAGE CERTIFICATE</div>
    <div style="color:#444;margin-top:6px" class="print-only">Official Copy</div>
  </div>

  <div class="hr"></div>

  <div class="grid grid-2">
    <div>
      <div style="color:var(--muted);font-size:12px">Licence Number</div>
      <div style="font-size:18px;font-weight:800"><?= e(certificate_no($m['reg_no'])) ?></div>
      <div style="height:8px"></div>
      <div style="color:var(--muted);font-size:12px">Registration No.</div>
      <div style="font-size:14px;font-weight:700"><?= e($m['reg_no']) ?></div>
    </div>
    <div>
      <div style="color:var(--muted);font-size:12px">Status</div>
      <div style="font-size:14px;font-weight:700"><?= e($m['status']) ?></div>
    </div>
  </div>

  <div style="height:14px"></div>

  <div class="card" style="background:rgba(0,0,0,.05)">
    <div style="font-size:14px;line-height:1.7">
      This is to certify that <b><?= e($m['groom_name']) ?></b> and <b><?= e($m['bride_name']) ?></b>
      were lawfully joined in matrimony on <b><?= e($m['marriage_date'] ? date('d/m/y', strtotime($m['marriage_date'])) : '____________') ?></b>
      at <b><?= e($m['venue'] ?: '____________') ?></b>.
    </div>
    <div style="margin-top:12px;color:var(--muted);font-size:12px">
      Officiant: <?= e($m['officiant'] ?: '-') ?>
    </div>
  </div>

  <div style="height:16px"></div>

  <div class="grid grid-2">
    <div>
      <div style="color:var(--muted);font-size:12px">Witness 1</div>
      <div><?= e($m['witness1_name'] ?: '____________________') ?></div>
    </div>
    <div>
      <div style="color:var(--muted);font-size:12px">Witness 2</div>
      <div><?= e($m['witness2_name'] ?: '____________________') ?></div>
    </div>
  </div>

  <div style="height:24px"></div>

  <div class="grid grid-2">
    <div>
      <div style="color:var(--muted);font-size:12px">Registrar Signature</div>
      <div style="margin-top:22px;border-bottom:1px solid var(--line)"></div>
    </div>
    <div>
      <div style="color:var(--muted);font-size:12px">Official Stamp</div>
      <div style="margin-top:22px;border:1px dashed var(--line);height:60px;border-radius:12px"></div>
    </div>
  </div>

  <div class="hr"></div>

  <div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn primary" onclick="window.print()">Print / Save as PDF</button>
    <a class="btn" href="marriage_view.php?id=<?= (int)$m['id'] ?>">Back</a>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
