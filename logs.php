<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$GLOBALS['page_title'] = 'System Logs';
$GLOBALS['page_subtitle'] = 'Admin-only server logs (errors, DB issues, exceptions)';

$logFile = defined('LOG_FILE') ? LOG_FILE : (__DIR__ . '/logs/app.log');
$linesCount = (int)($_GET['lines'] ?? 300);
if ($linesCount < 50) $linesCount = 50;
if ($linesCount > 2000) $linesCount = 2000;

$q = trim($_GET['q'] ?? '');
$level = trim($_GET['level'] ?? '');

function tail_lines($file, $lines = 200, $chunkSize = 8192, $maxBytes = 262144) {
  if (!is_file($file)) return '';
  $fp = @fopen($file, 'rb');
  if (!$fp) return '';
  $fsize = filesize($file);
  $pos = $fsize;
  $data = '';
  $readBytes = 0;
  $lineCount = 0;

  while ($pos > 0 && $lineCount <= $lines && $readBytes < $maxBytes) {
    $read = $chunkSize;
    if ($pos - $read < 0) $read = $pos;
    $pos -= $read;
    fseek($fp, $pos);
    $chunk = fread($fp, $read);
    $data = $chunk . $data;
    $readBytes += $read;
    $lineCount = substr_count($data, "\n");
  }
  fclose($fp);

  $all = explode("\n", $data);
  $last = array_slice($all, -$lines);
  return implode("\n", $last);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'clear') {
    // Truncate log
    @file_put_contents($logFile, '');
    if (function_exists('audit_log')) {
      $uname = (string)(current_user()['username'] ?? '');
      audit_log($conn, 'LOGS_CLEARED', 'system', null, 'Logs cleared by ' . $uname);
    }
    flash_set('ok', 'Logs cleared.');
    header('Location: logs.php'); exit;
  }
}

if (isset($_GET['download']) && $_GET['download'] === '1') {
  if (!is_file($logFile)) { http_response_code(404); die('Log file not found'); }
  header('Content-Type: text/plain; charset=utf-8');
  header('Content-Disposition: attachment; filename="app.log"');
  header('Content-Length: ' . filesize($logFile));
  readfile($logFile);
  exit;
}

$raw = tail_lines($logFile, $linesCount);
$linesArr = $raw === '' ? [] : explode("\n", $raw);

// Apply filters
$filtered = [];
foreach ($linesArr as $ln) {
  if ($ln === '') continue;
  if ($level !== '' && stripos($ln, " {$level}:") === false) continue;
  if ($q !== '' && stripos($ln, $q) === false) continue;
  $filtered[] = $ln;
}

// highlight helper
function hl($s, $q) {
  if ($q === '') return e($s);
  $safe = e($s);
  $safeQ = preg_quote(e($q), '/');
  return preg_replace('/(' . $safeQ . ')/i', '<mark>$1</mark>', $safe);
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="card no-print">
  <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
    <div style="min-width:160px">
      <label class="label">Lines</label>
      <input class="input" type="number" name="lines" value="<?= (int)$linesCount ?>" min="50" max="2000">
    </div>
    <div style="min-width:220px;flex:1">
      <label class="label">Search</label>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="e.g. DB, EXCEPTION, SQL, file name...">
    </div>
    <div style="min-width:180px">
      <label class="label">Level</label>
      <select class="input" name="level">
        <option value="">All</option>
        <?php foreach (['EXCEPTION','FATAL','DB','PHP'] as $lvl): ?>
          <option value="<?= e($lvl) ?>" <?= $level===$lvl?'selected':'' ?>><?= e($lvl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="align-self:end;display:flex;gap:8px">
      <button class="btn" type="submit">Refresh</button>
      <a class="btn ghost" href="logs.php?download=1">Download</a>
    </div>
  </form>

  <div class="hr"></div>

  <form method="post" style="display:flex;justify-content:space-between;align-items:center;gap:10px">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="clear">
    <div style="color:var(--muted);font-size:13px">
      Showing <b><?= count($filtered) ?></b> line(s) (from last <?= (int)$linesCount ?>).
      Log file: <span style="font-family:ui-monospace,Consolas,monospace"><?= e(basename($logFile)) ?></span>
    </div>
    <button class="btn danger" type="submit" data-msg="Clear the log file?<br>This cannot be undone." onclick="return openModal(event, this, 'danger')">Clear logs</button>
  </form>
</div>

<div class="card" style="margin-top:12px">
  <?php if (!is_file($logFile)): ?>
    <div class="alert warn">No log file found yet. Once an error happens, it will appear at <b>logs/app.log</b>.</div>
  <?php endif; ?>

  <div style="overflow:auto;border:1px solid rgba(255,255,255,.08);border-radius:12px">
    <pre style="margin:0;padding:12px;white-space:pre-wrap;line-height:1.45"><?php
      if (!$filtered) {
        echo '<span style="color:var(--muted)">No matching log lines.</span>';
      } else {
        foreach ($filtered as $ln) {
          echo hl($ln, $q) . "\n";
        }
      }
    ?></pre>
  </div>

  <div style="margin-top:10px;color:var(--muted);font-size:13px">
    Tip: Turn on <b>APP_DEBUG</b> in <code>config/app.php</code> to show detailed errors on screen (for debugging only).
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
