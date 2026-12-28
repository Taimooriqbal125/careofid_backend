# Public contact API

`POST /api/v1/public/contact-tickets` accepts a JSON request without login:

```json
{
  "name": "Jane Doe",
  "replyEmail": "jane@example.com",
  "requestType": "general",
  "subject": "Help with CareOfID",
  "message": "I would like some help with my CareOfID profile."
}
```

Set `Content-Type: application/json`. Request types are `general`, `account`, `privacy`, `billing`, and `rights`. The name must be 1–150 characters, the subject 3–150 characters, and the message 20–5,000 characters. A valid reply email is required. The existing contact submission limit applies (three messages per hour per client key).

A successful submission returns HTTP 201, a confirmation message, and a reference in the standard API envelope. Validation or rate-limit failures return HTTP 422 with the `contact_ticket_rejected` error code. The existing authenticated contact-ticket endpoint remains available separately.
