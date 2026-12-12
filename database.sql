-- ============================================================
-- Orgbit - Stage 2 (Halfway build)
-- Import:  mysql -u root < database.sql
-- Or open phpMyAdmin and import this file.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `campusconnect_stage2`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;
USE `campusconnect_stage2`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activity_log`;
DROP TABLE IF EXISTS `announcement_comments`;
DROP TABLE IF EXISTS `activities`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `organization_members`;
DROP TABLE IF EXISTS `organizations`;
DROP TABLE IF EXISTS `security_questions`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Accounts
-- ------------------------------------------------------------
CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(20) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_admin` tinyint(1) NOT NULL DEFAULT 0,
  `failed_attempts` int unsigned NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `auth_q1_code` varchar(10) NOT NULL,
  `auth_q1_hash` varchar(255) NOT NULL,
  `auth_q2_code` varchar(10) NOT NULL,
  `auth_q2_hash` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `security_questions` (
  `code` varchar(10) NOT NULL,
  `question` varchar(190) NOT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Organizations
-- ------------------------------------------------------------
CREATE TABLE `organizations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `description` varchar(500) NOT NULL DEFAULT '',
  `code` varchar(8) NOT NULL,
  `owner_id` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_code` (`code`),
  KEY `idx_org_owner` (`owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `organization_members` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `user_id` int NOT NULL,
  `role` enum('owner','member') NOT NULL DEFAULT 'member',
  `can_announce` tinyint(1) NOT NULL DEFAULT 0,
  `can_events` tinyint(1) NOT NULL DEFAULT 0,
  `can_members` tinyint(1) NOT NULL DEFAULT 0,
  `joined_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member` (`org_id`,`user_id`),
  KEY `idx_member_user` (`user_id`),
  CONSTRAINT `fk_member_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Content
-- ------------------------------------------------------------
CREATE TABLE `announcements` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `author_id` int NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `image` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ann_org_time` (`org_id`,`created_at`),
  CONSTRAINT `fk_ann_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `announcement_comments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `announcement_id` int NOT NULL,
  `author_id` int NOT NULL,
  `body` varchar(1000) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_comment_ann_time` (`announcement_id`,`created_at`),
  CONSTRAINT `fk_comment_ann` FOREIGN KEY (`announcement_id`) REFERENCES `announcements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `events` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `created_by` int NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('event','meeting') NOT NULL DEFAULT 'event',
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `location` varchar(150) DEFAULT NULL,
  `meeting_link` varchar(300) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_org_time` (`org_id`,`starts_at`),
  CONSTRAINT `fk_event_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Logs
-- ------------------------------------------------------------
CREATE TABLE `activities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `user_id` int NOT NULL,
  `action` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_act_org_time` (`org_id`,`created_at`),
  CONSTRAINT `fk_act_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `activity_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `event_type` varchar(50) NOT NULL,
  `username_typed` varchar(100) DEFAULT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` varchar(255) NOT NULL,
  `details` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_type_time` (`event_type`,`created_at`),
  KEY `idx_log_ip_time` (`ip_address`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Security questions
-- ------------------------------------------------------------
INSERT INTO `security_questions` (`code`, `question`) VALUES
('Q1', 'What was the name of your first pet?'),
('Q2', 'Who was your best friend in elementary school?'),
('Q3', 'Who was your favorite teacher in high school?'),
('Q4', 'What is your mother''s maiden first name?'),
('Q5', 'What street did you live on in Grade 1?'),
('Q6', 'What was the first song you learned by heart?'),
('Q7', 'What was the name of your elementary school?'),
('Q8', 'What dish did you cook for the first time?');

-- ------------------------------------------------------------
-- Demo accounts
-- admin@orgbit.test  / Admin123!   (answers: Rex, Blue)
-- maria@orgbit.test  / Member123!  (answers: Rex, Blue)
-- kevin@orgbit.test  / Member123!  (answers: Rex, Blue)
-- ------------------------------------------------------------
INSERT INTO `users`
(`id`, `username`, `email`, `password_hash`, `is_admin`, `failed_attempts`, `locked_until`,
 `auth_q1_code`, `auth_q1_hash`, `auth_q2_code`, `auth_q2_hash`, `created_at`, `updated_at`) VALUES
(1, 'AdminUser', 'admin@orgbit.test',
 '$2y$10$sjiiBnCp66kk6saUyuZ3dOhz60.lTKf7vdUAHYIbJTTuqhnJRLz3G', 1, 0, NULL,
 'Q1', '$2y$10$erro150SZXX7ZfU4XwP3NepB6HR7fSoMZ0kfmahX65j9JAg58BJ7K',
 'Q2', '$2y$10$kWjq15uDenHOh8zLbBW7P.A6TxUc7Kh9kVsGjxtMEbisZOaOfrOr6', NOW(), NOW()),
(2, 'MariaSantos', 'maria@orgbit.test',
 '$2y$10$oonXaLBsZX11OBffeIMruu5eiJy6vZh2uVx0dl2ZyvHIwYfbg2qmO', 0, 0, NULL,
 'Q1', '$2y$10$erro150SZXX7ZfU4XwP3NepB6HR7fSoMZ0kfmahX65j9JAg58BJ7K',
 'Q2', '$2y$10$kWjq15uDenHOh8zLbBW7P.A6TxUc7Kh9kVsGjxtMEbisZOaOfrOr6', NOW(), NOW()),
(3, 'KevinReyes', 'kevin@orgbit.test',
 '$2y$10$oonXaLBsZX11OBffeIMruu5eiJy6vZh2uVx0dl2ZyvHIwYfbg2qmO', 0, 0, NULL,
 'Q1', '$2y$10$erro150SZXX7ZfU4XwP3NepB6HR7fSoMZ0kfmahX65j9JAg58BJ7K',
 'Q2', '$2y$10$kWjq15uDenHOh8zLbBW7P.A6TxUc7Kh9kVsGjxtMEbisZOaOfrOr6', NOW(), NOW());

INSERT INTO `organizations` (`id`, `name`, `description`, `code`, `owner_id`, `created_at`) VALUES
(1, 'IT Society', 'The student organization for Information Technology majors. Weekly meetings, projects and tech talks.', 'IT2026', 1, NOW()),
(2, 'Debate Club', 'Practice debates, public speaking workshops and inter-school competitions.', 'DBT2026', 2, NOW());

INSERT INTO `organization_members`
(`org_id`, `user_id`, `role`, `can_announce`, `can_events`, `can_members`, `joined_at`) VALUES
(1, 1, 'owner', 1, 1, 1, NOW()),
(1, 2, 'member', 0, 0, 0, NOW()),
(1, 3, 'member', 1, 1, 0, NOW()),
(2, 2, 'owner', 1, 1, 1, NOW()),
(2, 1, 'member', 0, 0, 0, NOW());

INSERT INTO `announcements` (`id`, `org_id`, `author_id`, `title`, `body`, `image`, `created_at`) VALUES
(1, 1, 1, 'General assembly this Friday',
 'Our first general assembly is this Friday at 3:00 PM in Room 204. We will introduce the officers, present the semester roadmap and open the project sign-ups. Attendance will be checked.',
 NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 1, 3, 'Hackathon team forming',
 'We are putting together two teams for the campus hackathon. If you know basic HTML/CSS or want to handle research and pitching, comment below before Wednesday.',
 NULL, DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(3, 2, 2, 'Debate workshop on Saturday',
 'Saturday workshop covers rebuttals and cross-examination. Bring a notebook and one motion idea. We start at 9:00 AM in the library discussion room.',
 NULL, DATE_SUB(NOW(), INTERVAL 6 HOUR));

INSERT INTO `announcement_comments` (`announcement_id`, `author_id`, `body`, `created_at`) VALUES
(1, 2, 'Is the assembly open to freshmen who have not joined yet?', DATE_SUB(NOW(), INTERVAL 44 HOUR)),
(1, 1, 'Yes, bring a classmate. You can join on the spot with the code.', DATE_SUB(NOW(), INTERVAL 40 HOUR)),
(2, 2, 'Count me in for the research and pitching side.', DATE_SUB(NOW(), INTERVAL 16 HOUR)),
(3, 1, 'I will drop by to watch the practice rounds.', DATE_SUB(NOW(), INTERVAL 4 HOUR));

INSERT INTO `events`
(`org_id`, `created_by`, `title`, `description`, `type`, `starts_at`, `ends_at`, `location`, `meeting_link`, `created_at`) VALUES
(1, 1, 'IT Society General Assembly', 'Meet the officers and plan the semester projects.', 'meeting',
 DATE_ADD(CURDATE(), INTERVAL 2 DAY) + INTERVAL 15 HOUR, DATE_ADD(CURDATE(), INTERVAL 2 DAY) + INTERVAL 17 HOUR,
 'Room 204', NULL, NOW()),
(1, 3, 'Campus Hackathon', 'Two-day build sprint with mentoring sessions.', 'event',
 DATE_ADD(CURDATE(), INTERVAL 9 DAY) + INTERVAL 8 HOUR, DATE_ADD(CURDATE(), INTERVAL 10 DAY) + INTERVAL 18 HOUR,
 'Innovation Lab', 'https://meet.example.com/hackathon', NOW()),
(2, 2, 'Debate Workshop', 'Rebuttals and cross-examination practice.', 'event',
 DATE_ADD(CURDATE(), INTERVAL 4 DAY) + INTERVAL 9 HOUR, DATE_ADD(CURDATE(), INTERVAL 4 DAY) + INTERVAL 12 HOUR,
 'Library discussion room', NULL, NOW()),
(2, 2, 'Club officers sync', 'Monthly planning call for the officers.', 'meeting',
 DATE_ADD(CURDATE(), INTERVAL 14 DAY) + INTERVAL 19 HOUR, DATE_ADD(CURDATE(), INTERVAL 14 DAY) + INTERVAL 20 HOUR,
 NULL, 'https://meet.example.com/debate-sync', NOW());

INSERT INTO `activities` (`org_id`, `user_id`, `action`, `created_at`) VALUES
(1, 1, 'created the organization "IT Society"', DATE_SUB(NOW(), INTERVAL 8 DAY)),
(1, 2, 'joined the organization', DATE_SUB(NOW(), INTERVAL 7 DAY)),
(1, 3, 'joined the organization', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(1, 1, 'posted an announcement: General assembly this Friday', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(1, 3, 'posted an announcement: Hackathon team forming', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(1, 3, 'scheduled an event: Campus Hackathon', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(2, 2, 'created the organization "Debate Club"', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(2, 2, 'posted an announcement: Debate workshop on Saturday', DATE_SUB(NOW(), INTERVAL 6 HOUR));

INSERT INTO `activity_log`
(`event_type`, `username_typed`, `user_id`, `ip_address`, `user_agent`, `details`, `created_at`) VALUES
('REGISTERED', 'AdminUser', 1, '127.0.0.1', 'Seed data', 'account created without email verification (added in final stage)', DATE_SUB(NOW(), INTERVAL 8 DAY)),
('LOGIN_SUCCESS', 'AdminUser', 1, '127.0.0.1', 'Seed data', 'password verified', DATE_SUB(NOW(), INTERVAL 3 DAY)),
('LOGIN_SUCCESS', 'MariaSantos', 2, '127.0.0.1', 'Seed data', 'password verified', DATE_SUB(NOW(), INTERVAL 2 DAY)),
('LOGIN_FAILED', 'MariaSantos', 2, '127.0.0.1', 'Seed data', 'password failure', DATE_SUB(NOW(), INTERVAL 1 DAY)),
('LOGIN_SUCCESS', 'KevinReyes', 3, '127.0.0.1', 'Seed data', 'password verified', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
('CAPTCHA_FAILED', 'KevinReyes', NULL, '127.0.0.1', 'Seed data', 'login CAPTCHA incorrect', DATE_SUB(NOW(), INTERVAL 19 HOUR)),
('LOGIN_SUCCESS', 'AdminUser', 1, '127.0.0.1', 'Seed data', 'password verified', DATE_SUB(NOW(), INTERVAL 5 HOUR));
