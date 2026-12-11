<p align="center">
  <img src="TECHNO-FRONTEND/public/email-logo.png" alt="ThesisGuard logo" width="96">
</p>

<h1 align="center">ThesisGuard</h1>

<p align="center">
  <b>A secure, role-based thesis and capstone project monitoring and archival system,<br>
  with contribution analytics and proposal similarity detection.</b>
</p>

<p align="center">
  <a href="https://thesguard.vercel.app"><b>Live system: https://thesguard.vercel.app</b></a>
</p>

---

## About

Schools that run capstone and thesis courses track proposals, manuscripts, panel comments,
defense schedules and grades across paper forms, chat groups and shared drives. Duplicate
topics slip through, revisions get lost, and it is hard to see who in a group actually did
the work.

ThesisGuard puts the whole process in one web system: from proposing a title (checked
automatically against the school's archive for similar past projects), through document
revisions and comments, to defense scheduling, panel evaluation, minutes, and the final
archive. Every school's data is kept separate (multi-tenant), and every user sees only what
their role allows.

**Intended users:** administrators, capstone/thesis instructors, advisers, panelists and students.

**Project type:** web-based system (no mobile or desktop installer).

---

## Features and modules

### Required features (Section I of the submission checklist)

| Feature | What it does | Where in the code |
|---|---|---|
| **Real-time notifications** | Notifications appear instantly, without a page refresh, over WebSockets (Laravel Reverb, Pusher protocol). The unread badge updates live, a pop-up shows each new notification, and read/unread state syncs across every open tab. Users can mark notifications read, unread, or all read. Each one is also emailed. | `TECHNO-BACKEND/app/Services/NotificationService.php`, `app/Events/NotificationCreated.php`, `app/Events/NotificationsChanged.php`, `app/Http/Controllers/NotificationController.php`, `TECHNO-FRONTEND/src/pages/dashboard/PageNotifications.jsx`, `src/pages/dashboard/DashboardShell.jsx` |
| **Scheduled (time-based) notifications** | An hourly scheduled job reminds students, the adviser and the panel 24 hours before a defense, and reminds students the day before a task is due. Each reminder is sent once. | `TECHNO-BACKEND/app/Console/Commands/SendReminders.php`, `routes/console.php` |
| **Email verification on registration** | Students who register receive a branded email with a single-use verification link that expires after 24 hours. Until they verify, they can sign in but cannot use the system. They can request a new link. | `app/Services/AccountSecurityService.php`, `app/Http/Middleware/EnsureEmailVerified.php`, `AuthController::register / verifyEmail / resendVerification`, `TECHNO-FRONTEND/src/pages/VerifyEmail.jsx`, `src/pages/dashboard/VerifyEmailPending.jsx` |
| **Admin-created accounts: temporary password** | When an administrator or instructor creates an account, the system generates a secure temporary password (12 random characters) and emails it. It expires after 72 hours. The person must choose their own password at first sign-in, and nothing else opens until they do. Once replaced, the temporary password stops working. The same happens when staff reset someone's password. | `AccountSecurityService::issueTemporaryPassword`, `AuthController::createUser / resetUserPassword / login / changePassword`, `app/Http/Middleware/EnsurePasswordChanged.php`, `TECHNO-FRONTEND/src/pages/dashboard/ChooseOwnPassword.jsx` |
| **Forgot / reset password** | Users request a reset link with their registered email. The branded email link expires after 60 minutes and works once. Clear success and error messages are shown at each step. | `AuthController::forgotPassword / resetPassword`, `app/Models/User.php::sendPasswordResetNotification`, `TECHNO-FRONTEND/src/pages/ForgotPassword.jsx`, `src/pages/ResetPassword.jsx` |
| **Branded email templates** | Every email (verification, temporary password, password reset, notifications) uses one responsive layout with the ThesisGuard logo, name, navy, green and gold colors, and clear instructions. | `TECHNO-BACKEND/resources/views/emails/` |
| **Activity logs and audit trail** | Automatically records sign-in, sign-out, failed sign-ins, registration, email verification, password events, account changes, and the creation, change and deletion of school records, including approvals, rejections and status changes. Each entry stores user ID and name, role, action, module, description, date and time, status, and IP address. Only administrators can view it, scoped to their school. It can be searched, filtered, and exported to CSV, and new entries appear live. Entries cannot be edited or deleted: there are no routes for it, the model refuses it, and each entry carries an HMAC signature so changes made directly in the database are detected ("Check integrity"). Each entry shows which notifications it triggered. | `app/Services/AuditLogger.php`, `app/Services/AuditTrail.php`, `app/Models/ActivityLog.php`, `app/Http/Controllers/ActivityLogController.php`, `TECHNO-FRONTEND/src/pages/dashboard/PageActivityLogs.jsx` |

### ThesisGuard modules

- **Role-based dashboards.** Five roles (administrator, instructor, adviser, panelist, student),
  each with its own menu and permissions. Faculty can hold several roles and switch between them.
  Administrators can view the system as other staff roles.
- **Schools and institutes (multi-tenant).** A school registers together with its first administrator,
  and every school's data is kept separate. Institutes within a school are set as *capstone* or
  *thesis*, which changes the labels and workflow.
- **User accounts.** Create accounts, edit them, assign roles and handled sections, reset passwords,
  and import accounts from CSV.
- **Class roster and self-registration.** Students register with their Student No. When an instructor
  imports the class list, matching students are enrolled automatically and live.
- **Academic calendar.** Academic terms and capstone stages (for example Capstone 1 and Capstone 2).
- **Groups.** Instructors form groups, assign advisers, panels and stage instructors, and recommend
  groups for defense.
- **Proposals and title approval.** Groups submit proposed titles with a project description and
  objectives. Faculty approve titles for the title defense or reject them with feedback, then set the
  final title after the defense. Rejected titles are kept in a searchable list.
- **Proposal similarity detection.** Each proposal is compared with the school's archive by a Python
  NLP service. TF-IDF and SBERT (`all-MiniLM-L6-v2`, ONNX Runtime) are combined per field (title 40%,
  description/abstract 35%, objectives 25%). Results show in color bands (green below 30%, amber
  30–59%, red 60% and above, which requires review), with a sentence-by-sentence explanation of
  matching passages.
- **Document submission and version control.** Chapters are uploaded as PDF or DOCX, and every
  version is kept. Documents can be previewed in the browser, and Word files can be edited in the
  browser (ONLYOFFICE / LibreOffice).
- **Document review comments.** Google Docs–style comments anchored to selected text, with replies,
  student corrections, and faculty verification of each correction.
- **Panel comments.** Panelists record comments per defense and page.
- **Defense scheduling.** Rooms, defense types (title, outline, final), time slots with conflict
  detection for rooms, panelists and advisers, and verdicts.
- **Evaluation.** Configurable criteria per defense type (group and individual), panel evaluation
  sheets, and computed results.
- **Minutes and checklists.** Defense minutes built from panel comments. Each item goes through
  student action, adviser check and verification, alongside requirement checklists.
- **Tasks and contribution analytics.** Groups assign tasks. System-tracked activity measures each
  member's contribution objectively.
- **Reports.** Projects, similarity, schedules, contributions, document revisions, group and
  individual evaluations, all exportable.
- **Archive.** A searchable archive of completed projects, with CSV import of past projects.
- **Live updates everywhere.** Lists, project pages and account changes refresh by themselves for
  everyone affected.
- **Google sign-in** for existing accounts, and **weekly automated database backups**.

---

## Technologies

| Part | Stack |
|---|---|
| Frontend | React 19, Vite, Tailwind CSS v4, React Router 7, Laravel Echo + Pusher JS |
| Backend API | Laravel 12 (PHP 8.2), Laravel Sanctum (bearer tokens), Laravel Reverb (WebSockets), Laravel Scheduler |
| Similarity service | Python 3.11, FastAPI, scikit-learn (TF-IDF), ONNX Runtime + `all-MiniLM-L6-v2` (SBERT), spaCy, NLTK |
| Database | PostgreSQL (production, Supabase); MySQL/MariaDB for local development; SQLite for tests |
| Email | Brevo (HTTPS API) in production; any SMTP server or the log driver locally |
| Hosting | Vercel (frontend), Railway (API, WebSockets, similarity service), Supabase (database and file storage) |

### Repository layout

```
TECHNO-BACKEND/       Laravel API, WebSockets, scheduler, migrations, tests
TECHNO-FRONTEND/      React single-page app
similarity-service/   FastAPI NLP service (+ benchmark/)
deploy/               Scripts for hosting on an Ubuntu server
DEPLOYMENT.md         Cloud deployment notes
```

---

## System requirements

**To use the hosted system:** an up-to-date Chrome, Edge, Firefox or Safari, on desktop or mobile,
with an internet connection.

**To run it locally:**

| Software | Version |
|---|---|
| PHP | 8.2 or newer, with `pdo_mysql` or `pdo_pgsql`, `mbstring`, `openssl`, `zip`, `gd`, `fileinfo` |
| Composer | 2.x |
| Node.js | 20.19 or newer (npm included) |
| Python | 3.11 |
| Database | MySQL 8 / MariaDB 10.6+ (for example XAMPP), or PostgreSQL 14+ |
| Optional | LibreOffice (Word preview), Docker (ONLYOFFICE editor) |

Hardware: at least 4 GB RAM (the similarity model uses about 300 MB) and 2 GB free disk space.

---

## Installation and running locally

```bash
git clone https://github.com/Yesua4/THESGUARD.git
cd THESGUARD
```

### 1. Database

Create an empty database, for example in phpMyAdmin (XAMPP):

```sql
CREATE DATABASE thesisguard CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

The tables are created by Laravel migrations in step 2. The schema is in `TECHNO-BACKEND/database/migrations/`.

### 2. Backend (Laravel API), port 8000

```bash
cd TECHNO-BACKEND
composer install
cp .env.example .env          # then edit it: see "Environment variables" below
php artisan key:generate
php artisan migrate
php artisan serve             # http://127.0.0.1:8000
```

In separate terminals:

```bash
php artisan reverb:start      # WebSockets for live updates, port 8080
php artisan schedule:work     # scheduled reminders and backups
```

### 3. Similarity service (Python), port 8001

```bash
cd similarity-service
python -m venv .venv
.venv\Scripts\activate        # Windows  (macOS/Linux: source .venv/bin/activate)
pip install -r requirements.txt
python -m spacy download en_core_web_sm
python -m nltk.downloader stopwords
uvicorn main:app --port 8001
```

### 4. Frontend (React), port 5173

```bash
cd TECHNO-FRONTEND
npm install
cp .env.example .env          # set VITE_REVERB_APP_KEY to REVERB_APP_KEY from the backend .env
npm run dev                   # http://localhost:5173
```

In development, Vite forwards `/api` to `http://127.0.0.1:8000`.

### 5. First sign-in

Open `http://localhost:5173` and choose **Register your school**. This creates the school and its
administrator account. Verify the administrator's email with the link that is sent (with
`MAIL_MAILER=log` the link is in `TECHNO-BACKEND/storage/logs/laravel.log`). The administrator then
creates the other accounts, which receive their temporary passwords by email.

### Tests

```bash
cd TECHNO-BACKEND && php artisan test      # feature tests, SQLite in memory
cd TECHNO-FRONTEND && npm run lint && npm run build
```

---

## Environment variables

Templates: `TECHNO-BACKEND/.env.example` and `TECHNO-FRONTEND/.env.example`. Real `.env` files are
git-ignored and must never be committed.

**Backend (`TECHNO-BACKEND/.env`)**

| Variable | Purpose |
|---|---|
| `APP_KEY` | Laravel encryption key (`php artisan key:generate`). Also signs the audit-trail entries. |
| `APP_URL`, `FRONTEND_URL` | Backend address, and the frontend address used in email links and the email logo. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database connection (`mysql` or `pgsql`). |
| `PASSWORD_PEPPER` | Secret appended to every password before hashing. Keep it the same once accounts exist. |
| `MAIL_MAILER` | `brevo` (production), `smtp`, or `log` (writes emails to `storage/logs` instead of sending). |
| `BREVO_API_KEY` | Brevo API key, when `MAIL_MAILER=brevo`. |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | SMTP settings, when `MAIL_MAILER=smtp`. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender of all emails (must be a verified sender in Brevo). |
| `BROADCAST_CONNECTION` | `reverb` |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | WebSocket server settings. |
| `SIMILARITY_SERVICE_URL` | Address of the similarity service, for example `http://127.0.0.1:8001`. |
| `OWNER_EMAILS` | Optional: comma-separated emails of the platform owner(s), who can view the directory of registered schools. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Optional: Google sign-in. |
| `ONLYOFFICE_URL`, `ONLYOFFICE_JWT_SECRET`, `ONLYOFFICE_BACKEND_URL` | Optional: in-browser Word editor. |
| `LIBREOFFICE_PATH` | Optional: Word-to-PDF preview. |
| `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` | Standard Laravel settings (the defaults work locally). |

**Frontend (`TECHNO-FRONTEND/.env`)**

| Variable | Purpose |
|---|---|
| `VITE_REVERB_APP_KEY` | Same value as the backend's `REVERB_APP_KEY`. |
| `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | Where the browser connects for live updates. |

---

## Deployment

- **Frontend:** Vercel builds `TECHNO-FRONTEND/`. `vercel.json` forwards `/api/*` to the backend.
- **Backend:** Railway runs `TECHNO-BACKEND/Dockerfile` three ways from the same image: the API, Reverb
  (`PROCESS_TYPE=reverb`) and the scheduler (built in, `RUN_SCHEDULER`). Migrations run on deploy.
- **Similarity service:** Railway (`similarity-service/Dockerfile`).
- **Database and files:** Supabase (PostgreSQL and Storage).

See [DEPLOYMENT.md](DEPLOYMENT.md), and `deploy/` for hosting on an Ubuntu server.

**Hosted system:** https://thesguard.vercel.app

Test accounts for every role are provided to the evaluator in the LMS submission, not in this repository.

---

## Development team

**AcadVance**, BSIT 4B, Davao del Norte State College

| Member | Role |
|---|---|
| Prince Earl Gabatino | Project Manager |
| Ialnaj T. Chu | Systems Analyst |
| Joshua M. Molid | Full-Stack Developer |

© 2026 AcadVance. All rights reserved.
