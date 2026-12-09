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
     * DIREKTOR TAHLILI — bitta oyda XODIMLAR bo'yicha intizom manzarasi.
     *
     * Manbalar: turniket o'tishlari (checkin) + yo'qlama sabab qaydlari
     * (sabab — Frappe Davomat Sabab nusxasi). FAQAT XODIM (idnumber HR-EMP):
     * o'quvchiga kech/erta mezoni qo'llanmaydi (dars jadvali boshqa).
     *
     * Qaytaradi: ['xodimlar' => [idnumber => obj], 'ish_kunlari' => int]
     * obj: userid, ism, kelgan, kech[], erta[], ruxsat[], kasal[], xizmat[],
     * sababsiz[] ({sana,tushuntirish}), kelmasdan_yozgan[], erta_yozgan[].
     */
    public static function oy_tahlil(int $yil, int $oy, \stdClass $foruser): array {
        global $DB;
        $tz = \core_date::get_user_timezone_object($foruser);
        $hozir = new \DateTime('now', $tz);
        $boshi = (new \DateTime(sprintf('%04d-%02d-01 00:00:00', $yil, $oy), $tz))->getTimestamp();
        $keyin = $oy == 12 ? [$yil + 1, 1] : [$yil, $oy + 1];
        $oxiri = (new \DateTime(sprintf('%04d-%02d-01 00:00:00', $keyin[0], $keyin[1]), $tz))->getTimestamp();

        $xodimlar = [];
        $ol = function (string $idn, int $userid = 0, string $ism = '') use (&$xodimlar) {
            if (!isset($xodimlar[$idn])) {
                $xodimlar[$idn] = (object) [
                    'idnumber' => $idn, 'userid' => $userid,
                    'ism' => $ism !== '' ? $ism : $idn,
                    'kelgan' => 0, 'kech' => [], 'erta' => [],
                    'ruxsat' => [], 'kasal' => [], 'xizmat' => [], 'sababsiz' => [],
                    'kelmasdan_yozgan' => [], 'erta_yozgan' => [],
                ];
            } else if ($userid && !$xodimlar[$idn]->userid) {
                $xodimlar[$idn]->userid = $userid;
                if ($ism !== '') {
                    $xodimlar[$idn]->ism = $ism;
                }
            }
            return $xodimlar[$idn];
        };

        // ---- turniket: kun kesimida birinchi/oxirgi o'tish (faqat xodimlar)
        $rows = $DB->get_records_sql(
            "SELECT c.id, c.userid, c.useridnumber, c.yonalish, c.vaqt,
                    u.firstname, u.lastname
               FROM {local_targetzenit_checkin} c
          LEFT JOIN {user} u ON u.id = c.userid AND u.deleted = 0
              WHERE c.vaqt >= :b AND c.vaqt < :o
                AND " . $DB->sql_like('c.useridnumber', ':pfx') . "
           ORDER BY c.vaqt ASC, c.id ASC",
            ['b' => $boshi, 'o' => $oxiri, 'pfx' => 'HR-EMP%']);

        $kunlar = [];   // [idnumber][YYYY-MM-DD] => {birinchi, oxirgi_ev}
        foreach ($rows as $r) {
            // DIQQAT: userdate'ning %d/%m'i NOLSIZ qaytaradi ("2026-12-1") —
            // sabab jadvalidagi "2026-12-01" bilan solishtirish va "< bugun"
            // satr-taqqoslash buzilardi; shuning uchun qat'iy qayta formatlaymiz.
            $kun = sprintf('%04d-%02d-%02d',
                (int) userdate($r->vaqt, '%Y', $tz->getName()),
                (int) userdate($r->vaqt, '%m', $tz->getName()),
                (int) userdate($r->vaqt, '%d', $tz->getName()));
            $x = $ol($r->useridnumber, (int) $r->userid,
                trim(($r->lastname ?? '') . ' ' . ($r->firstname ?? '')));
            if (!isset($kunlar[$r->useridnumber][$kun])) {
                $kunlar[$r->useridnumber][$kun] = (object) ['birinchi' => (int) $r->vaqt];
                $x->kelgan++;
            }
            $kunlar[$r->useridnumber][$kun]->oxirgi = $r;
        }

        $bugun = $hozir->format('Y-m-d');
        $kun_yakun_soat = (int) $hozir->format('H') >= 18;
        foreach ($kunlar as $idn => $xkunlar) {
            $x = $xodimlar[$idn];
            foreach ($xkunlar as $kun => $k) {
                $soat = userdate($k->birinchi, '%H:%M', $tz->getName());
                $daq = (int) substr($soat, 0, 2) * 60 + (int) substr($soat, 3, 2);
                if ($daq > 9 * 60) {
                    $x->kech[] = (object) ['sana' => $kun, 'vaqt' => $soat];
                }
                // erta: kun yakunlangan, oxirgi hodisa CHIQISH va u 18:00 dan
                // oldin; yakshanba hisobga olinmaydi
                $yakun = $kun < $bugun || ($kun === $bugun && $kun_yakun_soat);
                $w = (int) userdate($k->oxirgi->vaqt, '%w', $tz->getName());
                if ($yakun && $w != 0 && $k->oxirgi->yonalish === 'chiqdi') {
                    $osoat = userdate($k->oxirgi->vaqt, '%H:%M', $tz->getName());
                    $odaq = (int) substr($osoat, 0, 2) * 60 + (int) substr($osoat, 3, 2);
                    if ($odaq < 18 * 60) {
                        $x->erta[] = (object) ['sana' => $kun, 'vaqt' => $osoat];
                    }
                }
            }
        }

        // ---- sabab qaydlari (Frappe'dan kelgan nusxa)
        $sabablar = $DB->get_records_sql(
            "SELECT s.id, s.useridnumber, s.sana, s.sabab, s.tushuntirish,
                    u.id AS uid, u.firstname, u.lastname
               FROM {local_targetzenit_sabab} s
          LEFT JOIN {user} u ON u.idnumber = s.useridnumber AND u.deleted = 0
              WHERE " . $DB->sql_like('s.sana', ':oy') . "
           ORDER BY s.sana ASC",
            ['oy' => sprintf('%04d-%02d-%%', $yil, $oy)]);

        foreach ($sabablar as $sb) {
            $x = $ol($sb->useridnumber, (int) ($sb->uid ?? 0),
                trim(($sb->lastname ?? '') . ' ' . ($sb->firstname ?? '')));
            $q = (object) ['sana' => $sb->sana, 'tushuntirish' => $sb->tushuntirish];
            $keldi = isset($kunlar[$sb->useridnumber][$sb->sana]);
            $erta_shu_kun = false;
            foreach ($x->erta as $e) {
                if ($e->sana === $sb->sana) {
                    $erta_shu_kun = true;
                    break;
                }
            }
            switch ($sb->sabab) {
                case 'Ruxsat olgan':
                    $x->ruxsat[] = $q;
                    break;
                case 'Kasal':
                    $x->kasal[] = $q;
                    break;
                case 'Xizmatda':
                    $x->xizmat[] = $q;
                    break;
                case 'Sababsiz':
                    $x->sababsiz[] = $q;
                    if ($sb->tushuntirish === 'Yozgan') {
                        if (!$keldi) {
                            $x->kelmasdan_yozgan[] = $q;
                        } else if ($erta_shu_kun) {
                            $x->erta_yozgan[] = $q;
                        }
                    }
                    break;
            }
        }

        // Oyning o'tgan qismidagi ish kunlari (dushanba..shanba)
        $ish = 0;
        $d = new \DateTime(sprintf('%04d-%02d-01', $yil, $oy), $tz);
        $oxirgi_kun = min($hozir->getTimestamp(), $oxiri - 1);
        while ($d->getTimestamp() <= $oxirgi_kun && (int) $d->format('n') == $oy) {
            if ($d->format('w') != 0) {
                $ish++;
            }
            $d->modify('+1 day');
        }

        uasort($xodimlar, fn($a, $b) => strcoll($a->ism, $b->ism));
        return ['xodimlar' => $xodimlar, 'ish_kunlari' => $ish];
    }

    /** Bitta kunning sabab qaydlari (Frappe nusxasi) — [idnumber => row]. */
    public static function kun_sabablar(string $sana): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('local_targetzenit_sabab', ['sana' => $sana]) as $r) {
            $out[$r->useridnumber] = $r;
        }
        return $out;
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
