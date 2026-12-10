# PWA + MOBIL QOBIQ ARXITEKTURASI

*2026-12-10. Maqsad: maktab tizimi (Moodle + local_targetzenit) har qanday
telefonda **link orqali** ochiladi, ekranga to'liq moslashadi, bosh ekranga
ilova kabi o'rnatiladi va push bildirishnoma oladi. APK YO'Q — do'konlarsiz.
iOS va Android'da bitta kod, bitta ko'rinish.*

Dizayn maketi (tasdiqlash uchun): artifact havolasi suhbatda beriladi.

---

## 0. Qaror va asos

**Yechim — PWA (Progressive Web App).** Sabablari:

1. Server tomoni allaqachon tayyor: `message_tzpush` (RFC 8291/8292 Web Push,
   VAPID, obunalar jadvali, `subscribe/unsubscribe/get_config` WS, sender,
   adhoc task, admin test sahifasi). Yetishmayotgani FAQAT brauzer qatlami.
2. Barcha hodisalar (`classes/bildirishnoma.php`: baho, imtihon, murojaat,
   turniket, e'lon) allaqachon Moodle bildirishnomasi bo'lib oqadi —
   processor ulanishi bilan hammasi telefonga avtomatik boradi, modullarni
   qayta yozish KERAK EMAS.
3. Keyinchalik APK kerak bo'lsa, PWA ustiga TWA/Capacitor o'raladi — bu ish
   bekor ketmaydi.

**Ikki mustaqil ish oqimi** (parallel yuritiladi, bir-biriga bog'lanmaydi):

- **A: Mobil qobiq** — telefon uchun ko'rinish (pastki navigatsiya, kompakt
  top-bar, kontent qoidalari). PWA'siz ham qiymatli: oddiy brauzerda ham
  telefonda ishlash qulaylashadi.
- **B: PWA qatlami** — manifest, service worker, o'rnatish, push obunasi.

---

## A. MOBIL QOBIQ (dizayn qatlami)

### A1. Tamoyil: bitta sahifa, ikki rejim

Alohida "mobil sayt" YO'Q. O'sha PHP sahifalar, o'sha ma'lumot — faqat CSS
media query va qobiqning telefon varianti. Chegara:

| Rejim | Kenglik | Qobiq |
|---|---|---|
| Desktop | > 920px | hozirgidek: to'liq top-bar + gorizontal tablar |
| Planshet | 769–920px | top-bar siqiladi (sana yashirinadi), tablar skrollda |
| **Telefon** | **≤ 768px** | **kompakt top-bar + PASTKI NAVIGATSIYA + «Yana» sheet** |

Barcha o'lchov CSS'da hal bo'ladi — PHP rolga qarab tablarni allaqachon
beradi (`maket::tablar()`), telefon qobig'i o'sha ro'yxatdan quriladi.

### A2. Telefon qobig'i — uch qism

**Kompakt top-bar (balandligi 48px):**
logo belgisi (kichik) · *spacer* · til (joriy til bitta tugma, bosilsa uchlik
ochiladi) · avatar doirasi. Sana, to'liq ism, «chiqish» — telefonda top-bardan
OLINADI («Yana» sheet ichiga tushadi). Top-bar `position: sticky; top: 0`.

**Pastki navigatsiya (bottom nav):** `position: fixed; bottom: 0`,
balandligi 56px + `env(safe-area-inset-bottom)` (iPhone home-indikator).
**4 ta asosiy bo'lim + «Yana»** — rolga qarab:

| Rol | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|
| O'quvchi | Bugun | Jadval | Baholar | Vazifa *(qizil son)* | Yana |
| O'qituvchi | Bosh | Jadval | Darslarim | Jurnal | Yana |
| Psixolog | Bugun | O'quvchilar | Suhbatlar | Caselar | Yana |
| Direktor/admin | (1-bosqichda kirilmaydi — shell qobig'i faqat responsive top-bar oladi) | | | | |

Har tugma: ikonka (SVG, `pix/` yoki inline) + 10px yorliq. Faol bo'lim
brend rangida + ustida 3px indikator chizig'i. Badge (vazifa soni) —
mavjud `maket::tablar()` 3-elementidan.

**«Yana» sheet:** pastdan chiqadigan panel (CSS transition, JS 10 qator).
Ichida: qolgan barcha tablar (ro'yxat, ikonka bilan) + ajratgich +
Kirdi-chiqdilarim · Oylik (xodimga) + ajratgich + til tanlash · to'liq ism ·
Chiqish. Fon qoraytirgich bosilsa yopiladi.

### A3. Kontent qoidalari (hamma sahifaga tatbiq etiladigan QONUN)

1. **Gorizontal skroll faqat jadval ichida.** `body` hech qachon yon tomonga
   surilmaydi. Har keng jadval `overflow-x: auto` konteynerda (ko'p joyda
   shunday — tekshirilib to'ldiriladi). Jurnal/jadval setkalarida birinchi
   ustun (ism) `position: sticky; left: 0` — bu allaqachon bor, telefonda
   `--tz-name-w` kichikroq qiymat oladi.
2. **Touch nishon ≥ 44×44px.** Tugma, tab, katak havolasi — hammasi.
   Jurnal kataklari bundan mustasno (zich setka tabiati) — ularda zoom
   paneli (mavjud `js/zoom.js`) ishlaydi.
3. **Input shrifti ≥ 16px** — aks holda iOS Safari formaga fokusda butun
   sahifani kattalashtiradi (eng ko'p uchraydigan "sakrash" sababi).
4. **Balandlik `100dvh`** (`100vh` EMAS) — mobil brauzer manzil paneli
   yig'ilganda sakrashni oldini oladi. Sheet/modallarda ham.
5. **Kartalar ustunga yig'iladi:** `grid-template-columns: repeat(auto-fit,
   minmax(260px, 1fr))` naqshi — alohida media query shart emas.
6. **`tz-main` chekkalari telefonda 12px**, pastda `padding-bottom: 72px +
   safe-area` (bottom nav ostida kontent qolmasin).
7. **Modal/popup telefonda to'liq ekran** yoki pastki sheet bo'ladi
   (`max-width: 96vw` o'rniga).

### A4. Sahifama-sahifa moslashuv rejasi

Qobiq (A2) hammaga birdek tegadi. Kontent bo'yicha ustuvorlik — telefonda
eng ko'p ochiladigan sahifalar:

| Ustuvorlik | Sahifa | Telefonda nima o'zgaradi |
|---|---|---|
| 1 | `oquvchi_portal.php` (Bugun/Baho/Davomat/Vazifa) | darslar vertikal lenta-karta; baho jadvali → fan-karta + baho chiplar |
| 1 | `bosh.php`, `oqituvchi.php` (kun qaydnomasi) | darslar karta, «kokpit» tugmasi katta |
| 1 | `dars.php` (kokpit) | yo'qlama/baho qatorlari katta nishonli; saqlash tugmasi sticky pastda |
| 2 | `index.php` (jadval) | hafta ko'rinishi: kun tanlagich (chips) + bir kun ro'yxat; `all` ko'rinish desktop-only yozuvi bilan skrollda qoladi |
| 2 | `kirdi_chiqdi.php`, `baholarim.php`, `elon*.php`, `muloqot.php` | asosan tayyor (karta uslubida), tekshirish + mayda tuzatish |
| 3 | `jurnal.php` | setka tabiatan keng — sticky ustun + zoom + gorizontal skroll qoladi (bu NORMA, kundalik.com ham telefonda shunday) |
| 3 | direktor/admin sahifalari | 2-bosqichga — rahbariyat asosan kompyuterda |

### A5. CSS tashkiloti

Yangi fayl YO'Q — `styles.css` oxiriga `/* ===== MOBIL QOBIQ ===== */`
bo'limi (tartib: avval umumiy telefon qoidalari, keyin sahifa-sahifa).
Mavjud `--tzp-*` tokenlar ishlatiladi, yangi token faqat o'lchov uchun:
`--tz-bnav-h: 56px` va h.k. Bottom nav HTML'i `maket::boshla()` /
`maket::tugat()` ichida chiziladi (PHP bir joyda), `shell` qobig'iga
2-bosqichda.

---

## B. PWA QATLAMI

### B1. Fayllar (hammasi plagin ichida, core'ga TEGILMAYDI)

```
local/targetzenit/
  manifest.php        ← PWA manifest (JSON, PHP orqali — til/versiya dinamik)
  sw.php              ← service worker (JS, PHP orqali — versiya shtampi)
  kirish.php          ← start_url router (rolga mos bosh sahifaga redirect)
  offline.php         ← SW keshlaydigan oddiy «aloqa yo'q» sahifasi
  js/pwa.js           ← SW ro'yxati, o'rnatish taklifi, push obuna (ODDIY JS, AMD emas — recorder.js kabi)
  pix/pwa/            ← icon-192.png, icon-512.png, icon-maskable-512.png, apple-touch-icon.png (180)
  classes/hook_callbacks.php  ← before_standard_head_html_generation (yangi metod)
  db/hooks.php        ← yangi hook qatori (O'ZGARADI → versiya oshirish SHART)
```

### B2. `manifest.php`

```json
{
  "name": "Target International School",
  "short_name": "Target IS",
  "start_url": "/local/targetzenit/kirish.php",
  "scope": "/",
  "display": "standalone",
  "theme_color": "#002048",
  "background_color": "#f3f5f4",
  "icons": [192, 512, maskable-512]
}
```

- `require_login()` QILINMAYDI — manifest ochiq bo'lishi shart (brauzer uni
  sessiyasiz so'raydi). Hech qanday shaxsiy ma'lumot yo'q.
- `Content-Type: application/manifest+json`.
- `name` foydalanuvchi tiliga qarab (lang paramsiz, `current_language()`
  kirmagan odamga ham ishlaydi) — yoki soddalik uchun bitta nom (QAROR:
  bitta nom, maktab nomi hamma tilda bir xil).

### B3. `kirish.php` — start_url router

O'rnatilgan ilova ochilganda: kirmagan → `/login/index.php` (keyin qaytadi);
kirgan → `maket::bosh_url()` (rolga mos: o'quvchi portali / psixolog /
direktor / bosh.php). 10 qator.

### B4. `sw.php` — service worker

- Sarlavhalar: `Content-Type: text/javascript`,
  **`Service-Worker-Allowed: /`** (fayl `/local/targetzenit/` ichida
  yotsa ham scope `/` bo'lishi uchun). Ro'yxatga olishda
  `navigator.serviceWorker.register('/local/targetzenit/sw.php', {scope:'/'})`.
- `require_login()` YO'Q (brauzer SW'ni sessiyasiz yangilaydi), config.php
  faqat `$CFG->wwwroot` uchun minimal yuklanadi (`define('NO_MOODLE_COOKIES',
  true)` + `ABORT_AFTER_CONFIG` uslubi — sessiya ochilmaydi).
- **Versiya shtampi:** fayl ichida `const VERSIYA = '<plugin version>'` —
  plagin versiyasi o'zgarganda SW bayti o'zgaradi → brauzer yangi SW'ni
  o'rnatadi. `install`da `skipWaiting()`, `activate`da `clients.claim()` +
  eski keshlarni o'chirish. (TUZOQ: busiz eski SW haftalab yashaydi.)
- **`push` hodisasi:** `event.data.json()` → `{title, body, url, tag}`
  (sender.php allaqachon shu formatda beradi) →
  `self.registration.showNotification(title, {body, tag, icon, badge,
  data:{url}})`. `event.waitUntil` SHART.
- **`notificationclick`:** yopish → ochiq oyna bo'lsa `focus()` + `navigate(url)`,
  bo'lmasa `clients.openWindow(url)`.
- **`fetch` strategiyasi — MINIMAL:** faqat `mode === 'navigate'` so'rovlarga
  network-first, xatoda keshlangan `offline.php`. **Sahifalar KESHLANMAYDI**
  (Moodle dinamik: sesskey, rollar, til) — PWA bu yerda «ilova qobig'i»,
  ma'lumot doim jonli. Statik keshlash keyin xohlasak qo'shiladi.
- DIQQAT: `sender.php`dagi standart url `'/app/'` — bu Frappe yo'li, Moodle
  uchun noto'g'ri. **Tuzatiladi:** standart `'/local/targetzenit/kirish.php'`.

### B5. Head'ga ulash — hook

`db/hooks.php`ga `core\hook\output\before_standard_head_html_generation` →
`hook_callbacks::head_pwa`. U HAR sahifaga (maket/shell/standart — hammasi
`$OUTPUT->header()` orqali o'tadi) qo'shadi:

```html
<link rel="manifest" href="/local/targetzenit/manifest.php">
<meta name="theme-color" content="#002048">
<link rel="apple-touch-icon" href="...apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<script src="/local/targetzenit/js/pwa.js?v=<versiya>" defer></script>
```

Viewport metasi Moodle'da allaqachon bor — qo'shilmaydi. Hook YENGIL
bo'lishi shart (baza so'rovisiz — TEZLIK QOIDASI 1).

### B6. `js/pwa.js` — o'rnatish va obuna UX

Holat mashinasi (hammasi `localStorage` bayroqlari bilan, spam yo'q):

1. **SW ro'yxati** — har sahifada jim.
2. **O'rnatish taklifi:**
   - Android/Chrome: `beforeinstallprompt` ushlanadi → bosh sahifa
     kartasida «Ilovani o'rnatish» tugmasi → `prompt()`.
   - iOS Safari (standalone EMAS): «Bosh ekranga qo'shish» yo'riqnoma
     kartasi (Ulashish □↑ → Bosh ekranga qo'shish, 2 qadam rasm bilan).
   - «Keyinroq» bosilsa 14 kun ko'rinmaydi.
3. **Push obuna** («Bildirishnomalarni yoqish» kartasi/tugmasi):
   - FAQAT foydalanuvchi bosganida `Notification.requestPermission()`
     (brauzerlar avtomatik so'rovni bloklaydi; iOS'da user gesture SHART).
   - iOS'da tugma faqat `display-mode: standalone`da ko'rsatiladi
     (Safari tabda push YO'Q) — aks holda avval o'rnatish yo'riqnomasi.
   - Ruxsat → `pushManager.subscribe({userVisibleOnly: true,
     applicationServerKey: <vapidpublic>})` → WS `message_tzpush_subscribe`.
   - WS chaqiruv `fetch('/lib/ajax/service.php?sesskey=' + M.cfg.sesskey)`
     bilan (AMD'siz ishlaydigan yo'l). VAPID kalit `get_config` WS'dan
     yoki tezroq — hookda sahifaga `data-` atribut bilan beriladi (QAROR:
     data-atribut, bitta so'rov kam).
   - Obuna holati kartada ko'rinadi: yoqilgan ✓ / yoqilmagan / brauzer
     rad etgan (yo'riqnoma bilan).
4. **Qayta obuna:** `pushsubscriptionchange` hodisasida SW o'zi qayta
   obuna bo'lib WS'ga yuboradi (token eskirsa bildirishnoma yo'qolmasin).

### B7. Push oqimi (to'liq zanjir, hammasi mavjud + yangi SW)

```
Hodisa (baho/imtihon/murojaat/turniket/e'lon)
  → classes/bildirishnoma.php → Moodle message API
  → message_tzpush processor (foydalanuvchi sozlamasi: standart YOQIQ)
  → send_push adhoc task (cron har daqiqa)
  → sender.php: payload {title, body, url, tag} → webpush.php shifrlaydi
  → brauzer push xizmati (FCM/Apple/Mozilla endpointlari)
  → telefon: sw.php `push` → bildirishnoma ekranda
  → bosilsa `notificationclick` → kerakli sahifa ochiladi
410/404 javob → obuna o'chiriladi (sender'da bor), failcount hisoblanadi.
```

### B8. iOS / Android farqlar (halol chegara)

| | Android (Chrome/Samsung/…) | iOS (16.4+) |
|---|---|---|
| O'rnatish | avto-taklif + tugma | faqat qo'lda (yo'riqnoma ko'rsatamiz) |
| Push brauzer tabida | ✅ | ❌ (faqat o'rnatilgan PWA) |
| Push o'rnatilganda | ✅ | ✅ |
| iOS < 16.4 | — | push YO'Q (sayt ishlaydi); keyin xohlasak Telegram-zaxira |
| Ikonka o'chirilsa | obuna qoladi (brauzer) | obuna O'LADI (qayta o'rnatish kerak) |

---

## C. SINOV REJASI

1. **Lokal (localhost:8080 = secure context, push ISHLAYDI):** Chrome
   DevTools device rejimi — 360/390/414px; Lighthouse PWA auditi;
   o'rnatish; `message_tzpush/test.php` orqali o'zimizga push; bildirishnoma
   bosilganda to'g'ri sahifa ochilishi. Rollar: o'quvchi (abdullayev.javohir),
   o'qituvchi (matyaqubov.lutfullo), psixolog, admin — lokal parollar bor.
2. **SW yangilanishi:** versiya oshirib deploy imitatsiyasi — eski SW
   almashganini tekshirish (eng ko'p yanglishadigan joy).
3. **Prod'dan keyin real qurilmalar:** Android telefon (Chrome) +
   iPhone 16.4+ (o'rnatish → push). Prodda VAPID allaqachon bor
   (install.php yaratgan) — test.php'da ko'rinadi.

## D. DEPLOY TARTIBI

1. Oddiy plagin deployi: `version.php` oshiriladi (db/hooks.php o'zgargani
   uchun SHART), push → CI → upgrade → purge caches.
2. Prodda tekshirish: manifest ochiladimi (`/local/targetzenit/manifest.php`),
   sw ro'yxatdan o'tadimi, test.php push.
3. Foydalanuvchilarga e'lon (elon.php orqali!): «Saytni telefonga
   o'rnating» — yo'riqnoma bilan.
4. Hech qanday Frappe/boshqa repo o'zgarishi YO'Q — faqat Moodle plagin.

## E. TUZOQLAR RO'YXATI (oldindan ma'lum)

1. `db/hooks.php` o'zgardi → versiya oshirilMASA hook ishlamaydi (eski tuzoq).
2. SW `skipWaiting`siz eski kod haftalab qoladi; versiya shtampi sw.php
   ichida plagin versiyasidan olinishi shart.
3. `sw.php`/`manifest.php`da `require_login` QO'YILMASIN.
4. iOS'da permission so'rovi faqat user gesture ichida va faqat standalone'da.
5. Push payload limiti ~4KB — `sender.php JSON_MAX=3000` bunga sig'adi.
6. `sender.php` standart url `'/app/'` → `/local/targetzenit/kirish.php`ga
   tuzatish (Frappe'dan qolgan).
7. Bottom nav `fixed` — har sahifa pastida `padding-bottom` unutilmasin,
   aks holda oxirgi qator nav ostida qoladi.
8. Lokal sinovda apache kesh/mod_pagespeed yo'q — lekin prod nginx'da
   `sw.php`ga `Cache-Control: no-cache` berilishi kerak (PHP headerda hal
   qilinadi, nginx config tegilmaydi).
9. PWA ichida sessiya tugasa login sahifasi ochiladi — bu NORMAL;
   «Meni eslab qol» (rememberusername) yoqiqligini tekshirish kifoya.

## F. BOSQICHLAR

| # | Ish | Natija | Holat |
|---|---|---|---|
| 1 | Mobil qobiq: bottom nav + «Yana» sheet + kompakt top-bar + kontent qonunlari (A3.1–A3.7) | telefonda qulay portal (PWA'siz ham) | ✅ 2026-12-10 (0.84.0) |
| 2 | PWA skelet: manifest + ikonkalar + kirish.php + head hook | «Bosh ekranga qo'shish» ishlaydi | ✅ 2026-12-10 (2026121004) |
| 3 | sw.php + pwa.js (push obuna UX, iOS yo'riqnoma) | lokalda push to'liq zanjiri | ✅ 2026-12-10 (16/16 test) |
| 4 | Ustuvor sahifalar moslashuvi (A4 ro'yxati, 1–2 guruh) | asosiy oqimlar telefonda bekam-u ko'st | ✅ o'quvchi+ota-ona+o'qituvchi (0.84.0) |
| 5 | Prod deploy + real qurilma sinovi + foydalanuvchi e'loni | JONLI | — |

### 1/4-bosqich bajarilgani (2026-12-10, v2026121003 / 0.84.0, lokalda 27 E2E test o'tdi)

- `maket.php`: `mobil_qobiq()` — pastki navigatsiya (rolga mos 4 bo'lim,
  `bnav_kalitlar()`) + «Yana» sheet (qolgan tablar, kirdi-chiqdi, oylik
  (xodimga), til, foydalanuvchi, chiqish), `ikonka()` SVG xaritasi.
  `js/mobil.js` (oddiy JS): sheet, jadval kun-chiplari, muloqot «‹».
- `styles.css` oxirida «MOBIL QOBIQ» bo'limi (≤768px).
- **Ota-ona = farzand akkaunti** (mavjud qaror): o'quvchi portal tablariga
  `sharh` (sharhlarim) va `murojaat` (murojaatim) qo'shildi; sharhlarim,
  murojaatim, kirdi_chiqdi o'quvchiga **maket qobig'ida** ochiladi
  (darsim naqshi — `$portalmi`). Bugun sahifasida «Bugun maktabda»
  turniket kartasi (`turniket::oy_rows`, faqat `has_any` bo'lsa).
- `chat::odamlar()`: o'quvchiga endi FAQAT O'Z O'QITUVCHILARI (sinfdoshlar
  va butun shtat emas). Muloqotda suhbat ochiq bo'lsa telefonda ro'yxat
  yashirin, sarlavhada «‹» (`tz-conv-ochiq`).
- O'quvchi jadvali: telefonda kun-chiplari + bir kun lentasi
  (`tz-oqp-mobjadval`), desktop setka o'zgarmagan.
- TUZATILGAN XATOLAR: (1) `oquvchi360.php` — birinchi guruh bo'sh bo'lsa
  cheksiz redirect (endi o'quvchisi bor guruh qidiriladi, `s360_empty`);
  (2) kokpit ustunlari telefonda siqilib qolardi —
  `.tz-ishstoli-wrap .tz-kokpit-cols` spetsifikligi 920px qoidasini yengardi,
  endi `minmax(0,1fr)` bilan yopilgan.
- **PUSH QOLGAN** (lokalda tayyor): commit/push foydalanuvchida.

### Direktor/admin qobig'i ham mobil (2026-12-10, v2026121005)

- `shell::start_menu` endi `maket::mobil_qobiq($tabs, $active, true)`
  chaqiradi (mobil_qobiq PUBLIC bo'ldi, `$tayyor` parametri — nomlar
  allaqachon yechilgan); `shell::setup` mobil.js ni ulaydi.
- Direktor pastki navi: Darslar · Kirdi-chiqdi kun · Turniket tahlil ·
  Murojaatlar; qolgani «Yana»da. `plain_start(..., $active)` — tkun/ttahlil
  plain sahifalari ham nav oladi (faqat viewteachers bo'lsa).
- CSS zaxira: `.tz-dir-tabs` o'z ichida suriladi; konteynersiz
  `.tz-dir-table` telefonda o'zi skroll bo'ladi (murojaat 413px tuzatildi).
- Eslatma: admin uchun `index.php` (jadval) va `hisobot.php` o'z
  layoutida qoladi (navsiz) — sheet'dan ochiladi, keyin brauzer orqaga.

### 2/3-bosqich bajarilgani (2026-12-10, v2026121004 + tzpush 2026121001, 16/16 PWA test)

- Fayllar yaratildi: `manifest.php` (login YO'Q, id/start_url=kirish.php,
  scope=/), `kirish.php` (require_login → `maket::bosh_url()`),
  `offline.php` (3 tilda, SW keshlaydi), `sw.php` (Service-Worker-Allowed:/,
  versiya shtampi plagin versiyasidan, push/notificationclick/offline-
  fallback, sahifalar KESHLANMAYDI), `js/pwa.js` (SW ro'yxati, Android
  install prompt, iOS yo'riqnoma modali, push obuna + jim sinxron/tiklash),
  `pix/pwa/` ikonkalar (logo emblemasidan GD bilan, maskable ham).
- `db/hooks.php` + `hook_callbacks::head_pwa` —
  `before_standard_head_html_generation`: manifest/meta/TZPWA konfig
  (VAPID ochiq kalit + satrlar) + pwa.js har sahifada.
- `message_tzpush/sender.php`: standart url `'/app/'` → `kirish.php`
  (Frappe'dan qolgan xato). tzpush versiyasi 2026121001.
- UI: push taklif banneri (portal tepasida, «Keyinroq»=14 kun) va «Yana»
  sheet'ida o'rnatish/bildirishnoma qatorlari (holatga qarab: yoqilgan ✓ /
  taqiqlangan / yoqish). Ruxsat granted-u obuna yo'q bo'lsa pwa.js JIM
  qayta obuna qiladi (prompt chiqmaydi).
- Lokal sinovda tzpush lokal Moodle'ga ham o'rnatildi
  (`cp -a → message/output/tzpush`, VAPID avto-yaratildi).
- SINOV CHEKLOVI: headless Chromium'da haqiqiy `pushManager.subscribe`
  ishlamaydi (brauzer push xizmati yo'q) va `Notification.permission`
  standart holatda `denied` — real yetkazish PRODda telefon bilan
  sinaladi (`message_tzpush/test.php` + `admin test yuborish`).

Aloqador hujjatlar: `MOBIL_ILOVA_ARXITEKTURA.md` (Ionic ilova — alohida,
bekor qilinmaydi), `message_tzpush/` (push backend), `MOODLE_IMKONIYATLAR.md`.
