<?php
require_once __DIR__ . '/includes/public_header.php';

// Helper to make POST requests
function oauth_post($url, $params) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // For local/dev ease, strict logic needed for prod
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true);
}

// Helper to make GET requests
function oauth_get($url, $headers = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true);
}

$provider = $_GET['provider'] ?? '';
$code = $_GET['code'] ?? '';
$error = $_GET['error'] ?? '';

// Base Callback URL
$callbackUrl = (defined('BASE_URL') && BASE_URL ? BASE_URL : 'http://localhost/Marriage_Registry') . '/social_callback.php';
// Remove provider param from base callback to reconstruct clean redirect uri
$redirectUri = $callbackUrl . '?provider=' . $provider;

if ($error) {
    die("Error from provider: " . e($error));
}

// 1. Redirect to Provider Login
if (!$code) {
    if ($provider === 'google') {
        if (!defined('GOOGLE_CLIENT_ID') || !GOOGLE_CLIENT_ID) die("Google Client ID not configured.");
        
        $params = [
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'email profile',
            'access_type' => 'online'
        ];
        header("Location: https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query($params));
        exit;
    }
    elseif ($provider === 'facebook') {
        if (!defined('FACEBOOK_APP_ID') || !FACEBOOK_APP_ID) die("Facebook App ID not configured.");
        
        $params = [
            'client_id' => FACEBOOK_APP_ID,
            'redirect_uri' => $redirectUri,
            'scope' => 'email',
            'state' => csrf_token() // simple state check
        ];
        header("Location: https://www.facebook.com/v12.0/dialog/oauth?" . http_build_query($params));
        exit;
    }
    elseif ($provider === 'apple') {
        die("Apple Sign-In requires advanced server-side configuration (Private Key signing). Please contact support to enable this module.");
    }
    else {
        header("Location: client_login.php");
        exit;
    }
}

// 2. Handle Callback (Exchange Code for Token)
$socialUser = null;

try {
    if ($provider === 'google') {
        if (!defined('GOOGLE_CLIENT_SECRET')) die("Google Client Secret missing.");
        
        // Exchange code
        $tokenData = oauth_post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code'
        ]);
        
        if (empty($tokenData['access_token'])) {
            throw new Exception("Failed to get access token from Google: " . json_encode($tokenData));
        }
        
        // Get Profile
        $profile = oauth_get('https://www.googleapis.com/oauth2/v2/userinfo', [
            'Authorization: Bearer ' . $tokenData['access_token']
        ]);
        
        if (empty($profile['email'])) throw new Exception("Could not retrieve email from Google.");
        
        $socialUser = [
            'name' => $profile['name'],
            'email' => $profile['email'],
            'id' => $profile['id'],
            'provider' => 'GOOGLE'
        ];
        
    } elseif ($provider === 'facebook') {
        if (!defined('FACEBOOK_APP_SECRET')) die("Facebook App Secret missing.");
        
        // Exchange Code
        $tokenUrl = "https://graph.facebook.com/v12.0/oauth/access_token?" . http_build_query([
            'client_id' => FACEBOOK_APP_ID, 
            'redirect_uri' => $redirectUri,
            'client_secret' => FACEBOOK_APP_SECRET,
            'code' => $code
        ]);
        
        $tokenData = oauth_get($tokenUrl);
         if (empty($tokenData['access_token'])) {
            throw new Exception("Failed to get access token from Facebook: " . json_encode($tokenData));
        }
        
        // Get Profile
        $profile = oauth_get("https://graph.facebook.com/me?fields=id,name,email&access_token=" . $tokenData['access_token']);
        
        $email = $profile['email'] ?? ($profile['id'] . '@facebook.id'); // Fallback if email not shared
        
        $socialUser = [
            'name' => $profile['name'],
            'email' => $email,
            'id' => $profile['id'],
            'provider' => 'FACEBOOK'
        ];
    }
    
    // 3. Login or Register
    if ($socialUser) {
        $email = $socialUser['email'];
        $pid = $socialUser['id'];
        $prov = $socialUser['provider'];
        $name = $socialUser['name'];
        
        // Check if user exists (by email OR by provider_id)
        // We prioritize email matching to link accounts
        $stmt = $conn->prepare("SELECT * FROM clients WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        
        if ($user) {
            // Log them in
            // Optional: Update provider ID if not set
            if (empty($user['provider_id'])) {
                $conn->query("UPDATE clients SET auth_provider='$prov', provider_id='$pid' WHERE id={$user['id']}");
            }
            $_SESSION['client'] = $user;
            
            // If they haven't set a registry location yet (e.g. from older acct), might prompt?
            // For now, redirect to dashboard
            header("Location: index.php");
            exit;
        } else {
            // New User - Need Registry Location
            // We can't ask them here easily without an interstitial page.
            // STRATEGY: Create the account with a default location or NULL, then redirect to profile to fix it.
            // Or show an interstitial form right now.
            
            // Let's show interstitial form
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registry_location'])) {
                 $reg_loc = trim($_POST['registry_location']);
                 if (!$reg_loc) die("Location required");
                 
                 $stmt = $conn->prepare("INSERT INTO clients (name, email, registry_location, auth_provider, provider_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                 $stmt->bind_param("sssss", $name, $email, $reg_loc, $prov, $pid);
                 $stmt->execute();
                 $uid = $stmt->insert_id;
                 
                 $_SESSION['client'] = [
                    'id' => $uid,
                    'name' => $name,
                    'email' => $email,
                    'registry_location' => $reg_loc,
                    'auth_provider' => $prov
                 ];
                 header("Location: index.php");
                 exit;
            }
            
            // Show Form
            ?>
            <!doctype html><html><head><title>Complete Signup</title>
            <link rel="stylesheet" href="assets/app.css">
            <meta name="viewport" content="width=device-width,initial-scale=1"></head><body>
            <div class="login-wrap">
                <div class="login-card">
                    <h3>Almost there, <?= e($name) ?></h3>
                    <p>Please select your preferred registry location to complete your registration.</p>
                    <form method="post">
                        <label>Registry Location</label>
                         <select class="input" name="registry_location" required>
                            <?php 
                                $locs = defined('REGISTRY_LOCATIONS') ? explode(',', REGISTRY_LOCATIONS) : ['Main Registry'];
                                foreach($locs as $l): $l = trim($l); if(!$l) continue;
                            ?>
                                <option value="<?= e($l) ?>"><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div style="height:15px"></div>
                        <button class="btn primary" style="width:100%">Complete Signup</button>
                    </form>
                </div>
            </div>
            </body></html>
            <?php
            exit;
        }
    }
    
} catch (Exception $ex) {
    die("Social Login Error: " . $ex->getMessage());
}
?>
