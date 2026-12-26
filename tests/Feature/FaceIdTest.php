<?php

namespace Tests\Feature;

use App\Http\Controllers\FaceIdController;
use App\Models\BiometricCredential;
use App\Models\User;
use App\Services\WebAuthnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaceIdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Disposable EC P-256 private key used strictly for WebAuthn feature tests.
     */
    private const TEST_EC_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgadAYwBEVONSa4TWZ
KPRJKtJEjmO9UZIVgxeGnY6xvcShRANCAASXNCFFnswsXVt2WyX11NJO5IxP08xr
eMBeNe8K/+msdfZ9ddn1ZwuGfadS7NY0Ekbhw21y72be7Wu8/65TgeCI
-----END PRIVATE KEY-----
PEM;

    public function test_login_challenge_does_not_leak_credentials_to_unbound_devices(): void
    {
        $user = User::factory()->create();
        $pubPem = openssl_pkey_get_details(openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY))['key'];

        BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'secret_device_cred_abc123',
            'public_key' => $pubPem,
            'device_name' => 'iPhone 15 Pro',
            'device_token_hash' => hash('sha256', 'private-device-token-xyz'),
            'transports' => ['internal'],
        ]);

        // Unbound browser with no device cookie or hint must NOT receive credential IDs
        $response = $this->postJson('/face-id/login/challenge');

        $response->assertStatus(200);
        $response->assertJson([
            'registered' => false,
            'device_bound' => false,
            'has_any_registered' => true,
            'userVerification' => 'required',
            'hints' => ['client-device'],
            'allowCredentials' => [],
            'credentials' => [],
        ]);
    }

    public function test_login_challenge_returns_only_bound_device_credential_with_internal_transport(): void
    {
        $user = User::factory()->create();
        $pubPem = openssl_pkey_get_details(openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY))['key'];
        $deviceToken = 'bound-iphone-token-001';

        BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'iphone_cred_primary',
            'public_key' => $pubPem,
            'device_name' => 'iPhone (Face ID)',
            'device_token_hash' => hash('sha256', $deviceToken),
            'transports' => ['internal'],
        ]);

        BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'ipad_cred_other',
            'public_key' => $pubPem,
            'device_name' => 'iPad',
            'device_token_hash' => hash('sha256', 'other-device-token-002'),
            'transports' => ['internal'],
        ]);

        $response = $this->withCredentials()
            ->withCookie(FaceIdController::DEVICE_COOKIE, $deviceToken)
            ->postJson('/face-id/login/challenge');

        $response->assertStatus(200);
        $response->assertJson([
            'registered' => true,
            'device_bound' => true,
            'device_name' => 'iPhone (Face ID)',
            'userVerification' => 'required',
            'hints' => ['client-device'],
            'credentials' => ['iphone_cred_primary'],
        ]);
        $this->assertCount(1, $response->json('allowCredentials'));
        $this->assertSame(['internal'], $response->json('allowCredentials.0.transports'));
    }

    public function test_register_challenge_enforces_non_passkey_local_device_biometric_options(): void
    {
        $user = User::factory()->create([
            'name' => 'Gusti Swandana',
            'email' => 'gustiswandana@swanflow.com',
        ]);

        $response = $this->actingAs($user)->postJson('/face-id/register/challenge');

        $response->assertStatus(200);
        $response->assertJson([
            'authenticatorSelection' => [
                'authenticatorAttachment' => 'platform',
                'residentKey' => 'discouraged',
                'requireResidentKey' => false,
                'userVerification' => 'required',
            ],
            'hints' => ['client-device'],
            'attestation' => 'none',
            'user' => [
                'name' => 'gustiswandana@swanflow.com',
                'displayName' => 'Gusti Swandana',
            ],
        ]);
    }

    public function test_register_challenge_requires_authentication(): void
    {
        $response = $this->postJson('/face-id/register/challenge');

        $response->assertStatus(401);
    }

    public function test_full_cryptographic_registration_and_device_bound_login_flow(): void
    {
        $service = new WebAuthnService;
        $user = User::factory()->create([
            'name' => 'Gusti Swandana',
            'email' => 'gustiswandana@swanflow.com',
        ]);

        // 1. Request registration challenge
        $regChallengeRes = $this->actingAs($user)->postJson('/face-id/register/challenge');
        $regChallengeRes->assertStatus(200);
        $regChallengeHex = $regChallengeRes->json('challenge');
        $rpId = $regChallengeRes->json('rp.id');

        $credentialIdRaw = random_bytes(32);
        $credentialIdB64Url = $service->base64UrlEncode($credentialIdRaw);

        $expectedOrigin = rtrim((string) config('app.url', 'http://'.$rpId), '/');

        [$attestationB64, $regClientDataB64] = $this->buildRegistrationPayload(
            $service,
            $regChallengeHex,
            $rpId,
            $expectedOrigin,
            $credentialIdRaw
        );

        // 2. Verify registration and bind device via HttpOnly cookie
        $regVerifyRes = $this->actingAs($user)->postJson('/face-id/register/verify', [
            'credential_id' => $credentialIdB64Url,
            'device_name' => 'iPhone (Face ID)',
            'client_data_json' => $regClientDataB64,
            'attestation_object' => $attestationB64,
            'transports' => ['internal'],
        ]);

        $regVerifyRes->assertStatus(200);
        $regVerifyRes->assertJson([
            'success' => true,
            'credential_id' => $credentialIdB64Url,
        ]);
        $regVerifyRes->assertCookie(FaceIdController::DEVICE_COOKIE);

        $stored = BiometricCredential::where('credential_id', $credentialIdB64Url)->first();
        $this->assertNotNull($stored);
        $this->assertTrue($stored->hasCryptographicKey());
        $this->assertNotEmpty($stored->device_token_hash);

        // 3. Log out and verify pure m-banking Face ID login with real OpenSSL signature
        $this->post('/logout');
        $this->assertGuest();

        $loginChallengeRes = $this->postJson('/face-id/login/challenge', [
            'device_credential_id' => $credentialIdB64Url,
        ]);
        $loginChallengeRes->assertStatus(200);
        $this->assertTrue($loginChallengeRes->json('registered'));

        $loginChallengeHex = $loginChallengeRes->json('challenge');
        [$loginClientDataB64, $authDataB64, $signatureB64] = $this->buildAssertionPayload(
            $service,
            $loginChallengeHex,
            $rpId,
            $expectedOrigin,
            0x05,
            2
        );

        $loginVerifyRes = $this->postJson('/face-id/login/verify', [
            'credential_id' => $credentialIdB64Url,
            'client_data_json' => $loginClientDataB64,
            'authenticator_data' => $authDataB64,
            'signature' => $signatureB64,
        ]);

        $loginVerifyRes->assertStatus(200);
        $loginVerifyRes->assertJson([
            'success' => true,
            'redirect' => route('dashboard'),
        ]);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, $stored->fresh()->sign_count);
    }

    public function test_login_verify_rejects_forged_signature_and_legacy_unsigned_credentials(): void
    {
        $service = new WebAuthnService;
        $user = User::factory()->create();
        $pubPem = openssl_pkey_get_details(openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY))['key'];

        BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'signed_cred_1',
            'public_key' => $pubPem,
            'public_key_alg' => -7,
        ]);

        BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'legacy_unsigned_cred',
            'public_key' => null,
        ]);

        // Case A: Forged signature on valid cryptographic credential -> rejected 422
        $challengeRes = $this->postJson('/face-id/login/challenge', [
            'device_credential_id' => 'signed_cred_1',
        ]);
        $challengeHex = $challengeRes->json('challenge');
        $rpId = $challengeRes->json('rpId');

        $expectedOrigin = rtrim((string) config('app.url', 'http://'.$rpId), '/');

        [$clientDataB64, $authDataB64] = $this->buildAssertionPayload(
            $service,
            $challengeHex,
            $rpId,
            $expectedOrigin,
            0x05,
            1
        );

        $forgedRes = $this->postJson('/face-id/login/verify', [
            'credential_id' => 'signed_cred_1',
            'client_data_json' => $clientDataB64,
            'authenticator_data' => $authDataB64,
            'signature' => $service->base64UrlEncode(str_repeat("\xFF", 64)),
        ]);

        $forgedRes->assertStatus(422);
        $forgedRes->assertJson(['success' => false]);
        $this->assertGuest();

        // Case B: Legacy unsigned credential -> rejected 422 with needs_upgrade flag
        $this->postJson('/face-id/login/challenge', [
            'device_credential_id' => 'legacy_unsigned_cred',
        ]);

        $legacyRes = $this->postJson('/face-id/login/verify', [
            'credential_id' => 'legacy_unsigned_cred',
            'client_data_json' => $clientDataB64,
            'authenticator_data' => $authDataB64,
            'signature' => $service->base64UrlEncode('dummy'),
        ]);

        $legacyRes->assertStatus(422);
        $legacyRes->assertJson([
            'success' => false,
            'needs_upgrade' => true,
        ]);
        $this->assertGuest();
    }

    public function test_login_verify_fails_if_session_challenge_is_missing(): void
    {
        $response = $this->postJson('/face-id/login/verify', [
            'credential_id' => 'sample_cred',
            'client_data_json' => 'e30',
            'authenticator_data' => 'AAAA',
            'signature' => 'AAAA',
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
    }

    public function test_user_can_delete_biometric_credential_and_clears_device_cookie(): void
    {
        $user = User::factory()->create();
        $deviceToken = 'token-to-clear-123';
        $cred = BiometricCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'cred_to_delete',
            'device_token_hash' => hash('sha256', $deviceToken),
        ]);

        $response = $this->actingAs($user)
            ->withCookie(FaceIdController::DEVICE_COOKIE, $deviceToken)
            ->delete("/face-id/{$cred->id}");

        $response->assertRedirect('/profile');
        $response->assertCookieExpired(FaceIdController::DEVICE_COOKIE);
        $this->assertDatabaseMissing('biometric_credentials', ['id' => $cred->id]);
    }

    public function test_user_cannot_delete_another_users_biometric_credential(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $credB = BiometricCredential::create([
            'user_id' => $userB->id,
            'credential_id' => 'user_b_cred',
        ]);

        $response = $this->actingAs($userA)->delete("/face-id/{$credB->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('biometric_credentials', ['id' => $credB->id]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function buildRegistrationPayload(
        WebAuthnService $service,
        string $challengeHex,
        string $rpId,
        string $origin,
        string $credentialIdRaw,
    ): array {
        $privKey = openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY);
        $details = openssl_pkey_get_details($privKey);
        $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $coseKeyCbor = "\xA5"
            ."\x01\x02"
            ."\x03\x26"
            ."\x20\x01"
            ."\x21\x58\x20".$x
            ."\x22\x58\x20".$y;

        $authData = hash('sha256', $rpId, true)
            .chr(0x45)
            .pack('N', 1)
            .str_repeat("\x00", 16)
            .pack('n', strlen($credentialIdRaw))
            .$credentialIdRaw
            .$coseKeyCbor;

        $len = strlen($authData);
        $authDataCbor = $len < 256 ? "\x58".chr($len).$authData : "\x59".pack('n', $len).$authData;

        $attestationCbor = "\xA3"
            ."\x63fmt\x64none"
            ."\x68authData".$authDataCbor
            ."\x67attStmt\xA0";

        $clientDataJson = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $service->base64UrlEncode(hex2bin($challengeHex)),
            'origin' => $origin,
        ]);

        return [
            $service->base64UrlEncode($attestationCbor),
            $service->base64UrlEncode($clientDataJson),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildAssertionPayload(
        WebAuthnService $service,
        string $challengeHex,
        string $rpId,
        string $origin,
        int $flags,
        int $signCount,
    ): array {
        $privKey = openssl_pkey_get_private(self::TEST_EC_PRIVATE_KEY);

        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $service->base64UrlEncode(hex2bin($challengeHex)),
            'origin' => $origin,
        ]);

        $authData = hash('sha256', $rpId, true)
            .chr($flags)
            .pack('N', $signCount);

        $signedPayload = $authData.hash('sha256', $clientDataJson, true);
        openssl_sign($signedPayload, $signatureRaw, $privKey, OPENSSL_ALGO_SHA256);

        return [
            $service->base64UrlEncode($clientDataJson),
            $service->base64UrlEncode($authData),
            $service->base64UrlEncode($signatureRaw),
        ];
    }
}
