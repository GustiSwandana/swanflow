<?php

namespace Tests\Unit;

use App\Services\WebAuthnService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class WebAuthnServiceTest extends TestCase
{
    /**
     * Disposable P-256 EC private key exclusively for unit testing WebAuthn signing.
     */
    private const TEST_EC_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgadAYwBEVONSa4TWZ
KPRJKtJEjmO9UZIVgxeGnY6xvcShRANCAASXNCFFnswsXVt2WyX11NJO5IxP08xr
eMBeNe8K/+msdfZ9ddn1ZwuGfadS7NY0Ekbhw21y72be7Wu8/65TgeCI
-----END PRIVATE KEY-----
PEM;

    private WebAuthnService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WebAuthnService;
    }

    public function test_verify_registration_parses_cbor_attestation_and_extracts_valid_es256_pem(): void
    {
        $challengeHex = bin2hex(random_bytes(32));
        $rpId = 'swanflow.space';
        $origin = 'https://swanflow.space';
        $credentialIdRaw = random_bytes(32);

        [$attestationB64, $clientDataB64, $expectedPubPem] = $this->buildRegistrationPayload(
            challengeHex: $challengeHex,
            rpId: $rpId,
            origin: $origin,
            credentialIdRaw: $credentialIdRaw,
            flags: 0x45, // UP (0x01) + UV (0x04) + AT (0x40)
            signCount: 1,
        );

        $result = $this->service->verifyRegistration(
            clientDataJsonB64: $clientDataB64,
            attestationObjectB64: $attestationB64,
            expectedChallengeHex: $challengeHex,
            expectedRpId: $rpId,
            expectedOrigin: $origin,
            requireUserVerification: true,
        );

        $this->assertSame($this->service->base64UrlEncode($credentialIdRaw), $result['credential_id']);
        $this->assertSame(-7, $result['public_key_alg']);
        $this->assertSame(1, $result['sign_count']);
        $this->assertTrue($result['user_verified']);
        $this->assertSame(trim($expectedPubPem), trim($result['public_key']));
    }

    public function test_verify_assertion_accepts_valid_ecdsa_p256_signature_and_updates_sign_count(): void
    {
        $challengeHex = bin2hex(random_bytes(32));
        $rpId = 'swanflow.space';
        $origin = 'https://swanflow.space';

        [$pubPem, $clientDataB64, $authDataB64, $signatureB64] = $this->buildAssertionPayload(
            challengeHex: $challengeHex,
            rpId: $rpId,
            origin: $origin,
            flags: 0x05, // UP + UV
            signCount: 4,
        );

        $result = $this->service->verifyAssertion(
            clientDataJsonB64: $clientDataB64,
            authenticatorDataB64: $authDataB64,
            signatureB64: $signatureB64,
            storedPublicKeyPem: $pubPem,
            storedAlg: -7,
            storedSignCount: 3,
            expectedChallengeHex: $challengeHex,
            expectedRpId: $rpId,
            expectedOrigin: $origin,
            requireUserVerification: true,
        );

        $this->assertSame(4, $result['sign_count']);
        $this->assertTrue($result['user_verified']);
    }

    public function test_verify_assertion_rejects_tampered_signature(): void
    {
        $challengeHex = bin2hex(random_bytes(32));
        $rpId = 'swanflow.space';
        $origin = 'https://swanflow.space';

        [$pubPem, $clientDataB64, $authDataB64] = $this->buildAssertionPayload(
            challengeHex: $challengeHex,
            rpId: $rpId,
            origin: $origin,
            flags: 0x05,
            signCount: 0,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Tanda tangan kriptografi biometrik tidak valid');

        $this->service->verifyAssertion(
            clientDataJsonB64: $clientDataB64,
            authenticatorDataB64: $authDataB64,
            signatureB64: $this->service->base64UrlEncode(str_repeat("\xAA", 64)),
            storedPublicKeyPem: $pubPem,
            storedAlg: -7,
            storedSignCount: 0,
            expectedChallengeHex: $challengeHex,
            expectedRpId: $rpId,
            expectedOrigin: $origin,
            requireUserVerification: true,
        );
    }

    public function test_verify_assertion_rejects_when_user_verification_flag_is_missing(): void
    {
        $challengeHex = bin2hex(random_bytes(32));
        $rpId = 'swanflow.space';
        $origin = 'https://swanflow.space';

        [$pubPem, $clientDataB64, $authDataB64, $signatureB64] = $this->buildAssertionPayload(
            challengeHex: $challengeHex,
            rpId: $rpId,
            origin: $origin,
            flags: 0x01, // UP only, UV = 0
            signCount: 0,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Verifikasi Face ID / biometrik perangkat belum terkonfirmasi');

        $this->service->verifyAssertion(
            clientDataJsonB64: $clientDataB64,
            authenticatorDataB64: $authDataB64,
            signatureB64: $signatureB64,
            storedPublicKeyPem: $pubPem,
            storedAlg: -7,
            storedSignCount: 0,
            expectedChallengeHex: $challengeHex,
            expectedRpId: $rpId,
            expectedOrigin: $origin,
            requireUserVerification: true,
        );
    }

    public function test_verify_assertion_rejects_mismatched_origin_or_rp_id(): void
    {
        $challengeHex = bin2hex(random_bytes(32));

        [$pubPem, $clientDataB64, $authDataB64, $signatureB64] = $this->buildAssertionPayload(
            challengeHex: $challengeHex,
            rpId: 'evil.example',
            origin: 'https://evil.example',
            flags: 0x05,
            signCount: 0,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Domain asal verifikasi biometrik tidak sesuai');

        $this->service->verifyAssertion(
            clientDataJsonB64: $clientDataB64,
            authenticatorDataB64: $authDataB64,
            signatureB64: $signatureB64,
            storedPublicKeyPem: $pubPem,
            storedAlg: -7,
            storedSignCount: 0,
            expectedChallengeHex: $challengeHex,
            expectedRpId: 'swanflow.space',
            expectedOrigin: 'https://swanflow.space',
            requireUserVerification: true,
        );
    }

    public function test_verify_assertion_rejects_replayed_sign_count(): void
    {
        $challengeHex = bin2hex(random_bytes(32));
        $rpId = 'swanflow.space';
        $origin = 'https://swanflow.space';

        [$pubPem, $clientDataB64, $authDataB64, $signatureB64] = $this->buildAssertionPayload(
            challengeHex: $challengeHex,
            rpId: $rpId,
            origin: $origin,
            flags: 0x05,
            signCount: 5,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Anomali counter kredensial biometrik');

        $this->service->verifyAssertion(
            clientDataJsonB64: $clientDataB64,
            authenticatorDataB64: $authDataB64,
            signatureB64: $signatureB64,
            storedPublicKeyPem: $pubPem,
            storedAlg: -7,
            storedSignCount: 5,
            expectedChallengeHex: $challengeHex,
            expectedRpId: $rpId,
            expectedOrigin: $origin,
            requireUserVerification: true,
        );
    }

    /**
     * Build a real CBOR attestationObject & clientDataJSON using the test EC P-256 keypair.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildRegistrationPayload(
        string $challengeHex,
        string $rpId,
        string $origin,
        string $credentialIdRaw,
        int $flags,
        int $signCount,
    ): array {
        $privKey = openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY);
        $details = openssl_pkey_get_details($privKey);
        $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        // COSE EC2 P-256 map: {1: 2, 3: -7, -1: 1, -2: x, -3: y}
        $coseKeyCbor = "\xA5"
            ."\x01\x02"
            ."\x03\x26"
            ."\x20\x01"
            ."\x21\x58\x20".$x
            ."\x22\x58\x20".$y;

        $authData = hash('sha256', $rpId, true)
            .chr($flags)
            .pack('N', $signCount)
            .str_repeat("\x00", 16)
            .pack('n', strlen($credentialIdRaw))
            .$credentialIdRaw
            .$coseKeyCbor;

        // CBOR map {"fmt": "none", "authData": <bytes>, "attStmt": {}}
        $attestationCbor = "\xA3"
            ."\x63fmt\x64none"
            ."\x68authData".$this->encodeCborBytes($authData)
            ."\x67attStmt\xA0";

        $clientDataJson = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $this->service->base64UrlEncode(hex2bin($challengeHex)),
            'origin' => $origin,
        ]);

        return [
            $this->service->base64UrlEncode($attestationCbor),
            $this->service->base64UrlEncode($clientDataJson),
            $details['key'],
        ];
    }

    /**
     * Build a real OpenSSL-signed WebAuthn assertion payload.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function buildAssertionPayload(
        string $challengeHex,
        string $rpId,
        string $origin,
        int $flags,
        int $signCount,
    ): array {
        $privKey = openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY);
        $details = openssl_pkey_get_details($privKey);

        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $this->service->base64UrlEncode(hex2bin($challengeHex)),
            'origin' => $origin,
        ]);

        $authData = hash('sha256', $rpId, true)
            .chr($flags)
            .pack('N', $signCount);

        $signedPayload = $authData.hash('sha256', $clientDataJson, true);
        openssl_sign($signedPayload, $signatureRaw, $privKey, OPENSSL_ALGO_SHA256);

        return [
            $details['key'],
            $this->service->base64UrlEncode($clientDataJson),
            $this->service->base64UrlEncode($authData),
            $this->service->base64UrlEncode($signatureRaw),
        ];
    }

    private function encodeCborBytes(string $bytes): string
    {
        $len = strlen($bytes);
        if ($len < 24) {
            return chr(0x40 | $len).$bytes;
        }
        if ($len < 256) {
            return "\x58".chr($len).$bytes;
        }

        return "\x59".pack('n', $len).$bytes;
    }
}
