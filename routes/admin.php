<?php
declare(strict_types=1);

const ADMIN_ORDER_STATUSES=['pending','confirmed','shipping','completed','cancelled'];
const ADMIN_STATUS_LABELS=['pending'=>'Chờ xác nhận','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','completed'=>'Hoàn thành','cancelled'=>'Đã hủy'];

function admin_page_data(PDO $pdo,?array $user,string $title): array
{
    $settings=[]; foreach($pdo->query('SELECT `key`,`value` FROM settings')->fetchAll() as $row)$settings[$row['key']]=$row['value'];
    return ['title'=>$title,'settings'=>$settings,'statusLabels'=>ADMIN_STATUS_LABELS,'user'=>$user,'flash'=>get_flash()];
}

function render_admin(string $view,array $data,int $status=200): void
{
    http_response_code($status); extract($data,EXTR_SKIP); require dirname(__DIR__).'/views/admin/'.$view.'.php';
}

function valid_admin_id(mixed $value): ?int
{
    if (!is_string($value)&&!is_int($value)) return null;
    if (!preg_match('/^[1-9]\d*$/',(string)$value)) return null;
    $id=filter_var($value,FILTER_VALIDATE_INT); return $id===false?null:(int)$id;
}

function admin_product_form_data(PDO $pdo,?array $user,string $title,array $product=[],string $error='',int $status=200): void
{
    $categories=$pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
    $brandNames=['Bộ Quốc Phòng','Sông Hồng','Quang Phúc','Safety','VinaFoam'];
    $insertBrand=$pdo->prepare('INSERT IGNORE INTO brands(name) VALUES(?)');
    foreach($brandNames as $brandName)$insertBrand->execute([$brandName]);
    $brands=$pdo->query('SELECT id,name FROM brands ORDER BY name')->fetchAll(); $images=[];
    if (!empty($product['id'])) { $query=$pdo->prepare('SELECT image FROM product_images WHERE product_id=? ORDER BY id'); $query->execute([$product['id']]); $images=array_column($query->fetchAll(),'image'); }
    render_admin('product-form',admin_page_data($pdo,$user,$title)+['product'=>$product,'error'=>$error,'categories'=>$categories,'brands'=>$brands,'images'=>$images],$status);
}

function product_form_values(?array $existing,array $input): array
{
    $values=$existing?array_merge($existing,$input):$input;
    $values['is_featured']=isset($input['is_featured'])&&$input['is_featured']==='1'?1:0;
    $values['is_active']=isset($input['is_active'])&&$input['is_active']==='1'?1:0;
    return $values;
}

function validate_admin_product(PDO $pdo,array $input): array
{
    $name=trim(is_string($input['name']??null)?$input['name']:''); $sku=strtoupper(trim(is_string($input['sku']??null)?$input['sku']:''));
    $price=filter_var($input['price']??null,FILTER_VALIDATE_INT); $stock=filter_var($input['stock']??null,FILTER_VALIDATE_INT);
    $rawSale=trim(is_string($input['sale_price']??null)?$input['sale_price']:''); $sale=$rawSale===''?null:filter_var($rawSale,FILTER_VALIDATE_INT);
    if(text_length($name)<3||text_length($sku)<2||$price===false||$price<0||$stock===false||$stock<0||($rawSale!==''&&($sale===false||$sale<0||$sale>$price))) return ['error'=>'Vui lòng kiểm tra tên, mã SKU, giá, giá khuyến mãi và tồn kho.'];
    $category=trim(is_string($input['category_id']??null)?$input['category_id']:''); $brand=trim(is_string($input['brand_id']??null)?$input['brand_id']:'');
    $categoryId=$category===''?null:valid_admin_id($category); $brandId=$brand===''?null:valid_admin_id($brand);
    if(($category!==''&&!$categoryId)||($brand!==''&&!$brandId)) return ['error'=>'Danh mục hoặc thương hiệu không hợp lệ.'];
    if($categoryId){$q=$pdo->prepare('SELECT 1 FROM categories WHERE id=?');$q->execute([$categoryId]);if(!$q->fetchColumn())return ['error'=>'Danh mục không tồn tại.'];}
    if($brandId){$q=$pdo->prepare('SELECT 1 FROM brands WHERE id=?');$q->execute([$brandId]);if(!$q->fetchColumn())return ['error'=>'Thương hiệu không tồn tại.'];}
    return ['value'=>['name'=>$name,'sku'=>$sku,'price'=>$price,'sale_price'=>$sale,'stock'=>$stock,'category_id'=>$categoryId,'brand_id'=>$brandId,
        'description'=>trim(is_string($input['description']??null)?$input['description']:''),'specifications'=>trim(is_string($input['specifications']??null)?$input['specifications']:''),'origin'=>trim(is_string($input['origin']??null)?$input['origin']:''),'is_featured'=>isset($input['is_featured'])&&$input['is_featured']==='1'?1:0,'is_active'=>isset($input['is_active'])&&$input['is_active']==='1'?1:0,'image'=>trim(is_string($input['image']??null)?$input['image']:'')]];
}

function product_list_redirect(array $input,string $message,string $type='danger'): void
{
    set_flash($message,$type); $query=[]; $search=shop_text_slice(trim(is_string($input['q']??null)?$input['q']:''),100); if($search!=='')$query['q']=$search;
    $page=valid_admin_id($input['page']??null)??1; $query['page']=$page; redirect_to('/admin/products?'.http_build_query($query));
}

function remove_unused_product_images(array $paths): void
{
    $root=realpath(dirname(__DIR__).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads'); if(!$root)return;
    foreach(array_unique($paths) as $path){
        if(!is_string($path)||!preg_match('~^/uploads/([^/\\]+)$~',$path,$match))continue;
        $file=realpath($root.DIRECTORY_SEPARATOR.$match[1]); if(!$file||dirname($file)!==$root||!is_file($file))continue;
        $pdo=db(); $query=$pdo->prepare('SELECT (SELECT COUNT(*) FROM products WHERE image=?) + (SELECT COUNT(*) FROM product_images WHERE image=?)'); $query->execute([$path,$path]);
        if((int)$query->fetchColumn()===0)@unlink($file);
    }
}

function handle_admin(string $method,string $path,PDO $pdo,?array $user): bool
{
    if(!($path==='/admin'||str_starts_with($path,'/admin/')))return false;
    if($path==='/admin/login')return false;
    require_admin($user);
    if($method==='GET'&&$path==='/admin'){
        $today=(int)$pdo->query('SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()')->fetchColumn();
        $pending=(int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
        $customers=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
        $q=$pdo->prepare('SELECT COALESCE(SUM(click_count),0) FROM social_channels');$q->execute();$channelClicks=(int)$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM chat_messages WHERE DATE(created_at)=CURDATE()');$q->execute();$chatMessagesToday=(int)$q->fetchColumn();
        $revenue=(int)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='completed'")->fetchColumn();
        $lowStock=$pdo->query('SELECT p.id,p.name,p.sku,i.quantity AS stock FROM products p JOIN inventory i ON i.product_id=p.id WHERE p.is_active=1 AND i.quantity<=5 ORDER BY i.quantity,p.id LIMIT 8')->fetchAll();
        $recent=$pdo->query('SELECT id,customer_name,total,status,created_at FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
        $daily=$pdo->query("SELECT DATE(created_at) AS day,COALESCE(SUM(CASE WHEN status='completed' THEN total ELSE 0 END),0) AS revenue FROM orders WHERE DATE(created_at)>=DATE_SUB(CURDATE(),INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY day")->fetchAll();
        $dayMap=[];foreach($daily as $row)$dayMap[$row['day']]=(int)$row['revenue'];
        $chart=[];$todayDate=new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh'));
        for($i=6;$i>=0;$i--){$date=$todayDate->modify('-'.$i.' days');$key=$date->format('Y-m-d');$chart[]=['label'=>$date->format('d/m'),'revenue'=>$dayMap[$key]??0];}
        render_admin('dashboard',admin_page_data($pdo,$user,'Tổng quan')+['today'=>$today,'pending'=>$pending,'customers'=>$customers,'revenue'=>$revenue,'lowStock'=>$lowStock,'recentOrders'=>$recent,'chart'=>$chart,'channelClicks'=>$channelClicks,'chatMessagesToday'=>$chatMessagesToday]);return true;
    }

    if($method==='GET'&&$path==='/admin/products'){
        $search=shop_text_slice(trim(is_string($_GET['q']??null)?$_GET['q']:''),100);$page=valid_admin_id($_GET['page']??null)??1;$pageSize=15;
        $where=$search?'WHERE p.name LIKE ? OR p.sku LIKE ?':'';$params=$search?['%'.$search.'%','%'.$search.'%']:[];
        $q=$pdo->prepare('SELECT COUNT(*) FROM products p '.$where);$q->execute($params);$total=(int)$q->fetchColumn();$pageCount=max(1,(int)ceil($total/$pageSize));$page=min($page,$pageCount);
        $q=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,i.quantity AS stock,c.name AS category_name,b.name AS brand_name,(SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi WHERE oi.product_id=p.id) AS order_count FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory i ON i.product_id=p.id LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN brands b ON b.id=p.brand_id '.$where.' ORDER BY p.id DESC LIMIT ? OFFSET ?');foreach([...$params,$pageSize,($page-1)*$pageSize] as $index=>$value)$q->bindValue($index+1,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);$q->execute();
        render_admin('products',admin_page_data($pdo,$user,'Quản lý sản phẩm')+['products'=>$q->fetchAll(),'search'=>$search,'page'=>$page,'pageCount'=>$pageCount,'total'=>$total]);return true;
    }
    if($method==='GET'&&preg_match('~^/admin/products/(\d+)/history$~',$path,$m)){
        $id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT p.id,p.name,p.sku,pr.id AS price_id,i.id AS inventory_id FROM products p LEFT JOIN prices pr ON pr.product_id=p.id LEFT JOIN inventory i ON i.product_id=p.id WHERE p.id=?');$q->execute([$id??0]);$product=$q->fetch();
        if(!$product){render_shop('not-found',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$user,'cartCount'=>0,'flash'=>null,'title'=>'Không tìm thấy sản phẩm'],404);return true;}
        $q=$pdo->prepare('SELECT h.*,u.name AS changed_by_name FROM price_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.price_id=? ORDER BY h.changed_at DESC,h.id DESC');$q->execute([$product['price_id']]);$priceHistory=$q->fetchAll();
        $q=$pdo->prepare('SELECT h.*,u.name AS changed_by_name FROM promo_price_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.price_id=? ORDER BY h.changed_at DESC,h.id DESC');$q->execute([$product['price_id']]);$promoPriceHistory=$q->fetchAll();
        $q=$pdo->prepare('SELECT h.*,u.name AS changed_by_name FROM stock_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.inventory_id=? ORDER BY h.changed_at DESC,h.id DESC');$q->execute([$product['inventory_id']]);$stockHistory=$q->fetchAll();
        render_admin('product-history',admin_page_data($pdo,$user,'Lịch sử sản phẩm')+['product'=>$product,'priceHistory'=>$priceHistory,'promoPriceHistory'=>$promoPriceHistory,'stockHistory'=>$stockHistory]);return true;
    }
    if($method==='GET'&&$path==='/admin/products/new'){admin_product_form_data($pdo,$user,'Thêm sản phẩm',[]);return true;}
    if($method==='GET'&&preg_match('~^/admin/products/(\d+)/edit$~',$path,$m)){
        $id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,i.quantity AS stock FROM products p LEFT JOIN prices pr ON pr.product_id=p.id LEFT JOIN inventory i ON i.product_id=p.id WHERE p.id=?');$q->execute([$id??0]);$product=$q->fetch();
        if(!$product){render_shop('not-found',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$user,'cartCount'=>0,'flash'=>null,'title'=>'Không tìm thấy sản phẩm'],404);return true;}
        admin_product_form_data($pdo,$user,'Sửa sản phẩm',$product);return true;
    }
    if($method==='POST'&&($path==='/admin/products'||preg_match('~^/admin/products/(\d+)/edit$~',$path,$m))){
        $isEdit=$path!=='/admin/products';$id=$isEdit?valid_admin_id($m[1]):null;if($isEdit&&!$id){set_flash('Mã sản phẩm không hợp lệ.','danger');redirect_to('/admin/products');}$existing=null;
        if($id){$q=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,i.quantity AS stock FROM products p LEFT JOIN prices pr ON pr.product_id=p.id LEFT JOIN inventory i ON i.product_id=p.id WHERE p.id=?');$q->execute([$id]);$existing=$q->fetch();if(!$existing){product_list_redirect($_POST,'Không tìm thấy sản phẩm.');}}
        $valid=validate_admin_product($pdo,$_POST);
        if(isset($valid['error'])){admin_product_form_data($pdo,$user,$id?'Sửa sản phẩm':'Thêm sản phẩm',product_form_values($existing,$_POST),$valid['error'],400);return true;}
        try{$files=save_product_images('images');}catch(Throwable $exception){admin_product_form_data($pdo,$user,$id?'Sửa sản phẩm':'Thêm sản phẩm',product_form_values($existing,$_POST),$exception->getMessage(),400);return true;}
        $data=$valid['value'];$image=$files?$files[0]['path']:($data['image']!==''?$data['image']:($existing['image']??null));
        try{
            $pdo->beginTransaction();
            if($id){
                $q=$pdo->prepare('SELECT pr.id AS price_id,pr.price,pr.sale_price,i.id AS inventory_id,i.quantity FROM prices pr JOIN inventory i ON i.product_id=pr.product_id WHERE pr.product_id=? FOR UPDATE');$q->execute([$id]);$current=$q->fetch();if(!$current)throw new RuntimeException('Thiếu dữ liệu giá hoặc tồn kho của sản phẩm.');
                $q=$pdo->prepare('UPDATE products SET category_id=?,brand_id=?,name=?,sku=?,description=?,specifications=?,origin=?,image=?,is_featured=?,is_active=? WHERE id=?');$q->execute([$data['category_id'],$data['brand_id'],$data['name'],$data['sku'],$data['description'],$data['specifications'],$data['origin'],$image,$data['is_featured'],$data['is_active'],$id]);$productId=$id;
                $pdo->prepare('UPDATE prices SET price=?,sale_price=? WHERE id=?')->execute([$data['price'],$data['sale_price'],$current['price_id']]);
                if((int)$current['price']!==$data['price'])$pdo->prepare('INSERT INTO price_history(price_id,old_price,new_price,changed_by) VALUES(?,?,?,?)')->execute([$current['price_id'],$current['price'],$data['price'],$user['id']]);
                if($current['sale_price']===null?$data['sale_price']!==null:(int)$current['sale_price']!==$data['sale_price'])$pdo->prepare('INSERT INTO promo_price_history(price_id,old_sale_price,new_sale_price,changed_by) VALUES(?,?,?,?)')->execute([$current['price_id'],$current['sale_price'],$data['sale_price'],$user['id']]);
                $stockDelta=$data['stock']-(int)$current['quantity'];if($stockDelta!==0&&!change_inventory($pdo,$productId,$stockDelta,(int)$user['id']))throw new RuntimeException('Không thể cập nhật tồn kho sản phẩm.');
            }
            else{
                $q=$pdo->prepare('INSERT INTO products(category_id,brand_id,name,sku,description,specifications,origin,image,is_featured,is_active) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$data['category_id'],$data['brand_id'],$data['name'],$data['sku'],$data['description'],$data['specifications'],$data['origin'],$image,$data['is_featured'],$data['is_active']]);$productId=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO prices(product_id,price,sale_price) VALUES(?,?,?)')->execute([$productId,$data['price'],$data['sale_price']]);$priceId=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO inventory(product_id,quantity) VALUES(?,?)')->execute([$productId,$data['stock']]);$inventoryId=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO price_history(price_id,old_price,new_price,changed_by) VALUES(?,?,?,?)')->execute([$priceId,0,$data['price'],$user['id']]);
                if($data['sale_price']!==null)$pdo->prepare('INSERT INTO promo_price_history(price_id,old_sale_price,new_sale_price,changed_by) VALUES(?,?,?,?)')->execute([$priceId,null,$data['sale_price'],$user['id']]);
                if($data['stock']>0)$pdo->prepare('INSERT INTO stock_history(inventory_id,changed_by,quantity_change) VALUES(?,?,?)')->execute([$inventoryId,$user['id'],$data['stock']]);
            }
            $add=$pdo->prepare('INSERT INTO product_images(product_id,image) VALUES(?,?)');foreach($files as $file)$add->execute([$productId,$file['path']]);$pdo->commit();
        }catch(PDOException $exception){if($pdo->inTransaction())$pdo->rollBack();foreach($files as $file)if(is_file($file['absolute']))@unlink($file['absolute']);if($exception->getCode()==='23000'){admin_product_form_data($pdo,$user,$id?'Sửa sản phẩm':'Thêm sản phẩm',product_form_values($existing,$_POST),'Mã SKU này đã được sử dụng.',400);return true;}throw $exception;}
        catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();foreach($files as $file)if(is_file($file['absolute']))@unlink($file['absolute']);throw $exception;}
        set_flash($id?'Đã cập nhật sản phẩm.':'Đã tạo sản phẩm.','success');redirect_to('/admin/products');
    }
    if($method==='POST'&&preg_match('~^/admin/products/(\d+)/(hide|delete)$~',$path,$m)){
        $id=valid_admin_id($m[1]);$input=['q'=>$_POST['q']??'','page'=>$_POST['page']??'1'];if(!$id){product_list_redirect($input,'Mã sản phẩm không hợp lệ.');}
        $q=$pdo->prepare('SELECT id,name,image FROM products WHERE id=?');$q->execute([$id]);$product=$q->fetch();if(!$product)product_list_redirect($input,'Không tìm thấy sản phẩm.');
        if($m[2]==='hide'){$pdo->prepare('UPDATE products SET is_active=0 WHERE id=?')->execute([$id]);product_list_redirect($input,"Đã ẩn sản phẩm '".$product['name']."'.",'success');}
        $imagePaths=[];$pdo->beginTransaction();
        try{
            // Lưu số đơn tham chiếu trước khi xóa; khóa ngoại sẽ chỉ đặt product_id trong order_items thành NULL.
            $q=$pdo->prepare('SELECT COUNT(DISTINCT order_id) FROM order_items WHERE product_id=?');$q->execute([$id]);$orderCount=(int)$q->fetchColumn();
            $q=$pdo->prepare('SELECT image FROM product_images WHERE product_id=?');$q->execute([$id]);$imagePaths=array_merge([$product['image']],array_column($q->fetchAll(),'image'));
            // Dọn các bảng phụ trước, rồi mới xóa sản phẩm trong cùng transaction.
            $pdo->prepare('DELETE FROM cart_items WHERE product_id=?')->execute([$id]);$pdo->prepare('DELETE FROM product_images WHERE product_id=?')->execute([$id]);$pdo->prepare('DELETE FROM reviews WHERE product_id=?')->execute([$id]);$pdo->prepare('DELETE FROM products WHERE id=?')->execute([$id]);
            $pdo->commit();
        }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
        remove_unused_product_images($imagePaths);product_list_redirect($input,"Đã xóa sản phẩm '".$product['name']."'.",'success');return true;
    }

    if($method==='GET'&&($path==='/admin/categories'||preg_match('~^/admin/categories/(\d+)/edit$~',$path,$m))){
        $q=$pdo->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS product_count FROM categories c ORDER BY c.name');$categories=$q->fetchAll();$edit=null;
        if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM categories WHERE id=?');$q->execute([$id??0]);$edit=$q->fetch();if(!$edit){render_shop('not-found',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$user,'cartCount'=>0,'flash'=>null,'title'=>'Không tìm thấy danh mục'],404);return true;}}
        render_admin('categories',admin_page_data($pdo,$user,$edit?'Sửa danh mục':'Quản lý danh mục')+['categories'=>$categories,'editCategory'=>$edit]);return true;
    }
    if($method==='POST'&&($path==='/admin/categories'||preg_match('~^/admin/categories/(\d+)/edit$~',$path,$m))){
        $isEdit=$path!=='/admin/categories';$id=$isEdit?valid_admin_id($m[1]):null;if($isEdit&&!$id){set_flash('Mã danh mục không hợp lệ.','danger');redirect_to('/admin/categories');}
        $name=trim(is_string($_POST['name']??null)?$_POST['name']:'');$slug=strtolower(trim(is_string($_POST['slug']??null)?$_POST['slug']:''));$description=trim(is_string($_POST['description']??null)?$_POST['description']:'');
        if(text_length($name)<2||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$slug)){set_flash('Tên hoặc slug danh mục chưa hợp lệ.','danger');redirect_to('/admin/categories');}
        if($id){$exists=$pdo->prepare('SELECT 1 FROM categories WHERE id=?');$exists->execute([$id]);if(!$exists->fetchColumn()){set_flash('Không tìm thấy danh mục.','danger');redirect_to('/admin/categories');}}
        try{if($id)$pdo->prepare('UPDATE categories SET name=?,slug=?,description=? WHERE id=?')->execute([$name,$slug,$description,$id]);else $pdo->prepare('INSERT INTO categories(name,slug,description) VALUES(?,?,?)')->execute([$name,$slug,$description]);set_flash($id?'Đã cập nhật danh mục.':'Đã thêm danh mục.','success');}
        catch(PDOException $exception){if($exception->getCode()==='23000')set_flash('Tên hoặc slug danh mục đã tồn tại.','danger');else throw $exception;}
        redirect_to('/admin/categories');
    }
    if($method==='POST'&&preg_match('~^/admin/categories/(\d+)/delete$~',$path,$m)){
        $id=valid_admin_id($m[1]);if(!$id){set_flash('Mã danh mục không hợp lệ.','danger');redirect_to('/admin/categories');}
        $q=$pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id=?');$q->execute([$id]);if((int)$q->fetchColumn()>0){set_flash('Danh mục còn sản phẩm. Hãy chuyển sản phẩm sang danh mục khác trước khi xóa.','danger');redirect_to('/admin/categories');}
        $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$id]);set_flash('Đã xóa danh mục.','success');redirect_to('/admin/categories');
    }

    if($method==='GET'&&$path==='/admin/orders'){
        $rawStatus=$_GET['status']??'';$status=is_string($rawStatus)&&in_array($rawStatus,ADMIN_ORDER_STATUSES,true)?$rawStatus:null;
        $rawPayment=$_GET['payment_status']??'';$paymentStatus=is_string($rawPayment)&&in_array($rawPayment,['unpaid','paid'],true)?$rawPayment:null;
        $validDate=static function(mixed $v): ?string {if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v))return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);return $d&&$d->format('Y-m-d')===$v?$v:null;};
        $from=$validDate($_GET['from']??null);$to=$validDate($_GET['to']??null);$where=[];$params=[];
        if($status){$where[]='status=?';$params[]=$status;}if($paymentStatus){$where[]='payment_status=?';$params[]=$paymentStatus;}if($from){$where[]='DATE(created_at)>=?';$params[]=$from;}if($to){$where[]='DATE(created_at)<=?';$params[]=$to;}
        $sql='SELECT * FROM orders'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY id DESC LIMIT 250';$q=$pdo->prepare($sql);$q->execute($params);
        render_admin('orders',admin_page_data($pdo,$user,'Quản lý đơn hàng')+['orders'=>$q->fetchAll(),'status'=>$status,'paymentStatus'=>$paymentStatus,'from'=>$from,'to'=>$to]);return true;
    }
    if($method==='GET'&&preg_match('~^/admin/orders/(\d+)$~',$path,$m)){
        $id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT o.*,c.code AS coupon_code FROM orders o LEFT JOIN coupons c ON c.id=o.coupon_id WHERE o.id=?');$q->execute([$id??0]);$order=$q->fetch();if(!$order){render_shop('not-found',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$user,'cartCount'=>0,'flash'=>null,'title'=>'Không tìm thấy đơn hàng'],404);return true;}
        $q=$pdo->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');$q->execute([$id]);render_admin('order-detail',admin_page_data($pdo,$user,'Đơn #'.$id)+['order'=>$order,'items'=>$q->fetchAll()]);return true;
    }
    if($method==='POST'&&preg_match('~^/admin/orders/(\d+)/status$~',$path,$m)){
        $id=valid_admin_id($m[1]);$next=$_POST['status']??'';if(!$id||!is_string($next)||!in_array($next,ADMIN_ORDER_STATUSES,true)){set_flash('Trạng thái đơn hàng không hợp lệ.','danger');redirect_to('/admin/orders');}
        // Khóa đơn trong transaction để hoàn/trừ tồn kho và đổi trạng thái đồng bộ.
        $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$order=$q->fetch();if(!$order){$pdo->rollBack();set_flash('Không tìm thấy đơn hàng.','danger');redirect_to('/admin/orders');}
            if($order['status']===$next){if($order['payment_method']==='cod'&&$next==='completed'&&$order['payment_status']!=='paid'){$pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$id]);$message='Đơn COD đã hoàn thành và được đánh dấu đã thanh toán.';}else $message='Trạng thái đơn hàng không thay đổi.';}
            else{$q=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$q->execute([$id]);$items=$q->fetchAll();
                if($order['status']!=='cancelled'&&$next==='cancelled'){foreach($items as $item)if($item['product_id']!==null&&!change_inventory($pdo,(int)$item['product_id'],(int)$item['quantity'],(int)$user['id']))throw new RuntimeException('Không thể hoàn tồn kho cho đơn hàng.');}
                elseif($order['status']==='cancelled'&&$next!=='cancelled'){foreach($items as $item){if($item['product_id']===null)continue;if(!change_inventory($pdo,(int)$item['product_id'],-(int)$item['quantity'],(int)$user['id']))throw new RuntimeException('Không đủ tồn kho để khôi phục đơn đã hủy.');}}
                $pdo->prepare("UPDATE orders SET status=?,payment_status=CASE WHEN payment_method='cod' AND ?='completed' THEN 'paid' ELSE payment_status END WHERE id=?")->execute([$next,$next,$id]);$message='Đã cập nhật trạng thái: '.ADMIN_STATUS_LABELS[$next].'.';}
            $pdo->commit();set_flash($message,'success');
        }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();if($exception instanceof RuntimeException){set_flash($exception->getMessage(),'danger');redirect_to('/admin/orders/'.$id);}throw $exception;}
        redirect_to('/admin/orders/'.$id);
    }
    if($method==='POST'&&preg_match('~^/admin/orders/(\d+)/confirm-payment$~',$path,$m)){
        $id=valid_admin_id($m[1]);if(!$id){set_flash('Mã đơn hàng không hợp lệ.','danger');redirect_to('/admin/orders');}
        $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT payment_method,payment_status,status FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$order=$q->fetch();
            if(!$order)throw new RuntimeException('Không tìm thấy đơn hàng.');if($order['payment_method']!=='transfer'||$order['payment_status']!=='unpaid')throw new RuntimeException('Đơn hàng không ở trạng thái chờ xác nhận chuyển khoản.');
            $pdo->prepare("UPDATE orders SET payment_status='paid',status=CASE WHEN status='pending' THEN 'confirmed' ELSE status END WHERE id=?")->execute([$id]);$pdo->commit();set_flash('Đã xác nhận thanh toán chuyển khoản.','success');
        }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();if($exception instanceof RuntimeException){set_flash($exception->getMessage(),'danger');redirect_to('/admin/orders/'.$id);}throw $exception;}
        redirect_to('/admin/orders/'.$id);
    }

    if($method==='GET'&&$path==='/admin/customers'){
        $search=shop_text_slice(trim(is_string($_GET['q']??null)?$_GET['q']:''),100);$where=$search?'AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)':'';$args=$search?array_fill(0,3,'%'.$search.'%'):[];
        $q=$pdo->prepare("SELECT u.id,u.name,u.email,u.phone,u.status,u.created_at,COUNT(o.id) AS order_count,COALESCE(SUM(CASE WHEN o.status='completed' THEN o.total ELSE 0 END),0) AS spend FROM users u LEFT JOIN orders o ON o.user_id=u.id WHERE u.role='customer' $where GROUP BY u.id ORDER BY u.id DESC LIMIT 250");$q->execute($args);
        render_admin('customers',admin_page_data($pdo,$user,'Quản lý khách hàng')+['customers'=>$q->fetchAll(),'search'=>$search]);return true;
    }
    if($method==='GET'&&preg_match('~^/admin/customers/(\d+)$~',$path,$m)){
        $id=valid_admin_id($m[1]);$q=$pdo->prepare("SELECT id,name,email,phone,status,created_at FROM users WHERE id=? AND role='customer'");$q->execute([$id??0]);$customer=$q->fetch();if(!$customer){render_shop('not-found',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$user,'cartCount'=>0,'flash'=>null,'title'=>'Không tìm thấy khách hàng'],404);return true;}
        $q=$pdo->prepare('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC');$q->execute([$id]);render_admin('customer-detail',admin_page_data($pdo,$user,'Chi tiết khách hàng')+['customer'=>$customer,'orders'=>$q->fetchAll()]);return true;
    }
    if($method==='POST'&&preg_match('~^/admin/customers/(\d+)/status$~',$path,$m)){
        $id=valid_admin_id($m[1]);$next=$_POST['status']??'';if(!$id||!is_string($next)||!in_array($next,['active','locked'],true)){set_flash('Trạng thái khách hàng không hợp lệ.','danger');redirect_to('/admin/customers');}
        $exists=$pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='customer'");$exists->execute([$id]);if(!$exists->fetchColumn()){set_flash('Không tìm thấy khách hàng.','danger');redirect_to('/admin/customers');}
        $q=$pdo->prepare('UPDATE users SET status=? WHERE id=?');$q->execute([$next,$id]);set_flash('Đã '.($next==='locked'?'khóa':'mở khóa').' tài khoản khách hàng.','success');redirect_to('/admin/customers/'.$id);
    }

    // Các màn hình admin mở rộng, giữ dữ liệu đầu vào đã kiểm tra ở máy chủ.
    if($method==='GET'&&($path==='/admin/coupons'||preg_match('~^/admin/coupons/(\d+)/edit$~',$path,$m))){
        $coupons=$pdo->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();$editCoupon=null;
        if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM coupons WHERE id=?');$q->execute([$id??0]);$editCoupon=$q->fetch();if(!$editCoupon){set_flash('Không tìm thấy mã giảm giá.','danger');redirect_to('/admin/coupons');}}
        render_admin('coupons',admin_page_data($pdo,$user,'Quản lý mã giảm giá')+['coupons'=>$coupons,'editCoupon'=>$editCoupon]);return true;
    }
    if($method==='POST'&&($path==='/admin/coupons'||preg_match('~^/admin/coupons/(\d+)/edit$~',$path,$m))){
        $id=$path==='/admin/coupons'?null:valid_admin_id($m[1]);$code=strtoupper(trim(is_string($_POST['code']??null)?$_POST['code']:''));$type=($_POST['discount_type']??'')==='fixed'?'fixed':'percent';$value=filter_var($_POST['value']??null,FILTER_VALIDATE_INT);$min=filter_var($_POST['min_order']??0,FILTER_VALIDATE_INT);$limit=($_POST['usage_limit']??'')===''?null:filter_var($_POST['usage_limit'],FILTER_VALIDATE_INT);$expires=trim(is_string($_POST['expires_at']??null)?$_POST['expires_at']:'');
        $expiresDate=$expires===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$expires);
        if(($path!=='/admin/coupons'&&!$id)||!preg_match('/^[A-Z0-9_-]{3,30}$/',$code)||$value===false||$value<1||($type==='percent'&&$value>100)||$min===false||$min<0||($limit!==null&&($limit===false||$limit<1))||($expires!==''&&(!$expiresDate||$expiresDate->format('Y-m-d')!==$expires))){set_flash('Vui lòng kiểm tra mã, giá trị giảm, đơn tối thiểu, lượt dùng và ngày hết hạn.','danger');redirect_to('/admin/coupons');}
        try{$sql=$id?'UPDATE coupons SET code=?,discount_type=?,value=?,min_order=?,expires_at=?,usage_limit=? WHERE id=?':'INSERT INTO coupons(code,discount_type,value,min_order,expires_at,usage_limit) VALUES(?,?,?,?,?,?)';$args=[$code,$type,$value,$min,$expires?:null,$limit];if($id)$args[]=$id;$pdo->prepare($sql)->execute($args);set_flash($id?'Đã cập nhật mã giảm giá.':'Đã tạo mã giảm giá.','success');}catch(PDOException $ex){set_flash($ex->getCode()==='23000'?'Mã giảm giá đã tồn tại.':'Không thể lưu mã giảm giá.','danger');}redirect_to('/admin/coupons');
    }
    if($method==='POST'&&preg_match('~^/admin/coupons/(\d+)/delete$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare('DELETE FROM coupons WHERE id=?')->execute([$id]);set_flash('Đã xóa mã giảm giá.','success');redirect_to('/admin/coupons');}

    if($method==='GET'&&$path==='/admin/articles'){$q=$pdo->query('SELECT * FROM articles ORDER BY id DESC');render_admin('articles',admin_page_data($pdo,$user,'Quản lý bài viết')+['articles'=>$q->fetchAll()]);return true;}
    if($method==='GET'&&($path==='/admin/articles/new'||preg_match('~^/admin/articles/(\d+)/edit$~',$path,$m))){$article=['is_published'=>1];if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM articles WHERE id=?');$q->execute([$id??0]);$article=$q->fetch();if(!$article){set_flash('Không tìm thấy bài viết.','danger');redirect_to('/admin/articles');}}render_admin('article-form',admin_page_data($pdo,$user,empty($article['id'])?'Thêm bài viết':'Sửa bài viết')+['article'=>$article,'error'=>'']);return true;}
    if($method==='POST'&&($path==='/admin/articles'||preg_match('~^/admin/articles/(\d+)/edit$~',$path,$m))){$id=$path==='/admin/articles'?null:valid_admin_id($m[1]);$title=trim(is_string($_POST['title']??null)?$_POST['title']:'');$slug=strtolower(trim(is_string($_POST['slug']??null)?$_POST['slug']:''));$content=trim(is_string($_POST['content']??null)?$_POST['content']:'');$image=trim(is_string($_POST['image']??null)?$_POST['image']:'');$excerpt=trim(is_string($_POST['excerpt']??null)?$_POST['excerpt']:'');$published=($_POST['is_published']??'')==='1'?1:0;
        if(($path!=='/admin/articles'&&!$id)||text_length($title)<4||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$slug)||text_length($content)<20||($image!==''&&!preg_match('~^(https?://|/(?!/))~i',$image))){render_admin('article-form',admin_page_data($pdo,$user,'Bài viết')+['article'=>$_POST+['id'=>$id],'error'=>'Tiêu đề, slug, nội dung (ít nhất 20 ký tự) hoặc ảnh chưa hợp lệ.'],400);return true;}
        try{$sql=$id?'UPDATE articles SET title=?,slug=?,excerpt=?,content=?,image=?,is_published=? WHERE id=?':'INSERT INTO articles(title,slug,excerpt,content,image,is_published) VALUES(?,?,?,?,?,?)';$args=[$title,$slug,$excerpt,$content,$image?:null,$published];if($id)$args[]=$id;$pdo->prepare($sql)->execute($args);set_flash('Đã lưu bài viết.','success');}catch(PDOException $ex){render_admin('article-form',admin_page_data($pdo,$user,'Bài viết')+['article'=>$_POST+['id'=>$id],'error'=>$ex->getCode()==='23000'?'Slug đã được sử dụng.':'Không thể lưu bài viết.'],400);return true;}redirect_to('/admin/articles');}
    if($method==='POST'&&preg_match('~^/admin/articles/(\d+)/delete$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare('DELETE FROM articles WHERE id=?')->execute([$id]);set_flash('Đã xóa bài viết.','success');redirect_to('/admin/articles');}

    if($method==='GET'&&($path==='/admin/banners'||preg_match('~^/admin/banners/(\d+)/edit$~',$path,$m))){$banners=$pdo->query('SELECT * FROM banners ORDER BY id DESC')->fetchAll();$editBanner=null;if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM banners WHERE id=?');$q->execute([$id??0]);$editBanner=$q->fetch();if(!$editBanner){set_flash('Không tìm thấy banner.','danger');redirect_to('/admin/banners');}}render_admin('banners',admin_page_data($pdo,$user,'Quản lý banner')+['banners'=>$banners,'editBanner'=>$editBanner]);return true;}
    if($method==='POST'&&($path==='/admin/banners'||preg_match('~^/admin/banners/(\d+)/edit$~',$path,$m))){$id=$path==='/admin/banners'?null:valid_admin_id($m[1]);$title=trim(is_string($_POST['title']??null)?$_POST['title']:'');$image=trim(is_string($_POST['image']??null)?$_POST['image']:'');$link=trim(is_string($_POST['link']??null)?$_POST['link']:'');$subtitle=trim(is_string($_POST['subtitle']??null)?$_POST['subtitle']:'');$active=($_POST['is_active']??'')==='1'?1:0;if(($path!=='/admin/banners'&&!$id)||text_length($title)<3||$image===''||($link!==''&&!preg_match('~^(https?://|/(?!/))~i',$link))){set_flash('Vui lòng kiểm tra tiêu đề, ảnh và liên kết banner.','danger');redirect_to('/admin/banners');}$sql=$id?'UPDATE banners SET title=?,subtitle=?,image=?,link=?,is_active=? WHERE id=?':'INSERT INTO banners(title,subtitle,image,link,is_active) VALUES(?,?,?,?,?)';$args=[$title,$subtitle,$image,$link?:null,$active];if($id)$args[]=$id;$pdo->prepare($sql)->execute($args);set_flash('Đã lưu banner.','success');redirect_to('/admin/banners');}
    if($method==='POST'&&preg_match('~^/admin/banners/(\d+)/delete$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare('DELETE FROM banners WHERE id=?')->execute([$id]);set_flash('Đã xóa banner.','success');redirect_to('/admin/banners');}

    if($method==='GET'&&($path==='/admin/social-channels'||preg_match('~^/admin/social-channels/(\d+)/edit$~',$path,$m))){
        $channelQuery=$pdo->prepare('SELECT * FROM social_channels ORDER BY sort_order,id');$channelQuery->execute();$channels=$channelQuery->fetchAll();$editChannel=null;
        if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM social_channels WHERE id=?');$q->execute([$id??0]);$editChannel=$q->fetch();if(!$editChannel){set_flash('Không tìm thấy kênh truyền thông.','danger');redirect_to('/admin/social-channels');}}
        render_admin('social-channels',admin_page_data($pdo,$user,'Kênh truyền thông')+['channels'=>$channels,'editChannel'=>$editChannel]);return true;
    }
    if($method==='POST'&&($path==='/admin/social-channels'||preg_match('~^/admin/social-channels/(\d+)/edit$~',$path,$m))){
        $id=$path==='/admin/social-channels'?null:valid_admin_id($m[1]);$platform=trim(is_string($_POST['platform']??null)?$_POST['platform']:'');$name=trim(is_string($_POST['name']??null)?$_POST['name']:'');$target=trim(is_string($_POST['url']??null)?$_POST['url']:'');$order=filter_var($_POST['sort_order']??null,FILTER_VALIDATE_INT);$active=($_POST['is_active']??'')==='1'?1:0;
        if(($path!=='/admin/social-channels'&&!$id)||!in_array($platform,['facebook','tiktok','zalo','youtube','instagram','other'],true)||text_length($name)<2||text_length($name)>150||$order===false||!preg_match('~^https?://~i',$target)||!filter_var($target,FILTER_VALIDATE_URL)){set_flash('Vui lòng kiểm tra nền tảng, tên, URL HTTPS/HTTP và thứ tự.','danger');redirect_to('/admin/social-channels');}
        $sql=$id?'UPDATE social_channels SET platform=?,name=?,url=?,sort_order=?,is_active=? WHERE id=?':'INSERT INTO social_channels(platform,name,url,sort_order,is_active) VALUES(?,?,?,?,?)';$args=[$platform,$name,$target,$order,$active];if($id)$args[]=$id;$pdo->prepare($sql)->execute($args);set_flash('Đã lưu kênh truyền thông.','success');redirect_to('/admin/social-channels');
    }
    if($method==='POST'&&preg_match('~^/admin/social-channels/(\d+)/delete$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare('DELETE FROM social_channels WHERE id=?')->execute([$id]);set_flash('Đã xóa kênh truyền thông.','success');redirect_to('/admin/social-channels');}

    if($method==='GET'&&($path==='/admin/chatbot'||preg_match('~^/admin/chatbot/(\d+)/edit$~',$path,$m))){
        $faqQuery=$pdo->prepare('SELECT f.*,p.name AS product_name FROM chatbot_faqs f LEFT JOIN products p ON p.id=f.product_id ORDER BY f.id DESC');$faqQuery->execute();$faqs=$faqQuery->fetchAll();$products=$pdo->query('SELECT id,name,sku FROM products ORDER BY name')->fetchAll();$editFaq=null;
        if(isset($m[1])){$id=valid_admin_id($m[1]);$q=$pdo->prepare('SELECT * FROM chatbot_faqs WHERE id=?');$q->execute([$id??0]);$editFaq=$q->fetch();if(!$editFaq){set_flash('Không tìm thấy câu trả lời.','danger');redirect_to('/admin/chatbot');}}
        render_admin('chatbot',admin_page_data($pdo,$user,'Quản lý chatbot')+['faqs'=>$faqs,'products'=>$products,'editFaq'=>$editFaq]);return true;
    }
    if($method==='POST'&&($path==='/admin/chatbot'||preg_match('~^/admin/chatbot/(\d+)/edit$~',$path,$m))){
        $id=$path==='/admin/chatbot'?null:valid_admin_id($m[1]);$keywords=trim(is_string($_POST['keywords']??null)?$_POST['keywords']:'');$answer=trim(is_string($_POST['answer']??null)?$_POST['answer']:'');$active=($_POST['is_active']??'')==='1'?1:0;
        $rawProductId=$_POST['product_id']??'';$productId=$rawProductId===''?null:filter_var($rawProductId,FILTER_VALIDATE_INT);$productValid=$productId===null||($productId!==false&&$productId>0);
        if($productValid&&$productId!==null){$productCheck=$pdo->prepare('SELECT id FROM products WHERE id=?');$productCheck->execute([$productId]);$productValid=(bool)$productCheck->fetchColumn();}
        if(($path!=='/admin/chatbot'&&!$id)||text_length($keywords)<2||text_length($keywords)>500||text_length($answer)<2||!$productValid){set_flash('Vui lòng kiểm tra từ khóa, câu trả lời và sản phẩm liên quan.','danger');redirect_to('/admin/chatbot');}
        $sql=$id?'UPDATE chatbot_faqs SET keywords=?,answer=?,product_id=?,is_active=? WHERE id=?':'INSERT INTO chatbot_faqs(keywords,answer,product_id,is_active) VALUES(?,?,?,?)';$args=[$keywords,$answer,$productId?:null,$active];if($id)$args[]=$id;$pdo->prepare($sql)->execute($args);set_flash('Đã lưu câu trả lời chatbot.','success');redirect_to('/admin/chatbot');
    }
    if($method==='POST'&&preg_match('~^/admin/chatbot/(\d+)/delete$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare('DELETE FROM chatbot_faqs WHERE id=?')->execute([$id]);set_flash('Đã xóa câu trả lời chatbot.','success');redirect_to('/admin/chatbot');}

    if($method==='GET'&&$path==='/admin/chat-history'){$page=valid_admin_id($_GET['page']??1)??1;$pageSize=50;$countQuery=$pdo->prepare('SELECT COUNT(*) FROM (SELECT session_id FROM chat_messages GROUP BY session_id) chat_sessions');$countQuery->execute();$total=(int)$countQuery->fetchColumn();$pageCount=max(1,(int)ceil($total/$pageSize));$page=min($page,$pageCount);$q=$pdo->prepare('SELECT session_id,MIN(created_at) first_message,COUNT(*) message_count,MAX(user_id) user_id FROM chat_messages GROUP BY session_id ORDER BY first_message DESC LIMIT ? OFFSET ?');$q->bindValue(1,$pageSize,PDO::PARAM_INT);$q->bindValue(2,($page-1)*$pageSize,PDO::PARAM_INT);$q->execute();render_admin('chat-history',admin_page_data($pdo,$user,'Lịch sử chat')+['sessions'=>$q->fetchAll(),'page'=>$page,'pageCount'=>$pageCount,'sessionId'=>null]);return true;}
    if($method==='GET'&&preg_match('~^/admin/chat-history/([A-Za-z0-9,_-]{1,64})$~',$path,$m)){$sessionId=$m[1];$q=$pdo->prepare('SELECT sender,message,created_at FROM chat_messages WHERE session_id=? ORDER BY id LIMIT 500');$q->execute([$sessionId]);render_admin('chat-history',admin_page_data($pdo,$user,'Chi tiết lịch sử chat')+['messages'=>$q->fetchAll(),'sessionId'=>$sessionId]);return true;}

    if($method==='GET'&&$path==='/admin/reviews'){$filter=is_string($_GET['filter']??null)&&in_array($_GET['filter'],['all','pending','approved'],true)?$_GET['filter']:'all';$where=$filter==='pending'?'WHERE r.is_approved=0':($filter==='approved'?'WHERE r.is_approved=1':'');$q=$pdo->query("SELECT r.*,u.name AS user_name,p.name AS product_name,p.sku FROM reviews r JOIN users u ON u.id=r.user_id JOIN products p ON p.id=r.product_id $where ORDER BY r.id DESC LIMIT 300");render_admin('reviews',admin_page_data($pdo,$user,'Quản lý đánh giá')+['reviews'=>$q->fetchAll(),'filter'=>$filter]);return true;}
    if($method==='POST'&&preg_match('~^/admin/reviews/(\d+)/(approve|delete)$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare($m[2]==='approve'?'UPDATE reviews SET is_approved=1 WHERE id=?':'DELETE FROM reviews WHERE id=?')->execute([$id]);set_flash($m[2]==='approve'?'Đã duyệt đánh giá.':'Đã xóa đánh giá.','success');redirect_to('/admin/reviews');}
    foreach(['contacts'=>'contacts','quotes'=>'quote_requests'] as $segment=>$table){if($method==='GET'&&$path==='/admin/'.$segment){$q=$pdo->query("SELECT * FROM $table ORDER BY is_resolved ASC,id DESC LIMIT 300");render_admin($segment,admin_page_data($pdo,$user,$segment==='contacts'?'Liên hệ khách hàng':'Yêu cầu báo giá')+['requests'=>$segment==='quotes'?$q->fetchAll():[],'contacts'=>$segment==='contacts'?$q->fetchAll():[]]);return true;}if($method==='POST'&&preg_match('~^/admin/'.$segment.'/(\d+)/(resolve|delete)$~',$path,$m)){$id=valid_admin_id($m[1]);if($id)$pdo->prepare($m[2]==='resolve'?"UPDATE $table SET is_resolved=1 WHERE id=?":"DELETE FROM $table WHERE id=?")->execute([$id]);set_flash($m[2]==='resolve'?'Đã đánh dấu đã xử lý.':'Đã xóa yêu cầu.','success');redirect_to('/admin/'.$segment);}}

    if($method==='GET'&&$path==='/admin/reports'){$year=filter_var($_GET['year']??date('Y'),FILTER_VALIDATE_INT);$month=filter_var($_GET['month']??date('n'),FILTER_VALIDATE_INT);$year=$year!==false?max(2000,min(2100,$year)):(int)date('Y');$month=$month!==false&&$month>=1&&$month<=12?$month:(int)date('n');$monthKey=sprintf('%04d-%02d',$year,$month);$q=$pdo->prepare("SELECT DATE(created_at) day,COUNT(*) order_count,COALESCE(SUM(total),0) revenue FROM orders WHERE status='completed' AND DATE_FORMAT(created_at,'%Y-%m')=? GROUP BY DATE(created_at) ORDER BY day");$q->execute([$monthKey]);$daily=$q->fetchAll();$monthly=$pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') month,COUNT(*) order_count,COALESCE(SUM(total),0) revenue FROM orders WHERE status='completed' AND created_at>=DATE_FORMAT(DATE_SUB(CURDATE(),INTERVAL 11 MONTH),'%Y-%m-01') GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY month")->fetchAll();$best=$pdo->query("SELECT oi.product_name,SUM(oi.quantity) quantity,SUM(oi.quantity*oi.price) revenue FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.status='completed' GROUP BY oi.product_name ORDER BY quantity DESC,revenue DESC LIMIT 10")->fetchAll();$q=$pdo->prepare("SELECT COALESCE(SUM(total),0) revenue,COUNT(*) orders FROM orders WHERE status='completed' AND DATE_FORMAT(created_at,'%Y-%m')=?");$q->execute([$monthKey]);render_admin('reports',admin_page_data($pdo,$user,'Báo cáo thống kê')+['daily'=>$daily,'monthly'=>$monthly,'bestSellers'=>$best,'year'=>$year,'month'=>$month,'total'=>$q->fetch()]);return true;}
    if($method==='GET'&&$path==='/admin/reports/orders.csv'){$orders=$pdo->query('SELECT id,customer_name,phone,address,payment_method,payment_status,status,subtotal,discount,total,created_at FROM orders ORDER BY id DESC')->fetchAll();$cell=static function(mixed $v): string{$s=(string)($v??'');if(preg_match('/^[=+\-@]/',$s))$s="'".$s;return '"'.str_replace('"','""',$s).'"';};$labels=['pending'=>'Chờ xác nhận','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','completed'=>'Hoàn thành','cancelled'=>'Đã hủy'];$rows=[['Mã đơn','Khách hàng','Số điện thoại','Địa chỉ','Phương thức thanh toán','Trạng thái thanh toán','Trạng thái đơn','Tạm tính','Giảm giá','Tổng tiền','Ngày tạo']];foreach($orders as $o)$rows[]=[ $o['id'],$o['customer_name'],$o['phone'],$o['address'],$o['payment_method'],$o['payment_status']==='paid'?'Đã thanh toán':'Chưa thanh toán',$labels[$o['status']]??$o['status'],$o['subtotal'],$o['discount'],$o['total'],$o['created_at'] ];$csv="\xEF\xBB\xBF".implode("\r\n",array_map(static fn($row)=>implode(',',array_map($cell,$row)),$rows));header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="pccc-orders.csv"');echo $csv;return true;}

    if($method==='GET'&&($path==='/admin/settings'||preg_match('~^/admin/settings/bank-accounts/(new|\d+/edit)$~',$path,$m))){$settings=[];foreach($pdo->query('SELECT `key`,`value` FROM settings')->fetchAll() as $r)$settings[$r['key']]=$r['value'];$banks=$pdo->query('SELECT * FROM bank_accounts ORDER BY is_default DESC,sort_order,id')->fetchAll();if(isset($m[1])){$account=null;if($m[1]!=='new'){$id=(int)$m[1];$q=$pdo->prepare('SELECT * FROM bank_accounts WHERE id=?');$q->execute([$id]);$account=$q->fetch();if(!$account){set_flash('Không tìm thấy tài khoản ngân hàng.','danger');redirect_to('/admin/settings');}}render_admin('bank-form',admin_page_data($pdo,$user,$account?'Sửa tài khoản ngân hàng':'Thêm tài khoản ngân hàng')+['account'=>$account]);return true;}render_admin('settings',admin_page_data($pdo,$user,'Cài đặt chung')+['shopSettings'=>$settings,'bankAccounts'=>$banks]);return true;}
    if($method==='POST'&&$path==='/admin/settings'){$fields=['shop_name'=>trim((string)($_POST['shop_name']??'')),'slogan'=>trim((string)($_POST['slogan']??'')),'logo'=>trim((string)($_POST['logo']??'')),'hotline'=>trim((string)($_POST['hotline']??'')),'email'=>trim((string)($_POST['email']??'')),'address'=>trim((string)($_POST['address']??''))];if(text_length($fields['shop_name'])<2||!preg_match('/^\d{10}$/',$fields['hotline'])||!filter_var($fields['email'],FILTER_VALIDATE_EMAIL)||text_length($fields['address'])<5||($fields['logo']!==''&&!preg_match('~^(https?://|/(?!/))~i',$fields['logo']))){set_flash('Vui lòng kiểm tra lại thông tin cửa hàng.','danger');redirect_to('/admin/settings');}$pdo->beginTransaction();try{$q=$pdo->prepare('INSERT INTO settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)');foreach($fields as $k=>$v)$q->execute([$k,$v]);$pdo->commit();}catch(Throwable $ex){$pdo->rollBack();throw $ex;}set_flash('Đã lưu thông tin cửa hàng.','success');redirect_to('/admin/settings');}

    if(str_starts_with($path,'/admin/settings/bank-accounts')&&$method==='POST'){
        $match=preg_match('~^/admin/settings/bank-accounts(?:/(\d+)/edit|/(\d+)/delete)?$~',$path,$bm);$id=valid_admin_id($bm[1]??'')??valid_admin_id($bm[2]??'');$isDelete=str_ends_with($path,'/delete');if(!$match){set_flash('Đường dẫn tài khoản ngân hàng không hợp lệ.','danger');redirect_to('/admin/settings');}
        if($isDelete){$q=$pdo->prepare('SELECT * FROM bank_accounts WHERE id=?');$q->execute([$id??0]);$old=$q->fetch();if(!$old){set_flash('Không tìm thấy tài khoản ngân hàng.','danger');redirect_to('/admin/settings');}$active=(int)$pdo->query('SELECT COUNT(*) FROM bank_accounts WHERE is_active=1')->fetchColumn();$q=$pdo->prepare('SELECT id FROM bank_accounts WHERE is_active=1 AND id<>? ORDER BY sort_order,id LIMIT 1');$q->execute([$id]);$next=$q->fetchColumn();if($old['is_active']&&$active===1||$old['is_default']&&!$next){set_flash('Không thể xóa tài khoản hoạt động duy nhất hoặc tài khoản mặc định cuối cùng.','danger');redirect_to('/admin/settings');}$pdo->beginTransaction();if($old['is_default'])$pdo->prepare('UPDATE bank_accounts SET is_default=0 WHERE id=?')->execute([$id]);$pdo->prepare('DELETE FROM bank_accounts WHERE id=?')->execute([$id]);if($old['is_default'])$pdo->prepare('UPDATE bank_accounts SET is_default=1 WHERE id=?')->execute([(int)$next]);$pdo->commit();remove_qr_image($old['qr_image']);set_flash('Đã xóa tài khoản ngân hàng.','success');redirect_to('/admin/settings');}
        $isEdit=str_contains($path,'/edit');$old=null;if($isEdit){$q=$pdo->prepare('SELECT * FROM bank_accounts WHERE id=?');$q->execute([$id??0]);$old=$q->fetch();if(!$old){set_flash('Không tìm thấy tài khoản ngân hàng.','danger');redirect_to('/admin/settings');}}
        $name=trim((string)($_POST['bank_name']??''));$code=strtoupper(trim((string)($_POST['bank_code']??'')));$number=trim((string)($_POST['account_number']??''));$holder=trim((string)($_POST['account_name']??''));$active=($_POST['is_active']??'')==='1'?1:0;$default=($_POST['is_default']??'')==='1'?1:0;$demo=($_POST['is_demo']??'')==='1'?1:0;
        if(text_length($name)<2||text_length($name)>80||($code!==''&&!preg_match('/^[A-Z0-9]{2,12}$/',$code))||!preg_match('/^\d{6,20}$/',$number)||text_length($holder)<5||text_length($holder)>50||($default&&!$active)){set_flash('Thông tin tài khoản chưa hợp lệ; tài khoản mặc định phải đang hoạt động.','danger');redirect_to('/admin/settings');}
        $activeCount=(int)$pdo->query('SELECT COUNT(*) FROM bank_accounts WHERE is_active=1')->fetchColumn();if($old&&$old['is_active']&&!$active&&$activeCount<=1){set_flash('Không thể tắt tài khoản hoạt động duy nhất.','danger');redirect_to('/admin/settings');}if($old&&$old['is_default']&&!$default){$q=$pdo->prepare('SELECT COUNT(*) FROM bank_accounts WHERE is_active=1 AND id<>?');$q->execute([$id]);if(!$q->fetchColumn()){set_flash('Cần có tài khoản hoạt động khác để thay mặc định.','danger');redirect_to('/admin/settings');}}if(!$old&&$activeCount===0)$active=1;
        try{$upload=save_qr_image('qr_image');}catch(Throwable $ex){set_flash($ex->getMessage(),'danger');redirect_to('/admin/settings');}$image=$upload['path']??($old['qr_image']??null);if(!$old&&!$active&&$activeCount>0){if($upload)@unlink($upload['absolute']);set_flash('Phải có ít nhất một tài khoản hoạt động.','danger');redirect_to('/admin/settings');}$makeDefault=$default||(!$old&&$activeCount===0);$pdo->beginTransaction();try{if($makeDefault)$pdo->exec('UPDATE bank_accounts SET is_default=0');if($old){$q=$pdo->prepare('UPDATE bank_accounts SET bank_name=?,bank_code=?,account_number=?,account_name=?,qr_image=?,is_active=?,is_default=?,is_demo=? WHERE id=?');$q->execute([$name,$code?:null,$number,$holder,$image,$active,$makeDefault?1:0,$demo,$id]);}else{$sort=(int)$pdo->query('SELECT COALESCE(MAX(sort_order),-1)+1 FROM bank_accounts')->fetchColumn();$q=$pdo->prepare('INSERT INTO bank_accounts(bank_name,bank_code,account_number,account_name,qr_image,is_active,is_default,is_demo,sort_order) VALUES(?,?,?,?,?,?,?,?,?)');$q->execute([$name,$code?:null,$number,$holder,$image,$active,$makeDefault?1:0,$demo,$sort]);}if(!$pdo->query('SELECT id FROM bank_accounts WHERE is_default=1')->fetchColumn()){$pdo->exec('UPDATE bank_accounts SET is_default=1 WHERE is_active=1 ORDER BY sort_order,id LIMIT 1');}$pdo->commit();}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();if($upload)@unlink($upload['absolute']);throw $ex;}if($upload&&$old)remove_qr_image($old['qr_image']);set_flash($old?'Đã cập nhật tài khoản ngân hàng.':'Đã thêm tài khoản ngân hàng.','success');redirect_to('/admin/settings');
    }
    return false;
}

function save_qr_image(string $field): ?array
{
    if(!isset($_FILES[$field])||($_FILES[$field]['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;$file=$_FILES[$field];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($file['size']??0)>3*1024*1024||($file['size']??0)<1)throw new RuntimeException('Ảnh QR tối đa 3 MB.');$tmp=(string)$file['tmp_name'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);$bytes=file_get_contents($tmp);$valid=($mime==='image/jpeg'&&str_starts_with($bytes,"\xFF\xD8\xFF"))||($mime==='image/png'&&str_starts_with($bytes,"\x89PNG\r\n\x1A\n"))||($mime==='image/webp'&&substr($bytes,0,4)==='RIFF'&&substr($bytes,8,4)==='WEBP');if(!$valid)throw new RuntimeException('Nội dung tệp không khớp ảnh JPG, PNG hoặc WEBP.');$ext=['image/jpeg'=>'.jpg','image/png'=>'.png','image/webp'=>'.webp'][$mime];$dir=dirname(__DIR__).'/public/uploads/qr';if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('Không tạo được thư mục QR.');$name=bin2hex(random_bytes(20)).$ext;$dest=$dir.'/'.$name;if(!move_uploaded_file($tmp,$dest))throw new RuntimeException('Không lưu được ảnh QR.');return ['path'=>'/uploads/qr/'.$name,'absolute'=>$dest];
}
function remove_qr_image(?string $path): void
{
    if(!$path||!preg_match('~^/uploads/qr/([a-f0-9]{40}\.(?:jpg|png|webp))$~',$path,$m))return;$dir=realpath(dirname(__DIR__).'/public/uploads/qr');if(!$dir)return;$file=realpath($dir.DIRECTORY_SEPARATOR.$m[1]);if($file&&dirname($file)===$dir&&is_file($file))@unlink($file);
}
