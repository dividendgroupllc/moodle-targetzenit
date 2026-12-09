<?php
// O'QUV REJAM (KTP) — o'qituvchi o'z yillik rejasini O'ZI kiritadigan joy.
//
// KTP_OQUVCHI emas, KTP_OQITUVCHI_ARXITEKTURA.md: 2026-12-08 dan rejaning
// YAGONA kirish eshigi shu sahifa (Frappe push uzilgan). Saqlangan reja
// `_mavzu` ga tushadi va darhol dars sanalariga biriktiriladi
// (`mavzu::biriktir`) — kokpit, jurnal va qamrov o'sha zahoti ko'radi.
//
// Ikki kiritish usuli:
//   A) jadval asosida qo'lda — qatorlar = chorakning HAQIQIY dars sanalari,
//      o'qituvchi sanani ko'rib turib mavzu teradi;
//   B) Excel — «Namuna» tugmasi juftlikka moslashgan fayl beradi (chorak =
//      varaq, qatorlar dars sonicha sanalar bilan), to'ldirib qaytariladi.
//
// RUXSAT: o'qituvchi faqat O'Z juftliklarini ko'radi/tahrirlaydi (juftlik
// ro'yxati `_slot.teacheruserid` dan keladi — server tomonda qotirilgan);
// zavuch/direktor (`viewteachers`) istalgan juftlikni ochadi va tuzatadi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\mavzu;
use local_targetzenit\output\maket;
use local_targetzenit\output\shell;
use local_targetzenit\reja;
use local_targetzenit\timetable;

require_login();

$context = context_system::instance();
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$year = timetable::current_year();

$rahbar = has_capability('local/targetzenit:viewteachers', $context)
    || has_capability('local/targetzenit:manageexams', $context)
    || has_capability('moodle/site:config', $context);

// O'qituvchiga faqat o'z juftliklari; rahbarga — hammasi.
$juftlar = reja::juftliklar($year, $rahbar ? null : (int) $USER->id);

$PAGE->set_context($context);
shell::setup($PAGE, $t('reja_nav'));
$PAGE->requires->css('/local/targetzenit/styles.css');
$portal = maket::portalmi();

if (!$juftlar) {
    // Jadvalda bitta ham darsi yo'q odam — kiritadigan joyi ham yo'q.
    $PAGE->set_url(new moodle_url('/local/targetzenit/reja.php'));
    if ($portal) {
        maket::boshla('darslarim');
        maket::ichtablar('reja');
        echo \core\notification::info($t('reja_nopair'));
        maket::tugat();
    } else {
        echo $OUTPUT->header();
        echo \core\notification::info($t('reja_nopair'));
        echo $OUTPUT->footer();
    }
    exit;
}

// ------------------------------------------------- tanlangan juftlik
// `j` — sahifadagi tanlagich (ro'yxat indeksi); `fan`/`guruh` — tashqi
// havolalar uchun (jurnal kartasi shu bilan keladi). Ro'yxatda YO'Q juftlik
// so'ralsa jimgina birinchisiga qaytamiz — begona juftlikka yo'l yo'q.
$fan = optional_param('fan', '', PARAM_TEXT);
$guruh = optional_param('guruh', '', PARAM_TEXT);
$j = optional_param('j', -1, PARAM_INT);
if ($j >= 0 && isset($juftlar[$j])) {
    $fan = $juftlar[$j]['fan'];
    $guruh = $juftlar[$j]['guruh'];
}
$tanlangan = null;
foreach ($juftlar as $i => $jt) {
    if ($jt['fan'] === $fan && $jt['guruh'] === $guruh) {
        $tanlangan = $jt;
        $j = $i;
        break;
    }
}
if (!$tanlangan) {
    $tanlangan = $juftlar[0];
    $j = 0;
    $fan = $tanlangan['fan'];
    $guruh = $tanlangan['guruh'];
}

// Tahrir huquqi: rahbar yoki shu juftlikda dars beradigan odam. O'qituvchi
// ro'yxati o'zinikidan kelgani uchun bu amalda doim rost — himoya qatlam
// sifatida qoladi (URL bilan o'ynashganda).
$tahrir = $rahbar || reja::ozimniki($year, $fan, $guruh, (int) $USER->id);

// ------------------------------------------------- choraklar
$choraklar = mavzu::choraklar($year);
if (!$choraklar) {
    $PAGE->set_url(new moodle_url('/local/targetzenit/reja.php'));
    if ($portal) {
        maket::boshla('darslarim');
        echo \core\notification::warning($t('jr_noterms'));
        maket::tugat();
    } else {
        echo $OUTPUT->header();
        echo \core\notification::warning($t('jr_noterms'));
        echo $OUTPUT->footer();
    }
    exit;
}

$chorak = optional_param('chorak', 0, PARAM_INT);
if (!isset($choraklar[$chorak])) {
    // Standart — bugungi kun qaysi chorakda; topilmasa birinchisi.
    // Bugun — `timetable::bugun()` (foydalanuvchi mintaqasi), date() EMAS.
    $chorak = (int) array_key_first($choraklar);
    $bugun = timetable::bugun();
    foreach ($choraklar as $raqam => $ch) {
        if ($bugun >= $ch['boshi'] && $bugun <= $ch['oxiri']) {
            $chorak = (int) $raqam;
            break;
        }
    }
}

$PAGE->set_url(new moodle_url('/local/targetzenit/reja.php',
    ['fan' => $fan, 'guruh' => $guruh, 'chorak' => $chorak]));

// Nusxalash uchun: shu FANdan boshqa guruhlar (5A ga kiritib 5B ga ham
// qo'llash). Ro'yxat ham o'sha himoyalangan $juftlar dan — begona guruhga
// nusxalab bo'lmaydi.
$boshqalar = [];
foreach ($juftlar as $jt) {
    if ($jt['fan'] === $fan && $jt['guruh'] !== $guruh) {
        $boshqalar[$jt['guruh']] = $jt['guruhnomi'];
    }
}

/** Tanlangan + belgilangan nusxa guruhlarini qaytaradi (tekshirilgan). */
$guruhlarni_yig = function () use ($guruh, $boshqalar): array {
    $out = [$guruh];
    foreach (optional_param_array('nusxa', [], PARAM_TEXT) as $g) {
        if (isset($boshqalar[$g])) {
            $out[] = $g;
        }
    }
    return $out;
};

/** Saqlash hisobotini bitta xabarga yig'adi. */
$hisobot_matn = function (array $h, int $guruhsoni) use ($t): string {
    $xabar = $t('reja_saved', (object) [
        'qoshildi' => $h['qoshildi'],
        'biriktirildi' => $h['biriktirildi'],
        'guruhlar' => $guruhsoni,
    ]);
    if ($h['bosh_slot']) {
        $xabar .= ' ' . $t('reja_bosh_warn', $h['bosh_slot']);
    }
    if ($h['sigmagan']) {
        $xabar .= ' ' . $t('reja_sigmagan_warn', $h['sigmagan']);
    }
    return $xabar;
};

// ============================================================ AMALLAR
// Hammasi HTML chiqishidan OLDIN: namuna fayl yuboradi (exit), saqlash va
// yuklash esa redirect qiladi (F5 da qayta yuborilmasin).

// ---------- NAMUNA YUKLAB OLISH
if (optional_param('namuna', 0, PARAM_INT)) {
    require_sesskey();
    reja::namuna($year, $fan, $guruh,
        $tanlangan['fannomi'], $tanlangan['guruhnomi']);   // exit
}

// ---------- JADVAL-FORMADAN SAQLASH
if (optional_param('saqla', 0, PARAM_INT) && confirm_sesskey()) {
    if (!$tahrir) {
        throw new moodle_exception('nopermissions', 'error', '', $t('reja_nav'));
    }
    // Kataklar slot id bo'yicha keladi; tartibni SERVER belgilaydi (slotlar
    // qayta o'qiladi) — brauzerdagi tartibga ishonmaymiz.
    $bolimlar = optional_param_array('bolim', [], PARAM_TEXT);
    $mavzular = optional_param_array('mavzu', [], PARAM_TEXT);
    $turlar = optional_param_array('turi', [], PARAM_TEXT);

    $kataklar = [];
    $slotlar = reja::slotlar($year, $fan, $guruh,
        (string) $choraklar[$chorak]['boshi'], (string) $choraklar[$chorak]['oxiri']);
    foreach ($slotlar as $s) {
        $kataklar[] = [
            'bolim' => $bolimlar[$s->id] ?? '',
            'mavzu' => $mavzular[$s->id] ?? '',
            'darsturi' => $turlar[$s->id] ?? '',
        ];
    }
    $k = reja::kataklardan($kataklar);
    $korinadi = count($slotlar);

    $guruhlar = $guruhlarni_yig();
    $jami = ['qoshildi' => 0, 'biriktirildi' => 0, 'bosh_slot' => 0,
             'sigmagan' => 0];
    $saqlandi = 0;
    $otkazildi = [];
    foreach ($guruhlar as $g) {
        // QISQARTIRISH QALQONI (2026-12-09 hodisasi): jadval-forma faqat
        // JADVALDA BOR darslarni ko'rsatadi. Guruhning shu chorak rejasida
        // undan KO'P mavzu bo'lsa (Excel bilan yuklangan to'liq reja),
        // formadan saqlash ko'rinmagan mavzularni jimgina O'CHIRIB yuborardi
        // — 3A da 56 mavzu 3 taga tushib, «fayl yuklanmayapti» bo'lib
        // ko'ringan. Bunday guruh o'tkazib yuboriladi: to'liq rejani
        // qisqartirish ongli ish — u Excel orqali qilinadi.
        $bor = (int) $DB->get_field_sql(
            'SELECT COALESCE(SUM(soat), 0) FROM {local_targetzenit_mavzu}
              WHERE academicyear = ? AND subjectkey = ? AND groupkey = ?
                AND chorak = ?', [$year, $fan, $g, $chorak]);
        if ($bor > $korinadi) {
            $otkazildi[] = $t('reja_grid_xavf', (object) [
                'guruh' => $g, 'bor' => $bor, 'korinadi' => $korinadi]);
            continue;
        }
        $h = reja::saqla($year, $fan, $g, [$chorak => $k['rows']], (int) $USER->id);
        $saqlandi++;
        foreach ($jami as $kalit => $v) {
            $jami[$kalit] += $h[$kalit];
        }
    }

    if (!$saqlandi) {
        // Hech narsa saqlanmadi — bu ogohlantirish emas, to'xtash.
        redirect($PAGE->url, implode(' ', $otkazildi), null,
            \core\output\notification::NOTIFY_ERROR);
    }

    $xabar = $hisobot_matn($jami, $saqlandi);
    if ($otkazildi) {
        $xabar .= ' ' . implode(' ', $otkazildi);
    }
    if ($k['oraliq_bosh']) {
        // Oraliqda bo'sh qoldirilgan kataklar — mavzular suriladi, o'qituvchi
        // ko'rgan sana endi boshqa mavzuga tegadi. Aytib qo'yamiz.
        $xabar .= ' ' . $t('reja_gap_warn', $k['oraliq_bosh']);
    }
    redirect($PAGE->url, $xabar, null,
        ($jami['sigmagan'] || $k['oraliq_bosh'] || $otkazildi)
            ? \core\output\notification::NOTIFY_WARNING
            : \core\output\notification::NOTIFY_SUCCESS);
}

// ---------- EXCEL YUKLASH
if (optional_param('yukla', 0, PARAM_INT) && confirm_sesskey()) {
    if (!$tahrir) {
        throw new moodle_exception('nopermissions', 'error', '', $t('reja_nav'));
    }
    if (empty($_FILES['rejafayl']['tmp_name'])
            || !is_uploaded_file($_FILES['rejafayl']['tmp_name'])) {
        redirect($PAGE->url, $t('jr_nofile'), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    $nom = clean_param($_FILES['rejafayl']['name'], PARAM_FILE);
    $vaqtinchalik = make_temp_directory('local_targetzenit') . '/'
        . uniqid('ktp_') . '_' . $nom;
    move_uploaded_file($_FILES['rejafayl']['tmp_name'], $vaqtinchalik);
    try {
        $oqildi = reja::excel_oqi($vaqtinchalik);
    } catch (\Throwable $e) {
        @unlink($vaqtinchalik);
        redirect($PAGE->url, $t('reja_badfile', $e->getMessage()), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    @unlink($vaqtinchalik);

    $fayldagi = $oqildi['choraklar'];
    if (!$fayldagi) {
        // Ikki xil muammo — ikki xil xabar: varaq nomlari mos kelmadi
        // (fayldagi haqiqiy nomlarni ko'rsatamiz, tashxis masofadan ham
        // qilinsin) yoki varaqlar bor-u, mavzu kataklari bo'sh (masalan
        // hali to'ldirilmagan namuna sinab yuklangan).
        $xabar = $oqildi['chorakli_varaqlar']
            ? $t('reja_emptysheets')
            : $t('reja_nosheet', implode(' | ', array_map('s',
                $oqildi['varaq_nomlari'])));
        redirect($PAGE->url, $xabar, null,
            \core\output\notification::NOTIFY_ERROR);
    }

    $guruhlar = $guruhlarni_yig();
    $jami = ['qoshildi' => 0, 'biriktirildi' => 0, 'bosh_slot' => 0,
             'sigmagan' => 0];
    foreach ($guruhlar as $g) {
        $h = reja::saqla($year, $fan, $g, $fayldagi, (int) $USER->id);
        foreach ($jami as $kalit => $v) {
            $jami[$kalit] += $h[$kalit];
        }
    }

    // Chorak-chorak sonlar — «fayl butun yilni oldimi» savoliga xabarning
    // o'zi javob bersin: «1-chorak: 72, 2-chorak: 56, …».
    $bolaklar = [];
    foreach ($fayldagi as $ch => $chrows) {
        $bolaklar[] = $ch . '-chorak: ' . count($chrows);
    }
    $xabar = $t('reja_file_choraklar', implode(', ', $bolaklar))
        . ' ' . $hisobot_matn($jami, count($guruhlar));
    redirect($PAGE->url, $xabar, null,
        $jami['sigmagan'] ? \core\output\notification::NOTIFY_WARNING
                          : \core\output\notification::NOTIFY_SUCCESS);
}

// ============================================================ KO'RSATISH

$slotlar = reja::slotlar($year, $fan, $guruh,
    (string) $choraklar[$chorak]['boshi'], (string) $choraklar[$chorak]['oxiri']);
$qamrov = mavzu::qamrov($year, $fan, $guruh, $chorak);

if ($portal) {
    maket::boshla('darslarim');
    maket::ichtablar('reja');
    echo html_writer::div($t('reja_nav'), 'tzp-h1');
    echo html_writer::div($t('reja_hint'), 'tzp-sub');
} else {
    // Zavuch/direktor/koordinator — Edulytics qobig'i (topshiriqlar naqshi).
    if (has_capability('local/targetzenit:manageexams', $context)) {
        $menu = shell::bh_menu();
    } else if (has_capability('local/targetzenit:viewteachers', $context)) {
        $menu = shell::dir_menu();
    } else {
        $menu = shell::oq_menu((int) $USER->id, true);
    }
    echo $OUTPUT->header();
    shell::start_menu('reja', $t('reja_nav'), $t('reja_hint'), '', $menu);
}

echo html_writer::start_div('tz-dir-wrap tz-reja');

// ------------------------------------------------- juftlik tanlagich
echo html_writer::start_div('tz-reja-top');
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-reja-pair',
    'action' => (new moodle_url('/local/targetzenit/reja.php'))->out(false)]);
$royxat = [];
foreach ($juftlar as $i => $jt) {
    $royxat[$i] = $jt['fannomi'] . ' — ' . $jt['guruhnomi'];
}
echo html_writer::tag('label', $t('reja_pair'),
    ['for' => 'tz-reja-j', 'class' => 'tz-reja-lab']);
// Tanlagach DARHOL o'tadi (onchange submit): 2026-12-08 da o'qituvchi
// select'ni almashtirib «Ochish»ni bosmay fayl yuklagan va ENGLISH rejasi
// ro'yxatda birinchi turgan ART'ga yozilib ketgan. Tugma JSsiz zaxira.
echo html_writer::select($royxat, 'j', (string) $j, false,
    ['id' => 'tz-reja-j', 'class' => 'tz-reja-sel',
     'onchange' => 'this.form.submit()']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'chorak',
    'value' => $chorak]);
echo html_writer::empty_tag('input', ['type' => 'submit',
    'value' => $t('reja_open'), 'class' => 'tz-tp-btn']);
echo html_writer::end_tag('form');

// Qamrov — shu chorak bo'yicha reja holati bir qarashda.
echo html_writer::div($t('reja_qamrov', (object) $qamrov), 'tz-reja-qamrov');
echo html_writer::end_div();   // .tz-reja-top

// ------------------------------------------------- chorak tablari
echo html_writer::start_div('tz-subnav tz-reja-chorak');
foreach ($choraklar as $raqam => $ch) {
    echo html_writer::link(
        new moodle_url('/local/targetzenit/reja.php',
            ['fan' => $fan, 'guruh' => $guruh, 'chorak' => $raqam]),
        s($ch['nomi'] ?: ($raqam . '-chorak')),
        ['class' => 'tz-subtab' . ($raqam === $chorak ? ' tz-on' : '')]);
}
echo html_writer::end_div();

// Eski Frappe davridan qolgan YILLIK (choraksiz) qatorlar — chorak-chorak
// saqlash ularni almashtirmaydi, mavzu ikkilanishi mumkin. Ogohlantiramiz.
if (reja::yillik_bor($year, $fan, $guruh)) {
    echo \core\notification::warning($t('reja_yillik_warn'));
}

// «DARSLAR QAYERDA» KO'RSATKICHI (2026-12-09 chalkashligi): maktabda fan
// chorak o'rtasida sinf guruhidan DARAJA guruhiga ko'chadi (ENGLISH 3A ->
// ENGLISH High 3). O'qituvchi sinf guruhini tanlab «reja biriktirilmayapti»
// deb o'ylaydi — aslida bu guruhda bu chorakda DARS YO'Q. Sahifaning o'zi
// aytsin: shu fandan darslar qaysi guruhda ekanini havola bilan ko'rsatamiz.
if (count($slotlar) < 5 && $boshqalar) {
    $taklif = [];
    foreach ($boshqalar as $g => $nomi) {
        $soni = $DB->count_records_select('local_targetzenit_slot',
            'academicyear = ? AND subjectkey = ? AND groupkey = ?
             AND lessondate >= ? AND lessondate <= ?',
            [$year, $fan, $g, (string) $choraklar[$chorak]['boshi'],
             (string) $choraklar[$chorak]['oxiri']]);
        if ($soni >= 5) {
            $taklif[] = html_writer::link(
                new moodle_url('/local/targetzenit/reja.php',
                    ['fan' => $fan, 'guruh' => $g, 'chorak' => $chorak]),
                s($nomi) . ' (' . $soni . ' ' . $t('reja_para') . ')',
                ['class' => 'fw-bold']);
        }
    }
    if ($taklif) {
        echo \core\notification::info($t('reja_darslar_qayerda', (object) [
            'soni' => count($slotlar),
            'royxat' => implode(' · ', $taklif),
        ]));
    }
}

// ------------------------------------------------- Excel kartasi
echo html_writer::start_div('tz-dir-card tz-reja-excel');
echo html_writer::tag('h5', $t('reja_upload_t'));
// Qaysi juftlikka yozilishi SHU YERDA, ko'zga tashlanib turadi — fayl
// «qayoqqadir» ketib qolmasin (2026-12-08: ENGLISH fayli ART'ga tushgan).
echo html_writer::div($t('reja_target', html_writer::tag('b',
    s($tanlangan['fannomi'] . ' — ' . $tanlangan['guruhnomi']))),
    'tz-reja-target');
echo html_writer::div($t('reja_upload_hint'), 'tz-dir-sub mb-2');

// Namuna — GET havola (fayl qaytaradi), sesskey bilan.
echo html_writer::link(
    new moodle_url('/local/targetzenit/reja.php', ['fan' => $fan, 'guruh' => $guruh,
        'namuna' => 1, 'sesskey' => sesskey()]),
    $t('reja_namuna_btn'), ['class' => 'tz-tp-btn tz-reja-namuna']);
echo html_writer::div($t('reja_namuna_hint'), 'tz-dir-sub my-2');

echo html_writer::start_tag('form', ['method' => 'post',
    'enctype' => 'multipart/form-data', 'action' => $PAGE->url->out(false),
    'class' => 'tz-reja-upload']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
    'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yukla',
    'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'file', 'name' => 'rejafayl',
    'accept' => '.xlsx,.xls', 'class' => 'form-control mb-2']);
if ($boshqalar && $tahrir) {
    echo html_writer::div($t('reja_nusxa_t'), 'tz-reja-lab');
    foreach ($boshqalar as $g => $nomi) {
        echo html_writer::div(html_writer::checkbox('nusxa[]', $g, false, s($nomi)),
            'tz-reja-nusxa');
    }
}
if ($tahrir) {
    echo html_writer::empty_tag('input', ['type' => 'submit',
        'value' => $t('reja_upload_btn'), 'class' => 'btn btn-secondary mt-2']);
}
echo html_writer::end_tag('form');
echo html_writer::end_div();   // excel kartasi

// ------------------------------------------------- jadval-forma (A usul)
echo html_writer::start_div('tz-dir-card');
echo html_writer::tag('h5', $t('reja_grid_t'));
echo html_writer::div($t('reja_grid_hint'), 'tz-dir-sub mb-2');

if (!$slotlar) {
    echo html_writer::div($t('reja_noslots'), 'tz-dir-empty');
} else {
    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => $PAGE->url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
        'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'saqla',
        'value' => 1]);

    echo html_writer::start_div('tz-reja-scroll');
    echo html_writer::start_tag('table', ['class' => 'tz-dir-table tz-reja-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::start_tag('tr');
    foreach (['reja_col_n', 'reja_col_sana', 'reja_col_bolim', 'reja_col_mavzu',
              'reja_col_turi'] as $k) {
        echo html_writer::tag('th', $t($k));
    }
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');

    $bugun = timetable::bugun();
    $n = 0;
    foreach ($slotlar as $s) {
        $n++;
        $otgan = $s->lessondate < $bugun;
        echo html_writer::start_tag('tr', ['class' =>
            ($otgan ? 'tz-reja-otgan' : '')
            . ($s->lessondate === $bugun ? ' tz-bugun-qator' : '')]);
        echo html_writer::tag('td', $n, ['class' => 'tz-reja-n']);
        echo html_writer::tag('td',
            userdate(strtotime($s->lessondate), '%d.%m') . ' '
            . html_writer::tag('span', timetable::kun_nomi((int) $s->dayno),
                ['class' => 'tz-meta'])
            . ' · ' . $s->lessonno . '-' . $t('reja_para'),
            ['class' => 'tz-reja-sana']);
        echo html_writer::tag('td', html_writer::empty_tag('input', [
            'type' => 'text', 'name' => 'bolim[' . $s->id . ']',
            'value' => (string) ($s->bolim ?? ''),
            'class' => 'form-control form-control-sm',
            'placeholder' => $t('reja_bolim_ph'),
        ] + ($tahrir ? [] : ['disabled' => 'disabled'])));
        echo html_writer::tag('td', html_writer::empty_tag('input', [
            'type' => 'text', 'name' => 'mavzu[' . $s->id . ']',
            'value' => (string) ($s->mavzu ?? ''),
            'class' => 'form-control form-control-sm tz-reja-mavzu',
            'placeholder' => $t('reja_mavzu_ph'),
        ] + ($tahrir ? [] : ['disabled' => 'disabled'])));
        echo html_writer::tag('td', html_writer::empty_tag('input', [
            'type' => 'text', 'name' => 'turi[' . $s->id . ']',
            'value' => (string) ($s->darsturi ?? ''),
            'class' => 'form-control form-control-sm tz-reja-turi',
            'placeholder' => $t('reja_turi_ph'),
        ] + ($tahrir ? [] : ['disabled' => 'disabled'])));
        echo html_writer::end_tag('tr');
    }
    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();   // .tz-reja-scroll

    if ($tahrir) {
        if ($boshqalar) {
            echo html_writer::div($t('reja_nusxa_t'), 'tz-reja-lab mt-2');
            foreach ($boshqalar as $g => $nomi) {
                echo html_writer::div(
                    html_writer::checkbox('nusxa[]', $g, false, s($nomi)),
                    'tz-reja-nusxa');
            }
        }
        echo html_writer::div($t('reja_target', html_writer::tag('b',
            s($tanlangan['fannomi'] . ' — ' . $tanlangan['guruhnomi']))),
            'tz-reja-target mt-2');
        echo html_writer::div($t('reja_saqla_hint'), 'tz-dir-sub my-2');
        echo html_writer::empty_tag('input', ['type' => 'submit',
            'value' => $t('reja_saqla_btn'), 'class' => 'btn btn-primary']);
    }
    echo html_writer::end_tag('form');
}
echo html_writer::end_div();   // jadval kartasi

echo html_writer::end_div();   // .tz-reja

if ($portal) {
    maket::tugat();
} else {
    shell::end();
    echo $OUTPUT->footer();
}
