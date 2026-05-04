<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CityPharma-Log In</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

</head>
<body>

  <div class="page">

    <!-- LEFT SIDE -->
    <section class="left-panel">
      <div class="left-content">
        <p class="tagline">Your Health, Our Knowledge - One Pharmacy.</p>
        <h1 class="hero-title">
          Health <br> is Wealth
        </h1>
        <img src="signimg.png" alt="Pharmacy Image">

        
      </div>
    </section>

    <!-- RIGHT SIDE -->
    <section class="right-panel">
      <div class="auth-card">

        <div class="logo-row">
          
          <h2 class="logo">
            <i class="fas fa-pills"></i>
            CityPharma
          </h2>
          <a href="#" class="signup-link">Sign In</a>
        </div>

        <h1 class="signin-title">Sign In</h1>

        <form action="login_process.php" method="POST" onsubmit="return validataionF()" class="form">

          <div class="form-group">
            <input type="text" id="username" name="username" placeholder="Email or Username" required>
          </div>

          <div class="form-group">
            <input type="password" id="user_pass" name="user_pass" placeholder="Password" required>
          </div>

          
          <div class="select-row">
            <a href="#" class="forgot-link" onclick= "return showMessage()">Forgot password?</a>

            <div class="select">
              <input type="radio" id="admin"  name="role" value="manager" checked >
              <label for="admin">Admin</label>

              <input type="radio" id="User" name="role" value="staff">
              <label for="User">Staff</label>
            </div>
            

          </div>

          <button type="submit" class="signin-button">
            Sign In
          </button>

        </form>

        <div class="footer-row">
          <span>&copy; 2025-2026 CityPharma Ltd.</span>
          <div>
          
            <a href="#">English</a>
          </div>
        </div>

      </div>
    </section>

  </div>
<script src="index.js"></script>
</body>
</html>