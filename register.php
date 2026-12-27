<?php
require_once __DIR__.'/bootstrap.php';
require_operator();
require_post_csrf();
$name=$_POST['name'] ?? null;
$email=$_POST['email'] ?? null;
$id=positive_int($_POST['accID'] ?? null);
$balance=nonnegative_int($_POST['balance'] ?? null);
if (!is_string($name) || trim($name)==='' || strlen($name)>50 || !is_string($email) || strlen($email)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $id===null || $balance===null) {
    flash('Invalid account details.'); header('Location: index.php',true,303); exit;
}
try {
    $conn=database();
    $stmt=$conn->prepare('INSERT INTO accountdetails (accID,name,email,balance) VALUES (?,?,?,?)');
    $name=trim($name); $stmt->bind_param('issi',$id,$name,$email,$balance); $stmt->execute();
    flash('Demo account created.');
} catch (mysqli_sql_exception $e) {
    flash('Account creation failed. Account ID or email may already exist.');
}
header('Location: index.php',true,303);
exit;
