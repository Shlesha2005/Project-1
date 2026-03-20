<?php
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim($_POST['name'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $password       = $_POST['password'] ?? '';
    $confirm        = $_POST['confirm_password'] ?? '';
    $specialization = $_POST['specialization'] ?? '';

    $error = '';

    // 1. Validation Logic
    if (empty($name) || empty($email) || empty($password) || empty($specialization)) {
        $error = "All fields are required.";
    } elseif (!preg_match("/^[a-zA-Z\s]*$/", $name)) {
        $error = "Name should only contain letters and spaces.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match!";
    } else {
        // 2. Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM counselor WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "This email is already registered!";
        } else {
            // 3. Insert into Database
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $status = 'pending'; 
            
            $insert = $conn->prepare("INSERT INTO counselor (name, email, password, specialization, status) VALUES (?, ?, ?, ?, ?)");
            $insert->bind_param("sssss", $name, $email, $hashed, $specialization, $status);

            if ($insert->execute()) {
                header("Location: landingpage.php?counselor_registered=1");
                exit;
            } else {
                $error = "Database error: Could not complete registration.";
            }
        }
    }
    
    // If there is an error, redirect with the error message AND the trigger to open the modal
    if ($error) {
        header("Location: landingpage.php?counselor_reg_error=" . urlencode($error) . "&open_counselor_reg=1");
        exit;
    }
}
?>