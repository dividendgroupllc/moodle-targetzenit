<?php
// Dars yozuvini AI bilan tahlil qilish (Gemini).
//
// Frappe'dagi `telefoniya/stt.py` yondashuvi ko'chirildi: audio to'g'ridan-to'g'ri
// modelga beriladi (transkript va tahlil BIR so'rovda), kvota tugasa zaxira
// modelga o'tiladi, 503 (band) da qayta uriniladi.
//
// NEGA MOODLE TOMONIDA: audio shu yerda yotibdi (har dars ~8 MB), tahlil esa
// darsning yonida ko'rinishi kerak. Frappe moliya/ma'muriyat bo'lib qoladi.
//
// NATIJA QAT'IY JSON: transkript + xulosa + mavzuga muvofiqlik + dars tuzilishi
// + nutq ulushi. Audio 15 kundan keyin o'chadi, bu natija esa qoladi.

namespace local_targetzenit;

defined('MOODLE_INTERNAL') || die();

class ai {

    const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';
    const COMPONENT_NOMI = 'local_targetzenit';
    const URINISH = 3;
    /** Inline audio uchun amaliy chegara (base64 ~1.37x shishiradi). */
    const MAX_BYTES = 15728640;   // 15 MB

    /**
     * Bo'lak uchun ENG KICHIK hajm. Shundan kichigi modelga yuborilmaydi.
     * 24 kbps da 1 soniya ~3 KB; 8 KB ~ 2.5 soniya. Bundan kichik bo'lak
     * amalda faqat sarlavha bo'ladi va API 400 qaytaradi.
     */
    const MIN_BOLAK_BAYT = 8192;

    /**
     * Kategoriya nomi foydalanuvchining tilida.
     *
     * `CATEGORIES` dagi `nom` o'zbekcha qotib yozilgan va u faqat zaxira:
     * til satri topilmasa o'sha ishlatiladi.
     */
    public static function cat_name(string $kod): string {
        $kalit = 'ai_cat_' . $kod;
        $manager = get_string_manager();
        if ($manager->string_exists($kalit, 'local_targetzenit')) {
            return get_string($kalit, 'local_targetzenit');
        }
        return self::CATEGORIES[$kod]['nom'] ?? $kod;
    }

    /** Kategoriya guruhining nomi foydalanuvchining tilida. */
    public static function grp_name(string $kod): string {
        $kalit = 'ai_grp_' . $kod;
        $manager = get_string_manager();
        if ($manager->string_exists($kalit, 'local_targetzenit')) {
            return get_string($kalit, 'local_targetzenit');
        }
        return $kod;
    }

    /**
     * BAHOLASH RAMKASI: GENERIC O'ZAK + FAN MODULI.
     *
     * NEGA SHUNDAY TUZILGAN: Charalambous va Praetorius (2018) generic'dan
     * fanga-xos tomon KONTINUUM taklif qiladi va tadqiqotlar bitta xulosaga
     * keladi — sof generic instrument o'qituvchiga ANIQ maslahat bera olmaydi
     * ("savol beringiz" degan gap matematika va adabiyot uchun boshqa-boshqa
     * narsani bildiradi), sof fanga-xos instrument esa maktab bo'ylab
     * taqqoslanmaydi. Ishlagan yechim — INTEGRATSIYA:
     *
     *   1) 23 UNIVERSAL kategoriya — hamma darsda bir xil, jami 100 ball.
     *      Maktab darajasida taqqoslash va reyting shunga tayanadi.
     *   2) FAN MODULI — fan oilasiga qarab 3-4 qo'shimcha kategoriya
     *      (`vazn = 0`, ya'ni 100 ballga KIRMAYDI). O'qituvchi uchun eng
     *      qimmatli qism aynan shu, lekin u reytingni buzmaydi.
     *   3) VAZN PROFILI — universal 100 ball ichida fanga va DARS TURIGA
     *      qarab qayta taqsimlanadi (`vaznlar()`).
     *
     * MANBALAR (har kategoriya yonida qavs ichida):
     *   GTT  — Great Teaching Toolkit Evidence Review (Coe va h., 2020,
     *          Cambridge + Durham): 100 dan ortiq ramkani bitta modelga
     *          jamlagan, 4 o'lcham / 17 element. Asosiy skelet shundan.
     *   CLASS — Pianta, Virginia universiteti (emotsional qatlam).
     *   ICALT — xalqaro taqqoslash uchun tasdiqlangan kuzatuv vositasi.
     *   TEACH — Jahon banki (kuzatiladigan xulq-atvor sifatida yozish usuli).
     *   MQI  — Mathematical Quality of Instruction (Michigan + Harvard).
     *   PLATO — Protocol for Language Arts Teaching Observation (Stanford).
     *   TRU  — Teaching for Robust Understanding (Schoenfeld, Berkeley).
     *
     * `min_n` — SHU KATEGORIYAGA ISHONISH UCHUN KERAK DARSLAR SONI.
     * Praetorius va h. (2014) generalizability tahlili: sinf boshqaruvi va
     * qo'llab-quvvatlash bitta darsda .70 ishonchlilikka yetadi, KOGNITIV
     * FAOLLASHTIRISH esa darsdan darsga shunchalik tebranadi ki, barqaror
     * baho uchun ~9 dars kerak. Shuning uchun `min_n = 9` bo'lgan kategoriya
     * bitta dars sahifasida HECH QACHON kuchli/kuchsiz tomon sifatida
     * ko'rsatilmaydi — faqat chorak agregatida.
     *
     * `hisob` — ball MODELDAN olinmaydi, `metrics` raqamlaridan BIZNING
     * kodimizda hisoblanadi (`indikator_ball()`). Sababi: LLM'dan to'g'ridan
     * to'g'ri abstrakt CLASS bali so'ralganda inson koderlari bilan
     * korrelyatsiya r = .04 chiqqan (arXiv 2310.01132) — ya'ni nol. Shuning
     * uchun o'lchovli narsani modeldan SANAB berishni so'raymiz, ballni
     * o'zimiz chiqaramiz: takrorlanuvchi va tushuntiriladigan bo'ladi.
     *
     * `teskari` — kam bo'lgani yaxshi (salbiy holat, matematik xato).
     * `talab` — AI promptiga shu kategoriya uchun tushadigan ko'rsatma.
     *           Prompt SHU JOYDAN quriladi: kategoriya va u haqidagi
     *           ko'rsatma hech qachon bir-biridan ajralib ketmaydi.
     * `eski` — iste'moldan chiqqan kod. Promptga tushmaydi va 100 ballga
     *          kirmaydi, lekin eski tahlillar nomsiz qolmasligi uchun
     *          jadvalda saqlanadi.
     */
    const CATEGORIES = [

        // ================= A. DARS TASHKILI — 18 ball (GTT 3-o'lcham)
        'time_on_task' => [
            'nom' => "Vaqtdan samarali foydalanish", 'vazn' => 7, 'norm' => 70,
            'guruh' => 'organization', 'min_n' => 1, 'hisob' => true,
            'talab' => "darsning necha foizi haqiqiy o'quv ishiga ketdi: boshlanish "
                . "kechikishi, o'tishlardagi bo'sh vaqt, tashkiliy gaplar (GTT 3.1)",
        ],
        'management' => [
            'nom' => "Xulq-atvorni boshqarish", 'vazn' => 6, 'norm' => 67,
            'guruh' => 'organization', 'min_n' => 1,
            'talab' => "tartib qanday ushlanadi: ALDINI OLISH va rutina orqalimi "
                . "(yuqori ball) yoki jazo va ovoz ko'tarish orqalimi (past ball); "
                . "ko'rsatmalar aniqmi (GTT 3.2-3.3)",
        ],
        'structuring' => [
            'nom' => "Dars strukturasi", 'vazn' => 5, 'norm' => 60,
            'guruh' => 'organization', 'min_n' => 2,
            'talab' => "dars maqsadi aytildimi, oldingi bilim faollashtirildimi, "
                . "bosqichlar ketma-ketligi mantiqlimi, oxirida xulosa bo'ldimi (GTT 4.1)",
        ],

        // ================= B. MAZMUN VA TUSHUNTIRISH — 24 ball (GTT 4.2)
        'clarity' => [
            'nom' => "Tushuntirish aniqligi", 'vazn' => 10, 'norm' => 65,
            'guruh' => 'content', 'min_n' => 2,
            'talab' => "bosqichma-bosqich tushuntirish, MISOL va QARSHI-MISOL, "
                . "yangi g'oyani oldingi bilimga ulash, namuna yechim ko'rsatish, "
                . "sodda til; chalkash yoki o'zini tuzatish epizodlari (GTT 4.2)",
        ],
        'topic_match' => [
            'nom' => "Mavzuga muvofiqlik", 'vazn' => 7, 'norm' => 80,
            'guruh' => 'content', 'min_n' => 1,
            'talab' => "jurnalga yozilgan mavzu darsda qanchalik yoritildi; "
                . "`actual_topic` ga darsda ASLIDA nima o'tilganini yoz",
        ],
        'language_modeling' => [
            'nom' => "Nutq namunasi va til boyligi", 'vazn' => 4, 'norm' => 41,
            'guruh' => 'content', 'min_n' => 2,
            'talab' => "o'qituvchi nutqi aniq va boymi, atamalar to'g'ri "
                . "ishlatiladimi, yangi so'z izohlanadimi, o'quvchi javobini "
                . "to'liq gapga kengaytiradimi (CLASS)",
        ],
        'relevance' => [
            'nom' => "Hayot bilan bog'liqlik", 'vazn' => 3, 'norm' => 45,
            'guruh' => 'content', 'min_n' => 3,
            'talab' => "mavzu real hayot yoki o'quvchiga tanish holat bilan "
                . "bog'landimi, \"bu bizga nega kerak\" savoliga javob berildimi "
                . "(GTT: authentic contexts, effekt .160; DTS talabi)",
        ],

        // ================= C. FIKRLASHNI FAOLLASHTIRISH — 26 ball (GTT 4-o'lcham)
        'questioning' => [
            'nom' => "Savol berish sifati", 'vazn' => 8, 'norm' => 35,
            'guruh' => 'thinking', 'min_n' => 4, 'hisob' => true,
            'talab' => "savollarni SANA: yopiq (bir so'zli javob) va ochiq "
                . "(fikrlash talab qiladigan) nisbati; \"nega / qanday / taqqosla "
                . "/ isbotla\" turidagi savollar soni; savol berib KUTISH VAQTI; "
                . "savollar nechta TURLI o'quvchiga yo'naltirildi (GTT 4.3)",
        ],
        'activating' => [
            'nom' => "O'quvchilar faolligi", 'vazn' => 5, 'norm' => 50,
            'guruh' => 'thinking', 'min_n' => 2,
            'talab' => "o'quvchi O'Z TASHABBUSI bilan savol berdimi yoki fikr "
                . "aytdimi, juftlik/guruh ishi bo'ldimi, mustaqil topshiriq "
                . "berildimi (ICALT)",
        ],
        'participation' => [
            'nom' => "Qatnashuv taqsimoti", 'vazn' => 4, 'norm' => 55,
            'guruh' => 'thinking', 'min_n' => 1, 'hisob' => true,
            'talab' => "nutq ulushi (o'qituvchi/o'quvchilar), nechta TURLI o'quvchi "
                . "gapirdi, o'quvchi gaplarining qanchasi eng faol 3 o'quvchiga "
                . "to'g'ri keldi. Bu sinfda kim OVOZGA EGA ekanini o'lchaydi "
                . "(TRU: equitable access; TEACH)",
        ],
        'embedding' => [
            'nom' => "Mashq va takrorlash", 'vazn' => 4, 'norm' => 55,
            'guruh' => 'thinking', 'min_n' => 3,
            'talab' => "mustaqil mashq uchun qancha vaqt berildi, uy vazifa "
                . "tekshirildimi, OLDIN o'tilgan mavzuga qaytildimi (GTT 4.5: "
                . "unutishga qarshi takroriy qaytish)",
        ],
        'concept_development' => [
            'nom' => "Tushunchani chuqurlashtirish", 'vazn' => 2, 'norm' => 30,
            'guruh' => 'thinking', 'min_n' => 9,
            'talab' => "sabab-oqibat zanjirlari, umumlashtirish, tushunchalar "
                . "o'rtasidagi bog'liqlik — YODLASH emas, TUSHUNISH (CLASS)",
        ],
        'strategies' => [
            'nom' => "O'quv strategiyalarini o'rgatish", 'vazn' => 2, 'norm' => 40,
            'guruh' => 'thinking', 'min_n' => 9,
            'talab' => "qanday o'rganishni o'rgatish: mulohazani ovoz chiqarib "
                . "modellashtirish, o'z-o'zini tekshirish, rejalashtirish "
                . "(GTT 4.6; metakognitiv effekt .244 — ro'yxatda eng yuqori)",
        ],
        'differentiation' => [
            'nom' => "Tabaqalashtirilgan yondashuv", 'vazn' => 1, 'norm' => 35,
            'guruh' => 'thinking', 'min_n' => 9,
            'talab' => "turli darajadagi o'quvchiga moslangan topshiriq, alohida "
                . "yordam epizodlari (ICALT). AUDIO ORQALI KAM KO'RINADI — dalil "
                . "bo'lmasa `low`",
        ],

        // ================= D. MUHIT VA MUNOSABAT — 20 ball (GTT 2-o'lcham + CLASS)
        'negative_climate' => [
            'nom' => "Salbiy holatlarning yo'qligi", 'vazn' => 5, 'norm' => 85,
            'guruh' => 'climate', 'min_n' => 1, 'hisob' => true, 'teskari' => true,
            'talab' => "TESKARI o'lchov: baqirish, kinoya, kamsitish, qo'rqitish, "
                . "masxara epizodlarini SANA. Faqat ovozda ANIQ eshitilgani "
                . "sanaladi, taxmin qilinmaydi (CLASS)",
        ],
        'positive_climate' => [
            'nom' => "Ijobiy muhit", 'vazn' => 4, 'norm' => 70,
            'guruh' => 'climate', 'min_n' => 1,
            'talab' => "iliqlik, ism bilan murojaat, rag'bat, o'rinli hazil, "
                . "o'quvchilar o'rtasidagi do'stona ohang (CLASS)",
        ],
        'student_attitude' => [
            'nom' => "O'quvchilarning o'qituvchiga munosabati", 'vazn' => 4, 'norm' => 65,
            'guruh' => 'climate', 'min_n' => 1,
            'talab' => "SINFNING o'qituvchiga munosabati (o'qituvchining xatti-"
                . "harakati EMAS): o'z xohishi bilan savol berishadimi, ko'rsatmaga "
                . "darhol javob beradimi, murojaat ohangi hurmatlimi; e'tiborsizlik, "
                . "norozilik, chetdan gaplar, kinoya bormi (GTT 2.1: hurmat "
                . "QAYTARILISHI kerak)",
        ],
        'teacher_sensitivity' => [
            'nom' => "O'qituvchining sezgirligi", 'vazn' => 3, 'norm' => 65,
            'guruh' => 'climate', 'min_n' => 2,
            'talab' => "qiynalayotgan o'quvchini payqadimi, savolga javob berdimi, "
                . "tushunmaganini sezib QAYTA tushuntirdimi (CLASS)",
        ],
        'high_expectations' => [
            'nom' => "Yuqori talab muhiti", 'vazn' => 2, 'norm' => 50,
            'guruh' => 'climate', 'min_n' => 2,
            'talab' => "qiyin savolni tashlab qo'ymaslik, o'quvchidan to'liq javob "
                . "talab qilish, \"sen qila olasan\" signallari; PASHT talab "
                . "signallari (\"bu sizga qiyin\", javobni o'zi aytib qo'yish) "
                . "ballni tushiradi (GTT 2.4)",
        ],
        'error_climate' => [
            'nom' => "Xatoga munosabat", 'vazn' => 2, 'norm' => 45,
            'guruh' => 'climate', 'min_n' => 3,
            'talab' => "o'quvchi xato qilganda nima bo'ldi: xato TAHLIL qilindimi "
                . "va o'qish imkoniyatiga aylandimi, yoki o'quvchi uyaltirildimi "
                . "/ javob shunchaki boshqaga o'tdimi (GTT 2.4)",
        ],
        'student_perspective' => [
            'nom' => "O'quvchi fikriga e'tibor", 'vazn' => 0, 'norm' => 45,
            'guruh' => 'climate', 'min_n' => 9, 'eski' => true,
            'talab' => '',
        ],

        // ================= E. NATIJA — 12 ball
        'feedback_quality' => [
            'nom' => "Fikr-mulohaza sifati", 'vazn' => 5, 'norm' => 32,
            'guruh' => 'outcome', 'min_n' => 4,
            'talab' => "\"to'g'ri/noto'g'ri\" dan TASHQARI nima berildi: nega to'g'ri, "
                . "qayerda xato, qanday tuzatish kerak, keyingi qadam nima (GTT 4.4)",
        ],
        'student_understanding' => [
            'nom' => "O'quvchilar o'zlashtirish darajasi", 'vazn' => 4, 'norm' => 60,
            'guruh' => 'outcome', 'min_n' => 2,
            'talab' => "o'quvchilar javoblari to'g'ri va chuqurmi yoki yuzakimi, "
                . "tushunmovchilik va xato tasavvurlar qoldimi. Bu o'qituvchini "
                . "emas, SINFNING natijasini baholaydi",
        ],
        'learning_evidence' => [
            'nom' => "O'quvchi nima o'rgandi", 'vazn' => 3, 'norm' => 50,
            'guruh' => 'outcome', 'min_n' => 2,
            'talab' => "DARS NATIJASI: o'quvchi dars oxirida O'Z SO'ZI bilan nimani "
                . "aytib bera oldi, qaysi yangi atama yoki ko'nikma aniq egallandi, "
                . "dars maqsadi bajarildimi. `learned` maydoniga o'quvchilar "
                . "egallagan narsalarni ro'yxat qilib yoz. Transkriptda DALIL "
                . "bo'lmasa — past ball, taxmin EMAS",
        ],

        // ================= FAN MODULLARI (vazn = 0, 100 ballga kirmaydi)

        // --- Aniq fanlar: matematika, algebra, geometriya, fizika, kimyo (MQI)
        'math_precision' => [
            'nom' => "Matematik til va yozuvning aniqligi", 'vazn' => 0, 'norm' => 70,
            'guruh' => 'subject', 'min_n' => 2, 'teskari' => true, 'fan' => ['aniq'],
            'talab' => "TESKARI: o'qituvchining noto'g'ri atamasi, noaniq ta'rifi, "
                . "hisob xatosi, \"shunchaki ko'chiramiz\" tipidagi noaniqlik "
                . "epizodlarini sana (MQI: Errors and Imprecision)",
        ],
        'procedure_meaning' => [
            'nom' => "Algoritm ortidagi ma'no", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['aniq'],
            'talab' => "\"shunchaki shunday qiling\" bilan \"nega shunday ishlaydi\" "
                . "nisbati: qoida/formulaning ma'nosi ochildimi (MQI: Explanations)",
        ],
        'reasoning' => [
            'nom' => "Asoslash va isbot talab qilish", 'vazn' => 0, 'norm' => 25,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['aniq'],
            'talab' => "\"nega shunday?\", \"qanday bildingiz?\" savollari va "
                . "o'quvchi O'ZI asoslab bergan epizodlar (MQI: Student Reasoning)",
        ],
        'representations' => [
            'nom' => "Bir g'oyani bir necha ko'rinishda", 'vazn' => 0, 'norm' => 35,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['aniq'],
            'talab' => "formula <-> grafik <-> so'z <-> chizma <-> jadval o'tishlari "
                . "(MQI: Linking; GTT da representation formats effekti .385 — "
                . "ro'yxatdagi eng yuqori)",
        ],

        // --- Til darslari: ona tili, ingliz, rus va boshqa chet tillari (PLATO)
        'target_language_use' => [
            'nom' => "O'rganilayotgan tilda gapirish ulushi", 'vazn' => 0, 'norm' => 60,
            'guruh' => 'subject', 'min_n' => 1, 'fan' => ['til'],
            'talab' => "dars QAYSI tilda o'tdi: o'rganilayotgan tildagi nutq ulushi "
                . "va boshqa tilga o'tish (code-switching) epizodlari. CHET TILI "
                . "darsi uchun hal qiluvchi ko'rsatkich",
        ],
        'student_talk_length' => [
            'nom' => "O'quvchi nutqining uzunligi", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 2, 'fan' => ['til'],
            'talab' => "o'quvchi javoblari BIR SO'ZLImi yoki to'liq gap/abzatsmi; "
                . "bir so'zli javoblar ulushini yoz (PLATO: classroom discourse)",
        ],
        'text_based' => [
            'nom' => "Matnga tayangan muhokama", 'vazn' => 0, 'norm' => 40,
            'guruh' => 'subject', 'min_n' => 3, 'fan' => ['til'],
            'talab' => "matndan dalil keltirish, sitata bilan asoslash, matn ustida "
                . "ishlash (PLATO: Text-Based Instruction)",
        ],
        'strategy_modeling' => [
            'nom' => "O'qish/yozish strategiyasini modellashtirish", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['til'],
            'talab' => "o'qituvchi o'z fikrlashini ovoz chiqarib ko'rsatdimi "
                . "(\"men bu gapni o'qiyotganda shuni o'ylayman...\") "
                . "(PLATO: Strategy Use and Instruction, Modeling)",
        ],

        // --- Gumanitar: tarix, adabiyot, huquq, geografiya, jamiyat
        'evidence_argument' => [
            'nom' => "Manba va dalil bilan asoslash", 'vazn' => 0, 'norm' => 35,
            'guruh' => 'subject', 'min_n' => 3, 'fan' => ['gumanitar'],
            'talab' => "\"qaysi manbada?\", \"nimaga asoslanib aytasan?\" savollari "
                . "va o'quvchi dalil keltirgan epizodlar",
        ],
        'multiple_perspectives' => [
            'nom' => "Bir necha nuqtai nazar", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['gumanitar'],
            'talab' => "bir hodisa/qahramonga turli qarashlar taqqoslandimi, "
                . "qarama-qarshi fikr muhokama qilindimi",
        ],
        'discussion_depth' => [
            'nom' => "Muhokama chuqurligi", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 3, 'fan' => ['gumanitar'],
            'talab' => "o'quvchi-o'quvchi dialogi: bir-birining fikriga javob "
                . "berish, rozilik/e'tiroz bildirish (faqat o'qituvchi-o'quvchi "
                . "ketma-ketligi emas)",
        ],
        'value_discussion' => [
            'nom' => "Qadriyat va axloqiy muhokama", 'vazn' => 0, 'norm' => 40,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['gumanitar'],
            'talab' => "qahramon tanlovi, tarixiy qaror yoki huquqiy holatning "
                . "axloqiy tomoni muhokama qilindimi",
        ],

        // --- Tabiiy fanlar: biologiya, tabiatshunoslik, ekologiya, astronomiya
        'inquiry' => [
            'nom' => "Kuzatish, gipoteza, tajriba", 'vazn' => 0, 'norm' => 25,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['tabiiy'],
            'talab' => "\"nima bo'lishini taxmin qil\", tajriba/kuzatish bosqichlari, "
                . "natijadan xulosa chiqarish (ilmiy izlanish qatlami)",
        ],
        'misconception_check' => [
            'nom' => "Xato tasavvurni ochish", 'vazn' => 0, 'norm' => 30,
            'guruh' => 'subject', 'min_n' => 4, 'fan' => ['tabiiy'],
            'talab' => "fandagi TIPIK noto'g'ri tasavvur ataylab yuzaga chiqarilib "
                . "tuzatildimi (GTT 1.4: sticking points)",
        ],
        'everyday_science' => [
            'nom' => "Kundalik hodisa bilan bog'lash", 'vazn' => 0, 'norm' => 50,
            'guruh' => 'subject', 'min_n' => 3, 'fan' => ['tabiiy'],
            'talab' => "tanish kundalik hodisadan ilmiy tushunchaga o'tish misollari",
        ],

        // --- Boshlang'ich sinf (1-4): CLASS K-3
        'routines' => [
            'nom' => "Rutinalar va aniq ko'rsatmalar", 'vazn' => 0, 'norm' => 70,
            'guruh' => 'subject', 'min_n' => 1, 'fan' => ['boshlangich'],
            'talab' => "ko'rsatma bir marta tushunarli berildimi yoki qayta-qayta "
                . "so'raldimi; o'tishlarda chalkashlik bo'ldimi",
        ],
        'vocabulary_building' => [
            'nom' => "Lug'at boyitish", 'vazn' => 0, 'norm' => 45,
            'guruh' => 'subject', 'min_n' => 2, 'fan' => ['boshlangich'],
            'talab' => "yangi so'z kiritildi + izohlandi + darsda QAYTA ishlatildimi",
        ],
        'play_engagement' => [
            'nom' => "O'yin va harakat orqali jalb qilish", 'vazn' => 0, 'norm' => 55,
            'guruh' => 'subject', 'min_n' => 2, 'fan' => ['boshlangich'],
            'talab' => "qo'shiq, o'yin, harakatli topshiriq epizodlari (yosh "
                . "xususiyatiga mos faollik)",
        ],

        // --- Amaliy fanlar: jismoniy tarbiya, mehnat, san'at, musiqa
        'demonstration' => [
            'nom' => "Namoyish va texnika tuzatish", 'vazn' => 0, 'norm' => 60,
            'guruh' => 'subject', 'min_n' => 2, 'fan' => ['amaliy'],
            'talab' => "harakat/usul ko'rsatib berildimi, individual tuzatish "
                . "epizodlari bo'ldimi",
        ],
        'practice_time' => [
            'nom' => "Amaliy mashq vaqti ulushi", 'vazn' => 0, 'norm' => 60,
            'guruh' => 'subject', 'min_n' => 1, 'fan' => ['amaliy'],
            'talab' => "gapirish va AMALIY BAJARISH nisbati: o'quvchilar qancha "
                . "vaqt haqiqatda bajardi",
        ],
        'safety' => [
            'nom' => "Xavfsizlik qoidalari", 'vazn' => 0, 'norm' => 70,
            'guruh' => 'subject', 'min_n' => 1, 'fan' => ['amaliy'],
            'talab' => "xavfsizlik ko'rsatmalari berildimi (asbob, jihoz, "
                . "jismoniy mashq oldidan)",
        ],
    ];

    /**
     * Fan oilalari — fan nomidan aniqlanadi.
     *
     * TARTIB MUHIM: ro'yxat yuqoridan pastga tekshiriladi. `amaliy` `gumanitar`
     * dan OLDIN turadi, aks holda "jismoniy tarbiya" dagi "tarbiya" so'zi uni
     * gumanitarga tortib ketardi.
     *
     * Kalit so'zlar uch tilda: Moodle kurs nomi o'zbek, rus yoki ingliz
     * tilida kelishi mumkin.
     */
    const FAN_OILALARI = [
        'amaliy' => ['jismoniy', 'sport', 'mehnat', 'texnologiya', "san'at", 'sanat',
            'musiqa', 'rasm', 'chizmachilik', 'физкультур', 'физическая', 'труд',
            'музык', 'искусств', 'рисован', 'technolog', 'physical', 'music', 'art',
            'craft', 'pe '],
        'aniq' => ['matematika', 'algebra', 'geometriya', 'fizika', 'kimyo',
            'informatika', 'dasturlash', 'математик', 'алгебр', 'геометр', 'физик',
            'хими', 'информатик', 'math', 'algebra', 'geometry', 'physics',
            'chemistry', 'computer', 'coding', 'ict', 'robot', 'muhandislik',
            'engineering', 'stem', 'робот'],
        'til' => ['ona tili', "o'zbek tili", 'uzbek tili', 'ingliz', 'rus tili',
            'nemis', 'fransuz', 'arab tili', 'koreys', 'xitoy', 'til va adabiyot',
            'узбекский язык', 'русский язык', 'английск', 'немецк', 'французск',
            'english', 'language', 'esl', 'efl', 'literacy', 'reading', 'writing'],
        'tabiiy' => ['biologiya', 'tabiatshunoslik', 'ekologiya', 'astronomiya',
            'botanika', 'zoologiya', 'anatomiya', 'биолог', 'природовед',
            'эколог', 'астроном', 'biology', 'science', 'natural'],
        'gumanitar' => ['tarix', 'adabiyot', 'huquq', 'geografiya', 'jamiyat',
            'iqtisod', 'falsafa', 'psixologiya', 'din', 'tarbiya', 'истори',
            'литератур', 'прав', 'географ', 'общество', 'эконом', 'философ',
            'history', 'literature', 'geography', 'economics', 'social', 'civic',
            'law', 'philosophy'],
    ];

    /**
     * VAZN PROFILI — fan oilasiga qarab universal 100 ball ichida qayta
     * taqsimlash koeffitsientlari.
     *
     * NEGA KERAK: aniq fanlarga qo'yilgan talab gumanitar fanlarga
     * to'g'ri kelmaydi. Til darsida o'qituvchi 80% gapirsa o'quvchi tilni
     * O'RGANMAYDI — demak `participation` og'irroq. Gumanitarda "to'g'ri
     * javob" yo'q, dars faqat savol bilan yashaydi — demak `questioning`
     * og'irroq. Matematikada esa qo'rquv aynan xato jazolanganda tug'iladi —
     * demak `error_climate` og'irroq.
     *
     * Ro'yxatda yo'q kod uchun koeffitsient 1.0.
     */
    const PROFIL = [
        'aniq' => [
            'clarity' => 1.4, 'questioning' => 1.2, 'participation' => 0.9,
            'embedding' => 1.5, 'language_modeling' => 0.8, 'relevance' => 1.2,
            'error_climate' => 1.6, 'high_expectations' => 1.4,
            'positive_climate' => 0.9, 'negative_climate' => 0.9,
            'student_attitude' => 0.9, 'teacher_sensitivity' => 0.9,
        ],
        'til' => [
            'clarity' => 0.9, 'questioning' => 1.1, 'participation' => 1.6,
            'embedding' => 1.2, 'language_modeling' => 1.8, 'relevance' => 1.0,
            'error_climate' => 1.3, 'high_expectations' => 1.1,
            'positive_climate' => 1.1, 'negative_climate' => 1.1,
            'student_attitude' => 1.1, 'teacher_sensitivity' => 1.1,
        ],
        'gumanitar' => [
            'clarity' => 1.0, 'questioning' => 1.5, 'participation' => 1.4,
            'embedding' => 0.7, 'language_modeling' => 1.3, 'relevance' => 1.2,
            'error_climate' => 0.9, 'high_expectations' => 1.0,
            'positive_climate' => 1.1, 'negative_climate' => 1.1,
            'student_attitude' => 1.1, 'teacher_sensitivity' => 1.1,
            'time_on_task' => 0.9,
        ],
        'tabiiy' => [
            'clarity' => 1.2, 'questioning' => 1.3, 'participation' => 1.0,
            'embedding' => 0.9, 'language_modeling' => 0.9, 'relevance' => 1.5,
            'error_climate' => 1.0, 'high_expectations' => 1.1,
        ],
        'boshlangich' => [
            'clarity' => 1.1, 'questioning' => 1.0, 'participation' => 1.1,
            'embedding' => 1.3, 'language_modeling' => 1.5, 'relevance' => 1.1,
            'error_climate' => 1.4, 'high_expectations' => 0.9,
            'time_on_task' => 1.3,
            'positive_climate' => 1.5, 'negative_climate' => 1.5,
            'student_attitude' => 1.5, 'teacher_sensitivity' => 1.5,
            'concept_development' => 0.7, 'strategies' => 0.7,
        ],
        'amaliy' => [
            'clarity' => 0.8, 'questioning' => 0.7, 'participation' => 1.0,
            'embedding' => 1.4, 'language_modeling' => 0.6, 'relevance' => 1.0,
            'error_climate' => 1.1, 'time_on_task' => 1.3,
            'positive_climate' => 1.2, 'negative_climate' => 1.2,
            'student_attitude' => 1.2, 'teacher_sensitivity' => 1.2,
            'concept_development' => 0.6, 'strategies' => 0.8,
        ],
        'umumiy' => [],
    ];

    /**
     * DARS TURLARI — har turga alohida yondashuv.
     *
     * NEGA KERAK: nazorat ishida o'qituvchi tushuntirmaydi va savol bermaydi —
     * shu darsni `clarity` yoki `questioning` bo'yicha baholash o'qituvchini
     * HAQSIZ jazolaydi. Takrorlash darsida yangi tushuncha kiritilmaydi, demak
     * `concept_development` kutilmaydi.
     *
     *   `kutilmaydi` — bu turdagi darsda kategoriya BAHOLANMAYDI (majburan
     *                  `confidence = low`, ya'ni 100 ballga kirmaydi).
     *   `vazn`       — shu turda kuchaytiriladigan/pasaytiriladigan kodlar.
     *
     * Dars turini MODEL o'zi aniqlaydi (`lesson_type`) — jadvalda bunday
     * maydon yo'q va o'qituvchidan qo'shimcha ish talab qilmaymiz.
     */
    const DARS_TURLARI = [
        'yangi' => [
            'nom' => "Yangi mavzu",
            'kutilmaydi' => [],
            'vazn' => ['clarity' => 1.3, 'structuring' => 1.2,
                'concept_development' => 1.3, 'embedding' => 0.7],
        ],
        'mustahkamlash' => [
            'nom' => "Mustahkamlash / mashq",
            'kutilmaydi' => ['concept_development'],
            'vazn' => ['embedding' => 1.6, 'feedback_quality' => 1.3,
                'clarity' => 0.9, 'differentiation' => 1.3],
        ],
        'takrorlash' => [
            'nom' => "Takrorlash",
            'kutilmaydi' => ['concept_development'],
            'vazn' => ['embedding' => 1.5, 'questioning' => 1.3, 'clarity' => 0.8],
        ],
        'nazorat' => [
            'nom' => "Nazorat / test",
            'kutilmaydi' => ['clarity', 'questioning', 'activating', 'participation',
                'concept_development', 'strategies', 'differentiation', 'embedding',
                'relevance', 'language_modeling', 'feedback_quality',
                'learning_evidence'],
            'vazn' => ['management' => 1.5, 'time_on_task' => 1.5,
                'structuring' => 1.3, 'negative_climate' => 1.3,
                'error_climate' => 1.2],
        ],
        'amaliy' => [
            'nom' => "Amaliy / laboratoriya",
            'kutilmaydi' => [],
            'vazn' => ['participation' => 1.3, 'embedding' => 1.4,
                'clarity' => 0.9, 'language_modeling' => 0.8],
        ],
        'muhokama' => [
            'nom' => "Muhokama / seminar",
            'kutilmaydi' => [],
            'vazn' => ['questioning' => 1.5, 'participation' => 1.5,
                'activating' => 1.3, 'clarity' => 0.7],
        ],
    ];

    /** Dars turi kodini tozalaydi; noma'lum qiymat `yangi` ga tushadi. */
    public static function dars_turi(?string $tur): string {
        $t = strtolower(trim((string) $tur));
        return isset(self::DARS_TURLARI[$t]) ? $t : 'yangi';
    }

    /** Dars turining foydalanuvchi tilidagi nomi. */
    public static function tur_nomi(string $tur): string {
        $tur = self::dars_turi($tur);
        $kalit = 'ai_tur_' . $tur;
        if (get_string_manager()->string_exists($kalit, 'local_targetzenit')) {
            return get_string($kalit, 'local_targetzenit');
        }
        return self::DARS_TURLARI[$tur]['nom'];
    }

    /** Guruh (sinf) nomidan sinf raqami: "7-A" -> 7, "11-B" -> 11. */
    public static function sinf_raqami(string $guruh): ?int {
        return preg_match('/(\d{1,2})/', $guruh, $m) ? (int) $m[1] : null;
    }

    /**
     * Fan oilasi: fan nomi va sinfga qarab.
     *
     * 1-4 sinf HAMMA fanda `boshlangich` bo'ladi — bu yoshda yondashuv
     * fandan ko'ra yoshga ko'proq bog'liq (CLASS K-3 shu mantiqda qurilgan).
     */
    public static function fan_oila(string $fan, string $guruh = ''): string {
        $sinf = $guruh !== '' ? self::sinf_raqami($guruh) : null;
        if ($sinf !== null && $sinf >= 1 && $sinf <= 4) {
            return 'boshlangich';
        }

        $n = \core_text::strtolower(' ' . trim($fan) . ' ');
        foreach (self::FAN_OILALARI as $oila => $kalitlar) {
            foreach ($kalitlar as $k) {
                if (strpos($n, $k) !== false) {
                    return $oila;
                }
            }
        }
        return 'umumiy';
    }

    /**
     * Shu darsda baholanadigan kodlar: universal o'zak + fan moduli.
     *
     * `eski` kodlar va boshqa fan oilasining modullari tushib qoladi.
     */
    public static function kodlar(string $oila = 'umumiy'): array {
        $out = [];
        foreach (self::CATEGORIES as $kod => $k) {
            if (!empty($k['eski'])) {
                continue;
            }
            if (isset($k['fan']) && !in_array($oila, $k['fan'], true)) {
                continue;
            }
            $out[] = $kod;
        }
        return $out;
    }

    /**
     * EFFEKTIV VAZNLAR: bazaviy vazn x fan profili x dars turi profili,
     * keyin 100 ga qayta normallash.
     *
     * Fan modullari (`vazn = 0`) bu yerga tushmaydi — ular reytingga ta'sir
     * qilmaydi, faqat o'qituvchiga ko'rsatiladi.
     *
     * @return array [kod => vazn (int, yig'indisi ~100)]
     */
    public static function vaznlar(string $oila = 'umumiy', string $tur = ''): array {
        $fan_profil = self::PROFIL[$oila] ?? [];
        $tur = $tur !== '' ? self::dars_turi($tur) : '';
        $tur_profil = $tur !== '' ? (self::DARS_TURLARI[$tur]['vazn'] ?? []) : [];
        $kutilmaydi = $tur !== '' ? (self::DARS_TURLARI[$tur]['kutilmaydi'] ?? []) : [];

        $xom = [];
        foreach (self::CATEGORIES as $kod => $k) {
            if ($k['vazn'] <= 0 || !empty($k['eski'])) {
                continue;   // fan moduli va eski kodlar 100 ballga kirmaydi
            }
            if (in_array($kod, $kutilmaydi, true)) {
                continue;   // bu turdagi darsda baholanmaydi
            }
            // Ikki koeffitsient KO'PAYTIRILADI, lekin ko'paytma cheklanadi:
            // 1.4 (fan) x 1.3 (dars turi) = 1.82 bo'lib, bitta mezon 18% ga
            // chiqib ketardi. Hech bir mezon umumiy ballni yolg'iz
            // belgilamasligi kerak — 23 kategoriyaning ma'nosi shunda.
            $kf = ($fan_profil[$kod] ?? 1.0) * ($tur_profil[$kod] ?? 1.0);
            $xom[$kod] = $k['vazn'] * max(0.5, min(1.6, $kf));
        }

        $jami = array_sum($xom);
        if ($jami <= 0) {
            return [];
        }

        // 100 ga normallash. Yaxlitlash qoldig'i eng katta vaznga qo'shiladi,
        // shunda yig'indi aniq 100 bo'ladi va ekranda "99%" ko'rinmaydi.
        $out = [];
        foreach ($xom as $kod => $v) {
            $out[$kod] = (int) round($v / $jami * 100);
        }
        $farq = 100 - array_sum($out);
        if ($farq !== 0 && $out) {
            arsort($out);
            $eng = array_key_first($out);
            $out[$eng] += $farq;
        }
        return $out;
    }

    /** Kategoriyaga ishonish uchun kerak darslar soni (Praetorius 2014). */
    public static function min_n(string $kod): int {
        return (int) (self::CATEGORIES[$kod]['min_n'] ?? 1);
    }

    /**
     * Vaznli xalqaro o'rtacha — "odatdagi dars" necha foiz oladi.
     *
     * Argumentsiz chaqirilsa bazaviy vaznlar bilan hisoblaydi (eski
     * chaqiruvlar shuning uchun o'zgarmay ishlaydi).
     */
    public static function norm_overall(string $oila = 'umumiy', string $tur = ''): int {
        $vaznlar = self::vaznlar($oila, $tur);
        $y = 0;
        $v = 0;
        foreach ($vaznlar as $kod => $vazn) {
            $y += self::CATEGORIES[$kod]['norm'] * $vazn;
            $v += $vazn;
        }
        return $v ? (int) round($y / $v) : 0;
    }

    /**
     * INDIKATORDAN BALL: `hisob => true` bo'lgan kategoriyalar bali
     * modeldan OLINMAYDI, `metrics` raqamlaridan shu yerda hisoblanadi.
     *
     * NEGA: LLM'dan to'g'ridan-to'g'ri abstrakt ball so'ralganda inson
     * koderlari bilan korrelyatsiya r = .04 chiqqan (arXiv 2310.01132).
     * Raqam sanash esa modelga yaxshi topshiriq. Shunda ball
     * takrorlanuvchi bo'ladi va "nega menga shu ball qo'yildi" degan
     * savolga aniq javob bor.
     *
     * @return int|null null = metrics'da kerakli raqam yo'q (modelning
     *                  o'z bali ishlatiladi)
     */
    public static function indikator_ball(string $kod, array $m): ?int {
        $son = function ($kalit) use ($m) {
            return isset($m[$kalit]) && is_numeric($m[$kalit]) ? (float) $m[$kalit] : null;
        };
        $chegara = fn($v) => (int) max(0, min(100, round($v)));

        switch ($kod) {
            case 'time_on_task':
                // To'g'ridan-to'g'ri: darsning necha foizi o'quv ishida o'tdi
                $v = $son('on_task_pct');
                return $v === null ? null : $chegara($v);

            case 'participation':
                // Ikki narsa: nutq o'quvchilarga qanchalik berilgan va u
                // nechta boshga TAQSIMLANGAN. Faqat ulush yetarli emas —
                // 30% nutq bitta o'quvchida bo'lsa, sinf jim o'tirgan.
                $oquvchi = $son('student_talk_pct');
                $turli = $son('students_addressed');
                if ($oquvchi === null && $turli === null) {
                    return null;
                }
                // 30% o'quvchi nutqi = 100 ball (TeachFX: o'qituvchi odatda
                // 70-80% gapiradi, ya'ni 20-30% xalqaro amaliy maksimum)
                $a = $oquvchi === null ? null : min(100, $oquvchi / 30 * 100);
                // 12 turli o'quvchi = 100 ball
                $b = $turli === null ? null : min(100, $turli / 12 * 100);
                $qiymatlar = array_filter([$a, $b], fn($x) => $x !== null);
                return $chegara(array_sum($qiymatlar) / count($qiymatlar));

            case 'questioning':
                // Uch komponent: ochiq savol ulushi, kutish vaqti, qamrov
                $ochiq = $son('open_questions');
                $jami = $son('questions_total');
                $kutish = $son('wait_time_avg_sec');
                $turli = $son('students_addressed');
                $qism = [];
                if ($jami !== null && $jami > 0 && $ochiq !== null) {
                    // 40% ochiq savol = 100 ball (GTT normasi ~35%)
                    $qism[] = min(100, $ochiq / $jami / 0.40 * 100);
                }
                if ($kutish !== null) {
                    // 3 sekund = 100 ball (tadqiqotlardagi tavsiya)
                    $qism[] = min(100, $kutish / 3 * 100);
                }
                if ($turli !== null) {
                    $qism[] = min(100, $turli / 12 * 100);
                }
                return $qism ? $chegara(array_sum($qism) / count($qism)) : null;

            case 'negative_climate':
                // TESKARI: har epizod 20 ball oladi. 0 epizod = 100.
                $n = $son('negative_episodes');
                return $n === null ? null : $chegara(100 - $n * 20);
        }
        return null;
    }
    public static function enabled(): bool {
        return (bool) get_config('local_targetzenit', 'aienabled')
            && trim((string) get_config('local_targetzenit', 'geminikey')) !== '';
    }

    /**
     * Tahlil kutayotgan yozuvlar (audio bor, tahlil yo'q).
     *
     * Xato bergan yozuvga DARHOL qayta urinilmaydi — 1 soat kutiladi.
     * Aks holda doimiy xato (masalan fayl buzuq) har 15 daqiqada kvotani
     * behuda yeb ketardi.
     */
    public static function pending(int $limit): array {
        global $DB;
        // KREDIT/KVOTA PAUZASI (2026-12-01): 402 kelganda butun quvur
        // to'xtaydi. Aks holda har 15 daqiqalik yurish navbatdagi hamma
        // yozuvni tugagan hisobga bekorga urib chiqadi.
        if ((int) get_config('local_targetzenit', 'aipauseuntil') > time()) {
            return [];
        }
        // KESILGAN YOZUV TAHLILGA OLINMAYDI (2026-11-11): yozuv oynasi fonda
        // muzlab qolganda ovoz 3 daqiqa, "davomiyligi" 33 daqiqa bo'lib
        // qoladi. Bunday faylning jim joylariga model dars matnini o'ylab
        // topadi. `audiblesec = 0` — eski yoki o'lchanmagan yozuv, unga
        // tegmaymiz; aks holda ovoz devor soatining yarmidan ko'p bo'lishi shart.
        //
        // `aifinal = 1` — avto-tahlil BUTUNLAY to'xtatilgan yozuv (jim dars
        // yoki urinish chegarasi tugagan). 2026-11 saboqi: jim dars "tahlil
        // qilinmagan" deb soatiga qayta-qayta PULLIK transkripsiya qilinib,
        // 26$ kreditning katta qismini yegan. Endi bunday yozuvni faqat
        // sayt ma'muri qo'lda ochadi (ajax `analyse` ichida reset).
        return $DB->get_records_select('local_targetzenit_audio',
            "status = 'ready' AND (analysis IS NULL OR analysis = '') AND filesize > 0
             AND aifinal = 0
             AND (aierror IS NULL OR aierror = '' OR timemodified < :chegara)
             AND (audiblesec = 0 OR wallsec <= 120 OR audiblesec * 2 >= wallsec)",
            ['chegara' => time() - HOURSECS],
            'timecreated ASC', '*', 0, $limit);
    }

    /** Xabar «Gemini 402 — prepaid kredit tugagan» belgisini bildiradimi. */
    public static function kreditmi(string $xabar): bool {
        return strpos($xabar, 'HTTP 402') !== false
            || stripos($xabar, 'prepayment credits') !== false;
    }

    /** Ishlatilgan model (so'rovdan keyin to'ldiriladi). */
    protected static $ishlatilgan = '';

    // ================= TOKEN SARFI JURNALI (2026-12-01) =================
    //
    // 26$ hodisasining saboqi: sarf KO'RINMAS edi — qaysi dars qancha
    // yeganini hech kim bilmasdi. Endi HAR muvaffaqiyatli so'rovning token
    // hisobi bazaga yoziladi, hisobot `aisarf.php` (faqat sayt ma'muri).

    /**
     * Joriy so'rovning konteksti — `call()` jurnalga shu bilan yozadi.
     * So'rovdan OLDIN `kontekst()` bilan to'ldiriladi.
     */
    protected static $kontekst = ['lessonid' => null, 'maqsad' => '', 'audiosek' => 0];

    /** Keyingi so'rov(lar) nima uchun ketayotganini belgilash. */
    protected static function kontekst(?int $lessonid, string $maqsad, int $audiosek = 0): void {
        self::$kontekst = ['lessonid' => $lessonid, 'maqsad' => $maqsad, 'audiosek' => $audiosek];
    }

    /**
     * Javobdan token sonlarini ajratish.
     *
     * API javob shakli o'zgarishiga chidamli: ma'lum kalitlar rekursiv
     * qidiriladi (generateContent'dagi usageMetadata ham, interactions
     * uslubidagi usage ham). Takror uchragan qiymatdan KATTASI olinadi —
     * ichma-ich takrorda ikki marta qo'shilib ketmasin.
     *
     * @return array ['in' => int, 'out' => int, 'think' => int, 'total' => int]
     */
    public static function usage_oqi(string $raw): array {
        $top = ['in' => 0, 'out' => 0, 'think' => 0, 'total' => 0];
        $j = json_decode($raw, true);
        if (!is_array($j)) {
            return $top;
        }
        $xarita = [
            'prompttokencount' => 'in', 'inputtokens' => 'in', 'prompttokens' => 'in',
            'candidatestokencount' => 'out', 'outputtokens' => 'out', 'completiontokens' => 'out',
            'thoughtstokencount' => 'think', 'thinkingtokens' => 'think', 'reasoningtokens' => 'think',
            'totaltokencount' => 'total', 'totaltokens' => 'total',
        ];
        $yur = function ($a) use (&$yur, &$top, $xarita) {
            foreach ($a as $k => $v) {
                if (is_array($v)) {
                    $yur($v);
                } else if (is_numeric($v)) {
                    $kalit = str_replace('_', '', strtolower((string) $k));
                    if (isset($xarita[$kalit])) {
                        $top[$xarita[$kalit]] = max($top[$xarita[$kalit]], (int) $v);
                    }
                }
            }
        };
        $yur($j);
        if (!$top['total']) {
            $top['total'] = $top['in'] + $top['out'] + $top['think'];
        }
        return $top;
    }

    /** Muvaffaqiyatli so'rov sarfini bazaga yozish. Jurnal tahlilni YIQITMAYDI. */
    protected static function sarf_yoz(string $model, string $raw): void {
        global $DB;
        try {
            $u = self::usage_oqi($raw);
            $DB->insert_record('local_targetzenit_aiusage', (object) [
                'lessonid' => self::$kontekst['lessonid'],
                'maqsad' => \core_text::substr((string) (self::$kontekst['maqsad'] ?: 'boshqa'), 0, 20),
                'model' => \core_text::substr($model, 0, 64),
                'audiosec' => (int) self::$kontekst['audiosek'],
                'intokens' => $u['in'],
                'outtokens' => $u['out'],
                'thinktokens' => $u['think'],
                'totaltokens' => $u['total'],
                'timecreated' => time(),
            ], false);
        } catch (\Throwable $e) {
            debugging('local_targetzenit: sarf jurnali yozilmadi — ' . $e->getMessage(),
                DEBUG_DEVELOPER);
        }
    }

    /**
     * Taxminiy narx (AQSh sentida emas, DOLLARda, float) — 2026 yil oxirigacha
     * amal qiladigan tariflar. Model ro'yxatda bo'lmasa null (narx chiqarilmaydi).
     * DIQQAT: 2027-01-01 dan Google tariflari 2 baravar oshadi — shu jadvalni
     * yangilash kerak.
     */
    const NARXLAR = [
        'gemini-3.8-flash' => ['in' => 0.75, 'out' => 3.75],
        'gemini-3.5-flash-lite' => ['in' => 0.30, 'out' => 2.50],
    ];

    /** Bitta yozuv (yoki yig'indi) uchun taxminiy narx, $. */
    public static function narx(string $model, int $in, int $out, int $think): ?float {
        $t = self::NARXLAR[$model] ?? null;
        if (!$t) {
            return null;
        }
        return $in / 1e6 * $t['in'] + ($out + $think) / 1e6 * $t['out'];
    }

    /**
     * Oxirgi `analyse()` chaqiruvi QULF band bo'lgani uchun o'tkazib
     * yuborildimi. Vazifa buni xato deb sanamasligi kerak — dars boshqa
     * jarayon tomonidan tahlil qilinmoqda.
     */
    public static $otkazildi = false;

    protected static function models(): array {
        $asosiy = trim((string) get_config('local_targetzenit', 'geminimodel')) ?: 'gemini-3.8-flash';
        $zaxira = trim((string) get_config('local_targetzenit', 'geminifallback'));
        return array_values(array_unique(array_filter([$asosiy, $zaxira])));
    }

    /**
     * Doskadagi materialni TAVSIFLASH — alohida kichik so'rov.
     *
     * NEGA ALOHIDA SO'ROV (asosiy tahlilga qo'shib yuborilmaydi):
     *   - asosiy tahlil FAQAT MATN bilan ishlaydi va u sinovdan o'tgan —
     *     unga rasm qo'shish butun quvurni xavf ostiga qo'yardi;
     *   - bu so'rov yiqilsa (tur qo'llanmasa, kvota tugasa) tahlil
     *     AUDIO BO'YICHA DAVOM ETADI, shunchaki materialni ko'rmaydi;
     *   - rasm katta promptsiz yuborilgani uchun arzon.
     *
     * Bo'lak TURI (`image`/`file`) tajriba bilan topiladi va sozlamaga
     * yozib qo'yiladi: API nomi o'zgarsa qayta topiladi, kod tegmaydi.
     *
     * @return string|null tavsif matni yoki null (o'qib bo'lmadi)
     */
    protected static function material_tavsifi(\stored_file $f, string $mavzu): ?string {
        $mime = $f->get_mimetype();
        $b64 = base64_encode($f->get_content());
        if (strlen($b64) > self::MAX_BYTES) {
            return null;
        }

        $prompt = "Bu — O'ZBEK maktabidagi darsda O'QITUVCHI DOSKADA KO'RSATGAN material"
            . ($mavzu !== '' ? " (dars mavzusi: \"{$mavzu}\")" : '') . ".\n\n"
            . "Vazifa: materialni KO'RIB, quyidagilarni qisqa va ANIQ yoz:\n"
            . "1) Turi (slayd, doska surati, mashq varaqasi, chizma, jadval, test...)\n"
            . "2) Nimalar bor: sarlavha, matn, formulalar, rasm, chizma, jadval, misollar "
            . "— nechtasi borligini ham ayt\n"
            . "3) Dars mavzusiga mos keladimi va qaysi qismi bilan bog'liq\n"
            . "4) O'quvchi uchun tushunarlimi: shrift/yozuv o'qiladimi, tartiblimi, "
            . "ortiqcha to'lib ketmaganmi\n"
            . "5) O'quvchini ishlatadigan element bormi (savol, bo'sh joy, topshiriq)\n\n"
            . "FAQAT KO'RGANINGNI yoz. Agar fayl bo'sh, o'qilmas yoki darsga aloqasi "
            . "bo'lmasa — shuni to'g'ridan-to'g'ri ayt. HECH NARSA O'YLAB TOPMA.\n"
            . "Javob 150 so'zdan oshmasin.";

        // Avval sozlamada saqlangan tur, keyin qolganlari
        $saqlangan = trim((string) get_config(self::COMPONENT_NOMI, 'aipartturi'));
        $turlar = array_values(array_unique(array_filter(array_merge(
            [$saqlangan],
            strpos($mime, 'image/') === 0 ? ['image', 'file'] : ['file', 'image', 'document']
        ))));

        foreach ($turlar as $turi) {
            try {
                $matn = trim((string) self::so_rov($prompt, $b64, $mime, false, $turi));
                if ($matn !== '') {
                    if ($turi !== $saqlangan) {
                        set_config('aipartturi', $turi, self::COMPONENT_NOMI);
                    }
                    return $matn;
                }
            } catch (\Throwable $e) {
                debugging('local_targetzenit: material turi "' . $turi . '" ishlamadi — '
                    . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return null;
    }

    /**
     * Tahlil QAYSI TILDA yozilishi kerak.
     *
     * Foydalanuvchi talabi (2026-11-16): tahlil O'QITUVCHINING Moodle
     * interfeys tilida bo'lsin — ingliz tilida ishlatsa ingliz tilida,
     * rus tilida ishlatsa rus tilida, o'zbek tilida bo'lsa o'zbekcha.
     *
     * Moodle'da `user.lang` bo'sh bo'lsa sayt tili ishlatiladi. Kod
     * `en_us`, `uz_cr` kabi qo'shimchali bo'lishi mumkin — faqat birinchi
     * ikki harfni olamiz.
     *
     * DIQQAT: kategoriya NOMLARI bu yerda tarjima qilinmaydi — ular
     * `ai_cat_*` til satrlaridan KO'RSATISH paytida olinadi, ya'ni har
     * kim o'z tilida ko'radi. Model faqat ERKIN MATNNI (xulosa, dalil,
     * tavsiya) shu tilda yozadi.
     *
     * @return array ['kod' => 'uz', 'nom' => '...', 'yozuv' => '...']
     */
    public static function tahlil_tili(?int $teacherid): array {
        global $CFG, $DB;

        $lang = '';
        if ($teacherid) {
            $lang = (string) $DB->get_field('user', 'lang', ['id' => $teacherid]);
        }
        if ($lang === '') {
            $lang = (string) ($CFG->lang ?? 'uz');
        }
        $kod = strtolower(substr($lang, 0, 2));

        $xarita = [
            'uz' => [
                'nom' => "O'ZBEK TILIDA (lotin yozuvida)",
                'yozuv' => "o'zbek tilida",
            ],
            'ru' => [
                'nom' => 'RUS TILIDA (на русском языке)',
                'yozuv' => 'на русском языке',
            ],
            'en' => [
                'nom' => 'ENGLISH (in English)',
                'yozuv' => 'in English',
            ],
        ];
        if (!isset($xarita[$kod])) {
            $kod = 'uz';
        }
        return ['kod' => $kod] + $xarita[$kod];
    }

    /** Tahlil qo'llab-quvvatlanadigan tillar. */
    const TILLAR = ['uz', 'ru', 'en'];

    /**
     * Tahlildagi ERKIN MATN maydonlarini ajratib olish (tarjima uchun).
     *
     * Faqat matn: ball, metrika va kodlar tarjima qilinmaydi — ular hamma
     * tilda BIR XIL bo'lishi SHART, aks holda ingliz va o'zbek tilida
     * boshqa-boshqa baho ko'rinardi.
     */
    protected static function matn_maydonlari(array $javob): array {
        $m = [
            'summary' => (string) ($javob['summary'] ?? ''),
            'learned' => array_values((array) ($javob['learned'] ?? [])),
            'wellbeing_notes' => array_values((array) ($javob['wellbeing_notes'] ?? [])),
            'recommendations' => array_values((array) ($javob['recommendations'] ?? [])),
            'cats' => [],
        ];
        foreach ((array) ($javob['categories'] ?? []) as $c) {
            $kod = (string) ($c['code'] ?? '');
            if ($kod === '') {
                continue;
            }
            $m['cats'][$kod] = array_filter([
                'actual_topic' => (string) ($c['actual_topic'] ?? ''),
                'evidence' => (string) ($c['evidence'] ?? ''),
                'advice' => (string) ($c['advice'] ?? ''),
            ], function ($v) {
                return $v !== '';
            });
        }
        return $m;
    }

    /**
     * Tarjima qilingan matnni tahlil massiviga qaytarib joylash.
     * Ball va metrikalar TEGILMAYDI.
     */
    protected static function matnni_joylash(array $javob, array $t): array {
        foreach (['summary', 'learned', 'wellbeing_notes', 'recommendations'] as $k) {
            if (isset($t[$k]) && $t[$k] !== '' && $t[$k] !== []) {
                $javob[$k] = $t[$k];
            }
        }
        $cats = (array) ($t['cats'] ?? []);
        foreach ((array) ($javob['categories'] ?? []) as $i => $c) {
            $kod = (string) ($c['code'] ?? '');
            if ($kod === '' || empty($cats[$kod])) {
                continue;
            }
            foreach (['actual_topic', 'evidence', 'advice'] as $k) {
                if (!empty($cats[$kod][$k])) {
                    $javob['categories'][$i][$k] = $cats[$kod][$k];
                }
            }
        }
        return $javob;
    }

    /**
     * Tahlil matnini BOSHQA TILGA o'girish — ALOHIDA so'rov.
     *
     * NEGA ALOHIDA (asosiy so'rovga qo'shib yuborilmaydi):
     *   - asosiy tahlil javobi hozir ham ~19 KB; uch tilni bitta javobga
     *     siqsak, model javob uzunligi chegarasiga urilib matnni O'RTASIDAN
     *     KESADI — transkript bilan 0.13.0 da aynan shu bo'lgan;
     *   - bu so'rov yiqilsa tahlil ASOSIY TILIDA ishlaydi, shunchaki o'sha
     *     til yo'q bo'ladi (xavfsiz degradatsiya);
     *   - faqat MATN yuboriladi, ball/metrika emas — so'rov kichik va arzon.
     *
     * @return array|null tarjima qilingan matn maydonlari yoki null
     */
    protected static function tarjima(array $javob, string $maqsad): ?array {
        $til = self::til_tavsifi($maqsad);
        if (!$til) {
            return null;
        }
        $matn = self::matn_maydonlari($javob);
        if (($matn['summary'] ?? '') === '') {
            return null;
        }

        $prompt = "Quyida O'ZBEKISTONdagi maktabda o'tilgan darsning metodik "
            . "tahlili JSON ko'rinishida berilgan.\n\n"
            . "Vazifa: QIYMATLARDAGI matnni " . $til['nom'] . " o'gir.\n\n"
            . "QAT'IY QOIDALAR:\n"
            . "- JSON TUZILISHI o'zgarmaydi: kalitlar, massiv uzunliklari, "
            . "kategoriya kodlari AYNAN o'sha qoladi;\n"
            . "- KALITLARNI tarjima qilma (summary, learned, cats, evidence... "
            . "ingliz tilida qoladi);\n"
            . "- raqam, foiz va [MM:SS] belgilarini O'ZGARTIRMA;\n"
            . "- transkriptdan olingan qo'shtirnoq ichidagi KO'CHIRMA asl tilida "
            . "qoladi, atrofidagi izoh esa " . $til['yozuv'] . " bo'ladi;\n"
            . "- hech narsa qo'shma va tushirib qoldirma — bu TARJIMA, "
            . "qayta yozish emas.\n\n"
            . "FAQAT JSON qaytar:\n"
            . json_encode($matn, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        try {
            $javobi = self::so_rov($prompt);
            return is_array($javobi) ? $javobi : null;
        } catch (\Throwable $e) {
            debugging('local_targetzenit: tarjima (' . $maqsad . ') bo\'lmadi — '
                . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /** Til kodining tavsifi (prompt uchun). */
    protected static function til_tavsifi(string $kod): ?array {
        $x = [
            'uz' => ['nom' => "O'ZBEK TILIGA (lotin yozuvida)", 'yozuv' => "o'zbek tilida"],
            'ru' => ['nom' => 'RUS TILIGA (на русский язык)', 'yozuv' => 'на русском языке'],
            'en' => ['nom' => 'ENGLISH (into English)', 'yozuv' => 'in English'],
        ];
        return $x[$kod] ?? null;
    }

    /** Model ro'yxati bo'yicha so'rov: biri yiqilsa keyingisi sinaladi. */
    protected static function so_rov(string $prompt, ?string $b64 = null,
                                     ?string $mime = null, bool $json = true,
                                     string $turi = 'audio') {
        $oxirgi = '';
        foreach (self::models() as $m) {
            try {
                $natija = self::call($m, $prompt, $b64, $mime, $json, $turi);
                self::$ishlatilgan = $m;
                return $natija;
            } catch (\Throwable $e) {
                $oxirgi = $e->getMessage();
                if (self::kreditmi($oxirgi)) {
                    // 402 — hisobdagi pul tugagan. Zaxira model ham SHU hisobda
                    // ishlaydi, unga o'tish befoyda so'rovni isrof qiladi.
                    throw $e;
                }
                continue;
            }
        }
        throw new \RuntimeException($oxirgi ?: 'Model javob bermadi');
    }

    /**
     * Bitta yozuvni tahlil qiladi. IKKI BOSQICHDA:
     *   1) audio 5 daqiqalik bo'laklarga bo'linib, har biri alohida matnga o'giriladi
     *   2) to'liq matn (audiosiz) bo'yicha tahlil qilinadi
     *
     * NEGA SHUNDAY: 45 daqiqalik darsni bitta so'rovda so'rasak, modelning javob
     * uzunligi chegarasiga urilib, transkript O'RTASIDAN KESILADI — matn chala
     * qoladi va tahlil ham shunga yarasha noto'g'ri chiqadi. Bo'lak-bo'lak
     * so'rasak, har bir javob kichik bo'ladi va hech narsa tushib qolmaydi.
     */
    public static function analyse(\stdClass $audio): bool {
        global $DB;

        self::$otkazildi = false;

        // Doimiy yopilgan yozuv (jim dars / urinish chegarasi) — qo'lda ochish
        // ajax `analyse` ichida, u aifinal'ni reset qilib keyin navbatga qo'yadi.
        if (!empty($audio->aifinal)) {
            self::$otkazildi = true;
            return false;
        }
        // Kredit/kvota pauzasi — urinish befoyda, yozuv navbatda qolaveradi.
        if ((int) get_config('local_targetzenit', 'aipauseuntil') > time()) {
            self::$otkazildi = true;
            return false;
        }

        // ============ QULF: bitta darsni IKKI jarayon tahlil qilmasin
        //
        // 2026-11-12 da prodda topilgan ildiz sabab: `analyse_one` (yozuv
        // tugashi bilan darhol) va `analyse_audio` (har 15 daqiqada) BIR XIL
        // darsni bir vaqtda tahlil qilardi — chunki tahlil 2-6 daqiqa davom
        // etadi va o'sha paytda `analysis` hali NULL, ya'ni cron uni ham
        // "navbatda" deb oladi.
        //
        // Ikkisi BITTA vaqtinchalik papkani ishlatardi; birinchi tugagani
        // `finally` blokida papkani tozalab, ikkinchisining segment fayllarini
        // o'chirib yuborardi. Natijada `file_get_contents()` false qaytarib,
        // modelga BO'SH audio ketardi:
        //   "Gemini HTTP 400 ... hajm=0.0MB: invalid argument"
        // va BUTUN darsning tahlili yiqilardi. Jurnalda isbot: har bir 400
        // aynan ustma-ust tushgan juftlikda bo'lgan.
        $qulfzavod = \core\lock\lock_config::get_lock_factory('local_targetzenit_ai');
        $qulf = $qulfzavod->get_lock('lesson_' . (int) $audio->lessonid, 0);
        if (!$qulf) {
            self::$otkazildi = true;
            debugging('local_targetzenit: dars ' . $audio->lessonid
                . ' tahlili o\'tkazib yuborildi — boshqa jarayon ishlayapti',
                DEBUG_DEVELOPER);
            return false;
        }

        try {
            return self::analyse_locked($audio);
        } finally {
            $qulf->release();
        }
    }

    /** Qulf ostidagi haqiqiy tahlil (`analyse()` dan chaqiriladi). */
    protected static function analyse_locked(\stdClass $audio): bool {
        global $DB;

        $dars = $DB->get_record('local_targetzenit_lesson', ['id' => $audio->lessonid]);
        if (!$dars) {
            return self::fail($audio, 'Dars topilmadi');
        }
        $context = \context_course::instance($dars->courseid, IGNORE_MISSING);
        if (!$context) {
            return self::fail($audio, 'Kurs topilmadi');
        }

        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, audio::COMPONENT, audio::FILEAREA,
            $audio->lessonid, 'itemid', false);
        $file = $files ? reset($files) : null;
        if (!$file) {
            return self::fail($audio, 'Audio fayl topilmadi');
        }

        $mime = self::audio_mime($audio, $file);
        $course = $DB->get_record('course', ['id' => $dars->courseid], 'id, fullname, idnumber');

        // Faylni vaqtinchalik papkaga chiqaramiz (ffmpeg fayl bilan ishlaydi)
        // Papka HAR YURISH uchun ALOHIDA: qulf bo'lsa ham ikki jarayon bir
        // papkani bo'lishmasligi KAFOLATLANADI (ikki qatlamli himoya).
        $ish = make_temp_directory('local_targetzenit/ai/' . $audio->lessonid
            . '-' . getmypid() . '-' . substr(md5((string) microtime(true)), 0, 6));
        $asl = $ish . '/asl.' . pathinfo($file->get_filename(), PATHINFO_EXTENSION);
        $file->copy_content_to($asl);

        try {
            // ---------- 1-bosqich: bo'lak-bo'lak transkripsiya
            $bolaklar = self::split($asl, $ish);
            $daq = (int) (get_config('local_targetzenit', 'aisegmentminutes') ?: 5);

            $qismlar = [];
            $eshitilgan = 0;
            $jim = 0;
            $xatolar = 0;
            $oxirgixato = '';
            foreach ($bolaklar as $i => $yol) {
                if (filesize($yol) > self::MAX_BYTES) {
                    continue;   // g'ayrioddiy katta bo'lak — o'tkazamiz
                }
                $boshlanish = $i * $daq * 60;
                $belgi = sprintf('[%02d:%02d]', intdiv($boshlanish, 60), $boshlanish % 60);

                // JIM BO'LAK MODELGA YUBORILMAYDI. Sabab yuqorida
                // `ovoz_bormi()` izohida: bo'sh audio berilsa model dars
                // matnini o'ylab topadi. Bu tekshiruv tokenni ham tejaydi.
                list($bor, $izoh, $ovozsek) = self::ovoz_bormi($yol);
                if (!$bor) {
                    $jim++;
                    $qismlar[] = $belgi . "\n(jimlik — bu oraliqda ovoz yozilmagan"
                        . ($izoh ? ': ' . $izoh : '') . ')';
                    continue;
                }

                // BO'LAK XATOSI BUTUN TAHLILNI O'LDIRMASIN.
                //
                // 2026-11-12 da prodda: bitta bo'lakda zaxira model
                // "HTTP 400: invalid argument" qaytardi va istisno butun
                // tsikldan chiqib ketdi — 36 daqiqalik darsning 7 ta SOG'LOM
                // bo'lagi ham behuda ketdi, tahlil umuman bo'lmadi.
                // Endi xato FAQAT o'sha bo'lakni yo'qotadi.
                //
                // Sarf jurnali uchun: shu bo'lakning taxminiy davomiyligi
                // (oxirgi bo'lak qisqaroq bo'lishi mumkin).
                $bolaksek = (int) min($daq * 60,
                    max(0, (int) $audio->duration - $boshlanish)) ?: $daq * 60;
                self::kontekst((int) $audio->lessonid, 'transcribe', $bolaksek);
                try {
                    $matn = trim((string) self::so_rov(
                        self::prompt_transcribe($boshlanish, $daq, $ovozsek),
                        base64_encode(file_get_contents($yol)),
                        $mime,
                        false
                    ));
                } catch (\Throwable $e) {
                    if (self::kreditmi($e->getMessage())) {
                        // Kredit tugagan — qolgan bo'laklarni urish behuda,
                        // tashqi catch butun quvurni pauzaga qo'yadi.
                        throw $e;
                    }
                    $xatolar++;
                    $oxirgixato = $e->getMessage();
                    debugging('local_targetzenit: ' . $belgi . ' bo\'lagi o\'qilmadi — '
                        . $oxirgixato, DEBUG_DEVELOPER);
                    $qismlar[] = $belgi . "\n(bu bo'lak o'qilmadi — texnik xato)";
                    continue;
                }

                // Model o'zi "audio yo'q" deb aytgan holatlar ham bor —
                // ularni nutq deb sanamaymiz.
                if ($matn === '' || preg_match('/^\(?jimlik\)?$/ui', $matn)
                        || preg_match('/audio\s+(fayl|yo|taqdim|biriktir)/ui', $matn)) {
                    $jim++;
                    $qismlar[] = $belgi . "\n(jimlik — bu oraliqda ovoz yozilmagan)";
                    continue;
                }

                $eshitilgan++;
                $qismlar[] = $belgi . "\n" . $matn;
            }

            if (!$eshitilgan) {
                // Sababni ANIQ yozamiz: jimlikmi yoki texnik xatomi.
                // JIMLIK — DOIMIY HUKM (2026-12-01 foydalanuvchi talabi):
                // jim darsga avto qayta urinilmaydi, chunki har urinish pullik
                // va natija o'zgarmaydi. Kerak bo'lsa admin qo'lda yurgizadi.
                if (!$xatolar) {
                    return self::fail($audio,
                        "🔇 Dars yozuvi jim — tahlil qilinmadi ({$jim} bo'lak jim). "
                        . "Avto qayta urinilmaydi; faqat administrator qo'lda yurgiza oladi.",
                        true, false);
                }
                return self::fail($audio, sprintf(
                    'Birorta bo\'lak o\'qilmadi (%d jim, %d xato). Oxirgi xato: %s',
                    $jim, $xatolar, $oxirgixato));
            }

            // YETARLI QOPLAMA TEKSHIRUVI: yozuvning yarmidan ko'pi jim bo'lsa,
            // qolgan qismiga qarab butun darsga baho berish NOTO'G'RI. Transkript
            // saqlanadi (eshitilgani ko'rinib turadi), lekin BAHO BERILMAYDI.
            // Bir qism bo'lak texnik xato bergan bo'lsa — buni YASHIRMAYMIZ:
            // tahlil chala dalilga tayangani ko'rinib turishi kerak.
            if ($xatolar) {
                $audio->warning = \core_text::substr(trim((string) $audio->warning . ' '
                    . sprintf('%d bo\'lak o\'qilmadi (texnik xato)', $xatolar)), 0, 255);
                $DB->update_record('local_targetzenit_audio', $audio);
            }

            $jami = $eshitilgan + $jim + $xatolar;
            if ($jami > 1 && $eshitilgan < $jami / 2) {
                self::save_transcript_only($audio, implode("\n\n", $qismlar));
                // DOIMIY HUKM: yozuvning yarmidan ko'pi jim — qayta urinish
                // natijani o'zgartirmaydi, faqat pulni yeydi (har urinishda
                // ovozli bo'laklar QAYTA transkripsiya qilinardi). Transkript
                // saqlangan — eshitilgan qismi sahifada ko'rinib turadi.
                return self::fail($audio, sprintf(
                    "🔇 Yozuvning faqat %d/%d bo'lagida ovoz bor — baho berilmadi. "
                    . "Avto qayta urinilmaydi; faqat administrator qo'lda yurgiza oladi.",
                    $eshitilgan, $jami), true, false);
            }

            $transkript = implode("\n\n", $qismlar);

            // ---------- 1.5-bosqich: DOSKADAGI MATERIAL
            //
            // AI darsni faqat eshitadi, doskani ko'rmaydi — shuning uchun
            // o'qituvchi biriktirgan slayd/rasm/PDF ni SHU YERDA ko'rib,
            // tavsifini tahlilga qo'shib beramiz. Aks holda tahlil
            // "ko'rgazmali vositalardan foydalanmadingiz" deb nohaq
            // yozib qo'yardi (2026-11-11 foydalanuvchi shikoyati).
            $materialbloki = null;
            $materialtavsif = null;
            $mfayl = material::get((int) $audio->lessonid, $context);
            if ($mfayl) {
                self::kontekst((int) $audio->lessonid, 'material');
                $nom = $mfayl->get_filename() . ' (' . material::tur_nomi($mfayl) . ')';
                if (material::korinadimi($mfayl)) {
                    $materialtavsif = self::material_tavsifi($mfayl,
                        trim((string) $dars->topic));
                }
                if ($materialtavsif !== null) {
                    $materialbloki = "O'qituvchi darsda doskada ko'rsatgan materialni "
                        . "BIRIKTIRGAN va u KO'RIB CHIQILDI.\nFayl: {$nom}\n"
                        . "Materialning tavsifi:\n{$materialtavsif}";
                } else {
                    $materialbloki = "O'qituvchi darsda doskada ko'rsatgan materialni "
                        . "BIRIKTIRGAN: {$nom}. Bu turning MAZMUNI o'qilmadi, lekin "
                        . "ko'rgazmali material ISHLATILGANI ANIQ.";
                }
            }

            // ---------- 2-bosqich: to'liq matn bo'yicha tahlil (audiosiz)
            //
            // TIL: tahlilni o'qituvchi o'qiydi, shuning uchun uning Moodle
            // interfeys tilida yoziladi. Yozuvni kim boshlagani
            // (`audio.teacherid`) aniqrog'i — dars qatorini boshqa odam
            // yaratgan bo'lishi mumkin.
            $til = self::tahlil_tili((int) ($audio->teacherid ?: $dars->teacherid));
            self::kontekst((int) $audio->lessonid, 'analyse');
            $javob = self::so_rov(self::prompt_analyse($dars, $course, $transkript,
                $materialbloki, $til));
            $javob['transcript'] = $transkript;
            $javob['_til'] = $til['kod'];
            $javob['materialdesc'] = $materialtavsif;

            // Fan oilasi: promptga ham, vazn profiliga ham shu kerak
            $oila = 'umumiy';
            if ($course) {
                $q = explode('::', (string) $course->idnumber);
                $oila = self::fan_oila($q[2] ?? $course->fullname, $q[1] ?? '');
            }
            return self::save($audio, $javob, self::$ishlatilgan, $oila);

        } catch (\Throwable $e) {
            if (self::kreditmi($e->getMessage())) {
                // Prepaid kredit tugagan — BUTUN quvur 1 soatga to'xtaydi
                // (pending() shu sozlamani tekshiradi). Bu darsning aybi
                // emas: urinish sanalmaydi, kredit to'ldirilgach o'z-o'zidan
                // davom etadi.
                set_config('aipauseuntil', time() + HOURSECS, 'local_targetzenit');
                return self::fail($audio,
                    'AI krediti tugagan (402) — to\'ldirilgach tahlil o\'zi davom etadi',
                    false, false);
            }
            return self::fail($audio, $e->getMessage());
        } finally {
            foreach (glob($ish . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($ish);
        }
    }

    /**
     * Bo'lakda eshitiladigan nutq bormi?
     *
     * NEGA KERAK (2026-11-11, dars 159): yozuv oynasi muzlab qolgani uchun
     * faylning 30 daqiqasi bo'sh edi. ffmpeg uni 5 daqiqalik bo'laklarga
     * kesganda har biri ~600 bayt — faqat sarlavha — bo'lib chiqdi, va Gemini
     * o'sha bo'sh bo'laklar uchun butun bir dars matnini O'YLAB TOPDI
     * (7-sinf algebra, 8-sinf fizika). Shuning uchun bo'lak modelga
     * yuborilishidan OLDIN o'lchanadi.
     *
     * Ikki mezon: (a) dekodlangan ovoz uzunligi, (b) o'rtacha ovoz darajasi.
     * -50 dB dan past = tinch xona shovqini ham emas, raqamli jimlik.
     *
     * @return array [eshitiladimi, izoh, o'lchangan ovoz soniyasi yoki null]
     */
    protected static function ovoz_bormi(string $yol): array {
        // 1) BAYT POLI — eng ishonchli tekshiruv, ffmpeg'ga bog'liq emas.
        //
        // 24 kbps da 1 soniya ~3 KB. Shundan kichik bo'lak faqat konteyner
        // sarlavhasidan iborat bo'ladi (webm'da ~600 bayt) va uni modelga
        // yuborsak "HTTP 400: invalid argument" qaytadi — 2026-11-12 da
        // prodda aynan shunday bo'ldi (`hajm=0.0MB` xatosi).
        $hajm = (int) @filesize($yol);
        if ($hajm < self::MIN_BOLAK_BAYT) {
            return [false, sprintf('%d bayt — bo\'sh bo\'lak', $hajm), 0.0];
        }

        $sek = audio::audio_seconds($yol);
        if ($sek !== null && $sek < 3) {
            return [false, sprintf('%.1f s ovoz', $sek), $sek];
        }

        // O'LCHAB BO'LMAGAN KICHIK bo'lakni YUBORMAYMIZ.
        // Avval bu holatda "yuboramiz" deb qaytarilardi va aynan shu teshik
        // orqali buzuq parchalar API'ga yetib borardi.
        if ($sek === null && $hajm < 102400) {
            return [false, sprintf('%d bayt, o\'lchab bo\'lmadi', $hajm), null];
        }

        $ffmpeg = self::ffmpeg();
        if (!$ffmpeg) {
            return [true, '', $sek];      // katta fayl, o'lchov yo'q — yuboramiz
        }
        $cmd = escapeshellcmd($ffmpeg) . ' -hide_banner -nostats -i ' . escapeshellarg($yol)
            . ' -af volumedetect -f null - 2>&1';
        $chiqish = [];
        @exec($cmd, $chiqish);
        if (preg_match('/mean_volume:\s*(-?[\d.]+) dB/', implode("\n", (array) $chiqish), $m)) {
            $db = (float) $m[1];
            if ($db < -50) {
                return [false, sprintf('%.0f dB — jimlik', $db), $sek];
            }
        }
        return [true, '', $sek];
    }

    /** ffmpeg yo'li (sozlamadan yoki tizimdan). */
    protected static function ffmpeg(): ?string {
        $yol = trim((string) get_config('local_targetzenit', 'ffmpegpath'));
        if ($yol && is_executable($yol)) {
            return $yol;
        }
        foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'] as $n) {
            if (is_executable($n)) {
                return $n;
            }
        }
        return null;
    }

    /**
     * Audioni N daqiqalik bo'laklarga ajratadi.
     * ffmpeg bo'lmasa — bitta bo'lak qaytaradi (eski xatti-harakat).
     */
    protected static function split(string $asl, string $ish): array {
        $ffmpeg = self::ffmpeg();
        $daq = (int) (get_config('local_targetzenit', 'aisegmentminutes') ?: 5);

        if (!$ffmpeg || $daq < 1) {
            return [$asl];
        }

        $ext = pathinfo($asl, PATHINFO_EXTENSION) ?: 'webm';
        $namuna = $ish . '/qism_%03d.' . $ext;

        // -c copy: qayta kodlash yo'q — tez va sifat yo'qolmaydi
        $cmd = escapeshellcmd($ffmpeg) . ' -hide_banner -loglevel error -y'
            . ' -i ' . escapeshellarg($asl)
            . ' -f segment -segment_time ' . ($daq * 60)
            . ' -c copy ' . escapeshellarg($namuna) . ' 2>&1';
        @exec($cmd, $chiqish, $kod);

        $bolaklar = glob($ish . '/qism_*.' . $ext) ?: [];
        sort($bolaklar, SORT_STRING);

        if ($kod !== 0 || !$bolaklar) {
            debugging('local_targetzenit: ffmpeg bo\'lolmadi — bitta bo\'lak bilan davom etamiz. '
                . implode(' ', (array) $chiqish), DEBUG_DEVELOPER);
            return [$asl];
        }
        return $bolaklar;
    }

    /**
     * Audio MIME turi.
     *
     * DIQQAT: `$file->get_mimetype()` ISHLATILMAYDI — Moodle `.webm` ni
     * **video/webm** deb belgilaydi (filetypes.php), biz esa uni `audio` turi
     * sifatida yuboramiz va Gemini "invalid argument" (HTTP 400) qaytaradi.
     * Shuning uchun brauzer bergan turni (audio::start da saqlangan) olamiz,
     * u bo'lmasa kengaytmadan aniqlaymiz.
     */
    protected static function audio_mime(\stdClass $audio, \stored_file $file): string {
        $ruxsat = [
            'audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp3', 'audio/wav',
            'audio/aac', 'audio/flac', 'audio/m4a', 'audio/opus', 'audio/aiff',
        ];

        $m = strtolower(trim((string) ($audio->mimetype ?? '')));
        if (in_array($m, $ruxsat, true)) {
            return $m;
        }

        $ext = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        $xarita = [
            'webm' => 'audio/webm',
            'ogg' => 'audio/ogg',
            'oga' => 'audio/ogg',
            'm4a' => 'audio/m4a',
            'mp4' => 'audio/m4a',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'aac' => 'audio/aac',
            'flac' => 'audio/flac',
        ];
        return $xarita[$ext] ?? 'audio/webm';
    }

    /**
     * Transkripsiya so'rovi — FAQAT matn, tahlil yo'q.
     *
     * Javob kichik bo'lgani uchun model uni oxirigacha yozadi; bitta uzun
     * so'rovda esa javob chegarasiga urilib, matn o'rtasidan kesilardi.
     */
    protected static function prompt_transcribe(int $boshlanish, int $daqiqa,
                                                ?float $ovozsek = null): string {
        $dan = sprintf('%02d:%02d', intdiv($boshlanish, 60), $boshlanish % 60);

        // Bo'lakda ovoz oz bo'lsa (qolgani jimlik) — buni MODELGA AYTAMIZ.
        // Aks holda u "5 daqiqalik bo'lak" deb o'ylab, bo'sh joyni o'zi
        // to'ldirib yuborishga urinadi (2026-11-11 saboqi).
        $qoshimcha = '';
        if ($ovozsek !== null && $ovozsek < $daqiqa * 60 * 0.5) {
            $qoshimcha = sprintf(
                "\n\nDIQQAT: bu bo'lakda jami ~%d soniya ovoz bor, qolgani JIMLIK "
                . "(yozuv uzilgan). Faqat eshitilgan o'sha qisqa qismni yoz — "
                . "bo'lakni \"to'ldirish\" uchun hech narsa qo'shma.",
                max(1, (int) round($ovozsek)));
        }

        return "Bu — O'ZBEK maktabidagi darsning {$dan} dan boshlanadigan "
            . "{$daqiqa} daqiqalik bo'lagi.\n\n"
            . "Vazifa: audioni SO'ZMA-SO'Z matnga o'girib ber. Boshqa hech narsa yozma — "
            . "na izoh, na tahlil, na sarlavha.\n\n"
            . "Qoidalar:\n"
            . "- Har gapni kim aytganini belgila: \"O'qituvchi:\" yoki \"O'quvchi:\" "
            . "(ismi eshitilsa \"O'quvchi (Aziz):\")\n"
            . "- HECH NARSANI tushirib qoldirma va qisqartirma — qisqa javoblar, "
            . "takroriy so'zlar, to'xtalishlar ham yozilsin\n"
            . "- Eshitilmagan joyni [eshitilmadi] deb belgila, taxmin qilma\n"
            . "- Ingliz tilida aytilgan joylarni ingliz tilida qoldir\n"
            . "- Bo'lak oxirigacha yoz, o'rtada to'xtama\n\n"
            // 2026-11-11: jim bo'lak berilganda model DARS MATNINI O'YLAB TOPGAN
            // (7-sinf algebra, 8-sinf fizika) va zavuch soxta bahoni o'qigan.
            // Shuning uchun taqiq PROMPTDA ham qat'iy yozilgan — jim bo'lak
            // endi bu yergacha kelmaydi, lekin himoya ikki qatlamli bo'lsin.
            . "ENG MUHIM QOIDA: faqat HAQIQATAN ESHITILGAN narsani yoz. "
            . "Agar bu bo'lakda nutq bo'lmasa, jimlik bo'lsa yoki audio bo'sh bo'lsa — "
            . "javob sifatida FAQAT `(jimlik)` deb yoz va BOSHQA HECH NARSA qo'shma. "
            . "Dars qanday o'tishi mumkinligini TASAVVUR QILIB YOZISH QAT'IYAN TAQIQLANADI: "
            . "bu o'qituvchiga nohaq baho berilishiga olib keladi."
            . $qoshimcha;
    }

    /**
     * Tahlil so'rovi — AUDIOSIZ, tayyor matn bo'yicha. Natija QAT'IY JSON.
     *
     * Prompt `CATEGORIES` dan QURILADI: kategoriya qo'shilsa yoki uning
     * `talab` matni o'zgarsa, prompt o'zi yangilanadi. Avval ro'yxat promptda
     * qo'lda yozilgan edi va jadval bilan ajralib ketish xavfi bor edi.
     */
    protected static function prompt_analyse(\stdClass $dars, ?\stdClass $course,
                                             string $transkript,
                                             ?string $material = null,
                                             ?array $til = null): string {
        $til = $til ?: ['kod' => 'uz', 'nom' => "O'ZBEK TILIDA (lotin yozuvida)",
                        'yozuv' => "o'zbek tilida"];
        $mavzu = trim((string) $dars->topic);
        $kurs = $course ? $course->fullname : '';

        // Kurs idnumber: "<yil>::<guruh>::<fan>" — fan va sinfni shundan ajratamiz
        $guruh = '';
        $fan = '';
        if ($course && !empty($course->idnumber)) {
            $qism = explode('::', $course->idnumber);
            $guruh = $qism[1] ?? '';
            $fan = $qism[2] ?? '';
        }
        if ($fan === '' && $kurs !== '') {
            $fan = $kurs;   // idnumber bo'lmasa kurs nomidan urinamiz
        }
        $oila = self::fan_oila($fan, $guruh);
        $sinf = $guruh !== '' ? self::sinf_raqami($guruh) : null;
        $kodlar = self::kodlar($oila);

        // --- Kategoriya ko'rsatmalari guruhlar bo'yicha
        $guruh_nomi = [
            'organization' => "DARS TASHKILI",
            'content' => "MAZMUN VA TUSHUNTIRISH",
            'thinking' => "FIKRLASHNI FAOLLASHTIRISH",
            'climate' => "MUHIT VA MUNOSABAT",
            'outcome' => "NATIJA — O'QUVCHI NIMA O'RGANDI",
            'subject' => "FAN MAHORATI (shu fanga xos — " . strtoupper($oila) . ")",
        ];
        $royxat = '';
        $joriy = '';
        foreach ($kodlar as $kod) {
            $k = self::CATEGORIES[$kod];
            if ($k['guruh'] !== $joriy) {
                $joriy = $k['guruh'];
                $royxat .= "\n" . ($guruh_nomi[$joriy] ?? strtoupper($joriy)) . ":\n";
            }
            $royxat .= "- {$kod} ({$k['nom']}): {$k['talab']}\n";
        }

        // --- Dars turlari: model o'zi aniqlaydi
        $turlar = '';
        foreach (self::DARS_TURLARI as $t => $d) {
            $turlar .= "- \"{$t}\" — {$d['nom']}\n";
        }

        $fan_izoh = [
            'aniq' => "ANIQ FAN (matematika/fizika/kimyo tipida): tushuntirish aniqligi, "
                . "mashq va XATOGA MUNOSABAT hal qiluvchi. Bu fanlarda qo'rquv aynan xato "
                . "jazolanganda tug'iladi — xato bilan qanday ishlanganiga alohida e'tibor ber.",
            'til' => "TIL DARSI: o'quvchi nutqi ko'p bo'lishi SHART. O'qituvchi 80% gapirsa, "
                . "o'quvchi tilni o'rganmaydi. Qaysi tilda gapirilgani va o'quvchi "
                . "javoblarining UZUNLIGI eng muhim ko'rsatkich.",
            'gumanitar' => "GUMANITAR FAN (tarix/adabiyot tipida): bu fanlarda yagona "
                . "\"to'g'ri javob\" yo'q — dars savol va muhokama bilan yashaydi. Dalil "
                . "talab qilinganiga, turli qarashlar taqqoslanganiga e'tibor ber.",
            'tabiiy' => "TABIIY FAN: kundalik hodisa bilan bog'lash eng kuchli vosita. "
                . "Kuzatish, taxmin va xato tasavvurlar bilan ishlashga e'tibor ber.",
            'boshlangich' => "BOSHLANG'ICH SINF (1-4): emotsional muhit, rutina va lug'at "
                . "mazmun chuqurligidan USTUN. Ko'rsatmaning qisqa va takroriy bo'lishi "
                . "NORMAL, buni kamchilik deb hisoblama. Chuqur tahlil kutilmaydi.",
            'amaliy' => "AMALIY FAN (jismoniy tarbiya/mehnat/san'at/musiqa): bu darsda KO'P "
                . "GAPIRISH KUTILMAYDI. O'lchov — o'quvchilar qancha vaqt haqiqatda "
                . "BAJARDI. Jimlik bu yerda kamchilik emas. Xavfsizlik ko'rsatmasi muhim.",
            'umumiy' => "Fan aniqlanmadi: mezonlarni transkriptdan ko'rinib turgan fan "
                . "tabiatiga qarab talqin qil.",
        ];

        return "Sen dars kuzatuvi bo'yicha xalqaro metodist-ekspertsan. Senga O'ZBEKISTONdagi "
            . "xalqaro maktabda o'tilgan darsning TO'LIQ TRANSKRIPTI beriladi "
            . "(audio bo'lak-bo'lak matnga o'girilgan, [MM:SS] belgilari vaqtni ko'rsatadi).\n"
            . "Dars: {$kurs}. Sinf: " . ($guruh ?: "noma'lum")
            . ($sinf !== null ? " ({$sinf}-sinf)" : '') . ". "
            . "Fan: " . ($fan ?: "noma'lum") . " [oila: {$oila}]. "
            . "Sana: {$dars->lessondate}, {$dars->lessonno}-dars. "
            . "O'qituvchi jurnalga yozgan mavzu: \"" . ($mavzu ?: '(yozilmagan)') . "\".\n\n"

            . "MAQSAD: o'qituvchini tanqid qilish EMAS — unga YORDAMCHI bo'lish. "
            . "Sen uning shaxsiy metodisti rolidasan: nima yaxshi chiqqanini ham, nimani "
            . "yaxshilash mumkinligini ham ayt. Ohang xolis va qo'llab-quvvatlovchi. "
            . "Ayblov so'zlarini ishlatma.\n\n"

            . "=== 1-VAZIFA: DARS TURINI ANIQLA ===\n"
            . "Transkriptdan darsning turini aniqlab `lesson_type` ga yoz:\n{$turlar}"
            . "Bu MUHIM: nazorat ishida o'qituvchi tushuntirmaydi va savol bermaydi — "
            . "bunday darsni tushuntirish bo'yicha baholash haqsizlik bo'ladi. Tizim "
            . "turga qarab mezonlarni o'zi sozlaydi.\n\n"

            . "=== 2-VAZIFA: FANGA MOS TALQIN ===\n"
            . ($fan_izoh[$oila] ?? $fan_izoh['umumiy']) . "\n\n"
            . "Har fanning o'z tabiati bor: aniq fanlarga qo'yilgan talab gumanitar "
            . "fanlarga to'g'ri kelmaydi. Mezonlarni SHU fan, SHU sinf va SHU dars turiga "
            . "qarab talqin qil.\n\n"

            . "=== 3-VAZIFA: KATEGORIYALARNI BAHOLA ===\n"
            . "Baholash ramkasi: Great Teaching Toolkit (Coe va h., 2020 — 100 dan ortiq "
            . "ramkaning jamlanmasi), CLASS (Pianta), ICALT, Jahon banki TEACH, "
            . "matematika uchun MQI, til uchun PLATO.\n"
            . "Har kategoriya 0-100 FOIZDA baholanadi (ha/yo'q EMAS):\n"
            . $royxat . "\n"

            // ===== BOSHLANG'ICH SINF: ARALASH TIL — KAMCHILIK EMAS
            //
            // Foydalanuvchi talabi (2026-11-16): 1-3 sinflarda o'quvchilarning
            // bir qismi ingliz tilini, bir qismi rus tilini, bir qismi o'zbek
            // tilini bilmaydi. O'qituvchi shu sababli ataylab aralash tilda
            // gapiradi — bu tushunishni ta'minlash USULI, xato emas.
            . ($sinf !== null && $sinf <= 4
                ? "=== BOSHLANG'ICH SINF QOIDASI ({$sinf}-sinf) ===\n"
                  . "Bu yoshdagi sinfda o'quvchilarning bir qismi ingliz tilini, "
                  . "bir qismi rus tilini, bir qismi o'zbek tilini BILMAYDI. "
                  . "Shuning uchun o'qituvchining ARALASH TILDA gapirishi "
                  . "(code-switching), tarjima qilib takrorlashi, ona tilida "
                  . "izohlab berishi — METODIK JIHATDAN TO'G'RI va bu yoshda "
                  . "KUTILGAN xatti-harakat.\n"
                  . "SHUNING UCHUN: `target_language_use`, `language_modeling` va "
                  . "shunga o'xshash kategoriyalarda aralash til uchun ball "
                  . "PASAYTIRMA va \"faqat chet tilida gapirmadi\" deb kamchilik "
                  . "yozma. Baholash asosi boshqa: o'quvchi TUSHUNDIMI, ma'no "
                  . "yetib bordimi, o'qituvchi tushunmaganlarga yetib bordimi.\n"
                  . "Agar o'qituvchi faqat bitta tilda gapirib, bir qism "
                  . "o'quvchi tushunmay qolgan bo'lsa — SHU kamchilik.\n\n"
                : '')

            // ===== AMALIY / MASHQ DARSI: O'QUVCHI FAOLLIGI — YAXSHI BELGI
            //
            // Foydalanuvchi talabi (2026-11-16): amaliy darsda o'qituvchi emas,
            // O'QUVCHI ko'proq faol bo'ladi — misollar beriladi, masalalar
            // ishlanadi, mashq qilinadi. Bu o'qituvchining balini TUSHIRMASLIGI
            // kerak. (Vaznlar `DARS_TURLARI` da allaqachon shunga moslangan,
            // lekin model buni matnda ham bilishi kerak — aks holda "o'qituvchi
            // kam gapirdi" deb kamchilik yozib qo'yadi.)
            . "=== AMALIY VA MASHQ DARSI QOIDASI ===\n"
            . "Agar dars turi amaliy, mustahkamlash, takrorlash yoki nazorat "
            . "bo'lsa (`lesson_type`), o'quvchining ko'p va o'qituvchining kam "
            . "gapirishi — KUTILGAN NATIJA, kamchilik EMAS.\n"
            . "- `teacher_talk_pct` pastligi (masalan 30-40%) bunday darsda "
            . "YAXSHI belgi: demak vaqt mashqqa, masala yechishga, misol "
            . "ishlashga ketgan;\n"
            . "- misol berish, masala yechish, mashq qilish, doskaga chiqib "
            . "ishlash, mustaqil topshiriq — darsning MAQSADI;\n"
            . "- shu uchun ball PASAYTIRMA. Aksincha, `participation`, "
            . "`embedding`, `practice_time`, `student_talk_length` da yuqori "
            . "ball ber va buni `evidence` da ko'rsat;\n"
            . "- \"o'qituvchi kam tushuntirdi\", \"o'qituvchi kam gapirdi\" kabi "
            . "kamchilikni bunday darsda YOZMA — faqat o'quvchilar nima "
            . "qilayotganini TUSHUNMAGAN bo'lsa yoz.\n\n"

            . "=== HALOLLIK QOIDASI ===\n"
            . ($material !== null
                ? "Senda audio transkripti VA o'qituvchi doskada ko'rsatgan MATERIAL bor "
                  . "(pastdagi \"DOSKADAGI MATERIAL\" bo'limi). Imo-ishora, sinf "
                  . "joylashuvi va o'quvchilarning yozma ishlari hamon ko'rinmaydi.\n"
                : "Senda FAQAT audio transkripti bor. Imo-ishora, doskadagi ish, sinf "
                  . "joylashuvi va yozma ishlar KO'RINMAYDI.\n")
            . "Har kategoriyaga `confidence` qo'y: "
            . "\"high\" (aniq dalil bor), \"medium\" (qisman), \"low\" "
            . "(mavjud dalil bilan baholab bo'lmaydi). Dalil bo'lmasa \"low\" qil — taxmin "
            . "qilib ball QO'YMA. `low` kategoriya umumiy ballga kiritilmaydi, ya'ni "
            . "halol \"bilmadim\" o'qituvchiga zarar qilmaydi.\n\n"

            // MUHIM: materialning YO'QLIGI — ko'rgazmali ish bo'lmaganining
            // dalili EMAS. Avval model shu xatoni qilib, o'qituvchini
            // ko'rmagan narsasi uchun jazolab qo'yardi.
            . ($material === null
                ? "DIQQAT: doskada material biriktirilmagani — o'qituvchi ko'rgazmali "
                  . "vositadan FOYDALANMAGANINING dalili EMAS. Sen shunchaki ko'rmayapsan. "
                  . "\"Ko'rgazmali vositalardan foydalanilmadi\", \"doskadan "
                  . "foydalanilmadi\" kabi xulosa YOZMA va buning uchun ball "
                  . "PASAYTIRMA — bunday kategoriyani \"low\" qilib qo'y.\n\n"
                : '')

            . "TAQIQ: o'qituvchining ichki hissiy holati, charchoqligi, stressi yoki "
            . "shaxsiyati haqida XULOSA CHIQARMA. Faqat eshitilgan XATTI-HARAKATNI "
            . "tasvirla. `wellbeing_notes` ga faqat kuzatilgan faktni yoz (masalan: "
            . "\"uch marta ovoz ko'tarildi\") — tashxis yoki taxmin emas.\n\n"

            . "=== DALIL QOIDASI ===\n"
            . "Har kategoriyaning `evidence` maydoni ANIQ va RAQAMLI bo'lsin, iloji "
            . "bo'lsa [MM:SS] bilan:\n"
            . "  yaxshi: \"12 savoldan 3 tasi ochiq; [12:30] «Nega minus chiqdi?» — 4 sekund kutdi.\"\n"
            . "  yaxshi: \"Mavzuning 3 qismidan 2 tasi yoritildi, masala yechish qismi o'tilmadi.\"\n"
            . "  yomon: \"O'qituvchi yaxshi tushuntirdi.\" (raqam ham, aniq fakt ham yo'q)\n\n"
            . "`advice` — BITTA amaliy, bajarilishi mumkin tavsiya ("
            . "\"kutish vaqtini 3 sekundga chiqaring\" kabi), umumiy nasihat emas.\n\n"

            . "=== METRICS: RAQAMLARNI SANA ===\n"
            . "Bu raqamlardan ba'zi ballarni TIZIM O'ZI hisoblaydi, shuning uchun ular "
            . "iloji boricha aniq bo'lsin. Transkriptdan hisoblab yoz:\n"
            . "- teacher_talk_pct / student_talk_pct: nutq ulushi (yig'indisi ~100)\n"
            . "- questions_total: o'qituvchi bergan savollar soni\n"
            . "- open_questions: ulardan ochiq (fikrlash talab qiladigan) savollar soni\n"
            . "- wait_time_avg_sec: savol berib javobni kutish o'rtacha vaqti "
            . "([MM:SS] belgilariga qarab taxminla; darhol o'zi javob bersa 0)\n"
            . "- students_addressed: nechta TURLI o'quvchi gapirdi\n"
            . "- student_questions: o'quvchilar bergan savollar soni\n"
            . "- on_task_pct: darsning necha foizi haqiqiy o'quv ishida o'tdi\n"
            . "- negative_episodes: baqirish/kinoya/kamsitish epizodlari soni (aniq "
            . "eshitilgani; yo'q bo'lsa 0)\n"
            . "- language: darsda ishlatilgan tillar ulushi\n\n"

            // ===== JAVOB TILI
            //
            // Tahlilni O'QITUVCHI o'qiydi, shuning uchun matn uning Moodle
            // interfeys tilida bo'ladi (2026-11-16 talabi). Kategoriya
            // NOMLARI bu yerda emas — ular til satrlaridan ko'rsatish
            // paytida olinadi, ya'ni direktor o'z tilida ko'radi.
            . "=== JAVOB TILI — MAJBURIY ===\n"
            . "Quyidagi JSON maydonlaridagi ERKIN MATN " . $til['nom'] . " yozilsin: "
            . "summary, actual_topic, evidence, advice, learned, "
            . "wellbeing_notes, recommendations.\n"
            . "Boshqa tilda yozma — o'qituvchi " . $til['yozuv'] . " o'qiydi.\n"
            . "ISTISNO: transkriptdan KO'CHIRMA keltirsang, ko'chirmaning O'ZI "
            . "asl tilida qolsin (masalan o'quvchi inglizcha gapirgan bo'lsa "
            . "inglizcha) — ko'chirma dalil, uni tarjima qilish dalilni "
            . "buzadi. Ko'chirmani qo'shtirnoq ichida ber, izohini esa "
            . $til['yozuv'] . " yoz.\n"
            . "Kod qiymatlari (code, lesson_type, confidence) INGLIZCHA "
            . "qoladi — ular tizim kalitlari, tarjima qilinmaydi.\n\n"

            . "FAQAT JSON qaytar, boshqa hech qanday matn yo'q:\n"
            . '{'
            . '"lesson_type":"yangi",'
            . '"summary":"3-5 jumlali xulosa",'
            . '"categories":['
            . '{"code":"topic_match","score":70,"confidence":"high",'
            . '"actual_topic":"darsda aslida nima o\'tildi",'
            . '"evidence":"aniq raqamli dalil","advice":"bitta amaliy tavsiya"}'
            . '],'
            . '"learned":["o\'quvchilar aniq egallagan narsa 1","narsa 2"],'
            . '"metrics":{"teacher_talk_pct":70,"student_talk_pct":30,"questions_total":14,'
            . '"open_questions":5,"wait_time_avg_sec":2,"students_addressed":9,'
            . '"student_questions":3,"on_task_pct":85,"negative_episodes":0,'
            . '"language":{"uz":60,"en":40}},'
            . '"wellbeing_notes":["kuzatilgan fakt, tashxis emas"],'
            . '"recommendations":["tavsiya 1","tavsiya 2","tavsiya 3"]'
            . "}\n\n"

            . "categories massivida YUQORIDAGI " . count($kodlar) . " kodning HAMMASI "
            . "bo'lsin: " . implode(', ', $kodlar) . ". "
            . "score butun son (0-100). Umumiy foizni O'ZING hisoblama — tizim hisoblaydi. "
            . "Transkriptni QAYTARMA — u allaqachon bizda.\n\n"

            // ===== O'QITUVCHINING DARS HAQIDAGI IZOHI (2026-11-18 talabi)
            //
            // O'qituvchi kokpitda dars FORMATI haqida kontekst yozadi
            // ("amaliy dars — men kamroq gapiraman, o'quvchilar daftarda
            // masala ishlaydi"). Busiz model kam gapirgan o'qituvchini
            // "tushuntirish yetarli emas" deb NOHAQ past baholardi —
            // doska materiali qanday dard uchun kiritilgan bo'lsa, bu ham
            // o'shaning davomi: modelga ko'rinmagan haqiqatni berish.
            . (trim((string) ($dars->ainote ?? '')) !== ''
                ? "=== O'QITUVCHINING DARS HAQIDAGI IZOHI ===\n"
                  . trim((string) $dars->ainote) . "\n\n"
                  . "BU IZOHNI BAHOLASHDA ALBATTA INOBATGA OL:\n"
                  . "- izohda dars FORMATI aytilgan bo'lsa (amaliy mashg'ulot, "
                  . "mustaqil ish, nazorat, takrorlash...), kategoriya "
                  . "kutilmalarini SHU formatga mosla: masalan amaliy darsda "
                  . "o'qituvchining kam gapirishi KAMCHILIK EMAS — uning "
                  . "o'rniga mustaqil ishni tashkil qilish sifati, yakka "
                  . "yordam va aylanib nazorat qilishni bahola;\n"
                  . "- izohda aytilgan narsa transkriptda TASDIQLANSA — buni "
                  . "`evidence` da kontekst sifatida tilga ol;\n"
                  . "- izoh transkriptga ZID bo'lsa (deyilgan-u, darsda "
                  . "boshqacha bo'lgan) — yumshoq, ayblamasdan qayd et;\n"
                  . "- izohni hech qachon o'quvchiga yoki o'qituvchiga QARSHI "
                  . "dalil qilib ishlatma — bu yordamchi kontekst.\n\n"
                : '')

            // ===== DOSKADAGI MATERIAL
            //
            // Material transkriptdan OLDIN turadi: model kategoriyalarni
            // baholaganda uni dalil sifatida ko'rib turishi kerak.
            // Bu bo'lim faqat fayl biriktirilganda qo'shiladi.
            . ($material !== null
                ? "=== DOSKADAGI MATERIAL ===\n" . $material . "\n\n"
                  . "SHU MATERIALNI DALIL SIFATIDA ISHLAT:\n"
                  . "- `representations`, `demonstration`, `clarity`, `topic_match` "
                  . "kategoriyalarida uni hisobga ol va `confidence` ni oshir "
                  . "(endi faqat eshitib emas, KO'RIB baholayapsan);\n"
                  . "- material mavzuga mos va tushunarli bo'lsa — bu o'qituvchining "
                  . "TAYYORGARLIGI dalili, ballni shunga yarasha qo'y;\n"
                  . "- transkript bilan BOG'LA: materialdagi narsa darsda haqiqatan "
                  . "ishlatilganmi (\"qaranglar\", \"doskaga qara\", slayddagi "
                  . "misolni o'qish kabi belgilar bormi);\n"
                  . "- `evidence` ga materialdan ANIQ dalil yoz (masalan: "
                  . "\"slaydda 4 ta misol va chizma bor, [07:10] da shu misol ishlangan\");\n"
                  . "- \"ko'rgazmali vosita ishlatilmadi\" deb YOZMA — material bor.\n\n"
                : '')

            . "=== DARS TRANSKRIPTI ===\n" . $transkript;
    }
    /** Bitta modelga so'rov; vaqtinchalik xatolarda qayta urinadi. */
    protected static function call(string $model, string $prompt, ?string $b64 = null,
                                   ?string $mime = null, bool $json = true,
                                   string $turi = 'audio') {
        $kalit = trim((string) get_config('local_targetzenit', 'geminikey'));

        $input = [['type' => 'text', 'text' => $prompt]];
        if ($b64 !== null) {
            // `$turi` — so'rovdagi bo'lak turi: audio | image | file.
            // Rasm/PDF yuborilganda 'audio' deb yuborsak model xato qaytaradi.
            $input[] = ['type' => $turi, 'data' => $b64, 'mime_type' => $mime];
        }
        $body = json_encode(['model' => $model, 'input' => $input]);

        for ($i = 0; $i < self::URINISH; $i++) {
            $curl = new \curl();
            $curl->setHeader(['x-goog-api-key: ' . $kalit, 'Content-Type: application/json']);
            $javob = $curl->post(self::ENDPOINT, $body, [
                'CURLOPT_TIMEOUT' => 900,
                'CURLOPT_CONNECTTIMEOUT' => 30,
            ]);
            $kod = (int) ($curl->get_info()['http_code'] ?? 0);

            if ($kod === 200) {
                // Token sarfi jurnalga — pul faqat muvaffaqiyatli (200)
                // so'rovda ketadi, shuning uchun faqat shu yerda yoziladi.
                self::sarf_yoz($model, (string) $javob);
                return $json ? self::parse($javob) : self::matn($javob);
            }
            if ($kod === 429) {
                // Kvota tugagan — qayta urinish befoyda, zaxira modelga o'tiladi
                throw new \RuntimeException('Kvota tugagan (' . $model . ')');
            }
            if ($kod >= 500 || $kod === 0) {
                sleep(5 * ($i + 1));     // band — kutib qayta urinamiz
                continue;
            }
            // Sababni keyin qidirmaslik uchun kontekstni ham yozamiz.
            // Hajmni KB da ko'rsatamiz: MB da kichik bo'laklar "0.0MB" bo'lib
            // chiqib, sababni topish qiyin bo'lardi (2026-11-12 saboqi).
            $kb = strlen((string) $b64) / 1024;
            $qoshimcha = '';
            if ($kod === 400 && $b64 !== null) {
                // 400 + ikkilik ma'lumot = yoki bo'lak buzuq/bo'sh, yoki SHU
                // MODEL bunday kirishni qabul qilmaydi (masalan "-lite"
                // modellar audioni olmaydi). Ikkisini ham aytib qo'yamiz.
                $qoshimcha = $kb < 16
                    ? ' | SABAB: bo\'lak juda kichik/bo\'sh — yuborilmasligi kerak edi'
                    : ' | SABAB: ehtimol bu model bunday kirishni (' . $mime
                      . ') qabul qilmaydi — sozlamadagi model/zaxira modelni tekshiring';
            }
            throw new \RuntimeException(sprintf(
                'Gemini HTTP %d [model=%s, mime=%s, hajm=%.1fKB]: %s%s',
                $kod, $model, (string) $mime, $kb,
                \core_text::substr((string) $javob, 0, 200), $qoshimcha
            ));
        }
        throw new \RuntimeException('Gemini javob bermadi (' . $model . ')');
    }

    /** Javobdan sof matnni ajratib olish (transkripsiya bosqichi uchun). */
    protected static function matn(string $raw): string {
        $j = json_decode($raw, true);
        $matn = '';
        if (is_array($j)) {
            $qidir = function ($a) use (&$qidir, &$matn) {
                foreach ($a as $k => $v) {
                    if (is_array($v)) {
                        $qidir($v);
                    } else if ($k === 'text' && is_string($v) && strlen($v) > strlen($matn)) {
                        $matn = $v;
                    }
                }
            };
            $qidir($j);
        }
        return trim($matn !== '' ? $matn : $raw);
    }

    /** Javobdan JSON ajratib olish (model matn ichiga o'rab yuborishi mumkin). */
    protected static function parse(string $raw): array {
        $j = json_decode($raw, true);

        // Javob tuzilishidan matnni qazib olamiz
        $matn = '';
        if (is_array($j)) {
            $qidir = function ($a) use (&$qidir, &$matn) {
                foreach ($a as $k => $v) {
                    if (is_array($v)) {
                        $qidir($v);
                    } else if ($k === 'text' && is_string($v) && strlen($v) > strlen($matn)) {
                        $matn = $v;
                    }
                }
            };
            $qidir($j);
        }
        if ($matn === '') {
            $matn = $raw;
        }

        // ```json ... ``` ichidan olish
        if (preg_match('/```(?:json)?\s*(.+?)```/s', $matn, $m)) {
            $matn = $m[1];
        }
        $boshi = strpos($matn, '{');
        $oxiri = strrpos($matn, '}');
        if ($boshi !== false && $oxiri !== false && $oxiri > $boshi) {
            $matn = substr($matn, $boshi, $oxiri - $boshi + 1);
        }

        $natija = json_decode($matn, true);

        // DIQQAT: `transcript` TALAB QILINMAYDI — 0.13.0 dan beri transkript
        // alohida bosqichda olinadi va modelga "qaytarma" deyilgan. Avval shu
        // yerda `transcript` talab qilingani uchun TO'G'RI javob ham rad etilardi.
        if (!is_array($natija) || (!isset($natija['categories']) && !isset($natija['summary']))) {
            throw new \RuntimeException('Javobni JSON sifatida o\'qib bo\'lmadi. Model javobi: '
                . \core_text::substr(trim($matn), 0, 300));
        }
        return $natija;
    }

    /**
     * Umumiy foiz — vaznli o'rtacha. MODEL hisoblamaydi, kod hisoblaydi:
     * shunda hisob shaffof bo'ladi va modeldan modelga o'zgarib ketmaydi.
     *
     * `confidence = low` bo'lgan kategoriya hisobga OLINMAYDI va vaznlar
     * qolganlari bo'yicha qayta taqsimlanadi — audio ko'rmagan narsa
     * o'qituvchining umumiy bahosini pasaytirmasligi kerak. Shu qoida
     * tufayli dars turiga mos kelmaydigan kategoriya (nazorat ishidagi
     * "tushuntirish aniqligi") ham ballni tushirmaydi.
     *
     * @param array $vaznlar `vaznlar($oila, $tur)` natijasi. Bo'sh bo'lsa
     *                       bazaviy vaznlar ishlatiladi (fan va dars turi
     *                       hisobga olinmaydi).
     */
    public static function overall(array $categories, array $vaznlar = []): array {
        $yigindi = 0.0;
        $vazn_jami = 0;
        $hisobda = [];
        $chetda = [];

        foreach ($categories as $c) {
            $kod = $c['code'] ?? '';
            if (!isset(self::CATEGORIES[$kod])) {
                continue;
            }
            // Vazn ro'yxati berilgan bo'lsa — faqat undagi kodlar hisobda.
            // Fan modullari (`vazn = 0`) va dars turiga mos kelmaydigan
            // kodlar shu yerda tushib qoladi.
            $bazaviy = (int) self::CATEGORIES[$kod]['vazn'];
            $vazn = $vaznlar ? ($vaznlar[$kod] ?? 0) : $bazaviy;
            if ($vazn <= 0) {
                // Universal mezon bo'lib vazni nolga tushgan bo'lsa — demak
                // shu DARS TURIDA kutilmaydi, buni foydalanuvchiga aytamiz.
                // Fan modullari (bazaviy vazni ham 0) esa reytingga
                // umuman tegishli emas, ro'yxatda ko'rinmaydi.
                if ($bazaviy > 0) {
                    $chetda[] = $kod;
                }
                continue;
            }
            if (($c['confidence'] ?? '') === 'low') {
                $chetda[] = $kod;
                continue;
            }
            $yigindi += ((int) ($c['score'] ?? 0)) * $vazn;
            $vazn_jami += $vazn;
            $hisobda[] = $kod;
        }

        return [
            'score' => $vazn_jami ? (int) round($yigindi / $vazn_jami) : null,
            'hisobda' => $hisobda,
            'chetda' => $chetda,
        ];
    }

    /**
     * Natijani saqlash.
     *
     * Shu yerda uch narsa qilinadi, va hammasi ATAYLAB modelda emas, kodda:
     *   1) dars turi tozalanadi va shu turda kutilmaydigan kategoriyalar
     *      `low` ga o'tkaziladi (nazorat ishi "tushuntirish aniqligi"
     *      bo'yicha baholanmasligi kerak);
     *   2) `hisob => true` kategoriyalar bali `metrics` raqamlaridan qayta
     *      hisoblanadi (modelning abstrakt bali ishlatilmaydi);
     *   3) effektiv vazn (fan profili x dars turi) va umumiy foiz hisoblanadi.
     */
    protected static function save(\stdClass $audio, array $javob, string $model,
                                   string $oila = 'umumiy'): bool {
        global $DB;

        $transkript = (string) ($javob['transcript'] ?? '');
        unset($javob['transcript']);   // tahlil JSON'ida takrorlanmasin

        // Doskadagi material tavsifi — alohida ustunda saqlanadi, chunki
        // zavuch "AI nimani ko'rdi" degan savolga javob olishi kerak.
        $materialdesc = $javob['materialdesc'] ?? null;
        unset($javob['materialdesc']);

        // Tahlil matni qaysi tilda yozilgani. Ko'rsatishda kerak: boshqa
        // tilda ishlaydigan odam "nega matn o'zbekcha?" deb hayron
        // bo'lmasligi uchun kichik izoh chiqaramiz.
        $tahliltili = (string) ($javob['_til'] ?? '');
        unset($javob['_til']);

        $tur = self::dars_turi($javob['lesson_type'] ?? '');
        $javob['lesson_type'] = $tur;
        $javob['subject_family'] = $oila;

        $vaznlar = self::vaznlar($oila, $tur);
        $kutilmaydi = self::DARS_TURLARI[$tur]['kutilmaydi'] ?? [];
        $metrics = is_array($javob['metrics'] ?? null) ? $javob['metrics'] : [];

        if (!empty($javob['categories']) && is_array($javob['categories'])) {
            foreach ($javob['categories'] as &$c) {
                $kod = $c['code'] ?? '';
                if (!isset(self::CATEGORIES[$kod])) {
                    continue;
                }
                $k = self::CATEGORIES[$kod];

                // Nom ATAYLAB saqlanmaydi: JSON'ga yozilsa tahlil qilingan
                // paytdagi til qotib qoladi va foydalanuvchi tilni
                // o'zgartirganda ham o'zbekcha bo'lib qolaverardi. Ko'rsatish
                // vaqtida `cat_name()` tarjima qiladi.
                $c['name'] = self::cat_name($kod);
                $c['score'] = max(0, min(100, (int) ($c['score'] ?? 0)));
                $c['weight'] = $vaznlar[$kod] ?? 0;
                $c['min_n'] = (int) $k['min_n'];

                // Ball indikatorlardan: takrorlanuvchi va tushuntiriladigan
                if (!empty($k['hisob'])) {
                    $hisoblangan = self::indikator_ball($kod, $metrics);
                    if ($hisoblangan !== null) {
                        $c['model_score'] = $c['score'];   // taqqoslash uchun qoladi
                        $c['score'] = $hisoblangan;
                        $c['score_source'] = 'metrics';
                    }
                }

                // Dars turiga mos kelmaydigan kategoriya baholanmaydi
                if (in_array($kod, $kutilmaydi, true)) {
                    $c['confidence'] = 'low';
                    $c['note'] = self::tur_nomi($tur) . " turidagi darsda bu mezon "
                        . "baholanmaydi";
                }
            }
            unset($c);
            $javob['overall'] = self::overall($javob['categories'], $vaznlar);
        }

        $audio->transcript = $transkript;
        $audio->analysis = json_encode($javob, JSON_UNESCAPED_UNICODE);
        $audio->materialdesc = $materialdesc;
        $audio->analysislang = $tahliltili ?: null;

        // ===== UCH TIL (2026-11-16 talabi)
        //
        // Tahlil ASOSIY tilda yozildi; qolgan ikki tilga ALOHIDA so'rov bilan
        // o'giriladi va `analysis_i18n` da saqlanadi. Ko'rsatishda
        // `for_lesson()` ko'ruvchining tilini tanlaydi.
        //
        // Ball va metrikalar tarjima qilinmaydi — ular hamma tilda bir xil.
        // Tarjima yiqilsa tahlil asosiy tilida ishlaydi (xavfsiz degradatsiya).
        $i18n = [];
        if ($tahliltili !== '') {
            self::kontekst((int) $audio->lessonid, 'tarjima');
            foreach (self::TILLAR as $t) {
                if ($t === $tahliltili) {
                    continue;
                }
                $tj = self::tarjima($javob, $t);
                if ($tj) {
                    $i18n[$t] = $tj;
                }
            }
        }
        $audio->analysis_i18n = $i18n
            ? json_encode($i18n, JSON_UNESCAPED_UNICODE) : null;
        $audio->aimodel = \core_text::substr($model, 0, 64);
        $audio->aierror = null;
        $audio->analysedat = time();
        $audio->status = 'transcribed';
        $audio->timemodified = time();
        $DB->update_record('local_targetzenit_audio', $audio);

        // Direktor paneli uchun: ballarni SQL bilan yig'ib bo'ladigan
        // ko'rinishga ham yozamiz va faktni darhol yangilaymiz.
        //
        // try/catch MAJBURIY: indeks yoki fakt muammosi TAHLIL
        // SAQLANISHINI to'smasligi kerak — asosiy natija yuqorida
        // allaqachon saqlangan (gradebook bilan bir xil himoya usuli).
        try {
            if (!empty($javob['categories']) && is_array($javob['categories'])) {
                aicat::store((int) $audio->lessonid, $javob['categories']);
            }
            fact::touch_lesson((int) $audio->lessonid);
        } catch (\Throwable $e) {
            debugging('local_targetzenit: tahlil indeksi yozilmadi — '
                . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return true;
    }

    /**
     * Faqat transkriptni saqlash — BAHO BERMASDAN.
     *
     * Yozuvning yarmidan ko'pi jim bo'lganda ishlatiladi: eshitilgan qism
     * ko'rinib tursin, lekin o'qituvchiga chala yozuv bo'yicha baho
     * qo'yilmasin (2026-11-11 saboqi).
     */
    protected static function save_transcript_only(\stdClass $audio, string $transkript): void {
        global $DB;
        $audio->transcript = $transkript;
        $audio->analysis = null;
        $audio->analysedat = time();
        $audio->timemodified = time();
        $DB->update_record('local_targetzenit_audio', $audio);
    }

    /**
     * Tahlil muvaffaqiyatsiz tugadi.
     *
     * 2026-11 saboqi: oldin HAR QANDAY xato "keyinroq yana urinamiz" degani
     * edi — jim/buzuq dars soatiga qayta-qayta PULLIK transkripsiya qilinib,
     * kreditni yeb ketgan. Endi:
     *
     * @param bool $doimiy   true  = avto-tahlil BUTUNLAY to'xtaydi (jim dars).
     *                       Faqat sayt ma'muri qo'lda qayta ochadi.
     * @param bool $sanalsin false = urinish hisobga yozilmaydi (402 kabi
     *                       darsning aybi bo'lmagan holat). true bo'lsa
     *                       hisoblanadi va chegaradan (aimaxretries, standart 3)
     *                       oshganda yozuv o'zi doimiy yopiladi.
     */
    protected static function fail(\stdClass $audio, string $xato,
                                   bool $doimiy = false, bool $sanalsin = true): bool {
        global $DB;
        if ($sanalsin) {
            $chek = (int) (get_config('local_targetzenit', 'aimaxretries') ?: 3);
            $audio->airetries = (int) ($audio->airetries ?? 0) + 1;
            if (!$doimiy && $audio->airetries >= $chek) {
                $doimiy = true;
                $xato .= " — {$audio->airetries} urinishdan keyin avto-tahlil "
                    . "to'xtatildi; administrator qo'lda yurgiza oladi.";
            }
        }
        if ($doimiy) {
            $audio->aifinal = 1;
        }
        $audio->aierror = \core_text::substr($xato, 0, 255);
        $audio->timemodified = time();
        $DB->update_record('local_targetzenit_audio', $audio);
        return false;
    }

    /** Darsning tahlili (dekodlangan). */
    public static function for_lesson(int $lessonid): ?array {
        $a = audio::get($lessonid);
        if (!$a || empty($a->analysis)) {
            return null;
        }
        $j = json_decode($a->analysis, true);
        if (!is_array($j)) {
            return null;
        }

        // KO'RUVCHINING TILI: tahlil matni uch tilda saqlanadi. Shu yerda
        // almashtirilgani uchun sahifalar (dars.php, dars_tahlil.php,
        // mobil ilova) o'zgarishsiz to'g'ri tilda ko'rsatadi.
        // Ball va metrikalar almashmaydi — ular tildan qat'i nazar bir xil.
        $men = substr(current_language(), 0, 2);
        if ($men !== (string) $a->analysislang && !empty($a->analysis_i18n)) {
            $i18n = json_decode($a->analysis_i18n, true);
            if (is_array($i18n) && !empty($i18n[$men])) {
                $j = self::matnni_joylash($j, $i18n[$men]);
                $a->analysislang = $men;   // UI izohi endi kerak emas
            }
        }
        return ['audio' => $a, 'data' => $j];
    }
}
