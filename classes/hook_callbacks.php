<?php
// Ilgak chaqiruvlari.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class hook_callbacks {

    /**
     * Asosiy (yuqori) menyuga "Dars jadvali" havolasi.
     * Mehmon va kirmagan foydalanuvchiga ko'rsatilmaydi — sahifa baribir
     * login talab qiladi, havola esa bekorga chalkashtirmasin.
     */
    /**
     * O'QITUVCHINI /my (Moodle Dashboard) dan PORTAL bosh sahifasiga
     * yo'naltiradi (2026-11-18 yakuniy qarori: o'qituvchi Moodle UIni
     * umuman ko'rmaydi — faqat maket qobig'i, bosh.php). O'quvchi,
     * ota-ona va boshqa xodimlarga /my butunlay odatdagidek qoladi.
     * Har qanday xato yutiladi — sahifa buzilmasligi kerak.
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE, $USER;

        // /my (standart Moodle Dashboard) dan HAR KIM o'z portaliga.
        //
        // 2026-12-10 gacha faqat dars beradigan o'qituvchi yo'naltirilardi —
        // O'QUVCHI (va ota-ona) login qilgach standart Moodle'da qolar edi,
        // yangi portal UIni umuman ko'rmasdi (foydalanuvchi shikoyati).
        //
        // Zanjir aylanmasligi uchun tartib muhim: bosh.php o'qituvchi
        // bo'lmaganni /my ga qaytaradi — shuning uchun bosh.php ga FAQAT
        // teacher::has_any bo'lganda yuboramiz; hech narsaga mos kelmagan
        // (dars bermaydigan oddiy xodim) /my da qolaveradi.
        try {
            if (!isloggedin() || isguestuser()) {
                return;
            }
            if ($PAGE->pagetype !== 'my-index') {
                return;
            }
            $ctx = \context_system::instance();
            // SOF TUTOR o'qituvchidan OLDIN tekshiriladi (2026-12-11): vakant
            // darslar hisoboti unga yozilgani uchun teacher::has_any() true
            // bo'lib, uni o'qituvchi portaliga olib ketardi. Jadvalda o'z
            // darsi bor tutor esa o'qituvchi portalida qoladi (u yerda
            // «Tutor» tabi bor).
            if (\local_targetzenit\tutorpanel::sof_tutormi((int) $USER->id)) {
                $manzil = new \moodle_url('/local/targetzenit/tutor.php');
            } else if (\local_targetzenit\output\maket::rejim() === 'koordinator') {
                // IMTIHONLARGA MAS'UL (koordinator REJIMI) — teacher::has_any
                // dan OLDIN (2026-12-24): rejimi «koordinator» bo'lgan mas'ul
                // jadvalda dars o'tsa ham imtihon ish joyiga tushadi. Ikki
                // rolli xodim «o'qituvchi» rejimini tanlasa — pastdagi oddiy
                // o'qituvchi yo'li ishlaydi. Admin rejim()'da chetlab o'tilgan.
                $manzil = new \moodle_url('/local/targetzenit/imtihonlar.php');
            } else if (teacher::has_any((int) $USER->id)) {
                $manzil = new \moodle_url('/local/targetzenit/bosh.php');
            } else if (\local_targetzenit\output\maket::oquvchimi()
                    || \local_targetzenit\ota::otami()) {
                $manzil = new \moodle_url('/local/targetzenit/oquvchi_portal.php',
                    ['view' => 'bugun']);
            } else if (has_capability('local/targetzenit:psixolog', $ctx)) {
                $manzil = new \moodle_url('/local/targetzenit/psixolog.php',
                    ['view' => 'bugun']);
            } else if (has_capability('local/targetzenit:viewteachers', $ctx)) {
                $manzil = new \moodle_url('/local/targetzenit/direktor.php',
                    ['view' => 'darslar']);
            } else if (\local_targetzenit\ish::hammasi_mumkin((int) $USER->id)
                    || murojaat::rahbarmi()) {
                // CEO: viewteachers YO'Q, lekin murojaat rahbari — uning
                // kundalik joyi murojaat paneli (mur_menu qobig'i). Busiz u
                // /my da qolib, portal UIni ham, push yoqish taklifini ham
                // ko'rmasdi (2026-12-11 shikoyati).
                // 2026-12-11: murojaat.php emas — RAHBAR ISH STOLI (topshiriq,
                // murojaat, xavotir, uchrashuv, e'lon bitta ekranda).
                $manzil = new \moodle_url('/local/targetzenit/rahbar.php');
            } else {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }
        redirect($manzil);
    }

    public static function primary_extend(\core\hook\navigation\primary_extend $hook): void {
        // DIQQAT: `global $USER` SHART. Pastda `$USER->id` ishlatiladi va u
        // e'lon qilinmagani uchun "Mening oyligim" yuqori menyuda hech qachon
        // chiqmagan (chap menyudagi nusxasi ishlagani uchun sezilmagan).
        global $USER;

        if (!isloggedin() || isguestuser()) {
            return;
        }
        $nav = $hook->get_primaryview();

        // DIREKTOR PANELI — birinchi o'rinda: ruxsati bor odam uchun kundalik
        // kirish nuqtasi aynan shu, jadval emas.
        //
        // NEGA CHAP MENYU EMAS: Boost temasi Dashboard sahifasida chap
        // menyuni UMUMAN ko'rsatmaydi, shuning uchun `lib.php` dagi
        // `extend_navigation` orqali qo'shilgan havola direktorga ko'rinmadi
        // (2026-10-29). Yuqori menyu esa har sahifada turadi.
        if (has_capability('local/targetzenit:viewteachers', \context_system::instance())) {
            $nav->add(
                get_string('dir_panel', 'local_targetzenit'),
                '/local/targetzenit/direktor.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzdirektor'
            );
            // Turniket kun paneli — rahbariyat bir kunda HAMMANING
            // kirdi-chiqdisini ko'radi (shaxsiy sahifadan farqli).
            $nav->add(
                get_string('kk_title', 'local_targetzenit'),
                '/local/targetzenit/kirdi_chiqdi_kun.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzkirdikun'
            );
            // Turniket OYLIK tahlili — intizom manzarasi (kech/erta/sabab).
            $nav->add(
                get_string('kt_title', 'local_targetzenit'),
                '/local/targetzenit/turniket_tahlil.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tztahlil'
            );
        }

        // "OTA-ONA MUROJAATLARI" — CEO, direktor va zavuch uchun.
        //
        // NEGA YUQORI MENYU (chap menyu emas): CEO direktor paneliga kira
        // olmaydi (`viewteachers` unda yo'q), ya'ni panelning yon
        // menyusidagi havola unga yetmaydi. `lib.php` dagi
        // `extend_navigation` nusxasi esa CHAP menyuga tushadi va Boost uni
        // Dashboard sahifasida umuman ko'rsatmaydi — direktor bilan
        // 2026-10-29 da aynan shu bo'lgan, CEO bilan 2026-11-07 da
        // takrorlandi. Yuqori menyu har sahifada turadi.
        //
        // NEGA DIREKTOR PANELIDAN KEYIN: rahbar uchun kundalik kirish
        // nuqtasi panel, murojaatlar esa kuniga bir-ikki marta ochiladi.
        // Boost sig'magan elementni "More" ichiga yashiradi, shuning uchun
        // tartib muhim.
        if (murojaat::rahbarmi()) {
            $nav->add(
                get_string('mur_panel', 'local_targetzenit'),
                '/local/targetzenit/murojaat.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzmurojaat'
            );
        }

        // BAHOLASH — koordinatorning kundalik kirish nuqtasi.
        //
        // NEGA YUQORI MENYU: Boost temasi Dashboard sahifasida chap menyuni
        // UMUMAN ko'rsatmaydi (direktor panelida shu muammoga qoqilganmiz,
        // 2026-10-29). Yuqori menyu esa har sahifada turadi.
        if (has_capability('local/targetzenit:manageexams', \context_system::instance())) {
            $nav->add(
                get_string('bh_nav', 'local_targetzenit'),
                '/local/targetzenit/baholash.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzbaholash'
            );
        }

        // PSIXOLOG PANELI — psixologning kundalik kirish nuqtasi.
        //
        // NEGA YUQORI MENYU: boshqa panellar bilan bir xil sabab — Boost chap
        // menyuni Dashboard'da ko'rsatmaydi. Faqat `psixolog` ruxsati borga:
        // rahbariyatga alohida band chizilmaydi, statistika direktor paneli
        // ichidan ochiladi (psixolog.php?view=stat).
        if (has_capability('local/targetzenit:psixolog', \context_system::instance())) {
            $nav->add(
                get_string('psix_panel', 'local_targetzenit'),
                '/local/targetzenit/psixolog.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzpsixolog'
            );
        }

        // "MENING DARSLARIM" — o'qituvchining kundalik kirish nuqtasi.
        //
        // NEGA YUQORIDA: `lib.php` dagi `extend_navigation` nusxasi CHAP
        // menyuga tushadi, Boost esa chap menyuni hamma sahifada
        // ko'rsatmaydi — natijada havola faqat kurs/dars sahifasiga
        // kirgandan keyin paydo bo'lardi. Yuqori menyu har sahifada turadi.
        //
        // NEGA JADVALDAN OLDIN: Boost sig'magan elementlarni "More"
        // ro'yxatiga yashiradi; ro'yxatning boshida turgan element
        // yashirinmaydi. O'qituvchi uchun eng ko'p ochiladigani shu.
        //
        // Shart: shu odamga YOZILGAN darsi bor. O'quvchi, ota-ona va dars
        // o'tmaydigan xodimda bunday yozuv bo'lmaydi, ya'ni havola ham
        // chiqmaydi.
        if (teacher::has_any((int) $USER->id)) {
            $nav->add(
                get_string('oq_mypanel', 'local_targetzenit'),
                '/local/targetzenit/oqituvchi.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzoqituvchi'
            );
        }

        $nav->add(
            get_string('timetable', 'local_targetzenit'),
            '/local/targetzenit/index.php',
            \navigation_node::TYPE_CUSTOM,
            null,
            'tztimetable'
        );
        $nav->add(
            get_string('mygrades', 'local_targetzenit'),
            '/local/targetzenit/baholarim.php',
            \navigation_node::TYPE_CUSTOM,
            null,
            'tzgrades'
        );

        // "KIRDI-CHIQDILARIM" — HAMMAGA (foydalanuvchi talabi, 2026-11-28):
        // xodim, o'quvchi, direktor — har kim o'z turniket tarixini ko'radi.
        // Yozuvi yo'q odam sahifada "bu oyda o'tish yo'q" xabarini ko'radi.
        $nav->add(
            get_string('kc_title', 'local_targetzenit'),
            '/local/targetzenit/kirdi_chiqdi.php',
            \navigation_node::TYPE_CUSTOM,
            null,
            'tzkirdichiqdi'
        );

        // "O'qituvchilar sharhi" — o'quvchining (ota-onaning) sahifasi.
        //
        // Shart: shu odam haqida OCHIQ sharh bor. Xodimda bunday qator
        // bo'lmaydi, shuning uchun havola unda chiqmaydi. Baholardan KEYIN
        // turadi: ota-ona avval bahoni ko'radi, keyin izohni o'qiydi.
        if (sharh::has_any((int) $USER->id)) {
            $nav->add(
                get_string('sh_mine', 'local_targetzenit'),
                '/local/targetzenit/sharhlarim.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzsharhlarim'
            );
        }

        // "E'LONLARIM" — o'quvchi/ota-ona uchun (dars o'tmaydiganda, e'loni
        // bor bo'lsa). O'qituvchi e'lonni top-bar'dagi «E'lonlar» tabidan yozadi.
        if (!teacher::has_any((int) $USER->id)
                && \local_targetzenit\elon::for_student((int) $USER->id)) {
            $nav->add(
                get_string('elonim_nav', 'local_targetzenit'),
                '/local/targetzenit/elonlarim.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzelonlarim'
            );
        }

        // "MUROJAATIM" — ota-ona (o'quvchi akkaunti) javobni shu yerdan
        // ko'radi. Faqat murojaati BOR odamga: xodimda ham, murojaat
        // qilmagan oilada ham bunday qator bo'lmaydi.
        if (murojaat::meniki_bormi((int) $USER->id)) {
            $nav->add(
                get_string('mur_mine', 'local_targetzenit'),
                '/local/targetzenit/murojaatim.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzmurojaatim'
            );
        }

        // "Mening oyligim" — faqat oylik ma'lumoti BOR odamga. O'quvchi va
        // ota-onada bunday qator bo'lmaydi, shuning uchun havola ham chiqmaydi.
        if (payroll::has_any((int) $USER->id)) {
            $nav->add(
                get_string('mypayroll', 'local_targetzenit'),
                '/local/targetzenit/oylik.php',
                \navigation_node::TYPE_CUSTOM,
                null,
                'tzpayroll'
            );
        }
    }

    /**
     * Avatar menyusiga (yuqori o'ngda) "Mening oyligim".
     *
     * NEGA ENG MUHIM JOY: odam shaxsiy narsani — profil, baholar, sozlamalar —
     * aynan shu ro'yxatdan qidiradi. Yuqori (primary) menyuda havola Boost
     * temasining "More" ro'yxatiga yashirinib qolardi, chap menyuda esa
     * foydalanuvchi uni topa olmadi.
     *
     * Shart: oylik ma'lumoti BOR odam. O'quvchi va ota-onada bunday qator
     * bo'lmaydi, shuning uchun element ularda umuman chiqmaydi — `Moodle`ning
     * `customusermenuitems` sozlamasidan afzalligi ham shunda: u hammaga
     * ko'rinardi.
     */
    public static function extend_user_menu(\core_user\hook\extend_user_menu $hook): void {
        global $USER;

        if (!isloggedin() || isguestuser()) {
            return;
        }
        if (!payroll::has_any((int) $USER->id)) {
            return;
        }

        $hook->add_menu_item(new \core_user\output\user_action_menu\link(
            new \core\url('/local/targetzenit/oylik.php'),
            get_string('mypayroll', 'local_targetzenit'),
            null,
            new \core\output\pix_icon('i/payment', '')
        ));
    }

    /**
     * Avatar menyusiga "Kirdi-chiqdilarim" — HAMMAGA.
     *
     * Odam shaxsiy narsani shu ro'yxatdan qidiradi (oylik izohiga qarang);
     * turniket tarixi esa oylikdan farqli HAR KIMDA bor bo'lishi mumkin
     * (xodim ham, o'quvchi ham), shuning uchun shartsiz.
     */
    public static function extend_user_menu_kc(\core_user\hook\extend_user_menu $hook): void {
        if (!isloggedin() || isguestuser()) {
            return;
        }
        $hook->add_menu_item(new \core_user\output\user_action_menu\link(
            new \core\url('/local/targetzenit/kirdi_chiqdi.php'),
            get_string('kc_title', 'local_targetzenit'),
            null,
            new \core\output\pix_icon('i/duration', '')
        ));
    }

    /**
     * PWA qatlami — har sahifa <head> iga (PWA_ARXITEKTURA.md, B5):
     * manifest, theme-color, iOS meta'lari, konfig va js/pwa.js.
     *
     * YENGIL bo'lishi SHART (har sahifada ishlaydi, TEZLIK QOIDASI 1):
     * get_config — MUC keshida, baza so'rovi yo'q; get_string — satr keshida.
     * Viewport metasi qo'shilmaydi — Moodle'ning o'zida bor.
     */
    public static function head_pwa(
            \core\hook\output\before_standard_head_html_generation $hook): void {
        $p = '/local/targetzenit';
        $v = (string) get_config('local_targetzenit', 'version');

        $hook->add_html(
            '<link rel="manifest" href="' . $p . '/manifest.php">'
            . '<meta name="theme-color" content="#002048">'
            . '<link rel="apple-touch-icon" href="' . $p . '/pix/pwa/apple-touch-icon.png?v=3">'
            . '<meta name="mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-status-bar-style" content="default">'
            . '<meta name="apple-mobile-web-app-title" content="Target IS">');

        // Konfig: VAPID ochiq kaliti (sir emas) + UI satrlari pwa.js uchun.
        $kirgan = isloggedin() && !isguestuser();
        $cfg = ['loggedin' => $kirgan ? 1 : 0];
        if ($kirgan) {
            $cfg['vapid'] = (string) get_config('message_tzpush', 'vapidpublic');
            $t = fn(string $k) => get_string($k, 'local_targetzenit');
            $cfg['s'] = [
                'install' => $t('pwa_install'), 'install_sub' => $t('pwa_install_sub'),
                'push' => $t('pwa_push'), 'push_on' => $t('pwa_push_on'),
                'push_ok' => $t('pwa_push_ok'), 'push_sub' => $t('pwa_push_sub'),
                'blocked' => $t('pwa_push_blocked'),
                'ios_t' => $t('pwa_ios_t'), 'ios_1' => $t('pwa_ios_1'),
                'ios_2' => $t('pwa_ios_2'), 'ios_3' => $t('pwa_ios_3'),
                'ios_push' => $t('pwa_ios_push'),
                'later' => $t('pwa_later'), 'err' => $t('pwa_err'),
            ];
        }
        $hook->add_html('<script>window.TZPWA = '
            . json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
            . ';</script>'
            . '<script src="' . $p . '/js/pwa.js?v=' . s($v) . '" defer></script>');
    }
}
