# CampusOne — Smart Campus Management & Student Services Platform

A university portal for the University of Sargodha, built in **core PHP 8** (no frameworks or Composer packages), with HTML, CSS and a small amount of vanilla JavaScript. It gives students, teachers and administrators one place for courses, timetables, attendance, assignments, results, announcements, events, requests and complaints. It also includes an AI study assistant and rule-based academic support indicators.

## Run it

You need PHP 8.1 or later with the `pdo_sqlite`, `curl`, `fileinfo` and `mbstring` extensions. XAMPP's PHP already has them.

```powershell
C:\xampp\php\php.exe database\install.php
```

```powershell
C:\xampp\php\php.exe -S localhost:8000 -t public public/router.php
```

Open <http://localhost:8000>. The installer creates `storage/campusone.sqlite` and loads a semester of demo data. Dates are relative to the install day, so deadlines and timetables always look current. Run the installer again at any time to reset the data.

**XAMPP / Apache:** copy the project into `htdocs` (for example `htdocs/campusone`) and open `http://localhost/campusone/public/`. The base URL is detected automatically, and `public/.htaccess` routes the API. If the database is empty, the browser shows a one-click setup page.

## Demo accounts

Every account uses the password **`Campus@123`**. While `debug` is on, the sign-in page lists them and fills them in with one click.

| Role | Sign in with |
|---|---|
| Student | `UOS-2024-CS-047` or `ahmad.ibrahim@uos.edu.pk` |
| Teacher | `ayesha.khan@uos.edu.pk` |
| Admin | `admin@uos.edu.pk` |

The demo data has 30 students in three programs, 8 teachers, 14 courses, 14 weeks of attendance, assignments, quiz and midterm results, requests in every status, events and announcements. Some students are deliberately set up to trigger moderate and high support indicators.

## What each role can do

**Student**
- Dashboard: today's classes, deadlines, attendance, projected GPA, AI recommendations, recent results and announcements.
- Courses, weekly timetable, attendance per course with class history, and "classes needed" to reach the minimum.
- Assignments: view, upload work (late submissions are marked late), resubmit, and see marks and feedback.
- Results per assessment, grade, credit-weighted GPA, trend chart and the previous semester's results.
- Requests and complaints with attachments, a status timeline, and replies when staff ask for more information.
- Announcements, event registration, notifications, profile and password change.
- **AI Assistant**: questions about attendance, deadlines, timetable, weak subjects and study plans, answered from the student's own records.

**Teacher**
- Dashboard: today's classes with "mark attendance", work waiting to be graded, and students who may need support.
- Course rosters with attendance, marks and missed work, plus CSV export.
- Attendance: present, late or absent for each student, bulk buttons, cancelling a class, and editing earlier records. Absent students are notified.
- Assignments: create them with an attachment and notify the class, then grade, give feedback or return work for resubmission.
- Marks: enter marks per assessment, check them against the total, keep them as a draft or publish them. Changes to marks are written to the audit log.
- Academic support: review flagged students in their own courses and record a follow-up note.
- Course announcements.

**Admin**
- Dashboard with charts: attendance by course, support indicators, students by department, request status and recent activity.
- Student and teacher accounts: search, filter, create, edit, deactivate and set a password.
- Courses: create and edit, assign teachers, enroll or remove students, with capacity enforced.
- Departments, programs and academic sessions, including switching the current session.
- Timetable with **clash detection** for rooms, teachers, enrolled students and the course itself.
- Requests and complaints workflow: submitted → under review → approved, rejected or more info → resolved. Every change is recorded with a note and the student is notified.
- Reports with charts and CSV exports for courses, students and requests.
- Audit log with filters and CSV export, and settings for the support thresholds.

## AI features

- **Assistant (students).** If an Anthropic API key is set, questions go to Claude (`claude-opus-5-5`) through the Messages API, using PHP's curl extension. The request carries only that student's academic data, and only their first name: no email or registration number is sent. Without a key, or if the call fails, a built-in rule engine answers from the same records, so the feature always works. To enable Claude, set an environment variable before starting the server:

  ```powershell
  $env:ANTHROPIC_API_KEY = "sk-ant-..."
  ```

  You can also put `['ai' => ['api_key' => '...']]` in `config/config.local.php`, which is git-ignored.

- **Performance analysis.** Course-wise marks, attendance, GPA and a trend line. These are on the student dashboard and results page, and at `GET /api/ai/performance-analysis`.
- **Academic support indicators.** These come from fixed, configurable rules, not AI: attendance below the minimum, average marks below the pass mark, failing several courses, missed deadlines, and a drop in recent marks. They are scored 0–100 and banded as low, moderate or high. Administrators change the thresholds under **Settings**. Teachers and admins see the reasons and record reviews. Students never see a score.

## Security

- Passwords use `password_hash` / `password_verify`. Logins are rate-limited (5 failures per account or 20 per IP in 15 minutes), the session ID is regenerated on sign-in, and sessions time out after 30 minutes of inactivity.
- Every form has a CSRF token. The JSON API requires an `X-CSRF-Token` header for any request that changes data.
- All SQL uses PDO prepared statements, and all output is escaped with `htmlspecialchars`.
- A strict Content-Security-Policy is sent (no inline scripts), along with `X-Frame-Options: DENY` and `nosniff`.
- Fonts and icons are self-hosted in `public/assets/fonts/` (licences in `LICENSES.txt` there), so pages load nothing from third-party servers.
- Identity always comes from the session. Each page checks the role and ownership, so a student can only see their own records and a teacher only their own courses.
- Uploads are checked against an extension allow-list, the file's real MIME type and a 5 MB limit. They get random names, are stored outside the web root, and are served only through `download.php` after a permission check.
- Logins, data changes, grade changes and status changes are recorded in the audit log.

## Using MySQL / MariaDB instead of SQLite

Create `config/config.local.php`:

```php
<?php
return ['db' => ['driver' => 'mysql', 'mysql' => ['host' => '127.0.0.1', 'database' => 'campusone', 'username' => 'root', 'password' => '']]];
```

Then run `php database/install.php`. It creates the database if it is missing and loads the same demo data.

## Project structure

```
app/            bootstrap, helpers, database layer, auth, UI components, layout
app/services/   academic queries, notifications and requests workflow, risk rules, AI assistant
config/         config.php (defaults) and optional config.local.php
database/       schema.sql, seed.php (demo data), install.php
public/         web root: pages for each role, shared pages, api/, assets/
storage/        SQLite database, sessions, uploaded files (not web-accessible)
docs/API.md     JSON API reference
```

## API

A JSON API serves the same data, using the browser session for authentication. See [docs/API.md](docs/API.md).
