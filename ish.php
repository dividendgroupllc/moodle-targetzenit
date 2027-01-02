<?php
// ISH KARTASI — CRM record (tzc dizayn-tizimi, namuna 8e51c3e5 ko'chirmasi).
//
// Tepada sarlavha+holat pilllari+stepper; ikki ustun: CHAPDA kim-kimga/
// muddat/fayllar, O'NGDA topshiriq matni + timeline; PASTDA yopishqoq
// amallar paneli. Ommaviy ishni beruvchi ochsa — ijrochilar matritsasi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\output\shell;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

$ishid = required_param('id', PARAM_INT);
$ijroid = optional_param('ijro', 0, PARAM_INT);
$PAGE->set_url(new moodle_url('/local/targetzenit/ish.php', ['id' => $ishid]));

$men = (int) $USER->id;
$i = ish::get($ishid);
if (!$i) {
    throw new moodle_exception('invalidrecord', 'error');
}
$ijrolar = ish::ijrolar($ishid);
if (!ish::korish_mumkin($i, $ijrolar, $men)) {
    throw new moodle_exception('nopermissions', 'error', '', 'ish');
}

// Qaysi ijro ochiq: berilgani -> o'zimniki -> yagonasi -> 0 (matritsa).
$ijro = null;
if ($ijroid) {
    $ijro = ish::ijro_get($ijroid);
    if (!$ijro || (int) $ijro->ishid !== $ishid) {
        throw new moodle_exception('invalidrecord', 'error');
    }
} else {
    foreach ($ijrolar as $x) {
        if ((int) $x->ijrochiid === $men) {
            $ijro = ish::ijro_get((int) $x->id);
            break;
        }
    }
    if (!$ijro && count($ijrolar) === 1) {
        $ijro = ish::ijro_get((int) reset($ijrolar)->id);
    }
}

$oquvchimi = ish::daraja($men) === ish::D_OQUVCHI;
$beruvchimi = (int) $i->beruvchiid === $men;
$nazoratchi = ish::hammasi_mumkin($men);
$ijrochimi = $ijro && (int) $ijro->ijrochiid === $men;

// Ijrochi sahifani ochdi — "ko'rildi" (buyruq avto ishga tushadi).
if ($ijrochimi && $ijro->holat === 'yangi') {
    ish::korildi($ijro, $men);
    $ijro = ish::ijro_get((int) $ijro->id);
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$qayt = new moodle_url('/local/targetzenit/ish.php',
    ['id' => $ishid] + ($ijro ? ['ijro' => (int) $ijro->id] : []));

// --------------------------------------------------------------- AMALLAR
$amal = optional_param('amal', '', PARAM_ALPHAEXT);
if ($amal !== '' && confirm_sesskey()) {
    // Matritsa ko'rinishida (ijro tanlanmagan) faqat beruvchining fayl
    // amallari mumkin — qolgan hamma amal aniq bitta ijroga tegishli.
    if (!$ijro && !in_array($amal, ['fayl', 'faylochir'], true)) {
        throw new moodle_exception('invalidrecord', 'error');
    }
    $xabar = $t('mur_saved');
    switch ($amal) {
        case 'qabul':
            ish::qabul($ijro, $men);
            break;
        case 'rad':
            ish::rad($ijro, $men, required_param('matn', PARAM_TEXT));
            break;
        case 'bajarildi':
            ish::bajarildi($ijro, $men, optional_param('matn', '', PARAM_TEXT));
            break;
        case 'tasdiqla':
            ish::tasdiqla($ijro, $men);
            break;
        case 'qaytar':
            ish::qaytar($ijro, $men, required_param('matn', PARAM_TEXT));
            break;
        case 'bekor':
            ish::bekor($ijro, $men, required_param('matn', PARAM_TEXT));
            break;
        case 'izoh':
            ish::izoh($ijro, $men, required_param('matn', PARAM_TEXT));
            break;
        case 'fayl':
            if ($beruvchimi) {
                $xatolar = ish::fayl_yukla(ish::FILEAREA, $ishid, $men);
            } else if ($ijrochimi) {
                $xatolar = ish::fayl_yukla(ish::FILEAREA_NATIJA, (int) $ijro->id, $men);
                ish::qadam((int) $ijro->id, 'fayl', 'natija fayli yuklandi', $men);
            } else {
                throw new moodle_exception('nopermissions', 'error', '', 'fayl');
            }
            if ($xatolar) {
                $xabar = implode(' · ', $xatolar);
            }
            break;
        case 'faylochir':
            $area = required_param('area', PARAM_ALPHAEXT);
            if ($area === ish::FILEAREA_NATIJA && !$ijro) {
                throw new moodle_exception('invalidrecord', 'error');
            }
            $itemid = $area === ish::FILEAREA_NATIJA ? (int) $ijro->id : $ishid;
            ish::fayl_ochir($area, $itemid, required_param('f', PARAM_FILE), $men);
            break;
    }
    redirect($qayt, $xabar, 0, \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t('ii_karta'));
$yangimi = $oquvchimi && \local_targetzenit\output\yangi::yoqilgan('ishlar');
if ($yangimi) {
    // Yangi dizayn: menyu va fon — portal bilan bir xil.
    \local_targetzenit\output\maket::boshla('ishlar');
    echo html_writer::div(
        html_writer::tag('h1', $t('ii_karta'), ['class' => 'tzp-h1'])
        . html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php',
            ['view' => 'ishlar']), '← ' . $t('ii_portalga'), ['class' => 'tz-dir-chip']), 'tz-dir-head');
} else {
    echo $OUTPUT->header();
}
if ($yangimi) {
    null; // qobiq yuqorida chizildi
} else if ($oquvchimi) {
    shell::plain_start($t('ii_karta'), '',
        html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php',
            ['view' => 'ishlar']), '← ' . $t('ii_portalga'), ['class' => 'tz-dir-chip']));
} else {
    shell::start_menu('ishlarim', $t('ii_karta'), '',
        html_writer::link(new moodle_url('/local/targetzenit/ishlarim.php'),
            '← ' . $t('ii_panel'), ['class' => 'tz-dir-chip']),
        shell::ish_menu());
}

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc');

$ismlar = ish::ismlar(array_merge([(int) $i->beruvchiid],
    array_map(fn($x) => (int) $x->ijrochiid, $ijrolar)));
$pill = fn(string $matn, string $tur) => html_writer::tag('span', s($matn),
    ['class' => 'tzc-pill tzc-p-' . $tur]);
$ava = fn(string $ism) => html_writer::tag('span',
    s(core_text::strtoupper(core_text::substr(trim($ism), 0, 1))),
    ['class' => 'tzc-ava s']);

// ---- bosh karta: sarlavha + pilllar + stepper
$kechikdi = $ijro
    ? in_array($ijro->holat, ['yangi', 'korildi', 'jarayonda'], true) && (int) $i->muddat < time()
    : (int) $i->muddat < time();
$pills = '';
if ($ijro) {
    $pills .= $ijro->holat === 'yopiq' ? $pill($t('ii_h_yopiq'), 'ok')
        : ($ijro->holat === 'bajarildi' ? $pill($t('ii_h_bajarildi'), 'warn')
        : ($ijro->holat === 'jarayonda' ? $pill($t('ii_h_jarayonda'), 'info')
        : $pill($t(ish::holat_kaliti($ijro->holat)), 'x')));
    $pills .= $pill($t($ijro->rejim === 'sorov' ? 'ii_sorov'
        : ($ijro->rejim === 'ozim' ? 'ii_ozim' : 'ii_buyruq')), 'x');
    if ((int) $ijro->qaytarishsoni) {
        $pills .= $pill($t('ii_qaytarilgan', (int) $ijro->qaytarishsoni), 'warn');
    }
}
if ($kechikdi) {
    $pills .= $pill($t('ii_f_kechikkan'), 'bad');
}
if (!empty($i->faylkerak)) {
    $pills .= $pill($t('ii_faylkerak_qisqa'), 'x');
}

$stepper = '';
if ($ijro) {
    $oqim = ['yangi', 'jarayonda', 'bajarildi', 'yopiq'];
    $joriy = $ijro->holat === 'korildi' ? 'yangi' : $ijro->holat;
    $idx = array_search($joriy, $oqim, true);
    if ($idx === false) {
        $idx = 3;
        $oqim[3] = $ijro->holat;   // rad/bekor — yakunda qizil
    }
    foreach ($oqim as $k => $kod) {
        $cls = $k < $idx ? ' otdi' : ($k === $idx ? ' joriy' : '');
        if (in_array($kod, ['rad', 'bekor'], true)) {
            $cls .= ' xato';
        }
        $stepper .= html_writer::tag('span',
            html_writer::tag('i', $k < $idx ? '✓' : (string) ($k + 1))
            . html_writer::tag('b', $t(ish::holat_kaliti($kod))),
            ['class' => 'tzc-st' . $cls]);
    }
    $stepper = html_writer::div($stepper, 'tzc-steps');
}

echo html_writer::div(
    html_writer::tag('h2', s($i->sarlavha))
    . html_writer::div($pills, 'tzc-pills')
    . $stepper,
    'tzc-head');

// ---- yordamchi: fayl bloki (tzc-fayl qatorlari + qo'shish)
$fayl_blok = function (string $area, int $itemid, bool $yuklay, bool $ochiray,
                       string $sarlavha) use ($t, $qayt, $men) {
    $fayllar = ish::fayllar($area, $itemid);
    $ichi = '';
    foreach ($fayllar as $f) {
        $qator = html_writer::link(ish::fayl_url($f), s($f->get_filename()))
            . html_writer::tag('span', display_size($f->get_filesize()),
                ['class' => 'tzc-sub']);
        if ($ochiray && (int) $f->get_userid() === $men) {
            $forma = html_writer::start_tag('form', ['method' => 'post']);
            foreach (['sesskey' => sesskey(), 'amal' => 'faylochir', 'area' => $area,
                      'f' => $f->get_filename()] + $qayt->params() as $k => $v) {
                $forma .= html_writer::empty_tag('input',
                    ['type' => 'hidden', 'name' => $k, 'value' => $v]);
            }
            $forma .= html_writer::tag('button', '✕',
                ['type' => 'submit', 'class' => 'x', 'title' => $t('ii_fayl_ochir')]);
            $forma .= html_writer::end_tag('form');
            $qator .= $forma;
        }
        $ichi .= html_writer::div($qator, 'tzc-fayl');
    }
    if (!$fayllar) {
        $ichi .= html_writer::div($t('ii_fayl_yoq'), 'tzc-sub');
    }
    if ($yuklay && count($fayllar) < ish::MAX_FAYL) {
        $form = html_writer::start_tag('form', ['method' => 'post',
            'enctype' => 'multipart/form-data']);
        foreach (['sesskey' => sesskey(), 'amal' => 'fayl'] + $qayt->params() as $k => $v) {
            $form .= html_writer::empty_tag('input',
                ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        $form .= html_writer::tag('label',
            html_writer::empty_tag('input', ['type' => 'file', 'name' => 'fayllar[]',
                'multiple' => 'multiple', 'onchange' => 'this.form.submit()'])
            . '📎 ' . $t('ii_fayl_tanla'),
            ['class' => 'tzc-qoshish']);
        $form .= html_writer::tag('noscript', html_writer::tag('button',
            $t('ii_fayl_yukla'), ['type' => 'submit', 'class' => 'tzc-btn']));
        $form .= html_writer::end_tag('form');
        $ichi .= $form;
    }
    return html_writer::div(
        html_writer::div($sarlavha, 'tzc-l') . $ichi, 'tzc-blok');
};

$ish_ochiq = false;
foreach ($ijrolar as $x) {
    if (in_array($x->holat, ish::OCHIQ, true)) {
        $ish_ochiq = true;
        break;
    }
}

// ================================================= OMMAVIY MATRITSA (ijrosiz)
if (!$ijro) {
    $yopiqlar = 0;
    $qatorlar = '';
    foreach ($ijrolar as $x) {
        $och = in_array($x->holat, ['yangi', 'korildi', 'jarayonda'], true);
        if ($x->holat === 'yopiq') {
            $yopiqlar++;
        }
        $hp = $x->holat === 'yopiq' ? $pill($t('ii_h_yopiq'), 'ok')
            : ($x->holat === 'bajarildi' ? $pill($t('ii_h_bajarildi'), 'warn')
            : $pill($t(ish::holat_kaliti($x->holat)), 'x'));
        $qatorlar .= html_writer::tag('tr',
            html_writer::tag('td', $ava($ismlar[(int) $x->ijrochiid] ?? '—') . ' '
                . s($ismlar[(int) $x->ijrochiid] ?? '—'))
            . html_writer::tag('td', $hp)
            . html_writer::tag('td', (int) $x->korildivaqti
                ? ish::sana((int) $x->korildivaqti)
                : html_writer::tag('span', $t('ii_okilmagan'), ['class' => 'tzc-pill tzc-p-bad']))
            . html_writer::tag('td', $och && (int) $i->muddat < time()
                ? $pill($t('ii_f_kechikkan'), 'bad') : '')
            . html_writer::tag('td', html_writer::link(
                new moodle_url('/local/targetzenit/ish.php',
                    ['id' => $ishid, 'ijro' => (int) $x->id]),
                $t('ii_ochish') . ' ›', ['class' => 'tzc-btn'])));
    }
    $foiz = count($ijrolar) ? round($yopiqlar / count($ijrolar) * 100) : 0;
    [$mb, $mcls] = ish::muddat_badge((int) $i->muddat, $ish_ochiq);

    echo html_writer::start_div('tzc-rec');
    echo html_writer::start_div('tzc-meta');
    echo html_writer::div(
        html_writer::div($t('ii_kimdan'), 'tzc-l')
        . html_writer::div($ava($ismlar[(int) $i->beruvchiid] ?? '—') . ' '
            . s($ismlar[(int) $i->beruvchiid] ?? '—'), 'tzc-v')
        . html_writer::div($t('ii_muddat'), 'tzc-l')
        . html_writer::div(ish::sana((int) $i->muddat) . ' '
            . $pill($mb, $mcls ?: 'x'), 'tzc-v')
        . html_writer::div($t('ii_berilgan'), 'tzc-l')
        . html_writer::div(ish::sana((int) $i->timecreated), 'tzc-v'),
        'tzc-blok');
    echo $fayl_blok(ish::FILEAREA, $ishid, $beruvchimi && $ish_ochiq,
        $beruvchimi && $ish_ochiq, $t('ii_fayllar_topshiriq'));
    echo html_writer::end_div();

    echo html_writer::start_div('tzc-main');
    if ($i->matn !== '') {
        echo html_writer::div(
            html_writer::div($t('ii_nima'), 'tzc-l')
            . html_writer::div(format_text($i->matn, FORMAT_PLAIN), 'tzc-matn'),
            'tzc-blok');
    }
    echo html_writer::div(
        html_writer::div($t('ii_ijrochilar', count($ijrolar)) . ' '
            . html_writer::tag('span', $yopiqlar . '/' . count($ijrolar),
                ['class' => 'tzc-pill tzc-p-' . ($foiz === 100 ? 'ok' : 'x')]), 'tzc-l')
        . html_writer::div(html_writer::tag('i', '', ['style' => 'width:' . $foiz . '%']),
            'tzc-prog')
        . html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr',
                html_writer::tag('th', $t('ii_kimga'))
                . html_writer::tag('th', $t('ii_holat'))
                . html_writer::tag('th', $t('ii_korilgan'))
                . html_writer::tag('th', '')
                . html_writer::tag('th', '')))
            . html_writer::tag('tbody', $qatorlar), ['class' => 'tzc-tbl']),
            'tzc-tblwrap'),
        'tzc-blok');
    echo html_writer::end_div();
    echo html_writer::end_div();   // tzc-rec

    echo html_writer::end_div();   // .tzc
    $oquvchimi ? shell::plain_end() : shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ================================================== BITTA IJRO KO'RINISHI
$tasdiqchi = $men === (int) ($ijro->tasdiqlovchiid ?: $i->beruvchiid)
    || $beruvchimi || $nazoratchi;
$ochiq_holat = in_array($ijro->holat, ['yangi', 'korildi', 'jarayonda'], true);
[$mb, $mcls] = ish::muddat_badge((int) $i->muddat, $ochiq_holat);
$sinf = $ijro->ijrochituri === 'oquvchi' ? ish::oquvchi_sinfi((int) $ijro->ijrochiid) : '';

echo html_writer::start_div('tzc-rec');

// --- CHAP: meta
echo html_writer::start_div('tzc-meta');
echo html_writer::div(
    html_writer::div($t('ii_kimdan'), 'tzc-l')
    . html_writer::div($ava($ismlar[(int) $i->beruvchiid] ?? '—') . ' '
        . s($ismlar[(int) $i->beruvchiid] ?? '—'), 'tzc-v')
    . html_writer::div($t('ii_kimga'), 'tzc-l')
    . html_writer::div($ava($ismlar[(int) $ijro->ijrochiid] ?? '—') . ' '
        . s($ismlar[(int) $ijro->ijrochiid] ?? '—')
        . ($sinf !== '' ? html_writer::tag('span', s($sinf), ['class' => 'tzc-sub']) : ''),
        'tzc-v')
    . html_writer::div($t('ii_muddat'), 'tzc-l')
    . html_writer::div(ish::sana((int) $i->muddat) . ' ' . $pill($mb, $mcls ?: 'x'), 'tzc-v')
    . html_writer::div($t('ii_berilgan'), 'tzc-l')
    . html_writer::div(ish::sana((int) $i->timecreated), 'tzc-v')
    . html_writer::div((int) $ijro->korildivaqti
        ? $t('ii_korilgan') . ': ' . ish::sana((int) $ijro->korildivaqti)
        : $t('ii_okilmagan'), 'tzc-sub'),
    'tzc-blok');
echo $fayl_blok(ish::FILEAREA, $ishid, $beruvchimi && $ish_ochiq,
    $beruvchimi && $ish_ochiq, $t('ii_fayllar_topshiriq'));
echo $fayl_blok(ish::FILEAREA_NATIJA, (int) $ijro->id,
    $ijrochimi && ($ochiq_holat || $ijro->holat === 'bajarildi'),
    $ijrochimi && $ochiq_holat,
    $t('ii_fayllar_natija') . (!empty($i->faylkerak) ? ' *' : ''));
echo html_writer::end_div();

// --- O'NG: matn + xronologiya
echo html_writer::start_div('tzc-main');
if ($i->matn !== '') {
    echo html_writer::div(
        html_writer::div($t('ii_nima'), 'tzc-l')
        . html_writer::div(format_text($i->matn, FORMAT_PLAIN), 'tzc-matn'),
        'tzc-blok');
}
if ($ijro->holat === 'rad' && $ijro->radsabab) {
    echo html_writer::div(
        html_writer::div($t('ii_h_rad'), 'tzc-l')
        . html_writer::div(format_text((string) $ijro->radsabab, FORMAT_PLAIN), 'tzc-matn'),
        'tzc-blok');
}

$forma = function (string $amal, string $tugma, bool $matnli, string $hint = '',
                   string $btncls = 'tzc-btn') use ($qayt) {
    $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tzc-izoh']);
    foreach (['sesskey' => sesskey(), 'amal' => $amal] + $qayt->params() as $k => $v) {
        $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    if ($matnli) {
        $f .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 2,
            'required' => 'required', 'placeholder' => $hint]);
    }
    $f .= html_writer::tag('button', $tugma, ['type' => 'submit', 'class' => $btncls]);
    $f .= html_writer::end_tag('form');
    return $f;
};

$qadamlar = ish::qadamlar((int) $ijro->id);
$qism = '';
$qismlar_ism = ish::ismlar(array_map(fn($q) => (int) $q->userid, $qadamlar));
foreach ($qadamlar as $q) {
    $qism .= html_writer::div(
        html_writer::div(s($qismlar_ism[(int) $q->userid] ?? $t('ii_tizim')) . ' · '
            . ish::sana((int) $q->vaqt) . ' · ' . s($q->turi), 'k')
        . ($q->matn !== '' ? format_text((string) $q->matn, FORMAT_PLAIN) : ''),
        'tzc-tli' . (in_array($q->turi, ['qaytarish', 'eskalatsiya'], true) ? ' w' : ''));
}
$izoh_mumkin = $ijrochimi || $beruvchimi || $nazoratchi;
echo html_writer::div(
    html_writer::div($t('ii_xronologiya'), 'tzc-l')
    . html_writer::div($qism, 'tzc-tl')
    . ($izoh_mumkin
        ? $forma('izoh', '💬 ' . $t('mur_addcomment'), true, $t('mur_commenthint'))
        : ''),
    'tzc-blok');
echo html_writer::end_div();
echo html_writer::end_div();   // tzc-rec

// --- yopishqoq amallar paneli
$amallar = '';
if ($ijrochimi) {
    if ($ijro->rejim === 'sorov' && in_array($ijro->holat, ['yangi', 'korildi'], true)) {
        $amallar .= $forma('qabul', '✓ ' . $t('ii_qabul'), false, '', 'tzc-btn ok');
        $amallar .= html_writer::tag('details',
            html_writer::tag('summary', $t('ii_rad') . '…', ['class' => 'tzc-btn xatar'])
            . $forma('rad', $t('ii_rad'), true, $t('ii_rad_hint'), 'tzc-btn xatar'),
            ['class' => 'tzc-dets']);
    } else if ($ochiq_holat) {
        // "✓ Bajardim" DARHOL yuboradi (2026-12-11 bugfix: avval bu tugma
        // faqat yig'ma panelni ochar edi — tutor bosib "bajarildi" deb
        // o'ylagan, forma KETMAGAN, direktor hech narsa ko'rmagan). Izoh
        // ixtiyoriy — xuddi shu formaning "+ Izoh qo'shish" bo'limida.
        $f = html_writer::start_tag('form', ['method' => 'post',
            'style' => 'display:flex;gap:9px;align-items:flex-start;flex-wrap:wrap']);
        foreach (['sesskey' => sesskey(), 'amal' => 'bajarildi'] + $qayt->params() as $k => $v) {
            $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        $f .= html_writer::tag('button', '✓ ' . $t('ii_bajarildi_tugma'),
            ['type' => 'submit', 'class' => 'tzc-btn ok']);
        $f .= html_writer::tag('details',
            html_writer::tag('summary', '＋ ' . $t('mur_addcomment'), ['class' => 'tzc-btn'])
            . html_writer::div(html_writer::tag('textarea', '', ['name' => 'matn',
                'rows' => 2, 'placeholder' => $t('ii_bajarildi_hint')]), 'tzc-izoh'),
            ['class' => 'tzc-dets']);
        if (!empty($i->faylkerak)) {
            $f .= html_writer::div($t('ii_faylkerak_hint'), 'tzc-hint');
        }
        $f .= html_writer::end_tag('form');
        $amallar .= $f;
    }
}
if ($tasdiqchi && $ijro->holat === 'bajarildi' && !$ijrochimi) {
    $amallar .= $forma('tasdiqla', '✓ ' . $t('ii_tasdiqla'), false, '', 'tzc-btn ok');
    $amallar .= html_writer::tag('details',
        html_writer::tag('summary', '↩ ' . $t('ii_qaytar') . '…', ['class' => 'tzc-btn'])
        . $forma('qaytar', $t('ii_qaytar'), true, $t('ii_qaytar_hint')),
        ['class' => 'tzc-dets']);
}
if (($beruvchimi || $nazoratchi) && in_array($ijro->holat, ish::OCHIQ, true)
        && $ijro->rejim !== 'ozim') {
    $amallar .= html_writer::tag('details',
        html_writer::tag('summary', $t('ii_bekor') . '…', ['class' => 'tzc-btn xatar'])
        . $forma('bekor', $t('ii_bekor'), true, $t('ii_bekor_hint'), 'tzc-btn xatar'),
        ['class' => 'tzc-dets tzc-ong']);
}
if ($amallar !== '') {
    echo html_writer::div($amallar, 'tzc-amalbar');
}

echo html_writer::end_div();   // .tzc
$oquvchimi ? shell::plain_end() : shell::end();
echo $OUTPUT->footer();
