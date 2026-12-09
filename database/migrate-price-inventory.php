<?php
declare(strict_types=1);

function migrate_price_inventory(PDO $pdo): void
{
    $query=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products'");
    $query->execute();
    $columns=array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN),true);
    $legacyPrice=isset($columns['price'])||isset($columns['sale_price']);
    $legacyStock=isset($columns['stock']);

    $pdo->beginTransaction();
    try{
        $priceExpr=isset($columns['price'])?'p.price':'0';
        $saleExpr=isset($columns['sale_price'])?'p.sale_price':'NULL';
        $sql='INSERT INTO prices(product_id,price,sale_price) SELECT p.id,'.$priceExpr.','.$saleExpr.' FROM products p LEFT JOIN prices pr ON pr.product_id=p.id WHERE pr.id IS NULL';
        $pdo->exec($sql);
        $stockExpr=isset($columns['stock'])?'p.stock':'0';
        $pdo->exec('INSERT INTO inventory(product_id,quantity) SELECT p.id,'.$stockExpr.' FROM products p LEFT JOIN inventory i ON i.product_id=p.id WHERE i.id IS NULL');
            $pdo->commit();
    }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}

    if($legacyPrice||$legacyStock){
        $checks=$pdo->prepare("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='products' AND CONSTRAINT_TYPE='CHECK'");
        $checks->execute();
        foreach($checks->fetchAll(PDO::FETCH_COLUMN) as $constraint){
            $quoted='`'.str_replace('`','``',(string)$constraint).'`';
            $pdo->exec('ALTER TABLE products DROP CONSTRAINT '.$quoted);
        }
        $drop=[];
        foreach(['price','sale_price','stock'] as $column)if(isset($columns[$column]))$drop[]='DROP COLUMN `'.$column.'`';
        if($drop)$pdo->exec('ALTER TABLE products '.implode(', ',$drop));
    }
}

if(PHP_SAPI==='cli'&&realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){
    require_once dirname(__DIR__).'/config/db.php';
    migrate_price_inventory(db());
    fwrite(STDOUT,"Đã chuyển dữ liệu giá và tồn kho sang các bảng riêng.\n");
}
