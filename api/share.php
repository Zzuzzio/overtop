<?php
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

const SHARE_TTL = 86400;

$RULES = [
    'overtop_desktop' => [
        'bg' => ['w' => 2560, 'h' => 500, 'max' => 300 * 1024],
        'vid' => ['w' => 480, 'h' => 270, 'max' => 3 * 1024 * 1024],
    ],
    'overtop_mobile' => [
        'bg' => ['w' => 1280, 'h' => 720, 'max' => 300 * 1024],
        'vid' => ['w' => 1280, 'h' => 720, 'max' => 10 * 1024 * 1024],
    ],
];

$sharesDir = dirname(__DIR__) . '/shares';

function respond($ok, $data = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(array_merge(['ok' => $ok], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function rrmdir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

function cleanupExpiredShares($sharesDir)
{
    if (!is_dir($sharesDir)) {
        return;
    }
    foreach (glob($sharesDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $metaFile = $dir . '/meta.json';
        if (!is_file($metaFile)) {
            rrmdir($dir);
            continue;
        }
        $meta = json_decode(file_get_contents($metaFile), true);
        if (!is_array($meta) || empty($meta['expires_at']) || (int) $meta['expires_at'] < time()) {
            rrmdir($dir);
        }
    }
}

function uploadErrorMessage($code)
{
    switch ((int) $code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Файл слишком большой для лимита сервера (нужно увеличить upload_max_filesize)';
        case UPLOAD_ERR_PARTIAL:
            return 'Файл загружен не полностью';
        case UPLOAD_ERR_NO_FILE:
            return 'Файл не получен сервером';
        default:
            return 'Ошибка загрузки файла (код ' . (int) $code . ')';
    }
}

function validateImageUpload($file, $rules)
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return uploadErrorMessage(isset($file['error']) ? $file['error'] : -1);
    }
    if ($file['size'] > $rules['max']) {
        return 'Изображение слишком большое';
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return 'Не удалось прочитать изображение';
    }
    if ((int) $info[0] !== $rules['w'] || (int) $info[1] !== $rules['h']) {
        return 'Неверный размер изображения: ' . $info[0] . '×' . $info[1];
    }
    return null;
}

function validateVideoUpload($file, $rules)
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return uploadErrorMessage(isset($file['error']) ? $file['error'] : -1);
    }
    if ($file['size'] > $rules['max']) {
        return 'Видео слишком большое';
    }
    $head = @file_get_contents($file['tmp_name'], false, null, 0, 12);
    if ($head === false || strpos($head, 'ftyp') === false) {
        return 'Неверный формат видео (нужен MP4)';
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, ['error' => 'Метод не поддерживается'], 405);
}

cleanupExpiredShares($sharesDir);

if (!is_dir($sharesDir) && !@mkdir($sharesDir, 0775, true)) {
    respond(false, ['error' => 'Не удалось создать хранилище (проверьте права на папку shares)'], 500);
}

$format = isset($_POST['format']) ? (string) $_POST['format'] : '';
if (!isset($RULES[$format])) {
    respond(false, ['error' => 'Неизвестный формат'], 400);
}

if (empty($_FILES['bg']) || empty($_FILES['vid'])) {
    respond(false, ['error' => 'Нужны фон и видео. Возможно, превышен лимит upload_max_filesize на сервере.'], 400);
}

$bgError = validateImageUpload($_FILES['bg'], $RULES[$format]['bg']);
if ($bgError) {
    respond(false, ['error' => $bgError], 400);
}

$vidError = validateVideoUpload($_FILES['vid'], $RULES[$format]['vid']);
if ($vidError) {
    respond(false, ['error' => $vidError], 400);
}

try {
    $id = bin2hex(random_bytes(16));
} catch (Exception $e) {
    $id = bin2hex(openssl_random_pseudo_bytes(16));
}

$shareDir = $sharesDir . '/' . $id;
if (!@mkdir($shareDir, 0775, true)) {
    respond(false, ['error' => 'Не удалось сохранить предпросмотр (нет прав на запись)'], 500);
}

if (!@move_uploaded_file($_FILES['bg']['tmp_name'], $shareDir . '/image.jpg')) {
    rrmdir($shareDir);
    respond(false, ['error' => 'Не удалось сохранить изображение'], 500);
}

if (!@move_uploaded_file($_FILES['vid']['tmp_name'], $shareDir . '/video.mp4')) {
    rrmdir($shareDir);
    respond(false, ['error' => 'Не удалось сохранить видео'], 500);
}

$expiresAt = time() + SHARE_TTL;
$meta = [
    'format' => $format,
    'created_at' => time(),
    'expires_at' => $expiresAt,
];

if (@file_put_contents($shareDir . '/meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE)) === false) {
    rrmdir($shareDir);
    respond(false, ['error' => 'Не удалось сохранить метаданные'], 500);
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$url = $scheme . '://' . $host . '/overtop/preview.php?id=' . $id;

respond(true, [
    'id' => $id,
    'url' => $url,
    'expiresAt' => $expiresAt,
    'expiresAtText' => date('d.m.Y H:i', $expiresAt),
]);
