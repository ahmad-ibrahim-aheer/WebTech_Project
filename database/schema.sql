-- =====================================================================
-- CampusOne — Smart Campus Management & Student Services Platform
-- Relational schema (SQLite and MySQL 8 / MariaDB 10.4+).
--
-- The installer swaps "INTEGER PRIMARY KEY AUTOINCREMENT" for
-- "INT AUTO_INCREMENT PRIMARY KEY" when the MySQL driver is selected.
-- Integrity is enforced in the database itself: foreign keys, unique
-- constraints and CHECK constraints.
-- =====================================================================

CREATE TABLE roles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(20) NOT NULL UNIQUE,
  description VARCHAR(255)
);

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  role_id INTEGER NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30),
  avatar_path VARCHAR(255),
  password_hash VARCHAR(255) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  last_login_at DATETIME,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (role_id) REFERENCES roles(id),
  CHECK (status IN ('active', 'inactive'))
);
CREATE INDEX idx_users_role ON users(role_id);

CREATE TABLE departments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(20) NOT NULL UNIQUE
);

CREATE TABLE programs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  department_id INTEGER NOT NULL,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(20) NOT NULL UNIQUE,
  FOREIGN KEY (department_id) REFERENCES departments(id)
);
CREATE INDEX idx_programs_department ON programs(department_id);

CREATE TABLE academic_sessions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(60) NOT NULL UNIQUE,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_current INTEGER NOT NULL DEFAULT 0,
  CHECK (start_date < end_date),
  CHECK (is_current IN (0, 1))
);

CREATE TABLE students (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL UNIQUE,
  registration_number VARCHAR(40) NOT NULL UNIQUE,
  department_id INTEGER NOT NULL,
  program_id INTEGER NOT NULL,
  semester INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  enrollment_status VARCHAR(20) NOT NULL DEFAULT 'enrolled',
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (department_id) REFERENCES departments(id),
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  CHECK (semester BETWEEN 1 AND 12),
  CHECK (enrollment_status IN ('enrolled', 'suspended', 'graduated', 'withdrawn'))
);
CREATE INDEX idx_students_department ON students(department_id);
CREATE INDEX idx_students_program ON students(program_id);

CREATE TABLE teachers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL UNIQUE,
  employee_number VARCHAR(40) NOT NULL UNIQUE,
  department_id INTEGER NOT NULL,
  designation VARCHAR(80) NOT NULL,
  specialization VARCHAR(120),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (department_id) REFERENCES departments(id)
);
CREATE INDEX idx_teachers_department ON teachers(department_id);

CREATE TABLE courses (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_code VARCHAR(20) NOT NULL UNIQUE,
  title VARCHAR(160) NOT NULL,
  credit_hours INTEGER NOT NULL,
  department_id INTEGER NOT NULL,
  semester INTEGER NOT NULL,
  capacity INTEGER NOT NULL DEFAULT 60,
  description TEXT,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  FOREIGN KEY (department_id) REFERENCES departments(id),
  CHECK (credit_hours BETWEEN 1 AND 6),
  CHECK (semester BETWEEN 1 AND 12),
  CHECK (capacity > 0),
  CHECK (status IN ('active', 'archived'))
);
CREATE INDEX idx_courses_department ON courses(department_id);

-- One instructor per course per academic session.
CREATE TABLE course_teachers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL,
  teacher_id INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  UNIQUE (course_id, academic_session_id)
);
CREATE INDEX idx_course_teachers_teacher ON course_teachers(teacher_id);

CREATE TABLE enrollments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id INTEGER NOT NULL,
  course_id INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  enrollment_status VARCHAR(20) NOT NULL DEFAULT 'active',
  enrolled_at DATETIME NOT NULL,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  UNIQUE (student_id, course_id, academic_session_id),
  CHECK (enrollment_status IN ('active', 'dropped', 'completed'))
);
CREATE INDEX idx_enrollments_course ON enrollments(course_id, academic_session_id);

CREATE TABLE timetables (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL,
  teacher_id INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  classroom VARCHAR(40) NOT NULL,
  day_of_week INTEGER NOT NULL,
  start_time VARCHAR(5) NOT NULL,
  end_time VARCHAR(5) NOT NULL,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (teacher_id) REFERENCES teachers(id),
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  CHECK (day_of_week BETWEEN 1 AND 7),
  CHECK (start_time < end_time)
);
CREATE INDEX idx_timetables_teacher ON timetables(teacher_id, day_of_week);
CREATE INDEX idx_timetables_room ON timetables(classroom, day_of_week);
CREATE INDEX idx_timetables_course ON timetables(course_id);

-- An actual class meeting; attendance is recorded against it.
CREATE TABLE class_sessions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL,
  timetable_id INTEGER,
  academic_session_id INTEGER NOT NULL,
  session_date DATE NOT NULL,
  start_time VARCHAR(5) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'held',
  created_by INTEGER,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (timetable_id) REFERENCES timetables(id) ON DELETE SET NULL,
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (course_id, session_date, start_time),
  CHECK (status IN ('held', 'cancelled'))
);
CREATE INDEX idx_class_sessions_date ON class_sessions(session_date);

CREATE TABLE attendance (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_session_id INTEGER NOT NULL,
  student_id INTEGER NOT NULL,
  status VARCHAR(10) NOT NULL,
  marked_by INTEGER,
  marked_at DATETIME NOT NULL,
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (class_session_id, student_id),
  CHECK (status IN ('present', 'absent', 'late'))
);
CREATE INDEX idx_attendance_student ON attendance(student_id);

CREATE TABLE assignments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL,
  teacher_id INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  submission_format VARCHAR(120),
  deadline DATETIME NOT NULL,
  total_marks DECIMAL(6,2) NOT NULL,
  allow_late INTEGER NOT NULL DEFAULT 1,
  attachment_path VARCHAR(255),
  attachment_name VARCHAR(255),
  created_at DATETIME NOT NULL,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (teacher_id) REFERENCES teachers(id),
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  CHECK (total_marks > 0),
  CHECK (allow_late IN (0, 1))
);
CREATE INDEX idx_assignments_course ON assignments(course_id);

CREATE TABLE assignment_submissions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  assignment_id INTEGER NOT NULL,
  student_id INTEGER NOT NULL,
  file_path VARCHAR(255),
  original_name VARCHAR(255),
  comments TEXT,
  submitted_at DATETIME NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 1,
  status VARCHAR(20) NOT NULL DEFAULT 'submitted',
  marks DECIMAL(6,2),
  feedback TEXT,
  graded_by INTEGER,
  graded_at DATETIME,
  FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (graded_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (assignment_id, student_id),
  CHECK (status IN ('submitted', 'late', 'under_review', 'graded', 'returned')),
  CHECK (marks IS NULL OR marks >= 0)
);
CREATE INDEX idx_submissions_student ON assignment_submissions(student_id);

CREATE TABLE results (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id INTEGER NOT NULL,
  course_id INTEGER NOT NULL,
  academic_session_id INTEGER NOT NULL,
  exam_type VARCHAR(20) NOT NULL,
  title VARCHAR(80) NOT NULL,
  obtained_marks DECIMAL(6,2) NOT NULL,
  total_marks DECIMAL(6,2) NOT NULL,
  grade VARCHAR(3),
  entered_by INTEGER,
  is_published INTEGER NOT NULL DEFAULT 0,
  published_at DATETIME,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (academic_session_id) REFERENCES academic_sessions(id),
  FOREIGN KEY (entered_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (student_id, course_id, academic_session_id, title),
  CHECK (exam_type IN ('quiz', 'assignment', 'midterm', 'final', 'project')),
  CHECK (total_marks > 0),
  CHECK (obtained_marks >= 0 AND obtained_marks <= total_marks),
  CHECK (is_published IN (0, 1))
);
CREATE INDEX idx_results_course ON results(course_id, academic_session_id);

CREATE TABLE announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title VARCHAR(200) NOT NULL,
  content TEXT NOT NULL,
  category VARCHAR(30) NOT NULL,
  created_by INTEGER,
  target_type VARCHAR(20) NOT NULL DEFAULT 'all',
  target_value VARCHAR(40),
  published_at DATETIME NOT NULL,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CHECK (target_type IN ('all', 'role', 'department', 'semester', 'course'))
);
CREATE INDEX idx_announcements_published ON announcements(published_at);

CREATE TABLE notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  title VARCHAR(200) NOT NULL,
  message TEXT,
  link VARCHAR(255),
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CHECK (is_read IN (0, 1))
);
CREATE INDEX idx_notifications_user ON notifications(user_id, is_read);

CREATE TABLE requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id INTEGER NOT NULL,
  kind VARCHAR(20) NOT NULL,
  category VARCHAR(40) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  attachment_path VARCHAR(255),
  attachment_name VARCHAR(255),
  status VARCHAR(30) NOT NULL DEFAULT 'submitted',
  assigned_department_id INTEGER,
  response TEXT,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (assigned_department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CHECK (kind IN ('request', 'complaint')),
  CHECK (status IN ('submitted', 'under_review', 'approved', 'rejected', 'more_info', 'resolved'))
);
CREATE INDEX idx_requests_student ON requests(student_id);
CREATE INDEX idx_requests_status ON requests(status);

-- Every status change, with who made it and when.
CREATE TABLE request_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  request_id INTEGER NOT NULL,
  from_status VARCHAR(30),
  to_status VARCHAR(30) NOT NULL,
  note TEXT,
  changed_by INTEGER,
  changed_at DATETIME NOT NULL,
  FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX idx_request_history_request ON request_history(request_id);

CREATE TABLE events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  category VARCHAR(30) NOT NULL,
  venue VARCHAR(120) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  requires_registration INTEGER NOT NULL DEFAULT 0,
  capacity INTEGER,
  created_by INTEGER,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CHECK (starts_at < ends_at),
  CHECK (capacity IS NULL OR capacity > 0)
);

CREATE TABLE event_registrations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  event_id INTEGER NOT NULL,
  student_id INTEGER NOT NULL,
  registered_at DATETIME NOT NULL,
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  UNIQUE (event_id, student_id)
);

CREATE TABLE audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40),
  entity_id INTEGER,
  details TEXT,
  ip_address VARCHAR(45),
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX idx_audit_created ON audit_logs(created_at);
CREATE INDEX idx_audit_user ON audit_logs(user_id);

CREATE TABLE ai_interactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  question TEXT NOT NULL,
  answer TEXT NOT NULL,
  source VARCHAR(10) NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CHECK (source IN ('llm', 'rules'))
);
CREATE INDEX idx_ai_user ON ai_interactions(user_id);

CREATE TABLE academic_risk_assessments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id INTEGER NOT NULL,
  assessment_date DATE NOT NULL,
  risk_level VARCHAR(10) NOT NULL,
  risk_score DECIMAL(5,2) NOT NULL,
  indicators TEXT,
  review_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  review_note TEXT,
  reviewed_by INTEGER,
  reviewed_at DATETIME,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (student_id, assessment_date),
  CHECK (risk_level IN ('low', 'moderate', 'high')),
  CHECK (review_status IN ('pending', 'reviewed', 'action_planned'))
);

CREATE TABLE settings (
  setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
);

CREATE TABLE password_resets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  identifier VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success INTEGER NOT NULL,
  attempted_at DATETIME NOT NULL
);
CREATE INDEX idx_login_attempts_identifier ON login_attempts(identifier, attempted_at);
CREATE INDEX idx_login_attempts_ip ON login_attempts(ip_address, attempted_at);
