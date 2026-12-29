<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

class FirebasePhoneAuth
{
    /**
     * Validates a Firebase Phone Auth ID token through Firebase Authentication.
     *
     * @return array{uid:string,phone_number:string}|null
     */
    public function verifyIdToken(string $idToken): ?array
    {
        $projectId = trim((string) config('app.firebase_project_id', ''));
        $apiKey = trim((string) config('app.firebase_web_api_key', ''));
        if ($projectId === '' || $apiKey === '') {
            throw new IdentityProviderUnavailable('Firebase Phone Auth is not configured.');
        }
        if (strlen($idToken) > 16384) {
            return null;
        }
        $parts = explode('.', $idToken);
        $claimsJson = count($parts) === 3
            ? base64_decode(strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4), true)
            : false;
        $claims = is_string($claimsJson) ? json_decode($claimsJson, true) : null;
        if (
            !is_array($claims)
            || ($claims['aud'] ?? null) !== $projectId
            || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $projectId
            || !is_numeric($claims['exp'] ?? null)
            || (int) $claims['exp'] <= time()
            || !is_string($claims['sub'] ?? null)
            || $claims['sub'] === ''
        ) {
            return null;
        }

        $payload = json_encode(['idToken' => $idToken], JSON_THROW_ON_ERROR);
        $curl = curl_init(
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . rawurlencode($apiKey)
        );
        if ($curl === false) {
            throw new IdentityProviderUnavailable('Unable to initialize Firebase token verification.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
            ],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (!is_string($response) || strlen($response) > 1024 * 1024) {
            throw new IdentityProviderUnavailable(
                'Unable to verify Firebase ID token' . ($error !== '' ? ": {$error}" : '.')
            );
        }

        try {
            $document = json_decode($response, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new IdentityProviderUnavailable('Invalid Firebase token verification response.', 0, $exception);
        }

        if ($status === 400 && is_array($document)) {
            $message = (string) ($document['error']['message'] ?? '');
            if (in_array($message, ['INVALID_ID_TOKEN', 'TOKEN_EXPIRED', 'USER_NOT_FOUND'], true)) {
                return null;
            }
        }
        if ($status !== 200 || !is_array($document) || !is_array($document['users'] ?? null)) {
            throw new IdentityProviderUnavailable('Firebase token verification request failed.');
        }

        $user = $document['users'][0] ?? null;
        if (
            !is_array($user)
            || !is_string($user['localId'] ?? null)
            || $user['localId'] === ''
            || !is_string($user['phoneNumber'] ?? null)
            || $user['phoneNumber'] === ''
        ) {
            return null;
        }

        return [
            'uid' => $user['localId'],
            'phone_number' => $user['phoneNumber'],
        ];
    }
}
