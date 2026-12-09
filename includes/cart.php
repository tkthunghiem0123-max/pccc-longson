<?php
declare(strict_types=1);

function ensure_user_cart(PDO $pdo,int $userId): int
{
    $query=$pdo->prepare('SELECT id FROM carts WHERE user_id=? ORDER BY id LIMIT 1'); $query->execute([$userId]); $id=$query->fetchColumn();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT INTO carts(user_id) VALUES(?)')->execute([$userId]);
    return (int)$pdo->lastInsertId();
}

function read_cart(PDO $pdo,?array $user): array
{
    if ($user) {
        $query=$pdo->prepare('SELECT ci.product_id,ci.quantity,p.name,p.sku,pr.price,pr.sale_price,iv.quantity AS stock,p.image,COALESCE(pr.sale_price,pr.price) AS unit_price FROM carts c JOIN cart_items ci ON ci.cart_id=c.id JOIN products p ON p.id=ci.product_id JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id WHERE c.user_id=? AND p.is_active=1 ORDER BY ci.id');
        $query->execute([$user['id']]); return $query->fetchAll();
    }
    $cart=(array)($_SESSION['cart']??[]); $ids=[];
    foreach ($cart as $id=>$quantity) if (preg_match('/^\d+$/',(string)$id)) $ids[(int)$id]=(int)$quantity;
    if (!$ids) return [];
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $query=$pdo->prepare("SELECT p.id AS product_id,p.name,p.sku,pr.price,pr.sale_price,iv.quantity AS stock,p.image,COALESCE(pr.sale_price,pr.price) AS unit_price FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id WHERE p.is_active=1 AND p.id IN ($marks)");
    $query->execute(array_keys($ids)); $items=[];
    foreach ($query->fetchAll() as $product) {
        $product['quantity']=$ids[(int)$product['product_id']]??0;
        if ($product['quantity']>0) $items[]=$product;
    }
    return $items;
}

function cart_count(PDO $pdo,?array $user): int
{
    if (!$user) return array_sum(array_map(static fn($item)=>(int)$item['quantity'],read_cart($pdo,null)));
    $query=$pdo->prepare('SELECT COALESCE(SUM(ci.quantity),0) FROM carts c JOIN cart_items ci ON ci.cart_id=c.id JOIN products p ON p.id=ci.product_id WHERE c.user_id=? AND p.is_active=1');
    $query->execute([$user['id']]); return (int)$query->fetchColumn();
}

function cart_add(PDO $pdo,?array $user,int $productId,int $quantity): void
{
    if (!$user) { $_SESSION['cart']??=[]; $_SESSION['cart'][$productId]=(int)($_SESSION['cart'][$productId]??0)+$quantity; return; }
    $cartId=ensure_user_cart($pdo,(int)$user['id']);
    $query=$pdo->prepare('SELECT quantity FROM cart_items WHERE cart_id=? AND product_id=?'); $query->execute([$cartId,$productId]); $existing=$query->fetchColumn();
    if ($existing!==false) $pdo->prepare('UPDATE cart_items SET quantity=? WHERE cart_id=? AND product_id=?')->execute([(int)$existing+$quantity,$cartId,$productId]);
    else $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity) VALUES(?,?,?)')->execute([$cartId,$productId,$quantity]);
}

function cart_set_quantity(PDO $pdo,?array $user,int $productId,int $quantity): void
{
    if (!$user) { if (isset($_SESSION['cart'][$productId])) $_SESSION['cart'][$productId]=$quantity; return; }
    $cartId=ensure_user_cart($pdo,(int)$user['id']); $pdo->prepare('UPDATE cart_items SET quantity=? WHERE cart_id=? AND product_id=?')->execute([$quantity,$cartId,$productId]);
}

function cart_remove(PDO $pdo,?array $user,int $productId): void
{
    if (!$user) { unset($_SESSION['cart'][$productId]); return; }
    $cartId=ensure_user_cart($pdo,(int)$user['id']); $pdo->prepare('DELETE FROM cart_items WHERE cart_id=? AND product_id=?')->execute([$cartId,$productId]);
}

function clear_cart(PDO $pdo,?array $user): void
{
    if (!$user) { $_SESSION['cart']=[]; return; }
    $query=$pdo->prepare('SELECT id FROM carts WHERE user_id=? ORDER BY id LIMIT 1'); $query->execute([$user['id']]); $cartId=$query->fetchColumn();
    if ($cartId) $pdo->prepare('DELETE FROM cart_items WHERE cart_id=?')->execute([$cartId]);
}

function cart_subtotal(array $items): int
{
    $sum=0; foreach ($items as $item) $sum+=(int)$item['unit_price']*(int)$item['quantity']; return $sum;
}

function find_coupon(PDO $pdo,string $code,int $subtotal,bool $lock=false): ?array
{
    if ($code==='') return null;
    $sql="SELECT * FROM coupons WHERE code=? AND (expires_at IS NULL OR expires_at>=CURDATE()) AND (usage_limit IS NULL OR used_count<usage_limit)".($lock?' FOR UPDATE':'');
    $query=$pdo->prepare($sql); $query->execute([strtoupper(trim($code))]); $coupon=$query->fetch();
    if (!$coupon || $subtotal<(int)$coupon['min_order']) return null;
    $discount=$coupon['discount_type']==='percent'?(int)floor($subtotal*(int)$coupon['value']/100):(int)$coupon['value'];
    $coupon['discount']=min($discount,$subtotal); return $coupon;
}

function cart_checkout_items(PDO $pdo,?array $user): array
{
    $items=read_cart($pdo,$user);
    return $items;
}
