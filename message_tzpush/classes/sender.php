<?php
// Bildirishnomani foydalanuvchining barcha obuna qurilmalariga yuboradi.
//
// QOIDA: bitta qurilma xato bersa ham qolganlariga yuborish davom etadi.
// 404/410 — brauzer obunani bekor qilgan: yozuv darhol o'chiriladi.
// Boshqa xato — failcount oshadi (subscriptions::MAX_FAILURES dan keyin o'chadi).

namespace message_tzpush;

defined('MOODLE_INTERNAL') || die();

class sender {

    const BODY_MAX = 200;
    const TITLE_MAX = 100;
    const JSON_MAX = 3000;
    const TTL = 86400;
    const TIMEOUT = 10;

    /**
     * Moodle xabaridan push payload (JSON) yasaydi. Service worker shu kalitlarni o'qiydi:
     * title, body, url, tag.
     */
    public static function build_payload(\stdClass $eventdata): string {
        $text = trim((string) ($eventdata->smallmessage ?? ''));
        if ($text === '') {
            $text = trim((string) ($eventdata->fullmessage ?? ''));
        }
        if ($text === '') {
            $text = (string) ($eventdata->fullmessagehtml ?? '');
        }
        // Havolasiz xabar PWA kirish nuqtasini ochadi (rolga mos bosh sahifa).
        // Eski '/app/' Frappe yo'li edi — Moodle uchun noto'g'ri (2026-12-10).
        $url = (string) ($eventdata->contexturl ?? '');
        if ($url === '' || strlen($url) > 1000) {
            $url = '/local/targetzenit/kirish.php';
        }
        $payload = [
            'title' => self::clean((string) ($eventdata->subject ?? ''), self::TITLE_MAX),
            'body'  => self::clean($text, self::BODY_MAX),
            'url'   => $url,
            'tag'   => ($eventdata->component ?? '') . '_' . ($eventdata->name ?? ''),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::JSON_MAX) {   // ehtiyot: hech qachon bo'lmasligi kerak
            $payload['body'] = self::clean($payload['body'], 50);
            $payload['url'] = '/local/targetzenit/kirish.php';
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $json;
    }

    /**
     * @param callable|null $transport fn(string $endpoint, array $headers, string $body): int HTTP kod (0 = tarmoq xatosi)
     * @return array ['sent' => int, 'removed' => int, 'failed' => int]
     */
    public static function send_to_user(int $userid, string $payload, ?callable $transport = null): array {
        global $CFG;
        $transport = $transport ?? [self::class, 'http_post'];
        $result = ['sent' => 0, 'removed' => 0, 'failed' => 0];

        $public = (string) get_config('message_tzpush', 'vapidpublic');
        $private = (string) get_config('message_tzpush', 'vapidprivate');
        $subject = 'mailto:' . (!empty($CFG->supportemail) ? $CFG->supportemail : $CFG->noreplyaddress);

        foreach (subscriptions::for_user($userid) as $sub) {
            try {
                $body = webpush::encrypt($payload, $sub->p256dh, $sub->auth);
                $headers = webpush::vapid_headers($sub->endpoint, $public, $private, $subject, time() + 12 * 3600) + [
                    'Content-Encoding' => 'aes128gcm',
                    'Content-Type' => 'application/octet-stream',
                    'TTL' => (string) self::TTL,
                    'Urgency' => 'normal',
                ];
                $code = (int) $transport($sub->endpoint, $headers, $body);
            } catch (\Throwable $e) {
                debugging('tzpush: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $code = 0;
            }
            if ($code >= 200 && $code < 300) {
                subscriptions::mark_success((int) $sub->id);
                $result['sent']++;
            } else if ($code === 404 || $code === 410) {
                subscriptions::delete_by_id((int) $sub->id);
                $result['removed']++;
            } else {
                subscriptions::mark_failure((int) $sub->id);
                $result['failed']++;
            }
        }
        return $result;
    }

    /** Haqiqiy HTTP POST (curl kengaytmasi). */
    public static function http_post(string $endpoint, array $headers, string $body): int {
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = "$k: $v";
        }
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
        ]);
        curl_exec($ch);
        $code = curl_errno($ch) ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    }

    private static function clean(string $s, int $max): string {
        $s = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/li)[^>]*>/i', ' ', $s)),
            ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        if (\core_text::strlen($s) > $max) {
            $s = rtrim(\core_text::substr($s, 0, $max - 1)) . '…';
        }
        return $s;
    }
}
