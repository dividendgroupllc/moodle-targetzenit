<?php
// DIREKTOR PANELI QOBIG'I — yon panel + asosiy ustun.
//
// NEGA ALOHIDA SINF: qobiq to'rtta sahifada bir xil (darslar, reyting,
// yozuvlar, tutorlar). Har birida nusxalansa, menyuga yangi band qo'shilganda
// uchtasida esdan chiqadi va foydalanuvchi sahifadan sahifaga o'tganda
// navigatsiya o'zgarib turadi.
//
// `embedded` LAYOUT bilan ishlaydi: Moodle sarlavhasi, navigatsiyasi va
// drawer'lari chizilmaydi, maket butun `<body>` ni egallaydi. Shuning uchun
// Moodle'ga qaytish havolasini O'ZIMIZ beramiz — aks holda foydalanuvchi
// sahifada qamalib qoladi.

namespace local_targetzenit\output;

defined('MOODLE_INTERNAL') || die();

class shell {

    /**
     * Sahifani `embedded` rejimiga qo'yadi. `$OUTPUT->header()` dan OLDIN
     * chaqirilishi shart.
     */
    public static function setup(\moodle_page $page, string $title): void {
        $page->set_pagelayout('embedded');
        $page->set_title($title);
        $page->set_heading('');
        // YANGI DIZAYN (2026-12-09): direktor paneli ham maket qobig'ida —
        // yashil top-bar + gorizontal tablar. `tz-shell` Moodle chrome'ini
        // yashiradi va fonni beradi (maket::boshla bilan bir xil).
        $page->requires->css('/local/targetzenit/styles.css');
        // Telefon qatlami skripti («Yana» sheet) — maket::boshla bilan bir xil.
        $page->requires->js(new \moodle_url('/local/targetzenit/js/mobil.js'));
        $page->add_body_class('tz-shell');
        // YANGI DIZAYN (o'qituvchi): uslublar shu yerda ulanadi, ramka — start_menu/plain_start da.
        if (yangi::ustoz_yoqilgan()) {
            yangi::tayyorla('');
            ob_start([yangi::class, 'tozala']);
        }
    }

    /** dir_menu() ni tekis tablarga aylantiradi (mobil_qobiq uchun). */
    public static function dir_tabs(): array {
        $tabs = [];
        foreach (self::dir_menu() as $guruh) {
            foreach ($guruh['items'] ?? [] as [$kod, $nom, $url]) {
                $tabs[$kod] = [$nom, $url];
            }
        }
        return $tabs;
    }

    /**
     * Yon panel + asosiy ustunni ochadi — DIREKTOR menyusi bilan.
     *
     * @param string $active qaysi band faol: darslar|reyting|yozuvlar|tutorlar
     * @param string $title sarlavha (direktor panelida — salomlashuv)
     * @param string $sub sarlavha ostidagi izoh
     * @param string $tools o'ng tomondagi vositalar (tayyor HTML)
     */
    public static function start(string $active, string $title,
                                  string $sub = '', string $tools = ''): void {
        self::start_menu($active, $title, $sub, $tools, self::dir_menu());
    }

    /**
     * Xuddi shu qobiq, lekin menyu CHAQIRUVCHIDAN keladi.
     *
     * NEGA KERAK: o'qituvchi paneli ham shu qobiqda ishlaydi (to'liq ekran,
     * ekranga moslashgan maket allaqachon shu yerda), lekin unga direktor
     * menyusini ko'rsatib bo'lmaydi — o'sha sahifalar `viewteachers` /
     * `viewanalysis` talab qiladi va havolalar boshi berk yo'l bo'lardi.
     *
     * @param array $menu [['lab' => string|null, 'items' => [[kod, nom, moodle_url], ...]], ...]
     */
    public static function start_menu(string $active, string $title, string $sub,
                                        string $tools, array $menu): void {
        // Guruhli menyuni tekis tablarga aylantiramiz (maket gorizontal navi).
        // Nomlar allaqachon get_string bilan yechilган — navbar ularni to'g'ridan
        // chizadi.
        $tabs = [];
        foreach ($menu as $guruh) {
            foreach ($guruh['items'] ?? [] as [$kod, $nom, $url]) {
                $tabs[$kod] = [$nom, $url];
            }
        }

        if (yangi::ustoz_yoqilgan()) {
            yangi::shell_qobiq($active, $tabs);   // <main> shu yerda ochiladi
        } else {
            maket::topbar();
            maket::navbar($tabs, $active);
            // Telefon qatlami: pastki navigatsiya + «Yana» (maket bilan bir xil).
            // Nomlar bu yerda allaqachon yechilgan — $tayyor = true.
            maket::mobil_qobiq($tabs, $active, true);

            echo \html_writer::start_tag('main', ['class' => 'tz-main']);
        }

        // Sahifa sarlavhasi: salom + izoh + vositalar (qidiruv formasi) — eski
        // tz-dir-top o'rniga maket ichidagi header blok.
        echo \html_writer::start_div('tz-dir-head');
        echo \html_writer::div(
            \html_writer::tag('h2', $title, ['class' => 'tzp-h1'])
            . ($sub !== '' ? \html_writer::div($sub, 'tzp-sub') : ''));
        if ($tools !== '') {
            echo \html_writer::div($tools, 'tz-dir-tools');
        }
        echo \html_writer::end_div();
    }

    /** Direktor/zavuch menyusi. */
    public static function dir_menu(): array {
        $ctx = \context_system::instance();
        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $u = fn(string $fayl, array $p = []) =>
            new \moodle_url('/local/targetzenit/' . $fayl, $p);

        $asosiy = [
            ['bosh', $t('rah_panel'), $u('rahbar.php')],
            ['darslar', $t('dir_navlessons'), $u('direktor.php', ['view' => 'darslar'])],
            ['reyting', $t('dir_navranks'), $u('direktor.php', ['view' => 'reyting'])],
            ['murojaat', $t('mur_nav'), $u('murojaat.php')],
            // E'lonlar va Muloqot — rahbariyatning kundalik aloqa quroli
            // (2026-12-11: direktor menyusida yo'q edi, topolmasdi).
            ['elon', $t('elon_nav'), $u('elon.php')],
            ['muloqot', $t('chat_nav'), $u('muloqot.php')],
            ['yozuvlar', $t('recordings'), $u('yozuvlar.php')],
            ['sharhlar', $t('sh_navall'), $u('sharhlar.php')],
            ['hisobot', $t('hr_nav'), $u('hisobot.php', ['hammasi' => 1])],
        ];
        // "Mening darslarim" — FAQAT haqiqatan dars o'tadigan rahbarga
        // (masalan, dars beruvchi zavuch). Dars o'tmaydigan direktor uchun
        // bu havola labirint edi (2026-12-11 shikoyati).
        global $USER;
        if (\local_targetzenit\teacher::has_any((int) $USER->id)) {
            $asosiy[] = ['oqituvchi', $t('oq_mypanel'), $u('oqituvchi.php')];
        }
        $asosiy = array_merge($asosiy, [
            ['topshiriq', $t('tp_nav'), $u('topshiriqlar.php')],
            ['ishlarim', $t('ii_nav'), $u('ishlarim.php')],
        ]);
        $boshqaruv = [
            ['tutornazorat', $t('tn_panel'), $u('tutor_nazorat.php')],
            // Yo'qlama sahifasining O'ZI — zavuch ham tutor kabi yo'qlama
            // qiladi (2026-12-16), shuning uchun havola menyuda turadi.
            ['tutorpanel', $t('tut_panel'), $u('tutor.php')],
            ['tutorlar', $t('dir_tutors'), $u('tutorlar.php')],
            // Detention jurnali — darsdan keyin qoldirilganlar.
            ['detention', $t('det_nav'), $u('detentionlar.php')],
            ['jadval', $t('timetable'), $u('index.php')],
            // Turniket: kun paneli (kim kelgan/ketgan) + tahlil dashbordi.
            // Yuqori menyuda Boost ularni "More" ichiga yashirishi mumkin —
            // direktorning kundalik joyi shu yon menyu (2026-12-10 shikoyati).
            ['tkun', $t('kk_title'), $u('kirdi_chiqdi_kun.php')],
            ['ttahlil', $t('kt_title'), $u('turniket_tahlil.php')],
            // Psixologiya statistikasi — FAQAT SONLAR (suhbat matni emas,
            // u faqat psixologga — PSIXOLOG_ARXITEKTURA.md 4).
            ['psixstat', $t('psix_nav_stat'), $u('psixolog.php', ['view' => 'stat'])],
            // Chat uchrashuvlari nazorati (ota-ona↔o'qituvchi kelishuvlari).
            ['uchrashuvlar', $t('uchr_panel'), $u('uchrashuvlar.php')],
        ];
        if (has_capability('moodle/site:config', $ctx)) {
            $boshqaruv[] = ['sozlama', $t('dir_navsettings'),
                new \moodle_url('/admin/settings.php', ['section' => 'local_targetzenit'])];
        }

        return [
            ['lab' => $t('dir_navmain'), 'items' => $asosiy],
            ['lab' => $t('dir_navmanage'), 'items' => $boshqaruv],
        ];
    }

    /**
     * MUROJAAT menyusi.
     *
     * NEGA ALOHIDA: CEO direktor paneliga kira olmaydi (`viewteachers`
     * unda yo'q), ya'ni `dir_menu()` ni ko'rsatish unga boshi berk
     * havolalar beradi. Direktor va zavuchga esa to'liq menyu kerak —
     * ular murojaatdan darslarga o'tib turadi.
     *
     * Qaysi holatda bo'lmasin, yon panelda saytga qaytish havolasi va
     * chiqish tugmasi turadi — `start_menu()` ularni o'zi chizadi.
     */
    public static function mur_menu(): array {
        $ctx = \context_system::instance();
        if (has_capability('local/targetzenit:viewteachers', $ctx)) {
            return self::dir_menu();
        }

        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $u = fn(string $fayl) => new \moodle_url('/local/targetzenit/' . $fayl);

        if (\local_targetzenit\ish::hammasi_mumkin((int) $GLOBALS['USER']->id)) {
            return self::rahbar_lite_menu();
        }
        return [[
            'lab' => $t('dir_navmain'),
            'items' => [
                ['murojaat', $t('mur_nav'), $u('murojaat.php')],
                ['elon', $t('elon_nav'), $u('elon.php')],
                ['muloqot', $t('chat_nav'), $u('muloqot.php')],
            ],
        ]];
    }

    /**
     * ISHLARIM menyusi: rahbariyatga to'liq direktor menyusi, oddiy xodimga
     * o'z sahifalari (mur_menu bilan bir xil sabab — boshi berk havola
     * bo'lmasin).
     */
    public static function ish_menu(): array {
        global $USER;
        $ctx = \context_system::instance();
        if (has_capability('local/targetzenit:viewteachers', $ctx)) {
            return self::dir_menu();
        }
        // CEO kabi rahbar (viewteachers'siz): o'qituvchi menyusi unga boshi
        // berk edi (2026-12-11: "CEO'ga hech narsa ko'rinmayapti").
        if (\local_targetzenit\ish::hammasi_mumkin((int) $USER->id)) {
            return self::rahbar_lite_menu();
        }
        return self::oq_menu((int) $USER->id, true);
    }

    /**
     * RAHBAR-LITE menyu — viewteachers bo'lmagan rahbariyat (CEO) uchun:
     * ishi, e'lonlari, chati, uchrashuvlari, murojaatlari bir joyda.
     */
    public static function rahbar_lite_menu(): array {
        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $u = fn(string $fayl, array $p = []) =>
            new \moodle_url('/local/targetzenit/' . $fayl, $p);
        return [[
            'lab' => $t('dir_navmain'),
            'items' => [
                ['bosh', $t('rah_panel'), $u('rahbar.php')],
                ['murojaat', $t('mur_nav'), $u('murojaat.php')],
                ['elon', $t('elon_nav'), $u('elon.php')],
                ['muloqot', $t('chat_nav'), $u('muloqot.php')],
                ['ishlarim', $t('ii_nav'), $u('ishlarim.php')],
                ['xavotirlar', $t('xv_panel'), $u('xavotirlar.php')],
                ['uchrashuvlar', $t('uchr_panel'), $u('uchrashuvlar.php')],
                ['tutornazorat', $t('tn_panel'), $u('tutor_nazorat.php')],
                ['majburiyat', $t('maj_panel'), $u('majburiyatlar.php')],
                ['jadval', $t('timetable'), $u('index.php')],
            ],
        ]];
    }

    /**
     * O'QITUVCHI menyusi.
     *
     * Faqat shu odam ochishi mumkin bo'lgan sahifalar. Maktab bo'limi esa
     * ruxsati borlarga (direktor o'z kartasini ochganda yo'l yo'qolmasligi
     * kerak) — ruxsati yo'q odamga u umuman chizilmaydi.
     *
     * @param int $userid kartasi ko'rilayotgan odam (o'zi bo'lmasa havolada saqlanadi)
     * @param bool $ozim o'z kartasimi
     */
    public static function oq_menu(int $userid, bool $ozim): array {
        $ctx = \context_system::instance();
        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $qosh = $ozim ? [] : ['userid' => $userid];
        $u = fn(string $fayl, array $p = []) =>
            new \moodle_url('/local/targetzenit/' . $fayl, $p);

        $mening = [
            ['hisob', $t('oq_tab_sum'), $u('oqituvchi.php', ['view' => 'hisob'] + $qosh)],
            ['yozuvlar', $t('recordings'), $u('oqituvchi.php', ['view' => 'yozuvlar'] + $qosh)],
        ];
        if ($ozim) {
            // Boshqa odamning kartasida bu havolalar O'ZIMIZGA olib borardi —
            // chalg'ituvchi, shuning uchun faqat o'z kartasida.
            $mening[] = ['jadval', $t('timetable'), $u('index.php')];
            // «O'quvchilar sharhi» — OYLIKDAN OLDIN (foydalanuvchi talabi
            // 2026-11-06): oylik oyda bir ochiladi, sharh esa o'quv ishining
            // qismi va menyuda dars narsalari yonida turishi kerak.
            $mening[] = ['sharh', $t('sh_nav'), $u('sharh.php')];
            // OTA-ONA HISOBOTI — faqat SINF RAHBARIGA (yoki ruxsati borga).
            // Majlis varag'ini butun sinf bo'yicha u chop etadi; fan
            // o'qituvchisiga havola boshi berk yo'l bo'lardi, shuning
            // uchun shart `hisobot::guruh_mumkinmi()` bilan bir xil.
            if (\local_targetzenit\hisobot::tutormi((int) $userid)) {
                $mening[] = ['hisobot', $t('hr_nav'),
                    $u('hisobot.php', ['hammasi' => 1])];
            }
            // Topshiriqlar — faqat baholaydigan kursi bor o'qituvchiga.
            // Aks holda havola bo'sh sahifaga olib borardi (sahifa o'zi
            // ham shu shartni tekshiradi).
            if (\local_targetzenit\topshiriq::mening_kurslarim((int) $userid)) {
                $mening[] = ['topshiriq', $t('tp_nav'), $u('topshiriqlar.php')];
            }
            if (\local_targetzenit\payroll::has_any((int) $userid)) {
                $mening[] = ['oylik', $t('mypayroll'), $u('oylik.php')];
            }
            // Ichki CRM inbox'i — har xodimga (o'quvchi portalda ko'radi).
            $mening[] = ['ishlarim', $t('ii_nav'), $u('ishlarim.php')];
        }

        $menu = [['lab' => $t('oq_navmine'), 'items' => $mening]];

        if (has_capability('local/targetzenit:viewteachers', $ctx)) {
            $menu[] = ['lab' => $t('oq_navschool'), 'items' => [
                ['darslar', $t('dir_navlessons'), $u('direktor.php', ['view' => 'darslar'])],
                ['reyting', $t('dir_navranks'), $u('direktor.php', ['view' => 'reyting'])],
            ]];
        }
        return $menu;
    }

    /**
     * O'QUV KOORDINATORI menyusi (baholash paneli).
     *
     * Direktor menyusidan ALOHIDA: koordinatorda `viewteachers` yo'q, ya'ni
     * direktor sahifalariga havola unda boshi berk yo'l bo'lardi (o'qituvchi
     * menyusi bilan bir xil sabab).
     */
    public static function bh_menu(): array {
        $ctx = \context_system::instance();
        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $u = fn(string $fayl, array $p = []) =>
            new \moodle_url('/local/targetzenit/' . $fayl, $p);

        // Baholash sahifasi fan o'qituvchisiga ham ochiq (o'z guruhlari),
        // lekin YARATISH faqat koordinatorda — aks holda menyu o'qituvchini
        // ruxsati yo'q formaga olib borardi.
        $asosiy = [
            ['royxat', $t('bh_navall'), $u('baholash.php', ['view' => 'royxat'])],
        ];
        if (has_capability('local/targetzenit:manageexams', $ctx)) {
            $asosiy[] = ['yangi', $t('bh_new'), $u('baholash.php', ['view' => 'yangi'])];
        }
        // Moodle topshiriqlari (mod_assign/mod_quiz) — summativ baholashdan
        // ALOHIDA tizim, lekin ikkisini bir odam yuritadi.
        $asosiy[] = ['topshiriq', $t('tp_nav'), $u('topshiriqlar.php')];
        $asosiy[] = ['hisobot', $t('hr_nav'), $u('hisobot.php', ['hammasi' => 1])];
        $boshqa = [
            ['jadval', $t('timetable'), $u('index.php')],
        ];
        // Koordinator maktab tahlilini ham ko'rsa — havola chiqadi. Ruxsati
        // yo'q bo'lsa band umuman chizilmaydi.
        if (has_capability('local/targetzenit:viewteachers', $ctx)) {
            $boshqa[] = ['reyting', $t('dir_navranks'),
                $u('direktor.php', ['view' => 'reyting'])];
        }

        return [
            ['lab' => $t('bh_nav'), 'items' => $asosiy],
            ['lab' => $t('oq_navschool'), 'items' => $boshqa],
        ];
    }

    /**
     * PSIXOLOG menyusi.
     *
     * Direktor menyusidan ALOHIDA (koordinator bilan bir xil sabab): psixologda
     * `viewteachers` yo'q. Rahbariyatga esa (psixolog ruxsatisiz) faqat
     * STATISTIKA bandi chiziladi — suhbat/case sahifalari unga ochilmaydi
     * (maxfiylik qarori) va havola boshi berk yo'l bo'lardi.
     */
    public static function psix_menu(): array {
        $ctx = \context_system::instance();
        $t = fn(string $k) => get_string($k, 'local_targetzenit');
        $u = fn(array $p = []) =>
            new \moodle_url('/local/targetzenit/psixolog.php', $p);

        if (!has_capability('local/targetzenit:psixolog', $ctx)) {
            // Rahbariyat: faqat statistika.
            $menu = [[
                'lab' => $t('psix_nav'),
                'items' => [['stat', $t('psix_nav_stat'), $u(['view' => 'stat'])]],
            ]];
            if (has_capability('local/targetzenit:viewteachers', $ctx)) {
                $menu[] = ['lab' => $t('oq_navschool'), 'items' => [
                    ['darslar', $t('dir_navlessons'),
                        new \moodle_url('/local/targetzenit/direktor.php', ['view' => 'darslar'])],
                ]];
            }
            return $menu;
        }

        $asosiy = [
            ['oquvchilar', $t('psix_nav_people'), $u(['view' => 'oquvchilar'])],
            ['suhbatlar', $t('psix_nav_talks'), $u(['view' => 'suhbatlar'])],
            ['caselar', $t('psix_nav_cases'), $u(['view' => 'caselar'])],
            ['testlar', $t('psix_nav_tests'), $u(['view' => 'testlar'])],
            ['stat', $t('psix_nav_stat'), $u(['view' => 'stat'])],
        ];
        $boshqa = [
            ['jadval', $t('timetable'),
                new \moodle_url('/local/targetzenit/index.php')],
        ];
        return [
            ['lab' => $t('psix_nav'), 'items' => $asosiy],
            ['lab' => $t('oq_navschool'), 'items' => $boshqa],
        ];
    }

    protected static function item(string $active, string $kod, string $nom,
                                    \moodle_url $url): void {
        echo \html_writer::link($url, $nom,
            ['class' => 'tz-dir-navitem' . ($active === $kod ? ' tz-on' : '')]);
    }

    /**
     * YON PANELSIZ qobiq — xodimning o'z sahifalari uchun (oylik va h.k.).
     *
     * NEGA ALOHIDA: direktor paneli navigatsiyasi bu yerda ortiqcha —
     * o'qituvchi u sahifalarga kira olmaydi. Lekin kenglik va ko'rinish
     * bir xil bo'lishi kerak, shuning uchun `embedded` layout va o'sha
     * token qatlami ishlatiladi. Moodle navigatsiyasi yo'qligi uchun
     * qaytish havolasi shu yerda beriladi.
     */
    public static function plain_start(string $title, string $sub = '',
                                        string $tools = '', string $active = ''): void {
        // Tablarsiz — lekin o'sha yashil top-bar (maket) va header blok.
        $yangimi = yangi::ustoz_yoqilgan();
        if ($yangimi) {
            yangi::shell_qobiq('', []);           // <main> shu yerda ochiladi
        } else {
            maket::topbar();
        }
        // $active berilgan bo'lsa (direktor sahifasi: tkun/ttahlil) va odamda
        // direktor ruxsati bo'lsa — telefonda pastki navigatsiya chiziladi,
        // aks holda (oylik, shaxsiy kirdi-chiqdi) sahifa navsiz qoladi.
        if ($active !== '' && has_capability('local/targetzenit:viewteachers',
                \context_system::instance())) {
            maket::mobil_qobiq(self::dir_tabs(), $active, true);
        }
        if (!$yangimi) {
            echo \html_writer::start_tag('main', ['class' => 'tz-main']);
        }
        echo \html_writer::start_div('tz-dir-head');
        echo \html_writer::div(
            \html_writer::tag('h2', $title, ['class' => 'tzp-h1'])
            . ($sub !== '' ? \html_writer::div($sub, 'tzp-sub') : ''));
        if ($tools !== '') {
            echo \html_writer::div($tools, 'tz-dir-tools');
        }
        echo \html_writer::end_div();
    }

    /** Yon panelsiz qobiqni yopadi. */
    public static function plain_end(): void {
        echo \html_writer::end_tag('main');
    }

    /** Asosiy ustun va qobiqni yopadi. */
    public static function end(): void {
        echo \html_writer::end_tag('main');
    }
}
