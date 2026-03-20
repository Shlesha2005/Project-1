<?php
// create_admin.php - One-time admin creator (local development only)

include 'db.php';

// === Simple protection - change this secret word ===
$secret_key = "myproject123";  // ← Change this to something only you know

if (!isset($_GET['key']) || $_GET['key'] !== $secret_key) {
    die("Access denied. Correct key is required.");
}

$name = 'Super Admin';
$email = 'admin@example.com';
$plain_password = 'admin123';           // ← Change this too!
$hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
$role = 'admin';

// Check if admin already exists
$stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    die("Admin with this email already exists!");
}

$stmt->close();

// Insert admin
$insert = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
$insert->bind_param("ssss", $name, $email, $hashed_password, $role);

if ($insert->execute()) {
    echo "<h2 style='color:green'>Super Admin Created Successfully!</h2>";
    echo "<p>Email: <b>$email</b><br>Password: <b>$plain_password</b></p>";
    echo "<p><b>Now delete or rename this file after use.</b></p>";
} else {
    echo "<h2 style='color:red'>Error:</h2>" . $conn->error;
}

$insert->close();
$conn->close();
?>