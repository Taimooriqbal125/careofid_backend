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
{"success":true,"data":{"coid":"tedt","name":"Claim Tester","phone":null,"isClaimable":false,"profilePath":"/tedt","profileImagePath":null,"links":[{"provider":"github","displayName":"GitHub","url":"https://github.com/example","forwardPath":"/tedt/github"}],"qrCodePath":"/tedt/qr-code.svg","qrCodeDownloadPath":"/tedt/qr-code.svg?download=1"}}
```

The example is illustrative. All paths are relative to the application base URL. `phone` and `profileImagePath` are null when not publicly available. Links include active public destinations; `forwardPath` uses the website's redirect and records a provider forward. Fetch `qrCodePath` to display the SVG QR code and `qrCodeDownloadPath` to download it as an SVG file. The QR code points to the public profile. A missing, invalid, or unavailable profile returns HTTP 404 with `profile_not_found`.

## Signed-in user's profile

`GET /api/v1/me/profile` requires `Authorization: Bearer <access-token>`. In addition to the existing profile fields, `data.profile` includes `name`, `coid`, `coidStatus`, `isCoidMasked`, `profilePath`, `profileImagePath`, `links`, `qrCodePath`, and `qrCodeDownloadPath`.

`links` includes the owner's stored destinations for existing providers, with `provider`, `displayName`, `value`, `url`, `status`, `providerStatus`, and `forwardPath`. Disabled entries remain visible to the owner; their forward path is null. A stored invalid destination has a null URL. All paths are relative to the application base URL. The profile image path requires the bearer token, including for a private image. QR paths return SVG and are null when the COID is not publicly visible; they point to the public profile. If the user has no COID, the COID fields and paths are null and `links` is empty.
