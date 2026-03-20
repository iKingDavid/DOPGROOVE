<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$GLOBALS['page_title'] = 'Backup';
$GLOBALS['page_subtitle'] = 'Export data (recommended daily/weekly)';

require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-2">
  <div class="card">
    <h3>Quick exports</h3>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a class="btn" href="export.php?type=marriages.csv">Registrations CSV</a>
      <a class="btn" href="export.php?type=invoices.csv">Invoices CSV</a>
      <a class="btn" href="export.php?type=receipts.csv">Receipts CSV</a>
      <a class="btn primary" href="backup_download.php">Download SQL data dump</a>
    </div>
    <div class="hr"></div>
    <div style="color:var(--muted);font-size:12px">
      The SQL dump includes table data only.
    </div>
  </div>

  <div class="card">
    <h3>Best practice</h3>
    <div class="alert info">
      For full backups, <b>Contact software Dev Ops on +233244791200</b>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
