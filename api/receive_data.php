<?php
require_once __DIR__.'/../common/queries.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');json_reply(405,['error'=>'POST required']);}

    $key = trim((string) @file_get_contents(__DIR__.'/.api-key'));
    if ($key === '') json_reply(503, ['error'=>'API key not configured']);
    if (!hash_equals($key, $_SERVER['HTTP_X_API_KEY'] ?? '')) json_reply(401, ['error'=>'Invalid API key']);
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') json_reply(415, ['error'=>'Send application/json']);
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (strlen($raw) > 8192) json_reply(413, ['error'=>'Payload too large']);
    try { $obj = json_decode($raw, false, 32, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { json_reply(400, ['error'=>'Invalid JSON']); }
    if (!$obj instanceof stdClass) json_reply(400, ['error'=>'Expected a JSON object']);
    $data = (array) $obj;
    $numbers = ['battery_percentage','temperature','humidity','gas_level','acceleration_x','acceleration_y','acceleration_z','gyro_x','gyro_y','gyro_z'];
    $flags = ['gas_detected','temperature_detected','humidity_detected','flame_detected','fall_detected','impact_detected','helmet_worn','sos_pressed'];
    $extraFlags = [];
    if (array_diff(array_keys($data), array_merge(['serial_number'], $numbers, $flags, $extraFlags))) json_reply(400,['error'=>'Unknown field']);
    if (!isset($data['serial_number']) || !is_string($data['serial_number']) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $data['serial_number'])) json_reply(400,['error'=>'Valid serial_number required']);
    $present = 0;
    foreach ($numbers as $field) {
        $v = $data[$field] ?? null;
        if ($v === null) continue;
        $present++;
        if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v) || abs($v)>1e9) json_reply(400,['error'=>"Invalid $field"]);
        if ($field === 'battery_percentage' && ($v<0 || $v>100)) json_reply(400,['error'=>'battery_percentage must be 0–100']);
        if ($field === 'humidity' && ($v<0 || $v>100)) json_reply(400,['error'=>'humidity must be 0–100']);
        if ($field === 'gas_level' && (!is_int($v) || $v<0 || $v>4095)) json_reply(400,['error'=>'gas_level must be an integer from 0–4095']);
    }
    foreach (array_merge($flags, $extraFlags) as $field) {
        $v=$data[$field] ?? null;
        if ($v===null) continue;
        $present++;
        if (!in_array($v,[true,false,0,1],true)) json_reply(400,['error'=>"$field must be boolean or 0/1"]);
        $data[$field]=(int)$v;
    }
    if (!$present) json_reply(400,['error'=>'At least one reading or flag is required']);
$conn=db();$conn->begin_transaction();
try {
 $helmet=query('SELECT helmet_id FROM helmets WHERE serial_number=? FOR UPDATE',[$data['serial_number']])->fetch_assoc();
 if(!$helmet){$conn->rollback();json_reply(404,['error'=>'Unknown helmet; register it first']);}
 $previous=query('SELECT * FROM sensor_data WHERE helmet_id=? ORDER BY recorded_at DESC,data_id DESC LIMIT 1',[$helmet['helmet_id']])->fetch_assoc();
 $pending=array_column(query("SELECT DISTINCT alert_type FROM alerts WHERE helmet_id=? AND status='new' AND acknowledged_at IS NULL",[$helmet['helmet_id']])->fetch_all(MYSQLI_ASSOC),'alert_type');
 $columns=array_merge($numbers,$flags);$values=[$helmet['helmet_id']];foreach($columns as $column)$values[]=$data[$column]??null;
 query('INSERT INTO sensor_data (helmet_id,'.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns)+1,'?')).')',$values);$id=$conn->insert_id;
 query('UPDATE helmets SET last_seen=UTC_TIMESTAMP() WHERE helmet_id=?',[$helmet['helmet_id']]);
 $types=[];
 foreach(HAZARD_ALERT_TYPES as $flag=>$type){
     if(($data[$flag]??null)===1&&(int)($previous[$flag]??0)!==1&&!in_array($type,$pending,true))$types[]=$type;
 }
 if(($data['helmet_worn']??null)===0&&(!isset($previous['helmet_worn'])||(int)$previous['helmet_worn']!==0)&&!in_array('helmet_not_worn',$pending,true))$types[]='helmet_not_worn';
 foreach($types as $type)query('INSERT INTO alerts(helmet_id,data_id,alert_type,message) VALUES (?,?,?,?)',[$helmet['helmet_id'],$id,$type,(str_starts_with($data['serial_number'],'DEMO-')?'DEMO ONLY: ':'').'Gateway reported '.$type]);
 $conn->commit();json_reply(201,['data_id'=>$id,'helmet_id'=>(int)$helmet['helmet_id'],'alerts_created'=>count($types)]);
}catch(Throwable $e){$conn->rollback();throw $e;}
