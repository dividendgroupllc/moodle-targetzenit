<?php
// PSIXOLOG PANELI — butun maktab (1–11 sinf + xodimlar) bilan ishlash:
// individual suhbat qaydlari, muammolar (case), test/so'rovnoma, statistika.
// PSIXOLOG_ARXITEKTURA.md.
//
// MAXFIYLIK: suhbat/case MATNI faqat `local/targetzenit:psixolog` ruxsati
// borga. Rahbariyat (`viewteachers`) faqat `stat` ko'rinishini ochadi —
// sonlar, matn va ism YO'Q (foydalanuvchi qarori, 2026-11-21).

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\output\maket;
use local_targetzenit\output\shell;
use local_targetzenit\psixolog;

require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/psixolog.php'));

$psixologmi = has_capability('local/targetzenit:psixolog', $context);
$rahbarmi = has_capability('local/targetzenit:viewteachers', $context);

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

if (!$psixologmi && !$rahbarmi) {
    // `shell::setup()` ATAYLAB chaqirilmaydi — embedded maketda ruxsati
    // yo'q odam menyusiz qamalib qoladi (murojaat.php bilan bir xil).
    $PAGE->set_title($t('psix_panel'));
    $PAGE->set_heading($t('psix_panel'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification($t('psix_noaccess'), 'error');
    echo $OUTPUT->footer();
    exit;
}

$view = optional_param('view', $psixologmi ? 'bugun' : 'stat', PARAM_ALPHA);
if (!$psixologmi) {
    $view = 'stat';                       // rahbariyatga faqat statistika.
}

$kurs = psixolog::kurs();

// --------------------------------------------------------------- AMALLAR
// Hammasi POST + sesskey (GET bilan yozish brauzer prefetch'ida ham ishlardi).
$amal = optional_param('amal', '', PARAM_ALPHA);
if ($amal !== '' && $psixologmi && confirm_sesskey()) {

    $qayt = new moodle_url('/local/targetzenit/psixolog.php',
        ['view' => optional_param('qayt', $view, PARAM_ALPHA)]);

    switch ($amal) {
        case 'suhbat':
            $uid = required_param('userid', PARAM_INT);
            $odam = core_user::get_user($uid, '*', MUST_EXIST);
            $sana = strtotime(optional_param('sana', '', PARAM_TEXT)) ?: time();
            $caseid = optional_param('caseid', 0, PARAM_INT);
            psixolog::suhbat_qosh($uid, psixolog::persontype($odam), $sana,
                required_param('turi', PARAM_ALPHA),
                required_param('matn', PARAM_TEXT),
                optional_param('tavsiya', '', PARAM_TEXT), $caseid);
            if ($caseid) {
                $qayt->params(['view' => 'caselar', 'ochiq' => $caseid]);
            }
            break;

        case 'suhbatochir':
            psixolog::suhbat_ochir(required_param('id', PARAM_INT));
            break;

        case 'caseadd':
            $uid = required_param('userid', PARAM_INT);
            $odam = core_user::get_user($uid, '*', MUST_EXIST);
            $id = psixolog::case_qosh($uid, psixolog::persontype($odam),
                required_param('sarlavha', PARAM_TEXT),
                optional_param('tavsif', '', PARAM_TEXT),
                required_param('manba', PARAM_ALPHA),
                required_param('muhimlik', PARAM_ALPHA));
            $qayt->params(['view' => 'caselar', 'ochiq' => $id]);
            break;

        case 'caseholat':
            $id = required_param('id', PARAM_INT);
            psixolog::case_holat($id, required_param('holat', PARAM_ALPHA));
            $qayt->params(['view' => 'caselar', 'ochiq' => $id]);
            break;

        case 'caseyop':
            $id = required_param('id', PARAM_INT);
            psixolog::case_yop($id, required_param('xulosa', PARAM_TEXT));
            $qayt->params(['view' => 'caselar', 'ochiq' => $id]);
            break;

        // ------------------------- tashqi (qog'oz) test natijalari
        case 'testadd':
            $sana = strtotime(optional_param('sana', '', PARAM_TEXT)) ?: time();
            $id = psixolog::test_qosh(required_param('nomi', PARAM_TEXT), $sana,
                optional_param('izoh', '', PARAM_TEXT));
            // Yaratilgach to'g'ri natija kiritishga o'tiladi — psixologning
            // navbatdagi ishi aynan shu.
            $qayt->params(['view' => 'natija', 'test' => $id]);
            break;

        case 'testochir':
            psixolog::test_ochir(required_param('id', PARAM_INT));
            $qayt->params(['view' => 'testlar']);
            break;

        // ----------------- ONLAYN test/so'rovnoma sehrgari (bitta tizim):
        // Test -> imtihon::yarat (quiz) + imtihon_savol.php (o'qituvchi bilan
        // AYNAN bir); So'rovnoma -> feedback + /mod/feedback/edit.php.
        case 'testyarat':
            if (!$kurs) {
                redirect(new moodle_url('/local/targetzenit/psixolog.php',
                    ['view' => 'testlar']));
            }
            $oila = optional_param('oila', 'test', PARAM_ALPHA);     // test|sorov
            $tnom = required_param('nomi', PARAM_TEXT);
            $topen = strtotime((string) optional_param('ochiladi', '', PARAM_TEXT)) ?: 0;
            $tclose = strtotime((string) optional_param('yopiladi', '', PARAM_TEXT)) ?: 0;
            $tshuffle = optional_param('shuffle', 0, PARAM_INT);
            $tanonim = optional_param('anonim', 0, PARAM_INT);
            $tguruh = optional_param_array('guruh', [], PARAM_INT);

            if ($oila === 'sorov') {
                $cmid = psixolog::sorov_yarat((int) $kurs->id, $tnom, $topen, $tclose,
                    (bool) $tanonim, $tguruh);
                if ($cmid) {
                    redirect(new moodle_url('/mod/feedback/edit.php',
                        ['id' => $cmid, 'mode' => 'questions']));
                }
                redirect(new moodle_url('/local/targetzenit/psixolog.php',
                    ['view' => 'testlar']), $t('psix_tw_fail'), null,
                    \core\output\notification::NOTIFY_ERROR);
            } else {
                $created = \local_targetzenit\imtihon::yarat([
                    'oila' => 'test', 'courseid' => (int) $kurs->id, 'name' => $tnom,
                    'timeopen' => $topen, 'grade' => 100, 'duration_min' => 0,
                    'attempts' => 1, 'shuffle' => $tshuffle, 'review' => 'closed',
                    'behaviour' => 'deferredfeedback',
                ]);
                if ($created) {
                    if ($tclose) {
                        $DB->set_field('quiz', 'timeclose', $tclose,
                            ['id' => $created->instance]);
                    }
                    psixolog::qamrov_qoy((int) $created->coursemodule, (int) $kurs->id,
                        $tguruh);
                    redirect(new moodle_url('/local/targetzenit/imtihon_savol.php',
                        ['cmid' => (int) $created->coursemodule]));
                }
                redirect(new moodle_url('/local/targetzenit/psixolog.php',
                    ['view' => 'testlar']),
                    $t('psix_tw_fail') . (\local_targetzenit\imtihon::$xato !== ''
                        ? ' — ' . \local_targetzenit\imtihon::$xato : ''),
                    null, \core\output\notification::NOTIFY_ERROR);
            }
            break;

        // ----------------- uchrashuv belgilash (chat _uchrashuv ustida)
        case 'uchrashuvbelgila':
            $uid = required_param('userid', PARAM_INT);
            core_user::get_user($uid, '*', MUST_EXIST);
            $sana = strtotime((string) optional_param('usana', '', PARAM_TEXT)) ?: 0;
            if ($sana) {
                $convid = \local_targetzenit\chat::shaxsiy($uid);
                \local_targetzenit\chat::uchrashuv_yarat($convid, (int) $USER->id, $sana,
                    optional_param('ujoy', '', PARAM_TEXT),
                    optional_param('uizoh', '', PARAM_TEXT));
            }
            $qayt->params(['view' => 'uchrashuvlar']);
            break;

        case 'uchrashuvbekor':
            \local_targetzenit\chat::uchrashuv_holat(
                required_param('id', PARAM_INT), 'bekor');
            $qayt->params(['view' => 'uchrashuvlar']);
            break;

        case 'natijasaqla':
            $testid = required_param('test', PARAM_INT);
            if (!psixolog::test_get($testid)) {
                throw new moodle_exception('invalidrecord', 'error');
            }
            // Setkadagi qatorlar `ids` da keladi; maydon nomlari ball_<id> /
            // izoh_<id> — Moodle formasida massiv kalit qoidasi ([a-z0-9_-])
            // buzilmasin (jurnal saboqlari, 0.9.4).
            $ids = array_filter(array_map('intval',
                explode(',', optional_param('ids', '', PARAM_SEQUENCE))));
            foreach ($ids as $uid) {
                psixolog::natija_saqla($testid, $uid,
                    optional_param('ball_' . $uid, '', PARAM_TEXT),
                    optional_param('izoh_' . $uid, '', PARAM_TEXT));
            }
            $qayt->params(['view' => 'natija', 'test' => $testid,
                'guruh' => optional_param('guruh', 0, PARAM_INT),
                'saqlandi' => 1]);
            break;
    }
    redirect($qayt);
}

// ---------------------------------------------------------- yordamchilar

/** Yashirin maydonlar — amal formalarida (murojaat naqshi). */
function tz_psix_hidden(string $amal, array $maydonlar = []): string {
    $h = '';
    foreach (['sesskey' => sesskey(), 'amal' => $amal] + $maydonlar as $k => $v) {
        $h .= html_writer::empty_tag('input',
            ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    return $h;
}

/** Oddiy select (html_writer::select ning `nothing` tuzog'isiz). */
function tz_psix_select(string $nom, array $opts, string $joriy,
                         ?string $bosh = null): string {
    $o = '';
    if ($bosh !== null) {
        $o .= html_writer::tag('option', s($bosh), ['value' => '']);
    }
    foreach ($opts as $k => $v) {
        $attr = ['value' => s((string) $k)];
        if ((string) $k === $joriy) {
            $attr['selected'] = 'selected';
        }
        $o .= html_writer::tag('option', s((string) $v), $attr);
    }
    return html_writer::tag('select', $o, ['name' => $nom]);
}

/** Yangi suhbat qaydi formasi (odam oldindan tanlangan holda). */
function tz_psix_suhbat_form(stdClass $odam, int $caseid, string $qayt): string {
    $t = fn(string $k) => get_string($k, 'local_targetzenit');

    $turlar = [];
    foreach (psixolog::SUHBAT_TURLARI as $k) {
        $turlar[$k] = $t('psix_t_' . $k);
    }

    $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-form']);
    $f .= tz_psix_hidden('suhbat', ['userid' => $odam->id, 'caseid' => $caseid,
        'qayt' => $qayt]);
    $f .= html_writer::div(html_writer::tag('b', s(fullname($odam))), 'tz-mur-ism');
    $f .= html_writer::start_div('tz-mur-filtr');
    $f .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana',
        'value' => date('Y-m-d')]);
    $f .= tz_psix_select('turi', $turlar, 'individual');
    $f .= html_writer::end_div();
    $f .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 4,
        'required' => 'required', 'class' => 'tz-fb-ctext',
        'placeholder' => $t('psix_talk_text')]);
    $f .= html_writer::tag('textarea', '', ['name' => 'tavsiya', 'rows' => 2,
        'class' => 'tz-fb-ctext', 'placeholder' => $t('psix_talk_advice')]);
    $f .= html_writer::div($t('psix_confidential'), 'tz-mur-ogoh');
    $f .= html_writer::tag('button', $t('psix_save'),
        ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $f .= html_writer::end_tag('form');
    return $f;
}

// --------------------------------------------------------------- QOBIQ
// PSIXOLOG — yangi UI (maket, o'qituvchi portali dizayni); RAHBARIYAT
// (faqat stat) — eski Edulytics qobig'i.
$sub = $kurs ? format_string($kurs->fullname) : $t('psix_nokurs_short');
$tugat = function() use ($psixologmi) {
    global $OUTPUT;
    if ($psixologmi) {
        maket::tugat();
    } else {
        shell::end();
        echo $OUTPUT->footer();
    }
};

if ($psixologmi) {
    $PAGE->set_pagelayout('embedded');
    $PAGE->set_title($t('psix_panel'));
    $PAGE->requires->css('/local/targetzenit/styles.css');
    maket::boshla($view === 'natija' ? 'testlar' : $view);
} else {
    shell::setup($PAGE, $t('psix_panel'));
    echo $OUTPUT->header();
    shell::start_menu($view === 'natija' ? 'testlar' : $view,
        $t('psix_panel'), $sub, '', shell::psix_menu());
}

echo html_writer::start_div('tz-mur');

$pill = fn(string $matn, string $cls = '') => html_writer::tag('span', s($matn),
    ['class' => 'tz-mur-pill' . ($cls ? ' ' . $cls : '')]);
$selfurl = fn(array $p = []) => new moodle_url('/local/targetzenit/psixolog.php', $p);

$turi_nomi = fn(string $k) => $t('psix_t_' . $k);
$manba_nomi = fn(string $k) => $t('psix_src_' . $k);
$muhim_nomi = fn(string $k) => $t('psix_imp_' . $k);
$holat_nomi = fn(string $k) => $t('psix_st_' . $k);

// Maket sarlavhasi (tzp-h1 + tzp-sub) — har bo'lim boshida (mockupdagidek).
$sarbar = function (string $h1, string $sub = '') {
    echo html_writer::div(s($h1), 'tzp-h1');
    if ($sub !== '') {
        echo html_writer::div(s($sub), 'tzp-sub');
    }
};
// Maxfiylik banneri — suhbat/case/test bo'limlarida.
$maxfiy = fn() => html_writer::div($t('psix_mx_banner'), 'tz-sh-maxfiy');

switch ($view) {

// ============================================================ ISH STOLI (BUGUN)
case 'bugun':
    $st = psixolog::stat($kurs);
    $cs = $st['caselar'];
    echo html_writer::div($t('psix_hi', s($USER->firstname)), 'tzp-h1');
    echo html_writer::div($t('psix_dash_sub'), 'tzp-sub');

    $tile = fn($n, $lab, $cls) => html_writer::div(
        html_writer::tag('span', (string) $n, ['class' => 'tz-stat-num'])
        . html_writer::tag('span', $lab, ['class' => 'tz-stat-lab']), 'tz-stat ' . $cls);
    echo html_writer::div(
        $tile((int) $cs['ochiq'], $t('psix_dash_open'), (int) $cs['ochiq'] ? 'tz-stat-warn' : '')
        . $tile((int) $cs['yopildi'], $t('psix_dash_closed'), 'tz-stat-ok')
        . $tile((int) $st['jami'], $t('psix_dash_talks'), ''),
        'tz-statgrid');

    $ochiq = psixolog::caselar('ochiq');
    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('psix_dash_attention')
        . ' ' . html_writer::tag('span', count($ochiq), ['class' => 'tzp-cnt']), 'tzp-h3');
    foreach (array_slice($ochiq, 0, 5) as $c) {
        echo html_writer::div(
            html_writer::div(
                html_writer::tag('b', s($c->sarlavha)) . ' '
                . html_writer::tag('span', $muhim_nomi($c->muhimlik), ['class' => 'tz-spill tz-spill-a'])
                . html_writer::div(s(fullname($c)) . ' · ' . $manba_nomi($c->manba), 'tz-dl-topic'),
                'tz-dl-main'),
            'tz-dlrow');
    }
    if (!$ochiq) {
        echo html_writer::div('—', 'tzp-sub');
    }
    echo html_writer::end_div();

    echo html_writer::start_div('tz-subnav');
    foreach (['oquvchilar' => 'psix_nav_people', 'caselar' => 'psix_nav_cases',
              'testlar' => 'psix_nav_tests', 'uchrashuvlar' => 'psix_nav_meet'] as $v => $l) {
        echo html_writer::link($selfurl(['view' => $v]),
            get_string($l, 'local_targetzenit'), ['class' => 'tz-subtab']);
    }
    echo html_writer::end_div();
    break;

// ============================================================ UCHRASHUVLAR
case 'uchrashuvlar':
    $sarbar($t('psix_nav_meet'), $t('psix_sub_talks'));

    // Belgilash — odam ro'yxatdan tanlab kelinganda (suhbat/case naqshi).
    $uid = optional_param('userid', 0, PARAM_INT);
    if ($uid && ($odam = core_user::get_user($uid))) {
        $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-form']);
        $f .= tz_psix_hidden('uchrashuvbelgila', ['userid' => $uid, 'qayt' => 'uchrashuvlar']);
        $f .= html_writer::div(html_writer::tag('b',
            $t('psix_meet_with', s(fullname($odam)))), 'tz-mur-ism');
        $f .= html_writer::start_div('tz-mur-filtr');
        $f .= html_writer::empty_tag('input', ['type' => 'datetime-local',
            'name' => 'usana', 'required' => 'required']);
        $f .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'ujoy',
            'placeholder' => $t('psix_meet_place')]);
        $f .= html_writer::end_div();
        $f .= html_writer::tag('textarea', '', ['name' => 'uizoh', 'rows' => 2,
            'class' => 'tz-fb-ctext', 'placeholder' => $t('psix_meet_note2')]);
        $f .= html_writer::tag('button', $t('psix_meet_schedule'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        $f .= html_writer::end_tag('form');
        echo html_writer::tag('details',
            html_writer::tag('summary', $t('psix_meet_schedule'), ['class' => 'tz-mur-sum'])
            . $f, ['open' => 'open', 'class' => 'tz-mur-blok']);
    } else {
        echo html_writer::div($t('psix_meet_pick') . ' '
            . html_writer::link($selfurl(['view' => 'oquvchilar']),
                $t('psix_nav_people'), ['class' => 'tz-dir-chip']), 'tz-mur-ogoh');
    }

    // Kelayotgan uchrashuvlar — psixolog a'zo bo'lgan, bekor qilinmaganlari.
    $t0 = strtotime('today');
    $uchr = $DB->get_records_sql("
        SELECT u.*,
               (SELECT " . $DB->sql_concat('usr.firstname', "' '", 'usr.lastname') . "
                  FROM {message_conversation_members} mm
                  JOIN {user} usr ON usr.id = mm.userid
                 WHERE mm.conversationid = u.conversationid AND mm.userid <> :me2
                 ORDER BY mm.id LIMIT 1) AS boshqa
          FROM {local_targetzenit_uchrashuv} u
          JOIN {message_conversation_members} m ON m.conversationid = u.conversationid
         WHERE m.userid = :me AND u.sana >= :a AND u.holat <> 'bekor'
      ORDER BY u.sana",
        ['me' => (int) $USER->id, 'me2' => (int) $USER->id, 'a' => $t0]);

    echo html_writer::start_div('tzp-card');
    echo html_writer::div($t('psix_meet_upcoming'), 'tzp-h3');
    if (!$uchr) {
        echo html_writer::div($t('psix_meet_none'), 'tzp-sub');
    }
    foreach ($uchr as $u) {
        $pillh = $u->holat === 'tasdiq'
            ? $pill($t('psix_meet_confirmed'), 'tz-mur-p-ok')
            : $pill($t('psix_meet_pending'), 'tz-mur-p-warn');
        $bekor = html_writer::start_tag('form', ['method' => 'post',
            'style' => 'display:inline',
            'onsubmit' => "return confirm(" . json_encode($t('psix_meet_cancel') . '?') . ")"]);
        $bekor .= tz_psix_hidden('uchrashuvbekor', ['id' => $u->id, 'qayt' => 'uchrashuvlar']);
        $bekor .= html_writer::tag('button', $t('psix_meet_cancel'),
            ['type' => 'submit', 'class' => 'tz-dir-chip']);
        $bekor .= html_writer::end_tag('form');
        echo html_writer::div(
            html_writer::tag('b', userdate((int) $u->sana,
                get_string('strftimedaydatetime', 'langconfig')))
            . (trim((string) $u->boshqa) !== '' ? ' · ' . s(trim($u->boshqa)) : '')
            . ((string) $u->joy !== '' ? ' · ' . s($u->joy) : '')
            . ' ' . $pillh
            . ' · ' . html_writer::link(new moodle_url('/local/targetzenit/muloqot.php',
                ['conv' => (int) $u->conversationid]), $t('psix_open_chat'))
            . ' ' . $bekor, 'tz-kv');
    }
    echo html_writer::end_div();
    break;

// ============================================================ O'QUVCHILAR
case 'oquvchilar':
default:
    $sarbar($t('psix_nav_people'), $t('psix_sub_people'));
    if (!$kurs) {
        echo $OUTPUT->notification($t('psix_nokurs'), 'warning');
        break;
    }

    $guruhid = optional_param('guruh', 0, PARAM_INT);
    $qidiruv = trim(optional_param('q', '', PARAM_TEXT));
    $guruhlar = psixolog::guruhlar((int) $kurs->id);

    // Filtr formasi (GET).
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view',
        'value' => 'oquvchilar']);
    echo tz_psix_select('guruh', $guruhlar, (string) $guruhid, $t('psix_allgroups'));
    echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q',
        'value' => $qidiruv, 'placeholder' => $t('psix_search')]);
    echo html_writer::tag('button', $t('mur_apply'),
        ['type' => 'submit', 'class' => 'tz-mur-btn']);
    echo html_writer::end_tag('form');

    if (!$guruhid && $qidiruv === '') {
        echo html_writer::div($t('psix_pickgroup'), 'tz-dir-none');
        break;
    }

    $odamlar = psixolog::odamlar((int) $kurs->id, $guruhid, $qidiruv);
    if (!$odamlar) {
        echo html_writer::div($t('psix_none'), 'tz-dir-none');
        break;
    }

    $ids = array_keys($odamlar);
    $oxirgi = psixolog::oxirgi_suhbat($ids);
    $caselar = psixolog::ochiq_case($ids);
    $xarita = $guruhid ? [] : psixolog::guruh_xarita((int) $kurs->id);

    $rows = '';
    foreach ($odamlar as $o) {
        $sinf = $guruhid ? ($guruhlar[$guruhid] ?? '') : ($xarita[(int) $o->id] ?? '—');
        $amallar =
            html_writer::link($selfurl(['view' => 'suhbatlar', 'userid' => $o->id]),
                $t('psix_talk_add'), ['class' => 'tz-dir-chip'])
            . ' ' . html_writer::link($selfurl(['view' => 'caselar', 'userid' => $o->id]),
                $t('psix_case_add'), ['class' => 'tz-dir-chip'])
            . ' ' . html_writer::link($selfurl(['view' => 'uchrashuvlar', 'userid' => $o->id]),
                $t('psix_meet_add'), ['class' => 'tz-dir-chip']);
        if (psixolog::persontype($o) === 'student') {
            $amallar .= ' ' . html_writer::link(
                new moodle_url('/local/targetzenit/oquvchi360.php', ['userid' => $o->id]),
                $t('psix_card360'), ['class' => 'tz-dir-chip']);
        }
        $rows .= html_writer::tag('tr',
            html_writer::tag('td', s(fullname($o)))
            . html_writer::tag('td', s($sinf))
            . html_writer::tag('td', isset($oxirgi[(int) $o->id])
                ? userdate($oxirgi[(int) $o->id], get_string('strftimedateshort')) : '—')
            . html_writer::tag('td', empty($caselar[(int) $o->id]) ? '—'
                : $pill((string) $caselar[(int) $o->id], 'tz-mur-p-warn'))
            . html_writer::tag('td', $amallar));
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('psix_person'))
            . html_writer::tag('th', $t('psix_group'))
            . html_writer::tag('th', $t('psix_lasttalk'))
            . html_writer::tag('th', $t('psix_opencases'))
            . html_writer::tag('th', '')))
        . html_writer::tag('tbody', $rows),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
    break;

// ============================================================= SUHBATLAR
case 'suhbatlar':
    $sarbar($t('psix_nav_talks'), $t('psix_sub_talks'));
    echo $maxfiy();
    $uid = optional_param('userid', 0, PARAM_INT);
    $caseid = optional_param('caseid', 0, PARAM_INT);
    $fturi = optional_param('turi', '', PARAM_ALPHA);
    $qidiruv = trim(optional_param('q', '', PARAM_TEXT));

    // Yangi qayd — odam ro'yxatdan tanlab kelinganda forma ochiq turadi.
    if ($uid && ($odam = core_user::get_user($uid))) {
        echo html_writer::tag('details',
            html_writer::tag('summary', $t('psix_talk_add'), ['class' => 'tz-mur-sum'])
            . tz_psix_suhbat_form($odam, $caseid, 'suhbatlar'),
            ['open' => 'open', 'class' => 'tz-mur-blok']);
    } else {
        echo html_writer::div($t('psix_talk_hint') . ' '
            . html_writer::link($selfurl(['view' => 'oquvchilar']),
                $t('psix_nav_people'), ['class' => 'tz-dir-chip']),
            'tz-mur-ogoh');
    }

    // Filtr.
    $turlar = [];
    foreach (psixolog::SUHBAT_TURLARI as $k) {
        $turlar[$k] = $turi_nomi($k);
    }
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view',
        'value' => 'suhbatlar']);
    echo tz_psix_select('turi', $turlar, $fturi, $t('psix_all'));
    echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q',
        'value' => $qidiruv, 'placeholder' => $t('psix_search')]);
    echo html_writer::tag('button', $t('mur_apply'),
        ['type' => 'submit', 'class' => 'tz-mur-btn']);
    echo html_writer::end_tag('form');

    $sahifa = optional_param('p', 0, PARAM_INT);
    $filtr = ['turi' => $fturi, 'q' => $qidiruv];
    if ($uid) {
        $filtr['userid'] = $uid;
    }
    if ($caseid) {
        $filtr['caseid'] = $caseid;
    }
    $lenta = psixolog::suhbatlar($filtr, $sahifa);
    if (!$lenta) {
        echo html_writer::div($t('psix_none'), 'tz-dir-none');
        break;
    }

    foreach ($lenta as $sh) {
        $chips = $pill($turi_nomi($sh->turi));
        if ($sh->casenomi) {
            $chips .= $pill($sh->casenomi, 'tz-mur-p-warn');
        }
        $sarlavha = html_writer::tag('summary',
            html_writer::div(userdate((int) $sh->sana, get_string('strftimedateshort'))
                . ' · ' . s(fullname($sh)), 'tz-mur-ism')
            . html_writer::div(s(shorten_text($sh->matn, 160)), 'tz-mur-qisqa')
            . html_writer::div($chips, 'tz-mur-pills'),
            ['class' => 'tz-mur-sum']);

        $ichi = html_writer::div(format_text($sh->matn, FORMAT_PLAIN), 'tz-mur-quote');
        if (trim((string) $sh->tavsiya) !== '') {
            $ichi .= html_writer::div(
                html_writer::tag('b', $t('psix_talk_advice')) . ' '
                . format_text($sh->tavsiya, FORMAT_PLAIN), 'tz-mur-sec');
        }
        if ((int) $sh->psixologid === (int) $USER->id) {
            $of = html_writer::start_tag('form', ['method' => 'post',
                'style' => 'display:inline',
                'onsubmit' => "return confirm(" . json_encode($t('psix_delete') . '?') . ")"]);
            $of .= tz_psix_hidden('suhbatochir', ['id' => $sh->id, 'qayt' => 'suhbatlar']);
            $of .= html_writer::tag('button', $t('psix_delete'),
                ['type' => 'submit', 'class' => 'tz-dir-chip']);
            $of .= html_writer::end_tag('form');
            $ichi .= html_writer::div($of, 'tz-mur-sec');
        }

        echo html_writer::tag('details', $sarlavha . $ichi, ['class' => 'tz-mur-blok']);
    }
    if (count($lenta) === 30) {
        echo html_writer::link($selfurl(array_merge(['view' => 'suhbatlar',
            'p' => $sahifa + 1, 'turi' => $fturi, 'q' => $qidiruv],
            $uid ? ['userid' => $uid] : [])),
            $t('psix_more'), ['class' => 'tz-mur-btn tz-mur-btn2']);
    }
    break;

// =============================================================== CASELAR
case 'caselar':
    $sarbar($t('psix_nav_cases'), $t('psix_sub_cases'));
    echo $maxfiy();
    $uid = optional_param('userid', 0, PARAM_INT);
    $fholat = optional_param('holat', '', PARAM_ALPHA);
    $qidiruv = trim(optional_param('q', '', PARAM_TEXT));
    $ochiqid = optional_param('ochiq', 0, PARAM_INT);

    // Yangi case — odam ro'yxatdan tanlab kelinganda.
    if ($uid && ($odam = core_user::get_user($uid))) {
        $manbalar = [];
        foreach (psixolog::CASE_MANBALAR as $k) {
            $manbalar[$k] = $manba_nomi($k);
        }
        $muhimliklar = [];
        foreach (psixolog::CASE_MUHIMLIK as $k) {
            $muhimliklar[$k] = $muhim_nomi($k);
        }
        $f = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-form']);
        $f .= tz_psix_hidden('caseadd', ['userid' => $uid, 'qayt' => 'caselar']);
        $f .= html_writer::div(html_writer::tag('b', s(fullname($odam))), 'tz-mur-ism');
        $f .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'sarlavha',
            'required' => 'required', 'placeholder' => $t('psix_case_title'),
            'class' => 'tz-fb-ctext']);
        $f .= html_writer::tag('textarea', '', ['name' => 'tavsif', 'rows' => 3,
            'class' => 'tz-fb-ctext', 'placeholder' => $t('psix_case_desc')]);
        $f .= html_writer::start_div('tz-mur-filtr');
        $f .= tz_psix_select('manba', $manbalar, 'kuzatuv');
        $f .= tz_psix_select('muhimlik', $muhimliklar, 'orta');
        $f .= html_writer::end_div();
        $f .= html_writer::div($t('psix_confidential'), 'tz-mur-ogoh');
        $f .= html_writer::tag('button', $t('psix_save'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        $f .= html_writer::end_tag('form');
        echo html_writer::tag('details',
            html_writer::tag('summary', $t('psix_case_add'), ['class' => 'tz-mur-sum'])
            . $f, ['open' => 'open', 'class' => 'tz-mur-blok']);
    }

    // Holat chiplari + qidiruv.
    $chip = function (string $kod, string $nom) use ($selfurl, $fholat, $qidiruv) {
        return html_writer::link($selfurl(['view' => 'caselar', 'holat' => $kod,
            'q' => $qidiruv]), $nom,
            ['class' => 'tz-dir-chip' . ($fholat === $kod ? ' tz-on' : '')]);
    };
    $chiplar = $chip('', $t('psix_all'));
    foreach (psixolog::CASE_HOLATLAR as $k) {
        $chiplar .= ' ' . $chip($k, $holat_nomi($k));
    }
    echo html_writer::div($chiplar, 'tz-mur-filtr');
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view',
        'value' => 'caselar']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'holat',
        'value' => $fholat]);
    echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q',
        'value' => $qidiruv, 'placeholder' => $t('psix_search')]);
    echo html_writer::tag('button', $t('mur_apply'),
        ['type' => 'submit', 'class' => 'tz-mur-btn']);
    echo html_writer::end_tag('form');

    $royxat = psixolog::caselar($fholat, $qidiruv);
    if (!$royxat) {
        echo html_writer::div($t('psix_none'), 'tz-dir-none');
        break;
    }
    $sonlar = psixolog::case_suhbat_soni(array_keys($royxat));

    foreach ($royxat as $c) {
        $yopiq = $c->holat === 'yopildi';
        $chips = $pill($holat_nomi($c->holat), $yopiq ? 'tz-mur-p-ok'
            : ($c->holat === 'ochiq' ? 'tz-mur-p-warn' : ''));
        $chips .= $pill($muhim_nomi($c->muhimlik),
            $c->muhimlik === 'yuqori' ? 'tz-mur-p-bad' : '');
        $chips .= $pill($manba_nomi($c->manba));
        if (!empty($sonlar[(int) $c->id])) {
            $chips .= $pill($t('psix_talks_n', $sonlar[(int) $c->id]));
        }

        $sarlavha = html_writer::tag('summary',
            html_writer::div(s(fullname($c)) . ' — ' . s($c->sarlavha), 'tz-mur-ism')
            . html_writer::div($chips, 'tz-mur-pills'),
            ['class' => 'tz-mur-sum']);

        $ichi = '';
        if (trim((string) $c->tavsif) !== '') {
            $ichi .= html_writer::div(format_text($c->tavsif, FORMAT_PLAIN), 'tz-mur-quote');
        }
        if ($yopiq && trim((string) $c->xulosa) !== '') {
            $ichi .= html_writer::div(
                html_writer::tag('b', $t('psix_case_concl')) . ' '
                . format_text($c->xulosa, FORMAT_PLAIN)
                . html_writer::div(userdate((int) $c->yopilganvaqti,
                    get_string('strftimedateshort')), 'tz-mur-qisqa'), 'tz-mur-sec');
        }

        $ichi .= html_writer::div(
            html_writer::link($selfurl(['view' => 'suhbatlar', 'caseid' => $c->id,
                'userid' => $c->userid]), $t('psix_case_talks'),
                ['class' => 'tz-dir-chip'])
            . (psixolog::persontype($c) === 'student'
                ? ' ' . html_writer::link(new moodle_url('/local/targetzenit/oquvchi360.php',
                    ['userid' => $c->userid]), $t('psix_card360'),
                    ['class' => 'tz-dir-chip'])
                : ''),
            'tz-mur-sec');

        // Amallar: holat o'zgartirish / xulosa bilan yopish.
        if (!$yopiq) {
            $hf = '';
            foreach (['ochiq', 'kuzatuvda'] as $h) {
                if ($h === $c->holat) {
                    continue;
                }
                $bf = html_writer::start_tag('form',
                    ['method' => 'post', 'style' => 'display:inline']);
                $bf .= tz_psix_hidden('caseholat', ['id' => $c->id, 'holat' => $h,
                    'qayt' => 'caselar']);
                $bf .= html_writer::tag('button', '→ ' . $holat_nomi($h),
                    ['type' => 'submit', 'class' => 'tz-dir-chip']);
                $bf .= html_writer::end_tag('form');
                $hf .= $bf . ' ';
            }
            $yf = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-cform']);
            $yf .= tz_psix_hidden('caseyop', ['id' => $c->id, 'qayt' => 'caselar']);
            $yf .= html_writer::tag('textarea', '', ['name' => 'xulosa', 'rows' => 2,
                'required' => 'required', 'class' => 'tz-fb-ctext',
                'placeholder' => $t('psix_case_concl')]);
            $yf .= html_writer::tag('button', $t('psix_case_close'),
                ['type' => 'submit', 'class' => 'tz-fb-csend']);
            $yf .= html_writer::end_tag('form');
            $ichi .= html_writer::div($hf, 'tz-mur-sec') . $yf;
        }

        echo html_writer::tag('details', $sarlavha . $ichi,
            ['class' => 'tz-mur-blok']
            + ($ochiqid === (int) $c->id ? ['open' => 'open'] : []));
    }
    break;

// =============================================================== TESTLAR
case 'testlar':
    $sarbar($t('psix_nav_tests'), $t('psix_sub_tests'));
    echo $maxfiy();
    if (!$kurs) {
        echo $OUTPUT->notification($t('psix_nokurs'), 'warning');
        break;
    }

    // Yangi test/so'rovnoma — SEHRGAR (bitta tizim: test=quiz imtihon::yarat,
    // so'rovnoma=feedback). Qayta ixtiro YO'Q — yadro ustida.
    echo html_writer::div(
        html_writer::link($selfurl(['view' => 'testyangi']), $t('psix_tw_new'),
            ['class' => 'tzp-btn tzp-btn-pri'])
        . ' ' . html_writer::link(new moodle_url('/course/view.php', ['id' => $kurs->id]),
            $t('psix_tests_course'), ['class' => 'tzp-btn']),
        'tz-mur-filtr');
    echo html_writer::div($t('psix_tests_hint'), 'tz-mur-ogoh');

    // ------- TASHQI (QOG'OZ) TESTLAR — natijasi qo'lda kiritiladi.
    $tf = html_writer::start_tag('form', ['method' => 'post', 'class' => 'tz-fb-form']);
    $tf .= tz_psix_hidden('testadd', ['qayt' => 'testlar']);
    $tf .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'nomi',
        'required' => 'required', 'placeholder' => $t('psix_ext_name'),
        'class' => 'tz-fb-ctext']);
    $tf .= html_writer::start_div('tz-mur-filtr');
    $tf .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana',
        'value' => date('Y-m-d')]);
    $tf .= html_writer::end_div();
    $tf .= html_writer::tag('textarea', '', ['name' => 'izoh', 'rows' => 2,
        'class' => 'tz-fb-ctext', 'placeholder' => $t('psix_ext_note')]);
    $tf .= html_writer::tag('button', $t('psix_save'),
        ['type' => 'submit', 'class' => 'tz-fb-csend']);
    $tf .= html_writer::end_tag('form');

    echo html_writer::tag('details',
        html_writer::tag('summary',
            html_writer::div($t('psix_ext_title'), 'tz-mur-ism')
            . html_writer::div($t('psix_ext_hint'), 'tz-mur-qisqa'),
            ['class' => 'tz-mur-sum'])
        . html_writer::div('+ ' . $t('psix_ext_new'), 'tz-mur-lab') . $tf,
        ['class' => 'tz-mur-blok']
        // Sehrgardagi «Qog'oz test» kartasidan kelinganda ochiq turadi.
        + (optional_param('tashqi', 0, PARAM_INT) ? ['open' => 'open'] : []));

    $tashqi = psixolog::testlar_tashqi();
    if ($tashqi) {
        $trows = '';
        foreach ($tashqi as $ts) {
            $of = html_writer::start_tag('form', ['method' => 'post',
                'style' => 'display:inline',
                'onsubmit' => "return confirm(" . json_encode($t('psix_delete') . '?') . ")"]);
            $of .= tz_psix_hidden('testochir', ['id' => $ts->id, 'qayt' => 'testlar']);
            $of .= html_writer::tag('button', $t('psix_delete'),
                ['type' => 'submit', 'class' => 'tz-dir-chip']);
            $of .= html_writer::end_tag('form');
            $trows .= html_writer::tag('tr',
                html_writer::tag('td', s($ts->nomi))
                . html_writer::tag('td', userdate((int) $ts->sana,
                    get_string('strftimedateshort')))
                . html_writer::tag('td', (string) $ts->natijalar)
                . html_writer::tag('td',
                    html_writer::link($selfurl(['view' => 'natija', 'test' => $ts->id]),
                        $t('psix_ext_enter'), ['class' => 'tz-dir-chip'])
                    . ' ' . ((int) $ts->psixologid === (int) $USER->id ? $of : '')));
        }
        echo html_writer::div(html_writer::tag('table',
            html_writer::tag('thead', html_writer::tag('tr',
                html_writer::tag('th', $t('psix_tests_name'))
                . html_writer::tag('th', $t('psix_ext_date'))
                . html_writer::tag('th', $t('psix_tests_done'))
                . html_writer::tag('th', '')))
            . html_writer::tag('tbody', $trows),
            ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
    }

    // ------- MOODLE'DAGI (onlayn) testlar.
    echo html_writer::div($t('psix_online_title'), 'tz-mur-lab');
    $testlar = psixolog::testlar($kurs);
    if (!$testlar) {
        echo html_writer::div($t('psix_tests_none'), 'tz-dir-none');
        break;
    }

    $rows = '';
    foreach ($testlar as $ts) {
        $natija = $ts->modname === 'quiz'
            ? new moodle_url('/mod/quiz/report.php', ['id' => $ts->cmid, 'mode' => 'overview'])
            : new moodle_url('/mod/feedback/analysis.php', ['id' => $ts->cmid]);
        $rows .= html_writer::tag('tr',
            html_writer::tag('td',
                html_writer::link($ts->url, s($ts->nomi))
                . (!$ts->visible ? ' ' . $pill($t('psix_hidden'), 'tz-mur-p-warn') : ''))
            . html_writer::tag('td', $ts->modname === 'quiz'
                ? $pill($t('psix_kind_quiz')) : $pill($t('psix_kind_fb'), 'tz-mur-p-ok'))
            . html_writer::tag('td', $ts->timeopen
                ? userdate($ts->timeopen, get_string('strftimedatetimeshort')) : '—')
            . html_writer::tag('td', $ts->timeclose
                ? userdate($ts->timeclose, get_string('strftimedatetimeshort')) : '—')
            . html_writer::tag('td', (string) $ts->javoblar)
            . html_writer::tag('td',
                html_writer::link($natija, $t('psix_tests_results'),
                    ['class' => 'tz-dir-chip'])
                . ' ' . html_writer::link(new moodle_url('/course/modedit.php',
                    ['update' => $ts->cmid, 'return' => 0]), $t('psix_tests_edit'),
                    ['class' => 'tz-dir-chip'])));
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('psix_tests_name'))
            . html_writer::tag('th', $t('psix_talk_type'))
            . html_writer::tag('th', $t('psix_tests_open'))
            . html_writer::tag('th', $t('psix_tests_close'))
            . html_writer::tag('th', $t('psix_tests_done'))
            . html_writer::tag('th', '')))
        . html_writer::tag('tbody', $rows),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
    break;

// ======================================== YANGI TEST/SO'ROVNOMA (SEHRGAR)
case 'testyangi':
    if (!$kurs) {
        echo $OUTPUT->notification($t('psix_nokurs'), 'warning');
        break;
    }
    echo html_writer::link($selfurl(['view' => 'testlar']),
        '← ' . $t('psix_tw_back'), ['class' => 'tzp-btn']);
    $sarbar($t('psix_tw_title'), $t('psix_tw_sub'));

    // Vizual stepper (statik) — Tur · Asosiy · Sozlamalar · Savollar · E'lon.
    $sh = '';
    $i = 0;
    foreach (['psix_tw_s1', 'psix_tw_s2', 'psix_tw_s3', 'psix_tw_s4', 'psix_tw_s5'] as $k) {
        $i++;
        $sh .= html_writer::div(
            html_writer::tag('span', (string) $i, ['class' => 'tz-step-n'])
            . html_writer::tag('span', $t($k), ['class' => 'tz-step-i']),
            'tz-step' . ($i <= 3 ? ' tz-on' : ''));
    }
    echo html_writer::div($sh, 'tz-steps',
        ['style' => 'display:flex;gap:10px;flex-wrap:wrap;margin:14px 0']);

    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => $selfurl()->out(false), 'class' => 'tz-wiz']);
    echo tz_psix_hidden('testyarat', ['qayt' => 'testlar']);

    echo html_writer::start_div('tz-wizcols');
    echo html_writer::start_div('tz-wizmain');

    // 1 · Tur (radio kartalar) — test (quiz) / so'rovnoma (feedback).
    echo html_writer::div($t('psix_tw_kind'), 'tzp-h3');
    echo html_writer::start_div('tz-wtur');
    foreach ([['test', '📊', 'psix_tw_quiz_t', 'psix_tw_quiz_d'],
              ['sorov', '📝', 'psix_tw_sorov_t', 'psix_tw_sorov_d']] as $idx => $o) {
        echo html_writer::start_tag('label', ['class' => 'tz-wturc']);
        echo html_writer::empty_tag('input', ['type' => 'radio', 'name' => 'oila',
            'value' => $o[0]] + ($idx === 0 ? ['checked' => 'checked'] : []));
        echo html_writer::div(html_writer::tag('span', $o[1], ['class' => 'tz-wturc-i'])
            . html_writer::tag('b', $t($o[2]))
            . html_writer::tag('p', $t($o[3])));
        echo html_writer::end_tag('label');
    }
    // Uchinchi karta — QOG'OZ test: onlayn hech narsa o'tkazilmaydi, faqat
    // xulosalar kiritiladi. Bu sehrgar qadami emas, to'g'ri ro'yxatga olish
    // formasiga olib boradi (psixolog shu yerdan adashib kirardi).
    echo html_writer::link($selfurl(['view' => 'testlar', 'tashqi' => 1]),
        html_writer::div(html_writer::tag('span', '📋', ['class' => 'tz-wturc-i'])
            . html_writer::tag('b', $t('psix_tw_paper_t'))
            . html_writer::tag('p', $t('psix_tw_paper_d'))),
        ['class' => 'tz-wturc', 'style' => 'text-decoration:none']);
    echo html_writer::end_div();

    // 2 · Asosiy — nom, qamrov (sinf chiplari), sana oralig'i.
    echo html_writer::div($t('psix_tw_basic'), 'tzp-h3');
    echo html_writer::div(html_writer::tag('label', $t('psix_tests_name'))
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'nomi',
            'required' => 'required', 'class' => 'form-control']), 'tz-fld');

    $guruhlar = psixolog::guruhlar((int) $kurs->id);
    if ($guruhlar) {
        $chips = '';
        foreach ($guruhlar as $gid => $gnom) {
            $chips .= html_writer::tag('label',
                html_writer::empty_tag('input', ['type' => 'checkbox',
                    'name' => 'guruh[]', 'value' => (int) $gid]) . ' ' . s($gnom),
                ['class' => 'tz-chip']);
        }
        echo html_writer::div(html_writer::tag('label', $t('psix_tw_cover'))
            . html_writer::div($chips, 'tz-oq-chips')
            . html_writer::div($t('psix_tw_cover_hint'), 'tzp-sub'), 'tz-fld');
    }

    echo html_writer::div(
        html_writer::div(html_writer::tag('label', $t('psix_tw_open'))
            . html_writer::empty_tag('input', ['type' => 'datetime-local',
                'name' => 'ochiladi', 'class' => 'form-control']), 'tz-fld')
        . html_writer::div(html_writer::tag('label', $t('psix_tw_close'))
            . html_writer::empty_tag('input', ['type' => 'datetime-local',
                'name' => 'yopiladi', 'class' => 'form-control']), 'tz-fld'),
        'tz-mur-filtr');

    // 3 · Sozlamalar.
    echo html_writer::div($t('psix_tw_settings'), 'tzp-h3');
    echo html_writer::tag('label',
        html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'anonim',
            'value' => 1, 'checked' => 'checked']) . ' ' . $t('psix_tw_anonim'),
        ['class' => 'tz-chk']);
    echo html_writer::tag('label',
        html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'shuffle',
            'value' => 1, 'checked' => 'checked']) . ' ' . $t('psix_tw_shuffle'),
        ['class' => 'tz-chk']);

    echo html_writer::tag('button', $t('psix_tw_create') . ' →',
        ['type' => 'submit', 'class' => 'tzp-btn tzp-btn-pri',
            'style' => 'margin-top:14px']);
    echo html_writer::end_div();   // tz-wizmain

    // Yon panel — maxfiylik/orqa tizim izohi.
    echo html_writer::start_div('tz-wizside');
    echo html_writer::div(html_writer::div($t('psix_tw_summary'), 'tzp-h3')
        . html_writer::div($t('psix_tw_note'), 'tz-fb'), 'tzp-card');
    echo html_writer::div($t('psix_mx_banner'), 'tz-sh-maxfiy');
    echo html_writer::end_div();   // tz-wizside

    echo html_writer::end_div();   // tz-wizcols
    echo html_writer::end_tag('form');
    break;

// ================================================= TASHQI TEST NATIJALARI
case 'natija':
    $testid = required_param('test', PARAM_INT);
    $test = psixolog::test_get($testid);
    if (!$test) {
        throw new moodle_exception('invalidrecord', 'error');
    }
    if (!$kurs) {
        echo $OUTPUT->notification($t('psix_nokurs'), 'warning');
        break;
    }

    if (optional_param('saqlandi', 0, PARAM_INT)) {
        echo $OUTPUT->notification($t('psix_res_saved'), 'success');
    }

    // Test sarlavhasi.
    echo html_writer::div(
        html_writer::div(s($test->nomi) . ' · '
            . userdate((int) $test->sana, get_string('strftimedateshort')), 'tz-mur-ism')
        . (trim((string) $test->izoh) !== ''
            ? html_writer::div(s($test->izoh), 'tz-mur-qisqa') : '')
        . html_writer::div(
            html_writer::link($selfurl(['view' => 'testlar']), '← ' . $t('psix_nav_tests'),
                ['class' => 'tz-dir-chip']),
            'tz-mur-pills'),
        'tz-mur-blok');

    // Sinf tanlash (GET) — setka sinf-sinf to'ldiriladi (jurnal naqshi).
    $guruhid = optional_param('guruh', 0, PARAM_INT);
    $guruhlar = psixolog::guruhlar((int) $kurs->id);
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'tz-mur-filtr']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view',
        'value' => 'natija']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'test',
        'value' => $testid]);
    echo tz_psix_select('guruh', $guruhlar, (string) $guruhid, $t('psix_allgroups'));
    echo html_writer::tag('button', $t('mur_apply'),
        ['type' => 'submit', 'class' => 'tz-mur-btn']);
    echo html_writer::end_tag('form');

    if (!$guruhid) {
        // Sinf tanlanmagan — KIRITILGAN natijalar SINF-SINF guruhlangan va
        // TO'G'RIDAN-TO'G'RI TAHRIRLANADIGAN ko'rinishda (foydalanuvchi
        // talabi, 2026-12-04: «yozganini tahrirlay olsin, gruppa-gruppa
        // bo'lib ko'rinsin»). Yangi o'quvchi qo'shish — sinf setkasida.
        $bor = psixolog::natija_royxat($testid);
        if (!$bor) {
            echo html_writer::div($t('psix_res_pick'), 'tz-dir-none');
            break;
        }
        $xarita = psixolog::guruh_xarita((int) $kurs->id);
        $nomdanid = array_flip($guruhlar);          // sinf nomi -> groupid

        // Sinf bo'yicha guruhlash, tabiiy tartibda (2 A dan keyin 10 A).
        $sinflar = [];
        foreach ($bor as $n) {
            $sinflar[$xarita[(int) $n->userid] ?? '—'][] = $n;
        }
        \core_collator::ksort($sinflar, \core_collator::SORT_NATURAL);

        echo html_writer::div($t('psix_res_entered', count($bor)), 'tzp-h3');

        echo html_writer::start_tag('form', ['method' => 'post']);
        echo tz_psix_hidden('natijasaqla', ['test' => $testid, 'guruh' => 0,
            'qayt' => 'natija',
            'ids' => implode(',', array_map(fn($n) => (int) $n->userid, $bor))]);

        foreach ($sinflar as $sinf => $qatorlar) {
            $gid = $nomdanid[$sinf] ?? 0;
            // Sinf sarlavhasi: nomi · nechta natija · to'liq sinf setkasiga
            // havola (yangi o'quvchi qo'shish uchun).
            echo html_writer::div(
                html_writer::tag('b', s($sinf))
                . ' ' . $pill((string) count($qatorlar))
                . ($gid ? ' ' . html_writer::link($selfurl(['view' => 'natija',
                    'test' => $testid, 'guruh' => $gid]), $t('psix_ext_enter'),
                    ['class' => 'tz-dir-chip']) : ''),
                'tzp-h3', ['style' => 'margin-top:16px']);

            $rows = '';
            foreach ($qatorlar as $n) {
                $rows .= html_writer::tag('tr',
                    html_writer::tag('td', s(fullname($n)))
                    . html_writer::tag('td', html_writer::empty_tag('input', [
                        'type' => 'text', 'name' => 'ball_' . $n->userid,
                        'value' => (string) $n->ball,
                        'placeholder' => $t('psix_res_ball'),
                        'style' => 'width:10em']))
                    . html_writer::tag('td', html_writer::tag('textarea',
                        s((string) $n->izoh),
                        ['name' => 'izoh_' . $n->userid, 'rows' => 3,
                         'placeholder' => $t('psix_res_izoh'),
                         'style' => 'width:100%;min-width:24em']))
                    . html_writer::tag('td', userdate((int) $n->timemodified,
                        get_string('strftimedateshort'))));
            }
            echo html_writer::div(html_writer::tag('table',
                html_writer::tag('thead', html_writer::tag('tr',
                    html_writer::tag('th', $t('psix_person'))
                    . html_writer::tag('th', $t('psix_res_ball'))
                    . html_writer::tag('th', $t('psix_res_izoh'))
                    . html_writer::tag('th', $t('psix_res_when'))))
                . html_writer::tag('tbody', $rows),
                ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');
        }

        echo html_writer::div($t('psix_res_hint'), 'tz-mur-ogoh');
        echo html_writer::tag('button', $t('psix_save'),
            ['type' => 'submit', 'class' => 'tz-fb-csend']);
        echo html_writer::end_tag('form');
        echo html_writer::div($t('psix_res_pick'), 'tz-mur-ogoh');
        break;
    }

    $odamlar = psixolog::odamlar((int) $kurs->id, $guruhid, '', 500);
    if (!$odamlar) {
        echo html_writer::div($t('psix_none'), 'tz-dir-none');
        break;
    }
    $natijalar = psixolog::natijalar($testid);

    // Setka: har qatorda ko'rsatkich (qisqa, ixtiyoriy) + XULOSA (erkin matn —
    // psixolog ball bermaydi, so'z bilan xulosa yozadi, hatto uch tilda).
    // IKKALASI bo'sh = natija o'chadi.
    echo html_writer::start_tag('form', ['method' => 'post']);
    echo tz_psix_hidden('natijasaqla', ['test' => $testid, 'guruh' => $guruhid,
        'qayt' => 'natija', 'ids' => implode(',', array_keys($odamlar))]);

    $rows = '';
    foreach ($odamlar as $o) {
        $n = $natijalar[(int) $o->id] ?? null;
        $rows .= html_writer::tag('tr',
            html_writer::tag('td', s(fullname($o)))
            . html_writer::tag('td', html_writer::empty_tag('input', [
                'type' => 'text', 'name' => 'ball_' . $o->id,
                'value' => $n ? (string) $n->ball : '',
                'placeholder' => $t('psix_res_ball'),
                'style' => 'width:10em']))
            . html_writer::tag('td', html_writer::tag('textarea',
                $n ? s((string) $n->izoh) : '',
                ['name' => 'izoh_' . $o->id, 'rows' => 3,
                 'placeholder' => $t('psix_res_izoh'),
                 'style' => 'width:100%;min-width:24em'])));
    }
    echo html_writer::div(html_writer::tag('table',
        html_writer::tag('thead', html_writer::tag('tr',
            html_writer::tag('th', $t('psix_person'))
            . html_writer::tag('th', $t('psix_res_ball'))
            . html_writer::tag('th', $t('psix_res_izoh'))))
        . html_writer::tag('tbody', $rows),
        ['class' => 'tz-dir-table']), 'tz-dir-tablewrap');

    echo html_writer::div($t('psix_res_hint'), 'tz-mur-ogoh');
    echo html_writer::tag('button', $t('psix_save'),
        ['type' => 'submit', 'class' => 'tz-fb-csend']);
    echo html_writer::end_tag('form');
    break;

// ============================================================ STATISTIKA
case 'stat':
    // Rahbariyat ham ko'radi — FAQAT SONLAR (maxfiylik qarori).
    $sarbar($t('psix_nav_stat'), $t('psix_sub_stat'));
    $stat = psixolog::stat($kurs);
    $cs = $stat['caselar'];
    $jamicase = (int) $cs['ochiq'] + (int) $cs['kuzatuvda'] + (int) $cs['yopildi'];

    // Stat plitalari (tz-statgrid — mockupdagidek).
    $plita = fn(string $lab, $val, string $cls = '') => html_writer::div(
        html_writer::tag('span', (string) $val, ['class' => 'tz-stat-num'])
        . html_writer::tag('span', $lab, ['class' => 'tz-stat-lab']), 'tz-stat ' . $cls);
    echo html_writer::div(
        $plita($t('psix_stat_quarter'), $jamicase)
        . $plita($t('psix_st_ochiq'), $cs['ochiq'], (int) $cs['ochiq'] ? 'tz-stat-warn' : '')
        . $plita($t('psix_st_yopildi'), $cs['yopildi'], 'tz-stat-ok')
        . $plita($t('psix_stat_talks'), $stat['jami']),
        'tz-statgrid');

    // Kesim kartasi: nom + son + progress-bar.
    $kesim = function (string $sarlavha, array $data, ?callable $nomla = null) {
        if (!$data) {
            return '';
        }
        $eng = max($data) ?: 1;
        $out = html_writer::div(s($sarlavha), 'tzp-h3');
        foreach ($data as $k => $soni) {
            $nom = $nomla ? $nomla((string) $k) : (string) $k;
            $out .= html_writer::div(
                html_writer::tag('span', s($nom)) . html_writer::tag('b', (string) $soni),
                'tz-kv');
            $out .= html_writer::div(html_writer::div('', 'tz-bar-ichi',
                ['style' => 'width:' . round($soni / $eng * 100) . '%']), 'tz-bar');
        }
        return html_writer::div($out, 'tzp-card');
    };

    echo html_writer::start_div('tzp-cols');
    echo html_writer::div(
        $kesim($t('psix_stat_month'), $stat['oylar'])
        . $kesim($t('psix_stat_bytype'), $stat['turlar'],
            fn(string $k) => get_string('psix_t_' . $k, 'local_targetzenit')));
    echo html_writer::div(
        $kesim($t('psix_stat_bygroup'), $stat['sinflar'])
        . html_writer::div($t('psix_stat_note'), 'tz-sh-maxfiy'));
    echo html_writer::end_div();
    break;
}

echo html_writer::end_div();    // .tz-mur

$tugat();
