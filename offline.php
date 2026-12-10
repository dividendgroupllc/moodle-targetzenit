<?php
// OFFLINE SAHIFA — service worker buni o'rnatishda keshlab oladi va
// internet yo'qligida navigatsiya so'roviga shuni ko'rsatadi (sw.php).
//
// LOGIN YO'Q va baza so'rovi YO'Q (ataylab): sahifa aloqasiz muhit uchun,
// imkon qadar mustaqil bo'lishi kerak. Matn uch tilda birdan — til
// aniqlashga sessiya kerak bo'lardi.

define('NO_MOODLE_COOKIES', true);
// @codingStandardsIgnoreLine
require(__DIR__ . '/../../config.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#002048">
<title>Target IS</title>
<style>
    body { margin: 0; min-height: 100dvh; display: flex; align-items: center;
        justify-content: center; background: #f3f5f4; color: #1b2420;
        font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .q { text-align: center; padding: 24px; max-width: 340px; }
    .b { width: 72px; height: 72px; border-radius: 18px; margin: 0 auto 14px; }
    h1 { font-size: 19px; margin: 0 0 6px; }
    p { color: #5f6b66; margin: 0 0 4px; font-size: 13.5px; }
    button { margin-top: 16px; background: #002048; color: #fff; border: 0;
        border-radius: 10px; padding: 12px 22px; font: inherit; font-weight: 700; }
</style>
</head>
<body>
<div class="q">
    <img class="b" src="<?php echo $CFG->wwwroot; ?>/local/targetzenit/pix/pwa/icon-192.png" alt="Target IS">
    <h1>Aloqa yo&#8217;q · Нет соединения</h1>
    <p>Internet aloqasini tekshirib, qayta urinib ko&#8217;ring.</p>
    <p>Проверьте подключение к интернету и попробуйте ещё раз.</p>
    <p>Check the internet connection and try again.</p>
    <button onclick="location.reload()">Qayta urinish · Повторить</button>
</div>
</body>
</html>
