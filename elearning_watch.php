<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$client = current_client();
$clientId = $client['id'];
$id = $_GET['id'] ?? 0;

// Check Subscription
$sub = null;
$stmt = $conn->prepare("SELECT * FROM elearning_subscriptions WHERE client_id=? AND end_time > NOW() AND status='ACTIVE' ORDER BY end_time DESC LIMIT 1");
$stmt->bind_param("i", $clientId);
$stmt->execute();
$sub = $stmt->get_result()->fetch_assoc();

if (!$sub) {
    header("Location: elearning.php"); // Will show the pay screen there
    exit;
}

// Fetch Material
$mat = null;
$mstmt = $conn->prepare("SELECT * FROM elearning_materials WHERE id=?");
$mstmt->bind_param("i", $id);
$mstmt->execute();
$mat = $mstmt->get_result()->fetch_assoc();

if (!$mat) {
    echo "<div class='container'><div class='alert danger'>Material not found.</div></div>";
    require_once __DIR__ . '/includes/public_footer.php';
    exit;
}

// Calculate remaining time
$end = strtotime($sub['end_time']);
$timeLeft = $end - time();
if ($timeLeft < 0) $timeLeft = 0;
?>

<div class="container" style="padding-top:20px">
    <a href="elearning.php" style="display:inline-flex;align-items:center;color:var(--muted);text-decoration:none;font-size:14px;margin-bottom:20px">
        ← Back to Courses
    </a>

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;border-bottom:1px solid var(--line);padding-bottom:20px">
        <h1 style="margin:0;font-size:24px"><?= e($mat['title']) ?></h1>
        
        <div style="text-align:right">
             <div style="font-size:11px;color:var(--muted);text-transform:uppercase">Session Ends In</div>
             <div id="counselling-timer" style="font-size:20px;font-weight:700;color:var(--accent);font-family:monospace">--:--:--</div>
        </div>
    </div>

    <div class="public-form-card" style="margin:0;max-width:100%;padding:0;overflow:hidden;background:#000">
        <?php if ($mat['type'] === 'VIDEO'): ?>
            <video controls style="width:100%;display:block;max-height:600px" autoplay>
                <source src="<?= e($mat['file_path']) ?>" type="video/mp4">
                Your browser does not support the video tag.
            </video>
        <?php elseif ($mat['type'] === 'AUDIO'): ?>
             <div style="padding:100px;text-align:center;background:linear-gradient(45deg, #1a233a, #0b1020)">
                <div style="font-size:60px;margin-bottom:20px">🎧</div>
                <audio controls style="width:100%;max-width:500px">
                    <source src="<?= e($mat['file_path']) ?>" type="audio/mpeg">
                </audio>
             </div>
        <?php else: ?>
             <div style="padding:100px;text-align:center">
                <div style="font-size:60px;margin-bottom:20px">📄</div>
                <p>This resource is a document.</p>
                <a href="<?= e($mat['file_path']) ?>" target="_blank" class="btn primary big">Download PDF</a>
             </div>
        <?php endif; ?>
    </div>
    
    <div style="margin-top:20px;color:var(--muted);line-height:1.6">
        <h3>Description</h3>
        <?= nl2br(e($mat['description'])) ?>
    </div>

</div>

<script>
    let secondsLeft = <?= $timeLeft ?>;
    const display = document.getElementById('counselling-timer');
    
    function tick() {
        if (secondsLeft <= 0) {
            display.innerText = "SESSION EXPIRED";
            display.style.color = "red";
            alert("Your session has expired. You are being logged out.");
            window.location.href = 'client_logout.php';
            return;
        }
        
        const days = Math.floor(secondsLeft / (24 * 3600));
        const hours = Math.floor((secondsLeft % (24 * 3600)) / 3600);
        const minutes = Math.floor((secondsLeft % 3600) / 60);
        const seconds = Math.floor(secondsLeft % 60);
        
        let t = "";
        if (days > 0) t += days + "d ";
        t += (hours < 10 ? "0"+hours : hours) + ":";
        t += (minutes < 10 ? "0"+minutes : minutes) + ":";
        t += (seconds < 10 ? "0"+seconds : seconds);
        
        display.innerText = t;
        secondsLeft--;
    }
    
    setInterval(tick, 1000);
    tick();
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
