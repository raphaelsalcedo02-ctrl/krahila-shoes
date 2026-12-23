<?php
require_once __DIR__.'/../../app/authorization.php';
$modules=['expenses'=>'Expenses','profit'=>'Profit and Loss','notifications'=>'Notifications','audit'=>'Audit Logs'];
$page=(string)($_GET['page']??'expenses');
if (!isset($modules[$page])) {http_response_code(404);exit;}
requireManagementAccess($page==='audit'?['admin']:['admin','manager']);
require_once __DIR__.'/../../app/management_layout.php';
require_once __DIR__.'/../../app/finance.php';
require_once __DIR__.'/../../app/presentation.php';
$token=getCurrentUser()['access_token']??'';
if (!$token) {http_response_code(403);exit;}
$base='office.php?page='.$page;
$fields=['category'=>'Category','description'=>'Description','amount'=>'Amount (PHP)','expense_date'=>'Expense date','payment_method'=>'Payment method','reference'=>'Receipt / unique reference'];
function officeDate(string $value):bool {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) && checkdate((int)substr($value,5,2),(int)substr($value,8),(int)substr($value,0,4));
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (presentationEnabled() || !is_string($_POST['csrf_token']??null) || !verifyCsrfToken($_POST['csrf_token'])) {
        http_response_code(403);exit('Access denied.');
    }
    $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);
    $action=$_POST['action']??'';
    if ($id===false || $id<0) {http_response_code(400);exit;}
    if ($page==='notifications' && $id && $action==='read') {
        $path='notifications'; $data=['is_read'=>true];
    } elseif ($page==='expenses' && $id && in_array($action,['archive','restore'],true)) {
        $path='expenses'; $data=['archived'=>$action==='archive'];
    } elseif ($page==='expenses' && $action==='save') {
        $path='expenses'; $data=[];
        foreach ($fields as $key=>$label) {
            $value=$_POST[$key]??'';
            if (!is_string($value) || trim($value)==='' || strlen($value)>1000) {http_response_code(400);exit('Invalid field.');}
            $data[$key]=trim($value);
        }
        if (!officeDate($data['expense_date']) || !preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$data['amount']) || salesCents($data['amount'])<1) {
            http_response_code(400);exit('Invalid amount or date.');
        }
        $data['inventory_purchase']=isset($_POST['inventory_purchase']);
    } else {http_response_code(400);exit;}
    try {
        $r=supabaseRequest($id?'PATCH':'POST',$path.($id?'?id=eq.'.$id:''),$data,$token);
        if (!in_array($r['status'],[200,201],true)||empty($r['data'][0]['id'])) throw new RuntimeException();
    } catch (RuntimeException $e) {http_response_code(409);exit('Save not confirmed. Check the reference and refresh before retrying.');}
    header('Location: '.$base,true,303);exit;
}
$period=is_string($_GET['period']??null)?$_GET['period']:'';
if (!preg_match('/^20\d{2}(-(0[1-9]|1[012]))?$/D',$period)) $period='';
$q=is_string($_GET['q']??null)?trim($_GET['q']):'';
$csrf=escapeOutput(generateCsrfToken());
$edit=[]; $rows=[]; $unread=0;
try {
    if ($page==='profit') $values=liveStatement($token,$period);
    else {
        $query=['expenses'=>'expenses?select=*','notifications'=>'notifications?select=id,title,message,is_read,action_url,created_at','audit'=>'activity_logs?select=id,user_id,entity_type,entity_id,action,description,created_at'][$page];
        foreach (reportRows($query,$token) as $row) {
            if ($page==='notifications' && !$row['is_read']) $unread++;
            if ($page==='expenses' && (string)$row['id']===($_GET['edit']??'')) $edit=$row;
            $date=$row['expense_date']??(new DateTimeImmutable($row['created_at']))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d H:i');
            if (!str_starts_with($date,$period) || ($q!=='' && stripos(implode(' ',array_values($row)),$q)===false)) continue;
            unset($row['created_at']);$row['date_local']=$date;
            $rows[]=$row;
        }
        $rows=array_reverse($rows);
    }
} catch (Throwable $e) {http_response_code(503);exit('Records unavailable.');}
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$page.'.csv"');
    $stream=fopen('php://output','w');
    $export=$page==='profit'?[$values]:$rows;
    if ($export) fputcsv($stream,array_keys($export[0]),escape:'');
    foreach ($export as $line) {
        foreach ($line as $key=>$value) {
            if ($page==='profit' && $value!==null && !in_array($key,['Completed orders','Pending payments'],true)) $value=number_format($value/100,2,'.','');
            if (is_bool($value)) $value=$value?'Yes':'No';
            $line[$key]=is_string($value)&&preg_match('/^\s*[=+@-]/',$value)?"'".$value:$value;
        }
        fputcsv($stream,$line,escape:'');
    }
    exit;
}
renderManagementHeader($modules[$page],$page);
?>
<section class="dashboard-panel">
<h2><?= $modules[$page] ?> <?= $page==='notifications'?' · '.$unread.' unread':'' ?></h2>
<form class="management-filter-form" method="get">
<input type="hidden" name="page" value="<?= $page ?>">
<label>Year or month <input name="period" placeholder="2026 or 2026-03" value="<?= $period ?>" pattern="20[0-9]{2}(-[0-9]{2})?"></label>
<?php if ($page!=='profit'): ?><label>Search <input name="q" value="<?= escapeOutput($q) ?>"></label><?php endif ?>
<button>Filter</button><button name="csv" value="1">Export CSV</button>
</form>
<?php if ($page==='profit'): ?>
<p>Actual completed sales in PHP by sale date, Asia/Manila. Inventory purchases are excluded from operating expenses. Partial collections and missing costs prevent profit estimates.</p>
<?php statementCards($values); if ($values['Net profit']!==null && $values['Verified net sales']>0): ?>
<p>Net margin <?= number_format(100*$values['Net profit']/$values['Verified net sales'],2) ?>%</p>
<?php endif; elseif ($page==='expenses'): ?>
<details <?= $edit?'open':'' ?>><summary><?= $edit?'Edit expense':'+ Add expense' ?></summary>
<form method="post" class="management-filter-form">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)($edit['id']??0) ?>">
<?php foreach ($fields as $key=>$label): ?>
<label><?= $label ?><input required name="<?= $key ?>" type="<?= $key==='expense_date'?'date':'text' ?>" value="<?= escapeOutput((string)($edit[$key]??'')) ?>"></label>
<?php endforeach ?>
<label><input type="checkbox" name="inventory_purchase" <?= !empty($edit['inventory_purchase'])?'checked':'' ?>>Inventory purchase (exclude from operating costs)</label>
<button name="action" value="save">Save</button></form></details>
<?php endif ?>
</section>
<?php if (!$rows && $page!=='profit'): ?><p>No matching records.</p><?php endif ?>
<?php foreach ($rows as $row): $id=(int)$row['id']; ?>
<article class="dashboard-panel" style="overflow-wrap:anywhere">
<h3>#<?= $id ?> · <?= escapeOutput($row['title']??$row['category']??$row['entity_type']) ?> · <?= escapeOutput($row['date_local']) ?></h3>
<?php foreach ($row as $key=>$value):
if (in_array($key,['id','date_local','action_url','title','category'],true)) continue; ?>
<div><strong><?= escapeOutput(ucfirst(str_replace('_',' ',$key))) ?></strong> <?= escapeOutput(is_bool($value)?($value?'Yes':'No'):($key==='amount'?'₱'.number_format($value,2):(string)$value)) ?></div>
<?php endforeach ?>
<?php if ($page==='expenses'): ?><a href="<?= $base ?>&amp;edit=<?= $id ?>">Edit</a><?php endif ?>
<?php if ($page==='notifications' && preg_match('~^(orders|operations)\.php[?#a-z0-9=_-]*$~D',$row['action_url']??'')): ?><a href="<?= escapeOutput($row['action_url']) ?>">Open module</a><?php endif ?>
<?php if ($page==='expenses'||($page==='notifications'&&!$row['is_read'])): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= $id ?>">
<button name="action" value="<?= $page==='notifications'?'read':($row['archived']?'restore':'archive') ?>"><?= $page==='notifications'?'Mark as read':($row['archived']?'Restore':'Archive') ?></button></form>
<?php endif ?></article>
<?php endforeach; renderManagementFooter(); ?>
