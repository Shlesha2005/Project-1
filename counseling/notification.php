<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = strtolower($_SESSION['role']);

// Fetch unread count for badge
$count_stmt = $conn->prepare("
    SELECT COUNT(*) 
    FROM notifications 
    WHERE receiver_id = ? AND receiver_role = ? AND is_read = 0
");
$count_stmt->bind_param("is", $user_id, $role);
$count_stmt->execute();
$count_stmt->bind_result($unread_count);
$count_stmt->fetch();
$count_stmt->close();

// Fetch all notifications
$stmt = $conn->prepare("
    SELECT id, message, created_at, is_read 
    FROM notifications 
    WHERE receiver_id = ? AND receiver_role = ? 
    ORDER BY created_at DESC
");
$stmt->bind_param("is", $user_id, $role);
$stmt->execute();
$result = $stmt->get_result();

// Mark all notifications as read
$mark_read = $conn->prepare("
    UPDATE notifications 
    SET is_read = 1 
    WHERE receiver_id = ? AND receiver_role = ?
");
$mark_read->bind_param("is", $user_id, $role);
$mark_read->execute();
$mark_read->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - GuideMe</title>
    <style>
        body {
            font-family: 'Inter', Arial, sans-serif;
            background: #f9fbfd;
            color: #333;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
        }
        .container {
            max-width: 700px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.06);
        }
        h2 {
            font-size: 24px;
            margin: 0 0 25px;
            color: #2e6f40;
        }
        .notif-item {
            padding: 18px 20px;
            margin-bottom: 12px;
            border-radius: 12px;
            border-left: 5px solid #2e6f40;
            background: #f8fafc;
            transition: all 0.2s ease;
        }
        .notif-item.unread {
            background: #e8f5e9;
            font-weight: 500;
            border-left-color: #2e6f40;
        }
        .notif-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .notif-item p {
            margin: 0 0 6px;
            font-size: 15px;
        }
        .notif-item small {
            color: #64748b;
            font-size: 13px;
        }
        .empty {
            text-align: center;
            color: #94a3b8;
            font-style: italic;
            padding: 60px 20px;
            font-size: 16px;
        }
        .back {
            display: inline-block;
            margin-top: 25px;
            color: #2e6f40;
            font-weight: 600;
            text-decoration: none;
            font-size: 15px;
        }
        .back:hover {
            text-decoration: underline;
        }
        .badge {
            background: #ef4444;
            color: white;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 999px;
            margin-left: 10px;
            vertical-align: middle;
        }
    </style>
</head>
<body>

<div class="container">
    <h2>
        Notifications
        <?php if ($unread_count > 0): ?>
            <span class="badge"><?= $unread_count ?> new</span>
        <?php endif; ?>
    </h2>

    <?php if ($result->num_rows == 0): ?>
        <p class="empty">No notifications yet.</p>
    <?php else: ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <div class="notif-item <?= $row['is_read'] == 0 ? 'unread' : '' ?>">
                <p><?= htmlspecialchars($row['message']) ?></p>
                <small><?= date('M d, Y \a\t g:i A', strtotime($row['created_at'])) ?></small>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>

    <?php if (strtolower($_SESSION['role']) === 'student'): ?>
        <a href="student_dashboard.php" class="back">← Back to Dashboard</a>
    <?php else: ?>
        <a href="counselor_dashboard.php" class="back">← Back to Dashboard</a>
    <?php endif; ?>
</div>

</body>
</html>

<?php 
$stmt->close();
$conn->close();
?>