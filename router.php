<?php
// Development router: never serve configuration, SQL, tests, or Git metadata.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/';
if ($path==='/') { require __DIR__.'/index.php'; return true; }
$allowed=['/index.php','/login.php','/logout.php','/register.php','/Transfer.php','/ResultPage.php','/ViewCustomers.php','/RecordsPage.php','/bankImage.jpg','/bitnami.css','/FraudLab.php','/fraud.css'];
if (in_array($path,$allowed,true)) return false;
http_response_code(404);echo 'Not found.';return true;
