<?php
// counselor_profile.php

session_start();
include 'db.php';

if (!isset($_GET['id'])) {
    header("Location: landingpage.php");
    exit;
}

$counselor_id = (int) $_GET['id'];

// Fetch counselor details
$stmt = $conn->prepare("
    SELECT name, email, specialization, 
           experience_years, available_days, available_time, bio, profile_pic
    FROM counselor 
    WHERE id = ?
");
$stmt->bind_param("i", $counselor_id);
$stmt->execute();
$result = $stmt->get_result();
$counselor = $result->fetch_assoc();
$stmt->close();
$conn->close();

if (!$counselor) {
    header("Location: landingpage.php");
    exit;
}

// Generate display values with fallbacks
$spec = strtolower($counselor['specialization'] ?? '');
if (strpos($spec, 'career') !== false) {
    $title = "Career Counselor";
} elseif (strpos($spec, 'mental') !== false || strpos($spec, 'health') !== false) {
    $title = "Mental Health Counselor";
} else {
    $title = "Academic Counselor";
}

$exp = $counselor['experience_years'] 
    ? $counselor['experience_years'] . ' yrs experience' 
    : 'Not set';

$avail_parts = [];
if (!empty($counselor['available_days'])) $avail_parts[] = $counselor['available_days'];
if (!empty($counselor['available_time'])) $avail_parts[] = $counselor['available_time'];
$avail = !empty($avail_parts) ? implode(' • ', $avail_parts) : 'Not set';

$bio = $counselor['bio'] 
    ? nl2br(htmlspecialchars($counselor['bio'])) 
    : 'No bio available yet.';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($counselor['name']) ?> - GuideMe Counselor Profile</title>
  <style>
    :root {
      --primary: #2E6F40;
      --light: #CFFFDC;
      --accent: #68BA7F;
      --dark: #253D2C;
      --white: #ffffff;
      --gray: #666;
    }
    * { margin:0; padding:0; box-sizing:border-box; font-family: Arial, Helvetica, sans-serif; }
    body { background: var(--light); color: var(--dark); padding: 40px; line-height: 1.6; }
    
    .container {
      max-width: 800px;
      margin: 0 auto;
      background: white;
      padding: 40px;
      border-radius: 16px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    
    .back-btn {
      display: inline-block;
      margin-bottom: 24px;
      padding: 10px 20px;
      background: #f0f0f0;
      color: #333;
      text-decoration: none;
      border-radius: 8px;
      font-weight: 500;
      transition: 0.2s;
    }
    .back-btn:hover {
      background: #e0e0e0;
    }
    
    h1 {
      font-size: 32px;
      color: var(--primary);
      margin-bottom: 8px;
    }
    
    .title {
      font-size: 20px;
      color: var(--gray);
      margin-bottom: 10px;
    }
    
    .info-grid {
      display: grid;
      grid-template-columns: 160px 1fr;
      gap: 16px 24px;
      margin-bottom: 32px;
    }
    
    .info-grid strong {
      color: #333;
      font-weight: 600;
    }
    
    .bio-section {
      margin-top: 40px;
    }
    
    .bio-section h3 {
      font-size: 20px;
      margin-bottom: 12px;
      color: #333;
    }
    
    .dashboard-btn {
      display: inline-block;
      margin-top: 40px;
      padding: 14px 32px;
      background: var(--primary);
      color: white;
      text-decoration: none;
      border-radius: 8px;
      font-size: 17px;
      font-weight: 600;
      transition: 0.3s;
    }
    .dashboard-btn:hover {
      background: var(--accent);
    }
  </style>
</head>
<body>
<div class="container">
  <div style="display: flex; align-items: center; gap: 30px; margin-bottom: 40px; border-bottom: 2px solid #f0f0f0; padding-bottom: 30px;">
    <img src="uploads/<?= !empty($counselor['profile_pic']) ? $counselor['profile_pic'] : 'default.png'; ?>" 
         style="width: 150px; height: 150px; border-radius: 15px; object-fit: cover; border: 4px solid var(--light); box-shadow: 0 4px 10px rgba(0,0,0,0.1);">
    
    <div>
      <h1><?= htmlspecialchars($counselor['name']) ?></h1>
      <div class="title" style="margin-bottom: 0;"><?= htmlspecialchars($title) ?></div>
      <p style="color: var(--primary); font-weight: bold; margin-top: 5px;">Verified Counselor</p>
    </div>
  </div>
  
  <h1><?= htmlspecialchars($counselor['name']) ?></h1>
  <div class="title"><?= htmlspecialchars($title) ?></div>
  
  <div class="info-grid">
    <strong>Email:</strong>
    <span><?= htmlspecialchars($counselor['email']) ?></span>
    
    <strong>Specialization:</strong>
    <span><?= htmlspecialchars($counselor['specialization'] ?: 'Not specified') ?></span>
    
    <strong>Experience:</strong>
    <span><?= htmlspecialchars($exp) ?></span>
    
    <strong>Availability:</strong>
    <span><?= htmlspecialchars($avail) ?></span>
  </div>
  
  <div class="bio-section">
    <h3>About <?= htmlspecialchars(explode(' ', $counselor['name'])[0]) ?></h3>
    <p><?= $bio ?></p>
  </div>
  
  <!-- Replaced Book button with Back to Dashboard -->
  <a href="landingpage.php" class="dashboard-btn">Back to Dashboard</a>
</div>

</body>
</html>