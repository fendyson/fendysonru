<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$channel = 'fendysonstream';
$cacheFile = __DIR__ . '/tg_cache.json';
$cacheTime = 600; // Кэш на 10 минут (600 секунд), чтобы сайт грузился мгновенно

// Если есть свежий кэш — отдаем сразу из него
if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
    echo file_get_contents($cacheFile);
    exit;
}

// Загружаем публичную страницу канала Telegram
$url = 'https://t.me' . '/s/' . $channel;
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 8);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
$html = curl_exec($ch);
curl_close($ch);

$posts = [];

if ($html) {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();

    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query("//div[contains(@class, 'tgme_widget_message_wrap')]");

    $allMessages = [];
    foreach ($nodes as $node) {
        $textNode = $xpath->query(".//div[contains(@class, 'tgme_widget_message_text')]", $node)->item(0);
        $linkNode = $xpath->query(".//a[contains(@class, 'tgme_widget_message_date')]", $node)->item(0);
        $timeNode = $xpath->query(".//time", $node)->item(0);

        if ($textNode && $linkNode) {
            $text = trim($textNode->textContent);
            if ($text !== '') {
                $allMessages[] = [
                    'text' => $text,
                    'link' => $linkNode->getAttribute('href'),
                    'date' => $timeNode ? $timeNode->getAttribute('datetime') : ''
                ];
            }
        }
    }

    // Берем 3 последних поста в обратном порядке (сначала самые свежие)
    $posts = array_slice(array_reverse($allMessages), 0, 3);
}

$result = json_encode($posts, JSON_UNESCAPED_UNICODE);

// Сохраняем в кэш, если посты успешно получены
if (!empty($posts)) {
    file_put_contents($cacheFile, $result);
}

echo $result;
