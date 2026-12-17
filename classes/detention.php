<?php
// DETENTION — o'quvchini darsdan keyin qoldirish (intizom chorasi).
//
// DETENTION = JADVALDAGI «CLUB» DARSI (2026-12-17 aniqlandi, foydalanuvchi):
// maktabda kechki clublar JADVALDA turadi — qo'shma guruh, 9–10-para
// (16:10–16:50 / 16:55–17:35), o'qituvchisi biriktirilgan:
//     EXTRA English 5-6  (kurs 77)   · EXTRA Math 5-6 (kurs 79)
//     EXTRA 5A+5B+6A+6B (qo'shma)    · IT Club …
// Shuning uchun detentionning o'z vaqti/xonasi YO'Q: o'qituvchi JADVALDAN
// club slotini tanlaydi, vaqt/xona/mas'ul o'qituvchi o'sha slotdan ko'chadi.
//
// DIQQAT — «(qo'shma)» o'zi belgi EMAS: ENGLISH 5A+5B, P.E - GYM 1A+1B kabi
// ODDIY birlashtirilgan darslar ham shunday ataladi. Club belgisi — FAN nomi
// (`EXTRA`, `Club`), sozlamada ro'yxat qilib turadi.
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

    /**
     * KECHKI blok qachon boshlanadi (HH:MM) — sozlama (`detentionfrom`)
     * bo'sh bo'lsa shu ishlatiladi.
     *
     * NEGA VAQT, FAN EMAS (2026-12-17, foydalanuvchi tuzatishi): «jadvaldagi
     * kechki darslarning HAMMASI detention». Prodda kunduzgi darslar 1–8-para
     * (09:00–15:40), kechki blok esa 9–10-para: 16:10–16:50 va 16:55–17:35.
     * Kechki blokda HOMEWORK, EXTRA, MATH CLUB, ENGLISH CLUB, BOOK CLUB,
     * PHYSICS, RUS … — hammasi uchraydi va hammasi detention o'rni bo'la
     * oladi, shuning uchun FAN bo'yicha filtr YO'Q.
     */
    const KECHKI_BOSH = '16:00';

    /**
     * Slot ro'yxati necha kun oldinga qaraydi.
     * 7 kun: kechki blokda 14 kunda ~258 slot bor — tanlagich uzayib ketmasin
     * (amalda o'qituvchi bugun yoki ertaga qoldiradi).
     */
    const OYNA_KUN = 7;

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

    /** Kechki blok boshlanish vaqti (sozlamadan; bo'sh/xato bo'lsa zaxira). */
    public static function kechki_boshi(): string {
        $v = trim((string) get_config('local_targetzenit', 'detentionfrom'));
        return preg_match('/^\d{1,2}:\d{2}$/', $v)
            ? substr('0' . $v, -5) : self::KECHKI_BOSH;
    }

    /**
     * JADVALDAGI KECHKI darslar — dars kokpitidagi detention tanlagichi.
     *
     * Kechki dars = `starttime` kechki blok boshidan kechroq (standart 16:00,
     * ya'ni prodda 9–10-para). FAN bo'yicha filtr YO'Q: kechki blokdagi har
     * qanday dars detention o'rni bo'la oladi (foydalanuvchi, 2026-12-17).
     *
     * Ro'yxat UCH guruhga belgilanadi — kokpit shu tartibda chizadi:
     *   `ozsinfi=1` — shu darsning O'Z guruhi (bola odatda o'sha yerda qoladi)
     *   `ozfani=1`  — fan o'qituvchinikiga mos (MATH ← «MATH CLUB 5-6»)
     *   qolganlari  — boshqa kechki darslar (o'z fanida/sinfida o'rin
     *                 bo'lmasa, boshqasiga ham qoldirish mumkin)
     *
     * BOSHQA SINFNING darsi CHIQARIB TASHLANADI: 9B o'quvchisini 10A ning
     * matematika darsiga qoldirib bo'lmaydi. Ro'yxatda qoladi: shu sinfning
     * o'z kechki darslari + SINFLARARO guruhlar («MATH CLUB 5-6»,
     * «MATH High 5», «BOOK CLUB 5A+5B (qo'shma)») — ularga istalgan sinfdan
     * bola qo'shiladi. Prodda sinf guruhi «9 B(hybrid)» ko'rinishida, ya'ni
     * «raqam + harf + (» — sinflararo guruhlar bunday atalmaydi.
     *
     * @param string $fankalit kurs idnumber'ining 3-qismi (MATH, ENGLISH…)
     * @param string $guruhkalit kurs idnumber'ining 2-qismi («9 B(hybrid)»)
     * @param string $from shu sanadan boshlab (odatda dars kuni)
     * @return \stdClass[] sana/para bo'yicha tartibda
     */
    public static function slotlar(string $fankalit, string $guruhkalit,
            string $from, int $kun = self::OYNA_KUN): array {
        global $DB;

        $rows = $DB->get_records_sql("
            SELECT s.id, s.courseid, s.lessondate, s.dayno, s.lessonno,
                   s.subjectname, s.groupname, s.room, s.starttime, s.endtime,
                   s.teacheruserid
              FROM {local_targetzenit_slot} s
             WHERE s.academicyear = :y
               AND s.lessondate >= :a AND s.lessondate <= :b
               AND s.starttime IS NOT NULL AND s.starttime <> ''
               AND s.starttime >= :bosh
          ORDER BY s.lessondate, s.lessonno, s.groupname", [
            'y' => timetable::current_year(),
            'a' => $from,
            'b' => date('Y-m-d', strtotime($from . ' +' . $kun . ' days')),
            // 'HH:MM' nol bilan to'ldirilgan — matn solishtiruvi vaqt
            // solishtiruviga teng ('09:00' < '16:10').
            'bosh' => self::kechki_boshi(),
        ]);

        // So'z chegarasi bilan — `IT` boshqa so'zning ichiga tushmasin.
        $fan = trim($fankalit);
        $guruh = trim($guruhkalit);
        $out = [];
        foreach ($rows as $r) {
            $gn = trim((string) $r->groupname);
            $ozsinfi = ($guruh !== '' && strcasecmp($gn, $guruh) === 0);
            if (!$ozsinfi && self::sinf_guruhimi($gn)) {
                continue;   // BOSHQA sinfning o'z darsi — bizga yaramaydi
            }
            $r->ozsinfi = $ozsinfi ? 1 : 0;
            $r->ozfani = ($fan !== '' && preg_match(
                '/\b' . preg_quote($fan, '/') . '\b/iu',
                $gn . ' ' . (string) $r->subjectname)) ? 1 : 0;
            $out[] = $r;
        }
        return array_values($out);
    }

    /**
     * Guruh nomi BITTA SINFnikimi («9 B(hybrid)», «5 A(full)»)?
     * Sinflararo guruhlar («MATH CLUB 5-6», «BOOK CLUB 5A+5B (qo'shma)»)
     * bu naqshga tushmaydi.
     */
    public static function sinf_guruhimi(string $nom): bool {
        return (bool) preg_match('/^\d{1,2}\s*[A-Za-z]\s*\(/u', trim($nom));
    }

    /** Bitta kechki slot (saqlashda yozuvga ko'chirish uchun). */
    public static function slot(int $slotid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_slot', ['id' => $slotid]);
        return $r ?: null;
    }

    /**
     * Slot yorlig'i: «18.12 (Ju) 16:10 · MATH CLUB 5-6 · Anorqul».
     *
     * FAN nomi guruh nomida bo'lmasa ALOHIDA qo'shiladi: prodda club sinfning
     * o'z darsi bo'lib ham turadi («9 A(full)» guruhi, fani «MATH CLUB») —
     * yorliqda faqat guruh nomi tursa, o'qituvchi qaysi club ekanini
     * bilmay qolardi (2026-12-17 prod tekshiruvi).
     */
    public static function slot_label(\stdClass $s): string {
        $kun = userdate(strtotime((string) $s->lessondate), '%d.%m');
        $nom = timetable::kun_nomi((int) $s->dayno);
        $oq = !empty($s->teacheruserid)
            ? (\core_user::get_user((int) $s->teacheruserid) ?: null) : null;
        $guruh = trim((string) $s->groupname);
        $fan = trim((string) $s->subjectname);
        $nomi = ($fan !== '' && stripos($guruh, $fan) === false)
            ? $fan . ' — ' . $guruh : $guruh;
        return $kun . ' (' . $nom . ') ' . (string) $s->starttime
            . ' · ' . $nomi
            . ($oq ? ' · ' . fullname($oq) : '')
            . ($s->room ? ' · ' . (string) $s->room : '');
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
     * O'quvchini JADVALDAGI club slotiga qoldiradi (yoki faol yozuvni
     * yangilaydi).
     *
     * Vaqt/xona/mas'ul o'qituvchi SLOTDAN NUSXA olinadi, havola emas: jadval
     * keyin qayta qurilsa yoki o'zgarsa, o'quvchiga aytilgan vaqt o'zgarib
     * ketmasligi kerak (bildirishnoma allaqachon ketgan).
     *
     * @param int $slotid `_slot.id` — club darsi
     * @return int yozuv id (0 = saqlanmadi: dars yoki slot topilmadi)
     */
    public static function qoldir(int $lessonid, int $userid, string $sabab,
            string $izoh, int $slotid, int $bergankim): int {
        global $DB;

        $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        $slot = self::slot($slotid);
        if (!$dars || !$userid || !$slot) {
            return 0;
        }
        if (!in_array($sabab, self::SABAB, true)) {
            $sabab = 'boshqa';
        }
        $izoh = \core_text::substr(trim($izoh), 0, 255);

        $club = [
            'slotid' => (int) $slot->id,
            'clubcourseid' => (int) ($slot->courseid ?: 0),
            // O'quvchi ko'radigan nom — yorliq bilan BIR XIL mantiq:
            // «MATH CLUB — 9 A(full)» yoki shunchaki «MATH CLUB 5-6».
            'clubname' => \core_text::substr(
                (trim((string) $slot->subjectname) !== ''
                 && stripos((string) $slot->groupname,
                            trim((string) $slot->subjectname)) === false)
                    ? trim((string) $slot->subjectname) . ' — ' . (string) $slot->groupname
                    : (string) $slot->groupname, 0, 255),
            'sana' => (string) $slot->lessondate,
            'lessonno' => (int) $slot->lessonno,
            'boshvaqt' => (string) ($slot->starttime ?? ''),
            'tugashvaqt' => (string) ($slot->endtime ?? ''),
            'xona' => \core_text::substr((string) ($slot->room ?? ''), 0, 100),
            'masuluserid' => (int) ($slot->teacheruserid ?: 0),
        ];

        // Faol yozuv bor bo'lsa — YANGILAYMIZ (ikkinchi yozuv ochilmaydi).
        list($in, $p) = $DB->get_in_or_equal(self::FAOL, SQL_PARAMS_NAMED);
        $p['l'] = $lessonid;
        $p['u'] = $userid;
        $bor = $DB->get_record_select('local_targetzenit_detention',
            "lessonid = :l AND userid = :u AND holat $in", $p, '*', IGNORE_MULTIPLE);

        if ($bor) {
            foreach ($club as $k => $v) {
                $bor->$k = $v;
            }
            $bor->sabab = $sabab;
            $bor->izoh = $izoh;
            $bor->timemodified = time();
            $DB->update_record('local_targetzenit_detention', $bor);
            return (int) $bor->id;
        }

        $rec = (object) ($club + [
            'userid' => $userid,
            'courseid' => (int) $dars->courseid,
            'lessonid' => $lessonid,
            'sabab' => $sabab,
            'izoh' => $izoh,
            'holat' => 'belgilandi',
            'bergankim' => $bergankim,
            'belgilagankim' => 0,
            'belgiladivaqt' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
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
            SELECT d.*, c.fullname AS coursename
              FROM {local_targetzenit_detention} d
         LEFT JOIN {course} c ON c.id = d.courseid
             WHERE d.userid = :u AND d.sana >= :a AND d.sana <= :b
               AND d.holat $in
          ORDER BY d.sana, d.boshvaqt, d.lessonno", $p));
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
                   d.slotid, d.clubcourseid, d.clubname, d.lessonno, d.masuluserid,
                   {$rasm}, c.fullname AS coursename,
                   t.firstname AS tfirst, t.lastname AS tlast,
                   m.firstname AS mfirst, m.lastname AS mlast
              FROM {local_targetzenit_detention} d
              JOIN {user} u ON u.id = d.userid AND u.deleted = 0
         LEFT JOIN {course} c ON c.id = d.courseid
         LEFT JOIN {user} t ON t.id = d.bergankim
         LEFT JOIN {user} m ON m.id = d.masuluserid
             WHERE d.sana = :d AND d.holat $in
          ORDER BY d.clubname, d.lessonno, u.lastname, u.firstname", $p));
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
