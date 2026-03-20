<?php
require_once __DIR__ . '/includes/public_header.php';

$ref = $_GET['reference'] ?? '';
$id = (int)($_GET['booking_id'] ?? 0);

if ($ref && $id > 0) {
    try {
        // 1. Fetch Registration Details FIRST
        $stmt = $conn->prepare("SELECT * FROM pending_registrations WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $reg = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$reg) {
            throw new Exception("Registration record not found.");
        }

        // 2. Verify with Paystack API
        $url = "https://api.paystack.co/transaction/verify/" . rawurlencode($ref);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . (defined('PAYSTACK_SECRET_KEY') ? PAYSTACK_SECRET_KEY : ''),
            "Cache-Control: no-cache",
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new Exception("Payment verification failed: " . $err);
        }

        $data = json_decode($response, true);
        if (!($data['status'] ?? false) || ($data['data']['status'] ?? '') !== 'success') {
            throw new Exception("Payment verification failed at gateway: " . ($data['message'] ?? 'Unknown error'));
        }

        // 3. Check Amounts
        $paidAmount = ($data['data']['amount'] ?? 0) / 100;

        // Recalculate expected amount
        $type = $reg['registration_type'] ?? 'ORDINANCE';
        $venue = $reg['preferred_venue'] ?? null;
        
        // Base
        $base = ($type === 'CUSTOMARY') 
            ? (defined('FEE_CUSTOMARY_REGISTRATION') ? FEE_CUSTOMARY_REGISTRATION : 100) 
            : (defined('FEE_ORDINANCE_REGISTRATION') ? FEE_ORDINANCE_REGISTRATION : 100);
            
        // Venue
        $venue_fee = 0;
        if ($type === 'ORDINANCE') {
            if ($venue === 'REGISTRY') $venue_fee = defined('FEE_ORD_VENUE_REGISTRY') ? FEE_ORD_VENUE_REGISTRY : 140;
            if ($venue === 'CHURCH') $venue_fee = defined('FEE_ORD_VENUE_CHURCH') ? FEE_ORD_VENUE_CHURCH : 40;
        }
        
        // Service
        $svc = defined('FEE_SERVICE_CHARGE') ? FEE_SERVICE_CHARGE : 20;
        
        $requiredAmount = $base + $venue_fee + $svc;
        
        if ($paidAmount < ($requiredAmount - 1.00)) { // Allow small buffer
            throw new Exception("Paid amount ({$paidAmount}) is less than required ({$requiredAmount}).");
        }
        
        // 4. Update Status if not already paid
        if ($reg['status'] !== 'PAID') {
            $stmt = $conn->prepare("UPDATE pending_registrations SET status = 'PAID', payment_ref = ?, amount_paid = ? WHERE id = ?");
            $stmt->bind_param("sdi", $ref, $paidAmount, $id);
            
            if ($stmt->execute()) {
                // Fetch email logic
                $email = '';
                if (!empty($reg['client_id'])) {
                    $stmt2 = $conn->prepare("SELECT email FROM clients WHERE id = ?");
                    $stmt2->bind_param("i", $reg['client_id']);
                    $stmt2->execute();
                    $c = $stmt2->get_result()->fetch_assoc();
                    use_stmt($stmt2); // Assuming helper or just close
                    $email = $c['email'] ?? '';
                }
                
                if ($email) {
                    $msg = "<p>Dear " . e($reg['groom_name']) . " & " . e($reg['bride_name']) . ",</p>";
                    $msg .= "<p>We have received your payment of <b>GHS " . number_format($paidAmount, 2) . "</b> for Marriage Registration.</p>";
                    $msg .= "<p><b>Reference:</b> " . e($ref) . "</p>";
                    $msg .= "<p>Your application is now being processed.</p>";
                    
                    send_email_html($email, "Payment Receipt - " . APP_NAME, $msg);
                }

                // Send SMS to groom
                if (!empty($reg['groom_phone'])) {
                    notif_queue($conn, $reg['groom_phone'], 'WHATSAPP', "Payment received for Marriage Registration. Ref: $ref. Thank you.");
                }
            } else {
                 throw new Exception("Database update failed.");
            }
        }

        ?>
        <div class="container" style="text-align:center;padding:100px 20px">
            <div style="width:80px;height:80px;background:var(--ok);color:#000;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:40px;margin:0 auto 30px">✓</div>
            <h1>Payment Successful!</h1>
            <p style="color:var(--muted);max-width:500px;margin:0 auto 30px">Your registration has been submitted successfully. Reference: <?= e($ref) ?>. <br>We will contact you shortly.</p>
            <a href="index.php" class="btn primary">Return Home</a>
        </div>
        <?php

    } catch (Throwable $e) {
        if (function_exists('app_log')) app_log('PAYMENT_ERROR', $e->getMessage());
        echo "<div class='container' style='padding-top:40px'><div class='alert danger'>System Error: " . e($e->getMessage()) . "</div><br><a href='index.php' class='btn'>Back Home</a></div>";
    }
} else {
    echo "<div class='container' style='padding-top:40px'><div class='alert warn'>Invalid request parameters.</div></div>";
}

require_once __DIR__ . '/includes/public_footer.php';
?>
