<?php
// YANGI ISH (topshiriq) — beruvchi formasi (interaktiv, 2026-12-10 qayta dizayn).
//
// Qadam kartalari: (1) nima qilinadi, (2) kimga — xodimlar JONLI QIDIRUV
// bilan chip-tanlov, o'quvchilar guruh/kurs orqali + "hammasini belgilash",
// (3) muddat — tezkor tugmalar (ertaga/3 kun/juma), (4) fayl. Tanlov oddiy
// checkbox'larda qoladi (JS o'chsa ham forma ishlayveradi — progressive
// enhancement), JS faqat qidiruv/sanagich/tezkor muddat beradi.
// POST kontrakt o'zgarmagan: xodimlar[], oquvchilar[], sana, soat, fayllar[].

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
// Zavuch+ : barcha guruhlar; oddiy xodim: o'z tutor-guruhlari + o'z kurslari.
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

// Tanlangan manbadagi o'quvchilar.
$oquvchilar = [];
if ($manba !== '' && isset($manbalar[$manba])) {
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

    // Biriktirilgan fayllar — ish yaratildi, endi itemid bor.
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

echo html_writer::start_div('tz-mur tz-ish tz-ish-wiz');

echo html_writer::start_tag('form', ['method' => 'post', 'id' => 'tz-ish-forma',
    'enctype' => 'multipart/form-data', 'class' => 'tz-ish-forma']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'yubor', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'manba', 'value' => $manba]);

$qadam = function (string $raqam, string $sarlavha, string $ichi, string $izoh = '') {
    return html_writer::div(
        html_writer::div(
            html_writer::tag('span', $raqam, ['class' => 'tz-ish-step-n'])
            . html_writer::tag('span', $sarlavha, ['class' => 'tz-ish-step-t'])
            . ($izoh !== '' ? html_writer::tag('span', $izoh, ['class' => 'tz-ish-step-i']) : ''),
            'tz-ish-step-head')
        . html_writer::div($ichi, 'tz-ish-step-body'),
        'tz-ish-step');
};

// ========================================= 1. NIMA QILINISHI KERAK
$ichi = html_writer::empty_tag('input', ['type' => 'text', 'name' => 'sarlavha',
    'required' => 'required', 'maxlength' => 255, 'class' => 'tz-ish-kirit tz-ish-sarlavha',
    'placeholder' => $t('ii_sarlavha_hint')]);
$ichi .= html_writer::tag('textarea', '', ['name' => 'matn', 'rows' => 3,
    'class' => 'tz-fb-ctext', 'placeholder' => $t('ii_matn_hint')]);
echo $qadam('1', $t('ii_nima'), $ichi);

// ========================================= 2. KIMGA (xodim qidiruv + o'quvchi)
$xodimlar = ish::xodimlar($men);

// --- xodimlar: jonli qidiruv + chip-checkbox'lar
$xichi = html_writer::div(
    html_writer::empty_tag('input', ['type' => 'search', 'id' => 'tz-xqidir',
        'class' => 'tz-ish-kirit tz-ish-qidir', 'autocomplete' => 'off',
        'placeholder' => $t('ii_xodim_qidir')])
    . html_writer::tag('span', '', ['id' => 'tz-xsoni', 'class' => 'tz-ish-soni']),
    'tz-ish-qidirqator');
$chiplar = '';
foreach ($xodimlar as $uid => $x) {
    $chiplar .= html_writer::tag('label',
        html_writer::empty_tag('input', ['type' => 'checkbox',
            'name' => 'xodimlar[]', 'value' => $uid])
        . html_writer::tag('span', s($x['nom']))
        . ($x['rejim'] === 'sorov'
            ? html_writer::tag('em', $t('ii_sorov')) : ''),
        ['class' => 'tz-ish-pick', 'data-nom' => core_text::strtolower($x['nom'])]);
}
$xichi .= html_writer::div($chiplar, 'tz-ish-picklar', ['id' => 'tz-xro']);
$xichi .= html_writer::div($t('ii_sorov_eslatma'), 'tz-dir-sub');

$blok = html_writer::div(
    html_writer::div($t('ii_xodimlar'), 'tz-ish-kichik-sarlavha') . $xichi,
    'tz-ish-kimga-blok');

// --- o'quvchilar: guruh tanlash (GET reload) + chip-checkbox + hammasi
$oichi = '';
if ($manbalar) {
    $opts = html_writer::tag('option', $t('ii_manba_tanla'), ['value' => '']);
    foreach ($manbalar as $kod => $nom) {
        $opts .= html_writer::tag('option', s($nom), array_merge(['value' => $kod],
            $kod === $manba ? ['selected' => 'selected'] : []));
    }
    $oichi .= html_writer::tag('select', $opts, ['class' => 'tz-ish-kirit tz-ish-guruh',
        'onchange' => "location.href='"
            . (new moodle_url('/local/targetzenit/ish_yangi.php'))->out(false)
            . "?manba=' + encodeURIComponent(this.value)"]);
    if ($oquvchilar) {
        $oichi .= html_writer::div(
            html_writer::empty_tag('input', ['type' => 'search', 'id' => 'tz-oqidir',
                'class' => 'tz-ish-kirit tz-ish-qidir', 'autocomplete' => 'off',
                'placeholder' => $t('ii_oquvchi_qidir')])
            . html_writer::tag('button', $t('ii_hammasini'),
                ['type' => 'button', 'id' => 'tz-ohamma', 'class' => 'tz-dir-chip'])
            . html_writer::tag('span', '', ['id' => 'tz-osoni', 'class' => 'tz-ish-soni']),
            'tz-ish-qidirqator');
        $chiplar = '';
        foreach ($oquvchilar as $uid => $nom) {
            $chiplar .= html_writer::tag('label',
                html_writer::empty_tag('input', ['type' => 'checkbox',
                    'name' => 'oquvchilar[]', 'value' => $uid])
                . html_writer::tag('span', s($nom)),
                ['class' => 'tz-ish-pick', 'data-nom' => core_text::strtolower($nom)]);
        }
        $oichi .= html_writer::div($chiplar, 'tz-ish-picklar', ['id' => 'tz-oro']);
    } else if ($manba !== '') {
        $oichi .= html_writer::div($t('ii_bosh'), 'tz-dir-sub');
    }
    $blok .= html_writer::div(
        html_writer::div($t('ii_oquvchilar'), 'tz-ish-kichik-sarlavha') . $oichi,
        'tz-ish-kimga-blok');
}
echo $qadam('2', $t('ii_kimga'), $blok, $t('ii_kimga_izoh'));

// ========================================= 3. MUDDAT
$ichi = html_writer::div(
    html_writer::tag('button', $t('ii_m_bugun'), ['type' => 'button',
        'class' => 'tz-dir-chip tz-ish-tez', 'data-kun' => 0])
    . html_writer::tag('button', $t('ii_m_ertaga'), ['type' => 'button',
        'class' => 'tz-dir-chip tz-ish-tez', 'data-kun' => 1])
    . html_writer::tag('button', '+3 ' . $t('mur_days'), ['type' => 'button',
        'class' => 'tz-dir-chip tz-ish-tez', 'data-kun' => 3])
    . html_writer::tag('button', '+7 ' . $t('mur_days'), ['type' => 'button',
        'class' => 'tz-dir-chip tz-ish-tez', 'data-kun' => 7]),
    'tz-ish-tezlar');
$ichi .= html_writer::div(
    html_writer::empty_tag('input', ['type' => 'date', 'name' => 'sana', 'id' => 'tz-sana',
        'required' => 'required', 'class' => 'tz-ish-kirit tz-ish-sana',
        'value' => date('Y-m-d', time() + 3 * DAYSECS), 'min' => date('Y-m-d')])
    . html_writer::empty_tag('input', ['type' => 'time', 'name' => 'soat', 'id' => 'tz-soat',
        'value' => '18:00', 'class' => 'tz-ish-kirit tz-ish-sana']),
    'tz-ish-qidirqator');
$ichi .= html_writer::tag('label',
    html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'faylkerak',
        'value' => 1]) . ' ' . $t('ii_faylkerak'),
    ['class' => 'tz-ish-check']);
echo $qadam('3', $t('ii_muddat'), $ichi);

// ========================================= 4. FAYL
$ichi = html_writer::tag('label',
    html_writer::empty_tag('input', ['type' => 'file', 'name' => 'fayllar[]',
        'multiple' => 'multiple', 'id' => 'tz-fayl'])
    . html_writer::tag('span', '📎 ' . $t('ii_fayl_tanla'), ['class' => 'tz-ish-fayl-cta'])
    . html_writer::tag('span', '', ['id' => 'tz-fayl-nomlar', 'class' => 'tz-dir-sub']),
    ['class' => 'tz-ish-fayl-joy']);
$ichi .= html_writer::div($t('ii_fayl_hint',
    (object) ['mb' => round(ish::MAX_BYTES / 1048576), 'soni' => ish::MAX_FAYL]),
    'tz-dir-sub');
echo $qadam('4', $t('ii_fayllar_topshiriq'), $ichi, $t('ii_ixtiyoriy'));

// ---- yopishqoq yuborish paneli (tanlanganlar sanagichi bilan)
echo html_writer::div(
    html_writer::tag('span', '', ['id' => 'tz-jami', 'class' => 'tz-ish-jami'])
    . html_writer::tag('button', $t('ii_yuborish'),
        ['type' => 'submit', 'id' => 'tz-yubor', 'class' => 'tz-mur-btn tz-ish-yubor']),
    'tz-ish-yuborbar');

echo html_writer::end_tag('form');
echo html_writer::end_div();

// Jonli qidiruv / sanagich / tezkor muddat / fayl nomlari.
// AMD emas, oddiy inline JS: imtihon_yangi.php naqshi (js_amd_inline).
$PAGE->requires->js_amd_inline("
(function () {
    var forma = document.getElementById('tz-ish-forma');
    if (!forma) { return; }

    function filtr(inputId, roId, soniId) {
        var q = document.getElementById(inputId);
        var ro = document.getElementById(roId);
        if (!q || !ro) { return; }
        q.addEventListener('input', function () {
            var s = q.value.trim().toLowerCase();
            ro.querySelectorAll('.tz-ish-pick').forEach(function (l) {
                // Tanlangani qidiruvda ham yashirinmaydi — adashib yo'qolmasin.
                var mos = !s || (l.dataset.nom || '').indexOf(s) !== -1
                    || l.querySelector('input').checked;
                l.style.display = mos ? '' : 'none';
            });
        });
    }
    filtr('tz-xqidir', 'tz-xro', 'tz-xsoni');
    filtr('tz-oqidir', 'tz-oro', 'tz-osoni');

    function sanagich() {
        var x = forma.querySelectorAll('input[name=\"xodimlar[]\"]:checked').length;
        var o = forma.querySelectorAll('input[name=\"oquvchilar[]\"]:checked').length;
        var xs = document.getElementById('tz-xsoni');
        var os = document.getElementById('tz-osoni');
        if (xs) { xs.textContent = x ? x : ''; }
        if (os) { os.textContent = o ? o : ''; }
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

    // O'quvchilar: hammasini belgilash / bekor qilish (ko'rinayotganlarini).
    var hamma = document.getElementById('tz-ohamma');
    if (hamma) {
        hamma.addEventListener('click', function () {
            var korinayotgan = Array.prototype.filter.call(
                document.querySelectorAll('#tz-oro .tz-ish-pick'),
                function (l) { return l.style.display !== 'none'; });
            var bari = korinayotgan.every(function (l) {
                return l.querySelector('input').checked;
            });
            korinayotgan.forEach(function (l) {
                l.querySelector('input').checked = !bari;
            });
            sanagich();
        });
    }

    // Tezkor muddat tugmalari.
    document.querySelectorAll('.tz-ish-tez').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = new Date();
            d.setDate(d.getDate() + parseInt(b.dataset.kun, 10));
            var oy = ('0' + (d.getMonth() + 1)).slice(-2);
            var kun = ('0' + d.getDate()).slice(-2);
            document.getElementById('tz-sana').value =
                d.getFullYear() + '-' + oy + '-' + kun;
            document.querySelectorAll('.tz-ish-tez').forEach(function (x) {
                x.classList.remove('tz-on');
            });
            b.classList.add('tz-on');
        });
    });

    // Tanlangan fayl nomlari ko'rinib tursin.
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
