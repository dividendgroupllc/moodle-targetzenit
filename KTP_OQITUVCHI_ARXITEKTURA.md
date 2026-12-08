# KTP — o'qituvchi o'z rejasini kiritadi (arxitektura)

2026-12-08. Holat: **KOD YOZILDI** (0.82.0 / 2026120810, shu kun kech) —
PHP lint, XMLDB tekshiruvi, mantiq testlari (18 holat) va haqiqiy Excel
bilan import testi lokalda o'tdi. Push/deploy qolgan (faqat Munisa33);
lokalda Moodle runtime yo'q — haqiqiy tekshiruv prodda brauzerda.
Frappe tomonidagi uzish ham yozildi (target_zenit repo, alohida push);
deploy tartibi: avval Moodle plagin, keyin Frappe.

## 1. Talab (foydalanuvchi, 2026-12-08)

1. Har bir o'qituvchi **o'z yillik ish rejasini** (har kunlik o'tiladigan
   mavzularni) **Moodle'da o'zi yuklaydigan/kiritadigan joy** bo'lsin.
2. O'qituvchi **har kuni darsni ochganda** rejadagi mavzu darsga **avtomatik
   biriktirilsin** — qo'lda ko'chirib yozmasin.
3. **FRAPPE UZILADI** (foydalanuvchi qarori, 2026-12-08, ikkinchi xabar):
   Frappe dars rejasini **hech qachon yuklamaydi**. KTP'ning YAGONA kirish
   eshigi — Moodle, o'qituvchining o'zi. (Jadval, kalendar, foydalanuvchi
   sinxroni Frappe'da QOLADI — faqat mavzu/reja oqimi uziladi.)

## 2. Mavjud poydevor (o'rganish natijasi)

KTP zanjiri allaqachon bor va ishlaydi — yangi modul SAQLASH→KO'RSATISH
qismini o'zgartirmaydi, faqat KIRITISH eshigini almashtiradi:

```
KIRITISH                SAQLASH               BIRIKTIRISH            KO'RSATISH
ESKI: Frappe Excel ─X─► _mavzu jadvali ──► mavzu::biriktir() ──► _slot.mavzu/mavzuid
      (zavuch, UZILADI) (yil+fan+guruh+      (chorak ichida            │
YANGI: reja.php ──────► chorak+tartib,       sana tartibida,           ├ ishstoli (kun kartasi «KTP: …»)
      (o'qituvchi)       soat=necha dars)     soat=necha slot)         ├ jurnal (katak placeholder + qamrov %)
                                                                       └ dars_otdim emas: _lesson.topic = FAKT
```

Muhim xususiyatlar (saqlanadi):
- **Reja ≠ fakt**: reja `_slot.mavzu` da, o'tilgani `_lesson.topic` da.
  Qamrov (`mavzu::qamrov`) ikkisining kesishuvi.
- **Sana Excelda yo'q**: mavzular `tartib` bilan ketma-ket, sanaga biriktirishni
  `biriktir()` hisoblaydi (bayram/jadval o'zgarsa qayta hisoblanadi, idempotent).
- **Chorak almashinuvi**: faqat yuborilgan (fan, guruh, chorak) uchligi
  almashadi, qolgan choraklar joyida qoladi.
- Parallel guruhlar: `_mavzu` da reja HAR GURUH uchun alohida qator
  (5A va 5B jadvali har xil siljiydi).

Hozirgi kamchiliklar (shu modul yopadi):
- Kiritish eshigi bitta va markazlashgan: zavuch Frappe'da Excel yuklaydi.
  O'qituvchining o'zi uchun joy yo'q.
- `jurnal.php` dagi per-kurs Excel (`journal::apply_plan`) **rejaga emas,
  to'g'ridan-to'g'ri faktga** (`_lesson.topic`) yozadi — reja qatlamini chetlab
  o'tadi, qamrov va KTP ko'rsatkichlariga tushmaydi. Chalkash eshik.
- Kokpitda (`dars.php`) mavzu inputi **bo'sh** ochiladi (`ck_topicph`
  placeholder umumiy matn); jurnalda reja faqat placeholder. Ya'ni «avto
  biriktirish» hali yo'q — o'qituvchi rejadagi mavzuni qo'lda teradi.

## 3. Asosiy qaror: yangi jadval YO'Q — `_mavzu` ga ikkinchi eshik

O'qituvchi kiritgan reja ham o'sha `local_targetzenit_mavzu` ga yoziladi.
Shunda `biriktir()`, qamrov, jurnal paneli, ishstoli kartasi, AI tahlil
zanjiri — **hech biri o'zgarmaydi**, hammasi avtomatik ishlayveradi.

Yagona DB o'zgarishi — egalik ustuni:

```
_mavzu + muallifid INT(10) NOTNULL DEFAULT 0   // kim kiritgan: Moodle user.id (0 = eski Frappe davri qatori)
```

To'qnashuv qoidasi KERAK EMAS — kirish eshigi bitta (reja.php). `muallifid`
faqat audit uchun: zavuch (`viewteachers`) o'qituvchi juftligini tahrirlasa
kim yozgani ko'rinadi.

### Frappe'ni uzish (foydalanuvchi qarori: Frappe HECH QACHON reja yubormaydi)

**Moodle tomonida:**
- `classes/external/push_mavzular.php` O'CHIRILADI va funksiya
  `db/services.php` dan olib tashlanadi (`servis::sinxronla()` upgrade'da
  ro'yxatni yangilaydi). Frappe tokeni endi `_mavzu` ga tega olmaydi —
  o'qituvchi mehnatini tashqaridan hech narsa o'chirmaydi.
- `classes/mavzu.php` (biriktir/qamrov/slot_mavzusi) TO'LIQ QOLADI — bu
  yadro, endi uni reja.php chaqiradi.
- **Qayta biriktirish endi Moodle'ning o'zida**: ilgari jadval o'zgarganda
  Frappe'ning qayta push'i (07:25 cron / kalendar hooki) mavzularni qayta
  taqsimlardi. Endi `task/slot_build` (kunlik 04:00) va
  `task/slot_rebuild_now` (jadval/kalendar push'idan keyin) slot qurilgach
  `mavzu::biriktir($year)` ni o'zi chaqiradi — Frappe'siz ham chorak sanasi
  tuzatilsa mavzular darhol suriladi.
- Mavjud `_mavzu` qatorlari (Frappe davridan, muallifid=0) O'CHIRILMAYDI:
  biriktirilgan mavzular ishlashda davom etadi; o'qituvchi o'z juftligini
  reja.php da ochib saqlagan zahoti egalik unga o'tadi.

**Frappe tomonida (alohida deploy, target_zenit app):**
- `integrations/moodle_mavzu.py` push yo'llarining uchalasi o'chiriladi:
  `Oquv Reja.on_update` hook, 07:25 cron (`daily_sync` dagi mavzu qismi),
  `/app/oquv-reja-yuklash` dagi «Moodle'ga yuborish».
- `Oquv Reja` doctype'lari va `/app/oquv-reja-yuklash` sahifasining taqdiri —
  ALOHIDA QAROR (9-bo'lim): hozircha o'qish uchun qoladi, keyin eski LMS
  qatlami kabi tozalanishi mumkin ("bazani toza saqlash" tamoyili,
  2026-11-08 naqshi).
- DIQQAT deploy tartibi: avval Moodle (funksiya servisdan chiqadi), keyin
  Frappe croni o'chiriladi — oraliqda cron 403/missing function olsa Error
  Log'ga tushadi, bu kutilgan va zararsiz.

## 4. Yangi sahifa: `reja.php` — «O'quv rejam (KTP)»

Joylashuv: o'qituvchi portalida **«Darslarim» ichida sub-tab**
(`maket::ichtablar`: Darslar · O'quv rejam · Baholash). Zavuch/direktor
(Edulytics qobig'i) uchun xuddi `topshiriqlar.php` naqshi: `shell::start_menu`
bilan ochiladi, istalgan o'qituvchi juftligini tanlay oladi.

### 4.1 Tanlov qatori

- **Fan × guruh** — o'qituvchining juftliklari `_slot` dan
  (`teacheruserid = $USER->id`, joriy yil, DISTINCT fan+guruh).
  Jadvalda yo'q juftlik kiritib bo'lmaydi — «jadvalda bu fandan dars yo'q»
  ogohlantirishi (mavzu.php dagi) oldini oladi.
- **Chorak** — tablar `mavzu::choraklar($year)` dan; standart — bugungi chorak.

### 4.2 Kiritish — ikki usul, ikkisi ham REJAGA yozadi

**A. Jadval asosida qo'lda** (asosiy usul — «har kunlik» talabiga aynan mos):
sahifa tanlangan juftlik + chorakning **haqiqiy dars slotlarini** sana
tartibida chiqaradi:

```
  Sana        Kun   Para   Bo'lim        Mavzu                    Dars turi
  01.09 Dush   3    [....] [Natural sonlar.............] [yangi mavzu]
  03.09 Chor   2    [....] [Qo'shish va ayirish........] [mustahkamlash]
  ...
```

O'qituvchi sanani KO'RIB turib mavzu teradi — «qaysi kuni nima o'taman»
savoliga UI o'zi javob beradi. Mavjud reja bo'lsa kataklar to'ldirilgan
holda ochiladi (slot.mavzuid → _mavzu dan bolim/darsturi ham).

**B. Excel yuklash** (yillik tayyorlash usuli — foydalanuvchi talabi,
2026-12-08: «har bir o'qituvchi Excel namuna ola olsin, o'sha namunaga qarab
ish rejasini Excelda tayyorlashi uchun»):

- **«Namuna yuklab olish» tugmasi** — fayl UMUMIY EMAS, tanlangan fan×guruh
  uchun DINAMIK generatsiya qilinadi (PhpSpreadsheet bor). Tarkibi:
  - **Har chorakka bitta varaq** («1-chorak» … «4-chorak»); varaqda qatorlar
    o'sha chorakdagi HAQIQIY DARSLAR SONIcha oldindan raqamlangan —
    o'qituvchi nechta mavzu sig'ishini taxmin qilmaydi, ko'rib turadi.
  - Ustunlar: `№ | Sana (ma'lumot uchun) | Bo'lim | Mavzu | Soat | Dars turi`.
    `Sana` ustuni `_slot` dan oldindan to'ldirib beriladi — «qaysi kuni nima
    o'taman» ni Excelda ham ko'rsin; **importda e'tiborga olinmaydi**
    (sanani jadval boshqaradi, fayl emas — 2-bo'limdagi tamoyil).
  - Birinchi qatorda to'ldirilgan NAMUNA yozuv + alohida «Qo'llanma» varaq
    (qoidalar: soat=necha dars, bo'sh qator to'xtash degani, sana ustuniga
    tegilmasin).
  - Fayl nomi: `KTP_<fan>_<guruh>_<yil>.xlsx` — kimniki ekani adashmasin.
- **Yuklash** xuddi shu faylni qabul qiladi: varaq nomi = chorak; **faqat
  to'ldirilgan varaqlar** o'z choragini almashtiradi (bo'sh varaq tegmaydi —
  eski push semantikasi bilan bir xil, chorak-chorak tayyorlash mumkin).
  Fan/guruh sahifadagi tanlovdan olinadi, fayldan emas.

### 4.3 Saqlashda nima bo'ladi

1. A usulda: to'ldirilgan kataklar sana tartibida yig'iladi; **ketma-ket bir
   xil** (bolim+mavzu+darsturi) qatorlar bitta `_mavzu` qatoriga birlashadi,
   `soat` yig'iladi (Excel semantikasi bilan bir xil bo'lishi uchun).
   Oraliqda bo'sh qoldirilgan katak **tashlab yuboriladi va ogohlantiriladi**
   («mavzular ketma-ket suriladi») — `biriktir()` bo'shliqni bilmaydi.
2. (yil, fan, guruh, chorak) uchligi `_mavzu` da almashtiriladi,
   `muallifid = $USER->id`, `frappereja = ''`.
3. `mavzu::biriktir($year, ['subjectkey'=>…, 'groupkey'=>…])` — darhol
   sanalarga biriktiriladi.
4. Natija hisobot ko'rsatiladi: biriktirildi / bo'sh qolgan dars / sig'magan
   mavzu (`mavzu::biriktir()` qaytaradigan hisobot).
5. **Parallel guruhga nusxalash**: «shu rejani … guruhlarimga ham qo'llash»
   katakchalari (o'qituvchining shu fandagi boshqa guruhlari) — har biriga
   o'z uchligi yoziladi va alohida biriktiriladi.

Ehtiyot holati: juftlikda `chorak=0` (yillik, choraksiz eski Frappe) qatorlar
bo'lsa — sahifa ogohlantiradi, chunki chorak-chorak saqlash ularni o'chirmaydi
va mavzu ikkilanishi mumkin; tavsiya — to'rtala chorakni shu sahifada qayta
kiritish.

## 5. Avto-biriktirish — dars ochilganda

Talab: «har kun darsni ochganda avto o'sha mavzu biriktirilishi kerak».

**Qaror (tavsiya): kokpit darsni ochganda yozib qo'yadi.** `dars.php` da
`lesson::get_or_create()` dan so'ng, agar `_lesson.topic` BO'SH bo'lsa va
`mavzu::slot_mavzusi()` mavjud bo'lsa — rejadagi mavzu darhol
`_lesson.topic` ga yoziladi va inputda **value** sifatida turadi (placeholder
emas). O'qituvchi xohlasa o'zgartiradi — reja (`_slot.mavzu`) o'zgarmaydi,
faqat fakt. Reja ≠ fakt tamoyili buzilmaydi: yakuniy so'z o'qituvchida.

Izi bilinishi uchun: `_lesson + topicauto INT(1) DEFAULT 0` (1 = KTP'dan avto
yozilgan, o'qituvchi qo'li tegmagan). NEGA KERAK: direktor panelidagi
«mavzu ✓» chipi (fact.hastopic) hozir o'qituvchining intizom signali; avto
yozish uni so'ndiradi. `topicauto` bilan panel xohlasa «avto» va «o'zi yozgan»
ni ajrata oladi; o'qituvchi inputni tahrirlasa `save_lesson` bayroqni 0 ga
tushiradi.

Qo'shimcha nuqtalar (bir xil mantiq):
- `jurnal.php` saqlashida mavzu katagi bo'sh, slotda reja bor → xuddi shu
  avto-to'ldirish (hozirgi placeholder o'rniga value + topicauto=1).
- `jurnal.php` dagi eski per-kurs Excel bloki (faktga yozadigan
  `journal::apply_plan`) **olib tashlanadi**, o'rniga `reja.php` ga havola —
  ikki eshik chalkashligi tugaydi. (Yozilgan eski faktlarga tegilmaydi.)

## 6. Ruxsatlar

Yangi capability KERAK EMAS:
- **O'qituvchi**: faqat o'z juftliklari — tekshiruv `_slot.teacheruserid`
  orqali (sahifa server tomonda qotiradi, `oqituvchi.php` naqshi).
- **Zavuch/direktor**: `local/targetzenit:viewteachers` — istalgan juftlikni
  ko'radi va tahrirlaydi (zavuchning tuzatish yo'li, 3-bo'lim).
- `local/targetzenit:push` endi mavzuga ALOQASIZ (push_mavzular o'chadi);
  jadval/kalendar sinxroni uchun qolaveradi.

## 7. O'zgaradigan fayllar xaritasi

| Fayl | O'zgarish |
|---|---|
| `db/install.xml` + `db/upgrade.php` | `_mavzu.muallifid`, `_lesson.topicauto`; yangi savepoint |
| `version.php` | versiya +1 (YYYYMMDDXX, joriy 2026120406 dan katta) |
| `classes/reja.php` (YANGI) | juftliklar, slotlar ro'yxati, birlashtirib saqlash, Excel namuna generatsiyasi + o'qish, nusxalash |
| `reja.php` (YANGI) | sahifa: tanlov + jadval-forma + Excel + hisobot |
| `classes/external/push_mavzular.php` | **O'CHIRILADI** (Frappe uziladi) |
| `db/services.php` | `local_targetzenit_push_mavzular` olib tashlanadi + upgrade'da `servis::sinxronla()` |
| Frappe `target_zenit` (alohida repo/deploy) | `moodle_mavzu.py` push yo'llari (hook, cron, sahifa tugmasi) o'chiriladi |
| `dars.php`, `classes/lesson.php` | ochilganda avto-yozish, topicauto |
| `jurnal.php` | avto-to'ldirish; eski Excel bloki → havola |
| `classes/output/maket.php` | ichtablar: «O'quv rejam» |
| `lang/tools/strings.py` → gen.py | ~30 yangi kalit (en/uz/ru) |
| `styles.css` | reja jadvali kataklari (mavjud tz-/tzp- tizimida) |

## 8. Bosqichlar

1. **DB + servis**: muallifid/topicauto, `classes/reja.php`;
   `push_mavzular` o'chirish + services.php dan chiqarish.
2. **Sahifa**: tanlov, jadval-forma, saqlash+biriktirish hisoboti, nav.
3. **Excel**: juftlikka moslashgan namuna generatsiyasi (chorak varaqlari,
   sanalar bilan) + o'qish (PhpSpreadsheet allaqachon bor), nusxalash.
4. **Avto-biriktirish**: dars.php / jurnal.php, eski jurnal-Excel ni almashtirish.
5. **Til + lint + deploy (Moodle)**: strings.py, `php -l` (lokalda runtime
   YO'Q — haqiqiy tekshiruv proddagina, deploy: push faqat Munisa33).
6. **Frappe'ni uzish** (Moodle deploy'idan KEYIN): `moodle_mavzu.py`
   hook/cron/tugma o'chiriladi; `Oquv Reja` doctype taqdiri — alohida qaror.

## 9. Ochiq savollar (foydalanuvchi tasdiqlashi kerak)

1. **Avto-yozish kuchi**: darsni OCHISH kifoyami (tavsiya, 5-bo'lim) — yoki
   faqat input oldindan to'ldirilib, SAQLAGANDA yozilsinmi? (Ikkinchisida
   «avto» sustroq, lekin hastopic signali toza qoladi.)
2. **Joylashuv**: «Darslarim» sub-tabi (tavsiya) yoki top-bar'da alohida tab?
3. Dars turi ro'yxati erkin matnmi yoki select (yangi mavzu / mustahkamlash /
   takrorlash / nazorat)?
4. **Frappe `Oquv Reja` moduli taqdiri**: push uzilgach Frappe'dagi doctype,
   `/app/oquv-reja-yuklash` sahifasi va mavjud reja yozuvlari nima bo'ladi —
   o'qish uchun qoladimi, yoki eski LMS qatlami kabi butunlay tozalanadimi?
5. **Moodle'dagi eski (Frappe davri) `_mavzu` qatorlari**: qoladimi (tavsiya —
   biriktirilgan mavzular uzilib qolmasin, o'qituvchi tahrirlaganda egalik
   o'tadi), yoki toza boshlanadimi?

~~ESKI 2-savol (zavuch-Frappe to'qnashuvi)~~ — HAL BO'LDI: Frappe uziladi,
to'qnashuv yo'q.
