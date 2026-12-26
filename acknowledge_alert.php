<?php
require_once __DIR__.'/../common/auth.php';$user=require_user('supervisor');require_post();
$id=filter_var($_POST['alert_id']??null,FILTER_VALIDATE_INT);
if(!$id){http_response_code(400);exit('Invalid alert');}
$connection=db();$connection->begin_transaction();
try {
 $alert=query('SELECT a.alert_id,a.status,a.helmet_id,a.alert_type,h.worker_id FROM alerts a JOIN helmets h ON h.helmet_id=a.helmet_id JOIN workers w ON w.worker_id=h.worker_id WHERE a.alert_id=? AND w.supervisor_id=? FOR UPDATE',[$id,$user['user_id']])->fetch_assoc();
 if(!$alert){$connection->rollback();http_response_code(404);exit('Alert not found');}
 if($alert['status']==='new')query("UPDATE alerts SET status='acknowledged',acknowledged_by=?,acknowledged_at=UTC_TIMESTAMP(3) WHERE helmet_id=? AND alert_type=? AND status='new'",[$user['user_id'],$alert['helmet_id'],$alert['alert_type']]);
 $connection->commit();flash('Alert acknowledged.');redirect('/supervisor/worker_details.php?worker_id='.$alert['worker_id']);
}catch(Throwable $e){$connection->rollback();throw $e;}
