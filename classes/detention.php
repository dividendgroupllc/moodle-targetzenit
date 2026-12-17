<?php
// DETENTION — o'quvchini darsdan keyin qoldirish (intizom chorasi).
//
// NIMA UCHUN: uy vazifani bajarmagan yoki darsda xulqi buzilgan o'quvchi
// kechki detentionga qoldiriladi — bu intizom chorasi, baho emas. O'qituvchi uni
// DARS KOKPITIDAN (dars.php) bitta tugma bilan belgilaydi; o'quvchi va
// ota-onasi bildirishnoma oladi va detention o'quvchining jadvalida/panelida
// ko'rinadi.
//
// QOIDALAR:
//  - Bitta darsda bitta o'quvchiga BITTA faol detention (takror bosilsa
//    yangilanadi, ikkinchi yozuv ochilmaydi).
//  - Bekor qilish YOZUVNI O'CHIRMAYDI: holat `bekor` bo'ladi — intizom
//    tarixi dalil sifatida qoladi.
//  - Bildirishnoma FAQAT yangi belgilanganda (takror saqlashda spam yo'q).
//  - Bildirishnoma/CRM yiqilsa ham asosiy yozuv saqlanadi (try/catch).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class detention {

    /** Detention vaqti — sozlamada bo'sh bo'lsa shu zaxira ishlatiladi. */
    const ZAXIRA_VAQT = '16:00';
    const ZAXIRA_TUGASH = '17:00';

    /** Qoldirish sabablari (kalitlar bazada saqlanadi). */
    const SABAB = ['uv', 'xulq', 'kechikish', 'boshqa'];

    /**
     * Holatlar:
     *   belgilandi — qoldirildi, detention hali bo'lmagan
     *   keldi      — detentionga keldi (detention mas'uli belgilaydi)
     *   kelmadi    — kelmadi (eskalatsiya: tutor/zavuch ko'radi)
     *   bekor      — o'qituvchi bekor qildi (xato belgilangan)
     */
    const HOLAT = ['belgilandi', 'keldi', 'kelmadi', 'bekor'];

    /** Faol (bekor qilinmagan) holatlar. */
    const FAOL = ['belgilandi', 'keldi', 'kelmadi'];

    // ===================================================== SOZLAMA / YORLIQ

    /** Detention boshlanish–tugash vaqti va xonasi (sozlamadan). */
    public static function vaqt(): \stdClass {
        $bosh = trim((string) get_config('local_targetzenit', 'detentionstart'));
        $oxir = trim((string) get_config('local_targetzenit', 'detentionend'));
        $xona = trim((string) get_config('local_targetzenit', 'detentionroom'));
        return (object) [
            'bosh' => $bosh !== '' ? $bosh : self::ZAXIRA_VAQT,
            'oxir' => $oxir !== '' ? $oxir : self::ZAXIRA_TUGASH,
            'xona' => $xona,
        ];
    }

    /** Sabab yorlig'i — oluvchi tilida. */
    public static function sabab_label(string $kalit): string {
        return in_array($kalit, self::SABAB, true)
            ? get_string('det_s_' . $kalit, 'local_targetzenit')
            : $kalit;
    }

    /** Holat yorlig'i. */
    public static function holat_label(string $kalit): string {
        return in_array($kalit, self::HOLAT, true)
            ? get_string('det_h_' . $kalit, 'local_targetzenit')
            : $kalit;
    }

    // ============================================================= YOZISH

    /**
     * O'quvchini detentionga qoldiradi (yoki mavjud faol yozuvni yangilaydi).
     *
     * @param int $lessonid dars yozuvi (local_targetzenit_lesson.id)
     * @param int $userid o'quvchi
     * @param string $sabab SABAB kaliti
     * @param string $izoh erkin izoh (o'quvchi ham ko'radi)
     * @param string $sana detention kuni (Y-m-d); bo'sh bo'lsa dars kuni
     * @param int $bergankim o'qituvchi userid
     * @return int yozuv id (0 = saqlanmadi)
     */
    public static function qoldir(int $lessonid, int $userid, string $sabab,
            string $izoh, string $sana, int $bergankim): int {
        global $DB;

        $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        if (!$dars || !$userid) {
            return 0;
        }
        if (!in_array($sabab, self::SABAB, true)) {
            $sabab = 'boshqa';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
            $sana = (string) $dars->lessondate;
        }
        $izoh = \core_text::substr(trim($izoh), 0, 255);
        $vaqt = self::vaqt();

        // Faol yozuv bor bo'lsa — YANGILAYMIZ (ikkinchi yozuv ochilmaydi).
        list($in, $p) = $DB->get_in_or_equal(self::FAOL, SQL_PARAMS_NAMED);
        $p['l'] = $lessonid;
        $p['u'] = $userid;
        $bor = $DB->get_record_select('local_targetzenit_detention',
            "lessonid = :l AND userid = :u AND holat $in", $p, '*', IGNORE_MULTIPLE);

        if ($bor) {
            $bor->sabab = $sabab;
            $bor->izoh = $izoh;
            $bor->sana = $sana;
            $bor->timemodified = time();
            $DB->update_record('local_targetzenit_detention', $bor);
            return (int) $bor->id;
        }

        $rec = (object) [
            'userid' => $userid,
            'courseid' => (int) $dars->courseid,
            'lessonid' => $lessonid,
            'sana' => $sana,
            'boshvaqt' => $vaqt->bosh,
            'tugashvaqt' => $vaqt->oxir,
            'xona' => $vaqt->xona,
            'sabab' => $sabab,
            'izoh' => $izoh,
            'holat' => 'belgilandi',
            'bergankim' => $bergankim,
            'belgilagankim' => 0,
            'belgiladivaqt' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $rec->id = $DB->insert_record('local_targetzenit_detention', $rec);

        // Bildirishnoma — o'quvchiga va ota-onasiga. Yiqilsa yozuv qolaveradi.
        try {
            bildirishnoma::detention($rec);
        } catch (\Throwable $e) {
            debugging('detention bildirishnoma: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return (int) $rec->id;
    }

    /** Bekor qilish (yozuv o'chmaydi — intizom tarixi qoladi). */
    public static function bekor(int $id, int $kim): void {
        global $DB;
        $rec = $DB->get_record('local_targetzenit_detention', ['id' => $id]);
        if (!$rec || $rec->holat === 'bekor') {
            return;
        }
        $DB->update_record('local_targetzenit_detention', (object) [
            'id' => $id,
            'holat' => 'bekor',
            'belgilagankim' => $kim,
            'belgiladivaqt' => time(),
            'timemodified' => time(),
        ]);
    }

    /** Detention davomati: keldi / kelmadi (detention mas'uli belgilaydi). */
    public static function belgila(int $id, string $holat, int $kim): void {
        global $DB;
        if (!in_array($holat, ['belgilandi', 'keldi', 'kelmadi'], true)) {
            return;
        }
        if (!$DB->record_exists('local_targetzenit_detention', ['id' => $id])) {
            return;
        }
        $DB->update_record('local_targetzenit_detention', (object) [
            'id' => $id,
            'holat' => $holat,
            'belgilagankim' => $kim,
            'belgiladivaqt' => time(),
            'timemodified' => time(),
        ]);
    }

    // ============================================================== O'QISH

    /** Shu darsdagi FAOL detentionlar: [userid => yozuv]. */
    public static function for_lesson(int $lessonid): array {
        global $DB;
        list($in, $p) = $DB->get_in_or_equal(self::FAOL, SQL_PARAMS_NAMED);
        $p['l'] = $lessonid;
        $rows = $DB->get_records_select('local_targetzenit_detention',
            "lessonid = :l AND holat $in", $p);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->userid] = $r;
        }
        return $out;
    }

    /**
     * O'quvchining oraliqdagi detentionlari (portal: panel va jadval).
     * Bekor qilinganlar CHIQMAYDI — o'quvchiga ko'rsatiladigan ro'yxat.
     */
    public static function oquvchi(int $userid, string $start, string $end): array {
        global $DB;
        list($in, $p) = $DB->get_in_or_equal(self::FAOL, SQL_PARAMS_NAMED);
        $p['u'] = $userid;
        $p['a'] = $start;
        $p['b'] = $end;
        return array_values($DB->get_records_sql("
            SELECT d.*, c.fullname AS coursename, l.lessonno
              FROM {local_targetzenit_detention} d
         LEFT JOIN {course} c ON c.id = d.courseid
         LEFT JOIN {local_targetzenit_lesson} l ON l.id = d.lessonid
             WHERE d.userid = :u AND d.sana >= :a AND d.sana <= :b
               AND d.holat $in
          ORDER BY d.sana, d.boshvaqt", $p));
    }

    /**
     * Bir kunning detention ro'yxati (detention mas'uli sahifasi).
     *
     * DIQQAT — `detid`: qator `user_picture()`/`fullname()` ga berilishi uchun
     * `u.*` rasm maydonlari bilan keladi, ya'ni `id` = O'QUVCHI id si. Detention
     * yozuvining o'z id si `detid` da — `d.id AS id` qilsak u `u.id` bilan
     * to'qnashib, forma nomlari va bekor havolasi xato id ga ishlardi.
     */
    public static function kun(string $sana): array {
        global $DB;
        list($in, $p) = $DB->get_in_or_equal(self::FAOL, SQL_PARAMS_NAMED);
        $p['d'] = $sana;
        $rasm = implode(', ', array_map(
            static fn($f) => 'u.' . $f, \core_user\fields::get_picture_fields()));
        return array_values($DB->get_records_sql("
            SELECT d.id AS detid, d.sana, d.boshvaqt, d.tugashvaqt, d.xona,
                   d.sabab, d.izoh, d.holat, d.bergankim, d.courseid, d.lessonid,
                   {$rasm}, c.fullname AS coursename, l.lessonno,
                   t.firstname AS tfirst, t.lastname AS tlast
              FROM {local_targetzenit_detention} d
              JOIN {user} u ON u.id = d.userid AND u.deleted = 0
         LEFT JOIN {course} c ON c.id = d.courseid
         LEFT JOIN {local_targetzenit_lesson} l ON l.id = d.lessonid
         LEFT JOIN {user} t ON t.id = d.bergankim
             WHERE d.sana = :d AND d.holat $in
          ORDER BY u.lastname, u.firstname", $p));
    }

    /**
     * O'quvchining detention statistikasi (oquvchi360 / tutor uchun):
     * [jami, keldi, kelmadi, kutilmoqda].
     */
    public static function stat(int $userid, string $start, string $end): array {
        global $DB;
        $rows = $DB->get_records_sql("
            SELECT holat, COUNT(*) AS n
              FROM {local_targetzenit_detention}
             WHERE userid = :u AND sana >= :a AND sana <= :b AND holat <> 'bekor'
          GROUP BY holat", ['u' => $userid, 'a' => $start, 'b' => $end]);
        $x = ['jami' => 0, 'keldi' => 0, 'kelmadi' => 0, 'belgilandi' => 0];
        foreach ($rows as $r) {
            $x[$r->holat] = (int) $r->n;
            $x['jami'] += (int) $r->n;
        }
        return $x;
    }

    /** Shu o'quvchining bugungi/kelgusi faol detentionlari soni (nav belgisi). */
    public static function badge(int $userid): int {
        global $DB;
        return (int) $DB->count_records_select('local_targetzenit_detention',
            "userid = :u AND sana >= :d AND holat = 'belgilandi'",
            ['u' => $userid, 'd' => date('Y-m-d')]);
    }
}
