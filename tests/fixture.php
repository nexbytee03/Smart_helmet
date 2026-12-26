<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/db.php';
$tag=$argv[1];
if(!preg_match('/^PortalTest[0-9]+$/D',$tag))exit(1);
if(($argv[2]??'')==='cleanup'){
 $conn=db();$conn->begin_transaction();
 query('DELETE a FROM alerts a JOIN helmets h ON h.helmet_id=a.helmet_id WHERE h.serial_number IN (?,?)',[$tag,$tag.'-managed']);
 query('DELETE s FROM sensor_data s JOIN helmets h ON h.helmet_id=s.helmet_id WHERE h.serial_number IN (?,?)',[$tag,$tag.'-managed']);
 query('DELETE FROM helmets WHERE serial_number IN (?,?)',[$tag,$tag.'-managed']);
 query('DELETE FROM workers WHERE name IN (?,?)',[$tag,$tag.' managed']);
 query('DELETE FROM users WHERE email IN (?,?)',[$tag.'@example.invalid',$tag.'-managed@example.invalid']);
 $conn->commit();exit;
}
$password=bin2hex(random_bytes(10));
query("INSERT INTO users(name,email,password_hash,role) VALUES (?,?,?,'supervisor')",[$tag,$tag.'@example.invalid',password_hash($password,PASSWORD_DEFAULT)]);$sid=db()->insert_id;
query('INSERT INTO workers(name,supervisor_id) VALUES (?,?)',[$tag,$sid]);$wid=db()->insert_id;
query('INSERT INTO helmets(serial_number,worker_id) VALUES (?,?)',[$tag,$wid]);$hid=db()->insert_id;
query("INSERT INTO alerts(helmet_id,alert_type,message) VALUES (?,'sos','Isolated portal test')",[$hid]);$aid=db()->insert_id;
echo json_encode(['supervisor_id'=>$sid,'worker_id'=>$wid,'helmet_id'=>$hid,'alert_id'=>$aid,'email'=>$tag.'@example.invalid','password'=>$password]);
