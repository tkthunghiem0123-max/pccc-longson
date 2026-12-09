<?php
declare(strict_types=1);

function handle_account(string $method, string $path, PDO $pdo, ?array $user): bool
{
    if (!str_starts_with($path,'/account')) return false;
    require_login($user);
    if ($method === 'GET' && $path === '/account') {
        $currentUser = $user;
        $flash = get_flash();
        $error = (string)($_SESSION['form_error'] ?? ''); unset($_SESSION['form_error']);
        $query=$pdo->prepare('SELECT * FROM addresses WHERE user_id=? ORDER BY is_default DESC,id DESC');
        $query->execute([$user['id']]); $addresses=$query->fetchAll();
        $editAddress=null;
        $editId=filter_var($_GET['edit_address']??null,FILTER_VALIDATE_INT);
        if($editId&&$editId>0){$query=$pdo->prepare('SELECT * FROM addresses WHERE id=? AND user_id=?');$query->execute([$editId,$user['id']]);$editAddress=$query->fetch()?:null;}
        require dirname(__DIR__) . '/views/account/profile.php';
        return true;
    }
    if ($method === 'POST' && $path === '/account/profile') {
        $name=trim((string)($_POST['name'] ?? '')); $phone=trim((string)($_POST['phone'] ?? ''));
        if (text_length($name)<2 || !preg_match('/^\d{10}$/',$phone)) {
            $_SESSION['form_error']='Họ tên cần ít nhất 2 ký tự và số điện thoại cần đúng 10 chữ số.';
            redirect_to('/account');
        }
        $pdo->prepare('UPDATE users SET name=?,phone=? WHERE id=?')->execute([$name,$phone,$user['id']]);
        set_flash('Đã cập nhật hồ sơ.','success'); redirect_to('/account'); return true;
    }
    if ($method === 'POST' && $path === '/account/password') {
        $old=(string)($_POST['oldPassword'] ?? ''); $new=(string)($_POST['newPassword'] ?? '');
        $query=$pdo->prepare('SELECT password FROM users WHERE id=?'); $query->execute([$user['id']]); $hash=$query->fetchColumn();
        $error=!password_verify($old,(string)$hash) ? 'Mật khẩu hiện tại không đúng.' : (strlen($new)<6 ? 'Mật khẩu mới cần có ít nhất 6 ký tự.' : '');
        if ($error !== '') { $_SESSION['form_error']=$error; redirect_to('/account'); }
        $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);
        set_flash('Đã đổi mật khẩu.','success'); redirect_to('/account'); return true;
    }
    if ($method==='POST' && $path==='/account/addresses') {
        $recipient=trim(is_string($_POST['recipient']??null)?$_POST['recipient']:'');
        $phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:'');
        $address=trim(is_string($_POST['address']??null)?$_POST['address']:'');
        $makeDefault=($_POST['is_default']??'')==='1';
        if(text_length($recipient)<2||text_length($recipient)>150||!preg_match('/^\d{10}$/',$phone)||text_length($address)<8||text_length($address)>2000){set_flash('Vui lòng kiểm tra tên người nhận, số điện thoại 10 chữ số và địa chỉ.','danger');redirect_to('/account');}
        $pdo->beginTransaction();
        try {
            if($makeDefault)$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);
            $count=$pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id=? AND is_default=1');$count->execute([$user['id']]);
            $pdo->prepare('INSERT INTO addresses(user_id,recipient,phone,address,is_default) VALUES(?,?,?,?,?)')->execute([$user['id'],$recipient,$phone,$address,($makeDefault||(int)$count->fetchColumn()===0)?1:0]);
            $pdo->commit();
        } catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
        set_flash('Đã thêm địa chỉ nhận hàng.','success');redirect_to('/account');
    }
    if($method==='POST'&&preg_match('~^/account/addresses/(\d+)/(edit|delete|default)$~',$path,$match)){
        $addressId=valid_admin_id($match[1]);$action=$match[2];
        $query=$pdo->prepare('SELECT id FROM addresses WHERE id=? AND user_id=?');$query->execute([$addressId??0,$user['id']]);
        if(!$query->fetchColumn()){set_flash('Không tìm thấy địa chỉ của bạn.','danger');redirect_to('/account');}
        if($action==='edit'){
            $recipient=trim(is_string($_POST['recipient']??null)?$_POST['recipient']:'');$phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:'');$address=trim(is_string($_POST['address']??null)?$_POST['address']:'');$makeDefault=($_POST['is_default']??'')==='1';
            if(text_length($recipient)<2||text_length($recipient)>150||!preg_match('/^\d{10}$/',$phone)||text_length($address)<8||text_length($address)>2000){set_flash('Vui lòng kiểm tra tên người nhận, số điện thoại 10 chữ số và địa chỉ.','danger');redirect_to('/account?edit_address='.$addressId);}
            $pdo->beginTransaction();try{if($makeDefault)$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('UPDATE addresses SET recipient=?,phone=?,address=?,is_default=IF(?=1,1,is_default) WHERE id=? AND user_id=?')->execute([$recipient,$phone,$address,$makeDefault?1:0,$addressId,$user['id']]);$pdo->commit();}catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
            set_flash('Đã cập nhật địa chỉ.','success');
        } elseif($action==='default') {
            $pdo->beginTransaction();try{$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?')->execute([$addressId,$user['id']]);$pdo->commit();}catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
            set_flash('Đã đặt địa chỉ mặc định.','success');
        } else {
            $wasDefault=$pdo->prepare('SELECT is_default FROM addresses WHERE id=? AND user_id=?');$wasDefault->execute([$addressId,$user['id']]);$wasDefault=(int)$wasDefault->fetchColumn()===1;
            $pdo->beginTransaction();try{$pdo->prepare('DELETE FROM addresses WHERE id=? AND user_id=?')->execute([$addressId,$user['id']]);if($wasDefault){$next=$pdo->prepare('SELECT id FROM addresses WHERE user_id=? ORDER BY id DESC LIMIT 1');$next->execute([$user['id']]);$nextId=$next->fetchColumn();if($nextId)$pdo->prepare('UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?')->execute([$nextId,$user['id']]);}$pdo->commit();}catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
            set_flash('Đã xóa địa chỉ.','success');
        }
        redirect_to('/account');
    }
    return false;
}
