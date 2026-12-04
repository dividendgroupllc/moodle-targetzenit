<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Phone notifications (Web Push)';
$string['nosubscriptions'] = 'You have no devices subscribed to phone notifications yet. Open the app and press "Enable notifications".';
$string['privacy:metadata:pushservice'] = 'Notification text is sent, encrypted, to the push service of the user\'s browser (Google, Apple or Mozilla) to be shown on the device.';
$string['privacy:metadata:pushservice:payload'] = 'Notification title, short text and link';
$string['privacy:metadata:subs'] = 'Devices subscribed to phone notifications';
$string['privacy:metadata:subs:endpoint'] = 'Push service address of the device';
$string['privacy:metadata:subs:timecreated'] = 'When the device was subscribed';
$string['privacy:metadata:subs:useragent'] = 'Browser of the device';
$string['privacy:metadata:subs:userid'] = 'The user the device belongs to';
$string['subscriptions'] = 'Subscribed devices: {$a}';
$string['task:sendpush'] = 'Send phone notification';
$string['testpage'] = 'Phone notifications: test';
$string['testsend'] = 'Send me a test notification';
$string['testsent'] = 'Sent: {$a->sent}, removed: {$a->removed}, failed: {$a->failed}';
$string['testtitle'] = 'Test notification';
$string['testbody'] = 'If you see this, phone notifications work.';
