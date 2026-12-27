<?php
declare(strict_types=1);
require __DIR__.'/fraud.php';
require __DIR__.'/hosted_state.php';
function hosted_check(bool $condition,string $description):void {if(!$condition)throw new RuntimeException($description);}
foreach(HOSTED_EXERCISES as $exercise) hosted_check(isset($exercise['label']) && is_string($exercise['label']) && $exercise['label']!=='','Visible exercise label');
$key=str_repeat('k',48);$now=1769000000;$s=hosted_new_state($now);
hosted_check(hosted_decode(hosted_sign($s,$key),$key,$now)===$s,'Cookie round trip');
hosted_check(hosted_decode(hosted_sign($s,$key),str_repeat('x',48),$now)===null,'Wrong signing key');
hosted_check(hosted_decode(hosted_sign($s,$key).'x',$key,$now)===null,'Tampered signature');
hosted_check(hosted_decode(hosted_sign($s,$key),$key,$now+HOSTED_TTL)===null,'Expiry');
hosted_check(hosted_decode(hosted_sign($s,$key),$key,$now-1)===null,'Future timestamp');
$baseline=fraud_analyze(hosted_rows($s),fraud_model());
$s=hosted_append($s,'routine');$s=hosted_append($s,'unusual');
$extended=fraud_analyze(hosted_rows($s),fraud_model());
hosted_check(count($extended)===28 && array_slice($extended,0,26)===$baseline,'No prior score changes');
hosted_check($extended[26]['label']===0 && $extended[27]['label']===1,'Fixed scenario labels');
hosted_check($extended[27]['score']>$extended[26]['score'] && $extended[27]['flagged'],'Unusual scenario scored server-side');
$s=hosted_review($s,28,'Investigating',HOSTED_NOTES[1]);
hosted_check(hosted_reviews($s)[28]===['status'=>'Investigating','note'=>HOSTED_NOTES[1]],'Review round trip');
try {hosted_review($s,28,'Resolved','arbitrary user text');throw new RuntimeException('Accepted arbitrary note');}catch(InvalidArgumentException $e){}
try {hosted_review($s,29,'Open','');throw new RuntimeException('Accepted nonexistent row');}catch(InvalidArgumentException $e){}
try {hosted_append($s,['routine']);throw new RuntimeException('Accepted malformed exercise');}catch(InvalidArgumentException $e){}
for($i=count($s['events']);$i<HOSTED_EVENT_LIMIT;$i++) $s=hosted_append($s,'large-legitimate');
try {hosted_append($s,'routine');throw new RuntimeException('Accepted excess exercise');}catch(OverflowException $e){}
for($id=1;$id<=56;$id++) $s=hosted_review($s,$id,'Resolved',HOSTED_NOTES[4]);
$cookie=hosted_sign($s,$key);
hosted_check(strlen($cookie)<3500 && hosted_decode($cookie,$key,$now)===$s,'Maximum workspace cookie bounded');
echo "Hosted state tests passed: tampering, expiry, score parity, review and exercise limits.\n";
