<?php
// PWA KIRISH NUQTASI (manifest start_url) — rolga mos bosh sahifaga yo'naltiradi.
//
// O'rnatilgan ilova ochilganda shu sahifa ishlaydi: kirmagan odam Moodle
// login sahifasiga boradi (keyin shu yerga qaytadi), kirgan odam esa o'z
// portaliga: o'quvchi/ota-ona → oquvchi_portal, psixolog → psixolog,
// direktor → direktor paneli, o'qituvchi → bosh.php (maket::bosh_url).
// Push bildirishnomada url bo'lmasa ham shu sahifa ochiladi (sender.php).

require(__DIR__ . '/../../config.php');

require_login();

redirect(\local_targetzenit\output\maket::bosh_url());
