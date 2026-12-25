<?php
// O'QUVCHILAR SHARHI — o'qituvchining yozish sahifasi.
//
// Sahifa javob beradigan savol: «shu guruhdagi har bir o'quvchi haqida men
// nima deb yozdim va kimga hali hech narsa yozmadim?» — shuning uchun
// markazda guruhning TO'LIQ o'quvchilar ro'yxati turadi, sharh yozilganlari
// emas. Bo'sh qator ko'rinib turishi kerak: u ish qoldiq ekanini aytadi.
//
// Qamrov KURS = guruh + fan (qaror 2026-11-06). O'qituvchining kursi
// allaqachon shunday (`<yil>::<guruh>::<fan>`), shuning uchun «guruh bo'yicha
// filtr» — kurs tanlagichining o'zi.
//
// Matn Moodle'ning standart `{comments}` jadvaliga yoziladi — `classes/sharh.php`.

require(__DIR__ . '/../../config.php');

use local_targetzenit\journal;
use local_targetzenit\lesson;
use local_targetzenit\output\shell;
use local_targetzenit\output\sharhblok;
use local_targetzenit\output\ui;
use local_targetzenit\sharh;
use local_targetzenit\timetable;

require_login();

$courseid = optional_param('cid', 0, PARAM_INT);
$qidiruv = trim(optional_param('q', '', PARAM_TEXT));
$open = optional_param('open', 0, PARAM_INT);
$ochir = optional_param('ochir', 0, PARAM_INT);
$edit = optional_param('edit', '', PARAM_ALPHANUM);

// CHORAK FILTRI (foydalanuvchi talabi, 2026-12-25): sharh SANA bo'yicha emas,
// CHORAK bo'yicha yoziladi — har chorakka bittadan. Ro'yxat tanlangan
// chorakni ko'rsatadi: 1-chorakda yozilgani 1-chorak ostida, hozir
// yozilayotgani joriy chorak ostida. Standart — JORIY chorak. Qiymati
// `timetable::terms()` ro'yxatidagi indeks (oquvchi360 dagi `term` bilan
// bir xil — karta va bu sahifa orasida tanlov saqlanadi).
$termidx = optional_param('term', -1, PARAM_INT);

// Reviews ustunidagi tanlagichdan tanlangan TO'PLAM (`b<batch>` / `old<id>`)
// va «boshqa choraklardagilarni ham ko'rish» rejimi.
$tanltp = optional_param('tp', '', PARAM_ALPHANUMEXT);
$hammasi = optional_param('all', 0, PARAM_INT);

$syscontext = context_system::instance();
$PAGE->set_context($syscontext);
$PAGE->set_url(new moodle_url('/local/targetzenit/sharh.php'));
// To'liq ekran qobig'i — o'qituvchi panelining boshqa sahifalari bilan ayni
// bir xil (`output\shell`), menyu `shell::oq_menu()` dan keladi.
shell::setup($PAGE, get_string('sh_nav', 'local_targetzenit'));

$year = timetable::current_year();
$kurslar = $year ? journal::my_courses((int) $USER->id, $year) : [];

// Choraklar ro'yxati va standart tanlov — boshlangan OXIRGI chorak
// (ta'tilda ham «joriy» deb o'sha olinadi).
$terms = $year ? array_values(timetable::terms($year)) : [];
if ($termidx < 0 || !isset($terms[$termidx])) {
    $termidx = 0;
    $bugun = date('Y-m-d');
    foreach ($terms as $i => $t) {
        if ($bugun >= $t->startdate) {
            $termidx = $i;   // boshlangan OXIRGI chorak — ta'tilda ham joriy
        }
    }
}
// Tanlangan chorakning KANONIK KALITI ('1-chorak'...). Sharh qatorining
// `chorak` ustuni shu kalit bilan solishtiriladi — sanadan taxmin
// qilinmaydi: 1-chorak xarakteristikasi odatda 2-chorak boshlangach
// yoziladi (bazadagi 2026-11-11 yozuvlari shunga misol).
$tanlchorak = isset($terms[$termidx])
    ? timetable::term_key((string) $terms[$termidx]->name) : '';

// ARXIV KURSLAR — o'qituvchi SHARH YOZGAN, lekin endi jadvalida yo'q.
//
// NEGA KERAK (2026-11-13 da chiqqan muammo): Frappe kurs sinxroni jadvalda
// yo'q (guruh x fan) juftliklaridan o'qituvchini OLIB TASHLAYDI (jurnalda
// «Jadvalda yo'q, lekin kursi bor guruh: 63 ta»; 2026-11-12 da 42 yozilish
// suspend qilingan). `journal::my_courses()` faol yozilishni talab qilgani
// uchun o'qituvchi kecha yozgan sharhlarini bugun KO'RMAY QOLDI.
//
// QOIDA: «men qaysi guruhga dars beraman» va «men nima yozganman» — ikki
// boshqa savol. Jadval birinchisini hal qiladi, ikkinchisini YOPMAYDI.
// (a) JADVAL bo'yicha biriktirilgan kurslar — Moodle yozilishi suspend
//     qilingan bo'lsa ham ro'yxatda turadi. Talab (2026-11-13): o'qituvchi
//     bugun darsi bormi-yo'qmi, haftada bir kirsa ham o'z o'quvchilariga
//     yoza olishi va ko'ra olishi SHART.
foreach (sharh::jadval_kurslarim((int) $USER->id, $year) as $c) {
    if (!isset($kurslar[(int) $c->id])) {
        $kurslar[(int) $c->id] = $c->fullname;
    }
}

// (b) ARXIV — sharh yozgan, lekin endi na yozilishi, na jadvalda o'rni bor.
//     Bunday kursda YOZISH ham ochiq (`yozish_mumkinmi()` uchinchi yo'li),
//     lekin guruh uning joriy jadvalida yo'qligi aytilib turadi.
$arxiv = [];
foreach (sharh::mening_kurslarim((int) $USER->id) as $c) {
    if (!isset($kurslar[(int) $c->id])) {
        $arxiv[(int) $c->id] = $c;
        $kurslar[(int) $c->id] = $c->fullname;
    }
}

// Tanlangan kurs ro'yxatda bo'lishi SHART: `cid` ni qo'lda o'zgartirib
// begona kursni ochishga yo'l qo'yilmaydi (yozish tekshiruvi `sharh::add()`
// da ham bor, lekin ro'yxatni ham ko'rsatmaslik kerak).
if ($courseid && !isset($kurslar[$courseid])) {
    $courseid = 0;
}
if (!$courseid && $kurslar) {
    $courseid = (int) array_key_first($kurslar);
}

/** Joriy sahifaning havolasi — tanlovlar (kurs, qidiruv, chorak) saqlanadi. */
$url = function(array $p = []) use ($courseid, $qidiruv, $termidx) {
    $asos = ['cid' => $courseid, 'term' => $termidx];
    if ($qidiruv !== '') {
        $asos['q'] = $qidiruv;
    }
    return new moodle_url('/local/targetzenit/sharh.php', $p + $asos);
};

// ------------------------------------------------------------------- YOZISH
// Chiqarishdan OLDIN: saqlagach redirect qilamiz, shunda sahifa yangilansa
// forma qayta yuborilmaydi (POST/Redirect/GET).
// ------------------------------------------------------------- O'CHIRISH
// Chiqarishdan OLDIN: amaldan keyin redirect, shunda sahifa yangilansa
// o'chirish qayta bajarilmaydi.
if ($ochir && confirm_sesskey()) {
    // Ruxsat `sharh::ochir()` ichida ham tekshiriladi — havolani qo'lda
    // yozish mumkin, tugmani yashirish himoya emas.
    $n = sharh::ochir($ochir);
    redirect($url(['open' => $open]),
        get_string('sh_deleted', 'local_targetzenit', $n), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

if (sharhblok::handle()) {
    $p = ['open' => optional_param('shstudent', 0, PARAM_INT)];
    // TAHRIR eski (boshqa chorakdagi) to'plamda bo'lishi mumkin —
    // saqlangach o'qituvchi natijani KO'RISHI kerak, shuning uchun qaytishda
    // chorak filtri shu qator uchun ochib qo'yiladi.
    if (optional_param('shbatch', '', PARAM_ALPHANUM) !== '') {
        $p['all'] = 1;
    }
    redirect($url($p),
        get_string('sh_saved', 'local_targetzenit'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();

// Qidiruv maydoni sarlavha yonida — o'qituvchi ism yozib darhol topadi.
$vositalar = '';
if ($courseid) {
    // IKKI BO'LIM almashtirgichi (oquvchi360.php dagi juftning teskarisi):
    // «O'quvchi kartasi» — individual 360 karta, «Sinf sharhlari» — shu sahifa.
    $vositalar .= html_writer::div(
        html_writer::link(
            new moodle_url('/local/targetzenit/oquvchi360.php', ['courseid' => $courseid]),
            get_string('s360_tab_card', 'local_targetzenit'),
            ['class' => 'tz-seg-b'])
        . html_writer::tag('span', get_string('s360_tab_class', 'local_targetzenit'),
            ['class' => 'tz-seg-b tz-on']),
        'tz-seg me-2');
    $vositalar .= html_writer::start_tag('form', ['method' => 'get',
        'action' => new moodle_url('/local/targetzenit/sharh.php'),
        'class' => 'tz-sh-search']);
    $vositalar .= html_writer::empty_tag('input',
        ['type' => 'hidden', 'name' => 'cid', 'value' => $courseid]);
    // CHORAK TANLAGICHI — sharh chorakka yoziladi, ro'yxat shu chorakni
    // ko'rsatadi. Nomlar foydalanuvchi tilida (`timetable::term_label()`).
    if ($terms) {
        $vositalar .= html_writer::start_tag('select', ['name' => 'term',
            'class' => 'tz-kurs-sel', 'onchange' => 'this.form.submit()']);
        foreach ($terms as $i => $t) {
            $vositalar .= html_writer::tag('option',
                timetable::term_label((string) $t->name),
                ['value' => $i] + ($i === $termidx ? ['selected' => 'selected'] : []));
        }
        $vositalar .= html_writer::end_tag('select');
    }
    $vositalar .= html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q',
        'value' => $qidiruv, 'class' => 'form-control form-control-sm',
        'placeholder' => get_string('sh_searchph', 'local_targetzenit')]);
    $vositalar .= html_writer::tag('button', get_string('sh_search', 'local_targetzenit'),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-secondary']);
    if ($qidiruv !== '') {
        $vositalar .= html_writer::link(
            new moodle_url('/local/targetzenit/sharh.php',
                ['cid' => $courseid, 'term' => $termidx]),
            get_string('sh_clear', 'local_targetzenit'),
            ['class' => 'btn btn-sm btn-link']);
    }
    $vositalar .= html_writer::end_tag('form');
}

shell::start_menu('sharh', get_string('sh_nav', 'local_targetzenit'),
    get_string('sh_hint', 'local_targetzenit'), $vositalar,
    shell::oq_menu((int) $USER->id, true));

echo html_writer::start_div('tz-oq tz-sh');

if (!$kurslar) {
    // Eng ko'p uchraydigan sabab: odam `teach` ruxsati bor kursga yozilmagan
    // (yoki o'quv yili jadvali hali kelmagan) — shuni aytib to'xtaymiz.
    echo $OUTPUT->notification(get_string('sh_nocourses', 'local_targetzenit'), 'info');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ===================================================== GURUH (KURS) TANLASH
// Yorliq `<yil>::<guruh>::<fan>` dan chiqadi, shuning uchun idnumber kerak.
// Kurslar BITTA so'rovda olinadi: halqa ichida `get_field` yozilsa
// o'qituvchining har bir kursi uchun alohida so'rov ketardi.
$idnumberlar = $kurslar
    ? $DB->get_records_list('course', 'id', array_keys($kurslar), '', 'id, idnumber')
    : [];

echo html_writer::start_div('tz-dir-tabs tz-sh-tabs');
foreach ($kurslar as $cid => $nom) {
    $yorliq = sharh::kurs_yorlig($idnumberlar[$cid]->idnumber ?? '', $nom);
    // Arxiv kurs ko'zga tashlanib turishi kerak: o'qituvchi NEGA u yerda
    // yangi sharh yoza olmayotganini tushunishi uchun.
    $arxivmi = isset($arxiv[(int) $cid]);
    echo html_writer::link(
        $url(['cid' => $cid]),
        s($yorliq) . ($arxivmi
            ? ' ' . html_writer::tag('span', get_string('sh_archived', 'local_targetzenit'),
                ['class' => 'tz-sh-arxchip']) : ''),
        ['class' => 'tz-dir-tab' . ($courseid === (int) $cid ? ' tz-on' : '')
            . ($arxivmi ? ' tz-sh-tabarx' : '')]);
}
echo html_writer::end_div();

$context = context_course::instance($courseid);

// RUXSAT: shu kursda dars o'tadi YOKI shu kursga o'zi sharh yozgan.
// Ikkinchi yo'l yozilish suspend qilinganda ham ochiq qoladi — o'qituvchi
// o'z so'zini ko'rishdan mahrum bo'lmasligi kerak. Yozish esa baribir
// `teach` talab qiladi (`sharh::add()` ichida), ya'ni arxiv kursda forma
// o'zi chizilmaydi.
if (!sharh::kurs_korish_mumkinmi($courseid)) {
    throw new moodle_exception('nopermissions', 'error', '',
        get_string('sh_nocourseaccess', 'local_targetzenit'));
}

// Arxiv kursda nima bo'layotganini OCHIQ aytamiz, aks holda «nega yozolmayman»
// degan savol javobsiz qoladi.
if (isset($arxiv[$courseid])) {
    echo $OUTPUT->notification(get_string('sh_archivednotice', 'local_targetzenit'),
        'info');
}

$oquvchilar = lesson::students($context);

// BUTUN SINFNI CHOP ETISH — majlisga tayyorgarlik.
//
// Guruh kurs `idnumber` ining ikkinchi bo'lagi (`<yil>::<guruh>::<fan>`).
// Havola faqat ruxsati borga ko'rsatiladi (sahifa o'zi ham tekshiradi):
// fan o'qituvchisi butun sinfning hamma fani bo'yicha hisobotini ocha
// olmaydi, bu tutor va zavuchning ishi.
$kursidn = (string) ($idnumberlar[$courseid]->idnumber ?? '');
$qism = explode('::', $kursidn);
if (count($qism) >= 3 && \local_targetzenit\hisobot::guruh_mumkinmi($year, $qism[1])) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/targetzenit/hisobot.php',
                ['guruh' => $qism[1], 'hammasi' => 1]),
            get_string('hr_printgroup', 'local_targetzenit', $qism[1]),
            ['class' => 'btn btn-sm btn-outline-primary',
             'target' => '_blank', 'rel' => 'noopener']),
        'mb-3');
}

// Ism/familiya bo'yicha filtr — SERVERDA, chunki ro'yxat sahifalanishi
// mumkin va qidiruv natijasi havolada saqlanishi kerak (JS filtri sahifa
// yangilanganda yo'qoladi).
if ($qidiruv !== '') {
    $past = core_text::strtolower($qidiruv);
    $oquvchilar = array_filter($oquvchilar, function($o) use ($past) {
        $hamma = core_text::strtolower(
            $o->firstname . ' ' . $o->lastname . ' ' . (string) $o->idnumber);
        return core_text::strpos($hamma, $past) !== false;
    });
}

// Maxfiy qaydlarni ham MUALLIF ko'radi. Bu yerda hamma qator chiqariladi
// (`$maxfiyham = true`), chunki sahifa o'qituvchining o'z kursi — begona
// odam `teach` ruxsati bo'lmaganda bu yergacha kelmaydi.
$oxirgilar = sharh::latest($courseid, true, $tanlchorak);

$jami = count($oquvchilar);
$yozilgan = 0;
foreach ($oquvchilar as $o) {
    if (!empty($oxirgilar[(int) $o->id]['soni'])) {
        $yozilgan++;
    }
}

echo html_writer::div(
    ui::tile((string) $jami, get_string('sh_students', 'local_targetzenit'))
    . ui::tile((string) $yozilgan, get_string('sh_written', 'local_targetzenit'),
        get_string('sh_ofstudents', 'local_targetzenit', $jami))
    . ui::tile((string) ($jami - $yozilgan), get_string('sh_missing', 'local_targetzenit'),
        get_string('sh_missinghint', 'local_targetzenit')),
    'tz-dir-hero');

if (!$oquvchilar) {
    echo $OUTPUT->notification($qidiruv !== ''
        ? get_string('sh_nomatch', 'local_targetzenit')
        : get_string('sh_noenrolled', 'local_targetzenit'), 'info');
    echo html_writer::end_div();
    shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ============================================================ O'QUVCHILAR
echo html_writer::start_div('tz-dir-card');
echo html_writer::start_div('tz-dir-tablewrap');
echo html_writer::start_tag('table', ['class' => 'tz-dir-table tz-sh-table']);
echo html_writer::start_tag('thead');
echo html_writer::start_tag('tr');
foreach (['sh_student', 'sh_count', 'sh_last'] as $k) {
    echo html_writer::tag('th', get_string($k, 'local_targetzenit'));
}
echo html_writer::tag('th', '');
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');
echo html_writer::start_tag('tbody');

$action = $url(['open' => $open])->out(false);

foreach ($oquvchilar as $o) {
    $sid = (int) $o->id;
    $ism = \local_targetzenit\dashboard::ism($o->firstname, $o->lastname);
    $oxirgi = $oxirgilar[$sid] ?? null;
    $soni = (int) ($oxirgi['soni'] ?? 0);
    $ochiq = ($open === $sid);

    echo html_writer::start_tag('tr', ['class' => $ochiq ? 'tz-sh-open' : '']);

    // Ism o'quvchining baho kartasiga olib boradi — sharh yozishdan oldin
    // «bu kim va qanday o'qiyapti» degan savolga javob kerak bo'ladi.
    echo html_writer::tag('td',
        html_writer::div(
            html_writer::link(
                new moodle_url('/local/targetzenit/baholarim.php', ['userid' => $sid]),
                s($ism), ['class' => 'tz-sh-name'])
            . ((string) $o->idnumber !== ''
                ? html_writer::div(s($o->idnumber), 'tz-dir-sub') : ''),
            'tz-dir-cellname'));

    // Soni — TANLANGAN ORALIQDAGI to'plamlar; hamma vaqtdagisi farq qilsa
    // kichik yozuvda chiqadi, aks holda «sharh bor edi-ku, qani?» savoli
    // tug'iladi.
    $tjami = (int) ($oxirgi['jami'] ?? 0);
    echo html_writer::tag('td',
        ($soni
            ? html_writer::tag('span', (string) $soni, ['class' => 'tz-dir-chip'])
            : html_writer::tag('span', '—', ['class' => 'tz-dir-sub']))
        . ($tjami > $soni
            ? html_writer::div(get_string('sh_jami_sub', 'local_targetzenit', $tjami),
                'tz-dir-sub')
            : ''));

    // Qisqa ko'rinish — OXIRGI to'plamning xulosasi.
    //
    // Bir qatorli yozish maydoni OLIB TASHLANDI: sharh endi besh
    // kategoriyadan iborat va bitta `<input>` ga sig'maydi.
    // Katak tanlangan chorakdagi OXIRGI to'plam xulosasini ko'rsatadi; ostidagi
    // tanlagich esa o'quvchining HAMMA sharhidan (eski oylarnikidan ham)
    // birini tanlab ochish imkonini beradi (foydalanuvchi talabi, 2026-12-25).
    $tanlagich = '';
    if (!empty($oxirgi['tplar'])) {
        $tanlagich = html_writer::start_tag('select', ['class' => 'tz-kurs-sel tz-sh-pick',
            'onchange' => 'if(this.value)location.href=this.value']);
        $tanlagich .= html_writer::tag('option',
            get_string('sh_tanla', 'local_targetzenit', count($oxirgi['tplar'])),
            ['value' => '']);
        foreach ($oxirgi['tplar'] as $tpk => $tpr) {
            $tanlagich .= html_writer::tag('option',
                (!empty($tpr->chorak)
                    ? timetable::term_label((string) $tpr->chorak) . ' · ' : '')
                . userdate((int) $tpr->timecreated, '%d.%m.%Y') . ' — '
                . \local_targetzenit\dashboard::ism(
                    $tpr->afirstname ?? '', $tpr->alastname ?? ''),
                ['value' => $url(['open' => $sid, 'tp' => $tpk])->out(false)]
                + ($ochiq && $tanltp === $tpk ? ['selected' => 'selected'] : []));
        }
        $tanlagich .= html_writer::end_tag('select');
    }
    echo html_writer::tag('td',
        sharhblok::compactcell($courseid, $sid, $oxirgi, $action, ['open' => $open])
        . $tanlagich,
        ['class' => 'tz-sh-lastcell']);

    // Tugma yorlig'i HOLATGA qarab: hali sharh yo'q bo'lsa «Sharh yozish»,
    // bor bo'lsa «Ochish». Yozish endi faqat shu yo'l bilan bo'ladi,
    // shuning uchun tugma nima qilishini aytib turishi kerak.
    if ($ochiq) {
        $yorliq = get_string('sh_close', 'local_targetzenit');
        $sinf = 'btn btn-sm btn-outline-secondary';
    } else if ($soni) {
        $yorliq = get_string('sh_openrow', 'local_targetzenit');
        $sinf = 'btn btn-sm btn-outline-secondary';
    } else {
        $yorliq = get_string('sh_write', 'local_targetzenit');
        $sinf = 'btn btn-sm btn-primary';
    }
    // «Hisobot» — majlisda ota-onaga beriladigan varaq. O'qituvchi uni shu
    // yerdan ko'radi: o'z sharhi qog'ozda qanday chiqishini yozishdan oldin
    // bilgani ma'qul.
    echo html_writer::tag('td',
        html_writer::link($url(['open' => $ochiq ? 0 : $sid]), $yorliq,
            ['class' => $sinf])
        . ' '
        . html_writer::link(
            new moodle_url('/local/targetzenit/hisobot.php', ['userid' => $sid]),
            get_string('hr_nav', 'local_targetzenit'),
            ['class' => 'btn btn-sm btn-outline-secondary',
             'target' => '_blank', 'rel' => 'noopener']),
        ['class' => 'tz-sh-actcell']);

    echo html_writer::end_tag('tr');

    // --- ochilgan karta: to'liq zanjir + to'liq forma (maxfiy tanlovi bilan)
    //
    // ALOHIDA SAHIFA EMAS: o'qituvchi 25 o'quvchi bo'ylab yurib izoh yozadi,
    // har safar sahifa almashsa ro'yxatdagi joyi yo'qoladi. `<tr>` sifatida
    // ochilgani uchun JS ham kerak emas.
    if ($ochiq) {
        $zanjir = sharh::for_student($courseid, $sid, true);

        // CHORAK FILTRI zanjirda ham: boshqa chorakdagi to'plam yashirin
        // turadi, pastdagi havola (`all=1`) hammasini ochadi. Tanlagichdan
        // tanlangan to'plam (`tp`) va tahrirlanayotgan to'plam esa HAR DOIM
        // ko'rinadi — odam o'zi so'ragan narsani ko'rmay qolmasligi kerak.
        $yashirindi = [];
        if (!$hammasi && $tanlchorak !== '') {
            foreach ($zanjir as $zi => $zr) {
                $zk = sharh::tp_kalit($zr);
                if ((string) $zr->chorak === $tanlchorak || $zk === $tanltp
                        || ($edit !== '' && (string) $zr->batch === $edit)) {
                    continue;
                }
                $yashirindi[$zk] = true;
                unset($zanjir[$zi]);
            }
        }

        echo html_writer::start_tag('tr', ['class' => 'tz-sh-detail']);
        echo html_writer::start_tag('td', ['colspan' => 4]);
        echo html_writer::start_div('tz-sh-card');
        echo html_writer::div(get_string('sh_about', 'local_targetzenit', s($ism)),
            'tz-dir-lab');
        // O'chirish havolasi — FAQAT sayt ma'muriga; TAHRIRLASH — faqat
        // muallifga. Ikkisining ham ruxsati chizuvchida tekshiriladi
        // (`ochirish_mumkinmi()` / `tahrirlash_mumkinmi()`).
        // TAHRIRLANAYOTGAN to'plam — zanjirdan OLDIN aniqlanadi, chunki
        // forma zanjirda yozuvning O'Z JOYIDA ochiladi (talab 2026-12-25:
        // «yozilgan yozuvning o'ziga kirib uni tahrirlab saqlash kerak»),
        // pastda alohida emas. Saqlash eskisining USTIGA yozadi
        // (`update_batch`), yangi to'plam yaratilmaydi.
        $tahrirlanadi = [];
        $tahrirmaxfiy = false;
        if ($edit !== '') {
            $qatorlari = sharh::batch_rows($edit);
            // Shu o'quvchiga tegishlimi va tahrirlash mumkinmi — tekshiramiz,
            // aks holda havolani qo'lda yozib boshqa o'quvchining sharhini
            // ochib olish mumkin bo'lardi.
            $eb = $qatorlari ? reset($qatorlari) : null;
            if ($eb && (int) $eb->studentid === $sid
                    && sharh::tahrirlash_mumkinmi($eb)) {
                foreach ($qatorlari as $kat => $r) {
                    $tahrirlanadi[$kat] = sharh::matn($r);
                }
                $tahrirmaxfiy = ($eb->visibility === 'maxfiy');
            }
        }
        $tahrirforma = null;
        if ($tahrirlanadi) {
            $tahrirforma = fn(): string =>
                sharhblok::form($courseid, $sid, $action, false,
                    ['open' => $sid], $tahrirlanadi, $edit, $tahrirmaxfiy)
                . html_writer::div(
                    html_writer::link($url(['open' => $sid]),
                        '← ' . get_string('sh_cancel', 'local_targetzenit'),
                        ['class' => 'btn btn-sm btn-outline-secondary']),
                    'mt-1');
        }

        echo sharhblok::thread($zanjir, true, false,
            fn(int $shid) => $url(['open' => $open, 'ochir' => $shid,
                                   'sesskey' => sesskey()]),
            fn(string $b) => $url(['open' => $sid, 'edit' => $b]),
            $tahrirlanadi ? $edit : '', $tahrirforma);

        // Oraliqdan tashqarida qolgan (eski) sharhlar — faqat havola
        // («eski revyuni ko'rish uchun link», foydalanuvchi talabi).
        if ($yashirindi) {
            echo html_writer::div(html_writer::link(
                $url(['open' => $sid, 'all' => 1]),
                get_string('sh_eski_link', 'local_targetzenit', count($yashirindi))),
                'mt-1');
        }

        // YANGI SHARH formasi — faqat tahrir ketmayotganda. Ikkisi bir
        // vaqtda ko'rinsa o'qituvchi qaysi biriga yozayotganini bilmaydi:
        // biri mavjud sharhni o'zgartiradi, ikkinchisi yangi yaratadi.
        if (!$tahrirlanadi) {
            // Yangi sharh TANLANGAN CHORAK uchun yoziladi (`shchorak`) —
            // o'qituvchi 1-chorak ko'rinishida turib o'tgan chorakning
            // qoldig'ini ham yoza oladi.
            echo sharhblok::form($courseid, $sid, $action, false,
                ['open' => $sid, 'shchorak' => $tanlchorak]);
        }
        echo html_writer::end_div();
        echo html_writer::end_tag('td');
        echo html_writer::end_tag('tr');
    }
}

echo html_writer::end_tag('tbody');
echo html_writer::end_tag('table');
echo html_writer::end_div();   // .tz-dir-tablewrap
echo html_writer::end_div();   // .tz-dir-card

echo html_writer::end_div();   // .tz-oq
shell::end();
echo $OUTPUT->footer();
