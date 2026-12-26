<?php
require_once __DIR__.'/../common/auth.php';
require_user('admin');require_post();
try {
 $id=positive_id($_POST['id']??null);
 if(!$id)throw new InvalidArgumentException('Choose a valid supervisor.');
 query("DELETE FROM users WHERE user_id=? AND role='supervisor'",[$id]);
 if(db()->affected_rows===0)throw new InvalidArgumentException('Supervisor not found.');
 flash('Supervisor deleted.');
}catch(InvalidArgumentException $e){flash($e->getMessage(),'danger');}
catch(mysqli_sql_exception $e){
 if($e->getCode()===1451)flash('This supervisor has assigned workers or acknowledged alerts. Reassign workers first; accounts referenced by alert history must be retained.','danger');
 else throw $e;
}
redirect('/admin/manage_supervisors.php');
