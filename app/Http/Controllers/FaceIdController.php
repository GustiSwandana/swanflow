<?php

namespace App\Http\Controllers;

use App\Models\BiometricCredential;
use App\Models\User;
use App\Services\WebAuthnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use RuntimeException;

class FaceIdController extends Controller
{
    public const DEVICE_COOKIE = 'swanflow_bio_device';

    public const DEVICE_COOKIE_MINUTES = 525600; // 1 year

    public function __construct(
        protected WebAuthnService $webAuthn
    ) {}

    /**
     * Locate the biometric credential bound specifically to this device via
     * the HttpOnly device cookie or an explicit device credential hint.
     */
    public static function resolveDeviceCredential(Request $request, ?string $hintCredentialId = null): ?BiometricCredential
    {
        $deviceToken = $request->cookie(self::DEVICE_COOKIE);
        if (is_string($deviceToken) && $deviceToken !== '') {
            $tokenHash = hash('sha256', $deviceToken);
            $byCookie = BiometricCredential::where('device_token_hash', $tokenHash)->first();
            if ($byCookie) {
                return $byCookie;
            }
        }

        if (is_string($hintCredentialId) && $hintCredentialId !== '') {
            return BiometricCredential::where('credential_id', $hintCredentialId)->first();
        }

        return null;
    }

    /**
     * Provide a single-device pure biometric login challenge (m-banking style).
     * Never exposes credentials from other devices to unauthenticated callers.
     */
    public function loginChallenge(Request $request): JsonResponse
    {
        $challengeBytes = random_bytes(32);
        $challengeHex = bin2hex($challengeBytes);
        $challengeB64Url = $this->webAuthn->base64UrlEncode($challengeBytes);

        $request->session()->put('face_id_login_challenge', $challengeHex);
        $request->session()->put('face_id_login_uv', 'required');

        $hintCredentialId = $request->input('device_credential_id');
        $deviceCredential = self::resolveDeviceCredential(
            $request,
            is_string($hintCredentialId) ? $hintCredentialId : null
        );

        $allowCredentials = [];
        $needsUpgrade = false;

        if ($deviceCredential !== null) {
            if (! $deviceCredential->hasCryptographicKey()) {
                $needsUpgrade = true;
            } else {
                $allowCredentials[] = [
                    'type' => 'public-key',
                    'id' => $deviceCredential->credential_id,
                    'transports' => $deviceCredential->transports ?: ['internal'],
                ];
            }
        }

        return response()->json([
            'challenge' => $challengeHex,
            'challenge_b64url' => $challengeB64Url,
            'registered' => $deviceCredential !== null && ! $needsUpgrade,
            'device_bound' => $deviceCredential !== null,
            'needs_upgrade' => $needsUpgrade,
            'device_name' => $deviceCredential?->device_name,
            'has_any_registered' => BiometricCredential::exists(),
            'rpId' => $request->getHost(),
            'userVerification' => 'required',
            'hints' => ['client-device'],
            'timeout' => 60000,
            'allowCredentials' => $allowCredentials,
            'credentials' => array_column($allowCredentials, 'id'),
        ]);
    }

    /**
     * Cryptographically verify local biometric assertion and authenticate the user.
     */
    public function loginVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'credential_id' => ['required', 'string', 'max:500'],
            'client_data_json' => ['required', 'string'],
            'authenticator_data' => ['required', 'string'],
            'signature' => ['required', 'string'],
        ], [
            'credential_id.required' => 'ID kredensial biometrik wajib disertakan.',
            'client_data_json.required' => 'Data verifikasi client_data_json tidak lengkap.',
            'authenticator_data.required' => 'Data authenticator_data dari perangkat tidak lengkap.',
            'signature.required' => 'Tanda tangan biometrik tidak ditemukan.',
        ]);

        $storedChallenge = $request->session()->get('face_id_login_challenge');
        $expectedUv = $request->session()->get('face_id_login_uv', 'required');

        if (! is_string($storedChallenge) || $storedChallenge === '') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi verifikasi Face ID telah kedaluwarsa. Silakan ketuk Face ID lagi.',
            ], 422);
        }

        $credential = BiometricCredential::with('user')
            ->where('credential_id', $validated['credential_id'])
            ->first();

        if (! $credential || ! $credential->user) {
            $request->session()->forget(['face_id_login_challenge', 'face_id_login_uv']);

            return response()->json([
                'success' => false,
                'message' => 'Kredensial Face ID tidak ditemukan di server. Silakan masuk dengan PIN lalu aktifkan ulang di Profil.',
            ], 404);
        }

        if (! $credential->hasCryptographicKey()) {
            $request->session()->forget(['face_id_login_challenge', 'face_id_login_uv']);

            return response()->json([
                'success' => false,
                'needs_upgrade' => true,
                'message' => 'Kredensial Face ID versi lama perlu diperbarui. Masuk dengan PIN lalu aktifkan ulang Face ID di menu Profil.',
            ], 422);
        }

        try {
            $verification = $this->webAuthn->verifyAssertion(
                clientDataJsonB64: $validated['client_data_json'],
                authenticatorDataB64: $validated['authenticator_data'],
                signatureB64: $validated['signature'],
                storedPublicKeyPem: (string) $credential->public_key,
                storedAlg: (int) ($credential->public_key_alg ?: -7),
                storedSignCount: (int) ($credential->sign_count ?: 0),
                expectedChallengeHex: $storedChallenge,
                expectedRpId: $request->getHost(),
                expectedOrigin: $request->getSchemeAndHttpHost(),
                requireUserVerification: $expectedUv === 'required',
            );
        } catch (RuntimeException $e) {
            $request->session()->forget(['face_id_login_challenge', 'face_id_login_uv']);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        // Maintain or issue HttpOnly device binding cookie for seamless m-banking login
        $existingToken = $request->cookie(self::DEVICE_COOKIE);
        $deviceTokenToSet = null;
        $updates = [
            'sign_count' => $verification['sign_count'],
            'last_used_at' => now(),
        ];

        if (
            ! is_string($existingToken) ||
            $existingToken === '' ||
            empty($credential->device_token_hash) ||
            ! hash_equals($credential->device_token_hash, hash('sha256', $existingToken))
        ) {
            $deviceTokenToSet = bin2hex(random_bytes(32));
            $updates['device_token_hash'] = hash('sha256', $deviceTokenToSet);
        }

        $credential->update($updates);

        $request->session()->forget(['face_id_login_challenge', 'face_id_login_uv']);
        Auth::login($credential->user, true);
        $request->session()->regenerate();
        $request->session()->put('last_activity_time', now()->timestamp);

        $response = response()->json([
            'success' => true,
            'message' => 'Verifikasi biometrik berhasil. Selamat datang kembali, '.$credential->user->name.'!',
            'redirect' => route('dashboard'),
            'credential_id' => $credential->credential_id,
        ]);

        if ($deviceTokenToSet !== null) {
            $response->withCookie($this->makeDeviceCookie($request, $deviceTokenToSet));
        }

        return $response;
    }

    /**
     * Provide options for local device-bound biometric activation (non-passkey mode).
     */
    public function registerChallenge(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $challengeBytes = random_bytes(32);
        $challengeHex = bin2hex($challengeBytes);
        $challengeB64Url = $this->webAuthn->base64UrlEncode($challengeBytes);

        $request->session()->put('face_id_register_challenge', $challengeHex);
        $request->session()->put('face_id_register_uv', 'required');

        $excludeCredentials = $user->biometricCredentials()
            ->whereNotNull('public_key')
            ->get()
            ->filter(fn (BiometricCredential $cred) => $cred->hasCryptographicKey())
            ->map(fn (BiometricCredential $cred) => [
                'type' => 'public-key',
                'id' => $cred->credential_id,
                'transports' => $cred->transports ?: ['internal'],
            ])
            ->values()
            ->all();

        return response()->json([
            'challenge' => $challengeHex,
            'challenge_b64url' => $challengeB64Url,
            'rp' => [
                'name' => 'SwanFlow',
                'id' => $request->getHost(),
            ],
            'user' => [
                'id' => (string) $user->id,
                'id_b64url' => $this->webAuthn->base64UrlEncode('swanflow-device-user-'.$user->id),
                'name' => $user->email,
                'displayName' => $user->name,
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
                ['type' => 'public-key', 'alg' => -257],
            ],
            'excludeCredentials' => $excludeCredentials,
            'authenticatorSelection' => [
                'authenticatorAttachment' => 'platform',
                'residentKey' => 'discouraged',
                'requireResidentKey' => false,
                'userVerification' => 'required',
            ],
            'hints' => ['client-device'],
            'attestation' => 'none',
            'timeout' => 60000,
        ]);
    }

    /**
     * Verify attestation response, store verified public key, and bind THIS physical device.
     */
    public function registerVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'credential_id' => ['required', 'string', 'max:500'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'client_data_json' => ['required', 'string'],
            'attestation_object' => ['nullable', 'string'],
            'public_key' => ['nullable', 'string'],
            'public_key_alg' => ['nullable', 'integer'],
            'transports' => ['nullable', 'array'],
            'transports.*' => ['string', 'max:32'],
        ], [
            'credential_id.required' => 'ID kredensial biometrik wajib disertakan.',
            'client_data_json.required' => 'Data pendaftaran client_data_json tidak lengkap.',
        ]);

        $storedChallenge = $request->session()->get('face_id_register_challenge');
        $expectedUv = $request->session()->get('face_id_register_uv', 'required');

        if (! is_string($storedChallenge) || $storedChallenge === '') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi pendaftaran Face ID telah kedaluwarsa. Silakan ulangi.',
            ], 422);
        }

        try {
            $verified = $this->webAuthn->verifyRegistration(
                clientDataJsonB64: $validated['client_data_json'],
                attestationObjectB64: $validated['attestation_object'] ?? null,
                expectedChallengeHex: $storedChallenge,
                expectedRpId: $request->getHost(),
                expectedOrigin: $request->getSchemeAndHttpHost(),
                fallbackSpkiB64: $validated['public_key'] ?? null,
                fallbackAlg: (int) ($validated['public_key_alg'] ?? -7),
                requireUserVerification: $expectedUv === 'required',
            );
        } catch (RuntimeException $e) {
            $request->session()->forget(['face_id_register_challenge', 'face_id_register_uv']);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();

        // Remove any previous credential bound to this exact device cookie so 1 device = 1 clean m-banking binding
        $previousToken = $request->cookie(self::DEVICE_COOKIE);
        if (is_string($previousToken) && $previousToken !== '') {
            $user->biometricCredentials()
                ->where('device_token_hash', hash('sha256', $previousToken))
                ->where('credential_id', '!=', $validated['credential_id'])
                ->delete();
        }

        // Also clean up any legacy unsigned credentials for this user once upgraded
        $user->biometricCredentials()
            ->whereNull('public_key')
            ->delete();

        $newDeviceToken = bin2hex(random_bytes(32));
        $credentialIdToStore = $verified['credential_id'] !== '' ? $verified['credential_id'] : $validated['credential_id'];

        $transports = ! empty($validated['transports'])
            ? array_values(array_unique(array_intersect($validated['transports'], ['internal', 'hybrid', 'usb', 'nfc', 'ble'])))
            : ['internal'];

        if (empty($transports)) {
            $transports = ['internal'];
        }

        $credential = $user->biometricCredentials()->updateOrCreate(
            ['credential_id' => $credentialIdToStore],
            [
                'device_name' => $validated['device_name'] ?? 'iPhone (Face ID)',
                'public_key' => $verified['public_key'],
                'public_key_alg' => $verified['public_key_alg'],
                'sign_count' => $verified['sign_count'],
                'device_token_hash' => hash('sha256', $newDeviceToken),
                'transports' => $transports,
                'last_used_at' => now(),
            ]
        );

        $request->session()->forget(['face_id_register_challenge', 'face_id_register_uv']);

        return response()->json([
            'success' => true,
            'message' => 'Login Face ID / Biometrik berhasil diaktifkan di perangkat ini!',
            'id' => $credential->id,
            'credential_id' => $credential->credential_id,
            'device_name' => $credential->device_name,
        ])->withCookie($this->makeDeviceCookie($request, $newDeviceToken));
    }

    /**
     * Delete a registered biometric credential and unbind cookie if it belongs to this device.
     */
    public function destroy(Request $request, BiometricCredential $credential): RedirectResponse|JsonResponse
    {
        if ($credential->user_id !== $request->user()->id) {
            abort(403, 'Aksi tidak diizinkan.');
        }

        $isCurrentDevice = false;
        $currentToken = $request->cookie(self::DEVICE_COOKIE);
        if (
            is_string($currentToken) &&
            $currentToken !== '' &&
            ! empty($credential->device_token_hash) &&
            hash_equals($credential->device_token_hash, hash('sha256', $currentToken))
        ) {
            $isCurrentDevice = true;
        }

        $removedCredentialId = $credential->credential_id;
        $credential->delete();

        $forgetCookie = $isCurrentDevice ? Cookie::forget(self::DEVICE_COOKIE) : null;

        if ($request->wantsJson() || $request->ajax()) {
            $response = response()->json([
                'success' => true,
                'removed_credential_id' => $removedCredentialId,
                'unbound_current_device' => $isCurrentDevice,
                'message' => 'Login Face ID berhasil dinonaktifkan pada perangkat tersebut.',
            ]);

            return $forgetCookie ? $response->withCookie($forgetCookie) : $response;
        }

        $redirect = redirect()->route('profile.edit')
            ->with('success', 'Login Face ID berhasil dinonaktifkan dari perangkat tersebut.');

        return $forgetCookie ? $redirect->withCookie($forgetCookie) : $redirect;
    }

    /**
     * Build the HttpOnly device-binding cookie used to recognize this phone at login.
     */
    protected function makeDeviceCookie(Request $request, string $deviceToken): \Symfony\Component\HttpFoundation\Cookie
    {
        return cookie(
            name: self::DEVICE_COOKIE,
            value: $deviceToken,
            minutes: self::DEVICE_COOKIE_MINUTES,
            path: '/',
            domain: null,
            secure: $request->isSecure() || app()->isProduction(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }
}
