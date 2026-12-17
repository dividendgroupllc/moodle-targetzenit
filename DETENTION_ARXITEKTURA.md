# DETENTION — arxitektura

**Sana:** 2026-12-16 (nom 2026-12-17 da «Detention» ga o'zgardi) · **Versiya:** 0.95.0 (2026121700)

## 1. Nima bu

Uy vazifani bajarmagan yoki darsda xulqi buzilgan o'quvchi **darsdan keyin
qoldiriladi**. Chora hamma joyda — interfeys, bildirishnoma, kod — **«Detention»**
deb ataladi (2026-12-17 qarori; dastlabki nom «Club» edi, u butunlay olib tashlandi).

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
| `sana`, `boshvaqt`, `tugashvaqt`, `xona` | detention qachon va qayerda (sozlamadan ko'chiriladi) |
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

- **Detention kuni** butun forma uchun bitta, setka tepasidagi `tz-det-bar` da
  (amalda o'qituvchi hammani bir kunga qoldiradi; har qatorga sana qo'yish
  setkani shishirardi).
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

Site administration → Plugins → Local plugins → Target Zenit → **Detention**:
`detentionstart`, `detentionend`, `detentionroom`. Vaqt yozuv yaratilganda **ko'chiriladi** —
sozlama keyin o'zgarsa eski yozuvlar o'z vaqtini saqlaydi.

## 8. Keyingi bosqich (hali yo'q)

- Takroriy detention → avto-xavotir (`xavotir_avto`) yoki tutor majburiyati.
- Detention davomatini turniket (Face ID) bilan solishtirish.
- Frappe tomoniga chiqarish — hozir **kerak emas**: intizom dars jarayonining
  qismi, ya'ni Moodle'da yashaydi (FRAPPE↔MOODLE chegarasi qarori).
