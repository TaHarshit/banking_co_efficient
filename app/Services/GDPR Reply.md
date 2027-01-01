Subject: Re: Data Protection & GDPR Questionnaire — TechAvtra Response

Hello `[Client Name]`,

Thank you for your email. Please find our updated answers reflecting the current production architecture and implemented security and GDPR controls.

Because authorized TechAvtra technical staff may access the production environment for maintenance and support, we **do** have potential access to personal data — we are not claiming "zero access." We are ready to sign the appropriate Data Processing Agreement (DPA), confidentiality clauses, and international transfer clauses once your lawyer prepares them.

---

**1. Access to Data**

- **Account data:** Yes. Authorized TechAvtra technical personnel (`[Names / Roles, e.g., Backend Lead, DevOps Engineer]`) operating from **India** may access the production server, production MySQL database, Super Admin panel (which covers businesses, user profiles, quiz/exam results, coaching requests/bookings, support messages, and activity logs), server logs, and backups, strictly for **development, maintenance, bug fixing, and technical support**.
- **Situation data:** Yes, at the infrastructure level only. The Super Admin and Bank Admin panels do **not** display subscribers' client cases, clients, or AI chat conversations. However, authorized TechAvtra technical personnel operating from **India** can technically access this data via the production MySQL database and encrypted backups when troubleshooting. Legacy per-request HTML API logging (`public/api-log` / `api-log`) and general HTTP request logging have been completely disabled; only minimal application error/exception logs are written via Monolog daily channels (`storage/logs`) with automatic 30-day purging (`logs:purge-expired`).

**2. Real Data in Testing**

- **Account data:** No. We have not used, and do not plan to use, real production account data (or copies of it) in development, test, or staging environments. Only synthetic/seeded data is used.
- **Situation data:** No. We have not used, and do not plan to use, real production situation data (or copies of it) in development, test, or staging environments. Only fictional test data is used.

**3. Location**

All development work and remote administrative access by TechAvtra are performed from **India**.

**4. Sub-contractors & Third-Party Sub-processors**

- **Sub-contractors:** No external freelancers, subsidiaries, or sub-contracted development agencies are used. All engineering work is performed solely by direct TechAvtra employees.
- **Technical Sub-processors (as configured in production):**
  - **Infomaniak (Switzerland):** Application hosting, MySQL, Qdrant, `pdf_service`, and SMTP/AI Tools (`AI_API_BASE_URL` fails closed in production if not set).
  - **Stripe:** Payment processing for web-based coaching bookings (`coaching_bookings` / `coaching_payments`), with webhook HMAC verification failing closed if unconfigured.
  - **Apple App Store & Google Play:** In-app purchase receipt/JWS verification for mobile subscriptions (`user_subscriptions`).
  - **Google Calendar / Firebase Cloud Messaging (FCM):** Calendar event scheduling for coaching (when enabled) and push notifications (`device_token`). OAuth credentials stored in `in_app_auth_tokens` use Laravel encrypted casts (`'encrypted'`).

**5. Security & Access Controls**

- **Individual accounts:** Yes — named individual accounts are used for Infomaniak, Git, and SSH access.
- **Multi-factor authentication (MFA):** Enabled on Infomaniak/Git/email **and** built into the Laravel Super Admin and Bank Admin/Manager panels (`totp` / `email` OTP with rate limiting and failed-attempt lockout).
- **Application-level security:**
  - HTTPS (TLS 1.2/1.3) with HSTS, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and `SESSION_ENCRYPT=true`.
  - Bcrypt password hashing, hashed business password-setup tokens (`SHA-256`), and Sanctum personal access tokens with immediate revocation on logout, password reset, deactivation, or account deletion.
  - Internal Docker ports (`db`, `phpmyadmin`, `bytebase`, `pdf-service`, `qdrant`) bound strictly to `127.0.0.1`; public Nginx exposes `/pdf-service/images/` read-only while denying `/pdf-service/` and `/qdrant/`.
  - Shared-secret `X-Service-Token` authentication between Laravel and `pdf_service`, plus `QDRANT_API_KEY` authentication on Qdrant and non-production `/docs` disablement.
  - Multi-tenant isolation across bank APIs/panels, fail-closed billing webhooks, formula-neutralized CSV/Excel exports, and CSRF-protected POST routes for state-changing actions.
- **Device security:** `[Confirm what applies — e.g., OS updates, screen lock, full-disk encryption, antivirus]`
- **Certifications:** TechAvtra does not currently hold formal security certifications (such as ISO 27001 or SOC 2).

**6. Credentials and Code**

- **Storage:** Source code is stored in a private Git repository (`[GitHub / GitLab / Bitbucket]`). Runtime secrets, certificates (`.p8`), and `.env` configurations are excluded from Git tracking and managed in encrypted secret stores on production hosts.
- **Return and deletion:** At project completion or termination, all TechAvtra access to Infomaniak, Git, SSH, databases, and API keys will be revoked, and all local credential/code copies deleted with written confirmation.

**7. Qdrant (Vector Database)**

- **Hosting:** Self-hosted Docker container (`banking-qdrant`) on **your Infomaniak server in Switzerland**, bound to `127.0.0.1` / internal Docker network and authenticated via `QDRANT_API_KEY`.
- **Contents:** Only the `pdf_chunks` reference book index (English and French chunks, metadata, and embeddings) is queried by `pdf_service`. Client situation vectors (`past_cases` / `analyzed_cases`) are **not** stored by `pdf_service`.

**8. MySQL**

- **Hosting:** Self-hosted Docker container (`banking-db`, MySQL 8.0) bound to `127.0.0.1` on **your Infomaniak server in Switzerland**.
- **Backups:** Stored in **Switzerland** (`[Infomaniak Swiss Backup / same server — specify retention period]`).
- **Account data tables:** `users`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `employees`, `businesses`, `bank_managers`, `bank_manager_user`, `in_app_auth_tokens`, `companies`, `user_responses`, `skill_assessment_exams`, `skill_assessment_exam_answers`, `book_access_logs`, `notifications`, `contact_us`, `email_subscribes`, `launch_usage_counters`, `admin_activity_logs`, `business_activity_logs`.
- **Situation data tables:** `client_cases`, `clients`, `chat_sessions`, `chat_histories`, `ai_jobs`.
- **Coaching & Billing tables:** `coaches`, `coach_availabilities`, `coach_leaves`, `coaching_topics`, `coaching_sessions`, `coaching_requests`, `coaching_bookings`, `coaching_payments`, `user_subscriptions`, `plans`.
- **Content, config & system tables:** `sections`, `questions`, `question_options`, `skill_assessment_exam_templates`, `skill_assessment_sections`, `skill_assessment_questions`, `skill_assessment_question_options`, `case_study_questions`, `case_study_question_options`, `books`, `settings`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`.

**9. Book Search Service (Python `pdf_service`) & Privacy Controls**

- **Hosting:** Self-hosted Docker container (`banking-pdf-service`) on **your Infomaniak server in Switzerland**, bound internally and protected by `X-Service-Token`.
- **LLM & Embeddings:** Embeddings (`paraphrase-multilingual-MiniLM-L12-v2`), cross-encoder re-ranking (`mmarco-mMiniLMv2-L12-H384-v1`), and language detection (`langdetect`) run locally inside the container. Only anonymized prompts/case text (no user name, email, or phone identifiers) are sent to **Infomaniak AI Tools** in Switzerland (`AI_API_BASE_URL` required in production).

**10. Data Subject Rights & Retention (GDPR)**

- **Right of Access / Portability (Art. 15 & Art. 20):** Authenticated users can export their profile, consents, clients, client cases, AI chat sessions, questionnaire answers, skill exams, coaching records, and subscriptions via `GET /api/user/export-data`.
- **Right to Erasure (Art. 17) & Accounting Retention (Art. 17(3)(b)):** Account deletion (`POST /api/user/delete_account` and admin deletion) atomically revokes tokens/sessions, purges personal profile fields, uploaded avatars, situations/cases, chats, questionnaire/exam history, coaching requests, unpaid bookings, support messages, newsletter records, usage counters, and access logs, and anonymizes activity logs (`ActivityLogAnonymizer`). Paid/refunded `user_subscriptions`, `coaching_bookings`, and `coaching_payments` records are preserved solely with `user_id = null` and all PII (`user_name`, `user_email`, receipts, tokens, URLs, raw payloads) stripped for statutory tax/accounting retention.
- **Automated Retention Pruning (Art. 5(1)(e)):** Scheduled daily commands purge expired log files (`logs:purge-expired`, 30d), admin/business activity logs (`activity-logs:prune`, 30d), `book_access_logs` (`retention:prune-data`, 90d), expired `sessions` (7d), and aged `contact_us` entries (180d).
- **Consent Audit Trail:** Explicit consent timestamps and versions are stored for negotiation style AI profiling (`ai_profile_consent*`) and privacy policy acceptance (`privacy_policy_accepted_at`, `privacy_policy_version`).

**11. Hosting Contract, AI Model & Incident Contact**

- **Hosting Residency:** Production servers (`nginx`, `laravel`, `queue`, `mysql`, `qdrant`, `pdf_service`) run on **your Infomaniak infrastructure in Switzerland**.
- **AI Provider & Model:** Infomaniak AI Tools — `[Exact AI_CHAT_MODEL from production .env]` (`[stable / beta]`).
- **Data Protection & Security Incident Contact (TechAvtra):** `[Name]`, `[Role]`, `[email]`, `[phone]`.

Please send over the DPA and transfer schedules for review and signature whenever ready.

Best regards,
`[Name]`
TechAvtra
