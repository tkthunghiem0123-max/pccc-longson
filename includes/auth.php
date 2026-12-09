<?php
declare(strict_types=1);

function load_current_user(PDO $pdo, bool $admin): ?array
{
    $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) return null;
    $statement = $pdo->prepare('SELECT id,name,email,phone,role,status FROM users WHERE id=?');
    $statement->execute([$id]);
    $user = $statement->fetch();
    $expectedRole = $admin ? 'admin' : 'customer';
    if (!$user || $user['status'] !== 'active' || $user['role'] !== $expectedRole) {
        destroy_app_session();
        start_app_session($admin);
        return null;
    }
    return $user;
}

function require_login(?array $user): void
{
    if ($user) return;
    $path = app_path((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if ($path !== '' && str_starts_with($path, '/') && !str_starts_with($path, '//') && !str_starts_with($path, '/admin')) {
        $_SESSION['return_to'] = $path . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    }
    set_flash('Vui lòng đăng nhập để tiếp tục.', 'warning');
    redirect_to('/login');
}

function require_admin(?array $user): void
{
    if ($user && $user['role'] === 'admin') return;
    set_flash('Vui lòng đăng nhập bằng tài khoản quản trị.', 'warning');
    redirect_to('/admin/login');
}

function redirect_after_login(mixed $target, string $fallback = '/account'): string
{
    $target = is_string($target) ? $target : '';
    if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\') || preg_match('/[\r\n]/', $target) || str_starts_with($target, '/admin') || parse_url($target, PHP_URL_HOST) !== null) return $fallback;
    return $target;
}

/** Gộp giỏ phiên và gán các đơn khách vãng lai trong cùng transaction. */
function attach_guest_data(PDO $pdo, int $userId, array $guestCart, array $guestOrderIds): void
{
    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare('UPDATE orders SET user_id=? WHERE id=? AND user_id IS NULL');
        foreach (array_unique(array_map('intval', $guestOrderIds)) as $orderId) {
            if ($orderId > 0) $claim->execute([$userId, $orderId]);
        }
        if ($guestCart) {
            $findCart = $pdo->prepare('SELECT id FROM carts WHERE user_id=? ORDER BY id LIMIT 1');
            $findCart->execute([$userId]);
            $cartId = $findCart->fetchColumn();
            if (!$cartId) {
                $pdo->prepare('INSERT INTO carts(user_id) VALUES(?)')->execute([$userId]);
                $cartId = (int)$pdo->lastInsertId();
            }
            $findProduct = $pdo->prepare('SELECT i.quantity AS stock,p.is_active FROM products p JOIN inventory i ON i.product_id=p.id WHERE p.id=?');
            $findItem = $pdo->prepare('SELECT quantity FROM cart_items WHERE cart_id=? AND product_id=?');
            $updateItem = $pdo->prepare('UPDATE cart_items SET quantity=? WHERE cart_id=? AND product_id=?');
            $insertItem = $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity) VALUES(?,?,?)');
            foreach ($guestCart as $rawId => $rawQuantity) {
                $productId = filter_var($rawId, FILTER_VALIDATE_INT);
                $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
                if (!$productId || !$quantity || $quantity < 1 || $quantity > 99) continue;
                $findProduct->execute([$productId]);
                $product = $findProduct->fetch();
                if (!$product || !(int)$product['is_active'] || (int)$product['stock'] < 1) continue;
                $findItem->execute([$cartId, $productId]);
                $existing = $findItem->fetchColumn();
                $merged = min((int)$product['stock'], $quantity + (int)($existing ?: 0));
                if ($existing !== false) $updateItem->execute([$merged, $cartId, $productId]);
                else $insertItem->execute([$cartId, $productId, min($quantity, (int)$product['stock'])]);
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
