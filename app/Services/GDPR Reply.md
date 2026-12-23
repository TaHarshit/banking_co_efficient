Subject: Re: Data Protection & GDPR Questionnaire — TechAvtra Response

Hello `[Client Name]`,

Thank you for your email. Please find our answers to each of your questions below.

Because authorized TechAvtra technical staff have access to the production environment for maintenance and support, we **do** have potential access to personal data — we are not claiming "zero access." We are ready to sign the appropriate Data Processing Agreement (DPA), confidentiality clauses, and international transfer clauses once your lawyer prepares them.

---

**1. Access to Data**

- **Account data:** Yes. Authorized TechAvtra technical personnel (`[Names / Roles, e.g., Backend Lead, DevOps Engineer]`) operating from **India** have access to the production server, production MySQL database, Super Admin panel (which covers businesses, user profiles, quiz/exam results, support messages, and activity logs), server logs, and backups, strictly for **development, maintenance, bug fixing, and technical support**.
- **Situation data:** Yes, at the infrastructure level only. The Super Admin and Bank Admin panels do **not** display subscribers' client cases, clients, or AI chat conversations. However, authorized TechAvtra technical personnel (`[Names / Roles]`) operating from **India** can technically access this data via the production server, MySQL database, Qdrant vector database, backups, and certain application logs (currently, logs may record submitted questions/answers, error responses, and technical IDs during processing). This access is strictly for **maintenance, bug fixing, and technical support**.

**2. Real Data in Testing**

- **Account data:** No. We have not used, and do not plan to use, real production account data (or copies of it) in development, test, or staging environments. Only synthetic/seeded data is used.
- **Situation data:** No. We have not used, and do not plan to use, real production situation data (or copies of it) in development, test, or staging environments. Only fictional test data is used.

**3. Location**

All work is performed in **India**, and all remote access to your systems is made from **India**.

**4. Sub-contractors**

No. We do not use any freelancers, subsidiaries, or other external companies on this project. All work is carried out solely by direct TechAvtra employees.

**5. Security & Certifications**

- **Individual accounts:** Yes — named individual accounts are used (no shared logins) for Infomaniak, Git, and SSH access.
- **Multi-factor authentication (MFA):** Yes — enabled on Infomaniak, Git, and corporate email accounts. _(Note: MFA is not currently built into the Laravel admin web login panels themselves.)_
- **Application-level security:** HTTPS (TLS 1.2/1.3), bcrypt password hashing, Laravel Sanctum token authentication, built-in admin and business activity logging, and server firewall rules blocking external access to internal service ports (`6333`, `6334`, `8081`, `8001`).
- **Device security:** `[Confirm what applies — e.g., OS updates, screen lock, full-disk encryption, antivirus]`
- **Certifications:** TechAvtra does not currently hold any formal security certifications (such as ISO 27001 or SOC 2).

**6. Credentials and Code**

- **Storage:** Source code is stored in a private Git repository (`[GitHub / GitLab / Bitbucket]`). Credentials, API keys, and SSH keys are stored in an encrypted password manager and in private `.env` files on authorized developers' machines (never committed to Git).
- **Who holds them:** Only authorized TechAvtra technical staff assigned to the project (`[Names / Roles]`).
- **Return and deletion:** At the end of the project (or upon termination/request), all TechAvtra access to Infomaniak, Git, SSH, databases, and API keys will be revoked, and all local copies of credentials, keys, and code on our side will be deleted, with written confirmation sent to you.

**7. Qdrant (Vector Database)**

- **Hosting:** Self-hosted Docker container (`banking-qdrant`) on **your Infomaniak server in Switzerland**.
- **Access:** Restricted to the internal Docker network (`pdf-service`) and authorized server administrators. External access to ports `6333` and `6334` is blocked by the firewall.
- **Contents:** Qdrant does **not** contain only the book index. It currently stores three collections:
    - `pdf_chunks`: the English and French book text chunks, metadata, and embeddings.
    - `past_cases`: embeddings derived from submitted situation data (`client_alias`, `context_overview`, `case_details`), plus plaintext `alias` and `objective`.
    - `analyzed_cases`: embeddings derived from submitted situation data, plus plaintext `recommendations`.
      _(If you want Qdrant to store only the book index, please let us know and we can disable and purge the `past_cases` and `analyzed_cases` collections.)_

**8. MySQL**

- **Hosting:** Self-hosted Docker container (`banking-db`, MySQL 8.0) on **your Infomaniak server in Switzerland**.
- **Backups:** Stored in **Switzerland** (`[Infomaniak Swiss Backup / same server — specify retention period]`).
- **Account data tables:** `users`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `employees`, `businesses`, `bank_managers`, `companies`, `user_responses`, `skill_assessment_exams`, `skill_assessment_exam_answers`, `book_access_logs`, `notifications`, `contact_us`, `user_subscriptions`, `admin_activity_logs`, `business_activity_logs`.
- **Situation data tables:** `client_cases`, `clients`, `chat_sessions`, `chat_histories`, `ai_jobs`.
- **Content, config & system tables:** `sections`, `questions`, `question_options`, `skill_assessment_exam_templates`, `skill_assessment_sections`, `skill_assessment_questions`, `skill_assessment_question_options`, `case_study_questions`, `case_study_question_options`, `books`, `plans`, `settings`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`.

**9. Book Search Service (Python `pdf_service`)**

- **Hosting:** Runs as a self-hosted Docker container (`banking-pdf-service`) on **your Infomaniak server in Switzerland**.
- **Third-party transfers:** Embeddings (`paraphrase-multilingual-MiniLM-L12-v2`), re-ranking (`mmarco-mMiniLMv2-L12-H384-v1`), and language detection (`langdetect`) run locally inside the container. For AI text generation (`/ask`, `/analyze-case`, `/generate-plan`, `/summarize-client-cases`), prompts are sent only to **Infomaniak AI Tools** in Switzerland using your API key. No data is sent to any other third party.

**10. Hosting Contract & Swiss Residency**

All servers (Laravel, queue worker, Nginx, MySQL, Qdrant, and Python `pdf_service`) are hosted under **your Infomaniak account** in Switzerland. We confirm that no active runtime component, backup, log, monitoring tool, or email service (Infomaniak SMTP) runs outside **Switzerland**.

**11. AI Model**

- **Provider:** Infomaniak AI Tools
- **Exact model name:** `[Exact AI_CHAT_MODEL from production .env]`
- **Status:** `[stable / beta]`

**12. Data Protection & Security Incident Contact (TechAvtra)**

- **Name:** `[Name]`
- **Role:** `[Role]`
- **Email:** `[email]`
- **Phone:** `[phone]`

Please send over the documents for review and signature whenever you are ready.

Best regards,
`[Name]`
TechAvtra
