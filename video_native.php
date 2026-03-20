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

// Calculate Duration (Only for internal timer, Jitsi doesn't care)
$start = strtotime($session['scheduled_start']);
$durationSec = $session['duration_minutes'] * 60;
$end = $start + $durationSec;
$now = time();
$remaining = $end - $now;

if ($now < ($start - 900)) die("Session has not started yet. Please wait until 15 minutes before start time.");
if ($remaining <= 0) die("Session Ended.");

// Identify User
$userName = 'Guest';
if (is_logged_in()) {
    $u = current_user();
    $userName = $u['name'] ?? 'Counselor';
} else {
    $userName = trim($_GET['name'] ?? 'Participant');
    $userName = preg_replace('/[^a-zA-Z0-9 ]/', '', $userName) ?: 'Participant';
}

$baseUrl = base_url_for_jitsi();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Meeting: <?= e($userName) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <link rel="stylesheet" href="assets/app.css?v=2">
    <script src='https://meet.jit.si/external_api.js'></script>
    <style>
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            background: #000;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }
        #jitsi-container {
            width: 100%;
            height: 100%;
        }
        .timer-badge {
            position: fixed; 
            top: 10px; 
            right: 10px;
            background: rgba(220, 38, 38, 0.8);
            color: #fff;
            padding: 5px 10px;
            border-radius: 99px;
            font-size: 14px;
            font-weight: bold;
            z-index: 1000;
            pointer-events: none;
        }
    </style>
</head>
<body>

<div class="timer-badge" id="timer">--:--</div>
<div id="jitsi-container"></div>

<script>
    const domain = 'meet.jit.si';
    const options = {
        roomName: '<?= e(APP_NAME) ?>_<?= e($room_id) ?>', // App-scoped unique room name
        width: '100%',
        height: '100%',
        parentNode: document.querySelector('#jitsi-container'),
        userInfo: {
            displayName: '<?= e($userName) ?>'
        },
        configOverwrite: { 
            startWithAudioMuted: false, 
            startWithVideoMuted: false,
            prejoinPageEnabled: false // Skip pre-join page to jump straight in
        },
        interfaceConfigOverwrite: { 
            SHOW_JITSI_WATERMARK: false,
            SHOW_WATERMARK_FOR_GUESTS: false,
            TOOLBAR_BUTTONS: [
                'microphone', 'camera', 'closedcaptions', 'desktop', 'fullscreen',
                'fodeviceselection', 'hangup', 'profile', 'chat', 'recording',
                'livestreaming', 'etherpad', 'sharedvideo', 'settings', 'raisehand',
                'videoquality', 'filmstrip', 'invite', 'feedback', 'stats', 'shortcuts',
                'tileview', 'videobackgroundblur', 'download', 'help', 'mute-everyone', 'security'
            ],
            // Customize branding slightly
            DEFAULT_LOCAL_DISPLAY_NAME: '<?= e($userName) ?>',
        }
    };
    const api = new JitsiMeetExternalAPI(domain, options);
    
    // Handle hangup event
    api.addEventListeners({
        videoConferenceLeft: function () {
            window.location.href = 'index.php';
        },
    });

    // Timer Logic
    let secondsLeft = <?= (int)$remaining ?>;
    setInterval(() => {
        if (secondsLeft <= 0) {
            alert("Session Ended");
            api.dispose();
            window.location.href = 'index.php';
            return; // stop here
        }
        secondsLeft--;
        let m = Math.floor(secondsLeft / 60);
        let s = secondsLeft % 60;
        document.getElementById('timer').innerText = m + ":" + (s<10?'0':'') + s;
        
        // Final warning
        if (secondsLeft === 60) {
            alert("1 minute remaining!");
        }
    }, 1000);
</script>
</body>
</html>
<?php
// Helper for base url if needed, defined here to keep file self-contained or use global func
function base_url_for_jitsi() {
  if (function_exists('base_url')) return base_url();
  return '';
}
?>
