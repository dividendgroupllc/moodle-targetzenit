<?php
// Hodisa bildirishnomalari testi (Moodle CLI, LOKAL ko'zgu saytda):
//   sudo -u moodle php /var/www/moodle/public/local/targetzenit/tests/cli/bildirishnoma_test.php
//
// Vaqtinchalik foydalanuvchilar yaratadi; oxirida ular, test davomida
// yaratilgan bildirishnomalar va push navbati o'chiriladi.

if (PHP_SAPI !== 'cli') {   // veb orqali ochilmasin
    http_response_code(404);
    exit;
}
define('CLI_SCRIPT', true);
require __DIR__ . '/../../../../config.php';   // public/config.php
require_once($CFG->dirroot . '/user/lib.php');

use local_targetzenit\bildirishnoma;

$natijalar = [];
function ok(bool $cond, string $name, string $detail = ''): void {
    global $natijalar;
    $natijalar[] = ($cond ? 'OK   ' : 'FAIL ') . $name . ($cond || $detail === '' ? '' : "  — $detail");
}

/** Shu foydalanuvchiga shu turdagi bildirishnomalar soni. */
function soni(int $userid, string $provider): int {
    global $DB;
    return $DB->count_records('notifications', ['useridto' => $userid,
        'component' => 'local_targetzenit', 'eventtype' => $provider]);
}

$sys = context_system::instance();
$tag = 'tzbl' . time();
$users = [];
$mk = function (string $suffix, string $idnumber = '') use (&$users, $tag) {
    global $CFG;
    $id = user_create_user((object) ['username' => "{$tag}_{$suffix}", 'idnumber' => $idnumber,
        'password' => 'Tz-test-' . random_string(12) . '!1', 'firstname' => 'Tz', 'lastname' => ucfirst($suffix),
        'email' => "{$tag}_{$suffix}@example.invalid", 'auth' => 'manual', 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id], false, false);
    $users[] = $id;
    return $id;
};
$rol = function (string $shortname, int $userid) use ($sys) {
    global $DB;
    $rid = $DB->get_field('role', 'id', ['shortname' => $shortname]);
    if (!$rid) {
        throw new Exception("rol yo'q: $shortname");
    }
    role_assign($rid, $userid, $sys->id);
};

$maxnotif = (int) $DB->get_field_sql('SELECT COALESCE(MAX(id), 0) FROM {notifications}');
$maxtask = (int) $DB->get_field_sql('SELECT COALESCE(MAX(id), 0) FROM {task_adhoc}');
$failed = false;

try {
    // ------------------------------------------------ provider va rol
    foreach (['baho', 'imtihon', 'tahlil', 'murojaat_yangi', 'turniket_xodim'] as $p) {
        $v = explode(',', (string) get_config('message', "message_provider_local_targetzenit_{$p}_enabled"));
        ok(in_array('tzpush', $v) && in_array('popup', $v) && !in_array('email', $v),
            "test_provider_defaults_tzpush[$p]", implode(',', $v));
    }
    $zamid = $DB->get_field('role', 'id', ['shortname' => 'tzzam']);
    $caps = $zamid ? $DB->get_records_menu('role_capabilities', ['roleid' => $zamid, 'contextid' => $sys->id],
        '', 'capability, permission') : [];
    ok($zamid && ($caps['local/targetzenit:viewanalysis'] ?? 0) == CAP_ALLOW
        && ($caps['local/targetzenit:murojaatdirektor'] ?? 0) == CAP_ALLOW
        && in_array('tzzam', \local_targetzenit\rollar::BOSHQARILADIGAN, true),
        'test_tzzam_role_exists_with_caps', json_encode($caps));

    // ------------------------------------------------ baho
    $talaba = $mk('talaba', 'EDU-STU-' . $tag);
    $url = '/local/targetzenit/student.php';
    bildirishnoma::baho($talaba, SITEID, 'Algebra', null, 5, $url);
    ok(soni($talaba, 'baho') === 1, 'test_baho_new_sends');
    bildirishnoma::baho($talaba, SITEID, 'Algebra', 5, 5, $url);
    bildirishnoma::baho($talaba, SITEID, 'Algebra', '5', 5.0, $url);
    ok(soni($talaba, 'baho') === 1, 'test_baho_same_value_silent');
    bildirishnoma::baho($talaba, SITEID, 'Algebra', 5, null, $url);
    bildirishnoma::baho($talaba, SITEID, 'Algebra', 5, '', $url);
    ok(soni($talaba, 'baho') === 1, 'test_baho_cleared_silent');
    bildirishnoma::baho($talaba, SITEID, 'Algebra', 5, 4, $url);
    ok(soni($talaba, 'baho') === 2, 'test_baho_changed_sends');

    // ------------------------------------------------ imtihon → koordinator
    $k1 = $mk('kord1', 'HR-EMP-' . $tag . '1');
    $k2 = $mk('kord2', 'HR-EMP-' . $tag . '2');
    $rol('tzkoordinator', $k1);
    $rol('tzkoordinator', $k2);
    $exam = (object) ['id' => 0, 'name' => 'Test imtihon ' . $tag];
    bildirishnoma::imtihon_holat($exam, 'yopildi', $k1);
    ok(soni($k1, 'imtihon') === 0 && soni($k2, 'imtihon') === 1, 'test_imtihon_to_coordinators_not_actor',
        'k1=' . soni($k1, 'imtihon') . ' k2=' . soni($k2, 'imtihon'));

    // ------------------------------------------------ tahlil → direktor + o'qituvchi
    $dir = $mk('direktor', 'HR-EMP-' . $tag . '3');
    $oqit = $mk('oqituvchi', 'HR-EMP-' . $tag . '4');
    $rol('tzdirektor', $dir);
    $lessonid = $DB->insert_record('local_targetzenit_lesson', (object) ['courseid' => SITEID,
        'lessondate' => time(), 'lessonno' => 1, 'topic' => 'Test', 'teacherid' => $oqit, 'timecreated' => time()]);
    bildirishnoma::tahlil_tayyor((int) $lessonid);
    ok(soni($dir, 'tahlil') === 1 && soni($oqit, 'tahlil') === 1, 'test_tahlil_to_director_and_teacher',
        'dir=' . soni($dir, 'tahlil') . ' oqit=' . soni($oqit, 'tahlil'));
    $DB->delete_records('local_targetzenit_lesson', ['id' => $lessonid]);

    // ------------------------------------------------ yangi murojaat → yo'nalish bo'yicha
    $zam = $mk('zam', 'HR-EMP-' . $tag . '5');
    $ceo = $mk('ceo', 'HR-EMP-' . $tag . '6');
    $rol('tzzam', $zam);
    $rol('tzceo', $ceo);
    $m = (object) ['id' => 0, 'yonalish' => 'Direktor', 'studentname' => 'Ali Valiyev', 'sinf' => '5-A',
        'matn' => 'Test murojaat', 'kategoriya' => 'Test'];
    bildirishnoma::murojaat_yangi($m);
    ok(soni($zam, 'murojaat_yangi') === 1 && soni($ceo, 'murojaat_yangi') === 0, 'test_murojaat_yangi_by_route[Direktor]',
        'zam=' . soni($zam, 'murojaat_yangi') . ' ceo=' . soni($ceo, 'murojaat_yangi'));
    $m->yonalish = 'CEO';
    bildirishnoma::murojaat_yangi($m);
    ok(soni($ceo, 'murojaat_yangi') === 1, 'test_murojaat_yangi_by_route[CEO]');

    // ------------------------------------------------ turniket → zam (faqat xodim)
    $xodim = $mk('xodim', 'HR-EMP-' . $tag . '7');
    bildirishnoma::turniket_xodim($DB->get_record('user', ['id' => $xodim]), 'HR-EMP-' . $tag . '7', 'kirdi', time());
    ok(soni($zam, 'turniket_xodim') === 1, 'test_turniket_staff_to_zam');
    bildirishnoma::turniket_xodim($DB->get_record('user', ['id' => $talaba]), 'EDU-STU-' . $tag, 'kirdi', time());
    ok(soni($zam, 'turniket_xodim') === 1, 'test_turniket_student_not_to_zam');
    ok(bildirishnoma::is_xodim('HR-EMP-00012') && bildirishnoma::is_xodim('INSTR-0004')
        && !bildirishnoma::is_xodim('EDU-STU-2026-00001') && !bildirishnoma::is_xodim(''), 'test_is_xodim');

    // ------------------------------------------------ e'lon xodimlarga
    $aud = \local_targetzenit\elon::auditoriya((object) ['scope' => 'xodimlar', 'courseid' => 0]);
    ok(isset($aud[$xodim]) && isset($aud[$oqit]) && !isset($aud[$talaba]), 'test_elon_xodimlar_audience',
        'xodim=' . (int) isset($aud[$xodim]) . ' talaba=' . (int) isset($aud[$talaba]));
} catch (\Throwable $e) {
    $natijalar[] = 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage()
        . (isset($e->debuginfo) ? ' | ' . $e->debuginfo : '');
} finally {
    try {
        $DB->delete_records_select('notifications', 'id > ?', [$maxnotif]);
        $DB->delete_records_select('task_adhoc', 'id > ? AND classname = ?',
            [$maxtask, '\\message_tzpush\\task\\send_push']);
        foreach ($users as $uid) {
            delete_user($DB->get_record('user', ['id' => $uid]));
        }
    } catch (\Throwable $c) {
        $natijalar[] = 'WARN cleanup: ' . $c->getMessage();
    }
}
echo implode("\n", $natijalar), "\n";
foreach ($natijalar as $n) {
    if (str_starts_with($n, 'FAIL')) {
        $failed = true;
    }
}
echo $failed ? "== YIQILDI\n" : "== HAMMASI O'TDI\n";
exit($failed ? 1 : 0);
