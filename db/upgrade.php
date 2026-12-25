<?php
// Mavjud o'rnatmada jadvallarni yaratish/yangilash.
// install.xml faqat TOZA o'rnatishda ishlaydi — plagin allaqachon o'rnatilgan
// bo'lsa (bizda shunday), jadval shu fayl orqali qo'shiladi.

defined('MOODLE_INTERNAL') || die();

function xmldb_local_targetzenit_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026102200) {

        // --- Dars jadvali ---
        $table = new xmldb_table('local_targetzenit_timetable');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('subjectkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('subjectname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('teacherkey', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('teachername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('dayno', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('dayname', XMLDB_TYPE_CHAR, '50', null, null, null, null);
        $table->add_field('lessonno', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('starttime', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('endtime', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('room', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('courseidnumber', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('year_group', XMLDB_INDEX_NOTUNIQUE, ['academicyear', 'groupkey']);
        $table->add_index('year_teacher', XMLDB_INDEX_NOTUNIQUE, ['academicyear', 'teacherkey']);
        $table->add_index('dayno', XMLDB_INDEX_NOTUNIQUE, ['dayno']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // --- O'quv kalendari (chorak va bayramlar) ---
        $table = new xmldb_table('local_targetzenit_calendar');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('entrytype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('startdate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('enddate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('year_type', XMLDB_INDEX_NOTUNIQUE, ['academicyear', 'entrytype']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026102200, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102302) {

        // --- O'tkazilgan dars: mavzu va uy vazifa ---
        $table = new xmldb_table('local_targetzenit_lesson');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('lessondate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('lessonno', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('topic', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('homework', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('teacherid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('course_date_lesson', XMLDB_INDEX_UNIQUE, ['courseid', 'lessondate', 'lessonno']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // --- O'quvchining davomati va bahosi ---
        $table = new xmldb_table('local_targetzenit_record');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attendance', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'present');
        $table->add_field('grade', XMLDB_TYPE_INTEGER, '3', null, null, null, null);
        $table->add_field('comment', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('lesson_user', XMLDB_INDEX_UNIQUE, ['lessonid', 'userid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026102302, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102400) {

        // --- Dars audio yozuvi ---
        $table = new xmldb_table('local_targetzenit_audio');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'recording');
        $table->add_field('filename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('filesize', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('duration', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('mimetype', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('transcript', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('teacherid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('lessonid', XMLDB_INDEX_UNIQUE, ['lessonid']);
        $table->add_index('status_time', XMLDB_INDEX_NOTUNIQUE, ['status', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026102400, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102500) {

        // Baholar endi Moodle gradebook'iga ham yoziladi, uy vazifa esa
        // mod_assign bo'lib yaratiladi — ikkalasining havolasi shu yerda.
        $table = new xmldb_table('local_targetzenit_lesson');

        $field = new xmldb_field('gradeitemid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'teacherid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('assigncmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'gradeitemid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026102500, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102600) {

        // AI tahlili natijalari
        $table = new xmldb_table('local_targetzenit_audio');
        foreach ([
            ['analysis', XMLDB_TYPE_TEXT, null, 'transcript'],
            ['aimodel', XMLDB_TYPE_CHAR, '64', 'analysis'],
            ['aierror', XMLDB_TYPE_CHAR, '255', 'aimodel'],
        ] as [$nom, $turi, $uz, $oldin]) {
            $field = new xmldb_field($nom, $turi, $uz, null, null, null, null, $oldin);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $field = new xmldb_field('analysedat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'aierror');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026102600, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102908) {

        // Frappe oylik tabeli nusxasi — o'qituvchi o'z oyligini Moodle'da ko'radi.
        $table = new xmldb_table('local_targetzenit_payroll');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('useridnumber', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('employeename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('yil', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, null);
            $table->add_field('oy', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lavozim', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('tolovturi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'kun');
            $table->add_field('normakun', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('kelgankun', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            foreach (['ishlagan' => '10', 'kunliknarx' => '15', 'oylik' => '15', 'bonus' => '15',
                      'nalog' => '15', 'pitaniya' => '15', 'hisob' => '15', 'jami' => '15'] as $nom => $uz) {
                $table->add_field($nom, XMLDB_TYPE_NUMBER, $uz . ', 2', null, XMLDB_NOTNULL, null, '0');
            }
            $table->add_field('valyuta', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('holat', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'Ochiq');
            $table->add_field('kunlarjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('ref_oy', XMLDB_INDEX_UNIQUE, ['useridnumber', 'yil', 'oy']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026102908, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102910) {

        // 2026102908 jadvalni `id` ustuniga ketma-ketlik (auto-increment)
        // BERMASDAN yaratgan edi — `add_field()` ning 6-parametri o'tkazib
        // yuborilgan. Natijada har insert `dmlwriteexception` bilan yiqilardi.
        // Jadval Frappe tabelining NUSXASI, shuning uchun uni o'chirib
        // yangidan qurish xavfsiz: keyingi sinxronda ma'lumot to'liq qaytadi.
        $table = new xmldb_table('local_targetzenit_payroll');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        $table = new xmldb_table('local_targetzenit_payroll');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('useridnumber', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('employeename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('yil', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, null);
        $table->add_field('oy', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, null);
        $table->add_field('lavozim', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('tolovturi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'kun');
        $table->add_field('normakun', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kelgankun', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        foreach (['ishlagan' => '10', 'kunliknarx' => '15', 'oylik' => '15', 'bonus' => '15',
                  'nalog' => '15', 'pitaniya' => '15', 'hisob' => '15', 'jami' => '15'] as $nom => $uz) {
            $table->add_field($nom, XMLDB_TYPE_NUMBER, $uz . ', 2', null, XMLDB_NOTNULL, null, '0');
        }
        $table->add_field('valyuta', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('holat', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'Ochiq');
        $table->add_field('kunlarjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('ref_oy', XMLDB_INDEX_UNIQUE, ['useridnumber', 'yil', 'oy']);
        $dbman->create_table($table);

        upgrade_plugin_savepoint(true, 2026102910, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102917) {

        // Xodim bilan hisob-kitob: oy kesimida nachisleniya / to'langan /
        // qoldiq. Frappe investor panelidagi bilan BIR XIL manbadan keladi.
        $table = new xmldb_table('local_targetzenit_settle');
        if (!$dbman->table_exists($table)) {
            // DIQQAT: `id` ga XMLDB_SEQUENCE berilishi SHART — berilmasa jadval
            // yaratiladi, SELECT ishlaydi, har INSERT esa dmlwriteexception
            // bilan yiqiladi (payroll jadvalida aynan shu bo'lgan).
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('useridnumber', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('oy', XMLDB_TYPE_CHAR, '7', null, XMLDB_NOTNULL, null, null);
            $table->add_field('valyuta', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'UZS');
            foreach (['oylik', 'nach', 'paid', 'advance', 'debt'] as $nom) {
                $table->add_field($nom, XMLDB_TYPE_NUMBER, '15, 2', null, XMLDB_NOTNULL, null, '0');
            }
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('ref_oy_cur', XMLDB_INDEX_UNIQUE, ['useridnumber', 'oy', 'valyuta']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026102917, 'local', 'targetzenit');
    }

    if ($oldversion < 2026102921) {

        // ============ DIREKTOR PANELI — 1-bosqich ============
        // Reja ↔ fakt qatlami. Batafsil: DIREKTOR_PANELI.md
        //
        // DIQQAT (payroll jadvalida yo'l qo'yilgan xato): `id` ga
        // XMLDB_SEQUENCE berilishi SHART. Berilmasa jadval yaratiladi,
        // SELECT ishlaydi, har INSERT esa dmlwriteexception bilan yiqiladi.

        // --- O'qituvchi o'lchovi va kalit ko'prigi.
        // `_timetable.teacherkey` (Employee ID = user.idnumber) bilan
        // `_lesson.teacherid` (Moodle user.id) ni bir joyda bog'laydi.
        $table = new xmldb_table('local_targetzenit_staff');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('teacherkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('teachername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('holat', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ok');
            $table->add_field('lessonsweek', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('subjects', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('year_key', XMLDB_INDEX_UNIQUE, ['academicyear', 'teacherkey']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $table->add_index('holat', XMLDB_INDEX_NOTUNIQUE, ['holat']);
            $dbman->create_table($table);
        }

        // --- Rejalashtirilgan dars o'rni (materiallashtirilgan).
        //
        // NEGA `slotkey` (md5) UNIKAL KALIT: tabiiy kalit
        // (yil + sana + dars raqami + guruh + fan) uzun CHAR ustunlardan
        // iborat va utf8mb4 da indeks chegarasiga yaqinlashadi. Hash qisqa,
        // aniq va PHP tomonda diff qilish uchun ham xuddi shu kalit.
        $table = new xmldb_table('local_targetzenit_slot');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('slotkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lessondate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('dayno', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('lessonno', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('termname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('groupname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('subjectkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_field('subjectname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('teacherkey', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('teacheruserid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('courseidnumber', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('starttime', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('endtime', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('room', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('frozen', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('slotkey', XMLDB_INDEX_UNIQUE, ['slotkey']);
            $table->add_index('date_teacher', XMLDB_INDEX_NOTUNIQUE, ['lessondate', 'teacheruserid']);
            $table->add_index('teacher_date', XMLDB_INDEX_NOTUNIQUE, ['teacheruserid', 'lessondate']);
            $table->add_index('course_date', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'lessondate']);
            $table->add_index('year_date', XMLDB_INDEX_NOTUNIQUE, ['academicyear', 'lessondate']);
            $dbman->create_table($table);
        }

        // --- Reja ↔ fakt (slot bilan 1:1).
        $table = new xmldb_table('local_targetzenit_fact');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('slotid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('writeruserid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            // Hisobot KIMGA yoziladi (3.4): yozgan odam, u yo'q bo'lsa rejadagi.
            $table->add_field('attributeduserid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('substituted', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('hastopic', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('hashomework', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('studentcount', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('attendancecount', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('gradecount', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('absentcount', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('latecount', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('audiostatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'none');
            $table->add_field('audioseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('analysestatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'none');
            $table->add_field('analysedat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('overallscore', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('normdelta', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('lowconfcount', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('lastwriteat', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('latehours', XMLDB_TYPE_INTEGER, '4', null, null, null, null);
            $table->add_field('feedbackcount', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('slotid', XMLDB_INDEX_UNIQUE, ['slotid']);
            $table->add_index('lessonid', XMLDB_INDEX_NOTUNIQUE, ['lessonid']);
            $table->add_index('attributed', XMLDB_INDEX_NOTUNIQUE, ['attributeduserid']);
            $table->add_index('analysestatus', XMLDB_INDEX_NOTUNIQUE, ['analysestatus']);
            $dbman->create_table($table);
        }

        // --- AI kategoriya ballari (JSON'dan chiqarilgan indeks).
        // Yagona manba `_audio.analysis` bo'lib qoladi; bu jadval SQL bilan
        // trend va domen tahlili qilish uchun.
        $table = new xmldb_table('local_targetzenit_aicat');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('code', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('score', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('confidence', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('weight', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('lesson_code', XMLDB_INDEX_UNIQUE, ['lessonid', 'code']);
            $table->add_index('code', XMLDB_INDEX_NOTUNIQUE, ['code']);
            $dbman->create_table($table);
        }

        // --- Frappe'dan kelgan normalar.
        // Moodle bu qiymatlarni HECH QACHON hisoblamaydi va o'zgartirmaydi —
        // `_payroll` bilan bir xil tamoyil: Frappe yagona manba.
        $table = new xmldb_table('local_targetzenit_norm');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            // `normkey` = md5(yil|qamrov|kalit|kod).
            //
            // NEGA HASH: tabiiy kalit (academicyear + scope + scopekey + code)
            // 365 belgi chiqadi, Moodle'ning indeks chegarasi esa 333 belgi
            // (Postgres'da 999 bayt). Tabiiy kalit bilan jadval UMUMAN
            // yaratilmadi — 2026-10-29 da migratsiya aynan shu yerda to'xtagan.
            $table->add_field('normkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('scope', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'global');
            $table->add_field('scopekey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('code', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('value', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('normkey', XMLDB_INDEX_UNIQUE, ['normkey']);
            $table->add_index('academicyear', XMLDB_INDEX_NOTUNIQUE, ['academicyear']);
            $dbman->create_table($table);
        }

        // --- `_lesson` ga sana indeksi.
        //
        // NEGA: mavjud unikal indeks (courseid, lessondate, lessonno) ning
        // BOSH ustuni `courseid`. Direktor paneli esa "hamma kurs bo'yicha
        // shu sana oralig'i" deb so'raydi va bu indeksdan foydalanmaydi —
        // har qayta hisoblash butun jadvalni skanerlardi.
        $table = new xmldb_table('local_targetzenit_lesson');
        $index = new xmldb_index('lessondate', XMLDB_INDEX_NOTUNIQUE, ['lessondate']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026102921, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110310) {

        // --- Guruh tutori (sinf rahbari).
        //
        // NEGA KERAK: jadvalda ba'zi fanlar VAKANT — o'qituvchi hali
        // tayinlanmagan (`INSTR-...vakant`, `INSTR-TUTOR`). Bunday darslarni
        // guruhning o'z tutori o'tadi. Tutorsiz bu darslar hech kimning
        // hisobotiga tushmasdi: haftada 82 dars g'oyib bo'lardi.
        //
        // NEGA MOODLE'DA: Frappe'da guruh<->tutor bog'lanishi umuman yo'q
        // (tutor faqat `Employee.designation` da lavozim sifatida bor).
        // Qoida: moliya ERP'da, dars jarayoni Moodle'da — biriktirish shu yerda.
        $table = new xmldb_table('local_targetzenit_tutor');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('tutorkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('groupname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            // Unikal kalit hash ustida — `groupkey` uzun CHAR (indeks chegarasi
            // 333 belgi; `_norm` da aynan shu xato migratsiyani to'xtatgan).
            $table->add_index('tutorkey', XMLDB_INDEX_UNIQUE, ['tutorkey']);
            $table->add_index('year', XMLDB_INDEX_NOTUNIQUE, ['academicyear']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($table);
        }

        // Vakant dars belgisi: rejada o'qituvchi YO'Q edi va dars guruh
        // tutoriga yozildi. `substituted` dan farqli — u "boshqa o'qituvchi
        // o'rnini bosdi" degani, bu esa "o'qituvchi umuman tayinlanmagan".
        $table = new xmldb_table('local_targetzenit_fact');
        $field = new xmldb_field('vacancy', XMLDB_TYPE_INTEGER, '1', null,
            XMLDB_NOTNULL, null, '0', 'substituted');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026110310, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110410) {

        // --- Direktor fidbegi.
        //
        // Direktor darsni ko'rib, o'qituvchiga yozma izoh qoldiradi.
        // O'qituvchi uni O'Z dars kokpitida ko'radi va bildirishnoma oladi.
        //
        // `visibility`: `teacher` — o'qituvchi ko'radi (STANDART, 6-tamoyil:
        // yashirin baho ishonchni buzadi); `private` — ma'muriyat ichidagi
        // qayd, ataylab tanlanadi.
        $table = new xmldb_table('local_targetzenit_feedback');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('teacheruserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('authoruserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'tavsiya');
            $table->add_field('visibility', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'teacher');
            $table->add_field('body', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'new');
            $table->add_field('seenat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('lessonid', XMLDB_INDEX_NOTUNIQUE, ['lessonid']);
            $table->add_index('teacher_time', XMLDB_INDEX_NOTUNIQUE, ['teacheruserid', 'timecreated']);
            $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026110410, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110420) {

        // Fidbek zanjiri: o'qituvchi javob yoza oladi, direktor javobga javob.
        // Dars bo'yicha bitta suhbat — qator ichidagi qisqa ko'rinish ham,
        // kartadagi to'liq ko'rinish ham AYNI shu zanjirni ko'rsatadi.
        $table = new xmldb_table('local_targetzenit_feedback');
        $field = new xmldb_field('parentid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'lessonid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026110420, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110500) {

        // MUROJAATLAR: ota-ona shikoyat/taklifi. Manba Frappe'dan keladi,
        // yuritish (holat, qaror) Moodle'da — MUROJAAT_ARXITEKTURA.md.
        $table = new xmldb_table('local_targetzenit_murojaat');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('frappename', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
            $table->add_field('turi', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'Shikoyat');
            $table->add_field('kategoriya', XMLDB_TYPE_CHAR, '150', null, null, null, null);
            $table->add_field('yonalish', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'CEO');
            $table->add_field('muhimlik', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, "O'rta");
            $table->add_field('matn', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('studentidnumber', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('studentname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('sinf', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('payername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('payerphone', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $table->add_field('manageruserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('manageridnumber', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('managername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('manba', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $table->add_field('suhbatvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('ochilgan', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('slasana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('holat', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'Yangi');
            $table->add_field('masuluserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('korildikim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('korildivaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('qarorturi', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $table->add_field('qaror', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('qarorkim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('qarorvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('otaonakordi', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('yopilganvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('frappename', XMLDB_INDEX_UNIQUE, ['frappename']);
            $table->add_index('yonalish_holat', XMLDB_INDEX_NOTUNIQUE, ['yonalish', 'holat']);
            $table->add_index('studentuserid', XMLDB_INDEX_NOTUNIQUE, ['studentuserid']);
            $table->add_index('masuluserid', XMLDB_INDEX_NOTUNIQUE, ['masuluserid']);
            $table->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_targetzenit_murojaat_izoh');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('murojaatid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('turi', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'komment');
            $table->add_field('korinish', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rahbar');
            $table->add_field('body', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('murojaat_time', XMLDB_INDEX_NOTUNIQUE, ['murojaatid', 'timecreated']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026110500, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110600) {

        // Murojaat kartasiga QARZ konteksti: rahbar qaror qabul qilishdan
        // oldin "bu oilada qarz bormi" degan savolga javob ko'rishi kerak.
        $table = new xmldb_table('local_targetzenit_murojaat');
        foreach ([
            ['qarzsumma', XMLDB_TYPE_NUMBER, '18,2', '0'],
            ['qarzholat', XMLDB_TYPE_CHAR, '64', null],
            ['qarzkechikish', XMLDB_TYPE_CHAR, '32', null],
        ] as [$nom, $turi, $uzunlik, $default]) {
            $field = new xmldb_field($nom, $turi, $uzunlik, null,
                $default === null ? null : XMLDB_NOTNULL, null, $default);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // Sotuv bo'limining aloqa tarixi — "kim qachon gaplashdi".
        $table = new xmldb_table('local_targetzenit_murojaat_suhbat');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('murojaatid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('menejer', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('kanal', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $table->add_field('natija', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('suhbatnatija', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('izoh', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('murojaat_vaqt', XMLDB_INDEX_NOTUNIQUE, ['murojaatid', 'vaqt']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026110600, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110610) {

        // O'QUVCHI SHARHI — o'qituvchining o'quvchi haqidagi yozma izohi.
        //
        // MATN BU JADVALDA EMAS: u Moodle'ning standart `{comments}` jadvalida
        // yotadi (`component=local_targetzenit`, `commentarea=studentreview`,
        // `itemid` = o'quvchi `user.id`, `contextid` = kurs konteksti). Shu
        // jadval faqat holat (o'quvchi ko'rdimi, maxfiymi) va indeksli filtr
        // uchun — matn ikki joyda saqlansa ular bir-biridan ajralib ketadi.
        $table = new xmldb_table('local_targetzenit_sharh');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('commentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('studentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('authorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('visibility', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ochiq');
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'new');
            $table->add_field('seenat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            // `commentid` UNIQUE: bitta commentga ikki holat qatori bo'lmaydi.
            $table->add_index('commentid', XMLDB_INDEX_UNIQUE, ['commentid']);
            $table->add_index('student_time', XMLDB_INDEX_NOTUNIQUE, ['studentid', 'timecreated']);
            $table->add_index('course_student', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'studentid']);
            $table->add_index('author_time', XMLDB_INDEX_NOTUNIQUE, ['authorid', 'timecreated']);
            $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026110610, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110620) {

        // NUQSON TUZATISH (2026-11-06/07): murojaat jadvallari yaratilganda
        // `id` ga AUTO_INCREMENT belgisi qo'yilmagan edi (`XMLDB_SEQUENCE`
        // `add_field()` ning 6-argumenti). Oqibati: birinchi yozuv id=0,
        // ikkinchisi "duplicate key" — modul birinchi murojaatdayoq sinadi.
        //
        // Yaratish bloklari yuqorida tuzatildi, lekin ular ALLAQACHON o'tgan
        // saytda qayta ishlamaydi (savepoint saqlangan). Shuning uchun bu
        // yerda mavjud jadval tekshiriladi va kerak bo'lsa qayta quriladi.
        //
        // DIQQAT — `install_one_table_from_xmldb_file()` ISHLATILMAYDI:
        // u BUTUN `install.xml` ni tekshiradi va fayldagi istalgan nuqson
        // (masalan takroriy jadval nomi) yangilanishni to'xtatadi. 2026-11-07
        // da aynan shunday bo'ldi. Ta'riflar shu yerda, inline.
        foreach (['local_targetzenit_murojaat',
                  'local_targetzenit_murojaat_izoh',
                  'local_targetzenit_murojaat_suhbat'] as $nom) {
            $table = new xmldb_table($nom);

            if ($dbman->table_exists($table)) {
                $ustunlar = $DB->get_columns($nom, false);
                if (!empty($ustunlar['id']->auto_increment)) {
                    continue;                   // joyida
                }
                if ($DB->count_records($nom) > 0) {
                    // Ma'lumot bor — jimgina o'chirib bo'lmaydi
                    debugging("local_targetzenit: {$nom}.id AUTO_INCREMENT emas "
                        . "va jadvalda ma'lumot bor — qo'lda tuzatish kerak",
                        DEBUG_DEVELOPER);
                    continue;
                }
                $dbman->drop_table($table);
            }

            $dbman->create_table(local_targetzenit_murojaat_jadval($nom));
        }

        upgrade_plugin_savepoint(true, 2026110620, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110760) {

        // TEZLIK: `studentidnumber` bo'yicha qidiruv indekssiz edi —
        // "shu o'quvchining boshqa murojaatlari" va ota-ona ko'rinishi
        // har safar butun jadvalni o'qirdi (2026-11-07 tezlik tekshiruvi).
        $table = new xmldb_table('local_targetzenit_murojaat');
        $index = new xmldb_index('studentidnumber', XMLDB_INDEX_NOTUNIQUE,
            ['studentidnumber']);
        if ($dbman->table_exists($table) && !$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026110760, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110830) {

        // O'QUV REJA (KTP) mavzulari — Frappe'dan keladi, slotlarga shu
        // yerda biriktiriladi (dars sanalari faqat Moodle'da ma'lum).
        $table = new xmldb_table('local_targetzenit_mavzu');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('academicyear', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('subjectkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_field('groupkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_field('chorak', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('tartib', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('bolim', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('mavzu', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('soat', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('darsturi', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $table->add_field('frappereja', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('yil_fan_guruh', XMLDB_INDEX_NOTUNIQUE,
                ['academicyear', 'subjectkey', 'groupkey']);
            $table->add_index('tartib', XMLDB_INDEX_NOTUNIQUE,
                ['academicyear', 'subjectkey', 'groupkey', 'chorak', 'tartib']);
            $dbman->create_table($table);
        }

        // Slotga rejadagi mavzu. `_lesson.topic` ga YOZILMAYDI: u qator
        // faqat o'qituvchi dars o'tgandan keyin paydo bo'ladi va «o'tildi»
        // ma'nosini anglatadi — rejani u yerga yozish faktni buzardi.
        $table = new xmldb_table('local_targetzenit_slot');
        foreach ([['mavzu', XMLDB_TYPE_TEXT, null, null],
                  ['mavzuid', XMLDB_TYPE_INTEGER, '10', '0']] as [$nom, $turi, $uzunlik, $dflt]) {
            $field = new xmldb_field($nom, $turi, $uzunlik, null,
                $dflt === null ? null : XMLDB_NOTNULL, null, $dflt);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026110830, 'local', 'targetzenit');
    }

    if ($oldversion < 2026110840) {

        // ============================================ BAHOLASH (FB/BSB/CHSB)
        // BAHOLASH_ARXITEKTURA.md — O'zbekiston nizomi bo'yicha 100 ballik
        // chorak: FB 10 + BSB/LI 50 + CHSB 40.
        //
        // Ta'rif `local_targetzenit_baholash_jadval()` da — YAGONA MANBA
        // (murojaat jadvallari bilan bir xil naqsh).
        foreach (local_targetzenit_baholash_jadvallar() as $nom) {
            $table = local_targetzenit_baholash_jadval($nom);
            if (!$dbman->table_exists($table)) {
                $dbman->create_table($table);
            }
        }

        upgrade_plugin_savepoint(true, 2026110840, 'local', 'targetzenit');
    }

    // Frappe web service funksiyalarini servisga biriktirish.
    //
    // `sinxronla()` o'zi `external_update_descriptions()` ni chaqiradi, chunki
    // bu nuqtada Moodle funksiya ro'yxatini hali yangilamagan (qarang:
    // `classes/servis.php` izohi).
    //
    // NEGA UPGRADE ICHIDA: `db/services.php` da funksiya e'lon qilinishi uni
    // ishlatish mumkin degani emas — token SERVIS bo'yicha tekshiriladi.
    // Shu paytgacha har yangi funksiya admin UI'dan qo'lda qo'shilardi va
    // esdan chiqsa Frappe «accessexception» olardi (2026-11-08, push_mavzular).
    // Endi har deploy o'zi biriktiradi. Shartsiz ishlaydi: ro'yxat o'zgarsa
    // ham, versiya oshmasa ham yangi funksiya tushib qolmasin.
    if ($oldversion < 2026110860) {
        // TRY/CATCH SHART: 2026-11-08 da aynan shu chaqiruv butun migratsiyani
        // yiqitdi (`servis.php` da mavjud bo'lmagan kesh ta'rifi) va deploy
        // to'xtadi. Web-servis biriktirish — QULAYLIK, jadval yaratish esa
        // MAJBURIY ish; qulaylik majburiy ishni to'smasligi kerak.
        //
        // Bu kodbazadagi mavjud qoidaning o'zi: `gradebook::push()` va
        // `homework::ensure()` ham try/catch ichida — tashqi integratsiya
        // yiqilsa ham asosiy yozuv saqlanadi.
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            // Jim yutilmaydi: upgrade jurnaliga chiqadi va admin ko'radi.
            // Funksiyani qo'lda biriktirish yo'li ochiq qoladi
            // (Site administration -> Server -> Web services).
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }
        upgrade_plugin_savepoint(true, 2026110860, 'local', 'targetzenit');
    }

    // DIQQAT — TARTIB: Moodle qadamlarni FAYL TARTIBIDA yuradi, raqam
    // bo'yicha emas. Shuning uchun savepoint raqamlari fayl bo'ylab O'SIB
    // borishi SHART. Bu blok avval 2026110860 dan OLDIN turgan edi:
    // `$oldversion=2026110840` bo'lgan saytda u ishlab savepoint'ni
    // 2026110890 ga ko'tarardi va keyingi `< 2026110860` sharti hech qachon
    // bajarilmasdi — servis sinxroni BUTUNLAY tushib qolardi.
    if ($oldversion < 2026110890) {

        // ===================== BAHOLASH JADVALLARINI TUZATISH (loyiha xatosi)
        //
        // XATO: 2026110840 qadamida `id` maydoni SEQUENCE SIFATIDA
        // E'LON QILINMAGAN. `add_field()` imzosi:
        //
        //   add_field($name, $type, $precision, $unsigned, $notnull,
        //             $sequence, $default, $previous)
        //                        ^^^^^^^^^ 6-o'rin
        //
        // Men 6-o'ringa `null` qo'yib, `true` ni 9-argument sifatida
        // yozganman. PHP foydalanuvchi funksiyasiga ortiqcha argument
        // berilishiga YO'L QO'YADI va uni JIMGINA tashlaydi — xato
        // bo'lmaydi, lekin `id` avtoinkrement bo'lmay qoladi.
        // Natija: har `insert_record` «Error writing to database» beradi
        // (Postgres: null value in column "id" violates not-null constraint).
        //
        // Jadvallar BO'SH — hech bir insert o'tmagan, shuning uchun eng toza
        // tuzatish: o'chirib, to'g'ri ta'rif bilan qayta yaratish.
        //
        // HIMOYA: qator bor jadval HECH QACHON o'chirilmaydi. Agar negadir
        // ma'lumot bo'lsa, qadam uni chetlab o'tadi va ogohlantiradi —
        // migratsiya ma'lumotni yo'q qilishi mumkin bo'lgan yo'lni
        // o'z-o'zidan tanlamasligi kerak.
        foreach (local_targetzenit_baholash_jadvallar() as $nom) {
            $table = new xmldb_table($nom);
            if (!$dbman->table_exists($table)) {
                $dbman->create_table(local_targetzenit_baholash_jadval($nom));
                continue;
            }
            $soni = $DB->count_records($nom);
            if ($soni > 0) {
                mtrace("  O'TKAZILDI: {$nom} — {$soni} qator bor, o'chirilmaydi. "
                    . "`id` ketma-ketligini qo'lda tuzatish kerak.");
                continue;
            }
            $dbman->drop_table($table);
            $dbman->create_table(local_targetzenit_baholash_jadval($nom));
            mtrace("  TUZATILDI: {$nom} — `id` endi avtoinkrement");
        }

        upgrade_plugin_savepoint(true, 2026110890, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111010) {

        // ===================== AUDIO: SESSIYA, AVLOD, OGOHLANTIRISH
        //
        // `sessionid` — bitta dars ikki oyna/qurilmada ochilsa bo'laklar
        // aralashmasligi uchun. `start` yangi kalit beradi, eski sessiyadan
        // kelgan bo'lak rad etiladi.
        //
        // `segments` — yozuv necha marta uzilib qayta boshlangani. 1 dan katta
        // bo'lsa fayl ffmpeg bilan ulangan (bayt-ulash bunday faylni
        // o'qilmas qiladi — `audio.php` boshidagi izohga qara).
        //
        // `warning` — yig'ishda sezilgan nuqson (yetmagan bo'lak, kutilgandan
        // qisqa davomiylik). JIM yo'qotishdan ko'ra yozib qo'yish kerak.
        $table = new xmldb_table('local_targetzenit_audio');

        $field = new xmldb_field('sessionid', XMLDB_TYPE_CHAR, '32', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('segments', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('warning', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111010, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111020) {

        // ============ BLOK DARSI SINF JADVALIDA KO'RINMAY QOLGAN (nuqson)
        //
        // MUAMMO: `groupkey` — darsning Frappe'dagi guruhi. Qo'shma/daraja
        // darsida bu BLOK guruhi (masalan «ENGLISH 8A+8B+9A+9B (qo'shma)»),
        // sinf emas. `timetable::for_group()` esa aniq tenglik bilan
        // qidirardi, ya'ni blok darsi HECH QAYSI sinf jadvaliga tushmasdi.
        //
        // 2026-11-10 da prodda o'lchangan: 8A dushanbasida manbada 10 dars
        // bor, sahifa 3 tasini ko'rsatardi (ENGLISH x2, MATH x2, HIST.U x2,
        // IT — hammasi blok qatorlarida qolgan). Sinf-slot qoplami 630/998;
        // 1A=48, 3A=50 (boshlang'ichda blok kam), lekin 5A=21, 8A=22.
        //
        // YECHIM: dars qaysi SINFLARGA tegishli ekanini alohida ustunda
        // saqlaymiz. Frappe buni allaqachon biladi — `Jadval Yozuvi.sinflar`
        // har qatorda to'ldirilgan (oddiy darsda o'z sinfi, blok darsida
        // barcha a'zo sinflar).
        //
        // Format: |sinf|sinf| — boshida va oxirida ajratgich BOR, chunki
        // ajratgichsiz `LIKE '%1 A(full)%'` «11 A(full)» ni ham ushlaydi
        // (sinovda 1A ga 100 dars chiqqan).
        //
        // Ustun BO'SH qoladi — keyingi push to'ldiradi. Shu sababli
        // `for_group()` eski `groupkey` tengligini ham saqlab turadi:
        // migratsiya bilan push orasida jadval ishlashdan to'xtamasin.
        $table = new xmldb_table('local_targetzenit_timetable');
        $field = new xmldb_field('memberclasses', XMLDB_TYPE_CHAR, '1000',
            null, null, null, null, 'courseidnumber');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111020, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111030) {

        // ============================== SHARH 5 KATEGORIYAGA O'TKAZILDI
        // Foydalanuvchi talabi 2026-11-10: har o'qituvchi har o'quvchiga
        // BESH kategoriya bo'yicha yozadi (akademik bilim, darsdagi faollik,
        // ijtimoiy-emotsional ko'nikmalar, mas'uliyat va mustaqillik,
        // tanqidiy fikrlash va ijodkorlik).
        //
        // MODEL: har kategoriya — ALOHIDA comment (matn baribir Moodle'ning
        // `{comments}` jadvalida), `kategoriya` ustuni esa qaysi biri
        // ekanini aytadi. Bitta saqlash = bitta `batch` (besh qator shu
        // kalitni bo'lishadi), shunda «bir martalik sharh» butun bo'lib
        // ko'rinadi.
        //
        // NEGA JSON EMAS: matnni bitta katakka JSON qilib solsak, Moodle
        // comment quyi tizimining qidiruvi, hodisalari va tozalashi
        // yo'qoladi — modulning butun asosi shunda edi.
        //
        // ESKI YOZUVLAR SAQLANADI: `kategoriya` standart qiymati `umumiy`,
        // ya'ni 2026-11-10 dan oldin yozilgan erkin sharhlar «Umumiy»
        // yorlig'i ostida ko'rinishda qoladi (o'chirilmaydi, ko'chirilmaydi).
        $table = new xmldb_table('local_targetzenit_sharh');

        $field = new xmldb_field('kategoriya', XMLDB_TYPE_CHAR, '20', null,
            XMLDB_NOTNULL, null, 'umumiy', 'authorid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('batch', XMLDB_TYPE_CHAR, '32', null,
            null, null, null, 'kategoriya');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('batch', XMLDB_INDEX_NOTUNIQUE, ['batch']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026111030, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111110) {

        // ===================== AUDIO: HAQIQIY OVOZ UZUNLIGI
        //
        // 2026-11-11 da ma'lum bo'ldi: yozuv oynasi fonga o'tganda Chrome uni
        // muzlatadi, MediaRecorder bo'lak bermay qo'yadi, lekin brauzer soati
        // yuraveradi. Natijada 3 daqiqalik ovoz bazaga "33 daqiqa" bo'lib
        // tushdi va AI jim joylarga dars matnini O'YLAB TOPDI.
        //
        // `audiblesec` — faylda HAQIQATAN bor ovoz (dekodlangan PCM hajmidan
        // yoki bo'laklar sonidan). `wallsec` — tugma bosilgan turgan vaqt.
        // Ikkisi keskin farq qilsa yozuv kesilgan: tahlilga berilmaydi.
        $table = new xmldb_table('local_targetzenit_audio');

        $field = new xmldb_field('audiblesec', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('wallsec', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111110, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111120) {

        // ===================== AUDIO QORA QUTISI
        //
        // Yozuv nega jim qolganini KEYIN aniqlash uchun brauzer hodisalarini
        // saqlaymiz: oyna yashirilgani, internet uzilgani, mikrofon o'chgani,
        // qorovul yozuvni tiklagani. 2026-11-11 dagi tekshiruvda bu jurnal
        // bo'lmagani uchun sababni nginx jurnali va fayl ichidagi vaqt
        // belgilaridan tiklashga to'g'ri keldi.
        $table = new xmldb_table('local_targetzenit_audio');
        $field = new xmldb_field('diag', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111120, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111240) {

        // ===================== USTUNLARNI YARASHTIRISH (zarur tuzatish)
        //
        // NEGA BU QADAM BOR — 2026-11-11 da qoqildik:
        // `009f0ac` commitida `version.php` 2026111140 deb yozilgan edi, lekin
        // `db/upgrade.php` da o'sha raqamdagi qadam YO'Q edi. Moodle qadamlarni
        // 2026111120 gacha bajardi va BAZADAGI VERSIYANI 2026111140 ga
        // ko'tardi — ya'ni raqam "yoqib yuborildi". Natijada `materialdesc`
        // ustuni yaratilmadi va `if ($oldversion < 2026111140)` sharti endi
        // HECH QACHON bajarilmaydi: ustun abadiy yo'q bo'lib qolardi.
        //
        // SABOQ: `version.php` dagi raqam har doim `upgrade.php` dagi eng
        // katta savepointga TENG bo'lishi kerak. Oshib ketsa — oradagi
        // qadamlar jim o'tkazib yuboriladi.
        //
        // Shuning uchun bu qadam oxirgi vaqtda qo'shilgan HAMMA ustunni
        // qayta tekshiradi: `field_exists` tufayli borini qaytadan
        // yaratmaydi, yo'g'ini qo'shadi. Takroriy ishlatish xavfsiz.
        $table = new xmldb_table('local_targetzenit_audio');

        $ustunlar = [
            // nomi          turi                       uzunlik  notnull  default
            ['sessionid',    XMLDB_TYPE_CHAR,           '32',    false,   null],
            ['segments',     XMLDB_TYPE_INTEGER,        '4',     true,    '0'],
            ['warning',      XMLDB_TYPE_CHAR,           '255',   false,   null],
            ['audiblesec',   XMLDB_TYPE_INTEGER,        '10',    true,    '0'],
            ['wallsec',      XMLDB_TYPE_INTEGER,        '10',    true,    '0'],
            ['diag',         XMLDB_TYPE_TEXT,           null,    false,   null],
            ['materialdesc', XMLDB_TYPE_TEXT,           null,    false,   null],
        ];

        foreach ($ustunlar as list($nom, $turi, $uzunlik, $notnull, $default)) {
            $field = new xmldb_field($nom, $turi, $uzunlik, null,
                $notnull ? XMLDB_NOTNULL : null, null, $default);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                mtrace("  local_targetzenit: ustun qo'shildi — {$nom}");
            }
        }

        upgrade_plugin_savepoint(true, 2026111240, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111260) {

        // ============ YADRO FUNKSIYALARINI FRAPPE SERVISIGA BIRIKTIRISH
        //
        // `servis::YADRO` ro'yxatiga `core_course_delete_courses` va
        // `core_enrol_get_enrolled_users` qo'shildi (Frappe'dan kursni
        // o'chirish va yozilishni tekshirish uchun). Biriktirish
        // `servis::sinxronla()` da bo'ladi, lekin u yuqorida FAQAT
        // `$oldversion < 2026110860` blokida chaqirilgan — ya'ni allaqachon
        // yangilangan saytda qayta ishlamaydi. Shuning uchun ro'yxat
        // o'zgarganda shunday blok qo'shish kerak.
        //
        // TRY/CATCH SHART: web-servis biriktirish — qulaylik, u butun
        // migratsiyani yiqitmasligi kerak (2026-11-08 tajribasi).
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026111260, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111310) {

        // ============== SHARHNI TAHRIRLASH (foydalanuvchi talabi 2026-11-13)
        // «barcha o'qituvchilarga eddit qilishni ochib qo'yish kerak, ular
        // yozganlarini taxrirlay olishlari kerak».
        //
        // Tahrir IZSIZ bo'lmasligi kerak: ota-ona bir matnni ko'rgan, keyin u
        // o'zgargan bo'lishi mumkin. Shuning uchun `timemodified` qo'shiladi
        // va ko'rinishda «tahrirlangan» yozuvi chiqadi.
        $table = new xmldb_table('local_targetzenit_sharh');
        $field = new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'timecreated');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111310, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111610) {

        // ===================== TAHLIL TILI
        //
        // Tahlil matni O'QITUVCHINING Moodle interfeys tilida yoziladi
        // (2026-11-16 talabi): ingliz tilida ishlatsa inglizcha, rus tilida
        // ruscha, o'zbekcha bo'lsa o'zbekcha. Qaysi tilda yozilgani shu
        // ustunda qoladi — boshqa tilda ishlaydigan odam "nega matn o'zbekcha?"
        // deb hayron bo'lmasligi uchun UI kichik izoh chiqaradi.
        //
        // DIQQAT (o'z xatomdan saboq, 2026-11-16): bu blok fayl OXIRIGA
        // qo'yilgan va raqami eng katta. Moodle qadamlarni FAYL TARTIBIDA
        // yuradi — oldinga qo'yilsa keyingi bloklar (2026111260, 2026111310)
        // abadiy o'tkazib yuborilardi.
        $table = new xmldb_table('local_targetzenit_audio');
        foreach ([
            // Tahlil matni qaysi tilda yozilgani
            ['analysislang', XMLDB_TYPE_CHAR, '10'],
            // Boshqa tillardagi MATN nusxasi (ball/metrika tarjima qilinmaydi)
            ['analysis_i18n', XMLDB_TYPE_TEXT, null],
        ] as list($nom, $turi, $uzunlik)) {
            $field = new xmldb_field($nom, $turi, $uzunlik, null, null, null, null);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026111610, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111710) {

        // ============== KOKPIT TO'LIQ (portal 2-bosqichi, 2026-11-17)
        //
        // (1) `_record` ga UV tekshiruvi: o'tgan darsda berilgan uy vazifa
        //     bajarildimi (bajardi|qisman|bajarmadi), UV bahosi (kunlik
        //     bahodan ALOHIDA — nizomda ishtirok 6 + uy vazifa 4) va
        //     kechikish daqiqasi (ISH_STOLI arxitekturasining tasdiqlangan,
        //     ammo shu paytgacha qurilmagan qarorlari).
        $table = new xmldb_table('local_targetzenit_record');
        foreach ([
            ['hwstatus', XMLDB_TYPE_CHAR, '10', 'comment'],
            ['hwgrade', XMLDB_TYPE_INTEGER, '3', 'hwstatus'],
            ['latemin', XMLDB_TYPE_INTEGER, '4', 'hwgrade'],
        ] as list($nom, $turi, $uzunlik, $oldingi)) {
            $field = new xmldb_field($nom, $turi, $uzunlik, null, null, null, null, $oldingi);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // (2) `_lessonres` — dars resurslari: o'quvchiga ko'rinadigan
        //     slayd/video/havola. Doska materiali (lessonboard, 1 fayl, AI
        //     dalili) BUNDAN ALOHIDA qoladi — ikkisi boshqa savolga javob
        //     beradi: material = "AI nimani ko'rsin", resurs = "o'quvchi
        //     uyda nimani ochsin".
        $table = new xmldb_table('local_targetzenit_lessonres');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('turi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'fayl');
            $table->add_field('url', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
            $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('tartib', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('koringan', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('lessonid', XMLDB_KEY_FOREIGN, ['lessonid'],
                'local_targetzenit_lesson', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('lesson_tartib', XMLDB_INDEX_NOTUNIQUE, ['lessonid', 'tartib']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026111710, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111840) {
        // (bo'sh qadam) Bu yerda Dashboard bandini yashirish bor edi —
        // qaror BEKOR qilindi (2026-11-18, foydalanuvchi): alohida «Ish
        // stoli» sahifasi o'chirildi, yagona dashboard — Moodle'niki.
        // Qadam raqami tarix uchun qoladi (raqamlar orqaga qaytmaydi).
        upgrade_plugin_savepoint(true, 2026111840, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111850) {

        // ============== DASHBOARD'NI MENYUGA QAYTARISH
        //
        // 2026111840 qadami lokalda allaqachon bajarilgan bo'lishi mumkin
        // (myhome yashirilgan) — bu qadam uni ORQAGA qaytaradi: «Ish stoli»
        // sahifasi o'chirildi, Moodle'ning o'z Dashboard'i yagona bosh ekran.
        $bor = (string) get_config('core', 'hiddenprimarynavigationitems');
        $royxat = array_filter(array_map('trim', explode(',', $bor)));
        $yangi = array_values(array_filter($royxat,
            static fn($x) => $x !== 'myhome'));
        if ($yangi !== $royxat) {
            set_config('hiddenprimarynavigationitems', implode(',', $yangi));
        }

        upgrade_plugin_savepoint(true, 2026111850, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111910) {

        // ============== O'QITUVCHI IZOHI AI TAHLILGA (2026-11-18 talabi)
        // O'qituvchi dars haqida kontekst yozadi ("amaliy dars — men kamroq
        // gapiraman, o'quvchilar daftarda masala ishlaydi") va AI tahlil shu
        // formatga moslashadi — aks holda kam gapirgan o'qituvchi "tushuntirish
        // yo'q" deb NOHAQ past baho olardi (doska materiali bilan bir xil dard).
        $table = new xmldb_table('local_targetzenit_lesson');
        $field = new xmldb_field('ainote', XMLDB_TYPE_TEXT, null, null, null, null,
            null, 'homework');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111910, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111950) {

        // ============== E'LONLAR MODULI (portal 5-bosqichi, 2026-11-19)
        // O'qituvchi o'z guruhiga, rahbariyat butun maktabga e'lon yozadi;
        // o'quvchi (ota-ona) ko'radi, o'qilganlik kuzatiladi, push ketadi.
        $table = new xmldb_table('local_targetzenit_elon');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('muallifuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('scope', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'guruh');
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('turi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'oddiy');
            $table->add_field('sarlavha', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('matn', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('sana', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('vaqt', XMLDB_TYPE_CHAR, '5', null, null, null, null);
            $table->add_field('xona', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('holat', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'chiqdi');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('muallifuserid', XMLDB_KEY_FOREIGN, ['muallifuserid'], 'user', ['id']);
            $table->add_index('scope_course', XMLDB_INDEX_NOTUNIQUE, ['scope', 'courseid']);
            $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_targetzenit_elon_seen');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('elonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('seenat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('elonid', XMLDB_KEY_FOREIGN, ['elonid'],
                'local_targetzenit_elon', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('elon_user', XMLDB_INDEX_UNIQUE, ['elonid', 'userid']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026111950, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111960) {

        // ============== MULOQOT (chat) MODULI (portal 5-bosqichi, 2026-11-19)
        // Guruh chat siyosati — Moodle message conversations ustida. Xabarlar
        // YADRODA; bu jadval faqat boshqaruv (egasi, biriktirilgan guruh,
        // yozish siyosati, ko'rinish).
        $table = new xmldb_table('local_targetzenit_chat');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('conversationid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('egauserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('turi', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, 'erkin');
            $table->add_field('yozish', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'hamma');
            $table->add_field('korinish', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'azolar');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('egauserid', XMLDB_KEY_FOREIGN, ['egauserid'], 'user', ['id']);
            $table->add_index('conversationid', XMLDB_INDEX_UNIQUE, ['conversationid']);
            $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026111960, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111964) {

        // ============== O'QITUVCHILARGA XABAR YUBORISH HUQUQI (2026-11-19)
        // Muloqotda shaxsiy (1:1) xabar yuborish Moodle maxfiylik sozlamasiga
        // taqaladi: qabul qiluvchi «faqat kontaktlar» bo'lsa yoki umumiy kursda
        // bo'lmasa, yadro «cannot send a message» xatosini tashlaydi. Yadroning
        // o'zi buning uchun `moodle/site:messageanyuser` ruxsatini nazarda
        // tutgan (can_contact_user izohi: «teachers message students regardless
        // of message settings»). Shu ruxsatni portal o'qituvchi rollariga
        // (local/targetzenit:teach bor rollarga) tizim kontekstida beramiz.
        $syscontext = context_system::instance();
        $roleids = $DB->get_fieldset_select('role_capabilities', 'DISTINCT roleid',
            'capability = :cap AND permission = :perm',
            ['cap' => 'local/targetzenit:teach', 'perm' => CAP_ALLOW]);
        foreach ($roleids as $rid) {
            assign_capability('moodle/site:messageanyuser', CAP_ALLOW, (int) $rid,
                $syscontext->id, true);
        }
        $syscontext->mark_dirty();

        upgrade_plugin_savepoint(true, 2026111964, 'local', 'targetzenit');
    }

    if ($oldversion < 2026111970) {

        // ============== UCHRASHUV (meeting) — chat ipiga bog'langan (2026-11-19)
        $table = new xmldb_table('local_targetzenit_uchrashuv');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('conversationid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('taklifuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('joy', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('izoh', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'kutilmoqda');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('conversationid', XMLDB_INDEX_NOTUNIQUE, ['conversationid']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026111970, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112050) {

        // ============== IMTIHON ↔ NIZOM bog'lanishi (2026-11-21)
        $table = new xmldb_table('local_targetzenit_imtihon');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('moduli', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sittingid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('egauserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('cmid', XMLDB_INDEX_UNIQUE, ['cmid']);
            $table->add_index('examid', XMLDB_INDEX_NOTUNIQUE, ['examid']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026112050, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112110) {

        // ============== PSIXOLOG MODULI (2026-11-21) — PSIXOLOG_ARXITEKTURA.md
        // Suhbat/case MATNLARI shu jadvallarda — faqat `psixolog` ruxsati
        // o'qiydi (maxfiylik qarori). Ta'riflar INLINE (install.xml upgrade'da
        // YUKLANMAYDI — 5-tuzoq).

        // O'quvchi/xodim muammosi (ish varaqasi).
        $table = new xmldb_table('local_targetzenit_psix_case');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('persontype', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'student');
            $table->add_field('psixologid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('sarlavha', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tavsif', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('manba', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'kuzatuv');
            $table->add_field('muhimlik', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'orta');
            $table->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'ochiq');
            $table->add_field('xulosa', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('yopilganvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $table->add_index('holat', XMLDB_INDEX_NOTUNIQUE, ['holat']);
            $table->add_index('psixologid', XMLDB_INDEX_NOTUNIQUE, ['psixologid']);
            $dbman->create_table($table);
        }

        // Individual suhbat qaydi (case'ga bog'lanishi ixtiyoriy, caseid=0 erkin).
        $table = new xmldb_table('local_targetzenit_psix_suhbat');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('persontype', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'student');
            $table->add_field('caseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('psixologid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('sana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('turi', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'individual');
            $table->add_field('matn', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('tavsiya', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $table->add_index('caseid', XMLDB_INDEX_NOTUNIQUE, ['caseid']);
            $table->add_index('sana', XMLDB_INDEX_NOTUNIQUE, ['sana']);
            $dbman->create_table($table);
        }

        // `servis::YADRO` ga psixologiya sinxoni funksiyalari qo'shildi
        // (core_group_*, core_course_get_courses_by_field) — biriktirish
        // FAQAT shunday blokda ishlaydi (2026111260 izohiga qarang).
        // TRY/CATCH SHART: qulaylik majburiy ishni (jadval) to'smasin.
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026112110, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112120) {

        // ============== TASHQI (QOG'OZ) TEST NATIJALARI (2026-11-21)
        // Psixolog testni Moodle'dan TASHQARIDA (qog'ozda) o'tkazgan bo'lsa,
        // natijani panelda o'quvchima-o'quvchi kiritadi. Moodle quiz/feedback
        // natijalari esa yadroda — bu jadvallar FAQAT tashqi testlar uchun.
        // Maxfiylik suhbat/case bilan bir xil: faqat `psixolog` ruxsati.

        // Testning o'zi (metodika, sana).
        $table = new xmldb_table('local_targetzenit_psix_test');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('nomi', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('izoh', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('psixologid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('sana', XMLDB_INDEX_NOTUNIQUE, ['sana']);
            $dbman->create_table($table);
        }

        // Har o'quvchining natijasi: ball/daraja erkin matn (psixologik
        // metodikalarda «yuqori xavotir» kabi daraja ham bo'ladi) + izoh.
        $table = new xmldb_table('local_targetzenit_psix_natija');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('testid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('ball', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('izoh', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('psixologid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('test_user', XMLDB_INDEX_UNIQUE, ['testid', 'userid']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026112120, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112140) {

        // ====== PSIXOLOG O'ZGARISHLARINI QAYTARISH (2026-11-23)
        // Avval (2026112130) psixolog roliga berilgan o'qituvchidek ruxsatlar
        // OLIB TASHLANADI — foydalanuvchi qarori: psixolog alohida kengaytmasiz,
        // asl holicha qoladi. Granted bo'lmagan bo'lsa — no-op (xavfsiz).
        $rol = $DB->get_record('role', ['shortname' => 'tzpsixolog']);
        if ($rol) {
            $syscontext = context_system::instance();
            foreach (['local/targetzenit:viewteachers', 'local/targetzenit:viewanalysis',
                      'local/targetzenit:manageexams', 'local/targetzenit:viewexamresults'] as $cap) {
                unassign_capability($cap, (int) $rol->id, $syscontext->id);
            }
            $syscontext->mark_dirty();
        }

        upgrade_plugin_savepoint(true, 2026112140, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112150) {

        // ====== SUSPEND QILINGAN O'QUVCHILAR O'QITUVCHIGA KO'RINMASIN (2026-11-23)
        // Guruhdan chiqqan o'quvchi sinxronda suspend qilinadi (baholari qoladi),
        // lekin Participants/gradebook ro'yxatlarida o'qituvchiga ko'rinib turardi
        // (masalan 6-7 ENGLISH Middle: 18 faol + 18 suspend = 36). Foydalanuvchi
        // qarori: ma'lumot saqlansin, o'qituvchi ro'yxatida ko'rinmasin.
        // Yechim: o'qituvchi rollaridan moodle/course:viewsuspendedusers olinadi —
        // standart sahifalar shunda faqat faollarni ko'rsatadi. Manager/admin
        // ko'raveradi. Plagin sahifalari lesson::students() da filtrlanadi.
        $syscontext = context_system::instance();
        foreach (['editingteacher', 'teacher'] as $shortname) {
            $rol = $DB->get_record('role', ['shortname' => $shortname]);
            if ($rol) {
                unassign_capability('moodle/course:viewsuspendedusers',
                    (int) $rol->id, $syscontext->id);
            }
        }
        $syscontext->mark_dirty();

        upgrade_plugin_savepoint(true, 2026112150, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112610) {

        // ====== MUROJAAT IKKI TOMONLAMA YOZISH (2026-11-26 qarori)
        // CEO/Direktor qarorni Frappe panelida ham, Moodle'da ham yoza oladi,
        // izohlar ikki tomonlama sinxron bo'ladi. Buning uchun:
        //   * murojaat.qarorkimname — qaror beruvchining ismi MATN ko'rinishida:
        //     Frappe'dan kelgan qarorda Moodle useri bo'lmasligi mumkin
        //     (userid=0), Frappe esa pull'da aynan shu ismni oladi va shu
        //     maydon to'la-to'kisligi "qaror Moodle'ga yetib bordi" belgisi;
        //   * izoh.muallif — Frappe'dan kelgan izoh muallifining ismi
        //     (userid topilmaganda shu ko'rsatiladi);
        //   * izoh.frappeid — Frappe child-row nomi: dublikat/loop to'sig'i.
        //     Bo'sh frappeid = izoh Moodle'da tug'ilgan (Frappe'ga qaytariladi).
        $t = new xmldb_table('local_targetzenit_murojaat');
        $f = new xmldb_field('qarorkimname', XMLDB_TYPE_CHAR, '255', null,
            null, null, null, 'qarorkim');
        if ($dbman->table_exists($t) && !$dbman->field_exists($t, $f)) {
            $dbman->add_field($t, $f);
        }

        $t = new xmldb_table('local_targetzenit_murojaat_izoh');
        if ($dbman->table_exists($t)) {
            $f = new xmldb_field('muallif', XMLDB_TYPE_CHAR, '255', null,
                null, null, null, 'timecreated');
            if (!$dbman->field_exists($t, $f)) {
                $dbman->add_field($t, $f);
            }
            $f = new xmldb_field('frappeid', XMLDB_TYPE_CHAR, '140', null,
                null, null, null, 'muallif');
            if (!$dbman->field_exists($t, $f)) {
                $dbman->add_field($t, $f);
            }
            $i = new xmldb_index('murojaat_frappeid', XMLDB_INDEX_NOTUNIQUE,
                ['murojaatid', 'frappeid']);
            if (!$dbman->index_exists($t, $i)) {
                $dbman->add_index($t, $i);
            }
        }

        upgrade_plugin_savepoint(true, 2026112610, 'local', 'targetzenit');
    }

    if ($oldversion < 2026112810) {

        // ====== TURNIKET KIRDI-CHIQDI (2026-11-28)
        // Frappe webhook har hodisani push_checkin orqali uzatadi; bu jadval
        // tarix nusxasi + bildirishnoma dublikat eshigi (checkinid unique).
        $t = new xmldb_table('local_targetzenit_checkin');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('checkinid', XMLDB_TYPE_CHAR, '140', null, XMLDB_NOTNULL, null, null);
        $t->add_field('useridnumber', XMLDB_TYPE_CHAR, '140', null, XMLDB_NOTNULL, null, null);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('yonalish', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'otdi');
        $t->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('terminal', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('checkinid', XMLDB_INDEX_UNIQUE, ['checkinid']);
        $t->add_index('user_vaqt', XMLDB_INDEX_NOTUNIQUE, ['userid', 'vaqt']);
        $t->add_index('vaqt', XMLDB_INDEX_NOTUNIQUE, ['vaqt']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        // Yangi push_checkin funksiyasini Frappe servisiga biriktirish —
        // aks holda Frappe «accessexception» oladi (servis.php ga qarang).
        // TRY/CATCH SHART: qulaylik qadami majburiy ishni (jadval) to'smasin.
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026112810, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120100) {

        // --- AI RETRY NAZORATI (2026-12-01, 26$ kredit hodisasi) ---
        //
        // Ildiz sabab: jim/buzuq dars "tahlil qilinmagan" hisoblanib, har
        // soat QAYTADAN pullik transkripsiya qilinardi (bo'lak natijalari
        // keshlanmaydi). 23-30 noyabrda shu tsikl 26$ kreditning katta
        // qismini yegan. Endi:
        //   airetries — avto urinishlar soni (chegara: aimaxretries, 3);
        //   aifinal   — 1 = avto-tahlil DOIMIY to'xtatilgan (jim dars yoki
        //               chegara tugagan); faqat sayt ma'muri qo'lda ochadi.
        $table = new xmldb_table('local_targetzenit_audio');
        $field = new xmldb_field('airetries', XMLDB_TYPE_INTEGER, '5', null,
            XMLDB_NOTNULL, null, '0', 'aierror');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('aifinal', XMLDB_TYPE_INTEGER, '2', null,
            XMLDB_NOTNULL, null, '0', 'airetries');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // MA'LUMOT TA'MIRI:
        // 1) Hodisa kunida qo'lda `failed` + 'JIM-ARXIV' deb muzlatilgan
        //    yozuvlar yangi semantikaga o'tadi: status qaytadi, avto-tahlil
        //    yopiq qoladi (admin tugmasi yana ko'rinadi).
        $DB->execute("UPDATE {local_targetzenit_audio}
                         SET status = 'ready', aifinal = 1
                       WHERE status = 'failed' AND aierror LIKE 'JIM-ARXIV%'");
        // 2) 2026-11-28 dan OLDIN yaratilib hanuz tahlilsiz qolgan navbat —
        //    kredit tirik paytida ham kunlab natija bermagan jim/buzuq
        //    yozuvlar. Ularni yopamiz, aks holda kredit to'ldirilgach tsikl
        //    yana boshlanadi. (1795806000 = 2026-11-28 00:00 Asia/Tashkent)
        $DB->execute("UPDATE {local_targetzenit_audio}
                         SET aifinal = 1
                       WHERE status = 'ready' AND (analysis IS NULL OR analysis = '')
                         AND filesize > 0 AND timecreated < 1795806000");

        upgrade_plugin_savepoint(true, 2026120100, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120110) {

        // --- AI TOKEN SARFI JURNALI (2026-12-01) ---
        // Har muvaffaqiyatli Gemini so'rovi bitta qator: qaysi dars, nima
        // maqsadda, qancha kirish/chiqish/fikrlash tokeni. 26$ hodisasidan
        // keyin sarf endi taxmin emas, o'lchanadigan bo'ldi. Hisobot:
        // aisarf.php (faqat sayt ma'muri).
        $t = new xmldb_table('local_targetzenit_aiusage');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $t->add_field('maqsad', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'boshqa');
        $t->add_field('model', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $t->add_field('audiosec', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('intokens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('outtokens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('thinktokens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('totaltokens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $t->add_index('lessonid', XMLDB_INDEX_NOTUNIQUE, ['lessonid']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        upgrade_plugin_savepoint(true, 2026120110, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120112) {

        // --- SARF JURNALI TA'MIRI (2026-12-01 kechqurun) ---
        //
        // 0.77.1 parseri interactions API'ning kalitlarini (total_input_tokens,
        // total_output_tokens, total_thought_tokens) tanimay, faqat jami
        // tokenni yozgan — kirish/chiqish 0 qolib, taxminiy narx $0 chiqardi.
        // Parser tuzatildi; shu paytgacha yozilgan qatorlar esa TAXMINIY
        // taqsimlanadi (narx ustuni ishlashi uchun yetarli aniqlik):
        //   transcribe — kirish ≈ audio soniyasi x 32 + prompt (~300);
        //   analyse    — kirish ≈ 65% (katta prompt + transkript);
        //   boshqalar  — kirish ≈ 80% (rasm/matn, javob qisqa).
        // Qolgani chiqishga yoziladi (fikrlash bilan birga chiqish narxida
        // billing bo'lgani uchun ajratish shart emas).
        $sh = "intokens = 0 AND outtokens = 0 AND thinktokens = 0 AND totaltokens > 0";
        $DB->execute("UPDATE {local_targetzenit_aiusage}
                         SET intokens = LEAST(totaltokens, audiosec * 32 + 300),
                             outtokens = GREATEST(totaltokens - (audiosec * 32 + 300), 0)
                       WHERE maqsad = 'transcribe' AND {$sh}");
        $DB->execute("UPDATE {local_targetzenit_aiusage}
                         SET intokens = FLOOR(totaltokens * 0.65),
                             outtokens = totaltokens - FLOOR(totaltokens * 0.65)
                       WHERE maqsad = 'analyse' AND {$sh}");
        $DB->execute("UPDATE {local_targetzenit_aiusage}
                         SET intokens = FLOOR(totaltokens * 0.80),
                             outtokens = totaltokens - FLOOR(totaltokens * 0.80)
                       WHERE maqsad NOT IN ('transcribe', 'analyse') AND {$sh}");

        upgrade_plugin_savepoint(true, 2026120112, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120200) {

        // --- LAVOZIMDAN TIZIM ROLLARI (2026-12-02) ---
        // Yangi `local_targetzenit_push_roles` funksiyasi (db/services.php)
        // Frappe servisiga biriktiriladi — aks holda Frappe birinchi
        // chaqiruvda «accessexception» oladi. Jadval/ustun o'zgarishi yo'q.
        //
        // TRY/CATCH SHART: web-servis biriktirish — qulaylik, u butun
        // migratsiyani yiqitmasligi kerak (2026-11-08 tajribasi).
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026120200, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120800) {

        // --- ZAM DIREKTOR ROLI + HODISA BILDIRISHNOMALARI (2026-12-08) ---
        // `tzzam` — direktor bilan bir xil huquqlar, lekin alohida rol:
        // bildirishnomalar (xodim turniketi, murojaat) aynan zamga boradi.
        // Lavozimdan beriladi (rollar::BOSHQARILADIGAN, Frappe «Lavozim →
        // Moodle rol» jadvali). Yangi provider'lar (db/messages.php) shu
        // upgrade'da Moodle tomonidan o'zi ro'yxatga olinadi.
        try {
            \local_targetzenit\bildirishnoma_rol::zam_yarat();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: tzzam roli yaratilmadi — ' . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026120800, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120810) {

        // --- KTP ENDI O'QITUVCHINING O'ZI KIRITADI (2026-12-08) ---
        // KTP_OQITUVCHI_ARXITEKTURA.md: Frappe reja yubormaydi (push_mavzular
        // o'chirildi), yagona kirish eshigi — reja.php. Eski Frappe-davri
        // qatorlari O'CHIRILMAYDI: biriktirilgan mavzular ishlayveradi,
        // o'qituvchi o'z juftligini saqlagan zahoti egalik unga o'tadi.

        // Kim kiritganining izi (audit): 0 = eski Frappe qatori.
        $table = new xmldb_table('local_targetzenit_mavzu');
        $field = new xmldb_field('muallifid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'frappereja');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Kokpit darsni ochganda rejadagi mavzu faktga AVTO yoziladi —
        // bu bayroq «o'qituvchi o'zi yozdi»dan farqlash uchun (direktor
        // panelidagi hastopic signali ma'nosini yo'qotmasin).
        $table = new xmldb_table('local_targetzenit_lesson');
        $field = new xmldb_field('topicauto', XMLDB_TYPE_INTEGER, '1', null,
            XMLDB_NOTNULL, null, '0', 'topic');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // push_mavzular funksiyasi db/services.php dan olib tashlandi —
        // yadro uni ro'yxatdan o'zi o'chiradi, biz esa qolgan funksiyalar
        // servisga biriktirilganini yangilab qo'yamiz.
        //
        // TRY/CATCH SHART: web-servis biriktirish — qulaylik, u butun
        // migratsiyani yiqitmasligi kerak (2026-11-08 tajribasi).
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026120810, 'local', 'targetzenit');
    }

    if ($oldversion < 2026120910) {

        // ====== YO'QLAMA SABAB QAYDLARI + DIREKTOR TURNIKET TAHLILI (2026-12-09)
        // Frappe «Davomat Sabab» nusxasi — push_sabab kun bo'yicha to'liq
        // almashtiradi; turniket_tahlil.php shu jadval + checkin'dan o'qiydi.
        $t = new xmldb_table('local_targetzenit_sabab');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('useridnumber', XMLDB_TYPE_CHAR, '140', null, XMLDB_NOTNULL, null, null);
        $t->add_field('sana', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('sabab', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $t->add_field('tushuntirish', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('sana_user', XMLDB_INDEX_UNIQUE, ['sana', 'useridnumber']);
        $t->add_index('useridnumber', XMLDB_INDEX_NOTUNIQUE, ['useridnumber']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        // push_sabab funksiyasini Frappe servisiga biriktirish.
        // TRY/CATCH SHART: qulaylik qadami migratsiyani yiqitmasin.
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: web-servis sinxroni o\'tmadi — '
                . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026120910, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121100) {

        // ====== TUTOR ISH JOYI (2026-12-11): kunlik yo'qlama + kunlik hisobot
        // + ota-ona aloqa jurnali (tutor.php). Suhbat jurnali keyinchalik ichki
        // CRM case qadamiga ulanadi (ICHKI_CRM_ARXITEKTURA.md bilan mos).
        foreach (local_targetzenit_tutorish_jadvallar() as $nom) {
            $t = local_targetzenit_tutorish_jadval($nom);
            if (!$dbman->table_exists($t)) {
                $dbman->create_table($t);
            }
        }

        upgrade_plugin_savepoint(true, 2026121100, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121110) {

        // ====== ICHKI CRM: TOPSHIRIQ (ISH YUKLASH) TIZIMI (2026-12-10)
        // Beruvchi → ijrochi(lar): buyruq/so'rov, muddat, fayl almashinuv,
        // o'zgartirilmas xronologiya — ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md.
        foreach (local_targetzenit_ishcrm_jadvallar() as $nom) {
            $t = local_targetzenit_ishcrm_jadval($nom);
            if (!$dbman->table_exists($t)) {
                $dbman->create_table($t);
            }
        }

        upgrade_plugin_savepoint(true, 2026121110, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121120) {

        // ====== O'QUVCHI TO'LOV HISOBOTI (2026-12-10, ota-ona talabi)
        // Frappe qarzdorlik panelidagi PDF hisobotni TAYYOR holda yuboradi
        // (push_tolov WS) — portalning «To'lovlar» bo'limi va PDF yuklash.
        // Jadval ta'rifi INLINE (install.xml upgrade'da YUKLANMAYDI — 5-tuzoq).
        $t = new xmldb_table('local_targetzenit_tolov');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('useridnumber', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('html', XMLDB_TYPE_TEXT);
        $t->add_field('hash', XMLDB_TYPE_CHAR, '40');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('useridnumber', XMLDB_INDEX_UNIQUE, ['useridnumber']);
        $t->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        upgrade_plugin_savepoint(true, 2026121120, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121130) {

        // ====== ICHKI CRM: DAVRIY MAJBURIYATLAR (2026-12-10)
        // Kunlik/haftalik hisobotlar: tizim o'zi ish ochadi va avto-tekshiradi
        // (tutor yo'qlamasi, psixolog kunligi) — 9-bo'lim. Jadval ta'rifi
        // INLINE (install.xml upgrade'da yuklanmaydi).
        $t = new xmldb_table('local_targetzenit_majburiyat');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('nom', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $t->add_field('kimgaturi', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'rol');
        $t->add_field('kimga', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $t->add_field('qabul', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $t->add_field('davr', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'har_ish_kuni');
        $t->add_field('davrkun', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('muddatsoat', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, '18:00');
        $t->add_field('tekshiruv', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'qolda');
        $t->add_field('avtokod', XMLDB_TYPE_CHAR, '32', null, null, null, null);
        $t->add_field('faylkerak', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('faol', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('faol', XMLDB_INDEX_NOTUNIQUE, ['faol']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        // Ikki standart majburiyat (tutor yo'qlamasi, psixolog kunligi) —
        // TRY/CATCH SHART: qulaylik qadami migratsiyani yiqitmasin.
        try {
            \local_targetzenit\majburiyat::seed();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: majburiyat seed o\'tmadi — ' . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026121130, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121131) {
        // push_tolov funksiyasini Frappe servisiga biriktirish — yangi WS
        // funksiya har doim sinxronla bilan keladi (2026121120 blokida esdan
        // chiqqan edi, lokal sinov accessexception bilan ushladi).
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            debugging('servis sinxronla: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        upgrade_plugin_savepoint(true, 2026121131, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121140) {

        // ====== ICHKI CRM 3-BOSQICH: XAVOTIR → ISH (case) (2026-12-10)
        // Early alert: xodim o'quvchi haqida xavotir yozadi → kategoriya
        // bo'yicha avto-marshrut (tutor/zavuch/psixolog) → ish (SLA bilan) →
        // insert-only xronologiya → xulosa bilan yopish. ICHKI_CRM_ARXITEKTURA.md.
        foreach (local_targetzenit_xavotir_jadvallar() as $nom) {
            $t = local_targetzenit_xavotir_jadval($nom);
            if (!$dbman->table_exists($t)) {
                $dbman->create_table($t);
            }
        }

        // Standart 7 kategoriya — TRY/CATCH: qulaylik qadami yiqitmasin.
        try {
            \local_targetzenit\xavotir::seed();
        } catch (\Throwable $e) {
            mtrace('  OGOHLANTIRISH: xavotir seed o\'tmadi — ' . $e->getMessage());
        }

        upgrade_plugin_savepoint(true, 2026121140, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121150) {

        // ====== OTA-ONA AKKAUNTLARI (2026-12-10): Guardian ↔ Student
        // bog'lanishlari (push_ota WS) — ota-ona bitta login bilan barcha
        // farzandlarini ko'radi. Jadval ta'rifi INLINE (5-tuzoq).
        $t = new xmldb_table('local_targetzenit_ota');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('otaidnumber', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $t->add_field('farzandidnumber', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $t->add_field('otauserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('farzanduserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('juftlik', XMLDB_INDEX_UNIQUE, ['otaidnumber', 'farzandidnumber']);
        $t->add_index('otauserid', XMLDB_INDEX_NOTUNIQUE, ['otauserid']);
        $t->add_index('farzanduserid', XMLDB_INDEX_NOTUNIQUE, ['farzanduserid']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        // Yangi WS funksiyani Frappe servisiga biriktirish (har doim!).
        try {
            \local_targetzenit\servis::sinxronla();
        } catch (\Throwable $e) {
            debugging('servis sinxronla: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        upgrade_plugin_savepoint(true, 2026121150, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121160) {

        // ====== E'LON v2 (2026-12-11): link + xodim-nishon maydonlari.
        // Fayllar File API'da (filearea='elon') — jadval kerak emas.
        $t = new xmldb_table('local_targetzenit_elon');
        $f = new xmldb_field('link', XMLDB_TYPE_CHAR, '500', null, null, null, null, 'xona');
        if (!$dbman->field_exists($t, $f)) {
            $dbman->add_field($t, $f);
        }
        $f = new xmldb_field('nishon', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'link');
        if (!$dbman->field_exists($t, $f)) {
            $dbman->add_field($t, $f);
        }

        upgrade_plugin_savepoint(true, 2026121160, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121170) {

        // ====== SERVER-TOMON YOZUV QO'RIQCHISI (2026-12-11, dars 497 saboqi).
        // Yozuv oynasi kichraytirilsa brauzer MediaRecorder'ni muzlatadi va
        // bo'lak kelmay qoladi — brauzer ichidagi hech bir qorovul (popup,
        // PiP, opener) ishlamaydi, chunki hammasi o'sha muzlagan oynada. Faqat
        // SERVER buni ko'ra oladi: `warn_stalled` cron 2 daqiqa bo'lak kelmagan
        // recording yozuvni topib o'qituvchiga push yuboradi. `stallwarned` —
        // oxirgi ogohlantirish vaqti (takror spam bo'lmasin).
        $t = new xmldb_table('local_targetzenit_audio');
        $f = new xmldb_field('stallwarned', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'teacherid');
        if (!$dbman->field_exists($t, $f)) {
            $dbman->add_field($t, $f);
        }

        upgrade_plugin_savepoint(true, 2026121170, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121600) {

        // ====== INGLIZ TILI IMTIHONI (IELTS-uslub pleyer, 2026-12-16).
        // Excel shablondan 4 partli imtihon: savollar YADRO quiz'ida,
        // bu jadvalda faqat pleyer konfiguratsiyasi (partlar, reading
        // matni, vidjet turlari). Log — nazorat dalillari (faqat INSERT).
        $t = new xmldb_table('local_targetzenit_enexam');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('egauserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'qoralama');
        $t->add_field('config', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $t->add_field('audiomavjud', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('cmid', XMLDB_INDEX_NOTUNIQUE, ['cmid']);
        $t->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $t->add_index('egauserid', XMLDB_INDEX_NOTUNIQUE, ['egauserid']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        $t = new xmldb_table('local_targetzenit_enexam_log');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('enexamid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('turi', XMLDB_TYPE_CHAR, '24', null, XMLDB_NOTNULL, null, null);
        $t->add_field('info', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $t->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('enexam_vaqt', XMLDB_INDEX_NOTUNIQUE, ['enexamid', 'vaqt']);
        $t->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        upgrade_plugin_savepoint(true, 2026121600, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121700) {

        // ====== DETENTION (2026-12-16): o'quvchini darsdan keyin
        // qoldirish. Intizom chorasi — baho emas, shuning uchun `_record`
        // ichiga qo'shilmadi: o'z hayoti bor (detention kuni, davomati, bekori)
        // va o'quvchining jadvalida alohida satr bo'lib ko'rinadi.
        $t = new xmldb_table('local_targetzenit_detention');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('lessonid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('slotid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('clubcourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('clubname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $t->add_field('sana', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $t->add_field('lessonno', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('masuluserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('boshvaqt', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $t->add_field('tugashvaqt', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $t->add_field('xona', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $t->add_field('sabab', XMLDB_TYPE_CHAR, '24', null, XMLDB_NOTNULL, null, 'boshqa');
        $t->add_field('izoh', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $t->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'belgilandi');
        $t->add_field('bergankim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('belgilagankim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('belgiladivaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('user_sana', XMLDB_INDEX_NOTUNIQUE, ['userid', 'sana']);
        $t->add_index('sana_holat', XMLDB_INDEX_NOTUNIQUE, ['sana', 'holat']);
        $t->add_index('lessonid', XMLDB_INDEX_NOTUNIQUE, ['lessonid']);
        $t->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $t->add_index('masul_sana', XMLDB_INDEX_NOTUNIQUE, ['masuluserid', 'sana']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }

        upgrade_plugin_savepoint(true, 2026121700, 'local', 'targetzenit');
    }

    if ($oldversion < 2026121710) {

        // ====== DETENTION = JADVALDAGI CLUB DARSI (2026-12-17 tuzatish).
        //
        // 2026121700 da detentionning O'Z vaqti/xonasi bor deb o'ylangan edi
        // (sozlamada 16:00–17:00). Bazani tekshirganda aniqlandi: kechki
        // clublar JADVALDA turadi — «EXTRA English 5-6», «EXTRA Math 5-6»
        // (9–10-para, o'qituvchisi biriktirilgan). Endi o'qituvchi SLOT
        // tanlaydi, vaqt/xona/mas'ul o'sha slotdan yozuvga ko'chadi.
        //
        // Jadval 2026121700 da yaratilgan bo'lishi mumkin (prodda shunday) —
        // shuning uchun maydonlar BITTALAB, mavjud bo'lmasa qo'shiladi.
        $t = new xmldb_table('local_targetzenit_detention');
        if ($dbman->table_exists($t)) {
            $yangi = [
                new xmldb_field('slotid', XMLDB_TYPE_INTEGER, '10', null,
                    XMLDB_NOTNULL, null, '0', 'lessonid'),
                new xmldb_field('clubcourseid', XMLDB_TYPE_INTEGER, '10', null,
                    XMLDB_NOTNULL, null, '0', 'slotid'),
                new xmldb_field('clubname', XMLDB_TYPE_CHAR, '255', null,
                    null, null, null, 'clubcourseid'),
                new xmldb_field('lessonno', XMLDB_TYPE_INTEGER, '3', null,
                    XMLDB_NOTNULL, null, '0', 'sana'),
                new xmldb_field('masuluserid', XMLDB_TYPE_INTEGER, '10', null,
                    XMLDB_NOTNULL, null, '0', 'lessonno'),
            ];
            foreach ($yangi as $f) {
                if (!$dbman->field_exists($t, $f)) {
                    $dbman->add_field($t, $f);
                }
            }
            $idx = new xmldb_index('masul_sana', XMLDB_INDEX_NOTUNIQUE,
                ['masuluserid', 'sana']);
            if (!$dbman->index_exists($t, $idx)) {
                $dbman->add_index($t, $idx);
            }
        }

        // Endi keraksiz sozlamalar: vaqt/xona jadvaldan olinadi.
        unset_config('detentionstart', 'local_targetzenit');
        unset_config('detentionend', 'local_targetzenit');
        unset_config('detentionroom', 'local_targetzenit');

        upgrade_plugin_savepoint(true, 2026121710, 'local', 'targetzenit');
    }

    if ($oldversion < 2026122510) {

        // ================= SHARH CHORAKKA BOG'LANADI (talab 2026-12-25)
        // Sharh har chorakda bittadan yoziladi va «1-chorakniki /
        // 2-chorakniki» deb filtrlash kerak. Chorakni SANADAN taxmin qilish
        // XATO: 1-chorak xarakteristikasi odatda 2-chorak boshlangandan
        // KEYIN yoziladi (bazadagi 2026-11-11 yozuvlari — 2-chorak
        // 2026-11-10 da boshlangan edi). Shuning uchun to'plam yozilayotgan
        // paytda tanlangan chorak yorlig'i qatorlarga yoziladi.
        $table = new xmldb_table('local_targetzenit_sharh');
        $field = new xmldb_field('chorak', XMLDB_TYPE_CHAR, '20', null,
            null, null, null, 'batch');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);

            // Mavjud yozuvlarning HAMMASI birinchi raund (2026-11) — ular
            // 1-chorak xarakteristikasi (foydalanuvchi tasdig'i 2026-12-25).
            $DB->set_field('local_targetzenit_sharh', 'chorak', '1-chorak');
        }

        upgrade_plugin_savepoint(true, 2026122510, 'local', 'targetzenit');
    }

    if ($oldversion < 2026122515) {

        // ============== ROL NOMI: «Cambridge Exam Officer» (talab 2026-12-25)
        // Imtihonlarga mas'ul rolning rasmiy nomi — saytda hamma joyda shu
        // ko'rinadi. Shortname (tzkoordinator) ATAYLAB o'zgarmaydi: unga kod,
        // Frappe lavozim-xaritasi va rol biriktirmalari bog'langan.
        $rol = $DB->get_record('role', ['shortname' => 'tzkoordinator']);
        if ($rol && $rol->name !== 'Cambridge Exam Officer') {
            $DB->set_field('role', 'name', 'Cambridge Exam Officer',
                ['id' => $rol->id]);
        }

        upgrade_plugin_savepoint(true, 2026122515, 'local', 'targetzenit');
    }

    return true;
}

/** Xavotir (early alert) jadvallari — ro'yxat yagona. */
function local_targetzenit_xavotir_jadvallar(): array {
    return [
        'local_targetzenit_xkat',
        'local_targetzenit_xavotir',
        'local_targetzenit_xcase',
        'local_targetzenit_xcase_qadam',
    ];
}

/** Xavotir jadvallari ta'rifi (install.xml bilan BIR XIL bo'lishi shart). */
function local_targetzenit_xavotir_jadval(string $nom): xmldb_table {
    $t = new xmldb_table($nom);

    switch ($nom) {
        case 'local_targetzenit_xkat':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('nom', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $t->add_field('marshrut', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'tutor');
            $t->add_field('maxfiy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('slakun', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '3');
            $t->add_field('tartib', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('faol', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            return $t;

        case 'local_targetzenit_xavotir':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentidnumber', XMLDB_TYPE_CHAR, '140', null, null, null, null);
            $t->add_field('kategoriyaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'xavotir');
            $t->add_field('daraja', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'orta');
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $t->add_field('manba', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'qolda');
            $t->add_field('avtokod', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('muallifid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('caseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('holat', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'ulandi');
            $t->add_field('maxfiy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('studentuserid', XMLDB_INDEX_NOTUNIQUE, ['studentuserid']);
            $t->add_index('caseid', XMLDB_INDEX_NOTUNIQUE, ['caseid']);
            return $t;

        case 'local_targetzenit_xcase':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentidnumber', XMLDB_TYPE_CHAR, '140', null, null, null, null);
            $t->add_field('sinf', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('kategoriyaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('sarlavha', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('masuluserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'ochiq');
            $t->add_field('daraja', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'orta');
            $t->add_field('maxfiy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('muddat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('eskalatsiya', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qarorturi', XMLDB_TYPE_CHAR, '16', null, null, null, null);
            $t->add_field('xulosa', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('yopganid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('yopilganvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qaytaochildi', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('student_holat', XMLDB_INDEX_NOTUNIQUE, ['studentuserid', 'holat']);
            $t->add_index('masul_holat', XMLDB_INDEX_NOTUNIQUE, ['masuluserid', 'holat']);
            return $t;

        case 'local_targetzenit_xcase_qadam':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('caseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'izoh');
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('caseid', XMLDB_INDEX_NOTUNIQUE, ['caseid']);
            return $t;
    }

    throw new coding_exception('Noma\'lum xavotir jadvali: ' . $nom);
}

/** Ichki CRM topshiriq jadvallari (ishlarim.php) — ro'yxat yagona. */
function local_targetzenit_ishcrm_jadvallar(): array {
    return [
        'local_targetzenit_ish',
        'local_targetzenit_ish_ijro',
        'local_targetzenit_ish_qadam',
    ];
}

/**
 * Topshiriq jadvallarining ta'rifi (YAGONA MANBA — install.xml bilan bir xil
 * bo'lishi SHART; baholash/murojaat/tutorish jadvallari naqshi).
 */
function local_targetzenit_ishcrm_jadval(string $nom): xmldb_table {
    $t = new xmldb_table($nom);

    switch ($nom) {
        case 'local_targetzenit_ish':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('sarlavha', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('beruvchiid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('muddat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('faylkerak', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('ommaviy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('manbaturi', XMLDB_TYPE_CHAR, '16', null, null, null, null);
            $t->add_field('manbaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('bekor', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('bekorsabab', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('beruvchiid', XMLDB_INDEX_NOTUNIQUE, ['beruvchiid']);
            return $t;

        case 'local_targetzenit_ish_ijro':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('ishid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('ijrochiid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('ijrochituri', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'xodim');
            $t->add_field('rejim', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'buyruq');
            $t->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'yangi');
            $t->add_field('korildivaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('bajarildivaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('yopilganvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qaytarishsoni', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('radsabab', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('tasdiqlovchiid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('eslatmalar', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('ish_ijrochi', XMLDB_INDEX_UNIQUE, ['ishid', 'ijrochiid']);
            $t->add_index('ijrochi_holat', XMLDB_INDEX_NOTUNIQUE, ['ijrochiid', 'holat']);
            return $t;

        case 'local_targetzenit_ish_qadam':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('ijroid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'izoh');
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('ijroid', XMLDB_INDEX_NOTUNIQUE, ['ijroid']);
            return $t;
    }

    throw new coding_exception('Noma\'lum ish jadvali: ' . $nom);
}

/** Tutor ish joyi jadvallari (tutor.php) — ro'yxat yagona. */
function local_targetzenit_tutorish_jadvallar(): array {
    return [
        'local_targetzenit_tutor_yoq',
        'local_targetzenit_tutor_kun',
        'local_targetzenit_tutor_suhbat',
    ];
}

/**
 * Tutor ish joyi jadvallarining ta'rifi (YAGONA MANBA — install.xml bilan
 * bir xil bo'lishi SHART; baholash/murojaat jadvallari naqshi).
 *
 * DIQQAT: `id` maydonida 6-o'rin — `XMLDB_SEQUENCE` (baholash helperidagi
 * ogohlantirish bilan bir xil tuzoq).
 */
function local_targetzenit_tutorish_jadval(string $nom): xmldb_table {
    $t = new xmldb_table($nom);

    switch ($nom) {
        case 'local_targetzenit_tutor_yoq':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('yoqkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $t->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $t->add_field('sana', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('holat', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $t->add_field('izoh', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('tutorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('yoqkey', XMLDB_INDEX_UNIQUE, ['yoqkey']);
            $t->add_index('sana', XMLDB_INDEX_NOTUNIQUE, ['sana']);
            $t->add_index('studentuserid', XMLDB_INDEX_NOTUNIQUE, ['studentuserid']);
            return $t;

        case 'local_targetzenit_tutor_kun':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('kunkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $t->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $t->add_field('sana', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('tutorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('kunkey', XMLDB_INDEX_UNIQUE, ['kunkey']);
            $t->add_index('sana', XMLDB_INDEX_NOTUNIQUE, ['sana']);
            return $t;

        case 'local_targetzenit_tutor_suhbat':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentidnumber', XMLDB_TYPE_CHAR, '140', null, null, null, null);
            $t->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('tutorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('sana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('turi', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $t->add_field('xulosa', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $t->add_field('natija', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('munosabat', XMLDB_TYPE_CHAR, '16', null, null, null, null);
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('studentuserid', XMLDB_INDEX_NOTUNIQUE, ['studentuserid']);
            $t->add_index('tutorid', XMLDB_INDEX_NOTUNIQUE, ['tutorid']);
            $t->add_index('sana', XMLDB_INDEX_NOTUNIQUE, ['sana']);
            return $t;
    }

    throw new coding_exception('Noma\'lum tutor jadvali: ' . $nom);
}

/** Baholash jadvallari — tartib MUHIM emas, lekin ro'yxat yagona. */
function local_targetzenit_baholash_jadvallar(): array {
    return [
        'local_targetzenit_exam',
        'local_targetzenit_exam_sitting',
        'local_targetzenit_exam_result',
        'local_targetzenit_term_score',
        'local_targetzenit_grade_log',
    ];
}

/**
 * Baholash jadvallarining ta'rifi (YAGONA MANBA).
 *
 * `install.xml` bilan bir xil bo'lishi SHART: yangi o'rnatish o'sha fayldan,
 * mavjud sayt esa shu funksiyadan quriladi (murojaat jadvallari bilan bir
 * xil naqsh).
 *
 * DIQQAT: `id` maydonida 6-o'rin — `XMLDB_SEQUENCE`. Buni `null` qoldirib
 * `true` ni oxiriga yozish PHP'da XATO BERMAYDI (ortiqcha argument jimgina
 * tashlanadi), lekin `id` avtoinkrement bo'lmaydi va har insert
 * «Error writing to database» beradi. 2026-11-09 da shunga qoqilgan.
 */
function local_targetzenit_baholash_jadval(string $nom): xmldb_table {
    $t = new xmldb_table($nom);

    switch ($nom) {
        case 'local_targetzenit_exam':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'CHSB');
            $t->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $t->add_field('termname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('subjectkey', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $t->add_field('gradelevel', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('shakli', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'qogoz');
            $t->add_field('examdate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('starttime', XMLDB_TYPE_CHAR, '5', null, null, null, null);
            $t->add_field('room', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $t->add_field('duration', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '45');
            $t->add_field('maxscore', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '100');
            $t->add_field('randomcount', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qbankcmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $t->add_field('qcategoryid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $t->add_field('retro', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'qoralama');
            $t->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('year_term', XMLDB_INDEX_NOTUNIQUE, ['academicyear', 'termname']);
            $t->add_index('subject_level', XMLDB_INDEX_NOTUNIQUE, ['subjectkey', 'gradelevel']);
            $t->add_index('examdate', XMLDB_INDEX_NOTUNIQUE, ['examdate']);
            $t->add_index('turi', XMLDB_INDEX_NOTUNIQUE, ['turi']);
            break;

        case 'local_targetzenit_exam_sitting':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('groupkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $t->add_field('groupname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('examdate', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $t->add_field('starttime', XMLDB_TYPE_CHAR, '5', null, null, null, null);
            $t->add_field('room', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $t->add_field('quizcmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $t->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'kutilmoqda');
            $t->add_field('xato', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('timegenerated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            // Bitta baholash bitta kursga BIR MARTA tushadi -> generatsiya idempotent
            $t->add_index('exam_course', XMLDB_INDEX_UNIQUE, ['examid', 'courseid']);
            $t->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            break;

        case 'local_targetzenit_exam_result':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('sittingid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('score', XMLDB_TYPE_NUMBER, '7,2', null, null, null, null);
            $t->add_field('holat', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ishladi');
            $t->add_field('retake', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('capped', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('rawscore', XMLDB_TYPE_NUMBER, '7,2', null, null, null, null);
            $t->add_field('enteredby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('exam_student', XMLDB_INDEX_UNIQUE, ['examid', 'studentid']);
            $t->add_index('sittingid', XMLDB_INDEX_NOTUNIQUE, ['sittingid']);
            $t->add_index('student_course', XMLDB_INDEX_NOTUNIQUE, ['studentid', 'courseid']);
            break;

        case 'local_targetzenit_term_score':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('studentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('academicyear', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $t->add_field('termname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            // Tabiiy kalit (student+course+yil+chorak) Postgres qo'shma indeks
            // chegarasidan oshadi -> md5 hash ustiga unikal indeks
            $t->add_field('termkey', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $t->add_field('fb', XMLDB_TYPE_NUMBER, '6,2', null, null, null, null);
            $t->add_field('bsb', XMLDB_TYPE_NUMBER, '6,2', null, null, null, null);
            $t->add_field('chsb', XMLDB_TYPE_NUMBER, '6,2', null, null, null, null);
            $t->add_field('total', XMLDB_TYPE_INTEGER, '5', null, null, null, null);
            $t->add_field('baho', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
            $t->add_field('parts', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('divisor', XMLDB_TYPE_INTEGER, '5', null, null, null, null);
            $t->add_field('frozen', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('termkey', XMLDB_INDEX_UNIQUE, ['termkey']);
            $t->add_index('course_term', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'termname']);
            $t->add_index('studentid', XMLDB_INDEX_NOTUNIQUE, ['studentid']);
            $t->add_index('frozen', XMLDB_INDEX_NOTUNIQUE, ['frozen']);
            break;

        case 'local_targetzenit_grade_log':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'fb');
            $t->add_field('recordid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('studentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('oldvalue', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('newvalue', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('reason', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('approvedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('latehours', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('turi_record', XMLDB_INDEX_NOTUNIQUE, ['turi', 'recordid']);
            $t->add_index('student_time', XMLDB_INDEX_NOTUNIQUE, ['studentid', 'timecreated']);
            $t->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            break;

        default:
            throw new coding_exception('Noma\'lum baholash jadvali: ' . $nom);
    }
    return $t;
}

/**
 * Murojaat jadvallarining ta'rifi (yagona manba).
 *
 * `install.xml` bilan bir xil bo'lishi SHART: yangi o'rnatish o'sha fayldan,
 * mavjud sayt esa shu funksiyadan quriladi.
 *
 * @param string $nom jadval nomi
 * @return xmldb_table
 */
function local_targetzenit_murojaat_jadval(string $nom): xmldb_table {
    $t = new xmldb_table($nom);

    switch ($nom) {
        case 'local_targetzenit_murojaat':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('frappename', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
            $t->add_field('turi', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'Shikoyat');
            $t->add_field('kategoriya', XMLDB_TYPE_CHAR, '150', null, null, null, null);
            $t->add_field('yonalish', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'CEO');
            $t->add_field('muhimlik', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, "O'rta");
            $t->add_field('matn', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $t->add_field('studentuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('studentidnumber', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('studentname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('sinf', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('payername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('payerphone', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('manageruserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('manageridnumber', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('managername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('manba', XMLDB_TYPE_CHAR, '50', null, null, null, null);
            $t->add_field('qarzsumma', XMLDB_TYPE_NUMBER, '18, 2', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qarzholat', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('qarzkechikish', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('suhbatvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('ochilgan', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('slasana', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('holat', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'Yangi');
            $t->add_field('masuluserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('korildikim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('korildivaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qarorturi', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('qaror', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_field('qarorkim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('qarorvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('otaonakordi', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('yopilganvaqti', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('frappename', XMLDB_INDEX_UNIQUE, ['frappename']);
            $t->add_index('yonalish_holat', XMLDB_INDEX_NOTUNIQUE, ['yonalish', 'holat']);
            $t->add_index('studentuserid', XMLDB_INDEX_NOTUNIQUE, ['studentuserid']);
            $t->add_index('masuluserid', XMLDB_INDEX_NOTUNIQUE, ['masuluserid']);
            $t->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
            return $t;

        case 'local_targetzenit_murojaat_izoh':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('murojaatid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('turi', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'komment');
            $t->add_field('korinish', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rahbar');
            $t->add_field('body', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('murojaat_time', XMLDB_INDEX_NOTUNIQUE, ['murojaatid', 'timecreated']);
            return $t;

        case 'local_targetzenit_murojaat_suhbat':
            $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $t->add_field('murojaatid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $t->add_field('vaqt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $t->add_field('menejer', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $t->add_field('kanal', XMLDB_TYPE_CHAR, '32', null, null, null, null);
            $t->add_field('natija', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('suhbatnatija', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $t->add_field('izoh', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $t->add_index('murojaat_vaqt', XMLDB_INDEX_NOTUNIQUE, ['murojaatid', 'vaqt']);
            return $t;
    }

    throw new coding_exception('Noma\'lum murojaat jadvali: ' . $nom);
}
