<?php

namespace Tests\Support;

/**
 * A software passkey (ES256, "none" attestation) that answers WebAuthn ceremonies the way a phone or
 * security key would, so tests can register and sign in without hardware. Test-only.
 */
class FakePasskey
{
    public string $credentialId;

    private \OpenSSLAsymmetricKey $key;

    public int $signCount = 0;

    public function __construct(public string $origin = 'http://localhost', public bool $userVerified = true)
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->credentialId = random_bytes(32);
    }

    public function rpId(): string
    {
        return (string) parse_url($this->origin, PHP_URL_HOST);
    }

    /** Response to navigator.credentials.create() for the given options (as decoded JSON). */
    public function create(array $options): array
    {
        $challenge = self::b64uDecode($options['publicKey']['challenge']);
        $userId = self::b64uDecode($options['publicKey']['user']['id']);
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => self::b64u($challenge), 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
        $d = openssl_pkey_get_details($this->key)['ec'];
        $cose = self::map([1 => 2, 3 => -7, -1 => 1, -2 => self::bytes(str_pad($d['x'], 32, "\0", STR_PAD_LEFT)), -3 => self::bytes(str_pad($d['y'], 32, "\0", STR_PAD_LEFT))]);
        $authData = hash('sha256', $this->rpId(), true)
            .chr(0x01 | ($this->userVerified ? 0x04 : 0) | 0x40)
            .pack('N', $this->signCount)
            .str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$cose;
        $attObj = self::map(['fmt' => self::text('none'), 'attStmt' => self::map([]), 'authData' => self::bytes($authData)]);
        $this->userHandle = $userId;

        return [
            'id' => self::b64u($this->credentialId), 'rawId' => self::b64u($this->credentialId), 'type' => 'public-key',
            'response' => ['clientDataJSON' => self::b64u($clientData), 'attestationObject' => self::b64u($attObj)],
        ];
    }

    public ?string $userHandle = null;

    /** Response to navigator.credentials.get() for the given options. */
    public function get(array $options, ?string $origin = null): array
    {
        $challenge = self::b64uDecode($options['publicKey']['challenge']);
        $this->signCount++;
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => self::b64u($challenge), 'origin' => $origin ?? $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
        $authData = hash('sha256', $this->rpId(), true).chr(0x01 | ($this->userVerified ? 0x04 : 0)).pack('N', $this->signCount);
        openssl_sign($authData.hash('sha256', $clientData, true), $sig, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => self::b64u($this->credentialId), 'rawId' => self::b64u($this->credentialId), 'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64u($clientData), 'authenticatorData' => self::b64u($authData),
                'signature' => self::b64u($sig), 'userHandle' => $this->userHandle !== null ? self::b64u($this->userHandle) : null,
            ],
        ];
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $s): string
    {
        return base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4));
    }

    // Minimal CBOR encoder: maps, ints, byte and text strings.
    private static function head(int $major, int $n): string
    {
        if ($n < 24) return chr(($major << 5) | $n);
        if ($n < 256) return chr(($major << 5) | 24).chr($n);
        if ($n < 65536) return chr(($major << 5) | 25).pack('n', $n);

        return chr(($major << 5) | 26).pack('N', $n);
    }

    private static function int(int $i): string
    {
        return $i >= 0 ? self::head(0, $i) : self::head(1, -1 - $i);
    }

    private static function bytes(string $b): string
    {
        return self::head(2, strlen($b)).$b;
    }

    private static function text(string $t): string
    {
        return self::head(3, strlen($t)).$t;
    }

    /** Keys are ints or strings; values must already be CBOR-encoded unless they are ints. */
    private static function map(array $m): string
    {
        $out = self::head(5, count($m));
        foreach ($m as $k => $v) {
            $out .= is_int($k) ? self::int($k) : self::text($k);
            $out .= is_int($v) ? self::int($v) : $v;
        }

        return $out;
    }
}
