<?php
// Подключаем секретный ключ из закрытой директории на уровень выше public_html
$secretFile = dirname(__DIR__) . '/deploy_secret.php';

if (!file_exists($secretFile)) {
    http_response_code(500);
    exit('Файл конфигурации не найден');
}

$secretKey = require $secretFile;

// Проверка доступа (поддерживает и запуск по ссылке ?key=..., и GitHub Webhook)
$providedKey = $_GET['key'] ?? '';
$hubSignature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$payload = file_get_contents('php://input');

$isValidWebhook = false;
if ($hubSignature && $payload) {
    $expectedHash = 'sha256=' . hash_hmac('sha256', $payload, $secretKey);
    $isValidWebhook = hash_equals($expectedHash, $hubSignature);
}

if ($providedKey !== $secretKey && !$isValidWebhook) {
    http_response_code(403);
    exit('Доступ запрещён');
}

// Полная прямая ссылка на ZIP-архив ветки main вашего репозитория
$repoUrl = 'https://github.com/fendyson/fendysonru';
$zipUrl = $repoUrl . '/archive/refs/heads/main.zip';
$zipFile = __DIR__ . '/update_temp.zip';
$extractDir = __DIR__ . '/update_temp_dir';

// 1. Скачиваем архив с GitHub
$ch = curl_init($zipUrl);
$fp = fopen($zipFile, 'w');
curl_setopt($ch, CURLOPT_FILE, $fp);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'PHP-Deploy-Script');
curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
fclose($fp);

if ($httpCode !== 200 || !file_exists($zipFile)) {
    @unlink($zipFile);
    http_response_code(500);
    exit("Ошибка скачивания архива с GitHub (HTTP $httpCode)");
}

// 2. Распаковываем во временную папку
$zip = new ZipArchive;
if ($zip->open($zipFile) === TRUE) {
    $zip->extractTo($extractDir);
    $zip->close();
} else {
    @unlink($zipFile);
    http_response_code(500);
    exit('Ошибка распаковки ZIP-архива');
}

// 3. Переносим файлы в корень public_html, не трогая сам deploy.php и .well-known
$sourceFolder = $extractDir . '/fendysonru-main';
function copyRecursive($src, $dst) {
    $dir = opendir($src);
    @mkdir($dst);
    while (($file = readdir($dir)) !== false) {
        if ($file === '.' || $file === '..' || $file === 'deploy.php' || $file === '.well-known') {
            continue;
        }
        $srcPath = $src . '/' . $file;
        $dstPath = $dst . '/' . $file;
        if (is_dir($srcPath)) {
            copyRecursive($srcPath, $dstPath);
        } else {
            copy($srcPath, $dstPath);
        }
    }
    closedir($dir);
}

// Удаление временных папок
function deleteRecursive($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . '/' . $item;
        is_dir($path) ? deleteRecursive($path) : unlink($path);
    }
    rmdir($dir);
}

if (is_dir($sourceFolder)) {
    copyRecursive($sourceFolder, __DIR__);
    deleteRecursive($extractDir);
    @unlink($zipFile);
    echo "Сайт успешно обновлен! (" . date('H:i:s') . ")";
} else {
    deleteRecursive($extractDir);
    @unlink($zipFile);
    http_response_code(500);
    exit('Не найдена папка fendysonru-main внутри архива');
}
