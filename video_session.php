<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$room_id = $_GET['room'] ?? '';
if (!$room_id) die("No room specified.");

// Verify Session
$stmt = db_prepare($conn, "SELECT * FROM counselling_sessions WHERE room_id = ?", "s", [$room_id]);
$session = db_fetch_one($stmt);
$stmt->close();

if (!$session) die("Invalid session.");

// If external link is set, redirect there explicitly (though UI should have handled it, this is a fallback)
if (!empty($session['external_link'])) {
    header("Location: " . $session['external_link']);
    exit;
}

// Calculate Duration
$start = strtotime($session['scheduled_start']);
$durationSec = $session['duration_minutes'] * 60;
$end = $start + $durationSec;
$now = time();
$remaining = $end - $now;

// Early join allow (15 mins)
if ($now < ($start - 900)) {
  die("Session has not started yet. Please come back at " . date('h:i A', $start));
}

// Expired?
if ($remaining <= 0) {
  // Update status if needed
  if ($session['status'] !== 'COMPLETED') {
    db_try_query($conn, "UPDATE counselling_sessions SET status='COMPLETED' WHERE id=" . (int)$session['id']);
  }
  die("<h1>Session Ended</h1><p>Thank you. This counseling session has ended.</p><a href='index.php'>Go Home</a>");
}

// Update status to ACTIVE if not already
if ($session['status'] === 'SCHEDULED') {
    db_try_query($conn, "UPDATE counselling_sessions SET status='ACTIVE' WHERE id=" . (int)$session['id']);
}

// Get User Name (if logged in, otherwise 'Guest')
$userName = 'Guest';
if (is_logged_in()) {
    $u = current_user();
    $userName = $u['name'] ?? 'Counselor';
} else {
    // Check GET
    $userName = trim($_GET['name'] ?? 'Participant');
    $userName = preg_replace('/[^a-zA-Z0-9 ]/', '', $userName); // Sanitize
    if (!$userName) $userName = 'Participant';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Counseling Session</title>
    <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png">
    <link rel="icon" href="assets/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png">
    <style>
        body { margin: 0; padding: 0; background: #000; color: #fff; font-family: system-ui, sans-serif; overflow: hidden; }
        #meet { width: 100vw; height: 100vh; }
        #timer-overlay {
            position: fixed;
            top: 20px;
            right: 20px;
            background: rgba(0, 0, 0, 0.7);
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 24px;
            font-weight: bold;
            z-index: 1000;
            border: 2px solid #ef4444;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3);
        }
        .blinking { animation: blink 1s linear infinite; color: #ff0000; }
        @keyframes blink { 50% { opacity: 0; } }
    </style>
    <script src='https://meet.jit.si/external_api.js'></script>
</head>
<body>

<div id="timer-overlay">
    <span>⏱</span>
    <span id="timer">--:--:--</span>
</div>

<div id="loading-msg" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center">
    <h2>Loading secure video room...</h2>
    <p style="color:#aaa">Please wait while we connect to the secure server.</p>
</div>

<div id="meet"></div>

<script src='https://meet.jit.si/external_api.js' onerror="alert('Error: Unable to load video library. Please check your internet connection.')"></script>
<script>
    const domain = "meet.jit.si";
    try {
        if (typeof JitsiMeetExternalAPI === 'undefined') {
            throw new Error("Video library not loaded");
        }
        
        // Sanitize room name for Jitsi (remove dots/special chars to be safe)
        const safeRoom = "<?= e(str_replace(['.',' '], '', $room_id)) ?>";
        
        const options = {
            roomName: safeRoom, 
            width: "100%",
            height: "100%",
            parentNode: document.querySelector('#meet'),
            userInfo: {
                displayName: "<?= e($userName) ?>"
            },
            configOverwrite: { 
                startWithAudioMuted: false,
                prejoinPageEnabled: false,
                disableDeepLinking: true, // Prevents mobile from asking to download an app
                enableWelcomePage: false,
                enableNoAudioDetection: true,
                p2p: { enabled: true }, // Faster connection for 1-on-1 calls
                hideConferenceTimer: true,
                desktopSharingMobileEnabled: true
            },
            interfaceConfigOverwrite: {
                SHOW_JITSI_WATERMARK: false,
                SHOW_WATERMARK_FOR_GUESTS: false,
                SHOW_BRAND_WATERMARK: false,
                SHOW_POWERED_BY: false,
                SHOW_PROMOTIONAL_CLOSE_PAGE: false,
                TOOLBAR_BUTTONS: [
                    'microphone', 'camera', 'closedcaptions', 'desktop', 'fullscreen',
                    'fodeviceselection', 'hangup', 'profile', 'chat', 'settings', 'raisehand',
                    'videoquality', 'filmstrip', 'tileview', 'videobackgroundblur', 'help', 'mute-everyone'
                ],
            },
            onload: function() {
                var l = document.getElementById('loading-msg');
                if(l) l.style.display = 'none';
            }
        };
        const api = new JitsiMeetExternalAPI(domain, options);
        
        // Force hide loading after 5s just in case
        setTimeout(function(){
             var l = document.getElementById('loading-msg');
             if(l) l.style.display = 'none';
        }, 5000);

    } catch(e) {
        document.getElementById('loading-msg').innerHTML = "<h2 style='color:#ef4444'>Video Error</h2><p>" + e.message + "</p>";
    }

    // Timer Logic
    let remaining = <?= $remaining ?>;
    const timerEl = document.getElementById('timer');
    const overlay = document.getElementById('timer-overlay');

    function updateTimer() {
        if (remaining <= 0) {
            if (typeof api !== 'undefined') api.dispose();
            document.body.innerHTML = "<div style='display:flex;justify-content:center;align-items:center;height:100vh;flex-direction:column'><h1>Session Ended</h1><p>The time for this session has expired.</p></div>";
            // Optionally redirect
             // window.location.reload(); 
            return;
        }

        remaining--;
        
        const h = Math.floor(remaining / 3600);
        const m = Math.floor((remaining % 3600) / 60);
        const s = remaining % 60;

        timerEl.innerText = 
            (h > 0 ? h + ":" : "") + 
            (m < 10 ? "0" : "") + m + ":" + 
            (s < 10 ? "0" : "") + s;

        // Warn last 5 mins
        if (remaining < 300) {
            timerEl.classList.add('blinking');
            overlay.style.borderColor = '#ff0000';
            overlay.style.background = 'rgba(100,0,0,0.8)';
        }
    }

    setInterval(updateTimer, 1000);
    updateTimer(); // init
</script>

</body>
</html>
