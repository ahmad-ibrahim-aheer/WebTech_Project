# CampusOne JSON API

Base URL: `/api` (for example `http://localhost:8000/api`). Every response is JSON.

## Authentication

The API uses the same PHP session as the web pages, so in the browser it works once you are signed in. For other clients:

1. `GET /api/auth/csrf` returns `{"csrf_token": "..."}` and sets the session cookie.
2. `POST /api/auth/login` with `{"identifier": "...", "password": "..."}` and the header `X-CSRF-Token`.
3. Keep the cookie. Send `X-CSRF-Token` on every `POST`.

Identity always comes from the session. A student can only read their own data. A teacher can only read courses they teach and the students in them. Errors use HTTP status codes and return `{"error": "message"}`.

| Status | Meaning |
|---|---|
| 401 | Not signed in |
| 403 | Signed in, but not allowed |
| 404 | Unknown endpoint or record |
| 419 | Missing or wrong `X-CSRF-Token` |
| 422 | Validation failed |
| 429 | Too many AI questions (20 per 10 minutes) |

## Endpoints

### Auth

| Method | Path | Who | Returns |
|---|---|---|---|
| GET | `/auth/csrf` | anyone | `csrf_token` |
| POST | `/auth/login` | anyone | `user`, `csrf_token` (rate-limited like the sign-in page) |
| POST | `/auth/logout` | signed in | `ok` |
| GET | `/auth/me` | signed in | id, name, email, role and student or teacher details |

### Academic data

| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/students` | admin, teacher | Admin: `?q=` search. Teacher: `?course_id=` (own course) |
| GET | `/students/{id}` | all | Students always get themselves; teachers only students in their courses |
| GET | `/courses` | all | Student: enrolled courses. Teacher: taught courses. Admin: all active |
| GET | `/courses/{id}` | all | Details, teacher and weekly slots |
| GET | `/timetable` | student, teacher | Weekly slots |
| GET | `/attendance` | all | Student: overall plus per course. Staff: `?course_id=` per student |
| GET | `/assignments` | all | Student: own status and marks. Staff: `?course_id=` with submission counts |
| GET | `/results` | all | Student: published results and GPA. Staff: `?course_id=` all entries |

### Requests

| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/requests` | student, admin | Student: own requests. Admin: latest 200 |
| POST | `/requests` | student | Body: `kind` (`request`/`complaint`), `category`, `subject`, `description` → `201 {"id", "status"}` |

Request categories: `transcript`, `attendance_correction`, `leave`, `course_enrollment`, `fee`, `technical_support`, `other_request`. Complaint categories: `examination`, `infrastructure`, `facilities`, `faculty`, `harassment`, `other_complaint`.

### AI and analytics

| Method | Path | Who | Notes |
|---|---|---|---|
| POST | `/ai/chat` | student | Body `{"message": "..."}` → `{"answer", "html", "source": "llm" or "rules"}` |
| GET | `/ai/recommendations` | student | Up to 4 study recommendations |
| GET | `/ai/performance-analysis` | all | GPA, overall attendance, trend, per-course marks and attendance. Staff pass `?student_id=` |
| GET | `/ai/risk-assessment` | teacher, admin | `?student_id=` → level, score, indicators, review status (rule-based) |

### Notifications and feeds

| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/notifications` | signed in | Unread count and latest 50 |
| POST | `/notifications/{id}/read` | signed in | Marks one of your own notifications as read |
| POST | `/notifications/read-all` | signed in | |
| GET | `/announcements` | signed in | Only announcements targeted at you |
| GET | `/events` | signed in | Upcoming events |

## Example (PowerShell)

```powershell
$s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$t = (Invoke-RestMethod http://localhost:8000/api/auth/csrf -WebSession $s).csrf_token
Invoke-RestMethod http://localhost:8000/api/auth/login -Method Post -WebSession $s -ContentType application/json -Headers @{ 'X-CSRF-Token' = $t } -Body '{"identifier":"UOS-2024-CS-047","password":"Campus@123"}'
Invoke-RestMethod http://localhost:8000/api/ai/chat -Method Post -WebSession $s -ContentType application/json -Headers @{ 'X-CSRF-Token' = $t } -Body '{"message":"What is due this week?"}'
```
