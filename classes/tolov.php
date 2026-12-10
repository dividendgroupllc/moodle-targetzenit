<?php
// O'QUVCHI TO'LOV HISOBOTI — Frappe'dan kelgan TAYYOR hujjatni saqlash.
//
// Frappe (integrations/moodle_tolov.py) qarzdorlik panelidagi PDF hisobotni
// har o'quvchi uchun TAYYOR holda yuboradi: ekran uchun HTML bo'lagi +
// rasmiy PDF bayti. Moodle hech narsani HISOBLAMAYDI — faqat saqlaydi va
// ko'rsatadi (hisob-kitob manbai bitta bo'lishi kerak, aks holda portal
// bilan buxgalteriya farq qilib qoladi).
//
// Saqlash: `local_targetzenit_tolov` (bir o'quvchi = bir qator, upsert) +
// PDF Moodle fayl omborida (component/filearea/itemid=userid, har push
// eskisini almashtiradi — fayl to'planib qolmaydi).

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class tolov {

    const KOMPONENT = 'local_targetzenit';
    const AREA = 'tolovpdf';
    const FAYL = 'hisobot.pdf';

    /**
     * Frappe push'ini qabul qiladi (external/push_tolov.php dan).
     *
     * @param array $rows [{idnumber, html, pdf(base64), hash}, ...]
     * @return array ['yangilandi' => int, 'topilmadi' => int]
     */
    public static function qabul(array $rows): array {
        global $DB;

        $yangilandi = 0;
        $topilmadi = 0;
        foreach ($rows as $r) {
            $idnumber = trim((string) $r['idnumber']);
            if ($idnumber === '') {
                $topilmadi++;
                continue;
            }
            // Unikal ID qoidasi: Student.name = user.idnumber.
            $user = $DB->get_record('user',
                ['idnumber' => $idnumber, 'deleted' => 0], 'id', IGNORE_MULTIPLE);
            $userid = $user ? (int) $user->id : 0;
            if (!$userid) {
                // Akkaunt hali ochilmagan o'quvchi — qatordan voz kechmaymiz:
                // userid=0 bilan turadi, akkaunt ochilgach keyingi push ilinadi.
                $topilmadi++;
            }

            $mavjud = $DB->get_record('local_targetzenit_tolov',
                ['useridnumber' => $idnumber]);
            $yoz = (object) [
                'useridnumber' => $idnumber,
                'userid' => $userid,
                'html' => (string) $r['html'],
                'hash' => (string) ($r['hash'] ?? ''),
                'timemodified' => time(),
            ];
            if ($mavjud) {
                $yoz->id = $mavjud->id;
                $DB->update_record('local_targetzenit_tolov', $yoz);
            } else {
                $DB->insert_record('local_targetzenit_tolov', $yoz);
            }

            // PDF — faqat akkaunti bor o'quvchiga (fayl itemid = userid).
            $pdf = base64_decode((string) ($r['pdf'] ?? ''), true);
            if ($userid && $pdf !== false && $pdf !== '') {
                self::pdf_yoz($userid, $pdf);
            }
            $yangilandi++;
        }
        return ['yangilandi' => $yangilandi, 'topilmadi' => $topilmadi];
    }

    /** PDF'ni fayl omboriga yozadi (eskisi o'chadi — to'planmaydi). */
    protected static function pdf_yoz(int $userid, string $bayt): void {
        $fs = get_file_storage();
        $ctxid = \context_system::instance()->id;
        $fs->delete_area_files($ctxid, self::KOMPONENT, self::AREA, $userid);
        $fs->create_file_from_string([
            'contextid' => $ctxid, 'component' => self::KOMPONENT,
            'filearea' => self::AREA, 'itemid' => $userid,
            'filepath' => '/', 'filename' => self::FAYL,
        ], $bayt);
    }

    /** O'quvchining hisobot qatori (bo'lmasa null). */
    public static function qator(int $userid): ?\stdClass {
        global $DB;
        $r = $DB->get_record('local_targetzenit_tolov', ['userid' => $userid]);
        return $r ?: null;
    }

    /** Saqlangan PDF (bo'lmasa null). */
    public static function pdf_fayl(int $userid): ?\stored_file {
        $f = get_file_storage()->get_file(
            \context_system::instance()->id, self::KOMPONENT, self::AREA,
            $userid, '/', self::FAYL);
        return $f ?: null;
    }
}
