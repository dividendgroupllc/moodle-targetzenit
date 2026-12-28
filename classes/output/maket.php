<?php
// MAKET QOBIG'I — o'qituvchi portalining to'liq UI ramkasi.
//
// QAROR (2026-11-18, foydalanuvchi): o'qituvchi Moodle interfeysini UMUMAN
// ko'rmaydi — ekranda faqat shablon (~/Documents/oqituvchi-portal-ui.html)
// ko'rinishi: yashil top-bar, oq tab-navigatsiya, kulrang fon. Moodle esa
// ORQADA ishlayveradi: sessiya, ruxsatlar, gradebook, mod_assign, fayllar.
//
// QANDAY: sahifa `embedded` layout bilan ochiladi (Moodle navbar/drawer/footer
// chiqmaydi), top-bar va tablarni shu klass chizadi. Ishlatish:
//     $PAGE->set_pagelayout('embedded');
//     ...
//     maket::boshla('kokpit');   // header o'rniga
//     ... sahifa tarkibi ...
//     maket::tugat();            // footer o'rniga

namespace local_targetzenit\output;

use html_writer;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

class maket {

    /** Tab ro'yxati: kalit => [satr kaliti, url]. Tartib — maketdagidek. */
    protected static function tablar(): array {
        global $USER;

        // PSIXOLOG — xuddi shu maket dizayni, o'ziga xos navi (psixolog-portal-ui.html).
        if (has_capability('local/targetzenit:psixolog', \context_system::instance())) {
            $pu = fn(string $v) => '/local/targetzenit/psixolog.php?view=' . $v;
            return [
                'bugun' => ['psix_nav_today', $pu('bugun')],
                'oquvchilar' => ['psix_nav_people', $pu('oquvchilar')],
                'suhbatlar' => ['psix_nav_talks', $pu('suhbatlar')],
                'caselar' => ['psix_nav_cases', $pu('caselar')],
                'testlar' => ['psix_nav_tests', $pu('testlar')],
                'uchrashuvlar' => ['psix_nav_meet', $pu('uchrashuvlar')],
                'stat' => ['psix_nav_stat', $pu('stat')],
                // Ichki CRM — psixolog ham vazifa oladi/beradi (tutor bilan
                // bir xil sabab: o'z panelida yashaydi, boshqa nav ko'rmaydi).
                'ishlarim' => ['ii_nav', '/local/targetzenit/ishlarim.php'],
            ];
        }

        // OTA-ONA (Guardian akkaunti) — farzand(lar)ining portali: o'quvchi
        // ko'rinishining o'zi, lekin tanlangan farzand ma'lumoti bilan.
        // Topshirish/testga kirish yo'q (ular farzandning o'z ishi).
        if (\local_targetzenit\ota::otami()) {
            $ou = fn(string $v) => '/local/targetzenit/oquvchi_portal.php?view=' . $v;
            $fid = \local_targetzenit\ota::joriy((int) $USER->id);
            $vazson = $fid ? \local_targetzenit\student_view::vazifa_soni($fid,
                \local_targetzenit\timetable::current_year()) : 0;
            // Kutilayotgan detention soni — jadval tabida qizil
            // belgi: ota-ona buni birinchi ko'rishi kerak.
            try {
                $detson = $fid ? \local_targetzenit\detention::badge($fid) : 0;
            } catch (\Throwable $e) {
                $detson = 0;
            }
            return [
                'bugun' => ['oq_nav_bugun', $ou('bugun')],
                'jadval' => ['timetable', $ou('jadval'), $detson],
                'baho' => ['oq_nav_baho', $ou('baho')],
                'davomat' => ['oq_nav_davomat', $ou('davomat')],
                'tolov' => ['oq_tolov_nav', $ou('tolov')],
                'vaz' => ['oq_nav_vaz', $ou('vaz'), $vazson],
                'imt' => ['oq_nav_imt', $ou('imt')],
                'elon' => ['oq_nav_elon', $ou('elon')],
                'sharh' => ['sh_mine', '/local/targetzenit/sharhlarim.php'
                    . ($fid ? '?userid=' . $fid : '')],
                'muloqot' => ['chat_nav', '/local/targetzenit/muloqot.php'],
            ];
        }

        // O'QUVCHI — o'z portali (oquvchi-portal-ui.html): faqat o'z ma'lumoti,
        // reyting yo'q. Muloqot o'qituvchilarnikidek umumiy chat sahifasida.
        if (self::oquvchimi()) {
            $ou = fn(string $v) => '/local/targetzenit/oquvchi_portal.php?view=' . $v;
            // «Bajarilishi kerak» uy vazifalar soni — nav belgisi (qizil).
            $vazson = \local_targetzenit\student_view::vazifa_soni((int) $USER->id,
                \local_targetzenit\timetable::current_year());
            // Ochiq ichki topshiriqlar soni — nav belgisi. TRY/CATCH: kod
            // jadvaldan oldin deploy bo'lsa (upgrade cron'i hali o'tmagan)
            // portal yiqilmasin.
            try {
                $ishson = \local_targetzenit\ish::badge((int) $USER->id);
            } catch (\Throwable $e) {
                $ishson = 0;
            }
            try {
                $detson = \local_targetzenit\detention::badge((int) $USER->id);
            } catch (\Throwable $e) {
                $detson = 0;
            }
            return [
                'bugun' => ['oq_nav_bugun', $ou('bugun')],
                'jadval' => ['timetable', $ou('jadval'), $detson],
                'baho' => ['oq_nav_baho', $ou('baho')],
                'davomat' => ['oq_nav_davomat', $ou('davomat')],
                // To'lovlar — Frappe'dan kelgan rasmiy hisobot (ota-ona uchun).
                'tolov' => ['oq_tolov_nav', $ou('tolov')],
                'vaz' => ['oq_nav_vaz', $ou('vaz'), $vazson],
                'ishlar' => ['ii_nav', $ou('ishlar'), $ishson],
                'imt' => ['oq_nav_imt', $ou('imt')],
                'olimp' => ['oq_nav_olimp', $ou('olimp')],
                'elon' => ['oq_nav_elon', $ou('elon')],
                // Ota-ona bo'limlari (ota-ona farzand akkaunti bilan kiradi):
                // o'qituvchilar sharhi va murojaat javoblari ham portal ichida.
                'sharh' => ['sh_mine', '/local/targetzenit/sharhlarim.php'],
                'murojaat' => ['mur_mine', '/local/targetzenit/murojaatim.php'],
                'muloqot' => ['chat_nav', '/local/targetzenit/muloqot.php'],
            ];
        }

        // RAHBAR-LITE (CEO) — dars o'tmaydigan, `viewteachers`'siz rahbar.
        //
        // NEGA ALOHIDA SHOXOBCHA (2026-12-14 shikoyati: "CEO roliga ish joyi
        // biriktirilmagan"): CEO uchun `rahbar.php` va `shell::rahbar_lite_menu()`
        // bor edi, lekin E'LON va MULOQOT sahifalari maket qobig'ida ochiladi
        // va bu yerda unga O'QITUVCHI menyusi chizilardi — murojaat,
        // uchrashuvlar, xavotirlar, majburiyatlar yo'qolib, "Ish stoli" tabi
        // esa dars o'tmagani uchun /my ga haydardi. Endi ikkala qobiq ham
        // BIR XIL menyuni beradi (shell::rahbar_lite_menu bilan sinxron).
        $sys = \context_system::instance();

        // O'QUV KOORDINATORI (`tzkoordinator`, manageexams) — IMTIHONGA MAS'UL
        // ISH JOYI (foydalanuvchi qarori, 2026-12-24): bu REJIMDA O'QITUVCHI
        // menyusi (jurnal, darslarim, s360, detention) chizilmaydi — faqat
        // imtihon ish joyi: butun maktab imtihonlari, o'quvchi kesimi,
        // summativ baholash paneli, jadval va aloqa. Ikki rolli xodim (dars
        // ham o'tadigan mas'ul) top-bar'da ismini bosib rejimni almashtiradi
        // (rejim()); «o'qituvchi» rejimida pastdagi oddiy o'qituvchi menyusi
        // chiziladi. Admin rejim()'da chetlab o'tiladi — uning joyi Edulytics.
        if (self::rejim() === 'koordinator') {
            $r = fn(string $fayl) => '/local/targetzenit/' . $fayl;
            try {
                $ishson = \local_targetzenit\ish::badge((int) $USER->id);
            } catch (\Throwable $e) {
                $ishson = 0;
            }
            return [
                'imtihon' => ['im_nav', $r('imtihonlar.php')],
                'imtoquvchi' => ['im_oq_nav', $r('imtihon_oquvchi.php')],
                'baholash' => ['bh_nav', $r('baholash.php')],
                'jadval' => ['timetable', $r('index.php')],
                'elon' => ['elon_nav', $r('elon.php')],
                'muloqot' => ['chat_nav', $r('muloqot.php')],
                'ishlarim' => ['ii_nav', $r('ishlarim.php'), $ishson],
            ];
        }

        if (!has_capability('local/targetzenit:viewteachers', $sys)
                && !\local_targetzenit\teacher::has_any((int) $USER->id)
                && \local_targetzenit\ish::hammasi_mumkin((int) $USER->id)) {
            $r = fn(string $fayl) => '/local/targetzenit/' . $fayl;
            try {
                $ishson = \local_targetzenit\ish::badge((int) $USER->id);
            } catch (\Throwable $e) {
                $ishson = 0;
            }
            // Tartib shell::rahbar_lite_menu() bilan BIR XIL — CEO qaysi
            // qobiqqa tushmasin, menyu joyidan qimirlamaydi.
            return [
                'bosh' => ['rah_panel', $r('rahbar.php')],
                'murojaat' => ['mur_nav', $r('murojaat.php')],
                'elon' => ['elon_nav', $r('elon.php')],
                'muloqot' => ['chat_nav', $r('muloqot.php')],
                'ishlarim' => ['ii_nav', $r('ishlarim.php'), $ishson],
                'xavotirlar' => ['xv_panel', $r('xavotirlar.php')],
                'uchrashuvlar' => ['uchr_panel', $r('uchrashuvlar.php')],
                'majburiyat' => ['maj_panel', $r('majburiyatlar.php')],
                'jadval' => ['timetable', $r('index.php')],
            ];
        }

        // Jurnal/O'quvchi-360 — dars o'tadiganlarga; Imtihon — ularga va
        // koordinatorga. CEO kabi dars o'tmaydigan rahbarga bu tablar boshi
        // berk edi (2026-12-11: "CEO'ga hech narsa ko'rinmayapti").
        $darsli = \local_targetzenit\teacher::has_any((int) $USER->id);
        $t = [
            'bosh' => ['bosh_nav', '/local/targetzenit/bosh.php'],
            'jadval' => ['timetable', '/local/targetzenit/index.php'],
        ];
        if ($darsli) {
            $t['jurnal'] = ['jurnal_link', '/local/targetzenit/jurnal.php'];
            $t['s360'] = ['s360_title', '/local/targetzenit/oquvchi360.php'];
            // Detention jurnali — darsdan keyin qoldirilganlar.
            $t['detention'] = ['det_nav', '/local/targetzenit/detentionlar.php'];
        }
        $t['elon'] = ['elon_nav', '/local/targetzenit/elon.php'];
        $t['muloqot'] = ['chat_nav', '/local/targetzenit/muloqot.php'];
        $t['ishlarim'] = ['ii_nav', '/local/targetzenit/ishlarim.php'];
        if ($darsli || has_capability('local/targetzenit:manageexams',
                \context_system::instance())) {
            // Imtihonlar — Test (quiz) + Yozma ish (assign).
            $t['imtihon'] = ['im_nav', '/local/targetzenit/imtihonlar.php'];
        }

        // "Darslarim" (umbrella: Darslar/Reja/Baholash) — FAQAT dars
        // o'tadiganlarga. Dars o'tmaydigan direktor/xodim uchun bu tab
        // "labirint" edi (2026-12-11 shikoyati) — ularga chiqmaydi.
        if (\local_targetzenit\teacher::has_any((int) $USER->id)) {
            $qayta = [];
            foreach ($t as $k => $v) {
                $qayta[$k] = $v;
                if ($k === 'jurnal') {
                    $qayta['darslarim'] =
                        ['oq_mypanel', '/local/targetzenit/oqituvchi.php'];
                }
            }
            $t = $qayta;
        }

        // DARS O'TADIGAN tutor o'qituvchi portalida qoladi — unga tutor ish
        // joyiga tab beriladi (sof tutor bu menyuni umuman ko'rmaydi, u
        // to'g'ridan-to'g'ri tutor.php ga tushadi). try/catch: tutor jadvali
        // hali o'rnatilmagan saytda menyu yiqilmasin.
        try {
            $tyil = \local_targetzenit\timetable::current_year();
            if ($tyil && \local_targetzenit\tutorpanel::guruhlarim((int) $USER->id, $tyil)) {
                $t['tutor'] = ['tut_panel', '/local/targetzenit/tutor.php'];
            }
        } catch (\Throwable $e) {
            null; // jim — menyu tutor tabisiz chiziladi
        }
        return $t;
    }

    /**
     * "Darslarim" ichidagi sub-navigatsiya: Darslar · Topshiriqlar · Baholash.
     * Uchala sahifa ham shu panel bilan ochiladi — o'qituvchi uchun bitta joy.
     *
     * @param string $faol sub-tab kaliti: darslar|topshiriqlar|baholash
     */
    public static function ichtablar(string $faol): void {
        global $USER;
        // Topshiriqlar (mod_assign) endi «Imtihonlar» bo'limida (Yozma ish) —
        // bu yerdan OLIB TASHLANDI (foydalanuvchi qarori, 2026-11-20).
        $subs = [
            'darslar' => ['sub_darslar', '/local/targetzenit/oqituvchi.php'],
            // O'quv rejam (KTP) — o'qituvchi yillik rejasini O'ZI kiritadi
            // (KTP_OQITUVCHI_ARXITEKTURA.md, 2026-12-08).
            'reja' => ['reja_nav', '/local/targetzenit/reja.php'],
        ];
        if (has_capability('local/targetzenit:manageexams', \context_system::instance())
                || \local_targetzenit\exam::mening_kurslarim((int) $USER->id)) {
            $subs['baholash'] = ['bh_nav', '/local/targetzenit/baholash.php'];
        }
        // Bitta sub-tab qolsa, sub-navigatsiya ortiqcha — chizmaymiz.
        if (count($subs) < 2) {
            return;
        }
        echo html_writer::start_div('tz-subnav');
        foreach ($subs as $kalit => [$satr, $url]) {
            echo html_writer::link(new moodle_url($url),
                get_string($satr, 'local_targetzenit'),
                ['class' => 'tz-subtab' . ($kalit === $faol ? ' tz-on' : '')]);
        }
        echo html_writer::end_div();
    }

    /**
     * IKKI ROLLI XODIMmi: imtihonlarga mas'ul (manageexams) + dars ham
     * o'tadigan o'qituvchi. Shunday odamga top-bar'da ism ustida ROL
     * ALMASHTIRGICH chiqadi (foydalanuvchi talabi, 2026-12-24).
     */
    public static function ikkirolmi(): bool {
        global $USER;
        if (is_siteadmin() || !has_capability('local/targetzenit:manageexams',
                \context_system::instance())) {
            return false;
        }
        return \local_targetzenit\teacher::has_any((int) $USER->id);
    }

    /**
     * Imtihon mas'ulining joriy ISH REJIMI.
     *
     *   'koordinator' — imtihon ish joyi (faqat imtihonga oid bo'limlar);
     *   'oqituvchi'   — oddiy o'qituvchi portali (o'z darslari, jurnal...);
     *   ''            — tegishli emas (manageexams yo'q yoki sayt admini).
     *
     * Ikki rolli xodim tanlovi user preference'da turadi (ism ustidagi
     * almashtirgich yozadi) — sessiyadan sessiyaga saqlanadi. Dars
     * o'tmaydigan sof mas'ul doim koordinator rejimida.
     */
    public static function rejim(): string {
        global $USER;
        if (is_siteadmin() || !has_capability('local/targetzenit:manageexams',
                \context_system::instance())) {
            return '';
        }
        if (!\local_targetzenit\teacher::has_any((int) $USER->id)) {
            return 'koordinator';
        }
        $r = (string) get_user_preferences('local_targetzenit_rejim', 'koordinator');
        return $r === 'oqituvchi' ? 'oqituvchi' : 'koordinator';
    }

    /**
     * Joriy foydalanuvchi ODDIY O'QITUVCHImi (portal qobig'i) yoki
     * direktor/koordinator/adminmi (Edulytics qobig'i)? Darslar/Topshiriqlar/
     * Baholash sahifalari shu asosda qaysi qobiqda chizilishini tanlaydi.
     */
    public static function portalmi(): bool {
        $ctx = \context_system::instance();
        // Psixolog, o'quvchi va ota-ona ham maket (yangi UI) ni ko'radi.
        if (has_capability('local/targetzenit:psixolog', $ctx) || self::oquvchimi()
                || \local_targetzenit\ota::otami()) {
            return true;
        }
        // KOORDINATOR (manageexams) ENDI PORTALDA (2026-12-24): uning ish joyi
        // yagona maket qobig'i (imtihon tablari) — baholash.php ham shu qobiqda
        // ochiladi, Edulytics'ga sakramaydi. Direktor/zavuch (viewteachers) va
        // sayt ma'muri avvalgidek Edulytics'da.
        return !has_capability('local/targetzenit:viewteachers', $ctx)
            && !has_capability('moodle/site:config', $ctx);
    }

    /**
     * Joriy foydalanuvchi O'QUVCHImi?
     *
     * O'quvchining `student` roli KURS kontekstida beriladi — tizim darajasidagi
     * capability bilan aniqlab bo'lmaydi. Shuning uchun RO'YXATGA tayanamiz:
     * xodim/ma'mur ruxsatlari YO'Q + kamida bitta kursga yozilgan + hech qaysi
     * kursda `teach` (o'qituvchi) ruxsati YO'Q = o'quvchi.
     */
    public static function oquvchimi(): bool {
        global $USER;
        static $natija = null;
        if ($natija !== null) {
            return $natija;
        }
        // XODIM HECH QACHON O'QUVCHI EMAS (2026-12-11 bugfix): dars o'tmaydigan
        // tutor kurslarga yozilgani sabab bu yerda «o'quvchi» chiqib, o'quvchi
        // portali va menyusiga (baholarim, to'lovlar, imtihonlarim...) tushib
        // qolgan edi. Frappe sinxronidagi ishonchli belgi — idnumber prefiksi:
        // HR-EMP (Employee) yoki INSTR- (hisobga ulanmagan o'qituvchi).
        $idn = (string) ($USER->idnumber ?? '');
        if (str_starts_with($idn, 'HR-EMP') || str_starts_with($idn, 'INSTR-')) {
            return $natija = false;
        }
        $sys = \context_system::instance();
        if (has_capability('local/targetzenit:viewteachers', $sys)
                || has_capability('local/targetzenit:manageexams', $sys)
                || has_capability('local/targetzenit:psixolog', $sys)
                || has_capability('local/targetzenit:viewalltimetable', $sys)
                || has_capability('moodle/site:config', $sys)) {
            return $natija = false;
        }
        $courses = enrol_get_all_users_courses((int) $USER->id, true, 'id');
        if (!$courses) {
            return $natija = false;
        }
        foreach ($courses as $c) {
            if (has_capability('local/targetzenit:teach',
                    \context_course::instance($c->id))) {
                return $natija = false;   // o'qituvchi
            }
        }
        return $natija = true;            // o'quvchi
    }

    // ========================================================= MOBIL QOBIQ
    // Telefonda (≤768px, styles.css hal qiladi) gorizontal tablar o'rniga:
    // pastki navigatsiya (4 asosiy bo'lim + «Yana») va pastdan chiqadigan
    // «Yana» paneli (qolgan bo'limlar, til, foydalanuvchi, chiqish).
    // Desktop hech narsani yo'qotmaydi — bu qatlam u yerda ko'rinmaydi.

    /** Pastki navigatsiyada turadigan 4 bo'lim — rolga qarab. */
    protected static function bnav_kalitlar(array $tablar): array {
        foreach ([
            ['bugun', 'jadval', 'baho', 'vaz'],              // o'quvchi
            ['bosh', 'jadval', 'darslarim', 'jurnal'],       // o'qituvchi
            ['bugun', 'oquvchilar', 'suhbatlar', 'caselar'], // psixolog
            ['imtihon', 'baholash', 'jadval', 'muloqot'],    // koordinator
            // Direktor/zavuch: pastki navda ALOQA ustuvor (2026-12-11:
            // "elonlar/chat ko'rinmayapti") — turniket «Yana» varag'ida.
            ['darslar', 'murojaat', 'muloqot', 'elon'],      // direktor/zavuch
            ['bosh', 'elon', 'muloqot', 'ishlarim'],         // CEO (rahbar-lite)
        ] as $taklif) {
            $bor = array_values(array_filter($taklif, fn($k) => isset($tablar[$k])));
            if (count($bor) === 4) {
                return $bor;
            }
        }
        return array_slice(array_keys($tablar), 0, 4);
    }

    /** Kichik chiziqli SVG (stroke=currentColor) — bottom nav va sheet uchun. */
    protected static function svg(string $ich, bool $fill = false): string {
        $attr = $fill ? 'fill="currentColor"'
            : 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
        return '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" ' . $attr . '>'
            . $ich . '</svg>';
    }

    /** Tab kaliti → ikonka. Yangi tab qo'shilsa shu xaritaga ham qo'shiladi. */
    protected static function ikonka(string $kalit): string {
        $home = '<path d="M3 11l9-7 9 7v9h-6v-6h-6v6H3z"/>';
        $cal = '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>';
        $chat = '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>';
        $check = '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8.5 12.5l2.5 2.5 4.8-5.3"/>';
        $clip = '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 2h6v4H9zM9.5 13l2 2 3.5-4"/>';
        $xarita = [
            'bugun' => $home, 'bosh' => $home,
            'jadval' => $cal, 'uchrashuvlar' => $cal,
            'baho' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
            'davomat' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 2h6"/>',
            'vaz' => $check, 'testlar' => $check, 'ishlar' => $check,
            'ishlarim' => $check, 'majburiyat' => $clip,
            'xavotirlar' => '<path d="M12 4 2.5 20h19z"/><path d="M12 10v4M12 17h.01"/>',
            'imt' => $clip, 'imtihon' => $clip,
            'imtoquvchi' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 5-6 8-6s6.5 2 8 6"/>',
            'olimp' => '<circle cx="12" cy="9" r="5"/><path d="M8.5 13 7 21l5-2.5L17 21l-1.5-8"/>',
            'elon' => '<path d="M3 9v6h3l8 4V5L6 9H3z"/><path d="M17 9a4 4 0 0 1 0 6"/>',
            'muloqot' => $chat, 'suhbatlar' => $chat,
            'sharh' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8M8 13h5"/>',
            'murojaat' => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.2a2.5 2.5 0 1 1 3.3 2.4c-.7.3-.9.7-.9 1.6M12 16.4h.01"/>',
            'jurnal' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/>',
            's360' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 5-6 8-6s6.5 2 8 6"/>',
            'darslarim' => '<path d="M4 19V5a2 2 0 0 1 2-2h13v18H6a2 2 0 0 1-2-2zm0 0a2 2 0 0 1 2-2h13"/>',
            'oquvchilar' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c1-3.5 4-5 6.5-5s5.5 1.5 6.5 5"/>'
                . '<circle cx="17" cy="9" r="3"/><path d="M21.5 20c-.7-2.6-2.4-4-4.5-4.5"/>',
            'caselar' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
            'stat' => '<path d="M5 20v-6M11 20V8M17 20V10M3 20h18"/>',
            'kirdichiqdi' => '<path d="M10 17l5-5-5-5M15 12H3M19 3v18"/>',
            'oylik' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M15 15h3"/>',
            'tolov' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M15 15h3"/>',
            // Direktor qobig'i (shell::dir_menu) bandlari:
            'darslar' => $home,
            'reyting' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
            'yozuvlar' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
            'sharhlar' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8M8 13h5"/>',
            'hisobot' => '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5M9 13h6M9 17h6"/>',
            'oqituvchi' => '<path d="M4 19V5a2 2 0 0 1 2-2h13v18H6a2 2 0 0 1-2-2zm0 0a2 2 0 0 1 2-2h13"/>',
            'topshiriq' => $check,
            // Detention — soat ichidagi mil: darsdan keyingi vaqt.
            'detention' => '<circle cx="12" cy="13" r="8"/><path d="M12 9.5v3.5l2.5 1.5M9 2h6"/>',
            'tutorlar' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c1-3.5 4-5 6.5-5s5.5 1.5 6.5 5"/>'
                . '<circle cx="17" cy="9" r="3"/><path d="M21.5 20c-.7-2.6-2.4-4-4.5-4.5"/>',
            'tkun' => '<path d="M10 17l5-5-5-5M15 12H3M19 3v18"/>',
            'ttahlil' => '<path d="M5 20v-6M11 20V8M17 20V10M3 20h18"/>',
            'psixstat' => '<path d="M5 20v-6M11 20V8M17 20V10M3 20h18"/>',
            'sozlama' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"/>',
        ];
        return self::svg($xarita[$kalit]
            ?? '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="1"/>');
    }

    /** Bitta sheet-qatori: ikonka + matn (+ badge). */
    protected static function sheet_qator(string $kalit, string $url, string $matn,
            int $son, bool $faol): string {
        $badge = $son > 0 ? html_writer::tag('em', (string) $son, ['class' => 'tz-mbadge']) : '';
        return html_writer::link(new moodle_url($url),
            self::ikonka($kalit) . html_writer::tag('span', $matn) . $badge,
            ['class' => 'tz-sheet-item' . ($faol ? ' tz-on' : '')]);
    }

    /**
     * Pastki navigatsiya + «Yana» paneli HTML'i (CSS telefonda ko'rsatadi).
     * $tablar — tablar() natijasi YOKI shell::start_menu tekis tablari
     * ([kalit => [matn-yoki-satr-kaliti, url, son?]]), $faol — joriy kalit.
     * PUBLIC: direktor qobig'i (shell) ham shu qatlamni ishlatadi.
     *
     * @param bool $tayyor true — tab matnlari allaqachon yechilgan (shell),
     *                     false — [0] get_string kaliti (maket tablari).
     */
    public static function mobil_qobiq(array $tablar, string $faol,
            bool $tayyor = false): void {
        global $PAGE, $USER;

        $bnav = self::bnav_kalitlar($tablar);
        $yana = get_string('mob_yana', 'local_targetzenit');
        $faol_sheetda = !in_array($faol, $bnav, true);

        // ---- Pastki navigatsiya: 4 bo'lim + «Yana».
        echo html_writer::start_tag('nav', ['class' => 'tz-bnav', 'aria-label' => $yana]);
        foreach ($bnav as $k) {
            [$satr, $url] = $tablar[$k];
            $matn = $tayyor ? $satr : get_string($satr, 'local_targetzenit');
            $son = (int) ($tablar[$k][2] ?? 0);
            $badge = $son > 0 ? html_writer::tag('em', (string) $son, ['class' => 'tz-mbadge']) : '';
            echo html_writer::link(new moodle_url($url),
                self::ikonka($k) . html_writer::tag('span', $matn) . $badge,
                ['class' => 'tz-bnav-item' . ($k === $faol ? ' tz-on' : '')]);
        }
        echo html_writer::tag('button',
            self::svg('<circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>', true)
            . html_writer::tag('span', $yana),
            ['class' => 'tz-bnav-item' . ($faol_sheetda ? ' tz-on' : ''), 'type' => 'button',
             'id' => 'tz-bnav-yana', 'aria-expanded' => 'false', 'aria-controls' => 'tz-sheetwrap']);
        echo html_writer::end_tag('nav');

        // ---- «Yana» paneli.
        echo html_writer::start_div('tz-sheetwrap', ['id' => 'tz-sheetwrap', 'hidden' => 'hidden']);
        echo html_writer::div('', 'tz-mdim', ['data-tz-yop' => '1']);
        echo html_writer::start_div('tz-sheet', ['role' => 'dialog', 'aria-modal' => 'true',
            'aria-label' => $yana]);
        echo html_writer::div('', 'tz-sheet-grab');

        // Foydalanuvchi qatori: avatar + ism + chiqish.
        $harflar = \core_text::strtoupper(
            \core_text::substr((string) $USER->firstname, 0, 1)
            . \core_text::substr((string) $USER->lastname, 0, 1));
        echo html_writer::div(
            html_writer::tag('span', s($harflar), ['class' => 'tz-sheet-av'])
            . html_writer::tag('span',
                html_writer::tag('b', s(trim($USER->firstname . ' ' . $USER->lastname))),
                ['class' => 'tz-sheet-kim'])
            . html_writer::link(new moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
                get_string('logout'), ['class' => 'tz-sheet-chiq']),
            'tz-sheet-usr');

        // Ikki rolli xodim — telefonda rol almashtirish «Yana» panelida.
        if (self::ikkirolmi()) {
            $joriy = self::rejim();
            foreach ([['koordinator', 'rol_koordinator', 'imtihon'],
                      ['oqituvchi', 'rol_oqituvchi', 'darslarim']] as $b) {
                echo html_writer::link(new moodle_url($PAGE->url, ['rejim' => $b[0]]),
                    self::ikonka($b[2])
                    . html_writer::tag('span', get_string($b[1], 'local_targetzenit')
                        . ($joriy === $b[0] ? ' ✓' : '')),
                    ['class' => 'tz-sheet-item' . ($joriy === $b[0] ? ' tz-on' : '')]);
            }
        }

        // Pastki navigatsiyaga sig'magan bo'limlar.
        foreach ($tablar as $k => $tab) {
            if (in_array($k, $bnav, true)) {
                continue;
            }
            echo self::sheet_qator($k, $tab[1],
                $tayyor ? $tab[0] : get_string($tab[0], 'local_targetzenit'),
                (int) ($tab[2] ?? 0), $k === $faol);
        }
        // Shaxsiy burchak (desktop nav o'ng tomoni bilan bir xil).
        echo self::sheet_qator('kirdichiqdi', '/local/targetzenit/kirdi_chiqdi.php',
            get_string('kc_title', 'local_targetzenit'), 0, $faol === 'kirdichiqdi');
        if (!self::oquvchimi()) {
            echo self::sheet_qator('oylik', '/local/targetzenit/oylik.php',
                get_string('mypayroll', 'local_targetzenit'), 0, $faol === 'oylik');
        }

        // Til qatori (profilga yoziladi — boshla() dagi mantiq bilan bir xil).
        $tillar = get_string_manager()->get_list_of_translations();
        $joriy = current_language();
        $til = '';
        foreach (['uz', 'ru', 'en'] as $t) {
            if (!isset($tillar[$t])) {
                continue;
            }
            $til .= html_writer::link(new moodle_url($PAGE->url, ['lang' => $t]), strtoupper($t),
                ['class' => 'tz-sheet-til' . (strpos($joriy, $t) === 0 ? ' tz-on' : '')]);
        }
        if ($til !== '') {
            echo html_writer::div($til, 'tz-sheet-langrow');
        }
        echo html_writer::end_div();   // sheet
        echo html_writer::end_div();   // sheetwrap
    }

    /**
     * Qobiq boshи: Moodle header (embedded, yalang'och) + top-bar + tablar.
     *
     * @param string $faol qaysi tab yoqib ko'rsatiladi (tablar() kaliti)
     */
    public static function boshla(string $faol): void {
        global $DB, $OUTPUT, $PAGE, $USER;

        // TIL TANLOVI DOIMIY BO'LADI (2026-12-02 topilmasi): top-bar'dagi
        // UZ/RU/EN tugmasi Moodle'da faqat SESSIYA tilini almashtiradi
        // (?lang=), profil (user.lang) esa o'zgarmay qolardi — isbot:
        // prodda 425 akkauntning hammasi 'en' edi. AI dars tahlili esa tilni
        // aynan PROFILDAN o'qiydi (ai::tahlil_tili, cron'da sessiya yo'q).
        // Natija: o'qituvchi interfeysni o'zbekchada ko'rib, tahlilni
        // inglizcha olardi. Endi tanlov profilga ham yoziladi:
        // UI tili = profil tili = AI tahlil tili, keyingi kirishda ham qoladi.
        $tanlangan = optional_param('lang', '', PARAM_LANG);
        if ($tanlangan !== '' && isloggedin() && !isguestuser()
                && $tanlangan !== (string) $USER->lang
                && get_string_manager()->translation_exists($tanlangan)) {
            $DB->set_field('user', 'lang', $tanlangan, ['id' => $USER->id]);
            $USER->lang = $tanlangan;
        }

        // ROL ALMASHTIRISH (ikki rolli xodim): ?rejim=oqituvchi|koordinator.
        // Tanlov profilga yoziladi va odam o'sha rejimning bosh sahifasiga
        // o'tadi — joriy sahifa yangi menyuda bo'lmasligi mumkin.
        $yangirejim = optional_param('rejim', '', PARAM_ALPHA);
        if (in_array($yangirejim, ['oqituvchi', 'koordinator'], true)
                && self::ikkirolmi()) {
            set_user_preference('local_targetzenit_rejim', $yangirejim);
            redirect(new moodle_url($yangirejim === 'koordinator'
                ? '/local/targetzenit/imtihonlar.php'
                : '/local/targetzenit/bosh.php'));
        }

        // YANGI DIZAYN (sozlama yoqilgan va sahifa tayyor bo'lsa).
        if (yangi::yoqilgan($faol)) {
            yangi::chiz($faol, self::tablar());
            return;
        }

        $PAGE->add_body_class('tz-shell');
        // Mobil qobiq skripti (sheet, kun-chiplari, muloqot) — header'dan OLDIN.
        $PAGE->requires->js(new moodle_url('/local/targetzenit/js/mobil.js'));
        echo $OUTPUT->header();

        // ------- Yashil top-bar (maket .top)
        // Logotip havolasi — rolga mos bosh sahifa (o'quvchi/ota-ona/psixolog/o'qituvchi).
        if (self::oquvchimi() || \local_targetzenit\ota::otami()) {
            $bosh = new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'bugun']);
        } else if (has_capability('local/targetzenit:psixolog', \context_system::instance())) {
            $bosh = new moodle_url('/local/targetzenit/psixolog.php', ['view' => 'bugun']);
        } else if (self::rejim() === 'koordinator') {
            // Koordinator rejimining bosh sahifasi — imtihonlar ro'yxati.
            $bosh = new moodle_url('/local/targetzenit/imtihonlar.php');
        } else {
            $bosh = new moodle_url('/local/targetzenit/bosh.php');
        }
        $chiqish = new moodle_url('/login/logout.php', ['sesskey' => sesskey()]);
        $ism = trim((string) $USER->firstname . ' ' . (string) $USER->lastname);
        $bosh_harflar = \core_text::strtoupper(
            \core_text::substr((string) $USER->firstname, 0, 1)
            . \core_text::substr((string) $USER->lastname, 0, 1));

        echo html_writer::start_div('tz-top');
        // OQ logotip (pix/logo_oq.png) — to'q ko'k panel uchun maxsus variant:
        // harflar oq, belgilar qizil, fon shaffof. To'liq rangli nusxa
        // (pix/logo.png) oq qog'ozdagi hisobot varag'ida ishlatiladi.
        echo html_writer::link($bosh,
            html_writer::empty_tag('img', [
                'src' => $OUTPUT->image_url('logo_oq', 'local_targetzenit')->out(false),
                'alt' => 'Target International School', 'class' => 'tz-top-logo',
            ])
            . html_writer::tag('small',
                get_string('shell_sub', 'local_targetzenit'),
                ['class' => 'tz-top-brandtxt']),
            ['class' => 'tz-top-brand']);
        echo html_writer::tag('span', '', ['class' => 'tz-top-sp']);
        echo html_writer::tag('span',
            userdate(time(), '%A, %d-%B %Y'), ['class' => 'tz-top-date']);

        // Til almashtirgich (UZ/RU/EN) — Moodle sessiya tilini ?lang= bilan
        // almashtiradi; faqat o'rnatilgan til paketlari ko'rsatiladi.
        $tillar = get_string_manager()->get_list_of_translations();
        $joriy = current_language();
        echo html_writer::start_tag('span', ['class' => 'tz-top-lang']);
        foreach (['uz', 'ru', 'en'] as $t) {
            if (!isset($tillar[$t])) {
                continue;
            }
            echo html_writer::link(
                new moodle_url($PAGE->url, ['lang' => $t]),
                strtoupper($t),
                ['class' => 'tz-top-lang-btn'
                    . (strpos($joriy, $t) === 0 ? ' tz-on' : '')]);
        }
        echo html_writer::end_tag('span');
        echo html_writer::tag('span', s($bosh_harflar), ['class' => 'tz-top-avatar']);
        if (self::ikkirolmi()) {
            // IKKI ROLLI XODIM: ism bosilganda rol tanlovi ochiladi —
            // «O'qituvchi» yoki «Imtihonlarga mas'ul» (2026-12-24 talabi).
            $joriy = self::rejim();
            $band = function(string $rejim, string $satr, string $belgi)
                    use ($PAGE, $joriy): string {
                return html_writer::link(
                    new moodle_url($PAGE->url, ['rejim' => $rejim]),
                    $belgi . ' ' . get_string($satr, 'local_targetzenit')
                    . ($joriy === $rejim ? ' ✓' : ''),
                    ['class' => 'tz-rol-item' . ($joriy === $rejim ? ' tz-on' : '')]);
            };
            echo html_writer::tag('details',
                html_writer::tag('summary',
                    html_writer::tag('span', s($ism))
                    . html_writer::tag('small',
                        get_string($joriy === 'koordinator'
                            ? 'rol_koordinator' : 'rol_oqituvchi',
                            'local_targetzenit') . ' ▾',
                        ['class' => 'tz-rol-sub']))
                . html_writer::div(
                    $band('koordinator', 'rol_koordinator', '📋')
                    . $band('oqituvchi', 'rol_oqituvchi', '👩‍🏫'),
                    'tz-rol-list'),
                ['class' => 'tz-rol']);
        } else {
            echo html_writer::tag('span', s($ism), ['class' => 'tz-top-name']);
        }
        echo html_writer::link($chiqish,
            get_string('logout'), ['class' => 'tz-top-exit']);
        echo html_writer::end_div();

        // ------- Tab-navigatsiya (maket nav)
        $tabs = self::tablar();
        echo html_writer::start_tag('nav', ['class' => 'tz-nav']);
        foreach ($tabs as $kalit => $tab) {
            $satr = $tab[0];
            $url = $tab[1];
            // Ixtiyoriy 3-element — qizil son belgisi (masalan vazifalar soni).
            $belgi = (isset($tab[2]) && (int) $tab[2] > 0)
                ? html_writer::tag('span', (int) $tab[2], [
                    'style' => 'background:#b91c1c;color:#fff;border-radius:10px;'
                        . 'padding:0 6px;font-size:10px;font-weight:700;margin-left:5px']) : '';
            echo html_writer::link(new moodle_url($url),
                get_string($satr, 'local_targetzenit') . $belgi,
                ['class' => 'tz-nav-tab' . ($kalit === $faol ? ' tz-on' : '')]);
        }
        // O'ngda — kirdi-chiqdi va oylik (maketdagi shaxsiy burchak).
        // Kirdi-chiqdi HAMMAGA ko'rinadi (foydalanuvchi talabi, 2026-11-28).
        echo html_writer::tag('span', '', ['class' => 'tz-top-sp']);
        echo html_writer::link(
            new moodle_url('/local/targetzenit/kirdi_chiqdi.php'),
            get_string('kc_title', 'local_targetzenit'),
            ['class' => 'tz-nav-tab' . ($faol === 'kirdichiqdi' ? ' tz-on' : '')]);
        echo html_writer::link(new moodle_url('/local/targetzenit/oylik.php'),
            get_string('mypayroll', 'local_targetzenit'),
            ['class' => 'tz-nav-tab' . ($faol === 'oylik' ? ' tz-on' : '')]);
        echo html_writer::end_tag('nav');

        // ------- Telefon qatlami: pastki navigatsiya + «Yana» paneli.
        self::mobil_qobiq($tabs, $faol);

        echo html_writer::start_tag('main', ['class' => 'tz-main']);
    }

    /** Qobiq oxiri. */
    public static function tugat(): void {
        global $OUTPUT;
        echo html_writer::end_tag('main');
        echo $OUTPUT->footer();
    }

    /** Rolga mos bosh sahifa (top-bar logotipi havolasi). */
    public static function bosh_url(): moodle_url {
        $ctx = \context_system::instance();
        if (self::oquvchimi() || \local_targetzenit\ota::otami()) {
            return new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'bugun']);
        }
        if (has_capability('local/targetzenit:psixolog', $ctx)) {
            return new moodle_url('/local/targetzenit/psixolog.php', ['view' => 'bugun']);
        }
        if (has_capability('local/targetzenit:viewteachers', $ctx)) {
            return new moodle_url('/local/targetzenit/direktor.php', ['view' => 'darslar']);
        }
        if (self::rejim() === 'koordinator') {
            // Imtihonlarga mas'ul (koordinator rejimi) — boshi imtihonlar ro'yxati.
            return new moodle_url('/local/targetzenit/imtihonlar.php');
        }
        return new moodle_url('/local/targetzenit/bosh.php');
    }

    /**
     * Yashil top-bar (logo + sana + til almashtirgich + foydalanuvchi) — TABLARSIZ.
     * `$OUTPUT->header()` CHAQIRILGANDAN keyin ishlatiladi (chaqiruvchi beradi).
     * Direktor qobig'i (shell) ham shuni ishlatadi — dizayn bitta.
     */
    public static function topbar(): void {
        global $OUTPUT, $PAGE, $USER;

        $chiqish = new moodle_url('/login/logout.php', ['sesskey' => sesskey()]);
        $ism = trim((string) $USER->firstname . ' ' . (string) $USER->lastname);
        $bosh_harflar = \core_text::strtoupper(
            \core_text::substr((string) $USER->firstname, 0, 1)
            . \core_text::substr((string) $USER->lastname, 0, 1));

        echo html_writer::start_div('tz-top');
        echo html_writer::link(self::bosh_url(),
            html_writer::empty_tag('img', [
                'src' => $OUTPUT->image_url('logo_oq', 'local_targetzenit')->out(false),
                'alt' => 'Target International School', 'class' => 'tz-top-logo',
            ])
            . html_writer::tag('small', get_string('shell_sub', 'local_targetzenit'),
                ['class' => 'tz-top-brandtxt']),
            ['class' => 'tz-top-brand']);
        echo html_writer::tag('span', '', ['class' => 'tz-top-sp']);
        echo html_writer::tag('span', userdate(time(), '%A, %d-%B %Y'), ['class' => 'tz-top-date']);

        $tillar = get_string_manager()->get_list_of_translations();
        $joriy = current_language();
        echo html_writer::start_tag('span', ['class' => 'tz-top-lang']);
        foreach (['uz', 'ru', 'en'] as $t) {
            if (!isset($tillar[$t])) {
                continue;
            }
            echo html_writer::link(new moodle_url($PAGE->url, ['lang' => $t]), strtoupper($t),
                ['class' => 'tz-top-lang-btn' . (strpos($joriy, $t) === 0 ? ' tz-on' : '')]);
        }
        echo html_writer::end_tag('span');
        echo html_writer::tag('span', s($bosh_harflar), ['class' => 'tz-top-avatar']);
        echo html_writer::tag('span', s($ism), ['class' => 'tz-top-name']);
        echo html_writer::link($chiqish, get_string('logout'), ['class' => 'tz-top-exit']);
        echo html_writer::end_div();
    }

    /**
     * Gorizontal tab-navigatsiya. $tabs = [kalit => [matn, moodle_url, son?]].
     * $right — o'ngga qo'yiladigan tayyor HTML (ixtiyoriy shaxsiy havolalar).
     */
    public static function navbar(array $tabs, string $active, string $right = ''): void {
        echo html_writer::start_tag('nav', ['class' => 'tz-nav']);
        foreach ($tabs as $kalit => $tab) {
            $belgi = (isset($tab[2]) && (int) $tab[2] > 0)
                ? html_writer::tag('span', (int) $tab[2], [
                    'style' => 'background:#b91c1c;color:#fff;border-radius:10px;'
                        . 'padding:0 6px;font-size:10px;font-weight:700;margin-left:5px']) : '';
            echo html_writer::link($tab[1], $tab[0] . $belgi,
                ['class' => 'tz-nav-tab' . ((string) $kalit === $active ? ' tz-on' : '')]);
        }
        if ($right !== '') {
            echo html_writer::tag('span', '', ['class' => 'tz-top-sp']);
            echo $right;
        }
        echo html_writer::end_tag('nav');
    }
}
