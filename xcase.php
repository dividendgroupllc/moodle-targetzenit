<?php
// XAVOTIR ISHI KARTASI — o'quvchi muammosi bo'yicha ish yuritish.
//
// Mas'ul (yoki nazorat) shu yerda ishlaydi: xavotirlar lentasi, izoh/harakat/
// ota-ona suhbati qadamlari (insert-only), qayta biriktirish, kuzatuvga
// qo'yish, xulosa bilan yopish (hal/asossiz). ICHKI_CRM_ARXITEKTURA.md 4-5.

require(__DIR__ . '/../../config.php');

use local_targetzenit\bildirishnoma;
use local_targetzenit\ish;
use local_targetzenit\output\shell;
use local_targetzenit\xavotir;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

$caseid = required_param('id', PARAM_INT);
$PAGE->set_url(new moodle_url('/local/targetzenit/xcase.php', ['id' => $caseid]));

$men = (int) $USER->id;
$c = xavotir::get($caseid);
if (!$c) {
    throw new moodle_exception('invalidrecord', 'error');
}
if (!xavotir::korish_mumkin($c, $men)) {
    throw new moodle_exception('nopermissions', 'error', '', 'xavotir');
}
$yurituvchi = xavotir::yuritish_mumkin($c, $men);
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$qayt = new moodle_url('/local/targetzenit/xcase.php', ['id' => $caseid]);

// --------------------------------------------------------------- AMALLAR
$amal = optional_param('amal', '', PARAM_ALPHAEXT);
if ($amal !== '' && confirm_sesskey()) {
    switch ($amal) {
        case 'izoh':
        case 'harakat':
        case 'otaona':
            xavotir::izoh($c, $men, required_param('matn', PARAM_TEXT), $amal);
            break;
        case 'biriktir':
            xavotir::biriktir($c, $men, required_param('kimga', PARAM_INT));
            break;
        case 'holat':
            xavotir::holat($c, $men, required_param('yangi', PARAM_ALPHA));
            break;
        case 'yop':
            xavotir::yop($c, $men, required_param('qarorturi', PARAM_ALPHA),
                required_param('matn', PARAM_TEXT));
            break;
    }
    redirect($qayt, $t('mur_saved'), 0, \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t('xv_karta'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('xv_karta'), '',
    html_writer::link(new moodle_url('/local/targetzenit/xavotirlar.php'),
        '← ' . $t('xv_panel'), ['class' => 'tz-dir-chip']),
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

$xavotirlar = xavotir::xavotirlar($caseid);
$qadamlar = xavotir::qadamlar($caseid);
$ismlar = ish::ismlar(array_merge(
    [(int) $c->masuluserid, (int) $c->yopganid, (int) $c->studentuserid],
    array_map(fn($x) => (int) $x->muallifid, $xavotirlar),
    array_map(fn($q) => (int) $q->userid, $qadamlar)));

$pill = fn(string $matn, string $cls = '') => html_writer::tag('span', s($matn),
    ['class' => 'tz-mur-pill' . ($cls ? ' ' . $cls : '')]);
$yopiq = $c->holat === 'yopiq';
$kechikdi = !$yopiq && (int) $c->muddat < time();

$pills = $pill($t('xv_h_' . $c->holat), $yopiq ? 'tz-mur-p-ok' : '')
    . $pill($c->kategoriya)
    . $pill($t('xv_d_' . $c->daraja), $c->daraja === 'yuqori' ? 'tz-mur-p-bad' : '');
if ((int) $c->maxfiy) {
    $pills .= $pill('🔒 ' . $t('xv_maxfiy'), 'tz-mur-p-warn');
}
if ($kechikdi) {
    $pills .= $pill($t('ii_f_kechikkan'), 'tz-mur-p-bad');
}
if ((int) $c->eskalatsiya) {
    $pills .= $pill($t('xv_eskalatsiya_' . $c->eskalatsiya), 'tz-mur-p-bad');
}
if ((int) $c->qaytaochildi) {
    $pills .= $pill($t('xv_qaytaochilgan'), 'tz-mur-p-warn');
}

$meta = [
    $t('xv_oquvchi') => html_writer::link(
        new moodle_url('/local/targetzenit/oquvchi360.php',
            ['userid' => (int) $c->studentuserid]),
        s($ismlar[(int) $c->studentuserid] ?? '') ?: s($c->sarlavha))
        . ($c->sinf ? ' · ' . s($c->sinf) : ''),
    $t('mur_owner') => s($ismlar[(int) $c->masuluserid] ?? '—'),
    $t('ii_muddat') => ish::sana((int) $c->muddat),
    $t('ii_berilgan') => ish::sana((int) $c->timecreated),
];
if ($yopiq) {
    $meta[$t('xv_yopdi')] = s($ismlar[(int) $c->yopganid] ?? '—') . ' · '
        . ish::sana((int) $c->yopilganvaqti) . ' · '
        . $t('xv_q_' . ($c->qarorturi ?: 'hal'));
}
$metahtml = '';
foreach ($meta as $lab => $val) {
    $metahtml .= html_writer::div(
        html_writer::tag('span', $lab, ['class' => 'tz-dir-lab']) . $val,
        'tz-mur-metaitem');
}
echo html_writer::div(
    html_writer::div(s($c->sarlavha), 'tz-mur-ism')
    . html_writer::div($pills, 'tz-mur-pills')
    . html_writer::div($metahtml, 'tz-mur-meta')
    . ($yopiq && $c->xulosa
        ? html_writer::div(format_text((string) $c->xulosa, FORMAT_PLAIN), 'tz-mur-yechim')
        : ''),
    'tz-mur-blok tz-ish-bosh');

// Ism maydoniga student kirmagan bo'lsa (ismlar faqat yuqoridagi ro'yxatdan) —
// qo'shimcha so'rov o'rniga sarlavhada bor. (ismlar ro'yxatiga qo'shamiz.)

// ---- xavotirlar lentasi
$ichi = '';
foreach ($xavotirlar as $x) {
    $ichi .= html_writer::div(
        html_writer::div(s($ismlar[(int) $x->muallifid] ?? '—') . ' · '
            . ish::sana((int) $x->timecreated) . ' · ' . $t('xv_d_' . $x->daraja)
            . ($x->manba === 'avto' ? ' · avto' : '')
            . ($x->holat === 'rad' ? ' · ' . $t('xv_h_rad_belgi') : ''), 'tz-dir-sub')
        . html_writer::div(format_text((string) $x->matn, FORMAT_PLAIN), 'tz-fb-text'),
        'tz-fb-item ' . ($x->holat === 'rad' ? 'tz-fb-tavsiya' : 'tz-fb-rahmat'));
}
echo html_writer::div(
    html_writer::div($t('xv_signallar', count($xavotirlar)), 'tz-dir-lab') . $ichi
    . html_writer::link(new moodle_url('/local/targetzenit/xavotir_yoz.php',
        ['studentid' => (int) $c->studentuserid]),
        '⚑ ' . $t('xv_yana'), ['class' => 'tz-dir-chip']),
    'tz-mur-sec');

// ---- amallar (mas'ul/nazorat)
$forma = function (string $amal, string $tugma, bool $matnli, string $hint = '',
                   array $extra = []) use ($qayt, $t) {
    $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
    foreach (['sesskey' => sesskey(), 'amal' => $amal] + $qayt->params() + $extra as $k => $v) {
        $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    if ($matnli) {
        $f .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 2,
            'class' => 'tz-fb-ctext', 'required' => 'required', 'placeholder' => $hint]);
    }
    $f .= html_writer::tag('button', $tugma, ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $f .= html_writer::end_tag('form');
    return $f;
};

if ($yurituvchi && !$yopiq) {
    $amallar = '';

    // Qayd turlari: izoh (fikr) / harakat (nima qilindi) / ota-ona suhbati.
    foreach (['harakat' => 'xv_harakat', 'otaona' => 'xv_otaona'] as $kod => $kalit) {
        $amallar .= html_writer::tag('details',
            html_writer::tag('summary', $t($kalit), ['class' => 'tz-dir-chip'])
            . $forma($kod, $t($kalit), true, $t($kalit . '_hint')),
            ['class' => 'tz-mur-tahrir']);
    }

    // Kuzatuvga / qayta ochish.
    $yangi = $c->holat === 'kuzatuvda' ? 'ochiq' : 'kuzatuvda';
    $amallar .= $forma('holat',
        $t($yangi === 'kuzatuvda' ? 'xv_kuzatuvga' : 'xv_qayta_och'),
        false, '', ['yangi' => $yangi]);

    // Qayta biriktirish: zavuchlar + psixologlar + o'quvchi tutori.
    $nomzodlar = [];
    foreach (['tzzam', 'tzpsixolog', 'tzdirektor'] as $rol) {
        foreach (bildirishnoma::rol_egalari($rol) as $uid) {
            $nomzodlar[$uid] = true;
        }
    }
    foreach (ish::oquvchi_guruhlari((int) $c->studentuserid) as $g) {
        $tid = (int) (\local_targetzenit\tutor::map(
            (string) \local_targetzenit\timetable::current_year())[$g] ?? 0);
        if ($tid) {
            $nomzodlar[$tid] = true;
        }
    }
    unset($nomzodlar[(int) $c->masuluserid]);
    if ($nomzodlar) {
        $nomlar = ish::ismlar(array_keys($nomzodlar));
        asort($nomlar);
        $opts = '';
        foreach ($nomlar as $uid => $nom) {
            if (isset($nomzodlar[$uid])) {
                $opts .= html_writer::tag('option', s($nom), ['value' => $uid]);
            }
        }
        $bf = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
        foreach (['sesskey' => sesskey(), 'amal' => 'biriktir'] + $qayt->params() as $k => $v) {
            $bf .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
        }
        $bf .= html_writer::tag('select', $opts, ['name' => 'kimga', 'class' => 'tz-dir-chip']);
        $bf .= html_writer::tag('button', $t('xv_biriktir'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        $bf .= html_writer::end_tag('form');
        $amallar .= html_writer::tag('details',
            html_writer::tag('summary', $t('xv_biriktir'), ['class' => 'tz-dir-chip']) . $bf,
            ['class' => 'tz-mur-tahrir']);
    }

    // Yopish: qaror turi + xulosa.
    $yf = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
    foreach (['sesskey' => sesskey(), 'amal' => 'yop'] + $qayt->params() as $k => $v) {
        $yf .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    $yf .= html_writer::tag('select',
        html_writer::tag('option', $t('xv_q_hal'), ['value' => 'hal'])
        . html_writer::tag('option', $t('xv_q_asossiz'), ['value' => 'asossiz']),
        ['name' => 'qarorturi', 'class' => 'tz-dir-chip']);
    $yf .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 3,
        'class' => 'tz-fb-ctext', 'required' => 'required',
        'placeholder' => $t('xv_xulosa_hint')]);
    $yf .= html_writer::tag('button', $t('xv_yop'),
        ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $yf .= html_writer::end_tag('form');
    $amallar .= html_writer::tag('details',
        html_writer::tag('summary', $t('xv_yop'), ['class' => 'tz-dir-chip']) . $yf,
        ['class' => 'tz-mur-tahrir']);

    echo html_writer::div(
        html_writer::div($t('ii_amallar'), 'tz-dir-lab') . $amallar, 'tz-mur-sec');
}

// ---- xronologiya + izoh
$ichi = '';
foreach ($qadamlar as $q) {
    $ichi .= html_writer::div(
        html_writer::div(s($ismlar[(int) $q->userid] ?? '—') . ' · '
            . ish::sana((int) $q->vaqt) . ' · ' . $t('xv_t_' . $q->turi), 'tz-dir-sub')
        . ($q->matn !== ''
            ? html_writer::div(format_text((string) $q->matn, FORMAT_PLAIN), 'tz-fb-text')
            : ''),
        'tz-fb-item ' . ($q->turi === 'eskalatsiya' ? 'tz-fb-tavsiya' : 'tz-fb-rahmat'));
}
echo html_writer::div(
    html_writer::div($t('ii_xronologiya'), 'tz-dir-lab') . $ichi
    . ($yurituvchi && !$yopiq
        ? $forma('izoh', $t('mur_addcomment'), true, $t('mur_commenthint'))
        : ''),
    'tz-mur-sec');

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
