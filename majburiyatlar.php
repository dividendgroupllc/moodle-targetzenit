<?php
// MAJBURIYATLAR — rahbar sahifasi (zavuch/direktor/CEO).
//
// Ikki qism: (1) KUNLIK MATRITSA — har davriy majburiyat bo'yicha kim
// topshirdi (vaqti/avto-xulosasi bilan), kim kutilmoqda, kim kechikdi;
// (2) BOSHQARUV — majburiyatlar ro'yxati va tahrir formasi: direktor yangi
// davriy hisobotni KOD YOZDIRMAY qo'shadi (9.1). O'chirish yo'q — faqat
// faol/o'chiq (tarix ishlari majburiyat nomiga bog'langan).

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\majburiyat;
use local_targetzenit\output\shell;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/majburiyatlar.php'));

$men = (int) $USER->id;
if (!ish::hammasi_mumkin($men)) {
    throw new moodle_exception('nopermissions', 'error', '', 'majburiyat');
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$sana = optional_param('sana', date('Y-m-d'), PARAM_RAW_TRIMMED);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
    $sana = date('Y-m-d');
}
$u = fn(array $p = []) => new moodle_url('/local/targetzenit/majburiyatlar.php', $p);

// --------------------------------------------------------------- AMALLAR
$amal = optional_param('amal', '', PARAM_ALPHA);
if ($amal !== '' && confirm_sesskey()) {
    if ($amal === 'saqla') {
        $d = (object) [
            'id' => optional_param('id', 0, PARAM_INT),
            'nom' => required_param('nom', PARAM_TEXT),
            'kimgaturi' => required_param('kimgaturi', PARAM_ALPHA),
            'kimga' => trim(optional_param('kimga', '', PARAM_TEXT)),
            'qabul' => trim(required_param('qabul', PARAM_TEXT)),
            'davr' => required_param('davr', PARAM_ALPHAEXT),
            'davrkun' => optional_param('davrkun', 0, PARAM_INT),
            'muddatsoat' => optional_param('muddatsoat', '18:00', PARAM_RAW_TRIMMED),
            'tekshiruv' => required_param('tekshiruv', PARAM_ALPHA),
            'avtokod' => optional_param('avtokod', '', PARAM_ALPHAEXT),
            'faylkerak' => optional_param('faylkerak', 0, PARAM_INT),
            'faol' => optional_param('faol', 1, PARAM_INT),
        ];
        majburiyat::saqla($d);
    } else if ($amal === 'faol') {
        $m = majburiyat::get(required_param('id', PARAM_INT));
        if ($m) {
            $m->faol = $m->faol ? 0 : 1;
            majburiyat::saqla($m);
        }
    }
    redirect($u(['sana' => $sana]), $t('mur_saved'), 0,
        \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t('maj_panel'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('maj_panel'), $t('maj_panel_sub'),
    html_writer::link(new moodle_url('/local/targetzenit/ishlarim.php'),
        '← ' . $t('ii_panel'), ['class' => 'tz-dir-chip']),
    shell::ish_menu());

echo html_writer::start_div('tz-mur tz-ish');

// ---- sana tanlagich
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr']);
echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana',
    'value' => $sana, 'class' => 'tz-ish-kirit tz-ish-sana']);
echo html_writer::tag('button', $t('mur_apply'),
    ['type' => 'submit', 'class' => 'tz-mur-btn']);
echo html_writer::end_tag('form');

// ---- KUNLIK MATRITSA
$matritsa = majburiyat::matritsa($sana);
if (!$matritsa) {
    echo html_writer::div($t('maj_bosh'), 'tz-dir-none');
}
$ismlar = [];
foreach ($matritsa as $blok) {
    foreach ($blok->qatorlar as $r) {
        $ismlar[] = (int) $r->ijrochiid;
    }
}
$ismlar = ish::ismlar($ismlar);
$now = time();
foreach ($matritsa as $blok) {
    $qatorlar = '';
    $yopiq = 0;
    foreach ($blok->qatorlar as $r) {
        $och = in_array($r->holat, ['yangi', 'korildi', 'jarayonda', 'bajarildi'], true);
        if ($r->holat === 'yopiq') {
            $yopiq++;
            $belgi = html_writer::tag('span',
                '✓ ' . userdate((int) $r->yopilganvaqti,
                    get_string('strftimetime24', 'langconfig')),
                ['class' => 'tz-dir-t-pos']);
        } else if ($och && (int) $blok->muddat < $now) {
            $belgi = html_writer::tag('span', '● ' . $t('ii_f_kechikkan'),
                ['class' => 'tz-dir-t-neg']);
        } else if ($och) {
            $belgi = html_writer::tag('span', '… ' . $t('maj_kutilmoqda'),
                ['class' => 'tz-dir-sub']);
        } else {
            $belgi = html_writer::tag('span', $t(ish::holat_kaliti($r->holat)),
                ['class' => 'tz-dir-sub']);
        }
        $qatorlar .= html_writer::tag('tr',
            html_writer::tag('td', s($ismlar[(int) $r->ijrochiid] ?? '—'))
            . html_writer::tag('td', $belgi)
            . html_writer::tag('td', html_writer::link(
                new moodle_url('/local/targetzenit/ish.php',
                    ['id' => (int) $r->ishid, 'ijro' => (int) $r->id]),
                $t('ii_ochish'), ['class' => 'tz-dir-chip'])));
    }
    echo html_writer::div(
        html_writer::div(s($blok->nom) . ' — '
            . $yopiq . '/' . count($blok->qatorlar)
            . ' · ' . $t('ii_muddat') . ' '
            . userdate($blok->muddat, get_string('strftimetime24', 'langconfig')),
            'tz-dir-lab')
        . html_writer::div(html_writer::tag('table',
            html_writer::tag('tbody', $qatorlar), ['class' => 'tz-dir-table']),
            'tz-dir-tablewrap'),
        'tz-mur-sec');
}

// ---- BOSHQARUV
echo html_writer::div($t('maj_boshqaruv'), 'tzp-h1');
echo html_writer::div($t('maj_boshqaruv_sub'), 'tz-dir-sub');

$forma = function (?stdClass $m) use ($t, $sana) {
    $v = fn($k, $d = '') => $m ? s((string) ($m->{$k} ?? $d)) : $d;
    $sel = function (string $nom, array $variantlar, string $joriy) {
        $o = '';
        foreach ($variantlar as $kod => $lab) {
            $o .= html_writer::tag('option', $lab, array_merge(['value' => $kod],
                (string) $kod === $joriy ? ['selected' => 'selected'] : []));
        }
        return html_writer::tag('select', $o, ['name' => $nom, 'class' => 'tz-dir-chip']);
    };
    $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-ish-forma']);
    foreach (['sesskey' => sesskey(), 'amal' => 'saqla', 'sana' => $sana,
              'id' => $m->id ?? 0] as $k => $val) {
        $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $val]);
    }
    $f .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'nom',
        'required' => 'required', 'class' => 'tz-ish-kirit',
        'placeholder' => $t('maj_nom'), 'value' => $v('nom')]);
    $f .= html_writer::div($t('maj_kimga_hint'), 'tz-dir-sub');
    $f .= $sel('kimgaturi', [
            'tutor' => $t('maj_kimga_tutor'),
            'rol' => $t('maj_kimga_rol'),
            'odam' => $t('maj_kimga_odam'),
        ], $m->kimgaturi ?? 'rol');
    $f .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'kimga',
        'class' => 'tz-ish-kirit tz-ish-sana', 'placeholder' => 'tzpsixolog / 123',
        'value' => $v('kimga')]);
    $f .= html_writer::div($t('maj_qabul_hint'), 'tz-dir-sub');
    $f .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'qabul',
        'required' => 'required', 'class' => 'tz-ish-kirit',
        'placeholder' => 'rol:tzzam,rol:tzdirektor', 'value' => $v('qabul')]);
    $f .= $sel('davr', [
            'har_ish_kuni' => $t('maj_davr_kun'),
            'haftalik' => $t('maj_davr_hafta'),
            'oylik' => $t('maj_davr_oy'),
        ], $m->davr ?? 'har_ish_kuni');
    $f .= html_writer::empty_tag('input', ['type' => 'number', 'name' => 'davrkun',
        'min' => 0, 'max' => 28, 'class' => 'tz-ish-kirit tz-ish-sana',
        'title' => $t('maj_davrkun_hint'), 'value' => $v('davrkun', '0')]);
    $f .= html_writer::empty_tag('input', ['type' => 'time', 'name' => 'muddatsoat',
        'class' => 'tz-ish-kirit tz-ish-sana', 'value' => $v('muddatsoat', '18:00')]);
    $f .= $sel('tekshiruv', ['avto' => $t('maj_t_avto'), 'qolda' => $t('maj_t_qolda')],
        $m->tekshiruv ?? 'qolda');
    $f .= $sel('avtokod', ['' => '—'] + array_combine(
            majburiyat::AVTO_KODLAR, majburiyat::AVTO_KODLAR),
        (string) ($m->avtokod ?? ''));
    $f .= html_writer::tag('label',
        html_writer::empty_tag('input', array_merge(['type' => 'checkbox',
            'name' => 'faylkerak', 'value' => 1],
            !empty($m->faylkerak) ? ['checked' => 'checked'] : []))
        . ' ' . $t('ii_faylkerak'), ['class' => 'tz-ish-check']);
    $f .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'faol',
        'value' => $m->faol ?? 1]);
    $f .= html_writer::tag('button', $t('mur_apply'),
        ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $f .= html_writer::end_tag('form');
    return $f;
};

foreach (majburiyat::royxat(false) as $m) {
    $pill = html_writer::tag('span',
        $m->faol ? $t('maj_faol') : $t('maj_ochiq_emas'),
        ['class' => 'tz-mur-pill' . ($m->faol ? ' tz-mur-p-ok' : '')]);
    $togglef = html_writer::start_tag('form', ['method' => 'post',
        'style' => 'display:inline']);
    foreach (['sesskey' => sesskey(), 'amal' => 'faol', 'id' => $m->id,
              'sana' => $sana] as $k => $val) {
        $togglef .= html_writer::empty_tag('input',
            ['type' => 'hidden', 'name' => $k, 'value' => $val]);
    }
    $togglef .= html_writer::tag('button',
        $m->faol ? $t('maj_toxtat') : $t('maj_yoq'),
        ['type' => 'submit', 'class' => 'tz-dir-chip']);
    $togglef .= html_writer::end_tag('form');

    echo html_writer::tag('details',
        html_writer::tag('summary',
            html_writer::div(s($m->nom), 'tz-mur-ism')
            . html_writer::div(s($m->davr) . ' · ' . s($m->muddatsoat)
                . ' · ' . s($m->tekshiruv . ($m->avtokod ? ':' . $m->avtokod : '')),
                'tz-dir-sub')
            . html_writer::div($pill, 'tz-mur-pills'),
            ['class' => 'tz-mur-sum'])
        . html_writer::div($togglef, 'tz-dir-actions')
        . $forma($m),
        ['class' => 'tz-mur-blok']);
}

echo html_writer::tag('details',
    html_writer::tag('summary', '+ ' . $t('maj_yangi'), ['class' => 'tz-dir-chip'])
    . $forma(null),
    ['class' => 'tz-mur-blok tz-mur-tahrir']);

echo html_writer::end_div();
shell::end();
echo $OUTPUT->footer();
