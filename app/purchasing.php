<?php
declare(strict_types=1);
require_once __DIR__.'/management_operations.php';
require_once __DIR__.'/management_analytics.php';

function purchaseNumber($raw, int $min=1): int
{
    $n=filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min]]);
    if ($n===false) throw new InvalidArgumentException('Invalid number.');
    return $n;
}

function purchaseReference($raw): string
{
    $ref=is_string($raw)?strtoupper(trim($raw)):'';
    if (!preg_match('/^[A-Z0-9-]{3,32}$/D',$ref)) {
        throw new InvalidArgumentException('Use 3 to 32 letters, numbers or hyphens for the reference.');
    }
    return $ref;
}

function purchaseRpc(string $token,string $function,array $data): int
{
    $result=supabaseRequest('POST','rpc/'.$function,$data,$token,20);
    if ($result['status'] !== 200 || !is_int($result['data']) || $result['data']<1) {
        throw new RuntimeException('Operation was not confirmed.');
    }
    return $result['data'];
}

function supplierAction(array $form,string $token): int
{
    $action=$form['action']??null;
    $id=$action==='create'?null:purchaseNumber($form['supplier_id']??null);
    if ($action==='archive' || $action==='restore') {
        $result=updateManagementSupplier($token,$id,['is_active'=>$action==='restore']);
        if (!$result['ok']) throw new RuntimeException('Status change failed.');
    } elseif ($action==='create'||$action==='update') {
        $check=validateManagementSupplierInput($form);
        if (!$check['ok']) throw new InvalidArgumentException(implode(' ',$check['errors']));
        $details=$check['payload'];
        unset($details['is_active']);
        if ($details['phone']!==null && !preg_match('/^[+0-9][0-9 ().-]{5,29}$/D',$details['phone'])) {
            throw new InvalidArgumentException('Enter a valid phone number.');
        }
        $products=$form['products']??[];
        if (!is_array($products)) throw new InvalidArgumentException('Invalid products.');
        $id=purchaseRpc($token,'save_supplier_catalog',['p_id'=>$id,'p_details'=>$details,
            'p_products'=>array_values(array_map(fn($v)=>purchaseNumber($v),$products))]);
    } elseif ($action==='order') {
        $lines=[];
        if (!is_array($form['qty']??null)||!is_array($form['cost']??null)) {
            throw new InvalidArgumentException('Select a product variant.');
        }
        foreach ($form['qty'] as $variant=>$quantity) {
            if ($quantity==='' || $quantity==='0') continue;
            $cost=$form['cost'][$variant]??'';
            if (!is_string($cost)||!preg_match('/^[0-9]{1,6}(?:[.][0-9]{1,2})?$/D',$cost)) {
                throw new InvalidArgumentException('Enter a valid unit cost for every selected variant.');
            }
            $lines[]=['variant_id'=>purchaseNumber($variant),'qty'=>purchaseNumber($quantity),'cost'=>$cost];
        }
        if (!$lines) throw new InvalidArgumentException('Enter at least one quantity.');
        purchaseRpc($token,'order_supplier_stock',['p_supplier'=>$id,'p_items'=>$lines,
            'p_number'=>purchaseReference($form['reference']??null)]);
    } else throw new InvalidArgumentException('Unknown supplier action.');
    return $id;
}

function receiveSupplierLine(array $form,string $token): void
{
    if (($form['action']??'')!=='receive') throw new InvalidArgumentException('Invalid action.');
    purchaseRpc($token,'receive_supplier_stock',[
        'p_order'=>purchaseNumber($form['order_id']??null),
        'p_item'=>purchaseNumber($form['item_id']??null),
        'p_prior'=>purchaseNumber($form['prior']??null,0),
        'p_units'=>purchaseNumber($form['units']??null),
        'p_reference'=>purchaseReference($form['reference']??null)
    ]);
}

function purchasingRows(string $token,bool $directory): array
{
    $suppliers=$products=[];
    if ($directory) {
        $suppliers=iterator_to_array(reportRows('suppliers?select=id,supplier_name,contact_person,phone,email,address,is_active,supplier_products(product_id)',$token),false);
        $products=iterator_to_array(reportRows('products?select=id,sku,name,product_variants(id,size,color,stock_quantity)&is_active=eq.true',$token),false);
    }
    $orders=iterator_to_array(reportRows('purchase_orders?select=id,supplier_id,order_number,order_date,status,total_amount,notes,'
        .'purchase_order_items(id,variant_id,quantity_ordered,quantity_received,unit_cost,product_variants(size,color,products(name,sku)),'
        .'purchase_receipts(receipt_ref,units,received_at))',$token),false);
    return [array_column($suppliers,null,'id'),array_column($products,null,'id'),array_reverse($orders)];
}
