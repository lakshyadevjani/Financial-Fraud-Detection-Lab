<?php
declare(strict_types=1);
require __DIR__.'/../fraud.php';
$key=getenv('FRAUD_SESSION_KEY');
if (!is_string($key) || strlen($key)<32) {http_response_code(503);exit('Unavailable');}
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
try {
    $rows=fraud_analyze(fraud_json('demo'),fraud_model());
    if (count($rows)!==26) throw new RuntimeException('Fixture mismatch.');
    echo 'ok';
} catch(Throwable $e) {http_response_code(503);echo 'Unavailable';}
