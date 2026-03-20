<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$type = $_GET['type'] ?? '';
$allowed = ['marriages.csv','invoices.csv','receipts.csv'];
if (!in_array($type, $allowed, true)) { http_response_code(400); die('Invalid export type'); }

function out_csv($filename, $header, $rows){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  $out = fopen('php://output', 'w');
  fputcsv($out, $header);
  foreach($rows as $r){
    fputcsv($out, $r);
  }
  fclose($out);
  exit;
}

if ($type === 'marriages.csv') {
  $st = db_prepare($conn, "SELECT reg_no, gcr_number, notice_number, status, groom_name, groom_phone, bride_name, bride_phone, marriage_date, venue, officiant, created_at FROM marriages ORDER BY id DESC LIMIT 5000");
  $rows = db_fetch_all($st); $st->close();
  $data = [];
  foreach($rows as $r){
    $data[] = [$r['reg_no'],$r['gcr_number'],$r['notice_number'],$r['status'],$r['groom_name'],$r['groom_phone'],$r['bride_name'],$r['bride_phone'],$r['marriage_date'],$r['venue'],$r['officiant'],$r['created_at']];
  }
  out_csv('marriages_' . date('Ymd_His') . '.csv', ['reg_no','gcr_number','notice_number','status','groom_name','groom_phone','bride_name','bride_phone','marriage_date','venue','officiant','created_at'], $data);
}

if ($type === 'invoices.csv') {
  $st = db_prepare($conn, "SELECT i.invoice_no, i.status, i.total, i.created_at, m.reg_no, m.groom_name, m.bride_name,
    (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id=i.id) AS paid
    FROM invoices i JOIN marriages m ON m.id=i.marriage_id ORDER BY i.id DESC LIMIT 5000");
  $rows = db_fetch_all($st); $st->close();
  $data = [];
  foreach($rows as $r){
    $data[] = [$r['invoice_no'],$r['status'],$r['total'],$r['paid'],$r['reg_no'],$r['groom_name'],$r['bride_name'],$r['created_at']];
  }
  out_csv('invoices_' . date('Ymd_His') . '.csv', ['invoice_no','status','total','paid','reg_no','groom_name','bride_name','created_at'], $data);
}

if ($type === 'receipts.csv') {
  $st = db_prepare($conn, "SELECT r.receipt_no, r.created_at AS receipt_created, p.amount, p.method, p.reference, p.paid_at, i.invoice_no, m.reg_no, m.groom_name, m.bride_name
    FROM receipts r
    JOIN payments p ON p.id=r.payment_id
    JOIN invoices i ON i.id=p.invoice_id
    JOIN marriages m ON m.id=i.marriage_id
    ORDER BY r.id DESC LIMIT 5000");
  $rows = db_fetch_all($st); $st->close();
  $data = [];
  foreach($rows as $r){
    $data[] = [$r['receipt_no'],$r['invoice_no'],$r['reg_no'],$r['groom_name'],$r['bride_name'],$r['amount'],$r['method'],$r['reference'],$r['paid_at'],$r['receipt_created']];
  }
  out_csv('receipts_' . date('Ymd_His') . '.csv', ['receipt_no','invoice_no','reg_no','groom_name','bride_name','amount','method','reference','paid_at','created_at'], $data);
}

