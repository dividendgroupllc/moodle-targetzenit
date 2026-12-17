<?php
// Copyright (c) 2026, Target Zenit
//
// HODISA BILDIRISHNOMALARI — bitta joyda.
//
// Har hodisa (baho, imtihon holati, AI tahlil, yangi murojaat, xodim
// turniketi) shu klassning bitta metodini chaqiradi; bu yerda qabul
// qiluvchilar topiladi va Moodle bildirishnomasi yuboriladi. Moodle uni
// popup'ga va (message_tzpush orqali) telefonga yetkazadi.
//
// QOIDALAR:
//  - Xato asosiy amalni yiqitmaydi: baho saqlanadi, bildirishnoma ketmasa ham.
//  - Spam yo'q: baho faqat qiymati o'zgarganda; amalni qilgan odamga o'ziga yo'q.
//  - Matn OLUVCHI tilida (turniket.php bilan bir xil yondashuv).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class bildirishnoma {

    /** Xodim idnumber prefikslari (Frappe Employee / Instructor) — psixolog.php bilan bir xil. */
    const XODIM_PREFIKS = ['HR-EMP', 'INSTR-'];

    // ============================================================ HODISALAR

    /**
     * O'quvchiga baho. Yangi baho bo'sh yoki eskisi bilan teng bo'lsa — jim.
     *
     * @param string $nima fan yoki baholash nomi (matnda ko'rinadi)
     * @param mixed $eski oldingi baho (null/false — yo'q edi)
     * @param mixed $yangi yangi baho
     */
    public static function baho(int $studentid, int $courseid, string $nima, $eski, $yangi, string $url): void {
        if ($yangi === null || $yangi === false || trim((string) $yangi) === '') {
            return;
        }
        $bor = !($eski === null || $eski === false || trim((string) $eski) === '');
        if ($bor && is_numeric($eski) && is_numeric($yangi) && (float) $eski == (float) $yangi) {
            return;
        }
        if ($bor && (string) $eski === (string) $yangi) {
            return;
        }
        $a = (object) ['fan' => $nima, 'baho' => self::son($yangi), 'eski' => $bor ? self::son($eski) : ''];
        self::yubor('baho', $studentid, $bor ? 'bn_baho_ozgardi' : 'bn_baho_yangi', $a, $url);
    }

    /** Imtihon holati o'zgardi (otkazildi / yopildi) → koordinatorlar, o'zgartirgandan tashqari. */
    public static function imtihon_holat(\stdClass $exam, string $holat, int $actorid): void {
        if (!in_array($holat, ['otkazildi', 'yopildi'], true)) {
            return;
        }
        $a = (object) ['nomi' => format_string((string) ($exam->name ?? ''))];
        $url = '/local/targetzenit/baholash.php';
        foreach (self::rol_egalari('tzkoordinator') as $uid) {
            if ($uid !== $actorid) {
                self::yubor('imtihon', $uid, "bn_imtihon_$holat", $a, $url);
            }
        }
    }

    /** AI dars tahlili tayyor → direktor(lar) + dars o'qituvchisi. */
    public static function tahlil_tayyor(int $lessonid): void {
        global $DB;
        $l = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        if (!$l) {
            return;
        }
        $kurs = $DB->get_field('course', 'fullname', ['id' => $l->courseid]) ?: '';
        $oqituvchi = $l->teacherid ? \core_user::get_user((int) $l->teacherid) : null;
        $a = (object) [
            'kurs' => format_string($kurs),
            'sana' => userdate((int) $l->lessondate, get_string('strftimedatefullshort', 'langconfig')),
            'oqituvchi' => $oqituvchi ? fullname($oqituvchi) : '',
        ];
        foreach (self::rol_egalari('tzdirektor') as $uid) {
            if ($uid !== (int) $l->teacherid) {
                self::yubor('tahlil', $uid, 'bn_tahlil_direktor', $a,
                    '/local/targetzenit/dars_tahlil.php?lessonid=' . $lessonid);
            }
        }
        if ($oqituvchi) {
            self::yubor('tahlil', (int) $oqituvchi->id, 'bn_tahlil_oqituvchi', $a,
                '/local/targetzenit/darsim.php?id=' . $lessonid);
        }
    }

    /**
     * SERVER QO'RIQCHISI: dars yozuvi to'xtab qolgan → dars o'qituvchisiga.
     *
     * NEGA (dars 497, 2026-12-11): o'qituvchi yozuv oynasini kichraytirsa
     * brauzer uni muzlatadi va bo'lak kelmay qoladi; brauzer ichidagi hech bir
     * qorovul ishlamaydi (hammasi o'sha muzlagan oynada). Faqat server ko'radi
     * va faqat push (tzpush) o'qituvchining telefoniga yetadi — u aynan shu
     * paytda brauzerdan boshqa ishga o'tgan bo'ladi.
     */
    public static function yozuv_toxtadi(int $lessonid, int $teacherid, int $ovozsek): void {
        global $DB;
        if (!$teacherid) {
            return;
        }
        $l = $DB->get_record('local_targetzenit_lesson', ['id' => $lessonid]);
        $kurs = $l ? ($DB->get_field('course', 'fullname', ['id' => $l->courseid]) ?: '') : '';
        $a = (object) [
            'kurs' => format_string($kurs),
            'ovoz' => format_time(max(0, $ovozsek)),
        ];
        self::yubor('audio', $teacherid, 'bn_audio_stall', $a,
            '/local/targetzenit/rec.php?lessonid=' . $lessonid);
    }

    /** Yangi ota-ona murojaati → yo'nalish bo'yicha mas'ullar. */
    public static function murojaat_yangi(\stdClass $m): void {
        $cap = ((string) ($m->yonalish ?? '')) === 'CEO'
            ? 'local/targetzenit:murojaatceo' : 'local/targetzenit:murojaatdirektor';
        $a = (object) [
            'oquvchi' => (string) ($m->studentname ?? ''),
            'sinf' => (string) ($m->sinf ?? ''),
            'matn' => shorten_text((string) ($m->matn ?? ''), 150),
        ];
        $url = '/local/targetzenit/murojaat.php';
        foreach (self::huquq_egalari($cap) as $uid) {
            self::yubor('murojaat_yangi', $uid, 'bn_murojaat_yangi', $a, $url);
        }
    }

    /** Xodim turniketdan o'tdi → zam direktor(lar). O'quvchi bo'lsa — jim. */
    public static function turniket_xodim(\stdClass $user, string $idnumber, string $yonalish, int $vaqt): void {
        if (!self::is_xodim($idnumber) || !in_array($yonalish, turniket::YONALISHLAR, true)) {
            return;
        }
        $ism = fullname($user);
        $url = '/local/targetzenit/kirdi_chiqdi_kun.php';
        foreach (self::rol_egalari('tzzam') as $uid) {
            if ($uid === (int) $user->id) {
                continue;
            }
            $oluvchi = \core_user::get_user($uid);
            $soat = userdate($vaqt, get_string('strftimetime24', 'langconfig'),
                \core_date::get_user_timezone($oluvchi));
            self::yubor('turniket_xodim', $uid, "bn_turniket_$yonalish",
                (object) ['ism' => $ism, 'soat' => $soat], $url);
        }
    }

    /**
     * Ichki CRM topshirig'i bo'yicha hodisa (ishlarim) — kalit `bn_ish_*`.
     * Havola to'g'ridan ish kartasiga olib boradi.
     */
    public static function ish_hodisa(string $kalit, int $to, \stdClass $a,
                                       int $ishid, int $ijroid): void {
        self::yubor('ish', $to, $kalit, $a,
            '/local/targetzenit/ish.php?id=' . $ishid . '&ijro=' . $ijroid);
    }

    /** Xavotir ishi (xcase) hodisasi — kalit `bn_xv_*`, havola ish kartasiga. */
    public static function xcase_hodisa(string $kalit, int $to, \stdClass $a,
                                         int $caseid): void {
        self::yubor('ish', $to, $kalit, $a,
            '/local/targetzenit/xcase.php?id=' . $caseid);
    }

    /** Maqtov (kudos) — tutorga; havola o'quvchining 360 kartasiga. */
    public static function maqtov(int $to, \stdClass $a, int $studentid): void {
        self::yubor('ish', $to, 'bn_xv_maqtov', $a,
            '/local/targetzenit/oquvchi360.php?userid=' . $studentid);
    }

    /** Ish bo'yicha jamlama xabar — havola ro'yxat sahifasiga (ishlarim). */
    public static function ish_royxat(string $kalit, int $to, \stdClass $a): void {
        self::yubor('ish', $to, $kalit, $a, '/local/targetzenit/ishlarim.php');
    }

    /**
     * TUTORGA: «bola maktabda (turniketdan kirgan), lekin darsda yo'q deb
     * belgilandi» — jonli nazorat signali (tutorpanel::darsda_yoq_xabari).
     * Provider `turniket` — mavjud, mazmunan ham turniket-signal.
     * Havola tutor panelining o'sha kun / o'sha guruh davomat ko'rinishiga.
     */
    public static function tutor_darsda_yoq(int $to, \stdClass $a, string $sana,
            string $guruh): void {
        $url = new \moodle_url('/local/targetzenit/tutor.php',
            ['view' => 'davomat', 'sana' => $sana, 'guruh' => $guruh]);
        self::yubor('turniket', $to, 'bn_tyoq', $a, $url->out_as_local_url(false));
    }

    /**
     * DETENTION («Detention»ga qoldirildi) → o'quvchining O'ZIGA va OTA-ONASIGA.
     *
     * NEGA OTA-ONAGA HAM: bu intizom chorasi — bola kechqurun maktabda
     * qoladi, ota-ona buni bilishi SHART (baho bildirishnomasidan farqi shu:
     * baho faqat o'quvchi akkauntiga ketadi, chunki ota-ona o'sha akkaunt
     * bilan ham kiradi; detention esa kunning rejasini o'zgartiradi —
     * bola kechqurun maktabda qoladi).
     * Qoldirgan o'qituvchining o'ziga yuborilmaydi.
     */
    public static function detention(\stdClass $d): void {
        global $DB;
        $kurs = $d->courseid
            ? ($DB->get_field('course', 'fullname', ['id' => $d->courseid]) ?: '') : '';
        $oquvchi = \core_user::get_user((int) $d->userid);
        $a = (object) [
            'fan' => format_string($kurs),
            'sana' => userdate(strtotime((string) $d->sana),
                get_string('strftimedatefullshort', 'langconfig')),
            'vaqt' => (string) ($d->boshvaqt ?? ''),
            'xona' => (string) ($d->xona ?? ''),
            'club' => (string) ($d->clubname ?? ''),
            'sabab' => detention::sabab_label((string) $d->sabab),
            'izoh' => (string) ($d->izoh ?? ''),
            'oquvchi' => $oquvchi ? fullname($oquvchi) : '',
        ];
        $url = '/local/targetzenit/oquvchi_portal.php?view=jadval';

        if ((int) $d->userid !== (int) $d->bergankim) {
            self::yubor('detention', (int) $d->userid, 'bn_det_yangi', $a, $url);
        }
        foreach (self::ota_onalari((int) $d->userid) as $uid) {
            if ($uid !== (int) $d->bergankim) {
                self::yubor('detention', $uid, 'bn_det_ota', $a, $url);
            }
        }
    }

    // ============================================================ YORDAMCHI

    public static function is_xodim(string $idnumber): bool {
        foreach (self::XODIM_PREFIKS as $p) {
            if ($idnumber !== '' && str_starts_with($idnumber, $p)) {
                return true;
            }
        }
        return false;
    }

    /**
     * O'quvchining ota-ona akkauntlari (Guardian — `_ota` jadvali).
     * Jadval hali yaratilmagan saytda bo'sh qaytadi (deploy tartibi).
     */
    public static function ota_onalari(int $studentid): array {
        global $DB;
        try {
            $ids = $DB->get_fieldset_sql("
                SELECT DISTINCT o.otauserid
                  FROM {local_targetzenit_ota} o
                  JOIN {user} u ON u.id = o.otauserid
                 WHERE o.farzanduserid = :s AND u.deleted = 0 AND u.suspended = 0",
                ['s' => $studentid]);
        } catch (\Throwable $e) {
            return [];
        }
        return array_map('intval', $ids);
    }

    /** Tizim rolidagi faol foydalanuvchilar (id lar). */
    public static function rol_egalari(string $shortname): array {
        global $DB;
        $rid = $DB->get_field('role', 'id', ['shortname' => $shortname]);
        if (!$rid) {
            return [];
        }
        $ids = $DB->get_fieldset_sql("
            SELECT DISTINCT u.id
              FROM {role_assignments} ra
              JOIN {user} u ON u.id = ra.userid
             WHERE ra.roleid = :rid AND ra.contextid = :ctx
               AND u.deleted = 0 AND u.suspended = 0",
            ['rid' => $rid, 'ctx' => \context_system::instance()->id]);
        return array_map('intval', $ids);
    }

    /** Tizim kontekstida huquqi bor faol foydalanuvchilar (id lar). */
    public static function huquq_egalari(string $cap): array {
        $users = get_users_by_capability(\context_system::instance(), $cap, 'u.id, u.suspended');
        $out = [];
        foreach ($users as $u) {
            if (empty($u->suspended)) {
                $out[] = (int) $u->id;
            }
        }
        return $out;
    }

    /** 5.00 → 5, 4.5 → 4.5; son bo'lmasa o'zi. */
    protected static function son($v): string {
        return is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') : (string) $v;
    }

    /**
     * Bitta bildirishnoma. Sarlavha `<kalit>_subject`, matn `<kalit>_body` — oluvchi tilida.
     * Xato yutiladi (asosiy amal yiqilmasin).
     */
    protected static function yubor(string $provider, int $to, string $kalit, \stdClass $a, string $url): void {
        try {
            $oluvchi = \core_user::get_user($to);
            if (!$oluvchi || $oluvchi->deleted || $oluvchi->suspended) {
                return;
            }
            $til = $oluvchi->lang ?: current_language();
            $sm = get_string_manager();
            $sarlavha = $sm->get_string("{$kalit}_subject", 'local_targetzenit', $a, $til);
            $matn = $sm->get_string("{$kalit}_body", 'local_targetzenit', $a, $til);

            $m = new \core\message\message();
            $m->component = 'local_targetzenit';
            $m->name = $provider;
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $oluvchi;
            $m->subject = $sarlavha;
            $m->fullmessage = $matn;
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = \html_writer::tag('p', s($matn));
            $m->smallmessage = $matn;
            $m->notification = 1;
            $m->contexturl = (new \moodle_url($url))->out(false);
            $m->contexturlname = $sarlavha;
            message_send($m);
        } catch (\Throwable $e) {
            debugging("bildirishnoma $provider → $to: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
