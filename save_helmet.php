<?php
require_once __DIR__.'/../common/auth.php';require_user('admin');require_post();
try {
 $id=positive_id($_POST['id']??null);$worker=positive_id($_POST['worker_id']??null);$serial=field('serial_number',50,true);$status=field('status',20,true);
 if(!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$serial))throw new InvalidArgumentException('Use letters, numbers, hyphens or underscores for the serial number.');
 if(!in_array($status,['active','maintenance','retired'],true))throw new InvalidArgumentException('Invalid helmet status.');
 if($worker && !query('SELECT worker_id FROM workers WHERE worker_id=?',[$worker])->fetch_assoc())throw new InvalidArgumentException('Worker not found.');
 if($id){if(!query('SELECT helmet_id FROM helmets WHERE helmet_id=?',[$id])->fetch_assoc())throw new InvalidArgumentException('Helmet not found.');query('UPDATE helmets SET serial_number=?,worker_id=?,status=? WHERE helmet_id=?',[$serial,$worker,$status,$id]);}
 else query('INSERT INTO helmets(serial_number,worker_id,status) VALUES (?,?,?)',[$serial,$worker,$status]);
 flash('Helmet saved.');
}catch(InvalidArgumentException $e){flash($e->getMessage(),'danger');}
catch(mysqli_sql_exception $e){if($e->getCode()===1062)flash('That helmet serial number is already registered.','danger');else throw $e;}
redirect('/admin/manage_helmets.php');
