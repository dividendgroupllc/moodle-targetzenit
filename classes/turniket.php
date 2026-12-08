<?php
// Copyright (c) 2026, Target Zenit
//
// TURNIKET KIRDI-CHIQDI — Frappe'dan real vaqtda keladi.
//
// OQIM: Hikvision terminal -> Frappe `turniket` app webhook (parse, dublikat,
// odamga bog'lash) -> Frappe hook har hodisani SHU YERGA uzatadi
// (push_checkin). Moodle hech narsa hisoblamaydi: tayyor «falonchi 08:52 da
// kirdi» faktini oladi, o'z jadvaliga yozadi va egasiga Moodle'ning STANDART
// bildirishnoma tizimi orqali xabar beradi (qo'ng'iroqcha, mobil ilova).
//
// NEGA JADVALGA HAM YOZAMIZ: (1) dublikatni ushlash — Frappe qayta yuborsa
// (navbat retry, 10 daqiqalik zaxira cron) xabar IKKI MARTA ketmasligi kerak,
// checkinid bo'yicha unikal yozuv shu eshik; (2) tarix Moodle ichida lokal
// qoladi — keyinchalik «kirdi-chiqdilarim» sahifasi Frappe'ga murojaat
// qilmasdan shu jadvaldan o'qiydi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class turniket {

    /** Hodisa yo'nalishlari — Frappe shu qiymatlarni yuboradi. */
    const YONALISHLAR = ['kirdi', 'chiqdi', 'otdi'];

    /**
     * Frappe'dan kelgan hodisalar to'plamini qabul qiladi.
     *
     * Har hodisa: checkinid (Frappe Turniket Checkin.name — dublikat kaliti),
     * useridnumber (Student.name yoki Employee.name = user.idnumber),
     * yonalish (kirdi/chiqdi/otdi), vaqt (epoch), terminal nomi.
     *
     * @return array {yangi, takror, topilmadi, xabar}
     */
    public static function qabul(array $events): array {
        global $DB;

        $yangi = 0;
        $takror = 0;
        $topilmadi = 0;
        $xabar = 0;

        foreach ($events as $e) {
            $checkinid = trim($e['checkinid']);
            $idnumber = trim($e['useridnumber']);
            $yonalish = strtolower(trim($e['yonalish']));
            if ($checkinid === '' || $idnumber === '') {
                continue;
            }
            if (!in_array($yonalish, self::YONALISHLAR, true)) {
                $yonalish = 'otdi';
            }

            // Dublikat — Frappe retry qilgan: jim o'tamiz, xabar ham yo'q.
            if ($DB->record_exists('local_targetzenit_checkin',
                    ['checkinid' => $checkinid])) {
                $takror++;
                continue;
            }

            $user = $DB->get_record('user',
                ['idnumber' => $idnumber, 'deleted' => 0],
                'id, suspended, lang, timezone, firstname, lastname',
                IGNORE_MULTIPLE);

            $DB->insert_record('local_targetzenit_checkin', (object) [
                'checkinid' => $checkinid,
                'useridnumber' => $idnumber,
                'userid' => $user->id ?? 0,
                'yonalish' => $yonalish,
                'vaqt' => (int) $e['vaqt'],
                'terminal' => trim($e['terminal'] ?? ''),
                'timecreated' => time(),
            ]);
            $yangi++;

            // Akkaunti yo'q (hali sinxron bo'lmagan) yoki ketgan (suspend)
            // odamga xabar yuborilmaydi — yozuv esa tarix uchun qoladi.
            if (!$user) {
                $topilmadi++;
                continue;
            }
            if (!empty($user->suspended)) {
                continue;
            }

            self::bildirishnoma($user, $yonalish, (int) $e['vaqt'],
                trim($e['terminal'] ?? ''));
            $xabar++;

            // Zam direktorga — faqat XODIM o'tganda (o'quvchilarniki ota-onaga boradi).
            bildirishnoma::turniket_xodim($user, $idnumber, $yonalish, (int) $e['vaqt']);
        }

        return ['yangi' => $yangi, 'takror' => $takror,
                'topilmadi' => $topilmadi, 'xabar' => $xabar];
    }

    // =============================================================== O'QISH

    /** Bu odamning turniket yozuvi bormi — menyu havolasi sharti. */
    public static function has_any(int $userid): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_checkin', ['userid' => $userid]);
    }

    /**
     * Bitta odamning BIR OYLIK o'tishlari — vaqt bo'yicha o'sib boradi.
     *
     * Oy chegaralari FOYDALANUVCHI vaqt mintaqasida olinadi (epoch'lar UTC,
     * lekin "26-noyabr" odam uchun o'z mintaqasidagi kun).
     */
    public static function oy_rows(int $userid, int $yil, int $oy, \stdClass $user): array {
        global $DB;
        $tz = \core_date::get_user_timezone_object($user);
        $boshi = (new \DateTime(sprintf('%04d-%02d-01 00:00:00', $yil, $oy), $tz))->getTimestamp();
        $keyin = $oy == 12 ? [$yil + 1, 1] : [$yil, $oy + 1];
        $oxiri = (new \DateTime(sprintf('%04d-%02d-01 00:00:00', $keyin[0], $keyin[1]), $tz))->getTimestamp();
        return $DB->get_records_select('local_targetzenit_checkin',
            'userid = :u AND vaqt >= :b AND vaqt < :o',
            ['u' => $userid, 'b' => $boshi, 'o' => $oxiri],
            'vaqt ASC, id ASC');
    }

    /**
     * BIR KUNNING HAMMA o'tishlari — rahbariyat kun paneli uchun.
     *
     * Har qator user ma'lumoti bilan birga keladi (ism, idnumber). Akkaunti
     * topilmagan (userid=0) qatorlar ham qaytadi — ular panelda "akkauntsiz"
     * bo'lib ko'rinadi, yashirilsa rahbar ularni umuman bilmay qolardi.
     */
    public static function kun_rows_all(int $yil, int $oy, int $kun,
                                        \stdClass $foruser): array {
        global $DB;
        $tz = \core_date::get_user_timezone_object($foruser);
        $boshi = (new \DateTime(sprintf('%04d-%02d-%02d 00:00:00', $yil, $oy, $kun), $tz))
            ->getTimestamp();
        $oxiri = $boshi + 24 * 3600;
        return $DB->get_records_sql(
            "SELECT c.id, c.userid, c.useridnumber, c.yonalish, c.vaqt, c.terminal,
                    u.firstname, u.lastname
               FROM {local_targetzenit_checkin} c
          LEFT JOIN {user} u ON u.id = c.userid AND u.deleted = 0
              WHERE c.vaqt >= :b AND c.vaqt < :o
           ORDER BY c.vaqt ASC, c.id ASC",
            ['b' => $boshi, 'o' => $oxiri]);
    }

    /**
     * Moodle'ning STANDART bildirishnoma tizimi orqali xabar — egasining
     * O'Z akkauntiga (o'quvchida ota-ona bolasining logini bilan kiradi).
     *
     * Til — OLUVCHINING Moodle tili (uz/ru/en), joriy sessiya tili emas:
     * xabar web-servis kontekstida yuboriladi, u yerda til Frappe tokeni
     * egasiniki bo'lardi.
     */
    protected static function bildirishnoma(\stdClass $user, string $yonalish,
                                            int $vaqt, string $terminal): void {
        $oluvchi = \core_user::get_user($user->id);
        if (!$oluvchi) {
            return;
        }
        $til = $oluvchi->lang ?: current_language();
        $sm = get_string_manager();

        // Vaqt OLUVCHI vaqt mintaqasida (userdate) — O'zbekiston qoidasi
        // bo'yicha akkauntlar Asia/Tashkent'da.
        $soat = userdate($vaqt, get_string('strftimetime24', 'langconfig'),
            \core_date::get_user_timezone($oluvchi));
        $sana = userdate($vaqt, get_string('strftimedatefullshort', 'langconfig'),
            \core_date::get_user_timezone($oluvchi));

        $a = (object) ['soat' => $soat, 'sana' => $sana, 'terminal' => $terminal];
        $sarlavha = $sm->get_string("tz_turniket_subject_$yonalish",
            'local_targetzenit', $a, $til);
        $body = $sm->get_string("tz_turniket_body_$yonalish",
            'local_targetzenit', $a, $til);
        if ($terminal !== '') {
            $body .= ' (' . $terminal . ')';
        }

        $m = new \core\message\message();
        $m->component = 'local_targetzenit';
        $m->name = 'turniket';
        $m->userfrom = \core_user::get_noreply_user();
        $m->userto = $oluvchi;
        $m->subject = $sarlavha;
        $m->fullmessage = $body;
        $m->fullmessageformat = FORMAT_PLAIN;
        $m->fullmessagehtml = \html_writer::tag('p', s($body));
        $m->smallmessage = $body;
        $m->notification = 1;

        message_send($m);
    }
}
