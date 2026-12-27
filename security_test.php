<?php
require_once __DIR__.'/security.php';
function check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
check(valid_transfer(['payerID'=>'1','payeeID'=>'2','amount'=>'100']) === [1,2,100],'valid transfer');
foreach ([['payerID'=>'1','payeeID'=>'1','amount'=>'10'],['payerID'=>'1','payeeID'=>'2','amount'=>'-1'],['payerID'=>[],'payeeID'=>'2','amount'=>'1'],['payerID'=>'1','payeeID'=>'2','amount'=>'1000000001']] as $input) check(valid_transfer($input)===null,'invalid transfer accepted');
check(!csrf_matches('abc','wrong'),'invalid CSRF accepted');
check(csrf_matches('abc','abc'),'matching CSRF rejected');
check(html('<script>')==='&lt;script&gt;','escaping failed');
check(nonnegative_int('0')===0,'zero balance');
echo "Security helper tests passed.\n";
