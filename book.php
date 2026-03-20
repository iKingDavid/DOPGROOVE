<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$msg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect data
    $type = $_POST['type'];
    $date = $_POST['date'];
    $time = $_POST['time'];
    
    // Auto fill if logged in
    $cid = is_client_logged_in() ? $_SESSION['client']['id'] : null;
    $reg_loc = is_client_logged_in() ? ($_SESSION['client']['registry_location'] ?? null) : null;
    $c_names = $_POST['names'];
    $c_phone = $_POST['phone'];
    $c_email = $_POST['email'] ?? '';
    
    try {
        // Final check on availability
        $sqlCheck = "SELECT id FROM bookings WHERE booking_date = ? AND booking_time = ? AND status != 'CANCELLED'";
        $types = "ss";
        $params = [$date, $time];
        
        if ($reg_loc) {
            $sqlCheck .= " AND registry_location = ?";
            $types .= "s";
            $params[] = $reg_loc;
        }
        
        $check = db_prepare($conn, $sqlCheck, $types, $params);
        $res = $check->get_result();
        
        if ($res->num_rows > 0) {
            $msg = ['type'=>'danger', 'text'=>'Sorry, that slot was just taken. Please choose another.'];
        } else {
            // Save
            $stmt = $conn->prepare("INSERT INTO bookings (client_id, registry_location, client_names, client_phone, client_email, booking_date, booking_time, type, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', NOW())");
            $stmt->bind_param("isssssss", $cid, $reg_loc, $c_names, $c_phone, $c_email, $date, $time, $type);
            
            if ($stmt->execute()) {
                // Queue Notification
                $text = "Booking Confirmed: $type on " . date('D d M', strtotime($date)) . " at $time. Ref: " . $stmt->insert_id;
                // WhatsApp
                notif_queue($conn, $c_phone, 'WHATSAPP', $text);
                
                // Email
                if ($c_email) {
                    $htmlMsg = "<p>Dear " . e($c_names) . ",</p>";
                    $htmlMsg .= "<p>Your appointment has been successfully booked.</p>";
                    $htmlMsg .= "<ul>";
                    $htmlMsg .= "<li><b>Type:</b> " . e($type) . "</li>";
                    $htmlMsg .= "<li><b>Date:</b> " . date('l, F j, Y', strtotime($date)) . "</li>";
                    $htmlMsg .= "<li><b>Time:</b> " . e($time) . "</li>";
                    $htmlMsg .= "<li><b>Reference:</b> " . $stmt->insert_id . "</li>";
                    $htmlMsg .= "</ul>";
                    $htmlMsg .= "<p>Please arrive 15 minutes early with your documents.</p>";
                    
                    send_email_html($c_email, "Appointment Confirmation - " . APP_NAME, $htmlMsg);
                }

                // Notify Staff/Admin
                $adminMsg = "<p>New Appointment Received</p>";
                $adminMsg .= "<ul>";
                $adminMsg .= "<li><b>Client:</b> " . e($c_names) . " (" . e($c_phone) . ")</li>";
                $adminMsg .= "<li><b>Type:</b> " . e($type) . "</li>";
                $adminMsg .= "<li><b>Date:</b> " . date('l, F j, Y', strtotime($date)) . "</li>";
                $adminMsg .= "<li><b>Time:</b> " . e($time) . "</li>";
                $adminMsg .= "</ul>";
                $adminMsg .= "<p><a href='" . base_url() . "/online_bookings.php'>Manage Bookings</a></p>";
                
                send_email_html(ORG_EMAIL, "New Booking Alert - " . APP_NAME, $adminMsg);
                
                $msg = ['type'=>'ok', 'text'=>'Appointment request submitted! We will confirm shortly.'];
            }
        }
    } catch (Throwable $e) {
        $msg = ['type'=>'danger', 'text'=>'System Error: ' . $e->getMessage()];
        if (function_exists('app_log')) {
            app_log('BOOKING_ERROR', $e->getMessage(), ['post' => $_POST]);
        }
    }
}

// Pre-fill
$pre_name = ''; $pre_phone = ''; $pre_email = '';
if (is_client_logged_in()) {
    $pre_name = $_SESSION['client']['name'];
    $pre_phone = $_SESSION['client']['phone'] ?? '';
    $pre_email = $_SESSION['client']['email'];
}
?>

<style>
/* Calendar Styles */
.calendar-wrapper { display: grid; grid-template-columns: 1fr 300px; gap: 24px; }
@media(max-width:800px) { .calendar-wrapper { grid-template-columns: 1fr; } }

.calendar { background: rgba(255,255,255,0.02); border-radius: 16px; border: 1px solid var(--line); padding: 20px; }
.cal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
.cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 10px; text-align: center; }
.cal-day-name { font-size: 12px; color: var(--muted); font-weight: 600; padding-bottom: 10px; }
.cal-day { 
    aspect-ratio: 1; display: flex; align-items: center; justify-content: center; 
    border-radius: 10px; cursor: pointer; transition: all 0.2s; font-size: 14px;
    background: rgba(255,255,255,0.03);
}
.cal-day:hover:not(.empty):not(.disabled) { background: var(--accent); color: #fff; }
.cal-day.active { background: var(--accent); color: #fff; box-shadow: 0 4px 12px rgba(106,163,255,0.3); }
.cal-day.disabled { opacity: 0.3; cursor: not-allowed; }
.cal-day.today { border: 1px solid var(--accent); }

.slots-panel { background: #0f1525; border-radius: 16px; border: 1px solid var(--line); padding: 20px; }
.slot-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 15px; }
.time-slot {
    padding: 10px; border-radius: 8px; border: 1px solid var(--line); text-align: center;
    cursor: pointer; font-size: 13px; background: rgba(255,255,255,0.02);
}
.time-slot:hover { border-color: var(--accent); }
.time-slot.selected { background: var(--accent); color: #fff; border-color: var(--accent); }
.time-slot.taken { opacity: 0.5; text-decoration: line-through; cursor: not-allowed; pointer-events: none; }

</style>

<div class="container">
     <div style="text-align:center;margin-bottom:30px">
        <h2>Book Appointment</h2>
        <p style="color:var(--muted)">Select a date and time for your visit</p>
    </div>

    <?php if($msg): ?>
        <div class="alert <?= $msg['type'] ?>"><?= $msg['text'] ?></div>
        <?php if($msg['type']=='ok'): ?>
            <div style="margin-top:20px;text-align:center"><a href="client_dashboard.php" class="btn">View My Dashboard</a></div>
            <?php require_once __DIR__ . '/includes/public_footer.php'; exit; ?>
        <?php endif; ?>
    <?php endif; ?>

    <form method="post" id="bookingForm">
        <input type="hidden" name="date" id="inputDate">
        <input type="hidden" name="time" id="inputTime">
        
        <div class="calendar-wrapper">
            <!-- Left: Calendar -->
            <div class="calendar">
                <div class="cal-header">
                    <button type="button" class="btn small" id="prevMonth">&larr;</button>
                    <h3 style="margin:0" id="monthLabel">September 2026</h3>
                    <button type="button" class="btn small" id="nextMonth">&rarr;</button>
                </div>
                <div class="cal-grid" id="calGrid">
                    <!-- JS generated -->
                </div>
            </div>

            <!-- Right: Details & Slots -->
            <div class="slots-panel">
                <h4 style="margin:0 0 15px 0;color:var(--muted)">Select Appointment Type</h4>
                <select class="input" name="type" required style="margin-bottom:20px">
                    <option value="SIGNING">Marriage Signing</option>
                    <option value="COUNSELLING">Counselling Session</option>
                    <option value="NOTICE">Filing of Notice</option>
                    <option value="CUSTOMARY">Customary Registration</option>
                </select>

                <h4 style="margin:0 0 10px 0;color:var(--muted)">Available Times</h4>
                <div id="selectedDateDisplay" style="font-size:13px;margin-bottom:10px;color:var(--accent)">Select a date</div>
                
                <div class="slot-grid" id="slotGrid">
                    <div style="grid-column:1/-1;text-align:center;padding:20px;color:var(--muted);font-size:12px">
                        Please select a date from the calendar.
                    </div>
                </div>
                
                <div id="contactFields" style="display:none;margin-top:25px;border-top:1px solid var(--line);padding-top:20px">
                    <label>Couple / Your Name</label>
                    <input class="input" name="names" value="<?= e($pre_name) ?>" required>
                    <div style="height:10px"></div>
                    <label>Phone</label>
                    <input class="input" name="phone" value="<?= e($pre_phone) ?>" required>
                    
                    <div style="height:20px"></div>
                    <button class="btn primary" style="width:100%">Confirm Booking</button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
const monthLabel = document.getElementById('monthLabel');
const calGrid = document.getElementById('calGrid');
const slotGrid = document.getElementById('slotGrid');
const inputDate = document.getElementById('inputDate');
const inputTime = document.getElementById('inputTime');
const contactFields = document.getElementById('contactFields');
const selectedDateDisplay = document.getElementById('selectedDateDisplay');

// Client Location
const clientLoc = "<?= e($_SESSION['client']['registry_location'] ?? '') ?>";

let currentDate = new Date();
let selectedDateStr = null;

function renderCalendar(date) {
    const year = date.getFullYear();
    const month = date.getMonth();
    
    // First day of month
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0); // Last day of current month
    const daysInMonth = lastDay.getDate();
    const startDay = firstDay.getDay(); // 0 = Sun
    
    monthLabel.textContent = date.toLocaleDateString('default', { month: 'long', year: 'numeric' });
    
    let html = `
        <div class="cal-day-name">Sun</div><div class="cal-day-name">Mon</div>
        <div class="cal-day-name">Tue</div><div class="cal-day-name">Wed</div>
        <div class="cal-day-name">Thu</div><div class="cal-day-name">Fri</div>
        <div class="cal-day-name">Sat</div>
    `;
    
    // Empty cells
    for(let i=0; i<startDay; i++) {
        html += `<div class="cal-day empty"></div>`;
    }
    
    // Days
    const today = new Date();
    today.setHours(0,0,0,0);
    
    for(let d=1; d<=daysInMonth; d++) {
        const checkDate = new Date(year, month, d);
        const isPast = checkDate < today;
        const isWeekend = (checkDate.getDay() === 0 || checkDate.getDay() === 6); // Sun or Sat
        const classes = ['cal-day'];
        
        if (isPast || isWeekend) classes.push('disabled');
        if (checkDate.getTime() === today.getTime()) classes.push('today');
        
        // Format YYYY-MM-DD manually to avoid timezone issues
        const yyyy = year;
        const mm = String(month + 1).padStart(2, '0');
        const changeDay = String(d).padStart(2, '0');
        const dateStr = `${yyyy}-${mm}-${changeDay}`;
        
        if (dateStr === selectedDateStr) classes.push('active');
        
        html += `<div class="${classes.join(' ')}" onclick="selectDate('${dateStr}', this)">${d}</div>`;
    }
    
    calGrid.innerHTML = html;
}

function selectDate(dateStr, el) {
    if (el.classList.contains('disabled')) return;
    
    // Update UI
    document.querySelectorAll('.cal-day').forEach(e => e.classList.remove('active'));
    el.classList.add('active');
    
    selectedDateStr = dateStr;
    inputDate.value = dateStr;
    
    const d = new Date(dateStr);
    selectedDateDisplay.textContent = d.toLocaleDateString('default', { weekday:'long', year:'numeric', month:'long', day:'numeric' });
    
    loadSlots(dateStr);
}

async function loadSlots(dateStr) {
    slotGrid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:10px">Loading...</div>';
    contactFields.style.display = 'none';
    
    try {
        const res = await fetch(`api_slots.php?date=${dateStr}&location=${encodeURIComponent(clientLoc)}`);
        const data = await res.json();
        // Use slots from API if available, else fallback (removed 13:00 from fallback too just in case)
        const allSlots = data.all_slots || ['09:00', '10:00', '11:00', '12:00', '14:00', '15:00', '16:00'];
        
        slotGrid.innerHTML = '';
        
        if (data.is_weekend) {
             slotGrid.innerHTML = '<div style="grid-column:1/-1;text-align:center;color:var(--warn)">Closed on weekends</div>';
             return;
        }
        
        allSlots.forEach(time => {
            const isTaken = data.booked.includes(time);
            const displayTime = tConvert(time);
            
            const div = document.createElement('div');
            div.className = `time-slot ${isTaken ? 'taken' : ''}`;
            div.textContent = displayTime;
            if(!isTaken) {
                div.onclick = () => selectTime(time, div);
            }
            slotGrid.appendChild(div);
        });
        
    } catch(e) {
        slotGrid.innerHTML = 'Error loading slots';
    }
}

function selectTime(time, el) {
    document.querySelectorAll('.time-slot').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    inputTime.value = time;
    contactFields.style.display = 'block';
    contactFields.scrollIntoView({behavior: 'smooth'});
}

function tConvert (time) {
  // Check correct time format and split into components
  time = time.toString ().match (/^([01]\d|2[0-3])(:)([0-5]\d)(:[0-5]\d)?$/) || [time];

  if (time.length > 1) { // If time format correct
    time = time.slice (1);  // Remove full string match value
    time[5] = +time[0] < 12 ? ' AM' : ' PM'; // Set AM/PM
    time[0] = +time[0] % 12 || 12; // Adjust hours
  }
  return time.join (''); // return adjusted time or original string
}

// Nav
document.getElementById('prevMonth').onclick = () => {
    currentDate.setMonth(currentDate.getMonth() - 1);
    renderCalendar(currentDate);
};
document.getElementById('nextMonth').onclick = () => {
    currentDate.setMonth(currentDate.getMonth() + 1);
    renderCalendar(currentDate);
};

// Init
renderCalendar(currentDate);

</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
