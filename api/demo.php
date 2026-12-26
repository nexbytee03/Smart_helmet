<?php
// Compatibility endpoint for the local gateway tests. Personal fields are key/session protected.
require_once __DIR__.'/../common/queries.php';
if($_SERVER['REQUEST_METHOD']!=='GET')json_reply(405,['error'=>'GET required']);
$key=trim((string)@file_get_contents(__DIR__.'/.api-key'));
$trusted=$key!=='' && hash_equals($key,$_SERVER['HTTP_X_API_KEY']??'');
$user=$trusted?null:require_user(null,true);
$row=query("SELECT w.worker_id,w.phone,w.supervisor_id,u.name supervisor,w.location_name,w.name worker,w.department,h.serial_number helmet,h.status,h.last_seen,s.*,s.gas_level gas,s.sos_pressed sos,TIMESTAMPDIFF(SECOND,s.recorded_at,UTC_TIMESTAMP()) reading_age_seconds FROM helmets h LEFT JOIN workers w ON w.worker_id=h.worker_id LEFT JOIN users u ON u.user_id=w.supervisor_id JOIN sensor_data s ON s.helmet_id=h.helmet_id WHERE h.serial_number='DEMO-H01' ORDER BY s.data_id DESC LIMIT 1")->fetch_assoc();
if(!$row || (!$trusted && $user['role']!=='admin' && (int)$row['supervisor_id']!==(int)$user['user_id']))json_reply(404,['error'=>'Demo record not found']);
$row['alerts']=query('SELECT alert_id,alert_type,status,message FROM alerts WHERE data_id=? ORDER BY alert_id',[$row['data_id']])->fetch_all(MYSQLI_ASSOC);
$row+=state_for($row);json_reply(200,$row);
