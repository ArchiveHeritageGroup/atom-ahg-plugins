-- =====================================================
-- ahgExhibitionPlugin - Database Schema
-- Unified Exhibition Management for all GLAM/DAM sectors
-- DO NOT include INSERT INTO atom_plugin
-- =====================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

-- =====================================================
-- VENUES & GALLERIES
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_venue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `venue_type` VARCHAR(47) COMMENT 'internal, partner, external, online' COLLATE utf8mb4_unicode_ci DEFAULT 'internal',
  `address_line1` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_line2` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `province_state` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `postal_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'South Africa',
  `contact_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `website` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_square_meters` decimal(10,2) DEFAULT NULL,
  `has_climate_control` tinyint(1) DEFAULT '0',
  `has_security_system` tinyint(1) DEFAULT '0',
  `has_loading_dock` tinyint(1) DEFAULT '0',
  `accessibility_rating` VARCHAR(31) COMMENT 'none, partial, full' COLLATE utf8mb4_unicode_ci DEFAULT 'partial',
  `has_facility_insurance` tinyint(1) DEFAULT '0',
  `insurance_policy_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exhibition_gallery` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `venue_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gallery_type` VARCHAR(68) COMMENT 'gallery, hall, room, corridor, outdoor, foyer, stairwell' COLLATE utf8mb4_unicode_ci DEFAULT 'gallery',
  `floor_level` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `square_meters` decimal(8,2) DEFAULT NULL,
  `ceiling_height_meters` decimal(4,2) DEFAULT NULL,
  `wall_linear_meters` decimal(8,2) DEFAULT NULL,
  `has_climate_control` tinyint(1) DEFAULT '0',
  `target_temperature` decimal(4,1) DEFAULT NULL,
  `target_humidity` decimal(4,1) DEFAULT NULL,
  `natural_light` tinyint(1) DEFAULT '0',
  `max_lux_level` int DEFAULT NULL,
  `max_visitors` int DEFAULT NULL,
  `max_objects` int DEFAULT NULL,
  `has_display_cases` tinyint(1) DEFAULT '0',
  `number_of_cases` int DEFAULT '0',
  `has_pedestals` tinyint(1) DEFAULT '0',
  `number_of_pedestals` int DEFAULT '0',
  `has_track_lighting` tinyint(1) DEFAULT '0',
  `has_av_equipment` tinyint(1) DEFAULT '0',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_gallery_venue` (`venue_id`),
  CONSTRAINT `exhibition_gallery_ibfk_1` FOREIGN KEY (`venue_id`) REFERENCES `exhibition_venue` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- EXHIBITIONS
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subtitle` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `theme` text COLLATE utf8mb4_unicode_ci,
  `exhibition_type` VARCHAR(59) COMMENT 'permanent, temporary, traveling, online, pop_up' COLLATE utf8mb4_unicode_ci DEFAULT 'temporary',
  `status` VARCHAR(99) COMMENT 'concept, planning, preparation, installation, open, closing, closed, archived, canceled' COLLATE utf8mb4_unicode_ci DEFAULT 'concept',
  `planning_start_date` date DEFAULT NULL,
  `preparation_start_date` date DEFAULT NULL,
  `installation_start_date` date DEFAULT NULL,
  `opening_date` date DEFAULT NULL,
  `closing_date` date DEFAULT NULL,
  `actual_closing_date` date DEFAULT NULL,
  `venue_id` bigint unsigned DEFAULT NULL,
  `venue_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `venue_address` text COLLATE utf8mb4_unicode_ci,
  `venue_city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `venue_country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_external_venue` tinyint(1) DEFAULT '0',
  `gallery_ids` json DEFAULT NULL,
  `total_square_meters` decimal(10,2) DEFAULT NULL,
  `admission_fee` decimal(10,2) DEFAULT NULL,
  `admission_currency` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT 'ZAR',
  `is_free_admission` tinyint(1) DEFAULT '0',
  `expected_visitors` int DEFAULT NULL,
  `actual_visitors` int DEFAULT NULL,
  `wheelchair_accessible` tinyint(1) DEFAULT '1',
  `audio_guide_available` tinyint(1) DEFAULT '0',
  `braille_available` tinyint(1) DEFAULT '0',
  `sign_language_tours` tinyint(1) DEFAULT '0',
  `budget_amount` decimal(12,2) DEFAULT NULL,
  `budget_currency` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT 'ZAR',
  `actual_cost` decimal(12,2) DEFAULT NULL,
  `total_insurance_value` decimal(15,2) DEFAULT NULL,
  `insurance_policy_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `insurance_provider` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_catalog` tinyint(1) DEFAULT '0',
  `catalog_isbn` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catalog_publication_date` date DEFAULT NULL,
  `has_virtual_tour` tinyint(1) DEFAULT '0',
  `virtual_tour_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `online_exhibition_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `curator_id` int DEFAULT NULL,
  `curator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `designer_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `organized_by` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sponsored_by` text COLLATE utf8mb4_unicode_ci,
  `project_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `internal_notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_exhibition_status` (`status`),
  KEY `idx_exhibition_type` (`exhibition_type`),
  KEY `idx_exhibition_dates` (`opening_date`,`closing_date`),
  KEY `idx_exhibition_venue` (`venue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exhibition_status_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `from_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` int DEFAULT NULL,
  `change_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_history_exhibition` (`exhibition_id`),
  CONSTRAINT `exhibition_status_history_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- SECTIONS
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_section` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subtitle` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `narrative` text COLLATE utf8mb4_unicode_ci,
  `section_type` VARCHAR(61) COMMENT 'gallery, room, alcove, corridor, outdoor, virtual' COLLATE utf8mb4_unicode_ci DEFAULT 'gallery',
  `sequence_order` int DEFAULT '0',
  `gallery_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floor_level` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `square_meters` decimal(8,2) DEFAULT NULL,
  `target_temperature_min` decimal(4,1) DEFAULT NULL,
  `target_temperature_max` decimal(4,1) DEFAULT NULL,
  `target_humidity_min` decimal(4,1) DEFAULT NULL,
  `target_humidity_max` decimal(4,1) DEFAULT NULL,
  `max_lux_level` int DEFAULT NULL,
  `theme` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_scheme` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_audio_guide` tinyint(1) DEFAULT '0',
  `audio_guide_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_video` tinyint(1) DEFAULT '0',
  `has_interactive` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_section_exhibition` (`exhibition_id`),
  KEY `idx_section_order` (`exhibition_id`,`sequence_order`),
  CONSTRAINT `exhibition_section_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- OBJECTS
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_object` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `section_id` bigint unsigned DEFAULT NULL,
  `information_object_id` int NOT NULL,
  `sequence_order` int DEFAULT '0',
  `display_position` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` VARCHAR(78) COMMENT 'proposed, confirmed, on_loan_request, installed, removed, returned' COLLATE utf8mb4_unicode_ci DEFAULT 'proposed',
  `requires_loan` tinyint(1) DEFAULT '0',
  `loan_id` bigint unsigned DEFAULT NULL,
  `lender_institution` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `display_case_required` tinyint(1) DEFAULT '0',
  `mount_required` tinyint(1) DEFAULT '0',
  `mount_description` text COLLATE utf8mb4_unicode_ci,
  `special_lighting` tinyint(1) DEFAULT '0',
  `lighting_notes` text COLLATE utf8mb4_unicode_ci,
  `security_level` VARCHAR(39) COMMENT 'standard, enhanced, maximum' COLLATE utf8mb4_unicode_ci DEFAULT 'standard',
  `climate_controlled` tinyint(1) DEFAULT '0',
  `max_lux_level` int DEFAULT NULL,
  `uv_filtering_required` tinyint(1) DEFAULT '0',
  `rotation_required` tinyint(1) DEFAULT '0',
  `max_display_days` int DEFAULT NULL,
  `display_start_date` date DEFAULT NULL,
  `display_end_date` date DEFAULT NULL,
  `pre_installation_condition_report_id` bigint unsigned DEFAULT NULL,
  `post_exhibition_condition_report_id` bigint unsigned DEFAULT NULL,
  `insurance_value` decimal(15,2) DEFAULT NULL,
  `label_text` text COLLATE utf8mb4_unicode_ci,
  `label_credits` text COLLATE utf8mb4_unicode_ci,
  `extended_label` text COLLATE utf8mb4_unicode_ci,
  `audio_stop_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `installation_notes` text COLLATE utf8mb4_unicode_ci,
  `handling_notes` text COLLATE utf8mb4_unicode_ci,
  `installed_by` int DEFAULT NULL,
  `installed_at` timestamp NULL DEFAULT NULL,
  `removed_by` int DEFAULT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exobj_exhibition` (`exhibition_id`),
  KEY `idx_exobj_section` (`section_id`),
  KEY `idx_exobj_object` (`information_object_id`),
  KEY `idx_exobj_status` (`status`),
  CONSTRAINT `exhibition_object_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exhibition_object_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `exhibition_section` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- EVENTS
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_type` VARCHAR(101) COMMENT 'opening, closing, tour, lecture, workshop, performance, family, school, vip, press, other' COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `event_date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `is_recurring` tinyint(1) DEFAULT '0',
  `recurrence_pattern` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `venue_id` bigint unsigned DEFAULT NULL,
  `gallery_id` bigint unsigned DEFAULT NULL,
  `location_notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `max_attendees` int DEFAULT NULL,
  `registered_attendees` int DEFAULT '0',
  `actual_attendees` int DEFAULT NULL,
  `requires_registration` tinyint(1) DEFAULT '0',
  `registration_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_deadline` datetime DEFAULT NULL,
  `is_free` tinyint(1) DEFAULT '1',
  `ticket_price` decimal(10,2) DEFAULT NULL,
  `ticket_currency` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT 'ZAR',
  `presenter_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `presenter_bio` text COLLATE utf8mb4_unicode_ci,
  `status` VARCHAR(53) COMMENT 'scheduled, confirmed, canceled, completed' COLLATE utf8mb4_unicode_ci DEFAULT 'scheduled',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_exhibition` (`exhibition_id`),
  KEY `idx_event_date` (`event_date`),
  CONSTRAINT `exhibition_event_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- CHECKLISTS
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_checklist_template` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `checklist_type` VARCHAR(89) COMMENT 'planning, preparation, installation, opening, during, closing, deinstallation' COLLATE utf8mb4_unicode_ci NOT NULL,
  `items` json DEFAULT NULL,
  `is_default` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exhibition_checklist` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `template_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `checklist_type` VARCHAR(89) COMMENT 'planning, preparation, installation, opening, during, closing, deinstallation' COLLATE utf8mb4_unicode_ci NOT NULL,
  `due_date` date DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `status` VARCHAR(56) COMMENT 'not_started, in_progress, completed, overdue' COLLATE utf8mb4_unicode_ci DEFAULT 'not_started',
  `assigned_to` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_checklist_exhibition` (`exhibition_id`),
  CONSTRAINT `exhibition_checklist_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exhibition_checklist_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `checklist_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_required` tinyint(1) DEFAULT '0',
  `is_completed` tinyint(1) DEFAULT '0',
  `completed_at` timestamp NULL DEFAULT NULL,
  `completed_by` int DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `sequence_order` int DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_item_checklist` (`checklist_id`),
  CONSTRAINT `exhibition_checklist_item_ibfk_1` FOREIGN KEY (`checklist_id`) REFERENCES `exhibition_checklist` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- STORYLINES
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_storyline` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `narrative_type` VARCHAR(154) COMMENT 'thematic, chronological, biographical, geographical, technique, custom, general, guided_tour, self_guided, educational, accessible, highlights' COLLATE utf8mb4_unicode_ci DEFAULT 'general',
  `introduction` text COLLATE utf8mb4_unicode_ci,
  `body_text` text COLLATE utf8mb4_unicode_ci,
  `conclusion` text COLLATE utf8mb4_unicode_ci,
  `sequence_order` int DEFAULT '0',
  `is_primary` tinyint(1) DEFAULT '0',
  `target_audience` VARCHAR(57) COMMENT 'general, children, students, specialists, all' COLLATE utf8mb4_unicode_ci DEFAULT 'all',
  `reading_level` VARCHAR(41) COMMENT 'basic, intermediate, advanced' COLLATE utf8mb4_unicode_ci DEFAULT 'intermediate',
  `estimated_duration_minutes` int DEFAULT NULL,
  `has_audio` tinyint(1) DEFAULT '0',
  `audio_file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_video` tinyint(1) DEFAULT '0',
  `video_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_storyline_exhibition` (`exhibition_id`),
  CONSTRAINT `exhibition_storyline_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exhibition_storyline_stop` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `storyline_id` bigint unsigned NOT NULL,
  `exhibition_object_id` bigint unsigned NOT NULL,
  `sequence_order` int DEFAULT '0',
  `stop_number` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `narrative_text` text COLLATE utf8mb4_unicode_ci,
  `key_points` text COLLATE utf8mb4_unicode_ci,
  `discussion_questions` text COLLATE utf8mb4_unicode_ci,
  `connection_to_next` text COLLATE utf8mb4_unicode_ci,
  `connection_to_theme` text COLLATE utf8mb4_unicode_ci,
  `audio_transcript` text COLLATE utf8mb4_unicode_ci,
  `audio_duration_seconds` int DEFAULT NULL,
  `suggested_viewing_minutes` int DEFAULT '2',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `exhibition_object_id` (`exhibition_object_id`),
  KEY `idx_stop_storyline` (`storyline_id`),
  KEY `idx_stop_order` (`storyline_id`,`sequence_order`),
  CONSTRAINT `exhibition_storyline_stop_ibfk_1` FOREIGN KEY (`storyline_id`) REFERENCES `exhibition_storyline` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exhibition_storyline_stop_ibfk_2` FOREIGN KEY (`exhibition_object_id`) REFERENCES `exhibition_object` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- MEDIA
-- =====================================================

CREATE TABLE IF NOT EXISTS `exhibition_media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exhibition_id` bigint unsigned NOT NULL,
  `section_id` bigint unsigned DEFAULT NULL,
  `media_type` VARCHAR(67) COMMENT 'image, video, audio, document, floorplan, poster, press' COLLATE utf8mb4_unicode_ci NOT NULL,
  `usage_type` VARCHAR(78) COMMENT 'promotional, installation, documentation, press, catalog, internal' COLLATE utf8mb4_unicode_ci DEFAULT 'documentation',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` bigint DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `caption` text COLLATE utf8mb4_unicode_ci,
  `credits` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint(1) DEFAULT '0',
  `is_public` tinyint(1) DEFAULT '1',
  `sequence_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_media_exhibition` (`exhibition_id`),
  CONSTRAINT `exhibition_media_ibfk_1` FOREIGN KEY (`exhibition_id`) REFERENCES `exhibition` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;
/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
-- ============================================================================
-- heratio#146 - front-of-house space allocation (PSIS port).
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ahg_exhibition_space` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `space_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'gallery' COMMENT 'one of: gallery, hall, display_case, plinth, vitrine',
  `building` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floor` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `capacity_value` decimal(12,2) DEFAULT NULL,
  `capacity_unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'linear_wall_meters' COMMENT 'one of: linear_wall_meters, display_cases, plinths, square_meters',
  `lighting_lux_target` decimal(8,2) DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `room_width` decimal(8,2) NOT NULL DEFAULT '1200.00',
  `room_height` decimal(8,2) NOT NULL DEFAULT '700.00',
  `wall_color` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '#f3f0ea',
  `floor_color` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '#d8c9ac',
  `room_w` decimal(8,2) DEFAULT NULL,
  `room_d` decimal(8,2) DEFAULT NULL,
  `room_h` decimal(8,2) DEFAULT NULL,
  `building_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `building_seq` int DEFAULT NULL,
  `bld_x` decimal(12,4) DEFAULT NULL,
  `bld_y` decimal(12,4) DEFAULT NULL,
  `bld_rot` decimal(8,2) DEFAULT NULL,
  `bld_locked` tinyint(1) NOT NULL DEFAULT '0',
  `bld_group` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floor_level` int NOT NULL DEFAULT '0',
  `is_outdoor` tinyint(1) NOT NULL DEFAULT '0',
  `walls_json` text COLLATE utf8mb4_unicode_ci,
  `doors_json` text COLLATE utf8mb4_unicode_ci,
  `windows_json` text COLLATE utf8mb4_unicode_ci,
  `shape_json` text COLLATE utf8mb4_unicode_ci,
  `wall_colors_json` text COLLATE utf8mb4_unicode_ci,
  `wall_images_json` text COLLATE utf8mb4_unicode_ci,
  `wall_image_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ceiling_image_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floorplan_image_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floor_image_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floor_grout` tinyint(1) NOT NULL DEFAULT '0',
  `floor_tile_m` decimal(8,2) DEFAULT NULL,
  `floor_grout_mm` decimal(8,2) DEFAULT NULL,
  `scan_shell_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scan_shell_scale` decimal(8,2) DEFAULT NULL,
  `scan_embed_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `furniture_json` text COLLATE utf8mb4_unicode_ci,
  `stairs_json` text COLLATE utf8mb4_unicode_ci,
  `sensor_token` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `floorplan_width_m` decimal(8,2) DEFAULT NULL,
  `floorplan_height_m` decimal(8,2) DEFAULT NULL,
  `walkthrough_path_json` json DEFAULT NULL,
  `building_plan_image` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `building_plan_x` decimal(8,2) DEFAULT NULL,
  `building_plan_y` decimal(8,2) DEFAULT NULL,
  `building_plan_w` decimal(8,2) DEFAULT NULL,
  `building_plan_h` decimal(8,2) DEFAULT NULL,
  `guided_tour_json` json DEFAULT NULL,
  `ric_activity_id` bigint DEFAULT NULL,
  `intro_text` text COLLATE utf8mb4_unicode_ci,
  `room_blurb` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exh_space_slug` (`slug`),
  KEY `ix_exh_space_name` (`name`),
  KEY `ix_exh_space_type` (`space_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ahg_exhibition_placement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `information_object_id` int DEFAULT NULL,
  `exhibition_space_id` bigint unsigned NOT NULL,
  `exhibition_id` int DEFAULT NULL,
  `size_units_used` decimal(12,2) NOT NULL DEFAULT '0.00',
  `starts_at` date DEFAULT NULL,
  `ends_at` date DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `pos_x` decimal(8,2) DEFAULT NULL,
  `pos_y` decimal(8,2) DEFAULT NULL,
  `item_w` decimal(8,2) NOT NULL DEFAULT '120.00',
  `item_h` decimal(8,2) NOT NULL DEFAULT '120.00',
  `wall` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'north',
  `z_order` int NOT NULL DEFAULT '0',
  `rotation` decimal(6,2) NOT NULL DEFAULT '0.00',
  `tour_order` int DEFAULT NULL,
  `rotation_deg` decimal(8,2) DEFAULT NULL,
  `scale` decimal(8,4) NOT NULL DEFAULT '1.0000',
  `label_visible` tinyint(1) NOT NULL DEFAULT '1',
  `wall_or_zone` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wall_u` decimal(8,4) DEFAULT NULL,
  `wall_v` decimal(8,4) DEFAULT NULL,
  `model_tilt_x` decimal(8,2) DEFAULT NULL,
  `model_tilt_z` decimal(8,2) DEFAULT NULL,
  `spotlight` int NOT NULL DEFAULT '0',
  `display_case` tinyint(1) NOT NULL DEFAULT '0',
  `on_floor` tinyint(1) NOT NULL DEFAULT '0',
  `view_x` decimal(8,4) DEFAULT NULL,
  `view_y` decimal(8,4) DEFAULT NULL,
  `remote_peer_id` int DEFAULT NULL,
  `remote_ref` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remote_payload` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_exh_placement_space` (`exhibition_space_id`),
  KEY `ix_exh_placement_io` (`information_object_id`),
  KEY `ix_exh_placement_dates` (`starts_at`,`ends_at`),
  CONSTRAINT `fk_exh_io` FOREIGN KEY (`information_object_id`) REFERENCES `information_object` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exh_sp` FOREIGN KEY (`exhibition_space_id`) REFERENCES `ahg_exhibition_space` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Analytics and conservation alerts. Same as migrations/004_exhibition_readings.sql.
CREATE TABLE IF NOT EXISTS `ahg_exhibition_reading` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `exhibition_space_id` INT NOT NULL,
    `metric` VARCHAR(32) NOT NULL COMMENT 'lux, temp_c, humidity, visitors',
    `value` DECIMAL(10,2) NOT NULL,
    `recorded_at` DATETIME NOT NULL,
    INDEX `idx_space_metric_time` (`exhibition_space_id`, `metric`, `recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ahg_exhibition_visit` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL,
    `session_token` VARCHAR(64) NOT NULL,
    `device` VARCHAR(16) NULL,
    `cur_room` INT NULL,
    `room_entered_at` DATETIME NULL,
    `room_seconds_json` JSON NULL,
    `started_at` DATETIME NOT NULL,
    `last_seen` DATETIME NOT NULL,
    UNIQUE KEY `uq_visit` (`building_id`, `session_token`),
    INDEX `idx_building_started` (`building_id`, `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ahg_exhibition_visit_event` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL,
    `session_token` VARCHAR(64) NOT NULL,
    `type` VARCHAR(16) NOT NULL COMMENT 'object, tour, door',
    `room_id` INT NULL,
    `object_id` INT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_building_type` (`building_id`, `type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ahg_exhibition_alert` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `exhibition_space_id` INT NOT NULL,
    `metric` VARCHAR(24) NOT NULL,
    `value` DECIMAL(10,3) NULL,
    `threshold` VARCHAR(64) NULL,
    `severity` VARCHAR(12) NOT NULL DEFAULT 'warning' COMMENT 'warning, critical',
    `message` VARCHAR(255) NULL,
    `acknowledged` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_space_created` (`exhibition_space_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- catalogue#323 walkthrough visitors (also migrations/005_walkthrough_visitors.sql)
-- Who is in the building now: one row per browser session, dropped after 2 minutes without a beat.
CREATE TABLE IF NOT EXISTS `ahg_exhibition_presence` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL COMMENT 'ahg_exhibition_space.building_id, or the slug of a single room',
    `session_token` VARCHAR(64) NOT NULL COMMENT 'random token made by the browser; not linked to a user',
    `display_name` VARCHAR(120) NULL,
    `role` VARCHAR(16) NOT NULL DEFAULT 'visitor' COMMENT 'visitor, docent (signed-in staff only)',
    `color` VARCHAR(9) NULL,
    `room_id` INT NULL,
    `pos_x` DOUBLE NULL, `pos_y` DOUBLE NULL, `pos_z` DOUBLE NULL, `yaw` DOUBLE NULL,
    `tour_active` TINYINT(1) NOT NULL DEFAULT 0,
    `focus_object_id` INT NULL,
    `docent_msg` VARCHAR(280) NULL,
    `last_seen` DATETIME NOT NULL,
    UNIQUE KEY `uq_building_token` (`building_id`, `session_token`),
    INDEX `idx_building_seen` (`building_id`, `last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wall notes written in the walkthrough by signed-in users.
CREATE TABLE IF NOT EXISTS `ahg_exhibition_annotation` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL,
    `room_id` INT NULL,
    `pos_x` DOUBLE NOT NULL, `pos_y` DOUBLE NOT NULL, `pos_z` DOUBLE NOT NULL,
    `yaw` DOUBLE NULL COMMENT 'facing of the wall it is pinned to, radians',
    `text` VARCHAR(160) NOT NULL,
    `color` VARCHAR(9) NULL,
    `author` VARCHAR(40) NULL,
    `user_id` INT NULL COMMENT 'user.id of the writer',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_building` (`building_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
