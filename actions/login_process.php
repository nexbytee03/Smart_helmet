<?php
require_once __DIR__.'/../common/auth.php';require_post();
$role=is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
if (!in_array($role,['admin','supervisor'],true)) {http_response_code(400);exit('Invalid role');}
$email=is_string($_POST['email'] ?? null)?trim($_POST['email']):'';
$password=is_string($_POST['password'] ?? null)?$_POST['password']:'';
$user=query('SELECT user_id,password_hash FROM users WHERE email=? AND role=?',[$email,$role])->fetch_assoc();
if (!$user || !password_verify($password,$user['password_hash'])) {flash('Invalid email or password.','danger');redirect('/'.$role.'/'.$role.'_login.php');}
session_regenerate_id(true);$_SESSION=[];$_SESSION['user_id']=$user['user_id'];csrf_token();redirect('/'.$role.'/'.$role.'_dashboard.php');
