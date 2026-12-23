<?php
if (PHP_SAPI!=='cli') exit;
putenv('KRAHILA_DEMO=1');
require __DIR__.'/../app/presentation.php';
function ensureDemo($ok){if (!$ok) throw new RuntimeException('Simulation assertion failed');}
function deniedDemo($callback){try{$callback();}catch(DomainException $e){return;}throw new RuntimeException('Expected rejection');}
$db=new PDO('sqlite::memory:');
prepareSchoolDb($db);prepareSchoolDb($db);
ensureDemo($db->query('SELECT count(*) FROM stock')->fetchColumn()===200);
$line=['product'=>['sku'=>'KRA-DEMO-001'],'color'=>'Ivory','size'=>'38','quantity'=>3];
$quote=schoolQuote($db,[$line],'standard','province');
ensureDemo($quote['total']===569700-28485+11000);
$start=$db->query('SELECT qty FROM stock WHERE id=5001')->fetchColumn();
$key=bin2hex(random_bytes(16));
$buy=fn()=>schoolOrder($db,'a',$key,[$line],'standard','province','province');
$id=$buy();
ensureDemo($buy()===$id && $db->query('SELECT count(*) FROM payments')->fetchColumn()===1);
deniedDemo(fn()=>schoolTransition($db,$id,'Cancelled','b'));
schoolTransition($db,$id,'Cancelled','a');
deniedDemo(fn()=>schoolTransition($db,$id,'Cancelled','a'));
ensureDemo($db->query('SELECT qty FROM stock WHERE id=5001')->fetchColumn()===$start);
schoolAdjust($db,5001,4,'Receive','COUNT-1','staff');
deniedDemo(fn()=>schoolAdjust($db,5001,4,'Receive','COUNT-1','staff'));
deniedDemo(fn()=>schoolAdjust($db,5001,-999,'Adjust','COUNT-2','staff'));
$pos=schoolOrder($db,'staff',bin2hex(random_bytes(16)),[$line],'pos','counter','counter');
schoolTransition($db,$pos,'Returned','staff',true);
deniedDemo(fn()=>schoolTransition($db,$pos,'Returned','staff',true));
$line['quantity']=99;
deniedDemo(fn()=>schoolOrder($db,'a',bin2hex(random_bytes(16)),[$line],'standard','province','province'));
ensureDemo(!$db->query('SELECT s.id FROM stock s LEFT JOIN movements m ON m.variant=s.id GROUP BY s.id HAVING s.qty<>coalesce(sum(m.delta),0)')->fetchColumn());
echo "Inventory, totals, idempotency, ownership, cancellation, returns and ledger checks passed.\n";
