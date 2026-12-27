<?php
declare(strict_types=1);
// Some development servers fall back to index.php for unknown paths. Deny them explicitly.
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if (!in_array($path,['/','/index.php'],true)) {http_response_code(404);exit('Not found.');}
define('FRAUD_HOSTED',true);
require __DIR__.'/../FraudLab.php';
