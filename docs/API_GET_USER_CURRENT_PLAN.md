# `get_user_current_plan` API Documentation (Mobile Developer Guide)

## Endpoint

- **URL:** `GET /api/transactions/get_user_current_plan` *(also accepts `POST`)*
- **Auth:** Required (`Authorization: Bearer <api_token>`)
- **Middleware:** `basicFilter`, `auth:api`
- **Headers:**
  - `Authorization: Bearer <api_token>`
  - `Accept: application/json`

---

## Top-Level Response Structure

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": { ... },
  "plans": [ ... ]
}
```

| Top-Level Key | Type | Description |
| :--- | :--- | :--- |
| `code` | `int` | HTTP-style status code (`200` on success). |
| `status` | `bool` | `true` on success. |
| `message` | `string` | Human-readable status message. |
| `data` | `object` | Unified current subscription, quota, and entitlement object (same schema for Business & Individual users). |
| `plans` | `array` | Available plans to display in the paywall. **Empty `[]` for Business users.** Free/Launch plans are **automatically hidden** when `is_first_time_user` is `false`. |

---

## `data` Object — Complete Parameter Reference

### 1. User & Account Identity
| Parameter | Type | Description | How Mobile Should Use It |
| :--- | :--- | :--- | :--- |
| `id` | `int \| null` | `user_subscriptions.id` (Individual) or `businesses.id` (Business), or `null` if none/launch. | Reference ID only. |
| `user_id` | `int` | Authenticated user's ID. | Local user match. |
| `user_name` | `string` | User's display name. | UI display. |
| `user_email` | `string` | User's email. | UI display. |
| `is_business_user` | `bool` | `true` if user belongs to a Business/Organization (`business_id != null`). | **Primary switch:** if `true`, hide Apple/Google purchase UI and show Company view. |
| `is_first_time_user` | `bool` | `true` if individual user has **never** had any subscription (free, trial, launch, or Pro). Always `false` for Business users. | If `false`, do **not** show Free Trial / Launch offer in UI (backend also hides them from `plans[]`). |

### 2. Subscription Status & Plan Metadata
| Parameter | Type | Possible Values | How Mobile Should Use It |
| :--- | :--- | :--- | :--- |
| `is_subscribed` | `bool` | `true` / `false` | **Master access gate.** `true` = user has active access; `false` = show paywall (Individual) or "Contact Business Admin" (Business). |
| `subscription_type` | `string` | `"individual"`, `"business"` | Distinguishes personal vs B2B subscription. |
| `scope` | `string` | `"launch"`, `"individual"`, `"business"`, `"admin"`, `"none"` | Tells you which quota engine is active. |
| `pricing_phase` | `string` | `"launch"`, `"post_launch"` | Global app phase. |
| `status` | `int` | `1` (Active), `0` (Inactive / Expired / None) | Numeric mirror of `is_subscribed`. |
| `status_text` | `string` | `"Active"`, `"Launch Access (Unlimited)"`, `"Expired"`, `"Business Inactive"`, `"No Plan Assigned"`, `"No Active Plan"`, `"Business Not Found"` | Ready-to-display status badge text. |
| `plan_id` | `int \| null` | Plan ID from `plans` table | Match against `plans[]`. |
| `plan_name` | `string \| null` | e.g. `"Pro Monthly"`, `"Pro Yearly"`, `"Free Trial"`, `"Offre de lancement"`, `"Business Plan"` | Display current plan title. |
| `plan_slug` | `string \| null` | `"launch"`, `"free_trial"`, `"pro_monthly"`, `"pro_annual"`, `"recharge"`, or `null` | **Use `plan_slug` (not `plan_name`) for conditional UI logic.** |
| `price` | `string \| null` | e.g. `"29.00"`, `"0.00"` | Display price. |
| `currency` | `string` | e.g. `"CHF"` | Display currency. |
| `validity` | `int \| null` | e.g. `1`, `12`, `21` | Duration number. |
| `validity_type` | `string` | `"day"`, `"month"`, `"year"` | Duration unit. |
| `subscription_start_date` | `string \| null` | `"YYYY-MM-DD HH:mm:ss"` | Period start timestamp. |
| `subscription_end_date` | `string \| null` | `"YYYY-MM-DD HH:mm:ss"` | Period expiry / renewal timestamp. |
| `days_remaining` | `int` | `>= 0` | Days left in current period (`0` if expired). |
| `renewal_reminder_days` | `int \| null` | `2` (monthly), `7` (annual/business), or `null` | Show "Renewing soon" banner when `days_remaining <= renewal_reminder_days`. |

### 3. Store & Purchase Metadata
| Parameter | Type | Possible Values | How Mobile Should Use It |
| :--- | :--- | :--- | :--- |
| `purchase_from` | `string \| null` | `"ios"`, `"android"`, `"free"`, `"stripe"`, `"cash"`, `"bank_transfer"`, `null` | Shows how subscription was purchased. |
| `receipt_id` | `string \| null` | Legacy iOS receipt (nullable) | Legacy StoreKit 1 reference only. |
| `purchase_token` | `string \| null` | Android Play Store token (nullable) | Android reference. |
| `ios_product_id` | `string \| null` | e.g. `"com.negomaster.monthly"`, `"com.negomaster.yearly"` | Match StoreKit 2 product ID. |
| `android_product_id` | `string \| null` | e.g. `"com.negomaster.monthly"`, `"com.negomaster.yearly"` | Match Google Play product ID. |

### 4. Dual Quotas (AI Plan Generations & AI Assistant Questions)
> **Note:** Analysis credits are deducted on **Plan Generation** (`POST /api/ai/generate-plan`), every time a plan is generated. Question credits are deducted on **PDF/AI Ask** (`POST /api/pdf/ask`). Base quota is consumed first, then Recharge quota.

| Parameter | Type | Description | How Mobile Should Use It |
| :--- | :--- | :--- | :--- |
| `analyses_quota` | `int \| null` | Base plan analysis limit (`null` when unlimited). | Denominator for progress bar (when `is_unlimited == false`). |
| `analyses_used` | `int` | Base analyses used in current period. | Progress bar / counter. |
| `analyses_remaining` | `int \| null` | **Total remaining analyses** (`base remaining + recharge remaining`), or `null` if unlimited. | **Check `is_unlimited || analyses_remaining > 0`** before calling `ai/generate-plan`. |
| `recharge_analyses_total` | `int` | Extra recharge analyses added to this annual period. | Display recharge pack balance. |
| `recharge_analyses_used` | `int` | Recharge analyses used. | Internal breakdown. |
| `recharge_analyses_remaining` | `int` | Remaining recharge analyses. | Show "+X recharge left". |
| `low_analyses_alert` | `bool` | `true` when remaining analyses <= 10% (min 1). | Show low-credit warning / Recharge CTA (if `can_buy_recharge == true`). |
| `questions_quota` | `int \| null` | Base AI Assistant question limit (`null` when unlimited). | Denominator for questions bar. |
| `questions_used` | `int` | Base questions used in current period. | Counter. |
| `questions_remaining` | `int \| null` | **Total remaining questions** (`base remaining + recharge remaining`), or `null` if unlimited. | **Check `is_unlimited || questions_remaining > 0`** before calling `pdf/ask`. |
| `recharge_questions_total` | `int` | Extra recharge questions added to this annual period. | Display recharge balance. |
| `recharge_questions_used` | `int` | Recharge questions used. | Internal breakdown. |
| `recharge_questions_remaining` | `int` | Remaining recharge questions. | Show "+X recharge left". |
| `low_questions_alert` | `bool` | `true` when remaining questions <= 10% (min 1). | Show low-credit warning. |

### 5. Entitlement & Capability Flags
| Parameter | Type | Description | How Mobile Should Use It |
| :--- | :--- | :--- | :--- |
| `is_annual` | `bool` | `true` for 12-month Pro or Business plans. | UI badge. |
| `can_buy_recharge` | `bool` | `true` **only** for active individual 12-month (`pro_annual`) subscribers. | Show "Buy Recharge Pack" button **only** when `can_buy_recharge == true`. |
| `is_unlimited` | `bool` | `true` during normal Launch (`safeguard` off) or unlimited Business/Admin. | If `true`, hide quota counters and show "Unlimited". |
| `can_export_pdf` | `bool` | `true` if user can export case/summary PDFs. | Enable/lock PDF Export button. |
| `full_profiling` | `bool` | `true` if full psychological profiling is unlocked. | Enable/lock full profile view. |

### 6. Backward-Compatible Aliases
| Parameter | Type | Maps To |
| :--- | :--- | :--- |
| `free_analyses_used` | `int` | `analyses_used` |
| `free_analyses_remaining` | `int` | `(int) analyses_remaining` (`0` when `null`) |
| `paid_credits_remaining` | `int` | `recharge_analyses_remaining` |
| `total_analyses_remaining` | `int \| null` | `analyses_remaining` |

### 7. Business Metadata (`null` / `false` for Individual Users)
| Parameter | Type | Description |
| :--- | :--- | :--- |
| `is_pilot` | `bool` | `true` if the organization is marked as a Pilot organization. |
| `business_id` | `int \| null` | Business ID. |
| `business_name` | `string \| null` | Company / Bank name to display in header. |
| `business_code` | `string \| null` | Company code (e.g. `"BUS-ABC123"`). |
| `user_quota` | `int \| null` | Max employee seats allowed for the business. |
| `used_quota` | `int \| null` | Seats currently occupied. |

---

## Mobile App Decision Rules (Quick Cheat Sheet)

1. **Is it a Business user?**
   - Check `data.is_business_user === true`.
   - Hide Apple/Google paywall & `plans[]`. Show `business_name`, `plan_name`, `subscription_end_date`, and shared `analyses_remaining` / `questions_remaining`.
   - If `data.is_subscribed === false`, show *"Your organization's subscription is inactive/expired. Contact your administrator."*
2. **Is it an Individual user?**
   - If `data.is_subscribed === false`, open Paywall and render `plans[]` (Free Trial is already excluded if `is_first_time_user === false`).
   - If `data.is_subscribed === true`:
     - If `data.is_unlimited === true` → show "Unlimited Access".
     - Otherwise show `analyses_remaining / analyses_quota` and `questions_remaining / questions_quota`.
     - Show "Buy Recharge Pack" button only if `data.can_buy_recharge === true`.
3. **Before calling AI endpoints:**
   - Plan Generation (`POST /api/ai/generate-plan`): check `data.is_unlimited || data.analyses_remaining > 0`.
   - AI Assistant (`POST /api/pdf/ask`): check `data.is_unlimited || data.questions_remaining > 0`.
   - Always handle `403` error codes from backend (`NO_ACTIVE_SUBSCRIPTION`, `ANALYSES_QUOTA_EXCEEDED`, `QUESTIONS_QUOTA_EXCEEDED`, `BUSINESS_SUBSCRIPTION_INACTIVE`, `LAUNCH_FAIR_USE_LIMIT`, `LAUNCH_CAPACITY_REACHED`).

---

## Examples for Every Plan Type

### Example 1: Launch Offer (Normal Unlimited)
*When `PRICING_PHASE=launch` and Launch Safeguard is OFF.*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": null,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": true,
    "is_first_time_user": true,
    "subscription_type": "individual",
    "scope": "launch",
    "pricing_phase": "launch",
    "status": 1,
    "status_text": "Launch Access (Unlimited)",
    "plan_id": null,
    "plan_name": "Offre de lancement",
    "plan_slug": "launch",
    "price": "0.00",
    "currency": "CHF",
    "validity": 21,
    "validity_type": "day",
    "subscription_start_date": "2026-12-01",
    "subscription_end_date": "2026-12-22",
    "days_remaining": 0,
    "renewal_reminder_days": null,
    "purchase_from": "free",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": null,
    "android_product_id": null,
    "analyses_quota": null,
    "analyses_used": 0,
    "analyses_remaining": null,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": false,
    "questions_quota": null,
    "questions_used": 0,
    "questions_remaining": null,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 0,
    "free_analyses_remaining": 0,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": null,
    "is_annual": false,
    "can_buy_recharge": false,
    "is_unlimited": true,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [ ... ]
}
```

---

### Example 2: Launch Offer (Safeguard Active — Overflow Protection)
*When `PRICING_PHASE=launch` AND `LAUNCH_SAFEGUARD_ENABLED=true` (or daily auto-trigger reached). Paid Pro/Business users bypass this.*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": null,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": true,
    "is_first_time_user": true,
    "subscription_type": "individual",
    "scope": "launch",
    "pricing_phase": "launch",
    "status": 1,
    "status_text": "Launch Access (Unlimited)",
    "plan_id": null,
    "plan_name": "Offre de lancement",
    "plan_slug": "launch",
    "price": "0.00",
    "currency": "CHF",
    "validity": 21,
    "validity_type": "day",
    "subscription_start_date": "2026-12-01",
    "subscription_end_date": "2026-12-22",
    "days_remaining": 0,
    "renewal_reminder_days": null,
    "purchase_from": "free",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": null,
    "android_product_id": null,
    "analyses_quota": 5,
    "analyses_used": 2,
    "analyses_remaining": 3,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": false,
    "questions_quota": 25,
    "questions_used": 4,
    "questions_remaining": 21,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 2,
    "free_analyses_remaining": 3,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": 3,
    "is_annual": false,
    "can_buy_recharge": false,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [ ... ]
}
```

---

### Example 3: Free Trial (`free_trial` — 1 Month)
*User enrolled in the 1-month free trial (3 analyses, 20 questions). Notice `is_first_time_user` is now `false` and `free_trial` is hidden from `plans[]`.*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": 101,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": true,
    "is_first_time_user": false,
    "subscription_type": "individual",
    "scope": "individual",
    "pricing_phase": "post_launch",
    "status": 1,
    "status_text": "Active",
    "plan_id": 2,
    "plan_name": "Free Trial",
    "plan_slug": "free_trial",
    "price": "0.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "month",
    "subscription_start_date": "2026-12-20 10:00:00",
    "subscription_end_date": "2027-01-20 10:00:00",
    "days_remaining": 22,
    "renewal_reminder_days": 2,
    "purchase_from": "free",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": null,
    "android_product_id": null,
    "analyses_quota": 3,
    "analyses_used": 1,
    "analyses_remaining": 2,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": false,
    "questions_quota": 20,
    "questions_used": 5,
    "questions_remaining": 15,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 1,
    "free_analyses_remaining": 2,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": 2,
    "is_annual": false,
    "can_buy_recharge": false,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [
    { "id": 3, "plan_slug": "pro_monthly", "name": "Pro Monthly", "ios_product_id": "com.negomaster.monthly" },
    { "id": 4, "plan_slug": "pro_annual", "name": "Pro Yearly", "ios_product_id": "com.negomaster.yearly" }
  ]
}
```

---

### Example 4: Pro Monthly (`pro_monthly`)
*8 analyses, 42 questions. `can_buy_recharge` is `false` (only annual users can buy Recharge packs).*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": 105,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": true,
    "is_first_time_user": false,
    "subscription_type": "individual",
    "scope": "individual",
    "pricing_phase": "post_launch",
    "status": 1,
    "status_text": "Active",
    "plan_id": 3,
    "plan_name": "Pro Monthly",
    "plan_slug": "pro_monthly",
    "price": "29.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "month",
    "subscription_start_date": "2026-12-25 14:00:00",
    "subscription_end_date": "2027-01-25 14:00:00",
    "days_remaining": 27,
    "renewal_reminder_days": 2,
    "purchase_from": "ios",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": "com.negomaster.monthly",
    "android_product_id": "com.negomaster.monthly",
    "analyses_quota": 8,
    "analyses_used": 7,
    "analyses_remaining": 1,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": true,
    "questions_quota": 42,
    "questions_used": 10,
    "questions_remaining": 32,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 7,
    "free_analyses_remaining": 1,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": 1,
    "is_annual": false,
    "can_buy_recharge": false,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [ ... ]
}
```

---

### Example 5: Pro Yearly (`pro_annual`) with Recharge Pack
*100 base analyses + 10 recharge = 110 total (here 100 base used + 2 recharge used = 8 remaining). `is_annual: true`, `can_buy_recharge: true`.*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": 108,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": true,
    "is_first_time_user": false,
    "subscription_type": "individual",
    "scope": "individual",
    "pricing_phase": "post_launch",
    "status": 1,
    "status_text": "Active",
    "plan_id": 4,
    "plan_name": "Pro Yearly",
    "plan_slug": "pro_annual",
    "price": "290.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "year",
    "subscription_start_date": "2026-06-01 09:00:00",
    "subscription_end_date": "2027-06-01 09:00:00",
    "days_remaining": 154,
    "renewal_reminder_days": 7,
    "purchase_from": "ios",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": "com.negomaster.yearly",
    "android_product_id": "com.negomaster.yearly",
    "analyses_quota": 100,
    "analyses_used": 100,
    "analyses_remaining": 8,
    "recharge_analyses_total": 10,
    "recharge_analyses_used": 2,
    "recharge_analyses_remaining": 8,
    "low_analyses_alert": true,
    "questions_quota": 500,
    "questions_used": 410,
    "questions_remaining": 140,
    "recharge_questions_total": 50,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 50,
    "low_questions_alert": false,
    "free_analyses_used": 100,
    "free_analyses_remaining": 8,
    "paid_credits_remaining": 8,
    "total_analyses_remaining": 8,
    "is_annual": true,
    "can_buy_recharge": true,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [ ... ]
}
```

---

### Example 6: Business User (Active Pooled Quota)
*All users under the same company share `analyses_*` and `questions_*`. `plans` is `[]` (no individual store purchase UI).*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": 3,
    "user_id": 88,
    "user_name": "Sara Lee",
    "user_email": "sara@acmebank.ch",
    "is_subscribed": true,
    "is_first_time_user": false,
    "subscription_type": "business",
    "scope": "business",
    "pricing_phase": "post_launch",
    "status": 1,
    "status_text": "Active",
    "plan_id": 4,
    "plan_name": "Pro Yearly",
    "plan_slug": "pro_annual",
    "price": "290.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "year",
    "subscription_start_date": "2026-12-01 00:00:00",
    "subscription_end_date": "2027-12-01 00:00:00",
    "days_remaining": 337,
    "renewal_reminder_days": 7,
    "purchase_from": "bank_transfer",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": "com.negomaster.yearly",
    "android_product_id": "com.negomaster.yearly",
    "analyses_quota": 500,
    "analyses_used": 12,
    "analyses_remaining": 488,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": false,
    "questions_quota": 2000,
    "questions_used": 45,
    "questions_remaining": 1955,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 12,
    "free_analyses_remaining": 488,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": 488,
    "is_annual": true,
    "can_buy_recharge": false,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,
    "is_business_user": true,
    "is_pilot": true,
    "business_id": 3,
    "business_name": "Acme Bank",
    "business_code": "BUS-ABC123",
    "user_quota": 25,
    "used_quota": 8
  },
  "plans": []
}
```

---

### Example 7: Expired / No Active Plan
*(A) Individual expired / never subscribed:*

```json
{
  "code": 200,
  "status": true,
  "message": "Success.",
  "data": {
    "id": 105,
    "user_id": 42,
    "user_name": "Alex Martin",
    "user_email": "alex@example.com",
    "is_subscribed": false,
    "is_first_time_user": false,
    "subscription_type": "individual",
    "scope": "none",
    "pricing_phase": "post_launch",
    "status": 0,
    "status_text": "Expired",
    "plan_id": 3,
    "plan_name": "Pro Monthly",
    "plan_slug": "pro_monthly",
    "price": "29.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "month",
    "subscription_start_date": "2026-11-25 14:00:00",
    "subscription_end_date": "2026-12-25 14:00:00",
    "days_remaining": 0,
    "renewal_reminder_days": null,
    "purchase_from": "ios",
    "receipt_id": null,
    "purchase_token": null,
    "ios_product_id": "com.negomaster.monthly",
    "android_product_id": "com.negomaster.monthly",
    "analyses_quota": 0,
    "analyses_used": 0,
    "analyses_remaining": 0,
    "recharge_analyses_total": 0,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 0,
    "low_analyses_alert": false,
    "questions_quota": 0,
    "questions_used": 0,
    "questions_remaining": 0,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": false,
    "free_analyses_used": 0,
    "free_analyses_remaining": 0,
    "paid_credits_remaining": 0,
    "total_analyses_remaining": 0,
    "is_annual": false,
    "can_buy_recharge": false,
    "is_unlimited": false,
    "can_export_pdf": false,
    "full_profiling": true,
    "is_business_user": false,
    "is_pilot": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [ ... ]
}
```

*(B) Business expired:* same as Example 6 except `is_subscribed: false`, `status: 0`, `status_text: "Expired"`, `days_remaining: 0`, `scope: "none"`, `can_export_pdf: false`, and `plans: []`.

---

## Companion Endpoints for Mobile

| Action | Method & Endpoint | Body |
| :--- | :--- | :--- |
| **Verify iOS StoreKit 2 Purchase** | `POST /api/transactions/complete-payment` | `{ "signed_transaction": "<jws>" }` *(or `{ "transaction_id": "..." }`)* |
| **Verify Android Purchase** | `POST /api/transactions/complete-payment` | `{ "purchase_token": "...", "product_id": "..." }` |
| **Enroll Free Trial / Launch** | `POST /api/transactions/complete-payment` | `{ "plan_id": 2 }` |
| **Join Existing User to Business** | `POST /api/user/join-business` | `{ "business_code": "BUS-ABC123" }` |

