<?php
// Copyright (c) 2026, Target Zenit
//
// FRAPPE LAVOZIMIDAN MOODLE TIZIM ROLLARI.
//
// Manba — Frappe `Employee.designation`: Moodle Settings'dagi «Lavozim ->
// Moodle rol» jadvali bo'yicha Frappe har xodimga qaysi rol tegishini
// hisoblab, SHU klassga yuboradi (push_roles). Direktor almashsa yoki
// lavozim o'zgarsa, rol keyingi sinxronda o'zi ko'chadi — endi CLI
// (direktor_rol.php va sh.) faqat ROLNI YARATISH uchun kerak, berish emas.
//
// QOIDA: faqat BOSHQARILADIGAN ro'yxatdagi rollarga tegiladi. Odamning
// boshqa rollari (teacher, koordinator, qo'lda berilgan har narsa) va
// komponentli (enrol) biriktirishlar daxlsiz qoladi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class rollar {

    /**
     * Frappe lavozimi boshqaradigan TIZIM rollari (shortname).
     *
     * Ro'yxatga yangi rol qo'shishdan oldin u Moodle'da yaratilgan
     * bo'lishi kerak (cli/direktor_rol.php, murojaat_rol.php,
     * psixolog_rol.php, koordinator_rol.php --yarat) — yo'q rol
     * shunchaki o'tkazib yuboriladi va hisobotda ko'rinadi.
     *
     * `tzexamops` ATAYLAB YO'Q: u tizim emas, kurs KATEGORIYASI
     * darajasida beriladi (`<yil>` kategoriyasiga, koordinator_rol.php)
     * — lavozim sinxroni esa faqat tizim kontekstida ishlaydi.
     */
    const BOSHQARILADIGAN = ['tzdirektor', 'tzzam', 'tzceo', 'tzkoordinator', 'tzpsixolog'];

    /**
     * Frappe'dan kelgan qatorlarni qo'llaydi.
     *
     * Har qator: ['idnumber' => Employee ID, 'rol' => shortname yoki ''].
     * rol = '' — odamga boshqariladigan rollardan HECH QAYSI tegmaydi
     * (lavozimi xaritada yo'q yoki ketgan): ortiqcha turgani olinadi.
     *
     * @return array statistikalar + qisqa log
     */
    public static function qabul(array $rows): array {
        global $DB;
        $context = \context_system::instance();

        // shortname -> role id. Hali yaratilmagan rol xaritaga tushmaydi.
        $rolids = [];
        foreach (self::BOSHQARILADIGAN as $sn) {
            $id = $DB->get_field('role', 'id', ['shortname' => $sn]);
            if ($id) {
                $rolids[$sn] = (int) $id;
            }
        }

        $stat = ['berildi' => 0, 'olindi' => 0, 'ozgarmagan' => 0,
                 'topilmadi' => 0, 'xato' => 0];
        $lines = [];

        foreach ($rows as $row) {
            $idnumber = trim($row['idnumber'] ?? '');
            $istak = trim($row['rol'] ?? '');
            if ($idnumber === '') {
                continue;
            }
            if ($istak !== '' && !isset($rolids[$istak])) {
                $stat['xato']++;
                $lines[] = "XATO {$idnumber}: '{$istak}' roli Moodle'da yo'q — "
                    . "avval tegishli CLI --yarat yurgizilsin";
                continue;
            }

            $user = $DB->get_record('user',
                ['idnumber' => $idnumber, 'deleted' => 0],
                'id, idnumber', IGNORE_MULTIPLE);
            if (!$user) {
                // Hali sinxron o'tmagan/akkaunt ochilmagan odam — xato emas,
                // keyingi yurishda akkaunt bo'lgach rol ham tushadi.
                $stat['topilmadi']++;
                continue;
            }

            $ozgardi = false;
            foreach ($rolids as $sn => $rid) {
                // Faqat komponentsiz (qo'lda turdagi) biriktirish boshqariladi —
                // role_unassign ham component='' bilan faqat shularni oladi.
                $bor = $DB->record_exists('role_assignments', [
                    'roleid' => $rid, 'userid' => $user->id,
                    'contextid' => $context->id, 'component' => '',
                ]);
                if ($sn === $istak && !$bor) {
                    role_assign($rid, $user->id, $context->id);
                    $stat['berildi']++;
                    $ozgardi = true;
                    $lines[] = "+ {$idnumber}: {$sn}";
                } else if ($sn !== $istak && $bor) {
                    role_unassign($rid, $user->id, $context->id);
                    $stat['olindi']++;
                    $ozgardi = true;
                    $lines[] = "- {$idnumber}: {$sn}";
                }
            }
            if (!$ozgardi) {
                $stat['ozgarmagan']++;
            }
        }

        // Log Frappe sinxron jurnalida ko'rinadi — cheklab yuboramiz,
        // 140 ming belgili jurnal maydonini bitta javob to'ldirmasin.
        $stat['log'] = implode("\n", array_slice($lines, 0, 300));
        return $stat;
    }
}
