<?php
// Web Push obunalari: bitta yozuv = bitta brauzer/qurilma.
//
// QOIDA: endpoint YAGONA. Bitta telefonga navbat bilan ikki akkaunt kirsa
// (aka-uka), obuna oxirgi kirganga o'tadi — oldingisining xabari u telefonga
// chiqmasligi kerak.

namespace message_tzpush;

defined('MOODLE_INTERNAL') || die();

class subscriptions {

    const TABLE = 'message_tzpush_subs';

    /** Ketma-ket shuncha xatodan keyin obuna o'chiriladi. */
    const MAX_FAILURES = 5;

    /**
     * Obunani saqlaydi (endpoint bo'yicha yangilaydi yoki yaratadi).
     *
     * @return int yozuv id
     */
    public static function save(int $userid, string $endpoint, string $p256dh, string $auth,
            string $useragent): int {
        global $DB;
        $now = time();
        $hash = sha1($endpoint);
        $data = [
            'userid' => $userid,
            'endpoint' => $endpoint,
            'endpointhash' => $hash,
            'p256dh' => $p256dh,
            'auth' => $auth,
            'useragent' => \core_text::substr($useragent, 0, 255),
            'timemodified' => $now,
            'failcount' => 0,
        ];
        if ($id = $DB->get_field(self::TABLE, 'id', ['endpointhash' => $hash])) {
            $DB->update_record(self::TABLE, (object) (['id' => $id] + $data));
            return (int) $id;
        }
        return (int) $DB->insert_record(self::TABLE, (object) ($data + ['timecreated' => $now, 'lastsuccess' => 0]));
    }

    /** Foydalanuvchining shu endpoint'dagi obunasini o'chiradi. */
    public static function remove(int $userid, string $endpoint): bool {
        global $DB;
        $cond = ['userid' => $userid, 'endpointhash' => sha1($endpoint)];
        if (!$DB->record_exists(self::TABLE, $cond)) {
            return false;
        }
        $DB->delete_records(self::TABLE, $cond);
        return true;
    }

    /** @return \stdClass[] */
    public static function for_user(int $userid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['userid' => $userid], 'id');
    }

    public static function delete_by_id(int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    public static function mark_failure(int $id): void {
        global $DB;
        $count = (int) $DB->get_field(self::TABLE, 'failcount', ['id' => $id]) + 1;
        if ($count > self::MAX_FAILURES) {
            self::delete_by_id($id);
            return;
        }
        $DB->set_field(self::TABLE, 'failcount', $count, ['id' => $id]);
    }

    public static function mark_success(int $id): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'failcount' => 0, 'lastsuccess' => time()]);
    }

    /**
     * `tzpush` ni barcha bildirishnoma turlari uchun yoqadi: (a) sayt default'lari,
     * (b) sozlamasini o'zi o'zgartirgan foydalanuvchilar. Hammasini o'chirganlar
     * (`none`) hurmat qilinadi. Takroriy chaqiruv xavfsiz.
     */
    public static function enable_for_existing_prefs(): void {
        global $DB;

        foreach ((array) get_config('message') as $name => $value) {
            if (!preg_match('/^message_provider_.+_enabled$/', $name)) {
                continue;
            }
            $list = array_filter(explode(',', (string) $value));
            if (in_array('none', $list) || in_array('tzpush', $list)) {
                continue;
            }
            $list[] = 'tzpush';
            set_config($name, implode(',', $list), 'message');
        }

        $like = $DB->sql_like('name', ':pattern');
        $notz = $DB->sql_like('value', ':tz', true, true, true);
        $DB->execute("UPDATE {user_preferences}
                         SET value = " . $DB->sql_concat('value', "',tzpush'") . "
                       WHERE $like AND value <> 'none' AND value <> '' AND $notz",
            ['pattern' => 'message\_provider\_%\_enabled', 'tz' => '%tzpush%']);
    }
}
