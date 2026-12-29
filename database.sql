-- Import this file in phpMyAdmin. It creates the database and the demo data.
DROP DATABASE IF EXISTS smart_campus;
CREATE DATABASE smart_campus CHARACTER SET utf8mb4;
USE smart_campus;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'teacher', 'student') NOT NULL
);

-- Each course has one class per week, so the timetable is stored here too.
CREATE TABLE courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    teacher_id INT NULL,
    day VARCHAR(10) NOT NULL,
    time VARCHAR(20) NOT NULL,
    room VARCHAR(30) NOT NULL,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Which student is in which course
CREATE TABLE enrollments (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE attendance (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    date DATE NOT NULL,
    status ENUM('Present', 'Absent') NOT NULL,
    PRIMARY KEY (student_id, course_id, date),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    title VARCHAR(100) NOT NULL,
    details TEXT NOT NULL,
    due_date DATE NOT NULL,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE submissions (
    assignment_id INT NOT NULL,
    student_id INT NOT NULL,
    answer TEXT NOT NULL,
    marks INT NULL,
    PRIMARY KEY (assignment_id, student_id),
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

-- sessional (20) + midterm (30) + final (50) = 100
CREATE TABLE results (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    sessional INT NOT NULL,
    midterm INT NOT NULL,
    final INT NOT NULL,
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('News', 'Event') NOT NULL,
    title VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    type ENUM('Request', 'Complaint') NOT NULL,
    message TEXT NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected', 'Resolved') NOT NULL DEFAULT 'Pending',
    reply VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------- Demo data (every password is campus123) ----------

INSERT INTO users (id, name, email, password, role) VALUES
(1, 'Admin', 'admin@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'admin'),
(2, 'Ayesha Khan', 'ayesha@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'teacher'),
(3, 'Bilal Ahmed', 'bilal@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'teacher'),
(4, 'Ali Raza', 'ali@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'student'),
(5, 'Sara Malik', 'sara@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'student'),
(6, 'Hamza Tariq', 'hamza@campus.com', '$2y$10$Xo.ORmSpSMfTviT57.Alzu5N2cJRkDg6z89iGLiEdh3nIJ0M1kMLG', 'student');

INSERT INTO courses (id, name, teacher_id, day, time, room) VALUES
(1, 'Web Technologies', 2, 'Monday', '09:00 - 10:30', 'Lab 1'),
(2, 'Database Systems', 2, 'Wednesday', '11:00 - 12:30', 'Room 5'),
(3, 'Operating Systems', 3, 'Thursday', '09:00 - 10:30', 'Room 8');

INSERT INTO enrollments VALUES (4,1),(4,2),(4,3),(5,1),(5,2),(6,1),(6,3);

INSERT INTO attendance VALUES
(4,1,CURDATE() - INTERVAL 21 DAY,'Present'),(4,1,CURDATE() - INTERVAL 14 DAY,'Present'),(4,1,CURDATE() - INTERVAL 7 DAY,'Present'),
(5,1,CURDATE() - INTERVAL 21 DAY,'Present'),(5,1,CURDATE() - INTERVAL 14 DAY,'Present'),(5,1,CURDATE() - INTERVAL 7 DAY,'Present'),
(6,1,CURDATE() - INTERVAL 21 DAY,'Absent'),(6,1,CURDATE() - INTERVAL 14 DAY,'Absent'),(6,1,CURDATE() - INTERVAL 7 DAY,'Present'),
(4,2,CURDATE() - INTERVAL 14 DAY,'Present'),(4,2,CURDATE() - INTERVAL 7 DAY,'Absent'),
(5,2,CURDATE() - INTERVAL 14 DAY,'Present'),(5,2,CURDATE() - INTERVAL 7 DAY,'Present');

INSERT INTO assignments (id, course_id, title, details, due_date) VALUES
(1, 1, 'HTML Form', 'Write the HTML code of a student registration form.', CURDATE() + INTERVAL 7 DAY),
(2, 2, 'ER Diagram', 'Describe the tables of a library system.', CURDATE() + INTERVAL 10 DAY);

INSERT INTO submissions VALUES (1, 5, '<form> Name: <input name="name"> </form>', 9);

INSERT INTO results VALUES (4,1,16,24,40),(4,2,9,12,22),(5,1,18,27,44),(5,2,17,25,41),(6,1,8,10,20);

INSERT INTO announcements (user_id, type, title, message) VALUES
(1, 'News', 'Welcome', 'Welcome to the new semester.'),
(1, 'Event', 'Sports Week', 'Sports week starts next Monday in the main ground.');

INSERT INTO requests (student_id, type, message) VALUES
(4, 'Request', 'I need a bonafide certificate.'),
(6, 'Complaint', 'The projector in Room 8 is not working.');
