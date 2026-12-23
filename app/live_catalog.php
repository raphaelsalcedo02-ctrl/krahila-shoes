<?php
function liveCatalogRows(array $rows,array $library,string $storage):array
{
    $items=[];
    foreach ($rows as $row) {
        $category=$row['categories']['name']??'';
        if (!$category) continue;
        $original=$library[$row['sku']]??[];
        $images=$sizes=$variants=[];
        foreach ($row['product_variants'] as $v) {
            $color=$v['color'];
            $photo=$v['photo_key']??'';
            $url=preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$photo)
                ?$storage.$photo:($original['color_images'][$color]??null);
            if (!$url) continue;
            $images[$color]=$url;
            $sizes[$color][]=(string)$v['size'];
            $variants[]=['id'=>$v['id'],'color'=>$color,'size'=>(string)$v['size']];
        }
        if (!$variants) continue;
        $items[]=[
            'id'=>$original['id']??'style-'.$row['id'],'sku'=>$row['sku'],'name'=>$row['name'],
            'brand'=>$row['brand']??'','price'=>(float)$row['price'],'description'=>$row['description']?:($original['description']??''),
            'category_name'=>$category,'category_id'=>strtolower(str_replace(' ','-',$category)),
            'color_images'=>$images,'image'=>reset($images),'image_alt'=>$row['name'].' product',
            'generated_preview'=>$original['generated_preview']??false,'sizes_by_color'=>$sizes,
            'sizes'=>array_values(array_unique(array_column($variants,'size'))),'colors'=>array_keys($images),'variants'=>$variants
        ];
    }
    return $items;
}

function loadLiveCatalog(array $library):array
{
    require_once __DIR__.'/supabase_client.php';
    $config=require __DIR__.'/../config/database.php';
    $prefix=rtrim($config['url'],'/').'/storage/v1/object/public/catalog-photos/';
    $out=[];
    for ($offset=0;;$offset+=count($rows)) {
        $result=supabaseRequest('GET','products?select=id,sku,name,brand,price,description,categories(name),product_variants(id,size,color,photo_key)&is_active=eq.true&order=id.asc&product_variants.order=id.asc&limit=250&offset='.$offset,null,null,10,true);
        $rows=$result['data'];
        if (!in_array($result['status'],[200,206],true)||!is_array($rows)||!isset($result['count'])) throw new RuntimeException();
        array_push($out,...liveCatalogRows($rows,$library,$prefix));
        if ($offset+count($rows)>=$result['count']) return $out;
        if (!$rows) throw new RuntimeException();
    }
}
