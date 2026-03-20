<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$client = current_client();
$clientId = $client['id'];

// Check active subscription
$sub = null;
$stmt = $conn->prepare("SELECT * FROM elearning_subscriptions WHERE client_id=? AND end_time > NOW() AND status='ACTIVE' ORDER BY end_time DESC LIMIT 1");
$stmt->bind_param("i", $clientId);
$stmt->execute();
$sub = $stmt->get_result()->fetch_assoc();

$materials = [];
if ($sub) {
    $q = $conn->query("SELECT * FROM elearning_materials ORDER BY created_at DESC");
    $materials = $q->fetch_all(MYSQLI_ASSOC);
}

// Calculate remaining time for JS
$timeLeft = 0;
if ($sub) {
    $end = strtotime($sub['end_time']);
    $timeLeft = $end - time();
}
?>

<div class="container" style="padding:40px 20px">
    
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:30px">
        <div>
            <h1 style="margin:0;font-size:32px">E-Counseling Hub</h1>
            <p style="color:var(--muted)">Access premium marriage counseling materials and tests.</p>
        </div>
        
        <?php if ($sub): ?>
            <div id="countdown-card" style="background:#0f1525;border:1px solid var(--accent);padding:15px 25px;border-radius:12px;text-align:center;min-width:200px">
                <div style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:1px;margin-bottom:5px">Access Remaining</div>
                <div id="timer" style="font-size:24px;font-weight:700;color:var(--accent);font-family:monospace">Loading...</div>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$sub): ?>
        <!-- No Subscription View -->
        <div class="hero" style="border-radius:24px;text-align:center;padding:80px 40px;margin-top:20px;background:linear-gradient(rgba(11,16,32,0.9),rgba(11,16,32,0.8)), url('assets/hero_bg.png');background-size:cover">
            <h2 style="font-size:2.5rem;color:#fff;margin-bottom:20px">Unlock Premium Counseling</h2>
            <p style="max-width:600px;margin:0 auto 40px;font-size:1.1rem;color:#cfcfcf">
                Get unlimited access to our complete library of video courses, relationship documents, and interactive quizzes for 30 days. Perfect for couples preparing for marriage.
            </p>
            
            <div style="background:rgba(255,255,255,0.05);padding:30px;border-radius:16px;display:inline-block;border:1px solid rgba(255,255,255,0.1);backdrop-filter:blur(10px)">
                <div style="font-size:14px;color:var(--muted)">30-DAY ACCESS PASS</div>
                <div style="font-size:42px;font-weight:700;color:var(--ok);margin:10px 0"><?= e(money(FEE_ELEARNING_SUBSCRIPTION)) ?></div>
                <a href="elearning_pay.php" class="btn primary big" style="width:100%;margin-top:10px">Get Started Now</a>
            </div>
        </div>

        <div style="margin-top:60px">
            <h3 style="margin-bottom:30px">What's Inside?</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(250px, 1fr));gap:30px">
                <div class="feature-card">
                    <div class="step-num">1</div>
                    <h3>Expert Video Guides</h3>
                    <p style="color:var(--muted)">Watch sessions from top marriage counselors covering communication, finance, and intimacy.</p>
                </div>
                <div class="feature-card">
                    <div class="step-num">2</div>
                    <h3>Downloadable Resources</h3>
                    <p style="color:var(--muted)">Relationship agreements, discussion topics, and planning checklists in PDF format.</p>
                </div>
                <div class="feature-card">
                    <div class="step-num">3</div>
                    <h3>Interactive Quizzes</h3>
                    <p style="color:var(--muted)">Test your compatibility and readiness with our specialized tests.</p>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- Active Subscription View -->
        
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(300px, 1fr));gap:25px">
            <?php foreach($materials as $m): ?>
                <div class="public-form-card" style="margin:0;padding:0;overflow:hidden;border:1px solid var(--line);background:#161b2e">
                    <?php if($m['thumbnail_path']): ?>
                        <div style="height:160px;background:#000 url('<?= e($m['thumbnail_path']) ?>') center/cover"></div>
                    <?php else: ?>
                        <div style="height:160px;background:#2a3042;display:flex;align-items:center;justify-content:center;color:var(--muted)">
                            <?php if($m['type']=='VIDEO') echo '🎥'; elseif($m['type']=='AUDIO') echo '🎧'; else echo '📄'; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div style="padding:20px">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
                            <span style="font-size:11px;padding:4px 8px;border-radius:4px;background:rgba(255,255,255,0.05);color:var(--muted)"><?= e($m['type']) ?></span>
                            <?php if($m['duration_minutes']): ?>
                                <span style="font-size:11px;color:var(--muted)">⏱ <?= $m['duration_minutes'] ?> mins</span>
                            <?php endif; ?>
                        </div>
                        
                        <h3 style="margin:0 0 10px;font-size:18px"><?= e($m['title']) ?></h3>
                        <p style="font-size:13px;color:var(--muted);margin:0 0 20px;line-height:1.5"><?= e($m['description']) ?></p>
                        
                        <a href="elearning_watch.php?id=<?= $m['id'] ?>" class="btn" style="width:100%;justify-content:center;border:1px solid var(--line)">
                            <?php if($m['type']=='VIDEO' || $m['type']=='AUDIO'): ?>
                                Play Now
                            <?php else: ?>
                                Read Document
                            <?php endif; ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <?php if(empty($materials)): ?>
                <div style="grid-column:1/-1;text-align:center;padding:50px;color:var(--muted)">
                    No materials found. Check back later!
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>
</div>

<?php if ($sub): ?>
<script>
    // Countdown Timer logic
    let timeLeft = <?= $timeLeft ?>; // seconds
    const timerDisplay = document.getElementById('timer');
    
    function updateTimer() {
        if (timeLeft <= 0) {
            timerDisplay.innerHTML = "EXPIRED";
            timerDisplay.style.color = "var(--danger)";
            // Optionally redirect
             window.location.reload(); 
            return;
        }
        
        const days = Math.floor(timeLeft / (24 * 3600));
        const hours = Math.floor((timeLeft % (24 * 3600)) / 3600);
        const minutes = Math.floor((timeLeft % 3600) / 60);
        const seconds = Math.floor(timeLeft % 60);
        
        let str = "";
        if (days > 0) str += days + "d ";
        str += pad(hours) + "h " + pad(minutes) + "m " + pad(seconds) + "s";
        
        timerDisplay.innerHTML = str;
        timeLeft--;
    }
    
    function pad(n) { return n < 10 ? '0' + n : n; }
    
    setInterval(updateTimer, 1000);
    updateTimer();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
