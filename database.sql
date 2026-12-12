-- ============================================================
-- CampusConnect - Stage 1 (Prototype)
-- Import:  mysql -u root < database.sql
-- Or open phpMyAdmin and import this file.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `campusconnect_stage1`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;
USE `campusconnect_stage1`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activities`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `organization_members`;
DROP TABLE IF EXISTS `organizations`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(20) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `joined_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member` (`org_id`,`user_id`),
  KEY `idx_member_user` (`user_id`),
  CONSTRAINT `fk_member_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `announcements` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `author_id` int NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ann_org_time` (`org_id`,`created_at`),
  CONSTRAINT `fk_ann_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `events` (
  `id` int NOT NULL AUTO_INCREMENT,
  `org_id` int NOT NULL,
  `created_by` int NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('event','meeting') NOT NULL DEFAULT 'event',
  `starts_at` datetime NOT NULL,
  `location` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_org_time` (`org_id`,`starts_at`),
  CONSTRAINT `fk_event_org` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

-- ------------------------------------------------------------
-- Demo data. Password for both accounts: Campus123!
-- ------------------------------------------------------------
INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `created_at`) VALUES
(1, 'AdminUser', 'admin@campusconnect.test', '$2y$10$CHc6UJR88CgAkGb0YqgT1eMKMQS3kMA7HfYyYk0t2lF1A57k0nsmW', NOW()),
(2, 'MariaSantos', 'maria@campusconnect.test', '$2y$10$CHc6UJR88CgAkGb0YqgT1eMKMQS3kMA7HfYyYk0t2lF1A57k0nsmW', NOW());

INSERT INTO `organizations` (`id`, `name`, `description`, `code`, `owner_id`, `created_at`) VALUES
(1, 'IT Society', 'The student organization for Information Technology majors.', 'IT2026', 1, NOW());

INSERT INTO `organization_members` (`org_id`, `user_id`, `role`, `joined_at`) VALUES
(1, 1, 'owner', NOW()),
(1, 2, 'member', NOW());

INSERT INTO `announcements` (`org_id`, `author_id`, `title`, `body`, `created_at`) VALUES
(1, 1, 'General assembly on Friday', 'Our first general assembly is this Friday at 3:00 PM in Room 204. Attendance will be checked.', NOW());

INSERT INTO `events` (`org_id`, `created_by`, `title`, `description`, `type`, `starts_at`, `location`, `created_at`) VALUES
(1, 1, 'IT Society General Assembly', 'Meet the officers and plan the semester projects.', 'meeting', DATE_ADD(NOW(), INTERVAL 3 DAY), 'Room 204', NOW());

INSERT INTO `activities` (`org_id`, `user_id`, `action`, `created_at`) VALUES
(1, 1, 'created the organization "IT Society"', NOW()),
(1, 1, 'posted an announcement: General assembly on Friday', NOW());
