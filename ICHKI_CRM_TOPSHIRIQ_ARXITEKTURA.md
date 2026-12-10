# Ichki CRM, 2-ustun: TOPSHIRIQ tizimi (ish yuklash) — qatlamma-qatlam tahlil

> Sana: 2026-12-10. Holat: **1-bosqich (MVP) KODI YOZILDI (0.87.0, savepoint
> 2026121110)** — jadvallar (ish/ish_ijro/ish_qadam), `classes/ish.php`
> (matritsa+hayot sikli+fayl), `ishlarim.php` (inbox), `ish.php` (karta+
> matritsa), `ish_yangi.php`, portal `?view=ishlar`, push 15 kalit +
> `ish_digest` cron (08:00).
> **2-bosqich (davriy majburiyatlar, 9-bo'lim) HAM YOZILDI (savepoint
> 2026121130)**: `majburiyat` jadvali + seed (tutor yo'qlamasi 10:00 →
> zavuch+direktor, psixolog kunligi 17:30 → zavuch), `classes/majburiyat.php`
> (nishon/qabul, avto-tekshiruv yoqlama_guruh — tutor_yoq jadvalidan,
> psix_kunlik — faqat sonlar), `task/majburiyat_cron` (har 30 daqiqa 06-20:
> ochish→avto-yopish→1 soat eslatma→kechikdi + rahbarga jamlama),
> `majburiyatlar.php` (kunlik matritsa + kodsiz boshqaruv formasi).
> Ichki CRM endi IKKI USTUN: (1) Xavotir→Ish (o'quvchi muammosi,
> `ICHKI_CRM_ARXITEKTURA.md`) va (2) **Topshiriq** (odamga yuklangan ish — shu
> hujjat). Ikkalasi BITTA "Mening ishlarim" inbox'iga tushadi.
> Naqshlar kodda tayyor: fayl — `material.php` (File API, save_upload) +
> `lib.php:181` (pluginfile), push — `bildirishnoma.php`, o'quvchi —
> `oquvchi_portal.php` (view tizimi), tutor — `local_targetzenit_tutor`.

---

## 1. Kontseptsiya

**Topshiriq** = bir odam (beruvchi) boshqa odam(lar)ga (ijrochi) yuklagan aniq
ish: matn + muddat + fayl(lar) → ijrochi bajaradi (natija fayli bilan) →
beruvchi tasdiqlaydi. Og'zaki "aytib qo'ydim" o'rniga: har ish yozma, muddatli,
kuzatuvli, eslatmali.

**Xavotir-ishdan farqi:** xavotir O'QUVCHI atrofida (muammo), topshiriq ODAM
atrofida (vazifa). Xavotir-ish ham mas'ulning inbox'ida "topshiriq kabi"
ko'rinadi, lekin alohida obyekt bo'lib qoladi.

**Uy vazifasidan farqi:** darsga oid vazifa (homework) Moodle topshiriq/UV
tizimida qoladi. Bu yerdagi topshiriq — TASHKILIY ish ("hujjat olib kel",
"tadbirga tayyorlan", "hisobot topshir"). UI nomlari farqlanadi:
o'quvchi portalida "Vazifalar" (UV) va "Topshiriqlar" alohida.

## 2. Yo'nalish matritsasi — kim kimga yuklaydi

Ikki rejim: **Buyruq** (yuqoridan pastga — ijrochi RAD ETA OLMAYDI) va
**So'rov** (teng yoki pastdan yuqoriga — ijrochi qabul qiladi yoki sabab
bilan rad etadi).

Ierarxiya: `CEO → Direktor → Zavuch → {Tutor, O'qituvchi} → O'quvchi`
(tutor va o'qituvchi TENG daraja).

| Beruvchi ↓ \ Ijrochi → | CEO | Direktor | Zavuch | Tutor | O'qituvchi | O'quvchi |
|---|---|---|---|---|---|---|
| **CEO** | o'ziga | Buyruq | Buyruq | Buyruq | Buyruq | — |
| **Direktor** | So'rov | o'ziga | Buyruq | Buyruq | Buyruq | Buyruq* |
| **Zavuch** | — | So'rov | So'rov (teng zavuch) | Buyruq | Buyruq | Buyruq |
| **Tutor** | — | — | So'rov | So'rov | So'rov | Buyruq (faqat O'Z sinfi) |
| **O'qituvchi** | — | — | So'rov | So'rov | So'rov | Buyruq (faqat o'zi dars beradigan guruh) |
| **O'quvchi** | — | — | — | — | — | — (hech kimga) |

\* Direktor/zavuch o'quvchiga istalgan sinfdan yuklaydi (rahbariyat cheklovsiz).

- Daraja aniqlash: mavjud capability'lar + `local_targetzenit_tutor` + Designation
  rol sinxroni. Kod markazda: `topshiriq::yonalish($beruvchi, $ijrochi)` →
  `buyruq` | `sorov` | `taqiq`.
- **O'z-o'ziga topshiriq** ruxsat (shaxsiy eslatma) — bildirishnomasiz,
  tasdiqlash bosqichisiz (bajarildi = yopiq).
- Pastdan yuqoriga buyruq YO'Q — faqat so'rov; rad etilsa beruvchi o'z
  rahbari orqali rasmiylashtirаdi (eskalatsiya tugmasi: "zavuchga uzatish").

## 3. Hayot sikli (state machine)

```
yangi ──(ijrochi ochdi)──► korildi
korildi ──[sorov: qabul/rad(sabab)]──► jarayonda | rad(yopiq)
korildi ──[buyruq: avto-qabul]──► jarayonda
jarayonda ──(ijrochi: "bajardim" + izoh + natija fayllari)──► bajarildi
bajarildi ──(beruvchi: tasdiq)──► yopiq
bajarildi ──(beruvchi: qaytarish + sabab MAJBURIY)──► jarayonda (qaytarish_soni+1)
istalgan ochiq holat ──(beruvchi: bekor + sabab)──► bekor (yopiq)
```

- `korildi` avtomatik (ijrochi topshiriq sahifasini ochganda) — beruvchi
  "o'qildi/o'qilmadi"ni ko'radi (Telegram naqshi, ishonch uchun muhim).
- **Muddat majburiy.** Default taklif +3 kun, soati default 18:00
  (Asia/Tashkent). O'tmishga muddat — validatsiya xatosi.
- **Tasdiqlash bosqichi majburiy** (o'z-o'zidan tashqari) — "bajarildi" degani
  bilan ish yopilmaydi; anti-gaming (sotuv nazorati saboqlari).
- 3-marta qaytarilganda ijrochining rahbariga avto-signal (nizo belgisi).

## 4. Qatlamma-qatlam tahlil

### 4.1 Direktor / CEO qatlami
- **Beradi:** istalgan xodimga buyruq; ommaviy rejim (4.6) — "barcha
  o'qituvchilar", "barcha tutorlar", tanlab ro'yxat.
- **Ko'radi:** butun tizim — barcha topshiriqlar jadvali (filtr: beruvchi,
  ijrochi, holat, muddati o'tgan), xodim kesimi (kimda nechta ochiq/kechikkan).
- **Oladi:** CEO'dan buyruq; zavuchdan so'rov; eskalatsiya signallari
  (muddati 2+ kun o'tganlar, 3-qaytarish nizolari).
- Murojaat moduli bilan kesishma: ota-ona murojaati bo'yicha direktor xodimga
  topshiriq ochishi mumkin — topshiriqda `manba_turi=murojaat, manba_id` maydoni
  (ixtiyoriy bog'), murojaat sahifasida "Topshiriq ochish" tugmasi (2-bosqich).

### 4.2 Zavuch qatlami
- **Beradi:** tutor/o'qituvchiga buyruq (asosiy oqim: "chorak baholarini
  muddatgacha kiriting", "KTP yangilang"); o'quvchiga buyruq (istalgan sinf).
- **Ko'radi:** o'z bergan topshiriqlari + barcha o'qituvchi/tutor/o'quvchi
  topshiriqlari (nazorat rejimi `ishhammasi` cap bilan); kechikish dashboardi.
- **Oladi:** direktordan buyruq; tutor/o'qituvchidan so'rov ("sinfxona jihozi
  kerak", "dars almashtirish").
- **Eskalatsiya qabul markazi:** xodim topshirig'i muddatdan 2 kun o'tsa —
  zavuchga push; o'quvchi topshirig'i o'tsa — tutorga push.

### 4.3 Tutor qatlami
- **Beradi:** O'Z sinfi o'quvchilariga buyruq (sinf aniqlanishi:
  `local_targetzenit_tutor` joriy yil bo'yicha; ommaviy: "butun sinfim");
  o'qituvchi/zavuchga so'rov.
- **Ko'radi:** o'z sinfi o'quvchilarining BARCHA topshiriqlarini (boshqalar
  bergan ham — sinf rahbari sifatida nazorat) + o'zi berganlari/olganlari.
- **Oladi:** rahbariyatdan buyruq, o'qituvchilardan so'rov ("Alisher bilan
  gaplashing, darsga tayyorgarliksiz kelyapti" — yoki bu XAVOTIR bo'lishi
  kerak: UI da so'rov formasi "bu o'quvchi muammosimi?" deb xavotirga
  yo'naltiradi, 6-bo'lim).

### 4.4 O'qituvchi qatlami
- **Beradi:** o'zaro so'rov ("slaydlaringizni bering", "darsimni qoplang");
  tutorga so'rov; O'ZI DARS BERADIGAN guruh o'quvchisiga buyruq (tekshiruv:
  `journal::my_courses` → shu guruhda o'quvchi bormi).
- **Oladi:** rahbariyat buyruqlari, hamkasb so'rovlari.
- Rad etish huquqi faqat so'rovlarda, sabab majburiy (≥10 belgi).

### 4.5 O'quvchi qatlami
- **Faqat ijrochi.** Rad eta olmaydi; izoh yoza oladi ("kasal edim") va
  "bajardim" + fayl yuklaydi.
- **Ko'radi:** faqat O'Z topshiriqlarini — `oquvchi_portal.php` ga yangi view
  `topshiriqlar` (Vazifalar/UV dan ALOHIDA bo'lim; portalda boshqa o'quvchi
  ko'rinmaydi qoidasi saqlanadi).
- Push: PWA obunasi bor o'quvchilarga; yo'qlarga portal badge + (2-bosqich)
  ota-onaga Telegram emas — 1-bosqichda faqat ichki.
- O'quvchi topshirig'ining tasdiqlovchisi = beruvchi; muddat o'tsa tutorga signal.

### 4.6 Ommaviy topshiriq (to'plam)
- Bitta matn/muddat/fayllar → N ijrochi: har biriga ALOHIDA ijro qatori
  (3.2-jadval), beruvchi **matritsa** ko'radi: kim ko'rdi/bajardi/kechikdi, % bar.
- Nishon tanlash: rol bo'yicha (barcha o'qituvchi/tutor — `rol_egalari` dan),
  sinf bo'yicha (o'quvchilar), qo'lda ro'yxat (117 tagacha, batch insert).
- Tasdiqlash ommaviyda ham individual (yoki "hammasini tasdiqlash" tugmasi).
- Bekor qilish to'plamni butunlay yoki bitta ijrochini.

## 5. Ma'lumotlar modeli (db/install.xml ga 3 jadval)

### 5.1 `local_targetzenit_topshiriq` — topshiriq (to'plam boshi)
| Maydon | Izoh |
|---|---|
| sarlavha (char 255), matn (text) | |
| beruvchiid (int) | |
| rejim (char 8) | `buyruq` \| `sorov` (yaratishda matritsadan hisoblanadi; aralash to'plamda har ijrochida o'zi — 5.2 da) |
| muddat (int unix) | majburiy |
| manba_turi (char 16), manba_id (int) | NULL \| `murojaat` \| `xavotir_ish` \| `shablon` (2-B) |
| ommaviy (int 1), bekor (int 1), bekorsabab (text) | |
| timecreated, timemodified | |

### 5.2 `local_targetzenit_topshiriq_ijro` — har ijrochiga qator
| Maydon | Izoh |
|---|---|
| topshiriqid (FK), ijrochiid (int) | UNIQUE(topshiriqid, ijrochiid) — dublikat himoya |
| ijrochi_turi (char 8) | `xodim` \| `oquvchi` (ruxsat/portal uchun tez filtr) |
| rejim (char 8) | shu juftlik uchun buyruq/sorov |
| holat (char 16) | `yangi` \| `korildi` \| `jarayonda` \| `bajarildi` \| `yopiq` \| `rad` \| `bekor` |
| korildivaqti, qabulvaqti, bajarildivaqti, yopilganvaqti (int) | |
| qaytarish_soni (int), radsabab (text) | |
| tasdiqlovchiid (int) | default=beruvchi; beruvchi ketsa rahbariga o'tadi |
| timemodified | |

### 5.3 `local_targetzenit_topshiriq_qadam` — xronologiya (o'zgartirilmas)
| Maydon | Izoh |
|---|---|
| ijroid (FK 5.2 ga) | har ijrochi bilan alohida ip; beruvchi hammasini ko'radi |
| turi (char 16) | `izoh` \| `holat` \| `fayl` \| `qaytarish` \| `eskalatsiya` |
| matn (text), userid, vaqt | INSERT-only |

Indekslar: ijro(ijrochiid, holat), ijro(topshiriqid), topshiriq(beruvchiid),
qadam(ijroid).

## 6. Xavotir tizimi bilan tutashuv

- "Mening ishlarim" inbox'ida ikkalasi: xavotir-ishlar (men mas'ul) +
  topshiriqlar (menga yuklangan) + men berganlar — bitta sahifa `ishlarim.php`,
  3 tab. Badge = ochiq topshiriqlar + ochiq ishlar yig'indisi.
- O'qituvchi tutorga "o'quvchi haqida" so'rov yozmoqchi bo'lsa UI savol beradi:
  **"Bu o'quvchidagi muammomi? → Xavotir yozing"** (xavotir o'quvchi
  kartochkasiga tushadi, tahlilga kiradi) — topshiriq esa odamga ish. Chalkashlik
  asosiy UX xavfi, forma boshidayoq ajratiladi.
- Xavotir-ishdan topshiriq ochish (2-B): ish sahifasida "Topshiriq ochish"
  (masalan, tutor o'quvchiga reja beradi) — manba_turi=xavotir_ish, ish
  xronologiyasiga qadam tushadi.

## 7. Fayl almashinuv (Moodle File API — material.php naqshi)

- Component `local_targetzenit`, ikkita filearea:
  **`topshiriq`** (beruvchi fayllari, itemid=topshiriqid) va
  **`topshiriq_natija`** (ijrochi fayllari, itemid=ijroid).
- Cheklovlar: fayl ≤ 20 MB, bitta tomonda ≤ 10 fayl; taqiq: .exe .bat .sh .php
  (mimetype + kengaytma ikkala tekshiruv); ruxsat ro'yxati emas, qora ro'yxat
  (hujjat/rasm/video/audio/arxiv erkin).
- `lib.php::local_targetzenit_pluginfile` ga yangi tarmoq: ruxsat FAQAT
  beruvchi + (natija uchun shu ijrochi / topshiriq uchun barcha ijrochilar) +
  `ishhammasi` egalari + o'quvchi ijrochining tutori.
- Fayl o'chirish: faqat o'z fayli, faqat topshiriq ochiq payt; yopiq/bekor —
  hamma narsa muzlaydi (arxiv-audit).
- Har yuklash/o'chirish qadam (turi=fayl) sifatida xronologiyaga.
- O'quvchi yuklashi mobil qobiqda ishlashi SHART (input type=file — PWA'da
  kamera/galereya ochiladi); audio yozish ilova ichida imkonsizligi ma'lum
  ([[moodle-mobil-ilova]]) — ovozli hisobot talab qilinmasin.

## 8. Bildirishnoma va eslatmalar

`bildirishnoma.php` ga yangi hodisalar (hammasi push message_tzpush + badge):

| Hodisa | Kimga | Qachon |
|---|---|---|
| topshiriq_yangi | ijrochi(lar) | yaratilganda (ommaviyda batch, 1 soniya oraliq throttle) |
| topshiriq_sorov_javob | beruvchi | qabul/rad |
| topshiriq_bajarildi | tasdiqlovchi | ijrochi belgilaganda |
| topshiriq_tasdiq / qaytarildi | ijrochi | beruvchi qarori |
| topshiriq_izoh / fayl | qarshi tomon | yangi qadam |
| topshiriq_eslatma | ijrochi | muddатga 24 soat qolganda (cron) |
| topshiriq_kechikdi | ijrochi + beruvchi | muddat o'tganda |
| topshiriq_eskalatsiya | zavuch (xodim) / tutor (o'quvchi) | muddatdan 2 kun o'tganda |
| topshiriq_okilmadi | beruvchi | 48 soat `yangi` holatda qolsa |

**Kunlik digest** (cron 08:00 Tashkent): har foydalanuvchiga bitta push —
"Bugun muddati: N ta, kechikkan: M ta" (push-bombardimon o'rniga jamlama;
hodisa pushlari faqat muhimlarida — yangi/qaytarildi/eskalatsiya).
Menyuda badge: `bosh.php` va portal navigatsiyasida ochiq ishlar soni.

## 9. DAVRIY MAJBURIYATLAR — hisobotlarni avtomatlashtirish

Foydalanuvchi talabi (2026-12-10): takrorlanadigan xizmat ishlari CRM'da
avtomatlashsin. Misollar: **tutor har kuni o'z guruhlarini yo'qlama qiladi va
zavuch+direktorga hisobot beradi; psixolog qilgan ishlari haqida navbatchiga
hisobot beradi**. Bular qo'lda topshiriq emas — **majburiyat** (duty): tizim
o'zi ochadi, ko'pini o'zi tekshiradi.

### 9.1 `local_targetzenit_majburiyat` jadvali (sozlanadigan ro'yxat)
| Maydon | Izoh |
|---|---|
| nom (char 255) | "Kunlik yo'qlama hisoboti", "Psixolog kunlik hisoboti" |
| kimga_turi (char 8), kimga (char 64) | `rol` (shortname — barcha tutorlar) \| `odam` (userid) |
| qabul_qiluvchi (char 255) | hisobot kimga boradi: userid'lar yoki rol (zavuch+direktor; navbatchi — "shu kungi navbatchi" dinamik qiymati, staff jadvalidан) |
| davr (char 16) | `har_ish_kuni` \| `haftalik(kun)` \| `oylik(sana)` \| `chorak` |
| muddat_soat (char 5) | masalan "10:00" (yo'qlama), "17:30" (kunlik hisobot) |
| tekshiruv (char 16) | **`avto`** (ma'lumotdan — 9.3) \| `matn` (hisobot matni majburiy) \| `fayl` (fayl majburiy) \| `belgi` (shunchaki "bajardim") |
| avto_kod (char 32) | avto-tekshiruv funksiyasi kaliti (9.3) |
| faol (int 1) | |

Boshqaruv UI: `ishlarim.php` ichida "Majburiyatlar" sozlamasi (faqat
`ishhammasi`) — direktor/zavuch yangi davriy majburiyat qo'shadi: bu orqali
"shunga o'xshash ishlarning har biri" kod yozmay tizimga kiritiladi.

### 9.2 Ishlash sikli (cron, har kuni ertalab)
1. Kalendar tekshiruvi: bugun **o'quv/ish kunimi** — `local_targetzenit_calendar`
   dan (bayram/dam olishda ochilmaydi; Holiday List yo'qligi bugi saboq bo'lgan).
2. Har faol majburiyat → nishon egalariga bugungi **topshiriq-ijro** qatori
   ochiladi (5.2 jadvalning o'zi, manba_turi=`majburiyat`, muddat=bugun
   muddat_soat). Dublikat himoya: shu majburiyat+ijrochi+sana UNIQUE.
3. Muddatga 1 soat qolganda bajarilmaganlarga push-eslatma.
4. Muddatda: `avto` turi — tekshiruv funksiyasi ishlaydi (9.3): bajarilgan
   bo'lsa avto-yopiladi (tasdiqsiz), bo'lmasa `kechikdi` + qabul qiluvchiga signal.
   `matn/fayl/belgi` turlari — ijrochi o'zi topshiradi, qabul qiluvchi
   matritsada ko'radi (tasdiqlash shart emas, default ko'rildi=yetarli).
5. Qabul qiluvchi dashboardi: bugungi matritsa — har tutor/psixolog qatori:
   ✅ bajarildi (vaqti) / ⏳ kutilmoqda / 🔴 kechikdi. Direktor bitta qarashda
   butun maktab intizomini ko'radi.

### 9.3 Avto-tekshiruv funksiyalari (kod ichida, avto_kod bo'yicha)
| avto_kod | Nima tekshiradi (mavjud ma'lumotdan — hisobot YOZDIRMAY) |
|---|---|
| `yoqlama_guruh` | tutorning joriy yil guruhlari bo'yicha bugungi davomat yozuvlari (`record`/davomat) TO'LIQmi — to'liq bo'lsa hisobot avto-"topshirildi", ustiga qisqa avto-xulosa (keldi/kelmadi soni) qabul qiluvchiga ko'rinadi |
| `psix_kunlik` | psixologning bugungi `psix_suhbat`/`psix_case` faolligi bor-yo'qligi + avto-xulosa ("3 suhbat, 1 yangi ish" — MAZMUNSIZ, faqat soni: maxfiylik buziladi!) |
| `jurnal_baho` | o'qituvchi bugungi darslariga baho/mavzu kiritdimi (davriy nazorat uchun) |

Printsip: **ma'lumot tizimda allaqachon bor ish uchun odamga qo'shimcha
"hisobot yozish" yuklanmaydi** — tizim o'zi hisoblab, rahbarga avto-hisobot
beradi; odam faqat ASOSIY ishini (yo'qlamani o'z joyida qilishni) bajaradi.
Qo'lda hisobot faqat ma'lumoti tizimda yo'q ishlarga (`matn`/`fayl`).

### 9.4 Davriy majburiyat edge-caselari
1. Tutor bugun kasal/ta'tilda (xodim davomatidan ko'rinadi) → majburiyat
   ochiladi lekin `uzrli` belgisi bilan (zavuch matritsada sabab ko'radi);
   o'rinbosar tayinlash qo'lda (zavuch ijrochini almashtiradi).
2. Navbatchi dinamik qabul qiluvchi: bugungi navbatchi aniqlanmasa (jadval
   bo'sh) → zavuchga tushadi + sozlama ogohlantirishi.
3. Guruhida bugun DARS YO'Q tutor (`yoqlama_guruh`) → majburiyat o'sha kunga
   ochilmaydi (jadvaldан tekshiriladi) — yolg'on "kechikdi" bo'lmasin.
4. Yarim kun ishlagan avto-tekshiruv (3 guruhdan 2 tasi yo'qlandi) →
   `qisman` holati, kam qolgan guruhlar ro'yxati pushda.
5. Majburiyat o'chirildi → ertangilari ochilmaydi, bugungi ochiqlari qoladi.
6. Rol bo'yicha nishon — xodim BUGUN rolga kirsa (yangi tutor) ertagadan
   boshlab oladi (cron ochish paytidagi ro'yxat).
7. Chorak ta'tili: calendar'da `tatil` davri → har_ish_kuni majburiyatlar
   ochilmaydi, oylik/choraklik ochiladi.

### 9.5 Boshqa avtomatlashtirish
- **Tizim hodisasidan avto-topshiriq**: murojaat "Ijroda"ga o'tsa mas'ulga;
  xavotir avto-bayroqlari ish ochadi — topshiriq dublikat qilinmaydi.
- Bir martalik shablonlar (chorak oxiri "baholarni yakunlang") — majburiyat
  `davr=chorak` bilan shu tizimning o'zi.

## 10. Sahifalar

| Sahifa | O'zgarish |
|---|---|
| `ishlarim.php` | **YAGONA INBOX**: tablar "Menga" (topshiriq+ish, muddat bo'yicha saralangan, kechikkanlar tepada qizil) / "Men berganlar" (matritsa, kutilayotgan tasdiqlar) / "Xavotir ishlarim". Zavuch+: "Hammasi" nazorat tabi |
| `topshiriq.php?id=&ijro=` | Karta: matn, fayllar, muddat sanog'i, holat tugmalari (rolga qarab), xronologiya + izoh/fayl qo'shish, ommaviyda beruvchiga ijrochilar matritsasi |
| `topshiriq_yangi.php` | Yaratish: nishon tanlash (odam/rol/sinf qidiruv), matritsa tekshiruvi jonli ("bu so'rov bo'ladi — ijrochi rad etishi mumkin" ogohlantirishi), fayl yuklash, muddat (default +3 kun 18:00) |
| `oquvchi_portal.php` | yangi view `topshiriqlar` (+ "bugun" sahifasida blok: "Sizda N ta topshiriq, eng yaqini: ...") |
| `direktor.php` | "Topshiriqlar" bo'limi: xodim kesimi, kechikish reytingi, hajm trendi |

## 11. Edge-case katalogi (qatlam-qatlam)

**Yaratish:**
1. Ijrochi suspend/ishdan ketgan → yaratishda bloklanadi ("nofaol foydalanuvchi").
2. O'quvchi tanlandi, lekin beruvchi unga dars bermaydi va tutor emas → matritsa
   `taqiq` — tugma o'chiq, sabab ko'rsatiladi.
3. Dublikat: shu beruvchi→shu ijrochida bir xil sarlavhali OCHIQ topshiriq bor →
   ogohlantirish (bloklamaydi).
4. Ommaviy "barcha o'qituvchilar" = rol_egalari o'sha paytdagi ro'yxati —
   KEYIN ishga kirgan xodimga avto-qo'shilmaydi (hujjatlashtirilgan qaror).
5. Muddat o'tmishda / 1 yildan uzoq → validatsiya xatosi.
6. O'z-o'ziga + boshqalar aralash ro'yxat → o'ziga ham oddiy ijro qatori,
   lekin push yo'q.

**Hayot sikli:**
7. So'rov 72 soat javobsiz → beruvchiga "javob yo'q" push; beruvchi bekor
   qilishi yoki zavuchga uzatishi mumkin (avto-eskalatsiya YO'Q — so'rov ixtiyoriy).
8. Ijrochi rad etdi, beruvchi rozi emas → "Zavuchga uzatish" tugmasi: zavuchga
   push + topshiriq havolasi; zavuch xohlasa O'ZI buyruq sifatida qayta ochadi
   (yangi topshiriq, manba=eski; eski rad holicha qoladi — tarix buzilmaydi).
9. Qaytarish tsikli: 3-qaytarishda ijrochi rahbariga signal; cheksiz tsikl
   mumkin lekin ko'rinadigan nizo belgisi bilan.
10. Beruvchi bekor qildi, ijrochi allaqachon `bajarildi` → bekor BARIBIR mumkin
    (sabab majburiy), ijrochiga push — mehnati e'tirof etilmagani ko'rinadi,
    direktor nazorat tabida "bajarilgandan keyin bekor" belgisi (anti-abuse).
11. Beruvchi ishdan ketdi → cron nofaol beruvchining ochiq topshiriqlarida
    tasdiqlovchini zavuchga almashtiradi + qadam yozadi.
12. Tasdiqlovchi ham ijrochi ham bitta odam bo'lib qolsa (almashishlar oqibati)
    → tasdiqlash bosqichi tashlab yuboriladi (bajarildi=yopiq).
13. Muddat uzaytirish: faqat beruvchi (yoki ishhammasi), sabab bilan, qadam
    yoziladi; ijrochi so'rashi mumkin (izoh turi) — alohida holat emas.

**O'quvchi qatlami:**
14. O'quvchi guruhdan ketdi/suspend → ochiq topshiriqlari avto-`bekor`
    (sabab="o'quvchi chiqarildi"), beruvchiga push. Lekin tarix o'chmaydi.
15. O'quvchi guruh almashtirdi (maktabda qoldi) → topshiriqlar QOLADI
    (odamga berilgan, guruhga emas); tutor-nazorat yangi tutorga o'tadi.
16. O'quvchi "bajardim" fayl yubormay bosaversa → beruvchi qaytaradi; fayl
    MAJBURIY qilish opsiyasi yaratishda checkbox ("natija fayl talab qilinadi").
17. Portal ochmaydigan o'quvchi (PWA o'rnatmagan) → `korildi` hech kelmaydi —
    beruvchi "o'qilmadi" ni ko'radi, tutorga og'zaki ayttirish zimmasida;
    48-soat o'qilmadi pushi tutorga ham boradi (o'quvchi ijrochilarda).
18. Sinfga ommaviy topshiriq: suspend o'quvchilar avto chiqariladi
    (lesson::students faqat faollar qoidasi).

**Fayl:**
19. 20 MB dan katta video → xato xabari aniq ("videoni qisqartiring yoki
    havola yuboring"); chunking YO'Q (audio bo'lak-yuklash tajribasi faqat
    dars audiosida qoladi).
20. Bir xil nomli ikki fayl → Moodle File API filename to'qnashuvi: nom
    oxiriga (2) qo'shiladi (File doc suffix gotcha ma'lum).
21. Yopiq topshiriqdan fayl ochish — ruxsat o'qishga qoladi (arxiv), yozish yo'q.
22. Ijrochi faylni yuklab "bajardim"ni bosmay chiqib ketdi → fayl saqlangan,
    holat jarayonda qoladi — muammo emas, qadam ko'rinadi.

**Bildirishnoma:**
23. Push obunasi yo'q xodim → faqat badge + digest sahifada; bildirishnoma
    yuborish xatosi (token eskirgan) jim o'tiladi, log yoziladi (mavjud naqsh).
24. Ommaviy 117 kishiga push → navbat bilan (har chaqiruv try/catch, bitta
    xato qolganini to'xtatmaydi).
25. Ikki tab ochiq, ikkisida ham holat o'zgartirildi → optimistic lock:
    holat o'tishi faqat kutilgan eski holatdan (WHERE holat='...'), aks holda
    "yangilang" xatosi.

**Vaqt/yil:**
26. Muddat soati: beruvchi kiritmasa 18:00; hamma hisob Asia/Tashkent
    ([[ozbekiston-vaqti-qoidasi]]), cron server UTC'da — konvertatsiya testda
    tekshiriladi (userdate %d nolsiz tuzog'i ma'lum!).
27. O'quv yili almashdi → topshiriqlar yilga bog'lanmagan; tutor-nazorat
    joriy yil `tutor` jadvalidan qayta hisoblanadi.

## 12. Bosqichli reja (ikkala ustun birga, qayta ko'rilgan)

| Bosqich | Qamrov |
|---|---|
| **1 (MVP)** | Topshiriq yadro: 3 jadval, matritsa, hayot sikli, fayl almashinuv, `ishlarim.php` yagona inbox, `topshiriq.php`/`topshiriq_yangi.php`, portal view, push 9 hodisa + kunlik digest cron, ommaviy rejim |
| **2** | **Davriy majburiyatlar** (9-bo'lim): majburiyat jadvali + cron + avto-tekshiruvlar (`yoqlama_guruh`, `psix_kunlik`) + rahbar matritsasi |
| **3** | Xavotir→Ish ustuni (ICHKI_CRM_ARXITEKTURA.md MVP'si) + inbox'ga ulanish; eskalatsiya avtomatikasi to'liq, murojaat/ish'dan topshiriq ochish, direktor tahlil paneli |
| **4** | Avto-bayroqlar, maqtov, xulq ballari (oldingi reja) |

Topshiriq tizimi 1-bosqichga ko'tarildi (foydalanuvchi urg'usi), xavotir 2-ga.
Texnik konventsiyalar (strings.py, version.php, prod CLI, commit faqat
foydalanuvchi) ICHKI_CRM_ARXITEKTURA.md 8-bo'limida — o'sha ikkala ustunga amal
qiladi.
