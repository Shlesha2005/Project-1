<?php
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    file_put_contents(
        'debug_feedback.txt',
        print_r($_POST, true),
        FILE_APPEND
    );
}


if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) != 'student') {
    header("Location: login.php");
    exit;
}
$selected_appointment_id = isset($_GET['appointment_id'])
    ? (int) $_GET['appointment_id']
    : 0;


$student_id   = $_SESSION['user_id'];
$student_name = $_SESSION['name'];
$section      = isset($_GET['section']) ? strtolower($_GET['section']) : 'dashboard';

// 1. BOOKING LOGIC
if ($_SERVER["REQUEST_METHOD"] == "POST" && $section === 'book') {
    $c_id   = $_POST['counselor_id'];
    $d_only = $_POST['date_only'];
    $t_slot = $_POST['time_slot']; 

    if ($c_id && $d_only && $t_slot) {
        $selected_dt = $d_only . ' ' . $t_slot . ':00';
        $ts          = strtotime($selected_dt);
        
        // Fetch counselor availability for server-side validation
        $check_c = $conn->prepare("SELECT available_days FROM counselor WHERE id = ?");
        $check_c->bind_param("i", $c_id);
        $check_c->execute();
        $c_data = $check_c->get_result()->fetch_assoc();
        $day_name = date('l', $ts); 

        // FIX: Compare against the START of today (midnight) 
        // to avoid issues with current time minutes/seconds
        $today_midnight = strtotime("today 00:00:00");

        if (!str_contains($c_data['available_days'], $day_name)) {
            $error = "Counselor is not available on $day_name.";
        } 
        // Only error if the date is strictly BEFORE today
        elseif (strtotime($d_only) < $today_midnight) {
            $error = "You cannot book a date in the past.";
        }
        else {
            // Check if student already has a pending/confirmed session at this exact time
            $check_double = $conn->prepare("SELECT id FROM appointments WHERE student_id = ? AND date = ? AND status IN ('pending', 'confirmed')");
            $check_double->bind_param("is", $student_id, $selected_dt);
            $check_double->execute();
            if ($check_double->get_result()->num_rows > 0) {
                $error = "You already have a session requested for this time.";
            } else {
              $check_counselor = $conn->prepare("
            SELECT id FROM appointments 
            WHERE counselor_id = ? 
            AND date = ? 
            AND status IN ('pending', 'confirmed')
        ");
        $check_counselor->bind_param("is", $c_id, $selected_dt);
        $check_counselor->execute();
        if ($check_counselor->get_result()->num_rows > 0) {
            $error = "This time slot is already taken by another student.";
        } else {
                // SUCCESS - Insert into DB
                $stmt = $conn->prepare("INSERT INTO appointments (student_id, counselor_id, date, status) VALUES (?, ?, ?, 'pending')");
                $stmt->bind_param("iis", $student_id, $c_id, $selected_dt);
                
                if ($stmt->execute()) {
                    // NOTIFY COUNSELOR
                    $notif_msg = "New request from $student_name for " . date('M d, g:i A', $ts);
                    $notif_stmt = $conn->prepare("INSERT INTO notifications (receiver_id, receiver_role, message, is_read) VALUES (?, 'counselor', ?, 0)");
                    $notif_stmt->bind_param("is", $c_id, $notif_msg);
                    $notif_stmt->execute();

header("Location: student_dashboard.php?section=appointments&success=1");
                    exit;
                    } else {
                $error = "Could not book session. Please try again.";
                }
                $stmt-> close();
            }
            $check_counselor->close();
        }
        $check_double->close();
    }
    $check_c->close();
}
}

// 2. FIXED FEEDBACK LOGIC (Now notifies Counselor)
// 2. FIXED FEEDBACK LOGIC (FINAL)
// ===== FEEDBACK INSERT (FINAL FIX – COPY PASTE) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['counselor_id'], $_POST['appointment_id'], $_POST['message'], $_POST['rating'])
    && $section === 'feedback'
)

 {
    $c_id = (int) $_POST['counselor_id'];
    $msg  = trim($_POST['message']);
    $rate = (int) $_POST['rating'];

    if ($c_id <= 0 || $msg === '' || $rate < 1 || $rate > 5) {
        die("Validation failed");
    }
$appointment_id = (int) $_POST['appointment_id'];

// verify appointment is completed & belongs to this student
$check = $conn->prepare("
    SELECT id FROM appointments
    WHERE id = ?
      AND student_id = ?
      AND counselor_id = ?
      AND status = 'completed'
");
$check->bind_param("iii", $appointment_id, $student_id, $c_id);
$check->execute();
$check->store_result();

if ($check->num_rows === 0) {
    die("Invalid feedback attempt");
}
$check->close();

    $sql = "INSERT INTO feedback 
            (student_id, counselor_id, message, rating, submitted_at)
            VALUES (?, ?, ?, ?, NOW())";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }

    if (!$stmt->bind_param("iisi", $student_id, $c_id, $msg, $rate)) {
        die("Bind failed: " . $stmt->error);
    }

    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }

    $stmt->close();

    // redirect so refresh doesn't resubmit
    header("Location: student_dashboard.php?section=feedback&success=1");
    exit;
}



// 3. PROFILE SAVE LOGIC
if ($_SERVER["REQUEST_METHOD"] == "POST" && $section === 'profile') {
    $phone = trim($_POST['phone'] ?? '');
    $bio   = trim($_POST['bio']   ?? '');

    if ($phone !== '' && !preg_match('/^9[0-9]{9}$/', $phone)) {
        $profile_error = "Invalid phone number. Use 10-digit Nepali mobile format (e.g. 98xxxxxxxx).";
    } else {
        $stmt = $conn->prepare("UPDATE users SET phone = ?, bio = ? WHERE id = ?");
        $stmt->bind_param("ssi", $phone, $bio, $student_id);
        if ($stmt->execute()) {
            $profile_success = "Profile updated successfully!";
            $profile_data['phone'] = $phone;
            $profile_data['bio']   = $bio;
        } else {
            $profile_error = "Could not save changes.";
        }
        $stmt->close();
    }
}

// 4. FETCH PROFILE DATA
$stmt_profile = $conn->prepare("SELECT phone, bio FROM users WHERE id = ?");
$stmt_profile->bind_param("i", $student_id);
$stmt_profile->execute();
$profile_data = $stmt_profile->get_result()->fetch_assoc();
$stmt_profile->close();

// 5. NOTIFICATIONS COUNT
$stmt_notif = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE receiver_id=? AND receiver_role='student' AND is_read=0");
$stmt_notif->bind_param("i", $student_id);
$stmt_notif->execute();
$stmt_notif->bind_result($notif_count);
$stmt_notif->fetch();
$stmt_notif->close();

// 6. UPCOMING APPOINTMENTS
$stmt_up = $conn->prepare("SELECT a.date, c.name FROM appointments a JOIN counselor c ON a.counselor_id = c.id WHERE a.student_id = ? AND a.status = 'confirmed' ORDER BY a.date ASC LIMIT 5");
$stmt_up->bind_param("i", $student_id);
$stmt_up->execute();
$upcoming_res = $stmt_up->get_result();
$stmt_up->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>GuideMe - Student</title>
  
  <style>
    * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    /* This uses professional fonts built into the computer already */
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
}
    body{background:#f9fbfd;height:100vh;overflow:hidden;}
    header{height:65px; background:#fff; display:flex; align-items:center; padding:0 40px; box-shadow:0 2px 10px rgba(0,0,0,0.05); position:relative; z-index:10;}
    .logo{font-size:24px; font-weight:700; color:#2e6f40;}
    .wrapper{display:flex; height:calc(100vh - 65px);}
    .sidebar{width:260px; background:#fff; padding:30px 20px; border-right:1px solid #eee; display:flex; flex-direction:column;}
    .menu{padding:12px 18px; border-radius:12px; text-decoration:none; color:#555; font-weight:500; margin-bottom:8px; font-size:14px; position:relative;}
    .menu.active, .menu:hover{background:#f0f7f1; color:#2e6f40;}
    .red-dot{width:7px; height:7px; background:#ff3b30; border-radius:50%; position:absolute; right:15px; top:18px;}
    .main{flex:1; padding:30px; display:flex; gap:30px; overflow-y:auto;}
    .left{flex:1;} .right{width:320px;}
    h1{font-size:28px; font-weight:700; margin-bottom:20px;}
    form{background:#fff; padding:20px; border-radius:12px; border:1px solid #eee;}
    label{font-size:12px; font-weight:600; color:#888; display:block; margin-bottom:5px;}
    input, select, textarea{width:100%; padding:10px; margin-bottom:15px; border:1px solid #ddd; border-radius:8px; font-size:13px;}
    .btn-green{background:#2e6f40; color:#fff; border:none; padding:12px; border-radius:8px; width:100%; font-weight:600; cursor:pointer;}
    table{width:100%; border-collapse:separate; border-spacing:0 8px;}
    td{background:#fff; padding:15px; border-radius:10px; border:1px solid #eee; font-size:13px;}
    .status-confirmed{color:green; font-weight:700;}
    .status-pending{color:orange; font-weight:700;}
    .appt-box{background:#fff; padding:20px; border-radius:15px; border:1px solid #eee;}
    .appt-item{display:flex; align-items:center; padding:10px 0; border-bottom:1px solid #f9f9f9;}
    .date-sq{width:40px; text-align:center; margin-right:12px; color:#2e6f40;}
    .date-sq b{font-size:18px; display:block;}
  
    .success-msg {
    background: #e6ffed;
    color: #006d32;
    padding: 14px 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    border-left: 4px solid #2e6f40;
}
.error-msg {
    background: #ffebee;
    color: #c62828;
    padding: 14px 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    border-left: 4px solid #c62828;
}
  </style>
</head>
<body>

<header><div class="logo">GuideMe</div></header>

<div class="wrapper">
  <aside class="sidebar">
    <a href="?section=dashboard"     class="menu <?= $section=='dashboard'?'active':'' ?>">Dashboard</a>
    <a href="?section=book"          class="menu <?= $section=='book'?'active':'' ?>">Book Session</a>
    <a href="?section=appointments"  class="menu <?= $section=='appointments'?'active':'' ?>">My Sessions</a>
    <a href="?section=notifications" class="menu <?= $section=='notifications'?'active':'' ?>">
      Notifications <?php if($notif_count > 0): ?><span class="red-dot"></span><?php endif; ?>
    </a>
    <a href="?section=feedback"      class="menu <?= $section=='feedback'?'active':'' ?>">Feedback</a>
    <a href="?section=profile"       class="menu <?= $section=='profile'?'active':'' ?>">My Profile</a>
    <a href="?section=history"       class="menu <?= $section=='history'?'active':''?>">Session History</a>
    <a href="logout.php" class="menu" style="color:#ff3b30; margin-top:auto;">Logout</a>
  </aside>

  <main class="main">
    <div class="left">
      <?php
if (isset($_GET['success'])) {
    echo '<div class="success-msg" style="margin-bottom:20px;">Action completed successfully!</div>';
}
if (isset($error)) {
    echo '<div class="error-msg" style="margin-bottom:20px;">'.$error.'</div>';
}
?>

      <?php if($section === 'dashboard'): ?>
        <h1>Welcome, <?= htmlspecialchars($student_name) ?>!</h1>

        <div style="background:#2e6f40; color:#fff; padding:28px; border-radius:20px; margin:25px 0 35px 0; box-shadow:0 4px 12px rgba(0,0,0,0.15);">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px;">
            <h3 style="margin:0; font-size:18px;">Your Profile</h3>
            <a href="?section=profile" 
               style="background:#fff; color:#2e6f40; padding:8px 18px; border-radius:30px; text-decoration:none; font-weight:600; font-size:13px;">
              Edit Profile
            </a>
          </div>

          <div style="font-size:14px; line-height:1.6;">
            <p style="margin:8px 0;">
              <strong style="display:inline-block; width:90px;">Phone:</strong> 
              <?= $profile_data['phone'] 
                  ? htmlspecialchars($profile_data['phone']) 
                  : '<span style="opacity:0.75;">Not set yet</span>' ?>
            </p>

            <p style="margin:8px 0;">
              <strong style="display:inline-block; width:90px; vertical-align:top;">Bio:</strong><br>
              <?php 
              if (!empty(trim($profile_data['bio'] ?? ''))) {
                  echo nl2br(htmlspecialchars($profile_data['bio']));
              } else {
                  echo '<span style="opacity:0.75;">No bio added yet. Tell others a bit about yourself!</span>';
              }
              ?>
            </p>
          </div>
        </div>

        <div style="background:#2e6f40; color:#fff; padding:30px; border-radius:20px;">
          <h3>Need Guidance?</h3>
          <p style="opacity:0.8; margin:10px 0;">Schedule a session within the next 7 days.</p>
          <a href="?section=book" 
             style="background:#fff; color:#2e6f40; padding:8px 20px; border-radius:30px; text-decoration:none; font-weight:600; font-size:13px; display:inline-block; margin-top:12px;">
            Book Now
          </a>
        </div>

      <?php elseif($section === 'book'): ?>
        <h1>Book Session</h1>
        <?php if(isset($error)) echo "<p style='color:red; font-size:12px;'>$error</p>"; ?>
        <form method="POST">
         <label>Counselor</label>
<select name="counselor_id" id="counselor_select" required onchange="updateAvailableDays()">
  <option value="">-- Choose a Counselor --</option>
  <?php 
    // We added available_time to the query
    $res = $conn->query("SELECT id, name, available_days, available_time FROM counselor WHERE status='approved'"); 
    while($c = $res->fetch_assoc()) {
        // Store days AND slots in data attributes
        echo "<option value='{$c['id']}' 
                data-days='".htmlspecialchars($c['available_days'])."' 
                data-slots='".htmlspecialchars($c['available_time'])."'>
                {$c['name']}
              </option>";
    } 
  ?>
</select>

<p id="days_hint" style="font-size: 12px; color: #2e6f40; margin-top: -10px; margin-bottom: 10px; font-weight: 600;"></p>

<label>Date (Next 7 Days)</label>
<input type="date" name="date_only" id="date_input" 
       min="<?= date('Y-m-d', strtotime('+1 day')) ?>" 
       max="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>

</select>
<label>Available Time Slots</label>
<select name="time_slot" id="time_slot" required>
    <option value="">-- Select a Counselor first --</option>
</select>
          <button type="submit" class="btn-green">Request Session</button>
        </form>

      <?php elseif($section === 'appointments'): ?>
  <h1>My Sessions</h1>
  <table>
    <?php
    $stmt = $conn->prepare("
  SELECT 
    a.id,
    a.date,
    a.status,
   
    c.name
  FROM appointments a
  JOIN counselor c ON a.counselor_id = c.id
  WHERE a.student_id = ?
  ORDER BY a.date DESC
");


    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();

    while($row = $res->fetch_assoc()):
    ?>
      <tr>
  <td><b><?= htmlspecialchars($row['name']) ?></b></td>

  <td><?= date('M d, Y | g:i A', strtotime($row['date'])) ?></td>

  <!-- STATUS -->
  <td>
    <?php
    $status = strtolower($row['status']);

if ($status === 'completed') {
    echo '<span style="color:green;font-weight:700;">Completed ✅</span>';
} elseif ($status === 'confirmed') {
    echo '<span style="color:#27ae60;font-weight:700;">Confirmed</span>';
} elseif ($status === 'pending') {
    echo '<span style="color:#f39c12;font-weight:700;">Pending</span>';
} else {
    echo '<span style="color:#e74c3c;font-weight:700;">Cancelled</span>';
}

    ?>
  </td>

  <!-- ACTION -->
  <td>
<?php if ($status === 'completed'): ?>
     <a href="student_dashboard.php?section=feedback&appointment_id=<?= $row['id'] ?>"
   style="color:#2e6f40;font-weight:700;">
   Give Feedback
</a>

    <?php else: ?>
      <span style="color:#aaa;">—</span>
    <?php endif; ?>
  </td>
</tr>

    <?php endwhile; $stmt->close(); ?>
    </tbody>
  </table>
<?php elseif($section === 'notifications'): ?>
  <h1>Notifications</h1>

  <?php
  $stmt_n = $conn->prepare("
      SELECT message, created_at, is_read 
      FROM notifications 
      WHERE receiver_id = ? 
        AND receiver_role = 'student'
      ORDER BY created_at DESC
  ");
  $stmt_n->bind_param("i", $student_id);
  $stmt_n->execute();
  $res = $stmt_n->get_result();

  if ($res->num_rows == 0): ?>
      <div style="background:#fff; padding:40px; text-align:center; border-radius:12px; color:#666; box-shadow:0 2px 8px rgba(0,0,0,0.08);">
          No notifications yet.
      </div>
  <?php else: ?>
      <?php while($row = $res->fetch_assoc()): ?>
          <div style="
              background: <?= $row['is_read'] ? '#fff' : '#f0fdf4' ?>;
              padding:16px;
              margin-bottom:12px;
              border-radius:10px;f
              border-left:5px solid #2e6f40;
              box-shadow: 0 1px 4px rgba(0,0,0,0.06);">
              <p style="margin:0 0 8px 0; font-size:14px;"><?= htmlspecialchars($row['message']) ?></p>
              <small style="color:#555; font-size:12px;"><?= date('M d, Y g:i A', strtotime($row['created_at'])) ?></small>
          </div>
      <?php endwhile; ?>
  <?php endif; ?>

  <?php
  // Mark all as read — also prepared
  $mark_read = $conn->prepare("
      UPDATE notifications 
      SET is_read = 1 
      WHERE receiver_id = ? 
        AND receiver_role = 'student'
  ");
  $mark_read->bind_param("i", $student_id);
  $mark_read->execute();
  $mark_read->close();
  
  $stmt_n->close();
  ?>

  <?php
  // mark read
  $conn->query("
    UPDATE notifications 
    SET is_read = 1 
    WHERE receiver_id = $student_id 
      AND receiver_role = 'student'
  ");
  ?>


      <?php elseif($section === 'feedback'): ?>
  <h1>Feedback</h1>

  <?php
  $stmt_fb = $conn->prepare("
      SELECT 
          a.id AS appointment_id,
          a.counselor_id,
          c.name AS counselor_name
      FROM appointments a
      JOIN counselor c ON a.counselor_id = c.id
      WHERE a.student_id = ?
        AND a.status = 'completed'
        AND a.id = ?
  ");
  $stmt_fb->bind_param("ii", $student_id, $selected_appointment_id);
  $stmt_fb->execute();
  $res_fb = $stmt_fb->get_result();

  if ($res_fb->num_rows === 0): ?>
      <div style="background:#fff; padding:40px; border-radius:12px; text-align:center; color:#666; box-shadow:0 2px 10px rgba(0,0,0,0.08);">
          <p style="font-weight:600; margin-bottom:12px;">No completed session selected for feedback</p>
          <small>Only sessions marked as "Completed" by the counselor can receive feedback.<br>
                 Go to "My Sessions" and look for completed appointments.</small>
      </div>
  <?php else: 
      $row = $res_fb->fetch_assoc();
  ?>
      <form method="POST" action="student_dashboard.php?section=feedback">
          <input type="hidden" name="counselor_id" value="<?= $row['counselor_id'] ?>">
          <input type="hidden" name="appointment_id" value="<?= $row['appointment_id'] ?>">

          <label>Counselor</label>
          <input type="text" value="<?= htmlspecialchars($row['counselor_name']) ?>" disabled>

          <label>Your Feedback Message</label>
          <textarea name="message" rows="5" required placeholder="How was your counseling session? Any suggestions?"></textarea>

          <label>Rating (1 to 5 stars)</label>
          <input type="number" name="rating" min="1" max="5" value="5" required style="width:120px;">

          <button type="submit" class="btn-green" style="margin-top:20px;">Submit Feedback</button>
      </form>
  <?php 
  endif; 
  $stmt_fb->close();
  ?>


      <?php elseif($section === 'profile'): ?>
        <h1>My Profile</h1>
        <?php 
        if(isset($profile_success)) echo "<div class='success-msg'>$profile_success</div>";
        if(isset($profile_error))   echo "<div class='error-msg'>$profile_error</div>";
        ?>
        <form method="POST">
          <label>Full Name</label>
          <input type="text" value="<?= htmlspecialchars($student_name) ?>" disabled>
          <label>Email</label>
          <input type="email" value="<?= htmlspecialchars($_SESSION['email'] ?? 'Not available') ?>" disabled>
          <label>Phone Number</label>
          <input type="tel" name="phone" value="<?= htmlspecialchars($profile_data['phone'] ?? '') ?>" placeholder="e.g. 98xxxxxxxx" pattern="9[0-9]{9}" maxlength="10">
          <label>Bio / About Me</label>
          <textarea name="bio" rows="4" placeholder="Tell something about yourself..."><?= htmlspecialchars($profile_data['bio'] ?? '') ?></textarea>
          <button type="submit" class="btn-green">Save Changes</button>
        </form>

      <?php elseif($section === 'history'): ?>
    <h1>Session History</h1>
    <p style="font-size: 14px; color: #666; margin-bottom: 20px;">Review your past completed, cancelled, or rejected sessions.</p>
    
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="text-align: left; background: #f4f7f4;">
                <th style="padding: 12px;">Counselor</th>
                <th style="padding: 12px;">Date & Time</th>
                <th style="padding: 12px;">Status</th>
            </tr>
        </thead>
        <tbody>
        <?php
        // Simplified query to avoid the "bool" error
        $sql_hist = "SELECT a.id, a.date, a.status, c.name 
                     FROM appointments a
                     JOIN counselor c ON a.counselor_id = c.id
                     WHERE a.student_id = ? 
                     AND a.status IN ('completed', 'cancelled', 'rejected')
                     ORDER BY a.date DESC";
        
        $hist_stmt = $conn->prepare($sql_hist);
        
        if($hist_stmt) {
            $hist_stmt->bind_param("i", $student_id);
            $hist_stmt->execute();
            $res = $hist_stmt->get_result();

            if($res->num_rows == 0): ?>
                <tr><td colspan="3" style="text-align:center; padding:40px; color:#999; background:#fff;">No history found.</td></tr>
            <?php else: 
                while($row = $res->fetch_assoc()): ?>
                <tr>
                    <td style="background:#fff; border-bottom:1px solid #eee; padding:12px;"><b><?= htmlspecialchars($row['name']) ?></b></td>
                    <td style="background:#fff; border-bottom:1px solid #eee; padding:12px;"><?= date('M d, Y | g:i A', strtotime($row['date'])) ?></td>
                    <td style="background:#fff; border-bottom:1px solid #eee; padding:12px;">
                        <?php 
                        $s = strtolower($row['status']);
                        if($s == 'completed') echo '<span style="color:green;">Completed ✅</span>';
                        elseif($s == 'cancelled') echo '<span style="color:#777;">Cancelled</span>';
                        elseif($s == 'rejected') echo '<span style="color:#e74c3c;">Rejected ❌</span>';
                        ?>
                    </td>
                </tr>
            <?php endwhile; endif;
            $hist_stmt->close();
        } else {
            // This will tell us EXACTLY what is wrong with the SQL
            echo "<tr><td colspan='3' style='color:red; padding:20px;'>SQL Error: " . htmlspecialchars($conn->error) . "</td></tr>";
        }
        ?>
        </tbody>
    </table>
<?php endif; ?>
    </div> <div class="right">
      <div class="appt-box">
        <h3 style="font-size:13px; color:#888; margin-bottom:15px;">UPCOMING</h3>
        <?php while($row = $upcoming_res->fetch_assoc()): 
            $d = new DateTime($row['date']); ?>
          <div class="appt-item">
            <div class="date-sq"><b><?= $d->format('j') ?></b><span><?= $d->format('D') ?></span></div>
            <div><b><?= htmlspecialchars($row['name']) ?></b><br><small><?= $d->format('g:i A') ?></small></div>
          </div>
        <?php endwhile; ?>
      </div>
    </div>
  </main>
</div>

<script>
function updateAvailableDays() {
    const select = document.getElementById('counselor_select');
    const dateInput = document.getElementById('date_input');
    const timeDropdown = document.getElementById('time_slot');
    const hint = document.getElementById('days_hint');
    
    const selectedOption = select.options[select.selectedIndex];
    if (!selectedOption.value) return;

    const availableDays = selectedOption.getAttribute('data-days'); 
    const availableSlots = selectedOption.getAttribute('data-slots'); 

    hint.innerHTML = availableDays ? "Available on: " + availableDays : "";

    timeDropdown.innerHTML = '<option value="">-- Select Time --</option>';
    if (availableSlots) {
        const slotsArray = availableSlots.split(',');
        slotsArray.forEach(slot => {
            let timeValue = slot.trim().substring(0, 5); 
            let newOption = new Option(slot.trim(), timeValue);
            timeDropdown.add(newOption);
        });
    }

    dateInput.onchange = function() {
        const dateValue = new Date(this.value);
        const dayName = dateValue.toLocaleString('en-us', {weekday: 'long'});
        
        if (availableDays && !availableDays.includes(dayName)) {
            alert("This counselor is not available on " + dayName);
            this.value = ""; 
        }
    };
}


</script>
<?php
if (isset($check_c)) $check_c->close();
if (isset($check_double)) $check_double->close();
if (isset($check_counselor)) $check_counselor->close();
if (isset($stmt)) $stmt->close();
if (isset($notif_stmt)) $notif_stmt->close();
?>
</body>
</html>