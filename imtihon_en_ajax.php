<?php
// INGLIZ TILI IMTIHONI pleyeri AJAX nuqtalari.
//
// O'quvchi: boshla | saqla | topshir | log | audio — urinish amallari
// yadroning quiz_attempt API'si ustidan (imtihon_en sinfida).
// O'qituvchi: kuzat — jonli kuzatuv jadvali.
//
// Sessiya qulfi erta bo'shatiladi (ajax.php saboqlari): saqla so'rovlari har
// 4-5 soniyada keladi va 20 o'quvchi parallel ishlaydi — qulf ushlab turilsa
// o'quvchining o'z sahifasi (va boshqa ochiq oynalari) navbatda qotadi.
// Quyidagi amallar $SESSION ga yozmaydi.

define('AJAX_SCRIPT', true);
require(__DIR__ . '/../../config.php');

use local_targetzenit\imtihon_en;

require_login();
require_sesskey();

$action = required_param('action', PARAM_ALPHA);
$cmid = required_param('cmid', PARAM_INT);

$ex = imtihon_en::by_cmid($cmid);
if (!$ex || $ex->holat !== 'tayyor') {
    throw new moodle_exception('invalidrecord', 'error');
}

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
require_login($cm->course, false, $cm);
$modcontext = context_module::instance($cm->id);
$men = (int) $USER->id;

$preview = has_capability('mod/quiz:preview', $modcontext);
if ($action === 'kuzat' || $action === 'ruxsat' || $action === 'kechoyna') {
    require_capability('mod/quiz:viewreports', $modcontext);
} else if ($action === 'aiessay' || $action === 'essaybaho') {
    require_capability('mod/quiz:grade', $modcontext);
} else if (!$preview) {
    // O'quvchi (attempt) yoki o'qituvchi (preview) — pleyerdagidek.
    require_capability('mod/quiz:attempt', $modcontext);
}

\core\session\manager::write_close();

echo $OUTPUT->header();   // AJAX_SCRIPT rejimida JSON sarlavhalari

try {
    switch ($action) {
        case 'boshla':
            // O'quvchi modulni ko'ra olishi shart (o'qituvchi yashirgan
            // bo'lsa — boshlanmaydi).
            $cminfo = get_fast_modinfo($cm->course, $men)->cms[$cmid] ?? null;
            if (!$cminfo || !$cminfo->uservisible) {
                echo json_encode(['ok' => false, 'kod' => 'yopiq']);
                break;
            }
            echo json_encode(imtihon_en::boshla($ex, $men,
                (string) optional_param('parol', '', PARAM_RAW_TRIMMED),
                (bool) optional_param('yangidan', 0, PARAM_INT)));
            break;

        case 'holat':
            echo json_encode(['ok' => true] + imtihon_en::holat($ex, $men),
                JSON_UNESCAPED_UNICODE);
            break;

        case 'saqla':
            $raw = (string) optional_param('javoblar', '', PARAM_RAW);
            $javoblar = json_decode($raw, true);
            if (!is_array($javoblar)) {
                echo json_encode(['ok' => false, 'kod' => 'format']);
                break;
            }
            echo json_encode(imtihon_en::saqla($ex,
                required_param('attempt', PARAM_INT), $men, $javoblar, !$preview));
            break;

        case 'qulfmi':
            // Qulf holati — o'quvchi pleyeri so'rab turadi (ochilishni kutish).
            // Ochilgan bo'lsa YANGI muddat ham qaytadi (qulf-pauza qo'shilgan).
            $att = required_param('attempt', PARAM_INT);
            $q = $preview ? false : imtihon_en::qulfmi($ex, $att, $men);
            echo json_encode(['ok' => true, 'qulf' => $q,
                'deadline' => $q ? 0 : imtihon_en::attempt_muddat($ex, $att, $men)]);
            break;

        case 'ruxsat':
            // O'qituvchi monitordan qulfni ochadi.
            imtihon_en::ruxsat_ber($ex, required_param('attempt', PARAM_INT),
                required_param('userid', PARAM_INT), $men);
            echo json_encode(['ok' => true]);
            break;

        case 'kechoyna':
            // Kech kirish oynasini o'zgartirish (0 = yopilishgacha ochiq).
            imtihon_en::kech_sozla($ex, required_param('min', PARAM_INT));
            echo json_encode(['ok' => true]);
            break;

        case 'topshir':
            echo json_encode(imtihon_en::topshir($ex,
                required_param('attempt', PARAM_INT), $men));
            break;

        case 'audio':
            // Listening boshlanishi — bir marta qayd etiladi; qayta kirishda
            // o'quvchi qolgan joydan davom etadi (offset = now - start).
            $start = imtihon_en::audio_boshla($ex,
                required_param('attempt', PARAM_INT), $men);
            echo json_encode(['ok' => true, 'start' => $start, 'now' => time()]);
            break;

        case 'log':
            // Nazorat hodisasi: blur | focus | fsexit | fsenter | paste — faqat
            // shu ro'yxat (o'quvchi istalgan narsani yoza olmasin). Qoidabuzarlik
            // (blur/fsexit) imtihonni QULFLAYDI — preview bundan ozod.
            $turi = (string) optional_param('turi', '', PARAM_ALPHA);
            $qulf = false;
            if (in_array($turi, ['blur', 'focus', 'fsexit', 'fsenter', 'paste', 'ext'], true)) {
                $att = optional_param('attempt', 0, PARAM_INT);
                imtihon_en::log_yoz($ex, $att, $men, $turi,
                    (string) optional_param('info', '', PARAM_TEXT));
                $qulf = !$preview && in_array($turi, imtihon_en::QOIDABUZ, true);
                if ($qulf) {
                    // Taymer-pauza: qulf paytida yadro cron'i urinishni
                    // avto-topshirmasin (ruxsatda qayta hisoblanadi).
                    imtihon_en::qulf_boshlandi($att);
                }
            }
            echo json_encode(['ok' => true, 'qulf' => $qulf]);
            break;

        case 'kuzat':
            echo json_encode(['ok' => true, 'rows' => imtihon_en::kuzat($ex),
                'now' => time()], JSON_UNESCAPED_UNICODE);
            break;

        case 'aiessay':
            // Gemini'dan writing ball TAVSIYASI (yakuniy qaror o'qituvchida).
            echo json_encode(imtihon_en::ai_essay($ex,
                required_param('attempt', PARAM_INT)), JSON_UNESCAPED_UNICODE);
            break;

        case 'essaybaho':
            // O'qituvchi tasdiqlagan ball + izoh yoziladi.
            echo json_encode(imtihon_en::essay_bahola($ex,
                required_param('attempt', PARAM_INT),
                (float) required_param('mark', PARAM_FLOAT),
                (string) optional_param('comment', '', PARAM_TEXT)),
                JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(['ok' => false, 'kod' => 'action']);
    }
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'kod' => 'xato',
        'xabar' => $e->getMessage()]);
}
