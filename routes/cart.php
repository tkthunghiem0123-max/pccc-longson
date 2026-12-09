<?php
declare(strict_types=1);

function render_cart_page(PDO $pdo,?array $user): void
{
    $items=read_cart($pdo,$user); $subtotal=cart_subtotal($items); $code=(string)($_SESSION['couponCode']??''); $coupon=$items?find_coupon($pdo,$code,$subtotal):null;
    if (!$items) unset($_SESSION['couponCode']);
    render_shop('cart',shop_common_data($pdo,$user)+['title'=>'Giỏ hàng','items'=>$items,'subtotal'=>$subtotal,'coupon'=>$coupon,'total'=>$subtotal-(int)($coupon['discount']??0)]);
}

function render_checkout_page(PDO $pdo,?array $user,array $values=[],string $error='',int $status=200): void
{
    $items=cart_checkout_items($pdo,$user);
    if (!$items) { set_flash('Giỏ hàng của bạn đang trống.','warning'); redirect_to('/cart'); }
    $subtotal=cart_subtotal($items); $coupon=find_coupon($pdo,(string)($_SESSION['couponCode']??''),$subtotal);
    $addresses=[];if($user){$q=$pdo->prepare('SELECT id,recipient,phone,address,is_default FROM addresses WHERE user_id=? ORDER BY is_default DESC,id DESC');$q->execute([$user['id']]);$addresses=$q->fetchAll();}
    $defaultAddress=null;foreach($addresses as $saved){if((int)$saved['is_default']===1){$defaultAddress=$saved;break;}}
    $values += ['name'=>$defaultAddress['recipient']??($user['name']??''),'phone'=>$defaultAddress['phone']??($user['phone']??''),'address'=>$defaultAddress['address']??'','note'=>'','payment_method'=>'cod','address_id'=>$defaultAddress['id']??''];
    render_shop('checkout',shop_common_data($pdo,$user)+['title'=>'Thanh toán','items'=>$items,'subtotal'=>$subtotal,'coupon'=>$coupon,'total'=>$subtotal-(int)($coupon['discount']??0),'values'=>$values,'addresses'=>$addresses,'error'=>$error],$status);
}

function get_accessible_order(PDO $pdo,?array $user,int $orderId): ?array
{
    $query=$pdo->prepare('SELECT * FROM orders WHERE id=?'); $query->execute([$orderId]); $order=$query->fetch();
    if (!$order) return null;
    if ($user && $order['user_id']!==null && (int)$order['user_id']===(int)$user['id']) return $order;
    $ids=array_map('intval',(array)($_SESSION['guestOrderIds']??[]));
    return $order['user_id']===null&&in_array($orderId,$ids,true)?$order:null;
}

function order_transfer_info(PDO $pdo,array $order): ?array
{
    if ($order['payment_method']!=='transfer'||$order['payment_status']==='paid') return null;
    $accounts=$pdo->query('SELECT * FROM bank_accounts WHERE is_active=1 ORDER BY is_default DESC,sort_order,id')->fetchAll();
    return create_transfer_info($order,$accounts);
}

function order_view_data(PDO $pdo,?array $user,array $order): array
{
    $query=$pdo->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id'); $query->execute([$order['id']]); $items=$query->fetchAll();
    $couponCode=null;if(!empty($order['coupon_id'])){$query=$pdo->prepare('SELECT code FROM coupons WHERE id=?');$query->execute([$order['coupon_id']]);$couponCode=$query->fetchColumn()?:null;}
    return shop_common_data($pdo,$user)+['order'=>$order,'items'=>$items,'couponCode'=>$couponCode,'transferInfo'=>order_transfer_info($pdo,$order)];
}

function handle_cart_routes(string $method,string $path,PDO $pdo,?array $user): bool
{
    if ($method==='GET'&&$path==='/cart') { render_cart_page($pdo,$user); return true; }
    if ($method==='POST'&&$path==='/cart/add') {
        $rawId=$_POST['productId']??null; $rawQty=$_POST['quantity']??'1';
        $productId=filter_var($rawId,FILTER_VALIDATE_INT); $quantity=filter_var($rawQty,FILTER_VALIDATE_INT);
        if ($productId===false||$productId<1||$quantity===false||$quantity<1) { http_response_code(400); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success'=>false,'message'=>'Số lượng sản phẩm chưa hợp lệ.'],JSON_UNESCAPED_UNICODE); return true; }
        $query=$pdo->prepare('SELECT p.id,p.name,i.quantity AS stock,p.is_active FROM products p JOIN inventory i ON i.product_id=p.id WHERE p.id=?'); $query->execute([$productId]); $product=$query->fetch();
        header('Content-Type: application/json; charset=utf-8');
        if (!$product||(int)$product['is_active']!==1) { http_response_code(404); echo json_encode(['success'=>false,'message'=>'Không tìm thấy sản phẩm.'],JSON_UNESCAPED_UNICODE); return true; }
        $existing=0; foreach (read_cart($pdo,$user) as $item) if ((int)$item['product_id']===$productId) { $existing=(int)$item['quantity']; break; }
        if ((int)$product['stock']<$existing+$quantity) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'Số lượng yêu cầu vượt quá tồn kho.'],JSON_UNESCAPED_UNICODE); return true; }
        cart_add($pdo,$user,$productId,$quantity);
        echo json_encode(['success'=>true,'message'=>'Đã thêm '.(string)$product['name'].' vào giỏ hàng.','count'=>cart_count($pdo,$user)],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); return true;
    }
    if ($method==='POST'&&$path==='/cart/buy-now') {
        $productId=filter_var($_POST['productId']??null,FILTER_VALIDATE_INT); $quantity=filter_var($_POST['quantity']??'1',FILTER_VALIDATE_INT);
        if ($productId===false||$productId<1||$quantity===false||$quantity<1) { set_flash('Số lượng sản phẩm chưa hợp lệ.','danger'); redirect_to('/products'); }
        $query=$pdo->prepare('SELECT p.id,p.sku,i.quantity AS stock FROM products p JOIN inventory i ON i.product_id=p.id WHERE p.id=? AND p.is_active=1'); $query->execute([$productId]); $product=$query->fetch();
        if (!$product) { set_flash('Sản phẩm hiện không còn được bán.','danger'); redirect_to('/products'); }
        $existing=0; foreach (read_cart($pdo,$user) as $item) if ((int)$item['product_id']===$productId) { $existing=(int)$item['quantity']; break; }
        if ((int)$product['stock']<$existing+$quantity) { set_flash('Số lượng yêu cầu vượt quá tồn kho.','danger'); redirect_to('/product/'.rawurlencode($product['sku'])); }
        cart_add($pdo,$user,$productId,$quantity); redirect_to('/checkout');
    }
    if ($method==='POST'&&$path==='/cart/update') {
        $id=filter_var($_POST['productId']??null,FILTER_VALIDATE_INT); $quantity=filter_var($_POST['quantity']??null,FILTER_VALIDATE_INT);
        if ($id===false||$id<1||$quantity===false||$quantity<1||$quantity>99) { set_flash('Số lượng cần nằm trong khoảng 1 đến 99.','danger'); redirect_to('/cart'); }
        $query=$pdo->prepare('SELECT i.quantity AS stock FROM products p JOIN inventory i ON i.product_id=p.id WHERE p.id=? AND p.is_active=1'); $query->execute([$id]); $product=$query->fetch();
        if (!$product||(int)$product['stock']<$quantity) { set_flash('Số lượng yêu cầu đang vượt quá tồn kho.','danger'); redirect_to('/cart'); }
        cart_set_quantity($pdo,$user,$id,$quantity); redirect_to('/cart');
    }
    if ($method==='POST'&&$path==='/cart/remove') {
        $id=filter_var($_POST['productId']??null,FILTER_VALIDATE_INT);
        if ($id!==false&&$id>0) cart_remove($pdo,$user,$id);
        if (!read_cart($pdo,$user)) unset($_SESSION['couponCode']);
        set_flash('Đã xóa sản phẩm khỏi giỏ hàng.','success'); redirect_to('/cart');
    }
    if ($method==='POST'&&$path==='/checkout/coupon') {
        $raw=$_POST['code']??''; $code=is_string($raw)?strtoupper(trim($raw)):''; $items=read_cart($pdo,$user); $subtotal=cart_subtotal($items); $coupon=find_coupon($pdo,$code,$subtotal);
        if (!$coupon) set_flash('Mã giảm giá không hợp lệ, đã hết hạn hoặc chưa đạt giá trị đơn tối thiểu.','danger');
        else { $_SESSION['couponCode']=$coupon['code']; set_flash('Đã áp dụng mã '.$coupon['code'].'.','success'); }
        redirect_to('/cart');
    }
    if ($method==='GET'&&$path==='/checkout') { render_checkout_page($pdo,$user); return true; }
    if ($method==='POST'&&$path==='/checkout') {
        $name=trim(is_string($_POST['name']??null)?$_POST['name']:''); $phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:'');
        $address=trim(is_string($_POST['address']??null)?$_POST['address']:''); $note=trim(is_string($_POST['note']??null)?$_POST['note']:'');
        $rawAddressId=$_POST['address_id']??'';$addressId=$rawAddressId===''?null:filter_var($rawAddressId,FILTER_VALIDATE_INT);
        if($rawAddressId!==''&&($addressId===false||$addressId<1)){$addressId=false;}
        if($user&&$addressId){$savedAddress=$pdo->prepare('SELECT recipient,phone,address FROM addresses WHERE id=? AND user_id=?');$savedAddress->execute([$addressId,$user['id']]);$saved=$savedAddress->fetch();if(!$saved){render_checkout_page($pdo,$user,['name'=>$name,'phone'=>$phone,'address'=>$address,'note'=>$note,'payment_method'=>'cod','address_id'=>''],'Địa chỉ đã chọn không hợp lệ. Vui lòng chọn địa chỉ của bạn hoặc nhập tay.',400);return true;}$name=$saved['recipient'];$phone=$saved['phone'];$address=$saved['address'];}
        elseif($addressId===false||($addressId!==null&&!$user)){render_checkout_page($pdo,$user,['name'=>$name,'phone'=>$phone,'address'=>$address,'note'=>$note,'payment_method'=>'cod','address_id'=>''],'Địa chỉ đã chọn không hợp lệ. Vui lòng chọn địa chỉ của bạn hoặc nhập tay.',400);return true;}
        $methodValue=$_POST['payment_method']??''; $paymentMethod=is_string($methodValue)&&in_array($methodValue,['cod','transfer'],true)?$methodValue:'';
        $values=['name'=>$name,'phone'=>$phone,'address'=>$address,'note'=>$note,'payment_method'=>$paymentMethod?:'cod','address_id'=>$addressId?:''];
        if (text_length($name)<2||!preg_match('/^\d{10}$/',$phone)||text_length($address)<8||$paymentMethod==='') { render_checkout_page($pdo,$user,$values,'Vui lòng kiểm tra họ tên, số điện thoại 10 chữ số, địa chỉ và phương thức thanh toán.',400); return true; }
        $items=read_cart($pdo,$user); if (!$items) { render_checkout_page($pdo,$user,$values,'Giỏ hàng đang trống.',400); return true; }
        $subtotal=cart_subtotal($items); $couponCode=(string)($_SESSION['couponCode']??''); $orderId=0;
        $pdo->beginTransaction();
        try {
            $coupon=$couponCode!==''?find_coupon($pdo,$couponCode,$subtotal,true):null;
            if ($couponCode!==''&&!$coupon) throw new RuntimeException('COUPON_INVALID');
            foreach ($items as $item) {
                $active=$pdo->prepare('SELECT is_active FROM products WHERE id=? FOR UPDATE');$active->execute([(int)$item['product_id']]);
                if(!(int)$active->fetchColumn()||!change_inventory($pdo,(int)$item['product_id'],-(int)$item['quantity'],$user?(int)$user['id']:null))throw new RuntimeException('STOCK:'.(string)$item['name']);
            }
            $discount=(int)($coupon['discount']??0); $total=$subtotal-$discount;
            $pdo->prepare("INSERT INTO orders(user_id,customer_name,phone,address,note,payment_method,payment_status,status,subtotal,discount,total,coupon_id) VALUES(?,?,?,?,?,?,'unpaid','pending',?,?,?,?)")
                ->execute([$user['id']??null,$name,$phone,$address,$note,$paymentMethod,$subtotal,$discount,$total,$coupon['id']??null]);
            $orderId=(int)$pdo->lastInsertId();
            $insertItem=$pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,product_sku,product_image,price,quantity) VALUES(?,?,?,?,?,?,?)');
            foreach ($items as $item) $insertItem->execute([$orderId,$item['product_id'],$item['name'],$item['sku'],$item['image'],(int)$item['unit_price'],(int)$item['quantity']]);
            if ($coupon) {
                $updateCoupon=$pdo->prepare('UPDATE coupons SET used_count=used_count+1 WHERE id=? AND (usage_limit IS NULL OR used_count<usage_limit)');
                $updateCoupon->execute([$coupon['id']]); if ($updateCoupon->rowCount()!==1) throw new RuntimeException('COUPON_INVALID');
            }
            if ($user) {
                $cartQuery=$pdo->prepare('SELECT id FROM carts WHERE user_id=? ORDER BY id LIMIT 1'); $cartQuery->execute([$user['id']]); $cartId=$cartQuery->fetchColumn();
                if ($cartId) $pdo->prepare('DELETE FROM cart_items WHERE cart_id=?')->execute([$cartId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getMessage()==='COUPON_INVALID') { render_checkout_page($pdo,$user,$values,'Mã giảm giá không còn hợp lệ hoặc giá trị đơn chưa đạt yêu cầu.',400); return true; }
            if (str_starts_with($exception->getMessage(),'STOCK:')) { render_checkout_page($pdo,$user,$values,'Không đủ tồn kho cho sản phẩm “'.substr($exception->getMessage(),6).'”. Vui lòng cập nhật giỏ hàng.',400); return true; }
            throw $exception;
        }
        if (!$user) { $ids=array_map('intval',(array)($_SESSION['guestOrderIds']??[])); $ids[]=$orderId; $_SESSION['guestOrderIds']=array_values(array_unique($ids)); }
        $_SESSION['cart']=[]; unset($_SESSION['couponCode']); redirect_to('/orders/'.$orderId.'/success');
    }

    if ($method==='GET'&&$path==='/orders') {
        $guestIds=array_values(array_unique(array_filter(array_map('intval',(array)($_SESSION['guestOrderIds']??[])),static fn($id)=>$id>0))); $guestOrders=[];
        if ($guestIds) { $q=$pdo->prepare('SELECT * FROM orders WHERE user_id IS NULL AND id IN ('.implode(',',array_fill(0,count($guestIds),'?')).')'); $q->execute($guestIds); $guestOrders=$q->fetchAll(); }
        $customerOrders=[]; if ($user) { $q=$pdo->prepare('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC'); $q->execute([$user['id']]); $customerOrders=$q->fetchAll(); }
        $orders=array_merge($customerOrders,$guestOrders); usort($orders,static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
        render_shop('orders',shop_common_data($pdo,$user)+['title'=>'Đơn hàng của tôi','orders'=>$orders]); return true;
    }
    if ($method==='GET'&&preg_match('~^/orders/(\d+)(?:/(success))?$~',$path,$match)) {
        $orderId=(int)$match[1]; $order=get_accessible_order($pdo,$user,$orderId);
        if (!$order) { render_shop('not-found',shop_common_data($pdo,$user)+['title'=>'Không tìm thấy đơn hàng'],404); return true; }
        $data=order_view_data($pdo,$user,$order);
        if (($match[2]??'')==='success') { $data['title']='Đặt hàng thành công · #'.$orderId; render_shop('order-success',$data); }
        else { $data['title']='Đơn hàng #'.$orderId; $data['guestOrder']=$order['user_id']===null; render_shop('order-detail',$data); }
        return true;
    }
    if ($method==='POST'&&preg_match('~^/orders/(\d+)/cancel$~',$path,$match)) {
        $orderId=(int)$match[1]; $accessible=get_accessible_order($pdo,$user,$orderId);
        if (!$accessible) { render_shop('not-found',shop_common_data($pdo,$user)+['title'=>'Không tìm thấy đơn hàng'],404); return true; }
        $pdo->beginTransaction();
        try {
            if ($accessible['user_id']===null) $update=$pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND user_id IS NULL AND status='pending'");
            else $update=$pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND user_id=? AND status='pending'");
            $accessible['user_id']===null?$update->execute([$orderId]):$update->execute([$orderId,$user['id']]);
            $cancelled=$update->rowCount()===1;
            if ($cancelled) {
                $query=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?'); $query->execute([$orderId]);
                $changedBy=$user&&$accessible['user_id']!==null?(int)$user['id']:null;
                foreach ($query->fetchAll() as $item) if ($item['product_id']!==null&&!change_inventory($pdo,(int)$item['product_id'],(int)$item['quantity'],$changedBy))throw new RuntimeException('Không thể hoàn tồn kho cho sản phẩm đã hủy.');
            }
            $pdo->commit();
        } catch (Throwable $exception) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $exception; }
        set_flash($cancelled?'Đơn hàng đã được hủy và tồn kho đã cập nhật.':'Chỉ có thể hủy đơn đang chờ xác nhận.',$cancelled?'success':'danger'); redirect_to('/orders/'.$orderId);
    }
    return false;
}
