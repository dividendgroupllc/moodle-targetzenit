<?php
// ICHKI CRM: kunlik ish eslatmalari (har kuni ertalab).
//
// PUSH-BOMBARDIMON O'RNIGA JAMLAMA: hodisa pushlari faqat muhim onlarda
// (yangi/qaytarildi/rad) ketadi; muddat esa kuniga BIR marta shu task bilan
// eslatiladi — "bugun muddati N ta, kechikkan M ta".
//
// Qo'shimcha ikki signal (har biri BIR martalik, `eslatmalar` bit maydoni):
//  bit 1 — muddat o'tdi: ijrochi + beruvchiga (o'quvchi ishida tutorga ham);
//  bit 2 — 48 soat o'qilmadi: beruvchiga (ijrochi umuman ochmagan).

namespace local_targetzenit\task;

use local_targetzenit\bildirishnoma;
use local_targetzenit\ish;

defined('MOODLE_INTERNAL') || die();

class ish_digest extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('ii_task_digest', 'local_targetzenit');
    }

    public function execute() {
        global $DB;
        $now = time();

        // ---- 1. KECHIKKANLAR (bit 1): bir martalik aniq push.
        $rows = $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.beruvchiid, i.muddat
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE ij.holat IN ('yangi','korildi','jarayonda')
               AND i.muddat < :now AND " . $DB->sql_bitand('ij.eslatmalar', 1) . ' = 0',
            ['now' => $now], 0, 500);
        foreach ($rows as $ij) {
            $a = (object) ['sarlavha' => $ij->sarlavha, 'muddat' => ish::sana((int) $ij->muddat)];
            bildirishnoma::ish_hodisa('bn_ish_kechikdi', (int) $ij->ijrochiid, $a,
                (int) $ij->ishid, (int) $ij->id);
            if ((int) $ij->beruvchiid !== (int) $ij->ijrochiid) {
                bildirishnoma::ish_hodisa('bn_ish_kechikdi_beruvchi',
                    (int) $ij->beruvchiid, $a, (int) $ij->ishid, (int) $ij->id);
            }
            // O'quvchi ishida sinf tutori ham bilsin (edge-case: portal
            // ochmaydigan o'quvchi — tutor og'zaki ayttiradi).
            if ($ij->ijrochituri === 'oquvchi') {
                foreach (ish::oquvchi_guruhlari((int) $ij->ijrochiid) as $g) {
                    $tid = (int) (\local_targetzenit\tutor::map(
                        \local_targetzenit\timetable::current_year())[$g] ?? 0);
                    if ($tid && $tid !== (int) $ij->beruvchiid) {
                        bildirishnoma::ish_hodisa('bn_ish_kechikdi_tutor', $tid,
                            $a, (int) $ij->ishid, (int) $ij->id);
                        break;
                    }
                }
            }
            $DB->set_field('local_targetzenit_ish_ijro', 'eslatmalar',
                (int) $ij->eslatmalar | 1, ['id' => $ij->id]);
        }
        mtrace('  ish_digest: kechikdi push — ' . count($rows));

        // ---- 2. 48 SOAT O'QILMADI (bit 2) — beruvchi bilsin.
        $rows = $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.beruvchiid, i.timecreated AS ishvaqti
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE ij.holat = 'yangi' AND i.timecreated < :chegara
               AND ij.rejim <> 'ozim' AND " . $DB->sql_bitand('ij.eslatmalar', 2) . ' = 0',
            ['chegara' => $now - 2 * DAYSECS], 0, 500);
        $ismlar = ish::ismlar(array_map(fn($r) => (int) $r->ijrochiid, $rows));
        foreach ($rows as $ij) {
            bildirishnoma::ish_hodisa('bn_ish_okilmadi', (int) $ij->beruvchiid, (object) [
                'sarlavha' => $ij->sarlavha,
                'kim' => $ismlar[(int) $ij->ijrochiid] ?? '',
            ], (int) $ij->ishid, (int) $ij->id);
            $DB->set_field('local_targetzenit_ish_ijro', 'eslatmalar',
                (int) $ij->eslatmalar | 2, ['id' => $ij->id]);
        }
        mtrace('  ish_digest: o\'qilmadi push — ' . count($rows));

        // ---- 3. KUNLIK JAMLAMA: har ijrochiga bitta xabar.
        $boshi = usergetmidnight($now);
        $oxiri = $boshi + DAYSECS;
        $rows = $DB->get_records_sql("
            SELECT ij.ijrochiid,
                   SUM(CASE WHEN i.muddat >= :b AND i.muddat < :o THEN 1 ELSE 0 END) AS bugun,
                   SUM(CASE WHEN i.muddat < :n THEN 1 ELSE 0 END) AS kechikkan
              FROM {local_targetzenit_ish_ijro} ij
              JOIN {local_targetzenit_ish} i ON i.id = ij.ishid
             WHERE ij.holat IN ('yangi','korildi','jarayonda')
          GROUP BY ij.ijrochiid",
            ['b' => $boshi, 'o' => $oxiri, 'n' => $boshi]);
        $soni = 0;
        foreach ($rows as $r) {
            if (!(int) $r->bugun && !(int) $r->kechikkan) {
                continue;   // muddati uzoq ishlar uchun ertalab bezovta qilmaymiz
            }
            bildirishnoma::ish_royxat('bn_ish_digest', (int) $r->ijrochiid, (object) [
                'bugun' => (int) $r->bugun, 'kechikkan' => (int) $r->kechikkan,
            ]);
            $soni++;
        }
        mtrace('  ish_digest: jamlama — ' . $soni);
    }
}
