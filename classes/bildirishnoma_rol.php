<?php
// Copyright (c) 2026, Target Zenit
//
// `tzzam` (zam direktor / zavuch) tizim roli. db/upgrade.php chaqiradi —
// deploy'da o'zi yaratiladi. Takroriy chaqiruv xavfsiz (huquqlarni tiklaydi).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class bildirishnoma_rol {

    const ROL = 'tzzam';

    /** Direktor huquqlari (cli/direktor_rol.php) + murojaat (cli/murojaat_rol.php). */
    const RUXSATLAR = [
        'local/targetzenit:viewteachers',
        'local/targetzenit:givefeedback',
        'local/targetzenit:viewprivatefeedback',
        'local/targetzenit:viewanalysis',
        'local/targetzenit:viewalltimetable',
        'local/targetzenit:murojaatdirektor',
        'moodle/site:viewparticipants',
        'moodle/user:viewdetails',
    ];

    public static function zam_yarat(): int {
        global $DB;
        $context = \context_system::instance();
        $rolid = (int) $DB->get_field('role', 'id', ['shortname' => self::ROL]);
        if (!$rolid) {
            $rolid = (int) create_role('Zam direktor', self::ROL,
                'Zam direktor (zavuch): direktor huquqlari; xodimlar turniketi va ota-ona '
                . 'murojaatlari bildirishnomalari shu rolga boradi.', 'manager');
        }
        set_role_contextlevels($rolid, [CONTEXT_SYSTEM]);
        foreach (self::RUXSATLAR as $cap) {
            if (get_capability_info($cap, false)) {
                assign_capability($cap, CAP_ALLOW, $rolid, $context->id, true);
            }
        }
        \core\context\system::instance()->mark_dirty();
        return $rolid;
    }
}
