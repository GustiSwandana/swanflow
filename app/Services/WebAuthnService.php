<?php

namespace App\Services;

use RuntimeException;

class WebAuthnService
{
    /**
     * Encode binary data to Base64URL without padding.
     */
    public function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /**
     * Decode Base64 or Base64URL string into raw binary bytes.
     */
    public function base64UrlDecode(string $encoded): string
    {
        $normalized = strtr(trim($encoded), '-_', '+/');
        $padding = strlen($normalized) % 4;
        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);
        if ($decoded === false) {
            throw new RuntimeException('Data biometrik Base64 tidak valid.');
        }

        return $decoded;
    }

    /**
     * Verify WebAuthn registration response (attestationObject + clientDataJSON)
     * and extract the verified PEM public key, algorithm, and sign counter.
     *
     * @return array{credential_id: string, public_key: string, public_key_alg: int, sign_count: int, user_verified: bool}
     */
    public function verifyRegistration(
        string $clientDataJsonB64,
        ?string $attestationObjectB64,
        string $expectedChallengeHex,
        string $expectedRpId,
        string $expectedOrigin,
        ?string $fallbackSpkiB64 = null,
        int $fallbackAlg = -7,
        bool $requireUserVerification = false
    ): array {
        $clientDataRaw = $this->base64UrlDecode($clientDataJsonB64);
        $this->assertValidClientData(
            $clientDataRaw,
            'webauthn.create',
            $expectedChallengeHex,
            $expectedOrigin
        );

        $publicKeyPem = null;
        $publicKeyAlg = $fallbackAlg;
        $signCount = 0;
        $credentialIdB64Url = '';
        $userVerified = false;

        if (! empty($attestationObjectB64)) {
            $attestationRaw = $this->base64UrlDecode($attestationObjectB64);
            $offset = 0;
            $attestation = $this->decodeCbor($attestationRaw, $offset);

            if (! is_array($attestation) || ! isset($attestation['authData']) || ! is_string($attestation['authData'])) {
                throw new RuntimeException('Struktur attestationObject biometrik tidak valid.');
            }

            $authData = $this->parseAuthenticatorData($attestation['authData'], true);

            $this->assertRpIdHash($authData['rpIdHash'], $expectedRpId);

            if (! $authData['up']) {
                throw new RuntimeException('Verifikasi kehadiran pengguna (UP) tidak terpenuhi.');
            }

            if ($requireUserVerification && ! $authData['uv']) {
                throw new RuntimeException('Verifikasi biometrik perangkat (Face ID / Sidik Jari) wajib diselesaikan.');
            }

            $signCount = $authData['signCount'];
            $userVerified = $authData['uv'];

            if (! empty($authData['credentialId'])) {
                $credentialIdB64Url = $this->base64UrlEncode($authData['credentialId']);
            }

            if (is_array($authData['cosePublicKey'])) {
                [$publicKeyPem, $publicKeyAlg] = $this->coseKeyToPem($authData['cosePublicKey']);
            }
        }

        if ($publicKeyPem === null && ! empty($fallbackSpkiB64)) {
            $spkiDer = $this->base64UrlDecode($fallbackSpkiB64);
            $publicKeyPem = $this->spkiDerToPem($spkiDer);
        }

        if ($publicKeyPem === null) {
            throw new RuntimeException('Kunci publik biometrik tidak ditemukan dalam respons perangkat.');
        }

        $this->assertValidPemPublicKey($publicKeyPem);

        return [
            'credential_id' => $credentialIdB64Url,
            'public_key' => $publicKeyPem,
            'public_key_alg' => $publicKeyAlg,
            'sign_count' => $signCount,
            'user_verified' => $userVerified,
        ];
    }

    /**
     * Verify WebAuthn login assertion cryptographically against the stored public key.
     *
     * @return array{sign_count: int, user_verified: bool}
     */
    public function verifyAssertion(
        string $clientDataJsonB64,
        string $authenticatorDataB64,
        string $signatureB64,
        string $storedPublicKeyPem,
        int $storedAlg,
        int $storedSignCount,
        string $expectedChallengeHex,
        string $expectedRpId,
        string $expectedOrigin,
        bool $requireUserVerification = true
    ): array {
        $clientDataRaw = $this->base64UrlDecode($clientDataJsonB64);
        $this->assertValidClientData(
            $clientDataRaw,
            'webauthn.get',
            $expectedChallengeHex,
            $expectedOrigin
        );

        $authDataRaw = $this->base64UrlDecode($authenticatorDataB64);
        $authData = $this->parseAuthenticatorData($authDataRaw, false);

        $this->assertRpIdHash($authData['rpIdHash'], $expectedRpId);

        if (! $authData['up']) {
            throw new RuntimeException('Verifikasi kehadiran pengguna (UP) gagal.');
        }

        if ($requireUserVerification && ! $authData['uv']) {
            throw new RuntimeException('Verifikasi Face ID / biometrik perangkat belum terkonfirmasi.');
        }

        $newSignCount = $authData['signCount'];
        if ($storedSignCount > 0 && $newSignCount > 0 && $newSignCount <= $storedSignCount) {
            throw new RuntimeException('Anomali counter kredensial biometrik terdeteksi. Silakan masuk dengan PIN.');
        }

        $signatureRaw = $this->base64UrlDecode($signatureB64);
        $clientDataHash = hash('sha256', $clientDataRaw, true);
        $signedPayload = $authDataRaw.$clientDataHash;

        $publicKey = openssl_pkey_get_public($storedPublicKeyPem);
        if ($publicKey === false) {
            throw new RuntimeException('Kunci publik biometrik tersimpan tidak valid.');
        }

        $opensslAlgo = $this->mapCoseAlgorithmToOpenSsl($storedAlg);
        $verified = openssl_verify($signedPayload, $signatureRaw, $publicKey, $opensslAlgo);

        if ($verified !== 1) {
            throw new RuntimeException('Tanda tangan kriptografi biometrik tidak valid.');
        }

        return [
            'sign_count' => max($storedSignCount, $newSignCount),
            'user_verified' => $authData['uv'],
        ];
    }

    /**
     * Validate clientDataJSON type, challenge, and origin.
     */
    public function assertValidClientData(
        string $clientDataRaw,
        string $expectedType,
        string $expectedChallengeHex,
        string $expectedOrigin
    ): void {
        $clientData = json_decode($clientDataRaw, true);

        if (! is_array($clientData)) {
            throw new RuntimeException('Struktur data biometrik client_data_json tidak valid.');
        }

        if (($clientData['type'] ?? null) !== $expectedType) {
            throw new RuntimeException('Tipe verifikasi WebAuthn tidak sesuai.');
        }

        $receivedChallenge = (string) ($clientData['challenge'] ?? '');
        if ($receivedChallenge === '' || ! $this->challengesMatch($receivedChallenge, $expectedChallengeHex)) {
            throw new RuntimeException('Verifikasi biometrik gagal (challenge mismatch).');
        }

        $receivedOrigin = (string) ($clientData['origin'] ?? '');
        if ($receivedOrigin === '' || ! $this->originsMatch($receivedOrigin, $expectedOrigin)) {
            throw new RuntimeException('Domain asal verifikasi biometrik tidak sesuai.');
        }
    }

    /**
     * Compare WebAuthn Base64URL challenge against expected hex challenge in constant time.
     */
    public function challengesMatch(string $receivedChallenge, string $expectedChallengeHex): bool
    {
        $normalizedReceived = rtrim(strtr($receivedChallenge, '-_', '+/'), '=');
        $expectedBinary = @hex2bin($expectedChallengeHex);
        $expectedBase64 = $expectedBinary !== false
            ? rtrim(base64_encode($expectedBinary), '=')
            : rtrim($expectedChallengeHex, '=');

        return hash_equals($expectedBase64, $normalizedReceived)
            || hash_equals($expectedChallengeHex, $receivedChallenge);
    }

    /**
     * Parse binary authenticatorData into its WebAuthn components.
     *
     * @return array{rpIdHash: string, flags: int, up: bool, uv: bool, at: bool, signCount: int, aaguid: ?string, credentialId: ?string, cosePublicKey: ?array<int|string, mixed>}
     */
    public function parseAuthenticatorData(string $authData, bool $expectAttestedCredentialData): array
    {
        if (strlen($authData) < 37) {
            throw new RuntimeException('Data authenticatorData terlalu pendek.');
        }

        $rpIdHash = substr($authData, 0, 32);
        $flags = ord($authData[32]);
        $signCountParts = unpack('N', substr($authData, 33, 4));
        $signCount = (int) ($signCountParts[1] ?? 0);

        $up = ($flags & 0x01) !== 0;
        $uv = ($flags & 0x04) !== 0;
        $at = ($flags & 0x40) !== 0;

        $aaguid = null;
        $credentialId = null;
        $cosePublicKey = null;

        if ($expectAttestedCredentialData && $at) {
            if (strlen($authData) < 55) {
                throw new RuntimeException('Attested credential data pada authenticatorData tidak lengkap.');
            }

            $aaguid = substr($authData, 37, 16);
            $credIdLenParts = unpack('n', substr($authData, 53, 2));
            $credIdLen = (int) ($credIdLenParts[1] ?? 0);

            if ($credIdLen <= 0 || strlen($authData) < 55 + $credIdLen) {
                throw new RuntimeException('Panjang credential ID biometrik tidak valid.');
            }

            $credentialId = substr($authData, 55, $credIdLen);
            $coseBytes = substr($authData, 55 + $credIdLen);

            if ($coseBytes !== '') {
                $offset = 0;
                $decoded = $this->decodeCbor($coseBytes, $offset);
                if (is_array($decoded)) {
                    $cosePublicKey = $decoded;
                }
            }
        }

        return [
            'rpIdHash' => $rpIdHash,
            'flags' => $flags,
            'up' => $up,
            'uv' => $uv,
            'at' => $at,
            'signCount' => $signCount,
            'aaguid' => $aaguid,
            'credentialId' => $credentialId,
            'cosePublicKey' => $cosePublicKey,
        ];
    }

    /**
     * Convert a decoded COSE public key map into PEM SubjectPublicKeyInfo format.
     *
     * @param  array<int|string, mixed>  $coseKey
     * @return array{0: string, 1: int}
     */
    public function coseKeyToPem(array $coseKey): array
    {
        $kty = (int) ($coseKey[1] ?? 0);
        $alg = (int) ($coseKey[3] ?? -7);

        if ($kty === 2) {
            // EC2 key (P-256 / ES256)
            $crv = (int) ($coseKey[-1] ?? 0);
            $x = $coseKey[-2] ?? null;
            $y = $coseKey[-3] ?? null;

            if ($crv !== 1 || ! is_string($x) || ! is_string($y)) {
                throw new RuntimeException('Kurva kunci EC2 biometrik tidak didukung (hanya P-256).');
            }

            $xPadded = str_pad($x, 32, "\x00", STR_PAD_LEFT);
            $yPadded = str_pad($y, 32, "\x00", STR_PAD_LEFT);

            if (strlen($xPadded) !== 32 || strlen($yPadded) !== 32) {
                throw new RuntimeException('Koordinat kunci EC2 P-256 tidak valid.');
            }

            // ASN.1 DER SubjectPublicKeyInfo header for EC prime256v1 (P-256) uncompressed point
            $spkiPrefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
            $der = $spkiPrefix."\x04".$xPadded.$yPadded;

            return [$this->spkiDerToPem($der), $alg ?: -7];
        }

        if ($kty === 3) {
            // RSA key (RS256)
            $n = $coseKey[-1] ?? null;
            $e = $coseKey[-2] ?? null;

            if (! is_string($n) || ! is_string($e) || $n === '' || $e === '') {
                throw new RuntimeException('Parameter kunci RSA biometrik tidak valid.');
            }

            $rsaPublicKeySeq = $this->derSequence(
                $this->derUnsignedInteger($n).$this->derUnsignedInteger($e)
            );
            $algorithmIdentifier = hex2bin('300d06092a864886f70d0101010500');
            $bitString = "\x03".$this->derLength(strlen($rsaPublicKeySeq) + 1)."\x00".$rsaPublicKeySeq;
            $der = $this->derSequence($algorithmIdentifier.$bitString);

            return [$this->spkiDerToPem($der), $alg ?: -257];
        }

        throw new RuntimeException("Tipe kunci kriptografi biometrik tidak didukung (kty={$kty}).");
    }

    /**
     * Wrap DER-encoded SubjectPublicKeyInfo bytes into PEM format.
     */
    public function spkiDerToPem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($der), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }

    /**
     * Decode a single CBOR item starting at $offset (RFC 8949 subset for WebAuthn).
     */
    public function decodeCbor(string $data, int &$offset, int $depth = 0): mixed
    {
        if ($depth > 16) {
            throw new RuntimeException('Kedalaman struktur CBOR melebihi batas aman.');
        }

        $length = strlen($data);
        if ($offset >= $length) {
            throw new RuntimeException('Data CBOR terpotong secara tidak terduga.');
        }

        $initial = ord($data[$offset++]);
        $majorType = $initial >> 5;
        $additionalInfo = $initial & 0x1F;

        $value = $this->readCborLength($data, $offset, $additionalInfo);

        return match ($majorType) {
            0 => $value,
            1 => -1 - $value,
            2, 3 => $this->readCborBytes($data, $offset, $value),
            4 => $this->readCborArray($data, $offset, $value, $depth + 1),
            5 => $this->readCborMap($data, $offset, $value, $depth + 1),
            6 => $this->decodeCbor($data, $offset, $depth + 1),
            7 => match ($additionalInfo) {
                20 => false,
                21 => true,
                22, 23 => null,
                default => null,
            },
            default => throw new RuntimeException("Tipe CBOR tidak didukung ({$majorType})."),
        };
    }

    protected function assertRpIdHash(string $receivedHash, string $expectedRpId): void
    {
        $expectedHash = hash('sha256', strtolower($expectedRpId), true);
        if (! hash_equals($expectedHash, $receivedHash)) {
            throw new RuntimeException('RP ID biometrik tidak cocok dengan domain aplikasi.');
        }
    }

    protected function originsMatch(string $receivedOrigin, string $expectedOrigin): bool
    {
        $a = parse_url($receivedOrigin);
        $b = parse_url($expectedOrigin);

        if (! is_array($a) || ! is_array($b)) {
            return false;
        }

        $schemeA = strtolower((string) ($a['scheme'] ?? ''));
        $schemeB = strtolower((string) ($b['scheme'] ?? ''));
        $hostA = strtolower((string) ($a['host'] ?? ''));
        $hostB = strtolower((string) ($b['host'] ?? ''));

        if ($hostA === '' || $hostA !== $hostB) {
            return false;
        }

        if ($schemeA !== $schemeB) {
            return false;
        }

        $portA = (int) ($a['port'] ?? ($schemeA === 'https' ? 443 : 80));
        $portB = (int) ($b['port'] ?? ($schemeB === 'https' ? 443 : 80));

        return $portA === $portB;
    }

    protected function assertValidPemPublicKey(string $pem): void
    {
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new RuntimeException('Format kunci publik biometrik tidak dapat divalidasi.');
        }
    }

    protected function mapCoseAlgorithmToOpenSsl(int $alg): int
    {
        return match ($alg) {
            -7, -257 => OPENSSL_ALGO_SHA256,
            -35, -258 => OPENSSL_ALGO_SHA384,
            -36, -259 => OPENSSL_ALGO_SHA512,
            default => throw new RuntimeException("Algoritma tanda tangan biometrik tidak didukung ({$alg})."),
        };
    }

    protected function readCborLength(string $data, int &$offset, int $additionalInfo): int
    {
        if ($additionalInfo < 24) {
            return $additionalInfo;
        }

        $byteCount = match ($additionalInfo) {
            24 => 1,
            25 => 2,
            26 => 4,
            27 => 8,
            default => throw new RuntimeException('Panjang item CBOR tidak didukung.'),
        };

        if ($offset + $byteCount > strlen($data)) {
            throw new RuntimeException('Panjang data CBOR melebihi buffer.');
        }

        $chunk = substr($data, $offset, $byteCount);
        $offset += $byteCount;

        return match ($byteCount) {
            1 => ord($chunk),
            2 => (int) unpack('n', $chunk)[1],
            4 => (int) unpack('N', $chunk)[1],
            8 => (int) unpack('J', $chunk)[1],
        };
    }

    protected function readCborBytes(string $data, int &$offset, int $count): string
    {
        if ($count < 0 || $offset + $count > strlen($data)) {
            throw new RuntimeException('Panjang string CBOR melebihi buffer.');
        }

        $result = substr($data, $offset, $count);
        $offset += $count;

        return $result;
    }

    /**
     * @return list<mixed>
     */
    protected function readCborArray(string $data, int &$offset, int $count, int $depth): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->decodeCbor($data, $offset, $depth);
        }

        return $items;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function readCborMap(string $data, int &$offset, int $count, int $depth): array
    {
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $key = $this->decodeCbor($data, $offset, $depth);
            $val = $this->decodeCbor($data, $offset, $depth);
            if (is_int($key) || is_string($key)) {
                $map[$key] = $val;
            }
        }

        return $map;
    }

    protected function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $hex = dechex($length);
        if (strlen($hex) % 2 !== 0) {
            $hex = '0'.$hex;
        }
        $bytes = hex2bin($hex);

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    protected function derSequence(string $content): string
    {
        return "\x30".$this->derLength(strlen($content)).$content;
    }

    protected function derUnsignedInteger(string $bytes): string
    {
        $trimmed = ltrim($bytes, "\x00");
        if ($trimmed === '') {
            $trimmed = "\x00";
        }
        if ((ord($trimmed[0]) & 0x80) !== 0) {
            $trimmed = "\x00".$trimmed;
        }

        return "\x02".$this->derLength(strlen($trimmed)).$trimmed;
    }
}
