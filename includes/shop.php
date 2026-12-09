<?php
declare(strict_types=1);

function shop_common_data(PDO $pdo, ?array $user): array
{
    $settings = [];
    foreach ($pdo->query('SELECT `key`,`value` FROM settings')->fetchAll() as $row) $settings[$row['key']] = $row['value'];
    $categories = $pdo->query('SELECT id,name,slug FROM categories ORDER BY name')->fetchAll();
    $channelQuery=$pdo->prepare('SELECT id,platform,name,url,sort_order FROM social_channels WHERE is_active=1 ORDER BY sort_order,id');$channelQuery->execute();$socialChannels=$channelQuery->fetchAll();
    $cartCount = function_exists('cart_count') ? cart_count($pdo,$user) : array_sum(array_map('intval', (array)($_SESSION['cart'] ?? [])));
    return ['settings'=>$settings,'categories'=>$categories,'socialChannels'=>$socialChannels,'user'=>$user,'cartCount'=>$cartCount,'flash'=>get_flash()];
}

function render_shop(string $view, array $data, int $status = 200): void
{
    http_response_code($status);
    extract($data, EXTR_SKIP);
    require dirname(__DIR__) . '/views/shop/' . $view . '.php';
}

function shop_text_slice(string $text, int $limit): string
{
    if (function_exists('mb_substr')) return mb_substr($text, 0, $limit, 'UTF-8');
    preg_match_all('/./us', $text, $characters);
    return implode('', array_slice($characters[0] ?? [], 0, $limit));
}

function format_date_vi(?string $value): string
{
    if (!$value) return '';
    $timestamp = strtotime($value);
    return $timestamp ? date('d/m/Y', $timestamp) : '';
}

function social_channel_icon(string $platform): string
{
    return match ($platform) {
        'facebook'=>'f', 'tiktok'=>'♪', 'zalo'=>'Z', 'youtube'=>'▶', 'instagram'=>'◎', default=>'↗',
    };
}
