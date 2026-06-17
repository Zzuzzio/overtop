<?php
$sharesDir = __DIR__ . '/shares';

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

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function renderExpiredPage()
{
    http_response_code(410);
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>Ссылка недоступна</title>';
    echo '<style>body{margin:0;font-family:Segoe UI,sans-serif;background:#111;color:#eee;display:flex;align-items:center;justify-content:center;min-height:100vh;text-align:center;padding:24px}';
    echo '.box{max-width:420px}h1{font-size:22px;margin:0 0 12px}p{color:#aaa;line-height:1.5}</style></head><body>';
    echo '<div class="box"><h1>Ссылка недоступна</h1><p>Срок действия предпросмотра истёк (24 часа). Попросите менеджера отправить новую ссылку.</p></div></body></html>';
    exit;
}

cleanupExpiredShares($sharesDir);

$id = isset($_GET['id']) ? (string) $_GET['id'] : '';
if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
    renderExpiredPage();
}

$shareDir = $sharesDir . '/' . $id;
$metaFile = $shareDir . '/meta.json';
if (!is_file($metaFile)) {
    renderExpiredPage();
}

$meta = json_decode(file_get_contents($metaFile), true);
if (!is_array($meta) || empty($meta['expires_at']) || (int) $meta['expires_at'] < time()) {
    rrmdir($shareDir);
    renderExpiredPage();
}

$format = $meta['format'] ?? '';
if (!in_array($format, ['overtop_desktop', 'overtop_mobile'], true)) {
    renderExpiredPage();
}

if (!is_file($shareDir . '/image.jpg') || !is_file($shareDir . '/video.mp4')) {
    renderExpiredPage();
}

$assetBase = '/overtop';
$shareBase = '/overtop/shares/' . $id;
$bg = $shareBase . '/image.jpg';
$vid = $shareBase . '/video.mp4';
$play = $assetBase . '/play.svg';
$soundOff = $assetBase . '/sound_off.svg';
$soundOn = $assetBase . '/sound_on.svg';
$isMobile = $format === 'overtop_mobile';

if ($isMobile) {
    $content = <<<HTML
<style>
  #main_container { width: 100%; position: relative; overflow: hidden; background: #000; }
  .banner { width: 100%; position: relative; z-index: 1; }
  .banner img { width: 100%; height: auto; display: block; }
  #videofile { display: none !important; width: 100%; position: absolute; top: 0; left: 0; z-index: 2; }
  #play_btn { display: block !important; width: 21%; height: 21%; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 3; position: absolute; cursor: pointer; }
  .icon_play { width: 100%; height: 100%; object-fit: contain; }
  #sound_btn { display: none !important; right: 5%; bottom: 5%; z-index: 10; position: absolute; cursor: pointer; }
  #sound_icon { width: 30px; height: 30px; }
</style>
<div id="main_container">
  <div class="banner">
    <a href="#" onclick="return false;">
      <img src="{$bg}" alt="">
    </a>
  </div>
  <video id="videofile" src="{$vid}" playsinline webkit-playsinline onclick="PlayPause_Toggle()"></video>
  <div id="play_btn" onclick="PlayVideo()">
    <img class="icon_play" src="{$play}" alt="">
  </div>
  <div id="sound_btn" onclick="Sound_Toggle()">
    <img id="sound_icon" src="{$soundOff}" alt="">
  </div>
</div>
HTML;

    $script = <<<JS
  function showVideoState() {
    vid.style.setProperty("display", "block", "important");
    document.getElementById("play_btn").style.setProperty("display", "none", "important");
    document.getElementById("sound_btn").style.setProperty("display", "block", "important");
    document.getElementById("sound_icon").src = "{$soundOn}";
  }
  function showBannerState() {
    vid.pause();
    vid.currentTime = 0;
    vid.style.setProperty("display", "none", "important");
    document.getElementById("play_btn").style.setProperty("display", "block", "important");
    document.getElementById("sound_btn").style.setProperty("display", "none", "important");
    document.getElementById("sound_icon").src = "{$soundOff}";
  }
  function PlayVideo() {
    vid.muted = false;
    showVideoState();
    vid.play().catch(function() {});
  }
  function PlayPause_Toggle() {
    if (vid.paused) vid.play().catch(function() {});
    else vid.pause();
  }
  function Sound_Toggle() {
    vid.muted = !vid.muted;
    document.getElementById("sound_icon").src = vid.muted ? "{$soundOff}" : "{$soundOn}";
  }
  vid.onended = showBannerState;
  showBannerState();
JS;

    $pageCss = 'body{margin:0;background:#111;min-height:100vh;display:flex;align-items:flex-start;justify-content:center;padding:40px 20px;box-sizing:border-box}';
    $pageCss .= '.share-mobile-frame{width:375px;max-width:100%;background:#000;box-shadow:0 12px 48px rgba(0,0,0,.45);overflow:hidden;border-radius:12px}';
    $pageCss .= '.share-badge{position:fixed;top:12px;right:12px;background:rgba(0,0,0,.65);color:#aaa;font:12px Segoe UI,sans-serif;padding:6px 10px;border-radius:6px}';
    $wrapperStart = '<div class="share-badge">Предпросмотр · мобайл</div><div class="share-mobile-frame">';
    $wrapperEnd = '</div>';
} else {
    $content = <<<HTML
<div id="main_container" style="width: 100%; height:500px; position:relative;">
    <div id="video_container" style="width: 850px; margin: 0 auto; height: 500px; position: relative; margin-bottom: -500px;">
        <div class="video_box" style="top:58px; width: 480px; height: 270px; position: absolute; z-index:10;">
            <div id="sound_btn" onclick="Sound_Toggle()" style="right: 12px; bottom: 12px; position: absolute; z-index: 20; cursor:pointer;">
                <img id="sound_icon" src="{$soundOff}" alt="" style="width: 26px; height: auto; display: block;">
            </div>
            <video id="videofile" muted loop src="{$vid}" style="width: 100%; height:auto; border-radius: 15px; display:block;"></video>
        </div>
    </div>
    <div id="banner" style="width: 100%; position: absolute; height: 500px; top:0; left:0; z-index:1;">
        <a href="#" onclick="return false;">
            <img class="image" src="{$bg}" style="width: auto; height: 500px; margin: 0 auto; position: absolute; left: 50% !important; transform: translate(-50%) !important; display:block;" alt="">
        </a>
    </div>
</div>
HTML;

    $script = <<<JS
  function Sound_Toggle() {
    vid.muted = !vid.muted;
    document.getElementById("sound_icon").src = vid.muted ? "{$soundOff}" : "{$soundOn}";
  }
  setTimeout(function() { vid.play().catch(function() {}); }, 1000);
JS;

    $pageCss = 'html,body{margin:0;padding:0;background:#111;overflow-x:hidden}';
    $wrapperStart = '';
    $wrapperEnd = '';
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Предпросмотр баннера</title>
<style><?php echo $pageCss; ?></style>
</head>
<body>
<?php echo $wrapperStart; ?>
<?php echo $content; ?>
<?php echo $wrapperEnd; ?>
<script>
  var vid = document.getElementById("videofile");
<?php echo $script; ?>
</script>
</body>
</html>
