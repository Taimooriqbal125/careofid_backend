# Public mobile search

`GET /api/v1/search?q=cnn` searches public COID profiles. No login or bearer token is required. The response is JSON using the standard API envelope.

Query parameters:

- `q` (required): 2–100 characters; searches COID, name, public phone in international format, or a supported provider profile URL.
- `page` (optional): 1–100, default 1; 10 results per page.
- `scope` (optional): `all` (default), `coid`, `name`, or `phone`.
- `provider` (optional): active provider slug; retrieve available slugs from `GET /api/v1/providers`.
- `sort` (optional): `relevance` (default), `coid`, or `name`.

Example response (the values are illustrative):

```json
{"success":true,"data":{"results":[{"coid":"example","name":"Example Name","profilePath":"/example"}],"page":1,"hasMore":false}}
```

An empty match returns an empty `results` array. Invalid parameters return HTTP 422 and the standard API error envelope. Only publicly visible profiles are returned; `profilePath` is relative to the application base URL. `hasMore` indicates whether another page has matching results.

## Public profile and QR code

`GET /api/v1/coids/{coid}` returns the public profile without login. Example:

```json
{"success":true,"data":{"coid":"tedt","name":"Claim Tester","phone":null,"isClaimable":false,"profilePath":"/tedt","profileUrl":"https://careofid.com/tedt","profileImagePath":"/tedt/profile-image","profileImageUrl":"https://careofid.com/tedt/profile-image?v=0123456789abcdef","profileImageVersion":"0123456789abcdef","profileImageRequiresAuthorization":false,"links":[{"provider":"github","displayName":"GitHub","url":"https://github.com/example","forwardPath":"/tedt/github"}],"qrCodePath":"/tedt/qr-code.svg","qrCodeUrl":"https://careofid.com/tedt/qr-code.svg","qrCodeDownloadPath":"/tedt/qr-code.svg?download=1","qrCodeDownloadUrl":"https://careofid.com/tedt/qr-code.svg?download=1"}}
```

The example is illustrative. `*Path` fields remain relative to the application base URL for compatibility. `*Url` fields are complete HTTPS URLs built from the server's `APP_URL`; mobile clients can use them directly without manually joining a host. `phone` and both profile image fields are null when the image is not publicly available. `profileImageVersion` changes when the stored image changes and is included as the URL's `v` query parameter to refresh mobile image caches. Public profile image and QR requests do not require a bearer token. Links include active public destinations; `forwardPath` uses the website's redirect and records a provider forward. Fetch `qrCodeUrl` to display the SVG QR code and `qrCodeDownloadUrl` to download it as an SVG file. The QR code points to the public profile. A missing, invalid, or unavailable profile returns HTTP 404 with `profile_not_found`.

## Signed-in user's profile

`GET /api/v1/me/profile` requires `Authorization: Bearer <access-token>`. In addition to the existing profile fields, `data.profile` includes `name`, `coid`, `coidStatus`, `isCoidMasked`, `profilePath`, `profileUrl`, `profileImagePath`, `profileImageUrl`, `profileImageVersion`, `profileImageRequiresAuthorization`, `links`, `qrCodePath`, `qrCodeUrl`, `qrCodeDownloadPath`, and `qrCodeDownloadUrl`.

`links` includes the owner's stored destinations for existing providers, with `provider`, `displayName`, `value`, `url`, `status`, `providerStatus`, and `forwardPath`. Disabled entries remain visible to the owner; their forward path is null. A stored invalid destination has a null URL. `*Path` fields are relative and `*Url` fields are absolute, based on `APP_URL`. The private image URL is directly usable only when the image request also sends `Authorization: Bearer <access-token>`; never place the token in a query parameter. Native image widgets should attach the bearer header, or the app should fetch the image with its authenticated HTTP client and display the returned bytes. `profileImageRequiresAuthorization` makes this requirement explicit. The owner's image URL is present when `hasProfileImage` is true even if `isProfileImagePublic` is false; the public profile endpoint continues to hide that private image. QR URLs return SVG and are null when the COID is not publicly visible; they point to the public profile. If the user has no COID, the COID fields and paths are null and `links` is empty.

## Change signed-in administrator password

`POST /api/v1/admin/me/password` requires an active administrator bearer access token. The current account role is used, so all active administrator roles may change their own password.

```json
{"currentPassword":"current-password","newPassword":"new-password","newPasswordConfirmation":"new-password"}
```

Success returns `{"success":true,"data":{"message":"Your administrator password has been changed. All administrator sessions were signed out.","reauthenticationRequired":true}}`. A wrong current password returns HTTP 403 with code `current_password_incorrect`. A mismatch, unchanged password, or password-policy failure returns HTTP 422 with code `validation_error`. Password policy requires 12–1,024 bytes, at least one ASCII letter and one digit; the new password must differ from the current one. Success increments the administrator session version, invalidating all existing admin access and refresh tokens, and sends a security notification to the unchanged email address. The current token is invalid immediately after success, so sign in again.

## Regenerate administrator MFA recovery codes

`POST /api/v1/admin/me/mfa/recovery-codes/regenerate` requires an active administrator bearer access token. Request JSON:

```json
{"currentPassword":"current-admin-password","code":"123456"}
```

The current password is verified, then the current fresh six-digit authenticator code is checked. On success, the previous recovery codes are revoked and eight new one-time codes are returned once:

```json
{"success":true,"data":{"recoveryCodes":["A1B2C3D4","E5F6A7B8"],"message":"Recovery codes regenerated. All previous recovery codes are no longer valid."}}
```

The example list is abbreviated; the API returns eight codes. Wrong password returns HTTP 403 `current_password_incorrect`; invalid or already-used authenticator code returns HTTP 422 `invalid_mfa_code`; missing or invalid bearer token returns HTTP 401 `unauthorized`. Only `admin` and `superadmin` roles may access this operation; viewers are forbidden. Save the returned codes securely: they are stored as hashes and cannot be fetched again. A failed authenticator-code attempt does not consume that code; a successful regeneration records its TOTP counter so it cannot be reused.
