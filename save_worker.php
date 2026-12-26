<?php
require_once __DIR__.'/../common/auth.php';
require_once __DIR__.'/../ai_service/worksite_location.php';
require_user('admin');require_post();
try {
 $id=positive_id($_POST['id']??null);$supervisor=positive_id($_POST['supervisor_id']??null);$name=field('name',100,true);$department=field('department',50);$phone=field('phone',20);$location=field('location_name',255);
 emergency_worksite_pin($location);
 if($supervisor && !query("SELECT user_id FROM users WHERE user_id=? AND role='supervisor'",[$supervisor])->fetch_assoc())throw new InvalidArgumentException('Choose a valid supervisor.');
 $values=[$name,$department?:null,$phone?:null,$supervisor,$location?:null];
 if($id){if(!query('SELECT worker_id FROM workers WHERE worker_id=?',[$id])->fetch_assoc())throw new InvalidArgumentException('Worker not found.');$values[]=$id;query('UPDATE workers SET name=?,department=?,phone=?,supervisor_id=?,location_name=? WHERE worker_id=?',$values);}
 else query('INSERT INTO workers(name,department,phone,supervisor_id,location_name) VALUES (?,?,?,?,?)',$values);
 flash('Worker saved.');
}catch(InvalidArgumentException $e){flash($e->getMessage(),'danger');}
redirect('/admin/manage_workers.php');
