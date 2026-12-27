<?php
declare(strict_types=1);
require_once __DIR__.'/security.php';
require_once __DIR__.'/hosted_state.php';
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'none'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
set_exception_handler(function(Throwable $e):void {error_log('Hosted fraud request failed.');http_response_code(500);echo 'Request failed.';});
$hostedKey=getenv('FRAUD_SESSION_KEY');
if (!is_string($hostedKey) || strlen($hostedKey)<32) {http_response_code(503);exit('Hosted configuration required.');}
$hostedSecure=getenv('APP_HTTPS')!=='0';
$hostedCookie=$hostedSecure?'__Host-fraudlab':'fraudlab';
if (strlen($_SERVER['QUERY_STRING']??'')>1024 || (int)($_SERVER['CONTENT_LENGTH']??0)>4096) {http_response_code(413);exit('Input too large.');}
$hostedState=hosted_decode($_COOKIE[$hostedCookie]??null,$hostedKey,time());
function hosted_save(array $state): void {
    global $hostedKey,$hostedSecure,$hostedCookie;
    $value=hosted_sign($state,$hostedKey);
    if (strlen($value)>3500) throw new RuntimeException('Workspace limit reached.');
    setcookie($hostedCookie,$value,['expires'=>$state['iat']+HOSTED_TTL,'path'=>'/','secure'=>$hostedSecure,'httponly'=>true,'samesite'=>'Strict']);
}
if ($hostedState===null) { $hostedState=hosted_new_state(time());hosted_save($hostedState); }
function csrf_token(): string {global $hostedState;return $hostedState['csrf'];}
function csrf_field(): void {echo '<input type="hidden" name="csrf" value="'.html(csrf_token()).'">';}
function require_post_csrf(): void {
    if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit('POST required.');}
    if (!csrf_matches(csrf_token(),$_POST['csrf']??null)) {http_response_code(403);exit('Request verification failed.');}
}
function show_flash(): void {} // Hosted PRG updates are confirmed by the queue and the review status.
