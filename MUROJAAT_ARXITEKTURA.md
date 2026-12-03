# Murojaatlar — Moodle arxitekturasi

Ota-onalarning shikoyat / taklif / muammolari: sotuv bo'limida tug'iladi,
**rahbariyat tomonidan Frappe'da YOKI Moodle'da hal qilinadi** (2026-11-26
qarori), javob ota-onaga bolasining ilovasi orqali boradi.

## 1. Egalik taqsimoti (2026-11-26 da qayta ko'rildi)

| Qism | Egasi | Nega |
|---|---|---|
| Murojaatning TUG'ILISHI: kim qachon gaplashdi, kim shikoyat qildi, nima dedi | **Frappe** | Qo'ng'iroq yozuvi, AI tahlili va qarzdorlik ishi Frappe'da |
| YURITILISHI: ko'rish, komment, qaror | **ikkala tomon** | CEO amalda Frappe'da ishlaydi, Moodle/mobil ham ochiq — qaysi qulay bo'lsa |
| Ota-onaga yetkazish | **Moodle** | Moodle'ning bildirishnoma + mobil ilovasi bor, Frappe'da yo'q — Frappe'da yozilgan qaror ham push orqali kelib, bildirishnoma SHU yerdan ketadi |
| Frappe panellarida javobni ko'rsatish | Frappe (nusxa) | Investor paneli, sotuv nazorati va qarzdorlik paneli uchun |

2026-11-04 dagi «yuritish faqat Moodle'da» taqsimoti prodda ishlamadi:
rahbarlar Frappe panelida ishlayverdi, pull esa Moodle'ning bo'sh («Yangi»)
qatorlari bilan Frappe'dagi qarorlarni har 15 daqiqada O'CHIRIB turdi.

**Ziddiyat qoidalari** (ikki tomonlama yozishda tartibni saqlaydi):

* **Qaror — OXIRGI TAHRIR G'OLIB (2026-12-03 dan).** Rahbar qarorni ikki
  tomonda ham TAHRIRLAY oladi (yopilgan murojaatda ham). push qarorni
  Moodle'ga bu yerda qaror yo'q bo'lsa YOKI Frappe'dagi `qarorvaqti`
  bizdagidan QAT'IY KATTA bo'lsa yozadi (`murojaat::frappe_qaror`); pull
  qarorni Frappe'ga u yerda yo'q bo'lsa yoki Moodle `qarorvaqti` yangiroq
  bo'lsa yozadi. Teng vaqt = o'zimizniki aylanib keldi, tegilmaydi
  (ping-pong to'sig'i). Bo'sh qaror mavjudini HECH QACHON o'chirmaydi
  (2026-11-26 intsidentining saboqlari). Tahrirda ota-onaga QAYTA
  bildirishnoma ketmaydi, yangi matn timeline'da «qaror» qatori bo'ladi.
* **Yo'nalish — faqat marshrut (2026-12-03 dan).** CEO va Direktor
  bir-birining yo'nalishidagi murojaatni ham ko'radi va hal qiladi
  (`murojaat::yonalishlar` — bitta ruxsat ikkala yo'nalishni ochadi;
  Frappe panelida `api.rolim()` xuddi shunday).
* **Holat faqat OLDINGA siljiydi.** Frappe pull'da holat darajasi
  (Yangi < Ko'rib chiqilmoqda < Yopildi) pasaymaydi.
* **Izohlar append-only.** Dublikat `frappeid` (Frappe→Moodle) va
  `moodle_id` (Moodle→Frappe) belgilari bilan to'siladi, hech narsa
  o'chirilmaydi. Frappe'dan kelgan izohda Moodle useri bo'lmasa `muallif`
  (matn ism) ko'rsatiladi.
* **Yopiq murojaatning MANBASIGA tegilmaydi** (ota-ona o'qigan matn
  o'zgarmaydi), lekin izoh va yetib kelmagan qaror yopiqqa ham qabul qilinadi.

## 2. Ma'lumot oqimi

```
Sotuvchi / AI (Frappe)
   │  Murojaat yaratiladi (MR-YYYY-#####)
   ▼
local_targetzenit_push_murojaat   (Frappe -> Moodle, darhol + 15 daqiqada)
   │  MANBA maydonlari: matn, turi, kategoriya, yo'nalish,
   │  o'quvchi, sinf, ota-ona, menejer, suhbat vaqti
   │  + Frappe'da yozilgan QAROR (bizda yo'q yoki qarorvaqti yangiroq
   │    bo'lsa qabul qilinadi; birinchi qarorda bildirishnoma shu yerdan
   │    ketadi) va KOMMENTLAR (frappeid dedup)
   ▼
Moodle: local_targetzenit_murojaat
   │
   ├─► CEO / Direktor / Zavuch  (murojaat.php + mobil panel)
   │      ko'radi · komment yozadi · QAROR qabul qiladi
   │      └─► qaror saqlanganda: o'quvchiga Moodle bildirishnomasi (push)
   │
   ├─► O'quvchi akkaunti = OTA-ONA  (murojaatim.php + mobil panel)
   │      shikoyat matni + rahbar javobi; ko'rgani qayd etiladi
   │
   └─► local_targetzenit_get_murojaat    (Moodle -> Frappe, so'rab olish)
          Frappe MERGE qiladi: holat (faqat oldinga), qaror (o'zida yo'q
          yoki Moodle qarorvaqti yangiroq bo'lsa), ko'rildi (bo'sh bo'lsa)
          + Moodle kommentlari (dedup)
          └─► /app/murojaatlar · sotuv nazorati · qarzdorlik paneli
```

**Nega Moodle Frappeni chaqirmaydi:** butun integratsiya bir tomonlama
ishonchga qurilgan — tokenni FAQAT Frappe ushlab turadi. Moodle'ga Frappe
kalitini berish yangi xavfsizlik yuzasi ochadi va ikki tomonlama bog'liqlik
yaratadi (biri yiqilsa ikkinchisi ham). Shuning uchun javoblarni Frappe
**o'zi so'rab oladi**.

## 3. Shaxs ko'prigi — faqat o'zgarmas ID

| Kim | Frappe | Moodle |
|---|---|---|
| O'quvchi | `Student.name` | `user.idnumber` |
| Menejer / rahbar | `Employee.name` | `user.idnumber` |
| Murojaat | `Murojaat.name` (MR-…) | `_murojaat.frappename` (unique) |

Ism yoki email bo'yicha **hech qachon** qidirilmaydi: ism o'zgaradi, ID
o'zgarmaydi. Moodle akkaunti topilmasa qator saqlanadi, lekin `studentuserid`
/ `manageruserid` 0 bo'lib qoladi — panel buni ko'rsatadi, jim qolmaydi.

## 4. Ruxsatlar

| Capability | Kimga | Nima |
|---|---|---|
| `local/targetzenit:murojaatceo` | CEO roli | Tashkiliy / to'lov murojaatlari |
| `local/targetzenit:murojaatdirektor` | Direktor va **zavuch** rollari | O'quv-tarbiya murojaatlari |

Ikkisi ham `archetypes => []` bilan e'lon qilinadi — ya'ni avtomatik hech
kimga tushmaydi, admin QO'LDA rolga biriktiradi. Sabab: `manager` arxetipiga
bog'lasak CEO ham direktor murojaatlarini ko'rar edi va yo'nalish ajratish
ma'nosini yo'qotardi. Sayt admini (`is_siteadmin`) ikkisini ham ko'radi.

Ota-ona/o'quvchi uchun ruxsat kerak emas: `murojaatim.php` faqat
`studentuserid = $USER->id` qatorlarni ko'rsatadi.

## 5. Holat zanjiri

```
Yangi ──(rahbar ochdi)──► Ko'rib chiqilmoqda ──(qaror)──► Yopildi
```

Qaror yozilmasa yopib bo'lmaydi. `qarorturi`: `Hal qilindi` ·
`Inobatga olindi` · `Keyinroq ko'riladi` · `Rad etildi` · `Ahamiyatsiz`.
`Ahamiyatsiz` — AI xato topgan holat: ota-onaga bildirishnoma YUBORILMAYDI.

## 6. Ota-ona nima ko'radi

Shikoyat matni **va** rahbar javobi (2026-11-04 qarori). Rahbarlarning
ichki kommentlari ko'rinmaydi: `_murojaat_izoh.korinish` = `rahbar`
(standart) yoki `otaona`.

O'quvchining o'zi ham shu matnni o'qiydi — ota-ona bolasining akkauntidan
kiradi, Moodle'da ota-ona akkaunti yo'q (faqat Student/Instructor/Employee
sinxronlanadi).

## 7. Fayllar

| Fayl | Vazifa |
|---|---|
| `db/install.xml`, `db/upgrade.php` | `_murojaat`, `_murojaat_izoh` jadvallari |
| `classes/murojaat.php` | Ma'lumot qatlami — veb ham, ilova ham shundan oziqlanadi |
| `_murojaat_suhbat` jadvali | Sotuv bo'limining aloqa tarixi (Frappe nusxasi) |
| `classes/external/push_murojaat.php` | Frappe -> Moodle |
| `classes/external/get_murojaat.php` | Moodle -> Frappe (so'rab olish) |
| `classes/external/mobile_murojaat.php` | Ilovadan komment / qaror / ko'rildi |
| `murojaat.php` | Rahbar sahifasi (shell navigatsiyasida) |
| `murojaatim.php` | O'quvchi / ota-ona sahifasi |
| `classes/output/mobile.php` | `murojaat_view`, `murojaatim_view` |
| `templates/mobile_murojaat*.mustache` | Ionic shablonlari |
| `db/messages.php` | `murojaat` bildirishnoma provayderi |

Frappe tomonda: `target_zenit/integrations/moodle_murojaat.py` (push + pull).

## 7.1 Frappe paneli bilan muvofiqlik

Moodle sahifasi Frappe panelining ketma-ketligini TAKRORLAYDI: ota-ona gapi →
kim murojaat qildi (qarz holati bilan) → rahbar qarori → izohlar → sotuv bilan
aloqa tarixi → shu o'quvchining boshqa murojaatlari. Filtrlar ham bir xil:
holat chiplari, turi, kategoriya, kim biriktirilgan, qidiruv. Rahbar
kompyuterda ham, ilovada ham bir xil joydan qaraydi.

**Ataylab KO'CHIRILMAGAN:** qo'ng'iroq ovozi va AI transkripti. Ular Frappe'da
qoladi — qarzdorlik paneli va sotuv nazorati uchun. Moodle'ga faqat suhbatning
NATIJASI keladi (kim, qachon, qanday kanal, natija, izoh), ya'ni rahbarga
qaror qabul qilish uchun yetarli bo'lgan qism.

**Suhbatlar JSON satr bo'lib uzatiladi:** Moodle REST so'rovni forma
maydonlari ko'rinishida oladi va ichma-ich ro'yxat bilan PHP
`max_input_vars` (5000) oshib ketardi (120 murojaat × 10 suhbat × 6 maydon =
7200). JSON bilan har murojaatga bitta maydon ketadi — real o'lchov:
120 × 21 = 2520 maydon.

## 8. Bosqichlar

1. **Rahbar + o'quvchi** (bu bosqich): jadvallar, push/pull, rahbar sahifasi
   va mobil paneli, ota-ona sahifasi va mobil paneli, bildirishnoma.
2. Sotuvchi paneli Moodle'da (hozircha sotuvchi Frappe'da ishlaydi).
3. Hisobotlar: kategoriya kesimi, hal qilish muddati, takrorlanish.
