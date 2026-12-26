<?php
declare(strict_types=1);
// Private CLI transport. This file is deliberately absent from router.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__,2);
if(is_file($root.'/private/environment.php')) require $root.'/private/environment.php';
require $root.'/config/db.php';
const TABLES=['users','workers','helmets','sensor_data','alerts','emergency_institutions','emergency_service_categories'];
function schema(): array {
    $out=[];
    foreach(TABLES as $table) {
        $cols=[];$pk=[];
        foreach(query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC) as $col) {
            if(str_contains($col['Extra'],'GENERATED')) continue;
            $cols[]=$col['Field'];if($col['Key']==='PRI') $pk[]=$col['Field'];
        }
        $out[$table]=['columns'=>$cols,'pk'=>$pk];
    }
    return $out;
}
function snapshot(array $schema,bool $lock=false): array {
    $suffix=$lock?' FOR UPDATE':'';
    $admins=query("SELECT * FROM users WHERE role='admin'".$suffix)->fetch_all(MYSQLI_ASSOC);
    if(count($admins)!==1) throw new RuntimeException('Exactly one admin required');
    $out=['admin_id'=>(string)$admins[0]['user_id'],'schema'=>$schema,'tables'=>[]];
    foreach($schema as $table=>$s) {
        $columns=implode(',',array_map(fn($c)=>"`$c`",$s['columns']));
        $where=$table==='users'?" WHERE role='supervisor'":'';
        $rows=query("SELECT $columns FROM `$table`$where ORDER BY ".implode(',',$s['pk']).$suffix)->fetch_all(MYSQLI_ASSOC);
        $map=[];
        foreach($rows as $row) {
            $row=array_map(fn($v)=>$v===null?null:(string)$v,$row);
            $key=json_encode(array_map(fn($c)=>$row[$c],$s['pk']),JSON_THROW_ON_ERROR);
            $map[$key]=$row;
        }
        $out['tables'][$table]=(object)$map;
    }
    return $out;
}
function canonical(mixed $v): mixed {
    if(is_object($v)) $v=(array)$v;
    if(is_array($v)) {ksort($v);foreach($v as &$x)$x=canonical($x);}
    return $v;
}
function same(mixed $a,mixed $b): bool {return canonical($a)===canonical($b);}
function validate(array $desired,array $current): void {
    if(!same($desired['schema']??null,$current['schema'])||($desired['admin_id']??null)!==$current['admin_id']) throw new RuntimeException('Metadata mismatch');
    $tables=$desired['tables']??[];
    if(!same(array_keys($tables),array_keys($current['tables']))) throw new RuntimeException('Table mismatch');
    foreach($current['schema'] as $table=>$s) {
        foreach($tables[$table] as $key=>$row) {
            $keys=array_keys($row);sort($keys);$cols=$s['columns'];sort($cols);
            if($keys!==$cols) throw new RuntimeException('Column mismatch');
            foreach($row as $value)if(!is_string($value)&&$value!==null)throw new RuntimeException('Invalid field type');
            if(json_encode(array_map(fn($c)=>$row[$c],$s['pk']),JSON_THROW_ON_ERROR)!==$key) throw new RuntimeException('Key mismatch');
            if($table==='users'&&($row['role']!=='supervisor'||$row['user_id']===$current['admin_id']))throw new RuntimeException('Admin synchronization forbidden');
        }
    }
}
try {
    $mode=$argv[1]??'';$conn=db();$schema=schema();
    if(!in_array($mode,['snapshot','apply','--reset-keep-admin'],true)) throw new RuntimeException('Unknown command');
    $conn->begin_transaction();
    $current=snapshot($schema,$mode!=='snapshot');
    if($mode==='snapshot') {$conn->commit();echo json_encode($current,JSON_THROW_ON_ERROR);exit;}
    if($mode==='--reset-keep-admin') {
        $before=query("SELECT * FROM users WHERE role='admin'")->fetch_assoc();
        foreach(array_reverse(TABLES) as $t)query("DELETE FROM `$t`".($t==='users'?" WHERE role='supervisor'":''));
        $after=query("SELECT * FROM users WHERE role='admin'")->fetch_assoc();
        if($before!==$after) throw new RuntimeException('Admin changed');
        $conn->commit();echo json_encode(['reset'=>true,'admin_preserved'=>true]);exit;
    }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $desired=$input['desired'];validate($desired,$current);
    if(same($current,$desired)) {$conn->commit();echo '{"applied":true}';exit;}
    if(!same($input['expected'],$current))throw new RuntimeException('Concurrent change; review required');
    foreach($schema as $table=>$s) {
        $old=(array)$current['tables'][$table];
        foreach($desired['tables'][$table] as $key=>$row) {
            if(isset($old[$key])&&same($old[$key],$row))continue;
            if(isset($old[$key])) {
                $cols=array_values(array_diff($s['columns'],$s['pk']));
                $sets=implode(',',array_map(fn($c)=>"`$c`=?",$cols));
                $where=implode(' AND ',array_map(fn($c)=>"`$c`=?",$s['pk']));
                query("UPDATE `$table` SET $sets WHERE $where",array_map(fn($c)=>$row[$c],array_merge($cols,$s['pk'])));
            } else {
                $cols=implode(',',array_map(fn($c)=>"`$c`",$s['columns']));$marks=implode(',',array_fill(0,count($s['columns']),'?'));
                query("INSERT INTO `$table` ($cols) VALUES ($marks)",array_map(fn($c)=>$row[$c],$s['columns']));
            }
        }
    }
    foreach(array_reverse($schema,true) as $table=>$s) {
        foreach((array)$current['tables'][$table] as $key=>$row) if(!array_key_exists($key,$desired['tables'][$table])) {
            $where=implode(' AND ',array_map(fn($c)=>"`$c`=?",$s['pk']));
            query("DELETE FROM `$table` WHERE $where",array_map(fn($c)=>$row[$c],$s['pk']));
        }
    }
    if(!same(snapshot($schema,true),$desired))throw new RuntimeException('Database normalized values; review required');
    $conn->commit();echo '{"applied":true}';
} catch(Throwable $e) {
    if(isset($conn))$conn->rollback();
    // Never expose SQL values or password hashes through transport logs.
    fwrite(STDERR,$e instanceof mysqli_sql_exception?'Database constraint or connection failure; review required.':$e->getMessage());exit(1);
}
