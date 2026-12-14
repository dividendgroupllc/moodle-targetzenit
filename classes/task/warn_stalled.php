<?php
// SERVER-TOMON YOZUV QO'RIQCHISI — HAR DAQIQADA.
//
// NEGA (dars 497, 2026-12-11): o'qituvchi yozuv oynasini kichraytirsa yoki
// butun brauzerni fonga tashlasa, Chrome MediaRecorder'ni muzlatadi va bo'lak
// kelmay qoladi. Brauzer ichidagi hech bir qorovul (popup qorovuli, PiP,
// ochgan sahifadagi banner) ishlamaydi — ularning HAMMASI o'sha muzlagan
// oynada yashaydi. Faqat SERVER buni ko'ra oladi: bo'lak fayllarining oxirgi
// yozilgan vaqti 2 daqiqadan oshsa yozuv to'xtagan. O'qituvchiga push
// (tzpush) yuboriladi — u aynan shu paytda brauzerdan boshqa ishga o'tgan
// bo'ladi, shuning uchun TELEFONGA borishi muhim.
//
// finalize_audio (30 daqiqa, har 10 daqiqada) ni KUTMAYMIZ: maqsad yozuvni
// yakunlash emas, o'qituvchini TEZ ogohlantirib oynani qaytarishga
// ulgurtirish. Shuning uchun alohida va tez-tez.

namespace local_targetzenit\task;

defined('MOODLE_INTERNAL') || die();

class warn_stalled extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('audio_warnstalled', 'local_targetzenit');
    }

    public function execute(): void {
        $n = \local_targetzenit\audio::warn_stalled();
        if ($n) {
            mtrace("local_targetzenit: yozuv to'xtab qolgan — {$n} o'qituvchi ogohlantirildi");
        }
    }
}
