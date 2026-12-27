<?php
require_once __DIR__.'/bootstrap.php';
require_operator();
require_post_csrf();
$input=valid_transfer($_POST);
$nonce=$_POST['transfer_nonce'] ?? null;
if (!$input || !csrf_matches($_SESSION['transfer_nonce'] ?? null,$nonce)) {
    flash('Invalid or already submitted transfer.');header('Location: Transfer.php',true,303);exit;
}
unset($_SESSION['transfer_nonce']);
[$payer,$payee,$amount]=$input;
$conn=database();
try {
    $conn->begin_transaction();
    // Lock both rows in deterministic order; all balance updates and history are atomic.
    $low=min($payer,$payee); $high=max($payer,$payee);
    $stmt=$conn->prepare('SELECT accID,name FROM accountdetails WHERE accID IN (?,?) ORDER BY accID FOR UPDATE');
    $stmt->bind_param('ii',$low,$high); $stmt->execute();
    $result=$stmt->get_result(); $accounts=[];
    while ($row=$result->fetch_assoc()) $accounts[(int)$row['accID']]=$row['name'];
    if (!isset($accounts[$payer],$accounts[$payee])) throw new DomainException('Both accounts must exist.');
    $debit=$conn->prepare('UPDATE accountdetails SET balance=balance-? WHERE accID=? AND balance>=?');
    $debit->bind_param('iii',$amount,$payer,$amount);$debit->execute();
    if ($debit->affected_rows!==1) throw new DomainException('Insufficient balance.');
    $credit=$conn->prepare('UPDATE accountdetails SET balance=balance+? WHERE accID=?');
    $credit->bind_param('ii',$amount,$payee);$credit->execute();
    if ($credit->affected_rows!==1) throw new RuntimeException('Credit failed.');
    $stmt=$conn->prepare('INSERT INTO history (payer,payerAcc,payee,payeeAcc,amount,time,request_id) VALUES (?,?,?,?,?,UTC_TIMESTAMP(),?)');
    $payerName=$accounts[$payer];$payeeName=$accounts[$payee];
    $stmt->bind_param('sisiis',$payerName,$payer,$payeeName,$payee,$amount,$nonce);
    $stmt->execute();
    $conn->commit();
    flash('Demo transfer completed.');
    header('Location: RecordsPage.php',true,303); exit;
} catch (DomainException $e) {
    $conn->rollback();flash($e->getMessage());
} catch (Throwable $e) {
    $conn->rollback();error_log('Demo transfer rolled back.');flash('Transfer failed; no partial transfer was recorded.');
}
header('Location: Transfer.php',true,303);exit;
