<?php 
require_once __DIR__ . '/includes/public_header.php'; 

$id = $_GET['id'] ?? 0;
// Fetch registration
$stmt = $conn->prepare("SELECT * FROM pending_registrations WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$reg = $stmt->get_result()->fetch_assoc();

if (!$reg) {
    echo "<div class='container'><div class='alert danger'>Registration not found.</div></div>";
    require_once __DIR__ . '/includes/public_footer.php';
    exit;
}

$type = $reg['registration_type'] ?? 'ORDINANCE';
$venue = $reg['preferred_venue'] ?? null;

// Base Fee
if ($type === 'CUSTOMARY') {
    $base_fee = defined('FEE_CUSTOMARY_REGISTRATION') ? FEE_CUSTOMARY_REGISTRATION : 100.00;
} else {
    $base_fee = defined('FEE_ORDINANCE_REGISTRATION') ? FEE_ORDINANCE_REGISTRATION : 100.00;
}

// Venue Fee (Ordinance Only)
$venue_fee = 0.00;
if ($type === 'ORDINANCE') {
    if ($venue === 'REGISTRY') {
        $venue_fee = defined('FEE_ORD_VENUE_REGISTRY') ? FEE_ORD_VENUE_REGISTRY : 140.00;
    } elseif ($venue === 'CHURCH') {
        $venue_fee = defined('FEE_ORD_VENUE_CHURCH') ? FEE_ORD_VENUE_CHURCH : 40.00; // Example church signing fee
    }
}

// Service Charge
$service_charge = defined('FEE_SERVICE_CHARGE') ? FEE_SERVICE_CHARGE : 20.00;

// Total
$amount = $base_fee + $venue_fee + $service_charge;
?>
<div class="container">
  <div class="public-form-card" style="max-width:500px;text-align:center">
    <div style="margin-bottom:20px">
        <div class="brand-badge" style="width:60px;height:60px;margin:0 auto"></div>
    </div>
    <h2>Complete Payment</h2>
    <p style="color:var(--muted)">Registration for <?= e($reg['groom_name']) ?> & <?= e($reg['bride_name']) ?></p>
    
    <div style="background:rgba(255,255,255,0.05);padding:20px;border-radius:12px;margin:30px 0;text-align:left">
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:14px">
            <span style="color:var(--muted)">Registration Fee</span>
            <span><?= number_format($base_fee, 2) ?></span>
        </div>
        
        <?php if($venue_fee > 0): ?>
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:14px">
            <span style="color:var(--muted)">Signing Venue Fee (<?= e(ucfirst(strtolower($venue))) ?>)</span>
            <span><?= number_format($venue_fee, 2) ?></span>
        </div>
        <?php endif; ?>
        
        <div style="display:flex;justify-content:space-between;margin-bottom:15px;font-size:14px">
            <span style="color:var(--muted)">Service Charge</span>
            <span><?= number_format($service_charge, 2) ?></span>
        </div>
        
        <div style="height:1px;background:var(--line);margin-bottom:15px"></div>
        
        <div style="display:flex;justify-content:space-between;align-items:center">
             <div style="font-size:13px;color:var(--muted);font-weight:600">TOTAL AMOUNT DUE</div>
             <div style="font-size:24px;font-weight:700;color:var(--ok)">GHS <?= number_format($amount, 2) ?></div>
        </div>
    </div>
    
    <form id="paymentForm">
        <div class="form-row">
            <label style="text-align:left">Email (for receipt)</label>
            <input class="input" type="email" id="email-address" required placeholder="example@gmail.com">
        </div>
        <div style="height:20px"></div>
        
        <div class="alert info" style="margin-bottom:20px;text-align:left;font-size:13px">
            <i style="color:var(--accent)">Note:</i> A service charge of <b>GHS <?= number_format($service_charge, 2) ?></b> has been included in the total.
        </div>
        
        <button type="submit" class="btn primary" style="width:100%;padding:14px;font-size:16px" onclick="payWithPaystack(event)"> Pay with Mobile Money / Card</button>
    </form>
    
    <div style="margin-top:20px;font-size:12px;color:var(--muted)">
        Secured by Paystack
    </div>
  </div>
</div>

<div class="modal-overlay" id="serviceChargeModal">
    <div class="modal-card">
        <h3 style="margin-top:0;margin-bottom:15px;color:#fff">Service Charge Notice</h3>
        <p style="color:var(--text);line-height:1.6">
            Please note: A service charge of <b style="color:var(--accent)">GHS <?= number_format($service_charge, 2) ?></b> will be deducted along with the registration fees.
        </p>
        <p style="color:var(--muted);font-size:14px">Total Amount: <b>GHS <?= number_format($amount, 2) ?></b></p>
        
        <div style="margin-top:25px;display:flex;justify-content:flex-end;gap:15px">
            <button class="btn" type="button" onclick="closeServiceModal()">Cancel</button>
            <button class="btn primary" type="button" onclick="proceedToPaystack()">Proceed to Payment</button>
        </div>
    </div>
</div>

<script src="https://js.paystack.co/v1/inline.js"></script>
<script>
const paymentForm = document.getElementById('paymentForm');
// We override the submit to show modal first
paymentForm.addEventListener("submit", function(e) {
    e.preventDefault();
    document.getElementById('serviceChargeModal').classList.add('open');
}, false);

// Prevent the button onclick from firing twice or conflicting
// We removed the onclick from the button in HTML via replacement or it will be ignored if preventDefault is called.
// Actually, the button has onclick="payWithPaystack(event)". We need to clean that up.
// I will just redefine payWithPaystack to open the modal, and create a new function for actual payment.

function payWithPaystack(e) {
  e.preventDefault();
  // Open Modal
  document.getElementById('serviceChargeModal').classList.add('open');
}

function closeServiceModal() {
    document.getElementById('serviceChargeModal').classList.remove('open');
}

function proceedToPaystack() {
  closeServiceModal();
  let handler = PaystackPop.setup({
    key: '<?= defined('PAYSTACK_PUBLIC_KEY_VAL') ? PAYSTACK_PUBLIC_KEY_VAL : (defined('PAYSTACK_PUBLIC_KEY') ? PAYSTACK_PUBLIC_KEY : '') ?>', 
    email: document.getElementById('email-address').value,
    amount: <?= (int)round($amount * 100) ?>, // Amount in kobo/pesewas
    currency: 'GHS',
    ref: 'MR_'+Math.floor((Math.random() * 1000000000) + 1), 
    onClose: function(){
      alert('Payment window was closed.');
    },
    callback: function(response){
      // Post to backend to verify
      window.location.href = 'verify_payment.php?reference=' + response.reference + '&booking_id=<?= $id ?>';
    }
  });
  handler.openIframe();
}
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
