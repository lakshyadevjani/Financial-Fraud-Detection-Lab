<?php
declare(strict_types=1);
const HOSTED_TTL = 3600;
const HOSTED_EVENT_LIMIT = 30;
const HOSTED_STATUSES = ['Open','Investigating','Resolved'];
const HOSTED_NOTES = ['', 'Verify fictional authorization', 'Check transaction history', 'Review fictional expected activity', 'Exercise investigation completed'];
const HOSTED_EXERCISES = [
    'routine'=>['label'=>'Routine payment to known recipient','payer'=>201,'payee'=>302,'amount'=>1250,'scenario'=>0],
    'unusual'=>['label'=>'Unusual payment to new recipient','payer'=>201,'payee'=>351,'amount'=>9800,'scenario'=>1],
    'large-legitimate'=>['label'=>'Large legitimate payment','payer'=>202,'payee'=>352,'amount'=>7500,'scenario'=>0],
];
// Keep every field bounded. Only fictional exercise codes and preset review choices are stored.
function hosted_new_state(int $now): array {
    return ['v'=>1,'iat'=>$now,'csrf'=>bin2hex(random_bytes(24)),'events'=>[],'reviews'=>[]];
}
function hosted_b64(string $bytes): string {return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');}
function hosted_sign(array $state,string $key): string {
    $payload=hosted_b64(json_encode($state,JSON_THROW_ON_ERROR));
    return $payload.'.'.hash_hmac('sha256',$payload,$key);
}
function hosted_decode($cookie,string $key,int $now): ?array {
    if (!is_string($cookie) || strlen($cookie)>3500 || !preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D',$cookie,$match)) return null;
    if (!hash_equals(hash_hmac('sha256',$match[1],$key),$match[2])) return null;
    $raw=base64_decode(strtr($match[1],'-_','+/'),true);
    if ($raw===false) return null;
    try {$s=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(JsonException $e){return null;}
    if (!is_array($s) || ($s['v']??null)!==1 || !is_int($s['iat']??null) || $s['iat']>$now ||
        $now-$s['iat']>=HOSTED_TTL || !is_string($s['csrf']??null) || !preg_match('/^[a-f0-9]{48}$/D',$s['csrf']) ||
        !is_array($s['events']??null) || !array_is_list($s['events']) || count($s['events'])>HOSTED_EVENT_LIMIT ||
        !is_array($s['reviews']??null) || count($s['reviews'])>26+HOSTED_EVENT_LIMIT) return null;
    foreach($s['events'] as $code) if (!is_string($code) || !isset(HOSTED_EXERCISES[$code])) return null;
    foreach($s['reviews'] as $id=>$r) {
        if (!is_int($id) || $id<1 || $id>26+count($s['events']) || !is_array($r) || !array_is_list($r) || count($r)!==2 ||
            !is_int($r[0]) || !isset(HOSTED_STATUSES[$r[0]]) || !is_int($r[1]) || !isset(HOSTED_NOTES[$r[1]])) return null;
    }
    return $s;
}
function hosted_append(array $s,$code): array {
    if (!is_string($code) || !isset(HOSTED_EXERCISES[$code])) throw new InvalidArgumentException('Unknown fictional exercise.');
    if (count($s['events'])>=HOSTED_EVENT_LIMIT) throw new OverflowException('Exercise limit reached; reset workspace.');
    $s['events'][]=$code;
    return $s;
}
function hosted_rows(array $s): array {
    $rows=fraud_json('demo');
    // Advance the fixture timeline deterministically, keeping all original events and scores intact.
    $latest=max(array_column($rows,'time'));
    $start=new DateTimeImmutable($latest,new DateTimeZone('UTC'));
    foreach($s['events'] as $i=>$code) {
        $e=HOSTED_EXERCISES[$code];
        $rows[]=['sno'=>27+$i,'payerAcc'=>$e['payer'],'payeeAcc'=>$e['payee'],'amount'=>$e['amount'],
            'time'=>$start->modify('+'.($i+1).' minutes')->format('Y-m-d H:i:s'),'label'=>$e['scenario']];
    }
    return $rows;
}
function hosted_reviews(array $s): array {
    $reviews=[];
    foreach($s['reviews'] as $id=>$r) $reviews[$id]=['status'=>HOSTED_STATUSES[$r[0]],'note'=>HOSTED_NOTES[$r[1]]];
    return $reviews;
}
function hosted_review(array $s,int $id,$status,$note): array {
    $si=array_search($status,HOSTED_STATUSES,true);
    $ni=array_search($note,HOSTED_NOTES,true);
    if ($id<1 || $id>26+count($s['events']) || $si===false || $ni===false) throw new InvalidArgumentException('Invalid hosted review.');
    $s['reviews'][$id]=[$si,$ni];
    return $s;
}
