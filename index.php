<?php
declare(strict_types=1);
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/routes/auth.php';
require_once __DIR__ . '/routes/account.php';
require_once __DIR__ . '/includes/shop.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/inventory.php';
require_once __DIR__ . '/includes/vietqr.php';
require_once __DIR__ . '/routes/shop.php';
require_once __DIR__ . '/routes/extras.php';
require_once __DIR__ . '/routes/cart.php';
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/routes/admin.php';

header('Content-Type: text/html; charset=utf-8');
$requestPath = app_path(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)));
$requestPath = '/' . trim($requestPath, '/');
if ($requestPath === '//') $requestPath = '/';
$adminSession = $requestPath === '/admin' || str_starts_with($requestPath, '/admin/');
start_app_session($adminSession);
if (str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')),'application/json') && ($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
    $json=json_decode((string)file_get_contents('php://input'),true);
    if (is_array($json)) $_POST=$json;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') verify_csrf();

try {
    $pdo = db();
} catch (Throwable $exception) {
    http_response_code(503);
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>Chưa cài đặt</title><h1>Cơ sở dữ liệu chưa sẵn sàng</h1><p>Hãy khởi tạo MySQL tại <a href="' . e(url('/install.php')) . '">trang cài đặt</a>.</p></html>';
    exit;
}
$currentUser = load_current_user($pdo, $adminSession);

try {
    if (handle_auth($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestPath, $pdo, $currentUser, $adminSession)) exit;
    if ($adminSession && handle_admin($_SERVER['REQUEST_METHOD'] ?? 'GET',$requestPath,$pdo,$currentUser)) exit;
    if (!$adminSession && handle_account($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestPath, $pdo, $currentUser)) exit;
    if (!$adminSession && handle_shop($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestPath, $pdo, $currentUser)) exit;
    if (!$adminSession && handle_extras($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestPath, $pdo, $currentUser)) exit;
    if (!$adminSession && handle_cart_routes($_SERVER['REQUEST_METHOD'] ?? 'GET',$requestPath,$pdo,$currentUser)) exit;
} catch (Throwable $exception) {
    error_log('PCCC application request failed.');
    try {
        render_shop('server-error',['settings'=>['shop_name'=>'PCCC Long Sơn'],'categories'=>[],'user'=>$currentUser,'cartCount'=>0,'flash'=>null,'title'=>'Có lỗi xảy ra'],500);
    } catch (Throwable $ignored) {
        http_response_code(500);
        echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>Có lỗi xảy ra</title><h1>Có lỗi xảy ra</h1><p>Vui lòng thử lại sau.</p></html>';
    }
    exit;
}

if ($adminSession && str_starts_with($requestPath, '/admin') && $requestPath !== '/admin/login') require_admin($currentUser);
render_shop('not-found',shop_common_data($pdo,$currentUser)+['title'=>'Không tìm thấy trang'],404);
