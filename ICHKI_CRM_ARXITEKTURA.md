# Ichki CRM arxitekturasi — xavotir → ish → natija

> Sana: 2026-12-10. Holat: **MVP KODI YOZILDI (savepoint 2026121140, 0.89.0).**
> Jadval nomlari rejadagidan FARQ qiladi ("ish" nomini topshiriq tizimi olgani
> uchun): kategoriya=`_xkat`, xavotir=`_xavotir`, ish(case)=`_xcase`,
> qadam=`_xcase_qadam`. Kod: `classes/xavotir.php`, sahifalar
> `xavotir_yoz.php` / `xcase.php` / `xavotirlar.php`, 360 kartada "Xavotir va
> ishlar" bo'limi, eskalatsiya `task/xavotir_cron` (08:10).
> **AVTO-BAYROQLAR HAM YOZILDI (2026121141)**: `classes/xavotir_avto.php` —
> 3 qoida (dav: ketma-ket N kun kelmadi tutor_yoq'dan + sabab jadvali oqlovi;
> baho: chorak o'rtachasi ≥X punkt tushdi term_score'dan, chorakda bir marta;
> uv: 2 haftada ≥M bajarilmagan vazifa), parametrlar admin sozlamasida
> (xv_avto_faol/xv_dav_kun/xv_baho_punkt/xv_uv_soni), dublikat himoya
> (avtokod oynasi + "asossiz" 14 kun tinchligi), xavotir_cron ichida ishlaydi.
> Manba: `ICHKI_CRM_FUNKSIYALAR.md` (MVP chegarasi va default qarorlar o'sha yerda),
> tadqiqot: frappe-bench/apps/target_zenit/ICHKI_CRM_TADQIQOT.md.
> Naqsh manbalari (kodda mavjud): `murojaat` (SLA/holat/qaror), `psix_case`
> (maxfiylik), `bildirishnoma` (push), `tutor` (sinf rahbari), `oquvchi360.php`.

---

## 1. Printsiplar

1. **Hamma narsa Moodle plaginda** — o'qituvchi/tutor/zavuch kundalik hayoti shu
   yerda (kokpit, jurnal, 360). Frappe'ga YANGI bog' kerak emas: barcha signal
   manbalari (davomat, baho, UV, turniket) allaqachon Moodle'da. Identifikatsiya
   doim `user.idnumber` (unikal ID qoidasi).
2. **Bitta o'quvchi — bitta ochiq ish** (kategoriyadan qat'i nazar emas:
   *kategoriya bo'yicha* bitta ochiq ish). Yangi xavotir ochiq ishga ulanadi.
3. **Xronologiya o'zgartirilmas** — qadamlar faqat qo'shiladi (CPOMS modeli),
   tahrir/o'chirish yo'q (psix_suhbat'dan farqli).
4. **Maxfiylik ikkita qatlam**: oddiy (dars beruvchi o'qituvchilar + tutor +
   rahbariyat ko'radi) va maxfiy (faqat mas'ul + zavuch + direktor + psixolog).
   Psixologik ishlar bu tizimga YOZILMAYDI — ular `psix_case`da qoladi; bu yerda
   faqat "psixologga uzatildi" degan yopiq izi qoladi.
5. **Murojaat moduliga tegilmaydi** — u ota-ona↔rahbariyat kanali (Frappe'da
   manba). Ichki CRM esa xodimlar orasidagi oqim. Kesishgan joy: direktor xavf
   xaritasida ikkalasi yonma-yon ko'rinadi.

## 2. Rollar va ruxsatlar (db/access.php ga yangi capability'lar)

| Capability | Kimga (push_roles orqali Designation'dan) | Nima beradi |
|---|---|---|
| `local/targetzenit:xavotiryozish` | barcha o'qituvchi/tutor/xodim | Xavotir yozish (B1) |
| `local/targetzenit:ishyuritish` | tutor, zavuch | O'ziga biriktirilgan ishlarni yuritish |
| `local/targetzenit:ishhammasi` | zavuch, direktor, CEO | Barcha (maxfiy ham) ishlarni ko'rish/qayta biriktirish |

- Tutor aniqlash: `local_targetzenit_tutor` (yil+guruh→userid). O'quvchining
  guruhi → tutor. Guruhsiz o'quvchi → default mas'ul zavuch.
- `rahbarmi()` naqshi `murojaat.php` klassidan olinadi.

## 3. Ma'lumotlar modeli (db/install.xml ga 4 jadval)

### 3.1 `local_targetzenit_kategoriya` — sozlanadigan marshrut
| Maydon | Izoh |
|---|---|
| nom (char 100) | Davomat, O'zlashtirish, Xulq, Sog'liq, Oilaviy/ijtimoiy, Xavfsizlik, Boshqa (seed) |
| marshrut (char 16) | `tutor` \| `zavuch` \| `psixolog` — default mas'ul qoidasi |
| maxfiy (int 1) | 1 = ish avtomatik maxfiy (Oilaviy, Xavfsizlik) |
| sla_kun (int) | ish ochilganda muddat (default 3 ish kuni) |
| faol (int 1), tartib (int) | |

Seed CLI: `cli/crm_seed.php` (idempotent, servis funksiyalari naqshida).

### 3.2 `local_targetzenit_xavotir` — signal (flag)
| Maydon | Izoh |
|---|---|
| studentuserid, studentidnumber | o'quvchi (idnumber — Frappe Student.name) |
| kategoriyaid (FK) | |
| turi (char 8) | `xavotir` \| `maqtov` (maqtov 3-bosqichda yoqiladi, maydon hozirdan) |
| daraja (char 8) | `past` \| `orta` \| `yuqori` |
| matn (text) | nima kuzatildi (majburiy, ≥20 belgi) |
| manba (char 16) | `qolda` \| `avto` (2-B qoidalari uchun), qoida kodi `avtokod` (char 32) |
| muallifid | yozgan xodim |
| ishid (int, 0=yo'q) | qaysi ishga ulandi |
| holat (char 16) | `yangi` \| `ulandi` \| `rad` (mas'ul asossiz deb topsa, sabab bilan) |
| maxfiy (int 1) | kategoriyadan meros, qo'lda ham belgilash mumkin |
| timecreated | |

### 3.3 `local_targetzenit_ish` — case
| Maydon | Izoh |
|---|---|
| studentuserid, studentidnumber, sinf | |
| kategoriyaid, maxfiy | birinchi xavotirdan |
| sarlavha (char 255) | avto: "<Kategoriya> — <O'quvchi>" |
| masuluserid | marshrut bo'yicha; qo'lda qayta biriktiriladi |
| holat (char 16) | `ochiq` → `kuzatuvda` → `yopiq` (psix_case naqshidagi qiymatlar) |
| daraja (char 8) | ochiq xavotirlarning maksimumi |
| muddat (int, unix) | ochilganda now + kategoriya.sla_kun |
| eskalatsiya (int 0/1/2) | 0=yo'q, 1=zavuchga, 2=direktorga (2-B) |
| xulosa (text) | yopishda MAJBURIY |
| yopilganvaqti, yopganid | |
| qaytaochildi (int) | yopilgach 30 kun ichida yangi xavotir kelsa +1 (C7) |
| timecreated, timemodified | |

### 3.4 `local_targetzenit_ish_qadam` — o'zgartirilmas xronologiya
| Maydon | Izoh |
|---|---|
| ishid (FK) | |
| turi (char 16) | `xavotir` \| `izoh` \| `harakat` \| `holat` \| `biriktirish` \| `uchrashuv` \| `otaona` \| `eskalatsiya` \| `psixologga` |
| matn (text) | |
| userid, vaqt | UPDATE/DELETE YO'Q — API faqat insert |

Indekslar: xavotir(studentuserid), xavotir(ishid), ish(masuluserid, holat),
ish(studentuserid, holat), qadam(ishid).

## 4. Asosiy oqim

```
O'qituvchi jurnal/kokpit/360 da o'quvchi yonidagi "⚑ Xavotir" tugmasi
  → modal (ajax.php action=xavotir_yoz): kategoriya, daraja, matn
    → kategoriya.marshrut bo'yicha mas'ul topiladi (tutor jadvali / rol_egalari)
    → shu o'quvchi+kategoriyada OCHIQ ish bormi?
        bor  → xavotir o'sha ishga ulanadi (qadam turi=xavotir), daraja ko'tarilsa yangilanadi
        yo'q → yangi ish: masul, muddat=now+sla_kun, qadam(turi=xavotir)
    → bildirishnoma::ish_yangi() — mas'ulga push (message_tzpush naqshi)
```

- **Rad etish**: mas'ul xavotirni asossiz deb topsa holat=`rad` + sabab (qadam) —
  muallif push oladi. Ish faqat shu bitta xavotirdan iborat bo'lsa ish ham yopiladi
  (xulosa=rad sababi).
- **Psixologga uzatish (2-B)**: ish sahifasida tugma → `psix_case` ochiladi
  (psixolog::case_qosh, manba='oqituvchi'), ichki ish yopiladi
  (xulosa="Psixologga uzatildi", qadam turi=psixologga). Ichki ishda TAFSILOT QOLMAYDI.
- **Eskalatsiya (2-B, cron)**: muddat o'tdi → eskalatsiya=1, zavuchga push +
  qadam; yana sla_kun o'tdi → eskalatsiya=2, direktorga. Murojaat modulidagi
  SLA naqshi bilan bir xil uslub.

## 5. Sahifalar va UI

| Sahifa | Kim | Nima |
|---|---|---|
| **Xavotir modali** (yangi sahifa emas — jurnal.php, darsim.php, oquvchi360.php ichida tugma + ajax) | xavotiryozish | B1 tez forma |
| **`ishlarim.php`** | ishyuritish/ishhammasi | Mening ishlarim: ochiq/kuzatuvda/yopiq tablar, muddati o'tganlar qizil; zavuch/direktor "hammasi" rejimi + filtr (sinf, kategoriya, mas'ul); kategoriya sozlamalari (faqat ishhammasi) |
| **`ish.php?id=`** | ruxsatga qarab | Ish kartasi: sarlavha, o'quvchi (360 ga havola), mas'ul, muddat, xronologiya lentasi (pastdan izoh/harakat qo'shish), yopish modali (xulosa majburiy) |
| **`oquvchi360.php` kengaytmasi** | mavjud ruxsat + maxfiylik filtri | A2: "Xavotir va ishlar" bo'limi (maxfiylar faqat ishhammasi'ga); A3: g'amxo'rlik jamoasi bloki (tutor, zavuch); A7: ishhammasi egalariga guruh cheklovisiz o'quvchi qidiruv |
| **`direktor.php` yangi tab "Xavf xaritasi"** (yoki ishlarim.php ning direktor rejimi — MVPda shu yetadi) | ishhammasi | F1: ochiq/muddati o'tgan ishlar, kategoriya×sinf kesimi; murojaat stats() yonida |

Mobil: barcha sahifalar mavjud mobil qobiq/maket tizimida (output/maket naqshi).

## 6. Bildirishnomalar (classes/bildirishnoma.php ga qo'shimchalar)

| Hodisa | Kimga |
|---|---|
| ish_yangi | mas'ul |
| ish_biriktirildi (qayta) | yangi mas'ul |
| xavotir_ulandi | ish mas'uli |
| xavotir_rad | xavotir muallifi |
| ish_eskalatsiya (2-B) | zavuch/direktor (rol_egalari) |
| ish_yopildi | xavotir mualliflari (natijani bilsin — Starfish "loop closure") |

## 7. Avto-bayroq qoidalari (2-bosqich, scheduled task)

`classes/task/crm_avto.php` (kunlik, davomat sinxronidan KEYIN):
1. **Davomat**: ketma-ket N kun (default 3) kelmagan + Davomat Sabab'da sababsiz →
   avto-xavotir (kategoriya=Davomat, manba=avto, avtokod=`dav3`). Dublikat himoya:
   ochiq ishi borga qayta yozilmaydi, rad etilgan avtokod 14 kun qayta urilmaydi.
2. **O'zlashtirish**: term_score joriy chorakda avvalgisidan ≥15 punkt tushgan →
   avtokod=`baho15`.
3. **UV**: ketma-ket M ta uy vazifa topshirilmagan (homework) → avtokod=`uvM`.
Parametrlar admin settings'da (settings.php, `crm_dav_kun` va h.k.).

## 8. Texnik konventsiyalar (majburiy, avvalgi saboqlardan)

- **Lang**: barcha satrlar `scripts/strings.py` ga qo'shiladi, lang fayllar
  generatsiya qilinadi — qo'lda tahrir YO'Q ([[moodle-plugin-til]]).
- **version.php** har deployda ko'tariladi; savepoint tartibi buzilmasin
  ([[moodle-versiya-yoqib-yuborish-tuzogi]], [[moodle-deploy-versiya-yiqilishi]]).
- Upgrade qulaylik qadamlari (seed, capability assign) try/catch ichida
  ([[moodle-migratsiya-kesh-tuzogi]]).
- Ish papka: FAQAT /opt/moodle/public/local/targetzenit.
- Prod CLI: faqat `sudo -u moodle php ...`.
- Commit/push FAQAT foydalanuvchi.
- Suspend o'quvchilar ko'rinmaydi (lesson::students faqat faollar) — lekin
  **ochiq ishi bor suspend/ketgan o'quvchi ishlarim ro'yxatida QOLADI** (ish
  yopilguncha), 360 havolasi ishlashi shart.

## 9. Bosqichli qurilish rejasi

| Bosqich | Qamrov | Hajm |
|---|---|---|
| **1 (MVP)** | 4 jadval + seed, capability'lar, xavotir modali (3 sahifada tugma), marshrut+dublikat mantiq, ishlarim.php, ish.php, 360 kengaytmasi (A2/A3), push 4 turi, direktor sodda ro'yxati | ~3-4 sessiya |
| **2** | Eskalatsiya cron, avto-bayroq 3 qoida, psixologga uzatish, 1:1/ota-ona suhbat qadamlari, caseload statistika, A7 qidiruv | ~2-3 sessiya |
| **3** | Maqtov (kudos) + 360 da ko'rinishi, xulq ballari (alohida arxitektura hujjati bilan), MTSS maqsad/natija maydonlari, qayta ochilish tahlili | keyin |
| **4** | Ota-ona ko'rinishi, o'quvchi check-in, anonim kanal | qaror kutilyapti |

## 10. Edge-caselar

1. O'quvchi yil o'rtasida guruh almashtirdi → ochiq ish mas'uli (eski tutor)
   QOLADI, yangi xavotir yangi tutorga boradi — ziddiyat ish.php da "qayta
   biriktirish" bilan hal.
2. Tutor o'zi haqidagi guruhda o'quvchisiga xavotir yozdi → o'ziga ish ochiladi
   (normal); o'z-o'ziga push yuborilmaydi.
3. Tutor ishdan ketdi/almashtirildi → ochiq ishlari zavuch "hammasi" rejimida
   "egasiz" filtrida ko'rinadi (mas'ul suspend bo'lsa belgi).
4. Maxfiy ishdagi o'quvchining dars o'qituvchisi 360 ochsa → bo'lim "1 ta maxfiy
   ish mavjud (rahbariyatga murojaat qiling)" deb faqat FAKTNI ko'rsatadi, mazmunsiz.
5. Bir hodisa 2 o'quvchi (janjal) → MVPda 2 alohida ish; C5 (bog'lash) keyin.
6. Xavotir muallifi matnda uchinchi shaxs (boshqa o'quvchi/xodim) nomini yozishi
   mumkin — qidiruv faqat studentuserid bo'yicha, matn indekslanmaydi.
7. Yil almashganda (academicyear) tutor jadvali yangilanadi — ishlar yilsiz,
   marshrut har doim JORIY yil tutori bo'yicha.

## 11. KPI (direktor xaritasi, 2-B da to'liq)

Ochiq ishlar, muddati o'tganlar %, median yopilish (kun), xavotir→rad %,
kategoriya taqsimoti, sinf kesimi, har mas'ul caseload, qayta ochilish %,
avto/qo'lda nisbati, yopilgan ishda xulosa sifati (uzunlik — anti-gaming,
sotuv nazorati naqshi).
