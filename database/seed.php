<?php
declare(strict_types=1);


function seed_marketing_data(PDO $pdo): void
{
    $channels = [
        ['facebook','Facebook','https://www.facebook.com/pccclongson.demo',1,0],
        ['tiktok','TikTok','https://www.tiktok.com/@pccclongson.demo',1,1],
        ['zalo','Zalo','https://zalo.me/0389365114',1,2],
        ['youtube','YouTube','https://www.youtube.com/@pccclongson.demo',1,3],
    ];
    $channelExists=$pdo->prepare('SELECT id FROM social_channels WHERE platform=? AND name=? LIMIT 1');
    $insertChannel=$pdo->prepare('INSERT INTO social_channels(platform,name,url,is_active,sort_order) VALUES(?,?,?,?,?)');
    foreach($channels as [$platform,$name,$url,$active,$sort]){$channelExists->execute([$platform,$name]);if(!$channelExists->fetchColumn())$insertChannel->execute([$platform,$name,$url,$active,$sort]);}
    $faqs = [
        ['xin chào,chào shop,hello,hi','Chào bạn! PCCC Long Sơn có thể hỗ trợ bạn chọn thiết bị và giải đáp thông tin sản phẩm.'],
        ['giá,báo giá,bao nhiêu tiền,giá bán','Bạn có thể xem giá sản phẩm và gửi yêu cầu báo giá tại trang '.BASE_URL.'/quote.'],
        ['bình chữa cháy,bình cứu hỏa,bình chữa cháy nào','Cửa hàng có các loại bình bột ABC và bình khí CO₂. Bạn có thể xem sản phẩm tại '.BASE_URL.'/products.'],
        ['đèn exit,đèn sự cố,đèn thoát hiểm','Đèn exit và đèn sự cố giúp chỉ dẫn lối thoát nạn khi mất điện. Hãy liên hệ cửa hàng để được tư vấn mẫu phù hợp.'],
        ['chuông báo cháy,đầu báo cháy,báo cháy','Chuông và đầu báo cháy cần phù hợp với hệ thống báo cháy tại công trình. Bạn có thể gửi yêu cầu tư vấn ở '.BASE_URL.'/quote.'],
        ['bảo hành,bảo hành bao lâu','Thông tin điều kiện bảo hành được đăng tại '.BASE_URL.'/policy/warranty.'],
        ['đổi trả,trả hàng,đổi hàng','Bạn có thể xem điều kiện đổi trả tại '.BASE_URL.'/policy/returns.'],
        ['cách mua,đặt hàng,mua hàng','Hướng dẫn đặt hàng có tại '.BASE_URL.'/policy/how-to-buy. Bạn cũng có thể thêm sản phẩm vào giỏ và đặt hàng trực tiếp.'],
        ['giờ làm việc,hotline,số điện thoại,địa chỉ,cửa hàng','Cửa hàng PCCC Long Sơn hỗ trợ tư vấn qua hotline 0389365114. Địa chỉ: TDP1, Phường Thiên Hương, TP Hải Phòng.'],
    ];
    $faqExists=$pdo->prepare('SELECT id FROM chatbot_faqs WHERE keywords=? LIMIT 1');
    $insertFaq=$pdo->prepare('INSERT INTO chatbot_faqs(keywords,answer,is_active) VALUES(?,?,1)');
    foreach($faqs as [$keywords,$answer]){$faqExists->execute([$keywords]);if(!$faqExists->fetchColumn())$insertFaq->execute([$keywords,$answer]);}
}

function seed_database(PDO $pdo): void
{
    $pdo->exec('USE pccc_longson');
    $pdo->beginTransaction();
    try {
        $categories = [
            ['Bình chữa cháy','binh-chua-chay'], ['Đầu báo cháy','dau-bao-chay'], ['Tủ trung tâm báo cháy','tu-trung-tam'],
            ['Vòi và lăng chữa cháy','voi-lang-chua-chay'], ['Họng nước vách tường','hong-nuoc-vach-tuong'],
            ['Máy bơm chữa cháy','may-bom-chua-chay'], ['Đèn exit và đèn sự cố','den-exit-su-co'],
            ['Biển báo PCCC','bien-bao-pccc'], ['Quần áo và mặt nạ','quan-ao-mat-na'], ['Chuông và còi báo cháy','chuong-coi-bao-chay'],
        ];
        $insert = $pdo->prepare('INSERT IGNORE INTO categories(name,slug) VALUES(?,?)');
        foreach ($categories as $row) $insert->execute($row);
        $brands = ['Bộ Quốc Phòng','Sông Hồng','Quang Phúc','Safety','VinaFoam'];
        $insert = $pdo->prepare('INSERT IGNORE INTO brands(name) VALUES(?)');
        foreach ($brands as $brand) $insert->execute([$brand]);

        seed_marketing_data($pdo);

        $users = [
            ['Quản trị viên','admin@pccc.vn','0389365114','Admin@123','admin'],
            ['Khách hàng 1','khach1@gmail.com','0901234567','123456','customer'],
            ['Khách hàng 2','khach2@gmail.com','0912345678','123456','customer'],
        ];
        $insert = $pdo->prepare('INSERT IGNORE INTO users(name,email,phone,password,role) VALUES(?,?,?,?,?)');
        foreach ($users as [$name,$email,$phone,$password,$role]) $insert->execute([$name,$email,$phone,password_hash($password,PASSWORD_DEFAULT),$role]);

        $categoryIds = $pdo->query('SELECT slug,id FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
        $brandIds = $pdo->query('SELECT name,id FROM brands')->fetchAll(PDO::FETCH_KEY_PAIR);
        $products = [
            ['Bình chữa cháy bột ABC MFZ4 4kg','MFZ4-ABC',0,0,480000,'Bột ABC, dung tích 4kg'],
            ['Bình chữa cháy bột ABC MFZ8 8kg','MFZ8-ABC',0,1,760000,'Bột ABC, dung tích 8kg'],
            ['Bình chữa cháy CO2 MT3 3kg','MT3-CO2',0,2,890000,'Khí CO2, khối lượng nạp 3kg'],
            ['Bình chữa cháy CO2 MT5 5kg','MT5-CO2',0,1,1250000,'Khí CO2, khối lượng nạp 5kg'],
            ['Bình chữa cháy bột ABC xe đẩy 35kg','MFTZ35-ABC',0,0,5800000,'Bình xe đẩy 35kg'],
            ['Đầu báo khói quang điện YDS','YDS-SMOKE',1,3,385000,'Nguồn 24VDC, độ nhạy cao'],
            ['Đầu báo nhiệt cố định 70°C','YDS-HEAT70',1,3,320000,'Ngưỡng báo 70°C'],
            ['Đầu báo khói độc lập pin 9V','SD-09',1,3,260000,'Cảm biến quang, còi tích hợp'],
            ['Đầu báo gas gia đình GD-01','GD-01',1,3,540000,'Phát hiện LPG và khí thiên nhiên'],
            ['Đầu báo khói địa chỉ HCP-100','HCP-100',1,3,1450000,'Loại địa chỉ, kết nối loop'],
            ['Tủ trung tâm báo cháy 5 kênh','FACP-5Z',2,3,3250000,'5 zone thường'],
            ['Tủ trung tâm báo cháy 10 kênh','FACP-10Z',2,3,5900000,'10 zone thường'],
            ['Tủ báo cháy địa chỉ 1 loop','FACP-1L',2,3,14500000,'Hỗ trợ thiết bị địa chỉ'],
            ['Module giám sát đầu vào','MIO-01',2,3,1250000,'Module địa chỉ giám sát tín hiệu'],
            ['Bộ nguồn phụ trợ 24V 5A','PSU-24V5A',2,3,1850000,'Nguồn ra 24VDC'],
            ['Vòi chữa cháy D50 dài 20m','HOSE-D50-20',3,2,780000,'Đường kính 50mm, dài 20m'],
            ['Vòi chữa cháy D65 dài 20m','HOSE-D65-20',3,2,980000,'Đường kính 65mm, dài 20m'],
            ['Lăng phun chữa cháy D50','NOZZLE-D50',3,2,340000,'Hợp kim nhôm, đầu nối D50'],
            ['Lăng phun đa năng D65','NOZZLE-D65',3,2,590000,'Điều chỉnh tia nước và tia màn'],
            ['Khớp nối vòi chữa cháy D50','COUPLING-D50',3,2,185000,'Hợp kim nhôm, khớp nối nhanh'],
            ['Họng tiếp nước chữa cháy ngoài nhà','INLET-2WAY',4,2,2850000,'Hai cửa tiếp nước D65'],
            ['Van góc chữa cháy D50','ANGLE-VALVE-50',4,1,760000,'Van góc 90 độ'],
            ['Tủ chữa cháy vách tường 600x500','CABINET-6050',4,0,1650000,'Tôn sơn tĩnh điện'],
            ['Cuộn vòi trong tủ D50','REEL-D50',4,2,2450000,'Cuộn vòi bán cứng'],
            ['Van báo động ướt DN100','ALARM-VALVE100',4,2,12800000,'Van hệ sprinkler DN100'],
            ['Máy bơm chữa cháy diesel 30kW','PUMP-D30',5,0,68500000,'Động cơ diesel 30kW'],
            ['Máy bơm chữa cháy điện 22kW','PUMP-E22',5,0,42800000,'Động cơ điện 22kW'],
            ['Bơm bù áp trục đứng 2.2kW','JOCKEY-22',5,0,12800000,'Công suất 2.2kW'],
            ['Đèn exit 2 mặt chỉ hướng','EXIT-2FACE',6,3,420000,'LED, pin dự phòng 2 giờ'],
            ['Đèn sự cố 2 bóng LED','EMERGENCY-2L',6,3,385000,'Pin sạc tự động'],
            ['Mặt nạ phòng độc lọc độc đa năng','MASK-FILTER',8,1,680000,'Mặt nạ silicone, phin lọc thay thế'],
        ];
        $insert = $pdo->prepare('INSERT IGNORE INTO products(category_id,brand_id,name,sku,description,specifications,origin,image,is_featured) VALUES(?,?,?,?,?,?,?,?,?)');
        $insertPrice=$pdo->prepare('INSERT IGNORE INTO prices(product_id,price,sale_price) VALUES(?,?,NULL)');
        $insertInventory=$pdo->prepare('INSERT IGNORE INTO inventory(product_id,quantity) VALUES(?,12)');
        $findProduct=$pdo->prepare('SELECT id FROM products WHERE sku=?');
        foreach ($products as [$name,$sku,$cat,$brand,$price,$spec]) {
            $insert->execute([$categoryIds[$categories[$cat][1]],$brandIds[$brands[$brand]],$name,$sku,
                $name . ' chính hãng, phù hợp trang bị an toàn PCCC cho gia đình và cơ sở kinh doanh.',$spec,
                'Việt Nam / nhập khẩu','https://placehold.co/600x600?text=' . rawurlencode($sku),$cat === 0 ? 1 : 0]);
            $findProduct->execute([$sku]);$productId=(int)$findProduct->fetchColumn();
            $insertPrice->execute([$productId,$price]);$insertInventory->execute([$productId]);
        }

        $coupons = [['WELCOME5','percent',5,300000,500],['PCCC10','percent',10,1000000,200],['GIAM50K','fixed',50000,500000,300],['NHAXUONG','percent',8,5000000,100],['FREESHIP','fixed',30000,300000,1000]];
        $insert = $pdo->prepare("INSERT IGNORE INTO coupons(code,discount_type,value,min_order,expires_at,usage_limit) VALUES(?,?,?,?, '2027-12-31',?)");
        foreach ($coupons as $row) $insert->execute($row);
        $titles = ['Cách chọn bình chữa cháy phù hợp cho gia đình','Hướng dẫn kiểm tra bình chữa cháy định kỳ','Quy tắc an toàn PCCC tại cửa hàng','Cách sử dụng bình chữa cháy bột ABC','Phân biệt bình chữa cháy bột và khí CO2','Lối thoát nạn an toàn khi có hỏa hoạn','Những lưu ý khi lắp đặt đầu báo khói','Bảo dưỡng thiết bị PCCC tại nhà xưởng'];
        $insert = $pdo->prepare('INSERT IGNORE INTO articles(title,slug,excerpt,content,image,is_published) VALUES(?,?,?,?,?,1)');
        foreach ($titles as $index => $title) $insert->execute([$title,'kien-thuc-pccc-' . ($index+1),'Kiến thức cơ bản giúp bạn chủ động hơn trong công tác phòng cháy chữa cháy.',$title . '. Hãy đọc kỹ hướng dẫn của nhà sản xuất, kiểm tra thiết bị định kỳ và liên hệ đơn vị chuyên môn khi cần tư vấn.','https://placehold.co/900x500?text=Kien+thuc+PCCC+' . ($index+1)]);
        $insert = $pdo->prepare('INSERT INTO banners(title,subtitle,image,link) SELECT ?,?,?,? WHERE NOT EXISTS(SELECT 1 FROM banners WHERE title=?)');
        foreach ([['Thiết bị PCCC chính hãng','An tâm cho gia đình và doanh nghiệp','banner-pccc-1'],['Giải pháp an toàn toàn diện','Tư vấn thiết bị phù hợp nhu cầu','banner-pccc-2'],['Ưu đãi thiết bị chữa cháy','Hỗ trợ mua lẻ và mua số lượng lớn','banner-pccc-3']] as [$title,$subtitle,$key]) $insert->execute([$title,$subtitle,'https://placehold.co/1400x480?text='.$key,'/products',$title]);
        $settings = [['shop_name','PCCC Long Sơn'],['slogan','Bảo vệ tài sản - Giữ an toàn cuộc sống'],['logo',''],['hotline','0389365114'],['email','pccclongsonhp@gmail.com'],['address','TDP1, Phường Thiên Hương, TP Hải Phòng']];
        $insert = $pdo->prepare('INSERT IGNORE INTO settings(`key`,`value`) VALUES(?,?)');
        foreach ($settings as $row) $insert->execute($row);
        $insert = $pdo->prepare('INSERT IGNORE INTO bank_accounts(bank_name,bank_code,account_number,account_name,is_active,is_default,is_demo) VALUES(?,?,?,?,1,1,1)');
        $insert->execute(['Vietcombank','VCB','0123456789','PCCC LONG SON']);

        if ((int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0) {
            $customerIds = $pdo->query("SELECT id FROM users WHERE role='customer' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
            $productRows = $pdo->query('SELECT p.id,p.name,p.sku,p.image,pr.price FROM products p JOIN prices pr ON pr.product_id=p.id ORDER BY p.id LIMIT 31')->fetchAll();
            $statuses = ['pending','confirmed','shipping','completed','completed','cancelled','pending','confirmed','shipping','completed'];
            $order = $pdo->prepare('INSERT INTO orders(user_id,customer_name,phone,address,note,payment_method,status,subtotal,total) VALUES(?,?,?,?,?,?,?,?,?)');
            $item = $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,product_sku,product_image,price,quantity) VALUES(?,?,?,?,?,?,?)');
            for ($i=0;$i<10;$i++) {
                $product = $productRows[$i]; $qty = ($i % 3)+1; $subtotal = (int)$product['price']*$qty;
                $order->execute([$customerIds[$i%count($customerIds)],'Khách mẫu '.($i+1),'09012345'.str_pad((string)$i,2,'0',STR_PAD_LEFT),'TDP1, Phường Thiên Hương, TP Hải Phòng','Đơn hàng dữ liệu mẫu',$i%2?'transfer':'cod',$statuses[$i],$subtotal,$subtotal]);
                $item->execute([(int)$pdo->lastInsertId(),$product['id'],$product['name'],$product['sku'],$product['image'],$product['price'],$qty]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
