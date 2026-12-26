<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/db.php';
$credentials=[];$conn=db();$conn->begin_transaction();
try {
 foreach(['admin'=>['Demo Admin','admin@helmet.example'],'supervisor'=>['Demo Supervisor','demo-supervisor@example.invalid']] as $role=>[$name,$email]){
  $existing=$role==='admin'?query("SELECT user_id,email FROM users WHERE role='admin'")->fetch_assoc():query('SELECT user_id,email FROM users WHERE email=?',[$email])->fetch_assoc();
  if($existing)$email=$existing['email'];
  // Explicit --reset permits regenerating only the labeled local demo passwords.
  if($existing && !in_array('--reset',$argv,true)){$credentials[$role]=['email'=>$email,'note'=>'Already exists; password unchanged'];continue;}
  $password=bin2hex(random_bytes(10));$hash=password_hash($password,PASSWORD_DEFAULT);
  if($existing)query('UPDATE users SET password_hash=? WHERE user_id=?',[$hash,$existing['user_id']]);
  else query('INSERT INTO users(name,email,password_hash,role) VALUES (?,?,?,?)',[$name,$email,$hash,$role]);
  $credentials[$role]=['email'=>$email,'password'=>$password];
 }
 $s=query("SELECT user_id FROM users WHERE email='demo-supervisor@example.invalid'")->fetch_assoc()['user_id'];
 $w=query("SELECT w.worker_id FROM workers w JOIN helmets h ON h.worker_id=w.worker_id WHERE h.serial_number='DEMO-H01'")->fetch_assoc();
 if(!$w){query('INSERT INTO workers(name,department,supervisor_id,location_name) VALUES (?,?,?,?)',['Demo Worker','CSE299 demonstration',$s,'Bailey Road Officers Colony']);$wid=$conn->insert_id;query("INSERT INTO helmets(serial_number,worker_id) VALUES ('DEMO-H01',?)",[$wid]);}
 else query('UPDATE workers SET supervisor_id=? WHERE worker_id=?',[$s,$w['worker_id']]);
 // A second worker with no readings demonstrates UNKNOWN accurately.
 if(!query("SELECT helmet_id FROM helmets WHERE serial_number='DEMO-H02'")->fetch_assoc()){
  query('INSERT INTO workers(name,department,supervisor_id,location_name) VALUES (?,?,?,?)',['Demo Worker Two','CSE299 demonstration',$s,'Dhanmondi']);$wid=$conn->insert_id;
  query("INSERT INTO helmets(serial_number,worker_id) VALUES ('DEMO-H02',?)",[$wid]);
 }
 $conn->commit();file_put_contents(__DIR__.'/../.local-credentials.json',json_encode($credentials,JSON_PRETTY_PRINT));chmod(__DIR__.'/../.local-credentials.json',0600);echo 'Local demo credentials saved to .local-credentials.json'.PHP_EOL;
}catch(Throwable $e){$conn->rollback();throw $e;}
