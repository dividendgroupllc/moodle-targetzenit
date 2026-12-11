<?php
// E'LONLAR — o'qituvchi o'z guruhiga, rahbariyat butun maktabga; o'quvchi
// (ota-ona farzand akkaunti bilan) ko'radi, o'qilganlik kuzatiladi, push ketadi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class elon {

    const TURLAR = ['oddiy', 'muhim', 'majlis'];
    /** Biriktirma fayllar maydoni (ish moduli limitlari qayta ishlatiladi). */
    const FILEAREA = 'elon';
    /** Xodimlar scope nishonlari. */
    const NISHONLAR = ['all', 'teachers', 'tutors'];

    /** Yangi e'lon yaratadi va o'quvchilarga xabarnoma yuboradi. */
    public static function yarat(\stdClass $d): int {
        global $DB, $USER;

        $rec = (object) [
            'muallifuserid' => (int) $USER->id,
            'scope' => in_array($d->scope ?? '', ['maktab', 'guruh', 'xodimlar'], true) ? $d->scope : 'guruh',
            'courseid' => (int) ($d->courseid ?? 0),
            'turi' => in_array($d->turi ?? '', self::TURLAR, true) ? $d->turi : 'oddiy',
            'sarlavha' => \core_text::substr(trim((string) ($d->sarlavha ?? '')), 0, 255),
            'matn' => \core_text::substr(trim((string) ($d->matn ?? '')), 0, 8000),
            'sana' => !empty($d->sana) ? $d->sana : null,
            'vaqt' => !empty($d->vaqt) ? $d->vaqt : null,
            'xona' => !empty($d->xona) ? \core_text::substr(trim((string) $d->xona), 0, 64) : null,
            'link' => !empty($d->link)
                ? \core_text::substr(trim((string) $d->link), 0, 500) : null,
            'nishon' => in_array((string) ($d->nishon ?? ''), self::NISHONLAR, true)
                ? $d->nishon : null,
            'holat' => 'chiqdi',
            'timecreated' => time(),
        ];
        if ($rec->scope === 'maktab' || $rec->scope === 'xodimlar') {
            $rec->courseid = 0;
        }
        $rec->id = $DB->insert_record('local_targetzenit_elon', $rec);

        try {
            self::xabar_yubor($rec);
        } catch (\Throwable $e) {
            debugging('elon xabar: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return (int) $rec->id;
    }

    /** E'lon auditoriyasi (userid => user): guruh/maktab — o'quvchilar; xodimlar — barcha xodimlar. */
    public static function auditoriya(\stdClass $elon): array {
        global $DB;

        if ((string) $elon->scope === 'xodimlar') {
            // nishon: teachers — dars beruvchilar (_staff), tutors — sinf
            // rahbarlari (tutor xaritasi), all/bo'sh — barcha xodim (idnumber
            // prefiksi, bildirishnoma::XODIM_PREFIKS).
            $nishon = (string) ($elon->nishon ?? '');
            if ($nishon === 'teachers') {
                return $DB->get_records_sql("
                    SELECT DISTINCT u.id, u.firstname, u.lastname
                      FROM {local_targetzenit_staff} st
                      JOIN {user} u ON u.id = st.userid
                     WHERE st.userid IS NOT NULL AND u.deleted = 0
                       AND u.suspended = 0");
            }
            if ($nishon === 'tutors') {
                $ids = array_unique(array_map('intval',
                    tutor::map((string) timetable::current_year())));
                $ids = array_filter($ids);
                if (!$ids) {
                    return [];
                }
                [$in, $p] = $DB->get_in_or_equal($ids);
                return $DB->get_records_select('user',
                    "id $in AND deleted = 0 AND suspended = 0", $p, '',
                    'id, firstname, lastname');
            }
            $sql = [];
            $params = [];
            foreach (bildirishnoma::XODIM_PREFIKS as $i => $p) {
                $sql[] = $DB->sql_like('idnumber', ":p$i");
                $params["p$i"] = $DB->sql_like_escape($p) . '%';
            }
            return $DB->get_records_select('user',
                'deleted = 0 AND suspended = 0 AND (' . implode(' OR ', $sql) . ')',
                $params, '', 'id, firstname, lastname');
        }

        if ((string) $elon->scope === 'guruh' && (int) $elon->courseid > 0) {
            $ctx = \context_course::instance((int) $elon->courseid, IGNORE_MISSING);
            if (!$ctx) {
                return [];
            }
            return lesson::students($ctx); // faqat faol yozilganlar
        }
        // Maktab: joriy yildagi barcha kurslarning o'quvchilari (unikal)
        $year = timetable::current_year();
        $cids = $DB->get_fieldset_select('course', 'id',
            $DB->sql_like('idnumber', ':p'), ['p' => $year . '::%']);
        $out = [];
        foreach ($cids as $cid) {
            $ctx = \context_course::instance((int) $cid, IGNORE_MISSING);
            if (!$ctx) {
                continue;
            }
            foreach (lesson::students($ctx) as $u) {
                $out[(int) $u->id] = $u;
            }
        }
        return $out;
    }

    /** Auditoriyadagi har o'quvchiga Moodle xabarnomasi (push + veb). */
    protected static function xabar_yubor(\stdClass $elon): void {
        global $USER;

        $auditoriya = self::auditoriya($elon);
        if (!$auditoriya) {
            return;
        }
        $sarlavha = ($elon->turi === 'majlis'
            ? '📅 ' : ($elon->turi === 'muhim' ? '❗ ' : '📢 '))
            . format_string($elon->sarlavha);
        $url = (string) $elon->scope === 'xodimlar'
            ? new \moodle_url('/local/targetzenit/elon.php', ['tab' => 'menga'])
            : new \moodle_url('/local/targetzenit/elonlarim.php');

        foreach ($auditoriya as $u) {
            $msg = new \core\message\message();
            $msg->component = 'local_targetzenit';
            $msg->name = 'elon';
            $msg->userfrom = $USER;
            $msg->userto = (int) $u->id;
            $msg->subject = $sarlavha;
            $msg->fullmessage = format_string($elon->sarlavha) . "\n\n"
                . (string) $elon->matn;
            $msg->fullmessageformat = FORMAT_PLAIN;
            $msg->fullmessagehtml = \html_writer::tag('b', s($elon->sarlavha))
                . \html_writer::tag('p', nl2br(s((string) $elon->matn)));
            $msg->smallmessage = $sarlavha;
            $msg->notification = 1;
            $msg->contexturl = $url;
            $msg->contexturlname = get_string('elon_nav', 'local_targetzenit');
            message_send($msg);
        }
    }

    /** O'quvchiga ko'rinadigan e'lonlar (guruhlari + maktab), yangisi yuqorida. */
    public static function for_student(int $userid): array {
        global $DB;

        $cids = $DB->get_fieldset_sql("
            SELECT DISTINCT c.id
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
             WHERE ue.userid = :uid AND ue.status = 0", ['uid' => $userid]);

        $params = ['holat' => 'chiqdi'];
        $shart = "holat = :holat AND (scope = 'maktab'";
        if ($cids) {
            [$in, $inparams] = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED, 'c');
            $shart .= " OR (scope = 'guruh' AND courseid $in)";
            $params += $inparams;
        }
        $shart .= ')';
        return $DB->get_records_select('local_targetzenit_elon', $shart, $params,
            'timecreated DESC');
    }

    /** O'qituvchi/rahbariyat yozgan e'lonlar (muallif bo'yicha). */
    public static function mine(int $userid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_elon',
            ['muallifuserid' => $userid], 'timecreated DESC');
    }

    /**
     * XODIMGA ko'rinadigan e'lonlar lentasi ("Menga" tabi): scope=xodimlar,
     * nishon menga mos (all/bo'sh | teachers&men dars beraman | tutors&men
     * tutorman). Yangisi yuqorida.
     */
    public static function for_staff(int $userid): array {
        global $DB;
        $rows = $DB->get_records_select('local_targetzenit_elon',
            "holat = 'chiqdi' AND scope = 'xodimlar'", [], 'timecreated DESC');
        if (!$rows) {
            return [];
        }
        $teacher = $DB->record_exists('local_targetzenit_staff', ['userid' => $userid]);
        $tutor = in_array($userid, array_map('intval',
            tutor::map((string) timetable::current_year())), true);
        return array_filter($rows, function ($e) use ($teacher, $tutor) {
            $n = (string) ($e->nishon ?? '');
            if ($n === 'teachers') {
                return $teacher;
            }
            if ($n === 'tutors') {
                return $tutor;
            }
            return true;   // all / bo'sh
        });
    }

    /**
     * Biriktirmalar HTML — BARCHA lentalarda bitta ko'rinish: link tugmasi,
     * rasmlar inline, qolgan fayllar chip. Fayllar ish moduli limitlari
     * bilan yuklanadi (ish::fayl_yukla, filearea='elon', itemid=elonid).
     */
    public static function biriktirmalar_html(\stdClass $e): string {
        $h = '';
        if (!empty($e->link)) {
            $url = (string) $e->link;
            if (!preg_match('~^https?://~i', $url)) {
                $url = 'https://' . $url;
            }
            $h .= \html_writer::div(\html_writer::link($url,
                '🔗 ' . s(\core_text::substr((string) $e->link, 0, 60)),
                ['target' => '_blank', 'rel' => 'noopener',
                 'class' => 'tz-elon-link']), 'mt-1');
        }
        foreach (ish::fayllar(self::FILEAREA, (int) $e->id) as $f) {
            $furl = ish::fayl_url($f);
            if (str_starts_with((string) $f->get_mimetype(), 'image/')) {
                $h .= \html_writer::div(\html_writer::link($furl,
                    \html_writer::empty_tag('img', ['src' => $furl->out(false),
                        'alt' => s($f->get_filename()), 'class' => 'tz-elon-rasm',
                        'loading' => 'lazy'])), 'mt-1');
            } else {
                $h .= \html_writer::div(\html_writer::link($furl,
                    '📄 ' . s($f->get_filename()), ['class' => 'tz-elon-fayl'])
                    . ' ' . \html_writer::tag('small', display_size($f->get_filesize()),
                        ['class' => 'text-muted']), 'mt-1');
            }
        }
        return $h;
    }

    /** O'qilgan deb belgilaydi (bir marta yoziladi). */
    public static function korildi(int $elonid, int $userid): void {
        global $DB;
        if (!$DB->record_exists('local_targetzenit_elon_seen',
                ['elonid' => $elonid, 'userid' => $userid])) {
            $DB->insert_record('local_targetzenit_elon_seen', (object) [
                'elonid' => $elonid,
                'userid' => $userid,
                'seenat' => time(),
            ]);
        }
    }

    /** Auditoriya soni (nechta o'quvchiga mo'ljallangan). */
    public static function auditoriya_soni(\stdClass $elon): int {
        return count(self::auditoriya($elon));
    }

    /** O'qilganlik statistikasi: [elonid => seen]. */
    public static function seen_stats(array $elonids): array {
        global $DB;
        if (!$elonids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($elonids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("
            SELECT elonid, COUNT(1) AS seen
              FROM {local_targetzenit_elon_seen}
             WHERE elonid $in GROUP BY elonid", $params);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->elonid] = (int) $r->seen;
        }
        return $out;
    }

    /** E'lonni bekor qiladi (muallif yoki rahbariyat). */
    public static function bekor(int $elonid): void {
        global $DB;
        $DB->set_field('local_targetzenit_elon', 'holat', 'bekor', ['id' => $elonid]);
    }
}
