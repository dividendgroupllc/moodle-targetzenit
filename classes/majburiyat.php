<?php
// ICHKI CRM: DAVRIY MAJBURIYATLAR — hisobotlarni avtomatlashtirish.
//
// Tizim o'zi kun/hafta/oy bo'yicha ish ochadi (ish/ish_ijro jadvallariga,
// manbaturi='majburiyat') va AVTO-TEKSHIRADI: ma'lumot tizimda allaqachon bor
// ish uchun odamga qo'shimcha "hisobot yozish" yuklanmaydi — tizim o'zi
// hisoblab rahbarga matritsa ko'rsatadi. ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md 9.
//
// MAXFIYLIK: psix_kunlik xulosasi FAQAT SONLAR (suhbat mazmuni faqat
// psixologda qoladi — PSIXOLOG_ARXITEKTURA.md 4).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class majburiyat {

    /** Avto-tekshiruv kodlari (9.3) — forma selektida ham shu ro'yxat. */
    const AVTO_KODLAR = ['yoqlama_guruh', 'psix_kunlik'];

    // Ijro `eslatmalar` bitlari (1 va 2 ish_digest'niki):
    const BIT_ESLATMA = 4;    // muddatga ≤1 soat qoldi pushi ketdi
    const BIT_KECHIKDI = 8;   // muddat o'tdi pushi ketdi

    // ================================================================= CRUD

    public static function royxat(bool $faqatfaol = true): array {
        global $DB;
        return $DB->get_records('local_targetzenit_majburiyat',
            $faqatfaol ? ['faol' => 1] : [], 'id');
    }

    public static function get(int $id): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_majburiyat', ['id' => $id]);
        return $r ?: null;
    }

    /** Saqlash (id=0 — yangi). Validatsiya minimal: forma rahbariyatniki. */
    public static function saqla(\stdClass $d): int {
        global $DB;
        $d->nom = trim((string) $d->nom);
        if ($d->nom === '' || trim((string) $d->qabul) === '') {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('maj_err_forma', 'local_targetzenit'));
        }
        if (!preg_match('/^\d{2}:\d{2}$/', (string) $d->muddatsoat)) {
            $d->muddatsoat = '18:00';
        }
        if ($d->tekshiruv === 'avto' && !in_array((string) $d->avtokod, self::AVTO_KODLAR, true)) {
            throw new \moodle_exception('error', 'local_targetzenit', '',
                get_string('maj_err_avtokod', 'local_targetzenit'));
        }
        $d->timemodified = time();
        if (!empty($d->id)) {
            $DB->update_record('local_targetzenit_majburiyat', $d);
            return (int) $d->id;
        }
        $d->timecreated = time();
        return (int) $DB->insert_record('local_targetzenit_majburiyat', $d);
    }

    /** Ikki standart majburiyat — idempotent (nom bo'yicha). */
    public static function seed(): void {
        global $DB;
        $defaults = [
            (object) [
                'nom' => "Kunlik yo'qlama (tutor hisoboti)",
                'kimgaturi' => 'tutor', 'kimga' => '',
                'qabul' => 'rol:tzzam,rol:tzdirektor',
                'davr' => 'har_ish_kuni', 'davrkun' => 0,
                'muddatsoat' => '10:00',
                'tekshiruv' => 'avto', 'avtokod' => 'yoqlama_guruh',
                'faylkerak' => 0, 'faol' => 1,
            ],
            (object) [
                'nom' => 'Psixolog kunlik hisoboti',
                'kimgaturi' => 'rol', 'kimga' => 'tzpsixolog',
                'qabul' => 'rol:tzzam',
                'davr' => 'har_ish_kuni', 'davrkun' => 0,
                'muddatsoat' => '17:30',
                'tekshiruv' => 'avto', 'avtokod' => 'psix_kunlik',
                'faylkerak' => 0, 'faol' => 1,
            ],
        ];
        foreach ($defaults as $d) {
            if (!$DB->record_exists('local_targetzenit_majburiyat', ['nom' => $d->nom])) {
                self::saqla($d);
            }
        }
    }

    // ===================================================== NISHON / QABUL

    /** Hisobot oluvchilar (CSV "rol:tzzam,user:12") → userid[]. */
    public static function qabul_qiluvchilar(\stdClass $m): array {
        $out = [];
        foreach (explode(',', (string) $m->qabul) as $q) {
            $q = trim($q);
            if (str_starts_with($q, 'rol:')) {
                foreach (bildirishnoma::rol_egalari(substr($q, 4)) as $uid) {
                    $out[$uid] = true;
                }
            } else if (str_starts_with($q, 'user:')) {
                $out[(int) substr($q, 5)] = true;
            }
        }
        unset($out[0]);
        return array_keys($out);
    }

    /**
     * Shu kungi ijrochilar [userid => true].
     *
     * `yoqlama_guruh` avto-dutyida tutor FAQAT guruhlarida bugun DARS BO'LSA
     * olinadi (edge-case 9.4/3: darssiz kunda yolg'on "kechikdi" bo'lmasin).
     */
    public static function nishonlar(\stdClass $m, string $sana): array {
        $out = [];
        if ($m->kimgaturi === 'tutor') {
            $yil = (string) timetable::current_year();
            foreach (array_unique(array_map('intval', tutor::map($yil))) as $uid) {
                if (!$uid) {
                    continue;
                }
                if ((string) $m->avtokod === 'yoqlama_guruh') {
                    $bormi = false;
                    foreach (tutorpanel::guruhlarim($uid, $yil) as $g => $nom) {
                        if (self::guruh_darslari_bormi((string) $g, $sana)) {
                            $bormi = true;
                            break;
                        }
                    }
                    if (!$bormi) {
                        continue;
                    }
                }
                $out[$uid] = true;
            }
        } else if ($m->kimgaturi === 'rol') {
            foreach (bildirishnoma::rol_egalari((string) $m->kimga) as $uid) {
                $out[$uid] = true;
            }
        } else if ($m->kimgaturi === 'odam') {
            $uid = (int) $m->kimga;
            $u = $uid ? \core_user::get_user($uid) : null;
            if ($u && !$u->deleted && !$u->suspended) {
                $out[$uid] = true;
            }
        }
        return $out;
    }

    /** Bugun maktabda dars bormi (slot mavjudligi) = ish kuni belgisi. */
    public static function ish_kunimi(string $sana): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_slot', ['lessondate' => $sana]);
    }

    /**
     * Shu guruhning O'Z darsi shu kuni bormi (slot bo'yicha).
     *
     * Blok darslari ATAYLAB hisobga olinmaydi (slotda memberclasses yo'q):
     * sinfning blok-darsdan boshqa darsi yo'q kun amalda uchramaydi, gate
     * esa "bu sinf uchun o'quv kunimi" degan savolga javob beradi.
     */
    public static function guruh_darslari_bormi(string $groupkey, string $sana): bool {
        global $DB;
        return $DB->record_exists('local_targetzenit_slot',
            ['lessondate' => $sana, 'groupkey' => $groupkey]);
    }

    /** Davr bo'yicha bugun ochilishi kerakmi (dublikat tekshiruvisiz). */
    public static function bugun_kerakmi(\stdClass $m, string $sana): bool {
        $vaqt = strtotime($sana . ' 12:00');
        if ($m->davr === 'har_ish_kuni') {
            return self::ish_kunimi($sana);
        }
        if ($m->davr === 'haftalik') {
            // 1=Dushanba ... 7=Yakshanba (ISO).
            return (int) date('N', $vaqt) === max(1, min(7, (int) $m->davrkun));
        }
        if ($m->davr === 'oylik') {
            return (int) date('j', $vaqt) === max(1, min(28, (int) $m->davrkun));
        }
        return false;
    }

    // ================================================================ OCHISH

    /** Shu kun uchun allaqachon ochilganmi (dublikat himoya — 9.2/2). */
    public static function ochilganmi(int $majid, int $kunboshi): bool {
        global $DB;
        return $DB->record_exists_select('local_targetzenit_ish',
            "manbaturi = 'majburiyat' AND manbaid = :m AND muddat >= :b AND muddat < :o",
            ['m' => $majid, 'b' => $kunboshi, 'o' => $kunboshi + DAYSECS]);
    }

    /**
     * Shu kun uchun ish ochadi (bitta ish, har nishon alohida ijro).
     *
     * Beruvchi = birinchi qabul qiluvchi (hisobot shu odamga topshiriladi);
     * topilmasa sayt admini. Rejim 'buyruq' — majburiyat rad etilmaydi.
     * Push faqat QO'LDA turdagi majburiyatga (avto'da odamdan hech narsa
     * talab qilinmaydi — push shovqin bo'lardi).
     */
    public static function och(\stdClass $m, string $sana): int {
        global $DB;
        $nishonlar = self::nishonlar($m, $sana);
        if (!$nishonlar) {
            return 0;
        }
        $qabul = self::qabul_qiluvchilar($m);
        $beruvchi = $qabul[0] ?? (int) get_admin()->id;

        [$soat, $daqiqa] = array_map('intval', explode(':', $m->muddatsoat . ':0'));
        $muddat = strtotime($sana) + $soat * HOURSECS + $daqiqa * MINSECS;

        $now = time();
        $ish = (object) [
            'sarlavha' => $m->nom . ' — ' . userdate($muddat,
                get_string('strftimedateshort', 'langconfig')),
            'matn' => get_string($m->tekshiruv === 'avto'
                ? 'maj_matn_avto' : 'maj_matn_qolda', 'local_targetzenit'),
            'beruvchiid' => $beruvchi,
            'muddat' => $muddat,
            'faylkerak' => (int) $m->faylkerak,
            'ommaviy' => count($nishonlar) > 1 ? 1 : 0,
            'manbaturi' => 'majburiyat',
            'manbaid' => (int) $m->id,
            'bekor' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $ish->id = $DB->insert_record('local_targetzenit_ish', $ish);

        foreach (array_keys($nishonlar) as $uid) {
            $ijroid = $DB->insert_record('local_targetzenit_ish_ijro', (object) [
                'ishid' => $ish->id,
                'ijrochiid' => $uid,
                'ijrochituri' => 'xodim',
                'rejim' => 'buyruq',
                'holat' => 'yangi',
                'tasdiqlovchiid' => $beruvchi,
                'timemodified' => $now,
            ]);
            ish::qadam((int) $ijroid, 'holat', 'majburiyat ochildi', 0);
            if ($m->tekshiruv !== 'avto') {
                bildirishnoma::ish_hodisa('bn_maj_yangi', $uid, (object) [
                    'sarlavha' => $m->nom,
                    'muddat' => ish::sana($muddat),
                ], (int) $ish->id, (int) $ijroid);
            }
        }
        return (int) $ish->id;
    }

    // ========================================================= AVTO-TEKSHIRUV

    /**
     * Avto-tekshiruv natijasi.
     *
     * @return \stdClass {holat: 'toliq'|'qisman'|'yoq', xulosa: string}
     */
    public static function tekshir(string $kod, int $userid, string $sana): \stdClass {
        if ($kod === 'yoqlama_guruh') {
            return self::av_yoqlama($userid, $sana);
        }
        if ($kod === 'psix_kunlik') {
            return self::av_psix($userid, $sana);
        }
        return (object) ['holat' => 'yoq', 'xulosa' => ''];
    }

    /** Tutor: bugun darsi bor har guruhda yo'qlama TO'LIQ belgilanganmi. */
    protected static function av_yoqlama(int $tutorid, string $sana): \stdClass {
        $yil = (string) timetable::current_year();
        $qismlar = [];
        $kamlar = [];
        $bor = 0;
        foreach (tutorpanel::guruhlarim($tutorid, $yil) as $g => $nom) {
            if (!self::guruh_darslari_bormi((string) $g, $sana)) {
                continue;   // bugun darssiz guruh hisobga kirmaydi (edge 3)
            }
            $bor++;
            $oquvchilar = tutorpanel::oquvchilar((string) $g);
            $yoq = tutorpanel::yoqlama($sana, (string) $g);
            if (!$oquvchilar || count($yoq) < count($oquvchilar)) {
                $kamlar[] = $nom . ' (' . count($yoq) . '/' . count($oquvchilar) . ')';
                continue;
            }
            $hisob = ['keldi' => 0, 'kelmadi' => 0, 'kechikdi' => 0, 'sababli' => 0];
            foreach ($yoq as $r) {
                if (isset($hisob[$r->holat])) {
                    $hisob[$r->holat]++;
                }
            }
            $qismlar[] = $nom . ': ' . get_string('maj_yoq_xulosa', 'local_targetzenit',
                (object) $hisob);
        }
        if (!$bor) {
            // Hamma guruhi darssiz — majburiyat aslida ochilmasligi kerak edi
            // (nishonlar() filtrlaydi); himoya uchun to'liq deb yopamiz.
            return (object) ['holat' => 'toliq',
                'xulosa' => get_string('maj_darsyoq', 'local_targetzenit')];
        }
        if ($kamlar) {
            return (object) [
                'holat' => count($kamlar) === $bor ? 'yoq' : 'qisman',
                'xulosa' => get_string('maj_kamlar', 'local_targetzenit',
                    implode(', ', $kamlar)),
            ];
        }
        return (object) ['holat' => 'toliq', 'xulosa' => implode(' · ', $qismlar)];
    }

    /** Psixolog: bugungi faollik — FAQAT SONLAR (mazmun maxfiy qoladi). */
    protected static function av_psix(int $psixologid, string $sana): \stdClass {
        global $DB;
        $b = strtotime($sana);
        $o = $b + DAYSECS;
        $suhbat = $DB->count_records_select('local_targetzenit_psix_suhbat',
            'psixologid = :p AND sana >= :b AND sana < :o',
            ['p' => $psixologid, 'b' => $b, 'o' => $o]);
        $case = $DB->count_records_select('local_targetzenit_psix_case',
            'psixologid = :p AND timecreated >= :b AND timecreated < :o',
            ['p' => $psixologid, 'b' => $b, 'o' => $o]);
        if ($suhbat + $case === 0) {
            return (object) ['holat' => 'yoq',
                'xulosa' => get_string('maj_psix_yoq', 'local_targetzenit')];
        }
        return (object) ['holat' => 'toliq',
            'xulosa' => get_string('maj_psix_xulosa', 'local_targetzenit',
                (object) ['suhbat' => $suhbat, 'case' => $case])];
    }

    /** Ijroni avto yopish (tasdiq bosqichisiz) + xulosa qadamda. */
    public static function avto_yop(\stdClass $ijro, string $xulosa): void {
        global $DB;
        $now = time();
        $DB->execute("UPDATE {local_targetzenit_ish_ijro}
                         SET holat = 'yopiq', bajarildivaqti = :b,
                             yopilganvaqti = :y, timemodified = :t
                       WHERE id = :id AND holat IN ('yangi','korildi','jarayonda','bajarildi')",
            ['b' => $now, 'y' => $now, 't' => $now, 'id' => $ijro->id]);
        ish::qadam((int) $ijro->id, 'holat', 'avto: ' . $xulosa, 0);
    }

    // ============================================================== MATRITSA

    /**
     * Rahbar matritsasi: shu kunning majburiyat-ishlari, duty bo'yicha
     * guruhlangan. [majid => {nom, ishid, muddat, qatorlar: ijro[]}]
     */
    public static function matritsa(string $sana): array {
        global $DB;
        $b = strtotime($sana);
        $rows = $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.muddat, i.manbaid, m.nom
              FROM {local_targetzenit_ish} i
              JOIN {local_targetzenit_ish_ijro} ij ON ij.ishid = i.id
         LEFT JOIN {local_targetzenit_majburiyat} m ON m.id = i.manbaid
             WHERE i.manbaturi = 'majburiyat'
               AND i.muddat >= :b AND i.muddat < :o
             ORDER BY i.manbaid, ij.id",
            ['b' => $b, 'o' => $b + DAYSECS]);
        $out = [];
        foreach ($rows as $r) {
            $mid = (int) $r->manbaid;
            if (!isset($out[$mid])) {
                $out[$mid] = (object) [
                    'nom' => (string) ($r->nom ?: $r->sarlavha),
                    'muddat' => (int) $r->muddat,
                    'qatorlar' => [],
                ];
            }
            $out[$mid]->qatorlar[] = $r;
        }
        return $out;
    }
}
