<?php
// ICHKI CRM: davriy majburiyatlar harakati (har 30 daqiqada, 06:00–20:00).
//
// Qadamlar (ICHKI_CRM_TOPSHIRIQ_ARXITEKTURA.md 9.2):
//  1. OCHISH — bugungi majburiyat-ishlarini yaratish (dublikat himoya bilan);
//  2. AVTO-YOPISH — avto-tekshiruvli ochiq ijrolar har aylanishda qayta
//     tekshiriladi: bajarilgan bo'lsa xulosa bilan yopiladi (muddatdan KEYIN
//     bajarsa ham yopiladi — faqat "kechikdi" belgisi tarixda qoladi);
//  3. ESLATMA — muddatga ≤1 soat qolganda ijrochiga push (bit 4);
//  4. KECHIKDI — muddat o'tganda ijrochiga push + rahbar(lar)ga duty bo'yicha
//     JAMLAMA push (bit 8; bit 1 ham qo'yiladi — ish_digest takrorlamasin).

namespace local_targetzenit\task;

use local_targetzenit\bildirishnoma;
use local_targetzenit\ish;
use local_targetzenit\majburiyat;

defined('MOODLE_INTERNAL') || die();

class majburiyat_cron extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('maj_task', 'local_targetzenit');
    }

    public function execute() {
        global $DB;
        $now = time();
        $sana = date('Y-m-d', $now);
        $kunboshi = usergetmidnight($now);

        // ---- 1. OCHISH
        $royxat = majburiyat::royxat();
        foreach ($royxat as $m) {
            if (!majburiyat::bugun_kerakmi($m, $sana)
                    || majburiyat::ochilganmi((int) $m->id, $kunboshi)) {
                continue;
            }
            $ishid = majburiyat::och($m, $sana);
            mtrace("  majburiyat #{$m->id} '{$m->nom}' → ish $ishid");
        }

        // Bugungi ochiq majburiyat-ijrolari (keyingi qadamlar uchun bitta so'rov).
        $ochiqlar = $DB->get_records_sql("
            SELECT ij.*, i.sarlavha, i.beruvchiid, i.muddat, i.manbaid
              FROM {local_targetzenit_ish} i
              JOIN {local_targetzenit_ish_ijro} ij ON ij.ishid = i.id
             WHERE i.manbaturi = 'majburiyat'
               AND i.muddat >= :b AND i.muddat < :o
               AND ij.holat IN ('yangi','korildi','jarayonda','bajarildi')",
            ['b' => $kunboshi, 'o' => $kunboshi + DAYSECS]);
        if (!$ochiqlar) {
            return;
        }
        $majlar = [];
        foreach ($royxat as $m) {
            $majlar[(int) $m->id] = $m;
        }

        // ---- 2. AVTO-YOPISH (har aylanishda — kech bajargan ham yopilsin)
        foreach ($ochiqlar as $k => $ij) {
            $m = $majlar[(int) $ij->manbaid] ?? null;
            if (!$m || $m->tekshiruv !== 'avto') {
                continue;
            }
            $n = majburiyat::tekshir((string) $m->avtokod, (int) $ij->ijrochiid, $sana);
            if ($n->holat === 'toliq') {
                majburiyat::avto_yop($ij, $n->xulosa);
                unset($ochiqlar[$k]);   // eslatma/kechikdi unga endi tegmaydi
                mtrace("  avto yopildi: ijro {$ij->id} — {$n->xulosa}");
            }
        }

        // ---- 3. ESLATMA (muddatga ≤1 soat)
        foreach ($ochiqlar as $ij) {
            if ((int) $ij->muddat <= $now || (int) $ij->muddat - $now > HOURSECS
                    || ((int) $ij->eslatmalar & majburiyat::BIT_ESLATMA)) {
                continue;
            }
            bildirishnoma::ish_hodisa('bn_maj_eslatma', (int) $ij->ijrochiid, (object) [
                'sarlavha' => $ij->sarlavha,
                'muddat' => ish::sana((int) $ij->muddat),
            ], (int) $ij->ishid, (int) $ij->id);
            $DB->set_field('local_targetzenit_ish_ijro', 'eslatmalar',
                (int) $ij->eslatmalar | majburiyat::BIT_ESLATMA, ['id' => $ij->id]);
        }

        // ---- 4. KECHIKDI: ijrochiga alohida, rahbarga duty bo'yicha JAMLAMA
        $jamlama = [];   // majid => [ijrochi ismlari]
        $ismlar = ish::ismlar(array_map(fn($r) => (int) $r->ijrochiid, $ochiqlar));
        foreach ($ochiqlar as $ij) {
            if ((int) $ij->muddat > $now
                    || ((int) $ij->eslatmalar & majburiyat::BIT_KECHIKDI)
                    || $ij->holat === 'bajarildi') {
                continue;
            }
            bildirishnoma::ish_hodisa('bn_maj_kechikdi', (int) $ij->ijrochiid, (object) [
                'sarlavha' => $ij->sarlavha,
                'muddat' => ish::sana((int) $ij->muddat),
            ], (int) $ij->ishid, (int) $ij->id);
            // bit1 ham: ertalabki ish_digest xuddi shu kechikishni takror urmasin.
            $DB->set_field('local_targetzenit_ish_ijro', 'eslatmalar',
                (int) $ij->eslatmalar | majburiyat::BIT_KECHIKDI | 1, ['id' => $ij->id]);
            $jamlama[(int) $ij->manbaid][] = $ismlar[(int) $ij->ijrochiid] ?? '—';
        }
        foreach ($jamlama as $mid => $kimlar) {
            $m = $majlar[$mid] ?? null;
            if (!$m) {
                continue;
            }
            foreach (majburiyat::qabul_qiluvchilar($m) as $uid) {
                bildirishnoma::ish_royxat('bn_maj_kechikdi_rahbar', $uid, (object) [
                    'nom' => $m->nom,
                    'soni' => count($kimlar),
                    'kimlar' => implode(', ', array_slice($kimlar, 0, 8))
                        . (count($kimlar) > 8 ? '…' : ''),
                ]);
            }
            mtrace("  kechikdi jamlama: '{$m->nom}' — " . count($kimlar));
        }
    }
}
