# Mobile App API

This document describes the mobile app API implemented by this application.

## Base URL and request format

Use the application URL as the base URL. For example, a local XAMPP install may use:

```text
http://localhost/jusbeeadmin
```
Use the application URL as the base URL of staging server
https://jusbeeadmin.hexionit.com/

Send JSON request bodies with:

```http
Content-Type: application/json
Accept: application/json
```

All responses are JSON. Protected endpoints require the bearer token returned by registration or login:

```http
Authorization: Bearer <token>
```

Tokens are 64-character hexadecimal strings and are stored server-side as hashes. They do not expire automatically: they remain valid until the user logs out, changes or resets their password, or deletes their account. Password changes revoke all of the user's tokens, so they must log in again. An inactive account cannot use protected endpoints.

## Endpoints

Notification preference endpoints are `POST /api/Set_user_notification` and `GET /api/fetch_user_notification` (authenticated).

| Method | Path | Authentication | Description |
|---|---|---|---|
| `POST` | `/api/Set_user_notification` | App-user bearer token | Set notification preferences |
| `GET` | `/api/fetch_user_notification` | App-user bearer token | Fetch notification preferences |
| `POST` | `/api/register` | Public | Register and issue an access token |
| `POST` | `/api/login` | Public | Log in and issue an access token |
| `POST` | `/api/check-user` | Public | Check whether an email or phone is registered |
| `POST` | `/api/send-otp` | Public | Send an email OTP or provide a development phone OTP |
| `POST` | `/api/verify-otp` | Public | Verify an email OTP or Firebase Phone Auth ID token |
| `POST` | `/api/social-login` | Public | Verify a Google or Apple ID token and log in |
| `POST` | `/api/auth/apple/callback` | Public | Forward Apple's callback form fields to the app |
| `DELETE` | `/api/profile` | App-user bearer token | Permanently delete the authenticated user's account |
| `POST` | `/api/app_user/avatar` | App-user bearer token | Upload or replace the authenticated user's avatar |
| `GET` | `/api/app_user/stats` | App-user bearer token | Get the authenticated user's profile statistics |
| `POST` | `/api/mood-log` | App-user bearer token | Save or replace the user's mood for a date |
| `GET` | `/api/mood-log/{id}/suggested-activities` | App-user bearer token | Get recommendations saved against a mood check-in |
| `GET` | `/api/latest-mood` | App-user bearer token | Get the authenticated user's latest mood entry |
| `GET` | `/api/mood-analytics` | App-user bearer token | Get weekly mood distribution and monthly trends |
| `GET` | `/api/mood-suggestions?mood={id}` | App-user bearer token | Get grouped activity suggestions for a mood |
| `GET` | `/api/profile` | App-user bearer token | Get the authenticated user's profile |
| `PUT` | `/api/profile` | App-user bearer token | Update profile fields or password |
| `POST` | `/api/profile` | App-user bearer token | Same profile update operation |
| `GET` | `/api/journal-log?type={type}` | App-user bearer token | List the authenticated user's entries of a type |
| `POST` | `/api/journal-log` | App-user bearer token | Create a journal entry |
| `DELETE` | `/api/journal-log/{id}` | App-user bearer token | Delete the authenticated user's journal entry |
| `GET` | `/api/reframe-thoughts` | App-user bearer token | List the authenticated user's reframe thoughts |
| `POST` | `/api/reframe-thoughts` | App-user bearer token | Create a reframe thought |
| `GET` | `/api/reframe-thoughts/{id}` | App-user bearer token | Get a reframe thought |
| `PUT` | `/api/reframe-thoughts/{id}` | App-user bearer token | Replace a reframe thought |
| `PATCH` | `/api/reframe-thoughts/{id}` | App-user bearer token | Partially update a reframe thought |
| `DELETE` | `/api/reframe-thoughts/{id}` | App-user bearer token | Delete a reframe thought |
| `GET` | `/api/habit-trackers?is_completed={true|false}` | App-user bearer token | List habit trackers, optionally filtered by completion |
| `POST` | `/api/habit-trackers` | App-user bearer token | Create a habit tracker |
| `POST` | `/api/habit-trackers/{id}` | App-user bearer token | Save the do-not-repeat flag for a habit tracker |
| `GET` | `/api/habit-trackers/{id}` | App-user bearer token | Get a habit tracker |
| `PUT` | `/api/habit-trackers/{id}` | App-user bearer token | Replace a habit tracker |
| `PATCH` | `/api/habit-trackers/{id}` | App-user bearer token | Partially update a habit tracker |
| `DELETE` | `/api/habit-trackers/{id}` | App-user bearer token | Delete a habit tracker |
| `GET` | `/api/media-categories` | App-user bearer token | List top-level media categories |
| `GET` | `/api/media-categories/{slug}` | App-user bearer token | Get a category and its child categories |
| `GET` | `/api/media-categories/{slug}/media` | App-user bearer token | List active media in a category |
| `GET` | `/api/media/{slug}` | App-user bearer token | Get active media content by slug |
| `GET` | `/api/text-content/category/{slug}` | App-user bearer token | List text content assigned to a category |
| `GET` | `/api/text-content/{slug}` | App-user bearer token | Get text content details by slug |
| `POST` | `/api/logout` | App-user bearer token | Revoke the current token |
| `POST` | `/api/logout-all` | App-user bearer token | Revoke all tokens for the authenticated user |

## Check user

`POST /api/check-user`

Provide exactly one email or phone. The response indicates whether that identifier is registered; it does not return account details.

```json
{ "email": "ari@example.com" }
```

```json
{ "success": true, "identifier_type": "email", "exists": true }
```

## Send and verify email or phone OTP

`POST /api/send-otp`

Provide exactly one of `email` or `phone`. For an email address, the API generates a four-digit OTP, stores only its hash, and sends the code by SMTP in every environment. The code expires after 10 minutes and is limited to five verification attempts. In local/development/testing, the code is `1234` and is also returned in the response for compatibility with the current test flow; production responses never contain the code.

```json
{
  "success": true,
  "message": "Verification code sent to your email address.",
  "delivery": "email",
  "identifier_type": "email",
  "expires_in": "600 seconds"
}
```

Configure SMTP through `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, and `MAIL_FROM_ADDRESS` in `.env`. If mail delivery fails, the API returns `503` and removes the unsent challenge. Apply [`database/ju_app_user_otps.sql`](./database/ju_app_user_otps.sql) before using the OTP endpoints.

For phone numbers, local/development/testing still returns the development code `1234` and does not send an SMS. In production, initiate phone verification with the Firebase Phone Auth SDK; the app submits its Firebase ID token to `/api/verify-otp`.

`POST /api/verify-otp`

```json
{ "email": "ari@example.com", "otp": 5837 }
```

For an email OTP, send the same email address and the four-digit code sent to that inbox:

```json
{ "email": "ari@example.com", "otp": "1234" }
```

In production, the email OTP is random; the example code is only for local testing. For Firebase phone auth, send `phone` and `firebase_id_token` instead:

```json
{
  "phone": "+15559876543",
  "firebase_id_token": "<firebase-id-token>"
}
```

The server validates the ID token with Firebase and checks that its phone number matches. For an existing active account, successful verification returns a bearer token and user profile. For an unregistered identifier it returns `verified: true`, `account_exists: false`, and no token; continue registration by sending the same `phone` and `firebase_id_token` to `/api/register`. Email OTPs expire after 10 minutes and may be used for up to five verification attempts. The email OTP can also be used for email OTP login and supplied during registration.

## Social login

`POST /api/social-login`

Accepts an OIDC `id_token` from Google or Apple. The server verifies its RS256 signature against the provider's public keys and checks issuer, expiry, audience, and verified email before logging in. A client-supplied email or social ID alone is not accepted. Existing provider identities are matched by the provider subject; a verified email may link an identity or create a new account on first login.

Configure Google IDs in the server environment: `GOOGLE_AUDIENCE_IDS` must contain the Google Web Client ID (the required `aud` value), and `GOOGLE_CLIENT_IDS` must contain the allowed Web, iOS, and Android IDs (used to validate `azp`). Google ID tokens are verified locally against Google's signing keys, so a client secret is not required. Configure Apple IDs in `APPLE_CLIENT_IDS`; the default allows `com.jusbeenew` (iOS bundle ID) and `com.jusbeenew.service` (Android services ID). Apple tokens are verified against Apple's public keys, with exact issuer, expiry, audience, and subject checks. Apply [`database/ju_app_user_identities.sql`](./database/ju_app_user_identities.sql) before enabling social login.

```json
{
  "provider": "google",
  "id_token": "<provider-issued OIDC ID token>"
}
```

Successful requests return the same bearer token and user structure as password login.

For Apple registration, clients may send the Apple callback's `user` JSON with the first `social-login` request. The backend extracts `name.firstName` and `name.lastName`; top-level `first_name` and `last_name` remain supported. Apple sends names only on the initial authorization. The verified `sub` is saved as `apple_id`, and subsequent requests use it to find the saved database record. Verified `@privaterelay.appleid.com` email addresses are accepted. The response returns the saved database user, including `apple_id`, email, and name fields.

The backend generates Apple's separate `client_secret` JWT internally with `App\Services\AppleClientSecretGenerator`. It signs the JWT with the configured P-256 `.p8` key and uses the configured Team ID, Key ID, and Apple Service ID. The generated secret is not exposed through a public API.

## Apple Sign-In callback

`POST /api/auth/apple/callback`

This public callback endpoint accepts Apple's `application/x-www-form-urlencoded` response. When Apple's callback supplies only `code`, the backend exchanges it with Apple's token endpoint using a generated `client_secret`, then forwards `id_token`, `code`, `state`, and optional `user` fields in a `302` redirect to the native app:

```text
intent://callback?<query-string>#Intent;package=com.jusbeenew;scheme=signinwithapple;end
```

The query string is URL-encoded. Fields that are absent from Apple's callback are omitted from the redirect. The generated `client_secret` is never returned to the client.

<!--
| `GET` | `/api/profile` | Bearer token | Get the authenticated user's profile |
| `PUT` | `/api/profile` | Bearer token | Update profile fields or password |
| `POST` | `/api/profile` | Bearer token | Same profile update operation |
| `GET` | `/api/journal-log?type={type}` | Bearer token | List the authenticated user's entries of a type |
| `POST` | `/api/journal-log` | Bearer token | Create a journal entry |
| `DELETE` | `/api/journal-log/{id}` | Bearer token | Delete the authenticated user's journal entry |
| `GET` | `/api/reframe-thoughts` | Bearer token | List the authenticated user's reframe thoughts |
| `POST` | `/api/reframe-thoughts` | Bearer token | Create a reframe thought |
| `GET` | `/api/reframe-thoughts/{id}` | Bearer token | Get a reframe thought |
| `PUT` | `/api/reframe-thoughts/{id}` | Bearer token | Replace a reframe thought |
| `PATCH` | `/api/reframe-thoughts/{id}` | Bearer token | Partially update a reframe thought |
| `DELETE` | `/api/reframe-thoughts/{id}` | Bearer token | Delete a reframe thought |
| `GET` | `/api/habit-trackers?is_completed={true|false}` | Bearer token | List habit trackers, optionally filtered by completion |
| `POST` | `/api/habit-trackers` | Bearer token | Create a habit tracker |
| `POST` | `/api/habit-trackers/{id}` | Bearer token | Save the do-not-repeat flag for a habit tracker |
| `GET` | `/api/habit-trackers/{id}` | Bearer token | Get a habit tracker |
| `PUT` | `/api/habit-trackers/{id}` | Bearer token | Replace a habit tracker |
| `PATCH` | `/api/habit-trackers/{id}` | Bearer token | Partially update a habit tracker |
| `DELETE` | `/api/habit-trackers/{id}` | Bearer token | Delete a habit tracker |
| `GET` | `/api/media-categories` | Bearer token | List top-level media categories |
| `GET` | `/api/media-categories/{slug}` | Bearer token | Get a category and its child categories |
| `GET` | `/api/media-categories/{slug}/media` | Bearer token | List active media in a category |
| `GET` | `/api/media/{slug}` | Bearer token | Get active media content by slug |
| `GET` | `/api/text-content/category/{slug}` | Bearer token | List text content assigned to a category |
| `GET` | `/api/text-content/{slug}` | Bearer token | Get text content details by slug |
| `POST` | `/api/logout` | Bearer token | Revoke the current token |
| `POST` | `/api/logout-all` | Bearer token | Revoke all tokens for the authenticated user |

-->

## Register

`POST /api/register`

Provide at least one of `email` or `phone`. All other registration fields are optional. Phone-only registration requires a Firebase Phone Auth ID token in production; development can use the four-digit OTP returned by `/api/send-otp`.

| Field | Type | Constraints |
|---|---|---|
| `first_name` | string | Optional; up to 120 characters |
| `last_name` | string | Optional; up to 120 characters |
| `email` | string or `null` | Optional; valid email up to 190 characters; must be unique |
| `phone` | string or `null` | Optional; 7–15 digits, optionally prefixed with `+`; must be unique |
| `password` | string | Optional; if provided, 8–72 characters |
| `otp` | integer or four-digit numeric string | Development/testing OTP only; use `firebase_id_token` in production |
| `firebase_id_token` | string | Firebase Phone Auth ID token; required for phone-only registration in production and must belong to `phone` |

Optional profile fields:

| Field | Type | Constraints |
|---|---|---|
| `profile_thumbnail` | string or `null` | Up to 255 characters |
| `device_id` | string or `null` | Up to 255 characters |
| `current_stage` | string or `null` | Up to 120 characters |
| `birth_date` | string or `null` | Date in `YYYY-MM-DD` format |
| `reduce_stress` | boolean | Defaults to `false` |
| `sleep_better` | boolean | Defaults to `false` |
| `build_heithy_habits` | boolean | Defaults to `false` |
| `journal_throughts` | boolean | Defaults to `false` |
| `find_professional_support` | boolean | Defaults to `false` |
| `device_name` | string | Optional label for the issued token |

Example request:

```json
{
  "first_name": "Ari",
  "last_name": "Lee",
  "email": "ari@example.com",
  "password": "replace-with-a-secure-password",
  "device_id": "phone-abc123",
  "birth_date": "1995-06-15",
  "reduce_stress": true,
  "sleep_better": false,
  "device_name": "Ari's phone"
}
```

For development phone-only registration, send `phone` and the four-digit code returned by `/api/send-otp`. For Firebase, send `phone` and the ID token returned after the user completes Phone Auth:

```json
{
  "phone": "+15559876543",
  "firebase_id_token": "<firebase-id-token>"
}
```

Success response (`201 Created`):

Registration does not generate another OTP after the account is created. Request email verification codes through `/api/send-otp` before registration when needed.

```json
{
  "success": true,
  "message": "Registration successful.",
  "token": "<64-character-token>",
  "token_type": "Bearer",
  "expires_at": null,
  "otp": 5837,
  "otp_delivery": "development_generated",
  "otp_expires_in": 600,
  "user": {
    "id": 123,
    "email": "ari@example.com",
    "phone": "+15559876543",
    "first_name": "Ari",
    "last_name": "Lee",
    "profile_thumbnail": null,
    "device_id": "phone-abc123",
    "current_stage": null,
    "birth_date": "1995-06-15",
    "reduce_stress": true,
    "sleep_better": false,
    "build_heithy_habits": false,
    "journal_throughts": false,
    "find_professional_support": false,
    "status": "active",
    "created_at": "2030-01-01 12:00:00",
    "modified_at": "2030-01-01 12:00:00"
  }
}
```

## Log in

`POST /api/login`

Email/password login accepts `email` (or `login`) and `password`:

```json
{
  "email": "ari@example.com",
  "password": "replace-with-a-secure-password"
}
```

Phone login can use either a development OTP or the Firebase ID token obtained after Firebase Phone Auth:

```json
{
  "phone": "+15559876543",
  "firebase_id_token": "<firebase-id-token>"
}
```

Email OTP login also accepts `email` and the code returned by `/api/send-otp` in place of a password.

## Firebase Phone Auth setup

Firebase sends the SMS from the mobile app's Firebase Authentication SDK. The backend does not generate or send production phone codes; it verifies the Firebase ID token before issuing the Jusbee API token.

1. In the Firebase console, create/select the Firebase project for this app and enable **Authentication → Sign-in method → Phone**. Configure billing/allowed regions and Firebase's SMS limits for the project.
2. Register each mobile app in **Project settings → Your apps**. Use the same Firebase project in the Android/iOS build. Android needs the app's package name and signing SHA-1/SHA-256 fingerprints; iOS needs its bundle ID and the required APNs setup for silent verification.
3. Configure the backend environment (never commit these values):

   ```dotenv
   FIREBASE_PROJECT_ID=your-firebase-project-id
   FIREBASE_WEB_API_KEY=your-firebase-web-api-key
   APP_ENV=production
   ```

   Find the project ID and Web API key in Firebase **Project settings → General**. Keep the API key restricted to the Firebase Authentication API where the hosting setup permits it. Restart PHP/Apache after changing `.env`.
4. Add and initialize the Firebase Authentication SDK in the mobile app. The app calls Firebase Phone Auth with the phone number in E.164 format (`+<country code><number>`), displays the SMS code, and completes Firebase credential verification.
5. After Firebase confirms the code, obtain the signed-in Firebase user's ID token (force-refresh it if needed) and send it to the backend:

   ```json
   {
     "phone": "+15559876543",
     "firebase_id_token": "<firebase-id-token>"
   }
   ```

   Send this body to `POST /api/verify-otp`. The server validates the token with Firebase Authentication and confirms its verified phone matches `phone`. Existing active users receive the normal Jusbee bearer token and `user`. For a new phone number, the response is `verified: true`, `account_exists: false`; keep the Firebase ID token on the client and submit it with `phone` to `POST /api/register` to create the account. Registration then returns the Jusbee bearer token and saved user.
6. For an existing account, the client can also send the same pair directly to `POST /api/login`. Email/password login is unchanged.

`POST /api/send-otp` continues to provide the fixed `1234` test code in local/development/testing. It does not send an SMS. In production, phone SMS must be initiated by Firebase's mobile SDK; do not send the Firebase ID token or SMS code to `/api/send-otp`.

`device_name` is optional.

A successful login returns `200 OK` with the same token and user response structure as registration, with `"message": "Login successful."`. Social authentication is completed by the client; this API does not accept a client-supplied social ID or email as authentication proof.

## Delete account

`DELETE /api/profile`

Requires a bearer token. Permanently deletes the authenticated user's account and associated records. Returns `200 OK`:

```json
{
  "success": true,
  "message": "Account deleted."
}
```

## Upload avatar

`POST /api/app_user/avatar`

Requires a bearer token and `multipart/form-data` with an `avatar` file field. JPEG, PNG, and WebP images up to 5 MB are accepted. Uploading another avatar replaces the existing app-user avatar.

Success response (`200 OK`):

```json
{
  "success": true,
  "profile_thumbnail": "https://example.com/uploads/app-users/avatar-abcdefabcdefabcdefabcdefabcdefab.jpg"
}
```

## User stats

`GET /api/app_user/stats`

Requires a bearer token. The journal streak counts consecutive days with at least one journal-log entry of any type, including today or yesterday. `journal_entries_count` includes all journal-log types. Meditation and habit completion are not currently tracked in the database, so those values are returned as `0` until tracking is added.

```json
{
  "success": true,
  "streak_days": 3,
  "meditation_minutes": 0,
  "journal_entries_count": 12,
  "habits_completed_count": 0
}
```

## Mood tracking and analytics

Run [`database/mood_logs.sql`](./database/mood_logs.sql) before using the mood endpoints. Existing installations must also run [`database/migrate_add_activity_target_url.sql`](./database/migrate_add_activity_target_url.sql) and [`database/migrate_suggested_activities.sql`](./database/migrate_suggested_activities.sql). All mood endpoints require an app-user bearer token.

### Save daily mood

`POST /api/mood-log`

Send a mood ID, a score from 1 to 5, and optional note/tags. `logged_on` is optional and defaults to the current server date. `stage` may be `beginner`, `intermediate`, or `advanced`; alternatively, send `bee_level` from 1 to 7 and the server maps it to a stage. Only one entry is stored per user per date; reopening the same date retains its original stage and recommendations while updating the mood, score, note, and tags.

Supported `mood_id` values:

| ID | Mood |
|---|---|
| `anxious_stressed` | Anxious / stressed |
| `low_energy` | Low energy |
| `natural` | Natural |
| `calm` | Calm |
| `happy_joyous` | Happy / Joyous |

```json
{
  "mood_id": "calm",
  "score": 4,
  "note": "Felt more settled after a walk.",
  "tags": ["walk", "rested"],
  "logged_on": "2026-11-30",
  "stage": "beginner"
}
```

The endpoint returns the saved entry in `mood_log`, including decoded `tags`, the mood label, stage, and the three saved recommendations. New valid check-ins increment an independent occurrence counter for the user, mood, and stage. The selection is deterministic and follows the configured active set order.

### Get saved recommendations

`GET /api/mood-log/{id}/suggested-activities`

Returns the recommendations saved when that mood check-in was created. Reopening the same check-in does not create a new selection.

```json
{
  "success": true,
  "mood_log_id": 42,
  "mood_id": "calm",
  "stage": "beginner",
  "suggested_activities": {
    "set_id": "C01",
    "sequence": 0,
    "mood_id": "calm",
    "stage": "beginner",
    "activities": [
      {"id": 7, "category": "Breathe", "activity": "Calm breathing", "target_url": "/api/media-categories"},
      {"id": 1, "category": "Write", "activity": "Daily journal", "target_url": "/api/journal-log?type=journal"},
      {"id": 16, "category": "Listen", "activity": "Story", "target_url": "/api/media-categories"}
    ]
  }
}
```

### Latest mood

`GET /api/latest-mood`

Returns the authenticated user's mood entry for the latest `logged_on` date. If multiple entries have the same date, the most recently updated one is returned. `latest_mood` is `null` when the user has not logged a mood.

```json
{
  "success": true,
  "latest_mood": {
    "id": 42,
    "mood_id": "calm",
    "mood": "Calm",
    "score": 4,
    "note": "Felt more settled after a walk.",
    "tags": ["walk", "rested"],
    "logged_on": "2026-11-30",
    "created_at": "2026-11-30 12:00:00",
    "updated_at": "2026-11-30 12:00:00"
  }
}
```

### Mood analytics

`GET /api/mood-analytics`

Returns each mood's entry count over the last seven calendar days (including today), plus monthly average scores and counts for the current and previous eleven calendar months. Empty months have `average_score: null` and `entries_count: 0`.

Before using mood suggestions, create the selection table with [`database/mood_activity_suggestions.sql`](./database/mood_activity_suggestions.sql). Admins select activities for each mood in **Moods tracker activities**.

### Mood suggestions

`GET /api/mood-suggestions?mood={id}`

Pass one of the supported mood IDs. The response includes only the activities selected for that mood by an admin, grouped by category. If no activities were selected, `suggestions` is an empty object:

```json
{
  "success": true,
  "mood": {
    "id": "low_energy",
    "label": "Low energy"
  },
  "suggestions": {
    "Breathe": ["Calm breathing", "Meditate"],
    "Move": ["Yoga"]
  }
}
```

## Get profile

`GET /api/profile`

Requires a bearer token. Returns `200 OK`:

```json
{
  "success": true,
  "user": {
    "id": 123,
    "email": "ari@example.com",
    "phone": "+15559876543",
    "first_name": "Ari",
    "last_name": "Lee",
    "profile_thumbnail": null,
    "device_id": "phone-abc123",
    "current_stage": null,
    "birth_date": "1995-06-15",
    "reduce_stress": true,
    "sleep_better": false,
    "build_heithy_habits": false,
    "journal_throughts": false,
    "find_professional_support": false,
    "status": "active",
    "created_at": "2030-01-01 12:00:00",
    "modified_at": "2030-01-01 12:00:00"
  }
}
```

## Update profile

`PUT /api/profile` (or `POST /api/profile`)

Send only fields to change. Supported fields are `first_name`, `last_name`, `email`, `phone`, and the optional profile fields listed under registration.

To change the password, include both `password` and `current_password`. The new password must be 8–72 characters. On success, all sessions for this user are revoked, including the current token; log in again to continue using protected endpoints.

```json
{
  "first_name": "Ari",
  "current_stage": "getting_started",
  "sleep_better": true
}
```

Success response (`200 OK`):

```json
{
  "success": true,
  "message": "Profile updated.",
  "user": {}
}
```

The `user` value contains the same fields as the profile response above.

## Journal logs

The supported `type` values are:

- `journal`
- `graditude`
- `dialy_dream`
- `worry_tree`

These values are case-sensitive and use the exact spellings shown.

### List entries by type

`GET /api/journal-log?type=journal`

Requires a bearer token and a valid `type` query parameter. Results belong to the authenticated user only and are sorted newest first by `added_date_time`.

Success response (`200 OK`):

```json
{
  "success": true,
  "journal_logs": [
    {
      "id": 45,
      "type": "journal",
      "app_user_id": 123,
      "title": "A fresh start",
      "description": "Today I took a moment to reflect.",
      "favorite": false,
      "added_date_time": "2030-01-01 12:00:00"
    }
  ]
}
```

If there are no matching entries, `journal_logs` is an empty array.

### Create an entry

`POST /api/journal-log`

Requires a bearer token. JSON fields:

| Field | Type | Constraints |
|---|---|---|
| `type` | string | One of the four supported types |
| `title` | string | Required, 1–255 characters after trimming |
| `description` | string | Required, maximum 65,535 bytes |
| `favorite` | boolean | Optional; defaults to `false` |

`app_user_id` is assigned from the authenticated token. `added_date_time` is set by the database when the entry is created; clients cannot set either field.

```json
{
  "type": "journal",
  "title": "A fresh start",
  "description": "Today I took a moment to reflect.",
  "favorite": false
}
```

Success response (`201 Created`):

```json
{
  "success": true,
  "message": "Journal log created.",
  "journal_log": {
    "id": 45,
    "type": "journal",
    "app_user_id": 123,
    "title": "A fresh start",
    "description": "Today I took a moment to reflect.",
    "favorite": false,
    "added_date_time": "2030-01-01 12:00:00"
  }
}
```

### Delete an entry

`DELETE /api/journal-log/{id}`

Requires a bearer token. Only the authenticated user's journal entry is deleted. Returns `404 Not Found` when the ID does not exist or does not belong to the authenticated user.

Success response (`200 OK`):

```json
{
  "success": true,
  "message": "Journal log deleted."
}
```

## Reframe thoughts

These authenticated APIs manage reframe thoughts owned by the current app user. Create the `reframe_thoughts` table with [`database/reframe_thoughts.sql`](./database/reframe_thoughts.sql).

### List reframe thoughts

`GET /api/reframe-thoughts`

Returns the authenticated user's entries, newest first.

### Create a reframe thought

`POST /api/reframe-thoughts`

All four text fields are required:

```json
{
  "negative_thought": "I always fail.",
  "support_evidence": "I completed several tasks successfully.",
  "against_evidence": "One difficult task does not define every outcome.",
  "realistic_thought": "I sometimes struggle, but I can learn and improve."
}
```

Returns `201 Created` with the saved record.

### Get, update, or delete one reframe thought

- `GET /api/reframe-thoughts/{id}` returns one owned entry.
- `PUT /api/reframe-thoughts/{id}` replaces all four fields.
- `PATCH /api/reframe-thoughts/{id}` updates one or more fields.
- `DELETE /api/reframe-thoughts/{id}` deletes one owned entry.

Every record includes `id`, `app_user_id`, the four text fields, `added_date_time`, and `updated_date_time`. Entries belonging to another user are treated as not found.

## Habit trackers

These authenticated APIs manage habit trackers owned by the current app user. The `category_id` must be a valid category returned by the media-categories APIs. Create the `habit_trackers` table with [`database/habit_trackers.sql`](./database/habit_trackers.sql).

### List habit trackers

`GET /api/habit-trackers?is_completed=true`

Returns the authenticated user's entries, newest first. Omit `is_completed` to return all entries. Use `is_completed=true` or `is_completed=false` to filter completed or incomplete habits.

### Create a habit tracker

`POST /api/habit-trackers`

The title, description, and category fields are required. `is_completed` and `do_not_repeat` are optional and default to `false`:

```json
{
  "title": "Morning walk",
  "description": "Walk for 20 minutes before breakfast.",
  "category_id": 8,
  "is_completed": false,
  "do_not_repeat": true
}
```

Returns `201 Created` with the saved record.

### Save do-not-repeat flag

`POST /api/habit-trackers/{id}`

Send the habit tracker ID in the URL and a boolean `do_not_repeat` value:

```json
{
  "do_not_repeat": true
}
```

Returns the saved habit tracker record.

### Get, update, or delete one habit tracker

- `GET /api/habit-trackers/{id}` returns one owned entry.
- `PUT /api/habit-trackers/{id}` replaces `title`, `description`, `category_id`, `is_completed`, and `do_not_repeat`. Missing flags default to `false`.
- `PATCH /api/habit-trackers/{id}` updates one or more fields.
- `DELETE /api/habit-trackers/{id}` deletes one owned entry.

Every record includes `id`, `app_user_id`, `title`, `description`, `category_id`, `category_name`, `is_completed`, `do_not_repeat`, `added_date_time`, and `updated_date_time`. Entries belonging to another user are treated as not found.

## Notification settings

These APIs require a valid app-user bearer token. Settings are scoped to the authenticated user; do not send `app_user_id`. Boolean fields may be updated individually or together. Omitted fields remain unchanged, and fields not previously set default to `false`.

### Set user notification

`POST /api/Set_user_notification` (alias: `POST /api/set_user_notification`)

Send one or more of `daily_reminder`, `streak_end_reminder`, `push_notification`, or `lunar_notification` as JSON booleans:

```json
{
  "daily_reminder": true,
  "streak_end_reminder": false
}
```

Returns `200 OK` with the complete saved settings:

```json
{
  "success": true,
  "message": "Notification settings saved.",
  "notification_settings": {
    "app_user_id": 123,
    "daily_reminder": true,
    "streak_end_reminder": false,
    "push_notification": false,
    "lunar_notification": false,
    "added_date_time": "2030-01-01 10:00:00",
    "updated_date_time": "2030-01-01 10:00:00"
  }
}
```

### Fetch user notification

`GET /api/fetch_user_notification` (alias: `GET /api/user-notifications`)

Returns `200 OK` with `notification_settings`. If the user has not saved any preferences yet, all four values are `false` and both timestamps are `null`; fetching does not create a row.

Create the `Notification_settings` table using `database/notification_settings.sql` after `ju_app_users` exists. If it was already created with the earlier mixed-case column names, run `database/migrate_notification_settings_lowercase_fields.sql`.

## Log out

`POST /api/logout` revokes the bearer token used for the request.

```json
{
  "success": true,
  "message": "Logged out."
}
```

`POST /api/logout-all` revokes every token belonging to the authenticated user.

```json
{
  "success": true,
  "message": "Logged out from all devices."
}
```

## Errors

Validation errors return `422 Unprocessable Entity`:

```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "type": "Provide a valid journal log type."
  }
}
```

Other common errors:

| Status | Meaning |
|---|---|
| `401 Unauthorized` | Bearer token is missing, malformed, invalid, expired, or revoked |
| `403 Forbidden` | App-user account is inactive, or login was attempted for an inactive account |
| `422 Unprocessable Entity` | Request fields are missing or invalid |

## Database setup

Create the app-user and token tables using `database/ju_app_users.sql` and `database/ju_app_user_tokens.sql`. Create the journal table using `database/journal_log.sql`.

## Media categories and content

These read-only endpoints require a valid bearer token. They return only active media. The category API includes only direct children, not all descendants.

### List top-level media categories

`GET /api/media-categories`

Returns only categories with no parent (`parent_id` is `null`), ordered by sort order and then category name.

```json
{
  "success": true,
  "categories": [
    {
      "category_id": 8,
      "category_name": "Mindfulness",
      "description": "Mindfulness exercises",
      "slug": "mindfulness",
      "parent_id": null,
      "thumbnail": null,
      "sort_order": 0,
      "added_date_time": "2030-01-01 10:00:00",
      "updated_date_time": "2030-01-02 10:00:00"
    }
  ]
}
```

### Get a category and its child categories

`GET /api/media-categories/{slug}`

Example: `GET /api/media-categories/mindfulness`

```json
{
  "success": true,
  "category": {
    "category_id": 8,
    "category_name": "Mindfulness",
    "description": "Mindfulness exercises",
    "slug": "mindfulness",
    "parent_id": null,
    "updated_by": 2,
    "added_date_time": "2030-01-01 10:00:00",
    "updated_date_time": "2030-01-02 10:00:00",
    "children": [
      {
        "category_id": 9,
        "category_name": "Breathing",
        "description": null,
        "slug": "breathing",
        "parent_id": 8,
        "added_date_time": "2030-01-01 10:00:00",
        "updated_date_time": "2030-01-01 10:00:00"
      }
    ]
  }
}
```

### List Riyaz media

`GET /api/media-categories/riyaz/media`

This authenticated endpoint lists Riyaz records linked to active library media. Each media item includes the Riyaz record ID (`riyaz_id`), media ID (`media_id`), and the relative `synced_json` path in addition to the standard media fields. It returns an empty `media` array when there are no active Riyaz records. The `riyaz` media category must exist.

### List media by category slug

`GET /api/media-categories/{slug}/media`

Example: `GET /api/media-categories/breathing/media`

```json
{
  "success": true,
  "category": {
    "category_id": 9,
    "category_name": "Breathing",
    "slug": "breathing"
  },
  "media": [
    {
      "id": 41,
      "title": "Guided breathing",
      "slug": "guided-breathing",
      "thumbnail": "uploads/library/thumbnail-example.webp",
      "media_file": "uploads/library/media_file-example.mp3",
      "media_type": "audio",
      "play_time": "04:32",
      "artist": "Jusbee",
      "description": "A short guided breathing exercise.",
      "created_at": "2030-01-01 10:00:00",
      "modified_at": "2030-01-02 10:00:00"
    }
  ]
}
```

If a category has no active media, `media` is an empty array.

### Get media content by slug

`GET /api/media/{slug}`

Example: `GET /api/media/guided-breathing`

Returns the media fields shown above and the categories assigned to the media:

```json
{
  "success": true,
  "media": {
    "id": 41,
    "title": "Guided breathing",
    "slug": "guided-breathing",
    "thumbnail": "uploads/library/thumbnail-example.webp",
    "media_file": "uploads/library/media_file-example.mp3",
    "media_type": "audio",
    "play_time": "04:32",
    "artist": "Jusbee",
    "description": "A short guided breathing exercise.",
    "created_at": "2030-01-01 10:00:00",
    "modified_at": "2030-01-02 10:00:00",
    "categories": [
      {
        "category_id": 9,
        "category_name": "Breathing",
        "slug": "breathing",
        "parent_id": 8
      }
    ]
  }
}
```

The `thumbnail` and `media_file` values are paths relative to the application base URL. A missing category or unavailable/inactive media item returns `404 Not Found`.

## Text content

Text-content endpoints require a valid app-user bearer token. Content is available through the API once an admin creates it; the text-content schema has no draft/status field.

### List text content by category

`GET /api/text-content/category/{category_slug}`

Example: `GET /api/text-content/category/sleep`

```json
{
  "success": true,
  "category": {
    "category_id": 4,
    "category_name": "Sleep",
    "slug": "sleep",
    "parent_id": null
  },
  "contents": [
    {
      "id": 18,
      "slug": "sleep-routine",
      "title": "Build a sleep routine",
      "short_test": "A few ideas for a restful evening.",
      "thumb_nail": "uploads/text-content/thumbnail-example.webp",
      "added_date_time": "2030-01-01 10:00:00",
      "updated_date_time": "2030-01-02 10:00:00"
    }
  ]
}
```

The list includes items directly assigned to the requested category. `full_text` is returned by the detail endpoint. If the category has no content, `contents` is an empty array.

### Get text content by slug

`GET /api/text-content/{content_slug}`

Example: `GET /api/text-content/sleep-routine`

```json
{
  "success": true,
  "content": {
    "id": 18,
    "slug": "sleep-routine",
    "title": "Build a sleep routine",
    "short_test": "A few ideas for a restful evening.",
    "full_text": "Keep a consistent bedtime. Dim the lights and take time to wind down before sleep.",
    "thumb_nail": "uploads/text-content/thumbnail-example.webp",
    "updated_by": 2,
    "added_date_time": "2030-01-01 10:00:00",
    "updated_date_time": "2030-01-02 10:00:00",
    "categories": [
      {
        "category_id": 4,
        "category_name": "Sleep",
        "slug": "sleep",
        "parent_id": null
      }
    ]
  }
}
```

The thumbnail path is relative to the application base URL. An unknown category or content slug returns `404 Not Found`.

Create the text-content, category, and mapping tables with `database/text_content.sql` after `ju_users` exists. Existing installations should run `database/migrate_text_content_table.sql` to rename the existing `test_content` table. If `category_content_map` still references `test_content`, run `database/migrate_fix_text_content_foreign_key.sql`.

## Counsellors

Counsellor endpoints require a valid app-user bearer token. Only counsellors with `verifies` set to `Y` are returned; unverified records are not accessible through the app API.

### List counsellors

`GET /api/counsellors` (also available as `GET /api/conselor_list`)

Returns `200 OK`, with an empty `counsellors` array when no counsellors are verified:

```json
{
  "success": true,
  "counsellors": [
    {
      "id": 5,
      "consellor_name": "Ari Lee",
      "profile_thumbnail": "uploads/counsellors/profile-example.webp",
      "qualifications": "MSc Counselling",
      "email": "ari@example.com",
      "phone": "+15559876543",
      "verifies": "Y",
      "biography": "A short counsellor biography.",
      "expertise": "Stress management, sleep",
      "standard_fee": 85,
      "discovery_fee": 0,
      "online": true,
      "in_person": true,
      "nearby": false,
      "affordable": true,
      "hindi": true,
      "added_date_time": "2030-01-01 10:00:00",
      "updated_date_time": "2030-01-02 10:00:00"
    }
  ]
}
```

### Get a counsellor by ID

`GET /api/counsellors/{id}` (also available as `GET /api/conselor_by_id/{id}`)

Returns `200 OK` with a `counsellor` object using the same fields as a list item. Unknown IDs, invalid IDs, and unverified counsellors return `404 Not Found`. Thumbnail paths are relative to the application base URL.

Create the counsellor table with `database/counsellors.sql` after `ju_users` exists. Existing installations should run `database/migrate_add_counsellor_filters.sql`. Admins can manage counsellor profiles, verification, fees, online/in-person/nearby/affordable/Hindi flags, and WebP/JPEG/PNG profile thumbnails at `/counsellors`.
