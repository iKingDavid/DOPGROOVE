<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Receipts';
$GLOBALS['page_subtitle'] = 'Auto-generated for every payment';

$invoiceFilter = trim($_GET['invoice'] ?? '');
$q = trim($_GET['q'] ?? '');

$where = "1=1";
$params = [];
$types = "";

if ($q !== '') {
  $where .= " AND (r.receipt_no LIKE ? OR i.invoice_no LIKE ? OR m.reg_no LIKE ? OR m.groom_name LIKE ? OR m.bride_name LIKE ?)";
  $like = "%$q%";
  $params = array_merge($params, [$like,$like,$like,$like,$like]);
  $types .= "sssss";
}
if ($invoiceFilter !== '') {
  $where .= " AND i.invoice_no = ?";
  $params[] = $invoiceFilter;
  $types .= "s";
}

$sql = "SELECT r.receipt_no, r.created_at, p.amount, p.method, p.paid_at, i.invoice_no, m.reg_no, m.groom_name, m.bride_name
  FROM receipts r
  JOIN payments p ON p.id=r.payment_id
  JOIN invoices i ON i.id=p.invoice_id
  JOIN marriages m ON m.id=i.marriage_id
  WHERE $where
  ORDER BY r.id DESC LIMIT 400";
$stmt = db_prepare($conn, $sql, $types, $params);
$rows = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:1;min-width:240px">
      <label>Search</label>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Receipt no, invoice, reg no, names...">
    </div>
    <div style="width:220px">
      <label>Invoice filter (optional)</label>
      <input class="input" name="invoice" value="<?= e($invoiceFilter) ?>" placeholder="INV-YYYY-000001">
    </div>
    <div>
      <button class="btn primary" type="submit">Search</button>
      <a class="btn small" href="export.php?type=receipts.csv">Export CSV</a>
    </div>
  </form>
</div>

<div style="height:12px"></div>

<div class="card">
  <h3 style="margin:0">Results (<?= e(count($rows)) ?>)</h3>
  <div style="height:10px"></div>
  <table class="table">
    <thead>
      <tr>
        <th>Receipt</th>
        <th>Invoice</th>
        <th>Registration</th>
        <th>Couple</th>
        <th>Amount</th>
        <th>Method</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="7" style="color:var(--muted)">No receipts found.</td></tr>
      <?php endif; ?>
      <?php foreach($rows as $r): ?>
        <tr>
          <td><b><?= e($r['receipt_no']) ?></b><div style="color:var(--muted);font-size:12px"><?= e(date('d/m/y', strtotime($r['paid_at']))) ?></div></td>
          <td><?= e($r['invoice_no']) ?></td>
          <td><?= e($r['reg_no']) ?></td>
          <td><?= e($r['groom_name']) ?> <span style="color:var(--muted)">&amp;</span> <?= e($r['bride_name']) ?></td>
          <td><?= e(CURRENCY) ?> <?= e(money($r['amount'])) ?></td>
          <td><?= e($r['method']) ?></td>
          <td class="actions">
            <a class="btn small" href="receipt_view.php?no=<?= e($r['receipt_no']) ?>">Open</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
