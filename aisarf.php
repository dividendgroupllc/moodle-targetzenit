<?php
// Copyright (c) 2026, Target Zenit
//
// AI TOKEN SARFI HISOBOTI — faqat sayt ma'muri.
//
// Sahifa javob beradigan savollar (2026-12-01, 26$ hodisasining saboqi):
//   «qaysi kuni qancha token ketdi?», «necha soat dars yozildi?»,
//   «qaysi dars qancha yedi?», «haftalik/oylik sarf qanday?»
//
// Ma'lumot manbai: local_targetzenit_aiusage — har muvaffaqiyatli Gemini
// so'rovi bitta qator (classes/ai.php `sarf_yoz()`). Jadval 2026-12-01 dan
// to'la boshlagan: undan OLDINGI sarf bu yerda KO'RINMAYDI (yozilmagan).
//
// Narx TAXMINIY: ai::NARXLAR dagi tarif (2026 oxirigacha) bo'yicha, audio
// kirish ham matn narxida hisoblanadi. Aniq hisob-kitob Google hisobida.

require(__DIR__ . '/../../config.php');

use local_targetzenit\ai;

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$davr = optional_param('davr', 'kun', PARAM_ALPHA);   // kun | hafta | oy
if (!in_array($davr, ['kun', 'hafta', 'oy'], true)) {
    $davr = 'kun';
}

// Sana oralig'i filtri (ixtiyoriy): dan/gacha = YYYY-MM-DD.
// `sana` — bitta kunga "burg'ulash": o'sha kuni tahlil qilingan darslar ro'yxati.
$sanami = function (string $s): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : '';
};
$dan = $sanami(optional_param('dan', '', PARAM_RAW_TRIMMED));
$gacha = $sanami(optional_param('gacha', '', PARAM_RAW_TRIMMED));
$sana = $sanami(optional_param('sana', '', PARAM_RAW_TRIMMED));
if ($dan && $gacha && $dan > $gacha) {
    [$dan, $gacha] = [$gacha, $dan];
}

$urlparam = array_filter(['davr' => $davr, 'dan' => $dan, 'gacha' => $gacha]);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/targetzenit/aisarf.php', $urlparam));
$PAGE->set_pagelayout('admin');
$PAGE->set_title('AI sarfi — token hisobi');
$PAGE->set_heading('AI sarfi — token hisobi');

// Toshkent UTC+5, DST yo'q — kun chegarasi shu siljish bilan olinadi.
const TZ_SILJISH = 18000;

/** Unix kundan (epoch/86400) mahalliy sana obyekti. */
function tz_sana(int $kun): \DateTime {
    $d = new \DateTime('@' . ($kun * 86400));
    $d->setTimezone(new \DateTimeZone('Asia/Tashkent'));
    return $d;
}

/** YYYY-MM-DD (Toshkent) kunining boshlanish epochi. */
function tz_epoch(string $sana): int {
    return (new \DateTime($sana . ' 00:00:00', new \DateTimeZone('Asia/Tashkent')))
        ->getTimestamp();
}

// Oraliq filtri SQL sharti (ikkala jadvalga bir xil qo'llanadi).
$oraliq = '';
if ($dan) {
    $oraliq .= ' AND timecreated >= ' . tz_epoch($dan);
}
if ($gacha) {
    $oraliq .= ' AND timecreated < ' . (tz_epoch($gacha) + 86400);
}

// ---------------- 1) Sarf: kun + model kesimida (narx uchun model kerak)
$sarf = $DB->get_records_sql("
    SELECT MIN(id) AS id,
           FLOOR((timecreated + " . TZ_SILJISH . ") / 86400) AS kun,
           model,
           COUNT(*) AS sorovlar,
           COUNT(DISTINCT lessonid) AS darslar,
           SUM(audiosec) AS audiosek,
           SUM(intokens) AS kirish,
           SUM(outtokens) AS chiqish,
           SUM(thinktokens) AS fikrlash,
           SUM(totaltokens) AS jami,
           MAX(timecreated) AS oxirgi
      FROM {local_targetzenit_aiusage}
     WHERE 1=1 {$oraliq}
  GROUP BY FLOOR((timecreated + " . TZ_SILJISH . ") / 86400), model
  ORDER BY kun DESC");

// ---------------- 2) Yozilgan darslar: kun kesimida (sarfdan MUSTAQIL —
// kredit tugagan kuni ham yozuvlar kelgan bo'ladi, shu farq ko'rinsin)
$yozuvlar = $DB->get_records_sql("
    SELECT FLOOR((timecreated + " . TZ_SILJISH . ") / 86400) AS kun,
           COUNT(*) AS soni,
           SUM(duration) AS sek
      FROM {local_targetzenit_audio}
     WHERE (filesize > 0 OR status IN ('transcribed', 'deleted')) {$oraliq}
  GROUP BY FLOOR((timecreated + " . TZ_SILJISH . ") / 86400)");

// ---------------- Davr kaliti (kun => guruh yorlig'i)
$guruhla = function (int $kun) use ($davr): string {
    $d = tz_sana($kun);
    if ($davr === 'oy') {
        return $d->format('Y-m');
    }
    if ($davr === 'hafta') {
        return $d->format('o-\WW');   // ISO hafta: 2026-W49
    }
    return $d->format('Y-m-d');
};

// Kun+model qatorlarini davr bo'yicha yig'amiz
$qatorlar = [];   // yorliq => agregat
foreach ($sarf as $s) {
    $k = $guruhla((int) $s->kun);
    if (!isset($qatorlar[$k])) {
        $qatorlar[$k] = (object) ['sorovlar' => 0, 'darslar' => 0, 'audiosek' => 0,
            'kirish' => 0, 'chiqish' => 0, 'fikrlash' => 0, 'jami' => 0,
            'narx' => 0.0, 'narxbor' => true, 'yozuv_soni' => 0, 'yozuv_sek' => 0];
    }
    $q = $qatorlar[$k];
    $q->sorovlar += $s->sorovlar;
    $q->darslar += $s->darslar;      // model kesimida takror bo'lishi mumkin — pastda izoh
    $q->audiosek += $s->audiosek;
    $q->kirish += $s->kirish;
    $q->chiqish += $s->chiqish;
    $q->fikrlash += $s->fikrlash;
    $q->jami += $s->jami;
    $n = ai::narx($s->model, (int) $s->kirish, (int) $s->chiqish, (int) $s->fikrlash,
        (int) $s->oxirgi);
    if ($n === null) {
        $q->narxbor = false;   // noma'lum model — narx ko'rsatilmaydi
    } else {
        $q->narx += $n;
    }
}
foreach ($yozuvlar as $y) {
    $k = $guruhla((int) $y->kun);
    if (!isset($qatorlar[$k])) {
        $qatorlar[$k] = (object) ['sorovlar' => 0, 'darslar' => 0, 'audiosek' => 0,
            'kirish' => 0, 'chiqish' => 0, 'fikrlash' => 0, 'jami' => 0,
            'narx' => 0.0, 'narxbor' => true, 'yozuv_soni' => 0, 'yozuv_sek' => 0];
    }
    $qatorlar[$k]->yozuv_soni += $y->soni;
    $qatorlar[$k]->yozuv_sek += $y->sek;
}
krsort($qatorlar);
if (!$dan && !$gacha) {
    // Filtr yo'q — oxirgi davrlar bilan cheklaymiz; oraliq tanlangan
    // bo'lsa foydalanuvchi so'ragan hamma davr ko'rsatiladi.
    $chek = ['kun' => 31, 'hafta' => 16, 'oy' => 12][$davr];
    $qatorlar = array_slice($qatorlar, 0, $chek, true);
}

// ---------------- Yig'ma kartalar: bugun / 7 kun / 30 kun / jami
$endi = time();
$karta = function (int $dansek) use ($DB, $endi): \stdClass {
    $r = $DB->get_record_sql("
        SELECT COUNT(*) AS sorovlar, SUM(totaltokens) AS jami,
               SUM(intokens) AS kirish, SUM(outtokens) AS chiqish,
               SUM(thinktokens) AS fikrlash
          FROM {local_targetzenit_aiusage}" .
        ($dansek ? ' WHERE timecreated >= ' . ($endi - $dansek) : ''));
    // Narx taxmini davr bo'yicha model kesimida
    $narx = 0.0;
    $bor = true;
    $modellar = $DB->get_records_sql("
        SELECT model, SUM(intokens) i, SUM(outtokens) o, SUM(thinktokens) t,
               MAX(timecreated) oxirgi
          FROM {local_targetzenit_aiusage}" .
        ($dansek ? ' WHERE timecreated >= ' . ($endi - $dansek) : '') .
        ' GROUP BY model');
    foreach ($modellar as $m) {
        $n = ai::narx($m->model, (int) $m->i, (int) $m->o, (int) $m->t, (int) $m->oxirgi);
        if ($n === null) {
            $bor = false;
        } else {
            $narx += $n;
        }
    }
    $r->narx = $bor ? $narx : null;
    return $r;
};
// "Bugun" — Toshkent yarim tunidan beri
$bugunbosh = (intdiv($endi + TZ_SILJISH, 86400)) * 86400 - TZ_SILJISH;
$kartalar = [
    'Bugun' => $karta($endi - $bugunbosh),
    'Oxirgi 7 kun' => $karta(7 * 86400),
    'Oxirgi 30 kun' => $karta(30 * 86400),
    'Jami (jurnal boshidan)' => $karta(0),
];

// ---------------- Dars kesimi: tanlangan kun / oraliq / oxirgi darslar.
// `sana` berilsa — jadvaldagi kun bosilgan: O'SHA KUNI tahlil qilingan
// darslar; bo'lmasa dan/gacha oralig'i; u ham bo'lmasa oxirgi 50 ta.
if ($sana) {
    $dfiltr = ' AND u.timecreated >= ' . tz_epoch($sana)
        . ' AND u.timecreated < ' . (tz_epoch($sana) + 86400);
    $dchek = 300;
} else {
    $dfiltr = str_replace('timecreated', 'u.timecreated', $oraliq);
    $dchek = ($dan || $gacha) ? 300 : 50;
}
$darslar = $DB->get_records_sql("
    SELECT u.lessonid, MIN(u.timecreated) AS vaqt, COUNT(*) AS sorovlar,
           SUM(u.audiosec) AS audiosek,
           SUM(u.intokens) AS kirish, SUM(u.outtokens) AS chiqish,
           SUM(u.thinktokens) AS fikrlash, SUM(u.totaltokens) AS jami,
           MAX(l.lessondate) AS sana, MAX(l.lessonno) AS darsno,
           MAX(l.courseid) AS courseid, MAX(c.fullname) AS kurs
      FROM {local_targetzenit_aiusage} u
 LEFT JOIN {local_targetzenit_lesson} l ON l.id = u.lessonid
 LEFT JOIN {course} c ON c.id = l.courseid
     WHERE u.lessonid IS NOT NULL {$dfiltr}
  GROUP BY u.lessonid
  ORDER BY MIN(u.timecreated) DESC", [], 0, $dchek);

// ================= CHIQARISH =================
echo $OUTPUT->header();

$fmt = fn($n) => number_format((float) $n, 0, '.', ' ');
$soat = fn($sek) => $sek >= 3600
    ? sprintf('%.1f soat', $sek / 3600)
    : sprintf('%d daq', (int) round($sek / 60));
$pul = function ($q) {
    if (is_object($q)) {
        return $q->narx === null ? '—' : '$' . number_format($q->narx, 2);
    }
    return $q === null ? '—' : '$' . number_format((float) $q, 2);
};

echo html_writer::tag('p',
    'Har bir muvaffaqiyatli Gemini so\'rovining token hisobi (2026-12-01 dan boshlab '
    . 'yoziladi; undan oldingi sarf bu yerda yo\'q). Narx — ' . 'taxminiy, '
    . '2026 tarifi bo\'yicha; aniq summa Google hisobida (ai.studio).',
    ['class' => 'text-muted']);

// --- Yig'ma kartalar
echo html_writer::start_div('d-flex flex-wrap gap-3 mb-4', ['style' => 'gap:1rem']);
foreach ($kartalar as $nom => $k) {
    echo html_writer::start_div('card', ['style' => 'min-width:13rem;flex:1']);
    echo html_writer::start_div('card-body py-3');
    echo html_writer::tag('div', s($nom), ['class' => 'text-muted small']);
    echo html_writer::tag('div', $fmt($k->jami) . ' token',
        ['class' => 'fs-4 fw-bold', 'style' => 'font-size:1.4rem']);
    echo html_writer::tag('div',
        $fmt($k->sorovlar) . ' so\'rov · ' . $pul($k),
        ['class' => 'text-muted small']);
    echo html_writer::end_div();
    echo html_writer::end_div();
}
echo html_writer::end_div();

// --- Davr tanlagich + sana oralig'i filtri
$tablar = ['kun' => 'Kunlik', 'hafta' => 'Haftalik', 'oy' => 'Oylik'];
echo html_writer::start_div('d-flex flex-wrap align-items-center mb-3',
    ['style' => 'gap:.5rem']);
foreach ($tablar as $k => $nom) {
    $url = new moodle_url('/local/targetzenit/aisarf.php',
        array_filter(['davr' => $k, 'dan' => $dan, 'gacha' => $gacha]));
    echo html_writer::link($url, $nom, ['class' =>
        'btn btn-sm me-2 ' . ($davr === $k ? 'btn-primary' : 'btn-outline-secondary'),
        'style' => 'margin-right:.5rem']);
}
// Oraliq formasi: GET bilan o'ziga qaytadi, davr saqlanadi.
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'd-flex align-items-center',
    'style' => 'gap:.4rem;display:flex;align-items:center;margin-left:1rem']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'davr', 'value' => $davr]);
echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'dan', 'value' => $dan,
    'class' => 'form-control form-control-sm', 'title' => 'Boshlanish sanasi']);
echo html_writer::tag('span', '—');
echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'gacha', 'value' => $gacha,
    'class' => 'form-control form-control-sm', 'title' => 'Tugash sanasi']);
echo html_writer::tag('button', 'Ko\'rsatish',
    ['type' => 'submit', 'class' => 'btn btn-sm btn-secondary']);
if ($dan || $gacha) {
    echo html_writer::link(new moodle_url('/local/targetzenit/aisarf.php', ['davr' => $davr]),
        'Tozalash', ['class' => 'btn btn-sm btn-link']);
}
echo html_writer::end_tag('form');
echo html_writer::end_div();

// --- Davr jadvali
echo html_writer::start_tag('div', ['class' => 'table-responsive']);
echo html_writer::start_tag('table', ['class' => 'table table-sm table-striped generaltable']);
echo html_writer::tag('thead', html_writer::tag('tr',
    html_writer::tag('th', $tablar[$davr])
    . html_writer::tag('th', 'Yozilgan darslar', ['title' => 'Shu davrda yozib olingan dars yozuvlari (tahlildan qat\'i nazar)'])
    . html_writer::tag('th', 'So\'rovlar')
    . html_writer::tag('th', 'Yuborilgan audio')
    . html_writer::tag('th', 'Kirish')
    . html_writer::tag('th', 'Chiqish')
    . html_writer::tag('th', 'Fikrlash', ['title' => 'Modelning ichki fikrlash tokenlari — chiqish narxida to\'lanadi'])
    . html_writer::tag('th', 'Jami token')
    . html_writer::tag('th', '~Narx')));
echo html_writer::start_tag('tbody');
$jamiq = (object) ['yozuv_soni' => 0, 'yozuv_sek' => 0, 'sorovlar' => 0, 'audiosek' => 0,
    'kirish' => 0, 'chiqish' => 0, 'fikrlash' => 0, 'jami' => 0, 'narx' => 0.0, 'narxbor' => true];
foreach ($qatorlar as $yorliq => $q) {
    foreach (['yozuv_soni', 'yozuv_sek', 'sorovlar', 'audiosek', 'kirish',
            'chiqish', 'fikrlash', 'jami', 'narx'] as $m) {
        $jamiq->$m += $q->$m;
    }
    $jamiq->narxbor = $jamiq->narxbor && $q->narxbor;

    // DAVRGA BURG'ULASH: kun bosilsa — pastda o'sha kuni tahlil qilingan
    // darslar ro'yxati; hafta/oy bosilsa — o'sha oraliqning kunlik ko'rinishi.
    if ($davr === 'kun') {
        $havola = new moodle_url('/local/targetzenit/aisarf.php',
            $urlparam + ['sana' => $yorliq]);
        $havola = $havola->out(false) . '#darslar';
    } else if ($davr === 'hafta') {
        // '2026-W49' -> dushanba..yakshanba
        [$y, $h] = explode('-W', $yorliq);
        $d1 = (new DateTime('now', new DateTimeZone('Asia/Tashkent')))
            ->setISODate((int) $y, (int) $h)->format('Y-m-d');
        $d2 = (new DateTime($d1))->modify('+6 days')->format('Y-m-d');
        $havola = new moodle_url('/local/targetzenit/aisarf.php',
            ['davr' => 'kun', 'dan' => $d1, 'gacha' => $d2]);
    } else {
        // '2026-12' -> oy boshi..oxiri
        $d1 = $yorliq . '-01';
        $d2 = (new DateTime($d1))->modify('last day of this month')->format('Y-m-d');
        $havola = new moodle_url('/local/targetzenit/aisarf.php',
            ['davr' => 'kun', 'dan' => $d1, 'gacha' => $d2]);
    }

    echo html_writer::tag('tr',
        html_writer::tag('td', html_writer::link($havola, s($yorliq)))
        . html_writer::tag('td', $q->yozuv_soni
            ? $q->yozuv_soni . ' ta · ' . $soat((int) $q->yozuv_sek) : '—')
        . html_writer::tag('td', $fmt($q->sorovlar))
        . html_writer::tag('td', $q->audiosek ? $soat((int) $q->audiosek) : '—')
        . html_writer::tag('td', $fmt($q->kirish))
        . html_writer::tag('td', $fmt($q->chiqish))
        . html_writer::tag('td', $fmt($q->fikrlash))
        . html_writer::tag('td', html_writer::tag('strong', $fmt($q->jami)))
        . html_writer::tag('td', $q->narxbor ? '$' . number_format($q->narx, 2) : '—'));
}
echo html_writer::end_tag('tbody');

// JAMI qatori — ko'rsatilgan davrlarning yig'indisi (2026-12-04 talabi:
// "jadvalda jami ko'rinmayapti").
echo html_writer::tag('tfoot', html_writer::tag('tr',
    html_writer::tag('th', 'JAMI')
    . html_writer::tag('th', $jamiq->yozuv_soni
        ? $jamiq->yozuv_soni . ' ta · ' . $soat((int) $jamiq->yozuv_sek) : '—')
    . html_writer::tag('th', $fmt($jamiq->sorovlar))
    . html_writer::tag('th', $jamiq->audiosek ? $soat((int) $jamiq->audiosek) : '—')
    . html_writer::tag('th', $fmt($jamiq->kirish))
    . html_writer::tag('th', $fmt($jamiq->chiqish))
    . html_writer::tag('th', $fmt($jamiq->fikrlash))
    . html_writer::tag('th', $fmt($jamiq->jami))
    . html_writer::tag('th', $jamiq->narxbor ? '$' . number_format($jamiq->narx, 2) : '—'),
    ['style' => 'border-top:2px solid #333;font-weight:bold']));
echo html_writer::end_tag('table');
echo html_writer::end_tag('div');

// --- Dars kesimi
if ($sana) {
    $sarlavha = $sana . ' kuni tahlil qilingan darslar (' . count($darslar) . ' ta)';
} else if ($dan || $gacha) {
    $sarlavha = 'Dars kesimida: ' . ($dan ?: '...') . ' — ' . ($gacha ?: '...')
        . ' (' . count($darslar) . ' ta)';
} else {
    $sarlavha = 'Dars kesimida (oxirgi 50 ta tahlil)';
}
echo html_writer::tag('h4', s($sarlavha), ['class' => 'mt-4', 'id' => 'darslar']);
if ($sana) {
    echo html_writer::link(new moodle_url('/local/targetzenit/aisarf.php', $urlparam),
        '← hammasini ko\'rsatish', ['class' => 'small']);
}
echo html_writer::tag('p',
    '«Yuborilgan audio» — modelga haqiqatda yuborilgan bo\'laklar; jim bo\'laklar '
    . 'yuborilmaydi, shuning uchun dars davomiyligidan kam bo\'lishi mumkin.',
    ['class' => 'text-muted small']);
echo html_writer::start_tag('div', ['class' => 'table-responsive']);
echo html_writer::start_tag('table', ['class' => 'table table-sm table-striped generaltable']);
echo html_writer::tag('thead', html_writer::tag('tr',
    html_writer::tag('th', 'Sana')
    . html_writer::tag('th', 'Kurs / dars')
    . html_writer::tag('th', 'So\'rovlar')
    . html_writer::tag('th', 'Yuborilgan audio')
    . html_writer::tag('th', 'Kirish')
    . html_writer::tag('th', 'Chiqish + fikrlash')
    . html_writer::tag('th', 'Jami token')
    . html_writer::tag('th', '~Narx')));
echo html_writer::start_tag('tbody');
foreach ($darslar as $d) {
    $nom = $d->kurs
        ? s($d->kurs) . ($d->darsno ? ' — ' . (int) $d->darsno . '-dars' : '')
        : 'Dars #' . (int) $d->lessonid;
    if ($d->courseid && $d->sana) {
        $url = new moodle_url('/local/targetzenit/dars.php', [
            'courseid' => $d->courseid, 'date' => $d->sana, 'lessonno' => (int) $d->darsno]);
        $nom = html_writer::link($url, $nom);
    }
    // Narx: dars so'rovlari turli modellarda bo'lishi mumkin, soddalik uchun
    // asosiy model tarifi bilan taxmin qilamiz (farq arzimas).
    $n = ai::narx('gemini-3.8-flash', (int) $d->kirish, (int) $d->chiqish,
        (int) $d->fikrlash, (int) $d->vaqt);
    echo html_writer::tag('tr',
        html_writer::tag('td', s((string) ($d->sana ?: userdate((int) $d->vaqt, '%Y-%m-%d'))))
        . html_writer::tag('td', $nom)
        . html_writer::tag('td', $fmt($d->sorovlar))
        . html_writer::tag('td', $d->audiosek ? $soat((int) $d->audiosek) : '—')
        . html_writer::tag('td', $fmt($d->kirish))
        . html_writer::tag('td', $fmt((int) $d->chiqish + (int) $d->fikrlash))
        . html_writer::tag('td', html_writer::tag('strong', $fmt($d->jami)))
        . html_writer::tag('td', $pul($n)));
}
echo html_writer::end_tag('tbody');
echo html_writer::end_tag('table');
echo html_writer::end_tag('div');

echo $OUTPUT->footer();
