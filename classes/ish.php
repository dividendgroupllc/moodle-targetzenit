<?php
// ICHKI CRM: TOPSHIRIQ (ISH YUKLASH) — yadro mantiq.
//
// Beruvchi → ijrochi(lar): buyruq (rad etib bo'lmaydi) yoki so'rov (sabab
// bilan rad mumkin), muddat majburiy, fayl almashinuv (File API), xronologiya
// FAQAT INSERT. To'liq qoidalar: ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md.
//
// NOM HAQIDA: "topshiriq" so'zi plaginda allaqachon band (topshiriqlar.php —
// Moodle uy vazifalari paneli, `tp_` prefiksi). Shu sabab bu tizim "ish" deb
// ataladi: jadval `_ish*`, sahifa `ishlarim.php`, satr kaliti `ii_`.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class ish {

    const COMPONENT = 'local_targetzenit';
    /** Beruvchi biriktirgan fayllar — itemid = ish.id. */
    const FILEAREA = 'ish';
    /** Ijrochining natija fayllari — itemid = ijro.id. */
    const FILEAREA_NATIJA = 'ish_natija';

    const MAX_BYTES = 20971520;   // 20 MB
    const MAX_FAYL = 10;          // bir tomonda ko'pi bilan
    /** Qora ro'yxat — bajariladigan fayllar. Qolgani (hujjat/rasm/arxiv) erkin. */
    const TAQIQ_EXT = ['exe', 'bat', 'cmd', 'com', 'msi', 'sh', 'php', 'phar', 'js', 'jar', 'vbs', 'ps1'];

    // Ierarxiya darajalari (matritsa shu raqamlarda hisoblanadi).
    const D_OQUVCHI = 0;
    const D_XODIM = 1;      // o'qituvchi, tutor, psixolog — teng daraja
    const D_ZAVUCH = 2;
    const D_DIREKTOR = 3;
    const D_CEO = 4;

    /** Ochiq (hali yakunlanmagan) ijro holatlari. */
    const OCHIQ = ['yangi', 'korildi', 'jarayonda', 'bajarildi'];

    /** @var array so'rov ichida keshlangan darajalar [userid => daraja] */
    protected static $darajakesh = [];

    // ============================================================== IERARXIYA

    /**
     * Foydalanuvchi darajasi.
     *
     * Rol (tzceo/tzdirektor/tzzam) tizim kontekstida; qolgan xodim idnumber
     * prefiksidan (HR-EMP/INSTR — bildirishnoma bilan bir xil). Prefiksi
     * yo'q va roli yo'q odam O'QUVCHI sanaladi. Sayt admini — direktor
     * darajasi (texnik akkaunt hammani ko'rishi kerak, lekin CEO emas).
     */
    public static function daraja(int $userid): int {
        global $DB;
        if (isset(self::$darajakesh[$userid])) {
            return self::$darajakesh[$userid];
        }
        $d = self::D_OQUVCHI;
        if (is_siteadmin($userid)) {
            $d = self::D_DIREKTOR;
        } else {
            $ctx = \context_system::instance();
            $rollar = $DB->get_fieldset_sql("
                SELECT r.shortname
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.userid = :u AND ra.contextid = :c",
                ['u' => $userid, 'c' => $ctx->id]);
            if (in_array('tzceo', $rollar, true)
                    // ZAXIRA: ba'zi CEO akkauntlarida tzceo ROLI yo'q, lekin
                    // murojaatceo HUQUQI bor (murojaat moduli shu orqali
                    // ochiq). 2026-12-11: NECA CEO'si shu sabab "hech narsa
                    // ko'rmasdi" — rol o'rniga huquq ham yetarli.
                    || has_capability('local/targetzenit:murojaatceo', $ctx, $userid)) {
                $d = self::D_CEO;
            } else if (in_array('tzdirektor', $rollar, true)) {
                $d = self::D_DIREKTOR;
            } else if (in_array('tzzam', $rollar, true)) {
                $d = self::D_ZAVUCH;
            } else {
                $idn = (string) $DB->get_field('user', 'idnumber', ['id' => $userid]);
                if (bildirishnoma::is_xodim($idn)) {
                    $d = self::D_XODIM;
                } else if (in_array($userid,
                        array_map('intval', tutor::map(self::yil())), true)) {
                    // Sinf tutori — idnumber prefiksi qanday bo'lmasin XODIM.
                    // Aks holda ishlarim uni portalga, portal (xodim deb)
                    // boshga haydab, CRM hech qayerda ochilmasdi (2026-12-10).
                    $d = self::D_XODIM;
                }
            }
        }
        return self::$darajakesh[$userid] = $d;
    }

    /** Nazorat huquqi: barcha ishlarni ko'rish (zavuch va undan yuqori). */
    public static function hammasi_mumkin(?int $userid = null): bool {
        global $USER;
        return self::daraja($userid ?? (int) $USER->id) >= self::D_ZAVUCH;
    }

    /**
     * Yo'nalish matritsasi: 'buyruq' | 'sorov' | 'ozim' | '' (taqiq).
     *
     * QOIDALAR (ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md 2-bo'lim):
     *  - yuqoridan pastga — buyruq;
     *  - teng daraja yoki BIR pog'ona yuqoriga — so'rov;
     *  - ikki+ pog'ona yuqoriga — taqiq (o'qituvchi → direktor yo'q);
     *  - o'quvchiga: zavuch+ hammaga; oddiy xodim faqat O'Z o'quvchisiga
     *    (dars beradi yoki sinf tutori);
     *  - o'quvchi hech kimga yuklamaydi.
     */
    public static function yonalish(int $beruvchi, int $ijrochi): string {
        if ($beruvchi === $ijrochi) {
            return 'ozim';
        }
        $b = self::daraja($beruvchi);
        $i = self::daraja($ijrochi);
        if ($b === self::D_OQUVCHI) {
            return '';
        }
        if ($i === self::D_OQUVCHI) {
            if ($b >= self::D_ZAVUCH) {
                return 'buyruq';
            }
            return (self::oqituvchisimi($beruvchi, $ijrochi)
                || self::tutorimi($beruvchi, $ijrochi)) ? 'buyruq' : '';
        }
        if ($b > $i) {
            return 'buyruq';
        }
        return ($i - $b) <= 1 ? 'sorov' : '';
    }

    /** Joriy o'quv yili (bo'sh bo'lishi mumkin — jadval hali yuklanmagan sayt). */
    protected static function yil(): string {
        return (string) timetable::current_year();
    }

    /** $teacher shu $student ga dars beradimi (faol yozilish, joriy yil). */
    public static function oqituvchisimi(int $teacher, int $student): bool {
        global $DB;
        $kurslar = array_keys(journal::my_courses($teacher, self::yil()));
        if (!$kurslar) {
            return false;
        }
        [$in, $p] = $DB->get_in_or_equal($kurslar, SQL_PARAMS_NAMED);
        return $DB->record_exists_sql("
            SELECT 1 FROM {user_enrolments} ue
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE ue.userid = :st AND ue.status = 0 AND e.courseid $in",
            $p + ['st' => $student]);
    }

    /** Tutor guruh kalitlari (joriy yil). */
    public static function tutor_guruhlari(int $userid): array {
        $out = [];
        foreach (tutor::map(self::yil()) as $gk => $uid) {
            if ((int) $uid === $userid) {
                $out[] = (string) $gk;
            }
        }
        return $out;
    }

    /** $tutor shu $student ning sinf rahbarimi. */
    public static function tutorimi(int $tutor, int $student): bool {
        $guruhlar = self::tutor_guruhlari($tutor);
        if (!$guruhlar) {
            return false;
        }
        return (bool) array_intersect($guruhlar, self::oquvchi_guruhlari($student));
    }

    /** O'quvchining guruh kalitlari — faol yozilishlar idnumber'idan ({yil}::{guruh}::{fan}). */
    public static function oquvchi_guruhlari(int $student): array {
        global $DB;
        $rows = $DB->get_fieldset_sql("
            SELECT DISTINCT c.idnumber
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
             WHERE ue.userid = :u AND ue.status = 0 AND c.idnumber LIKE :p",
            ['u' => $student, 'p' => self::yil() . '::%']);
        $out = [];
        foreach ($rows as $idn) {
            $q = explode('::', (string) $idn);
            if (isset($q[1]) && $q[1] !== '') {
                $out[$q[1]] = true;
            }
        }
        return array_keys($out);
    }

    /** O'quvchining ko'rinadigan sinfi — tutor biriktirilgan guruh afzal. */
    public static function oquvchi_sinfi(int $student): string {
        $guruhlar = self::oquvchi_guruhlari($student);
        if (!$guruhlar) {
            return '';
        }
        $tutorli = array_keys(tutor::map(self::yil()));
        foreach ($guruhlar as $g) {
            if (in_array($g, $tutorli, true)) {
                return $g;
            }
        }
        natcasesort($guruhlar);
        return (string) reset($guruhlar);
    }

    /**
     * Guruh o'quvchilari [userid => fullname] — guruhning istalgan kursi
     * orqali (hammasida bir xil o'quvchilar yoziladi; birinchi bo'sh
     * bo'lmagani olinadi, oquvchi360 dagi bo'sh-kurs saboqlari bilan).
     */
    public static function guruh_oquvchilari(string $groupkey): array {
        global $DB;
        $kurslar = $DB->get_fieldset_sql(
            "SELECT id FROM {course} WHERE idnumber LIKE :p",
            ['p' => self::yil() . '::' . $groupkey . '::%']);
        foreach ($kurslar as $cid) {
            $ctx = \context_course::instance((int) $cid, IGNORE_MISSING);
            if (!$ctx) {
                continue;
            }
            $st = lesson::students($ctx);
            if ($st) {
                $out = [];
                foreach ($st as $s) {
                    $out[(int) $s->id] = fullname($s);
                }
                return $out;
            }
        }
        return [];
    }

    // ================================================================ YARATISH

    /**
     * Topshiriq yaratish.
     *
     * @param \stdClass $data sarlavha, matn, muddat (unix), faylkerak(0/1),
     *                        manbaturi/manbaid (ixtiyoriy)
     * @param int[] $ijrochilar userid ro'yxati
     * @return \stdClass {ishid, ijrolar: [userid=>ijroid], taqiq: [userid...]}
     */
    public static function yarat(\stdClass $data, array $ijrochilar): \stdClass {
        global $DB, $USER;

        $sarlavha = trim((string) ($data->sarlavha ?? ''));
        if ($sarlavha === '') {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_sarlavha', 'local_targetzenit'));
        }
        $muddat = (int) ($data->muddat ?? 0);
        if ($muddat <= time()) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_muddat', 'local_targetzenit'));
        }
        if ($muddat > time() + 370 * DAYSECS) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_muddatuzoq', 'local_targetzenit'));
        }

        // Yo'nalishlar OLDIN hisoblanadi — bitta ham ruxsatli ijrochi
        // bo'lmasa yozuv umuman ochilmaydi.
        $rejimlar = [];
        $taqiq = [];
        foreach (array_unique(array_map('intval', $ijrochilar)) as $uid) {
            if ($uid <= 0) {
                continue;
            }
            $u = \core_user::get_user($uid);
            if (!$u || $u->deleted || $u->suspended) {
                $taqiq[] = $uid;    // nofaol foydalanuvchi — edge-case 1
                continue;
            }
            $y = self::yonalish((int) $USER->id, $uid);
            if ($y === '') {
                $taqiq[] = $uid;
                continue;
            }
            $rejimlar[$uid] = $y;
        }
        if (!$rejimlar) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_ijrochi', 'local_targetzenit'));
        }

        $now = time();
        $ish = (object) [
            'sarlavha' => $sarlavha,
            'matn' => trim((string) ($data->matn ?? '')),
            'beruvchiid' => (int) $USER->id,
            'muddat' => $muddat,
            'faylkerak' => empty($data->faylkerak) ? 0 : 1,
            'ommaviy' => count($rejimlar) > 1 ? 1 : 0,
            'manbaturi' => $data->manbaturi ?? null,
            'manbaid' => (int) ($data->manbaid ?? 0),
            'bekor' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $ish->id = $DB->insert_record('local_targetzenit_ish', $ish);

        $ijrolar = [];
        foreach ($rejimlar as $uid => $rejim) {
            $ijro = (object) [
                'ishid' => $ish->id,
                'ijrochiid' => $uid,
                'ijrochituri' => self::daraja($uid) === self::D_OQUVCHI ? 'oquvchi' : 'xodim',
                'rejim' => $rejim,
                // O'z-o'ziga eslatma tasdiq bosqichisiz yuradi va darhol ishda.
                'holat' => $rejim === 'ozim' ? 'jarayonda' : 'yangi',
                'tasdiqlovchiid' => (int) $USER->id,
                'timemodified' => $now,
            ];
            $ijro->id = $DB->insert_record('local_targetzenit_ish_ijro', $ijro);
            $ijrolar[$uid] = (int) $ijro->id;
            self::qadam((int) $ijro->id, 'holat', 'yaratildi', (int) $USER->id);
            if ($rejim !== 'ozim') {
                bildirishnoma::ish_hodisa('bn_ish_yangi', $uid, (object) [
                    'sarlavha' => $sarlavha,
                    'kim' => fullname($USER),
                    'muddat' => self::sana($muddat),
                ], (int) $ish->id, (int) $ijro->id);
            }
        }

        return (object) ['ishid' => (int) $ish->id, 'ijrolar' => $ijrolar, 'taqiq' => $taqiq];
    }

    // ================================================================= O'QISH

    public static function get(int $ishid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_ish', ['id' => $ishid]);
        return $r ?: null;
    }

    /** Ijro qatori + ish maydonlari (ish_ prefiksi bilan). */
    public static function ijro_get(int $ijroid): ?\stdClass {
        global $DB;
        $r = $DB->get_record_sql("
            SELECT ij.*, i.sarlavha, i.matn AS ishmatn, i.beruvchiid, i.muddat,
                   i.faylkerak, i.ommaviy, i.bekor AS ishbekor, i.timecreated AS ishvaqti,
                   i.manbaturi, i.manbaid
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE ij.id = :id", ['id' => $ijroid]);
        return $r ?: null;
    }

    /** Bitta ishning barcha ijro qatorlari (ommaviy matritsa uchun). */
    public static function ijrolar(int $ishid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_ish_ijro', ['ishid' => $ishid], 'id');
    }

    /**
     * Ko'rish huquqi: beruvchi, ijrochilardan biri, nazorat (zavuch+),
     * yoki o'quvchi-ijrochining sinf tutori.
     */
    public static function korish_mumkin(\stdClass $ish, array $ijrolar, int $userid): bool {
        if ((int) $ish->beruvchiid === $userid || self::hammasi_mumkin($userid)) {
            return true;
        }
        foreach ($ijrolar as $ij) {
            if ((int) $ij->ijrochiid === $userid) {
                return true;
            }
            if ($ij->ijrochituri === 'oquvchi'
                    && self::daraja($userid) === self::D_XODIM
                    && self::tutorimi($userid, (int) $ij->ijrochiid)) {
                return true;
            }
        }
        return false;
    }

    // ============================================================== HOLATLAR

    /**
     * Holat o'tishi — OPTIMISTIC LOCK: UPDATE faqat kutilgan eski holatdan
     * (ikki tab ochiq bo'lsa ikkinchisi "yangilang" xatosi oladi, jim
     * ikki marta o'tilmaydi — edge-case 25).
     */
    protected static function otish(\stdClass $ijro, array $eski, string $yangi,
                                     array $qoshimcha = []): void {
        global $DB;
        [$in, $p] = $DB->get_in_or_equal($eski, SQL_PARAMS_NAMED);
        $set = "holat = :yangi, timemodified = :tm";
        $p += ['yangi' => $yangi, 'tm' => time(), 'id' => $ijro->id];
        foreach ($qoshimcha as $k => $v) {
            $set .= ", $k = :f_$k";
            $p["f_$k"] = $v;
        }
        $DB->execute("UPDATE {local_targetzenit_ish_ijro}
                         SET $set WHERE id = :id AND holat $in", $p);
        $joriy = $DB->get_field('local_targetzenit_ish_ijro', 'holat', ['id' => $ijro->id]);
        if ($joriy !== $yangi) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_eskidan', 'local_targetzenit'));
        }
        $ijro->holat = $yangi;
    }

    /** Ijrochi sahifani ochdi — "ko'rildi" (buyruq darhol ishga tushadi). */
    public static function korildi(\stdClass $ijro, int $userid): void {
        global $DB;
        if ((int) $ijro->ijrochiid !== $userid || $ijro->holat !== 'yangi') {
            return;
        }
        $yangi = $ijro->rejim === 'buyruq' ? 'jarayonda' : 'korildi';
        try {
            self::otish($ijro, ['yangi'], $yangi, ['korildivaqti' => time()]);
            self::qadam((int) $ijro->id, 'holat', 'korildi', $userid);
        } catch (\Throwable $e) {
            // Parallel ochilish — zararsiz, jim o'tamiz.
            debugging('ish korildi: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /** So'rovni qabul qilish. */
    public static function qabul(\stdClass $ijro, int $userid): void {
        self::talab((int) $ijro->ijrochiid === $userid && $ijro->rejim === 'sorov');
        self::otish($ijro, ['yangi', 'korildi'], 'jarayonda');
        self::qadam((int) $ijro->id, 'holat', 'qabul', $userid);
        self::xabar_beruvchiga($ijro, 'bn_ish_qabul', $userid);
    }

    /** So'rovni rad etish — sabab majburiy. */
    public static function rad(\stdClass $ijro, int $userid, string $sabab): void {
        self::talab((int) $ijro->ijrochiid === $userid && $ijro->rejim === 'sorov');
        $sabab = trim($sabab);
        self::talab(\core_text::strlen($sabab) >= 10, 'ii_err_sabab');
        self::otish($ijro, ['yangi', 'korildi'], 'rad',
            ['radsabab' => $sabab, 'yopilganvaqti' => time()]);
        self::qadam((int) $ijro->id, 'holat', 'rad: ' . $sabab, $userid);
        self::xabar_beruvchiga($ijro, 'bn_ish_rad', $userid, $sabab);
    }

    /** Ijrochi "bajardim" dedi. */
    public static function bajarildi(\stdClass $ijro, int $userid, string $izoh = ''): void {
        global $USER;
        self::talab((int) $ijro->ijrochiid === $userid);
        if (!empty($ijro->faylkerak) && !self::fayllar(self::FILEAREA_NATIJA, (int) $ijro->id)) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('ii_err_faylkerak', 'local_targetzenit'));
        }
        if ($ijro->rejim === 'ozim' || ($ijro->manbaturi ?? '') === 'majburiyat') {
            // O'z eslatmasi va DAVRIY MAJBURIYAT — tasdiq bosqichisiz yopiladi
            // (majburiyatda rahbar matritsani ko'radi, tasdiq ortiqcha — 9.2/4).
            self::otish($ijro, ['yangi', 'korildi', 'jarayonda'], 'yopiq',
                ['bajarildivaqti' => time(), 'yopilganvaqti' => time()]);
            self::qadam((int) $ijro->id, 'holat',
                'bajarildi' . ($izoh !== '' ? ': ' . $izoh : ''), $userid);
            return;
        }
        self::otish($ijro, ['jarayonda', 'korildi', 'yangi'], 'bajarildi',
            ['bajarildivaqti' => time()]);
        self::qadam((int) $ijro->id, 'holat',
            'bajarildi' . ($izoh !== '' ? ': ' . $izoh : ''), $userid);
        if ($izoh !== '') {
            self::qadam((int) $ijro->id, 'izoh', $izoh, $userid);
        }
        $kimga = (int) ($ijro->tasdiqlovchiid ?: $ijro->beruvchiid);
        if ($kimga && $kimga !== $userid) {
            bildirishnoma::ish_hodisa('bn_ish_bajarildi', $kimga, (object) [
                'sarlavha' => $ijro->sarlavha, 'kim' => fullname($USER),
            ], (int) $ijro->ishid, (int) $ijro->id);
        }
    }

    /** Beruvchi tasdiqladi — ish yopiq. */
    public static function tasdiqla(\stdClass $ijro, int $userid): void {
        self::tasdiq_huquqi($ijro, $userid);
        self::otish($ijro, ['bajarildi'], 'yopiq', ['yopilganvaqti' => time()]);
        self::qadam((int) $ijro->id, 'holat', 'tasdiqlandi', $userid);
        if ((int) $ijro->ijrochiid !== $userid) {
            bildirishnoma::ish_hodisa('bn_ish_tasdiq', (int) $ijro->ijrochiid,
                (object) ['sarlavha' => $ijro->sarlavha],
                (int) $ijro->ishid, (int) $ijro->id);
        }
    }

    /** Beruvchi qaytardi — sabab majburiy; 3-qaytarishda rahbarga signal. */
    public static function qaytar(\stdClass $ijro, int $userid, string $sabab): void {
        global $DB, $USER;
        self::tasdiq_huquqi($ijro, $userid);
        $sabab = trim($sabab);
        self::talab(\core_text::strlen($sabab) >= 10, 'ii_err_sabab');
        $soni = (int) $ijro->qaytarishsoni + 1;
        self::otish($ijro, ['bajarildi'], 'jarayonda',
            ['qaytarishsoni' => $soni, 'bajarildivaqti' => 0]);
        self::qadam((int) $ijro->id, 'qaytarish', $sabab, $userid);
        bildirishnoma::ish_hodisa('bn_ish_qaytarildi', (int) $ijro->ijrochiid,
            (object) ['sarlavha' => $ijro->sarlavha, 'sabab' => $sabab],
            (int) $ijro->ishid, (int) $ijro->id);
        if ($soni >= 3) {
            // Nizo belgisi — ijrochining rahbariga (edge-case 9).
            foreach (bildirishnoma::rol_egalari('tzzam') as $uid) {
                if ($uid !== $userid && $uid !== (int) $ijro->ijrochiid) {
                    bildirishnoma::ish_hodisa('bn_ish_nizo', $uid, (object) [
                        'sarlavha' => $ijro->sarlavha, 'soni' => $soni,
                    ], (int) $ijro->ishid, (int) $ijro->id);
                }
            }
        }
    }

    /** Bitta ijroni (yoki oxirgisi bo'lsa butun ishni) bekor qilish. */
    public static function bekor(\stdClass $ijro, int $userid, string $sabab): void {
        global $DB, $USER;
        self::talab((int) $ijro->beruvchiid === $userid || self::hammasi_mumkin($userid));
        $sabab = trim($sabab);
        self::talab(\core_text::strlen($sabab) >= 5, 'ii_err_sabab');
        $edi = $ijro->holat;
        self::otish($ijro, self::OCHIQ, 'bekor', ['yopilganvaqti' => time()]);
        self::qadam((int) $ijro->id, 'holat', 'bekor: ' . $sabab, $userid);
        if ((int) $ijro->ijrochiid !== $userid && $ijro->rejim !== 'ozim') {
            // Bajarilgandan keyingi bekor ham ko'rinadi (edge-case 10) —
            // ijrochi mehnati e'tirofsiz qolganini bilishi kerak.
            bildirishnoma::ish_hodisa(
                $edi === 'bajarildi' ? 'bn_ish_bekor_keyin' : 'bn_ish_bekor',
                (int) $ijro->ijrochiid,
                (object) ['sarlavha' => $ijro->sarlavha, 'sabab' => $sabab],
                (int) $ijro->ishid, (int) $ijro->id);
        }
        // Barcha ijrolar yakunlangan bo'lsa ishning o'zi ham bekor/yopiq.
        [$in, $p] = $DB->get_in_or_equal(self::OCHIQ, SQL_PARAMS_NAMED);
        if (!$DB->record_exists_select('local_targetzenit_ish_ijro',
                "ishid = :ishid AND holat $in", $p + ['ishid' => $ijro->ishid])) {
            $DB->set_field('local_targetzenit_ish', 'timemodified', time(),
                ['id' => $ijro->ishid]);
        }
    }

    /** Izoh — har ikki tomon va nazorat yozadi; qarshi tomonga push. */
    public static function izoh(\stdClass $ijro, int $userid, string $matn): void {
        global $USER;
        $matn = trim($matn);
        self::talab($matn !== '', 'ii_err_sabab');
        self::qadam((int) $ijro->id, 'izoh', $matn, $userid);
        // Qarshi tomon: ijrochi yozsa beruvchiga, aks holda ijrochiga.
        $kimga = $userid === (int) $ijro->ijrochiid
            ? (int) $ijro->beruvchiid : (int) $ijro->ijrochiid;
        if ($kimga !== $userid && $ijro->rejim !== 'ozim') {
            bildirishnoma::ish_hodisa('bn_ish_izoh', $kimga, (object) [
                'sarlavha' => $ijro->sarlavha, 'kim' => fullname($USER),
                'matn' => shorten_text($matn, 120),
            ], (int) $ijro->ishid, (int) $ijro->id);
        }
    }

    /** Tasdiqlash/qaytarish huquqi: tasdiqlovchi, beruvchi yoki nazorat. */
    protected static function tasdiq_huquqi(\stdClass $ijro, int $userid): void {
        self::talab($userid === (int) ($ijro->tasdiqlovchiid ?: 0)
            || $userid === (int) $ijro->beruvchiid
            || self::hammasi_mumkin($userid));
    }

    protected static function talab(bool $shart, string $kalit = 'ii_err_ruxsat'): void {
        if (!$shart) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string($kalit, 'local_targetzenit'));
        }
    }

    // ============================================================ XRONOLOGIYA

    /** Qadam — FAQAT INSERT (audit; UPDATE/DELETE yo'q). */
    public static function qadam(int $ijroid, string $turi, string $matn, int $userid): void {
        global $DB;
        $DB->insert_record('local_targetzenit_ish_qadam', (object) [
            'ijroid' => $ijroid, 'turi' => $turi, 'matn' => $matn,
            'userid' => $userid, 'vaqt' => time(),
        ]);
    }

    public static function qadamlar(int $ijroid): array {
        global $DB;
        return $DB->get_records('local_targetzenit_ish_qadam', ['ijroid' => $ijroid], 'vaqt, id');
    }

    // ================================================================= FAYLLAR

    /**
     * Fayl(lar)ni yuklash — input name="fayllar[]" (multiple).
     *
     * @return string[] xato xabarlari (bo'sh — hammasi joyida)
     */
    public static function fayl_yukla(string $filearea, int $itemid, int $userid): array {
        $xatolar = [];
        if (empty($_FILES['fayllar']) || !is_array($_FILES['fayllar']['name'] ?? null)) {
            return [get_string('ii_err_faylbosh', 'local_targetzenit')];
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $bor = count(self::fayllar($filearea, $itemid));

        foreach ($_FILES['fayllar']['name'] as $i => $nom) {
            $err = (int) $_FILES['fayllar']['error'][$i];
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $etiket = s((string) $nom);
            if ($err !== UPLOAD_ERR_OK) {
                $xatolar[] = $etiket . ': ' . get_string(
                    in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                        ? 'ii_err_faylkatta' : 'ii_err_faylyuk',
                    'local_targetzenit', round(self::MAX_BYTES / 1048576));
                continue;
            }
            $tmp = $_FILES['fayllar']['tmp_name'][$i];
            if (!is_uploaded_file($tmp)) {
                continue;
            }
            if (filesize($tmp) > self::MAX_BYTES) {
                $xatolar[] = $etiket . ': ' . get_string('ii_err_faylkatta',
                    'local_targetzenit', round(self::MAX_BYTES / 1048576));
                continue;
            }
            if ($bor >= self::MAX_FAYL) {
                $xatolar[] = get_string('ii_err_faylsoni', 'local_targetzenit', self::MAX_FAYL);
                break;
            }
            $toza = clean_param((string) $nom, PARAM_FILE);
            $ext = strtolower(pathinfo($toza, PATHINFO_EXTENSION));
            if ($toza === '' || in_array($ext, self::TAQIQ_EXT, true)) {
                $xatolar[] = $etiket . ': ' . get_string('ii_err_fayltur', 'local_targetzenit');
                continue;
            }
            if (class_exists('\core\antivirus\manager')) {
                try {
                    \core\antivirus\manager::scan_file($tmp, $toza, true);
                } catch (\Throwable $e) {
                    $xatolar[] = $etiket . ': ' . get_string('ii_err_faylvirus', 'local_targetzenit');
                    continue;
                }
            }
            // Nom to'qnashuvi — (2) qo'shib yuramiz (File doc suffix naqshi).
            $yakuniy = $toza;
            $n = 2;
            while ($fs->file_exists($ctx->id, self::COMPONENT, $filearea, $itemid, '/', $yakuniy)) {
                $asos = pathinfo($toza, PATHINFO_FILENAME);
                $yakuniy = $asos . " ($n)" . ($ext !== '' ? ".$ext" : '');
                $n++;
            }
            try {
                $fs->create_file_from_pathname([
                    'contextid' => $ctx->id,
                    'component' => self::COMPONENT,
                    'filearea' => $filearea,
                    'itemid' => $itemid,
                    'filepath' => '/',
                    'filename' => $yakuniy,
                    'userid' => $userid,
                ], $tmp);
                $bor++;
            } catch (\Throwable $e) {
                $xatolar[] = $etiket . ': ' . get_string('ii_err_faylyuk', 'local_targetzenit');
            }
        }
        return $xatolar;
    }

    /** @return \stored_file[] */
    public static function fayllar(string $filearea, int $itemid): array {
        $fs = get_file_storage();
        return $fs->get_area_files(\context_system::instance()->id,
            self::COMPONENT, $filearea, $itemid, 'filename', false);
    }

    /** Faqat O'Z faylini, faqat ochiq ishda o'chirish mumkin (edge-case 12). */
    public static function fayl_ochir(string $filearea, int $itemid,
                                       string $filename, int $userid): void {
        $fs = get_file_storage();
        $f = $fs->get_file(\context_system::instance()->id, self::COMPONENT,
            $filearea, $itemid, '/', $filename);
        self::talab($f && (int) $f->get_userid() === $userid);
        $f->delete();
    }

    public static function fayl_url(\stored_file $f): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(),
            $f->get_component(), $f->get_filearea(), $f->get_itemid(),
            $f->get_filepath(), $f->get_filename(), true);
    }

    // ================================================================ RO'YXATLAR

    /** Menga yuklangan ishlar (ochiq avval, muddat bo'yicha). */
    public static function menga(int $userid, string $holatf = 'ochiq'): array {
        global $DB;
        $where = 'ij.ijrochiid = :u';
        $p = ['u' => $userid];
        $where .= self::holat_sharti($holatf, $p);
        return $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.beruvchiid, i.muddat, i.faylkerak,
                   i.ommaviy, i.timecreated AS ishvaqti
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE $where
             ORDER BY i.muddat, ij.id", $p, 0, 400);
    }

    /**
     * Men bergan ishlar (ish darajasida, ijro xulosasi bilan).
     *
     * XULOSA SUBQUERY'DA: `SELECT i.* ... GROUP BY i.id` MariaDB'da
     * ONLY_FULL_GROUP_BY rejimida yiqiladi (funksional bog'liqlikni
     * tanimaydi) — shuning uchun agregat alohida jadvalcha.
     */
    public static function bergan(int $userid, string $holatf = 'ochiq'): array {
        global $DB;
        $p = ['u' => $userid];
        $sh = '';
        if ($holatf === 'ochiq') {
            $sh = ' AND st.ochiqlar + st.kutayotgan > 0';
        } else if ($holatf === 'yopiq') {
            $sh = ' AND st.ochiqlar + st.kutayotgan = 0';
        }
        return $DB->get_records_sql("
            SELECT i.*, st.jami, st.yopiqlar, st.kutayotgan, st.ochiqlar
              FROM {local_targetzenit_ish} i
              JOIN (SELECT ishid,
                           COUNT(1) AS jami,
                           SUM(CASE WHEN holat = 'yopiq' THEN 1 ELSE 0 END) AS yopiqlar,
                           SUM(CASE WHEN holat = 'bajarildi' THEN 1 ELSE 0 END) AS kutayotgan,
                           SUM(CASE WHEN holat IN ('yangi','korildi','jarayonda')
                                    THEN 1 ELSE 0 END) AS ochiqlar
                      FROM {local_targetzenit_ish_ijro}
                  GROUP BY ishid) st ON st.ishid = i.id
             WHERE i.beruvchiid = :u $sh
             ORDER BY CASE WHEN st.ochiqlar + st.kutayotgan > 0 THEN 0 ELSE 1 END,
                      i.muddat DESC", $p, 0, 400);
    }

    /** Nazorat ro'yxati (zavuch+ hammasi; tutor — faqat o'z sinfi o'quvchilari). */
    public static function nazorat(int $userid, string $holatf = 'ochiq'): array {
        global $DB;
        $p = [];
        if (self::hammasi_mumkin($userid)) {
            $where = '1 = 1';
        } else {
            // Tutor: o'z sinfi o'quvchilarining ishlari (4.3-qatlam).
            $bolalar = [];
            foreach (self::tutor_guruhlari($userid) as $g) {
                $bolalar += self::guruh_oquvchilari($g);
            }
            if (!$bolalar) {
                return [];
            }
            [$in, $p] = $DB->get_in_or_equal(array_keys($bolalar), SQL_PARAMS_NAMED);
            $where = "ij.ijrochiid $in";
        }
        $where .= self::holat_sharti($holatf, $p);
        return $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.beruvchiid, i.muddat, i.ommaviy
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE $where
             ORDER BY i.muddat, ij.id", $p, 0, 500);
    }

    /** Holat filtri SHARTI ( AND ... ko'rinishida). */
    protected static function holat_sharti(string $f, array &$p): string {
        $ochiq = "('yangi','korildi','jarayonda','bajarildi')";
        if ($f === 'ochiq') {
            return " AND ij.holat IN $ochiq";
        }
        if ($f === 'kechikkan') {
            $p['hozir'] = time();
            return " AND ij.holat IN ('yangi','korildi','jarayonda') AND i.muddat < :hozir";
        }
        if ($f === 'yopiq') {
            return " AND ij.holat IN ('yopiq','rad','bekor')";
        }
        if (in_array($f, ['yangi', 'korildi', 'jarayonda', 'bajarildi'], true)) {
            $p['hf'] = $f;
            return ' AND ij.holat = :hf';
        }
        return '';
    }

    /** Badge: menga ochiq + mendan tasdiq kutayotganlar. */
    public static function badge(int $userid): int {
        global $DB;
        $menga = $DB->count_records_select('local_targetzenit_ish_ijro',
            "ijrochiid = :u AND holat IN ('yangi','korildi','jarayonda')", ['u' => $userid]);
        $tasdiq = $DB->count_records_sql("
            SELECT COUNT(1)
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE ij.holat = 'bajarildi'
               AND (ij.tasdiqlovchiid = :u1 OR (ij.tasdiqlovchiid = 0 AND i.beruvchiid = :u2))",
            ['u1' => $userid, 'u2' => $userid]);
        return (int) $menga + (int) $tasdiq;
    }

    /** Ismlar lug'ati [id => fullname] — ro'yxatlarda N ta alohida so'rov o'rniga. */
    public static function ismlar(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        [$in, $p] = $DB->get_in_or_equal($ids);
        $rasm = implode(', ', array_map(fn($f) => $f, \core_user\fields::get_name_fields(true)));
        $out = [];
        foreach ($DB->get_records_select('user', "id $in", $p, '', "id, $rasm") as $u) {
            $out[(int) $u->id] = fullname($u);
        }
        return $out;
    }

    /** Yuklash mumkin bo'lgan XODIMLAR ro'yxati (tanlagich uchun). */
    public static function xodimlar(int $beruvchi): array {
        global $DB;
        $prefikslar = [];
        $p = [];
        foreach (bildirishnoma::XODIM_PREFIKS as $k => $pre) {
            $prefikslar[] = $DB->sql_like('idnumber', ":pre$k");
            $p["pre$k"] = $pre . '%';
        }
        $rasm = implode(', ', \core_user\fields::get_name_fields(true));
        $rows = $DB->get_records_select('user',
            '(' . implode(' OR ', $prefikslar) . ') AND deleted = 0 AND suspended = 0',
            $p, '', "id, idnumber, $rasm");
        $out = [];
        foreach ($rows as $u) {
            if ((int) $u->id === $beruvchi) {
                continue;
            }
            $y = self::yonalish($beruvchi, (int) $u->id);
            if ($y !== '') {
                $out[(int) $u->id] = ['nom' => fullname($u), 'rejim' => $y];
            }
        }
        uasort($out, fn($a, $b) => strnatcasecmp($a['nom'], $b['nom']));
        return $out;
    }

    // ============================================================== YORDAMCHI

    public static function sana(int $vaqt): string {
        return userdate($vaqt, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Insonlashtirilgan muddat belgisi: ["3 kun qoldi", 'ok'|'warn'|'bad'].
     * Yopiq ishda oddiy sana qaytadi (rang yo'q).
     */
    public static function muddat_badge(int $muddat, bool $ochiq): array {
        if (!$ochiq) {
            return [userdate($muddat, get_string('strftimedateshort', 'langconfig')), ''];
        }
        $farq = $muddat - time();
        if ($farq < 0) {
            return [get_string('ii_m_kechikdi', 'local_targetzenit',
                max(1, (int) ceil(-$farq / DAYSECS))), 'bad'];
        }
        $bugun = userdate(time(), '%Y-%m-%d');
        $msana = userdate($muddat, '%Y-%m-%d');
        if ($msana === $bugun) {
            return [get_string('ii_m_bugun_soat', 'local_targetzenit',
                userdate($muddat, get_string('strftimetime24', 'langconfig'))), 'warn'];
        }
        if ($msana === userdate(time() + DAYSECS, '%Y-%m-%d')) {
            return [get_string('ii_m_ertaga', 'local_targetzenit'), 'warn'];
        }
        return [get_string('ii_m_kun', 'local_targetzenit',
            (int) ceil($farq / DAYSECS)), 'ok'];
    }

    protected static function xabar_beruvchiga(\stdClass $ijro, string $kalit,
                                                int $actor, string $sabab = ''): void {
        global $USER;
        if ((int) $ijro->beruvchiid === $actor) {
            return;
        }
        bildirishnoma::ish_hodisa($kalit, (int) $ijro->beruvchiid, (object) [
            'sarlavha' => $ijro->sarlavha, 'kim' => fullname($USER), 'sabab' => $sabab,
        ], (int) $ijro->ishid, (int) $ijro->id);
    }

    /** Ijro holati yorlig'i (lang kaliti). */
    public static function holat_kaliti(string $holat): string {
        return 'ii_h_' . $holat;
    }
}
