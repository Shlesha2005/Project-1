<?php
session_start();
include 'db.php';


// Handle counselor registration success
if (isset($_GET['counselor_registered']) && $_GET['counselor_registered'] == '1') {
    echo '
    <div id="counselorSuccessMsg" style="
        position: fixed; top: 30px; left: 50%; transform: translateX(-50%);
        background: #d1fae5; color: #065f46; padding: 16px 32px;
        border-radius: 10px; box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        z-index: 3000; font-size: 17px; font-weight: 500; border: 1px solid #a7f3d0;
        text-align: center; min-width: 380px; max-width: 90%;">
        Counselor registration submitted successfully!<br>
        <small style="opacity:0.9;">Your account is pending admin approval. You can login after approval.</small>
    </div>

    <script>
        // Auto-hide after 6 seconds
        setTimeout(() => {
            const msg = document.getElementById("counselorSuccessMsg");
            if (msg) {
                msg.style.transition = "opacity 0.8s";
                msg.style.opacity = "0";
                setTimeout(() => msg.remove(), 900);
            }
        }, 6000);

        // Auto-open login modal
        window.addEventListener("load", () => {
            document.getElementById("loginModal").style.display = "block";
        });
    </script>';
}
// Fetch specializations (ADMIN CONTROLLED)
$spec_list = [];
$spec_q = $conn->query("SELECT name FROM specializations ORDER BY name");
while ($s = $spec_q->fetch_assoc()) {
    $spec_list[] = $s['name'];
}

// SELECT QUERY: Fetches only 'approved' counselors to ensure unverified users don't show up on the homepage
$stmt = $conn->prepare("
    SELECT id, name, email, specialization, 
           experience_years, available_days, available_time, bio 
    FROM counselor 
    WHERE status = 'approved'
    ORDER BY name
");
$counselors = [];
$stmt = $conn->prepare("
    SELECT id, name, email, specialization, 
           experience_years, available_days, available_time, bio, profile_pic 
    FROM counselor 
    WHERE status = 'approved'
    ORDER BY name
");
$stmt->execute();
$result = $stmt->get_result();

$counselors = [];
while ($row = $result->fetch_assoc()) {
    $counselors[] = $row;
}
$stmt->close();
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>GuideMe – Online Counseling</title>
  <style>
    :root {
      --primary: #2E6F40;
      --light: #CFFFDC;
      --accent: #68BA7F;
      --dark: #253D2C;
      --white: #ffffff;
      --error: #e74c3c;
      --gray: #888;
    }
    * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    body { background: var(--light); color: var(--dark); }

    header { background: var(--white); padding: 15px 60px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 6px rgba(0,0,0,0.05); }
    .logo { font-size: 22px; font-weight: bold; color: var(--primary); }
    nav a { margin-left: 25px; text-decoration: none; color: var(--dark); font-size: 14px; }
    nav a:hover { color: var(--primary); }
    nav .btn { background: var(--primary); color: var(--white); padding: 8px 16px; border-radius: 6px; }
    nav .btn:hover { background: var(--dark); }

    .hero { margin: 40px 60px; background: linear-gradient(135deg, var(--primary), var(--accent)); border-radius: 14px; padding: 50px; color: var(--white); }
    .hero-text h1 { font-size: 36px; margin-bottom: 15px; }
    .hero-text p { font-size: 15px; opacity: 0.9; }

    .search-container { position: relative; margin: -30px auto 60px; width: 70%; max-width: 800px; }
    .search-box { background: var(--white); padding: 15px; border-radius: 10px; display: flex; gap: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
    .search-box input, .search-box select { flex: 1; padding: 12px; border: 1px solid #ddd; border-radius: 6px; }
    .search-box button { background: var(--primary); border: none; color: var(--white); padding: 12px 25px; border-radius: 6px; cursor: pointer; }
    .search-box button:hover { background: var(--dark); }

    #searchResults { position: absolute; top: 100%; left: 0; right: 0; background: white; border-radius: 10px; margin-top: 10px; box-shadow: 0 8px 20px rgba(0,0,0,0.12); max-height: 400px; overflow-y: auto; display: none; z-index: 100; }
    .result-card { padding: 15px; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; cursor: pointer; }
    .result-card:hover { background: #f8fff9; }

    section { padding: 0 60px 40px; }
    section h2 { margin-bottom: 20px; }
    .cards { display: grid; grid-template-columns: repeat(3,1fr); gap: 20px; }
    .card { background: var(--white); padding: 20px; border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,0.06); transition: 0.3s; cursor: pointer; }
    .card:hover { transform: translateY(-5px); box-shadow: 0 8px 18px rgba(0,0,0,0.12); }
    .card h3 { margin-bottom: 5px; }
    .card .email { font-size: 13px; color: #666; margin: 5px 0 10px; }
    .card span { font-size: 13px; color: var(--primary); }
    .card p { font-size: 13px; margin: 10px 0; color: #555; }
    .card button { margin-top: 10px; width: 100%; background: var(--accent); border: none; padding: 10px; border-radius: 8px; color: var(--dark); cursor: pointer; }
    .card button:hover { background: var(--primary); color: white; }

    #loginError { color: var(--error); font-size: 14px; margin-top: 15px; text-align: center; display: none; }

    @media (max-width:900px) {
      .hero { flex-direction: column; text-align: center; }
      .search-container, .search-box { width: 90%; }
      .cards { grid-template-columns: 1fr; }
      header, section, .hero { padding-left: 20px; padding-right: 20px; }
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0; top: 0;
      width: 100%; height: 100%;
      background: rgba(0,0,0,0.4);
      backdrop-filter: blur(4px);
    }
    .modal-content {
      background: #fff;
      margin: 8% auto;
      padding: 50px 40px;
      border-radius: 20px;
      width: 90%;
      max-width: 420px;
      box-shadow: 0 15px 40px rgba(0,0,0,0.2);
      display: flex;
      flex-direction: column;
      gap: 18px;
    }
    .modal-content h2 {
      text-align: center;
      font-size: 26px;
      color: var(--dark);
    }
    .modal-content input, .modal-content select {
      width: 100%;
      padding: 18px;
      border-radius: 12px;
      border: 1px solid #ddd;
      font-size: 16px;
      background: #f8f8f8;
    }
    .modal-content button {
      width: 100%;
      padding: 18px;
      background: var(--accent);
      border: none;
      border-radius: 12px;
      color: white;
      font-size: 17px;
      cursor: pointer;
    }
    .modal-content button:hover { background: var(--primary); }

    .close {
      align-self: flex-end;
      font-size: 32px;
      color: #aaa;
      cursor: pointer;
      margin-bottom: -20px;
    }
    .close:hover { color: var(--dark); }

    .password-container {
      position: relative;
    }
    .password-container input {
      padding-right: 60px;
    }
    .eye-icon {
      position: absolute;
      right: 18px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
    }
    .eye-icon svg {
      width: 24px;
      height: 24px;
      stroke: var(--gray);
      fill: none;
      stroke-width: 2;
    }
  </style>
</head>
<body>

<header>
  <div class="logo">🎓 GuideMe</div>
  <nav>
    <a class="btn" id="loginBtn">Login</a>
    <a class="btn" id="registerBtn">Register</a>
  </nav>
</header>

<div class="hero">
  <div class="hero-text">
    <h1>Book counseling sessions with ease</h1>
    <p>Book counseling appointments online and attend sessions in person at schools or colleges.</p>
  </div>
</div>

<div class="search-container">
  <div class="search-box">
    <input type="text" id="searchInput" placeholder="Find counselors by name or email">
    <select id="specializationFilter">
  <option value="">All Specializations</option>
  <?php foreach ($spec_list as $sp): ?>
    <option value="<?= htmlspecialchars($sp) ?>"><?= htmlspecialchars($sp) ?></option>
  <?php endforeach; ?>
</select>

    <button type="button">Search</button>
  </div>
  <div id="searchResults"></div>
</div>

<section>
  <h2>Recommended Counselors</h2>
  <div class="cards">
   <?php foreach($counselors as $c): ?>
<div class="card" onclick="window.location.href='counselor_profile.php?id=<?= $c['id'] ?>'">
  <img src="uploads/<?= !empty($c['profile_pic']) ? $c['profile_pic'] : 'default.png'; ?>" 
       style="width:60px; height:60px; border-radius:50%; object-fit:cover; margin-bottom:10px; border:2px solid var(--primary);">
       
  <h3><?= htmlspecialchars($c['name']) ?></h3>
  <div class="email">(<?= htmlspecialchars($c['email']) ?>)</div>
  <span><?= htmlspecialchars($c['specialization'] ?? 'Not specified') ?></span>
  <p>Specialization: <?= htmlspecialchars($c['specialization'] ?? 'N/A') ?></p>
  <button type="button" onclick="event.stopPropagation(); document.getElementById('loginBtn').click()">Book a session</button>
</div>
<?php endforeach; ?>
  </div>
</section>

<section>
  <h2>How It Works</h2>
  <div class="cards">
    <div class="card"><h3>1. Choose a Counselor</h3><p>Browse verified counselors based on your needs.</p></div>
    <div class="card"><h3>2. Book a Session</h3><p>Select a suitable time slot and confirm.</p></div>
    <div class="card"><h3>3. Attend Session</h3><p>Visit the location at your booked time.</p></div>
  </div>
</section>

<div id="registerModal" class="modal">
  <div class="modal-content">
    <span class="close" id="closeRegister">×</span>
    <h2>Select Registration Type</h2>
    <button type="button" onclick="openStudent()">Student</button>
    <button type="button" onclick="openCounselor()">Counselor</button>
  </div>
</div>

<div id="loginModal" class="modal">
  <div class="modal-content">
    <span class="close" id="closeLogin">×</span>
    <h2>Login</h2>
    <form method="POST" action="login.php">
      <input type="email" name="email" placeholder="Email" required>
      <div class="password-container">
        <input type="password" name="password" id="loginPassword" placeholder="Password" required>
        <div class="eye-icon" onclick="togglePassword('loginPassword')">
          <svg viewBox="0 0 24 24">
            <path d="M12 4.5C7 4.5 2.7 7.6 1 12c1.7 4.4 6 7.5 11 7.5s9.3-3.1 11-7.5c-1.7-4.4-6-7.5-11-7.5z"/>
            <circle cx="12" cy="12" r="3"/>
          </svg>
        </div>
      </div>
      <select name="role" required>
        <option value="">Select Role</option>
        <option value="student">Student</option>
        <option value="counselor">Counselor</option>
        <option value="admin">Super Admin</option>
      </select>
      <button type="submit">Login</button>
    </form>
    <div id="loginError">Incorrect email or password</div>
    <p style="text-align:center;margin-top:10px;">Don't have an account?</p>
    <p style="text-align:center;">
      <a href="#" onclick="openStudent()">Sign Up as Student</a> |
      <a href="#" onclick="openCounselor()">Sign Up as Counselor</a>
    </p>
  </div>
</div>

<div id="studentModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="this.parentElement.parentElement.style.display='none'">×</span>
    <h2>Student Registration</h2>
    <?php if (isset($_GET['reg_error'])): ?>
        <div style="background: #fee2e2; color: #b91c1c; padding: 12px; border-radius: 8px; margin-bottom: 15px; font-size: 14px; border: 1px solid #fecaca; text-align:center;">
            <?= htmlspecialchars(urldecode($_GET['reg_error'])) ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="student_register.php">
      <input type="text" name="name" placeholder="Full Name" required>
      <input type="email" name="email" placeholder="Email" required>
      <div class="password-container">
        <input type="password" id="studentPass" name="password" placeholder="Password" required>
        <div class="eye-icon" onclick="togglePassword('studentPass')">
          <svg viewBox="0 0 24 24">
            <path d="M12 4.5C7 4.5 2.7 7.6 1 12c1.7 4.4 6 7.5 11 7.5s9.3-3.1 11-7.5c-1.7-4.4-6-7.5-11-7.5z"/>
            <circle cx="12" cy="12" r="3"/>
          </svg>
        </div>
      </div>
      <input type="password" name="confirm_password" placeholder="Confirm Password" required>
      <button type="submit">Register</button>
      <?php if (isset($_SESSION['reg_error'])): ?>
    <div style="background: #fee2e2; color: #b91c1c; padding: 12px; border-radius: 8px; margin-bottom: 15px; font-size: 14px; border: 1px solid #fecaca;">
        <?php 
            echo $_SESSION['reg_error']; 
            unset($_SESSION['reg_error']); // Clear the error after showing it
        ?>
    </div>
<?php endif; ?>
    </form>
  </div>
</div>

<div id="counselorModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="this.parentElement.parentElement.style.display='none'">×</span>
    <h2>Counselor Registration</h2>
    <?php if (isset($_GET['counselor_reg_error'])): ?>
        <div style="background: #fee2e2; color: #b91c1c; padding: 12px; border-radius: 8px; margin-bottom: 15px; font-size: 14px; border: 1px solid #fecaca; text-align:center;">
            <?= htmlspecialchars(urldecode($_GET['counselor_reg_error'])) ?>
        </div>
    <?php endif; ?>
    <form method="POST" action="counselor_register.php">
      <input type="text" name="name" placeholder="Full Name" required>
      <input type="email" name="email" placeholder="Email" required>
      <select name="specialization" required>
  <option value="">Select Specialization</option>
  <?php foreach ($spec_list as $sp): ?>
    <option value="<?= htmlspecialchars($sp) ?>"><?= htmlspecialchars($sp) ?></option>
  <?php endforeach; ?>
</select>

      <div class="password-container">
        <input type="password" id="counselorPass" name="password" placeholder="Password" required>
        <div class="eye-icon" onclick="togglePassword('counselorPass')">
          <svg viewBox="0 0 24 24">
            <path d="M12 4.5C7 4.5 2.7 7.6 1 12c1.7 4.4 6 7.5 11 7.5s9.3-3.1 11-7.5c-1.7-4.4-6-7.5-11-7.5z"/>
            <circle cx="12" cy="12" r="3"/>
          </svg>
        </div>
      </div>
      <input type="password" name="confirm_password" placeholder="Confirm Password" required>
      <button type="submit">Register</button>
      <?php if (isset($_SESSION['reg_error'])): ?>
    <div style="background: #fee2e2; color: #b91c1c; padding: 12px; border-radius: 8px; margin-bottom: 15px; font-size: 14px; border: 1px solid #fecaca;">
        <?php 
            echo $_SESSION['reg_error']; 
            unset($_SESSION['reg_error']); // Clear the error after showing it
        ?>
    </div>
<?php endif; ?>
    </form>
  </div>
</div>

<div id="successOverlay" class="modal">
  <div class="modal-content" style="width:220px;height:220px;border-radius:50%;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:10px;">
    <svg width="64" height="64" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="11" stroke="#2E6F40" stroke-width="2"/><path d="M7 12.5L10.5 16L17 9" stroke="#2E6F40" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <strong style="color:#2E6F40;font-size:18px;">Successful</strong>
  </div>
</div>

<script>
  // Modal controls
  document.getElementById("registerBtn").onclick = () => document.getElementById("registerModal").style.display = "block";
  document.getElementById("loginBtn").onclick = () => document.getElementById("loginModal").style.display = "block";
  document.getElementById("closeRegister").onclick = () => document.getElementById("registerModal").style.display = "none";
  document.getElementById("closeLogin").onclick = () => document.getElementById("loginModal").style.display = "none";

  function openStudent() { document.getElementById("registerModal").style.display = "none"; document.getElementById("studentModal").style.display = "block"; }
  function openCounselor() { document.getElementById("registerModal").style.display = "none"; document.getElementById("counselorModal").style.display = "block"; }

  window.onclick = e => { if (e.target.classList.contains("modal")) e.target.style.display = "none"; };

  function togglePassword(id) {
    const field = document.getElementById(id);
    if (field.type === "password") field.type = "text";
    else field.type = "password";
  }

  // Search functionality updated to use real data
  const searchInput = document.getElementById("searchInput");
  const specFilter = document.getElementById("specializationFilter");
  const resultsDiv = document.getElementById("searchResults");
  const counselors = <?php echo json_encode($counselors); ?>;

  function doSearch() {
    const query = searchInput.value.toLowerCase().trim();
    const spec = specFilter.value;
    const filtered = counselors.filter(c => 
      (c.name.toLowerCase().includes(query) || c.email.toLowerCase().includes(query)) &&
      (spec === "" || c.specialization === spec)

    );

    if (filtered.length === 0 || (query === "" && spec === "")) {
      resultsDiv.style.display = "none";
      return;
    }

  let html = "";
filtered.forEach(c => {
  html += `
    <div class="result-card" onclick="window.location.href='counselor_profile.php?id=${c.id}'">
      <div>
        <h4>${c.name}</h4>
        <small>${c.email} • ${c.specialization || 'Not specified'}</small>
      </div>
      <button type="button" onclick="event.stopPropagation(); document.getElementById('loginBtn').click()">Book</button>
    </div>
  `;
});
resultsDiv.innerHTML = html;
resultsDiv.style.display = "block";
  }

  searchInput.addEventListener("input", doSearch);
  specFilter.addEventListener("change", doSearch);
  document.addEventListener("click", e => { 
    if (!e.target.closest(".search-container")) resultsDiv.style.display = "none"; 
  });

  const params = new URLSearchParams(window.location.search);
  if (params.get("error") === "1") {
    document.getElementById("loginModal").style.display = "block";
    document.getElementById("loginError").style.display = "block";
  }
  if (params.get("registered") === "1") {
    document.getElementById("successOverlay").style.display = "flex";
    setTimeout(() => {
      document.getElementById("successOverlay").style.display = "none";
      document.getElementById("loginModal").style.display = "block";
      history.replaceState({}, "", "landingpage.php");
    }, 2000);
      }
      const urlParams = new URLSearchParams(window.location.search);

// 1. Handle Counselor Modal
if (urlParams.has('open_counselor_reg')) {
    document.getElementById("counselorModal").style.display = "block";
    // This line removes the error from the URL without reloading the page
    window.history.replaceState({}, document.title, window.location.pathname);
}

// 2. Handle Student Modal
if (urlParams.has('open_student_reg')) {
    document.getElementById("studentModal").style.display = "block";
    // This line removes the error from the URL without reloading the page
    window.history.replaceState({}, document.title, window.location.pathname);
}
  
</script>



</body>
</html>