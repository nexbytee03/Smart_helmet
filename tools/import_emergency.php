<?php
// CLI only. Accept reviewed JSON from stdin, validate with the canonical validator.
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/db.php';
try {
 $input=stream_get_contents(STDIN);$rows=json_decode($input,true,512,JSON_THROW_ON_ERROR);
 $code='import sys,json; sys.path.insert(0,sys.argv[1]); from emergency_directory import validate; validate(json.load(sys.stdin))';
 $proc=proc_open(['python3','-c',$code,__DIR__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($proc))throw new RuntimeException('Cannot start validator');
 fwrite($pipes[0],$input);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
 if(proc_close($proc)!==0)throw new RuntimeException('Directory validation failed: '.$err);
 $db=db();if((int)query("SELECT GET_LOCK('helmet_emergency_import',10) ok")->fetch_assoc()['ok']!==1)throw new RuntimeException('Import busy');
 try {
  $schema=file_get_contents(__DIR__.'/../database/migrations/003_emergency_directory.sql');
  foreach(explode(';',preg_replace('/^--.*$/m','',$schema)) as $sql)if(trim($sql)!=='')$db->query($sql);
  $db->begin_transaction();$inserted=0;
  try {
   foreach($rows as $r){
    $hash=hash('sha256',json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    $old=query('SELECT record_sha256 FROM emergency_institutions WHERE institution_id=?',[$r['institution_id']])->fetch_assoc();
    if($old){if($old['record_sha256']!==$hash)throw new RuntimeException('Changed existing record requires review: '.$r['institution_id']);continue;}
    $fields=['institution_id','name','record_kind','city','coverage','area','address','latitude','longitude','contacts','description','source_url','last_verified','verification_method','availability_status'];
    $values=[];foreach($fields as $f)$values[]=$f==='contacts'?json_encode($r[$f],JSON_THROW_ON_ERROR):$r[$f];$values[]=$hash;
    query('INSERT INTO emergency_institutions ('.implode(',',$fields).',record_sha256) VALUES ('.implode(',',array_fill(0,count($values),'?')).')',$values);
    foreach($r['service_types'] as $type)query('INSERT INTO emergency_service_categories VALUES (?,?)',[$r['institution_id'],$type]);$inserted++;
   }
   $db->commit();echo json_encode(['inserted'=>$inserted,'skipped'=>count($rows)-$inserted]).PHP_EOL;
  }catch(Throwable $e){$db->rollback();throw $e;}
 }finally{query("SELECT RELEASE_LOCK('helmet_emergency_import')");}
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
