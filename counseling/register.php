<!-- register.php -->
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register – GuideMe</title>
  <style>
    body{
      font-family: Arial, Helvetica, sans-serif;
      display:flex;
      justify-content:center;
      align-items:center;
      height:100vh;
      background: #CFFFDC;
      margin:0;
    }
    .container{
      text-align:center;
      background:#fff;
      padding:40px;
      border-radius:14px;
      box-shadow:0 4px 12px rgba(0,0,0,0.1);
    }
    h2{
      margin-bottom:30px;
      color:#2E6F40;
    }
    button{
      background:#68BA7F;
      color:#fff;
      padding:12px 25px;
      margin:10px;
      border:none;
      border-radius:8px;
      cursor:pointer;
      font-size:16px;
      transition:0.3s ease;
    }
    button:hover{
      background:#2E6F40;
    }
  </style>
</head>
<body>
  <div class="container">
    <h2>Select Registration Type</h2>
    <button onclick="window.location.href='student_register.php'">Student</button>
    <button onclick="window.location.href='counselor_register.php'">Counselor</button>
  </div>
</body>
</html>
