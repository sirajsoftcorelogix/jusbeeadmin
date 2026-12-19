<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class AppleClientSecretGenerator
{
    private const APPLE_AUDIENCE = 'https://appleid.apple.com';
    private const MAX_LIFETIME_SECONDS = 180 * 24 * 60 * 60;

    public function generate(?string $clientId = null): string
    {
        $teamId = $this->configuration('apple_team_id');
        $keyId = $this->configuration('apple_key_id');
        $privateKeyPath = $this->configuration('apple_private_key_path');
        $clientId ??= $this->configuration('apple_service_id');

        $privateKey = $this->loadPrivateKey($privateKeyPath);
        $now = time();
        $header = [
            'alg' => 'ES256',
            'kid' => $keyId,
            'typ' => 'JWT',
        ];
        $claims = [
            'iss' => $teamId,
            'iat' => $now,
            'exp' => $now + self::MAX_LIFETIME_SECONDS,
            'aud' => self::APPLE_AUDIENCE,
            'sub' => $clientId,
        ];

        $input = $this->base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
            . '.'
            . $this->base64UrlEncode(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $signature = '';
        if (!openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the Apple client secret.');
        }

        $rawSignature = $this->ecdsaDerToRaw($signature);
        if ($rawSignature === null) {
            throw new RuntimeException('Apple private key produced an invalid ECDSA signature.');
        }

        return $input . '.' . $this->base64UrlEncode($rawSignature);
    }

    private function configuration(string $key): string
    {
        $value = trim((string) config('app.' . $key, ''));
        if ($value === '') {
            throw new RuntimeException("Apple client-secret configuration [{$key}] is missing.");
        }

        return $value;
    }

    private function loadPrivateKey(string $path): \OpenSSLAsymmetricKey
    {
        if (!preg_match('/^(?:[A-Za-z]:[\\\\\/]|\\\\\\\\|\/)/', $path)) {
            $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $path;
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Apple private key file is unavailable.');
        }

        $privateKeyContents = file_get_contents($path);
        if ($privateKeyContents === false) {
            throw new RuntimeException('Unable to read the Apple private key file.');
        }

        $privateKey = openssl_pkey_get_private($privateKeyContents);
        if ($privateKey === false) {
            throw new RuntimeException('Apple private key file is invalid.');
        }

        $details = openssl_pkey_get_details($privateKey);
        if (
            $details === false
            || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC
            || ($details['ec']['curve_name'] ?? null) !== 'prime256v1'
        ) {
            throw new RuntimeException('Apple private key must be an EC P-256 key.');
        }

        return $privateKey;
    }

    private function ecdsaDerToRaw(string $signature): ?string
    {
        $offset = 0;
        if (($signature[$offset++] ?? null) !== "\x30") {
            return null;
        }
        [$sequenceLength, $offset] = $this->derLength($signature, $offset);
        if ($sequenceLength === null || $offset + $sequenceLength !== strlen($signature)) {
            return null;
        }

        $r = $this->derInteger($signature, $offset);
        if ($r === null) {
            return null;
        }
        [$rValue, $offset] = $r;

        $s = $this->derInteger($signature, $offset);
        if ($s === null) {
            return null;
        }
        [$sValue, $offset] = $s;
        if ($offset !== strlen($signature)) {
            return null;
        }

        $rValue = ltrim($rValue, "\x00");
        $sValue = ltrim($sValue, "\x00");
        if (strlen($rValue) > 32 || strlen($sValue) > 32) {
            return null;
        }

        return str_pad($rValue, 32, "\x00", STR_PAD_LEFT)
            . str_pad($sValue, 32, "\x00", STR_PAD_LEFT);
    }

    /** @return array{0:?int,1:int} */
    private function derLength(string $der, int $offset): array
    {
        $first = ord($der[$offset] ?? "\x00");
        if ($first < 128) {
            return [$first, $offset + 1];
        }

        $lengthBytes = $first & 0x7f;
        if ($lengthBytes === 0 || $lengthBytes > 4 || $offset + 1 + $lengthBytes > strlen($der)) {
            return [null, $offset];
        }

        $length = 0;
        for ($index = 0; $index < $lengthBytes; $index++) {
            $length = ($length << 8) | ord($der[$offset + 1 + $index]);
        }

        return [$length, $offset + 1 + $lengthBytes];
    }

    /** @return array{0:string,1:int}|null */
    private function derInteger(string $der, int $offset): ?array
    {
        if (($der[$offset] ?? null) !== "\x02") {
            return null;
        }
        [$length, $offset] = $this->derLength($der, $offset + 1);
        if ($length === null || $offset + $length > strlen($der)) {
            return null;
        }

        return [substr($der, $offset, $length), $offset + $length];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
