<?php
// Jadval Frappe'dan kelgandan keyin rejani DARHOL qayta qurish (adhoc).
//
// NEGA: push'dan keyin kechasigacha kutilsa, direktor paneli eski jadval
// bo'yicha ishlaydi va "o'qituvchi almashdi" degan o'zgarish bir kun
// ko'rinmaydi. Moodle croni har daqiqada ishlagani uchun reja ~1 daqiqada
// yangilanadi.

namespace local_targetzenit\task;

defined('MOODLE_INTERNAL') || die();

class slot_rebuild_now extends \core\task\adhoc_task {

    public function get_name(): string {
        return get_string('task_slotbuild', 'local_targetzenit');
    }

    public function execute(): void {
        $data = $this->get_custom_data();
        $year = (string) ($data->year ?? '');
        if ($year === '') {
            $year = \local_targetzenit\timetable::current_year();
        }
        if ($year === '') {
            return;
        }

        \core_php_time_limit::raise(600);

        // QO'SHIMCHA QALQON: jadval hozir «yarim» ko'rinsa (kelajak slotlari
        // bor hafta kunlari jadvalda umuman yo'q bo'lsa) — bu push hali
        // tugamaganining belgisi. BIR MARTA 2 daqiqaga kechiktiramiz.
        // Faqat bir marta: hafta kuni ATAYLAB olib tashlangan bo'lishi ham
        // mumkin (masalan shanba bekor qilindi) — ikkinchi urinishda
        // qurilish baribir davom etadi, abadiy aylanib qolmaydi.
        global $DB;
        if (empty($data->qayta)) {
            $jadvalkunlar = $DB->get_fieldset_sql(
                'SELECT DISTINCT dayno FROM {local_targetzenit_timetable}
                  WHERE academicyear = ?', [$year]);
            $slotkunlar = $DB->get_fieldset_sql(
                'SELECT DISTINCT dayno FROM {local_targetzenit_slot}
                  WHERE academicyear = ? AND lessondate >= ?',
                [$year, date('Y-m-d')]);
            $yetishmaydi = array_diff($slotkunlar, $jadvalkunlar);
            if ($yetishmaydi) {
                mtrace('local_targetzenit: jadval chala ko\'rinadi (kun '
                    . implode(',', $yetishmaydi) . ' yo\'q) — qurilish 2 '
                    . 'daqiqaga kechiktirildi (push tugashini kutamiz)');
                $task = new self();
                $task->set_custom_data(['year' => $year,
                    'effectivefrom' => (string) ($data->effectivefrom ?? ''),
                    'qayta' => 1]);
                $task->set_component('local_targetzenit');
                $task->set_next_run_time(time() + 120);
                \core\task\manager::queue_adhoc_task($task, true);
                return;
            }
        }

        // Jadval kuchga kirgan sana O'ZGARGAN bo'lsa — o'sha sanadan
        // bugungacha bo'lgan muzlatilgan slotlarni ochamiz; `build()` ularni
        // yangi jadval bo'yicha qayta quradi va oxirida yana muzlatadi.
        // Sabab va xavfsizlik shartlari: `slot::muzdan_chiqar()` izohida.
        $sanadan = trim((string) ($data->effectivefrom ?? ''));
        $oxirgi = (string) get_config('local_targetzenit', 'slot_effectivefrom');
        if ($sanadan !== '' && $oxirgi === '') {
            // BIRINCHI YURISH: taqqoslash uchun nuqta yo'q. Hech narsa
            // ochilmaydi, faqat hozirgi qiymat eslab qolinadi.
            //
            // NEGA SHART: tuzatish chiqqan paytda `amal_boshlanishi` o'quv
            // yili boshi (2026-09-01) bo'lib turardi. Darhol ishlatilsa
            // butun sentabr-oktabr tarixi muzdan chiqib, yangi jadval bilan
            // qayta yozilib ketardi. Shundan keyin sana HAQIQATAN
            // o'zgartirilsa (masalan 2026-11-09 ga) — o'sha nuqtadan
            // qayta quriladi.
            set_config('slot_effectivefrom', $sanadan, 'local_targetzenit');
            mtrace("local_targetzenit: amal sanasi eslab qolindi ({$sanadan}) — "
                . "birinchi yurish, reja muzdan chiqarilmadi");
        } else if ($sanadan !== '' && $sanadan !== $oxirgi) {
            $ochildi = \local_targetzenit\slot::muzdan_chiqar($year, $sanadan);
            set_config('slot_effectivefrom', $sanadan, 'local_targetzenit');
            mtrace("local_targetzenit: jadval {$sanadan} dan kuchga kirdi — "
                . "{$ochildi} slot muzdan chiqarildi");
        }

        $s = \local_targetzenit\staff::rebuild($year);
        mtrace("local_targetzenit: o'qituvchilar yangilandi — {$s['jami']} ta");

        $r = \local_targetzenit\slot::build($year);
        mtrace("local_targetzenit: reja yangilandi — +{$r['qoshildi']} / "
            . "~{$r['yangilandi']} / -{$r['ochirildi']}");

        // KTP mavzularini yangi slotlarga qayta biriktirish — ilgari buni
        // Frappe'ning qayta push'i qilardi, 2026-12-08 dan Frappe uzilgan
        // (slot_build dagi izoh). Kalendar o'zgarishi ham shu yo'ldan keladi
        // (push_timetable -> queue), ya'ni chorak sanasi tuzatilsa mavzular
        // DARHOL qayta taqsimlanadi.
        $m = \local_targetzenit\mavzu::biriktir($year);
        mtrace("local_targetzenit: KTP qayta biriktirildi — "
            . "{$m['biriktirildi']} dars, {$m['sigmagan']} sig'madi");

        // Yangi slotlar uchun fakt qatorlari ham kerak — aks holda panel
        // ularni "reja yo'q" deb ko'rsatadi.
        $from = date('Y-m-d', strtotime('-7 days'));
        $to = date('Y-m-d', strtotime('+30 days'));
        \local_targetzenit\fact::refresh($from, $to);
    }

    /**
     * Jadval push'idan keyin navbatga qo'yish.
     *
     * `$effectivefrom` — jadval versiyasi kuchga kirgan sana (Frappe'dagi
     * `Jadval Versiyasi.amal_boshlanishi`). `execute()` undan muzdan
     * chiqarish kerakligini biladi.
     */
    public static function queue(string $year, string $effectivefrom = ''): void {
        $task = new self();
        $task->set_custom_data(['year' => $year, 'effectivefrom' => $effectivefrom]);
        $task->set_component('local_targetzenit');
        // 3 DAQIQA KECHIKISH — BO'LAKLAR POYGASIDAN HIMOYA (2026-12-08 hodisasi):
        // Frappe jadvalni 300 tadan bo'laklab yuboradi (birinchisi jadvalni
        // O'CHIRADI), har bo'lak shu vazifani navbatga qo'yadi. Cron bo'laklar
        // ORASIDA ishga tushsa, qurilish YARIM jadvalni ko'radi va qolgan
        // kunlarning slotlarini «jadvaldan chiqib ketgan» deb o'chirib yuboradi
        // (aynan shunday bo'ldi: faqat dushanba-seshanba qoldi, 13 700 slot
        // yo'qoldi). Kechikish push tugashiga yetarli; dedup (true) tufayli
        // keyingi bo'laklar mavjud vazifaga tegmaydi, vaqt surilmaydi.
        $task->set_next_run_time(time() + 180);
        \core\task\manager::queue_adhoc_task($task, true);   // true = takrorlamaydi
    }
}
