<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$r = $conn->query("SELECT * FROM users WHERE id=$id AND role='student'");

if (!$r || $r->num_rows === 0) {
    echo "Student not found.";
    exit;
}

$s = $r->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
<title>Student Profile</title>
<style>
body{font-family:Arial;background:#f0fdf4;padding:30px}
.card{max-width:600px;margin:auto;background:white;padding:30px;border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.1)}
h2{color:#15803d}
a{color:#15803d;font-weight:bold;text-decoration:none}
</style>
</head>

<body>
<div class="card">
<h2>Student Profile</h2>

<p><b>Name:</b> <?= htmlspecialchars($s['name']) ?></p>
<p><b>Email:</b> <?= htmlspecialchars($s['email']) ?></p>
<p><b>Phone:</b> <?= htmlspecialchars($s['phone'] ?? '-') ?></p>
<p><b>Bio:</b><br><?= nl2br(htmlspecialchars($s['bio'] ?? '-')) ?></p>

<br>
<a href="admin_dashboard.php?section=students">← Back</a>
</div>
</body>
</html>
