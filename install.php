<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
session_start();
$_SESSION['install_token'] ??= bin2hex(random_bytes(32));

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['install_token'], (string)($_POST['token'] ?? ''))) {
            throw new RuntimeException('CSRF token không hợp lệ.');
        }
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("SET time_zone = '+07:00'");
        $schema = file_get_contents(__DIR__ . '/database/schema.sql');
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $pdo->exec($statement);
        }
        require_once __DIR__ . '/database/migrate-price-inventory.php';
        migrate_price_inventory($pdo);
        if (($_POST['mode'] ?? '') === 'seed') {
            require __DIR__ . '/database/seed.php';
            seed_database($pdo);
            $message = 'Cơ sở dữ liệu đã được tạo và nạp dữ liệu mẫu.';
        } elseif (($_POST['mode'] ?? '') === 'current') {
            $sqlFile = __DIR__ . '/database/data-demo.sql';
            if (!is_file($sqlFile)) throw new RuntimeException('Không tìm thấy tệp database/data-demo.sql.');
            $pdo->exec('USE pccc_longson');
            foreach (array_filter(array_map('trim', explode(';', file_get_contents($sqlFile)))) as $statement) $pdo->exec($statement);
            require_once __DIR__ . '/database/seed.php';
            seed_marketing_data($pdo);
            $message = 'Cơ sở dữ liệu đã được tạo và nạp dữ liệu hiện tại.';
        } else {
            require_once __DIR__ . '/database/seed.php';
            seed_marketing_data($pdo);
            $message = 'Đã tạo schema MySQL và thêm dữ liệu mẫu cho module Marketing.';
        }
    } catch (Throwable $exception) {
        http_response_code(500);
        $error = 'Cài đặt chưa hoàn tất. Kiểm tra MySQL đang chạy và cấu hình kết nối trong config/config.php.';
    }
}
?><!doctype html>
<html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cài đặt PCCC Long Sơn</title><body>
<main style="max-width:640px;margin:4rem auto;font:16px/1.6 Arial,sans-serif">
<h1>Cài đặt PCCC Long Sơn</h1>
<p>Chọn một nguồn dữ liệu để khởi tạo MySQL. Sao lưu cơ sở dữ liệu trước khi cài lại.</p>
<p>Nếu chọn dữ liệu demo, hệ thống sẽ nạp dữ liệu từ <code>database/data-demo.sql</code>.</p>
<?php if ($message): ?><p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<?php if ($error): ?><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['install_token'], ENT_QUOTES, 'UTF-8') ?>"><button name="mode" value="seed">Nạp dữ liệu mẫu sạch</button>
<button name="mode" value="current">Nạp dữ liệu demo</button>
<button name="mode" value="schema">Chỉ tạo schema</button></form>
</main></body></html>
