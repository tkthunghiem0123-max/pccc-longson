<?php
declare(strict_types=1);

function change_inventory(PDO $pdo,int $productId,int $delta,?int $changedBy): bool
{
    if($delta===0)return true;
    if(!$pdo->inTransaction())throw new LogicException('Inventory changes must run inside a transaction.');
    if($delta<0){$query=$pdo->prepare('UPDATE inventory SET quantity=quantity+? WHERE product_id=? AND quantity>=?');$query->execute([$delta,$productId,-$delta]);}
    else{$query=$pdo->prepare('UPDATE inventory SET quantity=quantity+? WHERE product_id=?');$query->execute([$delta,$productId]);}
    if($query->rowCount()!==1)return false;
    $query=$pdo->prepare('SELECT id FROM inventory WHERE product_id=?');$query->execute([$productId]);$inventoryId=$query->fetchColumn();
    if(!$inventoryId)return false;
    $pdo->prepare('INSERT INTO stock_history(inventory_id,changed_by,quantity_change) VALUES(?,?,?)')->execute([$inventoryId,$changedBy,$delta]);
    return true;
}
