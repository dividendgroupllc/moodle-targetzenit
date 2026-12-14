<?php
// FOYDALANUVCHI ROL/DARAJA DIAGNOSTIKASI — "menga hech narsa ko'rinmayapti"
// shikoyatini bir soniyada hal qiladi (2026-12-11: CEO holati).
//
// Ishlatish:
//   prod:  sudo -u moodle php cli/rol_tekshir.php --user=<username|idnumber|email>
//   lokal: sudo -u www-data php cli/rol_tekshir.php --user=...

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$opt, $un] = cli_get_params(['user' => '', 'help' => false], ['h' => 'help']);
if ($opt['help'] || $opt['user'] === '') {
    cli_writeln("--user=<username|idnumber|email>");
    exit(0);
}
$q = $opt['user'];
$u = $DB->get_record_select('user',
    'deleted = 0 AND (username = :a OR idnumber = :b OR email = :c)',
    ['a' => $q, 'b' => $q, 'c' => $q], '*', IGNORE_MULTIPLE);
if (!$u) {
    cli_error("Topilmadi: $q");
}
$ctx = context_system::instance();
cli_writeln("FOYDALANUVCHI : " . fullname($u) . "  (id={$u->id}, username={$u->username})");
cli_writeln("idnumber      : " . ($u->idnumber ?: '— BO\'SH —'));
cli_writeln("suspended     : " . ($u->suspended ? 'HA (!)' : 'yo\'q'));

$rollar = $DB->get_fieldset_sql("
    SELECT r.shortname FROM {role_assignments} ra
      JOIN {role} r ON r.id = ra.roleid
     WHERE ra.userid = :u AND ra.contextid = :c", ['u' => $u->id, 'c' => $ctx->id]);
cli_writeln("tizim rollari : " . ($rollar ? implode(', ', $rollar) : '— YO\'Q —'));

cli_writeln("\n--- KALIT HUQUQLAR (tizim konteksti) ---");
foreach (['viewteachers', 'murojaatceo', 'murojaatdirektor', 'manageexams',
          'psixolog', 'viewalltimetable', 'viewanalysis'] as $c) {
    $bor = has_capability("local/targetzenit:$c", $ctx, $u->id);
    cli_writeln(sprintf("  %-18s %s", $c, $bor ? 'HA' : '—'));
}

$d = \local_targetzenit\ish::daraja((int) $u->id);
$nom = [0 => "O'QUVCHI", 1 => 'XODIM', 2 => 'ZAVUCH', 3 => 'DIREKTOR', 4 => 'CEO'][$d] ?? $d;
cli_writeln("\n--- ICHKI CRM ---");
cli_writeln("  daraja            : $d ($nom)");
cli_writeln("  hammasi_mumkin    : " . (\local_targetzenit\ish::hammasi_mumkin((int) $u->id) ? 'HA' : 'yo\'q'));
cli_writeln("  dars o'tadimi     : " . (\local_targetzenit\teacher::has_any((int) $u->id) ? 'HA' : 'yo\'q'));
cli_writeln("  tutor guruhlari   : " . (implode(', ', \local_targetzenit\ish::tutor_guruhlari((int) $u->id)) ?: '—'));
cli_writeln("  ochiq ishlari     : " . $DB->count_records_select('local_targetzenit_ish_ijro',
    "ijrochiid = :u AND holat IN ('yangi','korildi','jarayonda')", ['u' => $u->id]));

cli_writeln("\n--- QAYSI MENYUNI KO'RADI ---");
if (has_capability('local/targetzenit:viewteachers', $ctx, $u->id)) {
    cli_writeln("  to'liq DIREKTOR menyusi (dir_menu)");
} else if (\local_targetzenit\ish::hammasi_mumkin((int) $u->id)) {
    cli_writeln("  RAHBAR-LITE menyu: Murojaat/E'lon/Muloqot/Ishlarim/Xavotir/Uchrashuv/Majburiyat/Jadval");
} else if (\local_targetzenit\teacher::has_any((int) $u->id)) {
    cli_writeln("  O'QITUVCHI menyusi");
} else if ($d === 0) {
    cli_writeln("  O'QUVCHI portali");
} else {
    cli_writeln("  (!) XODIM, lekin maxsus menyu yo'q — faqat jadval/kirdi-chiqdi");
}
cli_writeln('');
