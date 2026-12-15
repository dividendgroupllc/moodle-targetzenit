<?php
// Plagin ilgaklari (hooks).

defined('MOODLE_INTERNAL') || die();

/**
 * Chap menyuga "Dars jadvali" havolasini qo'shadi.
 * Hamma kirgan foydalanuvchi ko'radi — sahifaning o'zi kim nimani
 * ko'rishini (o'quvchi/o'qituvchi) ichkarida hal qiladi.
 */
function local_targetzenit_extend_navigation(global_navigation $navigation) {
    global $USER;

    if (!isloggedin() || isguestuser()) {
        return;
    }
    $node = navigation_node::create(
        get_string('timetable', 'local_targetzenit'),
        new moodle_url('/local/targetzenit/index.php'),
        navigation_node::TYPE_CUSTOM,
        null,
        'tztimetable',
        new pix_icon('i/calendar', '')
    );
    $node->showinflatnavigation = true;
    $navigation->add_node($node);

    // Direktor paneli — ruxsati borlarga. Jadvaldan YUQORIDA turadi:
    // direktor uchun kundalik kirish nuqtasi shu, jadval emas.
    if (has_capability('local/targetzenit:viewteachers', context_system::instance())) {
        $dir = navigation_node::create(
            get_string('dir_panel', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/direktor.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzdirektor',
            new pix_icon('i/report', '')
        );
        $dir->showinflatnavigation = true;
        $navigation->add_node($dir);
    }

    // MUROJAATLAR — CEO, direktor va zavuch uchun.
    //
    // NEGA ALOHIDA YORLIQ: sahifa direktor panelining yon menyusida ham bor,
    // lekin CEO direktor paneliga KIRA OLMAYDI (`viewteachers` ruxsati unda
    // yo'q). Yorliqsiz u manzilni qo'lda yozishi kerak edi — 2026-11-07 da
    // shu muammo chiqdi.
    // DIQQAT — TRY/CATCH: bu ilgak HAR SAHIFADA ishlaydi. Murojaat
    // modulida baza muammosi bo'lsa (jadval yo'q, yangilanish yarim
    // qolgan) va u ushlanmasa, BUTUN sayt "Error reading from database"
    // bo'lib qoladi — bitta modulning nuqsoni hamma narsani to'xtatmasligi
    // kerak. Xato jurnalga yoziladi, menyu esa shunchaki yorliqsiz qoladi.
    try {
        local_targetzenit_murojaat_nav($navigation, $USER);
    } catch (Throwable $e) {
        debugging('local_targetzenit murojaat navigatsiyasi: ' . $e->getMessage(),
            DEBUG_DEVELOPER);
    }

    // "Mening darslarim" — o'qituvchining o'z paneli.
    //
    // Shart: shu odamga YOZILGAN darsi bor. `_fact.attributeduserid` bo'yicha
    // tekshiriladi, ya'ni o'rnini bosib dars o'tgan odam ham ko'radi, dars
    // o'tmaydigan xodim esa ko'rmaydi. Jadvaldan YUQORIDA turmaydi: jadval
    // kundalik kirish nuqtasi bo'lib qoladi, panel esa haftada bir ochiladi.
    if (\local_targetzenit\teacher::has_any((int) $USER->id)) {
        $oq = navigation_node::create(
            get_string('oq_mypanel', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/oqituvchi.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzoqituvchi',
            new pix_icon('i/grades', '')
        );
        $oq->showinflatnavigation = true;
        $navigation->add_node($oq);
    }

    // TUTOR ISH JOYI — sinf rahbari paneli (kunlik yo'qlama, ota-ona aloqasi,
    // sinf jadvali, dars davomati nazorati). Shart: shu yil tutor jadvalida
    // biriktirilgan. TRY/CATCH — jadval hali yaratilmagan bo'lsa (yangilanish
    // yarim qolgan) butun sayt yiqilmasin (murojaat nav'idagi saboq).
    try {
        $tyil = \local_targetzenit\timetable::current_year();
        if ($tyil && \local_targetzenit\tutorpanel::guruhlarim((int) $USER->id, $tyil)) {
            $tn = navigation_node::create(
                get_string('tut_panel', 'local_targetzenit'),
                new moodle_url('/local/targetzenit/tutor.php'),
                navigation_node::TYPE_CUSTOM,
                null,
                'tztutor',
                new pix_icon('i/group', '')
            );
            $tn->showinflatnavigation = true;
            $navigation->add_node($tn);
        }
    } catch (Throwable $e) {
        debugging('local_targetzenit tutor navigatsiyasi: ' . $e->getMessage(),
            DEBUG_DEVELOPER);
    }

    // BAHOLASH — o'quv koordinatori paneli.
    //
    // Direktor panelidan OLDIN turadi: koordinator uchun kundalik kirish
    // nuqtasi aynan shu (direktor uchun `direktor.php` bo'lgani kabi).
    if (has_capability('local/targetzenit:manageexams', context_system::instance())) {
        $bh = navigation_node::create(
            get_string('bh_nav', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/baholash.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzbaholash',
            new pix_icon('i/checkpermissions', '')
        );
        $bh->showinflatnavigation = true;
        $navigation->add_node($bh);
    }

    // "O'qituvchilar sharhi" — o'quvchining (ota-onaning) o'z sahifasi.
    //
    // Shart: shu o'quvchi haqida OCHIQ sharh bor. Yo'q bo'lsa havola
    // chiqmaydi — bo'sh sahifa savol tug'diradi. Bildirishnomadagi havola
    // ham shu sahifaga olib boradi, ya'ni menyu ikkinchi, barqaror yo'l.
    if (\local_targetzenit\sharh::has_any((int) $USER->id)) {
        $sh = navigation_node::create(
            get_string('sh_mine', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/sharhlarim.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzsharhlarim',
            new pix_icon('i/comment', '')
        );
        $sh->showinflatnavigation = true;
        $navigation->add_node($sh);
    }

    // "Mening oyligim" — chap menyuda (dashbordda ham ko'rinadi).
    //
    // NEGA SHU YERDA HAM: yuqori (primary) menyuga qo'yilgan edi, lekin Boost
    // temasi sig'magan elementlarni "More" ro'yxatiga yashiradi va havola
    // ko'rinmay qoldi. Chap menyu dashbordda doim ochiq — xodim shu yerdan
    // o'tadi.
    //
    // Shart: oylik ma'lumoti BOR odam. O'quvchi va ota-onada bunday qator
    // bo'lmaydi, shuning uchun ularga havola chiqmaydi.
    // "Kirdi-chiqdilarim" — har kimning O'Z turniket tarixi (xodim ham,
    // o'quvchi ham, ma'mur ham). HAMMAGA ko'rinadi (foydalanuvchi talabi,
    // 2026-11-28): yozuvi yo'q odam sahifada "bu oyda o'tish yo'q" xabarini
    // ko'radi — havolani yashirish uni "panel yo'q" deb o'ylashga majbur qilardi.
    $kc = navigation_node::create(
        get_string('kc_title', 'local_targetzenit'),
        new moodle_url('/local/targetzenit/kirdi_chiqdi.php'),
        navigation_node::TYPE_CUSTOM,
        null,
        'tzkirdichiqdi',
        new pix_icon('i/duration', '')
    );
    $kc->showinflatnavigation = true;
    $navigation->add_node($kc);

    // CEO (viewteachers'siz rahbar): Ishlarim/E'lonlar/Muloqot/Uchrashuvlar
    // yorliqlari — aks holda unga faqat Jadval+Murojaat ko'rinardi
    // (2026-12-11). TRY/CATCH — murojaat nav saboqlari.
    try {
        if (!has_capability('local/targetzenit:viewteachers', context_system::instance())
                && \local_targetzenit\ish::hammasi_mumkin((int) $USER->id)) {
            foreach ([
                ['ii_nav', 'ishlarim.php', 'tzishlarim', 'i/checklist'],
                ['elon_nav', 'elon.php', 'tzelon', 'i/bullhorn'],
                ['chat_nav', 'muloqot.php', 'tzmuloqot', 't/message'],
                ['uchr_panel', 'uchrashuvlar.php', 'tzuchr', 'i/calendareventtime'],
            ] as [$kalit, $fayl, $kod, $ikon]) {
                $n = navigation_node::create(
                    get_string($kalit, 'local_targetzenit'),
                    new moodle_url('/local/targetzenit/' . $fayl),
                    navigation_node::TYPE_CUSTOM, null, $kod, new pix_icon($ikon, ''));
                $n->showinflatnavigation = true;
                $navigation->add_node($n);
            }
        }
    } catch (Throwable $e) {
        debugging('local_targetzenit CEO nav: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }

    if (\local_targetzenit\payroll::has_any((int) $USER->id)) {
        $oylik = navigation_node::create(
            get_string('mypayroll', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/oylik.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzpayroll',
            new pix_icon('i/payment', '')
        );
        $oylik->showinflatnavigation = true;
        $navigation->add_node($oylik);
    }
}

/**
 * Foydalanuvchi profiliga "Mening oyligim" havolasi.
 *
 * Chap menyudan tashqari ikkinchi, barqaror kirish nuqtasi: tema o'zgarsa yoki
 * menyu yig'ilib qolsa ham xodim o'z profilidan oyligini topadi. Faqat O'Z
 * profilida va faqat oylik ma'lumoti bor bo'lsa ko'rinadi.
 */
function local_targetzenit_myprofile_navigation(\core_user\output\myprofile\tree $tree,
                                                $user, $iscurrentuser, $course) {
    if (!$iscurrentuser || !\local_targetzenit\payroll::has_any((int) $user->id)) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'miscellaneous',
        'tzpayroll',
        get_string('mypayroll', 'local_targetzenit'),
        null,
        new moodle_url('/local/targetzenit/oylik.php')
    ));
}

/**
 * Dars faylini berish: AUDIO yozuvi, DOSKADAGI MATERIAL yoki DARS RESURSI.
 *
 * Audio va doska materiali faqat o'qituvchi/rahbariyatga; dars resurslari
 * (`lessonres`) esa aynan O'QUVCHI uchun qilingan — kursga yozilgan har kim
 * ko'radi.
 */
function local_targetzenit_pluginfile($course, $cm, $context, $filearea, $args,
                                      $forcedownload, array $options = []) {
    // INGLIZ TILI IMTIHONI AUDIOSI (listening) — tizim kontekstida, itemid =
    // enexam.id. Ruxsat: imtihon kursiga yozilgan o'quvchi yoki o'qituvchi.
    // Pleyer "bir marta" qoidasini JS + audio_start logi bilan yuritadi —
    // faylni o'zini yashirish imkonsiz (brauzer baribir to'liq yuklab oladi).
    if ($filearea === \local_targetzenit\imtihon_en::FILEAREA_AUDIO) {
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return false;
        }
        require_login();
        global $USER;
        $itemid = (int) array_shift($args);
        $ex = \local_targetzenit\imtihon_en::get($itemid);
        if (!$ex) {
            return false;
        }
        $cctx = context_course::instance((int) $ex->courseid, IGNORE_MISSING);
        if (!$cctx || (!is_enrolled($cctx, (int) $USER->id, '', true)
                && !\local_targetzenit\imtihon_en::boshqara($ex, (int) $USER->id))) {
            return false;
        }
        $filename = array_pop($args);
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_targetzenit', $filearea,
            $itemid, '/', $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, false, $options);   // inline (audio element)
        return true;
    }

    // ICHKI CRM ISH FAYLLARI — TIZIM kontekstida (kursga bog'liq emas).
    // Ruxsat: beruvchi, ijrochi, nazorat (zavuch+), o'quvchi ishida tutor —
    // ish::korish_mumkin bilan AYNAN bir xil qoida.
    if ($filearea === \local_targetzenit\ish::FILEAREA
            || $filearea === \local_targetzenit\ish::FILEAREA_NATIJA) {
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return false;
        }
        require_login();
        global $USER;
        $itemid = (int) array_shift($args);
        if ($filearea === \local_targetzenit\ish::FILEAREA_NATIJA) {
            $ijro = \local_targetzenit\ish::ijro_get($itemid);
            $ishid = $ijro ? (int) $ijro->ishid : 0;
        } else {
            $ishid = $itemid;
        }
        $ish = $ishid ? \local_targetzenit\ish::get($ishid) : null;
        if (!$ish || !\local_targetzenit\ish::korish_mumkin($ish,
                \local_targetzenit\ish::ijrolar($ishid), (int) $USER->id)) {
            return false;
        }
        $filename = array_pop($args);
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_targetzenit', $filearea,
            $itemid, '/', $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
        return true;
    }

    // E'LON biriktirmalari — tizim kontekstida; ruxsat auditoriya a'zoligi:
    // muallif/rahbariyat, xodim-scope'da nishonga mos xodim, guruh-scope'da
    // kursga yozilgan (yoki farzandi yozilgan ota), maktab — login yetarli.
    if ($filearea === \local_targetzenit\elon::FILEAREA) {
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return false;
        }
        require_login();
        global $USER, $DB;
        $itemid = (int) array_shift($args);
        $e = $DB->get_record('local_targetzenit_elon', ['id' => $itemid]);
        if (!$e) {
            return false;
        }
        $men = (int) $USER->id;
        $mumkin = ((int) $e->muallifuserid === $men)
            || has_capability('local/targetzenit:viewteachers', $context);
        if (!$mumkin) {
            if ((string) $e->scope === 'xodimlar') {
                foreach (\local_targetzenit\elon::for_staff($men) as $x) {
                    if ((int) $x->id === $itemid) {
                        $mumkin = true;
                        break;
                    }
                }
            } else if ((string) $e->scope === 'guruh') {
                $cctx = context_course::instance((int) $e->courseid, IGNORE_MISSING);
                $mumkin = $cctx && is_enrolled($cctx, $men, '', true);
                if (!$mumkin && class_exists('\\local_targetzenit\\ota')
                        && \local_targetzenit\ota::otami($men)) {
                    foreach (\local_targetzenit\ota::farzandlar($men) as $f) {
                        if ($cctx && is_enrolled($cctx, (int) $f->id, '', true)) {
                            $mumkin = true;
                            break;
                        }
                    }
                }
            } else {
                $mumkin = true;   // maktab — umumiy e'lon, login yetarli
            }
        }
        if (!$mumkin) {
            return false;
        }
        $filename = array_pop($args);
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_targetzenit', $filearea,
            $itemid, '/', $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        // Rasm inline ochilsin (forcedownload=false), qolgani yuklab olinadi.
        $rasmmi = str_starts_with((string) $file->get_mimetype(), 'image/');
        send_stored_file($file, 0, 0, !$rasmmi, $options);
        return true;
    }

    $ruxsatli = [
        \local_targetzenit\audio::FILEAREA,
        \local_targetzenit\material::FILEAREA,
        \local_targetzenit\lessonres::FILEAREA,
    ];
    if (!in_array($filearea, $ruxsatli, true)) {
        return false;
    }
    if ($context->contextlevel !== CONTEXT_COURSE) {
        return false;
    }
    require_login($course, false, $cm);

    if ($filearea === \local_targetzenit\lessonres::FILEAREA) {
        // Dars resursi: kursning o'quvchisi (yozilgan har kim), o'qituvchi
        // yoki rahbariyat. require_login kursga kirishni allaqachon tekshirdi,
        // lekin menejer kabi rollarga yozilish shart emas — shuning uchun
        // uchchala yo'l ham ochiq qoldiriladi.
        if (!is_enrolled($context)
                && !has_capability('local/targetzenit:teach', $context)
                && !has_capability('local/targetzenit:viewanalysis',
                    context_system::instance())) {
            return false;
        }
    } else if (!has_capability('local/targetzenit:teach', $context)) {
        // Audio va doska materiali: shu kursda dars o'tadigan odam YOKI butun
        // maktab tahlilini ko'rish huquqi borlar (direktor/zavuch).
        // O'quvchilarga ochiq emas.
        //
        // NEGA IKKINCHI SHART: direktorning kurs kontekstida `teach` ruxsati
        // yo'q (ataylab — u baho qo'ymasligi kerak), lekin tahlilni audio bilan
        // tekshirishi kerak. Aks holda tahlil sahifasidagi pleyer 403 berardi.
        require_capability('local/targetzenit:viewanalysis', context_system::instance());
    }

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'local_targetzenit',
        $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Blok guruhi nomidan DARAJA so'zini ajratadi: «ENGLISH High 8-9» -> «High».
 *
 * NEGA KERAK: panjara katagida fan yoniga daraja yoziladi («ENGLISH High»),
 * chunki bitta katakda bir fan bir necha daraja bilan turishi mumkin va
 * qaysi qator kimga tegishli ekani faqat shundan bilinadi.
 *
 * NEGA SHUNCHAKI 2-SO'Z EMAS: guruh nomining ikkinchi so'zini olish
 * daraja guruhlarida ishlaydi, lekin qo'shma guruhlarda bema'ni chiqadi —
 * «P.E - GYM 1A+1B (qo'shma)» dan «-», «SCIENCE 5A+5B (qo'shma)» dan
 * «5A+5B». Shuning uchun:
 *   1) qo'shma guruhda daraja YO'Q — bo'sh qaytariladi (sinflar ustun
 *      sarlavhasida allaqachon ko'rinadi);
 *   2) daraja guruhida fan kodi boshidan, sinf diapazoni oxiridan
 *      olib tashlanadi, qolgani — daraja.
 *
 * Tekshirilgan (prodda 50 blok guruhi): ENGLISH High 8-9 -> High,
 * IT CyberSecurity 10-11 -> CyberSecurity, EXTRA Math 5-6 -> Math,
 * ENGLISH High 3 -> High, *(qo'shma) -> ''.
 */
function local_targetzenit_daraja_sozi(string $guruhnomi, string $fankodi): string {
    $nom = trim($guruhnomi);
    if ($nom === '' || preg_match('/\(qo.?shma\)\s*$/ui', $nom)) {
        return '';
    }
    // Fan kodi boshida bo'lsa olib tashlaymiz (nomi `-`/`/` bilan farq
    // qilishi mumkin, shuning uchun uzunlik bo'yicha kesiladi).
    if ($fankodi !== '' && \core_text::strtolower(\core_text::substr($nom, 0,
            \core_text::strlen($fankodi))) === \core_text::strtolower($fankodi)) {
        $nom = trim(\core_text::substr($nom, \core_text::strlen($fankodi)));
    }
    // Oxiridagi sinf diapazoni: «8-9», «10-11», «3», «5-6»
    $nom = trim(preg_replace('/\s*\d+(\s*-\s*\d+)?\s*$/', '', $nom));
    return $nom;
}

/**
 * Jadval o'lchamini moslash tugmalari (50% – 150%).
 * Tanlov brauzerda eslab qolinadi; $kalit har sahifa uchun alohida.
 */
function local_targetzenit_zoom_panel(string $kalit): string {
    global $PAGE;

    $PAGE->requires->js(new moodle_url('/local/targetzenit/js/zoom.js'));
    $PAGE->requires->js_amd_inline("
        require([], function() {
            var boshla = function() {
                if (window.tzZoomInit) { window.tzZoomInit('" . addslashes($kalit) . "'); }
                else { setTimeout(boshla, 150); }
            };
            boshla();
        });
    ");

    $html = html_writer::tag('span', "O'lcham:", ['class' => 'tz-zoom-label']);
    foreach ([50, 75, 100, 125, 150] as $d) {
        $html .= html_writer::tag('button', $d . '%', [
            'type' => 'button',
            'class' => 'btn btn-sm btn-outline-secondary',
            'data-zoom' => $d,
        ]);
    }
    return html_writer::div($html, 'tz-zoom', ['id' => 'tz-zoom']);
}

/**
 * MOODLE COMMENT QUYI TIZIMI — parametr tekshiruvi.
 *
 * MAJBURIY: `core_comment\manager::validate()` plagin chaqiruvini standart
 * qiymat **false** bilan so'raydi va javob `false` bo'lsa
 * `invalidcommentparam` xatosini otadi. Ya'ni bu funksiya yozilmasa
 * `can_post()` ning o'zi ishlamaydi.
 *
 * Faqat o'zimizning maydonimizga ruxsat beramiz: comment quyi tizimi
 * umumiy, `commentarea` ni tekshirmasak begona AJAX so'rovi bizning
 * nomimizdan yozib ketishi mumkin.
 */
function local_targetzenit_comment_validate(stdClass $params) {
    if (($params->commentarea ?? '') !== \local_targetzenit\sharh::AREA) {
        return false;
    }
    // `itemid` = o'quvchining user.id, kontekst esa KURS (guruh + fan).
    if (empty($params->itemid) || empty($params->context)) {
        return false;
    }
    return (int) $params->context->contextlevel === CONTEXT_COURSE;
}

/**
 * MOODLE COMMENT QUYI TIZIMI — kim yozadi, kim o'qiydi.
 *
 * DIQQAT: Moodle javobni o'zining `moodle/comment:post` / `:view`
 * ruxsatlari bilan VA amali bilan birlashtiradi. `moodle/comment:post`
 * esa kurs kontekstida O'QUVCHIDA HAM bor (core arxetipi), shuning uchun
 * yozishni `local/targetzenit:teach` ga qattiq bog'laymiz — aks holda
 * o'quvchi o'zi haqida sharh yozib qo'yardi.
 *
 * Ko'rish: dars o'tadigan o'qituvchi, SHU o'quvchining o'zi (itemid) va
 * butun maktabni ko'rish huquqi borlar (direktor/zavuch).
 */
function local_targetzenit_comment_permissions(stdClass $params) {
    global $USER;

    if (($params->commentarea ?? '') !== \local_targetzenit\sharh::AREA) {
        return ['post' => false, 'view' => false];
    }
    $post = has_capability('local/targetzenit:teach', $params->context);
    $view = $post
        || (int) $USER->id === (int) $params->itemid
        || has_capability('local/targetzenit:viewteachers', context_system::instance());

    return ['post' => $post, 'view' => $view];
}


/**
 * Murojaat yorliqlari (rahbar paneli va ota-ona ko'rinishi).
 *
 * Alohida funksiya: `extend_navigation` uni try/catch ichida chaqiradi —
 * modul nuqsoni butun saytni to'xtatmasligi uchun.
 */
function local_targetzenit_murojaat_nav(global_navigation $navigation, stdClass $user): void {
    // TEZLIK: bu ilgak HAR SAHIFADA ishlaydi, shuning uchun natija sessiyada
    // saqlanadi — har sahifada baza so'rovi yuborilmaydi. TTL qo'yilgan:
    // o'quvchiga birinchi murojaat kelganda yorliq 10 daqiqada o'zi paydo
    // bo'ladi, chiqib-kirish talab qilinmaydi. (Javob kelganda ota-ona
    // Moodle bildirishnomasini ham oladi — u yerda to'g'ridan-to'g'ri
    // havola bor, ya'ni yorliq kechiksa ham xabar yo'qolmaydi.)
    global $SESSION;

    $kesh = $SESSION->tz_murojaat_nav ?? null;
    if (!is_array($kesh) || ($kesh['vaqt'] ?? 0) < time() - 600) {
        $kesh = [
            'vaqt' => time(),
            'rahbar' => \local_targetzenit\murojaat::rahbarmi(),
            'oquvchi' => \local_targetzenit\murojaat::meniki_bormi((int) $user->id),
        ];
        $SESSION->tz_murojaat_nav = $kesh;
    }

    if ($kesh['rahbar']) {
        $mur = navigation_node::create(
            get_string('mur_panel', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/murojaat.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzmurojaat',
            new pix_icon('i/flagged', '')
        );
        $mur->showinflatnavigation = true;
        $navigation->add_node($mur);
    }

    // "Murojaatim" — o'quvchi (ota-ona) o'z murojaatiga javobni shu yerdan
    // ko'radi. Faqat murojaati BO'LGANLARGA: hamma o'quvchining menyusini
    // bo'sh sahifa bilan to'ldirishning ma'nosi yo'q.
    if ($kesh['oquvchi']) {
        $mm = navigation_node::create(
            get_string('mur_mine', 'local_targetzenit'),
            new moodle_url('/local/targetzenit/murojaatim.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'tzmurojaatim',
            new pix_icon('i/notifications', '')
        );
        $mm->showinflatnavigation = true;
        $navigation->add_node($mm);
    }
}

/**
 * Login'dan keyin ROL bo'yicha bosh sahifa.
 *
 * O'quvchi Moodle'ning standart `/my/` dashboardiga (kurslar/fanlar ro'yxati)
 * emas, O'Z portaliga (oquvchi_portal.php?view=bugun — bugungi ishlar) tushadi.
 * UI bizniki, orqada Moodle. FAQAT dashboard yoki sayt bosh sahifasida ishga
 * tushadi; boshqa sahifalarga (deep-link, faoliyat, admin) tegmaydi va
 * xodim/ma'murga ta'sir qilmaydi.
 */
function local_targetzenit_after_config() {
    global $CFG, $USER, $FULLME;

    if (CLI_SCRIPT || (defined('AJAX_SCRIPT') && AJAX_SCRIPT)
            || (defined('WS_SERVER') && WS_SERVER)) {
        return;
    }
    if (during_initial_install() || !empty($CFG->upgraderunning)) {
        return;
    }
    if (empty($USER->id) || isguestuser()) {
        return;
    }

    // Faqat Moodle dashboard (/my/) yoki sayt bosh sahifasi.
    $url = $FULLME ?? qualified_me();
    if (!$url) {
        return;
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    $wroot = (string) parse_url($CFG->wwwroot, PHP_URL_PATH);
    if ($wroot !== '' && $wroot !== '/' && strpos($path, $wroot) === 0) {
        $path = substr($path, strlen($wroot));
    }
    $path = '/' . ltrim($path, '/');
    if (!in_array($path, ['/my/', '/my/index.php', '/', '/index.php'], true)) {
        return;
    }

    // O'QUVCHI -> o'z portali.
    if (\local_targetzenit\output\maket::oquvchimi()) {
        redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php',
            ['view' => 'bugun']));
    }
    // DIREKTOR/ZAVUCH (viewteachers) -> direktor paneli (yangi maket dizayni).
    if (has_capability('local/targetzenit:viewteachers', \context_system::instance())) {
        redirect(new moodle_url('/local/targetzenit/direktor.php', ['view' => 'darslar']));
    }
}
