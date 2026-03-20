<?php
require_once __DIR__ . '/includes/public_header.php';
require_client_login();

$cid = $_SESSION['client']['id'];

// Get recent bookings
$stmt = db_prepare($conn, "SELECT * FROM bookings WHERE client_id = ? ORDER BY booking_date DESC", "i", [$cid]);
$bookings = db_fetch_all($stmt);
$stmt->close();

// Get registrations
$stmt = db_prepare($conn, "SELECT * FROM pending_registrations WHERE client_id = ? ORDER BY created_at DESC", "i", [$cid]);
$regs = db_fetch_all($stmt);
$stmt->close();

?>
<div class="container" style="padding-top:40px;min-height:70vh">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:30px">
        <div>
            <h1 style="font-size:28px">My Account</h1>
            <p style="color:var(--muted)">Manage your applications and appointments</p>
        </div>
        <a href="book.php" class="btn primary">New Appointment</a>
    </div>

    <div class="grid-2">
        <div class="card">
            <h3>Your Registrations</h3>
            <?php if(empty($regs)): ?>
                <p style="color:var(--muted);font-style:italic">No registrations started yet.</p>
                <a href="register.php" class="btn small">Start Registration</a>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Names</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php foreach($regs as $r): ?>
                        <tr>
                            <td><?= e($r['groom_name']) ?> & <?= e($r['bride_name']) ?></td>
                            <td><span class="badge"><?= e($r['status']) ?></span></td>
                            <td><?= date('d/m/y', strtotime($r['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3>Appointments</h3>
            <?php if(empty($bookings)): ?>
                <p style="color:var(--muted);font-style:italic">No upcoming appointments.</p>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Date</th><th>Type</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach($bookings as $b): ?>
                        <tr>
                            <td><?= date('D, d M', strtotime($b['booking_date'])) ?> <br> <span style="font-size:12px;color:var(--muted)"><?= date('h:i A', strtotime($b['booking_time'])) ?></span></td>
                            <td><?= e($b['type']) ?></td>
                            <td><?= e($b['status']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
