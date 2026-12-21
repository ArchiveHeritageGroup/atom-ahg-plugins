-- ---------------------------------------------------------------------------
-- Moved from atom-framework/database/install.sql.
-- These tables belong to ahgIiifPlugin and are created when this plugin is installed,
-- rather than for every installation regardless of need. Ordered by dependency;
-- each table is followed by its own seed data.
-- ---------------------------------------------------------------------------

-- Table: media_metadata
CREATE TABLE IF NOT EXISTS `media_metadata` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `object_id` int DEFAULT NULL,
  `media_type` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'audio, video',
  `format` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` bigint DEFAULT NULL,
  `duration` decimal(12,3) DEFAULT NULL,
  `bitrate` int DEFAULT NULL,
  `audio_codec` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `audio_sample_rate` int DEFAULT NULL,
  `audio_channels` int DEFAULT NULL,
  `audio_bits_per_sample` int DEFAULT NULL,
  `audio_channel_layout` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_codec` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_width` int DEFAULT NULL,
  `video_height` int DEFAULT NULL,
  `video_frame_rate` decimal(10,3) DEFAULT NULL,
  `video_pixel_format` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_aspect_ratio` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `artist` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `album` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `genre` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `copyright` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `make` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `software` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gps_coordinates` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `raw_metadata` json DEFAULT NULL,
  `consolidated_metadata` json DEFAULT NULL,
  `waveform_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extracted_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `digital_object_id` (`digital_object_id`),
  KEY `idx_object` (`object_id`),
  KEY `idx_digital_object` (`digital_object_id`),
  KEY `idx_media_type` (`media_type`),
  KEY `idx_format` (`format`),
  FULLTEXT KEY `ft_tags` (`title`,`artist`,`album`,`genre`,`comment`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: media_chapters
CREATE TABLE IF NOT EXISTS `media_chapters` (
  `id` int NOT NULL AUTO_INCREMENT,
  `media_metadata_id` int NOT NULL,
  `chapter_index` int NOT NULL,
  `start_time` decimal(12,3) NOT NULL,
  `end_time` decimal(12,3) DEFAULT NULL,
  `title` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_metadata` (`media_metadata_id`),
  CONSTRAINT `media_chapters_ibfk_1` FOREIGN KEY (`media_metadata_id`) REFERENCES `media_metadata` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: media_processing_queue
CREATE TABLE IF NOT EXISTS `media_processing_queue` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `object_id` int NOT NULL,
  `task_type` VARCHAR(67) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'metadata_extraction, transcription, waveform, thumbnail',
  `task_options` json DEFAULT NULL,
  `status` VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending' COMMENT 'pending, processing, completed, failed',
  `priority` int DEFAULT '0',
  `progress` int DEFAULT '0',
  `progress_message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `retry_count` int DEFAULT '0',
  `max_retries` int DEFAULT '3',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_task_type` (`task_type`),
  KEY `idx_priority` (`priority` DESC),
  KEY `idx_digital_object` (`digital_object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: media_processor_settings
CREATE TABLE IF NOT EXISTS `media_processor_settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `setting_type` VARCHAR(49) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'string' COMMENT 'string, integer, float, boolean, json',
  `setting_group` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'general',
  `description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=99 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: media_snippets
CREATE TABLE IF NOT EXISTS `media_snippets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `title` varchar(255) NOT NULL,
  `start_time` decimal(10,3) NOT NULL,
  `end_time` decimal(10,3) NOT NULL,
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_do_id` (`digital_object_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: media_transcription
CREATE TABLE IF NOT EXISTS `media_transcription` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `object_id` int NOT NULL,
  `language` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'en',
  `full_text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `transcription_data` json DEFAULT NULL,
  `segment_count` int DEFAULT NULL,
  `duration` decimal(12,3) DEFAULT NULL,
  `confidence` decimal(5,2) DEFAULT NULL,
  `model_used` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vtt_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `srt_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `txt_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `digital_object_id` (`digital_object_id`),
  KEY `idx_object` (`object_id`),
  KEY `idx_digital_object` (`digital_object_id`),
  KEY `idx_language` (`language`),
  FULLTEXT KEY `ft_text` (`full_text`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: media_speakers
CREATE TABLE IF NOT EXISTS `media_speakers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `transcription_id` int NOT NULL,
  `speaker_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `speaker_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_duration` decimal(12,3) DEFAULT NULL,
  `segment_count` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_transcription` (`transcription_id`),
  CONSTRAINT `media_speakers_ibfk_1` FOREIGN KEY (`transcription_id`) REFERENCES `media_transcription` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- ahgIiifCollectionPlugin - Database Schema
-- Generated from actual database structure
-- DO NOT include INSERT INTO atom_plugin
-- ============================================================

-- MySQL dump 10.13  Distrib 8.0.44, for Linux (x86_64)
--
-- Host: localhost    Database: archive
-- ------------------------------------------------------
-- Server version	8.0.44-0ubuntu0.22.04.1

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

--
-- Table structure for table `iiif_annotation`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_annotation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `object_id` int NOT NULL,
  `canvas_id` int DEFAULT NULL,
  `target_canvas` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_selector` json DEFAULT NULL,
  `motivation` VARCHAR(94) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'commenting' COMMENT 'commenting, tagging, describing, linking, transcribing, identifying, supplementing',
  `created_by` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_object` (`object_id`),
  KEY `idx_canvas` (`target_canvas`(255)),
  KEY `idx_motivation` (`motivation`),
  KEY `idx_created_by` (`created_by`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_annotation_body`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_annotation_body` (
  `id` int NOT NULL AUTO_INCREMENT,
  `annotation_id` int NOT NULL,
  `body_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'TextualBody',
  `body_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `body_format` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'text/plain',
  `body_language` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'en',
  `body_purpose` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_annotation` (`annotation_id`),
  CONSTRAINT `iiif_annotation_body_ibfk_1` FOREIGN KEY (`annotation_id`) REFERENCES `iiif_annotation` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_collection`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_collection` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `description` text,
  `attribution` varchar(500) DEFAULT NULL,
  `logo_url` varchar(500) DEFAULT NULL,
  `thumbnail_url` varchar(500) DEFAULT NULL,
  `viewing_hint` VARCHAR(59) DEFAULT 'individuals' COMMENT 'individuals, paged, continuous, multi-part, top',
  `nav_date` date DEFAULT NULL,
  `parent_id` int DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  `is_public` tinyint(1) DEFAULT '1',
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_slug` (`slug`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_public` (`is_public`),
  CONSTRAINT `iiif_collection_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `iiif_collection` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_collection_i18n`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_collection_i18n` (
  `id` int NOT NULL AUTO_INCREMENT,
  `collection_id` int NOT NULL,
  `culture` varchar(10) NOT NULL DEFAULT 'en',
  `name` varchar(255) DEFAULT NULL,
  `description` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_collection_culture` (`collection_id`,`culture`),
  CONSTRAINT `iiif_collection_i18n_ibfk_1` FOREIGN KEY (`collection_id`) REFERENCES `iiif_collection` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_collection_item`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_collection_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `collection_id` int NOT NULL,
  `object_id` int DEFAULT NULL,
  `manifest_uri` varchar(1000) DEFAULT NULL,
  `item_type` VARCHAR(32) DEFAULT 'manifest' COMMENT 'manifest, collection',
  `label` varchar(500) DEFAULT NULL,
  `description` text,
  `thumbnail_url` varchar(500) DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  `added_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_collection` (`collection_id`),
  KEY `idx_object` (`object_id`),
  CONSTRAINT `iiif_collection_item_ibfk_1` FOREIGN KEY (`collection_id`) REFERENCES `iiif_collection` (`id`) ON DELETE CASCADE,
  CONSTRAINT `iiif_collection_item_ibfk_2` FOREIGN KEY (`object_id`) REFERENCES `information_object` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_ocr_block`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_ocr_block` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ocr_id` int NOT NULL,
  `page_number` int DEFAULT '1',
  `block_type` VARCHAR(41) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'word' COMMENT 'word, line, paragraph, region',
  `text` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x` int NOT NULL,
  `y` int NOT NULL,
  `width` int NOT NULL,
  `height` int NOT NULL,
  `confidence` decimal(5,2) DEFAULT NULL,
  `block_order` int DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_ocr` (`ocr_id`),
  KEY `idx_page` (`page_number`),
  KEY `idx_type` (`block_type`),
  KEY `idx_text` (`text`(100)),
  CONSTRAINT `iiif_ocr_block_ibfk_1` FOREIGN KEY (`ocr_id`) REFERENCES `iiif_ocr_text` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_ocr_text`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_ocr_text` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `object_id` int NOT NULL,
  `full_text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `format` VARCHAR(29) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'plain' COMMENT 'plain, alto, hocr',
  `language` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'en',
  `confidence` decimal(5,2) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_digital_object` (`digital_object_id`),
  KEY `idx_object` (`object_id`),
  FULLTEXT KEY `ft_text` (`full_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `iiif_viewer_settings`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `iiif_viewer_settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-12-30 17:12:37

-- Seed Data
-- MySQL dump 10.13  Distrib 8.0.44, for Linux (x86_64)
--
-- Host: localhost    Database: archive
-- ------------------------------------------------------
-- Server version	8.0.44-0ubuntu0.22.04.1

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

--
-- Dumping data for table `iiif_viewer_settings`
--

LOCK TABLES `iiif_viewer_settings` WRITE;
/*!40000 ALTER TABLE `iiif_viewer_settings` DISABLE KEYS */;
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (1,'viewer_type','mirador','Display type: carousel, single, mirador, openseadragon','2025-12-05 13:58:33','2025-12-05 15:32:10');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (2,'carousel_autoplay','1','Auto-rotate carousel (1=yes, 0=no)','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (3,'carousel_interval','5000','Carousel rotation interval in milliseconds','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (4,'carousel_show_thumbnails','1','Show thumbnail navigation','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (5,'carousel_show_controls','1','Show prev/next controls','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (6,'viewer_height','500px','Viewer height','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (7,'show_zoom_controls','1','Show zoom in/out buttons','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (8,'enable_fullscreen','1','Enable fullscreen button','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (9,'default_zoom','1','Default zoom level (1 = fit)','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (10,'background_color','#b1aaaa','Viewer background color','2025-12-05 13:58:33','2025-12-12 21:41:01');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (11,'show_on_browse','1','Show viewer on browse page','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (12,'show_on_view','1','Show viewer on record view page','2025-12-05 13:58:33','2025-12-05 13:58:33');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (13,'homepage_collection_enabled','1',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (14,'homepage_collection_id','2',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (15,'homepage_carousel_height','450px',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (16,'homepage_carousel_autoplay','1',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (17,'homepage_carousel_interval','5000',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (18,'homepage_show_captions','1',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
INSERT IGNORE INTO `iiif_viewer_settings` VALUES (19,'homepage_max_items','12',NULL,'2025-12-05 14:44:46','2025-12-05 14:44:46');
/*!40000 ALTER TABLE `iiif_viewer_settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-12-30 18:05:06

-- =============================================================================
-- IIIF Authentication (IIIF Auth API 1.0)
-- Added: 2025-01-24
-- =============================================================================

-- Auth services configuration
CREATE TABLE IF NOT EXISTS `iiif_auth_service` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `profile` VARCHAR(48) NOT NULL DEFAULT 'login' COMMENT 'login, clickthrough, kiosk, external',
    `auth_version` VARCHAR(10) NOT NULL DEFAULT '1.0' COMMENT '1.0, 2.0',
    `access_profile` VARCHAR(20) DEFAULT NULL COMMENT 'active, kiosk, external -- Auth 2.0 access profile',
    `label` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `confirm_label` VARCHAR(100) DEFAULT 'Login',
    `failure_header` VARCHAR(255) DEFAULT 'Authentication Required',
    `failure_description` TEXT NULL,
    `heading` VARCHAR(255) DEFAULT NULL COMMENT 'Auth 2.0 heading for probe error response',
    `note` TEXT DEFAULT NULL COMMENT 'Auth 2.0 note for probe error response',
    `probe_substitute_width` INT DEFAULT NULL COMMENT 'Width for substitute/degraded image in Auth 2.0 probe response',
    `login_url` VARCHAR(500) NULL COMMENT 'External login URL for login profile',
    `logout_url` VARCHAR(500) NULL,
    `token_ttl` INT DEFAULT 3600 COMMENT 'Token time-to-live in seconds',
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_profile` (`profile`),
    INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Access tokens
CREATE TABLE IF NOT EXISTS `iiif_auth_token` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `token_hash` CHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 hash of token',
    `user_id` INT NULL COMMENT 'AtoM user ID, NULL for anonymous',
    `service_id` INT UNSIGNED NOT NULL,
    `session_id` VARCHAR(128) NULL COMMENT 'Browser session identifier',
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(500) NULL,
    `issued_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `expires_at` TIMESTAMP NOT NULL,
    `last_used_at` TIMESTAMP NULL,
    `is_revoked` TINYINT(1) DEFAULT 0,
    FOREIGN KEY (`service_id`) REFERENCES `iiif_auth_service`(`id`) ON DELETE CASCADE,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_session` (`session_id`),
    INDEX `idx_expires` (`expires_at`),
    INDEX `idx_revoked` (`is_revoked`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Resource-level access control
CREATE TABLE IF NOT EXISTS `iiif_auth_resource` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `object_id` INT NOT NULL COMMENT 'information_object.id',
    `service_id` INT UNSIGNED NOT NULL,
    `apply_to_children` TINYINT(1) DEFAULT 1 COMMENT 'Apply to descendant objects',
    `degraded_access` TINYINT(1) DEFAULT 0 COMMENT 'Allow degraded (thumbnail) access',
    `degraded_width` INT DEFAULT 200 COMMENT 'Max width for degraded access',
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`service_id`) REFERENCES `iiif_auth_service`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `idx_object_service` (`object_id`, `service_id`),
    INDEX `idx_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Repository-level access control
CREATE TABLE IF NOT EXISTS `iiif_auth_repository` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `repository_id` INT NOT NULL COMMENT 'repository.id',
    `service_id` INT UNSIGNED NOT NULL,
    `degraded_access` TINYINT(1) DEFAULT 0,
    `degraded_width` INT DEFAULT 200,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`service_id`) REFERENCES `iiif_auth_service`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `idx_repo_service` (`repository_id`, `service_id`),
    INDEX `idx_repository` (`repository_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Access log for auditing
CREATE TABLE IF NOT EXISTS `iiif_auth_access_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `object_id` INT NULL,
    `user_id` INT NULL,
    `token_id` INT UNSIGNED NULL,
    `action` VARCHAR(74) NOT NULL COMMENT 'view, download, token_request, token_grant, token_deny, logout',
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(500) NULL,
    `details` JSON NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_object` (`object_id`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- IIIF Manifest Cache
-- Added: 2026-02-18
-- =============================================================================

CREATE TABLE IF NOT EXISTS `iiif_manifest_cache` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `object_id` INT NOT NULL,
    `culture` VARCHAR(10) NOT NULL DEFAULT 'en',
    `manifest_json` LONGTEXT NOT NULL,
    `cache_key` VARCHAR(64) NOT NULL COMMENT 'SHA-256 of object signature',
    `page_count` INT DEFAULT NULL COMMENT 'Cached multi-TIFF page count',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `expires_at` TIMESTAMP NULL,
    INDEX `idx_object_culture` (`object_id`, `culture`),
    UNIQUE INDEX `idx_cache_key` (`cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default auth services
INSERT INTO `iiif_auth_service` (`name`, `profile`, `auth_version`, `access_profile`, `label`, `description`, `confirm_label`, `failure_header`, `failure_description`, `heading`, `note`) VALUES
('public', 'clickthrough', '1.0', NULL, 'Public Access', 'Click to access this resource', 'I Agree', 'Access Required', 'Please click to acknowledge terms of use.', NULL, NULL),
('login', 'login', '1.0', NULL, 'Login Required', 'This resource requires authentication', 'Login', 'Authentication Required', 'Please log in to access this resource.', NULL, NULL),
('restricted', 'login', '1.0', NULL, 'Restricted Access', 'This resource has restricted access', 'Request Access', 'Restricted Content', 'This content is restricted. Please contact the repository for access.', NULL, NULL),
('public-v2', 'clickthrough', '2.0', 'active', 'Public Access', 'Click to access this resource', 'I Agree', 'Access Required', 'Please click to acknowledge terms of use.', 'Terms of Use', 'Please accept the terms of use to access this resource.'),
('login-v2', 'login', '2.0', 'active', 'Login Required', 'This resource requires authentication', 'Login', 'Authentication Required', 'Please log in to access this resource.', 'Authentication Required', 'You need to log in to view this content.'),
('restricted-v2', 'login', '2.0', 'active', 'Restricted Access', 'This resource has restricted access', 'Request Access', 'Restricted Content', 'This content is restricted. Please contact the repository for access.', 'Restricted Content', 'This content is restricted. Contact the archive for access.')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

--
-- Table structure for table `iiif_saved_view`
--
-- Backing store for IIIF Content State short tokens. ContentStateService reads
-- and writes this table in three places and it was never declared here, so the
-- Content State API answered every call with "Table 'iiif_saved_view' doesn't
-- exist" on any install that had not created it by hand.
--

CREATE TABLE IF NOT EXISTS `iiif_saved_view` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token` VARCHAR(191) NOT NULL COMMENT 'short token handed out in share links',
  `state_json` LONGTEXT NOT NULL COMMENT 'the Content State JSON-LD this token resolves to',
  `user_id` BIGINT UNSIGNED DEFAULT NULL,
  `object_id` BIGINT UNSIGNED DEFAULT NULL,
  `click_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME DEFAULT NULL,
  `created_ip` VARCHAR(45) DEFAULT NULL COMMENT 'INET6_NTOA length, so IPv6 fits',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token` (`token`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/audio_description.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ahgIiifPlugin - audio-description tracks (WebVTT kind="descriptions") for
-- accessibility. One described track per digital object (video).

CREATE TABLE IF NOT EXISTS `media_audio_description` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `digital_object_id` INT NOT NULL,
    `object_id`         INT DEFAULT NULL,
    `language`          VARCHAR(10) NOT NULL DEFAULT 'en',
    `label`             VARCHAR(120) NOT NULL DEFAULT 'Audio description',
    `vtt_content`       MEDIUMTEXT NULL,
    `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_do` (`digital_object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/migration_iiif_ai_extract.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ahgIiifPlugin - IIIF AI Extract (#220)
-- Region-scoped, VLM-driven extractions over IIIF canvases.
-- Run once on PSIS (archive) + archaeology. No ENUM (VARCHAR + COMMENT per house rule).

CREATE TABLE IF NOT EXISTS iiif_ai_extract (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  object_id         INT NOT NULL,
  digital_object_id INT NULL,
  canvas_index      INT NOT NULL DEFAULT 0,
  region            VARCHAR(64)  NOT NULL DEFAULT 'full' COMMENT 'full or x,y,w,h (IIIF Image API region)',
  task              VARCHAR(20)  NOT NULL               COMMENT 'caption, describe, transcribe, entities, tags',
  model             VARCHAR(120) NULL                   COMMENT 'gateway model id, e.g. llava:7b',
  prompt            TEXT NULL,
  output_text       LONGTEXT NULL,
  output_json       JSON NULL,
  confidence        DECIMAL(5,4) NULL,
  status            VARCHAR(20)  NOT NULL DEFAULT 'draft' COMMENT 'draft, approved, rejected',
  created_by        INT NULL,
  created_at        DATETIME NULL,
  updated_at        DATETIME NULL,
  KEY idx_object (object_id),
  KEY idx_status (status),
  KEY idx_object_canvas (object_id, canvas_index)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Merged in from database/migration_iiif_saved_view.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- Migration: Add iiif_saved_view table for Content State sharing
-- Issue: #70 Content State API
-- Description: Persists short tokens for IIIF Content State sharing.
-- Short tokens (32-char alphanumeric) are stored in DB with TTL.
-- Long-form tokens are direct base64url(JSON) - no DB needed.

CREATE TABLE IF NOT EXISTS `iiif_saved_view` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `token` CHAR(32) NOT NULL COMMENT 'Short token lookup key',
    `state_json` TEXT NOT NULL COMMENT 'Full Content State JSON',
    `user_id` INT UNSIGNED DEFAULT NULL COMMENT 'User who created this saved view',
    `object_id` INT UNSIGNED DEFAULT NULL COMMENT 'Associated information_object.id',
    `expires_at` DATETIME NOT NULL COMMENT 'Auto-delete after TTL',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `click_count` INT UNSIGNED DEFAULT 0 COMMENT 'Analytics: how many times this link was used',
    `created_ip` VARCHAR(45) DEFAULT NULL COMMENT 'IPv4 or IPv6 of creator',
    UNIQUE KEY `uk_token` (`token`),
    INDEX `idx_saved_view_object` (`object_id`),
    INDEX `idx_saved_view_user` (`user_id`),
    INDEX `idx_saved_view_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/migration_object_security_classification.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- Migration: Add object_security_classification table
-- Issue: #70 Authorization Flow 2.0 clearance propagation
-- Description: Stores clearance/classification level per information_object.
-- Maps to EAD <accessrestrict> / <userestrict> / NDA rules.
-- Clearance level drives which auth service protects the object.

CREATE TABLE IF NOT EXISTS `object_security_classification` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `object_id` INT UNSIGNED NOT NULL COMMENT 'information_object.id',
    `classification_level` VARCHAR(50) NOT NULL DEFAULT 'restricted'
        COMMENT 'open | restricted | confidential | secret | top-secret',
    `classification_authority` VARCHAR(255) DEFAULT NULL COMMENT 'Policy or legal basis',
    `exemption_category` VARCHAR(100) DEFAULT NULL COMMENT 'FOIA / PA / other exemption',
    `available_on` DATETIME DEFAULT NULL COMMENT 'Declassification date (NULL = never)',
    `issued_at` DATETIME DEFAULT NULL COMMENT 'Date classification was applied',
    `issued_by` INT UNSIGNED DEFAULT NULL COMMENT 'actor.id who classified',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_object_classification` (`object_id`),
    INDEX `idx_classification_level` (`classification_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: iiif_office_preview (#231) - queue and state of Office PDF display copies
CREATE TABLE IF NOT EXISTS `iiif_office_preview` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `digital_object_id` INT NOT NULL COMMENT 'Master digital object',
  `object_id` INT NOT NULL COMMENT 'Information object',
  `source_checksum` VARCHAR(255) DEFAULT NULL COMMENT 'Master checksum the copy was made from',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, processing, ready, failed',
  `pdf_path` VARCHAR(1024) DEFAULT NULL COMMENT 'Web-root relative path under uploads/r',
  `pdf_size` BIGINT UNSIGNED DEFAULT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `error_message` VARCHAR(500) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `started_at` DATETIME DEFAULT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_office_preview_do` (`digital_object_id`),
  KEY `idx_office_preview_status` (`status`),
  KEY `idx_office_preview_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Manifest check results. Same as migrations/002_iiif_validation.sql.
CREATE TABLE IF NOT EXISTS iiif_validation_result (
    id INT AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    validation_type VARCHAR(100) NOT NULL,
    status VARCHAR(50) NOT NULL,
    details TEXT NULL,
    validated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    validated_by INT NULL,
    INDEX idx_object (object_id),
    INDEX idx_type (validation_type),
    INDEX idx_status (status),
    INDEX idx_validated (validated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
