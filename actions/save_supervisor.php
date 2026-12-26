<?php
require_once __DIR__.'/../common/auth.php';require_user('admin');require_post();
try {
 $id=positive_id($_POST['id']??null);$name=field('name',100,true);$email=field('email',254,true);$password=field('password',200);
 if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid email.');
 if((!$id || $password!=='') && strlen($password)<12)throw new InvalidArgumentException('Use a password with at least 12 characters.');
 if($id){
  if(!query("SELECT user_id FROM users WHERE user_id=? AND role='supervisor'",[$id])->fetch_assoc())throw new InvalidArgumentException('Supervisor not found.');
  if($password!=='')query("UPDATE users SET name=?,email=?,password_hash=? WHERE user_id=? AND role='supervisor'",[$name,$email,password_hash($password,PASSWORD_DEFAULT),$id]);
  else query("UPDATE users SET name=?,email=? WHERE user_id=? AND role='supervisor'",[$name,$email,$id]);
 }else query("INSERT INTO users(name,email,password_hash,role) VALUES (?,?,?,'supervisor')",[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
 flash('Supervisor saved.');
}catch(InvalidArgumentException $e){flash($e->getMessage(),'danger');}
catch(mysqli_sql_exception $e){if($e->getCode()===1062)flash('That email is already in use.','danger');else throw $e;}
redirect('/admin/manage_supervisors.php');
