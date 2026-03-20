<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$section = $_GET['section'] ?? 'dashboard';

// ================= HANDLE ALL ACTIONS =================

// Pending Counselors - Approve / Reject / Delete
if (isset($_GET['approve_counselor'])) {
    $id = (int)$_GET['approve_counselor'];
    $conn->query("UPDATE counselor SET status='approved' WHERE id=$id");
    header("Location: admin_dashboard.php?section=pending_counselors");
    exit;
}
if (isset($_GET['reject_counselor'])) {
    $id = (int)$_GET['reject_counselor'];
    $conn->query("UPDATE counselor SET status='rejected' WHERE id=$id");
    header("Location: admin_dashboard.php?section=pending_counselors");
    exit;
}
if (isset($_GET['del_pending_counselor'])) {
    $id = (int)$_GET['del_pending_counselor'];
    $conn->query("DELETE FROM counselor WHERE id=$id AND status='pending'");
    header("Location: admin_dashboard.php?section=pending_counselors");
    exit;
}

// Delete Appointment
if (isset($_GET['del_appointment'])) {
    $id = (int)$_GET['del_appointment'];
    $conn->query("DELETE FROM appointments WHERE id=$id");
    header("Location: admin_dashboard.php?section=appointments");
    exit;
}

// Site Settings - Update
if (isset($_POST['update_settings'])) {
    $site_title = trim($_POST['site_title']);
    $contact_email = trim($_POST['contact_email']);
    
    $conn->query("REPLACE INTO settings (setting_key, setting_value) VALUES ('site_title', '$site_title')");
    $conn->query("REPLACE INTO settings (setting_key, setting_value) VALUES ('contact_email', '$contact_email')");
    
    header("Location: admin_dashboard.php?section=settings");
    exit;
}

// Delete Counselor
if (isset($_GET['del_counselor'])) {
    $id = (int)$_GET['del_counselor'];
    $conn->query("DELETE FROM appointments WHERE counselor_id=$id");
    $conn->query("DELETE FROM notifications WHERE receiver_role='counselor' AND receiver_id=$id");
    $conn->query("DELETE FROM counselor WHERE id=$id");
    header("Location: admin_dashboard.php?section=counselors");
    exit;
}

// Delete Student
// Delete Student – now includes feedback cleanup
if (isset($_GET['del_student'])) {
    $id = (int)$_GET['del_student'];

    // 1. Delete dependent records (in correct order)
    $conn->query("DELETE FROM appointments   WHERE student_id = $id");
    $conn->query("DELETE FROM notifications  WHERE receiver_role = 'student' AND receiver_id = $id");
    $conn->query("DELETE FROM feedback       WHERE student_id = $id");   // ← This line was missing!

    // 2. Now safe to delete the student
    $result = $conn->query("DELETE FROM users WHERE id = $id AND role = 'student'");

    // 3. Check success and redirect with message
    if ($result && $conn->affected_rows > 0) {
        header("Location: admin_dashboard.php?section=students&msg=Student+deleted+successfully");
    } else {
        header("Location: admin_dashboard.php?section=students&msg=Delete+failed+-+student+not+found+or+other+error");
    }
    exit;
}

// Specialization - Add / Delete
if (isset($_POST['add_spec'])) {
    $spec = trim($_POST['spec']);
    if ($spec !== '') {
        $stmt = $conn->prepare("INSERT INTO specializations (name) VALUES (?)");
        if ($stmt) {
            $stmt->bind_param("s", $spec);
            $stmt->execute();
            $stmt->close();
        }
    }
    header("Location: admin_dashboard.php?section=specialization");
    exit;
}
if (isset($_GET['del_spec'])) {
    $id = (int)$_GET['del_spec'];
    $conn->query("DELETE FROM specializations WHERE id=$id");
    header("Location: admin_dashboard.php?section=specialization");
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Admin Dashboard</title>
<style>
    body{margin:0;font-family:Arial;background:#f0fdf4}
    .sidebar{width:240px;height:100vh;position:fixed;background:#166534;color:white;padding:20px;overflow-y:auto}
    .sidebar a{display:block;color:white;text-decoration:none;margin:12px 0;font-weight:600;padding:8px;border-radius:6px}
    .sidebar a:hover{background:#1e7c3e}
    .sidebar a.active{background:#2e8b57}
    .main{margin-left:260px;padding:30px}
    .card{background:white;padding:20px;border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.1);margin-bottom:25px}
    table{width:100%;border-collapse:collapse;margin-top:15px}
    th,td{padding:10px;border-bottom:1px solid #e5e7eb;text-align:left}
    th{background:#f3f4f6}
    h2{color:#166534;margin-top:0}
    .btn{padding:6px 12px;border-radius:6px;text-decoration:none;font-size:14px;margin-right:5px}
    .del{background:#dc2626;color:white}
    .approve{background:#16a34a;color:white}
    .reject{background:#ea580c;color:white}
    .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-bottom:30px}
    .stat-card{background:white;padding:20px;border-radius:10px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,0.08)}
    .stat-card h3{margin:0 0 8px;color:#4b5563}
    .stat-card .number{font-size:2.2rem;color:#166534;font-weight:bold}
    .profile-link{color:#166534;text-decoration:none;font-weight:600}
    .profile-link:hover{text-decoration:underline}
</style>
</head>

<body>

<div class="sidebar">
    <h3>Admin Panel</h3>
    <a href="?section=dashboard" <?php echo $section === 'dashboard' ? 'class="active"' : ''; ?>>Dashboard</a>
    <a href="?section=pending_counselors" <?php echo $section === 'pending_counselors' ? 'class="active"' : ''; ?>>Pending Counselors</a>
    <a href="?section=students" <?php echo $section === 'students' ? 'class="active"' : ''; ?>>Students</a>
    <a href="?section=counselors" <?php echo $section === 'counselors' ? 'class="active"' : ''; ?>>Counselors</a>
    <a href="?section=appointments" <?php echo $section === 'appointments' ? 'class="active"' : ''; ?>>All Appointments</a>
    <a href="?section=feedback" <?php echo $section === 'feedback' ? 'class="active"' : ''; ?>>All Feedback</a>
    <a href="?section=specialization" <?php echo $section === 'specialization' ? 'class="active"' : ''; ?>>Specializations</a>
    <hr style="border-color:#2e8b57;margin:20px 0">
    <a href="logout.php">Logout</a>
</div>

<div class="main">

<?php if ($section === 'dashboard'): 
    // 1. Fetch all counts
    $students = $conn->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetch_row()[0];
    $approved_counselors = $conn->query("SELECT COUNT(*) FROM counselor WHERE status='approved'")->fetch_row()[0];
    
    // FETCH PENDING COUNSELORS COUNT
    $pending_counselors = $conn->query("SELECT COUNT(*) FROM counselor WHERE status='pending'")->fetch_row()[0];
    
    $pending_appts = $conn->query("SELECT COUNT(*) FROM appointments WHERE status='pending'")->fetch_row()[0];
    $total_appts = $conn->query("SELECT COUNT(*) FROM appointments")->fetch_row()[0];
?>

    <h2>Admin Dashboard</h2>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Students</h3>
            <div class="number"><?php echo $students; ?></div>
        </div>

        <a href="?section=pending_counselors" style="text-decoration:none;">
            <div class="stat-card" style="border: 2px solid #ea580c;">
                <h3 style="color: #ea580c;">Pending Counselors</h3>
                <div class="number" style="color: #ea580c;"><?php echo $pending_counselors; ?></div>
               
            </div>
        </a>

        <div class="stat-card">
            <h3>Approved Counselors</h3>
            <div class="number"><?php echo $approved_counselors; ?></div>
        </div>

        <div class="stat-card">
            <h3>Pending Appointments</h3>
            <div class="number"><?php echo $pending_appts; ?></div>
        </div>

        <div class="stat-card">
            <h3>Total Appointments</h3>
            <div class="number"><?php echo $total_appts; ?></div>
        </div>
    </div>

<?php elseif ($section === 'pending_counselors'): ?>
        <h2>Pending Counselor Approvals</h2>
        <?php
        $r = $conn->query("SELECT id,name,email,specialization FROM counselor WHERE status='pending'");
        if ($r->num_rows == 0) {
            echo "<p style='color:#666;text-align:center;padding:40px'>No pending counselors.</p>";
        } else {
        ?>
        <table>
            <tr><th>Name</th><th>Email</th><th>Specialization</th><th>Actions</th></tr>
            <?php while($c = $r->fetch_assoc()): ?>
            <tr>
                <td><a href="admin_view_counselor.php?id=<?php echo $c['id']; ?>" class="profile-link"><?php echo htmlspecialchars($c['name']); ?></a></td>
                <td><?php echo htmlspecialchars($c['email']); ?></td>
                <td><?php echo htmlspecialchars($c['specialization'] ?: '-'); ?></td>
                <td>
                    <a href="?section=pending_counselors&approve_counselor=<?php echo $c['id']; ?>" class="btn approve">Approve</a>
                    <a href="?section=pending_counselors&reject_counselor=<?php echo $c['id']; ?>" class="btn reject">Reject</a>
                    <a href="?section=pending_counselors&del_pending_counselor=<?php echo $c['id']; ?>" class="btn del" onclick="return confirm('Permanently delete?')">Delete</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
        <?php } ?>
    </div>

<?php elseif ($section === 'students'): ?>
    <div class="card">
        <h2>Students</h2>
        <table>
            <tr><th>Name</th><th>Email</th><th>Action</th></tr>
            <?php
            $r = $conn->query("SELECT id,name,email FROM users WHERE role='student'");
            while ($s = $r->fetch_assoc()):
            ?>
            <tr>
                <td><a href="admin_view_student.php?id=<?php echo $s['id']; ?>" class="profile-link"><?php echo htmlspecialchars($s['name']); ?></a></td>
                <td><?php echo htmlspecialchars($s['email']); ?></td>
                <td>
                    <a class="btn del" href="?section=students&del_student=<?php echo $s['id']; ?>" onclick="return confirm('Delete student?')">Delete</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
    </div>

<?php elseif ($section === 'counselors'): ?>
    <div class="card">
        <h2>Counselors</h2>
        <table>
            <tr><th>Name</th><th>Email</th><th>Action</th></tr>
            <?php
            $r = $conn->query("SELECT id,name,email FROM counselor");
            while ($c = $r->fetch_assoc()):
            ?>
            <tr>
                <td><a href="admin_view_counselor.php?id=<?php echo $c['id']; ?>" class="profile-link"><?php echo htmlspecialchars($c['name']); ?></a></td>
                <td><?php echo htmlspecialchars($c['email']); ?></td>
                <td>
                    <a class="btn del" href="?section=counselors&del_counselor=<?php echo $c['id']; ?>" onclick="return confirm('Delete counselor?')">Delete</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
    </div>

<?php elseif ($section === 'appointments'): ?>
    <div class="card">
        <h2>All Appointments</h2>
        <?php
        $r = $conn->query("
            SELECT a.id, a.date, a.status, 
                   u.name AS student_name, c.name AS counselor_name,
                   u.id AS student_id, c.id AS counselor_id
            FROM appointments a
            JOIN users u ON a.student_id = u.id
            JOIN counselor c ON a.counselor_id = c.id
            ORDER BY a.date DESC
        ");
        if ($r->num_rows == 0) {
            echo "<p style='color:#666;text-align:center;padding:40px'>No appointments yet.</p>";
        } else {
        ?>
        <table>
            <tr><th>Date & Time</th><th>Student</th><th>Counselor</th><th>Status</th><th>Action</th></tr>
            <?php while($a = $r->fetch_assoc()): ?>
            <tr>
                <td><?php echo date('d M Y g:i A', strtotime($a['date'])); ?></td>
                <td><a href="admin_view_student.php?id=<?php echo $a['student_id']; ?>" class="profile-link"><?php echo htmlspecialchars($a['student_name']); ?></a></td>
                <td><a href="admin_view_counselor.php?id=<?php echo $a['counselor_id']; ?>" class="profile-link"><?php echo htmlspecialchars($a['counselor_name']); ?></a></td>
                <td><strong><?php echo ucfirst($a['status']); ?></strong></td>
                <td>
                    <a href="?section=appointments&del_appointment=<?php echo $a['id']; ?>" 
                       class="btn del" onclick="return confirm('Delete this appointment?')">Delete</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
        <?php } ?>
    </div>

<?php elseif ($section === 'feedback'): ?>
    <div class="card">
        <h2>All Student Feedback</h2>
        <?php
        $r = $conn->query("
            SELECT f.*, u.name AS student_name, c.name AS counselor_name 
            FROM feedback f
            JOIN users u ON f.student_id = u.id
            JOIN counselor c ON f.counselor_id = c.id
            ORDER BY f.submitted_at DESC
        ");
        if ($r->num_rows == 0) {
            echo "<p style='color:#666;text-align:center;padding:40px'>No feedback yet.</p>";
        } else {
        ?>
        <table>
            <tr><th>Student</th><th>Counselor</th><th>Rating</th><th>Message</th><th>Date</th></tr>
            <?php while($f = $r->fetch_assoc()): ?>
            <tr>
                <td><?php echo htmlspecialchars($f['student_name']); ?></td>
                <td><?php echo htmlspecialchars($f['counselor_name']); ?></td>
                <td><?php echo $f['rating']; ?>/5</td>
                <td><?php echo htmlspecialchars(substr($f['message'],0,80)) . (strlen($f['message'])>80?'...':''); ?></td>
                <td><?php echo date('d M Y', strtotime($f['submitted_at'])); ?></td>
            </tr>
            <?php endwhile; ?>
        </table>
        <?php } ?>
    </div>

<?php elseif ($section === 'settings'): 
    $title_res = $conn->query("SELECT setting_value FROM settings WHERE setting_key='site_title'")->fetch_row();
    $email_res = $conn->query("SELECT setting_value FROM settings WHERE setting_key='contact_email'")->fetch_row();
    $site_title = $title_res ? $title_res[0] : 'GuideMe Counseling';
    $contact_email = $email_res ? $email_res[0] : 'support@guideme.edu';
?>

    <div class="card">
        <h2>Site Settings</h2>
        <form method="post">
            <label style="display:block;margin:15px 0 5px;font-weight:bold">Site Title</label>
            <input type="text" name="site_title" value="<?php echo htmlspecialchars($site_title); ?>" style="width:400px;padding:8px">

            <label style="display:block;margin:15px 0 5px;font-weight:bold">Contact Email</label>
            <input type="email" name="contact_email" value="<?php echo htmlspecialchars($contact_email); ?>" style="width:400px;padding:8px">

            <br><br>
            <button name="update_settings" style="padding:10px 20px;background:#16a34a;color:white;border:none;border-radius:6px;cursor:pointer">Save Settings</button>
        </form>
    </div>

<?php endif; ?>

<?php if ($section === 'specialization'): ?>
<div class="card">
<h2>Specializations</h2>
<form method="post">
<input name="spec" required>
<button name="add_spec">Add</button>
</form>
<table>
<?php
$r = $conn->query("SELECT * FROM specializations");
while ($s = $r->fetch_assoc()):
?>
<tr>
<td><?php echo htmlspecialchars($s['name']); ?></td>
<td><a class="btn del" href="?section=specialization&del_spec=<?php echo $s['id']; ?>">Delete</a></td>
</tr>
<?php endwhile; ?>
</table>
</div>
<?php endif; ?>

</div>
</body>
</html>