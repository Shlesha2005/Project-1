<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "counseling_system";
$port = 3307; // important: match your MySQL port

// Create connection
$conn = new mysqli($servername, $username, $password, $database, $port);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
} 

?>
