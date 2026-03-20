<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $name            = trim($_POST['name'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $error = '';

    if (empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "All fields are required!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = "This email is already registered!";
        } else {
            $stmt_insert = $conn->prepare(
                "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'student')"
            );
            $stmt_insert->bind_param("sss", $name, $email, $hashed_password);

            if ($stmt_insert->execute()) {
                header("Location: landingpage.php?registered=1");
                exit();
            } else {
                $error = "Registration failed. Please try again.";
            }
            $stmt_insert->close();
        }
        $stmt->close();
    }

    // If error → redirect back to landing page with error message
    if ($error) {
        // Pass error via URL (simple & TU acceptable)
        header("Location: landingpage.php?reg_error=" . urlencode($error) . "&open_student_reg=1");
        exit();
    }
}

$conn->close();
?>