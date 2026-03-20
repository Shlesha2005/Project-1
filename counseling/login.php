<?php
session_start();
include 'db.php';

$email    = $_POST['email'];
$password = $_POST['password'];
$role     = strtolower($_POST['role'] ?? '');

/* ---------- STUDENT / ADMIN LOGIN ---------- */
if ($role === 'student' || $role === 'admin') {

    $stmt = $conn->prepare(
        "SELECT id, name, email, password, role 
         FROM users 
         WHERE email = ? AND role = ?"
    );
    $stmt->bind_param("ss", $email, $role);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['name']    = $row['name'];
            $_SESSION['role']    = $row['role'];

            if ($role === 'admin') {
                header("Location: admin_dashboard.php");
            } else {
                header("Location: student_dashboard.php");
            }
            exit;
        }
    }
}

/* ---------- COUNSELOR LOGIN (APPROVED ONLY) ---------- */
if ($role === 'counselor') {

    $stmt = $conn->prepare(
        "SELECT id, name, email, password 
         FROM counselor 
         WHERE email = ? AND status = 'approved'"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['name']    = $row['name'];
            $_SESSION['role']    = 'counselor';

            header("Location: counselor_dashboard.php");
            exit;
        }
    }
}

/* ---------- FAILED ---------- */
header("Location: landingpage.php?error=1");
exit;
