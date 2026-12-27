<?php
declare(strict_types=1);

function html($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function positive_int($value, int $max = 2147483647): ?int {
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', $value)) return null;
    $number = (int)$value;
    return $number <= $max ? $number : null;
}
function nonnegative_int($value, int $max = 1000000000): ?int {
    return $value === '0' ? 0 : positive_int($value,$max);
}
function csrf_matches($expected, $provided): bool {
    return is_string($expected) && $expected !== '' && is_string($provided) && hash_equals($expected,$provided);
}
function valid_transfer(array $input): ?array {
    $payer = positive_int($input['payerID'] ?? null);
    $payee = positive_int($input['payeeID'] ?? null);
    $amount = positive_int($input['amount'] ?? null,1000000000);
    return $payer !== null && $payee !== null && $amount !== null && $payer !== $payee ? [$payer,$payee,$amount] : null;
}
