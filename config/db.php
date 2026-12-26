<?php
declare(strict_types=1);
function db(): mysqli {
    static $conn = null;
    if ($conn === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $local=is_file(__DIR__.'/local.php')?require __DIR__.'/local.php':[];
        $setting=static function(string $key,mixed $default) use($local): mixed {
            $env=getenv('HELMET_DB_'.strtoupper($key));
            return $env!==false?$env:($local[$key]??$default);
        };
        $conn = new mysqli($setting('host','localhost'), $setting('user','root'), $setting('password',''), $setting('name','smart_helmet'), (int)$setting('port',3306), $setting('socket','/tmp/mysql.sock') ?: null);
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+00:00'");
    }
    return $conn;
}
function query(string $sql, array $params = []): mysqli_result|bool {
    $conn=db();
    if (method_exists($conn,'execute_query')) return $conn->execute_query($sql,$params);
    $stmt=$conn->prepare($sql);
    if ($params) {
        $types='';
        foreach ($params as $value) $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
        $bindings=[$types];
        foreach ($params as $index=>$_) $bindings[]=&$params[$index];
        call_user_func_array([$stmt,'bind_param'],$bindings);
    }
    $stmt->execute();
    return $stmt->field_count > 0 ? $stmt->get_result() : true;
}
