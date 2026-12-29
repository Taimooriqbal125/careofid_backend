# Free destination limit JSON APIs

Base URL: `https://favored-lightblue-ram-68.hostingersite.com`

These two APIs support the **Free destination limit** screen: the numeric free-plan setting, reason/password form, and history. Both require an active, MFA-authenticated `superadmin` Bearer access token. They do not use session cookies or CSRF tokens.

```http
Authorization: Bearer {{admin_token}}
Accept: application/json
Content-Type: application/json
```

## GET current settings and history

```http
GET /api/v1/admin/settings/destination-limit
```

No request body. HTTP 200, example with no history:

```json
{
  "success": true,
  "data": {
    "freeLimit": 4,
    "paidLimit": 20,
    "history": [],
    "historyLimit": 25
  }
}
```

Use `data.freeLimit` to populate the numeric input. `paidLimit` is read-only context: this screen does not edit the paid-plan limit. An empty history shows **No limit changes recorded.**

## POST save a free limit

```http
POST /api/v1/admin/settings/destination-limit
```

```json
{
  "limit": 5,
  "reason": "Increasing the free-plan allowance for participating users",
  "currentPassword": "{{admin_password}}"
}
```

- `limit`: integer 1–100. Numeric integer strings are accepted, but send a JSON integer from the UI. Booleans, decimals, zero, and out-of-range values are rejected.
- `reason`: 10–1000 characters after trimming.
- `currentPassword`: current superadmin password, required.

HTTP 200, example:

```json
{
  "success": true,
  "data": {
    "freeLimit": 5,
    "paidLimit": 20,
    "history": [
      {
        "id": 42,
        "oldLimit": 4,
        "newLimit": 5,
        "reason": "Increasing the free-plan allowance for participating users",
        "changedAt": "2026-12-30T00:00:00.000000Z",
        "changedBy": {
          "id": 1,
          "email": "admin@example.com",
          "displayName": "CareOfID Owner"
        }
      }
    ],
    "historyLimit": 25,
    "message": "Default free destination limit changed to 5."
  }
}
```

GET uses the same history object shape when records exist. Dates are ISO 8601 UTC. History is newest first, limited to the latest 25 entries. IDs, dates, and actors above are examples. A successful save records an audit event even if the submitted value equals the existing setting, matching the existing web behavior. The setting and audit write are transactional.

## Existing business rules preserved

- Handles and website destinations share this free-plan allowance; this is not an invitation-validity or paid-plan setting.
- This changes the global default, not individual COID-specific overrides.
- Paid-plan limits, unlimited accounts, and COID-specific overrides retain their existing policy.
- Existing destinations are not deleted when the global default is lowered.
- Existing free COIDs can retain a grandfathered floor until their scheduled annual review. A decrease does not forcibly reduce every existing COID immediately.
- An increased global allowance can take effect immediately through the existing effective-limit calculation.
- Owners must satisfy their effective destination limit when saving destinations.
- The existing web form continues to work. No new database migration is required.

Frontend explanatory copy should reflect grandfathering rather than claiming a reduction immediately applies to every existing free account.

## Error contract

```json
{
  "success": false,
  "error": {
    "code": "validation_error",
    "message": "limit must be an integer from 1 to 100."
  }
}
```

| HTTP | Code | Meaning |
| --- | --- | --- |
| 401 | `unauthorized` | Missing, invalid, revoked, expired, or no longer valid admin access token/MFA authentication |
| 403 | `forbidden` | Active account is not a superadmin |
| 403 | `current_password_required` | Wrong password confirmation |
| 422 | `validation_error` | Invalid body/limit/reason/password field type |
| 429 | `rate_limited` | More than 30 update attempts per superadmin per hour |

Both APIs return JSON with `Cache-Control: no-store`. Unexpected database failures use the application's generic error handling; never show success if a save fails.

## Frontend implementation checklist

1. GET on screen entry; display loading, retry/error, and empty-history states.
2. Bind only the number input to `freeLimit`. Start the reason and password inputs empty; do not populate them from historical entries or browser email autofill.
3. Validate the numeric range and reason length; keep the password masked.
4. Disable duplicate saves while POST is pending.
5. On success, replace the setting/history with POST's returned data, show its message, and clear reason/password fields.
6. On validation/password failure, retain the intended numeric value and reason, clear the password, and show the error.
7. Render each history item as oldLimit → newLimit, administrator identity, local-formatted changedAt, and reason.
8. Use existing token-refresh handling for 401; display insufficient permissions for 403 forbidden.
9. Never log or persist confirmation passwords.

Import `careofid.free-destination-limit.postman_collection.json` for the two requests. Set the existing `admin_token` and `admin_password` locally. POST changes the actual global default: choose the new value deliberately. Automated backend tests use temporary table copies and do not change live settings.
