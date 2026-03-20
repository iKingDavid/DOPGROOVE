<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$GLOBALS['page_title'] = 'Invoices';
$GLOBALS['page_subtitle'] = 'Track payments and generate receipts';

$q = trim($_GET['q'] ?? '');
$st = $_GET['status'] ?? 'ALL';

$where = "1=1";
$params = [];
$types = "";

if ($q !== "") {
  $where .= " AND (i.invoice_no LIKE ? OR m.reg_no LIKE ? OR m.groom_name LIKE ? OR m.bride_name LIKE ?)";
  $like = "%$q%";
  $params = array_merge($params, [$like,$like,$like,$like]);
  $types .= "ssss";
}
if (in_array($st, ['UNPAID','PARTIAL','PAID','VOID'], true)) {
  $where .= " AND i.status = ?";
  $params[] = $st;
  $types .= "s";
}

$sql = "SELECT i.invoice_no, i.status, i.total, i.created_at, m.reg_no, m.groom_name, m.bride_name,
  (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id=i.id) AS paid
  FROM invoices i
  JOIN marriages m ON m.id=i.marriage_id
  WHERE $where
  ORDER BY i.id DESC LIMIT 300";
$stmt = db_prepare($conn, $sql, $types, $params);
$rows = db_fetch_all($stmt);
$stmt->close();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:1;min-width:240px">
      <label>Search</label>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Invoice no, reg no, couple...">
    </div>
    <div style="width:220px">
      <label>Status</label>
      <select name="status" class="input">
        <?php foreach(['ALL','UNPAID','PARTIAL','PAID','VOID'] as $opt): ?>
          <option value="<?= e($opt) ?>" <?= ($st===$opt)?'selected':'' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button class="btn primary" type="submit">Search</button>
    </div>
  </form>
</div>

<div style="height:12px"></div>

<div class="card">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
    <h3 style="margin:0">Results (<?= e(count($rows)) ?>)</h3>
    <a class="btn small" href="export.php?type=invoices.csv">Export CSV</a>
  </div>
  <div style="height:10px"></div>

  <table class="table">
    <thead>
      <tr>
        <th>Invoice</th>
        <th>Registration</th>
        <th>Couple</th>
        <th>Status</th>
        <th>Total</th>
        <th>Paid</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="7" style="color:var(--muted)">No matching invoices.</td></tr>
      <?php endif; ?>
      <?php foreach($rows as $r): ?>
        <tr>
          <td><b><?= e($r['invoice_no']) ?></b><div style="color:var(--muted);font-size:12px"><?= e(date('d/m/y', strtotime($r['created_at']))) ?></div></td>
          <td><?= e($r['reg_no']) ?></td>
          <td><?= e($r['groom_name']) ?> <span style="color:var(--muted)">&amp;</span> <?= e($r['bride_name']) ?></td>
          <td>
            <?php
              $cls = ($r['status']==='PAID')?'ok':(($r['status']==='PARTIAL')?'warn':(($r['status']==='VOID')?'danger':'info'));
            ?>
            <span class="badge <?= e($cls) ?>"><?= e($r['status']) ?></span>
          </td>
          <td><?= e(CURRENCY) ?> <?= e(money($r['total'])) ?></td>
          <td><?= e(CURRENCY) ?> <?= e(money($r['paid'])) ?></td>
          <td class="actions">
            <a class="btn small" href="invoice_view.php?no=<?= e($r['invoice_no']) ?>">Open</a>
            <a class="btn small" href="invoice_print.php?no=<?= e($r['invoice_no']) ?>">Print</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
