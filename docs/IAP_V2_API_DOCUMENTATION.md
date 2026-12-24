# NegoMaster — In-App Plans & Credits v2 API Documentation

> **Audience:** iOS & Android App Developers  
> **Scope:** Individual In-App Plans, Dual Quotas (Analyses + AI Assistant Questions), Recharges, Business Pooled Quotas (read/consumption), and PDF Export gating.  
> **Authentication:** All endpoints below require `Authorization: Bearer <token>` (`auth:api`) + standard `basicFilter` headers.  
> **Currency:** `CHF`

---

## Table of Contents
1. [Store Product IDs & Plan Matrix](#1-store-product-ids--plan-matrix)
2. [Key Rules for the App](#2-key-rules-for-the-app)
3. [Endpoint 1: `GET|POST /api/transactions/get_user_current_plan`](#3-endpoint-1-getpost-apitransactionsget_user_current_plan)
4. [Endpoint 2: `POST /api/transactions/complete-payment`](#4-endpoint-2-post-apitransactionscomplete-payment)
5. [Endpoint 3: `POST /api/ai/analyze-case`](#5-endpoint-3-post-apiaianalyze-case)
6. [Endpoint 4: `POST /api/pdf/ask`](#6-endpoint-4-post-apipdfask)
7. [Endpoint 5: PDF Export Endpoints](#7-endpoint-5-pdf-export-endpoints)
8. [Complete Error Code Reference & Recommended UI Actions](#8-complete-error-code-reference--recommended-ui-actions)
9. [App-Side Integration Checklist](#9-app-side-integration-checklist)

---

## 1. Store Product IDs & Plan Matrix

> **Important:** Use these **exact** product IDs (note the exact spelling of `com.negomaster.singleanaysis`).

| `plan_slug` | Plan Name | Phase | Price | Duration | Analyses Quota | AI Questions Quota | Store Product ID (iOS & Android) | Recharge Allowed? | Low Alert (10%, min 1) | Reminder (`renewal_reminder_days`) |
|---|---|---|---:|---|---:|---:|---|:---:|---|---:|
| `launch` | Offre de lancement | `launch` | `0.00` | 21 days | **Unlimited (`null`)** | **Unlimited (`null`)** | `null` | No | None | `null` |
| `free_trial` | Essai gratuit | `post_launch` | `0.00` | 1 month | `3` | `20` | `null` | No | `1` analysis / `2` questions | `2` |
| `pro_monthly` | Negomaster Pro (Monthly) | `post_launch` | `9.00` | 1 month | `8` | `42` | `com.negomaster.monthly` | **No** (prompt upgrade to yearly) | `1` analysis / `4` questions | `2` |
| `pro_annual` | Negomaster Pro (12 Months) | `post_launch` | `49.00` | 1 year | `100` | `500` | `com.negomaster.yearly` | **Yes** | `10` analyses / `50` questions | `7` |
| `recharge` | Recharge | `post_launch` | `9.00` | Until renewal | `+10` | `+50` | `com.negomaster.singleanaysis` | — | — | — |

---

## 2. Key Rules for the App

1. **During `pricing_phase === "launch"`:** There are **NO limitations** — all users get unlimited analyses, unlimited AI Assistant questions, and unrestricted PDF export **without requiring a subscription or plan enrollment** (`scope: "launch"`, `is_unlimited: true`, `analyses_remaining: null`, `questions_remaining: null`).
2. **After launch (`pricing_phase === "post_launch"`):** Every user needs an active **Free Trial**, **Pro Monthly**, **Pro 12 Months**, or **Business** plan, and every individual plan is capped per billing period for **both** analyses and AI Assistant questions.
2. **Base quota is consumed first, then Recharge quota.**
   - `analyses_remaining` = `(analyses_quota - analyses_used) + (recharge_analyses_total - recharge_analyses_used)`
   - `questions_remaining` = `(questions_quota - questions_used) + (recharge_questions_total - recharge_questions_used)`
3. **No rollover.** Unused base or recharge credits expire when the billing period ends or renews.
4. **Recharges (`com.negomaster.singleanaysis`) are for active 12-month subscribers ONLY.**
   - Hide the Recharge button whenever `can_buy_recharge === false`.
   - For Monthly users who hit a limit, prompt them to upgrade to **12 Months (`com.negomaster.yearly`)**.
5. **Organization / Business users** (`is_business_user === true`) draw from a pooled organization quota. The app receives the exact same JSON schema. Never show App Store Recharge purchase buttons when `is_business_user === true`.
6. **PDF Export:**
   - During `pricing_phase === "launch"`: **allowed for everyone** (no restriction).
   - During `pricing_phase === "post_launch"`: allowed for **Free Trial**, **Pro Monthly**, **Pro 12 Months**, and active **Business** users only. Use `can_export_pdf` from `get_user_current_plan`.
7. **Idempotency & security:**
   - Re-sending the same `receipt_id` / `purchase_token` from the **same user** is safe and will **never double-credit**.
   - Sending a receipt/token already redeemed by a **different account** returns `422` `RECEIPT_ALREADY_USED`.
   - On Android, Google Play verification **fails closed** — invalid tokens or unverified purchases are always rejected.
   - Always call `complete-payment` with the store receipt/token; the backend ignores client-supplied `product_id` / `plan_id` for matching iOS receipts and derives the plan from Apple's/Google's verified response.
8. **Automatic refunds on backend failures:**
   - If an AI case analysis job (`AnalyzeCaseJob`) fails, the backend automatically refunds the exact bucket (`user_base`, `user_recharge`, `business_base`, or `business_recharge`) once only.
   - If `POST /api/pdf/ask` times out or the AI service returns an error, the charged question is refunded automatically.

---

## 3. Endpoint 1: `GET|POST /api/transactions/get_user_current_plan`

Fetches the user's active plan, real-time dual quota counters, recharge balance, alert flags, and available plans list.

### Request
No body required (uses authenticated user token).

### Success Response — `200 OK` (Active 12-Month Individual Subscriber)
```json
{
  "code": 200,
  "message": "Success.",
  "data": {
    "id": 42,
    "user_id": 15,
    "user_name": "Jane Doe",
    "user_email": "jane@example.com",
    "is_subscribed": true,
    "subscription_type": "individual",
    "scope": "individual",
    "pricing_phase": "post_launch",
    "status": 1,
    "status_text": "Active",
    "plan_id": 4,
    "plan_name": "Negomaster Pro (12 Months)",
    "plan_slug": "pro_annual",
    "price": "49.00",
    "currency": "CHF",
    "validity": 1,
    "validity_type": "year",
    "subscription_start_date": "2026-12-24 10:00:00",
    "subscription_end_date": "2027-12-24 10:00:00",
    "days_remaining": 365,
    "renewal_reminder_days": 7,
    "purchase_from": "ios",
    "receipt_id": "...",
    "purchase_token": null,
    "ios_product_id": "com.negomaster.yearly",
    "android_product_id": "com.negomaster.yearly",

    "analyses_quota": 100,
    "analyses_used": 88,
    "analyses_remaining": 22,
    "recharge_analyses_total": 10,
    "recharge_analyses_used": 0,
    "recharge_analyses_remaining": 10,
    "low_analyses_alert": false,

    "questions_quota": 500,
    "questions_used": 455,
    "questions_remaining": 45,
    "recharge_questions_total": 0,
    "recharge_questions_used": 0,
    "recharge_questions_remaining": 0,
    "low_questions_alert": true,

    "free_analyses_used": 88,
    "free_analyses_remaining": 22,
    "paid_credits_remaining": 10,
    "total_analyses_remaining": 22,

    "is_annual": true,
    "can_buy_recharge": true,
    "is_unlimited": false,
    "can_export_pdf": true,
    "full_profiling": true,

    "is_business_user": false,
    "business_id": null,
    "business_name": null,
    "business_code": null,
    "user_quota": null,
    "used_quota": null
  },
  "plans": [
    {
      "id": 1,
      "plan_slug": "launch",
      "name": "Offre de lancement",
      "description": "Free unlimited launch access (no limitations during launch period).",
      "price": "0.00",
      "currency": "CHF",
      "validity": 21,
      "validity_type": "day",
      "analyses_quota": null,
      "questions_quota": null,
      "is_recharge": false,
      "type": 0,
      "user_quota": null,
      "ios_product_id": null,
      "android_product_id": null,
      "status": 1
    },
    {
      "id": 2,
      "plan_slug": "free_trial",
      "name": "Essai gratuit",
      "description": "1-month free trial: 3 client case analyses and 20 AI Assistant questions.",
      "price": "0.00",
      "currency": "CHF",
      "validity": 1,
      "validity_type": "month",
      "analyses_quota": 3,
      "questions_quota": 20,
      "is_recharge": false,
      "type": 0,
      "user_quota": null,
      "ios_product_id": null,
      "android_product_id": null,
      "status": 1
    },
    {
      "id": 3,
      "plan_slug": "pro_monthly",
      "name": "Negomaster Pro (Monthly)",
      "description": "8 client case analyses and 42 AI Assistant questions per month. Auto-renews monthly.",
      "price": "9.00",
      "currency": "CHF",
      "validity": 1,
      "validity_type": "month",
      "analyses_quota": 8,
      "questions_quota": 42,
      "is_recharge": false,
      "type": 0,
      "user_quota": null,
      "ios_product_id": "com.negomaster.monthly",
      "android_product_id": "com.negomaster.monthly",
      "status": 1
    },
    {
      "id": 4,
      "plan_slug": "pro_annual",
      "name": "Negomaster Pro (12 Months)",
      "description": "100 client case analyses and 500 AI Assistant questions per year. Auto-renews yearly.",
      "price": "49.00",
      "currency": "CHF",
      "validity": 1,
      "validity_type": "year",
      "analyses_quota": 100,
      "questions_quota": 500,
      "is_recharge": false,
      "type": 0,
      "user_quota": null,
      "ios_product_id": "com.negomaster.yearly",
      "android_product_id": "com.negomaster.yearly",
      "status": 1
    },
    {
      "id": 5,
      "plan_slug": "recharge",
      "name": "Recharge",
      "description": "10 extra client case analyses and 50 extra AI Assistant questions. Valid until next annual renewal (12-month subscribers only).",
      "price": "9.00",
      "currency": "CHF",
      "validity": 1,
      "validity_type": "one-time",
      "analyses_quota": 10,
      "questions_quota": 50,
      "is_recharge": true,
      "type": 0,
      "user_quota": null,
      "ios_product_id": "com.negomaster.singleanaysis",
      "android_product_id": "com.negomaster.singleanaysis",
      "status": 1
    }
  ]
}
```

### Field Notes for `data`
| Field | Type | Description |
|---|---|---|
| `scope` | `string` | `"launch"` (unlimited), `"individual"`, `"business"`, `"admin"`, or `"none"` |
| `pricing_phase` | `string` | `"launch"` or `"post_launch"` — use to toggle Launch UI vs Post-Launch UI |
| `status_text` | `string` | `"Active"`, `"Expired"`, `"No Active Plan"`, `"Business Not Found"`, or business status text |
| `renewal_reminder_days` | `int\|null` | `2` (launch/trial/monthly), `7` (12-month/business), `null` (none) |
| `is_annual` | `bool` | `true` for active 12-month (or business) plans |
| `can_buy_recharge` | `bool` | Show Recharge CTA **only** when `true` |
| `low_analyses_alert` | `bool` | `true` when remaining analyses ≤ 10% of total (min 1) |
| `low_questions_alert` | `bool` | `true` when remaining questions ≤ 10% of total (min 1) |
| `can_export_pdf` | `bool` | Whether user can export PDFs right now |
| `analyses_quota` / `questions_quota` | `int\|null` | `null` means no numeric cap configured (e.g. admin or legacy business row) |
| `free_analyses_used`, `free_analyses_remaining`, `paid_credits_remaining`, `total_analyses_remaining` | `int\|null` | Legacy backward-compatible aliases mapped to the v2 counters |

### Business User Example (`scope: "business"`)
Same schema, with:
- `is_business_user: true`, `subscription_type: "business"`, `scope: "business"`
- `business_id`, `business_name`, `business_code`, `user_quota` (seat limit), `used_quota` (seats used)
- `can_buy_recharge: false` (managed by the organization outside App Store)
- `analyses_*` and `questions_*` reflect the **organization's shared pool**

### No Active Plan / Expired Example (`scope: "none"`)
- `is_subscribed: false`, `status: 0`, `status_text: "Expired"` (or `"No Active Plan"`)
- `analyses_remaining: 0`, `questions_remaining: 0`, `can_buy_recharge: false`
- `can_export_pdf`: `true` if `pricing_phase === "launch"`, else `false`

---

## 4. Endpoint 2: `POST /api/transactions/complete-payment`

Verifies an iOS/Android in-app purchase (subscription or Recharge) **or** enrolls the user in the Launch Offer / Free Trial.

### Request Variants

#### A. Launch Offer or Free Trial (no store receipt)
```json
{
  "plan_id": 1
}
```
*(Use `plan_id` for `launch` or `free_trial` from the `plans` array returned by `get_user_current_plan`.)*

#### B. Android Google Play (Subscription or Recharge)
```json
{
  "purchase_token": "<google_play_purchase_token>",
  "product_id": "com.negomaster.monthly"
}
```
*(For Recharge, send `"product_id": "com.negomaster.singleanaysis"`. For Yearly, send `"product_id": "com.negomaster.yearly"`.)*

#### C. Apple iOS App Store (Subscription or Recharge)
```json
{
  "receipt_id": "<base64_apple_receipt>"
}
```
*(The backend automatically retries against Apple Sandbox on status `21007`. Plan is matched strictly from Apple's verified `product_id`.)*

### Success Response — `200 OK`
Returns the **exact same `data` schema** as `GET|POST /api/transactions/get_user_current_plan`.
```json
{
  "code": 200,
  "message": "Recharge added successfully (+10 analyses, +50 AI questions).",
  "data": { "...": "same schema as get_user_current_plan.data" }
}
```
Other success messages:
- `"Offre de lancement activated successfully."`
- `"Essai gratuit activated successfully."`
- `"Subscription completed successfully."`
- `"Purchase already verified."` *(idempotent replay by same user — no extra credits added)*

### Error Responses

| HTTP / `code` | `error_code` | Message | Cause |
|---:|---|---|---|
| `401` | *(none)* | `"User not authenticated."` | Missing/invalid auth token |
| `403` | `LAUNCH_ENDED` | `"The launch offer is no longer available."` | Tried to activate `launch` plan when `pricing_phase !== "launch"` |
| `403` | `TRIAL_ALREADY_USED` | `"This free offer has already been used on your account."` | User already redeemed `launch` or `free_trial` previously |
| `403` | `RECHARGE_REQUIRES_ANNUAL` | `"Recharge packs are available exclusively to active 12-month subscribers. Please upgrade to the 12-month plan."` | Non-annual or expired user tried to redeem `com.negomaster.singleanaysis` |
| `422` | `RECEIPT_ALREADY_USED` | `"This transaction has already been redeemed by another account."` / `"This purchase token has already been redeemed by another account."` | Receipt/token already belongs to another `user_id` |
| `422` | *(none)* | `"Apple receipt verification failed."` | Apple returned non-zero status (includes Apple's response body in `data`) |
| `422` | *(none)* | `"No valid transaction found in Apple receipt."` | Empty `latest_receipt_info` / `in_app` |
| `422` | *(none)* | `"This Apple subscription has expired."` | Receipt's latest `expires_date` is in the past |
| `422` | *(none)* | `"Google Play subscription verification failed."` / `"Google Play purchase verification failed."` | Google API returned non-2xx or invalid token |
| `422` | *(none)* | `"Google Play purchase is not completed."` | Android `purchaseState !== 0` (pending or canceled) |
| `422` | *(none)* | `"Google Play subscription is not active."` | Android `subscriptionState !== "SUBSCRIPTION_STATE_ACTIVE"` or expired |
| `422` | *(none)* | `"Plan not found for verified iOS/Android product ID: ..."` | Store product ID does not match any row in `plans` |
| `422` | *(none)* | `"Unable to verify Google Play purchase at this time."` | Missing/unconfigured Google OAuth token on backend |

---

## 5. Endpoint 3: `POST /api/ai/analyze-case`

Queues an AI case analysis and **atomically deducts `1` analysis** (`user_base` → `user_recharge`, or `business_base` → `business_recharge`).

### Request
Unchanged (`case_id`, optional `lang`).

### Success Response — `200 OK`
```json
{
  "code": 200,
  "message": "Analysis queued. You will be notified when complete.",
  "job_id": 123,
  "case_id": 45,
  "status": "pending",
  "can_export_pdf": true,
  "is_full_profile": true,
  "analyses_remaining": 7,
  "low_analyses_alert": false,
  "questions_remaining": 42,
  "can_buy_recharge": false,
  "free_analyses_remaining": 7,
  "paid_credits_remaining": 0,
  "total_analyses_remaining": 7
}
```
> **Note:** If `AnalyzeCaseJob` fails after retries, the backend automatically refunds that 1 analysis back to the **exact** bucket that was charged (guarded against double-refunds).

### Quota / Blocked Response — `403 Forbidden`
```json
{
  "code": 403,
  "error_code": "ANALYSES_QUOTA_EXCEEDED",
  "message": "You have reached your monthly analysis limit. Upgrade to the 12-month plan for more analyses and Recharge access.",
  "can_buy_recharge": false,
  "analyses_remaining": 0,
  "questions_remaining": 12,
  "free_analyses_used": 8,
  "paid_credits_remaining": 0
}
```

| `error_code` | When Returned | `can_buy_recharge` |
|---|---|---|
| `NO_ACTIVE_SUBSCRIPTION` | Individual user has no active plan or plan expired | `false` |
| `ANALYSES_QUOTA_EXCEEDED` | Individual user exhausted base + recharge analyses | `true` (if 12-month), `false` (if monthly/trial/launch) |
| `BUSINESS_SUBSCRIPTION_INACTIVE` | Organization subscription inactive or expired | `false` |
| `BUSINESS_ANALYSES_QUOTA_EXCEEDED` | Organization pooled analyses exhausted | `false` |

---

## 6. Endpoint 4: `POST /api/pdf/ask`

Sends a question to the AI Assistant and **atomically deducts `1` AI question** (`user_base` → `user_recharge`, or `business_base` → `business_recharge`).

### Request
Unchanged (`question`, optional `chat_session_id`, `history`, `lang`).

### Success Response — `200 OK`
```json
{
  "code": 200,
  "message": "Answer retrieved successfully",
  "data": {
    "answer": "...",
    "suggestions": ["..."],
    "images": [],
    "reference_pages": [12, 14],
    "chat_session_id": 8,
    "chat_session_title": "Negotiation opening",
    "questions_remaining": 4,
    "low_questions_alert": true,
    "can_buy_recharge": false
  }
}
```
> **Note:** On HTTP errors, timeouts, or exceptions from the AI service, the charged question is **automatically refunded**.

### Quota / Blocked Response — `403 Forbidden`
```json
{
  "code": 403,
  "error_code": "QUESTIONS_QUOTA_EXCEEDED",
  "message": "You have no remaining AI Assistant questions. Purchase a Recharge pack to continue.",
  "can_buy_recharge": true,
  "questions_remaining": 0,
  "analyses_remaining": 15
}
```

| `error_code` | When Returned | `can_buy_recharge` |
|---|---|---|
| `NO_ACTIVE_SUBSCRIPTION` | Individual user has no active plan or plan expired | `false` |
| `QUESTIONS_QUOTA_EXCEEDED` | Individual user exhausted base + recharge questions | `true` (if 12-month), `false` (if monthly/trial/launch) |
| `BUSINESS_SUBSCRIPTION_INACTIVE` | Organization subscription inactive or expired | `false` |
| `BUSINESS_QUESTIONS_QUOTA_EXCEEDED` | Organization pooled questions exhausted | `false` |

---

## 7. Endpoint 5: PDF Export Endpoints

Applies to:
- `GET /api/client-cases/{id}/export-plan`
- `GET|POST /api/client-cases/export-summary`
- `GET|POST /api/client-cases/summary/export-pdf`
- `GET|POST /api/ai/export-summary`
- `GET|POST /api/ai/client-cases-summary/export-pdf`

### Access Rules
- `pricing_phase === "launch"`: **Allowed for all users**.
- `pricing_phase === "post_launch"`: Allowed for **Free Trial**, **Pro Monthly**, **Pro 12 Months**, and active **Business** users. Blocked for non-subscribed / expired users.

### Blocked Response — `403 Forbidden`
```json
{
  "code": 403,
  "error_code": "FEATURE_LOCKED",
  "message": "PDF export is available for Free Trial, Pro subscribers, and active organization accounts. Please subscribe to export PDFs."
}
```

---

## 8. Complete Error Code Reference & Recommended UI Actions

| `error_code` | HTTP | Recommended App Action |
|---|---:|---|
| `NO_ACTIVE_SUBSCRIPTION` | `403` | Navigate to Pricing / Paywall screen (`launch` offer if `pricing_phase === "launch"`, else `free_trial` / `pro_monthly` / `pro_annual`). |
| `ANALYSES_QUOTA_EXCEEDED` | `403` | Disable `+ New Analysis` CTA. If `can_buy_recharge === true`, show **Buy Recharge (`com.negomaster.singleanaysis`)**. Else if `is_business_user === false`, show **Upgrade to 12 Months (`com.negomaster.yearly`)**. |
| `QUESTIONS_QUOTA_EXCEEDED` | `403` | Block sending new AI question. If `can_buy_recharge === true`, show **Buy Recharge (`com.negomaster.singleanaysis`)**. Else prompt **Upgrade to 12 Months (`com.negomaster.yearly`)**. |
| `BUSINESS_SUBSCRIPTION_INACTIVE` | `403` | Show *"Your organization subscription is inactive — contact your administrator."* (No App Store purchase CTA.) |
| `BUSINESS_ANALYSES_QUOTA_EXCEEDED` | `403` | Show *"Organization analysis quota reached — contact your administrator."* |
| `BUSINESS_QUESTIONS_QUOTA_EXCEEDED` | `403` | Show *"Organization AI Assistant question quota reached — contact your administrator."* |
| `RECHARGE_REQUIRES_ANNUAL` | `403` | Prompt upgrade from Monthly to **12 Months (`com.negomaster.yearly`)**. |
| `LAUNCH_ENDED` | `403` | Refresh `get_user_current_plan` and switch UI to Post-Launch plans. |
| `TRIAL_ALREADY_USED` | `403` | Redirect user to paid plans (`pro_monthly` / `pro_annual`). |
| `RECEIPT_ALREADY_USED` | `422` | Show *"This purchase is already linked to another NegoMaster account."* |
| `FEATURE_LOCKED` | `403` | Show PDF export upgrade modal pointing to Free Trial / Pro plans. |

---

## 9. App-Side Integration Checklist

- [ ] On app launch and after every purchase, call `GET /api/transactions/get_user_current_plan` and store `data` in global state.
- [ ] Switch Launch vs Post-Launch UI using `data.pricing_phase`.
- [ ] Display both **Analyses** (`analyses_remaining`) and **AI Questions** (`questions_remaining`) counters on Home, Cases, AI Assistant, and Settings → My Subscription.
- [ ] Show the recharge breakdown line when `recharge_analyses_total > 0` or `recharge_questions_total > 0` (e.g. `10 from Recharge, valid until <subscription_end_date>`).
- [ ] Show the 10% low-quota warning banner when `low_analyses_alert === true` or `low_questions_alert === true`.
- [ ] Only show the **Buy Recharge** button (`com.negomaster.singleanaysis`) when `can_buy_recharge === true`.
- [ ] Schedule/display renewal reminders based on `renewal_reminder_days` (`2` days before end for launch/trial/monthly, `7` days before end for 12-month).
- [ ] Update counters immediately after `POST /api/ai/analyze-case` and `POST /api/pdf/ask` using the returned remaining values.
- [ ] Handle `403` responses by switching on `error_code` (never rely only on localized `message` strings).
- [ ] Gate PDF Export buttons using `data.can_export_pdf` and handle `FEATURE_LOCKED` as a fallback.

