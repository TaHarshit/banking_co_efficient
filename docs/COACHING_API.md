# NegoMaster — Online Coaching & Webinars Mobile API

## 1. Authentication & Required Headers

All `/api/coaching/*` endpoints require:

| Header | Value | Notes |
|---|---|---|
| `Authorization` | `Bearer <sanctum_token>` | Authenticated member token (`auth:api`) |
| `api-key` | `<APP_API_KEY>` | Required by `VerifyApiMiddleware` |
| `platform` | `IOS` \| `ANDROID` \| `WEB` | Required by `VerifyApiMiddleware` |
| `Accept` | `application/json` | |

---

## 2. High-Level Flows

1. **1-to-1 Coaching Request (No Instant Booking)**
   - App fetches topics (`GET /api/coaching/request-options`) and real open slots (`GET /api/coaching/available-slots`).
   - User submits a 1-to-1 request (`POST /api/coaching/requests`).
   - Admin reviews and offers a slot (and sets Free or Paid `CHF` price) → status becomes `slot_offered`.
   - User views request (`GET /api/coaching/requests/{id}`) and either:
     - **Accepts** (`POST /api/coaching/requests/{id}/accept`) → Free confirms immediately; Paid creates a **15-minute hold**.
     - **Suggests another time** (`POST /api/coaching/requests/{id}/suggest-time`).
   - For Paid bookings, app calls `POST /api/coaching/bookings/{id}/checkout` and opens `checkout_url` in an **external browser** (Stripe Checkout). When the user returns to the app, poll `GET /api/coaching/bookings/{id}/status`.

2. **Seminars / Webinars & Fixed Sessions**
   - Listed on `GET /api/coaching/home` (already filtered by `show_in_app_from` and assessment score visibility rules such as `below_score_3_5`).
   - User views details (`GET /api/coaching/seminars/{id}`) and reserves a seat (`POST /api/coaching/seminars/{id}/reserve`).
   - Free sessions confirm immediately; Paid sessions hold for 15 minutes and return `checkout_url`; Full sessions place the user on the `waitlisted` queue.
   - `meeting_url` is `null` until `24 hours` before `starts_at` (and only for `confirmed` bookings).

---

## 3. Endpoints

### `GET /api/coaching/home`
Returns upcoming confirmed/held bookings, active 1-to-1 requests, and visible seminars.

**Response `200`:**
```json
{
  "success": true,
  "data": {
    "upcoming_bookings": [
      {
        "id": 12,
        "title": "Handling fee objections",
        "coaching_session_id": null,
        "coaching_request_id": 5,
        "coach": { "id": 1, "name": "Fabien S.", "title": "Lead Negotiation Coach" },
        "starts_at_utc": "2027-01-05T09:00:00Z",
        "starts_at_cet": "2027-01-05 10:00",
        "ends_at_utc": "2027-01-05T09:45:00Z",
        "seat_count": 1,
        "amount_chf": 150,
        "currency": "CHF",
        "payment_status": "paid",
        "booking_status": "confirmed",
        "hold_expires_at_utc": null,
        "seconds_remaining": null,
        "meeting_url": null,
        "calendar_ics_url": "https://your-domain.com/api/coaching/bookings/12/calendar.ics"
      }
    ],
    "active_requests": [],
    "seminars": [
      {
        "id": 3,
        "title": "Q1 review",
        "description": "Monthly review of cases from the book",
        "type": "seminar",
        "coach": { "id": 1, "name": "Fabien S.", "title": "Lead Negotiation Coach" },
        "is_paid": false,
        "is_free": true,
        "price_chf": 0,
        "currency": "CHF",
        "capacity": 100,
        "taken_seats": 41,
        "seats_remaining": 59,
        "is_full": false,
        "starts_at_utc": "2027-02-16T11:15:00Z",
        "starts_at_cet": "2027-02-16 12:15",
        "duration_minutes": 60,
        "registration_closes_at_utc": null,
        "registration_open": true,
        "status": "published",
        "meeting_url": null,
        "my_booking": null
      }
    ]
  }
}
```

---

### `GET /api/coaching/available-slots`
Returns real open dates and `45 min` slots for the active coach (`Fabien S.`) within the 60-day rolling window.

**Query Params (optional):**
- `days` (integer, `1..60`, default `30`)
- `month` (`YYYY-MM`, e.g. `2027-01`)

**Response `200`:**
```json
{
  "success": true,
  "data": {
    "coach": { "id": 1, "name": "Fabien S.", "title": "Lead Negotiation Coach" },
    "timezone": "Europe/Zurich",
    "slot_duration_minutes": 45,
    "days": [
      {
        "date": "2027-01-05",
        "label": "Tue, 05 Jan 2027",
        "slots": [
          {
            "start_time": "10:00",
            "end_time": "10:45",
            "label": "10:00–10:45",
            "starts_at_utc": "2027-01-05T09:00:00Z",
            "window": "morning"
          }
        ]
      }
    ]
  }
}
```

---

### `GET /api/coaching/request-options`
Returns active topics and allowed request format (`one_to_one` only).

**Response `200`:**
```json
{
  "success": true,
  "data": {
    "topics": [
      { "id": 1, "title": "Handling fee objections", "default_price_chf": "150.00" },
      { "id": 2, "title": "Negotiating loan terms", "default_price_chf": "150.00" },
      { "id": 3, "title": "Defending margins", "default_price_chf": "150.00" }
    ],
    "allowed_formats": [
      { "key": "one_to_one", "label": "1-to-1 (video)" }
    ],
    "note": "Only 1-to-1 coaching can be requested. Admin confirms a slot within 2 working days."
  }
}
```

---

### `POST /api/coaching/requests`
Submits a **1-to-1** coaching request. (`format` is restricted to `one_to_one`).

**Request Body:**
```json
{
  "topic_id": 1,
  "format": "one_to_one",
  "preferred_slots": [
    { "date": "2027-01-05", "window": "exact", "start_time": "10:00" },
    { "date": "2027-01-06", "window": "afternoon" }
  ],
  "notes": "Focus on private banking fee pushback"
}
```
> `window` accepts: `morning`, `afternoon`, `any`, `exact`.

**Response `201`:** Returns `CoachingRequest` object with `status` (`new` or `no_fit`) and 5-step `timeline`.

---

### `GET /api/coaching/requests/{id}`
Returns the request details, offered slot (`proposed_starts_at_cet`), pricing, and 5-step `timeline`:
`requested` → `matched` → `accepted` → `paid` → `confirmed`.

---

### `POST /api/coaching/requests/{id}/accept`
Accepts an offered slot (`status === "slot_offered"`).
- **Free**: returns `requires_payment: false`, `booking.booking_status: "confirmed"`.
- **Paid**: returns `requires_payment: true`, `booking.booking_status: "held"`, `booking.hold_expires_at_utc` (+15 min).

---

### `POST /api/coaching/requests/{id}/suggest-time`
Submits alternative `preferred_slots` and resets the request for Admin review.

**Request Body:**
```json
{
  "preferred_slots": [
    { "date": "2027-01-12", "window": "morning" }
  ],
  "notes": "Morning works better next week"
}
```

---

### `POST /api/coaching/bookings/{id}/checkout`
Creates/returns the external Stripe Checkout URL for a held booking.

**Response `200`:**
```json
{
  "success": true,
  "data": {
    "checkout_url": "https://checkout.stripe.com/c/pay/...",
    "hold_expires_at_utc": "2027-01-02T10:15:00Z",
    "amount_chf": 150,
    "currency": "CHF"
  }
}
```
- Returns `409` if the 15-minute hold expired.
- Returns `503` if Stripe keys are not configured yet.

---

### `GET /api/coaching/bookings/{id}/status`
Poll this endpoint after returning from the external browser to verify `booking_status` (`confirmed` / `held` / `expired`) and `payment_status` (`paid` / `pending` / `expired`).

---

### `POST /api/coaching/bookings/{id}/cancel`
Cancels an active `held`, `waitlisted`, or `confirmed` booking.

---

### `GET /api/coaching/seminars/{id}`
Returns seminar/session details and live seat counts (`403` if user fails visibility score rule).

---

### `POST /api/coaching/seminars/{id}/reserve`
Reserves a seat in a seminar or fixed session:
- **Free**: `booking_status: "confirmed"`, `requires_payment: false`
- **Paid**: `booking_status: "held"` (15 min), `requires_payment: true`, `checkout_url` (when Stripe is configured)
- **Full**: `booking_status: "waitlisted"`

---

### `GET /api/coaching/bookings/{id}/calendar.ics`
Returns `text/calendar` `.ics` file for adding the session to iOS/Android native calendars.

