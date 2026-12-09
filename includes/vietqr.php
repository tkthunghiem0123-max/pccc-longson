<?php
declare(strict_types=1);

function create_transfer_info(array $order,array $accounts): ?array
{
    $accounts=array_values(array_filter($accounts,static fn($a)=>(int)$a['is_active']===1));
    usort($accounts,static function($a,$b): int {
        $default=(int)$b['is_default']<=>(int)$a['is_default'];
        if ($default!==0) return $default;
        $sort=(int)$a['sort_order']<=>(int)$b['sort_order'];
        return $sort!==0?$sort:((int)$a['id']<=>(int)$b['id']);
    });
    if (!$accounts) return null;
    $amount=(int)$order['total']; $content='PCCC'.(int)$order['id']; $result=[];
    foreach ($accounts as $account) {
        $bankCode=trim((string)($account['bank_code']??'')); $number=trim((string)$account['account_number']); $accountName=trim((string)$account['account_name']);
        $qrUrl=null; $fallback=null;
        if (!empty($account['qr_image'])) $qrUrl=(string)$account['qr_image'];
        elseif ($bankCode!=='') {
            $path='https://img.vietqr.io/image/'.rawurlencode($bankCode).'-'.rawurlencode($number).'-compact2';
            $query=http_build_query(['amount'=>(string)$amount,'addInfo'=>$content,'accountName'=>$accountName]);
            $qrUrl=$path.'.png?'.$query; $fallback=$path.'.svg?'.$query;
        }
        $result[]=['id'=>(int)$account['id'],'bankName'=>(string)$account['bank_name'],'bankCode'=>$bankCode,'account'=>$number,'accountName'=>$accountName,'amount'=>$amount,'content'=>$content,'qrUrl'=>$qrUrl,'qrFallbackUrl'=>$fallback,'isDemo'=>(int)$account['is_demo']===1,'isDefault'=>(int)$account['is_default']===1];
    }
    return ['accounts'=>$result,'defaultId'=>$result[0]['id'],'amount'=>$amount,'content'=>$content];
}
