<?php
declare(strict_types=1);
require_once __DIR__.'/fraud.php';
function check_fraud(bool $condition,string $message): void {if(!$condition) throw new RuntimeException($message);}
$m=fraud_model(); $demo=fraud_json('demo'); $vectors=fraud_json('parity');
$expected=[];foreach($vectors as $v)$expected[$v['id']]=$v;
$scored=fraud_analyze(array_reverse($demo),$m);
check_fraud(count($scored)===26,'Demo count');
foreach($scored as $row) {
    $p=$expected[$row['id']];
    foreach($row['features'] as $i=>$value)check_fraud(abs($value-$p['features'][$i])<1e-10,'Feature parity');
    check_fraud(abs($row['score']-$p['score'])<1e-10,'Score parity');
    check_fraud($row['flagged']===($p['score'] >= $m['threshold']),'Flag parity');
}
check_fraud(count(array_filter($scored,fn($r)=>$r['flagged']))===8,'Expected candidate count');
check_fraud(fraud_analyze([],$m)===[],'Empty ledger');
$sample=[
 ['sno'=>1,'payerAcc'=>1,'payeeAcc'=>2,'amount'=>100,'time'=>'2026-01-01 09:00:00'],
 ['sno'=>2,'payerAcc'=>1,'payeeAcc'=>3,'amount'=>300,'time'=>'2026-01-01 09:00:00'],
 ['sno'=>3,'payerAcc'=>1,'payeeAcc'=>2,'amount'=>200,'time'=>'2026-01-01 09:10:01']
];
$ordered=fraud_analyze(array_reverse($sample),$m);
check_fraud($ordered[0]['prior_count']===0,'No future history');
check_fraud($ordered[1]['recent']===1 && $ordered[1]['new_recipient'],'Ordered simultaneous transactions');
check_fraud($ordered[2]['recent']===0 && !$ordered[2]['new_recipient'],'Window and existing recipient');
check_fraud(fraud_analyze(array_slice($sample,0,2),$m)===array_slice($ordered,0,2),'No future leakage');
try {fraud_analyze([array_merge($sample[0],['amount'=>0])],$m);throw new RuntimeException('Invalid row accepted');}catch(InvalidArgumentException $e){}
echo "Fraud analytics tests passed: 26 Python/PHP parity vectors, feature window, ordering and validation.\n";
