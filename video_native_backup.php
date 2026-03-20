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

// Calculate Duration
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

$myId = uniqid('user_', true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Meeting: <?= e($userName) ?></title>
    <!-- Use viewport-fit=cover for full screen on notch devices -->
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    
    <link rel="stylesheet" href="assets/app.css?v=2">
    <style>
        /* Modern Reset & Base */
        html { box-sizing: border-box; font-size: 16px; height: -webkit-fill-available; }
        *, *:before, *:after { box-sizing: inherit; }
        
        body { 
            margin: 0; 
            padding: 0;
            width: 100vw; 
            height: 100dvh; /* Dynamic Viewport Height (modern webkit) */
            height: -webkit-fill-available; /* Fallback */
            background: #0f1014; 
            color: #fff; 
            overflow: hidden; 
            font-family: 'Inter', system-ui, -apple-system, sans-serif; 
            display: flex;
            flex-direction: column;
        }
        
        /* Main Video Grid Container */
        #video-grid {
            flex: 1; /* Take remaining height */
            width: 100%;
            height: auto;
            position: relative;
            padding: clamp(10px, 2dvw, 20px);
            gap: clamp(10px, 2dvw, 20px);
            
            display: flex;
            flex-wrap: wrap;
            align-content: center;
            justify-content: center;
            overflow-y: auto;
        }

        /* Video Card - Automatic Sizing */
        .video-card {
            background: #1e1e1e;
            border-radius: clamp(12px, 2dvw, 24px);
            overflow: hidden;
            position: relative;
            box-shadow: 0 8px 32px rgba(0,0,0,0.5);
            border: 1px solid rgba(255,255,255,0.08);
            
            /* Default flexible behavior */
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        
        .video-card video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: scaleX(-1); /* Mirror defaults */
            background: #000;
        }
        .video-card.no-mirror video { transform: none !important; }
        .video-card.contain-fit video { object-fit: contain !important; }
        
        /* Layout States handled by JS updateLayout() */
        
        /* 1 Person: Full available space */
        .layout-1 .video-card {
            width: 100%;
            height: 100%;
            max-width: 1400px;
            max-height: 100%;
        }

        /* 2 People: Split evenly */
        .layout-2 .video-card {
            /* Desktop: Side by side */
            width: 48%;
            height: auto;
            aspect-ratio: 16/9;
            max-height: 80dvh;
        }

        /* 3-4 People: 2x2 Grid */
        .layout-4 .video-card {
            width: 48%;
            height: 48%;
        }

        /* 5+ People: Auto grid */
        .layout-many .video-card {
            width: 32%;
            height: 32%;
            min-width: 250px;
        }

        /* --- MOBILE PORTRAIT OPTIMIZATIONS --- */
        @media (orientation: portrait) {
            .layout-2 { flex-direction: column; }
            .layout-2 .video-card { 
                width: 100%; 
                height: 48%; 
                aspect-ratio: auto; /* Let flex control height */
            }
            
            .layout-4 .video-card {
                width: 100%;
                height: 24%; /* Stack vertical if space allows, or 2x2 squarer */
            }
        }
        
        /* Mobile Small Screens (<600px) */
        @media (max-width: 600px) {
             /* Force vertical stacking for 2 people on phones usually better */
             .layout-2 { flex-direction: column; flex-wrap: nowrap; }
             .layout-2 .video-card { 
                 width: 100%; 
                 flex: 1; /* Split height equally */
                 height: auto;
                 margin-bottom: 0;
             }
             
             .layout-4 .video-card {
                 width: 48%;
                 height: auto;
                 aspect-ratio: 1/1; /* Square tiles on mobile grid */
             }
             
             .toolbar { gap: 10px; }
        }


        /* Overlays */
        .video-label {
            position: absolute;
            bottom: clamp(10px, 2dvh, 20px);
            left: clamp(10px, 2dvw, 20px);
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            
            padding: 6px 14px;
            border-radius: 20px;
            
            font-size: clamp(12px, 1.5dvw, 16px); /* Fluid font! */
            font-weight: 600;
            color: #fff;
            text-shadow: 0 1px 2px rgba(0,0,0,0.8);
            pointer-events: none;
            max-width: 80%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .timer-badge {
            position: fixed; 
            top: max(15px, env(safe-area-inset-top)); 
            right: max(20px, env(safe-area-inset-right));
            
            background: rgba(220, 38, 38, 0.15);
            color: #fca5a5;
            border: 1px solid rgba(220, 38, 38, 0.4);
            backdrop-filter: blur(8px);
            padding: 8px 16px;
            border-radius: 99px;
            font-size: clamp(14px, 2dvw, 18px); /* Fluid font */
            font-weight: 700;
            z-index: 200;
            font-variant-numeric: tabular-nums;
        }

        /* Toolbar - Apple Style Glass */
        .toolbar {
            /* Fixed height or auto? Auto is cleaner for text scaling */
            height: clamp(70px, 12dvh, 90px);
            width: 100%;
            background: rgba(15, 16, 20, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            
            display: flex;
            justify-content: center;
            align-items: center;
            gap: clamp(15px, 4dvw, 30px);
            
            border-top: 1px solid rgba(255,255,255,0.1);
            z-index: 100;
            padding-bottom: env(safe-area-inset-bottom, 20px); 
        }

        .tool-btn {
            width: clamp(50px, 12dvw, 64px);
            height: clamp(50px, 12dvw, 64px);
            border-radius: 50%;
            border: none;
            cursor: pointer;
            
            font-size: clamp(20px, 5dvw, 26px);
            
            display: flex; align-items: center; justify-content: center;
            transition: all 0.2s cubic-bezier(0.34, 1.56, 0.64, 1); /* Bouncy pop */
            
            color: #fff;
            background: rgba(255,255,255,0.1);
        }
        .tool-btn:hover { background: rgba(255,255,255,0.2); transform: scale(1.1); }
        .tool-btn:active { transform: scale(0.95); }
        .tool-btn.active { background: #3b82f6; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4); } 
        .tool-btn.off { background: #ef4444; } 

        /* Loading Splash */
        #splash {
            position: fixed; inset: 0;
            background: #0f1014; z-index: 999;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            transition: opacity 0.5s;
        }
        .permissions-btn {
            background: #3b82f6; color:#fff; padding: 16px 32px; 
            border-radius: 99px; font-size: 18px; border:none; cursor:pointer;
            margin-top: 30px; font-weight: 600;
            box-shadow: 0 4px 20px rgba(59, 130, 246, 0.4);
            transition: transform 0.2s;
        }
        .permissions-btn:hover { transform: scale(1.05); }

    </style>
</head>
<body>

<div id="splash">
    <div style="width:60px;height:60px;margin-bottom:25px;border:4px solid rgba(255,255,255,0.1);border-top-color:#3b82f6;border-radius:50%;animation:spin 0.8s linear infinite"></div>
    <h2 id="status-text" style="font-weight:600;font-size:20px;color:#fff;letter-spacing:-0.5px">Initializing secure connection...</h2>
    <div style="color:rgba(255,255,255,0.5);font-size:14px;margin-top:10px">Secure End-to-End Encryption</div>
    <button id="start-btn" class="permissions-btn" style="display:none" onclick="startCall()">Join Meeting</button>
</div>
<style>@keyframes spin { 100% { transform: rotate(360deg); } }</style>

<div class="timer-badge" id="timer">--:--</div>

<div id="video-grid" class="layout-1">
    <!-- Local Video -->
    <div class="video-card" id="local-container">
        <video id="localVideo" autoplay playsinline muted></video>
        <div class="video-label"><?= e($userName) ?> (You)</div>
    </div>
</div>

<div class="toolbar">
    <button class="tool-btn active" id="btn-mic" onclick="toggleMic()" title="Toggle Microphone">🎤</button>
    <button class="tool-btn active" id="btn-cam" onclick="toggleCam()" title="Toggle Camera">📷</button>
    <button class="tool-btn" id="btn-share" onclick="toggleShare()" title="Share Screen">🖥️</button>
    <button class="tool-btn" style="background:#ef4444" onclick="hangup()" title="Leave Call">📞</button>
</div>

<script>
const ROOM = "<?= e($room_id) ?>";
const MY_ID = "<?= e($myId) ?>";
const MY_NAME = "<?= e($userName) ?>";
const API_URL = "api_signaling.php";

// WebRTC Globals
let localStream = null;
let screenStream = null;
let peers = {}; 
let lastSignal = 0;
let isMuted = false;
let isCamOff = false;
let isSharing = false;

const config = {
    iceServers: [ { urls: "stun:stun.l.google.com:19302" } ]
};

// Start logic
window.onload = function() {
    document.getElementById('start-btn').style.display = 'block';
    document.getElementById('status-text').innerText = "Ready to Join";
    updateLayout();
};

window.onresize = updateLayout;

function updateLayout() {
    const grid = document.getElementById('video-grid');
    const count = grid.children.length;
    
    // Reset classes
    grid.className = '';
    
    // Apply logic depending on count
    if (count === 1) grid.classList.add('layout-1');
    else if (count === 2) grid.classList.add('layout-2');
    else if (count <= 4) grid.classList.add('layout-4');
    else grid.classList.add('layout-many');
}

async function startCall() {
    document.getElementById('splash').style.opacity = '0';
    setTimeout(() => document.getElementById('splash').style.display = 'none', 500);
    
    try {
        localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
        document.getElementById('localVideo').srcObject = localStream;
        
        pollLoop();
        sendSignal('join', {});
        
    } catch(e) {
        alert("Microphone/Camera access required. " + e.message);
    }
}

// === SIGNALING ===
async function sendSignal(type, payload, targetId = null) {
    try {
        await fetch(`${API_URL}?action=send&room=${ROOM}`, {
            method: 'POST',
            body: JSON.stringify({
                sender: MY_ID,
                type: type,
                data: { ...payload, fromName: MY_NAME, target: targetId }
            })
        });
    } catch(e) { console.error('SigErr', e); }
}

async function pollLoop() {
    try {
        const res = await fetch(`${API_URL}?action=poll&room=${ROOM}&last_id=${lastSignal}`);
        const json = await res.json();
        
        if (json.signals) {
            for (let s of json.signals) {
                lastSignal = Math.max(lastSignal, s.id);
                if (s.sender === MY_ID) continue; 
                
                const d = s.data;
                if (d.target && d.target !== MY_ID) continue;

                await handleSignal(s.sender, s.type, d);
            }
        }
    } catch(e) {}
    setTimeout(pollLoop, 1500); 
}

// === WEBRTC LOGIC ===
async function handleSignal(senderId, type, data) {
    if (!peers[senderId]) {
        createPeer(senderId, data.fromName || "Peer");
    }
    const pc = peers[senderId].pc;

    if (type === 'join') {
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        sendSignal('offer', { sdp: offer }, senderId);
    }
    else if (type === 'offer') {
        if (!data.sdp) return;
        try {
            if(pc.signalingState !== 'stable') return;
            await pc.setRemoteDescription(new RTCSessionDescription(data.sdp));
            const answer = await pc.createAnswer();
            await pc.setLocalDescription(answer);
            sendSignal('answer', { sdp: answer }, senderId);
        } catch(err) { console.warn(err); }
    }
    else if (type === 'answer') {
         if (!data.sdp) return;
         await pc.setRemoteDescription(new RTCSessionDescription(data.sdp));
    }
    else if (type === 'ice') {
        if (data.candidate) await pc.addIceCandidate(new RTCIceCandidate(data.candidate));
    }
    else if (type === 'bye') {
        removePeer(senderId);
    }
}

function createPeer(id, name) {
    if (peers[id]) return; 

    const pc = new RTCPeerConnection(config);
    peers[id] = { pc: pc, name: name };
    
    const stream = isSharing && screenStream ? screenStream : localStream;
    stream.getTracks().forEach(t => pc.addTrack(t, stream));
    
    pc.onicecandidate = e => {
        if (e.candidate) sendSignal('ice', { candidate: e.candidate }, id);
    };
    
    pc.ontrack = e => {
        addRemoteVideo(id, e.streams[0], name);
    };
    
    pc.onconnectionstatechange = () => {
        if (['disconnected', 'failed', 'closed'].includes(pc.connectionState)) {
             removePeer(id);
        }
    };
    
    return pc;
}

function addRemoteVideo(id, stream, name) {
    if (document.getElementById(`vid_${id}`)) return; 
    
    const div = document.createElement('div');
    div.className = 'video-card no-mirror'; 
    div.id = `cont_${id}`;
    
    const v = document.createElement('video');
    v.id = `vid_${id}`;
    v.srcObject = stream;
    v.autoplay = true;
    v.playsinline = true;
    
    const lbl = document.createElement('div');
    lbl.className = 'video-label';
    lbl.innerText = name;
    
    div.appendChild(v);
    div.appendChild(lbl);
    document.getElementById('video-grid').appendChild(div);
    
    updateLayout();
}

function removePeer(id) {
    const el = document.getElementById(`cont_${id}`);
    if (el) el.remove();
    if (peers[id]) {
        peers[id].pc.close();
        delete peers[id];
    }
    updateLayout();
}

// === CONTROLS ===
function toggleMic() {
    isMuted = !isMuted;
    localStream.getAudioTracks()[0].enabled = !isMuted;
    const btn = document.getElementById('btn-mic');
    btn.classList.toggle('active', !isMuted);
    btn.classList.toggle('off', isMuted);
    btn.innerText = isMuted ? '🔇' : '🎤';
}

function toggleCam() {
    if (isSharing) return; 
    isCamOff = !isCamOff;
    localStream.getVideoTracks()[0].enabled = !isCamOff;
    const btn = document.getElementById('btn-cam');
    btn.classList.toggle('active', !isCamOff);
    btn.classList.toggle('off', isCamOff);
    btn.innerText = isCamOff ? '🚫' : '📷';
}

async function toggleShare() {
    const btn = document.getElementById('btn-share');
    if (isSharing) { stopScreenShare(); return; }

    try {
        screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: true });
        isSharing = true;
        btn.classList.add('active');
        screenStream.getVideoTracks()[0].onended = () => stopScreenShare();
        replaceTrack(screenStream.getVideoTracks()[0]);
        
        const localVid = document.getElementById('localVideo');
        localVid.srcObject = screenStream;
        document.getElementById('local-container').classList.add('no-mirror');
        document.getElementById('local-container').classList.add('contain-fit');

    } catch(e) { console.error("Screen Share Error", e); }
}

function stopScreenShare() {
    isSharing = false;
    document.getElementById('btn-share').classList.remove('active');
    
    if (screenStream) {
        screenStream.getTracks().forEach(t => t.stop());
        screenStream = null;
    }
    
    replaceTrack(localStream.getVideoTracks()[0]);
    const localVid = document.getElementById('localVideo');
    localVid.srcObject = localStream;
    document.getElementById('local-container').classList.remove('no-mirror');
    document.getElementById('local-container').classList.remove('contain-fit');
}

function replaceTrack(newTrack) {
    for (let id in peers) {
        const pc = peers[id].pc;
        const sender = pc.getSenders().find(s => s.track.kind === 'video');
        if (sender) sender.replaceTrack(newTrack);
    }
}

function hangup() {
    sendSignal('bye', {});
    window.location.href = 'index.php';
}

// === TIMER ===
let secondsLeft = <?= (int)$remaining ?>;
setInterval(() => {
    if (secondsLeft <= 0) {
        alert("Session Ended");
        window.location.href = 'index.php';
        return;
    }
    secondsLeft--;
    let m = Math.floor(secondsLeft / 60);
    let s = secondsLeft % 60;
    document.getElementById('timer').innerText = m + ":" + (s<10?'0':'') + s;
}, 1000);

window.onbeforeunload = function() { sendSignal('bye', {}); };
</script>
</body>
</html>
