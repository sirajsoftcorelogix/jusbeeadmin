<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class AppleAuthorizationCodeExchange
{
    private const TOKEN_URL = 'https://appleid.apple.com/auth/token';

    public function __construct(
        private readonly AppleClientSecretGenerator $clientSecretGenerator
    ) {
    }

    public function exchange(string $code): array
    {
        $clientId = trim((string) config('app.apple_service_id', ''));
        $redirectUri = trim((string) config('app.apple_redirect_uri', ''));
        if ($clientId === '' || $redirectUri === '') {
            throw new AppleAuthorizationCodeExchangeException(
                'Apple authorization-code exchange configuration is incomplete.'
            );
        }

        try {
            $clientSecret = $this->clientSecretGenerator->generate($clientId);
        } catch (RuntimeException $exception) {
            throw new AppleAuthorizationCodeExchangeException(
                'Unable to generate the Apple client secret.',
                0,
                $exception
            );
        }

        $form = http_build_query([
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ], '', '&', PHP_QUERY_RFC3986);

        $curl = curl_init(self::TOKEN_URL);
        if ($curl === false) {
            throw new AppleAuthorizationCodeExchangeException(
                'Unable to initialize the Apple authorization-code exchange.'
            );
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $form,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (!is_string($response) || $status !== 200 || strlen($response) > 1024 * 1024) {
            throw new AppleAuthorizationCodeExchangeException(
                'Apple authorization-code exchange failed'
                    . ($error !== '' ? ": {$error}" : '.')
            );
        }

        try {
            $document = json_decode($response, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new AppleAuthorizationCodeExchangeException(
                'Apple returned an invalid authorization-code response.',
                0,
                $exception
            );
        }
        if (!is_array($document) || !is_string($document['id_token'] ?? null)) {
            throw new AppleAuthorizationCodeExchangeException(
                'Apple authorization-code exchange did not return an identity token.'
            );
        }

        return $document;
    }
}
