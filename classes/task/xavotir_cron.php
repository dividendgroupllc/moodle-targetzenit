<?php
// ICHKI CRM: xavotir ishlari eskalatsiyasi (har kuni 08:10).
//
// Muddat o'tgan ochiq ish — zavuch(lar)ga push (1-pog'ona); muddatdan yana
// SLA muddati o'tsa — direktor(lar)ga (2-pog'ona). Mantiq xavotir klassida.

namespace local_targetzenit\task;

defined('MOODLE_INTERNAL') || die();

class xavotir_cron extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('xv_task', 'local_targetzenit');
    }

    public function execute() {
        // Avval avto-qoidalar (yangi signal/ish ochilsin), keyin eskalatsiya.
        foreach (\local_targetzenit\xavotir_avto::run() as $qoida => $soni) {
            mtrace("  avto-bayroq $qoida: $soni");
        }
        $soni = \local_targetzenit\xavotir::eskalatsiya();
        mtrace('  xavotir eskalatsiya: ' . $soni);
    }
}
