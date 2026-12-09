<?php
declare(strict_types=1);

function chatbot_json_response(array $payload,int $status=200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
    exit;
}

function chatbot_normalize(string $text): string
{
    return trim(mb_strtolower($text,'UTF-8'));
}

function handle_extras(string $method,string $path,PDO $pdo,?array $user): bool
{
    if($method==='GET'&&preg_match('~^/go/channel/(\d+)$~',$path,$m)){
        $id=valid_admin_id($m[1]);
        $query=$pdo->prepare('SELECT url FROM social_channels WHERE id=? AND is_active=1');$query->execute([$id??0]);$target=$query->fetchColumn();
        if(is_string($target)&&filter_var($target,FILTER_VALIDATE_URL)&&preg_match('~^https?://~i',$target)){
            $pdo->prepare('UPDATE social_channels SET click_count=click_count+1 WHERE id=?')->execute([$id]);
            header('Location: '.$target,true,302);exit;
        }
        http_response_code(404);return true;
    }
    if($method==='POST'&&$path==='/chatbot/message'){
        $message=trim(is_string($_POST['message']??null)?$_POST['message']:'');
        if(text_length($message)<1||text_length($message)>500)chatbot_json_response(['reply'=>'Vui lòng nhập câu hỏi từ 1 đến 500 ký tự.','found'=>false],400);
        $sessionId=session_id();
        $rate=$pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE session_id=? AND sender='customer' AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)");$rate->execute([$sessionId]);
        if((int)$rate->fetchColumn()>=30)chatbot_json_response(['reply'=>'Bạn gửi hơi nhanh. Vui lòng đợi một chút rồi thử lại nhé.','found'=>false],429);
        $userId=$user?(int)$user['id']:null;
        $normalized=chatbot_normalize($message);$plain=remove_vietnamese_accents($normalized);$bestFaq=null;$bestMatches=0;
        $faqQuery=$pdo->prepare('SELECT f.keywords,f.answer,p.name AS product_name,p.sku AS product_sku FROM chatbot_faqs f LEFT JOIN products p ON p.id=f.product_id WHERE f.is_active=1 ORDER BY f.id');$faqQuery->execute();
        foreach($faqQuery->fetchAll() as $faq){
            $matches=0;
            foreach(explode(',',$faq['keywords']) as $keyword){
                $keyword=chatbot_normalize(trim($keyword));if($keyword==='')continue;
                if(mb_strpos($normalized,$keyword,0,'UTF-8')!==false||mb_strpos($plain,remove_vietnamese_accents($keyword),0,'UTF-8')!==false)$matches++;
            }
            if($matches>$bestMatches){$bestMatches=$matches;$bestFaq=$faq;}
        }
        $found=$bestFaq!==null;
        $reply=$found?$bestFaq['answer']:'Mình chưa hiểu câu hỏi, bạn để lại số điện thoại để nhân viên liên hệ nhé';
        if($found&&!empty($bestFaq['product_sku']))$reply.="\n\nSản phẩm liên quan: ".$bestFaq['product_name'].' — /product/'.rawurlencode($bestFaq['product_sku']);
        $save=$pdo->prepare('INSERT INTO chat_messages(session_id,user_id,sender,message) VALUES(?,?,?,?)');
        $save->execute([$sessionId,$userId,'customer',$message]);$save->execute([$sessionId,$userId,'bot',$reply]);
        chatbot_json_response(['reply'=>$reply,'found'=>$found]);
    }
    if($method==='POST'&&$path==='/chatbot/leave-contact'){
        $name=trim(is_string($_POST['name']??null)?$_POST['name']:'');$phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:'');
        if(text_length($name)<2||text_length($name)>150||!preg_match('/^\d{10}$/',$phone))chatbot_json_response(['success'=>false,'message'=>'Vui lòng nhập tên hợp lệ và số điện thoại gồm đúng 10 chữ số.'],400);
        $pdo->prepare('INSERT INTO contacts(name,phone,subject,message) VALUES(?,?,?,?)')->execute([$name,$phone,'Khách để lại SĐT từ chatbot','Khách hàng đề nghị nhân viên liên hệ lại qua chatbot.']);
        chatbot_json_response(['success'=>true,'message'=>'Đã gửi thông tin. Nhân viên sẽ liên hệ bạn sớm nhất có thể.']);
    }
    if ($path==='/quote' && $method==='GET') {
        render_shop('quote',shop_common_data($pdo,$user)+['title'=>'Yêu cầu báo giá','values'=>[],'error'=>'']); return true;
    }
    if ($path==='/quote' && $method==='POST') {
        $name=trim(is_string($_POST['name']??null)?$_POST['name']:''); $phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:'');
        $interest=trim(is_string($_POST['product_interest']??null)?$_POST['product_interest']:''); $note=trim(is_string($_POST['note']??null)?$_POST['note']:'');
        $rawQuantity=$_POST['quantity']??''; $quantity=is_string($rawQuantity)&&preg_match('/^\d+$/',$rawQuantity)?(int)$rawQuantity:0;
        $values=['name'=>$name,'phone'=>$phone,'product_interest'=>$interest,'note'=>$note,'quantity'=>$quantity];
        if (text_length($name)<2||!preg_match('/^\d{10}$/',$phone)||$quantity<1||$quantity>100000||text_length($interest)<2||text_length($note)>2000) {
            render_shop('quote',shop_common_data($pdo,$user)+['title'=>'Yêu cầu báo giá','values'=>$values,'error'=>'Vui lòng nhập tên, số điện thoại 10 số, sản phẩm cần báo giá và số lượng hợp lệ.'],400); return true;
        }
        $pdo->prepare('INSERT INTO quote_requests(name,phone,product_interest,quantity,note) VALUES(?,?,?,?,?)')->execute([$name,$phone,$interest,$quantity,$note]);
        set_flash('Đã gửi yêu cầu báo giá. Cửa hàng sẽ liên hệ lại với bạn.','success'); redirect_to('/quote');
    }
    if ($path==='/contact' && $method==='GET') {
        render_shop('contact',shop_common_data($pdo,$user)+['title'=>'Liên hệ','values'=>[],'error'=>'']); return true;
    }
    if ($path==='/contact' && $method==='POST') {
        $name=trim(is_string($_POST['name']??null)?$_POST['name']:''); $email=strtolower(trim(is_string($_POST['email']??null)?$_POST['email']:''));
        $phone=trim(is_string($_POST['phone']??null)?$_POST['phone']:''); $subject=trim(is_string($_POST['subject']??null)?$_POST['subject']:'');
        $message=trim(is_string($_POST['message']??null)?$_POST['message']:''); $values=compact('name','email','phone','subject','message');
        if (text_length($name)<2||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||($phone!==''&&!preg_match('/^\d{10}$/',$phone))||text_length($subject)<3||text_length($message)<10||text_length($message)>3000) {
            render_shop('contact',shop_common_data($pdo,$user)+['title'=>'Liên hệ','values'=>$values,'error'=>'Vui lòng kiểm tra họ tên, email, số điện thoại (nếu có), tiêu đề và nội dung.'],400); return true;
        }
        $pdo->prepare('INSERT INTO contacts(name,email,phone,subject,message) VALUES(?,?,?,?,?)')->execute([$name,$email?:null,$phone?:null,$subject,$message]);
        set_flash('Đã gửi lời nhắn đến cửa hàng. Chúng tôi sẽ sớm phản hồi.','success'); redirect_to('/contact');
    }

    $policies=[
        '/about'=>['title'=>'Giới thiệu','eyebrow'=>'VỀ PCCC LONG SƠN','heading'=>'Đồng hành cùng bạn xây dựng môi trường an toàn','paragraphs'=>['PCCC Long Sơn cung cấp thiết bị phòng cháy chữa cháy cho hộ gia đình, cửa hàng, nhà xưởng và tòa nhà.','Chúng tôi tập trung tư vấn thiết bị phù hợp nhu cầu, cung cấp thông tin rõ ràng và hỗ trợ khách hàng trong quá trình lựa chọn, sử dụng và bảo quản.']],
        '/policy/warranty'=>['title'=>'Chính sách bảo hành','eyebrow'=>'CHÍNH SÁCH','heading'=>'Chính sách bảo hành thiết bị','paragraphs'=>['Thời hạn và điều kiện bảo hành phụ thuộc vào từng dòng sản phẩm và thông tin của nhà sản xuất. Khách hàng vui lòng giữ hóa đơn hoặc thông tin đơn hàng để được hỗ trợ.','Thiết bị cần được sử dụng, lắp đặt và bảo quản đúng hướng dẫn. Hư hỏng do sử dụng sai mục đích, tự ý tháo sửa hoặc hao mòn tự nhiên có thể không thuộc phạm vi bảo hành.','Để được hướng dẫn bảo hành, vui lòng liên hệ hotline hoặc gửi yêu cầu tại trang Liên hệ.']],
        '/policy/returns'=>['title'=>'Chính sách đổi trả','eyebrow'=>'CHÍNH SÁCH','heading'=>'Hướng dẫn đổi trả sản phẩm','paragraphs'=>['Khách hàng vui lòng kiểm tra hàng hóa khi nhận. Nếu sản phẩm giao sai hoặc có lỗi vận chuyển, hãy liên hệ cửa hàng sớm và cung cấp mã đơn cùng hình ảnh tình trạng sản phẩm.','Sản phẩm đổi trả cần còn đầy đủ phụ kiện, tem nhãn và giấy tờ đi kèm. Việc xử lý cụ thể được xác nhận theo tình trạng hàng hóa và chính sách của nhà sản xuất.','Một số thiết bị đã lắp đặt, nạp lại hoặc qua sử dụng có thể không đủ điều kiện đổi trả.']],
        '/policy/how-to-buy'=>['title'=>'Hướng dẫn mua hàng','eyebrow'=>'HỖ TRỢ MUA HÀNG','heading'=>'Các bước đặt thiết bị PCCC','paragraphs'=>['1. Tìm thiết bị theo tên hoặc chọn danh mục phù hợp. Đọc thông số kỹ thuật và kiểm tra tình trạng hàng.','2. Thêm sản phẩm vào giỏ, cập nhật số lượng và nhập thông tin nhận hàng. Khách mua số lượng lớn có thể gửi yêu cầu báo giá.','3. Chọn COD hoặc chuyển khoản, sau đó chờ cửa hàng xác nhận đơn và thông tin giao hàng.','4. Khi nhận hàng, vui lòng kiểm tra số lượng và tình trạng sản phẩm. Liên hệ cửa hàng nếu cần hướng dẫn sử dụng hoặc bảo hành.']],
    ];
    if ($method==='GET' && isset($policies[$path])) { render_shop('static-page',shop_common_data($pdo,$user)+$policies[$path]); return true; }
    return false;
}
