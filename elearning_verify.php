<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$client = current_client();
$ref = $_GET['reference'] ?? '';
$amount = defined('FEE_ELEARNING_SUBSCRIPTION') ? FEE_ELEARNING_SUBSCRIPTION : 50.00;
$days = 30;

if ($ref) {
    try {
        // ... (API calls omitted for brevity, logic remains same)
        $url = "https://api.paystack.co/transaction/verify/" . rawurlencode($ref);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . PAYSTACK_SECRET_KEY,
            "Cache-Control: no-cache",
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) throw new Exception("Payment verification failed: " . $err);

        $data = json_decode($response, true);
        if (!($data['status'] ?? false) || ($data['data']['status'] ?? '') !== 'success') {
            throw new Exception("Payment verification failed at gateway: " . ($data['message'] ?? 'Unknown error'));
        }

        // Check amount
        $paidAmount = ($data['data']['amount'] ?? 0) / 100;
        if ($paidAmount < ($amount - 0.5)) { // Allow small float diff
            throw new Exception("Paid amount ({$paidAmount}) is less than required ({$amount}).");
        }
        
        // Calculate expiry
        $start = date('Y-m-d H:i:s');
        $end = date('Y-m-d H:i:s', strtotime("+$days days"));
        
        $stmt = $conn->prepare("INSERT INTO elearning_subscriptions (client_id, plan_name, amount_paid, payment_ref, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE')");
        $plan = $days . "_DAYS_ACCESS";
        $stmt->bind_param("isdsss", $client['id'], $plan, $paidAmount, $ref, $start, $end);
        
        if ($stmt->execute()) {
             // Send email receipt
             $msg = "<p>Dear " . e($client['name']) . ",</p>";
             $msg .= "<p>Thank you for subscribing to our E-Counseling Hub.</p>";
             $msg .= "<p>You now have unlimited access to all materials for 30 days.</p>";
             $msg .= "<p><b>Access Expires:</b> " . date('d M Y', strtotime($end)) . "</p>";
             send_email_html($client['email'], "E-Learning Access Granted", $msg);
             
             ?>
            <div class="container" style="text-align:center;padding:100px 20px">
                <div style="width:80px;height:80px;background:var(--ok);color:#000;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:40px;margin:0 auto 30px">✓</div>
                <h1>Activation Successful!</h1>
                <p style="color:var(--muted);max-width:500px;margin:0 auto 30px">Your 30-day access has been activated. Start learning now.</p>
                <a href="elearning.php" class="btn primary big">Go to Dashboard</a>
            </div>
             <?php
        } else {
             throw new Exception("Database error: " . $conn->error);
        }

    } catch (Exception $e) {
        echo "<div class='container'><div class='alert danger'>Error: " . e($e->getMessage()) . "</div></div>";
    }
} else {
    echo "<div class='container'><div class='alert warn'>Invalid reference.</div></div>";
}

require_once __DIR__ . '/includes/public_footer.php';
