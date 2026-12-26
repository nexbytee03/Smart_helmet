<?php
declare(strict_types=1);
require_once __DIR__.'/../config/db.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if (session_status() !== PHP_SESSION_ACTIVE) {
    $localSessionPath=dirname(__DIR__).'/.sessions';
    if (is_dir($localSessionPath) && is_writable($localSessionPath)) ini_set('session.save_path',$localSessionPath);
    ini_set('session.use_strict_mode','1');
    session_name('helmet_session');
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','path'=>'/']);
    session_start();
}
set_exception_handler(function(Throwable $error) {
    error_log('Helmet error: '.$error->getMessage());
    http_response_code(503);
    if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        header('Content-Type: application/json'); echo json_encode(['error'=>'Service temporarily unavailable']);
    } else { echo 'Service temporarily unavailable. Please try again.'; }
});
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''),ENT_QUOTES,'UTF-8'); }
function json_reply(int $status,array $body): never { http_response_code($status); header('Content-Type: application/json'); echo json_encode($body,JSON_THROW_ON_ERROR);exit; }
function redirect(string $url): never { header('Location: '.$url);exit; }
function current_user(): ?array {
    if (!isset($_SESSION['user_id'])) return null;
    return query('SELECT user_id,name,email,role FROM users WHERE user_id=?',[$_SESSION['user_id']])->fetch_assoc();
}
function require_user(?string $role=null,bool $json=false): array {
    $user=current_user();
    if (!$user) {
        if ($json) json_reply(401,['error'=>'Login required']);
        redirect('/'.($role ?: 'supervisor').'/'.($role ?: 'supervisor').'_login.php');
    }
    if ($role && $user['role']!==$role) {
        if ($json) json_reply(403,['error'=>'Access denied']);
        http_response_code(403);exit('Access denied');
    }
    return $user;
}
function csrf_token(): string { return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="'.csrf_token().'">'; }
function require_post(): void {
    if ($_SERVER['REQUEST_METHOD']!=='POST') {header('Allow: POST');http_response_code(405);exit('POST required');}
    $value=$_POST['csrf_token'] ?? null;
    if (!is_string($value) || !hash_equals(csrf_token(),$value)) {http_response_code(403);exit('Invalid form token. Reload the page.');}
}
function flash(string $message,string $kind='success'): void { $_SESSION['flash']=[$message,$kind]; }
function field(string $name,int $max,bool $required=false): string {
    $v=$_POST[$name] ?? '';
    if (!is_string($v)) throw new InvalidArgumentException('Invalid '.$name);
    $v=trim($v);
    if (($required && $v==='') || mb_strlen($v)>$max) throw new InvalidArgumentException('Check '.$name.' (maximum '.$max.' characters).');
    return $v;
}
function positive_id(mixed $value): ?int {
    if ($value===null || $value==='') return null;
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) throw new InvalidArgumentException('Invalid record ID.');
    return $id;
}
