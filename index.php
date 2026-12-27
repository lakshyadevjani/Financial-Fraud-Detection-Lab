<?php require_once __DIR__.'/bootstrap.php'; require_operator(); ?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
  <meta charset="utf-8">
  <title>Capstone Bank</title>
  <style>
    body {
      padding-top: 60px;
      font-size: 25px;
      background: #f5fce3;
      background: -webkit-linear-gradient(to right, #f5fce3, #e1e6d6);
      background: linear-gradient(to right, #f5fce3, #e1e6d6);
    }

    .center {
      padding-top: 5px;
      background: #d49024;
      display: block;
      margin-top: 20px;
      margin-left: auto;
      margin-right: auto;
      width: 50%;
    }

    .center img {
      display: block;
      margin: 0 auto;
    }
  </style>
</head>

<body>
  <?php include('navbar.php'); ?>

  <div class="center">
    <h1 style="text-align: center">Welcome to the Capstone Bank</h1>
    <!-- Use absolute path to reference the image -->
    <img src="bankImage.jpg" alt="" width="150" height="300">
    <p style="text-align: center; font-size: 20px">Code Developed by Rayan, Priyanshu and Mahesh</p>

    <!-- Demo Account Registration Form -->
    <h2 style="text-align: center;">Demo Account Registration</h2>
    <form action="register.php" method="post" style="text-align: center;">
      <?php csrf_field(); show_flash(); ?>
      <label for="name">Name:</label><br>
      <input type="text" id="name" name="name" required><br>

      <!-- Change the input field name from 'accountno' to 'accID' -->
      <label for="accID">AccountNo:</label><br>
      <input type="text" id="accID" name="accID" required><br>

      <label for="email">Email:</label><br>
      <input type="email" id="email" name="email" required><br>

      <label for="balance">Balance:</label><br>
      <input type="text" id="balance" name="balance" required><br>

      <input type="submit" value="Register">
    </form>
    <!-- End of Demo Account Registration Form -->

  </div>


</body>

</html>
