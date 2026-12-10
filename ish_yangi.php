<?php
// YANGI ISH — tzc wizard (namuna 8e51c3e5 ko'chirmasi, 2026-12-10 3-to'lqin).
//
// 4 qadam-karta: (1) nima, (2) kimga — Xodimlar/O'quvchilar tablari, jonli
// qidiruv, chip-tanlov, "Hammasini belgilash" (butun guruh), (3) muddat —
// tezkor tugmalar, (4) fayl-drop. Tanlov oddiy checkbox (JS'siz ham ishlaydi).
// POST kontrakt: xodimlar[], oquvchilar[], sarlavha, matn, sana, soat,
// faylkerak, fayllar[] — o'zgarmagan.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ish;
use local_targetzenit\journal;
use local_targetzenit\lesson;
use local_targetzenit\output\shell;
use local_targetzenit\timetable;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/ish_yangi.php'));

$men = (int) $USER->id;
$daraja = ish::daraja($men);
if ($daraja === ish::D_OQUVCHI) {
    redirect(new moodle_url('/local/targetzenit/oquvchi_portal.php'));
}

$t = fn(string $k, $a = null) => get_string($k, 'local_targetzenit', $a);
$manba = optional_param('manba', '', PARAM_RAW_TRIMMED);   // "guruh:7 A" | "kurs:123"

// ---------------------------------------------- O'QUVCHI MANBALARI RO'YXATI
$yil = (string) timetable::current_year();
$manbalar = [];
if ($daraja >= ish::D_ZAVUCH) {
    global $DB;
    $idnlar = $DB->get_fieldset_sql(
        "SELECT DISTINCT idnumber FROM {course} WHERE idnumber LIKE :p",
        ['p' => $yil . '::%']);
    $guruhlar = [];
    foreach ($idnlar as $idn) {
        $q = explode('::', (string) $idn);
        if (isset($q[1]) && $q[1] !== '') {
            $guruhlar[$q[1]] = true;
        }
    }
    $guruhlar = array_keys($guruhlar);
    natcasesort($guruhlar);
    foreach ($guruhlar as $g) {
        $manbalar['guruh:' . $g] = $g;
    }
} else {
    foreach (ish::tutor_guruhlari($men) as $g) {
        $manbalar['guruh:' . $g] = $t('ii_sinfim_yorliq', $g);
    }
    foreach (journal::my_courses($men, $yil) as $cid => $nom) {
        $manbalar['kurs:' . $cid] = $nom;
    }
}

$oquvchilar = [];
if ($manba !== '' && isset($manbalar[$manba])) {
    // DIQQAT: $turi EMAS (u boshqa sahifalarda rejim) — bu manba turi.
    [$mturi, $qiymat] = explode(':', $manba, 2);
    if ($mturi === 'guruh') {
        $oquvchilar = ish::guruh_oquvchilari($qiymat);
    } else {
        $cctx = context_course::instance((int) $qiymat, IGNORE_MISSING);
        if ($cctx) {
            foreach (lesson::students($cctx) as $s) {
                $oquvchilar[(int) $s->id] = fullname($s);
            }
        }
    }
}

// --------------------------------------------------------------- YUBORISH
if (optional_param('yubor', 0, PARAM_INT) && confirm_sesskey()) {
    $sana = required_param('sana', PARAM_RAW_TRIMMED);
    $soat = optional_param('soat', '18:00', PARAM_RAW_TRIMMED);
    $dt = DateTime::createFromFormat('Y-m-d H:i', $sana . ' ' . $soat,
        core_date::get_user_timezone_object());
    $muddat = $dt ? $dt->getTimestamp() : 0;

    $ijrochilar = array_merge(
        optional_param_array('xodimlar', [], PARAM_INT),
        optional_param_array('oquvchilar', [], PARAM_INT));

    $data = (object) [
        'sarlavha' => required_param('sarlavha', PARAM_TEXT),
        'matn' => optional_param('matn', '', PARAM_TEXT),
        'muddat' => $muddat,
        'faylkerak' => optional_param('faylkerak', 0, PARAM_INT),
    ];
    $natija = ish::yarat($data, $ijrochilar);

    $xatolar = [];
    if (!empty($_FILES['fayllar']['name'][0] ?? '')) {
        $xatolar = ish::fayl_yukla(ish::FILEAREA, $natija->ishid, $men);
    }
    if ($natija->taqiq) {
        $xatolar[] = $t('ii_taqiq_ogoh', count($natija->taqiq));
    }
    redirect(new moodle_url('/local/targetzenit/ish.php', ['id' => $natija->ishid]),
        $xatolar ? implode(' · ', $xatolar) : $t('ii_yaratildi'), 0,
        $xatolar ? \core\output\notification::NOTIFY_WARNING
                 : \core\output\notification::NOTIFY_SUCCESS);
}

// ---------------------------------------------------------------- CHIZISH
shell::setup($PAGE, $t('ii_yangi'));
echo $OUTPUT->header();
shell::start_menu('ishlarim', $t('ii_yangi'), $t('ii_yangi_sub'),
    html_writer::link(new moodle_url('/local/targetzenit/ishlarim.php'),
        '← ' . $t('ii_panel'), ['class' => 'tz-dir-chip']),
    shell::ish_menu());

echo html_writer::empty_tag('link', ['rel' => 'stylesheet',
    'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']);
echo html_writer::start_div('tzc', ['style' => 'max-width:820px']);

echo html_writer::start_tag('form', ['method' => 'post', 'id' => 'tz-ish-forma',
    'enctype' => 'multipart/form-data']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yubor', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'manba', 'value' => $manba]);

$qadam = fn(string $n, string $sarlavha, string $ichi, string $izoh = '') =>
    html_writer::div(
        html_writer::div(
            html_writer::tag('span', $n, ['class' => 'tzc-qn'])
            . html_writer::tag('span', $sarlavha, ['class' => 'tzc-qt'])
            . ($izoh !== '' ? html_writer::tag('span', $izoh, ['class' => 'tzc-qi']) : ''),
            'tzc-qh')
        . html_writer::div($ichi, 'tzc-qb'),
        'tzc-q');

// ============================== 1. NIMA
$ichi = html_writer::empty_tag('input', ['type' => 'text', 'name' => 'sarlavha',
    'required' => 'required', 'maxlength' => 255, 'class' => 'tzc-in katta',
    'placeholder' => $t('ii_sarlavha_hint')]);
$ichi .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 2,
    'class' => 'tzc-in', 'placeholder' => $t('ii_matn_hint')]);
echo $qadam('1', $t('ii_nima'), $ichi);

// ============================== 2. KIMGA
$xodimlar = ish::xodimlar($men);
$faol_tab = $manba !== '' ? 'o' : 'x';

// Xodimlar paneli: qidiruv + chip-checkbox'lar.
$xichi = html_writer::div(
    html_writer::empty_tag('input', ['type' => 'search', 'id' => 'tz-xqidir',
        'class' => 'tzc-in', 'autocomplete' => 'off',
        'placeholder' => $t('ii_xodim_qidir')])
    . html_writer::tag('span', '', ['id' => 'tz-xsoni', 'class' => 'tzc-soni']),
    'tzc-qidirq');
$chiplar = '';
foreach ($xodimlar as $uid => $x) {
    $chiplar .= html_writer::tag('label',
        html_writer::empty_tag('input', ['type' => 'checkbox',
            'name' => 'xodimlar[]', 'value' => $uid])
        . html_writer::tag('span', s($x['nom']))
        . ($x['rejim'] === 'sorov' ? html_writer::tag('em', $t('ii_sorov')) : ''),
        ['class' => 'tzc-pick', 'data-nom' => core_text::strtolower($x['nom'])]);
}
$xichi .= html_writer::div($chiplar, 'tzc-picks', ['id' => 'tz-xro']);
$xichi .= html_writer::div($t('ii_sorov_eslatma'), 'tzc-hint');

// O'quvchilar paneli: guruh (GET reload) + qidiruv + hammasi + chip'lar.
$oichi = '';
if ($manbalar) {
    $opts = html_writer::tag('option', $t('ii_manba_tanla'), ['value' => '']);
    foreach ($manbalar as $kod => $nom) {
        $opts .= html_writer::tag('option', s($nom), array_merge(['value' => $kod],
            $kod === $manba ? ['selected' => 'selected'] : []));
    }
    $oichi .= html_writer::start_div('tzc-qidirq');
    $oichi .= html_writer::tag('select', $opts, ['class' => 'tzc-in',
        'style' => 'flex:0 0 200px',
        'onchange' => "location.href='"
            . (new moodle_url('/local/targetzenit/ish_yangi.php'))->out(false)
            . "?manba=' + encodeURIComponent(this.value)"]);
    if ($oquvchilar) {
        $oichi .= html_writer::empty_tag('input', ['type' => 'search',
            'id' => 'tz-oqidir', 'class' => 'tzc-in', 'autocomplete' => 'off',
            'placeholder' => $t('ii_oquvchi_qidir')]);
        $oichi .= html_writer::tag('button', $t('ii_hammasini'),
            ['type' => 'button', 'id' => 'tz-ohamma', 'class' => 'tzc-hamma']);
        $oichi .= html_writer::tag('span', '', ['id' => 'tz-osoni', 'class' => 'tzc-soni']);
    }
    $oichi .= html_writer::end_div();
    if ($oquvchilar) {
        $chiplar = '';
        foreach ($oquvchilar as $uid => $nom) {
            $chiplar .= html_writer::tag('label',
                html_writer::empty_tag('input', ['type' => 'checkbox',
                    'name' => 'oquvchilar[]', 'value' => $uid])
                . html_writer::tag('span', s($nom)),
                ['class' => 'tzc-pick', 'data-nom' => core_text::strtolower($nom)]);
        }
        $oichi .= html_writer::div($chiplar, 'tzc-picks', ['id' => 'tz-oro']);
    } else if ($manba !== '') {
        $oichi .= html_writer::div($t('ii_bosh'), 'tzc-hint');
    }
} else {
    $oichi = html_writer::div($t('ii_bosh'), 'tzc-hint');
}

$blok = html_writer::div(
    html_writer::tag('button', $t('ii_xodimlar')
        . html_writer::tag('span', '', ['id' => 'tz-xtabn', 'class' => 'n']),
        ['type' => 'button', 'id' => 'tz-ktx',
         'class' => $faol_tab === 'x' ? 'on' : ''])
    . html_writer::tag('button', $t('ii_oquvchilar')
        . html_writer::tag('span', '', ['id' => 'tz-otabn', 'class' => 'n']),
        ['type' => 'button', 'id' => 'tz-kto',
         'class' => $faol_tab === 'o' ? 'on' : '']),
    'tzc-kt');
$blok .= html_writer::div($xichi, '',
    ['id' => 'tz-xblok'] + ($faol_tab === 'x' ? [] : ['hidden' => 'hidden']));
$blok .= html_writer::div($oichi, '',
    ['id' => 'tz-oblok'] + ($faol_tab === 'o' ? [] : ['hidden' => 'hidden']));
echo $qadam('2', $t('ii_kimga'), $blok, $t('ii_kimga_izoh'));

// ============================== 3. MUDDAT
$ichi = html_writer::div(
    html_writer::tag('button', $t('ii_m_bugun'), ['type' => 'button',
        'class' => '', 'data-kun' => 0])
    . html_writer::tag('button', $t('ii_m_ertaga'), ['type' => 'button',
        'class' => '', 'data-kun' => 1])
    . html_writer::tag('button', '+3 ' . $t('mur_days'), ['type' => 'button',
        'class' => 'on', 'data-kun' => 3])
    . html_writer::tag('button', '+7 ' . $t('mur_days'), ['type' => 'button',
        'class' => '', 'data-kun' => 7]),
    'tzc-tez');
$ichi .= html_writer::div(
    html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana', 'id' => 'tz-sana',
        'required' => 'required', 'class' => 'tzc-in',
        'value' => date('Y-m-d', time() + 3 * DAYSECS), 'min' => date('Y-m-d')])
    . html_writer::empty_tag('input', ['type' => 'time', 'name' => 'soat',
        'value' => '18:00', 'class' => 'tzc-in'])
    . html_writer::tag('label',
        html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'faylkerak',
            'value' => 1]) . ' ' . $t('ii_faylkerak'),
        ['class' => 'tzc-check']),
    'tzc-sanaq');
echo $qadam('3', $t('ii_muddat'), $ichi);

// ============================== 4. FAYL
$ichi = html_writer::tag('label',
    html_writer::empty_tag('input', ['type' => 'file', 'name' => 'fayllar[]',
        'multiple' => 'multiple', 'id' => 'tz-fayl'])
    . '📎 ' . $t('ii_fayl_tanla')
    . html_writer::tag('span', '', ['id' => 'tz-fayl-nomlar', 'class' => 'nomlar']),
    ['class' => 'tzc-drop']);
echo $qadam('4', $t('ii_fayllar_topshiriq'), $ichi,
    $t('ii_ixtiyoriy') . ' · ' . $t('ii_fayl_hint',
        (object) ['mb' => round(ish::MAX_BYTES / 1048576), 'soni' => ish::MAX_FAYL]));

// ---- yopishqoq yuborish paneli
echo html_writer::div(
    html_writer::tag('span', '', ['id' => 'tz-jami', 'class' => 'jami'])
    . html_writer::tag('button', $t('ii_yuborish') . ' →',
        ['type' => 'submit', 'id' => 'tz-yubor', 'class' => 'tzc-cta']),
    'tzc-foot');

echo html_writer::end_tag('form');
echo html_writer::end_div();

// Jonli qidiruv / sanagich / tablar / tezkor muddat / fayl nomlari.
$PAGE->requires->js_amd_inline("
(function () {
    var forma = document.getElementById('tz-ish-forma');
    if (!forma) { return; }

    function filtr(inputId, roId) {
        var q = document.getElementById(inputId);
        var ro = document.getElementById(roId);
        if (!q || !ro) { return; }
        q.addEventListener('input', function () {
            var s = q.value.trim().toLowerCase();
            ro.querySelectorAll('.tzc-pick').forEach(function (l) {
                var mos = !s || (l.dataset.nom || '').indexOf(s) !== -1
                    || l.querySelector('input').checked;
                l.style.display = mos ? '' : 'none';
            });
        });
    }
    filtr('tz-xqidir', 'tz-xro');
    filtr('tz-oqidir', 'tz-oro');

    function sanagich() {
        var x = forma.querySelectorAll('input[name=\"xodimlar[]\"]:checked').length;
        var o = forma.querySelectorAll('input[name=\"oquvchilar[]\"]:checked').length;
        [['tz-xsoni', x], ['tz-osoni', o], ['tz-xtabn', x], ['tz-otabn', o]]
            .forEach(function (p) {
                var el = document.getElementById(p[0]);
                if (el) { el.textContent = p[1] ? p[1] : ''; }
            });
        var jami = document.getElementById('tz-jami');
        var tugma = document.getElementById('tz-yubor');
        if (jami) {
            jami.textContent = (x + o)
                ? M.util.get_string('ii_tanlandi', 'local_targetzenit', x + o) : '';
        }
        if (tugma) { tugma.disabled = (x + o) === 0; }
    }
    forma.addEventListener('change', sanagich);
    sanagich();

    // Kimga tablari (yashirin panel tanlovlari saqlanadi).
    function kimgatab(k) {
        var xb = document.getElementById('tz-xblok');
        var ob = document.getElementById('tz-oblok');
        if (xb) { xb.hidden = k !== 'x'; }
        if (ob) { ob.hidden = k !== 'o'; }
        var bx = document.getElementById('tz-ktx');
        var bo = document.getElementById('tz-kto');
        if (bx) { bx.classList.toggle('on', k === 'x'); }
        if (bo) { bo.classList.toggle('on', k === 'o'); }
    }
    var bx = document.getElementById('tz-ktx');
    var bo = document.getElementById('tz-kto');
    if (bx) { bx.addEventListener('click', function () { kimgatab('x'); }); }
    if (bo) { bo.addEventListener('click', function () { kimgatab('o'); }); }

    // O'quvchilar: ko'rinayotganlarni hammasini belgilash / bekor qilish.
    var hamma = document.getElementById('tz-ohamma');
    if (hamma) {
        hamma.addEventListener('click', function () {
            var kor = Array.prototype.filter.call(
                document.querySelectorAll('#tz-oro .tzc-pick'),
                function (l) { return l.style.display !== 'none'; });
            var bari = kor.every(function (l) {
                return l.querySelector('input').checked;
            });
            kor.forEach(function (l) { l.querySelector('input').checked = !bari; });
            sanagich();
        });
    }

    // Tezkor muddat tugmalari.
    document.querySelectorAll('.tzc-tez button').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = new Date();
            d.setDate(d.getDate() + parseInt(b.dataset.kun, 10));
            var oy = ('0' + (d.getMonth() + 1)).slice(-2);
            var kun = ('0' + d.getDate()).slice(-2);
            document.getElementById('tz-sana').value =
                d.getFullYear() + '-' + oy + '-' + kun;
            document.querySelectorAll('.tzc-tez button').forEach(function (x) {
                x.classList.remove('on');
            });
            b.classList.add('on');
        });
    });

    // Tanlangan fayl nomlari.
    var fayl = document.getElementById('tz-fayl');
    if (fayl) {
        fayl.addEventListener('change', function () {
            var nomlar = Array.prototype.map.call(fayl.files, function (f) {
                return f.name;
            }).join(', ');
            document.getElementById('tz-fayl-nomlar').textContent = nomlar;
        });
    }
})();
");
$PAGE->requires->strings_for_js(['ii_tanlandi'], 'local_targetzenit');

shell::end();
echo $OUTPUT->footer();
