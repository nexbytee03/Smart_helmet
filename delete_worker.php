<?php
require_once __DIR__.'/../common/auth.php';
require_user('admin');require_post();
try {
 $id=positive_id($_POST['id']??null);
 if(!$id)throw new InvalidArgumentException('Choose a valid worker.');
 query("DELETE FROM workers WHERE worker_id=?",[$id]);
 if(db()->affected_rows===0)throw new InvalidArgumentException('Worker not found.');
 flash('Worker deleted.');
}catch(InvalidArgumentException $e){flash($e->getMessage(),'danger');}
catch(mysqli_sql_exception $e){
 if($e->getCode()===1451)flash('This worker still has an assigned helmet. Unassign or reassign the helmet before deleting the worker.','danger');
 else throw $e;
}
redirect('/admin/manage_workers.php');
