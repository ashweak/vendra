<?php

namespace App\Control;

use App\Models\Control\Admin;
use App\Models\Control\Passkey;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use RuntimeException;

/**
 * Passkey (WebAuthn) ceremonies for Control. Every ceremony requires user verification (fingerprint,
 * face or device PIN), is bound to Control's own address, and uses a one-time challenge that expires
 * after two minutes and is kept server-side.
 */
class Passkeys
{
    private const SESSION_KEY = 'control.webauthn';

    private const TTL_SECONDS = 120;

    /** Scheme + host (+ port) the browser must report. Configured, or the address Control was opened on. */
    public static function origin(): string
    {
        $o = config('control.origin') ?: request()->getSchemeAndHttpHost();

        return rtrim((string) $o, '/');
    }

    public static function rpId(): string
    {
        return (string) parse_url(self::origin(), PHP_URL_HOST);
    }

    private static function lib(): WebAuthn
    {
        return new WebAuthn(config('control.rp_name'), self::rpId(), ['none', 'packed', 'fido-u2f', 'apple', 'android-key', 'tpm'], true);
    }

    /** Options for navigator.credentials.create(), for $admin. */
    public static function creationOptions(Admin $admin, string $purpose): object
    {
        $lib = self::lib();
        $exclude = $admin->passkeys()->pluck('credential_id')->map(fn ($id) => self::fromB64u($id))->all();
        $args = $lib->getCreateArgs($admin->webauthn_handle, $admin->email, $admin->name, 120, true, true, null, $exclude);
        self::remember($purpose, $lib->getChallenge()->getBinaryString(), $admin->id);

        return $args;
    }

    /**
     * Options for navigator.credentials.get(). With $admin, only that admin's passkeys are allowed
     * (step-up); without, the browser offers the passkeys it holds for Control (sign-in).
     */
    public static function requestOptions(string $purpose, ?Admin $admin = null): object
    {
        $lib = self::lib();
        $ids = $admin ? $admin->passkeys()->pluck('credential_id')->map(fn ($id) => self::fromB64u($id))->all() : [];
        $args = $lib->getGetArgs($ids, 120, true, true, true, true, true, true);
        self::remember($purpose, $lib->getChallenge()->getBinaryString(), $admin?->id);

        return $args;
    }

    /** Verifies a registration and stores the new passkey for $admin. */
    public static function register(Admin $admin, array $credential, string $purpose, string $name): Passkey
    {
        $challenge = self::take($purpose, $admin->id);
        try {
            $clientData = self::fromB64u((string) data_get($credential, 'response.clientDataJSON'));
            self::checkOrigin($clientData, 'webauthn.create');
            $data = self::lib()->processCreate(
                $clientData,
                self::fromB64u((string) data_get($credential, 'response.attestationObject')),
                $challenge,
                true,   // user verification required
                true,   // user presence required
                false,  // no attestation root checks: we trust the key, not the device maker
                false,
            );
        } catch (WebAuthnException $e) {
            throw new RuntimeException('That passkey could not be registered: '.$e->getMessage());
        }

        $id = self::toB64u($data->credentialId);
        if (Passkey::where('credential_id', $id)->exists()) {
            throw new RuntimeException('That passkey is already registered.');
        }

        return $admin->passkeys()->create([
            'name' => mb_substr(trim($name) ?: 'Passkey', 0, 80),
            'credential_id' => $id,
            'public_key' => $data->credentialPublicKey,
            'sign_count' => (int) ($data->signatureCounter ?? 0),
        ]);
    }

    /**
     * Verifies a sign-in or step-up assertion. Returns the passkey used. With $admin, the passkey
     * must belong to that admin.
     */
    public static function verify(array $credential, string $purpose, ?Admin $admin = null): Passkey
    {
        $challenge = self::take($purpose, $admin?->id);
        $id = (string) ($credential['id'] ?? '');
        if ($id === '' || strlen($id) > 512 || ! preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            throw new RuntimeException('Unknown passkey.');
        }
        $passkey = Passkey::with('admin')->where('credential_id', $id)->first();
        if (! $passkey || ($admin && $passkey->control_admin_id !== $admin->id)) {
            throw new RuntimeException('Unknown passkey.');
        }
        $handle = data_get($credential, 'response.userHandle');
        if ($handle && ! hash_equals($passkey->admin->webauthn_handle, self::fromB64u((string) $handle))) {
            throw new RuntimeException('Unknown passkey.');
        }

        try {
            $clientData = self::fromB64u((string) data_get($credential, 'response.clientDataJSON'));
            self::checkOrigin($clientData, 'webauthn.get');
            $lib = self::lib();
            $lib->processGet(
                $clientData,
                self::fromB64u((string) data_get($credential, 'response.authenticatorData')),
                self::fromB64u((string) data_get($credential, 'response.signature')),
                $passkey->public_key,
                $challenge,
                $passkey->sign_count,
                true,
                true,
            );
        } catch (WebAuthnException $e) {
            throw new RuntimeException('Passkey check failed: '.$e->getMessage());
        }

        $passkey->forceFill(['sign_count' => $lib->getSignatureCounter() ?? $passkey->sign_count, 'last_used_at' => now()])->save();

        return $passkey;
    }

    /** The browser reports the exact page origin; it must be Control's, not a look-alike. */
    private static function checkOrigin(string $clientDataJson, string $type): void
    {
        $c = json_decode($clientDataJson, true);
        if (! is_array($c) || ($c['type'] ?? null) !== $type || ! hash_equals(self::origin(), (string) ($c['origin'] ?? ''))) {
            throw new WebAuthnException('wrong origin or type');
        }
        if (! empty($c['crossOrigin'])) {
            throw new WebAuthnException('cross-origin use is not allowed');
        }
    }

    private static function remember(string $purpose, string $challenge, ?int $adminId): void
    {
        session()->put(self::SESSION_KEY, [
            'purpose' => $purpose, 'challenge' => base64_encode($challenge), 'admin' => $adminId, 'expires' => time() + self::TTL_SECONDS,
        ]);
    }

    /** One use only: the challenge is removed whether or not the check passes. */
    private static function take(string $purpose, ?int $adminId): ByteBuffer
    {
        $c = session()->pull(self::SESSION_KEY);
        if (! is_array($c) || $c['purpose'] !== $purpose || $c['expires'] < time() || ($c['admin'] ?? null) !== $adminId) {
            throw new RuntimeException('This passkey request expired. Try again.');
        }

        return new ByteBuffer(base64_decode($c['challenge'], true));
    }

    public static function toB64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function fromB64u(string $s): string
    {
        $bin = base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        if ($bin === false) {
            throw new RuntimeException('Malformed passkey data.');
        }

        return $bin;
    }
}
