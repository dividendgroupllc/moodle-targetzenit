<?php
// MULOQOT (chat) — Moodle message conversations API ustida yupqa qatlam.
//
// QAROR: xabarlar, o'qilganlik, push, mobil ilova — YADRODAN bepul keladi
// (\core_message\api). Plagin faqat boshqaruv qatlamini qo'shadi (_chat):
// egasi, biriktirilgan sinf guruhi (avto-taklif), yozish siyosati, ko'rinish.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

use core_message\api;

class chat {

    const TURLAR = ['sinf_otaona', 'kafedra', 'erkin'];

    /**
     * Guruh chat yaratadi: core conversation + _chat yozuvi, a'zolarni qo'shadi.
     *
     * @param string $nom chat nomi
     * @param array $userids boshlang'ich a'zolar (ega ham qo'shiladi)
     * @param int $courseid biriktirilgan sinf kursi (avto-taklif); 0 = erkin
     * @return int _chat.id
     */
    public static function guruh_yarat(string $nom, array $userids, int $courseid = 0,
                                        string $turi = 'erkin'): int {
        global $DB, $USER;

        $userids = array_values(array_unique(array_map('intval',
            array_merge([(int) $USER->id], $userids))));
        $nom = \core_text::substr(trim($nom), 0, 255);
        if ($nom === '') {
            $nom = get_string('chat_default', 'local_targetzenit');
        }

        $conv = api::create_conversation(
            api::MESSAGE_CONVERSATION_TYPE_GROUP, $userids, $nom,
            api::MESSAGE_CONVERSATION_ENABLED,
            'local_targetzenit', 'chat', $courseid ?: null,
            \context_system::instance()->id);

        $id = $DB->insert_record('local_targetzenit_chat', (object) [
            'conversationid' => (int) $conv->id,
            'egauserid' => (int) $USER->id,
            'courseid' => $courseid,
            'turi' => in_array($turi, self::TURLAR, true) ? $turi : 'erkin',
            'yozish' => 'hamma',
            'korinish' => 'azolar',
            'timecreated' => time(),
        ]);
        return (int) $id;
    }

    /** _chat yozuvi conversation bo'yicha (bo'lmasa null). */
    public static function by_conversation(int $convid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_chat', ['conversationid' => $convid]);
        return $r ?: null;
    }

    /**
     * Foydalanuvchining suhbatlari (guruh + shaxsiy), eng yangisi yuqorida.
     * Yadro get_conversations qaytaradi: id, name, members, messages, ...
     */
    public static function mening_chatlarim(int $userid, int $limit = 50): array {
        return api::get_conversations($userid, 0, $limit);
    }

    /** Suhbat xabarlari (eskisidan yangisiga). */
    public static function xabarlar(int $userid, int $convid, int $limit = 100): array {
        $r = api::get_conversation_messages($userid, $convid, 0, $limit, 'timecreated ASC');
        return $r['messages'] ?? [];
    }

    /** Xabar yuboradi (yozish siyosati tekshiriladi). */
    public static function yubor(int $userid, int $convid, string $matn): bool {
        $matn = trim($matn);
        if ($matn === '') {
            return false;
        }
        $chat = self::by_conversation($convid);
        // «faqat_ega» siyosati: faqat ega yoza oladi (e'lon rejimi).
        if ($chat && $chat->yozish === 'faqat_ega' && (int) $chat->egauserid !== $userid) {
            return false;
        }
        // Moodle maxfiylik to'sig'i (shaxsiy suhbatda qabul qiluvchi sozlamasi):
        // yubora olmasak, yadro istisno tashlab butun sahifani yiqitmasin uchun
        // oldindan tekshiramiz va tushunarli «false» qaytaramiz.
        if (!api::can_send_message_to_conversation($userid, $convid)) {
            return false;
        }
        api::send_message_to_conversation($userid, $convid, $matn, FORMAT_PLAIN);
        return true;
    }

    /** Suhbatga a'zo qo'shadi (faqat ega). */
    public static function azo_qosh(int $convid, array $userids): void {
        $userids = array_values(array_filter(array_map('intval', $userids)));
        if ($userids) {
            api::add_members_to_conversation($userids, $convid);
        }
    }

    /**
     * Sinf guruhiga biriktirilgan chatlar uchun: kursning o'quvchilarini
     * (ota-ona = farzand akkaunti) suhbatga sinxronlaydi — yangi o'quvchi
     * qo'shilsa avtomatik taklif qilinadi (maket qarori).
     */
    public static function sinf_sinxron(\stdClass $chat): int {
        global $DB;

        if ((int) $chat->courseid <= 0) {
            return 0;
        }
        $role = $DB->get_record('role', ['shortname' => 'student'], 'id');
        $ctx = \context_course::instance((int) $chat->courseid, IGNORE_MISSING);
        if (!$role || !$ctx) {
            return 0;
        }
        // lesson::students() faqat faol yozilganlarni beradi — guruhdan
        // chiqqan (suspend) o'quvchi chatga qo'shilmaydi.
        $kerak = array_keys(lesson::students($ctx));
        $bor = $DB->get_fieldset_select('message_conversation_members', 'userid',
            'conversationid = :c', ['c' => (int) $chat->conversationid]);
        $qosh = array_diff($kerak, $bor);
        if ($qosh) {
            self::azo_qosh((int) $chat->conversationid, $qosh);
        }
        return count($qosh);
    }

    /**
     * SHAXSIY (1:1) suhbat: bor bo'lsa topadi, yo'q bo'lsa yaratadi.
     * @return int conversation id
     */
    public static function shaxsiy(int $otherid): int {
        global $USER;
        $me = (int) $USER->id;
        if ($otherid === $me) {
            return 0;
        }
        $convid = api::get_conversation_between_users([$me, $otherid]);
        if (!$convid) {
            $conv = api::create_conversation(
                api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL, [$me, $otherid]);
            $convid = $conv->id;
        }
        // Yadro maxfiylik to'sig'i (qabul qiluvchi «faqat kontaktlar» yoki umumiy
        // kurs yo'q) — Moodle o'zi buni KONTAKT orqali ochadi. O'qituvchi yozishni
        // o'zi boshlagani uchun ikkovini kontakt qilamiz (sof core api), shunda
        // send_message_to_conversation to'g'ridan-to'g'ri yuboradi.
        if (!api::is_contact($me, $otherid)) {
            api::add_contact($me, $otherid);
        }
        return (int) $convid;
    }

    /**
     * Shaxsiy xabar uchun odamlar: o'qituvchining o'z guruhlari o'quvchilari
     * (ota-ona = farzand akkaunti) + hamkasb o'qituvchilar. [userid => nom].
     */
    public static function odamlar(int $userid, string $year): array {
        global $DB, $USER;

        $out = [];

        // O'QUVCHI (= ota-ona, farzand akkaunti bilan): faqat O'Z
        // O'QITUVCHILARI. Sinfdoshlar ko'rinmaydi (maxfiylik qarori —
        // o'quvchi boshqa o'quvchini ko'rmaydi), butun shtat ro'yxati ham
        // berilmaydi (ota-ona faqat darsiga kiradigan o'qituvchiga yozadi).
        // OTA-ONA: barcha farzandlarining o'qituvchilari (birlashma).
        if ($userid === (int) $USER->id && ota::otami($userid)) {
            foreach (ota::farzandlar($userid) as $f) {
                foreach (enrol_get_all_users_courses((int) $f->id, true, 'id') as $c) {
                    $ctx = \context_course::instance((int) $c->id, IGNORE_MISSING);
                    if (!$ctx) {
                        continue;
                    }
                    foreach (get_enrolled_users($ctx, 'local/targetzenit:teach',
                            0, 'u.id, u.firstname, u.lastname, u.firstnamephonetic, '
                            . 'u.lastnamephonetic, u.middlename, u.alternatename') as $t) {
                        $out[(int) $t->id] = fullname($t) . ' · '
                            . get_string('teacher', 'local_targetzenit');
                    }
                }
            }
            asort($out);
            return $out;
        }

        // oquvchimi() joriy $USER ga qaraydi — shuning uchun faqat o'ziga.
        if ($userid === (int) $USER->id && \local_targetzenit\output\maket::oquvchimi()) {
            foreach (enrol_get_all_users_courses($userid, true, 'id') as $c) {
                $ctx = \context_course::instance((int) $c->id, IGNORE_MISSING);
                if (!$ctx) {
                    continue;
                }
                foreach (get_enrolled_users($ctx, 'local/targetzenit:teach',
                        0, 'u.id, u.firstname, u.lastname, u.firstnamephonetic, '
                        . 'u.lastnamephonetic, u.middlename, u.alternatename') as $t) {
                    if ((int) $t->id !== $userid) {
                        $out[(int) $t->id] = fullname($t) . ' · '
                            . get_string('teacher', 'local_targetzenit');
                    }
                }
            }
            asort($out);
            return $out;
        }

        // 1) O'z guruhlari o'quvchilari
        foreach (journal::my_courses($userid, $year) as $cid => $kurs) {
            $ctx = \context_course::instance((int) $cid, IGNORE_MISSING);
            if (!$ctx) {
                continue;
            }
            foreach (lesson::students($ctx) as $s) {
                $out[(int) $s->id] = fullname($s) . ' · '
                    . get_string('student', 'local_targetzenit');
            }
        }
        // 2) Hamkasb o'qituvchilar (teacherkey bor foydalanuvchilar)
        $staff = $DB->get_records_sql("
            SELECT st.userid, u.firstname, u.lastname
              FROM {local_targetzenit_staff} st
              JOIN {user} u ON u.id = st.userid
             WHERE st.userid IS NOT NULL AND st.userid <> :me", ['me' => $userid]);
        foreach ($staff as $t) {
            $out[(int) $t->userid] = fullname($t) . ' · '
                . get_string('teacher', 'local_targetzenit');
        }
        asort($out);
        return $out;
    }

    /** Foydalanuvchi shu suhbat a'zosimi. */
    public static function azomi(int $userid, int $convid): bool {
        global $DB;
        return $DB->record_exists('message_conversation_members',
            ['conversationid' => $convid, 'userid' => $userid]);
    }

    /** Foydalanuvchi shu chatning egasimi (boshqaruvchi). */
    public static function ega_mi(int $convid, int $userid): bool {
        $chat = self::by_conversation($convid);
        return $chat && (int) $chat->egauserid === $userid;
    }

    /**
     * Suhbat a'zolari: [userid => fullname], o'zim tashqari, ism bo'yicha.
     */
    public static function azolar_royxati(int $convid): array {
        global $DB, $USER;
        $rows = $DB->get_records_sql("
            SELECT u.id, u.firstname, u.lastname
              FROM {message_conversation_members} m
              JOIN {user} u ON u.id = m.userid
             WHERE m.conversationid = :c AND u.id <> :me AND u.deleted = 0",
            ['c' => $convid, 'me' => (int) $USER->id]);
        $out = [];
        foreach ($rows as $u) {
            $out[(int) $u->id] = fullname($u);
        }
        asort($out);
        return $out;
    }

    /** Suhbatdan a'zo chiqaradi (faqat guruh; faqat ega chaqiradi). */
    public static function azo_chiqar(int $convid, array $userids): void {
        $userids = array_values(array_filter(array_map('intval', $userids)));
        if ($userids) {
            api::remove_members_from_conversation($userids, $convid);
        }
    }

    /** Yozish siyosatini o'rnatadi (hamma|faqat_ega). */
    public static function yozish_sozla(int $convid, string $yozish): void {
        global $DB;
        $yozish = in_array($yozish, ['hamma', 'faqat_ega'], true) ? $yozish : 'hamma';
        $chat = self::by_conversation($convid);
        if ($chat) {
            $DB->set_field('local_targetzenit_chat', 'yozish', $yozish, ['id' => $chat->id]);
        }
    }

    // ============================================================ UCHRASHUV

    /**
     * Uchrashuv taklifi yaratadi: _uchrashuv yozuvi + suhbatga karta xabari
     * (push/mobil bepul). @return uchrashuv id.
     */
    public static function uchrashuv_yarat(int $convid, int $userid, int $sana,
                                           string $joy, string $izoh): int {
        global $DB;
        $id = $DB->insert_record('local_targetzenit_uchrashuv', (object) [
            'conversationid' => $convid,
            'taklifuserid' => $userid,
            'sana' => $sana,
            'joy' => \core_text::substr(trim($joy), 0, 255) ?: null,
            'izoh' => trim($izoh) !== '' ? trim($izoh) : null,
            'holat' => 'kutilmoqda',
            'timecreated' => time(),
        ]);
        // Suhbatga ko'rinadigan xabar — a'zolar va mobil ilova xabardor bo'ladi.
        $vaqt = userdate($sana, get_string('strftimedaydatetime', 'langconfig'));
        $matn = '📅 ' . get_string('uchr_taklif', 'local_targetzenit') . ': ' . $vaqt
            . ($joy !== '' ? ' · ' . $joy : '');
        if (api::can_send_message_to_conversation($userid, $convid)) {
            api::send_message_to_conversation($userid, $convid, $matn, FORMAT_PLAIN);
        }
        return (int) $id;
    }

    /** Suhbatning uchrashuvlari (yangi oldinda). */
    public static function uchrashuvlar(int $convid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_uchrashuv',
            ['conversationid' => $convid], 'sana DESC');
    }

    /**
     * Uchrashuv holatini o'zgartiradi — v2 (MULOQOT_ELON_ARXITEKTURA.md 2):
     * TASDIQ/RAD'ni QARSHI tomon beradi (taklif muallifi emas); muallif o'zi
     * faqat BEKOR qila oladi. Natija suhbatga xabar bo'lib tushadi (✅/❌) —
     * shu orqali push ham ketadi. @return bool o'zgardimi.
     */
    public static function uchrashuv_holat(int $uchrid, string $holat, int $userid): bool {
        global $DB;
        if (!in_array($holat, ['tasdiq', 'bekor'], true)) {
            return false;
        }
        $u = $DB->get_record('local_targetzenit_uchrashuv', ['id' => $uchrid]);
        if (!$u || $u->holat !== 'kutilmoqda'
                || !self::azomi($userid, (int) $u->conversationid)) {
            return false;
        }
        if ((int) $u->taklifuserid === $userid && $holat === 'tasdiq') {
            return false;   // o'z taklifini o'zi tasdiqlay olmaydi (edge 1)
        }
        $DB->set_field('local_targetzenit_uchrashuv', 'holat', $holat, ['id' => $uchrid]);
        $vaqt = userdate((int) $u->sana, get_string('strftimedaydatetime', 'langconfig'));
        $matn = ($holat === 'tasdiq' ? '✅ ' : '❌ ')
            . get_string($holat === 'tasdiq' ? 'uchr_tasdiqlandi' : 'uchr_bekor_qilindi',
                'local_targetzenit') . ': ' . $vaqt
            . ((string) $u->joy !== '' ? ' · ' . $u->joy : '');
        if (api::can_send_message_to_conversation($userid, (int) $u->conversationid)) {
            api::send_message_to_conversation($userid, (int) $u->conversationid,
                $matn, FORMAT_PLAIN);
        }
        return true;
    }

    /**
     * Rahbariyat ko'rinishi: barcha uchrashuvlar (davr bo'yicha) + suhbat
     * nomi/a'zolari. uchrashuvlar.php sahifasi uchun.
     */
    public static function uchrashuvlar_hammasi(string $davr = 'kelgusi',
                                                 int $limit = 300): array {
        global $DB;
        $shart = $davr === 'otgan' ? 'sana < :now' : 'sana >= :now';
        $tartib = $davr === 'otgan' ? 'sana DESC' : 'sana ASC';
        $rows = $DB->get_records_select('local_targetzenit_uchrashuv', $shart,
            ['now' => time() - 6 * HOURSECS], $tartib, '*', 0, $limit);
        if (!$rows) {
            return [];
        }
        $convids = array_unique(array_map(fn($r) => (int) $r->conversationid, $rows));
        [$in, $p] = $DB->get_in_or_equal($convids, SQL_PARAMS_NAMED);
        // A'zolar (ism bilan) — bitta so'rov, PHPda guruhlash.
        $azolar = [];
        $mrows = $DB->get_records_sql("
            SELECT mcm.id AS mid, mcm.conversationid, u.id AS uid,
                   u.firstname, u.lastname, u.firstnamephonetic,
                   u.lastnamephonetic, u.middlename, u.alternatename
              FROM {message_conversation_members} mcm
              JOIN {user} u ON u.id = mcm.userid
             WHERE mcm.conversationid $in AND u.deleted = 0", $p);
        foreach ($mrows as $m) {
            $azolar[(int) $m->conversationid][(int) $m->uid] = fullname($m);
        }
        // Guruh chat nomlari (_chat).
        $nomlar = [];
        foreach ($DB->get_records_select('local_targetzenit_chat',
                "conversationid $in", $p, '', 'id, conversationid, nom') as $c) {
            $nomlar[(int) $c->conversationid] = (string) $c->nom;
        }
        foreach ($rows as $r) {
            $r->azolar = $azolar[(int) $r->conversationid] ?? [];
            $r->chatnom = $nomlar[(int) $r->conversationid] ?? '';
        }
        return array_values($rows);
    }
}
