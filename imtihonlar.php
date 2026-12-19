<?php
// IMTIHONLAR — o'qituvchi portali, imtihonlar ro'yxati (ekran A).
//
// IMTIHON_ARXITEKTURA.md 3-bo'lim. Test (quiz) + Yozma ish (assign) bitta
// jadvalda: guruh, tur, sana, holat, topshirgan/baholangan. Orqada Moodle;
// amal havolalari yadro sahifalariga (view/report/grade) olib boradi.

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\imtihon;
use local_targetzenit\topshiriq;
use local_targetzenit\output\maket;

require_login();
$context = context_system::instance();
$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/imtihonlar.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($t('im_nav'));
$PAGE->requires->css('/local/targetzenit/styles.css');

// Moodle modul imtihonini o'chirish (admin/koordinator yoki o'qituvchi o'ziniki).
// 3+ topshirgan bo'lsa — faqat sayt admini (modul_ochir ichida tekshiriladi).
if (optional_param('ochir', 0, PARAM_INT) && confirm_sesskey()) {
    $bordi = imtihon::modul_ochir(required_param('cmid', PARAM_INT), (int) $USER->id);
    if ($bordi) {
        redirect(new moodle_url('/local/targetzenit/imtihonlar.php'),
            $t('im_p_deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect(new moodle_url('/local/targetzenit/imtihonlar.php'),
        imtihon::$xato === 'qulf' ? $t('im_p_del_qulf') : $t('im_w_err'),
        null, \core\output\notification::NOTIFY_ERROR);
}

$rows = imtihon::royxat((int) $USER->id);
list($faol, $baho, $buhafta) = imtihon::stat($rows);
$yaratkurslar = topshiriq::yaratish_kurslari((int) $USER->id);

// Ingliz tili (Excel) imtihonlari — bu quiz'larning amali jonli kuzatuvga boradi.
$encmids = $rows ? $DB->get_records_list('local_targetzenit_enexam', 'cmid',
    array_map(fn($r) => (int) $r->cmid, $rows), '', 'cmid, id') : [];

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');

// --------------------------------------------------- SARLAVHA + YARATISH
echo html_writer::start_div('tz-im-head');
echo html_writer::div(
    html_writer::tag('div', $t('im_nav'), ['class' => 'tzp-h1'])
    . html_writer::tag('div', $t('im_sub'), ['class' => 'tzp-sub']));
if ($yaratkurslar) {
    echo html_writer::div(
        html_writer::link(new moodle_url('/local/targetzenit/imtihon_en_yangi.php'),
            '🇬🇧 ' . $t('en_list_btn'),
            ['class' => 'btn btn-outline-primary btn-sm tz-nowrap me-2'])
        . ' '
        . html_writer::link(new moodle_url('/local/targetzenit/imtihon_yangi.php'),
            $t('im_new'), ['class' => 'btn btn-primary btn-sm tz-nowrap']),
        'tz-nowrap');
}
echo html_writer::end_div();

// --------------------------------------------------- STATISTIKA
$tile = fn(int $n, string $lab, string $cls) => html_writer::div(
    html_writer::tag('span', $n, ['class' => 'tz-stat-num'])
    . html_writer::tag('span', $lab, ['class' => 'tz-stat-lab']),
    'tz-stat ' . $cls);
echo html_writer::div(
    $tile($faol, $t('im_stat_live'), 'tz-stat-ok')
    . $tile($baho, $t('im_stat_grade'), 'tz-stat-warn')
    . $tile($buhafta, $t('im_stat_week'), ''),
    'tz-statgrid');

// --------------------------------------------------- RO'YXAT
if (!$rows) {
    echo html_writer::div($t('im_empty'), 'tzp-empty m-3');
} else {
    echo html_writer::start_div('tzp-card p-0 tz-scroll');
    echo html_writer::start_tag('table', ['class' => 'tz-im-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::start_tag('tr');
    foreach (['im_col_exam', 'im_col_group', 'im_col_type', 'im_col_date',
              'im_col_status', 'im_col_progress', ''] as $h) {
        echo html_writer::tag('th', $h === '' ? '' : $t($h));
    }
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');

    foreach ($rows as $r) {
        // Sana: muddat bo'lsa muddat, aks holda ochilish.
        if ((int) $r->duedate) {
            $sana = $t('im_muddat') . ' ' . userdate((int) $r->duedate, '%d-%b');
        } else if ((int) $r->ochilish) {
            $sana = userdate((int) $r->ochilish, '%d-%b');
        } else {
            $sana = '—';
        }

        // Jarayon: topshirgan/jami + baholangan.
        $jami = (int) $r->jami;
        $foiz = $jami ? round(100 * (int) $r->topshirgan / $jami) : 0;
        $prog = $t('im_prog', (object) [
            'topshirgan' => (int) $r->topshirgan,
            'jami' => $jami,
            'baholangan' => (int) $r->baholangan,
        ]);
        $prog .= html_writer::tag('span',
            html_writer::tag('i', '', ['style' => 'width:' . $foiz . '%']),
            ['class' => 'tz-im-pbar']);

        list($amallab, $amalurl, $asosiy) = imtihon::amal($r);
        // Ingliz tili imtihoni: asosiy amal — jonli kuzatuv (IELTS pleyer).
        $enexammi = isset($encmids[(int) $r->cmid]);
        if ($enexammi) {
            $amallab = 'en_k_title';
            $amalurl = new moodle_url('/local/targetzenit/imtihon_en_kuzat.php',
                ['cmid' => (int) $r->cmid]);
            $asosiy = true;
        }

        $hujayra = html_writer::tag('td',
            html_writer::tag('b', ($enexammi ? '🇬🇧 ' : '') . s($r->name)));
        $hujayra .= html_writer::tag('td',
            s($r->guruh) . (!empty($r->fan) ? ' — ' . s($r->fan) : ''));
        $turcell = html_writer::tag('span',
            $r->tur === 'test' ? $t('im_type_test') : $t('im_type_yoz'),
            ['class' => 'tz-extype tz-extype-' . $r->tur]);
        if (!empty($r->nizom)) {
            $turcell .= ' ' . html_writer::tag('span', s($r->nizom),
                ['class' => 'tz-extype tz-extype-nizom', 'title' => $t('im_w_nizom')]);
        }
        $hujayra .= html_writer::tag('td', $turcell);
        $hujayra .= html_writer::tag('td', s($sana), ['class' => 'tz-nowrap']);
        $hujayra .= html_writer::tag('td', html_writer::tag('span',
            $t($r->holatkey), ['class' => 'tz-exstat tz-exstat-' . $r->holat]));
        $hujayra .= html_writer::tag('td', $prog, ['class' => 'tz-im-prog']);
        $amal = html_writer::link($amalurl, $t($amallab) . ' →',
            ['class' => 'btn btn-sm ' . ($asosiy ? 'btn-primary' : 'btn-outline-secondary')]);
        // Tahrir + o'chirish — admin/koordinator yoki shu kurs o'qituvchisi.
        if (imtihon::modul_boshqara((int) $r->courseid, (int) $USER->id)) {
            $amal .= ' ' . html_writer::link(new moodle_url('/course/modedit.php',
                ['update' => (int) $r->cmid, 'return' => 0]),
                $t('im_p_edit'), ['class' => 'btn btn-sm btn-outline-secondary']);
            // 3+ o'quvchi topshirgan imtihonda o'chirish FAQAT ADMINGA —
            // o'qituvchi/koordinatorga 🗑 o'rniga 🔒 ko'rinadi (server-tomon
            // tekshiruv modul_ochir'da baribir bor).
            if ((int) $r->topshirgan > 3 && !is_siteadmin()) {
                $amal .= ' ' . html_writer::tag('span', '🔒',
                    ['class' => 'btn btn-sm btn-outline-secondary disabled',
                     'title' => $t('im_p_del_qulf')]);
            } else {
                // Qat'iy tasdiqlash: imtihon NOMI + «qaytarib bo'lmaydi»
                // ogohlantirishi (o'qituvchining interfeys tilida — uz/en/ru).
                $df = html_writer::start_tag('form', ['method' => 'post',
                    'action' => $PAGE->url->out(false), 'style' => 'display:inline',
                    'onsubmit' => 'return confirm('
                        . json_encode($t('im_p_confirm_del2', format_string($r->name))) . ')']);
                $df .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
                $df .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'ochir', 'value' => 1]);
                $df .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cmid', 'value' => (int) $r->cmid]);
                $df .= html_writer::tag('button', '🗑', ['type' => 'submit',
                    'class' => 'btn btn-sm btn-outline-danger', 'title' => $t('im_p_delete')]);
                $df .= html_writer::end_tag('form');
                $amal .= ' ' . $df;
            }
        }
        $hujayra .= html_writer::tag('td', $amal, ['class' => 'tz-nowrap']);

        echo html_writer::tag('tr', $hujayra);
    }
    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}

// --------- PAPER (qog'oz) imtihonlar — Moodle moduli yo'q, alohida ro'yxat.
$paperlar = imtihon::paper_royxat((int) $USER->id);
$cankoord = has_capability('local/targetzenit:manageexams', context_system::instance());
if ($paperlar) {
    echo html_writer::tag('div', '🧾 ' . $t('im_paper_sec'), ['class' => 'tzp-h3 mt-3']);
    echo html_writer::start_div('tzp-card p-0 tz-scroll');
    echo html_writer::start_tag('table', ['class' => 'tz-im-table']);
    echo html_writer::start_tag('thead') . html_writer::start_tag('tr');
    foreach (['im_col_exam', 'im_col_group', 'im_col_type', 'im_col_date',
              'im_col_max', 'im_col_progress', ''] as $h) {
        echo html_writer::tag('th', $h === '' ? '' : $t($h));
    }
    echo html_writer::end_tag('tr') . html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');
    foreach ($paperlar as $pr) {
        $hu = html_writer::tag('td', html_writer::tag('b', s($pr->name)));
        list($pg, $pf) = \local_targetzenit\topshiriq::guruh_fan(
            (string) $pr->courseidnumber, (string) $pr->coursefullname);
        $hu .= html_writer::tag('td', s($pg . ($pf !== '' ? ' — ' . $pf : '')));
        $hu .= html_writer::tag('td', html_writer::tag('span', s($pr->turi),
            ['class' => 'tz-extype tz-extype-nizom']));
        $hu .= html_writer::tag('td', s(userdate(strtotime($pr->examdate), '%d-%b')),
            ['class' => 'tz-nowrap']);
        $hu .= html_writer::tag('td', (string) (int) $pr->maxscore, ['class' => 'tz-nowrap']);
        $hu .= html_writer::tag('td', $t('im_p_graded_n', (int) $pr->baholangan),
            ['class' => 'tz-nowrap']);
        $purl = new moodle_url('/local/targetzenit/imtihon_paper.php',
            ['sitting' => (int) $pr->sittingid]);
        $amal = html_writer::link($purl, $t('im_paper_grade') . ' →',
            ['class' => 'btn btn-sm btn-primary']);
        // Admin/koordinator yoki yaratuvchi — o'chirish (tahrir baho ekranida).
        if ($cankoord || (int) $pr->createdby === (int) $USER->id) {
            $df = html_writer::start_tag('form', ['method' => 'post',
                'action' => $purl->out(false), 'style' => 'display:inline',
                'onsubmit' => 'return confirm('
                    . json_encode($t('im_p_confirm_del2', format_string($pr->name))) . ')']);
            $df .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $df .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'ochir', 'value' => 1]);
            $df .= html_writer::tag('button', '🗑',
                ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-danger',
                 'title' => $t('im_p_delete')]);
            $df .= html_writer::end_tag('form');
            $amal .= ' ' . $df;
        }
        $hu .= html_writer::tag('td', $amal);
        echo html_writer::tag('tr', $hu);
    }
    echo html_writer::end_tag('tbody') . html_writer::end_tag('table');
    echo html_writer::end_div();
}

echo html_writer::end_div();   // tz-ishstoli-wrap
maket::tugat();
