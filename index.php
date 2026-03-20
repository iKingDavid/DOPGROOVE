<?php require_once __DIR__ . '/includes/public_header.php'; ?>

<div class="hero">
  <div class="container">
    <div style="display:inline-block;padding:6px 12px;background:rgba(255,255,255,0.05);border-radius:20px;font-size:12px;color:var(--accent);margin-bottom:20px;border:1px solid rgba(255,255,255,0.05)">Official Government Service</div>
    <h1>Start Your Journey Together<br>With Confidence</h1>
    <p>A seamless, secure, and modern way to register your marriage. Book appointments, submit details, and pay online.</p>
    <div style="display:flex;gap:16px;justify-content:center;flex-wrap:wrap">
      <a href="register.php" class="btn primary" style="padding:14px 32px;font-size:16px;border-radius:14px">Start Registration</a>
      <a href="book.php" class="btn" style="padding:14px 32px;font-size:16px;border-radius:14px;background:rgba(255,255,255,0.05)">Book Appointment</a>
    </div>
  </div>
</div>

<div class="container" style="padding-bottom:80px">
  <div class="grid-3">
    <div class="feature-card">
        <div class="step-num">01</div>
      <h3>Online Registration</h3>
      <p style="color:var(--muted);line-height:1.6">Submit your details and required documents from the comfort of your home. No more long queues for forms.</p>
    </div>
    <div class="feature-card">
        <div class="step-num">02</div>
      <h3>Smart Scheduling</h3>
      <p style="color:var(--muted);line-height:1.6">Choose a date and time that works best for you. Our real-time booking system ensures no conflicts.</p>
    </div>
    <div class="feature-card">
        <div class="step-num">03</div>
      <h3>Secure Payment</h3>
      <p style="color:var(--muted);line-height:1.6">Pay officially using Paystack or Mobile Money. Receive instant receipts and confirmations.</p>
    </div>
  </div>
</div>

<div style="background:linear-gradient(180deg, rgba(255,255,255,0.02), transparent);padding:80px 0">
    <div class="container">
        <div style="text-align:center;margin-bottom:50px">
            <h2 style="font-size:2rem;margin-bottom:10px">Requirements Overview</h2>
            <p style="color:var(--muted)">What you need to get started</p>
        </div>
        
        <div class="grid-2">
            <div class="card" style="padding:30px">
                <h3 style="color:var(--accent)">Ordinance Marriage</h3>
                <ul style="color:var(--muted);line-height:1.8;padding-left:20px;margin-top:20px">
                    <li>Valid Photo ID for both parties</li>
                    <li>Passport sized photographs</li>
                    <li>Witness details (Two witnesses)</li>
                    <li>Consent if under 21 years</li>
                    <li>Divorce certificate (if applicable)</li>
                </ul>
            </div>
             <div class="card" style="padding:30px">
                <h3 style="color:var(--accent2)">Customary Marriage</h3>
                <ul style="color:var(--muted);line-height:1.8;padding-left:20px;margin-top:20px">
                    <li>Consent from families</li>
                    <li>Valid ID regarding the couple</li>
                    <li>Witnesses from both families</li>
                    <li>Date of customary rights performance</li>
                    <li>Statutory declaration</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
