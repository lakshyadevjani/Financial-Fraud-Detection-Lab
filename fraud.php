<?php
declare(strict_types=1);

// Pure, read-only analytics. No transfer decisions or balance changes.
const FRAUD_FEATURES = ['log_amount','log_recent_outgoing','new_recipient','log_amount_vs_mean','no_history'];
const FRAUD_MAX_ROWS = 2000;

function fraud_json(string $name): array {
    $value = json_decode(file_get_contents(__DIR__ . '/fraud_model/' . $name . '.json'), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new RuntimeException('Invalid fraud artifact.');
    return $value;
}

function fraud_model(): array {
    $m = fraud_json('model');
    if (($m['format_version'] ?? null) !== 1 || ($m['features'] ?? null) !== FRAUD_FEATURES ||
        !isset($m['intercept'],$m['threshold']) || !is_numeric($m['intercept']) || !is_numeric($m['threshold']) ||
        !is_finite((float)$m['intercept']) || !is_finite((float)$m['threshold']) || $m['threshold'] < 0 || $m['threshold'] > 1) {
        throw new RuntimeException('Unexpected model format.');
    }
    foreach (['mean','scale','coefficients'] as $key) {
        if (!isset($m[$key]) || !is_array($m[$key]) || count($m[$key]) !== count(FRAUD_FEATURES)) throw new RuntimeException('Invalid model vector.');
        foreach ($m[$key] as $v) {
            if (!is_numeric($v) || !is_finite((float)$v) || ($key==='scale' && $v<=0)) throw new RuntimeException('Invalid model parameter.');
        }
    }
    return $m;
}

function fraud_score(array $features, array $model): float {
    if (count($features)!==count(FRAUD_FEATURES)) throw new InvalidArgumentException('Unexpected feature vector.');
    $z = (float)$model['intercept'];
    foreach ($features as $i => $value) {
        if (!is_numeric($value) || !is_finite((float)$value)) throw new InvalidArgumentException('Nonfinite feature.');
        $z += $model['coefficients'][$i] * (($value - $model['mean'][$i]) / $model['scale'][$i]);
    }
    // Numerically stable logistic transform.
    if ($z >= 0) return 1.0 / (1.0 + exp(-$z));
    $e=exp($z);
    return $e/(1.0+$e);
}

function fraud_analyze(array $rows, array $model): array {
    if (count($rows)>FRAUD_MAX_ROWS) throw new InvalidArgumentException('History window too large.');
    foreach ($rows as $row) {
        if (!isset($row['sno'],$row['payerAcc'],$row['payeeAcc'],$row['amount'],$row['time']) ||
            !is_numeric($row['amount']) || !is_finite((float)$row['amount']) || (float)$row['amount']<=0 ||
            !is_string($row['time'])) throw new InvalidArgumentException('Invalid transaction.');
    }
    usort($rows, static fn($a,$b) => strcmp($a['time'],$b['time']) ?: ((int)$a['sno'] <=> (int)$b['sno']));
    $state=[];$output=[];
    foreach ($rows as $row) {
        $payer=(int)$row['payerAcc'];$payee=(int)$row['payeeAcc'];$amount=(float)$row['amount'];
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$row['time'],new DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d H:i:s')!==$row['time']) throw new InvalidArgumentException('Invalid UTC time.');
        $timestamp=$dt->getTimestamp();
        if (!isset($state[$payer])) $state[$payer]=['recent'=>[],'seen'=>[],'count'=>0,'total'=>0.0];
        $p=&$state[$payer];
        while ($p['recent'] && $timestamp-$p['recent'][0]>600) array_shift($p['recent']);
        $count=$p['count'];$mean=$count ? $p['total']/$count : null;
        $recent=count($p['recent']);$new=$count>0 && !isset($p['seen'][$payee]);
        $x=[log1p($amount),log1p($recent),$new ? 1.0 : 0.0,
            $count ? log1p($amount)-log1p($mean) : 0.0,$count ? 0.0 : 1.0];
        $score=fraud_score($x,$model);
        $output[]=['id'=>(int)$row['sno'],'payer'=>$payer,'payee'=>$payee,'amount'=>$amount,'time'=>$row['time'],
                   'features'=>$x,'score'=>$score,'flagged'=>$score >= $model['threshold'],
                   'recent'=>$recent,'new_recipient'=>$new,'prior_count'=>$count,'prior_mean'=>$mean,
                   'label'=>isset($row['label']) ? (int)$row['label'] : null];
        $p['recent'][]=$timestamp;$p['seen'][$payee]=true;$p['count']++;$p['total']+=$amount;
        unset($p);
    }
    return $output;
}
