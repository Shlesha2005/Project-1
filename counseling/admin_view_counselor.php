<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$r = $conn->query("SELECT * FROM counselor WHERE id=$id");

if (!$r || $r->num_rows === 0) {
    echo "Counselor not found.";
    exit;
}

$c = $r->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
<title>Counselor Profile</title>
<style>
body{font-family:Arial;background:#f0fdf4;padding:30px}
.card{max-width:600px;margin:auto;background:white;padding:30px;border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.1)}
h2{color:#15803d}
a{color:#15803d;font-weight:bold;text-decoration:none}
</style>
</head>

<body>
<div class="card">
<h2>Counselor Profile</h2>

<p><b>Name:</b> <?= htmlspecialchars($c['name']) ?></p>
<p><b>Email:</b> <?= htmlspecialchars($c['email']) ?></p>
<p><b>Phone:</b> <?= htmlspecialchars($c['phone'] ?? '-') ?></p>
<p><b>Specialization:</b> <?= htmlspecialchars($c['specialization'] ?? '-') ?></p>
<p><b>Status:</b> <?= htmlspecialchars($c['status']) ?></p>
<p><b>Bio:</b><br><?= nl2br(htmlspecialchars($c['bio'] ?? '-')) ?></p>

<br>
<a href="admin_dashboard.php?section=counselors">← Back</a>
</div>
</body>
</html>
