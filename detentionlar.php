<?php
// DETENTION JURNALI — darsdan keyin qoldirilganlar ro'yxati.
//
// NEGA KERAK: dars kokpitidagi tugma yozuvni YARATADI, lekin kechqurun
// detentionni kimdir OLIB BORADI — u kim kelishi kerakligini va kim kelmaganini
// shu yerdan ko'radi/belgilaydi. Bu sahifasiz detention yozuvlari "yozib
// qo'yilgan, lekin hech kim ko'rmaydigan" ma'lumot bo'lib qolardi.
//
// KIM KO'RADI: dars o'tadigan o'qituvchi (o'zi qoldirganlarini ko'rishi
// kerak) va rahbariyat/zavuch (`viewteachers`). Davomat belgilash ham shu
// ikkisiga: detention navbatchisi — o'qituvchilardan biri.
//
// KELMAGAN O'QUVCHI: holat `kelmadi` bo'lib qoladi — tutor/zavuch buni
// o'quvchi kartasida (oquvchi360) ko'radi va keyingi chorani o'zi tanlaydi.

require(__DIR__ . '/../../config.php');

use local_targetzenit\detention;

require_login();

$sana = optional_param('sana', date('Y-m-d'), PARAM_TEXT);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sana)) {
    $sana = date('Y-m-d');
}

$context = context_system::instance();
$rahbar = has_capability('local/targetzenit:viewteachers', $context);
if (!$rahbar && !\local_targetzenit\teacher::has_any((int) $USER->id)) {
    throw new moodle_exception('nopermissions', 'error', '',
        get_string('det_nav', 'local_targetzenit'));
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/detentionlar.php', ['sana' => $sana]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('det_nav', 'local_targetzenit'));
$PAGE->requires->css('/local/targetzenit/styles.css');

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

// -------------------------------------------------------------- DAVOMAT
// Bitta forma butun ro'yxatni yuboradi: navbatchi bir martada belgilab,
// bir marta saqlaydi (qator-qator so'rov yubormaydi).
if (optional_param('belgila', 0, PARAM_INT) && confirm_sesskey()) {
    $holatlar = optional_param_array('holat', [], PARAM_ALPHA);
    foreach (detention::kun($sana) as $r) {
        if (!empty($holatlar[$r->detid])) {
            detention::belgila((int) $r->detid, $holatlar[$r->detid], (int) $USER->id);
        }
    }
    redirect($PAGE->url, $t('det_saqlandi'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// --------------------------------------------------- BITTA YOZUVNI BEKOR
if ($bekor = optional_param('bekor', 0, PARAM_INT)) {
    require_sesskey();
    detention::bekor($bekor, (int) $USER->id);
    redirect($PAGE->url, $t('det_bekor_qilindi'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

\local_targetzenit\output\maket::boshla('detention');
echo html_writer::start_div('tz-oqp', ['style' => 'max-width:1180px;margin:0 auto']);
echo html_writer::div($t('det_nav'), 'tzp-h1');
echo html_writer::div($t('det_jurnal_sub'), 'tzp-sub');

// Kun tanlagich — oldingi / keyingi kun va sana katagi.
$kunurl = fn(string $d) => new moodle_url('/local/targetzenit/detentionlar.php', ['sana' => $d]);
echo html_writer::div(
    html_writer::link($kunurl(date('Y-m-d', strtotime($sana . ' -1 day'))), '‹',
        ['class' => 'tzp-btn'])
    . html_writer::tag('b', userdate(strtotime($sana), '%d-%B, %A'),
        ['style' => 'margin:0 10px'])
    . html_writer::link($kunurl(date('Y-m-d', strtotime($sana . ' +1 day'))), '›',
        ['class' => 'tzp-btn'])
    . html_writer::link($kunurl(date('Y-m-d')), $t('det_bugun'),
        ['class' => 'tzp-btn', 'style' => 'margin-left:10px']),
    'tzp-datebar');

$rows = detention::kun($sana);
if (!$rows) {
    echo html_writer::div($t('det_bosh_kun'), 'tz-dir-none');
    echo html_writer::end_div();
    \local_targetzenit\output\maket::tugat();
    exit;
}

echo html_writer::start_tag('form', ['method' => 'post',
    'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
    'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'belgila',
    'value' => 1]);

$tbl = new html_table();
$tbl->head = ['#', $t('student'), $t('det_club_col'), $t('det_col_sabab'),
    $t('det_col_bergan'), $t('attendance'), ''];
$tbl->attributes['class'] = 'generaltable tz-dars';
$n = 0;
foreach ($rows as $r) {
    $n++;
    $tugmalar = '';
    foreach (['keldi', 'kelmadi'] as $h) {
        $id = "h-{$r->detid}-{$h}";
        $tugmalar .= html_writer::empty_tag('input', [
                'type' => 'radio', 'name' => "holat[{$r->detid}]", 'value' => $h,
                'id' => $id, 'class' => 'tz-radio',
            ] + ($r->holat === $h ? ['checked' => 'checked'] : []));
        $tugmalar .= html_writer::tag('label', detention::holat_label($h),
            ['for' => $id, 'class' => 'tz-att-label tz-att-'
                . ($h === 'keldi' ? 'present' : 'absent')]);
    }
    $tbl->data[] = [
        $n,
        $OUTPUT->user_picture($r, ['size' => 28, 'link' => false]) . ' '
            . html_writer::link(new moodle_url('/local/targetzenit/oquvchi360.php',
                ['userid' => $r->id]), fullname($r)),
        html_writer::tag('b', s((string) ($r->clubname ?: '—')))
            . html_writer::tag('small',
                ' · ' . (string) $r->boshvaqt . '–' . (string) $r->tugashvaqt
                . ($r->xona ? ' · ' . s((string) $r->xona) : '')
                . (trim(($r->mfirst ?? '') . ($r->mlast ?? '')) !== ''
                    ? ' · ' . s(trim(($r->mfirst ?? '') . ' ' . ($r->mlast ?? ''))) : '')),
        detention::sabab_label((string) $r->sabab)
            . ($r->coursename ? html_writer::tag('small',
                ' · ' . format_string($r->coursename)) : '')
            . ($r->izoh ? html_writer::div(s((string) $r->izoh), 'tz-dl-topic') : ''),
        s(trim(($r->tfirst ?? '') . ' ' . ($r->tlast ?? ''))),
        html_writer::div($tugmalar, 'tz-att-group'),
        html_writer::link(new moodle_url($PAGE->url,
            ['bekor' => $r->detid, 'sesskey' => sesskey()]),
            $t('det_bekor'), ['class' => 'text-muted small']),
    ];
}
echo html_writer::div(html_writer::table($tbl), 'tz-scroll');
echo html_writer::div(html_writer::empty_tag('input', [
    'type' => 'submit', 'value' => get_string('savechanges'),
    'class' => 'btn btn-primary']), 'my-3');
echo html_writer::end_tag('form');

echo html_writer::end_div();
\local_targetzenit\output\maket::tugat();
