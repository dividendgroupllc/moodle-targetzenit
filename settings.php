<?php
// Plagin sozlamalari: Site administration -> Plugins -> Local plugins -> Target Zenit.

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_targetzenit',
        get_string('pluginname', 'local_targetzenit'));

    $settings->add(new admin_setting_heading('local_targetzenit/audioheading',
        get_string('audio_settings', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configcheckbox('local_targetzenit/audioenabled',
        get_string('audio_enabled', 'local_targetzenit'),
        get_string('audio_enabled_desc', 'local_targetzenit'), 1));

    // DIQQAT: audio vaqtinchalik. 934 dars/hafta x ~8 MB = ~7.5 GB/hafta.
    // Muddat o'tgan yozuvlar transkript qilingan-qilinmaganidan qat'i nazar o'chadi.
    $settings->add(new admin_setting_configtext('local_targetzenit/audioretentiondays',
        get_string('audio_retention', 'local_targetzenit'),
        get_string('audio_retention_desc', 'local_targetzenit'), 15, PARAM_INT));

    $settings->add(new admin_setting_configtext('local_targetzenit/audiomaxmb',
        get_string('audio_maxmb', 'local_targetzenit'),
        get_string('audio_maxmb_desc', 'local_targetzenit'), 120, PARAM_INT));

    // ---------------- Direktor paneli ----------------
    $settings->add(new admin_setting_heading('local_targetzenit/dirheading',
        get_string('dir_panel', 'local_targetzenit'), ''));

    // Bo'sh qoldirilsa — jurnaldagi birinchi yozuvdan avtomatik aniqlanadi.
    // NEGA KERAK: reja 1-sentabrdan to'lgan, jurnal esa keyinroq ishga
    // tushgan. Sana bo'lmasa o'qituvchi jurnal mavjud bo'lmagan kunlar uchun
    // ham "dars o'tmagan" bo'lib ko'rinadi.
    $settings->add(new admin_setting_configtext('local_targetzenit/kuzatuvboshi',
        get_string('dir_setting_start', 'local_targetzenit'),
        get_string('dir_setting_start_desc', 'local_targetzenit'), '', PARAM_TEXT));

    // BAHOLASH NORMALARI — MOODLE'DA (qaror 2026-11-03).
    // Tamoyil: moliya ERP'da, dars jarayoni Moodle'da. Baholash dars
    // jarayonining qismi, shuning uchun normasi ham shu yerda turadi.
    // Bo'sh qoldirilsa `norm::ZAXIRA` dagi qiymat ishlatiladi.
    foreach (\local_targetzenit\norm::ZAXIRA as $kod => $zaxira) {
        $settings->add(new admin_setting_configtext('local_targetzenit/norm_' . $kod,
            get_string('norm_' . $kod, 'local_targetzenit'),
            get_string('norm_' . $kod . '_desc', 'local_targetzenit'),
            (string) $zaxira, PARAM_INT));
    }

    // ---------------- Detention ----------------
    // Kechki detention vaqti BITTA joyda turadi: dars kokpitidagi tugma shu
    // vaqtni yozuvga ko'chiradi va o'quvchining jadvalida o'sha ko'rinadi.
    // Bo'sh qoldirilsa `detention::ZAXIRA_*` ishlatiladi.
    $settings->add(new admin_setting_heading('local_targetzenit/detentionheading',
        get_string('det_settings', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configtext('local_targetzenit/detentionstart',
        get_string('det_set_start', 'local_targetzenit'),
        get_string('det_set_start_desc', 'local_targetzenit'),
        \local_targetzenit\detention::ZAXIRA_VAQT, PARAM_TEXT));

    $settings->add(new admin_setting_configtext('local_targetzenit/detentionend',
        get_string('det_set_end', 'local_targetzenit'), '',
        \local_targetzenit\detention::ZAXIRA_TUGASH, PARAM_TEXT));

    $settings->add(new admin_setting_configtext('local_targetzenit/detentionroom',
        get_string('det_set_room', 'local_targetzenit'),
        get_string('det_set_room_desc', 'local_targetzenit'), '', PARAM_TEXT));

    // ---------------- AI tahlili ----------------
    $settings->add(new admin_setting_heading('local_targetzenit/aiheading',
        get_string('ai_settings', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configcheckbox('local_targetzenit/aienabled',
        get_string('ai_enabled', 'local_targetzenit'),
        get_string('ai_enabled_desc', 'local_targetzenit'), 0));

    $settings->add(new admin_setting_configpasswordunmask('local_targetzenit/geminikey',
        get_string('ai_key', 'local_targetzenit'),
        get_string('ai_key_desc', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configtext('local_targetzenit/geminimodel',
        get_string('ai_model', 'local_targetzenit'),
        get_string('ai_model_desc', 'local_targetzenit'), 'gemini-3.8-flash', PARAM_TEXT));

    $settings->add(new admin_setting_configtext('local_targetzenit/geminifallback',
        get_string('ai_fallback', 'local_targetzenit'),
        get_string('ai_fallback_desc', 'local_targetzenit'), '', PARAM_TEXT));

    $settings->add(new admin_setting_configtext('local_targetzenit/aisegmentminutes',
        get_string('ai_segment', 'local_targetzenit'),
        get_string('ai_segment_desc', 'local_targetzenit'), 5, PARAM_INT));

    $settings->add(new admin_setting_configtext('local_targetzenit/ffmpegpath',
        get_string('ai_ffmpeg', 'local_targetzenit'),
        get_string('ai_ffmpeg_desc', 'local_targetzenit'), '/usr/bin/ffmpeg', PARAM_TEXT));

    $settings->add(new admin_setting_configtext('local_targetzenit/aiperrun',
        get_string('ai_perrun', 'local_targetzenit'),
        get_string('ai_perrun_desc', 'local_targetzenit'), 3, PARAM_INT));

    // 2026-12-01 (26$ hodisasi): xatoli dars avto-tahlilga ko'pi bilan shuncha
    // marta olinadi, keyin doimiy yopiladi (jim dars esa 1-urinishdayoq).
    $settings->add(new admin_setting_configtext('local_targetzenit/aimaxretries',
        'AI: urinishlar chegarasi',
        'Xato bergan dars avto-tahlilga ko\'pi bilan necha marta olinadi. '
        . 'Chegaradan keyin faqat administrator qo\'lda yurgiza oladi.',
        3, PARAM_INT));

    $ADMIN->add('localplugins', $settings);

    // AI token sarfi hisoboti — qaysi kuni/haftada/oyda qancha token ketdi,
    // qaysi dars qancha yedi (faqat sayt ma'muri).
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_targetzenit_aisarf',
        'Target Zenit: AI sarfi (token)',
        new moodle_url('/local/targetzenit/aisarf.php'),
        'moodle/site:config'
    ));

    // Gradebook integratsiyasi holati — baholar Moodle'ning o'z gradebook'iga
    // tushayotganini tekshirish va yetishmaganlarini ko'chirish.
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_targetzenit_gradebook',
        'Target Zenit: gradebook',
        new moodle_url('/local/targetzenit/gradebook_admin.php'),
        'moodle/site:config'
    ));

    // Yozuvlar ro'yxati — admin panelidan ochiladigan alohida sahifa
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_targetzenit_yozuvlar',
        get_string('recordings', 'local_targetzenit'),
        new moodle_url('/local/targetzenit/yozuvlar.php'),
        'local/targetzenit:viewanalysis'
    ));

    // --- Baholash: tahrirlash oynasi
    //
    // 0 = CHEKLOV YO'Q (standart). Nizom (e-kundalik) 72 soatni talab
    // qiladi, lekin o'tgan davr ballarini kiritayotganda bu ishni to'sib
    // qo'yadi. Shuning uchun qiymat maktab qo'lida: direktor yoki o'quv
    // koordinatori xohlagan vaqtida 72 qo'yib tahrirni yopadi.
    //
    // Oyna yopilgandan keyin ballni faqat `manageexams` ruxsati bor odam
    // (koordinator) o'zgartira oladi va SABAB yozishi shart; har o'zgarish
    // `_grade_log` ga tushadi.
    $settings->add(new admin_setting_heading('local_targetzenit/bhheading',
        get_string('set_bhheading', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configtext('local_targetzenit/bh_oyna_soat',
        get_string('set_oynasoat', 'local_targetzenit'),
        get_string('set_oynasoat_desc', 'local_targetzenit'),
        '0', PARAM_INT));

    // --- Ichki CRM: avto-bayroq qoidalari (xavotir_avto.php)
    $settings->add(new admin_setting_heading('local_targetzenit/xvheading',
        get_string('set_xvheading', 'local_targetzenit'), ''));

    $settings->add(new admin_setting_configcheckbox('local_targetzenit/xv_avto_faol',
        get_string('set_xvfaol', 'local_targetzenit'),
        get_string('set_xvfaol_desc', 'local_targetzenit'), 1));

    $settings->add(new admin_setting_configtext('local_targetzenit/xv_dav_kun',
        get_string('set_xvdav', 'local_targetzenit'),
        get_string('set_xvdav_desc', 'local_targetzenit'), '3', PARAM_INT));

    $settings->add(new admin_setting_configtext('local_targetzenit/xv_baho_punkt',
        get_string('set_xvbaho', 'local_targetzenit'),
        get_string('set_xvbaho_desc', 'local_targetzenit'), '15', PARAM_INT));

    $settings->add(new admin_setting_configtext('local_targetzenit/xv_uv_soni',
        get_string('set_xvuv', 'local_targetzenit'),
        get_string('set_xvuv_desc', 'local_targetzenit'), '5', PARAM_INT));
}
