# Ichki CRM — jahon tizimlaridan yig'ilgan eng yaxshi funksiyalar katalogi

> Sana: 2026-12-10. Manba: `ICHKI_CRM_TADQIQOT.md` (frappe-bench/apps/target_zenit/)
> — EAB Navigate360, Starfish, SEQTA, CPOMS/MyConcern, ClassDojo/PowerSchool,
> Panorama/Branching Minds tahlili.
> Har funksiya: qaysi tizimdan olingani, bizda holati, ustuvorligi.
> Ustuvorlik: **MVP** (1-bosqich) / **2-B** / **3-B** / **Keyin**.

---

## A. 360° o'quvchi kartochkasi (SEQTA, PowerSchool)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| A1 | Bitta sahifada: baho (FB/BSB/CHSB), davomat, UV, imtihon, sharhlar | SEQTA | ✅ `oquvchi360.php` TAYYOR | — |
| A2 | + Xavotirlar/ishlar tarixi (ruxsatga qarab) | SEQTA, CPOMS | yo'q | **MVP** |
| A3 | + G'amxo'rlik jamoasi bloki: tutor, zavuch, psixolog(bor-yo'qligi faqat) | Starfish | yo'q (tutor jadvali bor) | **MVP** |
| A4 | + Xulq ballari grafigi (ijobiy/salbiy trend) | ClassDojo | yo'q | 3-B |
| A5 | + Ota-ona aloqa jurnali (kim/qachon/nima haqda) | SEQTA | yo'q | 2-B |
| A6 | + Turniket kirdi-chiqdi xulosasi (kech kelish trendi) | — (bizniki) | ma'lumot bor (`checkin`), kartada yo'q | 2-B |
| A7 | Rahbariyat uchun istalgan o'quvchini qidirish (hozir faqat "o'z guruhim") | PowerSchool | qisman | **MVP** |

## B. Xavotir/signal oqimi — Early Alert (Navigate360, CPOMS)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| B1 | **Tez xavotir formasi** (≤2 daqiqa): o'quvchi, kategoriya, daraja, matn — istalgan o'qituvchi, istalgan sahifadan (jurnal/kokpit/360) | CPOMS | yo'q | **MVP** |
| B2 | **Kategoriya → avto-marshrut**: davomat/o'zlashtirish/xulq → tutor; oilaviy/psixologik → psixolog; xavfsizlik → zavuch (sozlanadigan) | Navigate360 | yo'q | **MVP** |
| B3 | **Maqtov (Kudos)** — ijobiy signal ham yoziladi, kartochkada ko'rinadi | Starfish | yo'q | 3-B |
| B4 | Maxfiy belgisi: nozik xavotir faqat tor doiraga (psixolog/zavuch/direktor) | CPOMS | naqsh bor (`psix_case`) | **MVP** |
| B5 | Bir o'quvchiga ochiq ish borida yangi xavotir → o'sha ishga ulanadi (dublikat ish ochilmaydi) | CPOMS | yo'q | **MVP** |
| B6 | **Avto-bayroq qoidalari**: "N kun ketma-ket yo'q", "chorak bahosi X% dan tushdi", "M ta UV topshirilmadi" → avto-xavotir | Navigate360 | ma'lumot bor, dvigatel yo'q | 2-B |
| B7 | Anonim xabar kanali (o'quvchi/xodim nomsiz yozadi) | MyConcern | yo'q | Keyin |

## C. Ish (case) boshqaruvi (CPOMS, Starfish, murojaat modulimiz naqshi)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| C1 | Xavotirdan ish ochish: egasi (mas'ul), muddat (SLA), holat (ochiq/kuzatuvda/yopiq) | Starfish | naqsh bor (`murojaat`, `psix_case`) | **MVP** |
| C2 | **O'zgartirilmas xronologiya**: har izoh/harakat/holat o'zgarishi vaqt tamg'asi bilan, tahrirsiz | CPOMS | yo'q | **MVP** |
| C3 | Yopilish intizomi: yopishda sabab/xulosa majburiy | CPOMS | naqsh bor (murojaat `qaror`) | **MVP** |
| C4 | **Eskalatsiya zinapoyasi**: muddat o'tdi → zavuchga; yana o'tdi → direktorga (push) | Navigate360, murojaatimiz | yo'q | 2-B |
| C5 | Ishlarni bog'lash (aka-uka, bitta hodisa bir nechta o'quvchi) | CPOMS | yo'q | Keyin |
| C6 | Psixologga uzatish tugmasi: oddiy ish → maxfiy `psix_case` ga ko'chadi | CPOMS→DSL | psix_case bor | 2-B |
| C7 | Qayta ochilish kuzatuvi (yopilgan ish 30 kun ichida yana ochilsa belgi) | Branching Minds | yo'q | 3-B |

## D. Aralashuv va natija o'lchovi — MTSS (Panorama, Branching Minds)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| D1 | Ish ichida aralashuv rejasi: nima qilinadi, kim, qachongacha | Branching Minds | yo'q | 2-B |
| D2 | **O'lchanadigan maqsad + natija**: "davomat 60%→85%" — yopishda fakt bilan solishtiriladi | Panorama | yo'q | 3-B |
| D3 | Tier darajasi (1=umumiy, 2=guruh, 3=individual) — hisobotda og'irlik | MTSS | yo'q | 3-B |

## E. Tutor ishi va uchrashuvlar (Starfish, Navigate360)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| E1 | Tutor paneli: o'z sinfi ro'yxati + har birida ochiq ish/signal soni | Starfish caseload | tutor jadvali bor, panel yo'q | **MVP** |
| E2 | 1:1 uchrashuv qaydi (o'quvchi bilan suhbat: sana, mavzu, kelishuv) — ish xronologiyasiga | Navigate360 | `uchrashuv` naqshi bor (chatga bog'liq) | 2-B |
| E3 | Ota-ona suhbati qaydi (tel/yuzma-yuz) — kartochkaga | SEQTA | yo'q | 2-B |

## F. Rahbariyat dashboardlari (Navigate360 caseload analytics)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| F1 | **Direktor/zavuch xavf xaritasi**: ochiq ishlar, muddati o'tganlar, kategoriya/sinf kesimi | Navigate360 | yo'q | **MVP** (sodda ro'yxat), 2-B (tahlil) |
| F2 | Caseload: har mas'ulda nechta ochiq ish, median yopilish vaqti | Navigate360 | yo'q | 2-B |
| F3 | Xavf guruhi ro'yxati: bir nechta signal yig'ilgan o'quvchilar (davomat+baho+xulq) | Panorama | AI tahlil qisman qiladi | 3-B |
| F4 | Trend: oyma-oy signallar soni, kategoriya taqsimoti | Panorama | yo'q | 3-B |

## G. Xulq ballari (ClassDojo, PowerSchool Behavior)

| # | Funksiya | Manba | Bizda | Ustuvorlik |
|---|---|---|---|---|
| G1 | Dars ichida ijobiy/salbiy ball (tez tugmalar, sabab kategoriyasi bilan) | ClassDojo | yo'q | 3-B |
| G2 | Ball → avto-signal (haftada N salbiy ball → tutor xavotiri) | PowerSchool | yo'q | 3-B |
| G3 | Ota-onaga real-time ko'rinishi | ClassDojo | yo'q | Keyin (3-ochiq savol) |

## H. Yetkazish va texnik qatlam (bizda tayyor)

| # | Funksiya | Bizda |
|---|---|---|
| H1 | Push xabarnoma (yangi ish/eskalatsiya/muddat) | ✅ `message_tzpush` + PWA push |
| H2 | Rol sinxroni (Designation→Moodle rol) | ✅ push_roles |
| H3 | Mobil qobiq (telefonda ishlash) | ✅ |
| H4 | Unikal ID (Student idnumber) | ✅ qoida bor |

---

## MVP chegarasi (1-bosqich xulosasi)

**Kiradi:** B1 B2 B4 B5 (xavotir oqimi) + C1 C2 C3 (ish+xronologiya) + A2 A3 A7
(360 kengaytmasi) + E1 (tutor paneli) + F1-soddasi (rahbariyat ro'yxati) + H (tayyor).
**Kirmaydi:** avto-bayroqlar, xulq ballari, MTSS o'lchovi, ota-ona ko'rinishi, anonim kanal.

**Qabul qilingan default qarorlar** (foydalanuvchi o'zgartirishi mumkin):
1. Tutor = mavjud `local_targetzenit_tutor` (guruh rahbari) — yangi rol kerak emas.
2. Kategoriyalar (7): Davomat, O'zlashtirish, Xulq, Sog'liq, Oilaviy/ijtimoiy,
   Xavfsizlik, Boshqa. Marshrut: Davomat/O'zlashtirish/Xulq/Boshqa→tutor,
   Sog'liq→tutor+zavuch, Oilaviy→psixolog (maxfiy), Xavfsizlik→zavuch (maxfiy).
3. Ota-onalar 1-bosqichda KO'RMAYDI (faqat ichki tizim).
4. Xulq ballari 3-bosqichda, boshlang'ich sinflarda pilot.
5. O'quvchi MVPda obyekt (o'zi qatnashmaydi); check-in keyin.
