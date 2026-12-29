# Smart Campus Management & Student Services Platform

A simple university project made with **HTML, CSS, JavaScript, PHP and MySQL**. No framework or library is used.

## Project workflow

```mermaid
flowchart TD
    A[Login page<br>index.php] --> B{Email and password correct?}
    B -- No --> A
    B -- Yes --> C{Role?}
    C -- Admin --> D[Manage students, teachers and courses<br>Enroll students<br>Reply to requests]
    C -- Teacher --> E[Mark attendance<br>Create and mark assignments<br>Enter marks]
    C -- Student --> F[See timetable, attendance and results<br>Submit assignments<br>Send requests<br>Ask the AI assistant]
    D --> G[(MySQL database)]
    E --> G
    F --> G
    G --> H[AI rules check attendance and marks<br>ai.php]
    H --> I[Study advice for the student]
    H --> J[Support list for admin and teacher]
```

**How one semester works**

1. Admin adds teachers, students and courses, then enrolls students in courses.
2. Teacher marks attendance, creates assignments and enters marks.
3. Student sees the timetable, attendance and results, and submits assignments.
4. Student sends a request or complaint. Admin changes its status and writes a reply.
5. The AI assistant reads the student's data and gives study advice.
6. Students with attendance below 75% or marks below 50 appear on the Student Support page.

**How every page works**

```mermaid
flowchart LR
    A[User clicks a button] --> B[Form sends data to the PHP page] --> C[PHP runs an SQL query] --> D[(MySQL)] --> E[Page shows the result]
```

| Button | Query |
|---|---|
| Add | `INSERT INTO ...` |
| Open a page | `SELECT ... FROM ...` |
| Edit | `UPDATE ... SET ...` |
| Delete | `DELETE FROM ...` |

## How to run (XAMPP, PHP 8)

1. Copy the project folder into `C:\xampp\htdocs\` and name it `smart-campus`.
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open <http://localhost/phpmyadmin>, click **Import**, choose `database.sql` and click **Import**. Importing again deletes all data and loads the demo data.
4. Open <http://localhost/smart-campus>.

## Demo accounts

The password of every account is `campus123`.

| Role | Email |
|---|---|
| Admin | admin@campus.com |
| Teacher | ayesha@campus.com, bilal@campus.com |
| Student | ali@campus.com, sara@campus.com, hamza@campus.com |

## Files

| File | Work |
|---|---|
| `database.sql` | Tables and demo data |
| `config.php` | Database connection and small helper functions |
| `header.php`, `footer.php` | Top menu and bottom of every page |
| `index.php`, `logout.php` | Login and logout |
| `dashboard.php`, `announcements.php` | Pages for all roles |
| `admin_*.php` | Admin pages |
| `teacher_*.php`, `choose_course.php` | Teacher pages |
| `student_*.php` | Student pages |
| `ai.php` | Rules of the AI assistant |
| `support.php` | Students who may need support |
| `style.css`, `script.js` | Design and small JavaScript |

## About the AI

The assistant is rule-based. It looks for a word in the question (such as "attendance" or "marks"), reads the student's own data and gives advice using simple `if / else` rules. It does not use any outside AI service.
