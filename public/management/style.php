<?php
require_once __DIR__.'/../../app/authorization.php';
requireManagementAccess(['admin']);
require_once __DIR__.'/../../app/management_layout.php';
require_once __DIR__.'/../../app/management_analytics.php';
require_once __DIR__.'/../../app/presentation.php';
$token=getCurrentUser()['access_token']??'';
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT);
if (!$token||$id===false||$id<0) {http_response_code(400);exit;}
function uploadStyleImage(array $file,string $token):string
{
    if (($file['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size']>2097152) throw new RuntimeException();
    $info=@getimagesize($file['tmp_name']);
    $mime=$info['mime']??'';
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
    if (!$ext || $info[0]*$info[1]>20000000 || (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!==$mime) throw new RuntimeException();
    $key=bin2hex(random_bytes(16)).'.'.$ext;
    $config=require __DIR__.'/../../config/database.php';
    $ch=curl_init(rtrim($config['url'],'/').'/storage/v1/object/catalog-photos/'.$key);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>file_get_contents($file['tmp_name']),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,
        CURLOPT_HTTPHEADER=>['apikey: '.$config['publishable_key'],'Authorization: Bearer '.$token,'Content-Type: '.$mime]]);
    if (curl_exec($ch)===false||!in_array(curl_getinfo($ch,CURLINFO_HTTP_CODE),[200,201],true)) throw new RuntimeException();
    return $key;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (presentationEnabled()||!is_string($_POST['csrf_token']??null)||!verifyCsrfToken($_POST['csrf_token'])) {http_response_code(403);exit;}
    $action=$_POST['action']??'';
    if (!in_array($action,['save','variant','archive','restore','remove_variant','photo','clear'],true)
        || (in_array($action,['archive','remove_variant','clear'],true)&&empty($_POST['confirm']))) {http_response_code(400);exit;}
    $data=[];
    foreach (['sku','name','brand','category','description','price','cost','supplier','stock','reorder','color','size','variant'] as $key) {
        $data[$key]=is_string($_POST[$key]??null)?trim($_POST[$key]):'';
    }
    try {
        if (in_array($action,['variant','photo'],true)) $data['photo']=uploadStyleImage($_FILES['image']??[],$token);
        $r=supabaseRequest('POST','rpc/manage_style',['p_id'=>$id?:null,'p_action'=>$action,'p_data'=>$data],$token);
        if ($r['status']!==200||!is_int($r['data'])) throw new RuntimeException();
        header('Location: style.php?id='.$r['data'],true,303);exit;
    } catch (Throwable $e) {http_response_code(409);exit('Change not confirmed. Check the SKU, image, stock and linked records before retrying.');}
}
try {
    $categories=iterator_to_array(reportRows('categories?select=id,name&is_active=eq.true',$token),false);
    $suppliers=iterator_to_array(reportRows('suppliers?select=id,supplier_name&is_active=eq.true',$token),false);
    $product=[];
    if ($id) {
        $product=iterator_to_array(reportRows('products?select=*,product_costs(unit_cost),product_variants(id,size,color,stock_quantity,reorder_level,photo_key)&id=eq.'.$id,$token),false)[0]??null;
        if (!$product) {http_response_code(404);exit;}
    }
} catch (Throwable $e) {http_response_code(503);exit('Catalog unavailable.');}
renderManagementHeader($id?'Manage product':'Add product','products');
$csrf='<input type="hidden" name="csrf_token" value="'.escapeOutput(generateCsrfToken()).'">';
$image='<label>Color photo · JPG, PNG or WebP up to 2 MB<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>';
?>
<section class="dashboard-panel">
<a href="products.php">Products</a>
<h2><?= escapeOutput($product['name']??'Add product') ?></h2>
<p>New products start inactive. Add sizes and color photos before publishing. Opening quantities create inventory movements.</p>
<form method="post" class="management-filter-form"><?= $csrf ?>
<?php foreach (['sku'=>'SKU','name'=>'Name','brand'=>'Brand','description'=>'Description','price'=>'Selling price (PHP)'] as $key=>$label): ?>
<label><?= $label ?><input name="<?= $key ?>" value="<?= escapeOutput((string)($product[$key]??'')) ?>" <?= $key==='sku'&&$id?'readonly':'' ?> <?= in_array($key,['sku','name','price'])?'required':'' ?>></label>
<?php endforeach ?>
<label>Unit cost (PHP)<input type="number" step=".01" min="0" name="cost" value="<?= escapeOutput((string)($product['product_costs']['unit_cost']??'')) ?>"></label>
<label>Category<select name="category" required>
<?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ($product['category_id']??null)==$c['id']?'selected':'' ?>><?= escapeOutput($c['name']) ?></option><?php endforeach ?>
</select></label>
<label>Link supplier<select name="supplier"><option value="">Keep links</option>
<?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= escapeOutput($s['supplier_name']) ?></option><?php endforeach ?>
</select></label><button name="action" value="save">Save product</button></form>
<?php if ($id): ?>
<form method="post"><?= $csrf ?>
<?php if ($product['is_active']): ?><label><input type="checkbox" name="confirm" required>Remove from storefront and retain history</label><button name="action" value="archive">Archive</button>
<?php else: ?><button name="action" value="restore">Restore / publish</button><?php endif ?></form>
<h3>Variants</h3>
<form class="management-filter-form" method="post" enctype="multipart/form-data"><?= $csrf ?>
<label>Size<input name="size" required></label><label>Color<input name="color" required></label>
<label>Opening units<input type="number" min="0" name="stock" required></label><label>Reorder level<input type="number" min="0" name="reorder" required></label>
<?= $image ?><button name="action" value="variant">Add size and set color photo</button></form>
<?php foreach ($product['product_variants'] as $v): ?>
<h4><?= escapeOutput($v['color'].' / '.$v['size']) ?> · <?= (int)$v['stock_quantity'] ?> units · reorder at <?= (int)$v['reorder_level'] ?></h4>
<form method="post" class="management-filter-form" enctype="multipart/form-data"><?= $csrf ?>
<input type="hidden" name="variant" value="<?= (int)$v['id'] ?>"><input type="hidden" name="color" value="<?= escapeOutput($v['color']) ?>">
<?= $image ?><button name="action" value="photo">Replace color photo</button>
<label><input type="checkbox" name="confirm">Confirm removal</label>
<button name="action" value="clear">Remove uploaded color photo</button>
<?php if (!$v['stock_quantity']): ?><button name="action" value="remove_variant">Remove unused size</button><?php endif ?>
</form>
<?php endforeach;endif ?></section>
<?php renderManagementFooter(); ?>
