<?php
// Web Push kriptografiyasi testi — Moodle'siz, oddiy `php` bilan ishlaydi:
//   php message_tzpush/tests/cli/webpush_test.php
// Qiymatlar RFC 8291 Appendix A dan (rfc-editor.org/rfc/rfc8291.txt).

if (PHP_SAPI !== 'cli') {   // veb orqali ochilmasin (fayl web-root ichida)
    http_response_code(404);
    exit;
}
define('MOODLE_INTERNAL', 1);
require __DIR__ . '/../../classes/webpush.php';

use message_tzpush\webpush;

function ok(bool $cond, string $name, string $detail = ''): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL $name $detail\n");
        exit(1);
    }
    echo "OK $name\n";
}

$b = fn(string $s) => preg_replace('/\s+/', '', $s);

// --- 1. RFC 8291 Appendix A test vektori -------------------------------------
$uapublic  = $b('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4');
$auth      = 'BTBZMqHH6r4Tts7J_aSIgg';
$asprivate = webpush::b64u_decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
$salt      = webpush::b64u_decode('DGv6ra1nlYgDCS1FRnbzlw');
$plaintext = 'When I grow up, I want to be a watermelon';
// Header (86 bayt) va ciphertext RFC'da alohida base64url — baytlarda ulanadi.
$expected  = webpush::b64u_decode('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27ml
                 mlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')
           . webpush::b64u_decode('8pfeW0KbunFT06SuDKoJH9Ql87S1QUrdirN6GcG7sFz1y1sqLgVi1VhjVkHsUoEs
                 bI_0LpXMuGvnzQ');

$body = webpush::encrypt($plaintext, $uapublic, $auth, $asprivate, $salt);
ok($body === $expected, 'rfc8291_vector', webpush::b64u_encode($body));

// --- 2. VAPID JWT imzosi tekshiriladi ----------------------------------------
$keys = webpush::generate_vapid_keys();
ok(strlen(webpush::b64u_decode($keys['public'])) === 65 && webpush::b64u_decode($keys['public'])[0] === "\x04",
    'vapid_public_format');
$h = webpush::vapid_headers('https://fcm.googleapis.com/fcm/send/abc', $keys['public'], $keys['private'],
    'mailto:admin@example.com', time() + 12 * 3600);
ok(preg_match('/^vapid t=([^,]+), k=(.+)$/', $h['Authorization'], $m) === 1, 'vapid_header_shape', $h['Authorization']);
[$jh, $jp, $js] = explode('.', $m[1]);
$claims = json_decode(webpush::b64u_decode($jp), true);
$raw = webpush::b64u_decode($js);
// raw r||s -> DER (openssl_verify DER kutadi)
$int = function (string $x): string {
    $x = ltrim($x, "\x00");
    if ($x === '' || ord($x[0]) & 0x80) {
        $x = "\x00" . $x;
    }
    return "\x02" . chr(strlen($x)) . $x;
};
$der = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
$der = "\x30" . chr(strlen($der)) . $der;
$pub = openssl_pkey_get_details(openssl_pkey_get_private($keys['private']))['key'];
ok(strlen($raw) === 64 && openssl_verify("$jh.$jp", $der, $pub, OPENSSL_ALGO_SHA256) === 1, 'vapid_jwt_verifies');
ok($claims['aud'] === 'https://fcm.googleapis.com' && $claims['exp'] - time() <= 86400
    && $claims['sub'] === 'mailto:admin@example.com' && $m[2] === $keys['public'], 'vapid_claims');

// --- 3. Shifrlash -> deshifrlash (RFC 8291 qabul qiluvchi tomoni) ------------
$ua = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$d = openssl_pkey_get_details($ua)['ec'];
$uapub = "\x04" . str_pad($d['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($d['y'], 32, "\x00", STR_PAD_LEFT);
$authsecret = random_bytes(16);
$msg = '{"title":"Yangi baho","body":"Algebra: 5"}';
$enc = webpush::encrypt($msg, webpush::b64u_encode($uapub), webpush::b64u_encode($authsecret));

$saltr = substr($enc, 0, 16);
$idlen = ord($enc[20]);
$aspub = substr($enc, 21, $idlen);
$ct = substr($enc, 21 + $idlen);
// as_public -> PEM (SubjectPublicKeyInfo)
$spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $aspub;
$aspem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
$ecdh = openssl_pkey_derive(openssl_pkey_get_public($aspem), $ua, 32);
$ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\x00" . $uapub . $aspub, $authsecret);
$cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $saltr);
$nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $saltr);
$plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
ok($plain === $msg . "\x02", 'roundtrip_decrypt', var_export($plain, true));
