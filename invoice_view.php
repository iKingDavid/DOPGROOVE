<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$no = trim($_GET['no'] ?? '');
if ($no === '') die('Invoice no required');

$invStmt = db_prepare($conn, "SELECT i.*, m.id AS marriage_id, m.reg_no, m.groom_name, m.bride_name, m.groom_phone, m.bride_phone
  FROM invoices i
  JOIN marriages m ON m.id=i.marriage_id
  WHERE i.invoice_no=? LIMIT 1", "s", [$no]);
$inv = db_fetch_one($invStmt);
$invStmt->close();
if (!$inv) { http_response_code(404); die("Invoice not found"); }

$invoice_id = (int)$inv['id'];

function load_items($conn, $invoice_id){
  $st = db_prepare($conn, "SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id ASC", "i", [$invoice_id]);
  $items = db_fetch_all($st);
  $st->close();
  return $items;
}
function load_payments($conn, $invoice_id){
  $st = db_prepare($conn, "SELECT p.*, r.receipt_no FROM payments p
    LEFT JOIN receipts r ON r.payment_id=p.id
    WHERE p.invoice_id=? ORDER BY p.id DESC", "i", [$invoice_id]);
  $rows = db_fetch_all($st);
  $st->close();
  return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_item') {
      $desc = trim($_POST['description'] ?? '');
      $qty = (float)($_POST['qty'] ?? 1);
      $unit = (float)($_POST['unit_price'] ?? 0);
      if ($desc === '') throw new Exception("Description is required.");
      if ($qty <= 0) throw new Exception("Qty must be > 0.");
      if ($unit < 0) throw new Exception("Unit price must be >= 0.");
      db_prepare($conn, "INSERT INTO invoice_items (invoice_id, description, qty, unit_price, created_at) VALUES (?,?,?,?,?)",
        "isdds", [$invoice_id, $desc, $qty, $unit, now()])->close();
      invoice_recalc($conn, $invoice_id);
      flash_set('ok', 'Item added.');
      header("Location: invoice_view.php?no=" . urlencode($no)); exit;
    }

    if ($action === 'del_item') {
      $item_id = (int)($_POST['item_id'] ?? 0);
      db_prepare($conn, "DELETE FROM invoice_items WHERE id=? AND invoice_id=?", "ii", [$item_id, $invoice_id])->close();
      invoice_recalc($conn, $invoice_id);
      flash_set('ok', 'Item removed.');
      header("Location: invoice_view.php?no=" . urlencode($no)); exit;
    }

    if ($action === 'add_payment') {
      $amount = (float)($_POST['amount'] ?? 0);
      $method = $_POST['method'] ?? 'CASH';
      $ref = trim($_POST['reference'] ?? '');
      if ($amount <= 0) throw new Exception("Amount must be > 0.");
      if (!in_array($method, ['CASH','MOMO','CARD','BANK'], true)) $method='CASH';

      $st = db_prepare($conn, "INSERT INTO payments (invoice_id, amount, method, reference, paid_at, recorded_by) VALUES (?,?,?,?,?,?)",
        "idsssi", [$invoice_id, $amount, $method, $ref, now(), (int)(current_user()['id'] ?? 0)]);
      $payment_id = $st->insert_id;
      $st->close();

      $receipt_no = next_code($conn, 'receipts', 'receipt_no', 'RCT');
      db_prepare($conn, "INSERT INTO receipts (receipt_no, payment_id, created_at) VALUES (?,?,?)", "sis", [$receipt_no, $payment_id, now()])->close();

      
      // Audit payment recorded
      $uname = (string)(current_user()['username'] ?? '');
      $invNo = (string)($inv['invoice_no'] ?? $no);
      $detail = "Invoice {$invNo}: payment {$amount} via {$method}" . ($ref ? " (ref: {$ref})" : "") . " | Receipt {$receipt_no} | by {$uname}";
      audit_log($conn, 'PAYMENT_RECORDED', 'invoices', (int)$invoice_id, $detail);
$calc = invoice_recalc($conn, $invoice_id);

      // Queue receipt message
      $link = base_url() . "/receipt_view.php?no=" . urlencode($receipt_no);
      $msg = "Payment received for invoice $no. Receipt $receipt_no amount " . CURRENCY . " " . money($amount) . ". View: $link";
      if ($inv['groom_phone']) notif_queue($conn, $inv['groom_phone'], 'WHATSAPP', $msg, 'none');
      if ($inv['bride_phone'] && $inv['bride_phone'] !== $inv['groom_phone']) notif_queue($conn, $inv['bride_phone'], 'WHATSAPP', $msg, 'none');

      flash_set('ok', 'Payment recorded and receipt generated.');
      header("Location: invoice_view.php?no=" . urlencode($no)); exit;
    }

    if ($action === 'send_invoice') {
      $to = trim($_POST['to_phone'] ?? '');
      $channel = $_POST['channel'] ?? 'WHATSAPP';
      if ($to === '') throw new Exception("Phone number is required.");
      if (!in_array($channel, ['SMS','WHATSAPP'], true)) $channel = 'WHATSAPP';

      $linkInv = base_url() . "/invoice_view.php?no=" . urlencode($no);
      $msg = "Invoice $no for registration " . $inv['reg_no'] . " total " . CURRENCY . " " . money($inv['total']) . ". View: $linkInv";

      if (NOTIFY_PROVIDER === 'twilio') {
        $norm = normalize_e164_gh($to);
        if ($norm === '') throw new Exception('Invalid phone number.');
        $twTo = ($channel === 'WHATSAPP') ? ('whatsapp:' . $norm) : $norm;
        $res = twilio_send($twTo, $msg, $channel);
        if ($res['ok']) {
          notif_queue($conn, $to, $channel, $msg, 'twilio', $res['response'] ?? null, 'SENT');
          flash_set('ok', 'Sent via Twilio.');
        } else {
          notif_queue($conn, $to, $channel, $msg, 'twilio', $res['error'] ?? null, 'FAILED');
          flash_set('warn', 'Twilio send failed. Saved in Outbox as FAILED.');
        }
      } else {
        notif_queue($conn, $to, $channel, $msg, 'none');
        flash_set('ok', 'Queued in Outbox for manual sending.');
      }
      header("Location: invoice_view.php?no=" . urlencode($no)); exit;
    }

  } catch (Throwable $e) {
    flash_set('danger', $e->getMessage());
    header("Location: invoice_view.php?no=" . urlencode($no)); exit;
  }
}

$items = load_items($conn, $invoice_id);
$payments = load_payments($conn, $invoice_id);
$calc = invoice_recalc($conn, $invoice_id);

// refresh invoice totals from DB
$invStmt2 = db_prepare($conn, "SELECT * FROM invoices WHERE id=? LIMIT 1", "i", [$invoice_id]);
$inv2 = db_fetch_one($invStmt2);
$invStmt2->close();
if ($inv2) { $inv['subtotal']=$inv2['subtotal']; $inv['tax']=$inv2['tax']; $inv['total']=$inv2['total']; $inv['status']=$inv2['status']; }

$GLOBALS['page_title'] = 'Invoice';
$GLOBALS['page_subtitle'] = $inv['invoice_no'] . ' • ' . $inv['status'];

require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-2">
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
      <div>
        <h3 style="margin:0"><?= e($inv['invoice_no']) ?></h3>
        <div style="color:var(--muted);font-size:12px">Registration: <a href="marriage_view.php?id=<?= (int)$inv['marriage_id'] ?>"><?= e($inv['reg_no']) ?></a></div>
      </div>
      <?php
        $cls = ($inv['status']==='PAID')?'ok':(($inv['status']==='PARTIAL')?'warn':(($inv['status']==='VOID')?'danger':'info'));
      ?>
      <span class="badge <?= e($cls) ?>"><?= e($inv['status']) ?></span>
    </div>

    <div class="hr"></div>

    <div style="display:flex;gap:10px;flex-wrap:wrap" class="no-print">
      <a class="btn primary" href="invoice_print.php?no=<?= e($inv['invoice_no']) ?>">Print / Save as PDF</a>
      <a class="btn" href="receipts.php?invoice=<?= e($inv['invoice_no']) ?>">View receipts</a>
    </div>

    <div style="height:12px"></div>

    <div class="grid grid-2">
      <div>
        <div style="color:var(--muted);font-size:12px">Billed to</div>
        <div style="font-weight:700"><?= e($inv['groom_name']) ?> &amp; <?= e($inv['bride_name']) ?></div>
      </div>
      <div>
        <div style="color:var(--muted);font-size:12px">Created</div>
        <div><?= e(date('d/m/y, H:i', strtotime($inv['created_at']))) ?></div>
      </div>
    </div>

    <div style="height:12px"></div>

    <table class="table">
      <thead>
        <tr>
          <th>Description</th>
          <th style="text-align:right">Qty</th>
          <th style="text-align:right">Unit</th>
          <th style="text-align:right">Amount</th>
          <th class="actions no-print"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($items as $it): ?>
          <tr>
            <td><?= e($it['description']) ?></td>
            <td style="text-align:right"><?= e($it['qty']) ?></td>
            <td style="text-align:right"><?= e(money($it['unit_price'])) ?></td>
            <td style="text-align:right"><?= e(money((float)$it['qty']*(float)$it['unit_price'])) ?></td>
            <td class="actions no-print">
              <form method="post" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="del_item">
                <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                <button class="btn small danger" type="submit" data-confirm="Remove this item?">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?>
          <tr><td colspan="5" style="color:var(--muted)">No items.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <div style="height:12px"></div>

    <div class="grid grid-2">
      <div></div>
      <div class="card" style="background:rgba(0,0,0,.05)">
        <div style="display:flex;justify-content:space-between"><span style="color:var(--muted)">Subtotal</span><b><?= e(CURRENCY) ?> <?= e(money($inv['subtotal'])) ?></b></div>
        <div style="display:flex;justify-content:space-between"><span style="color:var(--muted)">Tax</span><b><?= e(CURRENCY) ?> <?= e(money($inv['tax'])) ?></b></div>
        <div class="hr"></div>
        <div style="display:flex;justify-content:space-between;font-size:16px"><span>Total</span><b><?= e(CURRENCY) ?> <?= e(money($inv['total'])) ?></b></div>
        <div style="display:flex;justify-content:space-between;color:var(--muted);margin-top:6px"><span>Paid</span><b><?= e(CURRENCY) ?> <?= e(money($calc['paid'])) ?></b></div>
        <div style="display:flex;justify-content:space-between;color:var(--muted)"><span>Balance</span><b><?= e(CURRENCY) ?> <?= e(money(max(0, (float)$inv['total']-(float)$calc['paid']))) ?></b></div>
      </div>
    </div>
  </div>

  <div class="grid" style="gap:12px">
    <div class="card">
      <h3>Add invoice item</h3>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_item">
        <label>Description</label>
        <input class="input" name="description" placeholder="e.g. Affidavit fee" required>
        <div style="height:10px"></div>
        <div class="form-row">
          <div>
            <label>Qty</label>
            <input class="input" type="number" step="0.01" name="qty" value="1" required>
          </div>
          <div>
            <label>Unit price (<?= e(CURRENCY) ?>)</label>
            <input class="input" type="number" step="0.01" name="unit_price" value="0" required>
          </div>
        </div>
        <div style="height:12px"></div>
        <button class="btn primary" type="submit">Add item</button>
      </form>
    </div>

    <div class="card">
      <h3>Record payment (auto receipt)</h3>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_payment">
        <div class="form-row">
          <div>
            <label>Amount (<?= e(CURRENCY) ?>)</label>
            <input class="input" type="number" step="0.01" name="amount" required>
          </div>
          <div>
            <label>Method</label>
            <select class="input" name="method">
              <option>CASH</option>
              <option>MOMO</option>
              <option>CARD</option>
              <option>BANK</option>
            </select>
          </div>
        </div>
        <div style="height:10px"></div>
        <label>Reference (optional)</label>
        <input class="input" name="reference" placeholder="e.g. MoMo txn id / teller no">
        <div style="height:12px"></div>
        <button class="btn primary" type="submit">Save payment + generate receipt</button>
      </form>
    </div>

    <div class="card">
      <h3>Payments</h3>
      <?php if (!$payments): ?>
        <div style="color:var(--muted);font-size:13px">No payments yet.</div>
      <?php else: ?>
        <table class="table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Amount</th>
              <th>Method</th>
              <th>Receipt</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($payments as $p): ?>
              <tr>
                <td><?= e(date('d/m/y, H:i', strtotime($p['paid_at']))) ?></td>
                <td><?= e(CURRENCY) ?> <?= e(money($p['amount'])) ?></td>
                <td><?= e($p['method']) ?></td>
                <td>
                  <?php if ($p['receipt_no']): ?>
                    <a class="btn small" href="receipt_view.php?no=<?= e($p['receipt_no']) ?>">Open</a>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div class="card">
      <h3>Send invoice message</h3>
      <div style="color:var(--muted);font-size:12px;margin-bottom:10px">
        If Twilio is disabled, this will queue the message in Outbox for manual sending.
      </div>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="send_invoice">
        <div class="form-row">
          <div>
            <label>To phone</label>
            <input class="input" name="to_phone" placeholder="+233..." value="<?= e($inv['groom_phone'] ?: '') ?>">
          </div>
          <div>
            <label>Channel</label>
            <select class="input" name="channel">
              <option value="WHATSAPP" selected>WhatsApp</option>
            </select>
            <div style="color:var(--muted);font-size:12px;margin-top:6px">SMS disabled for now. Messages will be queued to Outbox with an “Open WhatsApp” button.</div>
          </div>
        </div>
        <div style="height:12px"></div>
        <button class="btn" type="submit">Send / Queue</button>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
