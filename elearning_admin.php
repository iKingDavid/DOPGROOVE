<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

// Restrict to Admin/Super Admin
$role = $_SESSION['user']['role'] ?? '';
if ($role !== 'ADMIN' && $role !== 'SUPER_ADMIN') {
    http_response_code(403);
    die('Access Denied');
}

$GLOBALS['page_title'] = 'Manage E-Learning';
$GLOBALS['page_subtitle'] = 'Upload videos and documents for counseling';

// Helper for uploads
function handle_upload($file, $dest_dir, $allowed_types) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload failed with code " . $file['error']);
    }
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_types)) {
        throw new Exception("Invalid file type. Allowed: " . implode(', ', $allowed_types));
    }
    
    // Ensure dir exists
    if (!is_dir($dest_dir)) {
        mkdir($dest_dir, 0777, true);
    }
    
    $filename = uniqid() . '_' . preg_replace('/[^a-z0-9\.]/', '', strtolower($file['name']));
    $dest_path = $dest_dir . '/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
        return $dest_path; // Store relative path? Ideally relative to webroot.
        // We will store relative path for DB: "uploads/..."
    }
    throw new Exception("Failed to move uploaded file.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'upload') {
            $title = trim($_POST['title'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $type = $_POST['type'] ?? 'VIDEO';
            $duration = (int)($_POST['duration'] ?? 0);
            
            if (!$title) throw new Exception("Title is required.");
            if (empty($_FILES['file']['name'])) throw new Exception("Please select a file to upload.");
            
            // Handle Main File
            $rel_path = '';
            $upload_base = 'uploads/elearning';
            
            if ($type === 'VIDEO') {
                $rel_path = handle_upload($_FILES['file'], $upload_base, ['mp4', 'webm', 'ogg', 'mov']);
            } elseif ($type === 'AUDIO') {
                $rel_path = handle_upload($_FILES['file'], $upload_base, ['mp3', 'wav', 'm4a']);
            } else {
                $rel_path = handle_upload($_FILES['file'], $upload_base, ['pdf', 'doc', 'docx', 'ppt', 'pptx']);
            }
            
            // Handle Thumbnail (Optional)
            $thumb_path = null;
            if (!empty($_FILES['thumbnail']['name'])) {
                $thumb_path = handle_upload($_FILES['thumbnail'], 'uploads/thumbnails', ['jpg', 'jpeg', 'png', 'webp']);
            }
            
            $stmt = $conn->prepare("INSERT INTO elearning_materials (title, description, type, file_path, thumbnail_path, duration_minutes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssi", $title, $desc, $type, $rel_path, $thumb_path, $duration);
            $stmt->execute();
            
            flash_set('ok', 'Material uploaded successfully!');
            header("Location: elearning_admin.php");
            exit;
        }
        
        if ($action === 'delete') {
            $id = (int)$_POST['id'];
            $stmt = $conn->prepare("SELECT file_path, thumbnail_path FROM elearning_materials WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $item = $stmt->get_result()->fetch_assoc();
            
            if ($item) {
                if (file_exists($item['file_path'])) unlink($item['file_path']);
                if ($item['thumbnail_path'] && file_exists($item['thumbnail_path'])) unlink($item['thumbnail_path']);
                
                $conn->query("DELETE FROM elearning_materials WHERE id = $id");
                flash_set('ok', 'Item deleted.');
            }
            header("Location: elearning_admin.php");
            exit;
        }
        
    } catch (Throwable $e) {
        flash_set('danger', $e->getMessage());
    }
}

// Fetch all materials
$query = "SELECT * FROM elearning_materials ORDER BY created_at DESC";
$materials = db_fetch_all(db_prepare($conn, $query));

require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-2">
    <!-- Upload Form -->
    <div class="card">
        <h3>Upload New Material</h3>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="upload">
            
            <label>Title</label>
            <input class="input" name="title" required placeholder="e.g. Communication Skills 101">
            <div style="height:10px"></div>
            
            <div class="form-row">
                <div>
                    <label>Type</label>
                    <select class="input" name="type" id="typeSelect" onchange="toggleFields()">
                        <option value="VIDEO">Video</option>
                        <option value="AUDIO">Audio</option>
                        <option value="DOCUMENT">Document (PDF)</option>
                    </select>
                </div>
                <div id="durationField">
                    <label>Duration (minutes)</label>
                    <input class="input" type="number" name="duration" value="0">
                </div>
            </div>
            <div style="height:10px"></div>
            
            <label>Description</label>
            <textarea class="input" name="description" placeholder="Brief summary of content..." style="min-height:80px"></textarea>
            <div style="height:10px"></div>
            
            <div style="border:1px dashed var(--line);padding:15px;border-radius:12px;background:rgba(0,0,0,0.2)">
                <label style="color:#fff">File Upload</label>
                <input type="file" name="file" required style="color:var(--muted)">
                <div style="font-size:11px;color:var(--muted);margin-top:5px" id="fileHelp">Supported: MP4, MOV. Max size depends on server.</div>
            </div>
            <div style="height:10px"></div>
            
            <div id="thumbField" style="border:1px dashed var(--line);padding:15px;border-radius:12px;background:rgba(0,0,0,0.2)">
                <label style="color:#fff">Thumbnail Image (Optional)</label>
                <input type="file" name="thumbnail" accept="image/*" style="color:var(--muted)">
            </div>
            <div style="height:15px"></div>
            
            <button type="submit" class="btn primary" style="width:100%">Upload Material</button>
        </form>
    </div>
    
    <!-- Guidelines / Stats -->
    <div class="card">
        <h3>Upload Guidelines</h3>
        <ul style="color:var(--muted);font-size:13px;line-height:1.6;padding-left:20px">
            <li>For <b>Videos</b>, use MP4 format for best compatibility. Ensure file size is reasonable (under 500MB recommended).</li>
            <li>For <b>Documents</b>, PDF is the standard format.</li>
            <li>Thumbnails are highly recommended for videos to look good on the client dashboard.</li>
        </ul>
        
        <div class="hr"></div>
        
        <div class="grid grid-2">
            <div class="kpi">
                <div class="num"><?= count($materials) ?></div>
                <div class="meta">Total Items</div>
            </div>
            <div class="kpi">
                <div class="num">
                    <?php 
                        $totalSub = db_scalar($conn, "SELECT COUNT(*) FROM elearning_subscriptions WHERE status='ACTIVE' AND end_time > NOW()");
                        echo e($totalSub);
                    ?>
                </div>
                <div class="meta">Active Subscribers</div>
            </div>
        </div>
    </div>
</div>

<div style="height:20px"></div>

<div class="card">
    <h3>Library Content</h3>
    <table class="table">
        <thead>
            <tr>
                <th style="width:60px">Img</th>
                <th>Title</th>
                <th>Type</th>
                <th>Duration</th>
                <th>Uploaded</th>
                <th class="actions">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($materials as $m): ?>
            <tr>
                <td>
                    <?php if($m['thumbnail_path']): ?>
                        <img src="<?= e($m['thumbnail_path']) ?>" style="width:40px;height:40px;object-fit:cover;border-radius:4px">
                    <?php else: ?>
                        <div style="width:40px;height:40px;background:rgba(255,255,255,0.05);border-radius:4px"></div>
                    <?php endif; ?>
                </td>
                <td>
                    <b><?= e($m['title']) ?></b>
                    <div style="font-size:11px;color:var(--muted)"><?= e(substr($m['description'], 0, 50)) ?>...</div>
                </td>
                <td><span class="badge info"><?= e($m['type']) ?></span></td>
                <td><?= $m['duration_minutes'] > 0 ? $m['duration_minutes'].'m' : '-' ?></td>
                <td><?= date('d M Y', strtotime($m['created_at'])) ?></td>
                <td class="actions">
                    <form method="post">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $m['id'] ?>">
                        <button class="btn danger small" data-confirm="Delete this item completely?">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($materials)): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--muted)">No materials uploaded yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
function toggleFields() {
    var type = document.getElementById('typeSelect').value;
    var dur = document.getElementById('durationField');
    var thumb = document.getElementById('thumbField');
    var help = document.getElementById('fileHelp');
    
    if (type === 'DOCUMENT') {
        dur.style.display = 'none';
        thumb.style.display = 'none';
        help.innerText = "Supported: PDF, DOCX, PPTX";
    } else {
        dur.style.display = 'block';
        thumb.style.display = 'block';
        if (type === 'AUDIO') help.innerText = "Supported: MP3, WAV, M4A";
        else help.innerText = "Supported: MP4, MOV, WEBM";
    }
}
toggleFields(); // init
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
