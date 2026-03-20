<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Dashboard';
$GLOBALS['page_subtitle'] = 'Overview & quick actions';

$totalMarriages = (int)db_scalar($conn, "SELECT COUNT(*) FROM marriages");
$pending = (int)db_scalar($conn, "SELECT COUNT(*) FROM marriages WHERE status='PENDING'");
$invoicesUnpaid = (int)db_scalar($conn, "SELECT COUNT(*) FROM invoices WHERE status IN ('UNPAID','PARTIAL')");
$outboxQueued = (int)db_scalar($conn, "SELECT COUNT(*) FROM notifications WHERE status='QUEUED'");

$recentStmt = db_prepare($conn, "SELECT m.id, m.reg_no, m.groom_name, m.bride_name, m.status, m.created_at,
  i.invoice_no, i.status AS inv_status, i.total
  FROM marriages m
  LEFT JOIN invoices i ON i.marriage_id = m.id
  ORDER BY m.id DESC LIMIT 10");
$recent = db_fetch_all($recentStmt);
$recentStmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<?php if (($user['role'] ?? '') === 'ADMIN'): ?>
  <div class="card" style="margin-top:12px">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
      <div>
        <div style="font-weight:700">System Logs</div>
        <div style="color:var(--muted);font-size:13px">View recent errors and database issues (Admin only).</div>
      </div>
      <a class="btn" href="logs.php">Open Logs</a>
    </div>
  </div>
<?php endif; ?>



<div class="grid grid-3">
  <div class="card">
    <h3>Total Registrations</h3>
    <div class="kpi">
      <div class="num"><?= e($totalMarriages) ?></div>
      <div class="meta">All time</div>
    </div>
  </div>

  <div class="card">
    <h3>Pending Approvals</h3>
    <div class="kpi">
      <div class="num"><?= e($pending) ?></div>
      <div class="meta">Needs action</div>
    </div>
  </div>

  <div class="card">
    <h3>Invoices Outstanding</h3>
    <div class="kpi">
      <div class="num"><?= e($invoicesUnpaid) ?></div>
      <div class="meta">Unpaid/Partial</div>
    </div>
  </div>
</div>

<div style="height:14px"></div>

<div class="grid grid-2">
  <div class="card">
    <h3>Quick Actions</h3>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a class="btn primary" href="marriage_new.php">+ New Signing</a>
      <a class="btn" href="invoices.php">View Invoices</a>
      <a class="btn" href="notifications.php">Outbox <span class="badge info"><?= e($outboxQueued) ?></span></a>
      <a class="btn" href="verify.php">Verify Record</a>
    </div>
    <div class="hr"></div>
    <div style="color:var(--muted);font-size:12px">
      Recommended: update organization name, fees, and BASE_URL in <code>config/app.php</code>.
    </div>
  </div>

  <div class="card">
    <h3>System Status</h3>
    <div class="grid" style="gap:10px">
      <div class="alert ok">✅ Database connected</div>
      <div class="alert <?= (NOTIFY_PROVIDER === 'twilio') ? 'ok' : 'warn' ?>">
        <?= (NOTIFY_PROVIDER === 'twilio') ? '✅ Twilio sending enabled' : 'ℹ️ Notifications are queued for manual sending (Outbox)' ?>
      </div>
    </div>
  </div>
</div>

<div style="height:14px"></div>

<div class="card">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
    <h3 style="margin:0">Recent Registrations</h3>
    <a class="btn small" href="marriages.php">View all</a>
  </div>
  <div style="height:10px"></div>
  <table class="table">
    <thead>
      <tr>
        <th>Reg No</th>
        <th>Couple</th>
        <th>Status</th>
        <th>Invoice</th>
        <th>Total (<?= e(CURRENCY) ?>)</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$recent): ?>
        <tr><td colspan="6" style="color:var(--muted)">No records yet. Create your first registration.</td></tr>
      <?php endif; ?>
      <?php foreach($recent as $r): ?>
        <tr>
          <td><b><?= e($r['reg_no']) ?></b><div style="color:var(--muted);font-size:12px"><?= e(date('d/m/y', strtotime($r['created_at']))) ?></div></td>
          <td><?= e($r['groom_name']) ?> <span style="color:var(--muted)"> &amp; </span> <?= e($r['bride_name']) ?></td>
          <td>
            <?php
              $cls = ($r['status']==='PENDING') ? 'warn' : (($r['status']==='ISSUED') ? 'ok' : 'info');
            ?>
            <span class="badge <?= e($cls) ?>"><?= e($r['status']) ?></span>
          </td>
          <td><?= e($r['invoice_no'] ?? '-') ?> <span class="badge info"><?= e($r['inv_status'] ?? '-') ?></span></td>
          <td><?= e(money($r['total'] ?? 0)) ?></td>
          <td class="actions">
            <a class="btn small" href="marriage_view.php?id=<?= (int)$r['id'] ?>">Open</a>
            <?php if (($r['invoice_no'] ?? null)): ?>
              <a class="btn small" href="invoice_view.php?no=<?= e($r['invoice_no']) ?>">Invoice</a>
            <?php endif; ?>
            <a class="btn small" href="certificate.php?id=<?= (int)$r['id'] ?>">Certificate</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
