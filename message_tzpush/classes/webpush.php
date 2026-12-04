<?php
// Web Push kriptografiyasi — RFC 8291 (aes128gcm payload) va RFC 8292 (VAPID).
//
// NEGA O'ZIMIZ YOZDIK: tayyor kutubxona (minishlink/web-push) composer va
// `gmp` kengaytmasini talab qiladi, serverda gmp yo'q. Bu yerda faqat PHP'ning
// `openssl` kengaytmasi ishlatiladi. To'g'riligi RFC 8291 Appendix A dagi rasmiy
// test vektori bilan tekshiriladi: tests/cli/webpush_test.php.

namespace message_tzpush;

defined('MOODLE_INTERNAL') || die();

class webpush {

    /** RFC 8188 yozuv hajmi — bitta yozuvli xabar uchun yetarli. */
    const RECORD_SIZE = 4096;

    /** P-256 nuqtasi uchun SubjectPublicKeyInfo DER prefiksi. */
    const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function b64u_encode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64u_decode(string $s): string {
        $s = strtr(preg_replace('/\s+/', '', $s), '-_', '+/');
        return (string) base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    /**
     * Yangi VAPID kalit jufti.
     *
     * @return array ['public' => base64url (65 bayt, 0x04 bilan), 'private' => PEM]
     */
    public static function generate_vapid_keys(): array {
        $key = self::new_ec_key();
        openssl_pkey_export($key, $pem);
        return ['public' => self::b64u_encode(self::public_point($key)), 'private' => $pem];
    }

    /**
     * Payload'ni RFC 8291 bo'yicha shifrlaydi.
     *
     * @param string $payload ochiq matn
     * @param string $p256dh qabul qiluvchi (brauzer) public kaliti, base64url
     * @param string $auth qabul qiluvchi auth secret, base64url
     * @param string|null $senderpriv faqat test uchun: jo'natuvchining raw 32 baytli private kaliti
     * @param string|null $salt faqat test uchun: 16 bayt
     * @return string aes128gcm body (header + ciphertext)
     */
    public static function encrypt(string $payload, string $p256dh, string $auth,
            ?string $senderpriv = null, ?string $salt = null): string {
        $uapublic = self::b64u_decode($p256dh);
        $authsecret = self::b64u_decode($auth);
        $salt = $salt ?? random_bytes(16);

        $as = $senderpriv === null ? self::new_ec_key() : self::key_from_raw($senderpriv);
        $aspublic = self::public_point($as);

        $ecdh = openssl_pkey_derive(self::public_key_from_point($uapublic), $as, 32);
        if ($ecdh === false) {
            throw new \coding_exception('webpush: ECDH bajarilmadi (p256dh noto\'g\'ri)');
        }
        $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\x00" . $uapublic . $aspublic, $authsecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        $header = $salt . pack('N', self::RECORD_SIZE) . chr(strlen($aspublic)) . $aspublic;
        return $header . $ct . $tag;
    }

    /**
     * VAPID Authorization sarlavhasi (RFC 8292).
     *
     * @param string $endpoint obuna manzili
     * @param string $publickey VAPID public, base64url
     * @param string $privatepem VAPID private, PEM
     * @param string $subject "mailto:..." yoki https URL
     * @param int $exp JWT muddati (unix vaqt, 24 soatdan oshmasin)
     * @return array ['Authorization' => 'vapid t=..., k=...']
     */
    public static function vapid_headers(string $endpoint, string $publickey, string $privatepem,
            string $subject, int $exp): array {
        $p = parse_url($endpoint);
        $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        $exp = min($exp, time() + 86400);

        $head = self::b64u_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64u_encode(json_encode(['aud' => $aud, 'exp' => $exp, 'sub' => $subject],
            JSON_UNESCAPED_SLASHES));
        $input = $head . '.' . $claims;
        if (!openssl_sign($input, $der, openssl_pkey_get_private($privatepem), OPENSSL_ALGO_SHA256)) {
            throw new \coding_exception('webpush: VAPID imzosi bajarilmadi');
        }
        $jwt = $input . '.' . self::b64u_encode(self::der_to_raw($der));
        return ['Authorization' => 'vapid t=' . $jwt . ', k=' . $publickey];
    }

    // ------------------------------------------------------------------ ichki

    private static function new_ec_key(): \OpenSSLAsymmetricKey {
        return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    }

    /** Kalitning public nuqtasi: 0x04 ‖ X(32) ‖ Y(32). */
    private static function public_point(\OpenSSLAsymmetricKey $key): string {
        $ec = openssl_pkey_get_details($key)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\x00", STR_PAD_LEFT);
    }

    /** Raw 65 baytli nuqtadan public kalit. */
    private static function public_key_from_point(string $point): \OpenSSLAsymmetricKey {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin(self::SPKI_PREFIX) . $point), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new \coding_exception('webpush: public kalit noto\'g\'ri');
        }
        return $key;
    }

    /** Raw 32 baytli private kalitdan (public qismisiz SEC1 DER — openssl uni o'zi hisoblaydi). */
    private static function key_from_raw(string $d): \OpenSSLAsymmetricKey {
        $der = hex2bin('30310201010420') . $d . hex2bin('a00a06082a8648ce3d030107');
        $pem = "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n")
            . "-----END EC PRIVATE KEY-----\n";
        return openssl_pkey_get_private($pem);
    }

    /** ECDSA DER imzo -> JWS uchun raw r‖s (64 bayt). */
    private static function der_to_raw(string $der): string {
        $pos = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\x00");
            $out .= str_pad($int, 32, "\x00", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }
}
