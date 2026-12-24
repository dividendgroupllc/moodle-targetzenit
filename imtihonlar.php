<?php
// IMTIHONLAR — o'qituvchi portali, imtihonlar ro'yxati (ekran A).
//
// IMTIHON_ARXITEKTURA.md 3-bo'lim. Test (quiz) + Yozma ish (assign) bitta
// jadvalda: guruh, tur, sana, holat, topshirgan/baholangan. Orqada Moodle;
// amal havolalari yadro sahifalariga (view/report/grade) olib boradi.

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_targetzenit\imtihon;
use local_targetzenit\imtihon_export;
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

// QAMROV: koordinator REJIMIdagi mas'ul (`manageexams`) BUTUN MAKTABNI
// ko'radi — kompyuterda (test/ingliz tili), yozma ish va qog'oz imtihonlar,
// kim yaratgani bilan. Fan o'qituvchisi — faqat o'z kurslarini; ikki rolli
// xodim «o'qituvchi» rejimini tanlasa, u ham oddiy o'qituvchidek ko'radi.
// Admin rejim()'da chetlab o'tiladi — unga to'liq qamrov qoladi.
$cankoord = is_siteadmin()
    ? has_capability('local/targetzenit:manageexams', $context)
    : maket::rejim() === 'koordinator';

$rows = $cankoord ? imtihon::royxat_maktab() : imtihon::royxat((int) $USER->id);
$yaratkurslar = topshiriq::yaratish_kurslari((int) $USER->id);

// Ingliz tili (Excel) imtihonlari — bu quiz'larning amali jonli kuzatuvga boradi.
$encmids = $rows ? $DB->get_records_list('local_targetzenit_enexam', 'cmid',
    array_map(fn($r) => (int) $r->cmid, $rows), '', 'cmid, id') : [];

$paperlar = imtihon::paper_royxat((int) $USER->id, $cankoord);

// Yaratuvchi ustuni — koordinator ko'rinishida (o'qituvchi o'zinikini ko'radi,
// unga bu ustun ortiqcha shovqin).
$yaratuvchilar = $cankoord ? imtihon::yaratuvchilar($rows) : [];

// Paper qatorining guruh/fan/o'qituvchisi — filtr va ustunlar bitta manbadan.
$paperof = function(\stdClass $pr): array {
    list($g, $f) = topshiriq::guruh_fan(
        (string) $pr->courseidnumber, (string) $pr->coursefullname);
    return [$g !== '' ? $g : (string) $pr->groupname, $f,
        \local_targetzenit\dashboard::ism($pr->yfirstname ?? null, $pr->ylastname ?? null)];
};

// --------------------------------------------- YAKKA IMTIHON EXCEL (filtrsiz)
// Har imtihonning o'z fayli: shu imtihonni topshirgan o'quvchilar + ballari.
if ($cankoord && ($excmid = optional_param('exam_export', 0, PARAM_INT))
        && confirm_sesskey()) {
    foreach ($rows as $r) {
        if ((int) $r->cmid === $excmid) {
            imtihon_export::bitta_yukla($r, isset($encmids[$excmid]),
                (string) ($yaratuvchilar[$excmid] ?? ''));
        }
    }
}
if ($cankoord && ($exsit = optional_param('paper_export', 0, PARAM_INT))
        && confirm_sesskey()) {
    foreach ($paperlar as $pr) {
        if ((int) $pr->sittingid === $exsit) {
            imtihon_export::paper_bitta_yukla($pr);
        }
    }
}

// --------------------------------------------------- FILTRLAR (koordinator)
// Erkin qidiruv + sana oralig'i + guruh + fan + o'qituvchi. Hammasi GET —
// natija havolasini ulashsa bo'ladi; Excel ham AYNAN filtrlangani bilan tushadi.
$fq = trim(optional_param('q', '', PARAM_RAW));
$fdan = optional_param('dan', '', PARAM_RAW);
$fgacha = optional_param('gacha', '', PARAM_RAW);
$fguruh = trim(optional_param('fguruh', '', PARAM_RAW));
$ffan = trim(optional_param('ffan', '', PARAM_RAW));
$foq = trim(optional_param('foq', '', PARAM_RAW));
$sanami = fn(string $s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1;
$fdan = $sanami($fdan) ? $fdan : '';
$fgacha = $sanami($fgacha) ? $fgacha : '';
$filtrbor = $fq !== '' || $fdan !== '' || $fgacha !== '' || $fguruh !== ''
    || $ffan !== '' || $foq !== '';

// Tanlov ro'yxatlari — FILTRLANMAGAN to'plamdan (variant yo'qolib qolmasin).
$opt_guruh = [];
$opt_fan = [];
$opt_oq = [];
foreach ($rows as $r) {
    $opt_guruh[(string) $r->guruh] = true;
    if ((string) $r->fan !== '') {
        $opt_fan[(string) $r->fan] = true;
    }
    $kim = (string) ($yaratuvchilar[(int) $r->cmid] ?? '');
    if ($kim !== '') {
        $opt_oq[$kim] = true;
    }
}
foreach ($paperlar as $pr) {
    list($pg, $pf, $pkim) = $paperof($pr);
    $opt_guruh[$pg] = true;
    if ($pf !== '') {
        $opt_fan[$pf] = true;
    }
    if ($pkim !== '') {
        $opt_oq[$pkim] = true;
    }
}
ksort($opt_guruh);
ksort($opt_fan);
ksort($opt_oq);

if ($filtrbor) {
    $d1 = $fdan !== '' ? strtotime($fdan) : null;
    $d2 = $fgacha !== '' ? strtotime($fgacha) + 86399 : null;
    $qkichik = core_text::strtolower($fq);
    $mos = function(string $matn, string $guruh, string $fan, string $kim,
            int $sana) use ($fq, $qkichik, $fguruh, $ffan, $foq, $d1, $d2): bool {
        if ($fguruh !== '' && $guruh !== $fguruh) {
            return false;
        }
        if ($ffan !== '' && $fan !== $ffan) {
            return false;
        }
        if ($foq !== '' && $kim !== $foq) {
            return false;
        }
        if ($d1 !== null && ($sana === 0 || $sana < $d1)) {
            return false;
        }
        if ($d2 !== null && ($sana === 0 || $sana > $d2)) {
            return false;
        }
        if ($fq !== '' && core_text::strpos(core_text::strtolower(
                $matn . ' ' . $guruh . ' ' . $fan . ' ' . $kim), $qkichik) === false) {
            return false;
        }
        return true;
    };
    $rows = array_filter($rows, fn($r) => $mos((string) $r->name,
        (string) $r->guruh, (string) $r->fan,
        (string) ($yaratuvchilar[(int) $r->cmid] ?? ''),
        (int) $r->duedate ?: (int) $r->ochilish));
    $paperlar = array_filter($paperlar, function($pr) use ($mos, $paperof) {
        list($pg, $pf, $pkim) = $paperof($pr);
        return $mos((string) $pr->name, $pg, $pf, $pkim,
            (int) strtotime((string) $pr->examdate));
    });
}

list($faol, $baho, $buhafta) = imtihon::stat($rows);

// EXCEL EKSPORT (butun ro'yxat) — fayl HTTP sarlavhalari bilan ketadi, sahifa
// chizilgunga QADAR. Qamrov EKRANDAGI bilan BIR XIL: filtr qo'llangan bo'lsa
// faylga ham qo'llanadi.
if ($cankoord && optional_param('export', 0, PARAM_INT) && confirm_sesskey()) {
    imtihon_export::yukla($rows, $paperlar, $encmids, $yaratuvchilar);
}

maket::boshla('imtihon');
echo html_writer::start_div('tz-ishstoli-wrap');

// --------------------------------------------------- SARLAVHA + YARATISH
echo html_writer::start_div('tz-im-head');
echo html_writer::div(
    html_writer::tag('div', $t('im_nav'), ['class' => 'tzp-h1'])
    . html_writer::tag('div', $t($cankoord ? 'im_koord_sub' : 'im_sub'),
        ['class' => 'tzp-sub']));
// Joriy filtr qiymatlari — Excel havolasi va forma uchun bitta manba.
$filtrparams = array_filter(['q' => $fq, 'dan' => $fdan, 'gacha' => $fgacha,
    'fguruh' => $fguruh, 'ffan' => $ffan, 'foq' => $foq],
    fn($v) => $v !== '');
$tugmalar = '';
if ($cankoord) {
    // O'quvchi kesimi: guruh -> o'quvchi -> barcha fanlardan ballari.
    $tugmalar .= html_writer::link(
        new moodle_url('/local/targetzenit/imtihon_oquvchi.php'),
        '👤 ' . $t('im_oq_nav'),
        ['class' => 'btn btn-outline-primary btn-sm tz-nowrap me-2']) . ' ';
}
// Excel — koordinator butun ro'yxatni (ekrandagi, ya'ni filtrlangan holida).
if ($cankoord && ($rows || $paperlar)) {
    $tugmalar .= html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php',
        $filtrparams + ['export' => 1, 'sesskey' => sesskey()]),
        '⬇ ' . $t('bh_excel'),
        ['class' => 'btn btn-outline-success btn-sm tz-nowrap me-2',
         'title' => $t('im_excelhint')]) . ' ';
}
if ($yaratkurslar) {
    $tugmalar .= html_writer::link(new moodle_url('/local/targetzenit/imtihon_en_yangi.php'),
            '🇬🇧 ' . $t('en_list_btn'),
            ['class' => 'btn btn-outline-primary btn-sm tz-nowrap me-2'])
        . ' '
        . html_writer::link(new moodle_url('/local/targetzenit/imtihon_yangi.php'),
            $t('im_new'), ['class' => 'btn btn-primary btn-sm tz-nowrap']);
}
if ($tugmalar !== '') {
    echo html_writer::div($tugmalar, 'tz-nowrap');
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

// --------------------------------------------------- FILTR PANELI (koordinator)
if ($cankoord) {
    $sel = function(string $nom, array $optlar, string $joriy, string $bosh) {
        $opts = ['' => $bosh];
        foreach (array_keys($optlar) as $v) {
            $opts[$v] = $v;
        }
        return html_writer::select($opts, $nom, $joriy, false,
            ['class' => 'form-control form-control-sm']);
    };
    $f = html_writer::start_tag('form', ['method' => 'get',
        'action' => (new moodle_url('/local/targetzenit/imtihonlar.php'))->out(false),
        'class' => 'tzp-card p-2 mb-3 d-flex flex-wrap align-items-center',
        'style' => 'gap:8px']);
    $f .= html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q',
        'value' => $fq, 'placeholder' => '🔍 ' . $t('im_f_search'),
        'class' => 'form-control form-control-sm', 'style' => 'max-width:220px']);
    $f .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'dan',
        'value' => $fdan, 'title' => $t('im_f_dan'),
        'class' => 'form-control form-control-sm', 'style' => 'max-width:160px']);
    $f .= html_writer::tag('span', '—', ['class' => 'text-muted']);
    $f .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'gacha',
        'value' => $fgacha, 'title' => $t('im_f_gacha'),
        'class' => 'form-control form-control-sm', 'style' => 'max-width:160px']);
    $f .= $sel('fguruh', $opt_guruh, $fguruh, $t('im_f_allgroups'));
    $f .= $sel('ffan', $opt_fan, $ffan, $t('im_f_allfans'));
    $f .= $sel('foq', $opt_oq, $foq, $t('im_f_allteachers'));
    $f .= html_writer::tag('button', $t('im_f_show'),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']);
    if ($filtrbor) {
        $f .= html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php'),
            '✕ ' . $t('im_f_reset'), ['class' => 'btn btn-sm btn-outline-secondary']);
    }
    $f .= html_writer::end_tag('form');
    echo $f;
}

// --------------------------------------------------- RO'YXAT
if (!$rows) {
    echo html_writer::div($t('im_empty'), 'tzp-empty m-3');
} else {
    echo html_writer::start_div('tzp-card p-0 tz-scroll');
    echo html_writer::start_tag('table', ['class' => 'tz-im-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::start_tag('tr');
    $boshlar = ['im_col_exam', 'im_col_group', 'im_col_type', 'im_col_date',
                'im_col_status', 'im_col_progress', ''];
    if ($cankoord) {
        // Koordinator kim yaratganini ko'radi — guruhdan keyin.
        array_splice($boshlar, 2, 0, ['teacher']);
    }
    foreach ($boshlar as $h) {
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
        if ($cankoord) {
            $hujayra .= html_writer::tag('td',
                s((string) ($yaratuvchilar[(int) $r->cmid] ?? '—')),
                ['class' => 'tz-nowrap']);
        }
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
        }
        // Har imtihonning O'Z Excel'i — shu imtihon natijalarigina (koordinator).
        if ($cankoord) {
            $amal .= ' ' . html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php',
                ['exam_export' => (int) $r->cmid, 'sesskey' => sesskey()]),
                '⬇', ['class' => 'btn btn-sm btn-outline-success',
                      'title' => $t('bh_excel')]);
        }
        // O'CHIRISH — KOORDINATORGA YO'Q (foydalanuvchi qarori, 2026-12-24):
        // faqat admin yoki kursning o'z o'qituvchisi. Server-tomon tekshiruv
        // modul_ochir ichida baribir bor.
        if (imtihon::modul_ochira_oladi((int) $r->courseid, (int) $USER->id)) {
            // 3+ o'quvchi topshirgan imtihonda o'chirish FAQAT ADMINGA —
            // o'qituvchiga 🗑 o'rniga 🔒 ko'rinadi.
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
// ($paperlar va $cankoord yuqorida, eksport bilan bitta joyda hisoblangan.)
if ($paperlar) {
    echo html_writer::tag('div', '🧾 ' . $t('im_paper_sec'), ['class' => 'tzp-h3 mt-3']);
    echo html_writer::start_div('tzp-card p-0 tz-scroll');
    echo html_writer::start_tag('table', ['class' => 'tz-im-table']);
    echo html_writer::start_tag('thead') . html_writer::start_tag('tr');
    $pboshlar = ['im_col_exam', 'im_col_group', 'im_col_type', 'im_col_date',
                 'im_col_max', 'im_col_progress', ''];
    if ($cankoord) {
        array_splice($pboshlar, 2, 0, ['teacher']);
    }
    foreach ($pboshlar as $h) {
        echo html_writer::tag('th', $h === '' ? '' : $t($h));
    }
    echo html_writer::end_tag('tr') . html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');
    foreach ($paperlar as $pr) {
        $hu = html_writer::tag('td', html_writer::tag('b', s($pr->name)));
        list($pg, $pf) = \local_targetzenit\topshiriq::guruh_fan(
            (string) $pr->courseidnumber, (string) $pr->coursefullname);
        $hu .= html_writer::tag('td', s($pg . ($pf !== '' ? ' — ' . $pf : '')));
        if ($cankoord) {
            $pkim = \local_targetzenit\dashboard::ism(
                $pr->yfirstname ?? null, $pr->ylastname ?? null);
            $hu .= html_writer::tag('td', s($pkim !== '' ? $pkim : '—'),
                ['class' => 'tz-nowrap']);
        }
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
        // Har paper imtihonning O'Z Excel'i (koordinator).
        if ($cankoord) {
            $amal .= ' ' . html_writer::link(new moodle_url('/local/targetzenit/imtihonlar.php',
                ['paper_export' => (int) $pr->sittingid, 'sesskey' => sesskey()]),
                '⬇', ['class' => 'btn btn-sm btn-outline-success',
                      'title' => $t('bh_excel')]);
        }
        // O'chirish — FAQAT admin yoki (koordinator bo'lmagan) yaratuvchi
        // o'qituvchi (2026-12-24 qarori; tahrir baho ekranida). Server-tomon
        // tekshiruv paper_ochir ichida ham bor.
        if (is_siteadmin()
                || (!$cankoord && (int) $pr->createdby === (int) $USER->id)) {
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
