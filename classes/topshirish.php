<?php
// VAZIFANI PORTAL ICHIDA TOPSHIRISH — mod_assign ustidagi yupqa qatlam.
//
// NEGA: o'quvchi/ota-ona «Topshirish»ni bossa standart Moodle assign
// sahifasiga tushib qolardi (portal qobig'idan chiqib) — foydalanuvchi
// «topshirish joyi yo'q» dedi (2026-12-10). Endi yuklash darsim.php'ning
// o'zida: fayl (3 tagacha, homework::ensure sozlamasi) + ixtiyoriy matn.
//
// QOIDA: baholash/saqlash mantig'i mod_assign'niki (save_submission) —
// o'qituvchi kokpitidagi «UV FAYL» ustuni va baholash oqimi o'zgarmaydi,
// biz faqat formani portal ichiga olib keldik. submissiondrafts=0
// (homework.php), ya'ni saqlash = topshirish.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class topshirish {

    /** Topshiriq holati (darsim.php chizish uchun). Modul yo'q bo'lsa null. */
    public static function holat(int $cmid, int $userid): ?\stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        try {
            [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        } catch (\Throwable $e) {
            return null;   // modul o'chirilgan — blok chizilmaydi, sahifa yiqilmaydi
        }
        $ctx = \context_module::instance($cm->id);
        $assign = new \assign($ctx, $cm, $course);

        $d = new \stdClass();
        $d->cmid = $cmid;
        $d->duedate = (int) $assign->get_instance()->duedate;
        $d->ochiq = $assign->submissions_open($userid);

        $sub = $assign->get_user_submission($userid, false);
        $d->status = $sub->status ?? null;          // null | new | submitted
        $d->vaqt = (int) ($sub->timemodified ?? 0);

        $d->fayllar = [];
        $d->matn = '';
        if ($sub) {
            foreach (get_file_storage()->get_area_files($ctx->id,
                    'assignsubmission_file', 'submission_files', $sub->id,
                    'filename', false) as $f) {
                $d->fayllar[] = [
                    'nom' => $f->get_filename(),
                    'url' => \moodle_url::make_pluginfile_url($ctx->id,
                        'assignsubmission_file', 'submission_files', $sub->id,
                        '/', $f->get_filename(), true)->out(false),
                ];
            }
            $ot = $DB->get_record('assignsubmission_onlinetext',
                ['submission' => $sub->id]);
            $d->matn = trim(html_to_text((string) ($ot->onlinetext ?? ''), 0, false));
        }

        $g = $assign->get_user_grade($userid, false);
        $d->baho = ($g && $g->grade !== null && $g->grade >= 0)
            ? format_float((float) $g->grade, 0) : null;
        return $d;
    }

    /**
     * Yuklashni qabul qiladi: fayllar (`$_FILES['tzfayl']`, multiple) + matn.
     *
     * @return string bo'sh = muvaffaqiyat, aks holda foydalanuvchiga xabar
     */
    public static function yukla(int $cmid, int $userid, string $matn): string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $ctx = \context_module::instance($cm->id);
        require_capability('mod/assign:submit', $ctx);
        $assign = new \assign($ctx, $cm, $course);

        if (!$assign->submissions_open($userid)) {
            return get_string('ds_top_closed', 'local_targetzenit');
        }

        // Mavjud topshirilgan fayllar qoralama maydonga olinadi — yangi fayl
        // QO'SHILADI, eskisini o'chirib yubormaydi (3 talik chegara ichida).
        $sub = $assign->get_user_submission($userid, true);
        $draftid = 0;
        file_prepare_draft_area($draftid, $ctx->id, 'assignsubmission_file',
            'submission_files', $sub->id, ['subdirs' => 0, 'maxfiles' => 3]);

        $userctx = \context_user::instance($userid);
        $fs = get_file_storage();
        $bor = count($fs->get_area_files($userctx->id, 'user', 'draft',
            $draftid, 'id', false));

        $kelgan = $_FILES['tzfayl'] ?? null;
        if ($kelgan && is_array($kelgan['name'])) {
            foreach ($kelgan['name'] as $i => $nom) {
                if (($kelgan['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                if ($bor >= 3) {
                    return get_string('ds_top_kop', 'local_targetzenit');
                }
                $nom = clean_filename((string) $nom);
                if ($nom === '' || !is_uploaded_file($kelgan['tmp_name'][$i])) {
                    continue;
                }
                // Bir xil nomli eski fayl almashtiriladi (qayta topshirish).
                $eski = $fs->get_file($userctx->id, 'user', 'draft', $draftid, '/', $nom);
                if ($eski) {
                    $eski->delete();
                    $bor--;
                }
                $fs->create_file_from_pathname([
                    'contextid' => $userctx->id, 'component' => 'user',
                    'filearea' => 'draft', 'itemid' => $draftid,
                    'filepath' => '/', 'filename' => $nom,
                ], $kelgan['tmp_name'][$i]);
                $bor++;
            }
        }

        $matn = trim($matn);
        if ($bor === 0 && $matn === '') {
            return get_string('ds_top_bosh', 'local_targetzenit');
        }

        $data = new \stdClass();
        $data->files_filemanager = $draftid;
        $data->onlinetext_editor = [
            'text' => $matn === '' ? '' : text_to_html($matn, false, false, true),
            'format' => FORMAT_HTML,
            'itemid' => file_get_unused_draft_itemid(),
        ];
        $notices = [];
        if (!$assign->save_submission($data, $notices)) {
            return $notices ? implode(' ', array_map('strip_tags', $notices))
                : get_string('ds_top_err', 'local_targetzenit');
        }
        return '';
    }
}
