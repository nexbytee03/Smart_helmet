<?php
require_once __DIR__.'/../common/queries.php';$user=require_user('supervisor',true);
if($_SERVER['REQUEST_METHOD']!=='GET')json_reply(405,['error'=>'GET required']);
if(isset($_GET['worker_id'])){
 $id=filter_var($_GET['worker_id'],FILTER_VALIDATE_INT);$worker=$id?worker_details($id,$user):null;
 if(!$worker)json_reply(404,['error'=>'Worker not found']);
 json_reply(200,['worker'=>$worker,'csrf_token'=>csrf_token()]);
}
$workers=[];foreach(filtered_workers($user) as $row)$workers[]=worker_details((int)$row['worker_id'],$user);
json_reply(200,['workers'=>$workers]);
