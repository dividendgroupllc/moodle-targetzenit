# DETENTION — arxitektura

**Sana:** 2026-12-16 · **Versiya:** 0.95.3 (2026121712)

> Tarix: 0.95.0 (2026121700) da nom «Club» edi va detentionning o'z vaqti bor
> deb o'ylangandi. 2026-12-17: nom «Detention» ga o'zgardi va vaqt JADVALDAN
> olinadigan bo'ldi — 2026121710 upgrade qadami mavjud jadvalga `slotid`,
> `clubcourseid`, `clubname`, `lessonno`, `masuluserid` maydonlarini qo'shadi
> va eski `detentionstart/end/room` sozlamalarini o'chiradi. 0.95.2 da
> «faqat ENGLISH/MATH CLUB» deb o'ylangandi — 2026-12-17: YO'Q, kechki
> blokdagi HAMMA dars detention (0.95.3).

## 1. Nima bu

Uy vazifani bajarmagan yoki darsda xulqi buzilgan o'quvchi **darsdan keyin
qoldiriladi**. Chora hamma joyda — interfeys, bildirishnoma, kod — **«Detention»**
deb ataladi (2026-12-17 qarori; dastlabki nom «Club» edi, u butunlay olib tashlandi).

**Detentionning o'z vaqti/xonasi YO'Q — u JADVALDAGI KECHKI DARS**
(2026-12-17 da prod bazasida tekshirildi). Prodda para panjarasi:

| para | vaqt | izoh |
|---|---|---|
| 1–8 | 09:00–15:40 | kunduzgi darslar |
| **9** | **16:10–16:50** | **kechki blok = detention o'rni** |
| **10** | **16:55–17:35** | **kechki blok = detention o'rni** |

Kechki blokda HOMEWORK, EXTRA, MATH CLUB, ENGLISH CLUB, BOOK CLUB, PHYSICS,
RUS, GER, CHESS … — hamma fan uchraydi va **hammasi detention o'rni bo'la
oladi**. Shuning uchun FAN bo'yicha filtr YO'Q, faqat VAQT: sozlamadagi
`detentionfrom` (standart 16:00) dan keyin boshlanadigan har qanday slot.

**Tanlagich qamrovi** (7 kunlik oyna, aks holda 14 kunda ~258 slot chiqadi):
- **Shu sinfning** kechki darslari — bola odatda o'sha yerda qoladi
- **Sinflararo** guruhlar: `MATH CLUB 5-6`, `MATH High 5`,
  `BOOK CLUB 5A+5B (qo'shma)` — ularga istalgan sinfdan bola qo'shiladi
- **BOSHQA sinfning o'z darsi chiqarib tashlanadi**: 9B o'quvchisini
  10A ning matematikasiga qoldirib bo'lmaydi (`sinf_guruhimi()` —
  «raqam + harf + (» naqshi). Shusiz ro'yxat 222 ta bo'lib ketardi.

Bu **intizom chorasi, baho emas** — shuning uchun `local_targetzenit_record`
(yo'qlama/baho) ichiga qo'shilmadi: detention kuni, o'z davomati va bekor qilinishi
bor, o'quvchining jadvalida alohida satr bo'lib ko'rinadi.

## 2. Oqim

```
dars.php (kokpit)            detentionlar.php (navbatchi)     oquvchi_portal.php
«Detentionga» tugmasi  ────►  kim keldi / kelmadi       ◄────  o'quvchi va ota-ona
  + sabab + izoh                                               (jadval, BUGUN kartasi)
  + detention kuni
        │
        └──► bildirishnoma ──► o'quvchi akkaunti + Guardian akkauntlari
                               (popup + tzpush + email)
```

## 3. Ma'lumot modeli

`local_targetzenit_detention` (bitta yozuv = bitta qoldirish):

| maydon | ma'no |
|---|---|
| `userid`, `courseid`, `lessonid` | kim, qaysi fan, qaysi darsda qoldirildi |
| `slotid`, `clubcourseid`, `clubname` | jadvaldagi qaysi club darsi (`_slot`) |
| `sana`, `lessonno`, `boshvaqt`, `tugashvaqt`, `xona`, `masuluserid` | **slotdan NUSXA** — jadval keyin o'zgarsa, aytilgan vaqt o'zgarmaydi |
| `sabab` | `uv` \| `xulq` \| `kechikish` \| `boshqa` |
| `izoh` | erkin matn — **o'quvchi ham ko'radi** |
| `holat` | `belgilandi` \| `keldi` \| `kelmadi` \| `bekor` |
| `bergankim` | qoldirgan o'qituvchi |
| `belgilagankim`, `belgiladivaqt` | davomatni/bekorni kim va qachon belgiladi |

**Qoidalar:**
- Bitta darsda bitta o'quvchiga **bitta faol** yozuv — takror saqlansa
  yangilanadi, ikkinchi qator ochilmaydi (`detention::qoldir`).
- **Bekor qilish yozuvni o'chirmaydi**: holat `bekor` bo'ladi — intizom tarixi
  dalil sifatida qoladi (`oquvchi360` statistikasi `bekor` ni sanamaydi).
- Bildirishnoma **faqat yangi** belgilanganda ketadi (takror saqlashda spam yo'q).

## 4. O'qituvchi tomoni (dars.php)

Setkada **«Detention» ustuni** — izoh ustunidan OLDIN (foydalanuvchi talabi):
checkbox-tugma, belgilansa ostida **sabab tanlagichi + izoh** ochiladi (CSS,
JS yo'q — `.tz-det-chk:checked ~ .tz-det-more`).

- **Detention darsi** (slot) butun forma uchun bitta, setka tepasidagi
  `tz-det-bar` da: «18.12 (Ju) 16:10 · EXTRA Math 5-6 · Matyaqubov». Ro'yxat
  ikki guruhga bo'lingan — **«O'z fanim»** (club guruhi nomida shu fan bor)
  va **«Boshqa fanlar»**: o'qituvchi avval o'z fanining clubiga qoldiradi,
  o'z fanidan club bo'lmasa boshqasiga ham qoldira oladi.
- Jadvalda yaqin 14 kunda club bo'lmasa — ogohlantirish chiqadi (zavuch
  jadvalga qo'shishi kerak).
- Belgisi **olinib** saqlansa — faol yozuv **bekor** bo'ladi (xato bosilganini
  o'sha yerdan qaytarish mumkin).
- `detform=1` yashirin maydoni: mavzu formasi saqlanganda detentionlar bekor bo'lib
  ketmasligi uchun (sahifada ikki forma bor — `dars.php` izohiga qarang).

## 5. O'quvchi / ota-ona tomoni

- **BUGUN paneli** — «Detentionlar» kartasi (bugundan +14 kun); bo'sh bo'lsa karta
  umuman chizilmaydi.
- **Dars jadvali** — setkaning pastki **«Detention» qatori** (desktop) va kun
  lentasidagi binafsha satr (telefon). Detention darsga bog'lanmagan, shuning uchun
  dars raqami yo'q — alohida qator.
- **Nav belgisi** — «Jadval» tabida kutilayotgan detentionlar soni.
- Ota-ona Guardian akkaunti bilan ham, farzand akkaunti bilan ham ko'radi.

## 6. Detention navbatchisi (detentionlar.php)

Kun bo'yicha ro'yxat: kim qolishi kerak, sababi, qoldirgan o'qituvchi;
`keldi`/`kelmadi` tugmalari bitta formada saqlanadi. Ruxsat: dars o'tadigan
o'qituvchi yoki `viewteachers` (zavuch/direktor). Menyuda: o'qituvchi tabi
`detention`, direktor qobig'ida «Boshqaruv» bo'limida.

**DIQQAT — `detid`:** `detention::kun()` qatori `user_picture()`/`fullname()`
uchun `u.*` rasm maydonlari bilan keladi, ya'ni `id` = **o'quvchi** id si.
Detention yozuvining id si **`detid`** da — aks holda `d.id` va `u.id` to'qnashib,
forma nomlari va bekor havolasi xato id ga ishlardi.

## 7. Sozlamalar

Site administration → Plugins → Local plugins → Target Zenit → **Detention** →
`detentionsubjects`: jadvalda qaysi FAN nomi club hisoblanishi (har satrda
bittadan; standart `EXTRA` va `Club`). Yangi club ochilsa shu ro'yxatga
qo'shiladi — kodga tegilmaydi.

## 8. Keyingi bosqich (hali yo'q)

- Takroriy detention → avto-xavotir (`xavotir_avto`) yoki tutor majburiyati.
- Detention davomatini turniket (Face ID) bilan solishtirish.
- Frappe tomoniga chiqarish — hozir **kerak emas**: intizom dars jarayonining
  qismi, ya'ni Moodle'da yashaydi (FRAPPE↔MOODLE chegarasi qarori).
