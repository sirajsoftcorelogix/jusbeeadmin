<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

class SocialIdentityVerifier
{
    private const PROVIDERS = [
        'google' => [
            'jwks_url' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
            'client_ids' => 'app.google_client_ids',
            'audience_ids' => 'app.google_audience_ids',
        ],
        'apple' => [
            'jwks_url' => 'https://appleid.apple.com/auth/keys',
            'issuers' => ['https://appleid.apple.com'],
            'client_ids' => 'app.apple_client_ids',
        ],
    ];

    /** @var array<string,array{expires_at:int,keys:array<int,array<string,mixed>>}> */
    private static array $keyCache = [];

    /**
     * Validates an OIDC ID token locally against the provider's public signing keys.
     *
     * @return array{sub:string,email:?string,given_name?:string,family_name?:string,name?:string}|null
     */
    public function verify(string $provider, string $token): ?array
    {
        $configuration = self::PROVIDERS[$provider] ?? null;
        if ($configuration === null) {
            return null;
        }

        $clientIds = config($configuration['client_ids'], []);
        if (!is_array($clientIds) || $clientIds === []) {
            throw new IdentityProviderUnavailable("No client IDs configured for {$provider} social login.");
        }
        $audienceIds = array_key_exists('audience_ids', $configuration)
            ? config($configuration['audience_ids'], [])
            : [];
        if (!is_array($audienceIds) || $audienceIds === []) {
            $audienceIds = $clientIds;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;
        $header = $this->decodeJson($encodedHeader);
        $claims = $this->decodeJson($encodedClaims);
        $signature = $this->base64UrlDecode($encodedSignature);
        if (
            $header === null
            || $claims === null
            || $signature === null
            || ($header['alg'] ?? null) !== 'RS256'
            || !is_string($header['kid'] ?? null)
        ) {
            return null;
        }

        $key = $this->findKey($provider, $configuration['jwks_url'], $header['kid']);
        if ($key === null) {
            return null;
        }
        $publicKey = $this->rsaPublicKey($key);
        if ($publicKey === null || openssl_verify(
            $encodedHeader . '.' . $encodedClaims,
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        ) !== 1) {
            return null;
        }

        $now = time();
        $issuer = $claims['iss'] ?? null;
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : (is_array($audience) ? $audience : []);
        $authorizedParty = $claims['azp'] ?? null;
        $issuedAt = $claims['iat'] ?? null;
        if (
            !is_string($issuer)
            || !in_array($issuer, $configuration['issuers'], true)
            || !array_intersect($audienceIds, $audiences)
            || (count($audiences) > 1 && (!is_string($authorizedParty) || !in_array($authorizedParty, $clientIds, true)))
            || (is_string($authorizedParty) && !in_array($authorizedParty, $clientIds, true))
            || !is_numeric($claims['exp'] ?? null)
            || (int) $claims['exp'] <= $now
            || (is_numeric($issuedAt) && (int) $issuedAt > $now + 60)
            || (is_numeric($claims['nbf'] ?? null) && (int) $claims['nbf'] > $now + 60)
            || !is_string($claims['sub'] ?? null)
            || $claims['sub'] === ''
        ) {
            return null;
        }

        $emailVerified = $claims['email_verified'] ?? false;
        $email = (is_bool($emailVerified) && $emailVerified)
            || (is_string($emailVerified) && strtolower($emailVerified) === 'true')
            ? strtolower((string) ($claims['email'] ?? ''))
            : '';

        $result = [
            'sub' => $claims['sub'],
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
        ];
        foreach (['given_name', 'family_name', 'name'] as $name) {
            if (is_string($claims[$name] ?? null)) {
                $result[$name] = $claims[$name];
            }
        }

        return $result;
    }

    /** @return array<string,mixed>|null */
    private function findKey(string $provider, string $jwksUrl, string $keyId): ?array
    {
        $keys = $this->keys($provider, $jwksUrl, false);
        foreach ($keys as $key) {
            if (($key['kid'] ?? null) === $keyId && ($key['kty'] ?? null) === 'RSA') {
                return $key;
            }
        }

        foreach ($this->keys($provider, $jwksUrl, true) as $key) {
            if (($key['kid'] ?? null) === $keyId && ($key['kty'] ?? null) === 'RSA') {
                return $key;
            }
        }

        return null;
    }

    /** @return array<int,array<string,mixed>> */
    private function keys(string $provider, string $jwksUrl, bool $refresh): array
    {
        if (
            !$refresh
            && isset(self::$keyCache[$provider])
            && self::$keyCache[$provider]['expires_at'] > time()
        ) {
            return self::$keyCache[$provider]['keys'];
        }

        $curl = curl_init($jwksUrl);
        if ($curl === false) {
            throw new IdentityProviderUnavailable("Unable to initialize {$provider} key lookup.");
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($response) || $status !== 200 || strlen($response) > 1024 * 1024) {
            throw new IdentityProviderUnavailable(
                "Unable to fetch {$provider} public keys" . ($error !== '' ? ": {$error}" : '.')
            );
        }

        try {
            $document = json_decode($response, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new IdentityProviderUnavailable("Invalid {$provider} public key response.", 0, $exception);
        }
        if (!is_array($document) || !is_array($document['keys'] ?? null)) {
            throw new IdentityProviderUnavailable("Invalid {$provider} public key response.");
        }

        self::$keyCache[$provider] = [
            'expires_at' => time() + 3600,
            'keys' => $document['keys'],
        ];

        return self::$keyCache[$provider]['keys'];
    }

    /** @param array<string,mixed> $key */
    private function rsaPublicKey(array $key): ?string
    {
        $modulus = $this->base64UrlDecode((string) ($key['n'] ?? ''));
        $exponent = $this->base64UrlDecode((string) ($key['e'] ?? ''));
        if ($modulus === null || $exponent === null) {
            return null;
        }

        $rsaKey = $this->derSequence($this->derInteger($modulus) . $this->derInteger($exponent));
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        if ($algorithm === false) {
            return null;
        }
        $subjectPublicKey = $this->derSequence(
            $algorithm . "\x03" . $this->derLength(strlen($rsaKey) + 1) . "\x00" . $rsaKey
        );

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($subjectPublicKey), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00");
        if ($value === '' || (ord($value[0]) & 0x80) !== 0) {
            $value = "\x00" . $value;
        }

        return "\x02" . $this->derLength(strlen($value)) . $value;
    }

    private function derSequence(string $value): string
    {
        return "\x30" . $this->derLength(strlen($value)) . $value;
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $encoded = '';
        while ($length > 0) {
            $encoded = chr($length & 0xff) . $encoded;
            $length >>= 8;
        }

        return chr(0x80 | strlen($encoded)) . $encoded;
    }

    /** @return array<string,mixed>|null */
    private function decodeJson(string $value): ?array
    {
        $decoded = $this->base64UrlDecode($value);
        if ($decoded === null) {
            return null;
        }
        try {
            $data = json_decode($decoded, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function base64UrlDecode(string $value): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            return null;
        }

        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded !== false ? $decoded : null;
    }
}
