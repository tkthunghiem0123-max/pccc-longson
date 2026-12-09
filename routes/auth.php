<?php
declare(strict_types=1);

function render_auth_form(string $template, array $values = [], string $error = '', int $status = 200): void
{
    http_response_code($status);
    $pageTitle = $template === 'register' ? 'Đăng ký tài khoản' : ($template === 'admin-login' ? 'Đăng nhập quản trị' : 'Đăng nhập');
    require dirname(__DIR__) . '/views/account/' . $template . '.php';
}

function handle_auth(string $method, string $path, PDO $pdo, ?array $currentUser, bool $adminSession): bool
{
    $aliases = ['/auth/register' => '/register', '/auth/login' => '/login'];
    if (isset($aliases[$path])) $path = $aliases[$path];
    $adminRoute = str_starts_with($path, '/admin/');
    if ($adminRoute !== $adminSession) return false;

    if ($method === 'GET' && $path === '/register') { render_auth_form('register'); return true; }
    if ($method === 'GET' && $path === '/login') { render_auth_form('login'); return true; }
    if ($method === 'GET' && $path === '/admin/login') {
        if ($currentUser && $currentUser['role'] === 'admin') redirect_to('/admin');
        render_auth_form('admin-login'); return true;
    }
    if ($method === 'POST' && $path === '/register') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $values = compact('name','email','phone');
        if (text_length($name) < 2) { render_auth_form('register',$values,'Vui lòng nhập họ tên (ít nhất 2 ký tự).',400); return true; }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) { render_auth_form('register',$values,'Email chưa đúng định dạng.',400); return true; }
        if (!preg_match('/^\d{10}$/',$phone)) { render_auth_form('register',$values,'Số điện thoại cần có đúng 10 chữ số.',400); return true; }
        if (strlen($password) < 6) { render_auth_form('register',$values,'Mật khẩu cần có ít nhất 6 ký tự.',400); return true; }
        try {
            $pdo->prepare('INSERT INTO users(name,email,phone,password,role) VALUES(?,?,?,?,?)')->execute([$name,$email,$phone,password_hash($password,PASSWORD_DEFAULT),'customer']);
            $userId = (int)$pdo->lastInsertId();
            attach_guest_data($pdo,$userId,(array)($_SESSION['cart'] ?? []),(array)($_SESSION['guestOrderIds'] ?? []));
            $_SESSION['cart'] = [];
            $_SESSION['guestOrderIds'] = [];
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
            set_flash('Tạo tài khoản thành công.','success');
            redirect_to('/account');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $exists=$pdo->prepare('SELECT 1 FROM users WHERE email=?'); $exists->execute([$email]);
                if ($exists->fetchColumn()) { render_auth_form('register',$values,'Email này đã được đăng ký.',400); return true; }
            }
            throw $exception;
        }
        return true;
    }
    if ($method === 'POST' && ($path === '/login' || $path === '/admin/login')) {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $template = $path === '/admin/login' ? 'admin-login' : 'login';
        $values = ['email'=>$email];
        $user = filter_var($email,FILTER_VALIDATE_EMAIL) ? fetch_user_for_login($pdo,$email) : null;
        $expectedRole = $path === '/admin/login' ? 'admin' : 'customer';
        if (!$user || $user['role'] !== $expectedRole || $password === '' || !password_verify($password,$user['password'])) {
            render_auth_form($template,$values,'Email hoặc mật khẩu không đúng',400); return true;
        }
        if ($user['status'] !== 'active') {
            $message = $expectedRole === 'admin' ? 'Tài khoản đang bị khóa. Vui lòng liên hệ quản trị hệ thống.' : 'Tài khoản đang bị khóa. Vui lòng liên hệ cửa hàng.';
            render_auth_form($template,$values,$message,400); return true;
        }
        $destination = $expectedRole === 'admin' ? '/admin' : '/account';
        if ($expectedRole === 'customer') {
            $destination = redirect_after_login($_SESSION['return_to'] ?? null);
            attach_guest_data($pdo,(int)$user['id'],(array)($_SESSION['cart'] ?? []),(array)($_SESSION['guestOrderIds'] ?? []));
        }
        $_SESSION['return_to'] = null;
        $_SESSION['cart'] = [];
        $_SESSION['guestOrderIds'] = [];
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        set_flash($expectedRole === 'admin' ? 'Đăng nhập quản trị thành công.' : 'Đăng nhập thành công.','success');
        redirect_to($destination, $expectedRole === 'admin' ? '/admin' : '/account');
        return true;
    }
    if ($method === 'POST' && $path === '/logout') {
        destroy_app_session(); redirect_to('/'); return true;
    }
    if ($method === 'POST' && $path === '/admin/logout') {
        require_admin($currentUser); destroy_app_session(); redirect_to('/admin/login'); return true;
    }
    return false;
}

function fetch_user_for_login(PDO $pdo, string $email): ?array
{
    $query = $pdo->prepare('SELECT id,password,status,role FROM users WHERE email=? LIMIT 1');
    $query->execute([$email]);
    $user = $query->fetch();
    return $user ?: null;
}
