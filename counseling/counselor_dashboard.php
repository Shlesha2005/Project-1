<?php
session_start();
include 'db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) != 'counselor') {
    header("Location: login.php");
    exit;
}

$counselor_id = $_SESSION['user_id'];
$counselor_name = $_SESSION['name'] ?? 'Counselor';

// Replace this block
$check = $conn->prepare("
    SELECT status 
    FROM counselor 
    WHERE id = ?
");
$check->bind_param("i", $counselor_id);
$check->execute();
$result = $check->get_result();
$row = $result->fetch_assoc();
$status = $row['status'] ?? 'pending';
$check->close();

if ($status !== 'approved') {
    echo "<div style='text-align:center; margin:100px auto; max-width:600px; padding:30px; background:#fff3cd; border:1px solid #ffeeba; border-radius:8px; color:#856404; font-size:1.2rem;'>
          <h2>Your account is still pending approval</h2>
          <p>Admin has not yet reviewed your registration.<br>Please wait or contact support.</p>
          </div>";
    exit;
}

// FETCH SPECIALIZATIONS (ADMIN CONTROLLED)
$spec_result = $conn->query("SELECT name FROM specializations");

$section = isset($_GET['section']) ? strtolower($_GET['section']) : 'dashboard';

// --- NOTIFICATIONS LOGIC ---
$notif_result = null;
if ($section === 'notifications') {
    // Mark as read
    $update = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE receiver_id = ? AND receiver_role = 'counselor'");
    $update->bind_param("i", $counselor_id);
    $update->execute();
    $update->close();

    // Fetch notifications
    $notif_stmt = $conn->prepare("SELECT message, created_at FROM notifications WHERE receiver_id = ? AND receiver_role = 'counselor' ORDER BY created_at DESC");
    $notif_stmt->bind_param("i", $counselor_id);
    $notif_stmt->execute();
    $notif_result = $notif_stmt->get_result();
}

// UNREAD COUNT FOR RED DOT
$notif_count = 0;
$count_stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE receiver_id = ? AND receiver_role = 'counselor' AND is_read = 0");
$count_stmt->bind_param("i", $counselor_id);
$count_stmt->execute();
$count_stmt->bind_result($notif_count);
$count_stmt->fetch();
$count_stmt->close();

// UPCOMING CONFIRMED (right sidebar) + student_id for clickable link
$upcoming_stmt = $conn->prepare("
    SELECT a.date, u.name AS student_name, u.id AS student_id
    FROM appointments a
    JOIN users u ON a.student_id = u.id
    WHERE a.counselor_id = ? AND a.status = 'confirmed'
    ORDER BY a.date ASC LIMIT 5
");
$upcoming_res = null;
if ($upcoming_stmt) {
    $upcoming_stmt->bind_param("i", $counselor_id);
    $upcoming_stmt->execute();
    $upcoming_res = $upcoming_stmt->get_result();
    $upcoming_stmt->close();
}

// PROFILE DATA (with safe default)
$profile_stmt = $conn->prepare("
    SELECT phone, specialization, bio, experience_years, available_days, available_time, profile_pic
    FROM counselor WHERE id = ?
");
$profile_stmt->bind_param("i", $counselor_id);
$profile_stmt->execute();
$profile_result = $profile_stmt->get_result();
$profile_data = $profile_result->fetch_assoc() ?? [];
$profile_stmt->close();

// SAVE PROFILE
$profile_message = '';
if ($_SERVER["REQUEST_METHOD"] === "POST" && $section === 'profile') {
    $phone = trim($_POST['phone'] ?? '');
    $specialization = trim($_POST['specialization'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $experience_years = (int)($_POST['experience_years'] ?? 0);
    $days_array = $_POST['available_days'] ?? [];
    $available_days = !empty($days_array) ? implode(',', $days_array) : null;
    $slots_array = $_POST['available_time'] ?? [];
    $available_time = !empty($slots_array) ? implode(',', $slots_array) : null;

    // --- START: NEW IMAGE UPLOAD LOGIC ---
    $profile_pic = $profile_data['profile_pic'] ?? 'default.png'; // Default value
    
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png'];
        $filename = $_FILES['profile_image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            // Create unique name: e.g., counselor_1_17123456.jpg
            $new_filename = "counselor_" . $counselor_id . "_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], "uploads/" . $new_filename)) {
                $profile_pic = $new_filename;
            }
        } else {
            $profile_message = '<div class="error">Invalid image type. Use JPG or PNG.</div>';
        }
    }
    // --- END: NEW IMAGE UPLOAD LOGIC ---

    if ($phone && !preg_match('/^9[0-9]{9}$/', $phone)) {
        $profile_message = '<div class="error">Phone must start with 9 and be 10 digits</div>';
    } else {
        // We added "profile_pic = ?" to the SQL list
        $save_stmt = $conn->prepare("
            UPDATE counselor SET
                phone = ?, specialization = ?, bio = ?,
                experience_years = ?, available_days = ?, available_time = ?, profile_pic = ?
            WHERE id = ?
        ");
        
        // Note: Added an extra "s" in the first part and added $profile_pic variable
        $save_stmt->bind_param("sssisssi", $phone, $specialization, $bio, $experience_years, $available_days, $available_time, $profile_pic, $counselor_id);
       
        if ($save_stmt->execute()) {
            $profile_message = '<div class="success">Profile updated successfully!</div>';
            // Update the local variables so the new image shows on the page immediately
            $profile_data['profile_pic'] = $profile_pic;
            $profile_data['phone'] = $phone;
            $profile_data['specialization'] = $specialization;
            $profile_data['bio'] = $bio;
            $profile_data['experience_years'] = $experience_years;
            $profile_data['available_days'] = $available_days;
            $profile_data['available_time'] = $available_time;
        } else {
            $profile_message = '<div class="error">Failed to update profile.</div>';
        }
        $save_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>GuideMe | Counselor Dashboard</title>
  <style>
   * { 
    margin:0; 
    padding:0; 
    box-sizing:border-box; 
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; 
}
    body { background:#f9fbfd; height:100vh; overflow:hidden; }
    header { height:75px; background:#fff; display:flex; align-items:center; padding:0 40px; box-shadow:0 2px 10px rgba(0,0,0,0.05); }
    .logo { font-size:24px; font-weight:700; color:#2e6f40; }
    .wrapper { display:flex; height:calc(100vh - 75px); }
    .sidebar { width:260px; background:#fff; padding:30px 20px; border-right:1px solid #eee; display:flex; flex-direction:column; }
    .menu { padding:12px 18px; border-radius:12px; text-decoration:none; color:#555; font-weight:500; margin-bottom:8px; font-size:14px; position:relative; display:block; }
    .menu.active, .menu:hover { background:#f0f7f1; color:#2e6f40; }
    .red-dot { width:8px; height:8px; background:#ff3b30; border-radius:50%; position:absolute; right:18px; top:18px; animation:pulse 1.5s infinite; }
    @keyframes pulse { 0% { box-shadow:0 0 0 0 rgba(255,59,48,0.7); } 70% { box-shadow:0 0 0 8px rgba(255,59,48,0); } 100% { box-shadow:0 0 0 0 rgba(255,59,48,0); } }
    .main { flex:1; padding:40px; display:flex; gap:30px; overflow-y:auto; }
    .left { flex:1; }
    .right { width:320px; }
    h1 { font-size:28px; font-weight:700; margin-bottom:20px; color:#111; }
    h2 { font-size:22px; margin-bottom:16px; }
    form { background:#fff; padding:24px; border-radius:16px; border:1px solid #eee; max-width:580px; }
    label { font-size:13px; font-weight:600; color:#555; display:block; margin:18px 0 6px; }
    input, select, textarea { width:100%; padding:11px; border:1px solid #d1d5db; border-radius:8px; font-size:14px; }
    .btn-save { background:#2e6f40; color:white; border:none; padding:12px 24px; border-radius:8px; font-weight:600; cursor:pointer; margin-top:20px; }
    .success { color:#2e6f40; background:#f0f7f1; padding:12px; border-radius:8px; margin-bottom:20px; }
    .error { color:#c53030; background:#fee2e2; padding:12px; border-radius:8px; margin-bottom:20px; }
    table { width:100%; border-collapse:collapse; margin-top:16px; }
    th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #eee; }
    th { background:#f8f9fa; font-weight:600; color:#555; }
    tr:hover { background:#f9fff9; }
    .status-pending { color:#f39c12; font-weight:600; }
    .status-confirmed { color:#27ae60; font-weight:600; }
    .status-cancelled, .status-rejected { color:#e74c3c; font-weight:600; }
    button { padding:8px 16px; border:none; border-radius:6px; cursor:pointer; font-weight:500; }
    button[value="accept"] { background:#2e6f40; color:white; }
    button[value="reject"] { background:#e74c3c; color:white; margin-left:8px; }
    .notif-card { background:#fff; padding:16px 20px; border-radius:12px; border-left:4px solid #2e6f40; margin-bottom:12px; box-shadow:0 2px 6px rgba(0,0,0,0.05); }
    .notif-card p { margin:0 0 8px; font-size:15px; }
    .notif-card small { color:#777; font-size:13px; }
    .days-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:12px; margin:12px 0; }
    .day-checkbox { display:flex; align-items:center; gap:8px; padding:10px; border:1px solid #e0e0e0; border-radius:8px; cursor:pointer; }
    .day-checkbox:hover { background:#f9fff9; border-color:#a8d5b5; }
    .appt-box { background:#fff; padding:20px; border-radius:16px; border:1px solid #eee; }
    .appt-item { display:flex; align-items:center; padding:12px 0; border-bottom:1px solid #f0f0f0; }
    .date-sq { width:50px; text-align:center; margin-right:16px; color:#2e6f40; }
    .date-sq b { font-size:20px; display:block; }
    .date-sq span { font-size:12px; text-transform:uppercase; }
    .profile-link { color:#2e6f40; text-decoration:none; font-weight:600; }
    .profile-link:hover { text-decoration:underline; }
  .action-buttons {
  display: flex;
  gap: 12px;
  align-items: center;
}

.action-buttons button {
  padding: 10px 20px;
  border-radius: 10px;
  font-size: 13px;
  font-weight: 600;
  border: none;
  cursor: pointer;
  transition: all 0.2s ease;
}

.action-buttons button[value="accept"] {
  background: #2e6f40;
  color: #fff;
}

.action-buttons button[value="accept"]:hover {
  background: #255a34;
}

.action-buttons button[value="reject"] {
  background: #e74c3c;
  color: #fff;
}

.action-buttons button[value="reject"]:hover {
  background: #c0392b;
}

  </style>

</head>
<body>

<header><div class="logo">GuideMe</div></header>

<div class="wrapper">
  <aside class="sidebar">
    <div style="padding:0 18px 20px; border-bottom:1px solid #eee; margin-bottom:20px; display:flex; align-items:center; gap:12px;">
    <img src="uploads/<?php echo !empty($profile_data['profile_pic']) ? $profile_data['profile_pic'] : 'default.png'; ?>" 
         style="width:45px; height:45px; border-radius:50%; object-fit:cover;">
    <div style="font-weight:700; font-size:14px; color:#333;"><?php echo htmlspecialchars($counselor_name); ?></div>
</div>
    <a href="?section=dashboard" class="menu <?php echo $section=='dashboard'?'active':''; ?>">Dashboard</a>
    <a href="?section=appointments" class="menu <?php echo $section=='appointments'?'active':''; ?>">Appointments</a>
    <a href="?section=notifications" class="menu <?php echo $section=='notifications'?'active':''; ?>">
      Notifications <?php if($notif_count > 0): ?><span class="red-dot"></span><?php endif; ?>
    </a>
    <a href="?section=feedback" class="menu <?php echo $section=='feedback'?'active':''; ?>">Student Feedback</a>
    <a href="?section=profile" class="menu <?php echo $section=='profile'?'active':''; ?>">My Profile</a>
    <a href="?section=history" class="menu <?= $section=='history'?'active':'' ?>">Session History</a>
    <a href="logout.php" class="menu" style="color:#ff3b30; margin-top:auto;">Logout</a>
  </aside>

  <main class="main">
    <div class="left">

      <?php if ($section === 'dashboard'): ?>
        <h2 style="color:#888; font-size:16px; font-weight:500;">Overview</h2>
        <div style="margin-bottom: 20px;">
    <img src="uploads/<?php echo !empty($profile_data['profile_pic']) ? $profile_data['profile_pic'] : 'default.png'; ?>" 
         style="width:100px; height:100px; border-radius:20px; object-fit:cover; border:3px solid #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.08);">
</div>
        <h1>Welcome, <?php echo htmlspecialchars($counselor_name); ?></h1>
        <p style="color:#888; font-size:16px; margin-top:-10px;">
          <?php echo htmlspecialchars($profile_data['specialization'] ?? 'Counselor'); ?> •
          <?php echo $profile_data['experience_years'] ?? 0; ?> yrs experience
        </p>
        <div style="background:#2e6f40; color:#fff; padding:32px; border-radius:20px; margin:24px 0 40px 0;">
          <h3 style="margin:0 0 16px 0; font-size:20px;">Your Profile Summary</h3>
          <p><strong>Phone:</strong> <?php echo htmlspecialchars($profile_data['phone'] ?? 'Not set'); ?></p>
          <p><strong>Career Guidance Field:</strong> <?php echo htmlspecialchars($profile_data['specialization'] ?? 'Not set'); ?></p>
          <p><strong>Experience:</strong> <?php echo $profile_data['experience_years'] ?? 0; ?> years</p>
          <p><strong>Available Days:</strong> <?php echo htmlspecialchars($profile_data['available_days'] ?? 'Not set'); ?></p>
          <p><strong>Available Time:</strong> <?php echo htmlspecialchars($profile_data['available_time'] ?? 'Not set'); ?></p>
          <p><strong>Bio:</strong> <?php echo nl2br(htmlspecialchars($profile_data['bio'] ?? 'No bio yet')); ?></p>
          <a href="?section=profile" style="display:inline-block; margin-top:20px; background:#fff; color:#2e6f40; padding:10px 20px; border-radius:30px; text-decoration:none; font-weight:600; font-size:14px;">
            Edit Profile
          </a>
        </div>

      <?php elseif ($section === 'profile'): ?>
        <h1>My Profile</h1>
        <?php if ($profile_message): echo $profile_message; endif; ?>
<form method="POST" enctype="multipart/form-data">
  <label>Profile Picture</label>
<div style="display:flex; align-items:center; gap:20px; margin-bottom:15px; background:#f4f7f4; padding:15px; border-radius:12px;">
    <img src="uploads/<?php echo !empty($profile_data['profile_pic']) ? $profile_data['profile_pic'] : 'default.png'; ?>" 
         style="width:80px; height:80px; border-radius:50%; object-fit:cover; border:3px solid #2e6f40;">
    
    <div>
        <input type="file" name="profile_image" style="border:none; padding:0;">
        <small style="display:block; color:#777; margin-top:5px;">Upload a professional photo (JPG/PNG)</small>
    </div>
</div>
            <label>Phone (must start with 9, 10 digits)</label>
          <input type="text" name="phone" value="<?php echo htmlspecialchars($profile_data['phone'] ?? ''); ?>" placeholder="9XXXXXXXXX">

          <label>Career Guidance Field / Specialization</label>
          <select name="specialization">
            <option value="">-- Select your main area --</option>
            <?php while($s = $spec_result->fetch_assoc()): ?>
              <option value="<?php echo htmlspecialchars($s['name']); ?>"
                <?php echo ($profile_data['specialization'] ?? '') === $s['name'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($s['name']); ?>
              </option>
            <?php endwhile; ?>
          </select>

          <label>Bio</label>
          <textarea name="bio" rows="5"><?php echo htmlspecialchars($profile_data['bio'] ?? ''); ?></textarea>

          <label>Experience (years)</label>
          <input type="number" name="experience_years" min="0" value="<?php echo htmlspecialchars($profile_data['experience_years'] ?? 0); ?>">

          <label>Available Days</label>
          <div class="days-grid">
            <?php
            $days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
            $selected_days = !empty($profile_data['available_days']) ? explode(',', $profile_data['available_days']) : [];
            foreach ($days as $day):
            ?>
              <label class="day-checkbox">
                <input type="checkbox" name="available_days[]" value="<?php echo $day; ?>" <?php echo in_array($day, $selected_days) ? 'checked' : ''; ?>>
                <?php echo $day; ?>
              </label>
            <?php endforeach; ?>
          </div>
<label>Available Time Slots (Select multiple)</label>
<div class="days-grid">
    <?php
    // These are your three specific slots
    $time_options = [
        "11:00 AM" => "11:00 AM - 12:30 PM",
        "01:00 PM" => "1:00 PM - 2:30 PM",
        "03:00 PM" => "3:00 PM - 4:30 PM"
    ];

    // Convert the string from DB (e.g. "11:00 AM,01:00 PM") into an array to check the boxes
    $selected_slots = !empty($profile_data['available_time']) ? explode(',', $profile_data['available_time']) : [];
    
    foreach ($time_options as $value => $label):
    ?>
      <label class="day-checkbox">
        <input type="checkbox" name="available_time[]" value="<?php echo $value; ?>" 
          <?php echo in_array($value, $selected_slots) ? 'checked' : ''; ?>>
        <?php echo $label; ?>
      </label>
    <?php endforeach; ?>
</div>

          <button type="submit" class="btn-save">Save Changes</button>
    </form>
    <?php elseif ($section === 'history'): ?>
    <h1>Session History</h1>
    <p style="font-size: 14px; color: #666; margin-bottom: 20px;">Review past sessions that have been completed, cancelled, or rejected.</p>
    
    <table>
        <thead>
            <tr style="background: #f4f7f4;">
                <th>Student</th>
                <th>Date & Time</th>
                <th>Final Status</th>
            </tr>
        </thead>
        <tbody>
        <?php
        // Fetch only finished sessions
        $hist_stmt = $conn->prepare("
            SELECT a.id, a.date, a.status, u.name AS student_name, u.email 
            FROM appointments a
            JOIN users u ON a.student_id = u.id
            WHERE a.counselor_id = ? 
            AND a.status IN ('completed', 'cancelled', 'rejected')
            ORDER BY a.date DESC
        ");
        
        if($hist_stmt) {
            $hist_stmt->bind_param("i", $counselor_id);
            $hist_stmt->execute();
            $res = $hist_stmt->get_result();

            if($res->num_rows == 0): ?>
                <tr><td colspan="3" style="text-align:center; padding:40px; color:#999; background:#fff;">No history found.</td></tr>
            <?php else: 
                while($row = $res->fetch_assoc()): ?>
                <tr>
                    <td>
                        <b><?= htmlspecialchars($row['student_name']) ?></b><br>
                        <small style="color:#888;"><?= htmlspecialchars($row['email']) ?></small>
                    </td>
                    <td><?= date('M d, Y | g:i A', strtotime($row['date'])) ?></td>
                    <td>
                        <?php 
                        $s = strtolower($row['status']);
                        if($s == 'completed') echo '<span class="status-confirmed">Completed ✅</span>';
                        elseif($s == 'cancelled') echo '<span class="status-cancelled">Cancelled</span>';
                        elseif($s == 'rejected') echo '<span class="status-rejected">Rejected ❌</span>';
                        ?>
                    </td>
                </tr>
            <?php endwhile; endif;
            $hist_stmt->close();
        } else {
            echo "<tr><td colspan='3' style='color:red;'>SQL Error: " . htmlspecialchars($conn->error) . "</td></tr>";
        }
        ?>
        </tbody>
    </table>

      <?php elseif ($section === 'notifications'): ?>
        <h1>Notifications</h1>
        <?php if ($notif_result && $notif_result->num_rows > 0): ?>
          <?php while ($n = $notif_result->fetch_assoc()): ?>
            <div class="notif-card">
              <p><?php echo htmlspecialchars($n['message']); ?></p>
              <small><?php echo date('F j, Y - g:i A', strtotime($n['created_at'])); ?></small>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <p style="color:#999; text-align:center; margin-top:40px;">No notifications yet.</p>
        <?php endif; ?>

      <?php elseif ($section === 'appointments'): ?>
        <h1>Appointments</h1>
        <?php
        $appt_stmt = $conn->prepare("
SELECT a.id, a.date, a.status,
       u.name AS student_name, u.email, u.id AS student_id

            FROM appointments a
            JOIN users u ON a.student_id = u.id
            WHERE a.counselor_id = ?
            ORDER BY a.date DESC
        ");
        $appt_stmt->bind_param("i", $counselor_id);
        $appt_stmt->execute();
        $appt_result = $appt_stmt->get_result();
        ?>
        <table>
          <thead>
            <tr>
              <th>Student</th>
              <th>Date & Time</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($appt_result->num_rows > 0): ?>
              <?php while ($row = $appt_result->fetch_assoc()): ?>
                <tr>
                  <td>
                    <a href="view_student_profile.php?id=<?php echo $row['student_id']; ?>" class="profile-link">
                      <b><?php echo htmlspecialchars($row['student_name']); ?></b>
                    </a><br>
                    <small><?php echo htmlspecialchars($row['email']); ?></small>
                  </td>
                  <td><?php echo date('M d, Y | g:i A', strtotime($row['date'])); ?></td>
                  <td class="status-<?php echo strtolower($row['status']); ?>"><?php echo ucfirst($row['status']); ?></td>
        <td>
<?php
$status_clean = strtolower(trim($row['status'] ?? ''));

if ($status_clean === 'pending') {
?>
    <form action="update_appointment.php" method="POST" class="action-buttons">
        <input type="hidden" name="appointment_id" value="<?php echo $row['id']; ?>">
        <button type="submit" name="action" value="accept">Accept</button>
        <button type="submit" name="action" value="reject">Reject</button>
    </form>

<?php
} elseif ($status_clean === 'confirmed') {
?>
    <form action="update_appointment.php" method="POST">
        <input type="hidden" name="appointment_id" value="<?php echo $row['id']; ?>">
        <button type="submit" name="mark_completed"
            onclick="return confirm('Mark this session as completed?');">
            Mark Completed
        </button>
    </form>

<?php
} elseif ($status_clean === 'completed') {
    echo '<span style="color:green; font-weight:600;">Completed ✅</span>';
} else {
    echo '-';
}
?>

</td>




                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="4" style="text-align:center; padding:60px; color:#777;">No appointments yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
        <?php $appt_stmt->close(); ?>
        

      <?php elseif ($section === 'feedback'): ?>
        <h1>Student Feedback</h1>
        <?php
        $fb_stmt = $conn->prepare("
            SELECT f.message, f.rating, f.submitted_at, u.name AS student_name, u.email, u.id AS student_id
            FROM feedback f
            LEFT JOIN users u ON f.student_id = u.id
            WHERE f.counselor_id = ?
            ORDER BY f.submitted_at DESC
        ");
        $fb_stmt->bind_param("i", $counselor_id);
        $fb_stmt->execute();
        $fb_result = $fb_stmt->get_result();
        ?>
        <table>
          <thead>
            <tr>
              <th>Student</th>
              <th>Rating</th>
              <th>Message</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($fb_result && $fb_result->num_rows > 0): ?>
              <?php while ($row = $fb_result->fetch_assoc()): ?>
                <tr>
                  <td>
                    <a href="view_student_profile.php?id=<?php echo $row['student_id'] ?? 0; ?>" class="profile-link">
                      <b><?php echo htmlspecialchars($row['student_name'] ?: $row['email']); ?></b>
                    </a>
                  </td>
                  <td><?php echo $row['rating']; ?>/5</td>
                  <td><?php echo nl2br(htmlspecialchars($row['message'])); ?></td>
                  <td><?php echo date('M d, Y', strtotime($row['submitted_at'])); ?></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="4" style="text-align:center; padding:60px; color:#777;">No feedback yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
        <?php $fb_stmt->close(); ?>
      <?php endif; ?>

    </div>

    <div class="right">
      <div class="appt-box">
        <h3 style="font-size:11px; color:#aaa; margin-bottom:20px; text-transform:uppercase; letter-spacing:1px;">Upcoming Sessions</h3>
        <?php if ($upcoming_res && $upcoming_res->num_rows > 0): ?>
          <?php while ($row = $upcoming_res->fetch_assoc()): 
            $d = new DateTime($row['date']);
          ?>
            <div class="appt-item">
              <div class="date-sq"><b><?php echo $d->format('j'); ?></b><span><?php echo $d->format('D'); ?></span></div>
              <div>
                <a href="view_student_profile.php?id=<?php echo $row['student_id']; ?>" class="profile-link">
                  <b style="font-size:14px; color:#333;"><?php echo htmlspecialchars($row['student_name']); ?></b>
                </a><br>
                <small style="color:#888;"><?php echo $d->format('g:i A'); ?></small>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <p style="text-align:center; color:#ccc; font-size:13px; padding:20px 0;">No confirmed appointments.</p>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>

<?php
if (isset($notif_result) && $notif_result) $notif_result->close();
if (isset($upcoming_res) && $upcoming_res) $upcoming_res->close();
$conn->close();
?>

</body>
</html>