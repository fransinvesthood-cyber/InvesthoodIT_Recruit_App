-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 02, 2026 at 07:09 AM
-- Server version: 10.4.24-MariaDB
-- PHP Version: 8.1.6

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `investhood_platform`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_notifications`
--

CREATE TABLE `admin_notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `category` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_id` int(10) UNSIGNED DEFAULT NULL,
  `dedupe_key` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_notifications`
--

INSERT INTO `admin_notifications` (`id`, `category`, `priority`, `title`, `message`, `module`, `record_id`, `dedupe_key`, `created_at`) VALUES
(1, 'programme', 'action', 'Deadline approaching: Software Developer Intern', 'Applications for \"Software Developer Intern\" close on 30 Oct 2026.', 'opportunity', 3, 'opp_deadline_3', '2026-10-28 09:28:55');

-- --------------------------------------------------------

--
-- Table structure for table `admin_notification_state`
--

CREATE TABLE `admin_notification_state` (
  `notification_id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `applications`
--

CREATE TABLE `applications` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_reference` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `status` enum('draft','submitted','under_review','shortlisted','assessment','interview_scheduled','interview_required','interview_completed','selected','waitlisted','offer_sent','offer_accepted','offer_declined','rejected','withdrawn','on_hold') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `submitted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `applications`
--

INSERT INTO `applications` (`id`, `application_reference`, `candidate_id`, `opportunity_id`, `status`, `created_at`, `updated_at`, `submitted_at`) VALUES
(1, 'APP-2026-513C8C', 9, 3, 'offer_accepted', '2026-08-19 10:35:03', '2026-09-20 11:34:12', '2026-09-01 14:12:45'),
(2, 'APP-2026-000002', 9, 2, 'shortlisted', '2026-09-03 19:37:53', '2026-09-17 11:26:30', '2026-09-03 21:45:27'),
(3, 'APP-2026-000003', 10, 3, 'submitted', '2026-09-03 20:35:55', '2026-09-06 17:49:55', '2026-09-06 19:49:55'),
(4, 'APP-2026-000004', 10, 2, 'submitted', '2026-09-03 20:36:24', '2026-09-06 17:46:54', '2026-09-06 19:46:54'),
(5, 'APP-2026-000005', 11, 3, 'submitted', '2026-09-07 22:35:33', '2026-09-08 08:55:34', '2026-09-08 10:55:34'),
(6, 'APP-2026-000006', 11, 1, 'draft', '2026-09-08 09:54:09', '2026-09-08 10:03:52', NULL),
(7, 'APP-2026-000007', 12, 3, 'draft', '2026-10-30 09:51:13', '2026-10-30 10:16:53', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `application_documents`
--

CREATE TABLE `application_documents` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `document_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `file_checksum` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_reused` tinyint(1) NOT NULL DEFAULT 0,
  `source_document_id` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `application_documents`
--

INSERT INTO `application_documents` (`id`, `application_id`, `document_type`, `original_filename`, `stored_filename`, `mime_type`, `file_size`, `file_checksum`, `is_reused`, `source_document_id`, `uploaded_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'CV', 'Hlobisile_Mathebula_CV.pdf', '16e385092df39094f62fe5e8fb0a4e5a.pdf', 'application/pdf', 146033, '96e6916c4ae17d9061e7abc175e5b744c6259040c7fb67893e027bf6452f2607', 1, 5, '2026-09-01 10:04:29', '2026-09-01 10:04:29', '2026-09-01 10:04:29'),
(9, 1, 'ACADEMIC_RECORD', 'Matric Statement _Hlobisile Mathebula_.pdf', 'e7eaabd40fb7558905eee44373e1b187.pdf', 'application/pdf', 974116, '4469c28fdb08fba817084189c64a05ac69dd4d07dbff8d0f833705d870d8ae7b', 0, NULL, '2026-09-01 11:20:27', '2026-09-01 11:20:27', '2026-09-01 11:20:27'),
(10, 1, 'RECOMMENDATION_LETTER_WIL_LETTER_', 'WIL Letter.pdf', '66de394eb7a322f6e22986acceca81e8.pdf', 'application/pdf', 245760, '6cf7470cf8231464bb160f61bf7e94a2e73a146e7dbd9a3a122e44a4a2836631', 0, NULL, '2026-09-01 11:21:46', '2026-09-01 11:21:46', '2026-09-01 11:21:46'),
(11, 2, 'CV', 'Hlobisile_Mathebula_CV.pdf', '16e385092df39094f62fe5e8fb0a4e5a.pdf', 'application/pdf', 146033, '96e6916c4ae17d9061e7abc175e5b744c6259040c7fb67893e027bf6452f2607', 1, 5, '2026-09-03 19:41:39', '2026-09-03 19:41:39', '2026-09-03 19:41:39'),
(12, 2, 'QUALIFICATION', 'Qualifications.pdf', '93f6d8f0e106c80fea9fd35c5657b55f.pdf', 'application/pdf', 4667035, 'b5455d8b30fe7d0dae8792402e2a8a7f7f489995392e8739bc48fdeb5eefa05c', 0, NULL, '2026-09-03 19:42:58', '2026-09-03 19:42:58', '2026-09-03 19:42:58'),
(13, 2, 'ID', 'Learner_s Licence - Delani Sibande.pdf', 'cd2e22a15f9a98e8eb4c789b5b42e249.pdf', 'application/pdf', 4708210, 'c91a2cdead914168ef689260a461519348b26b5be8b41f97b99604221acf9674', 0, NULL, '2026-09-03 19:43:35', '2026-09-03 19:43:35', '2026-09-03 19:43:35'),
(18, 4, 'CV', 'Delani Sibande CV.pdf', '2ebc83ebdc10839d0dfc19e0bfe0dea8.pdf', 'application/pdf', 281431, '8485e377cd65b3e274d3945f3172ccafd749d7826af19c31d3df309cfc2fa8b8', 0, NULL, '2026-09-06 17:44:09', '2026-09-06 17:44:09', '2026-09-06 17:44:09'),
(19, 4, 'QUALIFICATION', 'Learner_certificate.pdf', '84317a4f8227e822aaa891b3947e07f5.pdf', 'application/pdf', 144398, '36aa2e8caabce91f0d94518e701193cd7e8d4b8b179af8be40364ac854b9d4bd', 0, NULL, '2026-09-06 17:45:33', '2026-09-06 17:45:33', '2026-09-06 17:45:33'),
(20, 4, 'ID', 'Linux.pdf', 'b0ff22c04e572f7e341f2fdcd100abdb.pdf', 'application/pdf', 469138, 'c07efa819e9edc77c2bc8c6340887e8bd8b070f55e918686195a7fe3af2c52fd', 0, NULL, '2026-09-06 17:46:09', '2026-09-06 17:46:09', '2026-09-06 17:46:09'),
(21, 3, 'ACADEMIC_RECORD', 'Learner_certificate.pdf', '9c16a5d708aa49c2d70ddea7bd6db41d.pdf', 'application/pdf', 144398, '36aa2e8caabce91f0d94518e701193cd7e8d4b8b179af8be40364ac854b9d4bd', 0, NULL, '2026-09-06 17:48:35', '2026-09-06 17:48:35', '2026-09-06 17:48:35'),
(22, 3, 'RECOMMENDATION_LETTER_WIL_LETTER_', 'WIL Letter.pdf', '6022d91d2113f4a03f6c4b926e0009fc.pdf', 'application/pdf', 245760, '6cf7470cf8231464bb160f61bf7e94a2e73a146e7dbd9a3a122e44a4a2836631', 0, NULL, '2026-09-06 17:48:54', '2026-09-06 17:48:54', '2026-09-06 17:48:54'),
(23, 3, 'CV', 'Delani Sibande CV.pdf', '834433f9131a44c887988d788e1d245f.pdf', 'application/pdf', 281480, '0df8573bbca7c0df360509f7bcf0d318773de7a9e99003623fa09d728a387d89', 0, NULL, '2026-09-06 17:49:16', '2026-09-06 17:49:16', '2026-09-06 17:49:16'),
(24, 5, 'CV', 'Bafana Mangena CV.pdf', '1d4459edb5d014b118fd2c45ff86cb27.pdf', 'application/pdf', 153176, '39303ec468fe1248dcc898cd57e4d4e1f6a2b4a4f909b1de7972e4b5aa23523a', 1, 6, '2026-09-08 07:26:07', '2026-09-08 07:26:07', '2026-09-08 07:26:07'),
(25, 5, 'ACADEMIC_RECORD', 'Bafana Mangena CV.pdf', 'a2ffa66a6cbfa5c283c85865ba6b586c.pdf', 'application/pdf', 153176, '39303ec468fe1248dcc898cd57e4d4e1f6a2b4a4f909b1de7972e4b5aa23523a', 0, NULL, '2026-09-08 08:54:41', '2026-09-08 08:54:41', '2026-09-08 08:54:41'),
(26, 5, 'RECOMMENDATION_LETTER_WIL_LETTER_', 'Bafana Mangena CV.pdf', '3bc933f2f915e1b6f39f007dd6f0a7d8.pdf', 'application/pdf', 153176, '39303ec468fe1248dcc898cd57e4d4e1f6a2b4a4f909b1de7972e4b5aa23523a', 0, NULL, '2026-09-08 08:54:50', '2026-09-08 08:54:50', '2026-09-08 08:54:50'),
(27, 7, 'RECOMMENDATION_LETTER_WIL_LETTER_', 'Fridah Masilela CV.pdf', '37162254be60bdd4d893261ed28ea57f.pdf', 'application/pdf', 176758, 'd54cd8ecf6523f3351121896ee1ae2d7de20e1b2b8a28b6b1dc7b04af425dc5d', 0, NULL, '2026-10-30 10:16:43', '2026-10-30 10:16:43', '2026-10-30 10:16:43'),
(28, 7, 'ACADEMIC_RECORD', 'Fridah Masilela CV.pdf', '721ba05ffd6e6c581007aefeaad8d749.pdf', 'application/pdf', 176758, 'd54cd8ecf6523f3351121896ee1ae2d7de20e1b2b8a28b6b1dc7b04af425dc5d', 0, NULL, '2026-10-30 10:16:45', '2026-10-30 10:16:45', '2026-10-30 10:16:45'),
(29, 7, 'CV', 'Fridah Masilela CV.pdf', '9c02d8c1f0e8e1e2c64cc6558be7be7d.pdf', 'application/pdf', 176758, 'd54cd8ecf6523f3351121896ee1ae2d7de20e1b2b8a28b6b1dc7b04af425dc5d', 0, NULL, '2026-10-30 10:16:52', '2026-10-30 10:16:52', '2026-10-30 10:16:52');

-- --------------------------------------------------------

--
-- Table structure for table `application_responses`
--

CREATE TABLE `application_responses` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `response` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `application_status_history`
--

CREATE TABLE `application_status_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `previous_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` int(10) UNSIGNED DEFAULT NULL,
  `change_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `application_status_history`
--

INSERT INTO `application_status_history` (`id`, `application_id`, `previous_status`, `new_status`, `changed_by`, `change_reason`, `created_at`) VALUES
(7, 1, 'selected', 'offer_sent', 1, 'Offer Issued', '2026-09-20 11:06:04'),
(8, 1, 'offer_sent', 'offer_accepted', 1, 'Offer Accepted', '2026-09-20 11:34:12');

-- --------------------------------------------------------

--
-- Table structure for table `assessment_attempts`
--

CREATE TABLE `assessment_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `participant_id` int(11) NOT NULL,
  `outcome_id` int(10) UNSIGNED NOT NULL,
  `attempt_number` int(11) NOT NULL DEFAULT 1,
  `assessor_id` int(11) NOT NULL,
  `moderator_id` int(11) DEFAULT NULL,
  `status` enum('draft','submitted','in_review','assessed','awaiting_moderation','moderated','final_approved','resubmission_required') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'submitted',
  `assessor_result` enum('competent','not_yet_competent') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `moderation_status` enum('not_required','pending','approved','changes_requested','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `moderator_result` enum('approved','changes_requested','rejected') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `assessed_at` datetime DEFAULT NULL,
  `moderated_at` datetime DEFAULT NULL,
  `final_approved_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assessment_criteria`
--

CREATE TABLE `assessment_criteria` (
  `id` int(10) UNSIGNED NOT NULL,
  `outcome_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(50) NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `assessment_decisions`
--

CREATE TABLE `assessment_decisions` (
  `id` int(10) UNSIGNED NOT NULL,
  `attempt_id` int(10) UNSIGNED NOT NULL,
  `criterion_id` int(10) UNSIGNED NOT NULL,
  `result` enum('competent','not_yet_competent') NOT NULL,
  `feedback` text NOT NULL,
  `evidence_id` int(10) UNSIGNED DEFAULT NULL,
  `assessor_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `assessment_evidence`
--

CREATE TABLE `assessment_evidence` (
  `id` int(10) UNSIGNED NOT NULL,
  `attempt_id` int(10) UNSIGNED NOT NULL,
  `evidence_type` varchar(60) NOT NULL DEFAULT 'document',
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `assessment_outcomes`
--

CREATE TABLE `assessment_outcomes` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(50) NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `assessor_activity_log`
--

CREATE TABLE `assessor_activity_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `assessor_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `action` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_id` int(10) UNSIGNED DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `user_id`, `action`, `record_type`, `record_id`, `reason`, `ip_address`, `created_at`) VALUES
(1, 9, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-08-06 13:01:51'),
(2, 9, 'qualification_added', 'qualification', 1, 'Qualification added', '::1', '2026-08-06 13:05:54'),
(3, 9, 'qualification_added', 'qualification', 2, 'Qualification added', '::1', '2026-08-06 13:07:14'),
(4, 9, 'qualification_updated', 'qualification', 1, 'Qualification updated', '::1', '2026-08-06 13:14:24'),
(5, 9, 'qualification_added', 'qualification', 3, 'Qualification added', '::1', '2026-08-06 13:14:53'),
(6, 9, 'qualification_removed', 'qualification', 3, 'Qualification removed', '::1', '2026-08-06 13:15:20'),
(7, 9, 'experience_added', 'work_experience', 1, 'Work experience added', '::1', '2026-08-06 13:19:13'),
(8, 9, 'experience_updated', 'work_experience', 1, 'Work experience updated', '::1', '2026-08-06 13:19:38'),
(9, 9, 'experience_updated', 'work_experience', 1, 'Work experience updated', '::1', '2026-08-06 13:20:04'),
(10, 9, 'document_uploaded', 'document', 1, 'Document uploaded: Hlobisile_Mathebula_CV.pdf', '::1', '2026-08-06 13:23:00'),
(11, 9, 'document_uploaded', 'document', 2, 'Document uploaded: ID Copy.pdf', '::1', '2026-08-06 13:24:50'),
(12, 9, 'document_uploaded', 'document', 3, 'Document uploaded: Matric Statement _Hlobisile Mathebula_.pdf', '::1', '2026-08-06 13:26:05'),
(13, 9, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-08-06 13:28:04'),
(14, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-06 13:46:49'),
(15, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-06 13:47:28'),
(16, 9, 'skill_added', 'skill', 1, 'Skill added: PHP', '::1', '2026-08-06 13:50:30'),
(17, 9, 'skill_added', 'skill', 4, 'Skill added: Python', '::1', '2026-08-06 13:50:50'),
(18, 9, 'skill_added', 'skill', 38, 'Skill added: Communication', '::1', '2026-08-06 13:51:08'),
(19, 9, 'skill_added', 'skill', 40, 'Skill added: Problem Solving', '::1', '2026-08-06 13:51:17'),
(20, 9, 'skill_added', 'skill', 39, 'Skill added: Teamwork', '::1', '2026-08-06 13:51:27'),
(21, 9, 'skill_added', 'skill', 10, 'Skill added: React', '::1', '2026-08-06 13:52:09'),
(22, 9, 'skill_added', 'skill', 15, 'Skill added: SQL', '::1', '2026-08-06 13:52:18'),
(23, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-06 13:53:34'),
(24, 9, 'document_deleted', 'document', 3, 'Document deleted: Matric Statement _Hlobisile Mathebula_.pdf', '::1', '2026-08-06 13:54:35'),
(25, 9, 'skill_removed', 'skill', 1, 'Skill removed: PHP', '::1', '2026-08-06 14:14:58'),
(26, 9, 'skill_removed', 'skill', 4, 'Skill removed: Python', '::1', '2026-08-06 14:15:02'),
(27, 9, 'skill_removed', 'skill', 10, 'Skill removed: React', '::1', '2026-08-06 14:15:19'),
(28, 9, 'skill_added', 'skill', 10, 'Skill added: React', '::1', '2026-08-06 14:15:40'),
(29, 9, 'skill_added', 'skill', 1, 'Skill added: PHP', '::1', '2026-08-06 14:15:57'),
(30, 9, 'skill_added', 'skill', 4, 'Skill added: Python', '::1', '2026-08-06 14:16:31'),
(31, 9, 'skill_removed', 'skill', 38, 'Skill removed: Communication', '::1', '2026-08-06 14:16:38'),
(32, 9, 'skill_removed', 'skill', 40, 'Skill removed: Problem Solving', '::1', '2026-08-06 14:16:42'),
(33, 9, 'skill_added', 'skill', 40, 'Skill added: Problem Solving', '::1', '2026-08-06 14:16:57'),
(34, 9, 'skill_added', 'skill', 38, 'Skill added: Communication', '::1', '2026-08-06 14:17:13'),
(35, 9, 'skill_added', 'skill', 47, 'Skill added: Attention to Detail', '::1', '2026-08-06 14:17:46'),
(36, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-06 17:03:34'),
(37, 9, 'certification_added', 'certification', 1, 'Certification added', '::1', '2026-08-07 09:18:04'),
(38, 9, 'document_uploaded', 'document', 4, 'Document uploaded: IT Diploma - Delani Sibande.pdf', '::1', '2026-08-07 09:41:03'),
(39, 9, 'document_deleted', 'document', 4, 'Document deleted: IT Diploma - Delani Sibande.pdf', '::1', '2026-08-07 09:41:33'),
(40, 9, 'certification_updated', 'certification', 1, 'Certification updated', '::1', '2026-08-07 09:42:49'),
(41, 9, 'certification_updated', 'certification', 1, 'Certification updated', '::1', '2026-08-07 09:43:49'),
(42, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: programme_administration', '::1', '2026-08-07 09:59:00'),
(43, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-08-07 09:59:03'),
(44, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: future_opportunities', '::1', '2026-08-07 09:59:05'),
(45, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: programme_administration', '::1', '2026-08-07 09:59:05'),
(46, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: programme_administration', '::1', '2026-08-07 09:59:23'),
(47, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-08-07 09:59:29'),
(48, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: client_submission', '::1', '2026-08-07 09:59:47'),
(49, 9, 'profile_picture_removed', 'candidate_profile', NULL, 'Profile picture removed', '::1', '2026-08-07 10:12:22'),
(50, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: programme_administration', '::1', '2026-08-07 10:13:20'),
(51, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: future_opportunities', '::1', '2026-08-07 10:13:26'),
(52, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: client_submission', '::1', '2026-08-07 10:13:28'),
(53, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: client_submission', '::1', '2026-08-07 10:13:32'),
(54, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-08-07 10:13:37'),
(55, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: programme_administration', '::1', '2026-08-07 10:13:38'),
(56, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: talent_pool', '::1', '2026-08-07 10:27:27'),
(57, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: talent_pool', '::1', '2026-08-07 10:27:31'),
(58, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: client_submission', '::1', '2026-08-07 10:27:39'),
(59, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: future_opportunities', '::1', '2026-08-07 10:27:41'),
(60, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: programme_administration', '::1', '2026-08-07 10:27:42'),
(61, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: programme_administration', '::1', '2026-08-07 10:28:40'),
(62, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-08-07 10:28:45'),
(63, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: client_submission', '::1', '2026-08-07 10:28:47'),
(64, 9, 'qualification_updated', 'qualification', 2, 'Qualification updated', '::1', '2026-08-07 10:29:29'),
(65, 9, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-08-07 10:31:23'),
(66, 9, 'qualification_updated', 'qualification', 1, 'Qualification updated', '::1', '2026-08-07 10:32:56'),
(67, 9, 'profile_picture_removed', 'candidate_profile', NULL, 'Profile picture removed', '::1', '2026-08-07 10:33:39'),
(68, 9, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-08-07 10:38:13'),
(69, 9, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-08-07 10:38:54'),
(70, 9, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-08-07 10:42:04'),
(71, 9, 'document_uploaded', 'document', 5, 'Document uploaded: Delani Sibande CV.pdf', '::1', '2026-08-07 10:44:05'),
(72, 9, 'document_replaced', 'document', 5, 'Document replaced: Hlobisile_Mathebula_CV.pdf', '::1', '2026-08-07 10:44:55'),
(73, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-07 11:21:24'),
(74, 9, 'profile_picture_removed', 'candidate_profile', NULL, 'Profile picture removed', '::1', '2026-08-08 12:04:28'),
(75, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:08:27'),
(76, 9, 'email_changed', 'user', 9, 'Email address changed; verification reset.', '::1', '2026-08-08 12:08:27'),
(77, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:08:37'),
(78, 9, 'email_changed', 'user', 9, 'Email address changed; verification reset.', '::1', '2026-08-08 12:08:37'),
(79, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:08:53'),
(80, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:09:09'),
(81, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:09:21'),
(82, 9, 'account_updated', 'user', 9, 'Account information updated via settings.', '::1', '2026-08-08 12:09:31'),
(83, 9, 'verification_email_sent', 'user', 9, 'Verification email resent from settings.', '::1', '2026-08-08 12:10:08'),
(84, 9, 'password_changed', 'user', 9, 'Password changed from settings.', '::1', '2026-08-08 12:14:11'),
(85, 9, 'notification_preferences_updated', 'user', 9, 'Notification preferences saved.', '::1', '2026-08-08 12:15:26'),
(86, 9, 'notification_preferences_updated', 'user', 9, 'Notification preferences saved.', '::1', '2026-08-08 12:15:52'),
(87, 9, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: future_opportunities', '::1', '2026-08-08 12:16:24'),
(88, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-08-08 12:16:25'),
(89, 9, 'sessions_revoked', 'user', 9, 'Logged out other sessions.', '::1', '2026-08-08 12:18:55'),
(90, 1, 'Programme Created', 'programme', 1, 'Programme created', '::1', '2026-08-08 15:16:08'),
(91, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-08 15:26:07'),
(92, 1, 'Programme Created', 'programme', 2, 'Programme created', '::1', '2026-08-08 15:29:38'),
(93, 1, 'Programme Created', 'programme', 3, 'Programme created', '::1', '2026-08-08 15:35:07'),
(94, 1, 'Programme Updated', 'programme', 3, 'Programme details updated', '::1', '2026-08-08 15:37:34'),
(95, 1, 'Programme Updated', 'programme', 2, 'Programme details updated', '::1', '2026-08-08 15:38:42'),
(96, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-08 15:39:41'),
(97, 1, 'Programme Updated', 'programme', 2, 'Programme details updated', '::1', '2026-08-08 16:40:23'),
(98, 1, 'Cohort Created', 'cohort', 1, 'Cohort created under programme #1', '::1', '2026-08-08 16:49:09'),
(99, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-08 16:49:49'),
(100, 1, 'Programme Updated', 'programme', 2, 'Programme details updated', '::1', '2026-08-08 16:57:58'),
(101, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-08 17:00:50'),
(102, 1, 'Programme Updated', 'programme', 3, 'Programme details updated', '::1', '2026-08-08 17:14:12'),
(103, 1, 'Programme Duplicated', 'programme', 4, 'Duplicated from programme #1', '::1', '2026-08-08 17:14:41'),
(104, 1, 'Programme Archived', 'programme', 1, 'Status changed from active to archived', '::1', '2026-08-08 17:16:35'),
(105, 1, 'Programme Updated', 'programme', 4, 'Programme details updated', '::1', '2026-08-08 17:18:00'),
(106, 1, 'Programme Archived', 'programme', 4, 'Status changed from active to archived', '::1', '2026-08-08 17:18:23'),
(107, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-08 17:19:21'),
(108, 9, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-08-08 17:23:30'),
(109, 1, 'Cohort Created', 'cohort', 3, 'Cohort created under programme #1', '::1', '2026-08-08 17:34:21'),
(110, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: CV', '::1', '2026-08-08 17:46:20'),
(111, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: ID Document', '::1', '2026-08-08 17:46:51'),
(112, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Academic Transcript', '::1', '2026-08-08 17:47:01'),
(113, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Qualification Certificate', '::1', '2026-08-08 17:47:26'),
(114, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Proof of Residence', '::1', '2026-08-08 17:47:37'),
(115, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-08 17:47:47'),
(116, 1, 'Workflow Configuration Updated', 'cohort', 1, 'Cohort workflow stages updated', '::1', '2026-08-08 17:50:14'),
(117, 1, 'Workflow Configuration Updated', 'cohort', 1, 'Cohort workflow stages updated', '::1', '2026-08-08 17:59:04'),
(118, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-08 18:23:09'),
(119, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Qualification Certificate', '::1', '2026-08-08 18:23:38'),
(120, 1, 'Workflow Configuration Updated', 'cohort', 1, 'Cohort workflow stages updated', '::1', '2026-08-08 18:25:23'),
(121, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 11:15:44'),
(122, 1, 'Eligibility Updated', 'cohort', 1, 'Eligibility requirements updated', '::1', '2026-08-09 11:25:05'),
(123, 1, 'Eligibility Updated', 'cohort', 1, 'Eligibility requirements updated', '::1', '2026-08-09 11:27:32'),
(124, 1, 'Eligibility Updated', 'cohort', 1, 'Eligibility requirements updated', '::1', '2026-08-09 11:28:50'),
(125, 1, 'Cohort Skills Updated', 'cohort', 1, 'Cohort skills configuration updated', '::1', '2026-08-09 11:39:07'),
(126, 1, 'Eligibility Updated', 'cohort', 1, 'Eligibility requirements updated', '::1', '2026-08-09 11:44:13'),
(127, 1, 'Cohort Skills Updated', 'cohort', 1, 'Cohort skills configuration updated', '::1', '2026-08-09 11:44:51'),
(128, 1, 'Cohort Skills Updated', 'cohort', 1, 'Cohort skills configuration updated', '::1', '2026-08-09 11:56:26'),
(129, 1, 'Eligibility Updated', 'cohort', 1, 'Eligibility requirements updated', '::1', '2026-08-09 12:02:07'),
(130, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 12:09:14'),
(131, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 12:29:02'),
(132, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 12:39:06'),
(133, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 12:40:50'),
(134, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Other supporting document', '::1', '2026-08-09 12:41:40'),
(135, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-09 12:41:53'),
(136, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-09 12:50:14'),
(137, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Proof of Residence', '::1', '2026-08-09 12:50:42'),
(138, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-09 12:53:43'),
(139, 1, 'Evidence Requirement Added', 'cohort', 1, 'Added required document: Qualification Certificate', '::1', '2026-08-09 12:54:16'),
(140, 1, 'Evidence Requirement Removed', 'cohort', 1, 'Removed required document', '::1', '2026-08-09 12:54:25'),
(141, 1, 'Programme Skills Updated', 'programme', 1, 'Programme skills configuration updated', '::1', '2026-08-09 13:10:36'),
(142, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-09 13:14:42'),
(143, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 13:33:37'),
(144, 1, 'Programme Updated', 'programme', 4, 'Programme details updated', '::1', '2026-08-09 13:35:18'),
(145, 1, 'Opportunity Created', 'opportunity', 1, 'Opportunity created', '::1', '2026-08-09 15:39:51'),
(146, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-08-09 15:40:59'),
(147, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-08-09 15:43:19'),
(148, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-08-09 15:45:04'),
(149, 1, 'Opportunity Created', 'opportunity', 2, 'Opportunity created', '::1', '2026-08-09 16:11:30'),
(150, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-09 16:12:31'),
(151, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-09 16:13:07'),
(152, 1, 'Programme Updated', 'programme', 2, 'Programme details updated', '::1', '2026-08-09 16:14:02'),
(153, 1, 'Cohort Created', 'cohort', 4, 'Cohort created under programme #2', '::1', '2026-08-09 16:18:54'),
(154, 1, 'Eligibility Updated', 'cohort', 4, 'Eligibility requirements updated', '::1', '2026-08-09 16:21:22'),
(155, 1, 'Eligibility Updated', 'programme', 2, 'Programme eligibility requirements updated', '::1', '2026-08-09 16:23:33'),
(156, 1, 'Cohort Updated', 'cohort', 4, 'Cohort details updated', '::1', '2026-08-09 16:37:04'),
(157, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-09 19:13:26'),
(158, 1, 'Cohort Created', 'cohort', 5, 'Cohort created under programme #1', '::1', '2026-08-09 19:17:14'),
(159, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-09 19:18:47'),
(160, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-09 19:19:44'),
(161, 1, 'Cohort Updated', 'cohort', 5, 'Cohort details updated', '::1', '2026-08-09 19:20:42'),
(162, 1, 'Cohort Updated', 'cohort', 4, 'Cohort details updated', '::1', '2026-08-09 19:24:09'),
(163, 1, 'Cohort Updated', 'cohort', 4, 'Cohort details updated', '::1', '2026-08-09 19:26:01'),
(164, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-09 19:27:03'),
(165, 1, 'Eligibility Updated', 'cohort', 5, 'Eligibility requirements updated', '::1', '2026-08-09 19:29:32'),
(166, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-09 19:29:52'),
(167, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-09 19:39:36'),
(168, 1, 'Cohort Updated', 'cohort', 4, 'Cohort details updated', '::1', '2026-08-09 19:41:12'),
(169, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-08-09 19:42:37'),
(170, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-09 19:45:32'),
(171, 1, 'Cohort Created', 'cohort', 6, 'Cohort created under programme #3', '::1', '2026-08-09 20:00:07'),
(172, 1, 'Opportunity Created', 'opportunity', 3, 'Opportunity created', '::1', '2026-08-09 20:21:41'),
(173, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-09 20:23:01'),
(174, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-09 20:25:06'),
(175, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-09 20:27:16'),
(176, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-12 06:55:17'),
(177, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-12 06:58:48'),
(178, 1, 'Programme Skills Updated', 'programme', 1, 'Programme skills configuration updated', '::1', '2026-08-12 06:59:55'),
(179, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-12 07:07:32'),
(180, 1, 'Cohort Updated', 'cohort', 1, 'Cohort details updated', '::1', '2026-08-12 07:15:57'),
(181, 1, 'Evidence Requirement Added', 'cohort', 5, 'Added required document: CV', '::1', '2026-08-12 07:20:54'),
(182, 1, 'Evidence Requirement Added', 'cohort', 5, 'Added required document: ID Document', '::1', '2026-08-12 07:21:21'),
(183, 1, 'Evidence Requirement Removed', 'cohort', 5, 'Removed required document', '::1', '2026-08-12 07:21:30'),
(184, 1, 'Evidence Requirement Removed', 'cohort', 5, 'Removed required document', '::1', '2026-08-12 07:21:38'),
(185, 1, 'Workflow Configuration Updated', 'cohort', 5, 'Cohort workflow stages updated', '::1', '2026-08-12 07:22:32'),
(186, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-08-13 13:04:07'),
(187, 9, 'profile_picture_removed', 'candidate_profile', NULL, 'Profile picture removed', '::1', '2026-08-13 13:37:20'),
(188, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-17 07:29:57'),
(189, 1, 'Programme Skills Updated', 'programme', 1, 'Programme skills configuration updated', '::1', '2026-08-17 07:30:41'),
(190, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-08-17 07:36:32'),
(191, 1, 'Programme Skills Updated', 'programme', 1, 'Programme skills configuration updated', '::1', '2026-08-17 07:56:45'),
(192, 1, 'Eligibility Updated', 'programme', 1, 'Programme eligibility requirements updated', '::1', '2026-08-17 08:17:21'),
(193, 1, 'Programme Skills Updated', 'programme', 1, 'Programme skills configuration updated', '::1', '2026-08-17 08:18:21'),
(194, 1, 'Evidence Requirement Added', 'cohort', 5, 'Added required document: CV', '::1', '2026-08-17 08:19:14'),
(195, 1, 'Evidence Requirement Added', 'cohort', 5, 'Added required document: ID Document', '::1', '2026-08-17 08:19:31'),
(196, 1, 'Evidence Requirement Added', 'cohort', 5, 'Added required document: Qualification Certificate', '::1', '2026-08-17 08:20:46'),
(197, 1, 'Workflow Configuration Updated', 'cohort', 5, 'Cohort workflow stages updated', '::1', '2026-08-17 08:23:25'),
(198, 9, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-08-19 09:49:41'),
(199, 9, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-08-19 09:50:59'),
(200, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-19 09:52:30'),
(201, 9, 'qualification_removed', 'qualification', 2, 'Qualification removed', '::1', '2026-08-19 09:54:00'),
(202, 9, 'profile_picture_removed', 'candidate_profile', NULL, 'Profile picture removed', '::1', '2026-08-19 23:04:24'),
(203, 9, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-08-19 23:05:44'),
(204, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-08-24 07:43:19'),
(205, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-24 07:49:20'),
(206, 1, 'Opportunity Closed', 'opportunity', 2, 'Opportunity closed', '::1', '2026-08-24 08:00:37'),
(207, 9, 'password_changed', 'user', 9, 'Password changed from settings.', '::1', '2026-08-24 08:30:57'),
(208, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-25 07:51:33'),
(209, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-25 07:55:48'),
(210, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-08-25 09:21:46'),
(211, 1, 'Opportunity Updated', 'opportunity', 3, 'Opportunity details updated', '::1', '2026-09-01 12:00:38'),
(212, 9, 'qualification_updated', 'qualification', 1, 'Qualification updated', '::1', '2026-09-01 12:05:35'),
(213, 9, 'application_submitted', 'application', 1, 'Application submitted with reference APP-2026-513C8C', '::1', '2026-09-01 12:12:45'),
(214, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-09-01 13:03:41'),
(215, 1, 'Programme Updated', 'programme', 1, 'Programme details updated', '::1', '2026-09-01 13:04:48'),
(216, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-09-01 13:05:35'),
(217, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-09-03 19:07:42'),
(218, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-09-03 19:11:44'),
(219, 9, 'qualification_updated', 'qualification', 1, 'Qualification updated', '::1', '2026-09-03 19:40:03'),
(220, 9, 'application_submitted', 'application', 2, 'Application submitted with reference APP-2026-000002', '::1', '2026-09-03 19:45:27'),
(221, 1, 'Opportunity Archived', 'opportunity', 2, 'Opportunity archived', '::1', '2026-09-04 21:57:35'),
(222, 1, 'Opportunity Updated', 'opportunity', 2, 'Opportunity details updated', '::1', '2026-09-04 21:58:45'),
(223, 1, 'Programme Updated', 'programme', 4, 'Programme details updated', '::1', '2026-09-04 22:00:06'),
(224, 1, 'Programme Updated', 'programme', 4, 'Programme details updated', '::1', '2026-09-04 22:01:02'),
(225, 10, 'application_submitted', 'application', 4, 'Application submitted with reference APP-2026-000004', '::1', '2026-09-06 17:46:54'),
(226, 10, 'application_submitted', 'application', 3, 'Application submitted with reference APP-2026-000003', '::1', '2026-09-06 17:49:55'),
(227, 11, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-09-08 07:12:28'),
(228, 11, 'qualification_added', 'qualification', 4, 'Qualification added', '::1', '2026-09-08 07:13:31'),
(229, 11, 'document_uploaded', 'document', 6, 'Document uploaded: Bafana Mangena CV.pdf', '::1', '2026-09-08 07:15:19'),
(230, 11, 'consent_granted', 'consent', NULL, 'Consent granted for: future_opportunities', '::1', '2026-09-08 07:17:16'),
(231, 11, 'consent_withdrawn', 'consent', NULL, 'Consent withdrawn for: future_opportunities', '::1', '2026-09-08 07:17:18'),
(232, 11, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-09-08 07:18:12'),
(233, 11, 'skill_added', 'skill', 38, 'Skill added: Communication', '::1', '2026-09-08 07:19:30'),
(234, 11, 'skill_added', 'skill', 40, 'Skill added: Problem Solving', '::1', '2026-09-08 07:19:49'),
(235, 11, 'skill_added', 'skill', 47, 'Skill added: Attention to Detail', '::1', '2026-09-08 07:22:07'),
(236, 11, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-09-08 07:53:11'),
(237, 11, 'document_uploaded', 'document', 7, 'Document uploaded: Learner_certificate.pdf', '::1', '2026-09-08 07:55:07'),
(238, 11, 'document_deleted', 'document', 7, 'Document deleted: Learner_certificate.pdf', '::1', '2026-09-08 07:55:16'),
(239, 11, 'skill_added', 'skill', 3, 'Skill added: MySQL', '::1', '2026-09-08 08:51:12'),
(240, 11, 'document_uploaded', 'document', 8, 'Document uploaded: Learner_certificate.pdf', '::1', '2026-09-08 08:52:32'),
(241, 11, 'application_submitted', 'application', 5, 'Application submitted with reference APP-2026-000005', '::1', '2026-09-08 08:55:34'),
(242, 9, 'qualification_removed', 'qualification', 1, 'Qualification removed', '::1', '2026-09-08 09:49:15'),
(243, 1, 'Opportunity Updated', 'opportunity', 1, 'Opportunity details updated', '::1', '2026-09-08 09:52:02'),
(244, 11, 'qualification_removed', 'qualification', 4, 'Qualification removed', '::1', '2026-09-08 09:53:38'),
(245, 11, 'qualification_added', 'qualification', 5, 'Qualification added', '::1', '2026-09-08 10:00:53'),
(246, 11, 'qualification_removed', 'qualification', 5, 'Qualification removed', '::1', '2026-09-08 10:03:34'),
(247, 10, 'qualification_added', 'qualification', 6, 'Qualification added', '::1', '2026-09-11 10:02:42'),
(248, 10, 'skill_added', 'skill', 1, 'Skill added: PHP', '::1', '2026-09-11 10:03:01'),
(249, 10, 'skill_added', 'skill', 4, 'Skill added: Python', '::1', '2026-09-11 10:03:13'),
(250, 10, 'skill_added', 'skill', 15, 'Skill added: SQL', '::1', '2026-09-11 10:03:21'),
(251, 10, 'skill_added', 'skill', 10, 'Skill added: React', '::1', '2026-09-11 10:03:29'),
(252, 10, 'skill_added', 'skill', 30, 'Skill added: REST APIs', '::1', '2026-09-11 10:03:51'),
(253, 10, 'skill_added', 'skill', 38, 'Skill added: Communication', '::1', '2026-09-11 10:04:09'),
(254, 10, 'skill_added', 'skill', 47, 'Skill added: Attention to Detail', '::1', '2026-09-11 10:04:24'),
(255, 10, 'skill_added', 'skill', 40, 'Skill added: Problem Solving', '::1', '2026-09-11 10:04:35'),
(256, 10, 'skill_added', 'skill', 43, 'Skill added: Adaptability', '::1', '2026-09-11 10:04:47'),
(257, 10, 'profile_updated', 'candidate_profile', NULL, 'Personal information updated', '::1', '2026-09-11 10:05:56'),
(258, 10, 'profile_updated', 'candidate_profile', NULL, 'Professional information updated', '::1', '2026-09-11 10:06:45'),
(259, 10, 'profile_picture_uploaded', 'candidate_profile', NULL, 'Profile picture uploaded', '::1', '2026-09-11 10:08:19'),
(260, 9, 'consent_granted', 'consent', NULL, 'Consent granted for: talent_pool', '::1', '2026-09-11 10:10:11'),
(261, 10, 'experience_added', 'work_experience', 2, 'Work experience added', '::1', '2026-09-11 10:18:22'),
(262, 10, 'experience_updated', 'work_experience', 2, 'Work experience updated', '::1', '2026-09-11 10:18:43'),
(263, 10, 'experience_updated', 'work_experience', 2, 'Work experience updated', '::1', '2026-09-11 10:19:38'),
(264, 10, 'experience_updated', 'work_experience', 2, 'Work experience updated', '::1', '2026-09-11 10:19:59');

-- --------------------------------------------------------

--
-- Table structure for table `availability_statuses`
--

CREATE TABLE `availability_statuses` (
  `id` int(10) UNSIGNED NOT NULL,
  `slug` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `availability_statuses`
--

INSERT INTO `availability_statuses` (`id`, `slug`, `label`, `description`, `sort_order`, `is_active`, `created_at`) VALUES
(1, 'available_now', 'Available Now', 'Ready to start immediately', 1, 1, '2026-08-04 01:06:12'),
(2, 'available_from_date', 'Available From Date', 'Available to start from a specific date', 2, 1, '2026-08-04 01:06:12'),
(3, 'employed_open', 'Employed / Open', 'Currently employed but open to opportunities', 3, 1, '2026-08-04 01:06:12'),
(4, 'unavailable', 'Unavailable', 'Not currently available for opportunities', 4, 1, '2026-08-04 01:06:12'),
(5, 'do_not_contact', 'Do Not Contact', 'Do not contact for opportunities', 5, 1, '2026-08-04 01:06:12'),
(6, 'unknown_stale', 'Unknown / Stale', 'Availability status is unknown or outdated', 6, 1, '2026-08-04 01:06:12');

-- --------------------------------------------------------

--
-- Table structure for table `candidate_attendance`
--

CREATE TABLE `candidate_attendance` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `session_date` date NOT NULL,
  `session_title` varchar(190) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'present',
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `candidate_learning_assignments`
--

CREATE TABLE `candidate_learning_assignments` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `assigned_by` int(10) UNSIGNED DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  `start_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('assigned','in_progress','completed','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assigned',
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `candidate_learning_assignments`
--

INSERT INTO `candidate_learning_assignments` (`id`, `programme_id`, `candidate_id`, `assigned_by`, `assigned_at`, `start_date`, `due_date`, `status`, `started_at`, `completed_at`, `created_at`, `updated_at`) VALUES
(1, 1, 9, 1, '2026-10-28 11:01:22', NULL, '2026-11-03', 'completed', '2026-10-28 11:07:18', '2026-10-29 12:51:09', '2026-10-28 11:01:22', '2026-10-29 11:51:09');

-- --------------------------------------------------------

--
-- Table structure for table `candidate_lesson_progress`
--

CREATE TABLE `candidate_lesson_progress` (
  `id` int(10) UNSIGNED NOT NULL,
  `assignment_id` int(10) UNSIGNED NOT NULL,
  `lesson_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `completed` tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `candidate_lesson_progress`
--

INSERT INTO `candidate_lesson_progress` (`id`, `assignment_id`, `lesson_id`, `candidate_id`, `completed`, `completed_at`, `updated_at`) VALUES
(1, 1, 1, 9, 1, '2026-10-28 14:14:53', '2026-10-28 14:16:17'),
(10, 1, 2, 9, 1, '2026-10-28 14:34:48', '2026-10-28 14:35:22'),
(11, 1, 3, 9, 1, '2026-10-28 14:34:49', '2026-10-28 14:35:21'),
(63, 1, 4, 9, 1, '2026-10-29 12:51:00', '2026-10-29 12:51:09');

-- --------------------------------------------------------

--
-- Table structure for table `candidate_notifications`
--

CREATE TABLE `candidate_notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `category` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_id` int(10) UNSIGNED DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `dedupe_key` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `candidate_notifications`
--

INSERT INTO `candidate_notifications` (`id`, `user_id`, `category`, `title`, `message`, `module`, `record_id`, `is_read`, `read_at`, `dedupe_key`, `created_at`) VALUES
(1, 9, 'learning', 'New course assigned', '<strong>Web Development Fundamentals</strong> has been assigned to you. The completion deadline is <strong>03 Nov 2026</strong>.', 'learning', 1, 0, NULL, 'assign_1_9', '2026-10-28 11:01:23'),
(2, 9, 'learning', 'Lesson completed', 'One of your lessons in <strong>Web Development Fundamentals</strong> is complete.', 'learning', 1, 0, NULL, 'lesson_complete_1_1', '2026-10-28 13:14:53'),
(5, 9, 'learning', 'Lesson completed', 'One of your lessons in <strong>Web Development Fundamentals</strong> is complete.', 'learning', 1, 0, NULL, 'lesson_complete_1_2', '2026-10-28 13:34:48'),
(6, 9, 'learning', 'Lesson completed', 'One of your lessons in <strong>Web Development Fundamentals</strong> is complete.', 'learning', 1, 0, NULL, 'lesson_complete_1_3', '2026-10-28 13:34:49'),
(58, 9, 'learning', 'Lesson completed', 'One of your lessons in <strong>Web Development Fundamentals</strong> is complete.', 'learning', 1, 0, NULL, 'lesson_complete_1_4', '2026-10-29 11:51:00'),
(60, 11, 'opportunity', 'Application deadline approaching', 'The application window for Software Developer Intern closes on 30 Oct 2026. Make sure your application is complete and submitted before the deadline.', 'application', 5, 0, NULL, 'app_deadline_3_11', '2026-10-30 10:42:52'),
(63, 12, 'opportunity', 'Application deadline approaching', 'The application window for Software Developer Intern closes on 30 Oct 2026. Make sure your application is complete and submitted before the deadline.', 'application', 7, 0, NULL, 'app_deadline_3_12', '2026-10-30 11:27:18');

-- --------------------------------------------------------

--
-- Table structure for table `candidate_profiles`
--

CREATE TABLE `candidate_profiles` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `professional_title` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `professional_summary` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `career_interests` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `employment_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `availability_status_id` int(10) UNSIGNED DEFAULT NULL,
  `availability_date` date DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_picture` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `completion_percent` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `candidate_profiles`
--

INSERT INTO `candidate_profiles` (`id`, `user_id`, `professional_title`, `professional_summary`, `career_interests`, `employment_status`, `availability_status_id`, `availability_date`, `address`, `city`, `profile_picture`, `completion_percent`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 9, 'Software Developer', 'I am a motivated Software Developer holding a Degree in Computer Science, with two years of hands-on experience developing web-based applications, databases, and software solutions. I have a strong understanding of Object-Oriented Programming principles and experience working with HTML, CSS, JavaScript, PHP, and MySQL in Agile development environments. I am passionate about learning new technologies, including Java and cloud platforms, and enjoy building reliable, scalable, and user-friendly software solutions while contributing effectively within collaborative development teams.', 'Back-end development', 'unemployed', 1, NULL, '1056 Madiba DR', 'Bronkhorstspruit', NULL, 78, 1, '2026-08-05 00:22:14', '2026-09-11 10:10:11'),
(2, 10, 'Software Developer', NULL, 'Full-Stack Development', 'recent-graduate', 1, NULL, NULL, 'Pretoria', '7312ac65cbb3ad289608ade541b80e89.jpg', 67, 1, '2026-08-06 14:31:12', '2026-09-11 10:19:59'),
(3, 11, 'Software Developer', NULL, 'Back-end development', 'recent-graduate', 1, NULL, NULL, NULL, NULL, 44, 1, '2026-09-07 22:30:46', '2026-09-08 10:03:34'),
(4, 12, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, '2026-10-30 09:50:11', '2026-10-30 09:50:11');

-- --------------------------------------------------------

--
-- Table structure for table `candidate_saved_opportunities`
--

CREATE TABLE `candidate_saved_opportunities` (
  `id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `candidate_skills`
--

CREATE TABLE `candidate_skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `skill_id` int(10) UNSIGNED NOT NULL,
  `proficiency` enum('beginner','intermediate','advanced','expert') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'intermediate',
  `verification_status` enum('unverified','pending','verified','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `candidate_skills`
--

INSERT INTO `candidate_skills` (`id`, `user_id`, `skill_id`, `proficiency`, `verification_status`, `source`, `verified_at`, `created_at`) VALUES
(5, 9, 39, 'intermediate', 'unverified', 'manual', NULL, '2026-08-06 13:51:27'),
(7, 9, 15, 'intermediate', 'unverified', 'manual', NULL, '2026-08-06 13:52:18'),
(8, 9, 10, 'beginner', 'unverified', 'manual', NULL, '2026-08-06 14:15:40'),
(9, 9, 1, 'advanced', 'unverified', 'manual', NULL, '2026-08-06 14:15:57'),
(10, 9, 4, 'expert', 'unverified', 'manual', NULL, '2026-08-06 14:16:30'),
(11, 9, 40, 'advanced', 'unverified', 'manual', NULL, '2026-08-06 14:16:57'),
(12, 9, 38, 'advanced', 'unverified', 'manual', NULL, '2026-08-06 14:17:13'),
(13, 9, 47, 'intermediate', 'unverified', 'manual', NULL, '2026-08-06 14:17:46'),
(14, 11, 38, 'advanced', 'unverified', 'manual', NULL, '2026-09-08 07:19:30'),
(15, 11, 40, 'intermediate', 'unverified', 'manual', NULL, '2026-09-08 07:19:48'),
(16, 11, 47, 'intermediate', 'unverified', 'manual', NULL, '2026-09-08 07:22:07'),
(17, 11, 3, 'intermediate', 'unverified', 'manual', NULL, '2026-09-08 08:51:12'),
(18, 10, 1, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:03:01'),
(19, 10, 4, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:03:13'),
(20, 10, 15, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:03:21'),
(21, 10, 10, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:03:29'),
(22, 10, 30, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:03:51'),
(23, 10, 38, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:04:09'),
(24, 10, 47, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:04:24'),
(25, 10, 40, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:04:35'),
(26, 10, 43, 'intermediate', 'unverified', 'manual', NULL, '2026-09-11 10:04:47');

-- --------------------------------------------------------

--
-- Table structure for table `certifications`
--

CREATE TABLE `certifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issuing_organisation` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year_obtained` year(4) DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `credential_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verification_status` enum('unverified','pending','verified','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `certifications`
--

INSERT INTO `certifications` (`id`, `user_id`, `name`, `issuing_organisation`, `year_obtained`, `expiry_date`, `credential_id`, `verification_status`, `verified_at`, `created_at`, `updated_at`) VALUES
(1, 9, 'A+', 'CompTIA', 2025, '2027-12-07', 'CompTIA-1234', 'unverified', NULL, '2026-08-07 09:18:04', '2026-08-07 09:43:49');

-- --------------------------------------------------------

--
-- Table structure for table `cohorts`
--

CREATE TABLE `cohorts` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `application_open_date` date DEFAULT NULL,
  `application_close_date` date DEFAULT NULL,
  `max_capacity` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `applications_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `province` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `delivery_mode` enum('on_site','remote','hybrid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'hybrid',
  `status` enum('draft','open','closed','active','completed','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `supervisor_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK to users.id - cohort supervisor (roles.slug = supervisor)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cohorts`
--

INSERT INTO `cohorts` (`id`, `programme_id`, `name`, `description`, `start_date`, `end_date`, `application_open_date`, `application_close_date`, `max_capacity`, `applications_count`, `location`, `province`, `delivery_mode`, `status`, `created_by`, `supervisor_id`, `created_at`, `updated_at`) VALUES
(1, 1, 'Software Development Programme - Pretoria', 'This cohort is designed for aspiring software developers who are looking to strengthen their technical skills through practical, project-based learning. Participants will gain hands-on experience in developing and maintaining web applications while working with technologies such as HTML, CSS, JavaScript, PHP, and MySQL.\r\nThroughout the programme, participants will work on real-world development tasks, practise database management, use Git for version control, and apply software development principles including debugging, testing, problem-solving, and secure coding practices. The cohort also focuses on professional development, teamwork, communication, and preparing participants for successful careers in the technology industry.', '2026-09-07', '2028-08-31', '2026-08-03', '2026-08-14', 15, 0, 'Pretoria', 'gauteng', 'hybrid', 'active', 1, NULL, '2026-08-08 16:49:09', '2026-08-12 07:15:57'),
(2, 4, '2026 Software Development Cohort', 'This cohort is designed for aspiring software developers who are looking to strengthen their technical skills through practical, project-based learning. Participants will gain hands-on experience in developing and maintaining web applications while working with technologies such as HTML, CSS, JavaScript, PHP, and MySQL.\r\nThroughout the programme, participants will work on real-world development tasks, practise database management, use Git for version control, and apply software development principles including debugging, testing, problem-solving, and secure coding practices. The cohort also focuses on professional development, teamwork, communication, and preparing participants for successful careers in the technology industry.', '2026-09-07', '2028-09-29', '2026-08-03', '2026-08-14', 10, 0, 'Pretoria', 'gauteng', 'hybrid', 'draft', 1, NULL, '2026-08-08 17:14:40', '2026-08-08 17:14:40'),
(4, 2, '2026/2027 IT Support & Technical Services Intake', 'This cohort is designed for recent IT graduates and aspiring technology professionals seeking practical workplace experience and professional development. Participants will gain hands-on exposure to areas such as software development, IT support, databases, networking, cybersecurity, and general technical services. Through structured training, mentorship, practical projects, and workplace activities, participants will have the opportunity to apply their academic knowledge in real-world environments while developing technical, problem-solving, communication, and teamwork skills. The programme aims to prepare participants for successful careers in the technology industry by providing practical experience and continuous professional development.', '2026-09-07', '2027-08-31', '2026-08-03', '2026-08-14', 12, 0, 'Pretoria', 'gauteng', 'on_site', 'active', 1, NULL, '2026-08-09 16:18:54', '2026-08-09 19:41:12'),
(5, 1, 'Software Development Programme - Mbombela', 'This cohort is designed for aspiring software developers who are looking to strengthen their technical skills through practical, project-based learning. Participants will gain hands-on experience in developing and maintaining web applications while working with technologies such as HTML, CSS, JavaScript, PHP, and MySQL.\r\n\r\nThroughout the programme, participants will work on real-world development tasks, practise database management, use Git for version control, and apply software development principles including debugging, testing, problem-solving, and secure coding practices. The cohort also focuses on professional development, teamwork, communication, and preparing participants for successful careers in the technology industry.', '2026-09-07', '2028-08-31', '2026-08-03', '2026-08-14', 10, 0, 'Mbombela', 'mpumalanga', 'hybrid', 'active', 1, NULL, '2026-08-09 19:17:13', '2026-08-09 19:20:42'),
(6, 3, '2027 Software Development WIL Programme Intake', '2027 Software Development WIL Programme Intake is designed to provide students with practical, hands-on experience in software development within a professional working environment. The cohort focuses on applying academic knowledge to real-world projects while developing technical, problem-solving, teamwork, and professional skills.', '2027-01-11', '2027-06-30', '2026-08-10', '2026-10-30', 15, 0, 'Pretoria', 'gauteng', 'on_site', 'active', 1, NULL, '2026-08-09 20:00:06', '2026-08-09 20:00:06');

-- --------------------------------------------------------

--
-- Table structure for table `cohort_documents`
--

CREATE TABLE `cohort_documents` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED NOT NULL,
  `document_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `verification_required` tinyint(1) NOT NULL DEFAULT 0,
  `expiry_required` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cohort_documents`
--

INSERT INTO `cohort_documents` (`id`, `cohort_id`, `document_name`, `is_required`, `verification_required`, `expiry_required`, `created_at`) VALUES
(1, 1, 'CV', 1, 0, 0, '2026-08-08 17:46:20'),
(2, 1, 'ID Document', 1, 0, 0, '2026-08-08 17:46:51'),
(3, 1, 'Academic Transcript', 1, 0, 0, '2026-08-08 17:47:01'),
(17, 5, 'CV', 1, 0, 0, '2026-08-17 08:19:14'),
(18, 5, 'ID Document', 1, 0, 0, '2026-08-17 08:19:31'),
(19, 5, 'Qualification Certificate', 1, 0, 0, '2026-08-17 08:20:46');

-- --------------------------------------------------------

--
-- Table structure for table `cohort_eligibility`
--

CREATE TABLE `cohort_eligibility` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED NOT NULL,
  `qualification_level` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qualification_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `field_of_study` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `institution_requirements` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `min_completion_year` year(4) DEFAULT NULL,
  `max_completion_year` year(4) DEFAULT NULL,
  `min_experience` int(10) UNSIGNED DEFAULT NULL,
  `max_experience` int(10) UNSIGNED DEFAULT NULL,
  `province` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_restrictions` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `availability` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `citizenship_residency` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `programme_specific` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cohort_eligibility`
--

INSERT INTO `cohort_eligibility` (`id`, `cohort_id`, `qualification_level`, `qualification_name`, `field_of_study`, `institution_requirements`, `min_completion_year`, `max_completion_year`, `min_experience`, `max_experience`, `province`, `city`, `location_restrictions`, `availability`, `citizenship_residency`, `programme_specific`, `created_at`, `updated_at`) VALUES
(1, 1, 'diploma', 'Diploma Information Technology', 'Information Technology', '', 2000, 2025, 0, 0, 'gauteng', 'Pretoria', 'Relocate at your own cost', 'Currently available', 'South African citizens only', 'Graduated in the last 3 years\r\nAge range: 18 - 35\r\nNever participated in a graduate programme', '2026-08-09 11:25:04', '2026-08-09 12:02:07'),
(2, 4, 'diploma', 'Diploma Information Technology', 'Information Technology', '', NULL, NULL, NULL, NULL, 'gauteng', 'Pretoria', '', 'Currently available', '', '', '2026-08-09 16:21:22', '2026-08-09 16:21:22'),
(3, 5, 'diploma', 'Diploma Information Technology', 'Information Technology', '', 2000, 2025, 0, 0, 'gauteng', 'Pretoria', 'Relocate at your own cost', 'Currently available', 'South African citizens only', '', '2026-08-09 19:17:14', '2026-08-09 19:29:32');

-- --------------------------------------------------------

--
-- Table structure for table `cohort_participants`
--

CREATE TABLE `cohort_participants` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `status` enum('selected','onboarded','active','completed','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'selected',
  `selected_at` datetime DEFAULT NULL,
  `onboarded_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cohort_skills`
--

CREATE TABLE `cohort_skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED NOT NULL,
  `skill_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `skill_category` enum('required_technical','preferred_technical','required_soft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'required_technical',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cohort_skills`
--

INSERT INTO `cohort_skills` (`id`, `cohort_id`, `skill_name`, `skill_category`, `created_at`) VALUES
(15, 2, 'CSS', 'required_technical', '2026-08-08 17:14:41'),
(16, 2, 'HTML', 'required_technical', '2026-08-08 17:14:41'),
(17, 2, 'JavaScript', 'required_technical', '2026-08-08 17:14:41'),
(18, 2, 'PHP', 'required_technical', '2026-08-08 17:14:41'),
(19, 2, 'React JS', 'required_technical', '2026-08-08 17:14:41'),
(20, 2, 'SQL', 'required_technical', '2026-08-08 17:14:41'),
(83, 1, 'HTML/CSS', 'required_technical', '2026-08-09 11:56:26'),
(84, 1, 'JavaScript', 'required_technical', '2026-08-09 11:56:26'),
(85, 1, 'PHP', 'required_technical', '2026-08-09 11:56:26'),
(86, 1, 'SQL', 'required_technical', '2026-08-09 11:56:26'),
(87, 1, 'React JS', 'preferred_technical', '2026-08-09 11:56:26'),
(88, 1, 'Python', 'preferred_technical', '2026-08-09 11:56:26'),
(89, 1, 'SQL', 'preferred_technical', '2026-08-09 11:56:26'),
(90, 1, 'Effective communication', 'required_soft', '2026-08-09 11:56:26'),
(91, 1, 'Problem solving', 'required_soft', '2026-08-09 11:56:26'),
(92, 1, 'Team player', 'required_soft', '2026-08-09 11:56:26'),
(93, 1, 'Eager to learn', 'required_soft', '2026-08-09 11:56:26');

-- --------------------------------------------------------

--
-- Table structure for table `cohort_workflow`
--

CREATE TABLE `cohort_workflow` (
  `id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED NOT NULL,
  `stage` enum('application','eligibility_review','screening','assessment','interview','selection','onboarding','active_participant') COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cohort_workflow`
--

INSERT INTO `cohort_workflow` (`id`, `cohort_id`, `stage`, `is_active`, `sort_order`, `created_at`) VALUES
(1, 1, 'application', 1, 1, '2026-08-08 16:49:09'),
(2, 1, 'eligibility_review', 0, 2, '2026-08-08 16:49:09'),
(3, 1, 'screening', 0, 3, '2026-08-08 16:49:09'),
(4, 1, 'assessment', 0, 4, '2026-08-08 16:49:09'),
(5, 1, 'interview', 1, 5, '2026-08-08 16:49:09'),
(6, 1, 'selection', 1, 6, '2026-08-08 16:49:09'),
(7, 1, 'onboarding', 1, 7, '2026-08-08 16:49:09'),
(8, 1, 'active_participant', 1, 8, '2026-08-08 16:49:09'),
(9, 2, 'application', 1, 1, '2026-08-08 17:14:41'),
(10, 2, 'eligibility_review', 1, 2, '2026-08-08 17:14:41'),
(11, 2, 'screening', 1, 3, '2026-08-08 17:14:41'),
(12, 2, 'assessment', 1, 4, '2026-08-08 17:14:41'),
(13, 2, 'interview', 1, 5, '2026-08-08 17:14:41'),
(14, 2, 'selection', 1, 6, '2026-08-08 17:14:41'),
(15, 2, 'onboarding', 1, 7, '2026-08-08 17:14:41'),
(16, 2, 'active_participant', 1, 8, '2026-08-08 17:14:41'),
(81, 4, 'application', 1, 1, '2026-08-09 16:18:54'),
(82, 4, 'eligibility_review', 1, 2, '2026-08-09 16:18:54'),
(83, 4, 'screening', 1, 3, '2026-08-09 16:18:54'),
(84, 4, 'assessment', 1, 4, '2026-08-09 16:18:54'),
(85, 4, 'interview', 1, 5, '2026-08-09 16:18:54'),
(86, 4, 'selection', 1, 6, '2026-08-09 16:18:54'),
(87, 4, 'onboarding', 1, 7, '2026-08-09 16:18:54'),
(88, 4, 'active_participant', 1, 8, '2026-08-09 16:18:54'),
(89, 5, 'application', 1, 1, '2026-08-09 19:17:14'),
(90, 5, 'eligibility_review', 1, 2, '2026-08-09 19:17:14'),
(91, 5, 'screening', 0, 3, '2026-08-09 19:17:14'),
(92, 5, 'assessment', 0, 4, '2026-08-09 19:17:14'),
(93, 5, 'interview', 1, 5, '2026-08-09 19:17:14'),
(94, 5, 'selection', 1, 6, '2026-08-09 19:17:14'),
(95, 5, 'onboarding', 1, 7, '2026-08-09 19:17:14'),
(96, 5, 'active_participant', 1, 8, '2026-08-09 19:17:14'),
(97, 6, 'application', 1, 1, '2026-08-09 20:00:06'),
(98, 6, 'eligibility_review', 1, 2, '2026-08-09 20:00:06'),
(99, 6, 'screening', 1, 3, '2026-08-09 20:00:06'),
(100, 6, 'assessment', 1, 4, '2026-08-09 20:00:06'),
(101, 6, 'interview', 1, 5, '2026-08-09 20:00:06'),
(102, 6, 'selection', 1, 6, '2026-08-09 20:00:06'),
(103, 6, 'onboarding', 1, 7, '2026-08-09 20:00:06'),
(104, 6, 'active_participant', 1, 8, '2026-08-09 20:00:06');

-- --------------------------------------------------------

--
-- Table structure for table `commercial_capability_packs`
--

CREATE TABLE `commercial_capability_packs` (
  `id` int(10) UNSIGNED NOT NULL,
  `commercial_manager_id` int(11) NOT NULL,
  `saved_search_id` int(10) UNSIGNED NOT NULL,
  `pack_name` varchar(180) NOT NULL,
  `tender_reference` varchar(120) DEFAULT NULL,
  `client_name` varchar(180) DEFAULT NULL,
  `status` enum('draft','generated','archived') NOT NULL DEFAULT 'draft',
  `total_candidate_count` int(11) NOT NULL DEFAULT 0,
  `suppressed_group_count` int(11) NOT NULL DEFAULT 0,
  `criteria_snapshot_json` longtext NOT NULL,
  `taxonomy_version` varchar(50) NOT NULL,
  `data_snapshot_at` datetime NOT NULL,
  `suppression_threshold` int(11) NOT NULL DEFAULT 5,
  `generated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `commercial_capability_pack_breakdowns`
--

CREATE TABLE `commercial_capability_pack_breakdowns` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `capability_pack_id` int(10) UNSIGNED NOT NULL,
  `dimension_name` varchar(80) NOT NULL,
  `dimension_value` varchar(160) NOT NULL,
  `displayed_value` varchar(40) NOT NULL,
  `raw_candidate_count` int(11) NOT NULL DEFAULT 0,
  `raw_verified_count` int(11) NOT NULL DEFAULT 0,
  `verification_rate` decimal(6,2) NOT NULL DEFAULT 0.00,
  `data_currency_label` varchar(40) NOT NULL,
  `is_suppressed` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `commercial_manager_activity_log`
--

CREATE TABLE `commercial_manager_activity_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `commercial_manager_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `commercial_privacy_rules`
--

CREATE TABLE `commercial_privacy_rules` (
  `id` int(10) UNSIGNED NOT NULL,
  `rule_name` varchar(120) NOT NULL,
  `small_group_threshold` int(11) NOT NULL DEFAULT 5,
  `suppressed_fields_json` longtext NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `commercial_privacy_rules`
--

INSERT INTO `commercial_privacy_rules` (`id`, `rule_name`, `small_group_threshold`, `suppressed_fields_json`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Default US-07 Privacy Rule', 5, '[\"Candidate name\", \"Email address\", \"Phone number\", \"Identity number\", \"Exact home address\", \"Direct profile URL\"]', 1, '2026-09-08 08:06:24', '2026-09-08 08:06:24');

-- --------------------------------------------------------

--
-- Table structure for table `commercial_saved_searches`
--

CREATE TABLE `commercial_saved_searches` (
  `id` int(10) UNSIGNED NOT NULL,
  `commercial_manager_id` int(11) NOT NULL,
  `source_search_reference` varchar(120) DEFAULT NULL,
  `search_name` varchar(160) NOT NULL,
  `criteria_json` longtext NOT NULL,
  `taxonomy_version` varchar(50) NOT NULL,
  `result_count` int(11) NOT NULL DEFAULT 0,
  `data_snapshot_at` datetime NOT NULL,
  `source_created_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `commercial_saved_search_breakdowns`
--

CREATE TABLE `commercial_saved_search_breakdowns` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `saved_search_id` int(10) UNSIGNED NOT NULL,
  `dimension_name` varchar(80) NOT NULL,
  `dimension_value` varchar(160) NOT NULL,
  `candidate_count` int(11) NOT NULL DEFAULT 0,
  `verified_count` int(11) NOT NULL DEFAULT 0,
  `most_recent_verification_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `consents`
--

CREATE TABLE `consents` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `purpose` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('granted','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'granted',
  `granted_at` datetime DEFAULT NULL,
  `withdrawn_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `consents`
--

INSERT INTO `consents` (`id`, `user_id`, `purpose`, `status`, `granted_at`, `withdrawn_at`, `created_at`, `updated_at`) VALUES
(1, 9, 'programme_administration', 'granted', '2026-08-07 12:28:40', NULL, '2026-08-07 09:58:58', '2026-08-07 10:28:40'),
(2, 9, 'future_opportunities', 'granted', '2026-08-08 14:16:25', NULL, '2026-08-07 09:59:02', '2026-08-08 12:16:25'),
(7, 9, 'client_submission', 'granted', '2026-08-07 12:28:47', NULL, '2026-08-07 09:59:46', '2026-08-07 10:28:47'),
(14, 9, 'talent_pool', 'granted', '2026-09-11 12:10:10', NULL, '2026-08-07 10:27:27', '2026-09-11 10:10:10'),
(24, 10, 'programme_administration', 'granted', '2026-09-06 19:46:54', NULL, '2026-09-06 17:46:54', '2026-09-06 17:46:54'),
(25, 11, 'future_opportunities', 'granted', '2026-09-08 10:55:34', NULL, '2026-09-08 07:17:16', '2026-09-08 08:55:34'),
(27, 11, 'programme_administration', 'granted', '2026-09-08 10:55:34', NULL, '2026-09-08 08:55:34', '2026-09-08 08:55:34'),
(28, 11, 'client_submission', 'granted', '2026-09-08 10:55:34', NULL, '2026-09-08 08:55:34', '2026-09-08 08:55:34');

-- --------------------------------------------------------

--
-- Table structure for table `course_lessons`
--

CREATE TABLE `course_lessons` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('pdf','video','link','document','lesson','quiz') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'lesson',
  `content_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content_text` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration_min` int(10) UNSIGNED DEFAULT 0,
  `lesson_order` int(10) UNSIGNED DEFAULT 0,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `course_lessons`
--

INSERT INTO `course_lessons` (`id`, `programme_id`, `title`, `type`, `content_url`, `content_text`, `duration_min`, `lesson_order`, `is_required`, `created_at`) VALUES
(1, 1, 'Introduction to HTML, CSS and JavaScript', 'link', 'https://www.youtube.com/results?search_query=html+tutorial+for+beginners', NULL, 0, 1, 1, '2026-10-28 10:49:32'),
(2, 1, 'Introduction to Python', 'link', 'https://www.youtube.com/results?search_query=python+for+beginners', NULL, 0, 2, 1, '2026-10-28 13:30:50'),
(3, 1, 'Introduction to SQL', 'link', 'https://www.youtube.com/results?search_query=sql+for+beginners', NULL, 0, 3, 1, '2026-10-28 13:33:37'),
(4, 1, 'Introduction to React JS', 'link', 'https://www.youtube.com/results?search_query=react+js+for+beginners', NULL, 0, 4, 1, '2026-10-29 11:02:47');

-- --------------------------------------------------------

--
-- Table structure for table `deletion_requests`
--

CREATE TABLE `deletion_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `status` enum('pending','processing','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `document_type` enum('cv','qualification','supporting') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'supporting',
  `original_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `file_checksum` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `uploaded_by` int(10) UNSIGNED NOT NULL,
  `verification_status` enum('unverified','pending','verified','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `expiry_date` date DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `documents`
--

INSERT INTO `documents` (`id`, `user_id`, `document_type`, `original_filename`, `stored_filename`, `mime_type`, `file_size`, `file_checksum`, `uploaded_by`, `verification_status`, `expiry_date`, `uploaded_at`, `created_at`, `updated_at`) VALUES
(2, 9, 'supporting', 'ID Copy.pdf', '3078fcfcac5842fdfa905ddd0387d9cf.pdf', 'application/pdf', 543115, 'a24e5cf2960adcb08232eaec7d3d4c2e2f49a97f30ce5f532c1f1266ce11be38', 9, 'unverified', NULL, '2026-08-06 13:24:50', '2026-08-06 13:24:50', '2026-08-06 13:24:50'),
(5, 9, 'cv', 'Hlobisile_Mathebula_CV.pdf', '16e385092df39094f62fe5e8fb0a4e5a.pdf', 'application/pdf', 146033, '96e6916c4ae17d9061e7abc175e5b744c6259040c7fb67893e027bf6452f2607', 9, 'unverified', NULL, '2026-08-07 10:44:05', '2026-08-07 10:44:05', '2026-08-07 10:44:55'),
(6, 11, 'cv', 'Bafana Mangena CV.pdf', '1d4459edb5d014b118fd2c45ff86cb27.pdf', 'application/pdf', 153176, '39303ec468fe1248dcc898cd57e4d4e1f6a2b4a4f909b1de7972e4b5aa23523a', 11, 'unverified', NULL, '2026-09-08 07:15:19', '2026-09-08 07:15:19', '2026-09-08 07:15:19'),
(8, 11, 'supporting', 'Learner_certificate.pdf', 'a0df8431099a597058e272f029ba1174.pdf', 'application/pdf', 144398, '36aa2e8caabce91f0d94518e701193cd7e8d4b8b179af8be40364ac854b9d4bd', 11, 'unverified', NULL, '2026-09-08 08:52:32', '2026-09-08 08:52:32', '2026-09-08 08:52:32');

-- --------------------------------------------------------

--
-- Table structure for table `email_verifications`
--

CREATE TABLE `email_verifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `email_verification_requests`
--

CREATE TABLE `email_verification_requests` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `email_hash` char(64) NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_email_verification_requests_email_time` (`email_hash`, `created_at`),
  KEY `idx_email_verification_requests_ip_time` (`ip_address`, `created_at`),
  KEY `idx_email_verification_requests_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `email_verifications`
--

INSERT INTO `email_verifications` (`id`, `user_id`, `token_hash`, `expires_at`, `used_at`, `created_at`) VALUES
(1, 10, '0e0a14b6986fbb2d6cbc1247d5e55e86e9e3689a847086187e8e2f9afd8a5c53', '2026-08-05 02:12:29', NULL, '2026-08-04 00:12:29'),
(2, 9, 'c805ab866437e624ee24d5a10a9629f571cfd768ba4ac78644b1577b7c0c2bbb', '2026-08-09 14:10:08', NULL, '2026-08-08 12:10:08'),
(3, 11, '9ea14f3c1108e63a71c6b02dabc6becd4f9393bf6dac4f8ba814ef7d55da7e4b', '2026-09-04 23:46:28', NULL, '2026-09-03 21:46:28'),
(4, 12, '0242ac2d043613a7a5187c67fc6002a4a6660db023ad355a4a59106b588ddd9c', '2026-10-31 10:46:39', NULL, '2026-10-30 09:46:39');

-- --------------------------------------------------------

--
-- Table structure for table `finance_activity_log`
--

CREATE TABLE `finance_activity_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` bigint(20) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `finance_attendance_approved`
--

CREATE TABLE `finance_attendance_approved` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `participant_id` int(11) NOT NULL,
  `programme_name` varchar(180) NOT NULL,
  `cohort_name` varchar(180) DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `approved_minutes` int(11) NOT NULL DEFAULT 0,
  `approval_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `source_attendance_id` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `finance_stipend_settings`
--

CREATE TABLE `finance_stipend_settings` (
  `id` int(10) UNSIGNED NOT NULL,
  `setting_name` varchar(120) NOT NULL,
  `maker_checker_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `default_daily_rate` decimal(12,2) NOT NULL DEFAULT 150.00,
  `minimum_attendance_minutes` int(11) NOT NULL DEFAULT 240,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `finance_stipend_settings`
--

INSERT INTO `finance_stipend_settings` (`id`, `setting_name`, `maker_checker_enabled`, `default_daily_rate`, `minimum_attendance_minutes`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Default Finance Officer Stipend Rules', 1, '150.00', 240, 1, '2026-09-08 08:02:55', '2026-09-08 08:02:55');

-- --------------------------------------------------------

--
-- Table structure for table `interviews`
--

CREATE TABLE `interviews` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `interviewer_id` int(10) UNSIGNED DEFAULT NULL,
  `interview_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `interview_type` enum('online','in_person','phone') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'online',
  `location` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('scheduled','confirmed','rescheduled','completed','cancelled','no_show') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `notes` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cancellation_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cancelled_by` int(10) UNSIGNED DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `previous_date` date DEFAULT NULL,
  `previous_start_time` time DEFAULT NULL,
  `previous_end_time` time DEFAULT NULL,
  `reschedule_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `interviews`
--

INSERT INTO `interviews` (`id`, `application_id`, `interviewer_id`, `interview_date`, `start_time`, `end_time`, `interview_type`, `location`, `status`, `notes`, `cancellation_reason`, `cancelled_by`, `cancelled_at`, `previous_date`, `previous_start_time`, `previous_end_time`, `reschedule_count`, `created_by`, `created_at`, `updated_at`) VALUES
(3, 1, NULL, '2026-09-22', '13:57:00', '14:57:00', 'online', 'Room 222', 'completed', '', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, '2026-09-14 11:57:39', '2026-09-20 08:54:08');

-- --------------------------------------------------------

--
-- Table structure for table `interview_feedback`
--

CREATE TABLE `interview_feedback` (
  `id` int(10) UNSIGNED NOT NULL,
  `interview_id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `interviewer_id` int(10) UNSIGNED DEFAULT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `overall_rating` tinyint(3) UNSIGNED DEFAULT NULL,
  `technical_rating` tinyint(3) UNSIGNED DEFAULT NULL,
  `communication_rating` tinyint(3) UNSIGNED DEFAULT NULL,
  `problem_solving_rating` tinyint(3) UNSIGNED DEFAULT NULL,
  `programme_suitability` enum('excellent','good','fair','poor') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `strengths` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `areas_for_improvement` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `areas_of_concern` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `general_comments` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `general_feedback` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `internal_notes` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recommendation` enum('strongly_recommended','recommended','consider','not_recommended') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `outcome` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `interview_status_history`
--

CREATE TABLE `interview_status_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `interview_id` int(10) UNSIGNED NOT NULL,
  `previous_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` int(10) UNSIGNED DEFAULT NULL,
  `change_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `interview_status_history`
--

INSERT INTO `interview_status_history` (`id`, `interview_id`, `previous_status`, `new_status`, `changed_by`, `change_reason`, `created_at`) VALUES
(8, 3, 'scheduled', 'completed', 1, 'Marked as completed by administrator.', '2026-09-20 08:54:08');

-- --------------------------------------------------------

--
-- Table structure for table `learning_programmes`
--

CREATE TABLE `learning_programmes` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `objectives` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `provider` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration_hours` int(10) UNSIGNED DEFAULT 0,
  `status` enum('active','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `learning_programmes`
--

INSERT INTO `learning_programmes` (`id`, `title`, `slug`, `description`, `objectives`, `category`, `provider`, `duration_hours`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Web Development Fundamentals', 'web-development-fundamentals', 'This learning programme introduces candidates to the fundamentals of web development, including HTML, CSS, JavaScript, and responsive web design. Learners will explore how websites are structured, styled, and made interactive through practical exercises.', 'By the end of this programme, learners should be able to:\r\n- Explain the basic structure of an HTML document.\r\n- Create and style web pages using HTML and CSS.\r\n- Understand basic JavaScript concepts and interactions.\r\n- Apply responsive design principles to different screen sizes.\r\n- Identify and troubleshoot common front-end development issues.', 'IT & Software Development', 'Investhood IT Academy', 8, 'active', '2026-10-28 10:45:01', '2026-10-28 10:45:01');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `successful` tinyint(1) NOT NULL DEFAULT 0,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification_preferences`
--

CREATE TABLE `notification_preferences` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `category` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `email_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_preferences`
--

INSERT INTO `notification_preferences` (`id`, `user_id`, `category`, `enabled`, `email_enabled`, `updated_at`) VALUES
(1, 9, 'applications', 1, 1, '2026-08-08 12:15:52'),
(2, 9, 'programmes', 1, 1, '2026-08-08 12:15:52'),
(3, 9, 'interviews', 1, 1, '2026-08-08 12:15:52'),
(4, 9, 'opportunities', 1, 1, '2026-08-08 12:15:52'),
(5, 9, 'talent_pool', 0, 0, '2026-08-08 12:15:52'),
(6, 9, 'learning', 1, 1, '2026-08-08 12:15:52'),
(7, 9, 'system', 1, 1, '2026-08-08 12:15:52');

-- --------------------------------------------------------

--
-- Table structure for table `offers`
--

CREATE TABLE `offers` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Offer title',
  `position` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Offered position',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `compensation` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Stipend/salary where applicable',
  `expiry_date` date NOT NULL COMMENT 'Offer expiry date',
  `terms` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Additional terms / information',
  `status` enum('draft','issued','accepted','declined','expired','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `issued_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin who issued the offer',
  `issued_at` datetime DEFAULT NULL,
  `responded_at` datetime DEFAULT NULL COMMENT 'Accept/decline timestamp (future candidate module)',
  `decline_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Reason provided by the candidate when declining the offer',
  `created_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin who created the offer',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `offers`
--

INSERT INTO `offers` (`id`, `application_id`, `candidate_id`, `opportunity_id`, `programme_id`, `cohort_id`, `title`, `position`, `start_date`, `end_date`, `location`, `compensation`, `expiry_date`, `terms`, `status`, `issued_by`, `issued_at`, `responded_at`, `decline_reason`, `created_by`, `created_at`, `updated_at`) VALUES
(5, 1, 9, 3, 3, NULL, 'Offer of Employment', 'Software Developer Intern', '2026-10-01', '2027-03-31', 'Mbombela, mpumalanga', 'R3 800 per month', '2026-10-04', NULL, 'accepted', 1, '2026-09-20 13:06:04', '2026-09-20 13:34:12', NULL, 1, '2026-09-20 11:00:36', '2026-09-20 11:34:12');

-- --------------------------------------------------------

--
-- Table structure for table `offer_notifications`
--

CREATE TABLE `offer_notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `offer_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `sender_id` int(10) UNSIGNED DEFAULT NULL,
  `notification_type` enum('offer_issued','offer_updated','offer_withdrawn','offer_deadline_approaching','offer_expired','offer_response_recorded') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `offer_status_history`
--

CREATE TABLE `offer_status_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `offer_id` int(10) UNSIGNED NOT NULL,
  `previous_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'NULL for the initial status record',
  `new_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin user who made the change (NULL for system)',
  `change_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional reason for the change',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `offer_status_history`
--

INSERT INTO `offer_status_history` (`id`, `offer_id`, `previous_status`, `new_status`, `changed_by`, `change_reason`, `created_at`) VALUES
(1, 5, 'draft', 'issued', 1, NULL, '2026-09-20 11:06:04'),
(2, 5, 'issued', 'accepted', 1, NULL, '2026-09-20 11:34:12');

-- --------------------------------------------------------

--
-- Table structure for table `opportunities`
--

CREATE TABLE `opportunities` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED DEFAULT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('graduate_programme','internship','learnership','wil','skills_development','mentorship','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other',
  `organisation` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `short_description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `application_open_date` date DEFAULT NULL,
  `application_close_date` date DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `available_positions` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `applications_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `min_age` int(10) UNSIGNED DEFAULT NULL,
  `max_age` int(10) UNSIGNED DEFAULT NULL,
  `province` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `physical_location` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `work_arrangement` enum('on_site','remote','hybrid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'hybrid',
  `status` enum('draft','published','closing_soon','closed','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `opportunities`
--

INSERT INTO `opportunities` (`id`, `programme_id`, `cohort_id`, `title`, `type`, `organisation`, `short_description`, `full_description`, `application_open_date`, `application_close_date`, `start_date`, `end_date`, `available_positions`, `applications_count`, `min_age`, `max_age`, `province`, `city`, `physical_location`, `work_arrangement`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, 'Software Developer Intern', 'graduate_programme', 'Investhood IT (Pty) Ltd', 'Entry-level opportunity for an aspiring software developer to gain practical experience in web application development, databases, software testing, and version control while working alongside experienced developers.', 'We are looking for a motivated and enthusiastic Software Developer Intern to join our development team. The successful candidate will gain hands-on experience in designing, developing, testing, and maintaining software applications. This opportunity is ideal for a recent graduate or aspiring developer looking to strengthen their technical skills and gain exposure to professional software development practices.', '2026-08-03', '2026-09-10', '2026-10-01', '2028-09-30', 10, 0, 18, 35, 'gauteng', 'Pretoria', '12 Tech Park, Pretoria', 'hybrid', 'published', 1, '2026-08-09 15:39:50', '2026-09-08 09:52:01'),
(2, 2, NULL, 'IT Technical Support Intern', 'graduate_programme', 'Investhood IT (Pty) Ltd', 'Entry-level opportunity for an aspiring IT professional to gain hands-on experience in technical support, hardware and software troubleshooting, system administration, networking, and end-user support.', 'We are seeking a motivated and customer-focused IT Support & Technical Services Intern to join our IT team. The intern will assist with providing technical support to users, troubleshooting hardware and software issues, maintaining IT equipment, and supporting the day-to-day operation of IT systems.\r\n\r\nThis programme provides practical exposure to IT support operations while allowing the intern to develop technical, communication, problem-solving, and customer-service skills under the guidance of experienced IT professionals.', '2026-08-03', '2026-09-06', '2026-10-07', NULL, 10, 0, 18, 35, 'gauteng', 'Pretoria', '12 Tech Park, Pretoria', 'on_site', 'published', 1, '2026-08-09 16:11:29', '2026-09-04 21:58:44'),
(3, 3, NULL, 'Software Developer Intern', 'wil', 'Investhood IT (Pty) Ltd', 'A Software Developer Intern opportunity for students seeking practical experience in web application development. The successful candidates will work on real-world software projects while gaining experience in frontend and backend development, databases, debugging, version control, and software development practices.', NULL, '2026-08-10', '2026-10-30', '2027-01-11', '2027-06-30', 15, 0, 18, 35, 'mpumalanga', 'Mbombela', '23 Tech Park, Mbombela', 'on_site', 'published', 1, '2026-08-09 20:21:41', '2026-09-01 12:00:37');

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_applications`
--

CREATE TABLE `opportunity_applications` (
  `id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `status` enum('draft','submitted') NOT NULL DEFAULT 'draft',
  `application_data` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_documents`
--

CREATE TABLE `opportunity_documents` (
  `id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `document_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `opportunity_documents`
--

INSERT INTO `opportunity_documents` (`id`, `opportunity_id`, `document_name`, `is_required`, `created_at`) VALUES
(74, 3, 'CV', 1, '2026-09-01 12:00:37'),
(75, 3, 'ID', 0, '2026-09-01 12:00:37'),
(76, 3, 'Academic Record', 1, '2026-09-01 12:00:37'),
(77, 3, 'Recommendation Letter (WIL Letter)', 1, '2026-09-01 12:00:37'),
(92, 2, 'CV', 1, '2026-09-04 21:58:45'),
(93, 2, 'Qualification Certificate', 1, '2026-09-04 21:58:45'),
(94, 2, 'ID', 1, '2026-09-04 21:58:45'),
(95, 1, 'CV', 1, '2026-09-08 09:52:02'),
(96, 1, 'Qualification Certificate', 1, '2026-09-08 09:52:02'),
(97, 1, 'ID', 1, '2026-09-08 09:52:02'),
(98, 1, 'Academic Record', 1, '2026-09-08 09:52:02');

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_eligibility`
--

CREATE TABLE `opportunity_eligibility` (
  `id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `qualification_requirements` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `required_skills` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `preferred_skills` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `min_experience` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `availability_requirements` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_requirements` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `opportunity_eligibility`
--

INSERT INTO `opportunity_eligibility` (`id`, `opportunity_id`, `qualification_requirements`, `required_skills`, `preferred_skills`, `min_experience`, `availability_requirements`, `other_requirements`, `created_at`, `updated_at`) VALUES
(1, 1, 'Diploma or Degree in Information Technology, Computer Science, Software Development, or a related field. Recent graduate or currently completing a relevant qualification. Basic understanding of software development principles. Academic or personal project experience in software development is advantageous.', 'HTML/CSS, JavaScript fundamentals, PHP or another backend programming language, SQL, relational databases, basic understanding of MySQL, Git and GitHub, problem-solving, analytical skills, basic debugging and troubleshooting, ability to work effectively in a team', 'Experience with PHP and MySQL, knowledge of REST APIs, familiarity with JavaScript frameworks or libraries, understanding of responsive web design, basic knowledge of software testing, familiarity with MVC architecture, experience using XAMPP or similar local development environments', '0', 'Currently available', 'Strong willingness to learn and develop professionally. Good communication and interpersonal skills. Ability to work independently and collaboratively. Good attention to detail. Ability to meet deadlines. Must be willing to participate in training and development activities.', '2026-08-09 15:39:50', '2026-09-08 09:52:02'),
(2, 2, 'Diploma or Degree in Information Technology, Computer Science, Information Systems, or a related field. Recent graduate or currently completing a relevant qualification. Basic understanding of computer hardware, software, and operating systems. Basic understanding of networking concepts is advantageous.', 'Windows operating systems, Hardware and software troubleshooting, Microsoft Office applications, Basic networking knowledge, Computer installation and configuration, Technical problem-solving, Good communication skills, Customer service and user support, Basic understanding of cybersecurity, Ability to document and track technical issues', 'Basic knowledge of Linux, Experience with IT helpdesk or ticketing systems, Basic network troubleshooting, Familiarity with Active Directory, Basic knowledge of printers and peripheral devices, Familiarity with remote support tools, Basic knowledge of system administration, Understanding of IT security and access management', '0 - 1 year', 'Currently available', 'Strong willingness to learn and develop technical skills. Good interpersonal and communication skills. Ability to work under pressure and meet deadlines. Strong attention to detail. Ability to work independently and as part of a team. Professional and customer-focused attitude. Willingness to assist users with varying levels of technical knowledge.', '2026-08-09 16:11:30', '2026-09-04 21:58:45'),
(3, 3, 'Currently studying towards a Diploma/Degree in Information Technology, Computer Science, or Software Development.', NULL, NULL, NULL, NULL, NULL, '2026-08-09 20:21:41', '2026-09-01 12:00:37');

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_questions`
--

CREATE TABLE `opportunity_questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `section` enum('eligibility','application') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'application',
  `question_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `question_type` enum('text','textarea','yes_no','radio','dropdown','checkbox','number','date') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text',
  `options` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'JSON array of options for radio/dropdown/checkbox',
  `is_required` tinyint(1) NOT NULL DEFAULT 0,
  `is_knockout` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Eligibility questions that may knock out',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_responsibilities`
--

CREATE TABLE `opportunity_responsibilities` (
  `id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `type` enum('key_responsibilities','duties','programme_activities','learning_outcomes') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'key_responsibilities',
  `content` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `opportunity_responsibilities`
--

INSERT INTO `opportunity_responsibilities` (`id`, `opportunity_id`, `type`, `content`, `sort_order`, `created_at`) VALUES
(732, 3, 'key_responsibilities', 'Assist with developing and maintaining web applications.', 0, '2026-09-01 12:00:38'),
(733, 3, 'key_responsibilities', 'Write and maintain HTML, CSS, JavaScript, PHP, and SQL code.', 1, '2026-09-01 12:00:38'),
(734, 3, 'key_responsibilities', 'Assist with database development and management.', 2, '2026-09-01 12:00:38'),
(735, 3, 'key_responsibilities', 'Test and debug applications.', 3, '2026-09-01 12:00:38'),
(736, 3, 'key_responsibilities', 'Participate in software development and team meetings.', 4, '2026-09-01 12:00:38'),
(737, 3, 'key_responsibilities', 'Use Git/GitHub for version control.', 5, '2026-09-01 12:00:38'),
(738, 3, 'key_responsibilities', 'Document development work and technical processes.', 6, '2026-09-01 12:00:38'),
(739, 3, 'programme_activities', 'Software Development Projects - Develop and maintain real-world web applications.', 0, '2026-09-01 12:00:38'),
(740, 3, 'programme_activities', 'Coding & Development - Apply programming concepts using technologies such as PHP, JavaScript, HTML, CSS, and MySQL.', 1, '2026-09-01 12:00:38'),
(741, 3, 'programme_activities', 'Database Management - Create, query, maintain, and work with relational databases.', 2, '2026-09-01 12:00:38'),
(742, 3, 'programme_activities', 'Testing & Debugging - Identify, troubleshoot, and resolve software issues.', 3, '2026-09-01 12:00:38'),
(743, 3, 'programme_activities', 'Version Control - Use Git and GitHub to manage source code and collaborate with other developers.', 4, '2026-09-01 12:00:38'),
(744, 3, 'programme_activities', 'Code Reviews - Participate in reviewing code and following development best practices.', 5, '2026-09-01 12:00:38'),
(745, 3, 'programme_activities', 'Team Collaboration - Work with developers and other team members in a professional environment.', 6, '2026-09-01 12:00:38'),
(746, 3, 'programme_activities', 'Technical Documentation - Document application features, development processes, and solutions.', 7, '2026-09-01 12:00:38'),
(747, 3, 'programme_activities', 'Professional Development - Develop communication, teamwork, time management, and problem-solving skills.', 8, '2026-09-01 12:00:38'),
(748, 3, 'learning_outcomes', 'Develop functional web applications using modern web development technologies.', 0, '2026-09-01 12:00:38'),
(749, 3, 'learning_outcomes', 'Apply software development principles to real-world projects.', 1, '2026-09-01 12:00:38'),
(750, 3, 'learning_outcomes', 'Work with relational databases and perform common CRUD operations.', 2, '2026-09-01 12:00:38'),
(751, 3, 'learning_outcomes', 'Identify and troubleshoot technical problems through testing and debugging.', 3, '2026-09-01 12:00:38'),
(752, 3, 'learning_outcomes', 'Use Git/GitHub effectively for version control and collaboration.', 4, '2026-09-01 12:00:38'),
(753, 3, 'learning_outcomes', 'Understand the software development lifecycle from requirements through development, testing, and deployment.', 5, '2026-09-01 12:00:38'),
(754, 3, 'learning_outcomes', 'Work effectively within a development team using professional workflows.', 6, '2026-09-01 12:00:38'),
(755, 3, 'learning_outcomes', 'Produce technical documentation for software projects.', 7, '2026-09-01 12:00:38'),
(756, 3, 'learning_outcomes', 'Demonstrate improved problem-solving and analytical skills.', 8, '2026-09-01 12:00:38'),
(757, 3, 'learning_outcomes', 'Build practical experience and a portfolio that can support future employment opportunities.', 9, '2026-09-01 12:00:38'),
(926, 2, 'key_responsibilities', 'Provide first-line technical support to employees and users.', 0, '2026-09-04 21:58:45'),
(927, 2, 'key_responsibilities', 'Troubleshoot hardware, software, and connectivity issues.', 1, '2026-09-04 21:58:45'),
(928, 2, 'key_responsibilities', 'Install, configure, and maintain computers and IT equipment.', 2, '2026-09-04 21:58:45'),
(929, 2, 'key_responsibilities', 'Assist with setting up user accounts and system access.', 3, '2026-09-04 21:58:45'),
(930, 2, 'key_responsibilities', 'Respond to IT support requests and document resolutions.', 4, '2026-09-04 21:58:45'),
(931, 2, 'key_responsibilities', 'Assist with network and connectivity troubleshooting.', 5, '2026-09-04 21:58:45'),
(932, 2, 'key_responsibilities', 'Support the maintenance of printers, scanners, and other peripherals.', 6, '2026-09-04 21:58:45'),
(933, 2, 'key_responsibilities', 'Assist with software installations and updates.', 7, '2026-09-04 21:58:45'),
(934, 2, 'key_responsibilities', 'Escalate complex technical issues to senior IT staff.', 8, '2026-09-04 21:58:45'),
(935, 2, 'key_responsibilities', 'Follow IT security, backup, and maintenance procedures.', 9, '2026-09-04 21:58:45'),
(936, 2, 'duties', 'Diagnose and resolve basic technical problems.', 0, '2026-09-04 21:58:45'),
(937, 2, 'duties', 'Install and configure operating systems and applications.', 1, '2026-09-04 21:58:45'),
(938, 2, 'duties', 'Set up workstations, laptops, printers, and other devices.', 2, '2026-09-04 21:58:45'),
(939, 2, 'duties', 'Assist users with Microsoft Office and other business applications.', 3, '2026-09-04 21:58:45'),
(940, 2, 'duties', 'Maintain an inventory of IT hardware and equipment.', 4, '2026-09-04 21:58:45'),
(941, 2, 'duties', 'Record and update support tickets.', 5, '2026-09-04 21:58:45'),
(942, 2, 'duties', 'Perform routine system maintenance.', 6, '2026-09-04 21:58:45'),
(943, 2, 'duties', 'Assist with network troubleshooting and connectivity checks.', 7, '2026-09-04 21:58:45'),
(944, 2, 'duties', 'Support user onboarding and offboarding processes.', 8, '2026-09-04 21:58:45'),
(945, 2, 'duties', 'Maintain technical documentation and support guides.', 9, '2026-09-04 21:58:45'),
(946, 2, 'duties', 'Assist with IT audits and equipment checks.', 10, '2026-09-04 21:58:45'),
(947, 2, 'duties', 'Follow company IT policies and security procedures.', 11, '2026-09-04 21:58:45'),
(948, 2, 'programme_activities', 'Participate in IT support and technical-services training.', 0, '2026-09-04 21:58:45'),
(949, 2, 'programme_activities', 'Provide supervised first-line support to users.', 1, '2026-09-04 21:58:45'),
(950, 2, 'programme_activities', 'Perform hardware and software troubleshooting exercises.', 2, '2026-09-04 21:58:45'),
(951, 2, 'programme_activities', 'Assist with computer and workstation setup.', 3, '2026-09-04 21:58:45'),
(952, 2, 'programme_activities', 'Participate in network troubleshooting activities.', 4, '2026-09-04 21:58:45'),
(953, 2, 'programme_activities', 'Gain practical experience with IT ticketing systems.', 5, '2026-09-04 21:58:45'),
(954, 2, 'programme_activities', 'Participate in user onboarding and technical support activities.', 6, '2026-09-04 21:58:45'),
(955, 2, 'programme_activities', 'Assist with IT equipment inventory and asset management.', 7, '2026-09-04 21:58:45'),
(956, 2, 'programme_activities', 'Attend cybersecurity awareness and IT best-practice sessions.', 8, '2026-09-04 21:58:45'),
(957, 2, 'programme_activities', 'Participate in professional development and workplace-readiness activities.', 9, '2026-09-04 21:58:45'),
(958, 2, 'programme_activities', 'Receive mentorship from experienced IT support professionals.', 10, '2026-09-04 21:58:45'),
(959, 2, 'learning_outcomes', 'Diagnose and resolve common hardware and software issues.', 0, '2026-09-04 21:58:45'),
(960, 2, 'learning_outcomes', 'Install and configure computers and software applications.', 1, '2026-09-04 21:58:45'),
(961, 2, 'learning_outcomes', 'Provide professional first-line technical support.', 2, '2026-09-04 21:58:45'),
(962, 2, 'learning_outcomes', 'Troubleshoot basic network and connectivity problems.', 3, '2026-09-04 21:58:45'),
(963, 2, 'learning_outcomes', 'Use IT ticketing systems to record and manage support requests.', 4, '2026-09-04 21:58:45'),
(964, 2, 'learning_outcomes', 'Understand basic system administration processes.', 5, '2026-09-04 21:58:45'),
(965, 2, 'learning_outcomes', 'Apply basic cybersecurity and IT security practices.', 6, '2026-09-04 21:58:45'),
(966, 2, 'learning_outcomes', 'Manage and maintain IT equipment and assets.', 7, '2026-09-04 21:58:45'),
(967, 2, 'learning_outcomes', 'Communicate effectively with technical and non-technical users.', 8, '2026-09-04 21:58:45'),
(968, 2, 'learning_outcomes', 'Document technical issues and their resolutions.', 9, '2026-09-04 21:58:45'),
(969, 2, 'learning_outcomes', 'Understand IT support workflows and escalation procedures.', 10, '2026-09-04 21:58:45'),
(970, 2, 'learning_outcomes', 'Apply practical IT knowledge in a professional workplace environment.', 11, '2026-09-04 21:58:45'),
(971, 1, 'key_responsibilities', 'Assist in developing and maintaining web applications.', 0, '2026-09-08 09:52:02'),
(972, 1, 'key_responsibilities', 'Write clean, readable, and maintainable code.', 1, '2026-09-08 09:52:02'),
(973, 1, 'key_responsibilities', 'Assist with database design, queries, and data management.', 2, '2026-09-08 09:52:02'),
(974, 1, 'key_responsibilities', 'Identify and troubleshoot software issues.', 3, '2026-09-08 09:52:02'),
(975, 1, 'key_responsibilities', 'Participate in testing and debugging activities.', 4, '2026-09-08 09:52:02'),
(976, 1, 'key_responsibilities', 'Assist with integrating APIs and third-party services.', 5, '2026-09-08 09:52:02'),
(977, 1, 'key_responsibilities', 'Maintain technical documentation.', 6, '2026-09-08 09:52:02'),
(978, 1, 'key_responsibilities', 'Use Git/GitHub for source-code management.', 7, '2026-09-08 09:52:02'),
(979, 1, 'key_responsibilities', 'Participate in code reviews and development discussions.', 8, '2026-09-08 09:52:02'),
(980, 1, 'key_responsibilities', 'Work closely with developers and other team members to deliver project requirements.', 9, '2026-09-08 09:52:02'),
(981, 1, 'duties', 'Develop and update frontend and backend functionality.', 0, '2026-09-08 09:52:02'),
(982, 1, 'duties', 'Create and modify database tables and SQL queries.', 1, '2026-09-08 09:52:02'),
(983, 1, 'duties', 'Test application features and resolve bugs.', 2, '2026-09-08 09:52:02'),
(984, 1, 'duties', 'Assist with improving application performance and usability.', 3, '2026-09-08 09:52:02'),
(985, 1, 'duties', 'Document development work and technical processes.', 4, '2026-09-08 09:52:02'),
(986, 1, 'duties', 'Attend development meetings and provide progress updates.', 5, '2026-09-08 09:52:02'),
(987, 1, 'duties', 'Follow software development standards and security best practices.', 6, '2026-09-08 09:52:02'),
(988, 1, 'duties', 'Support the development team with general programming tasks.', 7, '2026-09-08 09:52:02'),
(989, 1, 'programme_activities', 'Participate in structured software development training.', 0, '2026-09-08 09:52:02'),
(990, 1, 'programme_activities', 'Work on real-world software development projects.', 1, '2026-09-08 09:52:02'),
(991, 1, 'programme_activities', 'Participate in sprint planning and development meetings.', 2, '2026-09-08 09:52:02'),
(992, 1, 'programme_activities', 'Complete practical coding tasks and technical exercises.', 3, '2026-09-08 09:52:02'),
(993, 1, 'programme_activities', 'Participate in code reviews and peer-learning sessions.', 4, '2026-09-08 09:52:02'),
(994, 1, 'programme_activities', 'Gain exposure to version control and collaborative development.', 5, '2026-09-08 09:52:02'),
(995, 1, 'programme_activities', 'Participate in software testing and debugging activities.', 6, '2026-09-08 09:52:02'),
(996, 1, 'programme_activities', 'Attend professional development and workplace-readiness sessions.', 7, '2026-09-08 09:52:02'),
(997, 1, 'programme_activities', 'Receive mentorship and guidance from experienced developers.', 8, '2026-09-08 09:52:02'),
(998, 1, 'programme_activities', 'Present completed work and project progress to the development team.', 9, '2026-09-08 09:52:02'),
(999, 1, 'learning_outcomes', 'Develop basic web applications using frontend and backend technologies.', 0, '2026-09-08 09:52:02'),
(1000, 1, 'learning_outcomes', 'Design and interact with relational databases using SQL.', 1, '2026-09-08 09:52:02'),
(1001, 1, 'learning_outcomes', 'Apply software development principles to real-world projects.', 2, '2026-09-08 09:52:02'),
(1002, 1, 'learning_outcomes', 'Use Git and GitHub for version control and collaboration.', 3, '2026-09-08 09:52:02'),
(1003, 1, 'learning_outcomes', 'Identify, troubleshoot, and resolve common software defects.', 4, '2026-09-08 09:52:02'),
(1004, 1, 'learning_outcomes', 'Apply basic software testing practices.', 5, '2026-09-08 09:52:02'),
(1005, 1, 'learning_outcomes', 'Understand the software development lifecycle.', 6, '2026-09-08 09:52:02'),
(1006, 1, 'learning_outcomes', 'Work effectively within an agile development team.', 7, '2026-09-08 09:52:02'),
(1007, 1, 'learning_outcomes', 'Develop clean, maintainable, and well-documented code.', 8, '2026-09-08 09:52:02'),
(1008, 1, 'learning_outcomes', 'Understand basic application security and development best practices.', 9, '2026-09-08 09:52:02'),
(1009, 1, 'learning_outcomes', 'Build a portfolio of practical software development experience.', 10, '2026-09-08 09:52:02');

-- --------------------------------------------------------

--
-- Table structure for table `opportunity_skills`
--

CREATE TABLE `opportunity_skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `skill_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `skill_category` enum('required_technical','preferred_technical','required_soft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'required_technical',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `opportunity_skills`
--

INSERT INTO `opportunity_skills` (`id`, `opportunity_id`, `skill_name`, `skill_category`, `created_at`) VALUES
(229, 2, 'Basic networking knowledge', 'required_technical', '2026-09-04 21:58:45'),
(230, 2, 'Computer installation and configuration', 'required_technical', '2026-09-04 21:58:45'),
(231, 2, 'Hardware and software troubleshooting', 'required_technical', '2026-09-04 21:58:45'),
(232, 2, 'Microsoft Office applications', 'required_technical', '2026-09-04 21:58:45'),
(233, 2, 'Windows operating systems', 'required_technical', '2026-09-04 21:58:45'),
(234, 2, 'Basic knowledge of Linux', 'preferred_technical', '2026-09-04 21:58:45'),
(235, 2, 'Basic knowledge of system administration', 'preferred_technical', '2026-09-04 21:58:45'),
(236, 2, 'Basic network troubleshooting', 'preferred_technical', '2026-09-04 21:58:45'),
(237, 2, 'Familiarity with remote support tools', 'preferred_technical', '2026-09-04 21:58:45'),
(238, 2, 'Customer service and user support', 'required_soft', '2026-09-04 21:58:45'),
(239, 2, 'Good communication skills', 'required_soft', '2026-09-04 21:58:45'),
(240, 2, 'Problem solving', 'required_soft', '2026-09-04 21:58:45'),
(241, 1, 'Git/GitHub', 'required_technical', '2026-09-08 09:52:01'),
(242, 1, 'HTML/CSS', 'required_technical', '2026-09-08 09:52:02'),
(243, 1, 'JavaScript', 'required_technical', '2026-09-08 09:52:02'),
(244, 1, 'PHP', 'required_technical', '2026-09-08 09:52:02'),
(245, 1, 'SQL', 'required_technical', '2026-09-08 09:52:02'),
(246, 1, 'MySQL', 'preferred_technical', '2026-09-08 09:52:02'),
(247, 1, 'PHP', 'preferred_technical', '2026-09-08 09:52:02'),
(248, 1, 'React JS', 'preferred_technical', '2026-09-08 09:52:02'),
(249, 1, 'Rest APIs', 'preferred_technical', '2026-09-08 09:52:02'),
(250, 1, 'XAMPP', 'preferred_technical', '2026-09-08 09:52:02'),
(251, 1, 'Attention to detail', 'required_soft', '2026-09-08 09:52:02'),
(252, 1, 'Good communication', 'required_soft', '2026-09-08 09:52:02'),
(253, 1, 'Interpersonal', 'required_soft', '2026-09-08 09:52:02'),
(254, 1, 'Problem solving', 'required_soft', '2026-09-08 09:52:02'),
(255, 1, 'Team player', 'required_soft', '2026-09-08 09:52:02');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `placements`
--

CREATE TABLE `placements` (
  `id` int(10) UNSIGNED NOT NULL,
  `placement_reference` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Unique placement reference: PLAC-YYYY-XXXXXX',
  `candidate_id` int(10) UNSIGNED NOT NULL COMMENT 'FK to users.id - the placed candidate',
  `application_id` int(10) UNSIGNED NOT NULL COMMENT 'FK to applications.id - the successful application',
  `offer_id` int(10) UNSIGNED NOT NULL COMMENT 'FK to offers.id - the accepted offer',
  `programme_id` int(10) UNSIGNED NOT NULL COMMENT 'FK to programmes.id - assigned programme',
  `cohort_id` int(10) UNSIGNED NOT NULL COMMENT 'FK to cohorts.id - assigned cohort',
  `department` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Department/team assignment',
  `location` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Placement location/office',
  `supervisor_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK to users.id - workplace supervisor',
  `start_date` date NOT NULL COMMENT 'Placement start date',
  `end_date` date NOT NULL COMMENT 'Placement end date',
  `status` enum('pending_placement','placement_in_progress','placed','active','completed','withdrawn','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_placement' COMMENT 'Current placement status',
  `notes` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Internal placement notes - ADMIN ONLY',
  `created_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK to users.id - admin who created placement',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `placement_notifications`
--

CREATE TABLE `placement_notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `placement_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL COMMENT 'Recipient candidate',
  `sender_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin who triggered notification',
  `notification_type` enum('placement_created','placement_updated','placement_assigned','dates_changed','status_changed','placement_completed','placement_cancelled') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `placement_status_history`
--

CREATE TABLE `placement_status_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `placement_id` int(10) UNSIGNED NOT NULL,
  `field_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Field changed (status, supervisor, location, etc.)',
  `previous_value` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Previous value (NULL for creation)',
  `new_value` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'New value after change',
  `changed_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin who made the change',
  `change_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional reason',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `programmes`
--

CREATE TABLE `programmes` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('graduate_programme','internship','learnership','wil','skills_development','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other',
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `objectives` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('draft','active','paused','completed','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `programmes`
--

INSERT INTO `programmes` (`id`, `name`, `type`, `description`, `objectives`, `duration`, `start_date`, `end_date`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Software Development Graduate Programme', 'graduate_programme', 'A structured graduate development programme designed for recent IT and Computer Science graduates who want to gain practical experience in software development. Graduates will work alongside experienced developers on real-world projects while developing their skills in web development, databases, APIs, version control, testing, and software engineering practices.', 'Provide graduates with practical software development experience. Strengthen programming and problem-solving skills. Develop experience with modern web technologies and databases. Introduce graduates to Git and collaborative development workflows. Develop understanding of software testing, debugging, and maintenance. Encourage professional communication and teamwork. Prepare graduates for long-term careers in software development.', '24 months', '2026-10-01', '2028-09-30', 'active', 1, '2026-08-08 15:16:08', '2026-09-01 13:04:48'),
(2, 'IT Support & Technical Services Graduate Programme', 'graduate_programme', 'A graduate programme designed to provide practical experience in IT support, troubleshooting, system administration, hardware and software configuration, and user assistance. Graduates will work with IT professionals to resolve technical issues and support the organisation’s day-to-day technology operations.', 'Develop practical IT troubleshooting skills. Gain experience supporting hardware and software systems. Develop skills in diagnosing and resolving technical problems. Introduce graduates to system administration and network fundamentals. Improve customer service and communication skills. Develop knowledge of IT security and best practices. Prepare graduates for careers in IT support and technical services.', '12 months', '2026-09-07', '2027-09-30', 'active', 1, '2026-08-08 15:29:38', '2026-08-09 16:14:02'),
(3, 'Software Development Work Integrated Learning (WIL) Programme', 'wil', 'A structured Work Integrated Learning programme designed to provide students with practical workplace experience in software development. Participants will have the opportunity to apply the knowledge gained through their academic studies to real-world projects while working alongside experienced IT professionals. The programme focuses on web development, database management, software testing, version control, problem-solving, and professional workplace practices.', 'Provide students with practical experience in a professional IT environment. Apply academic knowledge to real-world software development projects. Develop practical skills in HTML, CSS, JavaScript, PHP, and MySQL. Gain experience in designing, developing, testing, and maintaining web applications. Develop database management and SQL skills. Introduce students to Git and collaborative software development workflows. Improve debugging, troubleshooting, and problem-solving abilities. Develop professional communication, teamwork, and time-management skills. Prepare students for entry-level careers in software development and IT.', '6 months', '2027-01-11', '2027-06-30', 'active', 1, '2026-08-08 15:35:07', '2026-08-08 17:14:12'),
(4, 'Software Development Graduate Programme (Copy) 2026', 'graduate_programme', 'A structured graduate development programme designed for recent IT and Computer Science graduates who want to gain practical experience in software development. Graduates will work alongside experienced developers on real-world projects while developing their skills in web development, databases, APIs, version control, testing, and software engineering practices.', 'Provide graduates with practical software development experience. Strengthen programming and problem-solving skills. Develop experience with modern web technologies and databases. Introduce graduates to Git and collaborative development workflows. Develop understanding of software testing, debugging, and maintenance. Encourage professional communication and teamwork. Prepare graduates for long-term careers in software development.', '24 months', '2026-09-01', '2028-09-29', 'paused', 1, '2026-08-08 17:14:40', '2026-09-04 22:01:02');

-- --------------------------------------------------------

--
-- Table structure for table `programme_eligibility`
--

CREATE TABLE `programme_eligibility` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `qualification_level` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qualification_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `field_of_study` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `institution_requirements` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `min_completion_year` year(4) DEFAULT NULL,
  `max_completion_year` year(4) DEFAULT NULL,
  `min_experience` int(10) UNSIGNED DEFAULT NULL,
  `max_experience` int(10) UNSIGNED DEFAULT NULL,
  `province` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_restrictions` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `availability` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `citizenship_residency` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `programme_specific` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `programme_eligibility`
--

INSERT INTO `programme_eligibility` (`id`, `programme_id`, `qualification_level`, `qualification_name`, `field_of_study`, `institution_requirements`, `min_completion_year`, `max_completion_year`, `min_experience`, `max_experience`, `province`, `city`, `location_restrictions`, `availability`, `citizenship_residency`, `programme_specific`, `created_at`, `updated_at`) VALUES
(1, 1, 'diploma', 'Diploma Information Technology', 'Information Technology', NULL, NULL, NULL, 0, 0, 'gauteng', 'Pretoria', 'Relocate at your own cost', 'Currently available', 'South African citizens only', NULL, '2026-08-09 11:15:44', '2026-08-17 08:17:21'),
(2, 2, 'diploma', 'Diploma Information Technology', 'Information Technology', '', NULL, NULL, NULL, NULL, 'gauteng', 'Pretoria', '', 'Currently available', '', '', '2026-08-09 16:23:33', '2026-08-09 16:23:33');

-- --------------------------------------------------------

--
-- Table structure for table `programme_milestones`
--

CREATE TABLE `programme_milestones` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `cohort_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `due_date` date NOT NULL,
  `status` enum('planned','in_progress','completed','on_hold') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'planned',
  `priority` enum('low','normal','high','urgent') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `progress` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `programme_officer_activity_log`
--

CREATE TABLE `programme_officer_activity_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_officer_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `programme_skills`
--

CREATE TABLE `programme_skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `programme_id` int(10) UNSIGNED NOT NULL,
  `skill_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `skill_category` enum('required_technical','preferred_technical','required_soft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'required_technical',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `programme_skills`
--

INSERT INTO `programme_skills` (`id`, `programme_id`, `skill_name`, `skill_category`, `created_at`) VALUES
(45, 1, 'HTML/CSS', 'required_technical', '2026-08-17 08:18:21'),
(46, 1, 'JavaScript', 'required_technical', '2026-08-17 08:18:21'),
(47, 1, 'PHP', 'required_technical', '2026-08-17 08:18:21'),
(48, 1, 'SQL', 'required_technical', '2026-08-17 08:18:21'),
(49, 1, 'C++', 'required_technical', '2026-08-17 08:18:21'),
(50, 1, 'Python', 'preferred_technical', '2026-08-17 08:18:21'),
(51, 1, 'React JS', 'preferred_technical', '2026-08-17 08:18:21'),
(52, 1, 'SQL', 'preferred_technical', '2026-08-17 08:18:21'),
(53, 1, 'Eager to learn', 'required_soft', '2026-08-17 08:18:21'),
(54, 1, 'Effective communication', 'required_soft', '2026-08-17 08:18:21'),
(55, 1, 'Problem solving', 'required_soft', '2026-08-17 08:18:21'),
(56, 1, 'Team player', 'required_soft', '2026-08-17 08:18:21');

-- --------------------------------------------------------

--
-- Table structure for table `qualifications`
--

CREATE TABLE `qualifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `institution` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year_completed` year(4) DEFAULT NULL,
  `level` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verification_status` enum('unverified','pending','verified','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `qualifications`
--

INSERT INTO `qualifications` (`id`, `user_id`, `name`, `institution`, `year_completed`, `level`, `verification_status`, `verified_at`, `created_at`, `updated_at`) VALUES
(6, 10, 'Information Technology', 'Tshwane University of Technology', 2022, 'degree', 'unverified', NULL, '2026-09-11 10:02:42', '2026-09-11 10:02:42');

-- --------------------------------------------------------

--
-- Table structure for table `recruiter_activity_log`
--

CREATE TABLE `recruiter_activity_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `recruiter_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `recruiter_activity_log`
--

INSERT INTO `recruiter_activity_log` (`id`, `recruiter_id`, `action`, `description`, `entity_type`, `entity_id`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 14:20:43'),
(2, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:11:57'),
(3, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:12:37'),
(4, 4, 'shortlist_created', 'Created shortlist: Frans Itumeleng Makhafola', 'shortlist', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:36:23'),
(5, 4, 'shortlist_view', 'Viewed recruiter shortlist: Frans Itumeleng Makhafola', 'recruiter_shortlist', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:36:24'),
(6, 4, 'shortlist_view', 'Viewed recruiter shortlist: Frans Itumeleng Makhafola', 'recruiter_shortlist', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:36:54'),
(7, 4, 'shortlist_view', 'Viewed recruiter shortlist: Frans Itumeleng Makhafola', 'recruiter_shortlist', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:37:00'),
(8, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:37:07'),
(9, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:49:10'),
(10, 4, 'candidate_profile_viewed', 'Viewed a recruiter-consented candidate profile.', 'candidate', 10, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:53:27'),
(11, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:54:23'),
(12, 4, 'talent_pool_viewed', 'Viewed recruiter talent pool intelligence.', 'talent_pool', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:58:31'),
(13, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:58:50'),
(14, 4, 'talent_pool_viewed', 'Viewed recruiter talent pool intelligence.', 'talent_pool', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 16:58:58'),
(15, 4, 'recruiter_reports_viewed', 'Viewed recruiter reports.', 'report', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-20 17:03:15'),
(16, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-28 06:52:34'),
(17, 4, 'candidate_search', 'Performed candidate talent search.', 'candidate_search', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-28 06:52:36'),
(18, 4, 'talent_pool_viewed', 'Viewed recruiter talent pool intelligence.', 'talent_pool', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-28 06:53:07'),
(19, 4, 'recruiter_reports_viewed', 'Viewed recruiter reports.', 'report', NULL, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-28 06:53:19');

-- --------------------------------------------------------

--
-- Table structure for table `recruiter_shortlists`
--

CREATE TABLE `recruiter_shortlists` (
  `id` int(10) UNSIGNED NOT NULL,
  `recruiter_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `client_name` varchar(150) DEFAULT NULL,
  `search_criteria_json` longtext NOT NULL,
  `taxonomy_version` varchar(50) NOT NULL,
  `status` enum('draft','active','sent','closed') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `recruiter_shortlists`
--

INSERT INTO `recruiter_shortlists` (`id`, `recruiter_id`, `name`, `client_name`, `search_criteria_json`, `taxonomy_version`, `status`, `created_at`, `updated_at`) VALUES
(1, 4, 'Frans Itumeleng Makhafola', '', '{\"skill\":\"\",\"province\":\"\",\"city\":\"\",\"profile_status\":\"\"}', 'unconfigured', 'draft', '2026-09-20 16:36:23', '2026-09-20 16:36:23');

-- --------------------------------------------------------

--
-- Table structure for table `recruiter_shortlist_candidates`
--

CREATE TABLE `recruiter_shortlist_candidates` (
  `id` int(10) UNSIGNED NOT NULL,
  `shortlist_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(11) NOT NULL,
  `added_by` int(11) NOT NULL,
  `added_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `remember_me_tokens`
--

CREATE TABLE `remember_me_tokens` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `selector` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `validator_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `created_at`) VALUES
(1, 'Administrator', 'admin', 'Full platform administration and configuration access.', '2026-08-02 22:58:24'),
(2, 'Programme Manager', 'programme_manager', 'Manages programme delivery, cohorts, and performance.', '2026-08-02 22:58:24'),
(3, 'Programme Officer', 'programme_officer', 'Coordinates programme operations and candidate support.', '2026-08-02 22:58:24'),
(4, 'Recruiter', 'recruiter', 'Manages opportunities, talent sourcing, and placements.', '2026-08-02 22:58:24'),
(5, 'Supervisor', 'supervisor', 'Supervises candidates during work-integrated learning and internships.', '2026-08-02 22:58:24'),
(6, 'Assessor', 'assessor', 'Conducts candidate assessments and skills verification.', '2026-08-02 22:58:24'),
(7, 'Finance Officer', 'finance_officer', 'Manages financial records, stipends, and invoicing.', '2026-08-02 22:58:24'),
(8, 'Information Officer', 'information_officer', 'Manages privacy, compliance, and access to information.', '2026-08-02 22:58:24'),
(9, 'Candidate', 'candidate', 'Platform users seeking programmes, internships, and opportunities.', '2026-08-02 22:58:24');

-- --------------------------------------------------------

--
-- Table structure for table `selection_decisions`
--

CREATE TABLE `selection_decisions` (
  `id` int(10) UNSIGNED NOT NULL,
  `application_id` int(10) UNSIGNED NOT NULL,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `opportunity_id` int(10) UNSIGNED NOT NULL,
  `decision` enum('selected','not_selected','waitlisted') COLLATE utf8mb4_unicode_ci NOT NULL,
  `decided_by` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin user who recorded the decision',
  `decision_note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Internal selection note - ADMIN ONLY, never shown to candidates',
  `decided_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `selection_decisions`
--

INSERT INTO `selection_decisions` (`id`, `application_id`, `candidate_id`, `opportunity_id`, `decision`, `decided_by`, `decision_note`, `decided_at`, `created_at`, `updated_at`) VALUES
(12, 1, 9, 3, 'selected', 1, NULL, '2026-09-20 12:23:00', '2026-09-20 10:23:00', '2026-09-20 10:23:00');

-- --------------------------------------------------------

--
-- Table structure for table `skills`
--

CREATE TABLE `skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('technical','soft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'technical',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `skills`
--

INSERT INTO `skills` (`id`, `name`, `category`, `description`, `is_active`, `created_at`) VALUES
(1, 'PHP', 'technical', 'Server-side scripting language', 1, '2026-08-04 01:06:12'),
(2, 'JavaScript', 'technical', 'Client-side scripting language', 1, '2026-08-04 01:06:12'),
(3, 'MySQL', 'technical', 'Relational database management system', 1, '2026-08-04 01:06:12'),
(4, 'Python', 'technical', 'General-purpose programming language', 1, '2026-08-04 01:06:12'),
(5, 'Java', 'technical', 'Object-oriented programming language', 1, '2026-08-04 01:06:12'),
(6, 'C#', 'technical', 'Object-oriented programming language', 1, '2026-08-04 01:06:12'),
(7, 'C++', 'technical', 'General-purpose programming language', 1, '2026-08-04 01:06:12'),
(8, 'TypeScript', 'technical', 'Typed superset of JavaScript', 1, '2026-08-04 01:06:12'),
(9, 'Node.js', 'technical', 'JavaScript runtime environment', 1, '2026-08-04 01:06:12'),
(10, 'React', 'technical', 'JavaScript library for building UIs', 1, '2026-08-04 01:06:12'),
(11, 'Angular', 'technical', 'TypeScript-based web application framework', 1, '2026-08-04 01:06:12'),
(12, 'Vue.js', 'technical', 'Progressive JavaScript framework', 1, '2026-08-04 01:06:12'),
(13, 'HTML', 'technical', 'Markup language for web pages', 1, '2026-08-04 01:06:12'),
(14, 'CSS', 'technical', 'Styling language for web pages', 1, '2026-08-04 01:06:12'),
(15, 'SQL', 'technical', 'Structured query language', 1, '2026-08-04 01:06:12'),
(16, 'Cloud Computing', 'technical', 'Delivery of computing services over the internet', 1, '2026-08-04 01:06:12'),
(17, 'AWS', 'technical', 'Amazon Web Services cloud platform', 1, '2026-08-04 01:06:12'),
(18, 'Azure', 'technical', 'Microsoft cloud platform', 1, '2026-08-04 01:06:12'),
(19, 'Docker', 'technical', 'Containerisation platform', 1, '2026-08-04 01:06:12'),
(20, 'Kubernetes', 'technical', 'Container orchestration platform', 1, '2026-08-04 01:06:12'),
(21, 'Git', 'technical', 'Version control system', 1, '2026-08-04 01:06:12'),
(22, 'Linux', 'technical', 'Open-source operating system', 1, '2026-08-04 01:06:12'),
(23, 'Networking', 'technical', 'Computer networking fundamentals', 1, '2026-08-04 01:06:12'),
(24, 'Cybersecurity', 'technical', 'Protection of computer systems from threats', 1, '2026-08-04 01:06:12'),
(25, 'Data Analysis', 'technical', 'Inspection and interpretation of data', 1, '2026-08-04 01:06:12'),
(26, 'Machine Learning', 'technical', 'Algorithms that learn from data', 1, '2026-08-04 01:06:12'),
(27, 'Mobile Development', 'technical', 'Building applications for mobile devices', 1, '2026-08-04 01:06:12'),
(28, 'Android', 'technical', 'Android app development', 1, '2026-08-04 01:06:12'),
(29, 'iOS', 'technical', 'iOS app development', 1, '2026-08-04 01:06:12'),
(30, 'REST APIs', 'technical', 'Design and consumption of RESTful APIs', 1, '2026-08-04 01:06:12'),
(31, 'Database Design', 'technical', 'Designing relational database schemas', 1, '2026-08-04 01:06:12'),
(32, 'DevOps', 'technical', 'Practices combining development and operations', 1, '2026-08-04 01:06:12'),
(33, 'Testing / QA', 'technical', 'Software testing and quality assurance', 1, '2026-08-04 01:06:12'),
(34, 'Project Management', 'technical', 'Planning and managing projects', 1, '2026-08-04 01:06:12'),
(35, 'Figma', 'technical', 'UI/UX design tool', 1, '2026-08-04 01:06:12'),
(36, 'Power BI', 'technical', 'Business intelligence tool', 1, '2026-08-04 01:06:12'),
(37, 'Excel', 'technical', 'Spreadsheet application', 1, '2026-08-04 01:06:12'),
(38, 'Communication', 'soft', 'Clear and effective verbal and written communication', 1, '2026-08-04 01:06:12'),
(39, 'Teamwork', 'soft', 'Working effectively within a team', 1, '2026-08-04 01:06:12'),
(40, 'Problem Solving', 'soft', 'Analysing and resolving problems', 1, '2026-08-04 01:06:12'),
(41, 'Leadership', 'soft', 'Guiding and motivating others', 1, '2026-08-04 01:06:12'),
(42, 'Time Management', 'soft', 'Managing time effectively', 1, '2026-08-04 01:06:12'),
(43, 'Adaptability', 'soft', 'Adjusting to new conditions', 1, '2026-08-04 01:06:12'),
(44, 'Critical Thinking', 'soft', 'Objectively analysing and evaluating issues', 1, '2026-08-04 01:06:12'),
(45, 'Creativity', 'soft', 'Generating innovative ideas', 1, '2026-08-04 01:06:12'),
(46, 'Collaboration', 'soft', 'Working jointly with others', 1, '2026-08-04 01:06:12'),
(47, 'Attention to Detail', 'soft', 'Thoroughness and accuracy', 1, '2026-08-04 01:06:12'),
(48, 'Emotional Intelligence', 'soft', 'Understanding and managing emotions', 1, '2026-08-04 01:06:12'),
(49, 'Conflict Resolution', 'soft', 'Resolving disagreements constructively', 1, '2026-08-04 01:06:12'),
(50, 'Public Speaking', 'soft', 'Speaking confidently to audiences', 1, '2026-08-04 01:06:12'),
(51, 'Customer Service', 'soft', 'Serving and supporting customers', 1, '2026-08-04 01:06:12'),
(52, 'Decision Making', 'soft', 'Making effective choices', 1, '2026-08-04 01:06:12'),
(53, 'Negotiation', 'soft', 'Reaching mutual agreements', 1, '2026-08-04 01:06:12');

-- --------------------------------------------------------

--
-- Table structure for table `skill_taxonomy_versions`
--

CREATE TABLE `skill_taxonomy_versions` (
  `id` int(10) UNSIGNED NOT NULL,
  `version_label` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `effective_from` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `stipend_schedules`
--

CREATE TABLE `stipend_schedules` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_reference` varchar(80) NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `programme_name` varchar(180) DEFAULT NULL,
  `daily_rate` decimal(12,2) NOT NULL,
  `calculation_basis` varchar(500) NOT NULL,
  `participant_count` int(11) NOT NULL DEFAULT 0,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `exception_count` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','awaiting_approval','approved','rejected','processed','superseded') NOT NULL DEFAULT 'draft',
  `created_by` int(11) NOT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `version_number` int(11) NOT NULL DEFAULT 1,
  `supersedes_schedule_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `stipend_schedule_approval_history`
--

CREATE TABLE `stipend_schedule_approval_history` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `action` enum('submitted','approved','rejected','processed','revision_created') NOT NULL,
  `acted_by` int(11) NOT NULL,
  `action_note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `stipend_schedule_lines`
--

CREATE TABLE `stipend_schedule_lines` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `participant_id` int(11) NOT NULL,
  `participant_name_snapshot` varchar(180) NOT NULL,
  `programme_name_snapshot` varchar(180) DEFAULT NULL,
  `cohort_name_snapshot` varchar(180) DEFAULT NULL,
  `approved_minutes` int(11) NOT NULL DEFAULT 0,
  `eligible_days` decimal(10,4) NOT NULL DEFAULT 0.0000,
  `daily_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `gross_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `exception_code` varchar(80) DEFAULT NULL,
  `exception_message` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `supervisor_activity_log`
--

CREATE TABLE `supervisor_activity_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `supervisor_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `supervisor_notifications`
--

CREATE TABLE `supervisor_notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `supervisor_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` varchar(500) NOT NULL,
  `type` enum('info','success','warning','danger','candidate','cohort') NOT NULL DEFAULT 'info',
  `link` varchar(500) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `setting_type` enum('string','text','int','bool','email','url') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'string',
  `category` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `setting_type`, `category`, `description`, `updated_by`, `updated_at`) VALUES
('app_version', '1.0.0', 'string', 'maintenance', 'Application version (informational)', NULL, '2026-10-15 07:58:39'),
('applications_enabled', '1', 'bool', 'programmes', 'Allow candidates to apply', NULL, '2026-10-15 07:58:39'),
('auto_publish_programmes', '0', 'bool', 'programmes', 'New programmes default to active', NULL, '2026-10-15 07:58:39'),
('close_past_deadline', '1', 'bool', 'programmes', 'Block applications after closing date', NULL, '2026-10-15 07:58:39'),
('contact_phone', '+27 11 234 5678', 'string', 'general', 'Public contact phone number', NULL, '2026-10-15 07:58:39'),
('date_format', 'd M Y', 'string', 'general', 'Default date display format', NULL, '2026-10-15 07:58:39'),
('default_application_status', 'draft', 'string', 'programmes', 'Status for new applications', NULL, '2026-10-15 07:58:39'),
('default_language', 'en', 'string', 'general', 'Default platform language', NULL, '2026-10-15 07:58:39'),
('email_verification_required', '1', 'bool', 'accounts', 'Require email verification before login', NULL, '2026-10-15 07:58:39'),
('feature_chatbot_enabled', '1', 'bool', 'maintenance', 'Enable help chatbot widget', NULL, '2026-10-15 07:58:39'),
('feature_reporting_enabled', '1', 'bool', 'maintenance', 'Enable reporting features', NULL, '2026-10-15 07:58:39'),
('login_lockout_minutes', '15', 'int', 'accounts', 'Lockout duration minutes (1-120)', NULL, '2026-10-15 07:58:39'),
('login_max_attempts', '5', 'int', 'accounts', 'Failed logins before lockout (3-20)', NULL, '2026-10-15 07:58:39'),
('logo_path', '', 'string', 'general', 'Relative path to platform logo under uploads/', NULL, '2026-10-15 07:58:39'),
('mail_notifications_enabled', '1', 'bool', 'notifications', 'Master switch for emails', NULL, '2026-10-15 07:58:39'),
('maintenance_message', 'We are performing scheduled maintenance. Please check back shortly.', 'text', 'maintenance', 'Message during maintenance', NULL, '2026-10-15 07:58:39'),
('maintenance_mode', '0', 'bool', 'maintenance', 'Take public site offline', NULL, '2026-10-15 07:58:39'),
('notif_admin_alerts', '1', 'bool', 'notifications', 'System alerts to administrators', NULL, '2026-10-15 07:58:39'),
('notif_application_status', '1', 'bool', 'notifications', 'Application status changes', NULL, '2026-10-15 07:58:39'),
('notif_interview', '1', 'bool', 'notifications', 'Interview scheduling and changes', NULL, '2026-10-15 07:58:39'),
('notif_offer', '1', 'bool', 'notifications', 'Selection and offers', NULL, '2026-10-15 07:58:39'),
('notif_placement', '1', 'bool', 'notifications', 'Placements', NULL, '2026-10-15 07:58:39'),
('notif_registration', '1', 'bool', 'notifications', 'Welcome email on registration', NULL, '2026-10-15 07:58:39'),
('notif_verification', '1', 'bool', 'notifications', 'Email verification link', NULL, '2026-10-15 07:58:39'),
('opportunities_require_published', '1', 'bool', 'programmes', 'Only published opportunities accept applications', NULL, '2026-10-15 07:58:39'),
('organisation_name', 'Investhood IT', 'string', 'general', 'Organisation name', NULL, '2026-10-15 07:58:39'),
('password_min_length', '8', 'int', 'accounts', 'Minimum password length (6-32)', NULL, '2026-10-15 07:58:39'),
('password_require_lowercase', '1', 'bool', 'accounts', 'Require lowercase letter', NULL, '2026-10-15 07:58:39'),
('password_require_number', '1', 'bool', 'accounts', 'Require number', NULL, '2026-10-15 07:58:39'),
('password_require_special', '1', 'bool', 'accounts', 'Require special character', NULL, '2026-10-15 07:58:39'),
('password_require_uppercase', '1', 'bool', 'accounts', 'Require uppercase letter', NULL, '2026-10-15 07:58:39'),
('registration_enabled', '1', 'bool', 'accounts', 'Allow new candidate self-registration', NULL, '2026-10-15 07:58:39'),
('session_timeout_minutes', '30', 'int', 'accounts', 'Idle session timeout minutes (5-480)', NULL, '2026-10-15 07:58:39'),
('site_description', 'Graduate programme and talent management platform.', 'text', 'general', 'Short platform description', NULL, '2026-10-15 07:58:39'),
('site_name', 'Investhood IT', 'string', 'general', 'Platform name shown in titles and emails', NULL, '2026-10-15 07:58:39'),
('support_email', 'support@investhoodit.co.za', 'email', 'general', 'Public support email address', NULL, '2026-10-15 07:58:39'),
('talent_pool_enabled', '1', 'bool', 'programmes', 'Enable talent pool visibility', NULL, '2026-10-15 07:58:39'),
('time_format', 'H:i', 'string', 'general', 'Default time display format', NULL, '2026-10-15 07:58:39'),
('timezone', 'Africa/Johannesburg', 'string', 'general', 'Default system timezone', NULL, '2026-10-15 07:58:39');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `role_id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `province` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `employment_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qualification_level` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `professional_title` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `profile_picture` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','active','suspended','disabled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `email_verified_at` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `role_id`, `first_name`, `last_name`, `username`, `email`, `phone`, `date_of_birth`, `gender`, `province`, `employment_status`, `qualification_level`, `professional_title`, `password_hash`, `profile_picture`, `status`, `email_verified_at`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 1, 'Platform', 'Administrator', 'admin', 'admin@investhoodit.co.za', '+27 11 234 5678', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'masters', 'Platform Administrator', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', '2026-10-29 11:17:51', '2026-08-02 23:00:17', '2026-10-29 10:17:51'),
(2, 2, 'Programme', 'Manager', 'programme.manager', 'programme.manager@investhoodit.co.za', '+27 11 234 5679', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'masters', 'Programme Manager', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', '2026-08-04 02:09:22', '2026-08-02 23:00:17', '2026-08-04 00:09:22'),
(3, 3, 'Programme', 'Officer', 'programme.officer', 'programme.officer@investhoodit.co.za', '+27 11 234 5680', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Programme Officer', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', NULL, '2026-08-02 23:00:17', '2026-08-02 23:00:17'),
(4, 4, 'Recruitment', 'Specialist', 'recruiter', 'recruiter@investhoodit.co.za', '+27 11 234 5681', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Recruiter', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', NULL, '2026-08-02 23:00:17', '2026-08-02 23:00:17'),
(5, 5, 'Workplace', 'Supervisor', 'supervisor', 'supervisor@investhoodit.co.za', '+27 11 234 5682', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Workplace Supervisor', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', '2026-10-15 10:56:23', '2026-08-02 23:00:17', '2026-10-15 08:56:23'),
(6, 6, 'Skills', 'Assessor', 'assessor', 'assessor@investhoodit.co.za', '+27 11 234 5683', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Skills Assessor', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', NULL, '2026-08-02 23:00:17', '2026-08-02 23:00:17'),
(7, 7, 'Finance', 'Officer', 'finance.officer', 'finance.officer@investhoodit.co.za', '+27 11 234 5684', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Finance Officer', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', '2026-10-15 11:37:40', '2026-08-02 23:00:17', '2026-10-15 09:37:40'),
(8, 8, 'Information', 'Officer', 'info.officer', 'info.officer@investhoodit.co.za', '+27 11 234 5685', '1995-06-15', 'prefer-not-to-say', 'gauteng', 'employed', 'degree', 'Information Officer', '$2y$10$UFHCguRSSHaoRZcitgV.b.McBGkqgPa0we0pGwUyBiq1W2V8aJolu', NULL, 'active', '2026-08-03 01:00:17', NULL, '2026-08-02 23:00:17', '2026-08-02 23:00:17'),
(9, 9, 'Hlobisile', 'Mthembu', 'Sky', 'candidate@gmail.com', '+27 12 345 3433', '1995-06-15', 'female', 'gauteng', 'employed', 'degree', 'Software Developer', '$2y$10$Jq3Y1/jog.te/JjECRSyHefx/o.Qolq3WNSLK1dxq4W7UbEffWb4C', NULL, 'active', NULL, '2026-11-02 06:04:48', '2026-08-02 23:00:17', '2026-11-02 05:04:48'),
(10, 9, 'Delani', 'Sibande', 'Deco', 'sibanded1030@gmail.com', '0794065577', '1997-12-12', 'male', 'gauteng', 'recent-graduate', 'degree', 'Software Developer', '$2y$10$mlDKcbt12tR.64VpNTWm9uG6Wx7xVMglKNAtAN3BvCZdhS88jbv8C', NULL, 'active', NULL, '2026-09-14 11:00:50', '2026-08-04 00:12:28', '2026-09-14 09:00:50'),
(11, 9, 'Bafana', 'Mangena', 'Bafana', 'bafana.mangena@gmail.com', '0794543322', '1999-12-12', 'male', 'gauteng', 'recent-graduate', NULL, 'Software Developer', '$2y$10$EmTLBNldtnAqD7vzdHUd0.Xnu/AoV1XeUa9s3l2nSppqaOI7CDUKy', NULL, 'active', NULL, '2026-10-30 10:42:51', '2026-09-03 21:46:28', '2026-10-30 09:42:51'),
(12, 9, 'Nqobile', 'June', 'Nqonqo', 'nqobile.june@gmail.com', '0785434466', '2004-06-12', 'female', 'gauteng', 'recent-graduate', 'diploma', NULL, '$2y$10$/6zewb/vEEatuNLWoMH5peHKvixbLBdmuegAbGKDRvX/NBXS6jpSG', NULL, 'active', NULL, '2026-10-30 10:50:11', '2026-10-30 09:46:39', '2026-10-30 09:50:11');

-- --------------------------------------------------------

--
-- Table structure for table `user_sessions`
--

CREATE TABLE `user_sessions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `session_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `login_time` datetime NOT NULL,
  `last_activity` datetime NOT NULL,
  `logout_time` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_sessions`
--

INSERT INTO `user_sessions` (`id`, `user_id`, `session_hash`, `ip_address`, `user_agent`, `login_time`, `last_activity`, `logout_time`, `is_active`) VALUES
(1, 5, '7d117b788bb622e7a6e619e1301e06036430705a3e43b56711e81c988b636f74', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-03 11:23:55', '2026-08-03 11:23:55', '2026-08-03 11:25:02', 0),
(2, 1, 'b4c6609f876183449b3344319699fd249fe43b19ed2021bcf1ec60dca4f9f812', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 01:13:30', '2026-08-04 01:13:30', '2026-08-04 01:46:32', 0),
(3, 9, 'ba80ead1da7a892684cd512dfefd12908ce530fe24709c54ab56c4933638616d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 01:47:27', '2026-08-04 01:47:27', '2026-08-04 02:06:26', 0),
(4, 5, '1864eab807063903a9567a134c000f110f4d534c9ee0809f3e1c82649d3232f8', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 02:07:17', '2026-08-04 02:07:17', '2026-08-04 02:07:40', 0),
(5, 7, '97bcdeafe4942430e77bbf57a83b13c362d1044baedcb730ee1149d042515c00', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 02:08:15', '2026-08-04 02:08:15', '2026-08-04 02:08:29', 0),
(6, 2, 'a0a8524b4f8146d5ac21cd9730a9d4b9e8eb3930b551e2c02d93f57a9eed8013', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 02:09:22', '2026-08-04 02:09:22', '2026-08-04 02:09:54', 0),
(7, 10, 'df260cba9c4eb64e4a50391461dc140e98a59ddb458b66985c2cce1499c912cc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 02:15:40', '2026-08-04 02:15:40', '2026-08-04 02:20:12', 0),
(8, 1, '9b29814c4a01e5cdc0aad6d7f28cbb0b1c5c044081f3a89615d0d61b8b8c441b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 02:20:40', '2026-08-04 02:20:40', '2026-08-04 02:22:30', 0),
(9, 10, 'a2ea61086f46b9bd55db8374568ef8d0e0072a991bf5be9213191d38e8c59d42', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 03:44:42', '2026-08-04 03:44:42', NULL, 1),
(10, 1, '1b57599d71ced157dd18de2740b6fab36d446a3df30bfba91c5c28053f6e2789', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 12:15:15', '2026-08-04 12:15:15', '2026-08-04 12:18:02', 0),
(11, 9, '7d992587c9d28e8418ed25bf0882d41dcbe6ce049162a90ca23885966fc834f7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 12:19:17', '2026-08-04 12:19:17', '2026-08-04 12:26:07', 0),
(12, 9, 'ef8f72b55349f2603ff18ff486c81e0e9c90ebf191463d4fe92b8f39ffcbe6b5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 12:27:49', '2026-08-04 12:27:49', '2026-08-08 14:14:11', 0),
(13, 1, '7f582baa0abc450f1fc71cca67c44720f151c1ce90d0f20b1cd8461c655f1233', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-04 14:21:42', '2026-08-04 14:21:42', NULL, 1),
(14, 9, 'ebb9f333d8f382613d13d86bf356a3da03d7ff270cb6497a8df65e2c083de58a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-05 02:21:01', '2026-08-05 02:21:01', '2026-08-05 02:26:51', 0),
(15, 9, '7f816cf58f74c0f1c5a801aa4225afef955cda023e4fbe6a51c441a0951dbf85', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-05 02:30:51', '2026-08-05 02:30:51', '2026-08-05 02:31:23', 0),
(16, 9, '12de91cdb3fa4e1a114b61a7e77991a2dd9caa2892e79b8de1b0f8db7ac088b7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 02:36:55', '2026-08-06 02:36:55', '2026-08-08 14:14:11', 0),
(17, 9, 'b5fe81e9d84e50fc850173bdaf21f61e740f36d2954cad47614bfb606d57821d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 11:48:51', '2026-08-06 11:48:51', '2026-08-08 14:14:11', 0),
(18, 9, '3db68565f684dff119a5efd9b5f455c767fd7448955d52cae4517fefefa48a63', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 12:54:19', '2026-08-06 12:54:19', '2026-08-08 14:14:11', 0),
(19, 9, '8928185a34412478d54039ee07e7014ea47e99f042fc870fb6cceb54fe25f00f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 13:35:28', '2026-08-06 13:35:28', '2026-08-06 16:25:21', 0),
(20, 10, 'f0ec3f44d4303e2bc7c7422e39e3f67862d55acea502d7e4e7f6ba068d56a30b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 16:31:12', '2026-08-06 16:31:12', '2026-08-06 16:35:43', 0),
(21, 9, '7ff6cb7d95027b3fd23f1b1217f109dc307e8088a9ef4e5500bb1face7418ee0', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 16:36:16', '2026-08-06 16:36:16', '2026-08-06 16:43:45', 0),
(22, 9, '62f1759556801a8dc2cb232e454629a44b1edc1ae457a5156fb05c2f667fc47c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-06 19:00:45', '2026-08-06 19:00:45', '2026-08-08 14:14:11', 0),
(23, 9, 'bd1cff2e3009c8e215b6aebcabc96f081ef1747b6f1e8b2c7afbd59d22ac92e2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 11:15:28', '2026-08-07 11:15:28', '2026-08-07 13:26:55', 0),
(24, 9, 'f4b037dae2c71fac009cef542cd458d7dadea4fa951c8f34addc3621c5ba7d47', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 13:34:01', '2026-08-07 13:34:01', '2026-08-07 13:34:07', 0),
(25, 9, '1d77067b1e797dccf0ad9b742dd6df56d61d4e33b2b2a3bb713a7ae94f6870fb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 13:37:52', '2026-08-07 13:37:52', '2026-08-07 13:38:35', 0),
(26, 1, '977a82af704b3d4d5aeafcdc87163f73da7eb07676161e698d4c36604b9bf40a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 13:40:11', '2026-08-07 13:40:11', '2026-08-07 13:40:19', 0),
(27, 1, '8b6efef2f760a93dec11e5d4fcaa275e8a22fa0234af50e6931ad1a0d90f89b6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 13:49:01', '2026-08-07 13:49:01', '2026-08-07 13:49:47', 0),
(28, 9, '8b87b56351d19adf2bbc4b5a6623d632fe3186216948eb177188d54aa5ab596a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-08-07 14:45:51', '2026-08-07 14:45:51', '2026-08-08 14:14:11', 0),
(29, 9, '0a64b9a77073605e7a7d59689f2a26af75b3a0b60b643415d852b86fd3e64abc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 13:25:49', '2026-08-08 13:25:49', '2026-08-08 14:20:55', 0),
(30, 9, '41511a7e1446b93513f0902d4a4255d94ad182832702d8fc9edd71709d976cc6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 14:26:45', '2026-08-08 14:26:45', '2026-08-24 10:30:57', 0),
(31, 9, '3ed0b44c72465aaac1682e5714cc84a2271cc264cf14f23cc187689eda3027bc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 16:38:20', '2026-08-08 16:38:20', '2026-08-08 16:38:40', 0),
(32, 1, 'e5fe048ef45914e0b827def3116addeefe36094c9a47b4bde5582d20a3d87032', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 16:39:20', '2026-08-08 16:39:20', '2026-08-08 18:25:44', 0),
(33, 1, 'e011c4c45bae8450d496fda088d6269d013feb6bb57a300f60179140d8aadd21', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 18:27:23', '2026-08-08 18:27:23', '2026-08-08 19:21:01', 0),
(34, 9, '36b5505ed9a385c4e0a5eb53e96ef6f376eaed7cff2c3d29d50e7eecfaa26f6c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 19:21:34', '2026-08-08 19:21:34', '2026-08-08 19:24:34', 0),
(35, 1, 'de12b75983b6277893ab6d7467adb4d37e264e0978b380f7021e8e57a678f9e4', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 19:25:19', '2026-08-08 19:25:19', '2026-08-08 19:27:37', 0),
(36, 9, 'b0be720f445d03b6701837d64beefb76a68ccc51755a24db97c5950a788d60d9', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 19:28:07', '2026-08-08 19:28:07', '2026-08-08 19:29:32', 0),
(37, 1, 'd7432850d1baf6cbbb573cb84b0ed7ba661a83d4b9d6d40e72cba6dcf794df62', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 19:30:46', '2026-08-08 19:30:46', '2026-08-08 20:01:07', 0),
(38, 9, 'fffe69d1667fedbe87e6336273074b9afa2b1b2e1f298d6df5ed0b80848fb210', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 20:01:53', '2026-08-08 20:01:53', '2026-08-08 20:04:47', 0),
(39, 1, '68e29be4947790ae7b86f15dddb6041a74b36b65dc4cac634df3d10ece7ec178', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 20:06:03', '2026-08-08 20:06:03', '2026-08-08 20:28:48', 0),
(40, 1, '940112ab348f0de218723a14191635706227b6bdfccabdcabdd3544ac82083a6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-08 20:30:50', '2026-08-08 20:30:50', NULL, 1),
(41, 1, '543ec580342afa95cd2c4e01f9bb38c39fbb488cd17065a728c77c240919f324', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 12:53:38', '2026-08-09 12:53:38', '2026-08-09 15:36:34', 0),
(42, 9, '9ca01662f01b4cd3b2d8228abc081e35987062a86669a50043279dc046ffc778', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 15:37:09', '2026-08-09 15:37:09', '2026-08-09 15:48:06', 0),
(43, 1, 'c9dfa17ba70abe6afd2ca635e7361cfe891ab893e2a2b37313b83eb7d51b0fb6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 15:48:39', '2026-08-09 15:48:39', NULL, 1),
(44, 1, '145e25355fad4510d37cbc674b5a345849d254ebb7efdab4cb84be279ae22513', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 17:03:24', '2026-08-09 17:03:24', '2026-08-09 18:31:19', 0),
(45, 1, '3afb2206636f9e887e026a15e51765af07e9eb718adfc3fc54f77b8036f0e771', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 18:34:03', '2026-08-09 18:34:03', '2026-08-09 18:39:26', 0),
(46, 1, '242c8e6d22dd11de561276064aa3cc73a0901cbf6f0a4290bcaf3f3b9e9d713f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 21:06:53', '2026-08-09 21:06:53', '2026-08-09 22:30:16', 0),
(47, 9, 'cfa05313529715ebc985a5adf66a5ab189863369fc90b369f860191846667f4c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-09 22:31:31', '2026-08-09 22:31:31', '2026-08-09 22:33:32', 0),
(48, 1, 'fd63a7d3a16979838cb820a8fc19d8c4cdd3190955101db16c0bb45f893987f9', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-12 08:41:12', '2026-08-12 08:41:12', NULL, 1),
(49, 1, '9d2d4a111bece05c769d3f4fde77f5651f9ffddcc4ff99fe12eec00abe19fa21', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-12 09:58:47', '2026-08-12 09:58:47', '2026-08-12 09:59:04', 0),
(50, 1, '16b5ec7467aaaef4041b3f7a3f6507836a39949010d3c2cf99964a4a5c52cab9', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-12 10:19:10', '2026-08-12 10:19:10', NULL, 1),
(51, 9, 'bc89f2dee4db9c5f00b32051ed781429171da17439c204d4fa9f92b3b72e18c0', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-12 12:31:39', '2026-08-12 12:31:39', '2026-08-24 10:30:57', 0),
(52, 9, '2a793c740f4dfce90fb17c9bcd00372b651dee55c3b901649eceb5c7c165511f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-12 12:59:48', '2026-08-12 12:59:48', '2026-08-24 10:30:57', 0),
(53, 9, '10382db3c7d44b567f1badee77d75adedca7f4cc8bea026c1905c5064aef5791', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-13 13:56:12', '2026-08-13 13:56:12', '2026-08-24 10:30:57', 0),
(54, 9, '2485b514fdfc0afa4c417d4313061de486dd05421bc9a313660a98f2ad1073a6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-13 14:45:09', '2026-08-13 14:45:09', '2026-08-13 15:00:25', 0),
(55, 1, '4aa9f43fa78f11c2a23de1bd1ac000e75ec7d9d6b2edb24d775f19a57ea96949', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-13 15:01:14', '2026-08-13 15:01:14', '2026-08-13 15:04:36', 0),
(56, 9, '91e77ca46ea6761ab283be3d8decf4270ee33e081a5af9ad615ebc18f42687ef', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-13 15:04:58', '2026-08-13 15:04:58', '2026-08-24 10:30:57', 0),
(57, 9, 'baf8733b783822e161b55aeae9851e3e28cc182796287ef4a3b06b303821b693', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-13 15:36:58', '2026-08-13 15:36:58', '2026-08-13 16:00:28', 0),
(58, 1, 'ecdd6daefb40db75dda5a6478fa3da8dc7984d43d9722c9257bed20b13718a85', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-17 09:19:15', '2026-08-17 09:19:15', '2026-08-17 09:58:27', 0),
(59, 1, 'b10b11bd0a9382df4244f33b96b2e61e6cc3dbab771fdf4ee99d3b921774a84a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-17 10:09:48', '2026-08-17 10:09:48', '2026-08-17 10:47:31', 0),
(60, 9, '700a233a584e8051c2b8812ef81b6b23b0e2d077e0a6ac6bf6713b30e019bf50', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-17 14:59:32', '2026-08-17 14:59:32', '2026-08-24 10:30:57', 0),
(61, 9, '82850fa7df4abc3a8693b84c2d274d13cf9bf28bcb44afbcd23148923af47beb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-17 16:03:48', '2026-08-17 16:03:48', '2026-08-24 10:30:57', 0),
(62, 9, 'bc959ad4b40ea2f88df2392bfa9314af904ca2a106b1761e6fa834c61c439e78', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 11:01:07', '2026-08-19 11:01:07', '2026-08-19 11:05:59', 0),
(63, 9, 'b6a01eeadc4f2557cbc59919d8d6fe995fbc5c7dfc88a660d672d4d7b1aa6c13', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 11:42:37', '2026-08-19 11:42:37', '2026-08-19 12:03:16', 0),
(64, 5, '114233ed070e354777af19c9a2207790de8de7e6a858de995324a49470bc3070', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 12:04:51', '2026-08-19 12:04:51', '2026-08-19 12:05:10', 0),
(65, 1, '6de633dc0a44cee013538d19c9c7cbf37c78a1f236df2f4dd6a0daaa3f7b922b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 12:05:47', '2026-08-19 12:05:47', '2026-08-19 12:16:48', 0),
(66, 9, '37141758687919c17b7deb19d7fc544ba594aa6cd41fe4b31067738ce9dfcbea', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 12:31:31', '2026-08-19 12:31:31', '2026-08-24 10:30:57', 0),
(67, 9, '3be307da852c570f0a162b58bb39907a815100509f0d1f236f3d2c5370c3375f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 13:37:55', '2026-08-19 13:37:55', '2026-08-19 13:44:48', 0),
(68, 10, 'a43082e97b5b03e9a0f2bec6fd8e2b8cfa2435e8dd764b4481e2b6454c53e2f5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 13:45:09', '2026-08-19 13:45:09', '2026-08-19 13:45:52', 0),
(69, 9, '83d57dc0d6e65412a35962275da3c61d85e1db421c6ffe53d4264433bb0a1388', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 13:46:13', '2026-08-19 13:46:13', '2026-08-24 10:30:57', 0),
(70, 9, '07eb3e49aa9096f9a67b4132bb96a6ddeafbef646c0b81fbf6c338bdfc13722b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 15:08:45', '2026-08-19 15:08:45', '2026-08-24 10:30:57', 0),
(71, 9, '9eb2edb39a770e85b75627fb25becda77fefdee6019893ee78e59c4939fc7e63', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 16:17:59', '2026-08-19 16:17:59', '2026-08-24 10:30:57', 0),
(72, 9, 'eca776b8f0d05eadfc6dbed19bf973d4be57e4d2efb9efa54f57837d9d0fdd83', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 16:39:09', '2026-08-19 16:39:09', '2026-08-19 16:40:11', 0),
(73, 9, 'ef39f6248c98791834a55107a0bb92e556bc2bf8930ebb75331250211034f0fe', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 22:24:44', '2026-08-19 22:24:44', '2026-08-19 22:24:52', 0),
(74, 1, 'd76b7ec9f7327d591879184edd6b17543c877b12034aaed33b81554c698db3d3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 22:25:46', '2026-08-19 22:25:46', NULL, 1),
(75, 1, '38321df5bc6590132e71419bfdc00f8318da10819ccf000d1bb4a88bd87d249e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-19 23:09:41', '2026-08-19 23:09:41', NULL, 1),
(76, 9, 'd49655cfacec13ced600c2b6f1f252a749c69b57db3af3de24a1f7cdb0343de6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-20 00:59:44', '2026-08-20 00:59:44', '2026-08-24 10:30:57', 0),
(77, 9, '77bfec1b4fb81bb28c2f27fb0359d215d1f25190c641a33f3dd59d7698e9f519', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-20 10:54:36', '2026-08-20 10:54:36', '2026-08-24 10:30:57', 0),
(78, 9, 'd3cfd646360480ac6e23734e47e8185b31045c4cf0128afaec5733c254354a87', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:42:57', '2026-08-21 02:42:57', '2026-08-24 10:30:57', 0),
(79, 9, 'f19a74a06b96b6adb1f05936d98fc1b330a191de877ad3998eb3dd361aba376e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:51:25', '2026-08-21 02:51:25', '2026-08-24 10:30:57', 0),
(80, 9, '2ea47c8ed0fc3bb4e876e81fb800a8c7a1c0f3d139a1a469d2f36a1fac807684', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-22 00:46:56', '2026-08-22 00:46:56', '2026-08-24 10:30:57', 0),
(81, 9, '35ca09949341ff47bb592886b51efd8d9103818279e907fcb34f12ab6143a82a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-23 03:52:50', '2026-08-23 03:52:50', '2026-08-23 03:54:26', 0),
(82, 1, '0af1651e9552a520ef3e2359bb3cd5ae84381b8a18631b0c083a8b420e6ae2d8', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 09:39:49', '2026-08-24 09:39:49', '2026-08-24 09:51:19', 0),
(83, 9, 'ea008d2dc74c13bf4357d81a5603493b885cd7c95e5ef6653b4cb7882e91f502', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 09:51:45', '2026-08-24 09:51:45', '2026-08-24 09:59:15', 0),
(84, 1, 'd33b924f07aeebdd2c4deb16a3458198c151e6b7814d36d2ce04dbedb5576b47', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 09:59:55', '2026-08-24 09:59:55', '2026-08-24 10:01:02', 0),
(85, 1, '4d276cee8653086649a79efcd69cd9040e998dd82e4a97f611c91ff82b4bd60d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 10:12:13', '2026-08-24 10:12:13', '2026-08-24 10:17:39', 0),
(86, 9, 'f71fab6a66656de8265b9b25f222f91cb85b79ad1c61b61d97258a915443ae05', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 10:30:03', '2026-08-24 10:30:03', '2026-08-24 10:31:34', 0),
(87, 9, '5e1fdf330069c6f7e1e9e4d784d51fd78b2e746b927faf5318f061326bffdefb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-24 10:32:10', '2026-08-24 10:32:10', '2026-08-24 10:32:29', 0),
(88, 9, 'f900544572cec80aa622e580c70fcfc5d0b4a2d06c0489f1eb8ad9525b27ffcf', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-25 00:50:12', '2026-08-25 00:50:12', NULL, 1),
(89, 1, '58d7f6a17e5327c2c0e6ab10483f08193a280131b59c4da15b526b607272b6a6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-25 09:17:57', '2026-08-25 09:17:57', '2026-08-25 10:01:43', 0),
(90, 9, 'c7e91910e0b83c2ae1363c86bbe428738b2bad92f525d9411c6625b60b959ca9', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-25 10:02:07', '2026-08-25 10:02:07', '2026-08-25 10:19:35', 0),
(92, 9, 'f7e2eb7664c4c26b1e2f89fcb97c2d51c82ff11b60c86a56609026841a87bdab', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-25 11:24:44', '2026-08-25 11:24:44', NULL, 1),
(93, 9, '3cf0ebbb62ca93f4a33d82522b443f5840261d504fa5a2d3953687f61ebc2011', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-27 23:02:04', '2026-08-27 23:02:04', NULL, 1),
(94, 9, '62ebdb1490c4ce6eb4fd81cbb24f617527dad85db1a7a006dcad138700d086ba', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 10:10:34', '2026-09-01 10:10:34', NULL, 1),
(95, 9, 'f18eceda1a88027966fe7c4a85c059fc38de2fe414a789803e50b394b892e5fa', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 11:05:51', '2026-09-01 11:05:51', NULL, 1),
(96, 9, '9f0d8e1e904f4df2699613876a7c0e39cc32a5aabf7bf84f5c0f92688c9a7fc5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.135.0 Chrome/148.0.7778.280 Electron/42.8.1 Safari/537.36', '2026-09-01 11:33:45', '2026-09-01 11:33:45', NULL, 1),
(97, 9, '14f0ff2c7cd58b53d95df236499431d1773259ad3f423402ec872ae10d44af98', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 12:03:49', '2026-09-01 12:03:49', NULL, 1),
(98, 9, '63790801de7a2c410e721d614e01dcc3d2e5210ea2dfb04e78f2887051031a1d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 13:01:16', '2026-09-01 13:01:16', NULL, 1),
(99, 9, '94707ebe1172a3b7b313401ba60801df4a156071cf221e3ca90b97ac0b29d705', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 13:57:18', '2026-09-01 13:57:18', '2026-09-01 13:59:28', 0),
(100, 1, '568a18b3393d3688f600bc0e92d4f5769f59a415a2a5206adecdb158ebf79902', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 13:59:54', '2026-09-01 13:59:54', '2026-09-01 14:00:42', 0),
(101, 9, 'f77b2f0d533ec1aa827eaf64c9a318b08f1ef0e035f1f280f4c08ccca409b64a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 14:01:02', '2026-09-01 14:01:02', '2026-09-01 14:24:33', 0),
(102, 1, '28a74f9b9281e180a7dc377d73f51a9b1a8ff76bc302b6be3891cafae921ee44', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 14:25:17', '2026-09-01 14:25:17', '2026-09-01 14:26:18', 0),
(103, 9, 'c6d91f5f651c5bb885e2695556720b95193308dfe2fa8a006e02584af6979508', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 15:01:06', '2026-09-01 15:01:06', '2026-09-01 15:01:32', 0),
(104, 1, '7066db92852e7f93d1838c2afe3826e55e43b78ab3fea68bf6291a8261a5b8e6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 15:02:13', '2026-09-01 15:02:13', '2026-09-01 15:05:44', 0),
(105, 9, 'f72b874462250be12a94a8dd6a3d5ebc7c40f09a495cab90b68c2cf31d5afb40', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 15:06:09', '2026-09-01 15:06:09', '2026-09-01 15:07:55', 0),
(106, 10, '285cd151fae6ac9c4207e3d43a95924ad6726500bac69c9da3f63b2712bcc926', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-01 15:08:26', '2026-09-01 15:08:26', '2026-09-01 15:09:38', 0),
(107, 9, '5588da073c1da203518e16c5598a15eeed27ceea979b01385d2053d28184710a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-02 10:17:10', '2026-09-02 10:17:10', NULL, 1),
(108, 9, '58b2387a98035152b1b1388d9bbc0e2d7c03d22537e5582ba8035508322dcb37', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 15:04:48', '2026-09-03 15:04:48', '2026-09-03 15:06:41', 0),
(109, 9, '96de90b5feb4986b5911e41d8e1a9c98a8fda4f744ffee2f4899b3a227025bf7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 21:02:00', '2026-09-03 21:02:00', '2026-09-03 21:04:47', 0),
(110, 1, '9d583658732d3062f42cb1c50e8c4527e19bee1db580eae29d1ea906f71fae58', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 21:05:34', '2026-09-03 21:05:34', '2026-09-03 21:08:11', 0),
(111, 9, '904fcd14a4bb98ff84a9284ce297dcc5a2b69d328c48f1b99a2b3f4e6a0accec', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 21:09:07', '2026-09-03 21:09:07', '2026-09-03 21:09:55', 0),
(112, 1, 'a04b965332b2e8b2af4d6698c8901fd6b99e2928ef8f17d3c0face76b9c6e8cb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 21:10:39', '2026-09-03 21:10:39', '2026-09-03 21:11:52', 0),
(113, 9, '144b09719258a36491441318366fd49b82afa2e10aab1944f7ddc3e42b3a3642', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 21:12:18', '2026-09-03 21:12:18', '2026-09-03 22:34:28', 0),
(114, 10, '6182913fa2b2b793be58ed5193794386fe9b35eed3161c4744f210af2135373b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-03 22:34:51', '2026-09-03 22:34:51', '2026-09-03 22:54:50', 0),
(115, 1, '177e91a60b3fdaaef84cb85f9d45a2ce3b31d6e485d24613596f7f44d3ab33ec', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-04 20:59:16', '2026-09-04 20:59:16', NULL, 1),
(116, 1, '388f312a6fe6defa00096d69884c535b6e8a6a4f12092a87d3317aee50e710ba', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-04 21:45:00', '2026-09-04 21:45:00', NULL, 1),
(117, 1, '558acfe3d0fc8b5ec8a476c426b019c05d66150d638b66ec15a5db4407d43991', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-04 23:48:01', '2026-09-04 23:48:01', NULL, 1),
(118, 1, '1119f21b060c516f893df6580aff1d35b99ae5bef86ea0a656c6b946fe6288b7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-05 23:57:35', '2026-09-05 23:57:35', NULL, 1),
(119, 1, 'a0806c5818bfcb490b6f4dbd0dce14feeabf22c4dcc88376100288c9133793ca', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-06 17:21:05', '2026-09-06 17:21:05', NULL, 1),
(120, 1, '1a71f8d68f009e1622e5f6f84813be2ba679402ec029607e5b81976a1dd26b2f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-06 18:29:38', '2026-09-06 18:29:38', NULL, 1),
(121, 1, 'eec5f7c349094daab24d8c443e65ef5ef4881b56622bbb28489df92b8363c20a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-06 19:33:50', '2026-09-06 19:33:50', '2026-09-06 19:39:12', 0),
(122, 10, '5bef4e172be6bacefa8d2728bf8b54b60334500e3a50eacc57509917a907c887', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-06 19:41:20', '2026-09-06 19:41:20', '2026-09-06 19:51:01', 0),
(123, 1, '17e6c44960ab48edc2a193572f4203497df146bef3684ffb82728fd5bb5df819', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-06 19:52:01', '2026-09-06 19:52:01', NULL, 1),
(124, 1, '668e824b381542839af934acfb76d3b354eb8e60a9d6664d5085e5665cd5c31e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-07 22:33:58', '2026-09-07 22:33:58', NULL, 1),
(125, 9, '8280ab511b732fc5db3e3fb9f054ff8d49837981d95ff7650628f19d55974c52', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-07 22:58:08', '2026-09-07 22:58:08', '2026-09-07 23:17:34', 0),
(126, 1, 'f5eb8ebf8cbe71c2610dc96a6f43b41b93c7f64fe0e26d0c82e3accf6611b97e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-07 23:18:09', '2026-09-07 23:18:09', '2026-09-08 00:01:30', 0),
(127, 9, '61c40e32320bbeb633990b4fcef66e29d8403110d127704264f7f0dfca4efd64', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 00:02:07', '2026-09-08 00:02:07', '2026-09-08 00:28:30', 0),
(128, 11, '6d41aa69018295660a8adc4313e4bcdb3cc45aaf871cd2928b2a72e78ff14803', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 00:30:45', '2026-09-08 00:30:45', '2026-09-08 00:36:53', 0),
(129, 1, '5e56d98ce0f9216e3dcd628ff11586eaacbc608f1bbdb89b35ebcd7afab71c64', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 09:02:59', '2026-09-08 09:02:59', '2026-09-08 09:10:25', 0),
(130, 11, '59402ace426fbe7a5a71b8909a94b502034ec15a048b52a770c13c902335750d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 09:11:03', '2026-09-08 09:11:03', '2026-09-08 09:28:07', 0),
(131, 1, '107a13b6a7260deef350ad683b24242aff704ac296ca1efac701a18372246718', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 09:28:39', '2026-09-08 09:28:39', '2026-09-08 09:44:01', 0),
(132, 11, '032ede16969d8976a39bb7d734fbd9b62ec45425fe368a279355643b2f77cf73', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 09:50:14', '2026-09-08 09:50:14', '2026-09-08 09:56:42', 0),
(133, 11, '76f0e3a25f79d03aa25b730358449d320a09a2c1951784b9f195f48c5517ff5f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 10:47:20', '2026-09-08 10:47:20', '2026-09-08 10:56:16', 0),
(134, 1, '034c13a1a3d1956757b2aacb3a1828ee84cb79f691dc07078cf2079fa665ad1f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 10:56:43', '2026-09-08 10:56:43', '2026-09-08 11:45:35', 0),
(135, 9, '97ef8d64a80d94cca7d4953315568979082d5396b4703dd8ea9d3b2e8af0acd8', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 11:46:06', '2026-09-08 11:46:06', '2026-09-08 11:49:49', 0),
(136, 1, 'c391483df5bbf5f07736d5182f78580e8e89c4fec10bab9959e561290e20c813', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 11:50:26', '2026-09-08 11:50:26', '2026-09-08 11:52:08', 0),
(137, 11, '41aa4afa12a11d53cfe48a976c12b1bd1e81ccc4a956cc85f7e23a4b14cb59e7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-08 11:52:30', '2026-09-08 11:52:30', '2026-09-08 12:05:34', 0),
(138, 1, '6dadab739629d989e32fafa9b6292a7c5de7d19aee31f3cd60a288080fbfbace', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 01:59:16', '2026-09-09 01:59:16', NULL, 1),
(139, 9, 'bf3b5c1f290571795d178a02f48c77301893fe43532b560bbeef3fac6217ba52', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 11:01:54', '2026-09-09 11:01:54', NULL, 1),
(140, 9, '58fa5bfad65acdd083d83e36e5028896ed71f1ba2264e58297102c6b3f0f1f7e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 11:46:48', '2026-09-09 11:46:48', NULL, 1),
(141, 9, 'd06c2568431e6bf44a779a95683dd54e1ebb25631ae34022284feb7ac19d3966', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 13:23:24', '2026-09-09 13:23:24', '2026-09-09 13:46:06', 0),
(142, 1, '179c57f2c3adac6e8b38aa449a07bfabf8951b153e2e0ea40288079ed9c7881d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 13:56:48', '2026-09-09 13:56:48', '2026-09-09 14:00:01', 0),
(143, 10, '21eb96ba6c21263c23f97e76d49748361c4c4f3acf5fd96beaa1e67046f87d9d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 14:00:30', '2026-09-09 14:00:30', NULL, 1),
(144, 9, '0b25aa66718ee977b45c3b285cfcef34627a80df51c1fc9105b88ffb69f06f5f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 15:16:36', '2026-09-09 15:16:36', '2026-09-09 15:24:29', 0),
(145, 9, '998fcaa47c830e481f3f0c42889c79835a54af4cc6794ea065a798a3cc91aedd', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 15:27:34', '2026-09-09 15:27:34', '2026-09-09 15:27:57', 0),
(146, 1, 'c1d13aed08620b53bdd051022fc88be0c9e2fdb464446dc72234ef38e175fc6b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-09 15:28:46', '2026-09-09 15:28:46', NULL, 1),
(147, 1, '546876aa28ce6f79cc0df59c604ed4f36ccc7c29c8b8bc401c31cbaddc166f97', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-10 01:32:17', '2026-09-10 01:32:17', NULL, 1),
(148, 9, '1f795c5cddb8651c9b234a4b6728283c83c782281b08aba1c3d4e8ec145a9110', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-10 09:57:37', '2026-09-10 09:57:37', NULL, 1),
(149, 1, '025b5f877f69e9fdfc75f6289ad36cff29d8a045cd3cc4e4537c2d7ee9256638', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-10 10:41:01', '2026-09-10 10:41:01', NULL, 1),
(150, 1, 'a1ba9dbef4bb571899b060df7dbc4a3706d579e090d22d949f00bfc508302dbb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-10 11:12:07', '2026-09-10 11:12:07', NULL, 1),
(151, 1, 'd380641f2b386404d202d1004039f04213bab53e42e16d324ea8e8e59526536e', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-10 11:47:46', '2026-09-10 11:47:46', NULL, 1),
(152, 1, '7938c61a4f7fa877cf7cc63f3454e79fcd5232a6981dc595fdf224efed6fc3e3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 09:17:36', '2026-09-11 09:17:36', NULL, 1),
(153, 1, '3d4eb7eb09a4d9fa5c273d013da8e116264082aef53084af1f69587c1fcf3195', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 10:29:13', '2026-09-11 10:29:13', '2026-09-11 11:57:44', 0),
(154, 10, 'a9eeb7937517807fdec89211a35dab7b7da4fdfe88cc9ed6a9c2943c188e018f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 11:58:17', '2026-09-11 11:58:17', '2026-09-11 12:08:46', 0),
(155, 9, '16dbf0554f76a04ef61e8085028ec5ba18d3dc033464bf9dabcc403021b955f2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 12:09:07', '2026-09-11 12:09:07', '2026-09-11 12:10:46', 0),
(156, 1, '1c421cac66a423dab9a8a56ed4b122281fc472e93ccdea4d233d371360444e7f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 12:11:11', '2026-09-11 12:11:11', '2026-09-11 12:12:45', 0),
(157, 10, '1c562065017d426b43b674bcd94f9475a6474a8418baf10689570637548c1086', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 12:13:05', '2026-09-11 12:13:05', '2026-09-11 12:20:18', 0),
(158, 1, '0171d7ddcf9fe38a5bba4bffb2068ff68889cfd458f12e306d3924510844ade8', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 12:20:57', '2026-09-11 12:20:57', NULL, 1),
(159, 1, '319e9adcef9e203d271e7f25b9ea62915fb55b45126702ed4e3e22d38de9c2a4', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 13:35:51', '2026-09-11 13:35:51', NULL, 1),
(160, 1, 'ec4eb4cff008dd1471f000a5758b2189c4935efabfeab8543925a62c7c2c0fa4', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-11 14:36:01', '2026-09-11 14:36:01', NULL, 1),
(161, 1, '4f443fce54586a0dc1770f8ae8ab258812a900aa9fc65276e18405189d176389', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-12 15:31:22', '2026-09-12 15:31:22', NULL, 1),
(162, 1, 'ddd398788c21bae79f2a6588a2a7bc8cc7ec6d4d0ee207edcb3f8f2874b338af', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-12 16:28:43', '2026-09-12 16:28:43', '2026-09-12 17:43:36', 0),
(163, 1, 'b23e22c7c91dc509bf518e57cdad89ddd6521c792165456a99e6898173a4acad', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-13 16:24:16', '2026-09-13 16:24:16', NULL, 1),
(164, 1, 'a2d63dc1a640b60f9746c70083b60af6b2b01b27bbe3da3cf18137e2823ee467', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-13 17:19:41', '2026-09-13 17:19:41', NULL, 1),
(165, 1, '5124350e7214ac8fdfb87a45f1b25bd125fbe3d40611b480388863d101c9f0c7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-13 19:13:03', '2026-09-13 19:13:03', NULL, 1),
(166, 10, 'e0b24183a73736adbdf3100e7876b6ed97e14999780a402a62a2ef7ff955cda1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 09:10:39', '2026-09-14 09:10:39', '2026-09-14 09:22:23', 0),
(167, 1, '063ee991f656bb5403b583af0a7446e518a9fecbf6834c1f869a07180a1d8b94', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 09:23:17', '2026-09-14 09:23:17', '2026-09-14 09:58:38', 0),
(168, 10, '2427e37d445beaeae89ca484ed3f4cd253956a002e1449d4818202b6f38de39b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 09:59:08', '2026-09-14 09:59:08', '2026-09-14 10:02:33', 0),
(169, 1, '3a51e0298b3d06eabff5f27fd60c1607094acead9580e89a59c13eb6769e6172', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 10:03:01', '2026-09-14 10:03:01', '2026-09-14 10:04:14', 0),
(170, 10, '489a778fb47764b77fd3e1def1580ebb15f62bc3f93c8ada1d236fe0d6e8571d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 10:34:28', '2026-09-14 10:34:28', '2026-09-14 10:41:08', 0),
(171, 1, 'bef4d171c72740f2def595eb8cb75cffca434ae31f8e14b8c0a87c4dd1d75330', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 10:41:44', '2026-09-14 10:41:44', '2026-09-14 11:00:35', 0),
(172, 10, 'dcf7b237403ffb2d263a2a9e98edfac870e7487b9eee2fab67e04b32606678fa', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 11:00:50', '2026-09-14 11:00:50', '2026-09-14 11:01:55', 0),
(173, 1, '310584d1e662c70d45ec28f95ca470c04969d758d980a3418460d86facdce93d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 11:02:29', '2026-09-14 11:02:29', NULL, 1),
(174, 1, '22866d4e19389e42e7fd834d897b02d5046da59f2afc0bbcc5ca74edc04568e2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 12:18:04', '2026-09-14 12:18:04', '2026-09-14 14:05:24', 0),
(175, 9, '65d6b1ab08af1ea80b0a6cd856f45c55cbafbf2727b3cb88e35b853ceace596d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 14:05:50', '2026-09-14 14:05:50', NULL, 1),
(176, 9, '23ce273ad0798f246b3d06e4c5f82b3a59e7c736582aa23700f66dcbeff741f1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 15:07:49', '2026-09-14 15:07:49', '2026-09-14 15:28:29', 0),
(177, 1, 'b19ecd620bf369f2c385da82807670a7135065d219e4483e2ca304958a69caae', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 15:29:05', '2026-09-14 15:29:05', NULL, 1),
(178, 9, 'b3964f4a298b0c0baf7f7e34c7a351bd4fc3dfe014ff9b76eef990d8ab4f4229', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-14 16:35:12', '2026-09-14 16:35:12', NULL, 1),
(179, 1, '45275a102445faa9fd9fed2663bd2168f3370191a2cfe5f095303293a3c8e0f5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-15 09:36:20', '2026-09-15 09:36:20', NULL, 1),
(180, 1, '52e1bdd596276b3bc8a0c67adf12ef28aa53199d7e5afe9fa681d2c789ff71fb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-15 10:40:39', '2026-09-15 10:40:39', NULL, 1),
(181, 1, '31963a7a79c9c6d23e2fb726e33be3e72d99ede1c3ca3f422c1636bbaaed6a73', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-15 11:47:11', '2026-09-15 11:47:11', NULL, 1),
(182, 1, '423abd335152b980d7d5234ff37cd19401d97d15dfbd9be02ee70be230c50a50', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-15 14:12:45', '2026-09-15 14:12:45', NULL, 1),
(183, 1, '4e50a44be33000c318e645fd70774f2cd94ba2ccd6fdac8831394cec5c3c32af', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-15 15:24:45', '2026-09-15 15:24:45', NULL, 1),
(184, 1, '89af00319d121b47d99a87e5c66390048ece109761c555500102fa766c27ae51', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-16 09:46:52', '2026-09-16 09:46:52', NULL, 1),
(185, 1, '867d8289729b5cad6a34784c430d797c0dafdbdd1212bba007980ebf8ce73e44', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 02:04:23', '2026-09-17 02:04:23', NULL, 1),
(186, 1, 'a10db037bdfe9e6f4a6604a8573f130a17f891adb73af0390c36b2beeaec7259', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 10:00:44', '2026-09-17 10:00:44', NULL, 1),
(187, 1, '7216fd5c2e55ba8b8d27d854dd5ea598dd6f6ef4753e60e43d4b6fd1a2f10f8a', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 13:15:06', '2026-09-17 13:15:06', '2026-09-17 13:16:45', 0),
(188, 1, '6d586f617b29eb565694d53907edebcb7b64674ced99bbfae3d374e5f9dbf5a2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 13:18:53', '2026-09-17 13:18:53', '2026-09-17 13:21:54', 0),
(189, 1, '1b88aa412b199f0b5e42948b562a1c5a7e928ca84c154631343173880768ee5d', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 13:24:16', '2026-09-17 13:24:16', NULL, 1);
INSERT INTO `user_sessions` (`id`, `user_id`, `session_hash`, `ip_address`, `user_agent`, `login_time`, `last_activity`, `logout_time`, `is_active`) VALUES
(190, 1, '7c4cdd0d81f27416e18ae10031dde4e16fa0d1d1fcf0c61c4bd553d34fa064ac', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-17 14:09:59', '2026-09-17 14:09:59', NULL, 1),
(191, 1, '93057b52095abc9fc23e2e57e063c516615f014689d1ee7e52fd3ad9f400a7dc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-18 10:30:45', '2026-09-18 10:30:45', NULL, 1),
(192, 1, '6fb720b59780b902933dba9d3a63e42c94c2707efa2191cd8ef7a63ac88d54eb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36', '2026-09-18 13:09:57', '2026-09-18 13:09:57', NULL, 1),
(193, 1, 'e628c45b7d2063948b8e434125c81ff238b06683354225f76224f3f752129d0b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-19 16:29:27', '2026-09-19 16:29:27', NULL, 1),
(194, 1, 'dd4330eff167f2fd3f306c8d140a9822f1d5dd5ffbb1da28c3a7faf01ac4e45c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-19 16:30:57', '2026-09-19 16:30:57', NULL, 1),
(195, 1, '5dbd5c2b65cf4bd9ba4c2e01b5b9f2ab292d0d375a6e8681455102e1cb8222a0', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-19 17:33:46', '2026-09-19 17:33:46', NULL, 1),
(196, 1, '7a24a12b309e5239e6fce2e9721882f4fc6f83db1d7d68047dddc7a645c00f3b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-20 09:01:01', '2026-09-20 09:01:01', NULL, 1),
(197, 1, 'c59698ac410e2bf7f20a59f44fa15c8b7d061462feb26a3da3a2cd15b50173fc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-20 09:36:46', '2026-09-20 09:36:46', NULL, 1),
(198, 1, 'a5f209ec0d6526e9a19dbafa1a3850cb83081a1ead1926f8ee047236f873eea1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36', '2026-09-20 12:17:21', '2026-09-20 12:17:21', NULL, 1),
(199, 1, '01f3fc286ed5b462cf3813bfa7ba27311fd2b2a530abe322512bfe175a940931', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-15 10:00:07', '2026-10-15 10:00:07', '2026-10-15 10:56:00', 0),
(200, 5, '8ac79d0b0cd77a6c08eff97faadcbcafad66c0f7ac22a253e83a7590f54b31d7', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-15 10:56:23', '2026-10-15 10:56:23', '2026-10-15 11:36:01', 0),
(201, 7, '77badf6a472dd0120e9d5fb4e27ddef780f64e53c2e2120eedfd470835228409', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-15 11:37:40', '2026-10-15 11:37:40', NULL, 1),
(202, 9, 'ff099830122befcbba785d8897024e62f80f777702af87292b69e3c2031099e3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 09:01:42', '2026-10-28 09:01:42', '2026-10-28 09:28:37', 0),
(203, 1, 'd8f581e100862450bfd3bb7146de2180084b6be2c66ad9f5573984fc897642ce', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 09:28:55', '2026-10-28 09:28:55', NULL, 1),
(204, 1, '71320d8b957290841c449175884fa4f4673ce82448f89a9d42d818e866ebc405', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 10:12:59', '2026-10-28 10:12:59', '2026-10-28 11:01:53', 0),
(205, 9, 'de7cb97b9846b425173e0ca7e2e5793eee336aa246a244c52c972ea343c69d50', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 11:02:20', '2026-10-28 11:02:20', '2026-10-28 11:56:45', 0),
(206, 1, '160bfd6ce3cff92f4be7de21a19dfe00f645e618a6d01ece04a706c828dfcfdf', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 11:57:04', '2026-10-28 11:57:04', '2026-10-28 12:53:30', 0),
(207, 9, '8dbcdb2547c7c727df4eee6b04f361ef1e6ab541ad4583e4d19b6f96dec23ce2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 12:53:48', '2026-10-28 12:53:48', '2026-10-28 13:28:32', 0),
(208, 1, '72dccee6c398941ce4521a2a483f016d3afe4db01f0b76fe617edf57f2546675', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 13:28:45', '2026-10-28 13:28:45', '2026-10-28 13:31:17', 0),
(209, 1, '07d42bb033949117626258f54465ce40da1aaafb0f788fba0c3ca4e48722bd4b', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 13:31:48', '2026-10-28 13:31:48', '2026-10-28 13:34:00', 0),
(210, 9, 'e727d5002c8ca2884149c9236186e3bddae066335212ac746ca181dea18eb08f', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-28 13:34:15', '2026-10-28 13:34:15', '2026-10-28 13:38:41', 0),
(211, 9, 'd0facead4125e03bc849a92cdf5fd840f973a6a9f8844747b7d3fa0d876982e4', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-29 10:42:39', '2026-10-29 10:42:39', '2026-10-29 10:59:37', 0),
(212, 9, '1038295e6b2279b3a3b25243af7e56aaa3c3ee73054ad7470f463a1d39608c72', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Code/1.143.1 Chrome/150.0.7871.250 Electron/43.7.7 Safari/537.36', '2026-10-29 10:49:44', '2026-10-29 10:49:44', NULL, 1),
(213, 1, '4fa9692fcb10ac37abcdbc53aa986656c18d9fd3d2ed162b9f14118fe7b05988', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-29 11:00:25', '2026-10-29 11:00:25', '2026-10-29 11:03:39', 0),
(214, 9, 'da0f65babffafe39c6df6d082a2c0be2ce1bcdd72bba3064dc4a5b3d81e5b885', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-29 11:04:20', '2026-10-29 11:04:20', '2026-10-29 11:17:24', 0),
(215, 1, '6ada22d074a9577b21a86192c878f1c242b49b2420590fde2602319eff365402', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-29 11:17:51', '2026-10-29 11:17:51', '2026-10-29 11:49:41', 0),
(216, 9, '82f262e10fffc28ba299d06aeb6aa5c72a237739bf7ffb75c0906886c8c45601', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-29 11:50:02', '2026-10-29 11:50:02', NULL, 1),
(217, 9, 'c72a059da1c342f99024c085e08ba9816c36e81fd4f46daf2ea3213f51b038e8', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-30 09:45:11', '2026-10-30 09:45:11', '2026-10-30 10:42:24', 0),
(218, 11, 'b3d018eb20f3340da4bc545677777e3b16e11398d60c6e90bbcc72fdba28efe3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-30 10:42:52', '2026-10-30 10:42:52', '2026-10-30 10:44:15', 0),
(219, 12, '7a4631723e384ac9d357dbcabc30fa0fb6ed2e63d2887ff630dab2afcd2c2f4c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-10-30 10:50:11', '2026-10-30 10:50:11', '2026-10-30 11:29:23', 0),
(220, 9, '521496e4e6a9347b6e0dd6976a852e58662da36aefaaf292fb9f7cb6447babf1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-11-02 06:04:49', '2026-11-02 06:04:49', NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `user_settings`
--

CREATE TABLE `user_settings` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `setting_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_experience`
--

CREATE TABLE `work_experience` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `job_title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `company` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_experience`
--

INSERT INTO `work_experience` (`id`, `user_id`, `job_title`, `company`, `start_date`, `end_date`, `is_current`, `description`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 9, 'Junior Software Developer', 'IT Consulting Ltd (Pty)', '2025-06-12', '2026-06-30', 0, 'Developed and maintained web-based applications using HTML, CSS, JavaScript, PHP, and MySQL, delivering new features and enhancements based on business and user requirements. Wrote, tested, debugged, and maintained application code to ensure software quality, functionality, and performance across development and production environments. Diagnosed and resolved application bugs, implemented fixes, and provided ongoing application support to improve system reliability and reduce recurring issues. Designed, developed, and managed MySQL databases, creating SQL queries and ensuring efficient integration between back-end databases and front-end applications. Collaborated with developers, project managers, and stakeholders throughout the Software Development Life Cycle (SDLC) to deliver projects on time. Used Git for version control, code management, and team collaboration during software development. Assisted with project-related tasks and collaborate with team members to support successful project delivery.', 1, '2026-08-06 13:19:13', '2026-08-06 13:20:03'),
(2, 10, 'Software Developer', 'Investhood IT (Pty) Ltd', '2020-01-11', '2026-06-29', 0, '-Develop and maintain web-based applications using HTML5, CSS3, JavaScript, PHP, and MySQL, delivering new features and enhancements based on business and user requirements.\n-Write, test, debug, and maintain application code to ensure software quality, functionality, and performance across development and production environments.\n-Diagnose and resolve application bugs, implement fixes, and provide ongoing application support to improve system reliability and reduce recurring issues.\n-Design, develop, and manage MySQL databases, creating SQL queries and ensuring efficient integration between back-end databases and front-end applications.\n-Collaborate with developers, project managers, and stakeholders throughout the Software Development Life Cycle (SDLC) to deliver projects on time.\n-Use Git and GitHub for version control, code management, and team collaboration during software development.\n-Assist with project-related tasks and collaborate with team members to support successful project delivery', 1, '2026-09-11 10:18:22', '2026-09-11 10:19:59');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_notifications`
--
ALTER TABLE `admin_notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_admin_notification_event` (`dedupe_key`),
  ADD KEY `idx_admin_notifications_feed` (`created_at`),
  ADD KEY `idx_admin_notifications_category` (`category`,`created_at`);

--
-- Indexes for table `admin_notification_state`
--
ALTER TABLE `admin_notification_state`
  ADD PRIMARY KEY (`notification_id`,`admin_id`),
  ADD KEY `idx_admin_notif_state_admin` (`admin_id`,`is_read`,`is_hidden`);

--
-- Indexes for table `applications`
--
ALTER TABLE `applications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_applications_candidate_opportunity` (`candidate_id`,`opportunity_id`),
  ADD KEY `idx_applications_candidate` (`candidate_id`,`status`),
  ADD KEY `idx_applications_opportunity` (`opportunity_id`),
  ADD KEY `idx_applications_status` (`status`),
  ADD KEY `idx_applications_created` (`created_at`);

--
-- Indexes for table `application_documents`
--
ALTER TABLE `application_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_app_docs_application_type` (`application_id`,`document_type`),
  ADD KEY `idx_app_docs_application` (`application_id`),
  ADD KEY `idx_app_docs_type` (`document_type`);

--
-- Indexes for table `application_responses`
--
ALTER TABLE `application_responses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_app_responses_application_question` (`application_id`,`question_id`),
  ADD KEY `idx_app_responses_application` (`application_id`),
  ADD KEY `idx_app_responses_question` (`question_id`);

--
-- Indexes for table `application_status_history`
--
ALTER TABLE `application_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_history_application` (`application_id`,`created_at`),
  ADD KEY `idx_history_actor` (`changed_by`),
  ADD KEY `idx_history_new_status` (`new_status`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_logs_user` (`user_id`),
  ADD KEY `idx_audit_logs_action` (`action`),
  ADD KEY `idx_audit_logs_record` (`record_type`,`record_id`),
  ADD KEY `idx_audit_logs_time` (`created_at`);

--
-- Indexes for table `availability_statuses`
--
ALTER TABLE `availability_statuses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_availability_statuses_slug` (`slug`),
  ADD KEY `idx_availability_statuses_active` (`is_active`);

--
-- Indexes for table `candidate_attendance`
--
ALTER TABLE `candidate_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_att_session` (`cohort_id`,`user_id`,`session_date`,`session_title`),
  ADD KEY `idx_att_cohort_date` (`cohort_id`,`session_date`),
  ADD KEY `idx_att_user` (`user_id`,`session_date`);

--
-- Indexes for table `candidate_learning_assignments`
--
ALTER TABLE `candidate_learning_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_assign_programme_candidate` (`programme_id`,`candidate_id`),
  ADD KEY `idx_assign_candidate` (`candidate_id`,`status`);

--
-- Indexes for table `candidate_lesson_progress`
--
ALTER TABLE `candidate_lesson_progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_progress_assignment_lesson` (`assignment_id`,`lesson_id`),
  ADD KEY `idx_progress_assignment` (`assignment_id`,`completed`);

--
-- Indexes for table `candidate_notifications`
--
ALTER TABLE `candidate_notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_candidate_notification_event` (`user_id`,`dedupe_key`),
  ADD KEY `idx_candidate_notifications_feed` (`user_id`,`is_read`,`created_at`),
  ADD KEY `idx_candidate_notifications_category` (`user_id`,`category`,`created_at`);

--
-- Indexes for table `candidate_profiles`
--
ALTER TABLE `candidate_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_candidate_profiles_user` (`user_id`),
  ADD KEY `idx_candidate_profiles_availability` (`availability_status_id`),
  ADD KEY `idx_candidate_profiles_active` (`is_active`);

--
-- Indexes for table `candidate_saved_opportunities`
--
ALTER TABLE `candidate_saved_opportunities`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_candidate_opportunity` (`candidate_id`,`opportunity_id`),
  ADD KEY `idx_candidate_saved_candidate` (`candidate_id`),
  ADD KEY `idx_candidate_saved_opportunity` (`opportunity_id`);

--
-- Indexes for table `candidate_skills`
--
ALTER TABLE `candidate_skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_candidate_skills_user_skill` (`user_id`,`skill_id`),
  ADD KEY `idx_candidate_skills_skill` (`skill_id`),
  ADD KEY `idx_candidate_skills_verification` (`verification_status`);

--
-- Indexes for table `certifications`
--
ALTER TABLE `certifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_certifications_user` (`user_id`),
  ADD KEY `idx_certifications_verification` (`verification_status`);

--
-- Indexes for table `cohorts`
--
ALTER TABLE `cohorts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cohorts_programme_name` (`programme_id`,`name`),
  ADD KEY `idx_cohorts_status` (`status`),
  ADD KEY `idx_cohorts_start` (`start_date`),
  ADD KEY `idx_cohorts_close` (`application_close_date`),
  ADD KEY `idx_cohorts_province` (`province`),
  ADD KEY `idx_cohorts_delivery` (`delivery_mode`),
  ADD KEY `fk_cohorts_created_by` (`created_by`),
  ADD KEY `idx_cohorts_supervisor` (`supervisor_id`);

--
-- Indexes for table `cohort_documents`
--
ALTER TABLE `cohort_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cohort_docs_cohort_name` (`cohort_id`,`document_name`),
  ADD KEY `idx_cohort_docs_cohort` (`cohort_id`);

--
-- Indexes for table `cohort_eligibility`
--
ALTER TABLE `cohort_eligibility`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cohort_elig_cohort` (`cohort_id`);

--
-- Indexes for table `cohort_participants`
--
ALTER TABLE `cohort_participants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cohort_participants_cohort_user` (`cohort_id`,`user_id`),
  ADD KEY `idx_cohort_participants_cohort` (`cohort_id`,`status`),
  ADD KEY `idx_cohort_participants_user` (`user_id`);

--
-- Indexes for table `cohort_skills`
--
ALTER TABLE `cohort_skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cohort_skills_cohort_name_cat` (`cohort_id`,`skill_name`,`skill_category`),
  ADD KEY `idx_cohort_skills_cohort` (`cohort_id`),
  ADD KEY `idx_cohort_skills_category` (`skill_category`);

--
-- Indexes for table `cohort_workflow`
--
ALTER TABLE `cohort_workflow`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cohort_workflow_cohort_stage` (`cohort_id`,`stage`),
  ADD KEY `idx_cohort_workflow_cohort` (`cohort_id`);

--
-- Indexes for table `consents`
--
ALTER TABLE `consents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_consents_user_purpose` (`user_id`,`purpose`),
  ADD KEY `idx_consents_status` (`status`),
  ADD KEY `idx_consents_purpose` (`purpose`);

--
-- Indexes for table `course_lessons`
--
ALTER TABLE `course_lessons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_course_lessons_programme` (`programme_id`,`lesson_order`);

--
-- Indexes for table `deletion_requests`
--
ALTER TABLE `deletion_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_deletion_req_user` (`user_id`,`status`);

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documents_user` (`user_id`),
  ADD KEY `idx_documents_type` (`document_type`),
  ADD KEY `idx_documents_verification` (`verification_status`),
  ADD KEY `fk_documents_uploader` (`uploaded_by`);

--
-- Indexes for table `email_verifications`
--
ALTER TABLE `email_verifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email_verifications_token` (`token_hash`),
  ADD KEY `idx_email_verifications_user` (`user_id`),
  ADD KEY `idx_email_verifications_expiry` (`expires_at`);

--
-- Indexes for table `interviews`
--
ALTER TABLE `interviews`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_interviews_application_date` (`application_id`,`interview_date`,`start_time`),
  ADD KEY `idx_interviews_application` (`application_id`),
  ADD KEY `idx_interviews_interviewer` (`interviewer_id`),
  ADD KEY `idx_interviews_date` (`interview_date`),
  ADD KEY `idx_interviews_status` (`status`),
  ADD KEY `idx_interviews_type` (`interview_type`),
  ADD KEY `idx_interviews_created_by` (`created_by`),
  ADD KEY `fk_interviews_cancelled_by` (`cancelled_by`);

--
-- Indexes for table `interview_feedback`
--
ALTER TABLE `interview_feedback`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_interview_feedback_interview` (`interview_id`),
  ADD KEY `idx_interview_feedback_application` (`application_id`),
  ADD KEY `idx_interview_feedback_interviewer` (`interviewer_id`),
  ADD KEY `idx_interview_feedback_recommendation` (`recommendation`);

--
-- Indexes for table `interview_status_history`
--
ALTER TABLE `interview_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_interview_status_history_interview` (`interview_id`),
  ADD KEY `idx_interview_status_history_changed_by` (`changed_by`);

--
-- Indexes for table `learning_programmes`
--
ALTER TABLE `learning_programmes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_learning_programmes_slug` (`slug`),
  ADD KEY `idx_learning_programmes_category_status` (`category`,`status`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_login_attempts_ip` (`ip_address`,`successful`,`attempted_at`),
  ADD KEY `idx_login_attempts_user` (`user_id`),
  ADD KEY `idx_login_attempts_time` (`attempted_at`);

--
-- Indexes for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notif_pref_user_cat` (`user_id`,`category`),
  ADD KEY `idx_notif_pref_user` (`user_id`);

--
-- Indexes for table `offers`
--
ALTER TABLE `offers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_offers_application` (`application_id`,`status`),
  ADD KEY `idx_offers_candidate` (`candidate_id`),
  ADD KEY `idx_offers_status` (`status`),
  ADD KEY `idx_offers_programme` (`programme_id`),
  ADD KEY `idx_offers_cohort` (`cohort_id`),
  ADD KEY `idx_offers_expiry` (`expiry_date`),
  ADD KEY `fk_offers_opportunity` (`opportunity_id`),
  ADD KEY `fk_offers_issued_by` (`issued_by`),
  ADD KEY `fk_offers_created_by` (`created_by`);

--
-- Indexes for table `offer_notifications`
--
ALTER TABLE `offer_notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_offer_notification_event` (`offer_id`,`candidate_id`,`notification_type`),
  ADD KEY `idx_offer_notifications_candidate` (`candidate_id`,`is_read`,`created_at`),
  ADD KEY `idx_offer_notifications_offer` (`offer_id`);

--
-- Indexes for table `offer_status_history`
--
ALTER TABLE `offer_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_offer_status_history_offer` (`offer_id`,`created_at`),
  ADD KEY `idx_offer_status_history_new_status` (`new_status`),
  ADD KEY `idx_offer_status_history_changed_by` (`changed_by`);

--
-- Indexes for table `opportunities`
--
ALTER TABLE `opportunities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_opportunities_status` (`status`),
  ADD KEY `idx_opportunities_type` (`type`),
  ADD KEY `idx_opportunities_programme` (`programme_id`),
  ADD KEY `idx_opportunities_cohort` (`cohort_id`),
  ADD KEY `idx_opportunities_open` (`application_open_date`),
  ADD KEY `idx_opportunities_close` (`application_close_date`),
  ADD KEY `idx_opportunities_province` (`province`),
  ADD KEY `idx_opportunities_created_by` (`created_by`);

--
-- Indexes for table `opportunity_applications`
--
ALTER TABLE `opportunity_applications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_candidate_opportunity_app` (`candidate_id`,`opportunity_id`),
  ADD KEY `idx_app_candidate` (`candidate_id`),
  ADD KEY `idx_app_opportunity` (`opportunity_id`);

--
-- Indexes for table `opportunity_documents`
--
ALTER TABLE `opportunity_documents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_opp_docs_opp_name` (`opportunity_id`,`document_name`),
  ADD KEY `idx_opp_docs_opportunity` (`opportunity_id`);

--
-- Indexes for table `opportunity_eligibility`
--
ALTER TABLE `opportunity_eligibility`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_opp_elig_opportunity` (`opportunity_id`);

--
-- Indexes for table `opportunity_questions`
--
ALTER TABLE `opportunity_questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_opp_questions_opportunity` (`opportunity_id`),
  ADD KEY `idx_opp_questions_section` (`section`);

--
-- Indexes for table `opportunity_responsibilities`
--
ALTER TABLE `opportunity_responsibilities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_opp_resp_opportunity` (`opportunity_id`),
  ADD KEY `idx_opp_resp_type` (`type`);

--
-- Indexes for table `opportunity_skills`
--
ALTER TABLE `opportunity_skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_opp_skills_opp_name_cat` (`opportunity_id`,`skill_name`,`skill_category`),
  ADD KEY `idx_opp_skills_opportunity` (`opportunity_id`),
  ADD KEY `idx_opp_skills_category` (`skill_category`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  ADD KEY `idx_password_resets_user` (`user_id`),
  ADD KEY `idx_password_resets_expiry` (`expires_at`);

--
-- Indexes for table `placements`
--
ALTER TABLE `placements`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_placements_candidate_active` (`candidate_id`) COMMENT 'Prevent multiple active placements',
  ADD UNIQUE KEY `uq_placements_reference` (`placement_reference`),
  ADD KEY `idx_placements_candidate` (`candidate_id`),
  ADD KEY `idx_placements_status` (`status`),
  ADD KEY `idx_placements_programme` (`programme_id`),
  ADD KEY `idx_placements_cohort` (`cohort_id`),
  ADD KEY `idx_placements_supervisor` (`supervisor_id`),
  ADD KEY `idx_placements_dates` (`start_date`,`end_date`),
  ADD KEY `fk_placements_application` (`application_id`),
  ADD KEY `fk_placements_offer` (`offer_id`),
  ADD KEY `fk_placements_created_by` (`created_by`);

--
-- Indexes for table `placement_notifications`
--
ALTER TABLE `placement_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_placement_notifs_candidate` (`candidate_id`,`is_read`),
  ADD KEY `idx_placement_notifs_placement` (`placement_id`),
  ADD KEY `fk_placement_notifs_sender` (`sender_id`);

--
-- Indexes for table `placement_status_history`
--
ALTER TABLE `placement_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_placement_history_placement` (`placement_id`,`created_at`),
  ADD KEY `idx_placement_history_new_value` (`new_value`(100)),
  ADD KEY `idx_placement_history_changed_by` (`changed_by`);

--
-- Indexes for table `programmes`
--
ALTER TABLE `programmes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_programmes_type` (`type`),
  ADD KEY `idx_programmes_status` (`status`),
  ADD KEY `idx_programmes_start` (`start_date`),
  ADD KEY `idx_programmes_end` (`end_date`),
  ADD KEY `idx_programmes_created_by` (`created_by`);

--
-- Indexes for table `programme_eligibility`
--
ALTER TABLE `programme_eligibility`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prog_elig_programme` (`programme_id`);

--
-- Indexes for table `programme_milestones`
--
ALTER TABLE `programme_milestones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pm_milestones_programme_due` (`programme_id`,`due_date`),
  ADD KEY `idx_pm_milestones_cohort` (`cohort_id`),
  ADD KEY `idx_pm_milestones_status_due` (`status`,`due_date`);

--
-- Indexes for table `programme_skills`
--
ALTER TABLE `programme_skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_programme_skills_prog_name_cat` (`programme_id`,`skill_name`,`skill_category`),
  ADD KEY `idx_programme_skills_programme` (`programme_id`),
  ADD KEY `idx_programme_skills_category` (`skill_category`);

--
-- Indexes for table `qualifications`
--
ALTER TABLE `qualifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_qualifications_user` (`user_id`),
  ADD KEY `idx_qualifications_verification` (`verification_status`);

--
-- Indexes for table `remember_me_tokens`
--
ALTER TABLE `remember_me_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_remember_me_selector` (`selector`),
  ADD KEY `idx_remember_me_user` (`user_id`),
  ADD KEY `idx_remember_me_expiry` (`expires_at`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_roles_slug` (`slug`),
  ADD KEY `idx_roles_name` (`name`);

--
-- Indexes for table `selection_decisions`
--
ALTER TABLE `selection_decisions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_selection_decision_application` (`application_id`),
  ADD KEY `idx_selection_decision_candidate` (`candidate_id`),
  ADD KEY `idx_selection_decision_decision` (`decision`),
  ADD KEY `idx_selection_decision_decided_by` (`decided_by`),
  ADD KEY `fk_selection_decision_opportunity` (`opportunity_id`);

--
-- Indexes for table `skills`
--
ALTER TABLE `skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_skills_name` (`name`),
  ADD KEY `idx_skills_category` (`category`),
  ADD KEY `idx_skills_active` (`is_active`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_key`),
  ADD KEY `idx_system_settings_category` (`category`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_role` (`role_id`),
  ADD KEY `idx_users_status` (`status`),
  ADD KEY `idx_users_email_status` (`email`,`status`);

--
-- Indexes for table `user_sessions`
--
ALTER TABLE `user_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_sessions_hash` (`session_hash`),
  ADD KEY `idx_user_sessions_user` (`user_id`,`is_active`),
  ADD KEY `idx_user_sessions_activity` (`last_activity`);

--
-- Indexes for table `user_settings`
--
ALTER TABLE `user_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_settings_user_key` (`user_id`,`setting_key`),
  ADD KEY `idx_user_settings_user` (`user_id`);

--
-- Indexes for table `work_experience`
--
ALTER TABLE `work_experience`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_work_experience_user` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_notifications`
--
ALTER TABLE `admin_notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `applications`
--
ALTER TABLE `applications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `application_documents`
--
ALTER TABLE `application_documents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `application_responses`
--
ALTER TABLE `application_responses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `application_status_history`
--
ALTER TABLE `application_status_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=265;

--
-- AUTO_INCREMENT for table `availability_statuses`
--
ALTER TABLE `availability_statuses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `candidate_attendance`
--
ALTER TABLE `candidate_attendance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `candidate_learning_assignments`
--
ALTER TABLE `candidate_learning_assignments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `candidate_lesson_progress`
--
ALTER TABLE `candidate_lesson_progress`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=65;

--
-- AUTO_INCREMENT for table `candidate_notifications`
--
ALTER TABLE `candidate_notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=65;

--
-- AUTO_INCREMENT for table `candidate_profiles`
--
ALTER TABLE `candidate_profiles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `candidate_saved_opportunities`
--
ALTER TABLE `candidate_saved_opportunities`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `candidate_skills`
--
ALTER TABLE `candidate_skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `certifications`
--
ALTER TABLE `certifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `cohorts`
--
ALTER TABLE `cohorts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `cohort_documents`
--
ALTER TABLE `cohort_documents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `cohort_eligibility`
--
ALTER TABLE `cohort_eligibility`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `cohort_participants`
--
ALTER TABLE `cohort_participants`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `cohort_skills`
--
ALTER TABLE `cohort_skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=94;

--
-- AUTO_INCREMENT for table `cohort_workflow`
--
ALTER TABLE `cohort_workflow`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=137;

--
-- AUTO_INCREMENT for table `consents`
--
ALTER TABLE `consents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- AUTO_INCREMENT for table `course_lessons`
--
ALTER TABLE `course_lessons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `deletion_requests`
--
ALTER TABLE `deletion_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `documents`
--
ALTER TABLE `documents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `email_verifications`
--
ALTER TABLE `email_verifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `interviews`
--
ALTER TABLE `interviews`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `interview_feedback`
--
ALTER TABLE `interview_feedback`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `interview_status_history`
--
ALTER TABLE `interview_status_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `learning_programmes`
--
ALTER TABLE `learning_programmes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `offers`
--
ALTER TABLE `offers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `offer_notifications`
--
ALTER TABLE `offer_notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `offer_status_history`
--
ALTER TABLE `offer_status_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `opportunities`
--
ALTER TABLE `opportunities`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `opportunity_applications`
--
ALTER TABLE `opportunity_applications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `opportunity_documents`
--
ALTER TABLE `opportunity_documents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=99;

--
-- AUTO_INCREMENT for table `opportunity_eligibility`
--
ALTER TABLE `opportunity_eligibility`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `opportunity_questions`
--
ALTER TABLE `opportunity_questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `opportunity_responsibilities`
--
ALTER TABLE `opportunity_responsibilities`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1010;

--
-- AUTO_INCREMENT for table `opportunity_skills`
--
ALTER TABLE `opportunity_skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=256;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `placements`
--
ALTER TABLE `placements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `placement_notifications`
--
ALTER TABLE `placement_notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `placement_status_history`
--
ALTER TABLE `placement_status_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `programmes`
--
ALTER TABLE `programmes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `programme_eligibility`
--
ALTER TABLE `programme_eligibility`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `programme_milestones`
--
ALTER TABLE `programme_milestones`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `programme_skills`
--
ALTER TABLE `programme_skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=57;

--
-- AUTO_INCREMENT for table `qualifications`
--
ALTER TABLE `qualifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `remember_me_tokens`
--
ALTER TABLE `remember_me_tokens`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `selection_decisions`
--
ALTER TABLE `selection_decisions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `skills`
--
ALTER TABLE `skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=54;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `user_sessions`
--
ALTER TABLE `user_sessions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=221;

--
-- AUTO_INCREMENT for table `user_settings`
--
ALTER TABLE `user_settings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_experience`
--
ALTER TABLE `work_experience`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `applications`
--
ALTER TABLE `applications`
  ADD CONSTRAINT `fk_applications_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_applications_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `application_documents`
--
ALTER TABLE `application_documents`
  ADD CONSTRAINT `fk_app_docs_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `application_responses`
--
ALTER TABLE `application_responses`
  ADD CONSTRAINT `fk_app_responses_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_app_responses_question` FOREIGN KEY (`question_id`) REFERENCES `opportunity_questions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `application_status_history`
--
ALTER TABLE `application_status_history`
  ADD CONSTRAINT `fk_app_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_status_history_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `candidate_learning_assignments`
--
ALTER TABLE `candidate_learning_assignments`
  ADD CONSTRAINT `fk_cla_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_cla_programme` FOREIGN KEY (`programme_id`) REFERENCES `learning_programmes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `candidate_notifications`
--
ALTER TABLE `candidate_notifications`
  ADD CONSTRAINT `fk_candidate_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `candidate_profiles`
--
ALTER TABLE `candidate_profiles`
  ADD CONSTRAINT `fk_candidate_profiles_availability` FOREIGN KEY (`availability_status_id`) REFERENCES `availability_statuses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_candidate_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `candidate_saved_opportunities`
--
ALTER TABLE `candidate_saved_opportunities`
  ADD CONSTRAINT `fk_saved_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_saved_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `candidate_skills`
--
ALTER TABLE `candidate_skills`
  ADD CONSTRAINT `fk_candidate_skills_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_candidate_skills_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `certifications`
--
ALTER TABLE `certifications`
  ADD CONSTRAINT `fk_certifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cohorts`
--
ALTER TABLE `cohorts`
  ADD CONSTRAINT `fk_cohorts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cohorts_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cohorts_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `cohort_documents`
--
ALTER TABLE `cohort_documents`
  ADD CONSTRAINT `fk_cohort_docs_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cohort_eligibility`
--
ALTER TABLE `cohort_eligibility`
  ADD CONSTRAINT `fk_cohort_elig_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cohort_participants`
--
ALTER TABLE `cohort_participants`
  ADD CONSTRAINT `fk_cohort_participants_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cohort_participants_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cohort_skills`
--
ALTER TABLE `cohort_skills`
  ADD CONSTRAINT `fk_cohort_skills_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cohort_workflow`
--
ALTER TABLE `cohort_workflow`
  ADD CONSTRAINT `fk_cohort_workflow_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `consents`
--
ALTER TABLE `consents`
  ADD CONSTRAINT `fk_consents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `course_lessons`
--
ALTER TABLE `course_lessons`
  ADD CONSTRAINT `fk_course_lessons_programme` FOREIGN KEY (`programme_id`) REFERENCES `learning_programmes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `deletion_requests`
--
ALTER TABLE `deletion_requests`
  ADD CONSTRAINT `fk_deletion_req_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `fk_documents_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_documents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `email_verifications`
--
ALTER TABLE `email_verifications`
  ADD CONSTRAINT `fk_email_verifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `interviews`
--
ALTER TABLE `interviews`
  ADD CONSTRAINT `fk_interviews_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interviews_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interviews_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interviews_interviewer` FOREIGN KEY (`interviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `interview_feedback`
--
ALTER TABLE `interview_feedback`
  ADD CONSTRAINT `fk_interview_feedback_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interview_feedback_interview` FOREIGN KEY (`interview_id`) REFERENCES `interviews` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interview_feedback_interviewer` FOREIGN KEY (`interviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `interview_status_history`
--
ALTER TABLE `interview_status_history`
  ADD CONSTRAINT `fk_interview_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interview_status_history_interview` FOREIGN KEY (`interview_id`) REFERENCES `interviews` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD CONSTRAINT `fk_login_attempts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD CONSTRAINT `fk_notif_pref_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `offers`
--
ALTER TABLE `offers`
  ADD CONSTRAINT `fk_offers_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_issued_by` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offers_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `offer_notifications`
--
ALTER TABLE `offer_notifications`
  ADD CONSTRAINT `fk_offer_notifications_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offer_notifications_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `offer_status_history`
--
ALTER TABLE `offer_status_history`
  ADD CONSTRAINT `fk_offer_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_offer_status_history_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunities`
--
ALTER TABLE `opportunities`
  ADD CONSTRAINT `fk_opportunities_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_opportunities_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_opportunities_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_applications`
--
ALTER TABLE `opportunity_applications`
  ADD CONSTRAINT `fk_app_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_app_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_documents`
--
ALTER TABLE `opportunity_documents`
  ADD CONSTRAINT `fk_opp_docs_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_eligibility`
--
ALTER TABLE `opportunity_eligibility`
  ADD CONSTRAINT `fk_opp_elig_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_questions`
--
ALTER TABLE `opportunity_questions`
  ADD CONSTRAINT `fk_opp_questions_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_responsibilities`
--
ALTER TABLE `opportunity_responsibilities`
  ADD CONSTRAINT `fk_opp_resp_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `opportunity_skills`
--
ALTER TABLE `opportunity_skills`
  ADD CONSTRAINT `fk_opp_skills_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `placements`
--
ALTER TABLE `placements`
  ADD CONSTRAINT `fk_placements_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placements_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `placement_notifications`
--
ALTER TABLE `placement_notifications`
  ADD CONSTRAINT `fk_placement_notifs_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placement_notifs_placement` FOREIGN KEY (`placement_id`) REFERENCES `placements` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placement_notifs_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `placement_status_history`
--
ALTER TABLE `placement_status_history`
  ADD CONSTRAINT `fk_placement_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_placement_history_placement` FOREIGN KEY (`placement_id`) REFERENCES `placements` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `programmes`
--
ALTER TABLE `programmes`
  ADD CONSTRAINT `fk_programmes_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `programme_eligibility`
--
ALTER TABLE `programme_eligibility`
  ADD CONSTRAINT `fk_prog_elig_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `programme_milestones`
--
ALTER TABLE `programme_milestones`
  ADD CONSTRAINT `fk_pm_milestones_cohort` FOREIGN KEY (`cohort_id`) REFERENCES `cohorts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pm_milestones_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `programme_skills`
--
ALTER TABLE `programme_skills`
  ADD CONSTRAINT `fk_programme_skills_programme` FOREIGN KEY (`programme_id`) REFERENCES `programmes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `qualifications`
--
ALTER TABLE `qualifications`
  ADD CONSTRAINT `fk_qualifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `remember_me_tokens`
--
ALTER TABLE `remember_me_tokens`
  ADD CONSTRAINT `fk_remember_me_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `selection_decisions`
--
ALTER TABLE `selection_decisions`
  ADD CONSTRAINT `fk_selection_decision_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_selection_decision_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_selection_decision_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_selection_decision_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `user_sessions`
--
ALTER TABLE `user_sessions`
  ADD CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `user_settings`
--
ALTER TABLE `user_settings`
  ADD CONSTRAINT `fk_user_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `work_experience`
--
ALTER TABLE `work_experience`
  ADD CONSTRAINT `fk_work_experience_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
