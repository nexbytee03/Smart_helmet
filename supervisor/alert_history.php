<?php
require_once __DIR__.'/../common/queries.php';$user=require_user('supervisor');$title='Alert history';
$id=isset($_GET['worker_id'])?filter_var($_GET['worker_id'],FILTER_VALIDATE_INT):null;
if(isset($_GET['worker_id'])&&(!$id||!worker_details($id,$user))){http_response_code(404);exit('Worker not found');}
$page=max(1,(int)($_GET['page']??1));$offset=min($page-1,1000000)*50;
$sql='SELECT a.*,h.serial_number,u.name acknowledged_name FROM alerts a JOIN helmets h ON h.helmet_id=a.helmet_id JOIN workers w ON w.worker_id=h.worker_id LEFT JOIN users u ON u.user_id=a.acknowledged_by WHERE w.supervisor_id=? AND a.acknowledged_at IS NOT NULL';$params=[$user['user_id']];
if($id){$sql.=' AND w.worker_id=?';$params[]=$id;}
$params[]=$offset;$alerts=query($sql.' ORDER BY a.acknowledged_at DESC,a.alert_id DESC LIMIT 51 OFFSET ?',$params)->fetch_all(MYSQLI_ASSOC);
$more=count($alerts)>50;$alerts=array_slice($alerts,0,50);include __DIR__.'/../common/navbar.php'; ?>
<a href="/supervisor/supervisor_dashboard.php">← Your workers</a><h1 class="h2 mt-3">Alert history</h1><p class="text-muted">Acknowledged alerts for your currently assigned workers<?= $id?' · Worker #'.e($id):'' ?>.</p>
<?php include __DIR__.'/../common/alert_table.php'; ?><div class="d-flex gap-3 my-3"><?php if($page>1): ?><a href="?<?= e(http_build_query(['page'=>$page-1,'worker_id'=>$id])) ?>">Previous</a><?php endif; ?><?php if($more): ?><a href="?<?= e(http_build_query(['page'=>$page+1,'worker_id'=>$id])) ?>">Next</a><?php endif; ?></div><?php include __DIR__.'/../common/footer.php'; ?>
