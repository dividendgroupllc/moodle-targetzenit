# Muloqot (uchrashuvli) + E'lonlar v2 — arxitektura

> Sana: 2026-12-11. Maqsad: maktab BARCHA aloqani platformada yuritadi.
> Jahon namunalari: **ParentSquare** (K-12 aloqa standarti: post = auditoriya
> tanlovi + fayl/rasm/link + o'qilganlik; conference sign-up tasdiqlash bilan),
> **ClassDojo** (sinf lentasi, ota-ona DM), **Calendly** (uchrashuv: taklif →
> qarshi tomon TASDIQLAYDI), **Teams/Slack** (xodim guruh-kanallari).
> Mavjud poydevor: `chat.php` (core conversations: DM, sinf_otaona guruh,
> a'zo/siyosat, `_uchrashuv` jadvali), `elon.php` (scope guruh|maktab|xodimlar,
> turi oddiy|muhim|majlis, seen, push). V2 = bo'shliqlarni yopish.

## 1. MULOQOT — kim kim bilan (hammasi allaqachon core'da, UI ochiladi)

| Juftlik | Mexanizm |
|---|---|
| O'qituvchi ↔ guruh (ota-onalar) | sinf_otaona guruh-chat (BOR) |
| O'qituvchi ↔ o'quvchi/ota-ona | shaxsiy DM (BOR — odamlar ro'yxati) |
| Direktor ↔ o'qituvchi | DM (BOR — staff ro'yxati) |
| **Direktor ↔ tanlangan o'qituvchilar to'plami** | YANGI: "Xodimlar guruhi" yaratish (zavuch+), nom + multi-tanlov → guruh_yarat(tip='xodim') |

## 2. UCHRASHUV (chat ichida) — v2 qoidalari

- Taklifni suhbatning ISTALGAN a'zosi beradi (ota-ona ham, o'qituvchi ham) — BOR.
- **Tasdiq/rad — QARSHI tomon** (taklif muallifi emas); guruh chatda — egasi
  yoki istalgan boshqa a'zo? → qaror: muallifdan boshqa istalgan a'zo
  (DMda aynan qarshi tomon bo'ladi). Muallif o'zi faqat BEKOR qiladi.
  (Hozirgi xato: faqat guruh egasi; DMda hech kim tasdiqlay olmasdi.)
- Holat o'zgarishi suhbatga xabar sifatida tushadi (✅/❌) → core push ketadi.
- **Rahbariyat ko'rinishi**: `uchrashuvlar.php` (zavuch/direktor/CEO) — barcha
  uchrashuvlar: sana, kim taklif qildi, suhbat a'zolari/nomi, joy, holat;
  filtr: kelgusi (default) / o'tgan / holat.

## 3. E'LONLAR v2

- **Yuboruvchilar**: o'qituvchi (o'z guruhi) — BOR; rahbariyat (maktab/xodim) —
  BOR; YANGI: **tutor** (o'z sinf guruh(lar)i), **imtihon koordinatori**
  (`manageexams` → maktab/xodimlar/istalgan guruh — imtihon e'lonlari).
- **Auditoriya**: guruh (BOR) · maktab=o'quvchilar (BOR) · xodimlar (BOR) +
  YANGI `nishon`: hamma | o'qituvchilar (_staff) | tutorlar (tutor::map).
  "Kim tanlansa — o'shalarga push + lentada ko'rinadi".
- **Biriktirmalar (YANGI)**: fayl/rasm (File API, filearea `elon`, itemid=
  elonid, rasm inline <img>, qolgani fayl-chip, ish moduli limitlari) +
  **link** maydoni (char 500, tugma sifatida ochiladi).
- **Xodim lentasi (YANGI)**: elon.php'da "Menga" tabi — menga tegishli
  xodim-e'lonlari (korildi belgilanadi); o'quvchi lentasi (elonlarim/portal)
  biriktirma+link ko'rsatadi.
- Bitta renderer: `elon::biriktirmalar_html()` — hamma lentada bir xil.

## 4. DB (savepoint 2026121160)

`_elon` + `link` (char 500, null), `nishon` (char 32, null; xodimlar scope:
all|teachers|tutors). Fayllar File API'da — jadval kerak emas. `_uchrashuv`
o'zgarmaydi (holat: kutilmoqda|tasdiq|bekor yetarli).

## 5. Edge-caselar
1. DM'da taklif muallifi=o'zi tasdiqlay olmaydi (tugma chiqmaydi).
2. O'tgan sanaga taklif — validatsiya; o'tgan uchrashuv ro'yxatda "o'tgan".
3. Elon bekor bo'lsa fayllar qoladi (tarix), lentadan yo'qoladi.
4. Pluginfile ruxsati = auditoriya a'zoligi (scope bo'yicha) + muallif + rahbariyat.
5. Tutor dars bermasa ham o'z sinfiga e'lon yoza oladi (guruh kursi orqali).
6. Xodim guruh-chatini faqat zavuch+ ochadi; a'zo boshqaruvi egada (BOR).
7. Katta rasm — ish limitlari (20MB/10ta, qora ro'yxat, antivirus) qayta ishlatiladi.
