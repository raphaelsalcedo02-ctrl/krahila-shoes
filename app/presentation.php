<?php
require_once __DIR__.'/demo_catalog.php';

function presentationEnabled(): bool
{
    return getenv('KRAHILA_DEMO') === '1' && getenv('VERCEL') !== '1'
        && (PHP_SAPI === 'cli' || (PHP_SAPI === 'cli-server'
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true)));
}

function schoolDb(): PDO
{
    static $db;
    if (!presentationEnabled()) throw new LogicException('Local demonstration only');
    if ($db) return $db;
    $path = getenv('KRAHILA_DEMO_DIR') ?: __DIR__.'/../var';
    if (!is_dir($path) && !mkdir($path,0700,true) && !is_dir($path)) throw new RuntimeException('Demo folder unavailable');
    $connection = new PDO('sqlite:'.$path.'/presentation.sqlite');
    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    prepareSchoolDb($connection);
    return $db = $connection;
}

function schoolQuery(PDO $db, string $sql, array $params=[]): PDOStatement
{
    $stmt=$db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function schoolWrite(PDO $db, callable $fn): mixed
{
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result=$fn();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function prepareSchoolDb(PDO $db): void
{
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec('PRAGMA busy_timeout=5000');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) return;
    schoolWrite($db,function() use ($db) {
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) return;
        $db->exec("CREATE TABLE stock (
            id INTEGER PRIMARY KEY,sku TEXT, color TEXT, size TEXT, qty INTEGER NOT NULL CHECK(qty BETWEEN 0 AND 100000),
            UNIQUE(sku,color,size));
        CREATE TABLE orders (
            id INTEGER PRIMARY KEY, owner TEXT NOT NULL, request TEXT UNIQUE, channel TEXT,
            address TEXT, method TEXT, subtotal INTEGER, discount INTEGER, shipping INTEGER,
            total INTEGER CHECK(total>=0), status TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE lines (sale INTEGER REFERENCES orders,variant INTEGER REFERENCES stock, units INTEGER CHECK(units>0),
            price INTEGER, PRIMARY KEY(sale,variant));
        CREATE TABLE payments (sale INTEGER PRIMARY KEY REFERENCES orders,amount INTEGER, status TEXT);
        CREATE TABLE movements (id INTEGER PRIMARY KEY, variant INTEGER REFERENCES stock, delta INTEGER CHECK(delta<>0),
            reason TEXT, reference TEXT, actor TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(reference,variant));");
        $file=fopen(__DIR__.'/../database/inventory-review.csv','r');
        fgetcsv($file, escape:'');
        $expected=[];
        foreach (getDemoCatalogProducts() as $p) foreach ($p['variants'] as $v) {
            $expected[implode('|',[$p['sku'],$v['size'],$v['color']])] = true;
        }
        $activeSkus = array_column(getDemoCatalogProducts(), 'sku');
        $expectedCount = count($expected);
        while ($row=fgetcsv($file,escape:'')) {
            [$sku,$id,$size,$color]=$row;
            if (!in_array($sku, $activeSkus, true)) continue;
            $key=implode('|',[$sku,$size,$color]);
            if (!isset($expected[$key])) throw new LogicException('Unmapped variant');
            unset($expected[$key]);
            $qty=$id%13===0 ? 0 : 1+($id*7)%26;
            schoolQuery($db,'INSERT INTO stock VALUES(?,?,?,?,?)',[$id,$sku,$color,$size,$qty]);
            if ($qty) schoolQuery($db,'INSERT INTO movements(variant,delta,reason,reference,actor) VALUES(?,?,?,?,?)',
                [$id,$qty,'Opening count','opening','simulation']);
        }
        fclose($file);
        if ($expected || (int)$db->query('SELECT count(*) FROM stock')->fetchColumn()!==$expectedCount) throw new LogicException('Incomplete variant map');
        $db->exec('PRAGMA user_version=1');
    });
}

function schoolMoney(int $cents): string { return '₱'.number_format($cents/100,2); }

function schoolStock(PDO $db): array
{
    $stock=[];
    $active = array_column(getDemoCatalogProducts(), null, 'sku');
    foreach ($db->query('SELECT * FROM stock ORDER BY id') as $v) {
        if (!isset($active[$v['sku']])) continue;
        $stock[$v['sku']][$v['color']][$v['size']]=$v['qty'];
    }
    return $stock;
}

function schoolMove(PDO $db,int $id,int $delta,string $reason,string $reference,string $actor): void
{
    if (!$delta || !$actor || !$reference) throw new DomainException('Missing movement details.');
    $update=schoolQuery($db,'UPDATE stock SET qty=qty+? WHERE id=? AND qty+? BETWEEN 0 AND 100000',[$delta,$id,$delta]);
    if (!$update->rowCount()) throw new DomainException('Insufficient stock or invalid quantity.');
    schoolQuery($db,'INSERT INTO movements(variant,delta,reason,reference,actor) VALUES(?,?,?,?,?)',
        [$id,$delta,$reason,$reference,$actor]);
}

function schoolAdjust(PDO $db,int $id,int $delta,string $reason,string $ref,string $actor): void
{
    if (!in_array($reason,['Receive','Adjust'],true) || ($reason==='Receive' && $delta<1)
        || abs($delta)>999 || !preg_match('/^[a-z0-9-]{6,80}$/iD',$ref)) throw new DomainException('Invalid movement.');
    schoolWrite($db,function() use($db,$id,$delta,$reason,$ref,$actor){
        $key='stock-'.$ref;
        if (schoolQuery($db,'SELECT 1 FROM movements WHERE reference=?',[$key])->fetchColumn()) throw new DomainException('Reference already recorded.');
        schoolMove($db,$id,$delta,$reason,$key,$actor);
    });
}

function schoolQuote(PDO $db,array $items,string $method,string $zone): array
{
    $config=require __DIR__.'/../config/presentation.php';
    if (!$items || ($method==='pos' ? $zone!=='counter' : !isset($config['methods'][$method],$config['zones'][$zone]))) {
        throw new DomainException('Check the items and delivery selection.');
    }
    $lines=[]; $subtotal=0;
    $products=array_column(getDemoCatalogProducts(),null,'sku');
    foreach ($items as $item) {
        $p=$products[$item['product']['sku'] ?? ''] ?? null;
        $n=$item['quantity'] ?? 0;
        if (!$p || !is_int($n) || $n<1 || $n>99) throw new DomainException('Invalid item or quantity.');
        $v=schoolQuery($db,'SELECT * FROM stock WHERE sku=? AND color=? AND size=?',
            [$p['sku'],$item['color'],$item['size']])->fetch(PDO::FETCH_ASSOC);
        if (!$v || $v['qty']<$n || isset($lines[$v['id']])) throw new DomainException('Check the selected size, color and available stock.');
        $price=(int)round($p['price']*100);
        $lines[$v['id']]=[$n,$price];
        $subtotal+=$n*$price;
    }
    $discount=$subtotal>=$config['discount_threshold'] ? intdiv($subtotal*$config['discount_percent'],100) : 0;
    $shipping=$method==='pos' ? 0 : $config['methods'][$method][1]+$config['zones'][$zone][1];
    $total=$subtotal-$discount+$shipping;
    return compact('lines','subtotal','discount','shipping','total');
}

function schoolOrder(PDO $db,string $owner,string $request,array $items,string $method,string $zone,string $address): int
{
    if (!$owner || !preg_match('/^[a-f0-9]{32}$/D',$request) || !$address) throw new DomainException('Invalid order request.');
    return schoolWrite($db,function() use($db,$owner,$request,$items,$method,$zone,$address){
        $old=schoolQuery($db,'SELECT id FROM orders WHERE request=? AND owner=?',[$request,$owner])->fetchColumn();
        if ($old) return (int)$old;
        $q=schoolQuote($db,$items,$method,$zone);
        $pos=$method==='pos';
        schoolQuery($db,'INSERT INTO orders(owner,request,channel,address,method,subtotal,discount,shipping,total,status)
            VALUES(?,?,?,?,?,?,?,?,?,?)',[$owner,$request,$pos?'POS':'Online',$address,$method,$q['subtotal'],$q['discount'],$q['shipping'],$q['total'],$pos?'Completed':'Confirmed']);
        $id=(int)$db->lastInsertId();
        foreach ($q['lines'] as $variant=>[$n,$price]) {
            schoolQuery($db,'INSERT INTO lines VALUES(?,?,?,?)',[$id,$variant,$n,$price]);
            schoolMove($db,$variant,-$n,'Sale','order-'.$id,$owner);
        }
        schoolQuery($db,'INSERT INTO payments VALUES(?,?,?)',[$id,$q['total'],'Simulated paid']);
        return $id;
    });
}

function schoolTransition(PDO $db,int $id,string $next,string $actor,bool $staff=false): void
{
    schoolWrite($db,function() use($db,$id,$next,$actor,$staff){
        $order=schoolQuery($db,'SELECT * FROM orders WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$order || !$actor || (!$staff && ($order['owner']!==$actor || $next!=='Cancelled'))) {
            throw new DomainException('Order unavailable.');
        }
        $allowed=['Confirmed'=>['Shipped','Cancelled'],'Shipped'=>['Completed'],'Completed'=>['Returned']];
        if (!in_array($next,$allowed[$order['status']] ?? [],true)) throw new DomainException('Order status has changed.');
        if (in_array($next,['Cancelled','Returned'],true)) {
            foreach (schoolQuery($db,'SELECT * FROM lines WHERE sale=?',[$id]) as $line) {
                schoolMove($db,$line['variant'],$line['units'],$next,'restore-'.$id,$actor);
            }
            schoolQuery($db,'UPDATE payments SET status=? WHERE sale=?',['Simulated refund',$id]);
        }
        schoolQuery($db,'UPDATE orders SET status=? WHERE id=?',[$next,$id]);
    });
}
