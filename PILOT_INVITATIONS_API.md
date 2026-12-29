# Mobile pilot invitation API

All responses use the existing `{ "success": true, "data": ... }` or `{ "success": false, "error": { "code", "message" } }` envelope and `Cache-Control: no-store`. Requests use JSON. No web session cookie or CSRF token is needed.

Base URL: `https://favored-lightblue-ram-68.hostingersite.com`

## Testing order

Run requests individually in `careofid.pilot-mobile.postman_collection.json`. Set `base_url`, `admin_email`, `admin_password`, a fresh `admin_code`, `invitee_email`, and `invitee_password` locally. Existing login/MFA requests save the admin token automatically. Invitation creation and resend save only the new invitation id, never the invitation token. Read the actual invitation token from the recipient's email.

| Step | Method and path | Authentication | Purpose |
| --- | --- | --- | --- |
| 1 | `GET /api/v1/registration-policy` | Public | Read invitation-only signup policy |
| 2 | `POST /api/v1/admin/auth/login` then `/api/v1/admin/auth/verify-mfa` | Credentials then MFA | Obtain an admin access token |
| 3 | `GET /api/v1/admin/pilot-invitations` | Superadmin Bearer | List/filter/paginate invitations |
| 4 | `POST /api/v1/admin/pilot-invitations` | Superadmin + current password | Create and queue invitation email |
| 5 | `GET /api/v1/admin/pilot-invitations/{id}` | Superadmin Bearer | Read one invitation |
| 6 | `POST /api/v1/pilot-invitations/validate` | Public | Check email-bound token from received link |
| 7 | `POST /api/v1/auth/signup` | Public | Register the invited user |
| 8 | `POST /api/v1/auth/verify-email` | Public | Verify the new account's emailed code |
| Alternative | `POST /api/v1/admin/pilot-invitations/{id}/resend` | Superadmin + current password | Replace an available/expired invitation with a new emailed link |
| Alternative | `POST /api/v1/admin/pilot-invitations/{id}/revoke` | Superadmin + current password | Revoke an unconsumed invitation |

Resend, revoke, and successful signup are alternative branches. Do not run all mutations against the same invitation and expect every request to succeed. Use a fresh controlled email/invitation for each independent scenario. These mutating requests queue real emails when the application worker runs.

## 1. Registration policy

```http
GET /api/v1/registration-policy
Accept: application/json
```

HTTP 200:

```json
{"success":true,"data":{"invitationOnly":false,"emailVerificationRequired":true}}
```

The value follows `PILOT_INVITATION_ONLY`. This API release does not change that server setting. While false, normal signup is open and the existing signup service does not require or consume invitations. To test invitation-only signup/rejection/single-use consumption, that setting must first be enabled deliberately. The explicit validation endpoint always validates the supplied invitation, even when signup remains open.

## 2. Admin authentication

Use the existing JSON admin login and MFA flow. Admin management requests require:

```http
Authorization: Bearer {{admin_token}}
Content-Type: application/json
```

Tokens must belong to an active, MFA-enrolled superadmin. Expired/revoked tokens and suspended accounts return 401; active admins/viewers return 403. Access tokens expire after 900 seconds. The collection includes the existing refresh endpoint to obtain a new pair.

## 3. List invitations

```http
GET /api/v1/admin/pilot-invitations?page=1&perPage=20&status=all&q=
```

Parameters: `page` 1–1000000, `perPage` 1–100, `status` one of `all`, `available`, `used`, `revoked`, `expired`, and optional `q` email search up to 254 characters. Results are newest first; wildcard characters in `q` are treated literally.

HTTP 200, example empty result:

```json
{
  "success": true,
  "data": {
    "invitationOnly": false,
    "invitations": [],
    "pagination": {"page":1,"perPage":20,"total":0,"totalPages":0}
  }
}
```

## 4. Create an invitation

```http
POST /api/v1/admin/pilot-invitations
```

```json
{
  "email": "{{invitee_email}}",
  "validDays": 7,
  "reason": "Inviting a controlled mobile pilot tester",
  "currentPassword": "{{admin_password}}"
}
```

`validDays` defaults to 7 and accepts integer 1–30. `reason` is 10–1000 characters. Current superadmin password confirmation is required. An existing user's email returns 409 `email_exists`. Replacing an invitation for the same unregistered email revokes previous unused/unrevoked invitations atomically.

HTTP 201:

```json
{
  "success": true,
  "data": {
    "invitation": {
      "id": 10,
      "email": "tester@example.com",
      "status": "available",
      "reason": "Inviting a controlled mobile pilot tester",
      "createdAt": "2026-12-30T00:00:00.000000Z",
      "expiresAt": "2027-01-06T00:00:00.000000Z",
      "usedAt": null,
      "revokedAt": null,
      "usedByUserId": null,
      "createdBy": {"id":1,"displayName":"CareOfID Owner"}
    },
    "deliveryStatus": "queued",
    "message": "Invitation created and queued for email delivery."
  }
}
```

IDs and dates above are examples. `queued` means scheduled for email processing, not proof of inbox delivery. The emailed link retains `/signup?invite=<token>` so existing web users continue to work. A mobile deep-link handler can extract `invite` and pass it to the JSON validation/signup endpoints. Raw invitation tokens and token hashes are never returned in admin API responses.

## 5. Invitation detail

```http
GET /api/v1/admin/pilot-invitations/{{pilot_invitation_id}}
```

HTTP 200: `data.invitation` has the same fields shown above. Missing ids return 404 `not_found`; malformed ids return 422 `validation_error`. Dates use ISO 8601 UTC. Status precedence is `used`, then `revoked`, then `expired`, otherwise `available`.

## 6. Validate an invitation on mobile

```http
POST /api/v1/pilot-invitations/validate
```

```json
{"email":"{{invitee_email}}","invitationToken":"{{pilot_invitation_token}}"}
```

HTTP 200:

```json
{"success":true,"data":{"valid":true,"email":"tester@example.com","expiresAt":"2027-01-06T00:00:00.000000Z","invitationOnly":false}}
```

The email must match the normalized email bound to the token. Invalid/expired/revoked/used/mismatched invitations all return 422 `invalid_invitation` with a generic message. Validation does not consume the invitation, create a user, or send mail. It exposes neither administrative reasons nor creator identity. Public validation allows 20 attempts per client per minute, then returns 429.

## 7. Signup and verification

Use the existing public `POST /api/v1/auth/signup`:

```json
{
  "email": "{{invitee_email}}",
  "password": "{{invitee_password}}",
  "passwordConfirmation": "{{invitee_password}}",
  "firstName": "Pilot",
  "lastName": "Tester",
  "termsAccepted": true,
  "invitationToken": "{{pilot_invitation_token}}"
}
```

When invitation-only mode is true, token validation and consumption occur in the same transaction as pending-user creation. A failure rolls back both the account and consumption. Invitation status becomes `used` immediately after successful registration, before email verification. The invitation cannot then be reused, resent, or revoked.

Accepted signup returns HTTP 202 with `data.nextStep: "verify_email"`. Existing-account responses remain deliberately generic; HTTP 202 alone does not prove a new account was created. Rejected invitations return 422 `signup_rejected`.

Then `POST /api/v1/auth/verify-email`:

```json
{"email":"{{invitee_email}}","code":"{{invitee_verification_code}}"}
```

Use the emailed six-digit code. The collection also includes `/api/v1/auth/resend-verification` for an expired/missing verification code. This resends a verification code, not a pilot invitation.

## Alternative: resend/renew an invitation

```http
POST /api/v1/admin/pilot-invitations/{{pilot_invitation_id}}/resend
```

```json
{"validDays":7,"reason":"Tester requested a replacement invitation","currentPassword":"{{admin_password}}"}
```

HTTP 201 includes `invitation`, `replacesInvitationId`, `deliveryStatus: "queued"`, and a message. The replacement has a new id and token; the old invitation becomes revoked. Available and expired invitations can be resent. Used/revoked invitations return 409 `invitation_unavailable`; create a new invitation if appropriate. The operation is transactional, so a queue/database failure does not destroy the previous valid invitation.

The Postman request saves the new id into `pilot_invitation_id` and the replaced id into `previous_invitation_id`. Retrieve the new token from the new email; no plaintext token is returned in this API response.

## Alternative: revoke an invitation

```http
POST /api/v1/admin/pilot-invitations/{{pilot_invitation_id}}/revoke
```

```json
{"reason":"Tester is no longer participating in the pilot","currentPassword":"{{admin_password}}"}
```

HTTP 200 includes the updated `invitation` and `message: "Invitation revoked."`. Used/already-revoked invitations return 409 `invitation_unavailable`. Revocation does not delete a user account or send a new invitation email. Expired invitations may also be revoked if still unconsumed/unrevoked. There is no hard-delete endpoint, preserving the audit trail.

## Common errors and limits

| HTTP | Code | Meaning |
| --- | --- | --- |
| 401 | `unauthorized` | Missing/invalid/expired admin access token or account authentication no longer valid |
| 403 | `forbidden` | Admin/viewer is not a superadmin |
| 403 | `current_password_required` | Current superadmin password confirmation failed |
| 404 | `not_found` | Invitation id does not exist |
| 409 | `email_exists` | Email already belongs to a user |
| 409 | `invitation_unavailable` | Invitation state does not allow resend/revoke |
| 422 | `validation_error` | Malformed body/field/filter/id or invalid input |
| 422 | `invalid_invitation` | Public token/email validation failed |
| 429 | `rate_limited` | Public validation limit or admin write limit reached |

Admin invitation mutations allow 30 requests per administrator per hour, including unsuccessful attempts. Existing signup and login rate limits also continue to apply. Keep local Postman credentials/tokens private when exporting a filled collection.

Integration tests use connection-local temporary copies of the migrated tables; they never enqueue real email or alter durable user/admin records. The release adds no schema migration and preserves the existing web invitation routes.
