<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit;
}

$role    = strtolower($_SESSION['role']);
$user_id = (int)$_SESSION['user_id'];
$error   = '';
$success = '';

/* FETCH USER DATA */
if ($role === 'student') {
    $stmt = $conn->prepare("SELECT name, email, phone, bio FROM users WHERE id=?");
} else {
    $stmt = $conn->prepare("SELECT name, email, phone, specialization, bio FROM counselor WHERE id=?");
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* SAVE PROFILE */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $phone = trim($_POST['phone'] ?? '');
    $bio   = trim($_POST['bio'] ?? '');

    if ($role === 'student') {

        $stmt = $conn->prepare("UPDATE users SET phone=?, bio=? WHERE id=?");
        $stmt->bind_param("ssi", $phone, $bio, $user_id);

    } else {

        $specialization = trim($_POST['specialization'] ?? '');

        $stmt = $conn->prepare(
            "UPDATE counselor SET phone=?, specialization=?, bio=? WHERE id=?"
        );
        $stmt->bind_param("sssi", $phone, $specialization, $bio, $user_id);
    }

    if ($stmt->execute()) {
        $success = "Profile updated successfully!";
        $user['phone'] = $phone;
        $user['bio'] = $bio;
        if ($role === 'counselor') $user['specialization'] = $specialization;
    } else {
        $error = "Could not update profile.";
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>My Profile</title>
<style>
body{font-family:Arial;background:#f0fdf4;margin:0;padding:30px}
.container{max-width:600px;margin:auto;background:white;padding:30px;border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.1)}
h2{color:#15803d;margin-top:0}
label{font-weight:bold;margin-top:15px;display:block}
input,textarea,select{width:100%;padding:10px;margin-top:6px;border:1px solid #d1d5db;border-radius:6px}
input:disabled{background:#f3f4f6}
button{margin-top:20px;background:#16a34a;color:white;border:none;padding:12px;border-radius:6px;cursor:pointer}
.success{background:#dcfce7;color:#166534;padding:12px;border-radius:6px;margin-bottom:15px}
.error{background:#fee2e2;color:#991b1b;padding:12px;border-radius:6px;margin-bottom:15px}
a{color:#15803d;text-decoration:none;font-weight:bold}
</style>
</head>

<body>

<div class="container">
<h2>My Profile</h2>

<?php if($success): ?><div class="success"><?= $success ?></div><?php endif; ?>
<?php if($error): ?><div class="error"><?= $error ?></div><?php endif; ?>

<form method="post">

<label>Full Name</label>
<input type="text" value="<?= htmlspecialchars($user['name']) ?>" disabled>

<label>Email</label>
<input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled>

<label>Phone</label>
<input type="text" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">

<?php if($role === 'counselor'): ?>
<label>Specialization</label>
<select name="specialization" required>
<?php
$specs = $conn->query("SELECT name FROM specializations");
while($sp = $specs->fetch_assoc()):
?>
<option value="<?= $sp['name'] ?>"
<?= ($user['specialization']===$sp['name'])?'selected':'' ?>>
<?= $sp['name'] ?>
</option>
<?php endwhile; ?>
</select>
<?php endif; ?>

<label>Bio</label>
<textarea name="bio" rows="4"><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>

<button type="submit">Save Changes</button>
</form>

<p style="text-align:center;margin-top:20px">
<a href="<?= $role === 'student' ? 'student_dashboard.php' : 'counselor_dashboard.php' ?>">← Back to Dashboard</a>
</p>

</div>
</body>
</html>
