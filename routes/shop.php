<?php
declare(strict_types=1);

function product_query(PDO $pdo, array $filters, ?int $categoryId): array
{
    $where = ['p.is_active=1'];
    $params = [];
    if ($filters['search'] !== '') { $where[]='(p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)'; $like='%'.$filters['search'].'%'; array_push($params,$like,$like,$like); }
    if ($categoryId !== null) { $where[]='p.category_id=?'; $params[]=$categoryId; }
    if ($filters['brandId'] !== null) { $where[]='p.brand_id=?'; $params[]=$filters['brandId']; }
    if ($filters['minPrice'] !== null) { $where[]='COALESCE(pr.sale_price,pr.price)>=?'; $params[]=$filters['minPrice']; }
    if ($filters['maxPrice'] !== null) { $where[]='COALESCE(pr.sale_price,pr.price)<=?'; $params[]=$filters['maxPrice']; }
    $orderBy = match ($filters['sort']) {
        'price_asc' => 'COALESCE(pr.sale_price,pr.price) ASC',
        'price_desc' => 'COALESCE(pr.sale_price,pr.price) DESC',
        'newest' => 'p.created_at DESC,p.id DESC',
        default => 'p.is_featured DESC,p.id DESC',
    };
    $from = 'FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN brands b ON b.id=p.brand_id WHERE ' . implode(' AND ',$where);
    $count = $pdo->prepare('SELECT COUNT(*) ' . $from); $count->execute($params); $total=(int)$count->fetchColumn();
    $pageCount=max(1,(int)ceil($total/12)); $page=min($filters['page'],$pageCount); $offset=($page-1)*12;
    $query=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,iv.quantity AS stock,c.name AS category_name,b.name AS brand_name ' . $from . ' ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?');
    foreach ([...$params,12,$offset] as $index=>$value) $query->bindValue($index+1,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
    $query->execute();
    return ['products'=>$query->fetchAll(),'total'=>$total,'page'=>$page,'pageCount'=>$pageCount,'pagination'=>range(1,$pageCount)];
}

function handle_shop(string $method, string $path, PDO $pdo, ?array $user): bool
{
    if ($method==='GET' && $path==='/') {
        $common=shop_common_data($pdo,$user);
        $banners=$pdo->query('SELECT * FROM banners WHERE is_active=1 ORDER BY id LIMIT 3')->fetchAll();
        $featured=$pdo->query('SELECT p.*,pr.price,pr.sale_price,iv.quantity AS stock,c.name AS category_name,b.name AS brand_name FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN brands b ON b.id=p.brand_id WHERE p.is_active=1 ORDER BY p.is_featured DESC,p.id DESC LIMIT 8')->fetchAll();
        $articles=$pdo->query('SELECT id,title,slug,excerpt,image,created_at FROM articles WHERE is_published=1 ORDER BY id DESC LIMIT 3')->fetchAll();
        $categoryStats=$pdo->query('SELECT c.*,COUNT(p.id) AS product_count FROM categories c LEFT JOIN products p ON p.category_id=c.id AND p.is_active=1 GROUP BY c.id ORDER BY c.id LIMIT 8')->fetchAll();
        render_shop('home',$common+['banners'=>$banners,'featured'=>$featured,'articles'=>$articles,'categoryStats'=>$categoryStats,'title'=>$common['settings']['shop_name'] ?? 'PCCC Long Sơn']);
        return true;
    }

    if ($method==='GET' && ($path==='/products' || preg_match('~^/category/([a-z0-9-]+)$~i',$path,$match))) {
        $category=null;
        if ($path!=='/products') {
            $query=$pdo->prepare('SELECT * FROM categories WHERE slug=? LIMIT 1'); $query->execute([$match[1]]); $category=$query->fetch();
            if (!$category) { render_shop('not-found',shop_common_data($pdo,$user)+['title'=>'Danh mục không tồn tại']); return true; }
        }
        $rawSearch=$_GET['q'] ?? ''; $search=shop_text_slice(trim(is_string($rawSearch)?$rawSearch:''),100);
        $rawBrand=$_GET['brand'] ?? ''; $brandId=is_string($rawBrand)&&preg_match('/^[1-9]\d*$/',$rawBrand)?(int)$rawBrand:null;
        $parsePrice=static function(mixed $value): ?int { return (is_string($value)||is_int($value))&&preg_match('/^\d+$/',(string)$value)?(int)$value:null; };
        $minPrice=$parsePrice($_GET['min_price'] ?? null); $maxPrice=$parsePrice($_GET['max_price'] ?? null);
        $rawSort=$_GET['sort'] ?? ''; $sort=is_string($rawSort)&&in_array($rawSort,['price_asc','price_desc','newest'],true)?$rawSort:'featured';
        $rawPage=$_GET['page'] ?? '1'; $page=is_string($rawPage)&&preg_match('/^[1-9]\d*$/',$rawPage)?min((int)$rawPage,PHP_INT_MAX):1;
        $result=product_query($pdo,['search'=>$search,'brandId'=>$brandId,'minPrice'=>$minPrice,'maxPrice'=>$maxPrice,'sort'=>$sort,'page'=>$page],$category?(int)$category['id']:null);
        $brands=$pdo->query('SELECT id,name FROM brands ORDER BY name')->fetchAll();
        $title=$category?$category['name']:($search?'Tìm kiếm: '.$search:'Sản phẩm');
        render_shop('products',shop_common_data($pdo,$user)+$result+['brands'=>$brands,'category'=>$category,'search'=>$search,'brandId'=>$brandId,'minPrice'=>$minPrice,'maxPrice'=>$maxPrice,'sort'=>$sort,'title'=>$title]);
        return true;
    }

    if ($method==='GET' && preg_match('~^/product/([A-Za-z0-9._-]+)$~',$path,$match)) {
        $query=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,iv.quantity AS stock,c.name AS category_name,c.slug AS category_slug,b.name AS brand_name FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN brands b ON b.id=p.brand_id WHERE p.sku=? AND p.is_active=1');
        $query->execute([$match[1]]); $product=$query->fetch();
        $common=shop_common_data($pdo,$user);
        if (!$product) { render_shop('not-found',$common+['title'=>'Không tìm thấy sản phẩm']); return true; }
        $query=$pdo->prepare('SELECT image FROM product_images WHERE product_id=? ORDER BY id'); $query->execute([$product['id']]); $images=array_column($query->fetchAll(),'image');
        if ($product['image'] && !in_array($product['image'],$images,true)) array_unshift($images,$product['image']);
        $query=$pdo->prepare('SELECT p.*,pr.price,pr.sale_price,iv.quantity AS stock,b.name AS brand_name FROM products p JOIN prices pr ON pr.product_id=p.id JOIN inventory iv ON iv.product_id=p.id LEFT JOIN brands b ON b.id=p.brand_id WHERE p.category_id=? AND p.id<>? AND p.is_active=1 ORDER BY p.is_featured DESC,p.id DESC LIMIT 4');
        $query->execute([$product['category_id'],$product['id']]); $related=$query->fetchAll();
        $query=$pdo->prepare('SELECT r.rating,r.content,r.created_at,u.name FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? AND r.is_approved=1 ORDER BY r.created_at DESC LIMIT 8');
        $query->execute([$product['id']]); $reviews=$query->fetchAll();
        $average=$reviews?array_sum(array_map(static fn($review)=>(int)$review['rating'],$reviews))/count($reviews):0;
        render_shop('product-detail',$common+['product'=>$product,'images'=>$images,'related'=>$related,'reviews'=>$reviews,'average'=>$average,'title'=>$product['name']]);
        return true;
    }

    if ($method==='POST' && preg_match('~^/product/([A-Za-z0-9._-]+)/reviews$~',$path,$match)) {
        require_login($user);
        $query=$pdo->prepare('SELECT id FROM products WHERE sku=? AND is_active=1'); $query->execute([$match[1]]); $product=$query->fetch();
        if (!$product) { set_flash('Không tìm thấy sản phẩm để đánh giá.','danger'); redirect_to('/products'); }
        $rating=filter_var($_POST['rating'] ?? null,FILTER_VALIDATE_INT); $content=trim(is_string($_POST['content'] ?? null)?$_POST['content']:'');
        if ($rating===false||$rating<1||$rating>5||text_length($content)<5||text_length($content)>1000) {
            set_flash('Đánh giá cần có điểm từ 1 đến 5 và nội dung từ 5 đến 1.000 ký tự.','danger');
            redirect_to('/product/'.rawurlencode($match[1]).'#reviews');
        }
        $pdo->prepare('INSERT INTO reviews(user_id,product_id,rating,content,is_approved) VALUES(?,?,?,?,0)')->execute([$user['id'],$product['id'],$rating,$content]);
        set_flash('Đã gửi đánh giá. Nội dung sẽ hiển thị sau khi được duyệt.','success'); redirect_to('/product/'.rawurlencode($match[1]).'#reviews');
    }

    if ($method==='GET' && preg_match('~^/article/([a-z0-9-]+)$~i',$path,$match)) {
        $query=$pdo->prepare('SELECT * FROM articles WHERE slug=? AND is_published=1'); $query->execute([$match[1]]); $article=$query->fetch();
        $common=shop_common_data($pdo,$user);
        if (!$article) { render_shop('not-found',$common+['title'=>'Không tìm thấy bài viết']); return true; }
        render_shop('article',$common+['article'=>$article,'title'=>$article['title']]); return true;
    }
    return false;
}
