<?php
require_once __DIR__.'/bootstrap.php';
require_operator();
require_post_csrf();
$_SESSION=[];
setcookie(session_name(),'', ['expires'=>time()-42000,'path'=>'/','secure'=>getenv('APP_HTTPS')==='1','httponly'=>true,'samesite'=>'Strict']);
session_destroy();
header('Location: login.php',true,303);
exit;
