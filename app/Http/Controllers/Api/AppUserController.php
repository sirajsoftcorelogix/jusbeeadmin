<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\AppUser;
use App\Models\AppUserIdentity;
use App\Models\AppUserOtp;
use App\Models\AppUserToken;
use App\Models\JournalLog;
use App\Services\AppleAuthorizationCodeExchange;
use App\Services\AppleAuthorizationCodeExchangeException;
use App\Services\FirebasePhoneAuth;
use App\Services\IdentityProviderUnavailable;
use App\Services\MailDeliveryException;
use App\Services\OtpEmailSender;
use App\Services\SocialIdentityVerifier;

class AppUserController extends Controller
{
    public function register(
        Request $request,
        AppUser $users,
        AppUserToken $tokens,
        AppUserOtp $otps,
        FirebasePhoneAuth $firebase
    ): Response {
        $input = $this->fields($request);
        [$profile, $profileErrors] = $this->profileFields($request);
        $password = $request->input('password') === null
            ? ''
            : $this->string($request->input('password'));

        $errors = array_merge($this->validateProfile($input, $users, null), $profileErrors);
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
            $errors['password'] = 'Password must be 8 to 72 characters.';
        }
        $otp = $this->otpValue($request->input('otp'));
        $firebaseToken = $this->string($request->input('firebase_id_token'));
        $otpRequired = $input['email'] === null && $input['phone'] !== null && $firebaseToken === '';
        $otpIdentifierType = $input['phone'] !== null && $input['email'] === null ? 'phone' : 'email';
        $otpIdentifier = $otpIdentifierType === 'phone' ? $input['phone'] : $input['email'];
        if ($firebaseToken !== '' && ($input['phone'] === null || $otp !== null)) {
            $errors['firebase_id_token'] = 'A Firebase ID token requires a phone number and cannot be combined with otp.';
        }
        if ($otpRequired && !$this->otpDeliveryEnabled()) {
            $errors['firebase_id_token'] = 'Phone-only registration requires a verified Firebase Phone Auth ID token.';
        } elseif ($otpRequired && $otp === null) {
            $errors['otp'] = 'A valid four-digit OTP is required to register with a phone number.';
        } elseif ($request->input('otp') !== null && $otp === null) {
            $errors['otp'] = 'OTP must be a four-digit numeric code.';
        } elseif (
            $request->input('otp') !== null
            && $otpIdentifierType === 'phone'
            && !$this->otpDeliveryEnabled()
        ) {
            $errors['firebase_id_token'] = 'Phone OTP registration requires Firebase Phone Auth in this environment.';
        }
        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }
        if ($firebaseToken !== '') {
            try {
                $identity = $firebase->verifyIdToken($firebaseToken);
            } catch (IdentityProviderUnavailable $exception) {
                error_log($exception->getMessage());

                return $this->fail('Firebase Phone Auth is temporarily unavailable.', 503);
            }
            if ($identity === null || $this->normalizePhone($identity['phone_number']) !== $input['phone']) {
                return $this->fail('Firebase ID token is invalid or does not match the phone number.', 401);
            }
        }
        if ($otp !== null && !$otps->consume($otpIdentifierType, (string) $otpIdentifier, $otp)) {
            return $this->fail('OTP is invalid, expired, or has already been used.', 422, [
                'otp' => 'Request a new OTP and try again.',
            ]);
        }

        $id = $users->create(
            $input['first_name'],
            $input['last_name'],
            $input['email'],
            $input['phone'],
            $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null,
            $profile
        );
        $issued = $tokens->issue($id, $this->device($request));

        $response = [
            'success' => true,
            'message' => 'Registration successful.',
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $this->present($users->find($id)),
        ];

        return $this->json($response, 201);
    }

    public function login(
        Request $request,
        AppUser $users,
        AppUserToken $tokens,
        AppUserOtp $otps,
        FirebasePhoneAuth $firebase
    ): Response {
        $phone = $this->string($request->input('phone'));
        $login = strtolower($this->string($request->input('login', $request->input('email'))));
        if ($phone === '' && $login !== '' && !str_contains($login, '@') && $request->input('otp') !== null) {
            $phone = $login;
        }
    
        if ($phone !== '') {
            $normalizedPhone = $this->normalizePhone($phone);
            if (!$this->validPhone($normalizedPhone)) {
                return $this->fail('Validation failed.', 422, ['phone' => 'Provide a valid phone number (7 to 15 digits).']);
            }
            $firebaseToken = $this->string($request->input('firebase_id_token'));
            if ($firebaseToken !== '') {
                if ($request->input('otp') !== null) {
                    return $this->fail(
                        'Use either Firebase Phone Auth or the development OTP, not both.',
                        422,
                        ['otp' => 'Omit otp when sending firebase_id_token.']
                    );
                }
                try {
                    $identity = $firebase->verifyIdToken($firebaseToken);
                } catch (IdentityProviderUnavailable $exception) {
                    error_log($exception->getMessage());

                    return $this->fail('Firebase Phone Auth is temporarily unavailable.', 503);
                }
                if ($identity === null || $this->normalizePhone($identity['phone_number']) !== $normalizedPhone) {
                    return $this->fail('Firebase ID token is invalid or does not match the phone number.', 401);
                }
            } else {
                $otp = $this->otpValue($request->input('otp'));
                if (!$this->otpDeliveryEnabled()) {
                    return $this->fail('Phone OTP login requires Firebase Phone Auth in this environment.', 503);
                }
                if ($otp === null || !$otps->consume('phone', $normalizedPhone, $otp)) {
                    return $this->fail('Invalid, expired, or already used OTP.', 401);
                }
            }
            $user = $users->findByPhone($normalizedPhone);
            if ($user === null) {
                return $this->fail('Invalid credentials.', 401);
            }
        } else {
            $email = strtolower($this->string($request->input('email', $login)));
            $password = $this->string($request->input('password'));
            if ($email === '') {
                return $this->fail('Validation failed.', 422, ['login' => 'Email/Phone and password/OTP are required.']);
            }
            if ($request->input('otp') !== null) {
                $otp = $this->otpValue($request->input('otp'));
                if ($otp === null || !$otps->consume('email', $email, $otp)) {
                    return $this->fail('Invalid, expired, or already used OTP.', 401);
                }
                $user = $users->findByEmail($email);
                if ($user === null) {
                    return $this->fail('Invalid credentials.', 401);
                }
            } else {
                if ($password === '') {
                    return $this->fail('Validation failed.', 422, ['login' => 'Email/Phone and password/OTP are required.']);
                }
                $user = $users->findByEmail($email);

                // Always run a hash check so response time does not reveal whether the account exists.
                $hash = $user['password'] ?? '$2y$10$usesomesillystringforsaltuOWmW0VvBwhYdZpV7HbmaLgm0n4eq';
                if (!password_verify($password, $hash) || $user === null) {
                    return $this->fail('Invalid credentials.', 401);
                }
            }
        }
        if ($user['status'] !== 'active') {
            return $this->fail('This account is inactive.', 403);
        }

        $users->touchLogin((int) $user['id']);
        $issued = $tokens->issue((int) $user['id'], $this->device($request));

        return $this->json([
            'success' => true,
            'message' => 'Login successful.',
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $this->present($users->find((int) $user['id'])),
        ]);
    }

    public function checkUser(Request $request, AppUser $users): Response
    {
        $email = strtolower($this->string($request->input('email')));
        $phone = $this->normalizePhone($this->string($request->input('phone')));
        if (($email === '') === ($phone === '')) {
            return $this->fail(
                'Provide exactly one email or phone number.',
                422,
                ['identifier' => 'Provide exactly one of email or phone.']
            );
        }

        if ($email !== '') {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
                return $this->fail('Validation failed.', 422, ['email' => 'Provide a valid email address.']);
            }
            $exists = $users->emailExists($email);
            $identifierType = 'email';
        } else {
            if (!$this->validPhone($phone)) {
                return $this->fail('Validation failed.', 422, ['phone' => 'Provide a valid phone number.']);
            }
            $exists = $users->phoneExists($phone);
            $identifierType = 'phone';
        }

        return $this->json([
            'success' => true,
            'identifier_type' => $identifierType,
            'exists' => $exists,
        ]);
    }

    public function sendOtp(Request $request, AppUserOtp $otps, OtpEmailSender $mailer): Response
    {
        $email = strtolower($this->string($request->input('email')));
        $phone = $this->normalizePhone($this->string($request->input('phone')));
        if (($email === '') === ($phone === '')) {
            return $this->fail(
                'Provide exactly one email or phone number.',
                422,
                ['identifier' => 'Provide exactly one of email or phone.']
            );
        }

        if ($email !== '') {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
                return $this->fail('Validation failed.', 422, ['email' => 'Provide a valid email address.']);
            }
            $identifierType = 'email';
        } else {
            if (!$this->validPhone($phone)) {
                return $this->fail('Validation failed.', 422, ['phone' => 'Provide a valid phone number.']);
            }
            $identifierType = 'phone';
        }
        $identifier = $identifierType === 'email' ? $email : $phone;
        if ($identifierType === 'email') {
            $otp = $otps->issue($identifierType, $identifier);
            try {
                $mailer->send($identifier, $otp);
            } catch (MailDeliveryException $exception) {
                $otps->discard($identifierType, $identifier);
                error_log($exception->getMessage());

                return $this->fail('Unable to send the verification email. Check SMTP configuration and try again.', 503);
            }

            $response = [
                'success' => true,
                'message' => 'Verification code sent to your email address.',
                'delivery' => 'email',
                'identifier_type' => 'email',
                'expires_in' => AppUserOtp::TTL_MINUTES * 60 . ' seconds',
            ];
            if ($this->otpDeliveryEnabled()) {
                $response['otp'] = (int) $otp;
                $response['delivery'] = 'email_and_development_response';
            }

            return $this->json($response);
        }

        if (!$this->otpDeliveryEnabled()) {
            return $this->fail(
                'Send phone OTP with the Firebase Phone Auth SDK; submit its ID token to /api/verify-otp.',
                503
            );
        }

        $otp = $otps->issue('phone', $identifier);

        return $this->json([
            'success' => true,
            'message' => 'Generated OTP is available for testing; no SMS was sent.',
            'delivery' => 'development_generated',
            'identifier_type' => 'phone',
            'expires_in' => AppUserOtp::TTL_MINUTES * 60 . ' seconds',
            'otp' => (int) $otp,
        ]);
    }

    public function verifyOtp(
        Request $request,
        AppUser $users,
        AppUserToken $tokens,
        AppUserOtp $otps,
        FirebasePhoneAuth $firebase
    ): Response {
        $email = strtolower($this->string($request->input('email')));
        $phone = $this->normalizePhone($this->string($request->input('phone')));
        if (($email === '') === ($phone === '')) {
            return $this->fail(
                'Provide exactly one email or phone number.',
                422,
                ['identifier' => 'Provide exactly one of email or phone.']
            );
        }
        if ($email !== '') {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
                return $this->fail('Validation failed.', 422, ['email' => 'Provide a valid email address.']);
            }
        } elseif (!$this->validPhone($phone)) {
            return $this->fail('Validation failed.', 422, ['phone' => 'Provide a valid phone number.']);
        }
        $firebaseToken = $this->string($request->input('firebase_id_token'));
        if ($firebaseToken !== '' && ($email !== '' || $phone === '' || $request->input('otp') !== null)) {
            return $this->fail(
                'Firebase Phone Auth requires phone and firebase_id_token only.',
                422,
                ['firebase_id_token' => 'Do not combine it with email or otp.']
            );
        }

        $identifierType = $email !== '' ? 'email' : 'phone';
        $identifier = $email !== '' ? $email : $phone;
        if ($firebaseToken !== '') {
            try {
                $identity = $firebase->verifyIdToken($firebaseToken);
            } catch (IdentityProviderUnavailable $exception) {
                error_log($exception->getMessage());

                return $this->fail('Firebase Phone Auth is temporarily unavailable.', 503);
            }
            if ($identity === null || $this->normalizePhone($identity['phone_number']) !== $phone) {
                return $this->fail('Firebase ID token is invalid or does not match the phone number.', 401);
            }
        } else {
            if ($identifierType === 'phone' && !$this->otpDeliveryEnabled()) {
                return $this->fail('Use Firebase Phone Auth for phone OTP verification in this environment.', 503);
            }
            $otp = $this->otpValue($request->input('otp'));
            if ($otp === null) {
                return $this->fail('OTP must be a four-digit numeric code.', 422, ['otp' => 'Provide exactly four digits.']);
            }
            $user = $email !== '' ? $users->findByEmail($email) : $users->findByPhone($phone);
            $validOtp = $user === null
                ? $otps->matches($identifierType, $identifier, $otp)
                : $otps->consume($identifierType, $identifier, $otp);
            if (!$validOtp) {
                return $this->fail('Invalid, expired, or already used OTP.', 401);
            }
        }

        $user = $email !== '' ? $users->findByEmail($email) : $users->findByPhone($identifier);
        if ($user === null) {
            return $this->json([
                'success' => true,
                'verified' => true,
                'account_exists' => false,
                'message' => 'Identifier verified. Continue with registration.',
                'auth_provider' => $firebaseToken !== '' ? 'firebase_phone' : 'otp',
            ]);
        }
        if ($user['status'] !== 'active') {
            return $this->fail('This account is inactive.', 403);
        }

        $users->touchLogin((int) $user['id']);
        $issued = $tokens->issue((int) $user['id'], $this->device($request));

        return $this->json([
            'success' => true,
            'verified' => true,
            'account_exists' => true,
            'auth_provider' => $firebaseToken !== '' ? 'firebase_phone' : 'otp',
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $this->present($users->find((int) $user['id'])),
        ]);
    }

    public function socialLogin(
        Request $request,
        AppUser $users,
        AppUserToken $tokens,
        AppUserIdentity $identities,
        SocialIdentityVerifier $verifier
    ): Response {
        $provider = $request->input('provider');
        $idToken = $request->input('id_token');
        if (!is_string($provider) || !in_array($provider, ['google', 'apple'], true)) {
            return $this->fail('Unsupported social login provider.', 422, [
                'provider' => 'Allowed values: google, apple.',
            ]);
        }
        if (!is_string($idToken) || trim($idToken) === '' || strlen($idToken) > 16384) {
            return $this->fail('Validation failed.', 422, ['id_token' => 'A valid provider ID token is required.']);
        }

        try {
            $claims = $verifier->verify($provider, $idToken);
        } catch (\App\Services\IdentityProviderUnavailable $exception) {
            error_log($exception->getMessage());

            return $this->fail('Social login is temporarily unavailable.', 503);
        }
        if ($claims === null) {
            return $this->fail('The provider ID token is invalid or expired.', 401);
        }

        $user = $identities->findUser($provider, $claims['sub']);
        $identityLinked = $user !== null;
        if ($provider === 'apple') {
            $user = $this->saveAppleUser($request, $users, $identities, $claims, $user);
            $identityLinked = $identityLinked || $user !== null;
        } elseif ($user === null) {
            $email = $claims['email'];
            if ($email === null) {
                return $this->fail('A verified email is required to create or link an account.', 422);
            }

            $user = $users->findByEmail($email);
            if ($user === null) {
                $id = $users->create(
                    $this->socialFirstName($claims),
                    $this->socialLastName($claims),
                    $email,
                    null,
                    null
                );
                $user = $users->find($id);
            }
            if ($user === null) {
                throw new \RuntimeException('Social account user could not be loaded.');
            }
            $identities->link((int) $user['id'], $provider, $claims['sub']);
            $identityLinked = true;
        }
        if (!$identityLinked && $user !== null) {
            $identities->link((int) $user['id'], $provider, $claims['sub']);
        }
        if ($user['status'] !== 'active') {
            return $this->fail('This account is inactive.', 403);
        }

        $users->touchLogin((int) $user['id']);
        $issued = $tokens->issue((int) $user['id'], $this->device($request));

        return $this->json([
            'success' => true,
            'message' => 'Social login successful.',
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $this->present($users->find((int) $user['id'])),
        ]);
    }

    private function saveAppleUser(
        Request $request,
        AppUser $users,
        AppUserIdentity $identities,
        array $claims,
        ?array $identityUser
    ): ?array {
        $appleId = $claims['sub'];
        $email = $claims['email'];
        [$firstName, $lastName] = $this->appleNames($request->input('user'));
        $firstName = trim($this->string($request->input('first_name'))) ?: $firstName;
        $lastName = trim($this->string($request->input('last_name'))) ?: $lastName;
        $firstName = $firstName ?: trim((string) ($claims['given_name'] ?? ''));
        $lastName = $lastName ?: trim((string) ($claims['family_name'] ?? ''));

        $user = $users->findByAppleId($appleId) ?? $identityUser;
        if ($user === null && $email !== null) {
            $user = $users->findByEmail($email);
        }

        if ($user === null) {
            $id = $users->create(
                mb_substr($firstName !== '' ? $firstName : 'User', 0, 120),
                mb_substr($lastName, 0, 120),
                $email,
                null,
                null,
                [],
                $appleId
            );
            $user = $users->find($id);
        } else {
            $fields = ['apple_id' => $appleId];
            if ($firstName !== '') {
                $fields['first_name'] = mb_substr($firstName, 0, 120);
            }
            if ($lastName !== '') {
                $fields['last_name'] = mb_substr($lastName, 0, 120);
            }
            if ($email !== null) {
                $fields['email'] = $email;
            }
            $users->update((int) $user['id'], $fields);
            $user = $users->find((int) $user['id']);
        }

        if ($user === null) {
            throw new \RuntimeException('Apple user could not be loaded.');
        }
        if ($identityUser === null) {
            $identities->link((int) $user['id'], 'apple', $appleId);
        }

        return $user;
    }

    public function appleCallback(
        Request $request,
        AppleAuthorizationCodeExchange $authorizationCodeExchange
    ): Response
    {
        $parameters = [];
        foreach (['id_token', 'code', 'state', 'user'] as $key) {
            $value = $request->input($key);
            if ($value !== null && is_scalar($value)) {
                $parameters[$key] = (string) $value;
            }
        }

        if (!isset($parameters['id_token'])) {
            $code = $parameters['code'] ?? null;
            if (!is_string($code) || trim($code) === '') {
                return $this->fail('Apple callback requires id_token or code.', 422);
            }

            try {
                $exchange = $authorizationCodeExchange->exchange($code);
            } catch (AppleAuthorizationCodeExchangeException $exception) {
                error_log($exception->getMessage());

                return $this->fail('Apple authorization-code exchange failed.', 502);
            }
            $parameters['id_token'] = $exchange['id_token'];
        }

        $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        $location = 'intent://callback?' . $query
            . '#Intent;package=com.jusbeenew;scheme=signinwithapple;end';

        return Response::redirect($location, 302);
    }

    /** @return array{0:string,1:string} */
    private function appleNames(mixed $value): array
    {
        if (is_string($value)) {
            if (trim($value) === '') {
                return ['', ''];
            }

            try {
                $value = json_decode($value, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return ['', ''];
            }
        }
        if (!is_array($value) || !is_array($value['name'] ?? null)) {
            return ['', ''];
        }

        return [
            trim($this->string($value['name']['firstName'] ?? null)),
            trim($this->string($value['name']['lastName'] ?? null)),
        ];
    }

    private function socialFirstName(array $claims): string
    {
        $name = trim((string) ($claims['name'] ?? ''));
        $firstName = trim((string) ($claims['given_name'] ?? ''));
        if ($firstName === '' && $name !== '') {
            $parts = preg_split('/\s+/', $name, 2) ?: [];
            $firstName = $parts[0] ?? '';
        }

        return mb_substr($firstName !== '' ? $firstName : 'User', 0, 120);
    }

    private function socialLastName(array $claims): string
    {
        $name = trim((string) ($claims['name'] ?? ''));
        $lastName = trim((string) ($claims['family_name'] ?? ''));
        if ($lastName === '' && $name !== '') {
            $parts = preg_split('/\s+/', $name, 2) ?: [];
            $lastName = $parts[1] ?? '';
        }

        return mb_substr($lastName, 0, 120);
    }

    public function profile(Request $request): Response
    {
        return $this->json(['success' => true, 'user' => $this->present($request->attribute('api_user'))]);
    }

    public function deleteAccount(Request $request, AppUser $users): Response
    {
        $user = $request->attribute('api_user');
        $users->delete((int) $user['id']);
        $this->deleteAvatar($user['profile_thumbnail'] ?? null);

        return $this->json(['success' => true, 'message' => 'Account deleted.']);
    }

    public function uploadAvatar(Request $request, AppUser $users): Response
    {
        $file = $request->file('avatar');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $this->fail('An avatar image is required.', 422, ['avatar' => 'Select an image to upload.']);
        }

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return $this->fail('Avatar upload is too large.', 413, ['avatar' => 'Maximum file size is 5 MB.']);
        }
        if ($errorCode !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $this->fail('Avatar upload failed.', 422, ['avatar' => 'Upload a valid image file.']);
        }
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return $this->fail('Avatar upload is too large.', 413, ['avatar' => 'Maximum file size is 5 MB.']);
        }

        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $image = @getimagesize($file['tmp_name']);
        $validImages = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        if (
            !isset($validImages[$extension])
            || $mime !== $validImages[$extension]
            || $image === false
            || ($image['mime'] ?? null) !== $validImages[$extension]
        ) {
            return $this->fail(
                'Avatar must be a JPEG, PNG, or WebP image.',
                422,
                ['avatar' => 'Allowed formats: JPEG, PNG, WebP.']
            );
        }

        $directory = dirname(__DIR__, 4) . '/public/uploads/app-users';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return $this->fail('Unable to create avatar upload directory.', 500);
        }

        $name = 'avatar-' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
            return $this->fail('Avatar upload failed.', 500);
        }

        $user = $request->attribute('api_user');
        $avatarPath = 'uploads/app-users/' . $name;
        $users->update((int) $user['id'], ['profile_thumbnail' => $avatarPath]);
        $this->deleteAvatar($user['profile_thumbnail'] ?? null);

        return $this->json([
            'success' => true,
            'profile_thumbnail' => rtrim((string) config('app.url'), '/') . '/' . $avatarPath,
        ]);
    }

    public function stats(Request $request, JournalLog $journalLogs): Response
    {
        $stats = $journalLogs->statsForUser((int) $request->attribute('api_user')['id']);

        return $this->json(['success' => true] + $stats);
    }

    public function logout(Request $request, AppUserToken $tokens): Response
    {
        $tokens->revoke((int) $request->attribute('api_token')['id']);

        return $this->json(['success' => true, 'message' => 'Logged out.']);
    }

    public function logoutAll(Request $request, AppUserToken $tokens): Response
    {
        $tokens->revokeAllForUser((int) $request->attribute('api_user')['id']);

        return $this->json(['success' => true, 'message' => 'Logged out from all devices.']);
    }

    public function update(Request $request, AppUser $users, AppUserToken $tokens): Response
    {
        $user = $request->attribute('api_user');

        $id = (int) $user['id'];
        $input = [];
        foreach (['first_name', 'last_name', 'email', 'phone'] as $field) {
            $value = $request->input($field) !== null
                ? $this->string($request->input($field))
                : (string) ($user[$field] ?? '');
            $input[$field] = in_array($field, ['email', 'phone'], true) && $value === ''
                ? null
                : $value;
        }
        $input['email'] = $input['email'] !== null ? strtolower($input['email']) : null;
        $input['phone'] = $input['phone'] !== null ? $this->normalizePhone($input['phone']) : null;

        $errors = $this->validateProfile($input, $users, $id);
        $changes = [];
        foreach (['first_name', 'last_name', 'email', 'phone'] as $field) {
            if ($input[$field] !== $user[$field]) {
                $changes[$field] = $input[$field];
            }
        }

        [$profile, $profileErrors] = $this->profileFields($request);
        $errors = array_merge($errors, $profileErrors);
        foreach ($profile as $field => $value) {
            if ($value !== ($user[$field] ?? null)) {
                $changes[$field] = $value;
            }
        }

        if ($request->input('password') !== null) {
            $newPassword = $this->string($request->input('password'));
            if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                $errors['password'] = 'Password must be 8 to 72 characters.';
            } elseif (!password_verify($this->string($request->input('current_password')), (string) $user['password'])) {
                $errors['current_password'] = 'Current password is incorrect.';
            } else {
                $changes['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
        }

        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $users->update($id, $changes);
        if (isset($changes['password'])) {
            $tokens->revokeAllForUser($id);
        }

        return $this->json([
            'success' => true,
            'message' => 'Profile updated.',
            'user' => $this->present($users->find($id)),
        ]);
    }

    /** @return array{first_name:string,last_name:string,email:?string,phone:?string} */
    private function fields(Request $request): array
    {
        $email = strtolower($this->string($request->input('email')));
        $phone = $this->normalizePhone($this->string($request->input('phone')));

        return [
            'first_name' => $this->string($request->input('first_name')),
            'last_name' => $this->string($request->input('last_name')),
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
        ];
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function profileFields(Request $request): array
    {
        $body = $request->input();
        $fields = [];
        $errors = [];
        $textLimits = [
            'profile_thumbnail' => 255,
            'device_id' => 255,
            'current_stage' => 120,
        ];

        foreach ($textLimits as $field => $limit) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            $value = $body[$field];
            if ($value !== null && !is_string($value)) {
                $errors[$field] = 'Must be a string or null.';
            } elseif (is_string($value) && mb_strlen(trim($value)) > $limit) {
                $errors[$field] = "Must be {$limit} characters or fewer.";
            } else {
                $fields[$field] = is_string($value) ? trim($value) : null;
            }
        }

        if (array_key_exists('birth_date', $body)) {
            $value = $body['birth_date'];
            $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($value === null || $value === '') {
                $fields['birth_date'] = null;
            } elseif (
                !is_string($value)
                || $date === false
                || $date->format('Y-m-d') !== $value
            ) {
                $errors['birth_date'] = 'Provide a valid date in YYYY-MM-DD format.';
            } else {
                $fields['birth_date'] = $value;
            }
        }

        foreach ([
            'reduce_stress',
            'sleep_better',
            'build_heithy_habits',
            'journal_throughts',
            'find_professional_support',
        ] as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            $value = $body[$field];
            if ($value === true || $value === 1 || $value === '1') {
                $fields[$field] = 1;
            } elseif ($value === false || $value === 0 || $value === '0' || $value === null) {
                $fields[$field] = 0;
            } else {
                $errors[$field] = 'Must be a boolean value.';
            }
        }

        return [$fields, $errors];
    }

    /** @return array<string,string> */
    private function validateProfile(array $input, AppUser $users, ?int $excludeId): array
    {
        $errors = [];

        $firstNameLength = mb_strlen($input['first_name']);
        if ($firstNameLength > 120) {
            $errors['first_name'] = 'First name must be 120 characters or fewer.';
        }
        if (mb_strlen($input['last_name']) > 120) {
            $errors['last_name'] = 'Last name must be 120 characters or fewer.';
        }

        if ($input['email'] === null && $input['phone'] === null) {
            $errors['email'] = 'Provide an email address or phone number.';
        }
        if ($input['email'] !== null) {
            if (filter_var($input['email'], FILTER_VALIDATE_EMAIL) === false || strlen($input['email']) > 190) {
                $errors['email'] = 'Provide a valid email address.';
            } elseif ($users->emailExists($input['email'], $excludeId)) {
                $errors['email'] = 'This email is already registered.';
            }
        }

        if ($input['phone'] !== null) {
            if (!$this->validPhone($input['phone'])) {
                $errors['phone'] = 'Provide a valid phone number (7 to 15 digits).';
            } elseif ($users->phoneExists($input['phone'], $excludeId)) {
                $errors['phone'] = 'This phone number is already registered.';
            }
        }

        return $errors;
    }

    private function present(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'apple_id' => $user['apple_id'] ?? null,
            'email' => $user['email'],
            'phone' => $user['phone'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'profile_thumbnail' => $user['profile_thumbnail'],
            'device_id' => $user['device_id'],
            'current_stage' => $user['current_stage'],
            'birth_date' => $user['birth_date'],
            'reduce_stress' => (bool) $user['reduce_stress'],
            'sleep_better' => (bool) $user['sleep_better'],
            'build_heithy_habits' => (bool) $user['build_heithy_habits'],
            'journal_throughts' => (bool) $user['journal_throughts'],
            'find_professional_support' => (bool) $user['find_professional_support'],
            'status' => $user['status'],
            'created_at' => $user['created_at'],
            'modified_at' => $user['modified_at'],
        ];
    }

    private function fail(string $message, int $status, array $errors = []): Response
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->json($body, $status);
    }

    private function device(Request $request): ?string
    {
        $device = $request->input('device_name');
        if (is_string($device) && trim($device) !== '') {
            return trim($device);
        }
        $agent = $request->header('User-Agent');

        return is_string($agent) && $agent !== '' ? $agent : null;
    }

    private function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function normalizePhone(string $phone): string
    {
        return preg_replace('/[\s\-().]/', '', $phone) ?? $phone;
    }

    private function validPhone(string $phone): bool
    {
        return preg_match('/^\+?[0-9]{7,15}$/', $phone) === 1;
    }

    private function otpValue(mixed $otp): ?string
    {
        $value = is_string($otp) || is_int($otp) ? (string) $otp : '';

        return preg_match('/^[0-9]{4}$/D', $value) === 1 ? $value : null;
    }

    private function otpDeliveryEnabled(): bool
    {
        return in_array((string) config('app.env'), ['local', 'development', 'testing'], true);
    }

    private function deleteAvatar(mixed $path): void
    {
        if (!is_string($path) || preg_match('#^uploads/app-users/avatar-[a-f0-9]{32}\.(?:jpe?g|png|webp)$#', $path) !== 1) {
            return;
        }

        $fullPath = dirname(__DIR__, 4) . '/public/' . $path;
        if (is_file($fullPath) && !unlink($fullPath)) {
            error_log("Unable to remove app-user avatar: {$fullPath}");
        }
    }
}
