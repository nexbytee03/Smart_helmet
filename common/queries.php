<?php
require_once __DIR__.'/auth.php';
const HAZARDS = ['flame_detected'=>'Fire','temperature_detected'=>'Temperature','gas_detected'=>'Gas','fall_detected'=>'Fall','impact_detected'=>'Impact','sos_pressed'=>'SOS'];
const HAZARD_ALERT_TYPES = ['flame_detected'=>'flame','temperature_detected'=>'temperature','gas_detected'=>'gas','fall_detected'=>'fall','impact_detected'=>'impact','sos_pressed'=>'sos'];
function pending_hazards(int $workerId): array {
    $fields=array_flip(HAZARD_ALERT_TYPES);
    $pending=[];
    $rows=query("SELECT DISTINCT a.helmet_id,a.alert_type FROM alerts a JOIN helmets h ON h.helmet_id=a.helmet_id
        WHERE h.worker_id=? AND h.status='active' AND a.status='new' AND a.acknowledged_at IS NULL",[$workerId]);
    foreach($rows as $row){
        $field=$fields[$row['alert_type']]??null;
        if($field!==null)$pending[$row['helmet_id']][]=$field;
    }
    return $pending;
}
const OPTIONAL_HELMET_HAZARDS = ['impact_detected'];
function state_for(?array $reading): array {
    if (!$reading) return ['safety_status'=>'UNKNOWN','is_stale'=>true,'last_known_status'=>'UNKNOWN'];
    $danger = isset($reading['helmet_worn']) && (int)$reading['helmet_worn']===0;
    $complete=isset($reading['helmet_worn'],$reading['temperature'],$reading['humidity'],$reading['gas_level']);
    foreach(HAZARDS as $key=>$label) {
        if (!isset($reading[$key])) {
            if (!in_array($key,OPTIONAL_HELMET_HAZARDS,true)) $complete=false;
        }
        elseif ((int)$reading[$key]===1) $danger=true;
    }
    $known=$danger?'DANGER':($complete?'SAFE':'UNKNOWN');
    $age=$reading['reading_age_seconds']??null;
    $stale=$age===null || (int)$age>60 || (int)$age<0;
    return ['safety_status'=>$stale?'OFFLINE':$known,'is_stale'=>$stale,'last_known_status'=>$known];
}
function filtered_workers(array $user): array {
    $site=$_GET['worksite']??'';
    $unregistered=$_GET['unregistered']??'';
    if(!is_string($site)||mb_strlen($site)>255||!is_string($unregistered)||!in_array($unregistered,['','0','1'],true)) {
        http_response_code(400);exit('Invalid worksite filter');
    }
    $sql='SELECT worker_id FROM workers WHERE supervisor_id=?';$params=[$user['user_id']];
    if($unregistered==='1') $sql.=" AND (location_name IS NULL OR location_name='')";
    elseif($site!=='') {$sql.=' AND location_name=?';$params[]=$site;}
    return query($sql.' ORDER BY name,worker_id',$params)->fetch_all(MYSQLI_ASSOC);
}
function worker_details(int $id,array $user): ?array {
    $sql='SELECT w.*,u.name supervisor FROM workers w LEFT JOIN users u ON u.user_id=w.supervisor_id WHERE w.worker_id=?';
    $params=[$id];
    if ($user['role']!=='admin') {$sql.=' AND w.supervisor_id=?';$params[]=$user['user_id'];}
    $worker=query($sql,$params)->fetch_assoc();
    if (!$worker) return null;
    $helmets=query('SELECT * FROM helmets WHERE worker_id=? ORDER BY helmet_id',[$id])->fetch_all(MYSQLI_ASSOC);
    $pending=pending_hazards($id);
    foreach($helmets as &$helmet) {
        $reading=query('SELECT *,TIMESTAMPDIFF(SECOND,recorded_at,UTC_TIMESTAMP()) reading_age_seconds FROM sensor_data WHERE helmet_id=? ORDER BY recorded_at DESC,data_id DESC LIMIT 1',[$helmet['helmet_id']])->fetch_assoc();
        if($reading) unset($reading['battery_percentage']);
        $helmet['reading']=$reading;
        $helmet['history']=array_reverse(query('SELECT data_id,recorded_at,temperature,humidity,gas_level FROM sensor_data WHERE helmet_id=? ORDER BY recorded_at DESC,data_id DESC LIMIT 60',[$helmet['helmet_id']])->fetch_all(MYSQLI_ASSOC));
        $helmet+=state_for($reading);
        $helmet['pending_hazards']=$pending[$helmet['helmet_id']]??[];
        if($helmet['pending_hazards'])$helmet['safety_status']='DANGER';
    }
    unset($helmet);
    $active=array_values(array_filter($helmets,fn($h)=>$h['status']==='active'));
    $states=array_column($active,'safety_status');
     $worker['safety_status']=in_array('DANGER',$states,true)?'DANGER':(in_array('OFFLINE',$states,true)?'OFFLINE':(($states && !in_array('UNKNOWN',$states,true))?'SAFE':'UNKNOWN'));
    $known=array_column($active,'last_known_status');
    $worker['last_known_status']=in_array('DANGER',$known,true)?'DANGER':(($known && !in_array('UNKNOWN',$known,true))?'SAFE':'UNKNOWN');
    $worker['helmets']=$helmets;
    $worker['alerts']=query('SELECT a.*,h.serial_number,u.name acknowledged_name FROM alerts a JOIN helmets h ON h.helmet_id=a.helmet_id LEFT JOIN users u ON u.user_id=a.acknowledged_by WHERE h.worker_id=? AND a.acknowledged_at IS NULL ORDER BY a.triggered_at DESC,a.alert_id DESC LIMIT 50',[$id])->fetch_all(MYSQLI_ASSOC);
    return $worker;
}
function badge(string $status): string {
    $color=['SAFE'=>'success','DANGER'=>'danger','UNKNOWN'=>'secondary','OFFLINE'=>'secondary','new'=>'danger','acknowledged'=>'warning','resolved'=>'success'][$status] ?? 'secondary';
    return '<span class="badge text-bg-'.$color.'">'.e($status).'</span>';
}
