<?php
// Privacy API: Web Push obunalari shaxsiy ma'lumot (qurilma manzili).

namespace message_tzpush\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('message_tzpush_subs', [
            'userid' => 'privacy:metadata:subs:userid',
            'endpoint' => 'privacy:metadata:subs:endpoint',
            'useragent' => 'privacy:metadata:subs:useragent',
            'timecreated' => 'privacy:metadata:subs:timecreated',
        ], 'privacy:metadata:subs');
        $collection->add_external_location_link('pushservice', [
            'payload' => 'privacy:metadata:pushservice:payload',
        ], 'privacy:metadata:pushservice');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql("SELECT ctx.id FROM {context} ctx
                              WHERE ctx.contextlevel = :lvl AND ctx.instanceid = :userid
                                AND EXISTS (SELECT 1 FROM {message_tzpush_subs} s WHERE s.userid = :uid)",
            ['lvl' => CONTEXT_USER, 'userid' => $userid, 'uid' => $userid]);
        return $list;
    }

    public static function get_users_in_context(userlist $userlist) {
        $ctx = $userlist->get_context();
        if ($ctx instanceof \context_user) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {message_tzpush_subs} WHERE userid = :uid",
                ['uid' => $ctx->instanceid]);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $ctx) {
            if ($ctx->contextlevel != CONTEXT_USER || $ctx->instanceid != $userid) {
                continue;
            }
            $subs = $DB->get_records('message_tzpush_subs', ['userid' => $userid], 'id',
                'endpoint, useragent, timecreated');
            writer::with_context($ctx)->export_data([get_string('pluginname', 'message_tzpush')],
                (object) ['subscriptions' => array_values($subs)]);
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_user) {
            $DB->delete_records('message_tzpush_subs', ['userid' => $context->instanceid]);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $DB->delete_records('message_tzpush_subs', ['userid' => $contextlist->get_user()->id]);
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        if ($userlist->get_context() instanceof \context_user) {
            [$in, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            $DB->delete_records_select('message_tzpush_subs', "userid $in", $params);
        }
    }
}
