<?php
declare(strict_types=1);
require_once __DIR__.'/../common/queries.php';
require_once __DIR__.'/../ai_service/gemini_retrieval.php';
require_once __DIR__.'/../ai_service/worksite_location.php';
$user=require_user('supervisor',true);
$id=filter_input(INPUT_GET,'worker_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id) json_reply(400,['error'=>'Invalid worker ID']);
$worker=query('SELECT w.worker_id,w.location_name,(SELECT COUNT(*) FROM helmets h WHERE h.worker_id=w.worker_id) AS helmet_count FROM workers w WHERE w.worker_id=? AND w.supervisor_id=?',[$id,$user['user_id']])->fetch_assoc();
if(!$worker) json_reply(404,['error'=>'Worker not found']);
$location=trim((string)($worker['location_name']??''));
if($location==='') json_reply(422,['error'=>'This worker has no registered location. Add a worksite in worker management first.']);
$areas=json_decode((string)file_get_contents(__DIR__.'/../ai_service/area_coordinates.json'),true,512,JSON_THROW_ON_ERROR);
try{
    $origin=emergency_resolve_worksite($location,$areas);
}catch(InvalidArgumentException $e){
    json_reply(422,['error'=>$e->getMessage()]);
}
if($origin===null)json_reply(422,['error'=>'Worksite name could not be matched. Ask an admin to add its latitude and longitude to the registered work location.']);
$areaKey=$origin['label'];
$facilities=json_decode((string)file_get_contents(__DIR__.'/../ai_service/deduplicated_facilities.json'),true,512,JSON_THROW_ON_ERROR);
$directory=json_decode((string)file_get_contents(__DIR__.'/../ai_service/dhaka_emergency_services.json'),true,512,JSON_THROW_ON_ERROR);
$verifiedProviders=[];foreach($directory as $record)if(($record['record_kind']??'')==='facility'&&in_array('emergency_hospital',$record['service_types']??[],true))$verifiedProviders[emergency_location_key((string)$record['name'])]=$record;

$readings=query('SELECT s.*, TIMESTAMPDIFF(SECOND,s.recorded_at,UTC_TIMESTAMP()) AS reading_age_seconds
    FROM helmets h JOIN workers w ON w.worker_id=h.worker_id
    JOIN sensor_data s ON s.data_id=(SELECT d.data_id FROM sensor_data d
        WHERE d.helmet_id=h.helmet_id ORDER BY d.recorded_at DESC,d.data_id DESC LIMIT 1)
    WHERE w.worker_id=? AND w.supervisor_id=? ORDER BY s.recorded_at DESC,s.data_id DESC',
    [$id,$user['user_id']])->fetch_all(MYSQLI_ASSOC);
$activeFlags=[];
foreach(pending_hazards($id) as $pending){
    foreach($pending as $field)$activeFlags[$field]=HAZARDS[$field];
}
$latestFresh=null;
$helmetUnworn=false;
$completeFlags=count($readings)===(int)$worker['helmet_count'];
foreach($readings as $reading){
    $state=state_for($reading);
    if($state['is_stale']){
        $completeFlags=false;
        continue;
    }
    $latestFresh??=$reading['recorded_at'];
    if($state['last_known_status']!=='SAFE')$completeFlags=false;
    if(isset($reading['helmet_worn'])&&(int)$reading['helmet_worn']===0)$helmetUnworn=true;
    foreach(HAZARDS as $field=>$label){
        if((string)($reading[$field]??'')==='1')$activeFlags[$field]=$label;
    }
}
$hazardStatus=($activeFlags||$helmetUnworn)?'active':($latestFresh!==null&&$completeFlags?'no_active_flags':'unknown');
$hazard=['status'=>$hazardStatus,'active_flags'=>array_merge(array_values(array_intersect_key(HAZARDS,$activeFlags)),$helmetUnworn?['Helmet not worn']:[]),
    'recorded_at'=>$latestFresh??$readings[0]['recorded_at']??null];
$fireActive=isset($activeFlags['flame_detected']);
$order=$fireActive?['fire_stations','burn_units','ambulances','hospitals']:
    ($activeFlags?['ambulances','hospitals']:['hospitals','ambulances']);
$hospitals=[];$ambulances=[];$fireStations=[];$burnUnits=[];

foreach($facilities as $facility){
 if(!isset($facility['latitude'],$facility['longitude'])||!is_numeric($facility['latitude'])||!is_numeric($facility['longitude']))continue;
 $type=strtolower((string)($facility['facility_type']??''));$name=(string)($facility['name']??'');
 $isAmbulance=str_contains($type,'ambulance')||preg_match('/\bambulance\b/i',$name)===1;
 $isHospital=emergency_is_hospital($facility);
 if(!$isAmbulance&&!$isHospital)continue;
 $lat=(float)$facility['latitude'];$lon=(float)$facility['longitude'];$distance=emergency_distance_km((float)$origin['latitude'],(float)$origin['longitude'],$lat,$lon);
 $verified=$verifiedProviders[emergency_location_key($name)]??null;$item=['name'=>$name,'retrieval_id'=>'osm:'.$facility['osm_id'],'address'=>(string)($facility['address']??''),'phone'=>(string)($facility['phone']??''),'official_contacts'=>$verified['contacts']??[],'distance_km'=>$distance,'latitude'=>$lat,'longitude'=>$lon,'source'=>(string)($facility['source']??'OpenStreetMap'),'verification_status'=>(string)($facility['verification_status']??'unverified'),'map_url'=>'https://www.google.com/maps/search/?api=1&query='.rawurlencode($lat.','.$lon)];
 if($isAmbulance)$ambulances[]=$item;elseif($isHospital)$hospitals[]=$item;
}

foreach($directory as $record){
    if($record['record_kind']!=='facility'||!is_numeric($record['latitude'])||!is_numeric($record['longitude']))continue;
    $lat=(float)$record['latitude'];$lon=(float)$record['longitude'];
    $item=['name'=>$record['name'],'address'=>$record['address'],'phone'=>'',
        'official_contacts'=>$record['contacts'],'latitude'=>$lat,'longitude'=>$lon,'distance_km'=>emergency_distance_km((float)$origin['latitude'],(float)$origin['longitude'],$lat,$lon),
        'source'=>'Reviewed directory','source_url'=>$record['source_url'],'retrieval_id'=>$record['institution_id'],'verification_status'=>'source reviewed',
        'map_url'=>'https://www.google.com/maps/search/?api=1&query='.rawurlencode($lat.','.$lon)];
    if(in_array('ambulance',$record['service_types'],true))$ambulances[]=$item;
    if($fireActive&&in_array('fire_service',$record['service_types'],true))$fireStations[]=$item;
    if($fireActive&&in_array('burn_care',$record['service_types'],true))$burnUnits[]=$item;
}
$fireStations=emergency_nearest($fireStations);
$burnUnits=emergency_nearest($burnUnits);
$hospitals=emergency_nearest($hospitals);
$ambulances=emergency_nearest($ambulances);
$emergencyContacts=[];
foreach($directory as $record){if(!in_array($record['record_kind']??'',['facility','dispatch'],true))continue;$types=$record['service_types']??[];if(!in_array('ambulance',$types,true)&&!in_array('emergency_dispatch',$types,true)&&!($fireActive&&$record['record_kind']==='dispatch'&&in_array('fire_service',$types,true)))continue;foreach($record['contacts']??[] as $contact){$emergencyContacts[]=['name'=>(string)$record['name'],'label'=>(string)($contact['label']??'Emergency contact'),'phone'=>(string)($contact['phone']??''),'source_url'=>(string)($contact['source_url']??$record['source_url']??''),'last_verified'=>(string)($record['last_verified']??'')];}}
$services=['hospitals'=>$hospitals,'ambulances'=>$ambulances,'fire_stations'=>$fireStations,'burn_units'=>$burnUnits];
$summary=emergency_gemini_summary($origin['pinned']?'the registered worksite':$areaKey,$origin,$hazard,$order,$services,($_GET['summary']??'')==='1');
json_reply(200,$summary+['worker_location'=>$areaKey,'hazard'=>$hazard,'service_order'=>$order,'hospitals'=>$hospitals,'ambulances'=>$ambulances,'fire_stations'=>$fireStations,'burn_units'=>$burnUnits,'emergency_contacts'=>$emergencyContacts,'notice'=>'Distances are straight-line estimates. OpenStreetMap listings are unverified and may be incomplete. Call a listed number to confirm service and availability.']);
function emergency_is_hospital(array $facility):bool
{
    if(strtolower((string)($facility['category']??''))!=='hospital')return false;
    $name=(string)($facility['name']??'');
    if(preg_match('/\b(?:head[ -]?office|corporate[ -]?office|supply chain management)\b/i',$name))return false;
    if(preg_match('/\b(?:diagnostic|diagonistic|imaging|pathology|consultation)\b/i',$name)
        &&!preg_match('/\bhospital\b/i',$name))return false;
    return !preg_match('/\b(?:neuro |cardiac )?icu\s*,/i',$name);
}

function emergency_facility_name_key(string $name):string
{
    $key=emergency_location_key($name);
    $key=preg_replace('/\bcentre\b/u','center',$key)??$key;
    $short=preg_replace('/ (?:hospitals?|fire station|ambulance(?: service)?|burn (?:care|unit))$/u','',$key);
    return $short?:$key;
}

function emergency_unique_facilities(array $facilities):array
{
    $unique=[];
    $names=[];
    $details=static fn(array $item):array=>[
        count($item['official_contacts']),$item['address']!=='',$item['phone']!=='',strlen($item['name'])
    ];
    foreach($facilities as $facility){
        $key=emergency_facility_name_key($facility['name']);
        $match=null;
        foreach($unique as $i=>$candidate){
            if(abs($facility['latitude']-$candidate['latitude'])>0.002||
                abs($facility['longitude']-$candidate['longitude'])>0.0021)continue;
            $other=$names[$i];
            $distance=emergency_distance_km($facility['latitude'],$facility['longitude'],
                $candidate['latitude'],$candidate['longitude']);
            $minLength=min(strlen($key),strlen($other));
            $same=$key!==''&&$key===$other&&$distance<=0.2;
            $similar=$distance<=0.15&&$minLength>=8&&preg_match('/^[a-z ]+$/D',$key)&&
                preg_match('/^[a-z ]+$/D',$other)&&levenshtein($key,$other)<=($minLength>=14?2:1);
            if($same||$similar){
                $match=$i;
                break;
            }
        }
        if($match===null){
            $unique[]=$facility;
            $names[]=$key;
        }elseif($details($facility)>$details($unique[$match])){
            $unique[$match]=$facility;
            $names[$match]=$key;
        }
    }
    return $unique;
}

function emergency_nearest(array $items):array{
    $items=emergency_unique_facilities($items);
    usort($items,static fn($a,$b)=>$a['distance_km']<=>$b['distance_km']);
    return array_map(static function(array $item):array{
        $item['distance_km']=round($item['distance_km'],1);
        return $item;
    },array_slice($items,0,5));
}
function emergency_distance_km(float $lat1,float $lon1,float $lat2,float $lon2):float{$r=6371;$lat1=deg2rad($lat1);$lat2=deg2rad($lat2);$dlat=$lat2-$lat1;$dlon=deg2rad($lon2-$lon1);$a=sin($dlat/2)**2+cos($lat1)*cos($lat2)*sin($dlon/2)**2;return 2*$r*atan2(sqrt($a),sqrt(max(0.0,1-$a)));}
