<?php
// ISH KARTASI — bitta topshiriq: matn, fayllar, holat tugmalari, xronologiya.
//
// Bitta sahifa HAM xodimga, HAM o'quvchi-ijrochiga xizmat qiladi: o'quvchida
// yon menyu yo'q (plain qobiq + portalga qaytish), xodimda ishlarim menyusi.
// Ommaviy ishni beruvchi ochsa — ijrochilar MATRITSASI (kim ko'rdi/bajardi),
// undan bitta ijroga kiriladi. ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md.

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
            // Beruvchi — topshiriq fayli; ijrochi — natija fayli.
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
if ($oquvchimi) {
    shell::setup($PAGE, $t('ii_karta'));
    echo $OUTPUT->header();
    shell::plain_start($t('ii_karta'), '',
        html_writer::link(new moodle_url('/local/targetzenit/oquvchi_portal.php',
            ['view' => 'ishlar']), '← ' . $t('ii_portalga'), ['class' => 'tz-dir-chip']));
} else {
    shell::setup($PAGE, $t('ii_karta'));
    echo $OUTPUT->header();
    shell::start_menu('ishlarim', $t('ii_karta'), '',
        html_writer::link(new moodle_url('/local/targetzenit/ishlarim.php'),
            '← ' . $t('ii_panel'), ['class' => 'tz-dir-chip']),
        shell::ish_menu());
}

echo html_writer::start_div('tz-mur tz-ish');

$ismlar = ish::ismlar(array_merge([(int) $i->beruvchiid],
    array_map(fn($x) => (int) $x->ijrochiid, $ijrolar)));
$pill = fn(string $matn, string $cls = '') => html_writer::tag('span', s($matn),
    ['class' => 'tz-mur-pill' . ($cls ? ' ' . $cls : '')]);

// ---- sarlavha kartasi
$kechikdi = $ijro
    ? in_array($ijro->holat, ['yangi', 'korildi', 'jarayonda'], true) && (int) $i->muddat < time()
    : (int) $i->muddat < time();
$pills = '';
if ($ijro) {
    $pills .= $pill($t(ish::holat_kaliti($ijro->holat)),
        $ijro->holat === 'yopiq' ? 'tz-mur-p-ok'
            : ($ijro->holat === 'bajarildi' ? 'tz-mur-p-warn' : ''));
    $pills .= $pill($t($ijro->rejim === 'sorov' ? 'ii_sorov'
        : ($ijro->rejim === 'ozim' ? 'ii_ozim' : 'ii_buyruq')));
    if ((int) $ijro->qaytarishsoni) {
        $pills .= $pill($t('ii_qaytarilgan', (int) $ijro->qaytarishsoni), 'tz-mur-p-warn');
    }
}
if ($kechikdi) {
    $pills .= $pill($t('ii_f_kechikkan'), 'tz-mur-p-bad');
}
if (!empty($i->faylkerak)) {
    $pills .= $pill($t('ii_faylkerak_qisqa'));
}

[$mb, $mcls] = ish::muddat_badge((int) $i->muddat, $ijro
    ? in_array($ijro->holat, ['yangi', 'korildi', 'jarayonda'], true)
    : $kechikdi || (int) $i->muddat >= time());
$meta = [
    $t('ii_kimdan') => s($ismlar[(int) $i->beruvchiid] ?? '—'),
    $t('ii_muddat') => ish::sana((int) $i->muddat)
        . ' ' . html_writer::tag('span', s($mb),
            ['class' => 'tz-ish-muddat tz-ish-m-' . ($mcls ?: 'x')]),
    $t('ii_berilgan') => ish::sana((int) $i->timecreated),
];
if ($ijro) {
    $sinf = $ijro->ijrochituri === 'oquvchi' ? ish::oquvchi_sinfi((int) $ijro->ijrochiid) : '';
    $meta[$t('ii_kimga')] = s($ismlar[(int) $ijro->ijrochiid] ?? '—')
        . ($sinf !== '' ? ' · ' . s($sinf) : '');
    if ((int) $ijro->korildivaqti) {
        $meta[$t('ii_korilgan')] = ish::sana((int) $ijro->korildivaqti);
    }
}
$metahtml = '';
foreach ($meta as $lab => $val) {
    $metahtml .= html_writer::div(
        html_writer::tag('span', $lab, ['class' => 'tz-dir-lab']) . $val, 'tz-mur-metaitem');
}

// Holat-stepper: oqimning qayeridamiz (faqat bitta ijro ko'rinishida).
$stepper = '';
if ($ijro) {
    $oqim = ['yangi', 'jarayonda', 'bajarildi', 'yopiq'];
    $joriy = $ijro->holat === 'korildi' ? 'yangi' : $ijro->holat;
    $idx = array_search($joriy, $oqim, true);
    if ($idx === false) {
        // rad/bekor — yakuniga qizil belgi bilan
        $idx = 3;
        $oqim[3] = $ijro->holat;
    }
    foreach ($oqim as $k => $kod) {
        $cls = $k < $idx ? 'tz-ish-st-otdi' : ($k === $idx ? 'tz-ish-st-joriy' : '');
        if (in_array($kod, ['rad', 'bekor'], true)) {
            $cls .= ' tz-ish-st-bad';
        }
        $stepper .= html_writer::tag('span',
            html_writer::tag('i', $k < $idx ? '✓' : (string) ($k + 1))
            . html_writer::tag('b', $t(ish::holat_kaliti($kod))),
            ['class' => 'tz-ish-st ' . $cls]);
    }
    $stepper = html_writer::div($stepper, 'tz-ish-stepper');
}

echo html_writer::div(
    html_writer::div(s($i->sarlavha), 'tz-mur-ism tz-ish-h1')
    . html_writer::div($pills, 'tz-mur-pills')
    . $stepper
    . ($i->matn !== '' ? html_writer::div(format_text($i->matn, FORMAT_PLAIN), 'tz-mur-quote') : '')
    . html_writer::div($metahtml, 'tz-mur-meta'),
    'tz-mur-blok tz-ish-bosh');

// ---- yordamchi: fayl bloki (ro'yxat + yuklash/o'chirish formasi)
$fayl_blok = function (string $area, int $itemid, bool $yuklay, bool $ochiray,
                       string $sarlavha) use ($t, $qayt, $men) {
    $fayllar = ish::fayllar($area, $itemid);
    $ichi = '';
    foreach ($fayllar as $f) {
        $qator = html_writer::link(ish::fayl_url($f), s($f->get_filename()),
            ['class' => 'tz-ish-fayl'])
            . html_writer::tag('span',
                ' · ' . display_size($f->get_filesize()), ['class' => 'tz-dir-sub']);
        if ($ochiray && (int) $f->get_userid() === $men) {
            $qator .= html_writer::start_tag('form',
                ['method' => 'post', 'style' => 'display:inline']);
            foreach (['sesskey' => sesskey(), 'amal' => 'faylochir', 'area' => $area,
                      'f' => $f->get_filename()] + $qayt->params() as $k => $v) {
                $qator .= html_writer::empty_tag('input',
                    ['type' => 'hidden', 'name' => $k, 'value' => $v]);
            }
            $qator .= html_writer::tag('button', '✕',
                ['type' => 'submit', 'class' => 'tz-dir-chip',
                 'title' => $t('ii_fayl_ochir')]);
            $qator .= html_writer::end_tag('form');
        }
        $ichi .= html_writer::div($qator, 'tz-ish-faylqator');
    }
    if (!$fayllar) {
        $ichi .= html_writer::div($t('ii_fayl_yoq'), 'tz-dir-sub');
    }
    if ($yuklay && count($fayllar) < ish::MAX_FAYL) {
        $form = html_writer::start_tag('form', ['method' => 'post',
            'enctype' => 'multipart/form-data', 'class' => 'tz-ish-faylform']);
        foreach (['sesskey' => sesskey(), 'amal' => 'fayl'] + $qayt->params() as $k => $v) {
            $form .= html_writer::empty_tag('input',
                ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        $form .= html_writer::empty_tag('input', ['type' => 'file',
            'name' => 'fayllar[]', 'multiple' => 'multiple']);
        $form .= html_writer::tag('button', $t('ii_fayl_yukla'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        $form .= html_writer::div($t('ii_fayl_hint',
            (object) ['mb' => round(ish::MAX_BYTES / 1048576), 'soni' => ish::MAX_FAYL]),
            'tz-dir-sub');
        $form .= html_writer::end_tag('form');
        $ichi .= $form;
    }
    return html_writer::div(
        html_writer::div($sarlavha, 'tz-dir-lab') . $ichi, 'tz-mur-sec');
};

$ish_ochiq = false;
foreach ($ijrolar as $x) {
    if (in_array($x->holat, ish::OCHIQ, true)) {
        $ish_ochiq = true;
        break;
    }
}

// ---- beruvchi fayllari (topshiriqqa biriktirilganlar)
echo $fayl_blok(ish::FILEAREA, $ishid, $beruvchimi && $ish_ochiq,
    $beruvchimi && $ish_ochiq, $t('ii_fayllar_topshiriq'));

// ================================================= OMMAVIY MATRITSA (ijrosiz)
if (!$ijro) {
    $qatorlar = '';
    foreach ($ijrolar as $x) {
        $och = in_array($x->holat, ['yangi', 'korildi', 'jarayonda'], true);
        $qatorlar .= html_writer::tag('tr',
            html_writer::tag('td', s($ismlar[(int) $x->ijrochiid] ?? '—'))
            . html_writer::tag('td', $t(ish::holat_kaliti($x->holat)))
            . html_writer::tag('td', (int) $x->korildivaqti
                ? ish::sana((int) $x->korildivaqti)
                : html_writer::tag('span', $t('ii_okilmagan'), ['class' => 'tz-dir-t-neg']))
            . html_writer::tag('td', $och && (int) $i->muddat < time()
                ? html_writer::tag('span', $t('ii_f_kechikkan'), ['class' => 'tz-dir-t-neg'])
                : '')
            . html_writer::tag('td', html_writer::link(
                new moodle_url('/local/targetzenit/ish.php',
                    ['id' => $ishid, 'ijro' => (int) $x->id]),
                $t('ii_ochish'), ['class' => 'tz-dir-chip'])));
    }
    echo html_writer::div(
        html_writer::div($t('ii_ijrochilar', count($ijrolar)), 'tz-dir-lab')
        . html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr',
                html_writer::tag('th', $t('ii_kimga'))
                . html_writer::tag('th', $t('ii_holat'))
                . html_writer::tag('th', $t('ii_korilgan'))
                . html_writer::tag('th', '')
                . html_writer::tag('th', '')))
            . html_writer::tag('tbody', $qatorlar),
            ['class' => 'tz-dir-table']), 'tz-dir-tablewrap'),
        'tz-mur-sec');

    echo html_writer::end_div();
    $oquvchimi ? shell::plain_end() : shell::end();
    echo $OUTPUT->footer();
    exit;
}

// ================================================== BITTA IJRO KO'RINISHI
$tasdiqchi = $men === (int) ($ijro->tasdiqlovchiid ?: $i->beruvchiid)
    || $beruvchimi || $nazoratchi;
$ochiq_holat = in_array($ijro->holat, ['yangi', 'korildi', 'jarayonda'], true);

// ---- natija fayllari
echo $fayl_blok(ish::FILEAREA_NATIJA, (int) $ijro->id,
    $ijrochimi && ($ochiq_holat || $ijro->holat === 'bajarildi'),
    $ijrochimi && $ochiq_holat,
    $t('ii_fayllar_natija') . (!empty($i->faylkerak) ? ' *' : ''));

// ---- yakun ma'lumotlari
if ($ijro->holat === 'rad' && $ijro->radsabab) {
    echo html_writer::div(
        html_writer::div($t('ii_h_rad'), 'tz-dir-lab')
        . html_writer::div(format_text((string) $ijro->radsabab, FORMAT_PLAIN), 'tz-mur-quote'),
        'tz-mur-sec');
}

// ---- amallar paneli (rolga va holatga qarab)
$forma = function (string $amal, string $tugma, bool $matnli, string $hint = '')
        use ($qayt, $t) {
    $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
    foreach (['sesskey' => sesskey(), 'amal' => $amal] + $qayt->params() as $k => $v) {
        $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    if ($matnli) {
        $f .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 2,
            'class' => 'tz-fb-ctext', 'required' => 'required',
            'placeholder' => $hint]);
    }
    $f .= html_writer::tag('button', $tugma, ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $f .= html_writer::end_tag('form');
    return $f;
};

$amallar = '';
if ($ijrochimi) {
    if ($ijro->rejim === 'sorov' && in_array($ijro->holat, ['yangi', 'korildi'], true)) {
        $amallar .= $forma('qabul', $t('ii_qabul'), false);
        $amallar .= html_writer::tag('details',
            html_writer::tag('summary', $t('ii_rad'), ['class' => 'tz-dir-chip'])
            . $forma('rad', $t('ii_rad'), true, $t('ii_rad_hint')),
            ['class' => 'tz-mur-tahrir']);
    } else if ($ochiq_holat) {
        // "Bajardim" — izohi IXTIYORIY, shuning uchun $forma emas (u
        // textarea'ni required qiladi); fayl talabi eslatmasi tepada.
        if (!empty($i->faylkerak)) {
            $amallar .= html_writer::div($t('ii_faylkerak_hint'), 'tz-dir-sub');
        }
        $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
        foreach (['sesskey' => sesskey(), 'amal' => 'bajarildi'] + $qayt->params() as $k => $v) {
            $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        $f .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 2,
            'class' => 'tz-fb-ctext', 'placeholder' => $t('ii_bajarildi_hint')]);
        $f .= html_writer::tag('button', $t('ii_bajarildi_tugma'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        $f .= html_writer::end_tag('form');
        $amallar .= $f;
    }
}
if ($tasdiqchi && $ijro->holat === 'bajarildi' && !$ijrochimi) {
    $amallar .= $forma('tasdiqla', $t('ii_tasdiqla'), false);
    $amallar .= html_writer::tag('details',
        html_writer::tag('summary', $t('ii_qaytar'), ['class' => 'tz-dir-chip'])
        . $forma('qaytar', $t('ii_qaytar'), true, $t('ii_qaytar_hint')),
        ['class' => 'tz-mur-tahrir']);
}
if (($beruvchimi || $nazoratchi) && in_array($ijro->holat, ish::OCHIQ, true)
        && $ijro->rejim !== 'ozim') {
    $amallar .= html_writer::tag('details',
        html_writer::tag('summary', $t('ii_bekor'), ['class' => 'tz-dir-chip'])
        . $forma('bekor', $t('ii_bekor'), true, $t('ii_bekor_hint')),
        ['class' => 'tz-mur-tahrir']);
}
if ($amallar !== '') {
    echo html_writer::div(
        html_writer::div($t('ii_amallar'), 'tz-dir-lab') . $amallar, 'tz-mur-sec');
}

// ---- xronologiya (faqat o'qiladi) + izoh formasi
$qadamlar = ish::qadamlar((int) $ijro->id);
$qism = '';
$qismlar_ism = ish::ismlar(array_map(fn($q) => (int) $q->userid, $qadamlar));
foreach ($qadamlar as $q) {
    $qism .= html_writer::div(
        html_writer::div(s($qismlar_ism[(int) $q->userid] ?? '—') . ' · '
            . ish::sana((int) $q->vaqt) . ' · ' . s($q->turi), 'tz-dir-sub')
        . ($q->matn !== '' ? html_writer::div(format_text((string) $q->matn,
            FORMAT_PLAIN), 'tz-fb-text') : ''),
        'tz-fb-item ' . ($q->turi === 'qaytarish' ? 'tz-fb-tavsiya' : 'tz-fb-rahmat'));
}
$izoh_mumkin = $ijrochimi || $beruvchimi || $nazoratchi;
echo html_writer::div(
    html_writer::div($t('ii_xronologiya'), 'tz-dir-lab')
    . html_writer::div($qism, 'tz-ish-tl')
    . ($izoh_mumkin ? $forma('izoh', $t('mur_addcomment'), true, $t('mur_commenthint')) : ''),
    'tz-mur-sec');

echo html_writer::end_div();
$oquvchimi ? shell::plain_end() : shell::end();
echo $OUTPUT->footer();
