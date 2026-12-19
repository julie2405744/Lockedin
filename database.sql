-- ============================================================
-- Study Room Booking System (Workspace)
-- Database: MySQL / MariaDB on XAMPP
--
-- TIMEZONE CONVENTION:
-- Reservation, modification, and unavailability DATETIME values
-- are stored in UTC.
-- Operating hours use local Africa/Cairo TIME values.
--
-- SETUP:
-- 1. Open phpMyAdmin.
-- 2. Select the SQL tab.
-- 3. Run this script.
-- 4. Configure your PHP PDO connection to use workspace_db.
-- 5. Set the database session timezone to UTC in PHP.
-- 6. Create the first administrator using the instructions below.
--
-- IMPORTANT:
-- Complex booking rules must be validated in PHP and protected
-- by transactions. See the notes after the SQL script.
-- This script does not delete existing data.
-- ============================================================

CREATE DATABASE IF NOT EXISTS workspace_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE workspace_db;


-- ============================================================
-- 1. USERS
-- Public registration must always create student accounts.
-- Administrator accounts must be created through a controlled
-- setup process, never through public registration.
-- ============================================================

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2. FLOORS
-- Floors are deactivated rather than deleted when they have
-- related rooms or historical reservations.
-- ============================================================

CREATE TABLE IF NOT EXISTS floors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    floor_number INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_floors_floor_number (floor_number),
    KEY idx_floors_status (status)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 3. ROOMS
-- Only these three room categories are permitted:
-- individual_study, group_study, lounge.
-- ============================================================

CREATE TABLE IF NOT EXISTS rooms (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    floor_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    category ENUM(
        'individual_study',
        'group_study',
        'lounge'
    ) NOT NULL,
    description TEXT NULL,
    capacity INT UNSIGNED NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_rooms_floor_name (floor_id, name),
    KEY idx_rooms_floor_status (floor_id, status),
    KEY idx_rooms_category_status (category, status),

    CONSTRAINT fk_rooms_floor
        FOREIGN KEY (floor_id)
        REFERENCES floors(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_rooms_capacity
        CHECK (capacity > 0)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 4. FACILITIES
-- Examples: Wi-Fi, Whiteboard, Projector, Power Outlets.
-- ============================================================

CREATE TABLE IF NOT EXISTS facilities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_facilities_name (name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 5. ROOM_FACILITIES
-- Many-to-many relationship:
-- one room can have many facilities, and one facility can
-- belong to many rooms.
-- ============================================================

CREATE TABLE IF NOT EXISTS room_facilities (
    room_id INT UNSIGNED NOT NULL,
    facility_id INT UNSIGNED NOT NULL,

    PRIMARY KEY (room_id, facility_id),
    KEY idx_room_facilities_facility (facility_id),

    CONSTRAINT fk_room_facilities_room
        FOREIGN KEY (room_id)
        REFERENCES rooms(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_room_facilities_facility
        FOREIGN KEY (facility_id)
        REFERENCES facilities(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 6. ROOM_OPERATING_HOURS
-- day_of_week:
-- 0 = Sunday, 1 = Monday, ..., 6 = Saturday.
--
-- Multiple intervals per room/day are allowed.
-- Overnight intervals are not allowed.
-- PHP must prevent overlapping operating-hour intervals.
-- TIME values represent local Africa/Cairo time.
-- ============================================================

CREATE TABLE IF NOT EXISTS room_operating_hours (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    opens_at TIME NOT NULL,
    closes_at TIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_operating_hours_room_day (room_id, day_of_week),

    CONSTRAINT fk_operating_hours_room
        FOREIGN KEY (room_id)
        REFERENCES rooms(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT chk_operating_hours_day
        CHECK (day_of_week BETWEEN 0 AND 6),

    CONSTRAINT chk_operating_hours_interval
        CHECK (opens_at < closes_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 7. ROOM_UNAVAILABILITY
-- Used for maintenance, closures, and other unavailable periods.
-- starts_at and ends_at must be stored in UTC.
-- ============================================================

CREATE TABLE IF NOT EXISTS room_unavailability (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_unavailability_room_interval
        (room_id, starts_at, ends_at),
    KEY idx_unavailability_creator (created_by),

    CONSTRAINT fk_unavailability_room
        FOREIGN KEY (room_id)
        REFERENCES rooms(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_unavailability_creator
        FOREIGN KEY (created_by)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_unavailability_interval
        CHECK (starts_at < ends_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 8. RESERVATIONS
-- One student owns each reservation.
-- No participants table is needed.
--
-- Statuses:
-- pending, confirmed, rejected, cancelled.
--
-- Pending and confirmed reservations block room availability.
-- Rejected and cancelled reservations do not.
-- All reservation timestamps are stored in UTC.
-- ============================================================

CREATE TABLE IF NOT EXISTS reservations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT UNSIGNED NOT NULL,
    room_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM(
        'pending',
        'confirmed',
        'rejected',
        'cancelled'
    ) NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    cancellation_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_reservations_room_status_interval
        (room_id, status, starts_at, ends_at),

    KEY idx_reservations_student_start
        (student_id, starts_at),

    KEY idx_reservations_status_start
        (status, starts_at),

    KEY idx_reservations_reviewer (reviewed_by),

    CONSTRAINT fk_reservations_student
        FOREIGN KEY (student_id)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_reservations_room
        FOREIGN KEY (room_id)
        REFERENCES rooms(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_reservations_reviewer
        FOREIGN KEY (reviewed_by)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_reservations_interval
        CHECK (starts_at < ends_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 9. RESERVATION_MODIFICATIONS
-- Students request changes; they do not directly modify an
-- existing reservation.
--
-- The original reservation stays unchanged while the request
-- is pending. On approval, PHP updates the original reservation
-- and the modification status within one transaction.
--
-- Statuses:
-- pending, approved, rejected, invalidated.
--
-- To keep this schema compatible with a wider range of
-- MySQL/MariaDB versions, the one-pending-modification rule
-- is enforced by ReservationService in a transaction rather
-- than relying on a generated-column index.
-- ============================================================

CREATE TABLE IF NOT EXISTS reservation_modifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    proposed_room_id INT UNSIGNED NOT NULL,
    proposed_starts_at DATETIME NOT NULL,
    proposed_ends_at DATETIME NOT NULL,
    status ENUM(
        'pending',
        'approved',
        'rejected',
        'invalidated'
    ) NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    invalidation_reason VARCHAR(255) NULL,
    rejection_reason VARCHAR(255) NULL,

    PRIMARY KEY (id),

    KEY idx_modifications_reservation_status
        (reservation_id, status),

    KEY idx_modifications_proposed_room_interval
        (proposed_room_id, status, proposed_starts_at, proposed_ends_at),

    KEY idx_modifications_reviewer (reviewed_by),

    CONSTRAINT fk_modifications_reservation
        FOREIGN KEY (reservation_id)
        REFERENCES reservations(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_modifications_proposed_room
        FOREIGN KEY (proposed_room_id)
        REFERENCES rooms(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_modifications_reviewer
        FOREIGN KEY (reviewed_by)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_modifications_interval
        CHECK (proposed_starts_at < proposed_ends_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- OPTIONAL STARTER FACILITIES
-- Remove the comment markers if you want these facilities
-- available when you first set up the application.
-- ============================================================

-- INSERT IGNORE INTO facilities (name, description) VALUES
-- ('Wi-Fi', 'Wireless internet access'),
-- ('Whiteboard', 'Whiteboard available in the room'),
-- ('Projector', 'Projector for presentations'),
-- ('Power Outlets', 'Accessible electrical outlets'),
-- ('Air Conditioning', 'Air-conditioned room');


-- ============================================================
-- FIRST ADMINISTRATOR SETUP
--
-- Do not store a plaintext password in the database.
--
-- Generate a password hash using PHP from your terminal:
--
-- php -r "echo password_hash('YOUR_STRONG_PASSWORD',
-- PASSWORD_DEFAULT), PHP_EOL;"
--
-- Copy the generated hash and run this statement with your
-- administrator details:
--
-- INSERT INTO users (name, email, password_hash, role)
-- VALUES (
--     'System Administrator',
--     'admin@example.com',
--     'PASTE_GENERATED_HASH_HERE',
--     'admin'
-- );
--
-- Do this only for the initial administrator or through a
-- controlled administrative setup process. Public registration
-- must always assign the student role on the server.
-- ============================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ============================================================
-- TEAM DEVELOPMENT ACCOUNTS (IDEMPOTENT)
-- Default accounts for local development & testing across all members:
--   Admin    : team.admin@lockedin.local    / Admin@1234
--   Students : team.student@lockedin.local  / Student@1234
--              sara.hassan@lockedin.local   / Student@1234
--              omar.khaled@lockedin.local   / Student@1234
--              nour.eldin@lockedin.local    / Student@1234
--              youssef.tarek@lockedin.local / Student@1234
--              mariam.adel@lockedin.local   / Student@1234
-- ============================================================

INSERT IGNORE INTO users (name, email, password_hash, role) VALUES
(
    'Team Admin',
    'team.admin@lockedin.local',
    '$2y$10$QVZvLa3v2e8rGgijufOJNOR9EAqT6QKvjPkclftVBNUNOgtAsEckW',
    'admin'
),
(
    'Team Student',
    'team.student@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
),
(
    'Sara Hassan',
    'sara.hassan@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
),
(
    'Omar Khaled',
    'omar.khaled@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
),
(
    'Nour El-Din',
    'nour.eldin@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
),
(
    'Youssef Tarek',
    'youssef.tarek@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
),
(
    'Mariam Adel',
    'mariam.adel@lockedin.local',
    '$2y$10$KpfMBhqGS15WuL1JJIdz8eO9mAMqYsFEl80I//kIepe6u/g6TDqHe',
    'student'
);


-- ============================================================
-- SEED FACILITIES (IDEMPOTENT)
-- ============================================================

INSERT IGNORE INTO facilities (name, description) VALUES
('Wi-Fi', 'High-speed wireless internet access'),
('Whiteboard', 'Dry-erase whiteboard with markers'),
('Projector', 'HD projector and screen for presentations'),
('Power Outlets', 'Accessible desk-level electrical outlets and USB ports'),
('Air Conditioning', 'Climate-controlled air conditioning'),
('External Monitor', '27-inch HDMI/USB-C display monitor'),
('Soundproofing', 'Acoustic panels for quiet focused sessions'),
('Coffee Station', 'Complimentary water and coffee access nearby');


-- ============================================================
-- SEED FLOORS (IDEMPOTENT)
-- ============================================================

INSERT IGNORE INTO floors (floor_number, name, description, status) VALUES
(1, 'Floor 1 - Quiet Zone', 'Individual study pods and silent reading rooms.', 'active'),
(2, 'Floor 2 - Collaboration Hub', 'Group study rooms equipped for teamwork and presentations.', 'active'),
(3, 'Floor 3 - Innovation & Lounges', 'Flexible study lounges, breakout rooms, and media spaces.', 'active');


-- ============================================================
-- SEED ROOMS (IDEMPOTENT)
-- ============================================================

INSERT IGNORE INTO rooms (floor_id, name, category, description, capacity, status)
SELECT f.id, r.name, r.category, r.description, r.capacity, 'active'
FROM floors f
JOIN (
    SELECT 1 AS floor_number, 'Pod 101' AS name, 'individual_study' AS category, 'Quiet solo study pod with desk lamp and acoustic panels.' AS description, 1 AS capacity
    UNION ALL SELECT 1, 'Pod 102', 'individual_study', 'Solo study pod equipped with an external monitor.', 1
    UNION ALL SELECT 1, 'Silent Study 103', 'individual_study', 'Quiet two-seat reading nook for deep focus.', 2
    UNION ALL SELECT 2, 'Collab Room 201', 'group_study', 'Mid-sized team room with wall-to-wall whiteboard.', 6
    UNION ALL SELECT 2, 'Collab Room 202', 'group_study', 'Project room with projector and conference seating.', 8
    UNION ALL SELECT 2, 'Seminar Room 203', 'group_study', 'Large presentation and study room for big groups.', 12
    UNION ALL SELECT 3, 'Sky Lounge 301', 'lounge', 'Open lounge with comfortable seating and natural light.', 10
    UNION ALL SELECT 3, 'Breakout Lounge 302', 'lounge', 'Casual collaborative lounge near the coffee station.', 6
    UNION ALL SELECT 3, 'Focus Suite 303', 'group_study', 'Compact 4-person study suite for small project teams.', 4
) r ON r.floor_number = f.floor_number;


-- ============================================================
-- SEED ROOM FACILITIES (IDEMPOTENT)
-- ============================================================

INSERT IGNORE INTO room_facilities (room_id, facility_id)
SELECT r.id, fac.id
FROM rooms r
JOIN (
    -- Pod 101
    SELECT 'Pod 101' AS room_name, 'Wi-Fi' AS fac_name
    UNION ALL SELECT 'Pod 101', 'Power Outlets'
    UNION ALL SELECT 'Pod 101', 'Air Conditioning'
    UNION ALL SELECT 'Pod 101', 'Soundproofing'
    -- Pod 102
    UNION ALL SELECT 'Pod 102', 'Wi-Fi'
    UNION ALL SELECT 'Pod 102', 'Power Outlets'
    UNION ALL SELECT 'Pod 102', 'Air Conditioning'
    UNION ALL SELECT 'Pod 102', 'External Monitor'
    UNION ALL SELECT 'Pod 102', 'Soundproofing'
    -- Silent Study 103
    UNION ALL SELECT 'Silent Study 103', 'Wi-Fi'
    UNION ALL SELECT 'Silent Study 103', 'Power Outlets'
    UNION ALL SELECT 'Silent Study 103', 'Air Conditioning'
    UNION ALL SELECT 'Silent Study 103', 'Soundproofing'
    -- Collab Room 201
    UNION ALL SELECT 'Collab Room 201', 'Wi-Fi'
    UNION ALL SELECT 'Collab Room 201', 'Whiteboard'
    UNION ALL SELECT 'Collab Room 201', 'Power Outlets'
    UNION ALL SELECT 'Collab Room 201', 'Air Conditioning'
    -- Collab Room 202
    UNION ALL SELECT 'Collab Room 202', 'Wi-Fi'
    UNION ALL SELECT 'Collab Room 202', 'Whiteboard'
    UNION ALL SELECT 'Collab Room 202', 'Projector'
    UNION ALL SELECT 'Collab Room 202', 'Power Outlets'
    UNION ALL SELECT 'Collab Room 202', 'Air Conditioning'
    -- Seminar Room 203
    UNION ALL SELECT 'Seminar Room 203', 'Wi-Fi'
    UNION ALL SELECT 'Seminar Room 203', 'Whiteboard'
    UNION ALL SELECT 'Seminar Room 203', 'Projector'
    UNION ALL SELECT 'Seminar Room 203', 'Power Outlets'
    UNION ALL SELECT 'Seminar Room 203', 'Air Conditioning'
    -- Sky Lounge 301
    UNION ALL SELECT 'Sky Lounge 301', 'Wi-Fi'
    UNION ALL SELECT 'Sky Lounge 301', 'Power Outlets'
    UNION ALL SELECT 'Sky Lounge 301', 'Air Conditioning'
    UNION ALL SELECT 'Sky Lounge 301', 'Coffee Station'
    -- Breakout Lounge 302
    UNION ALL SELECT 'Breakout Lounge 302', 'Wi-Fi'
    UNION ALL SELECT 'Breakout Lounge 302', 'Whiteboard'
    UNION ALL SELECT 'Breakout Lounge 302', 'Power Outlets'
    UNION ALL SELECT 'Breakout Lounge 302', 'Air Conditioning'
    UNION ALL SELECT 'Breakout Lounge 302', 'Coffee Station'
    -- Focus Suite 303
    UNION ALL SELECT 'Focus Suite 303', 'Wi-Fi'
    UNION ALL SELECT 'Focus Suite 303', 'Whiteboard'
    UNION ALL SELECT 'Focus Suite 303', 'External Monitor'
    UNION ALL SELECT 'Focus Suite 303', 'Power Outlets'
    UNION ALL SELECT 'Focus Suite 303', 'Air Conditioning'
) rf ON rf.room_name = r.name
JOIN facilities fac ON fac.name = rf.fac_name;


-- ============================================================
-- SEED ROOM OPERATING HOURS (IDEMPOTENT)
-- 08:00 - 22:00 Africa/Cairo time, Sunday (0) through Saturday (6)
-- ============================================================

INSERT INTO room_operating_hours (room_id, day_of_week, opens_at, closes_at)
SELECT r.id, d.day_of_week, '08:00:00', '22:00:00'
FROM rooms r
JOIN (
    SELECT 0 AS day_of_week
    UNION ALL SELECT 1
    UNION ALL SELECT 2
    UNION ALL SELECT 3
    UNION ALL SELECT 4
    UNION ALL SELECT 5
    UNION ALL SELECT 6
) d
WHERE r.name IN (
    'Pod 101', 'Pod 102', 'Silent Study 103',
    'Collab Room 201', 'Collab Room 202', 'Seminar Room 203',
    'Sky Lounge 301', 'Breakout Lounge 302', 'Focus Suite 303'
)
AND NOT EXISTS (
    SELECT 1
    FROM room_operating_hours oh
    WHERE oh.room_id = r.id
      AND oh.day_of_week = d.day_of_week
);


-- ============================================================
-- SEED RESERVATIONS (IDEMPOTENT)
-- Timestamps are stored in UTC relative to UTC_DATE() so
-- upcoming and recent reservations stay valid on any import date.
-- ============================================================

INSERT INTO reservations (
    student_id,
    room_id,
    starts_at,
    ends_at,
    status,
    reviewed_by,
    reviewed_at,
    cancellation_reason
)
SELECT
    u.id,
    r.id,
    seed.starts_at,
    seed.ends_at,
    seed.status,
    CASE WHEN seed.is_reviewed = 1 THEN adm.id ELSE NULL END,
    CASE WHEN seed.is_reviewed = 1 THEN UTC_TIMESTAMP() ELSE NULL END,
    seed.cancellation_reason
FROM (
    -- Team Student reservations
    SELECT
        'team.student@lockedin.local' AS student_email,
        'Pod 101' AS room_name,
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '09:00:00') AS starts_at,
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '11:00:00') AS ends_at,
        'confirmed' AS status,
        1 AS is_reviewed,
        CAST(NULL AS CHAR(255)) AS cancellation_reason
    UNION ALL SELECT
        'team.student@lockedin.local',
        'Collab Room 201',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '12:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '14:00:00'),
        'pending',
        0,
        NULL
    UNION ALL SELECT
        'team.student@lockedin.local',
        'Sky Lounge 301',
        TIMESTAMP(DATE_SUB(UTC_DATE(), INTERVAL 2 DAY), '10:00:00'),
        TIMESTAMP(DATE_SUB(UTC_DATE(), INTERVAL 2 DAY), '12:00:00'),
        'confirmed',
        1,
        NULL
    UNION ALL SELECT
        'team.student@lockedin.local',
        'Pod 102',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '13:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '15:00:00'),
        'cancelled',
        0,
        'Schedule changed due to lab session'

    -- Sara Hassan reservations
    UNION ALL SELECT
        'sara.hassan@lockedin.local',
        'Pod 102',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '10:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '12:00:00'),
        'confirmed',
        1,
        NULL
    UNION ALL SELECT
        'sara.hassan@lockedin.local',
        'Collab Room 202',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '09:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '11:00:00'),
        'pending',
        0,
        NULL

    -- Omar Khaled reservations
    UNION ALL SELECT
        'omar.khaled@lockedin.local',
        'Collab Room 201',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '13:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '15:00:00'),
        'confirmed',
        1,
        NULL
    UNION ALL SELECT
        'omar.khaled@lockedin.local',
        'Seminar Room 203',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '10:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '12:00:00'),
        'rejected',
        1,
        NULL

    -- Nour El-Din reservations
    UNION ALL SELECT
        'nour.eldin@lockedin.local',
        'Silent Study 103',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '08:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '10:00:00'),
        'pending',
        0,
        NULL
    UNION ALL SELECT
        'nour.eldin@lockedin.local',
        'Focus Suite 303',
        TIMESTAMP(DATE_SUB(UTC_DATE(), INTERVAL 1 DAY), '11:00:00'),
        TIMESTAMP(DATE_SUB(UTC_DATE(), INTERVAL 1 DAY), '13:00:00'),
        'confirmed',
        1,
        NULL

    -- Youssef Tarek reservations
    UNION ALL SELECT
        'youssef.tarek@lockedin.local',
        'Breakout Lounge 302',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '14:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '16:00:00'),
        'confirmed',
        1,
        NULL
    UNION ALL SELECT
        'youssef.tarek@lockedin.local',
        'Seminar Room 203',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 4 DAY), '11:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 4 DAY), '13:00:00'),
        'pending',
        0,
        NULL

    -- Mariam Adel reservations
    UNION ALL SELECT
        'mariam.adel@lockedin.local',
        'Sky Lounge 301',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '15:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 2 DAY), '17:00:00'),
        'confirmed',
        1,
        NULL
    UNION ALL SELECT
        'mariam.adel@lockedin.local',
        'Focus Suite 303',
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '10:00:00'),
        TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 3 DAY), '12:00:00'),
        'pending',
        0,
        NULL
) seed
JOIN users u ON u.email = seed.student_email
JOIN rooms r ON r.name = seed.room_name
LEFT JOIN users adm ON adm.email = 'team.admin@lockedin.local'
WHERE NOT EXISTS (
    SELECT 1
    FROM reservations existing
    WHERE existing.student_id = u.id
      AND existing.room_id = r.id
      AND existing.starts_at = seed.starts_at
);


