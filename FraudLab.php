<?php
declare(strict_types=1);
$hosted=defined('FRAUD_HOSTED') && FRAUD_HOSTED===true;
require_once __DIR__.'/fraud.php';
if ($hosted) require_once __DIR__.'/hosted_bootstrap.php';
else {require_once __DIR__.'/bootstrap.php';require_operator();}
$model=fraud_model();
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','POST'],true)) {http_response_code(405);exit('Method not allowed.');}
if ($method==='POST') require_post_csrf();
$input=$method==='POST' ? $_POST : $_GET;
$mode=$input['mode'] ?? 'demo';
if (!in_array($mode,$hosted?['demo']:['demo','ledger'],true)) { http_response_code(400);exit('Invalid review mode.'); }
$filter=$input['filter'] ?? 'flagged';
if (!in_array($filter,['flagged','all','open','investigating','resolved'],true)) { http_response_code(400);exit('Invalid filter.'); }
$page=positive_int($input['page'] ?? '1',100) ?? 1;
if ($hosted && $method==='POST') {
    $action=$_POST['action']??'review';
    if ($action==='reset') {
        hosted_save(hosted_new_state(time()));
        header('Location: /',true,303);exit;
    }
    if ($action==='exercise') {
        try {$hostedState=hosted_append($hostedState,$_POST['exercise']??null);}
        catch(InvalidArgumentException $e){http_response_code(400);exit('Unknown fictional exercise.');}
        catch(OverflowException $e){http_response_code(409);exit('Exercise limit reached. Reset workspace.');}
        hosted_save($hostedState);
        $id=26+count($hostedState['events']);
        // Exit on the new record's page in ranked All transactions, so the submitted evidence is visible.
        $newRows=fraud_analyze(hosted_rows($hostedState),$model);
        usort($newRows,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($b['id']<=>$a['id']));
        $rank=array_search($id,array_column($newRows,'id'),true);
        header('Location: /?mode=demo&filter=all&page='.(intdiv($rank,20)+1).'&id='.$id,true,303);exit;
    }
    if ($action!=='review') {http_response_code(400);exit('Invalid action.');}
}
if ($mode==='demo') {
    $rows=$hosted?hosted_rows($hostedState):fraud_json('demo');
} else {
    // Read-only projection; never load names, emails, passwords, or balances.
    $db=database();
    $result=$db->query('SELECT sno,payerAcc,payeeAcc,amount,time FROM history ORDER BY time DESC,sno DESC LIMIT 2000');
    $rows=$result->fetch_all(MYSQLI_ASSOC);
    $db->close();
}
$scored=fraud_analyze($rows,$model);
$byId=[]; foreach ($scored as $r) $byId[$r['id']]=$r;
$reviews=$hosted?hosted_reviews($hostedState):($_SESSION['fraud_reviews'][$mode] ?? []);
function review_status(array $reviews,int $id): string { return $reviews[$id]['status'] ?? 'Open'; }
function lab_url(string $mode,string $filter,int $page,?int $selected=null): string {
    $args=['mode'=>$mode,'filter'=>$filter,'page'=>$page];
    if ($selected!==null) $args['id']=$selected;
    return (defined('FRAUD_HOSTED') && FRAUD_HOSTED===true?'/':'FraudLab.php').'?'.http_build_query($args);
}
if ($method==='POST') {
    $id=positive_int($_POST['id'] ?? null);
    $status=$_POST['status'] ?? null;
    $note=$_POST['note'] ?? '';
    if ($id===null || !isset($byId[$id]) || !in_array($status,['Open','Investigating','Resolved'],true) ||
        !is_string($note) || strlen($note)>500) { http_response_code(400);exit('Invalid review.'); }
    if (count($reviews)>=200 && !isset($reviews[$id])) { http_response_code(409);exit('Session review limit reached.'); }
    if ($hosted) {
        try {$hostedState=hosted_review($hostedState,$id,$status,$note);}
        catch(InvalidArgumentException $e){http_response_code(400);exit('Invalid hosted review.');}
        hosted_save($hostedState);
    } else {
        $reviews[$id]=['status'=>$status,'note'=>trim($note)];
        $_SESSION['fraud_reviews'][$mode]=$reviews;
        flash('Review saved for this session. Ledger unchanged.');
    }
    header('Location: '.lab_url($mode,$filter,$page,$id),true,303);exit;
}
usort($scored,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($b['id']<=>$a['id']));
$flagged=count(array_filter($scored,static fn($r)=>$r['flagged']));
$investigating=count(array_filter($scored,static fn($r)=>review_status($reviews,$r['id'])==='Investigating'));
$resolved=count(array_filter($scored,static fn($r)=>review_status($reviews,$r['id'])==='Resolved'));
$visible=array_values(array_filter($scored,static function($r) use ($filter,$reviews) {
    if ($filter==='all') return true;
    if ($filter==='flagged') return $r['flagged'];
    return strtolower(review_status($reviews,$r['id']))===$filter;
}));
$pageSize=20;$pages=max(1,(int)ceil(count($visible)/$pageSize));$page=min($page,$pages);
$items=array_slice($visible,($page-1)*$pageSize,$pageSize);
$selected=positive_int($_GET['id'] ?? null);
if (!in_array($selected,array_column($items,'id'),true)) $selected=$items[0]['id'] ?? null;
$detail=$selected!==null ? $byId[$selected] : null;
$evaluation=fraud_json('evaluation');$holdout=$evaluation['holdout'];
function percent(float $value): string {return number_format($value*100,1).'%';}
function score_text(float $value): string {return number_format($value,4);}
function amount_text(float $value): string {return '₹'.number_format($value,2);}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fraud Review | Capstone Bank Lab</title><link rel="stylesheet" href="fraud.css"></head>
<body>
<header class="topbar"><a class="brand" href="index.php"><span class="mark">CB</span><span>Capstone Bank <small><?=$hosted?'Hosted fraud review lab':'Educational ledger'?></small></span></a><?php if ($hosted): ?><form method="post" action="/"><?php csrf_field(); ?><input type="hidden" name="action" value="reset"><button class="quiet" type="submit">Reset workspace</button></form><?php else: ?><nav aria-label="Bank navigation"><a href="ViewCustomers.php">Customers</a><a href="Transfer.php">Transfer</a><a href="RecordsPage.php">History</a><a href="FraudLab.php" aria-current="page">Fraud review</a></nav><form method="post" action="logout.php"><?php csrf_field(); ?><button class="quiet" type="submit">Sign out</button></form><?php endif; ?></header>
<main>
<section class="intro"><div><h1>Transaction review</h1><p>Prioritize unusual activity for investigation. No automated blocking or financial decisions.</p></div><?php if (!$hosted): ?><div class="switch" aria-label="Data source"><a class="<?= $mode==='demo'?'active':'' ?>" href="<?=html(lab_url('demo','flagged',1))?>">Synthetic lab</a><a class="<?= $mode==='ledger'?'active':'' ?>" href="<?=html(lab_url('ledger','flagged',1))?>">Local ledger</a></div><?php endif; ?></section>
<div class="notice"><?= $hosted?'Fictional transactions only. Server-side PHP scoring; no bank accounts, real transfers or database access. Your signed guest workspace expires after one hour.':($mode==='demo'?'Fictional transactions and known scenario labels. No database access needed.':'Read-only review of the most recent 2,000 local ledger rows. Earlier history may be incomplete. Use fictional accounts only.') ?> Scores come from a synthetic-data experiment, not calibrated real-world fraud probabilities.</div>
<?php show_flash(); ?>
<?php if ($hosted): ?>
<section class="panel exercise" aria-label="Fictional transfer exercise">
<div><h2>Submit a fictional transfer</h2><p>Append a preset transaction to the timeline and score it with the existing fraud model. <?=count($hostedState['events'])?> / <?=HOSTED_EVENT_LIMIT?> exercises used.</p></div>
<form method="post" action="/"><?php csrf_field(); ?><input type="hidden" name="action" value="exercise">
<label for="exercise">Transfer scenario</label><select id="exercise" name="exercise"><?php foreach(HOSTED_EXERCISES as $key=>$e): ?><option value="<?=html($key)?>"><?=html($e['label'])?> · <?=html(amount_text($e['amount']))?></option><?php endforeach; ?></select>
<button type="submit" <?=count($hostedState['events'])>=HOSTED_EVENT_LIMIT?'disabled':''?>>Submit fictional transfer</button></form>
</section>
<?php endif; ?>
<section class="stats" aria-label="Review summary">
<div><span>Transactions in scope</span><strong><?=count($scored)?></strong></div>
<div><span>Review candidates</span><strong class="amber"><?=$flagged?></strong></div>
<div><span>Investigating</span><strong><?=$investigating?></strong></div>
<div><span>Resolved this session</span><strong><?=$resolved?></strong></div>
</section>
<div class="layout">
<section class="panel"><div class="section-head"><div><h2>Review queue</h2><p>Sorted by model score</p></div><form method="get" class="filter"><input type="hidden" name="mode" value="<?=html($mode)?>"><label for="filter">Filter</label><select id="filter" name="filter"><?php foreach (['flagged'=>'Candidates','all'=>'All transactions','open'=>'Open','investigating'=>'Investigating','resolved'=>'Resolved'] as $key=>$name): ?><option value="<?=html($key)?>" <?=$filter===$key?'selected':''?>><?=html($name)?></option><?php endforeach;?></select><button class="quiet" type="submit">Apply</button></form></div>
<div class="table-wrap"><table><thead><tr><th>Transaction</th><th>Amount</th><th>Score</th><th>Status</th></tr></thead><tbody><?php foreach($items as $r): ?><tr class="<?=$selected===$r['id']?'chosen':''?>"><td><a href="<?=html(lab_url($mode,$filter,$page,$r['id']))?>">TX-<?=html($r['id'])?></a><small><?=html($r['payer'])?> → <?=html($r['payee'])?></small></td><td><?=html(amount_text($r['amount']))?></td><td><span class="<?=$r['flagged']?'risk':'neutral'?>"><?=html(score_text($r['score']))?></span></td><td><?=html(review_status($reviews,$r['id']))?></td></tr><?php endforeach; if (!$items): ?><tr><td colspan="4">No matching transactions.</td></tr><?php endif;?></tbody></table></div>
<div class="pages"><span><?=count($visible)?> matching · page <?=$page?> of <?=$pages?></span><div><?php if ($page>1): ?><a href="<?=html(lab_url($mode,$filter,$page-1))?>">Previous</a><?php endif; ?> <?php if ($page<$pages): ?><a href="<?=html(lab_url($mode,$filter,$page+1))?>">Next</a><?php endif;?></div></div></section>
<section class="panel evidence"><h2>Evidence &amp; analyst triage</h2><?php if ($detail): $review=$reviews[$detail['id']]??['status'=>'Open','note'=>'']; ?>
<div class="case-title"><div><h3>TX-<?=html($detail['id'])?></h3><p><?=html($detail['time'])?> UTC</p></div><span class="<?=$detail['flagged']?'risk':'neutral'?>"><?=$detail['flagged']?'Review candidate':'Below review threshold'?></span></div>
<dl class="evidence-list">
<div><dt>Model score / threshold</dt><dd><?=html(score_text($detail['score']))?> / <?=html(score_text($model['threshold']))?></dd></div>
<div><dt>Transfer amount</dt><dd><?=html(amount_text($detail['amount']))?></dd></div>
<div><dt>Prior outgoing transfers in 10 minutes</dt><dd><?=html($detail['recent'])?></dd></div>
<div><dt>Recipient not previously seen in scope</dt><dd><?=$detail['prior_count']===0?'No prior history':($detail['new_recipient']?'Yes':'No')?></dd></div>
<div><dt>Prior outgoing average</dt><dd><?=$detail['prior_mean']===null?'Unavailable':html(amount_text($detail['prior_mean']))?></dd></div>
<div><dt>Prior outgoing transactions in scope</dt><dd><?=html($detail['prior_count'])?></dd></div>
<?php if ($mode==='demo'): ?><div><dt>Fictional scenario label</dt><dd><?=$detail['label']===1?'Simulated fraud':'Simulated legitimate'?></dd></div><?php endif; ?>
</dl>
<p class="recommendation">Check transaction context, customer authorization and alternative explanations. A score is not proof of fraud. No funds are moved by this review.</p>
<form method="post" class="triage"><?php csrf_field(); ?><input type="hidden" name="mode" value="<?=html($mode)?>"><input type="hidden" name="filter" value="<?=html($filter)?>"><input type="hidden" name="page" value="<?=$page?>"><input type="hidden" name="id" value="<?=$detail['id']?>"><label for="status">Review status</label><select id="status" name="status"><?php foreach (['Open','Investigating','Resolved'] as $value): ?><option <?=$review['status']===$value?'selected':''?>><?=html($value)?></option><?php endforeach;?></select><label for="note">Analyst note (session only)</label><?php if ($hosted): ?><select id="note" name="note"><?php foreach(HOSTED_NOTES as $note): ?><option value="<?=html($note)?>" <?=$review['note']===$note?'selected':''?>><?=html($note===''?'Select a fictional note':$note)?></option><?php endforeach;?></select><?php else: ?><textarea id="note" name="note" rows="3" maxlength="500" placeholder="Use fictional observations only."><?=html($review['note'])?></textarea><?php endif; ?><button type="submit">Save review</button></form>
<?php else: ?><p>No transaction selected.</p><?php endif; ?></section>
</div>
<section class="panel benchmark"><div class="section-head"><div><h2>Model evaluation</h2><p>Held-out fictional payer accounts · <?=html(number_format($holdout['transactions']))?> transactions, <?=html($holdout['fraud_cases'])?> labelled fraud</p></div><span class="neutral">Synthetic benchmark only</span></div>
<div class="metric-grid"><div><span>Recall</span><strong><?=html(percent($holdout['recall']))?></strong><small>Labelled fraud caught</small></div><div><span>Precision</span><strong><?=html(percent($holdout['precision']))?></strong><small>Candidates labelled fraud</small></div><div><span>False-positive rate</span><strong><?=html(percent($holdout['false_positive_rate']))?></strong><small>Legitimate transactions flagged</small></div><div><span>Average precision</span><strong><?=html(number_format($holdout['average_precision'],3))?></strong><small>Ranking quality</small></div></div>
<div class="matrix"><div><span>True positives</span><strong><?=$holdout['confusion']['tp']?></strong></div><div><span>False positives</span><strong><?=$holdout['confusion']['fp']?></strong></div><div><span>False negatives</span><strong><?=$holdout['confusion']['fn']?></strong></div><div><span>True negatives</span><strong><?=$holdout['confusion']['tn']?></strong></div></div>
<p class="recommendation">The recall-first threshold was selected on separate validation accounts. False positives are substantial because fraud is rare and the fictional distributions overlap. Do not apply this model to real financial decisions.</p>
</section>
<footer>Academic simulation · Advisory scoring only · <?=$hosted?'Guest reviews expire or reset; they are not durable records.':'Session reviews disappear on sign out.'?></footer>
</main></body></html>
