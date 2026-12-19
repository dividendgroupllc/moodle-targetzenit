<?php
// Oylik ma'lumotini O'QISH qatlami.
//
// MAXFIYLIK QOIDASI: har bir o'qish faqat bitta `useridnumber` ga bog'lanadi.
// Xodim o'zining `user.idnumber` idan boshqa qiymat bilan hech qachon so'rov
// yubora olmaydi — sahifa `idnumber` ni URL dan OLMAYDI, balki tizimga kirgan
// foydalanuvchi profilidan oladi. Boshqa odamning oyligini ko'rish uchun
// `local/targetzenit:viewallpayroll` ruxsati talab qilinadi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class payroll {

    /** Foydalanuvchining Frappe'dagi kaliti (Employee.name). */
    public static function ref_for(int $userid): string {
        global $DB;
        return (string) $DB->get_field('user', 'idnumber', ['id' => $userid, 'deleted' => 0]);
    }

    /**
     * Shu foydalanuvchida umuman oylik ma'lumoti bormi.
     *
     * O'Z oyligini ko'rish huquqi ANA SHU bilan boshqariladi — alohida ruxsat
     * bilan emas. Sabab: o'qituvchining roli kurs kontekstida, oylik sahifasi
     * esa tizim kontekstida; tizim darajasidagi ruxsat hech kimda yo'q edi.
     * O'quvchi va ota-onada oylik qatori bo'lmaydi, shuning uchun bu tekshiruv
     * maxfiylik jihatidan ham yetarli.
     */
    public static function has_any(int $userid): bool {
        global $DB;
        $ref = self::ref_for($userid);
        if ($ref === '') {
            return false;
        }
        return $DB->record_exists('local_targetzenit_payroll', ['useridnumber' => $ref]);
    }

    /** Shu xodim uchun ma'lumot bor oylar, yangisidan boshlab. */
    public static function months(string $ref): array {
        global $DB;
        if ($ref === '') {
            return [];
        }
        return $DB->get_records('local_targetzenit_payroll', ['useridnumber' => $ref],
            'yil DESC, oy DESC', 'id, yil, oy, holat, jami');
    }

    /** Bitta oy. $yil/$oy bo'sh bo'lsa — eng yangisi. */
    public static function month(string $ref, ?int $yil = null, ?int $oy = null): ?\stdClass {
        global $DB;
        if ($ref === '') {
            return null;
        }
        if ($yil && $oy) {
            $rec = $DB->get_record('local_targetzenit_payroll',
                ['useridnumber' => $ref, 'yil' => $yil, 'oy' => $oy]);
        } else {
            $rec = $DB->get_record_sql(
                "SELECT * FROM {local_targetzenit_payroll}
                  WHERE useridnumber = :r ORDER BY yil DESC, oy DESC",
                ['r' => $ref], IGNORE_MULTIPLE);
        }
        return $rec ?: null;
    }

    /** Kunlar ro'yxati: [{kun, koef, kirish, chiqish}] */
    public static function days(\stdClass $rec): array {
        if (empty($rec->kunlarjson)) {
            return [];
        }
        $d = json_decode($rec->kunlarjson, true);
        return is_array($d) ? $d : [];
    }

    /**
     * O'zbekistonning QAT'IY SANALI umumxalq bayramlari: 'MM-DD' => til kaliti.
     *
     * NEGA KODDA: bu kunlarda ishlanmaydi, lekin o'quv kalendari
     * (`local_targetzenit_calendar`) Frappe'dan bayramsiz kelgan — natijada
     * 1-oktabr va 8-dekabr xodimga "kelmagan" (qizil) bo'lib ko'rinardi.
     * Sanalar yildan yilga o'zgarmaydi, shuning uchun zaxira ro'yxat xavfsiz.
     *
     * RO'YXATDA YO'Q: Ro'za hayit va Qurbon hayit — hijriy taqvim bo'yicha
     * har yili suriladi va hukumat qarori bilan tasdiqlanadi. Ularni (va dam
     * olish kuni ko'chirilgan kunlarni) o'quv kalendariga `holiday` yozuvi
     * qilib yuborish kerak — kalendar yozuvi shu ro'yxatdan USTUN turadi.
     */
    private const MILLIY_BAYRAM = [
        '01-01' => 'pr_hol_newyear',        // Yangi yil
        '03-08' => 'pr_hol_women',          // Xotin-qizlar kuni
        '03-21' => 'pr_hol_navruz',         // Navro'z
        '05-09' => 'pr_hol_memory',         // Xotira va qadrlash kuni
        '09-01' => 'pr_hol_independence',   // Mustaqillik kuni
        '10-01' => 'pr_hol_teachers',       // O'qituvchi va murabbiylar kuni
        '12-08' => 'pr_hol_constitution',   // Konstitutsiya kuni
    ];

    /**
     * Shu oyga tushadigan bayram kunlari: 'YYYY-MM-DD' => bayram nomi.
     *
     * Ikki manba: qat'iy sanali milliy bayramlar (zaxira) va o'quv kalendari
     * (`local_targetzenit_calendar`). Kalendar yozuvi USTUN — maktab o'z
     * ta'tilini yoki ko'chirilgan dam kunini qo'sha olsin. O'quv yiliga
     * QARALMAYDI: tabel kalendar oyi bo'yicha chiziladi.
     */
    public static function holidays(int $yil, int $oy): array {
        global $DB;
        $boshi = sprintf('%04d-%02d-01', $yil, $oy);
        $oxiri = sprintf('%04d-%02d-%02d', $yil, $oy,
            (int) date('t', mktime(0, 0, 0, $oy, 1, $yil)));

        $out = [];
        foreach (self::MILLIY_BAYRAM as $kunoy => $kalit) {
            if (substr($kunoy, 0, 2) === sprintf('%02d', $oy)) {
                $out[$yil . '-' . $kunoy] = get_string($kalit, 'local_targetzenit');
            }
        }

        $rows = $DB->get_records_select('local_targetzenit_calendar',
            'entrytype = :t AND startdate <> :bosh AND startdate <= :oxiri',
            ['t' => 'holiday', 'bosh' => '', 'oxiri' => $oxiri]);

        foreach ($rows as $r) {
            // Bayram bir necha kun davom etishi mumkin (`enddate`). Bo'sh
            // bo'lsa — bir kunlik.
            $tugash = ($r->enddate !== '' && $r->enddate >= $r->startdate)
                ? $r->enddate : $r->startdate;
            if ($tugash < $boshi) {
                continue;
            }
            $sana = max($r->startdate, $boshi);
            $son = min($tugash, $oxiri);
            // Sanalar Frappe'dan matn ko'rinishida keladi — buzuq qiymat
            // cheksiz tsiklga olib kelmasin.
            for ($i = 0; $i < 40 && $sana <= $son; $i++) {
                $out[$sana] = $r->name;
                $sana = date('Y-m-d', strtotime($sana . ' +1 day'));
            }
        }
        return $out;
    }

    /** Kalendar katagi holatlari. */
    public const K_ISH = 'ish';          // ishlagan
    public const K_YOQ = 'yoq';          // kelmagan
    public const K_DAM = 'dam';          // dam olish (yakshanba, shanba)
    public const K_BAYRAM = 'bayram';    // umumxalq bayrami — ishlanmaydi
    public const K_KELAJAK = 'kelajak';  // hali kelmagan kun

    /**
     * Oyni kalendar to'ri ko'rinishida beradi (dushanbadan boshlab).
     *
     * NEGA KALENDAR: gorizontal jadvalda 31 ta ustun bo'lardi va xodim
     * "shanba ishladimmi?" degan savolga javob topish uchun sanalarni
     * sanab chiqishi kerak edi. Kalendarda hafta kuni ko'zga tashlanadi.
     *
     * ISH KUNI QAYERDAN BILINADI: Frappe tabelda faqat koeffitsient
     * yuboradi, "bu odamning ish grafigi" degan maydon YO'Q. Shuning uchun
     * grafik tabelning O'ZIDAN tiklanadi:
     *   - yakshanba  — hamma uchun dam;
     *   - shanba     — shu oyda bir marta bo'lsa ham ishlagan bo'lsa yoki
     *                  norma kuni dushanba-shanba soniga yaqinroq bo'lsa ish kuni;
     *   - soatbay    — faqat shu oyda darsi bo'lgan hafta kunlari ish kuni;
     *   - qolganlar  — dushanba-juma ish kuni.
     * Bayram kuni hech kimga ish kuni emas, kelmagan deb belgilanmaydi.
     *
     * Qaytadi: ['haftalar' => [[katak|null × 7], ...], 'sanoq' => [holat => son]]
     * Katak: ['kun', 'sana', 'holat', 'koef', 'kirish', 'chiqish', 'bayram']
     */
    public static function calendar(\stdClass $rec, int $yil, int $oy): array {
        $kunsoni = (int) date('t', mktime(0, 0, 0, $oy, 1, $yil));
        $bayramlar = self::holidays($yil, $oy);
        $soatbay = ($rec->tolovturi ?? 'kun') === 'soat';

        $malumot = [];
        foreach (self::days($rec) as $k) {
            $kun = (int) ($k['kun'] ?? 0);
            if ($kun >= 1 && $kun <= $kunsoni) {
                $malumot[$kun] = $k;
            }
        }
        if (!$malumot) {
            return ['haftalar' => [], 'sanoq' => [], 'bayramlar' => []];
        }

        // Shu oyda qaysi hafta kunlarida ishlagan — grafikni tiklash uchun.
        $ishlagandow = [];
        foreach ($malumot as $kun => $k) {
            if ((float) ($k['koef'] ?? 0) > 0) {
                $ishlagandow[(int) date('N', mktime(0, 0, 0, $oy, $kun, $yil))] = true;
            }
        }
        $shanbaish = self::shanba_ish_kunimi($rec, $yil, $oy, $bayramlar,
            !empty($ishlagandow[6]));

        $bugun = date('Y-m-d');
        $haftalar = [];
        $sanoq = [self::K_ISH => 0, self::K_YOQ => 0, self::K_DAM => 0,
            self::K_BAYRAM => 0, self::K_KELAJAK => 0];
        $joriy = array_fill(0, 7, null);

        for ($kun = 1; $kun <= $kunsoni; $kun++) {
            $ts = mktime(0, 0, 0, $oy, $kun, $yil);
            $dow = (int) date('N', $ts);
            $sana = date('Y-m-d', $ts);
            $k = $malumot[$kun] ?? null;
            $koef = $k === null ? null : (float) ($k['koef'] ?? 0);

            if ($dow === 7) {
                $ishkuni = false;
            } else if ($dow === 6) {
                $ishkuni = $shanbaish;
            } else if ($soatbay) {
                $ishkuni = !empty($ishlagandow[$dow]);
            } else {
                $ishkuni = true;
            }

            if ($koef !== null && $koef > 0) {
                // Dam olish yoki bayram kunida ishlagan bo'lsa ham — ishlagan.
                $holat = self::K_ISH;
            } else if (isset($bayramlar[$sana])) {
                // Bayram HECH QACHON qizil emas: bu kunda ishlash majburiy
                // emas. Dam olishdan alohida rang — xodim nega bo'sh ekanini
                // bilsin.
                $holat = self::K_BAYRAM;
            } else if (!$ishkuni) {
                $holat = self::K_DAM;
            } else if ($sana >= $bugun || $koef === null) {
                // BUGUN ham "hali kelmagan": turniket ma'lumoti kechqurun
                // keladi, kun o'rtasida qizil ko'rsatish xato bo'lardi.
                $holat = self::K_KELAJAK;
            } else {
                $holat = self::K_YOQ;
            }

            $sanoq[$holat]++;
            $joriy[$dow - 1] = [
                'kun' => $kun,
                'sana' => $sana,
                'holat' => $holat,
                'koef' => $koef,
                'kirish' => trim((string) ($k['kirish'] ?? '')),
                'chiqish' => trim((string) ($k['chiqish'] ?? '')),
                'bayram' => $bayramlar[$sana] ?? '',
            ];

            if ($dow === 7 || $kun === $kunsoni) {
                $haftalar[] = $joriy;
                $joriy = array_fill(0, 7, null);
            }
        }

        // Shu oydagi bayramlar ro'yxati — kalendar tagida matn bilan
        // yoziladi: rang nimani anglatishini tushuntirishning eng aniq yo'li.
        ksort($bayramlar);
        return ['haftalar' => $haftalar, 'sanoq' => $sanoq,
            'bayramlar' => $bayramlar];
    }

    /**
     * Shu xodim uchun shanba ish kunimi.
     *
     * Birinchi dalil — fakt: oyda bir marta bo'lsa ham shanba ishlagan bo'lsa,
     * shanba uning grafigida bor. Fakt bo'lmasa (kasal, ta'til, oy boshi)
     * norma kuniga qaraladi: 26 kunlik norma dushanba-shanbaga, 21-22 kunlik
     * norma dushanba-jumaga to'g'ri keladi.
     */
    private static function shanba_ish_kunimi(\stdClass $rec, int $yil, int $oy,
                                              array $bayramlar, bool $ishlagan): bool {
        if ($ishlagan) {
            return true;
        }
        $norma = (int) ($rec->normakun ?? 0);
        if ($norma <= 0 || ($rec->tolovturi ?? 'kun') === 'soat') {
            return false;
        }
        $dushjuma = 0;
        $dushshanba = 0;
        $kunsoni = (int) date('t', mktime(0, 0, 0, $oy, 1, $yil));
        for ($kun = 1; $kun <= $kunsoni; $kun++) {
            $ts = mktime(0, 0, 0, $oy, $kun, $yil);
            if (isset($bayramlar[date('Y-m-d', $ts)])) {
                continue;
            }
            $dow = (int) date('N', $ts);
            if ($dow <= 5) {
                $dushjuma++;
                $dushshanba++;
            } else if ($dow === 6) {
                $dushshanba++;
            }
        }
        return abs($norma - $dushshanba) < abs($norma - $dushjuma);
    }

    /**
     * Hisob-kitob: oy kesimida nachisleniya / to'langan / qoldiq.
     *
     * Sonlar Frappe'da hisoblanadi (investor paneli bilan bir manba), bu yerda
     * faqat o'qiladi. Yangi oydan boshlab tartiblanadi.
     */
    public static function settle(string $ref): array {
        global $DB;
        if ($ref === '') {
            return [];
        }
        return $DB->get_records('local_targetzenit_settle',
            ['useridnumber' => $ref], 'oy DESC, valyuta');
    }

    /**
     * Oy holati: to'langan / ortiq to'langan / qisman / to'lanmagan / avans.
     *
     * Chegara 0.5 — Frappe paneli bilan bir xil. Sabab: valyuta ayirboshlash
     * va yaxlitlashdan keyin qoldiq nolga teng bo'lmay, 10^-9 kabi qoldiq
     * chiqadi; uni "to'lanmagan" deb ko'rsatish xato bo'lardi.
     */
    public static function holat(\stdClass $m): string {
        if ($m->nach > 0.5 && abs($m->debt) <= 0.5) {
            return 'paid';
        }
        if ($m->nach > 0.5 && $m->debt < -0.5) {
            return 'over';
        }
        if ($m->nach > 0.5 && $m->paid > 0.5) {
            return 'partial';
        }
        if ($m->nach > 0.5) {
            return 'unpaid';
        }
        return 'advance';
    }

    /** "2026-09" -> "2026 Sentabr" */
    public static function oy_yorlig(string $oy): string {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $oy, $m)) {
            return $oy;
        }
        return $m[1] . ' ' . self::oy_nomi((int) $m[2]);
    }

    /** Oy nomi — foydalanuvchining Moodle tilida. */
    public static function oy_nomi(int $oy): string {
        if ($oy < 1 || $oy > 12) {
            return (string) $oy;
        }
        return get_string('month_' . $oy, 'local_targetzenit');
    }

    /**
     * Summani o'qiladigan ko'rinishga keltiradi: 4 250 000 so'm
     *
     * UZS uchun belgi tarjima qilinadi ("so'm" / "сум" / "UZS"), boshqa
     * valyutada kod o'zi ko'rsatiladi.
     */
    public static function pul($summa, ?string $valyuta = null): string {
        $belgi = ($valyuta === null || $valyuta === 'UZS')
            ? get_string('pr_currency_uzs', 'local_targetzenit')
            : $valyuta;
        return number_format((float) $summa, 0, ',', ' ') . ' ' . $belgi;
    }

    /**
     * Barcha xodimlar ro'yxati (faqat `viewallpayroll` ruxsati bilan).
     * Moodle foydalanuvchisi bilan bog'langanini ham ko'rsatadi.
     */
    public static function all_for_month(int $yil, int $oy): array {
        global $DB;
        return $DB->get_records_sql("
            SELECT p.*, u.id AS moodleuserid
              FROM {local_targetzenit_payroll} p
         LEFT JOIN {user} u ON u.idnumber = p.useridnumber AND u.deleted = 0
             WHERE p.yil = :y AND p.oy = :o
          ORDER BY p.employeename", ['y' => $yil, 'o' => $oy]);
    }

    /** Ma'lumot bor barcha oylar (admin tanlovi uchun). */
    public static function all_months(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT DISTINCT yil, oy FROM {local_targetzenit_payroll}
              ORDER BY yil DESC, oy DESC");
    }
}
