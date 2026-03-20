<?php
session_start();
include 'db.php';

/* ================= AUTH CHECK ================= */
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'counselor') {
    header("Location: login.php");
    exit;
}

$counselor_id = (int) $_SESSION['user_id'];

/* ================= POST CHECK ================= */
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: counselor_dashboard.php?section=appointments");
    exit;
}

$appointment_id = (int) ($_POST['appointment_id'] ?? 0);
$action = strtolower(trim($_POST['action'] ?? ''));

/* ================= MARK COMPLETED ================= */
if (isset($_POST['mark_completed'])) {

    // Verify appointment belongs to counselor
    $verify = $conn->prepare(
        "SELECT id FROM appointments WHERE id = ? AND counselor_id = ?"
    );
    $verify->bind_param("ii", $appointment_id, $counselor_id);
    $verify->execute();
    $verify->store_result();

    if ($verify->num_rows === 0) {
        header("Location: counselor_dashboard.php?section=appointments");
        exit;
    }
    $verify->close();

    // ✅ UPDATE STATUS (NOT session_status)
    $stmt = $conn->prepare(
        "UPDATE appointments SET status = 'completed' WHERE id = ?"
    );
    $stmt->bind_param("i", $appointment_id);
    $stmt->execute();
    $stmt->close();

    header("Location: counselor_dashboard.php?section=appointments&completed=1");
    exit;
}

/* ================= ACCEPT / REJECT ================= */
if ($appointment_id <= 0 || !in_array($action, ['accept', 'reject'])) {
    header("Location: counselor_dashboard.php?section=appointments");
    exit;
}

$new_status = ($action === 'accept') ? 'confirmed' : 'cancelled';

/* ================= VERIFY OWNERSHIP ================= */
$verify = $conn->prepare(
    "SELECT id FROM appointments WHERE id = ? AND counselor_id = ?"
);
$verify->bind_param("ii", $appointment_id, $counselor_id);
$verify->execute();
$verify->store_result();

if ($verify->num_rows === 0) {
    header("Location: counselor_dashboard.php?section=appointments");
    exit;
}
$verify->close();

/* ================= UPDATE STATUS ================= */
$stmt = $conn->prepare(
    "UPDATE appointments SET status = ? WHERE id = ?"
);
$stmt->bind_param("si", $new_status, $appointment_id);

if ($stmt->execute()) {

    /* ================= NOTIFICATION ================= */
    $info = $conn->prepare("
        SELECT a.student_id, c.name AS counselor_name
        FROM appointments a
        JOIN counselor c ON a.counselor_id = c.id
        WHERE a.id = ?
    ");
    $info->bind_param("i", $appointment_id);
    $info->execute();
    $res = $info->get_result();

    if ($row = $res->fetch_assoc()) {
        $student_id = $row['student_id'];
        $c_name = $row['counselor_name'];

        $msg = "Counselor $c_name has $new_status your appointment.";

        $notif = $conn->prepare(
            "INSERT INTO notifications (receiver_id, receiver_role, message, is_read)
             VALUES (?, 'student', ?, 0)"
        );
        $notif->bind_param("is", $student_id, $msg);
        $notif->execute();
        $notif->close();
    }
    $info->close();

    header("Location: counselor_dashboard.php?section=appointments&msg=success");
} else {
    header("Location: counselor_dashboard.php?section=appointments&msg=error");
}

$stmt->close();
$conn->close();
?>
