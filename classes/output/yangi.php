<?php
// YANGI DIZAYN — «Bugun» sahifasi (o'quvchi va ota-ona).
//
// Sozlama: local_targetzenit/yangi_dizayn (standart holatda O'CHIQ).
// O'chiq bo'lsa hech narsa o'zgarmaydi: eski maket qobig'i ishlaydi.
// Dizayn fayllari — yangi/ papkasida (dizayn.css, dizayn.js, tema.js).

namespace local_targetzenit\output;

use html_writer;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

class yangi extends maket {

    /** Yangi dizayndagi sahifalar. Yangi sahifa tayyor bo'lsa shu yerga qo'shiladi. */
    const SAHIFALAR = ['bugun', 'jadval', 'baho', 'davomat', 'tolov', 'vaz', 'ishlar', 'imt',
        'olimp', 'elon', 'sharhlarim', 'murojaatim', 'muloqot', 'kirdi_chiqdi', 'darsim', 'ish'];

    /** «Katta» (jiddiyroq) uslub yoqilgan sahifalar: yangi/katta.css. Ro'yxat bo'sh bo'lsa uslub o'chadi. */
    const KATTA = [];

    /** O'quvchi sahifalarida to'yingan ranglar (body.tz-rang). false — sokin ko'rinish qaytadi. */
    const RANGLI = true;

    /**
     * Fan => rang raqami (0..13, dizayn.css dagi --c1/--c2). Bitta fan hamma
     * sahifada bir xil rangda. Ro'yxat bitta o'quvchining fanlari imkon qadar
     * har xil rangda bo'ladigan qilib tuzilgan.
     */
    const FAN_RANGLARI = [
        'IT' => 0, 'CHOICE' => 0, 'EXTRA' => 0, 'GEO' => 0, 'IT CLUB' => 0, 'CHEMISTRY' => 0,
        'ENGLISH' => 1, 'HIST.W' => 1, 'HISTORY' => 1,
        'P.E / GYM' => 2, 'HIST.U' => 2, 'MUSIC' => 2,
        'SCIENCE' => 3, 'BUS' => 3,
        'RUS' => 4,
        'UZBEK' => 5, 'MOR EDU' => 5,
        'MATH' => 6,
        'PHYSICS' => 7, 'CHESS' => 7,
        'CHINESE' => 8, 'ECO' => 8, 'MENTAL.M' => 8,
        'FINANCE' => 9,
        'BIO' => 10, 'BIOLOGY' => 10, 'ROBOTICS' => 10,
        'G PRES' => 11,
        'AI' => 12, 'ART' => 12,
        'PER DEV' => 13, 'HOMEWORK' => 13,
    ];

    /** Menyu guruhlari: satr kaliti => bandlar (tablar() kalitlari). */
    const GURUHLAR = [
        'yd_g_oqish' => ['bugun', 'jadval', 'baho', 'vaz', 'imt', 'olimp'],
        'yd_g_maktab' => ['davomat', 'kirdichiqdi', 'elon', 'ishlar'],
        'yd_g_aloqa' => ['muloqot', 'sharh', 'murojaat'],
        'yd_g_moliya' => ['tolov'],
    ];

    /**
     * Sahifa nomi (body.page-*). Portal bo'limlarida — bo'lim kaliti, alohida
     * fayllarda — fayl nomi: darsim.php ham «bugun» tabini yoqadi, lekin
     * uning ko'rinishi boshqa.
     */
    public static function sahifa(string $faol): string {
        $fayl = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
        return $fayl === 'oquvchi_portal' ? $faol : $fayl;
    }

    /** Familiya maydoni boshida qolib ketgan «qizi / o'g'li». */
    const QOSHIMCHA = '/^(qizi|o.?g.?li|қизи|ўғли)(?:\s+|$)/iu';

    /** Shu sahifa yangi dizaynda chiziladimi? */
    public static function yoqilgan(string $faol): bool {
        return self::ustoz_yoqilgan() || (in_array(self::sahifa($faol), self::SAHIFALAR, true)
            && !empty(get_config('local_targetzenit', 'yangi_dizayn'))
            && (self::oquvchimi() || \local_targetzenit\ota::otami()));
    }

    /**
     * Faqat o'z ismi. Bazada `firstname` ga otasining ismi ham yozilgan bo'lishi
     * mumkin («Nodira Karim») — salomlashuvda qizga o'g'il bolaning ismi
     * aytilib qolmasligi uchun birinchi so'z olinadi.
     */
    public static function oz_ismi(?string $firstname): string {
        $sozlar = preg_split('/\s+/u', trim((string) $firstname), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return $sozlar[0] ?? '';
    }

    /**
     * Salomlashuv uchun hurmatli ism: «Nodira Karim qizi», «Ali Vali o'g'li».
     *
     * Otasining ismi `firstname` ning davomida yoki `middlename` da bo'ladi.
     * «qizi / o'g'li» faqat ANIQ ma'lum bo'lsa qo'shiladi; jins noma'lum bo'lsa
     * faqat o'z ismi chiqadi (qizga «o'g'li» deb yozib qo'ymaslik uchun).
     * Kattalarga (o'qituvchi, ota-ona) qo'shimcha qo'shilmaydi.
     */
    public static function salom_ismi(\stdClass $u, bool $bola, ?string $jins = null): string {
        $ism = self::oz_ismi($u->firstname ?? '');
        $ota = trim(\core_text::substr(trim((string) ($u->firstname ?? '')), \core_text::strlen($ism)));
        if ($ota === '') {
            $ota = trim((string) ($u->middlename ?? ''));
        }
        if ($ism === '' || $ota === '') {
            return $ism;
        }
        // Frappe'dan kelgan yozuv: firstname «Nodira Karim», lastname «qizi Aliyeva».
        if (preg_match(self::QOSHIMCHA, trim((string) ($u->lastname ?? '')), $m)
                && !preg_match('/\s(qizi|o.?g.?li|қизи|ўғли)$/iu', $ota)) {
            return $ism . ' ' . $ota . ' ' . $m[1];
        }
        // To'liq yozilgan: «… qizi», «… o'g'li», «…ovich», «…ovna».
        if (preg_match('/(\s(qizi|o.?g.?li|қизи|ўғли)|(ov|ev|yev)(ich|na)|(ов|ев)(ич|на))$/iu', $ota)) {
            return $ism . ' ' . $ota;
        }
        $jins = $jins ?? self::jinsi($u);
        if (!$bola || $jins === '') {
            return $ism;
        }
        $kirill = (bool) preg_match('/\p{Cyrillic}/u', $ota);
        $qosh = $jins === 'q' ? ($kirill ? 'қизи' : 'qizi') : ($kirill ? 'ўғли' : "o'g'li");
        return $ism . ' ' . $ota . ' ' . $qosh;
    }

    /**
     * Jins: 'q' (qiz), 'o' (o'g'il) yoki '' (noma'lum).
     * Manba: `jins` nomli profil maydoni; u bo'lmasa — familiyaning ayolcha shakli (-ova/-eva).
     * Erkakcha familiyadan (-ov/-ev) xulosa QILINMAYDI: qizlarda ham uchraydi.
     */
    protected static function jinsi(\stdClass $u): string {
        global $DB;
        $qiymat = (string) $DB->get_field_sql('SELECT d.data FROM {user_info_data} d
            JOIN {user_info_field} f ON f.id = d.fieldid
            WHERE f.shortname = :n AND d.userid = :u', ['n' => 'jins', 'u' => (int) ($u->id ?? 0)], IGNORE_MULTIPLE);
        $qiymat = \core_text::strtolower(trim($qiymat));
        if (preg_match('/^(q|qiz|ayol|f|female|ж|жен|женский)$/u', $qiymat)) {
            return 'q';
        }
        if (preg_match('/^(o.?g.?il|erkak|m|male|м|муж|мужской)$/u', $qiymat)) {
            return 'o';
        }
        return preg_match('/(ova|eva|ова|ева)$/iu', trim((string) ($u->lastname ?? ''))) ? 'q' : '';
    }

    /** Bitta satr (qisqa yozish uchun). */
    protected static function s(string $kalit): string {
        return get_string($kalit, 'local_targetzenit');
    }

    /** Skriptlar uchun matnlar — foydalanuvchi tilida. */
    protected static function matnlar(): array {
        $m = [];
        foreach (['kun', 'soat', 'daq', 'hozir', 'tugashiga', 'birinchi', 'keyingi', 'keyin',
                'bugunhammasi', 'tugadi', 'yoq', 'dam', 'qoldi', 'tatilgacha', 'tatil', 'yangiyil'] as $k) {
            $m[$k] = self::s('yd_' . $k);
        }
        $m['fanlar'] = self::FAN_RANGLARI;
        $m['profil'] = [
            'open' => self::s('yd_p_menyu'),
            'role' => self::s(self::ustozmi() ? 'yd_p_ustoz'
                : (\local_targetzenit\ota::otami() ? 'yd_p_ota' : 'yd_p_oquvchi')),
            'theme' => self::s('yd_p_mavzu'), 'light' => self::s('yd_p_yorug'),
            'dark' => self::s('yd_p_qorongi'), 'auto' => self::s('yd_p_avto'),
            'lang' => get_string('language'), 'exit' => get_string('logout'),
        ];
        return $m;
    }

    /** Guruhlangan bandlar: [guruh nomi => [kalit => [matn, url, son]]]. */
    protected static function guruhla(array $tablar): array {
        $band = [];
        foreach ($tablar as $k => $tab) {
            $band[$k] = [$k === 'bugun' ? self::s('yd_bugun') : self::s($tab[0]),
                new moodle_url($tab[1]), (int) ($tab[2] ?? 0)];
        }
        $band['kirdichiqdi'] = [self::s('kc_title'),
            new moodle_url('/local/targetzenit/kirdi_chiqdi.php'), 0];
        if (self::ustozmi()) {
            $band['oylik'] = [self::s('mypayroll'), new moodle_url('/local/targetzenit/oylik.php'), 0];
        }
        $natija = [];
        foreach ((self::ustozmi() ? self::USTOZ_GURUHLAR : self::GURUHLAR) as $nom => $kalitlar) {
            foreach ($kalitlar as $k) {
                if (isset($band[$k])) {
                    $natija[$nom][$k] = $band[$k];
                    unset($band[$k]);
                }
            }
        }
        // Guruhi belgilanmagan yangi band yo'qolib qolmasin.
        foreach ($band as $k => $b) {
            $natija['yd_g_maktab'][$k] = $b;
        }
        return $natija;
    }

    /** Menyu havolasi: ikonka + matn + son. */
    protected static function havola(string $k, array $b, string $klass, bool $faol): string {
        $attr = ['class' => $klass . ($faol ? ' tz-on' : '')];
        if ($faol) {
            $attr['aria-current'] = 'page';
        }
        return html_writer::link($b[1], self::ikonka($k)
            . html_writer::tag('span', $b[0])
            . ($b[2] > 0 ? html_writer::tag('em', (string) $b[2], ['class' => 'tz-mbadge']) : ''), $attr);
    }

    /** Qobiq boshi (maket::boshla o'rniga). */
    public static function chiz(string $faol, array $tablar): void {
        global $OUTPUT;
        self::tayyorla($faol);
        // Boost va eski styles.css bu yerda kerak emas: dizayn o'z uslubi bilan keladi.
        echo self::tozala($OUTPUT->header());
        self::qobiq($faol, $tablar);
    }

    /** Ramka: yuqori panel, yon menyu, pastki navigatsiya. <main> ni ochadi. */
    public static function qobiq(string $faol, array $tablar): void {
        global $PAGE, $USER;
        $yol = '/local/targetzenit/yangi/';

        echo html_writer::tag('script',
            json_encode(self::matnlar(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
            ['type' => 'application/json', 'id' => 'tz-yangi-matn']);

        $bosh = self::bosh_url();
        $familiya = preg_replace(self::QOSHIMCHA, '', trim((string) $USER->lastname));
        $ism = trim(self::oz_ismi($USER->firstname) . ' ' . $familiya);
        $harflar = \core_text::strtoupper(\core_text::substr((string) $USER->firstname, 0, 1)
            . \core_text::substr($familiya, 0, 1));
        $portal = self::s(self::ustozmi() ? 'yd_ustoz_portal'
            : (\local_targetzenit\ota::otami() ? 'yd_ota_portal' : 'oq_portal'));
        $logo = html_writer::empty_tag('img', [
            'src' => (new moodle_url($yol . 'logo_oq.png'))->out(false),
            'alt' => 'Target International School', 'class' => 'tz-top-logo']);

        // ------- Yuqori panel.
        $tillar = get_string_manager()->get_list_of_translations();
        $joriy = current_language();
        $til = '';
        $tilsheet = '';
        foreach (['uz', 'ru', 'en'] as $t) {
            if (!isset($tillar[$t])) {
                continue;
            }
            $on = strpos($joriy, $t) === 0 ? ' tz-on' : '';
            $turl = new moodle_url($PAGE->url, ['lang' => $t]);
            $til .= html_writer::link($turl, strtoupper($t), ['class' => 'tz-top-lang-btn' . $on]);
            $tilsheet .= html_writer::link($turl, strtoupper($t), ['class' => 'tz-sheet-til' . $on]);
        }
        $chiqish = new moodle_url('/login/logout.php', ['sesskey' => sesskey()]);
        echo html_writer::tag('header',
            html_writer::link($bosh, $logo . html_writer::tag('small', $portal), ['class' => 'tz-top-brand'])
            . html_writer::tag('span', userdate(time(), '%A, %d-%B %Y'), ['class' => 'tz-top-date'])
            . html_writer::tag('span', '', ['class' => 'tz-top-sp'])
            . html_writer::tag('span', $til, ['class' => 'tz-top-lang'])
            . html_writer::tag('span', s($harflar), ['class' => 'tz-top-avatar', 'aria-hidden' => 'true'])
            . html_writer::tag('span', s($ism), ['class' => 'tz-top-name'])
            . html_writer::link($chiqish, get_string('logout'), ['class' => 'tz-top-exit']),
            ['class' => 'tz-top']);

        // ------- Yon menyu (kompyuter) va «Yana» paneli (telefon): bir xil guruhlar.
        $guruhlar = self::guruhla($tablar);
        $yon = html_writer::link($bosh, $logo . html_writer::tag('small', $portal), ['class' => 'side-brand']);
        $sheet = '';
        foreach ($guruhlar as $nom => $bandlar) {
            $a = $b = '';
            foreach ($bandlar as $k => $band) {
                $a .= self::havola($k, $band, 'tz-nav-tab', $k === $faol);
                $b .= self::havola($k, $band, 'tz-sheet-item', $k === $faol);
            }
            $sarlavha = html_writer::tag('p', self::s($nom));
            $yon .= html_writer::div($sarlavha . $a, 'nav-group');
            $sheet .= html_writer::div($sarlavha . html_writer::div($b, 'sheet-grid'), 'nav-group');
        }
        echo html_writer::tag('nav', $yon, ['class' => 'tz-nav', 'aria-label' => self::s('yd_menyu')]);

        // ------- Pastki navigatsiya.
        $hammasi = array_merge(...array_values($guruhlar));
        $bnav = self::bnav_kalitlar($tablar);
        $past = '';
        foreach ($bnav as $k) {
            $past .= self::havola($k, $hammasi[$k], 'tz-bnav-item', $k === $faol);
        }
        $past .= html_writer::tag('button',
            self::svg('<circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>', true)
            . html_writer::tag('span', self::s('mob_yana')),
            ['class' => 'tz-bnav-item' . (in_array($faol, $bnav, true) ? '' : ' tz-on'), 'type' => 'button',
             'id' => 'tz-bnav-yana', 'aria-expanded' => 'false', 'aria-controls' => 'tz-sheetwrap']);
        echo html_writer::tag('nav', $past, ['class' => 'tz-bnav', 'aria-label' => self::s('yd_menyu')]);

        echo html_writer::div(
            html_writer::div('', 'tz-mdim', ['data-tz-yop' => '1'])
            . html_writer::div(
                html_writer::div('', 'tz-sheet-grab')
                . html_writer::div(html_writer::tag('span', s($harflar), ['class' => 'tz-sheet-av'])
                    . html_writer::tag('b', s($ism)), 'tz-sheet-usr')
                . $sheet
                . html_writer::div($tilsheet, 'tz-sheet-langrow'),
                'tz-sheet', ['role' => 'dialog', 'aria-modal' => 'true', 'aria-label' => self::s('mob_yana')]),
            'tz-sheetwrap', ['id' => 'tz-sheetwrap', 'hidden' => 'hidden']);

        echo html_writer::start_tag('main', ['class' => 'tz-main']);
    }

    /** Hafta darslaridagi o'qituvchilar: [userid => ism]. */
    public static function oqituvchilar(array $hafta): array {
        global $DB;
        $ids = array_unique(array_filter(array_map(fn($s) => (int) ($s->teacheruserid ?? 0), $hafta)));
        if (!$ids) {
            return [];
        }
        $nomlar = implode(', ', \core_user\fields::get_name_fields());
        return array_map(fn($u) => fullname($u),
            $DB->get_records_list('user', 'id', $ids, '', 'id, ' . $nomlar));
    }

    /** Jadval katagidagi dars: fan, o'qituvchi, xona (karta — dizayn.js). */
    public static function jadval_dars(moodle_url $url, \stdClass $sl, array $ismlar): string {
        $fan = format_string($sl->subjectname);
        $ism = $ismlar[(int) ($sl->teacheruserid ?? 0)] ?? '';
        $xona = trim((string) $sl->room);
        return html_writer::link($url,
            html_writer::tag('b', $fan, ['class' => 'tz-dl-subj'])
            . ($ism !== '' ? html_writer::tag('small', s($ism), ['class' => 'tz-dl-teacher']) : '')
            . ($xona !== '' ? html_writer::tag('small', s($xona),
                ['class' => 'tz-dl-room', 'data-room' => $xona]) : ''),
            ['title' => implode(' · ', [$fan, $ism, $xona])]);
    }

    /** O'qituvchi portalining yangi dizayndagi fayllari => menyudagi band. */
    const USTOZ = [
        'bosh' => 'bosh', 'index' => 'jadval', 'dars' => 'jadval', 'jurnal' => 'jurnal',
        'oqituvchi' => 'darslarim', 'reja' => 'darslarim', 'topshiriqlar' => 'darslarim',
        'baholash' => 'darslarim', 'dars_tahlil' => 'darslarim', 'sharh' => 'darslarim',
        'oquvchi360' => 's360', 'xavotir_yoz' => 's360', 'detentionlar' => 'detention',
        'elon' => 'elon', 'muloqot' => 'muloqot', 'ishlarim' => 'ishlarim', 'ish' => 'ishlarim',
        'ish_yangi' => 'ishlarim', 'kirdi_chiqdi' => 'kirdichiqdi', 'oylik' => 'oylik',
        'imtihonlar' => 'imtihon', 'imtihon_yangi' => 'imtihon', 'imtihon_baho' => 'imtihon',
        'imtihon_savol' => 'imtihon', 'imtihon_paper' => 'imtihon', 'imtihon_en_yangi' => 'imtihon',
        'imtihon_en_kuzat' => 'imtihon', 'imtihon_en_essay' => 'imtihon',
    ];

    const USTOZ_GURUHLAR = [
        'yd_g_dars' => ['bosh', 'jadval', 'darslarim', 'jurnal', 'imtihon'],
        'yd_g_oquvchilar' => ['s360', 'detention', 'tutor'],
        'yd_g_maktab' => ['elon', 'ishlarim', 'kirdichiqdi', 'oylik'],
        'yd_g_aloqa' => ['muloqot'],
    ];

    /** Joriy odam oddiy O'QITUVCHI portalidami (direktor, psixolog, koordinator emas)? */
    public static function ustozmi(): bool {
        global $USER;
        static $natija = null;
        if ($natija === null) {
            $ctx = \context_system::instance();
            $natija = isloggedin() && !is_siteadmin() && self::rejim() !== 'koordinator'
                && !has_capability('local/targetzenit:viewteachers', $ctx)
                && !has_capability('local/targetzenit:psixolog', $ctx)
                && \local_targetzenit\teacher::has_any((int) $USER->id);
        }
        return $natija;
    }

    /** Shu fayl o'qituvchiga yangi dizaynda chiziladimi? */
    public static function ustoz_yoqilgan(): bool {
        return isset(self::USTOZ[self::sahifa('')])
            && !empty(get_config('local_targetzenit', 'yangi_dizayn')) && self::ustozmi();
    }

    /**
     * Boost va eski styles.css havolalarini olib tashlaydi. O'qituvchi sahifalarida
     * Boost alohida qatlamda (ustoz.css ichida) yuklanadi.
     */
    public static function tozala(string $html): string {
        return preg_replace(
            '#<link[^>]+href="[^"]*(?:/theme/styles(?:_debug)?\.php|/local/targetzenit/styles\.css)[^"]*"[^>]*>#',
            '', $html) ?? $html;
    }

    /** Uslub va skriptlar. Header'dan OLDIN chaqiriladi. */
    public static function tayyorla(string $faol): void {
        global $PAGE;
        $yol = '/local/targetzenit/yangi/';
        $ustoz = self::ustoz_yoqilgan();
        $PAGE->add_body_class('tz-shell');
        $PAGE->add_body_class($ustoz ? 'page-t-' . self::sahifa($faol) : 'page-' . self::sahifa($faol));
        if (!$ustoz && self::RANGLI) {
            $PAGE->add_body_class('tz-rang');
        }
        $PAGE->requires->css($yol . ($ustoz ? 'ustoz.css' : 'dizayn.css'));
        if (!$ustoz && in_array(self::sahifa($faol), self::KATTA, true)) {
            $PAGE->add_body_class('tz-katta');
            $PAGE->requires->css($yol . 'katta.css');
        }
        $PAGE->requires->js(new moodle_url($yol . 'tema.js'), true);
        $PAGE->requires->js(new moodle_url('/local/targetzenit/js/mobil.js'));
        $PAGE->requires->js(new moodle_url($yol . 'dizayn.js'));
    }

    /**
     * Edulytics qobig'i (shell) uchun: ramka + ichki tablar.
     * Asosiy menyuda bo'lmagan bandlar sahifa tepasida sub-tab bo'lib chiqadi.
     */
    public static function shell_qobiq(string $active, array $tabs): void {
        $asosiy = self::tablar();
        self::qobiq(self::USTOZ[self::sahifa('')], $asosiy);
        $bor = array_map(fn($t) => (new moodle_url($t[1]))->out(false), $asosiy);
        $bor[] = (new moodle_url('/local/targetzenit/oylik.php'))->out(false);
        $sub = '';
        $soni = 0;
        foreach ($tabs as $kod => [$nom, $url]) {
            $u = $url instanceof moodle_url ? $url : new moodle_url($url);
            if ($kod !== $active && in_array($u->out(false), $bor, true)) {
                continue;
            }
            $sub .= html_writer::link($u, $nom, ['class' => 'tz-subtab' . ($kod === $active ? ' tz-on' : '')]);
            $soni++;
        }
        if ($soni > 1) {
            echo html_writer::div($sub, 'tz-subnav');
        }
    }

    /** Sana foydalanuvchi tilida: «12-yanvar». Tushlik vaqti — mintaqa kunni siljitmasin. */
    protected static function sana(string $ymd): string {
        // U+2011 — uzilmas defis: sana ikki qatorga bo'linmasin.
        return str_replace('-', "\u{2011}", userdate(strtotime($ymd . ' 12:00'), '%d-%B'));
    }

    /**
     * Shu kuni maktab dam oladimi? Manba — maktab kalendari (choraklar va bayramlar).
     *
     * @return array|null null — o'quv kuni; aks holda nom (sarlavha), oraliq, qaytish
     */
    public static function dam_sababi(string $kun, string $year): ?array {
        global $DB;
        static $kesh = [];
        if (!isset($kesh[$year])) {
            $kesh[$year] = array_values($DB->get_records('local_targetzenit_calendar',
                ['academicyear' => $year], 'startdate ASC'));
        }
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
        $choraklar = [];
        foreach ($kesh[$year] as $r) {
            if ($r->entrytype === 'holiday' && $kun >= $r->startdate
                    && $kun <= max((string) $r->enddate, (string) $r->startdate)) {
                return ['nom' => format_string($r->name), 'oraliq' => '', 'qaytish' => $t('yd_d_bayram')];
            }
            if ($r->entrytype === 'term') {
                $choraklar[] = $r;
            }
        }
        $oldingi = null;
        foreach ($choraklar as $ch) {
            if ($kun < $ch->startdate) {
                // Choraklar orasi (yoki o'quv yili hali boshlanmagan).
                $boshi = $oldingi ? date('Y-m-d', strtotime($oldingi->enddate . ' +1 day')) : '';
                $oxiri = date('Y-m-d', strtotime($ch->startdate . ' -1 day'));
                return [
                    'nom' => $t('yd_d_tatil'),
                    'oraliq' => $boshi !== '' ? self::sana($boshi) . ' – ' . self::sana($oxiri) : '',
                    'qaytish' => $t('yd_d_qaytish', self::sana($ch->startdate)),
                ];
            }
            if ($kun <= $ch->enddate) {
                return (int) date('N', strtotime($kun)) >= 6
                    ? ['nom' => $t('yd_d_dam'), 'oraliq' => '', 'qaytish' => ''] : null;
            }
            $oldingi = $ch;
        }
        return $choraklar ? ['nom' => $t('yd_d_yozgi'), 'oraliq' => '', 'qaytish' => ''] : null;
    }

    /** Dam kuni bloki: nishon belgisi, sarlavha, sanalar. */
    protected static function dam_blok(array $dam): string {
        return html_writer::div(
            html_writer::tag('b', $dam['nom'])
            . ($dam['oraliq'] !== '' ? html_writer::tag('span', $dam['oraliq']) : '')
            . ($dam['qaytish'] !== '' ? html_writer::tag('small', $dam['qaytish']) : ''), 'tz-dam');
    }

    /** Fan nomi: «6 A(full) — MATH» dan faqat «MATH». */
    protected static function fan_nomi(string $toliq): string {
        $qism = preg_split('/\s+—\s+/u', trim($toliq)) ?: [];
        return (string) (end($qism) ?: $toliq);
    }

    /** Fan rangi: ro'yxatdan, yangi fan bo'lsa — nomidan hisoblanadi (dizayn.js da ham shunday). */
    protected static function fan_rangi(string $fan): int {
        $fan = mb_strtoupper(trim(html_entity_decode($fan)));
        if (isset(self::FAN_RANGLARI[$fan])) {
            return self::FAN_RANGLARI[$fan];
        }
        $h = 0;
        foreach (mb_str_split($fan) as $b) {
            $h = ($h * 33 + mb_ord($b)) % 9973;
        }
        return $h % 14;
    }

    /** «Baholarim» yuqorisi: ko'rinish, chorak va grafik — bitta qatorda. */
    public static function baho_panel(array $choraklar, int $tanlangan, string $rejim): string {
        $url = fn(array $p) => new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'baho'] + $p);
        $tab = $ch = '';
        foreach (['fan' => 'oq_baho_fan_rejim', 'kun' => 'oq_baho_kun_rejim'] as $k => $nom) {
            $tab .= html_writer::link($url(['term' => $tanlangan, 'rejim' => $k]), self::s($nom),
                ['class' => 'tz-vtab' . ($rejim === $k ? ' tz-on' : '')] + ($rejim === $k ? ['aria-current' => 'page'] : []));
        }
        foreach ($choraklar as $i => $c) {
            // «2026-2027 (2-chorak)» → «2-chorak».
            $nom = preg_match('/\(([^)]+)\)/u', $c->name, $m) ? $m[1] : $c->name;
            $nom = preg_match('/^(\d)-chorak$/iu', trim($nom), $m)
                ? get_string('yd_b_chorak', 'local_targetzenit', $m[1]) : $nom;
            $ch .= html_writer::link($url(['term' => $i, 'rejim' => $rejim]), s($nom),
                ['class' => 'tz-dir-chip' . ($i === $tanlangan ? ' tz-on' : ''), 'title' => $c->name]
                + ($i === $tanlangan ? ['aria-current' => 'true'] : []));
        }
        return html_writer::div(
            html_writer::div($tab, 'tz-bh-tab')
            . html_writer::div($ch, 'tz-bh-chorak')
            . html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'imt'], 'tzm-chart'),
                self::s('yd_b_grafik'), ['class' => 'tzp-btn tz-bh-grafik']), 'tz-bh-panel');
    }

    /** Baho belgisi rangi: 4–5 yaxshi, 3 o'rta, 2 past. */
    protected static function baho_sinf(int $b): string {
        return $b >= 4 ? 'ok' : ($b >= 3 ? 'mid' : 'low');
    }

    /** «Baholarim»: umumiy natija va har fan uchun halqa (bosilsa — barcha baholar). */
    public static function baholar(int $uid, string $year, ?\stdClass $chorak): string {
        global $DB;
        $t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
        $fanlar = $chorak
            ? \local_targetzenit\student_view::grades($uid, $chorak->startdate, $chorak->enddate) : [];
        if (!$fanlar) {
            return self::dam_blok(['nom' => $t('yd_b_yoq'), 'oraliq' => '', 'qaytish' => $t('yd_b_yoqizoh')]);
        }
        $vazn = \local_targetzenit\exam::vaznlar();
        $idn = $DB->get_records_list('course', 'id', array_keys($fanlar), '', 'id, idnumber');
        $summ = [];
        foreach (\local_targetzenit\exam::for_student($uid, $year, (string) $chorak->name) as $r) {
            if ($r->score !== null) {
                $summ[(string) $r->courseidnumber][] = $r;
            }
        }
        $son = fn($x) => rtrim(rtrim(number_format((float) $x, 1, '.', ''), '0'), '.');
        $belgi = fn(int $b) => html_writer::tag('span', (string) $b, ['class' => 'tz-g tz-g-' . self::baho_sinf($b)]);

        $kartalar = '';
        $chorakbaho = [];
        $davjami = $davbor = 0;
        foreach ($fanlar as $cid => $v) {
            $ts = \local_targetzenit\exam::term_score($uid, (int) $cid, $year, (string) $chorak->name);
            $fan = self::fan_nomi(format_string($v['course']->fullname ?? ''));
            $d = $v['davomat'];
            $bor = $d['jami'] - $d['absent'] - $d['excused'];
            $davjami += $d['jami'];
            $davbor += $bor;
            if ($ts->baho !== null) {
                $chorakbaho[] = (int) $ts->baho;
            }

            // Barcha baholar: kundalik, uy vazifa va summativ — yangisi tepada.
            $tarix = [];
            foreach ($v['items'] as $it) {
                foreach (['grade' => 'oq_tur_fb', 'hwgrade' => 'mg_homework'] as $maydon => $tur) {
                    $b = $it->$maydon ?? null;
                    if ($b === null || $b === '' || ($maydon === 'hwgrade' && (int) $b <= 0)) {
                        continue;
                    }
                    $tarix[] = ['t' => strtotime($it->lessondate), 'tur' => $t($tur),
                        'mavzu' => (string) $it->topic, 'ball' => '', 'baho' => (int) $b];
                }
            }
            foreach ($summ[(string) ($idn[$cid]->idnumber ?? '')] ?? [] as $r) {
                $foiz = $r->maxscore > 0 ? $r->score / $r->maxscore * 100 : 0;
                $tarix[] = ['t' => strtotime((string) $r->sana), 'tur' => (string) $r->turi,
                    'mavzu' => (string) $r->name, 'ball' => $son($r->score) . ' / ' . $son($r->maxscore),
                    'baho' => $foiz >= 86 ? 5 : ($foiz >= 66 ? 4 : ($foiz >= 30 ? 3 : 2))];
            }
            usort($tarix, fn($a, $b) => $b['t'] <=> $a['t']);

            $qismlar = '';
            foreach (['fb' => 'yd_b_kundalik', 'bsb' => 'yd_b_summativ', 'chsb' => 'yd_b_chorakishi'] as $k => $nom) {
                $bormi = $ts->$k !== null;
                $foiz = $bormi && $vazn[$k] > 0 ? round($ts->$k / $vazn[$k] * 100) : 0;
                $qismlar .= html_writer::div(
                    html_writer::tag('small', $t($nom))
                    . html_writer::tag('b', $bormi ? $son($ts->$k) . html_writer::tag('i', ' / ' . $son($vazn[$k]))
                        : html_writer::tag('i', $t('yd_b_haliyoq')))
                    . html_writer::tag('span', '', ['class' => 'tz-bf-chiziq', 'style' => '--p:' . $foiz . '%']),
                    'tz-bf-qism' . ($bormi ? '' : ' is-yoq'));
            }
            $oxirgi = '';
            foreach (array_slice($tarix, 0, 5) as $x) {
                $oxirgi .= $belgi($x['baho']);
            }
            $royxat = '';
            foreach ($tarix as $x) {
                $royxat .= html_writer::tag('li',
                    html_writer::tag('time', userdate($x['t'], '%d.%m'))
                    . html_writer::tag('span', html_writer::tag('b', $x['mavzu'] !== '' ? format_string($x['mavzu']) : s($x['tur']),
                        ['title' => shorten_text(strip_tags($x['mavzu']), 300)])
                        . html_writer::tag('small', s($x['tur']) . ($x['ball'] !== '' ? ' · ' . $x['ball'] : '')))
                    . $belgi($x['baho']));
            }
            // Halqa ball bo'yicha to'ladi; ball bo'lmasa — baho bo'yicha.
            $toldi = $ts->total !== null ? (float) $ts->total : ($ts->baho !== null ? $ts->baho / 5 * 100 : 0);
            $kartalar .= html_writer::tag('details',
                html_writer::tag('summary',
                    html_writer::div(html_writer::tag('b', $ts->baho !== null ? (string) (int) $ts->baho : '–'),
                        'tz-bf-halqa', ['style' => '--p:' . round(max(0, min(100, $toldi))) . '%',
                            'title' => $t('oq_col_chorak')])
                    . html_writer::div(html_writer::tag('b', $fan)
                        . html_writer::tag('small', $ts->total !== null ? $t('yd_b_ball', $son($ts->total)) : $t('yd_b_haliyoq'))
                        . html_writer::tag('small', $t('yd_b_soni', count($tarix))
                            . ($d['jami'] ? ' · ' . $t('mg_attendance') . ' ' . round($bor / $d['jami'] * 100) . '%' : '')),
                        'tz-bf-nom')
                    . html_writer::div($oxirgi, 'tz-bf-oxirgi')
                    . html_writer::tag('span', $t('yd_b_hammasi'), ['class' => 'tz-bf-och']))
                . html_writer::div($qismlar, 'tz-bf-qismlar')
                . ($royxat !== '' ? html_writer::tag('ul', $royxat, ['class' => 'tz-bf-royxat'])
                    : html_writer::div($t('mg_nograde'), 'tz-bf-bosh')),
                ['class' => 'tzp-card tz-bf', 'data-tzm-c' => self::fan_rangi($fan)]);
        }

        // Umumiy natija: o'rtacha chorak bahosi, baholar taqsimoti, davomat.
        $ort = $chorakbaho ? array_sum($chorakbaho) / count($chorakbaho) : null;
        $soni = array_count_values($chorakbaho);
        $taqsim = '';
        foreach ([5, 4, 3, 2] as $b) {
            $n = $soni[$b] ?? 0;
            $taqsim .= html_writer::tag('li', $belgi($b)
                . html_writer::tag('span', '', ['class' => 'tz-bf-chiziq tz-g-' . self::baho_sinf($b),
                    'style' => '--p:' . ($chorakbaho ? round($n / count($chorakbaho) * 100) : 0) . '%'])
                . html_writer::tag('b', (string) $n));
        }
        $natija = $ort === null ? '' : $t($ort >= 4.5 ? 'yd_b_alo' : ($ort >= 3.5 ? 'yd_b_yaxshi' : 'yd_b_oldinda'));
        $umumiy = html_writer::tag('aside',
            html_writer::div(html_writer::tag('small', $t('yd_b_ortacha'))
                . html_writer::tag('strong', $ort !== null ? number_format($ort, 1, '.', '') : '–')
                . ($natija !== '' ? html_writer::tag('em', $natija, $ort >= 3.5 ? [] : ['class' => 'is-sokin']) : ''), 'tz-bu-ort')
            . html_writer::tag('ul', $taqsim, ['class' => 'tz-bu-taqsim', 'aria-label' => $t('yd_b_taqsim')])
            . html_writer::div(html_writer::tag('span', $t('yd_b_fanlar', count($fanlar)))
                . ($davjami ? html_writer::tag('span', $t('mg_attendance') . ' '
                    . html_writer::tag('b', round($davbor / $davjami * 100) . '%')) : ''), 'tz-bu-dav'),
            ['class' => 'tz-bu']);
        $qanday = html_writer::tag('details', html_writer::tag('summary', $t('yd_b_qanday'))
            . html_writer::tag('p', $t('yd_b_izoh', (object) array_map($son, $vazn))), ['class' => 'tz-bu-qanday']);
        return html_writer::div($umumiy . html_writer::div($kartalar, 'tz-bf-grid'), 'tz-bu-bet') . $qanday;
    }

    /**
     * Jadvalda tanlangan kun (?sana=YYYY-MM-DD). Noto'g'ri qiymat — bugun;
     * o'quv yilidan tashqaridagi sana yilning chetiga tortiladi.
     */
    public static function tanlangan_kun(array $choraklar): string {
        $bugun = date('Y-m-d');
        $sana = optional_param('sana', '', PARAM_RAW_TRIMMED);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $sana, $m)
                || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $bugun;
        }
        [$min, $max] = self::yil_chegarasi($choraklar);
        return $min === '' ? $sana : max($min, min($max, $sana));
    }

    /** O'quv yilining birinchi va oxirgi kuni (bugun ham ichida). */
    protected static function yil_chegarasi(array $choraklar): array {
        if (!$choraklar) {
            return ['', ''];
        }
        $bugun = date('Y-m-d');
        return [min($bugun, ...array_column($choraklar, 'startdate')),
            max($bugun, ...array_column($choraklar, 'enddate'))];
    }

    /** Sana filtri: oldingi/keyingi hafta, kalendar va «Bugun». */
    public static function hafta_filtri(string $kun, string $monday, array $choraklar): string {
        [$min, $max] = self::yil_chegarasi($choraklar);
        $url = fn(array $p = []) => new moodle_url('/local/targetzenit/oquvchi_portal.php', ['view' => 'jadval'] + $p);
        $siljit = fn(string $qadam) => date('Y-m-d', strtotime($monday . ' ' . $qadam));
        $strelka = function (string $sana, bool $bormi, string $nom, string $belgi) use ($url): string {
            $attr = ['class' => 'tz-hf-ok', 'aria-label' => self::s($nom), 'title' => self::s($nom)];
            return $bormi ? html_writer::link($url(['sana' => $sana]), $belgi, $attr)
                : html_writer::tag('span', $belgi, ['class' => 'tz-hf-ok is-off', 'aria-hidden' => 'true']);
        };
        $joriy = $monday === date('Y-m-d', strtotime('-' . ((int) date('N') - 1) . ' days'));
        $maydon = ['type' => 'date', 'name' => 'sana', 'value' => $kun, 'aria-label' => self::s('yd_j_sana'),
            'onchange' => 'this.form.submit()'];
        if ($min !== '') {
            $maydon += ['min' => $min, 'max' => $max];
        }
        return html_writer::div(
            html_writer::div(
                $strelka($siljit('-7 days'), $min === '' || $siljit('-1 day') >= $min, 'yd_j_oldingi', '‹')
                . html_writer::tag('b', self::sana($monday) . ' – ' . self::sana($siljit('+4 days')))
                . $strelka($siljit('+7 days'), $max === '' || $siljit('+7 days') <= $max, 'yd_j_keyingi', '›'),
                'tz-hf-hafta')
            . html_writer::tag('form',
                html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view', 'value' => 'jadval'])
                . html_writer::empty_tag('input', $maydon)
                . html_writer::tag('noscript', html_writer::tag('button', 'OK', ['class' => 'tzp-btn'])),
                ['method' => 'get', 'action' => $url()->out_omit_querystring(), 'class' => 'tz-hf-forma'])
            . ($joriy && $kun === date('Y-m-d') ? ''
                : html_writer::link($url(), self::s('yd_j_bugun'), ['class' => 'tzp-btn tz-hf-bugun'])),
            'tz-hf');
    }

    /**
     * Hafta jadvali. Setka HAR DOIM bir xil: dushanba–juma va barcha dars
     * soatlari joyida turadi; dars yo'q kunlarda ustun o'rniga sababi yoziladi.
     */
    public static function jadval(int $uid, string $year, string $monday, array $hafta,
            array $detkun, \Closure $detsatr, string $tanlangan = ''): string {
        $kunsana = fn(int $d) => date('Y-m-d', strtotime($monday . ' +' . ($d - 1) . ' days'));
        $ismlar = self::oqituvchilar($hafta);
        $bugun = date('Y-m-d');

        // Dars soatlari yaqin haftalardan olinadi — ta'til haftasida ham qatorlar joyida.
        $soat = [];
        $kunlar = [1, 2, 3, 4, 5];
        $yaqin = \local_targetzenit\student_view::hafta($uid, $year,
            date('Y-m-d', strtotime($monday . ' -28 days')), date('Y-m-d', strtotime($monday . ' +34 days')));
        foreach (array_merge($hafta, $yaqin) as $sl) {
            if (empty($soat[(int) $sl->lessonno])) {
                $soat[(int) $sl->lessonno] = (string) $sl->starttime;
            }
            if ((int) $sl->dayno === 6) {
                $kunlar[5] = 6;
            }
        }
        if (!$soat) {
            return html_writer::div(self::s('oq_no_jadval'), 'tz-dir-none');
        }
        ksort($soat);

        $grid = [];
        foreach ($hafta as $sl) {
            $grid[(int) $sl->dayno][(int) $sl->lessonno][] = $sl;
        }
        // Darssiz kunlar: sababi kalendardan, bo'lmasa — «dars yo'q».
        $dam = [];
        foreach ($kunlar as $d) {
            if (empty($grid[$d])) {
                $dam[$d] = self::dam_sababi($kunsana($d), $year)
                    ?? ['nom' => self::s('yd_yoq'), 'oraliq' => '', 'qaytish' => ''];
            }
        }
        $url = fn($sl, int $l) => new moodle_url('/local/targetzenit/darsim.php',
            ['course' => (int) $sl->courseid, 'date' => $sl->lessondate, 'lessonno' => $l]);

        // ------- Kompyuter: hafta setkasi.
        $bosh = html_writer::tag('th', self::s('oq_time'));
        foreach ($kunlar as $d) {
            $bosh .= html_writer::tag('th', s(\local_targetzenit\timetable::kun_nomi($d))
                . html_writer::tag('small', date('d.m', strtotime($kunsana($d)))),
                $kunsana($d) === $bugun ? ['class' => 'is-today']
                    : ($kunsana($d) === $tanlangan ? ['class' => 'is-tanlangan'] : []));
        }
        $tana = '';
        $birinchi = true;
        foreach ($soat as $l => $vaqt) {
            $tr = html_writer::tag('td', html_writer::tag('b', $vaqt !== '' ? s($vaqt) : (string) $l)
                . html_writer::tag('small', ' ' . self::s('oq_para') . ' ' . $l));
            foreach ($kunlar as $i => $d) {
                if (isset($dam[$d])) {
                    // Yonma-yon bir xil dam kunlari bitta katakka birlashadi.
                    $oldin = $i > 0 && ($dam[$kunlar[$i - 1]] ?? null) === $dam[$d];
                    if ($birinchi && !$oldin) {
                        $eni = 1;
                        while (isset($kunlar[$i + $eni]) && ($dam[$kunlar[$i + $eni]] ?? null) === $dam[$d]) {
                            $eni++;
                        }
                        $tr .= html_writer::tag('td', self::dam_blok($dam[$d]),
                            ['class' => 'tz-dam-td', 'rowspan' => count($soat), 'colspan' => $eni]);
                    }
                    continue;
                }
                $ichi = '';
                foreach ($grid[$d][$l] ?? [] as $sl) {
                    $ichi .= html_writer::div(self::jadval_dars($url($sl, $l), $sl, $ismlar), 'tz-dl-topic');
                }
                $tr .= html_writer::tag('td', $ichi !== '' ? $ichi : '·', ['data-kun' => $i]
                    + ($kunsana($d) === $bugun ? ['class' => 'is-today'] : []));
            }
            $tana .= html_writer::tag('tr', $tr);
            $birinchi = false;
        }
        if ($detkun) {
            $tr = html_writer::tag('td', html_writer::tag('b', self::s('det_label'))
                . html_writer::tag('small', ' ' . self::s('det_kechki')));
            foreach ($kunlar as $d) {
                $tr .= html_writer::tag('td', isset($detkun[$d]) ? $detsatr($detkun[$d]) : '·');
            }
            $tana .= html_writer::tag('tr', $tr, ['class' => 'tz-det-row']);
        }
        $html = html_writer::div(html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr', $bosh)) . html_writer::tag('tbody', $tana),
            ['class' => 'tz-dir-table']), 'tz-dir-tablewrap'), 'tz-oqp-deskjadval');

        // ------- Telefon: kun tugmalari va bitta kun.
        $faol = $kunlar[0];
        foreach ($kunlar as $d) {
            $faol = $kunsana($d) === ($tanlangan ?: $bugun) ? $d : $faol;
        }
        $chip = $panel = '';
        foreach ($kunlar as $d) {
            $chip .= html_writer::tag('button', s(\local_targetzenit\timetable::kun_nomi($d))
                . html_writer::tag('small', date('d.m', strtotime($kunsana($d)))),
                ['type' => 'button', 'data-tzkun' => $d,
                 'class' => 'tz-jkun-chip' . ($d === $faol ? ' tz-on' : '') . (isset($dam[$d]) ? ' is-dam' : '')]);
            $ichi = isset($dam[$d]) ? self::dam_blok($dam[$d]) : '';
            foreach ($grid[$d] ?? [] as $l => $darslar) {
                foreach ($darslar as $sl) {
                    $ichi .= html_writer::div(
                        html_writer::div(html_writer::tag('b', $soat[$l] !== '' ? s($soat[$l]) : (string) $l)
                            . html_writer::tag('small', self::s('oq_para') . ' ' . $l), 'tzp-time')
                        . html_writer::div(html_writer::link($url($sl, $l),
                                html_writer::tag('b', format_string($sl->subjectname)))
                            . html_writer::div(implode(' · ', array_filter([
                                s($ismlar[(int) ($sl->teacheruserid ?? 0)] ?? ''), s(trim((string) $sl->room))])),
                                'tz-dl-topic'), 'tzp-what'),
                        'tzp-lesson');
                }
            }
            if (isset($detkun[$d])) {
                $ichi .= html_writer::div(html_writer::div(html_writer::tag('b', self::s('det_label')), 'tzp-time')
                    . html_writer::div($detsatr($detkun[$d]), 'tzp-what'), 'tzp-lesson tzp-det');
            }
            $panel .= html_writer::div($ichi, '', ['data-tzkunbody' => $d]
                + ($d !== $faol ? ['hidden' => 'hidden'] : []));
        }
        return $html . html_writer::div(html_writer::div($chip, 'tz-jkunlar') . $panel, 'tz-oqp-mobjadval');
    }

    /**
     * «Bugun» boshidagi karta: salom, soat, keyingi dars, kun chizig'i.
     * Ichini yangi/dizayn.js to'ldiradi. Ta'til sanalari — chorak kalendaridan.
     */
    public static function kun_karta(string $salom, array $choraklar): string {
        $attr = ['id' => 'day-card'];
        $bugun = date('Y-m-d');
        $dam = self::dam_sababi($bugun, \local_targetzenit\timetable::current_year());
        if ($dam) {
            $attr['data-dam'] = $dam['nom'];
            $attr['data-damizoh'] = $dam['qaytish'];
        }
        foreach (array_values($choraklar) as $i => $ch) {
            $keyingi = array_values($choraklar)[$i + 1] ?? null;
            if ($keyingi && $bugun < $keyingi->startdate) {
                $boshi = date('Y-m-d', strtotime($ch->enddate . ' +1 day'));
                if ($boshi < $keyingi->startdate) {
                    $attr['data-from'] = $boshi;
                    $attr['data-back'] = $keyingi->startdate;
                }
                break;
            }
        }
        return html_writer::tag('section',
            '<div class="day-top"><div class="day-now">'
            . html_writer::tag('h1', $salom, ['class' => 'tzp-h1'])
            . '<time class="day-clock"><b>--:--</b><small></small></time><p class="day-date"></p></div>'
            . '<div class="day-next"><small></small><b></b><span></span></div></div>'
            . '<div class="day-line" aria-hidden="true"></div><div class="day-facts"></div>',
            ['class' => 'tzp-card day-card'] + $attr);
    }
}
