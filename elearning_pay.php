<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$client = current_client();
$amount = defined('FEE_ELEARNING_SUBSCRIPTION') ? FEE_ELEARNING_SUBSCRIPTION : 50.00; // Configurable fee for 30 days
?>
<div class="container">
  <div class="public-form-card" style="max-width:500px;text-align:center">
    <div style="margin-bottom:20px">
        <div class="brand-badge" style="width:60px;height:60px;margin:0 auto"></div>
    </div>
    <h2>Subscribe to E-Counseling</h2>
    <p style="color:var(--muted)">Get 30 days of unlimited access</p>
    
    <div style="background:rgba(255,255,255,0.05);padding:30px;border-radius:12px;margin:30px 0">
        <div style="font-size:12px;color:var(--muted)">TOTAL AMOUNT</div>
        <div style="font-size:36px;font-weight:700;color:var(--ok)">GHS <?= number_format($amount, 2) ?></div>
        <div style="margin-top:10px;font-size:13px;color:var(--muted)">Valid for 30 Days</div>
    </div>
    
    <form id="paymentForm">
        <input type="hidden" id="email-address" value="<?= e($client['email']) ?>">
        
        <div style="text-align:left;font-size:14px;color:var(--muted);margin-bottom:20px">
            Paying as: <strong style="color:#fff"><?= e($client['name']) ?></strong><br>
            Email: <?= e($client['email']) ?>
        </div>

        <button type="submit" class="btn primary big" style="width:100%" onclick="payWithPaystack(event)"> 
            Pay GHS <?= number_format($amount, 2) ?>
        </button>
    </form>
    
    <div style="margin-top:20px;font-size:12px;color:var(--muted)">
        Secured by Paystack
    </div>
  </div>
</div>

<script src="https://js.paystack.co/v1/inline.js"></script>
<script>
const paymentForm = document.getElementById('paymentForm');
paymentForm.addEventListener("submit", payWithPaystack, false);

function payWithPaystack(e) {
  e.preventDefault();
  let handler = PaystackPop.setup({
    key: '<?= PAYSTACK_PUBLIC_KEY ?>', // Replace with your public key
    email: document.getElementById('email-address').value,
    amount: <?= (int)round($amount * 100) ?>, // Amount in kobo/pesewas
    currency: 'GHS',
    ref: 'EL_'+Math.floor((Math.random() * 1000000000) + 1), 
    onClose: function(){
      alert('Payment window was closed.');
    },
    callback: function(response){
      // Post to backend to verify
      window.location.href = 'elearning_verify.php?reference=' + response.reference;
    }
  });
  handler.openIframe();
}
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
