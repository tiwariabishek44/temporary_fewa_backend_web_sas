-- Tenant schema dump (auto-generated). Do not hand-edit.
-- Regenerate with: php artisan tenants:dump-schema
-- Cutoff migration: 2026_07_23_120000_add_routing_status_to_form_submissions_table
-- Generated at: 2026-07-23T04:18:43+00:00
-- Loaded by: ProvisionTenantJob::stepMigrate (skips 170+ sequential migrations)

SET FOREIGN_KEY_CHECKS=0;

/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `about_page_faqs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `about_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `question` json DEFAULT NULL,
  `answer` json DEFAULT NULL,
  `question_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`question`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `question_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`question`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `question_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`question`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `answer_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`answer`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `answer_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`answer`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `answer_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`answer`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `about_page_faqs_about_page_id_foreign` (`about_page_id`),
  KEY `about_page_faqs_created_by_foreign` (`created_by`),
  KEY `about_page_faqs_updated_by_foreign` (`updated_by`),
  KEY `about_page_faqs_order_index_index` (`order_index`),
  CONSTRAINT `about_page_faqs_about_page_id_foreign` FOREIGN KEY (`about_page_id`) REFERENCES `about_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `about_page_faqs_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `about_page_faqs_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `about_page_faqs` WRITE;
/*!40000 ALTER TABLE `about_page_faqs` DISABLE KEYS */;
/*!40000 ALTER TABLE `about_page_faqs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `about_page_mottoes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `about_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `about_page_mottoes_about_page_id_foreign` (`about_page_id`),
  KEY `about_page_mottoes_created_by_foreign` (`created_by`),
  KEY `about_page_mottoes_updated_by_foreign` (`updated_by`),
  KEY `about_page_mottoes_order_index_index` (`order_index`),
  CONSTRAINT `about_page_mottoes_about_page_id_foreign` FOREIGN KEY (`about_page_id`) REFERENCES `about_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `about_page_mottoes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `about_page_mottoes_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `about_page_mottoes` WRITE;
/*!40000 ALTER TABLE `about_page_mottoes` DISABLE KEYS */;
/*!40000 ALTER TABLE `about_page_mottoes` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `about_page_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `about_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `value` json DEFAULT NULL,
  `value_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `value_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `value_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `about_page_values_about_page_id_foreign` (`about_page_id`),
  KEY `about_page_values_created_by_foreign` (`created_by`),
  KEY `about_page_values_updated_by_foreign` (`updated_by`),
  KEY `about_page_values_order_index_index` (`order_index`),
  CONSTRAINT `about_page_values_about_page_id_foreign` FOREIGN KEY (`about_page_id`) REFERENCES `about_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `about_page_values_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `about_page_values_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `about_page_values` WRITE;
/*!40000 ALTER TABLE `about_page_values` DISABLE KEYS */;
/*!40000 ALTER TABLE `about_page_values` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `about_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `story_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `banner_title` json DEFAULT NULL,
  `banner_subtitle` json DEFAULT NULL,
  `story_title` json DEFAULT NULL,
  `story_body` json DEFAULT NULL,
  `story_image_alt` json DEFAULT NULL,
  `banner_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `banner_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `story_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `story_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `story_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `story_body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `story_body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `story_body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `story_image_alt_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_image_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `story_image_alt_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_image_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `story_image_alt_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`story_image_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `about_pages_created_by_foreign` (`created_by`),
  KEY `about_pages_updated_by_foreign` (`updated_by`),
  CONSTRAINT `about_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `about_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `about_pages` WRITE;
/*!40000 ALTER TABLE `about_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `about_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accounting_categories_slug_unique` (`slug`),
  KEY `acc_cat_type_active_order_idx` (`type`,`is_active`,`order_index`),
  KEY `acc_cat_parent_idx` (`parent_id`),
  CONSTRAINT `accounting_categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `accounting_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `accounting_categories` WRITE;
/*!40000 ALTER TABLE `accounting_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `accounting_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` bigint unsigned NOT NULL,
  `amount_npr` decimal(12,2) NOT NULL,
  `occurred_on` date NOT NULL,
  `reference_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payee_or_payer` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_method_id` bigint unsigned DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `description_ne` text COLLATE utf8mb4_unicode_ci,
  `receipt_file_id` bigint unsigned DEFAULT NULL,
  `source` enum('manual','membership_payment') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `source_payment_id` bigint unsigned DEFAULT NULL,
  `recorded_by_admin_user_id` bigint unsigned DEFAULT NULL,
  `voided_at` timestamp NULL DEFAULT NULL,
  `void_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `acc_tx_source_payment_uniq` (`source`,`source_payment_id`),
  KEY `accounting_transactions_payment_method_id_foreign` (`payment_method_id`),
  KEY `accounting_transactions_receipt_file_id_foreign` (`receipt_file_id`),
  KEY `accounting_transactions_source_payment_id_foreign` (`source_payment_id`),
  KEY `accounting_transactions_recorded_by_admin_user_id_foreign` (`recorded_by_admin_user_id`),
  KEY `acc_tx_type_date_idx` (`type`,`occurred_on`),
  KEY `acc_tx_cat_date_idx` (`category_id`,`occurred_on`),
  KEY `acc_tx_voided_idx` (`voided_at`),
  KEY `acc_tx_occurred_idx` (`occurred_on`),
  CONSTRAINT `accounting_transactions_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `accounting_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `accounting_transactions_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `accounting_transactions_receipt_file_id_foreign` FOREIGN KEY (`receipt_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `accounting_transactions_recorded_by_admin_user_id_foreign` FOREIGN KEY (`recorded_by_admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `accounting_transactions_source_payment_id_foreign` FOREIGN KEY (`source_payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `accounting_transactions` WRITE;
/*!40000 ALTER TABLE `accounting_transactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `accounting_transactions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `activity_category_id` bigint unsigned DEFAULT NULL,
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_date` date DEFAULT NULL,
  `banner_file_id` bigint unsigned DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `is_example` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `activities_slug_unique` (`slug`),
  KEY `activities_activity_category_id_foreign` (`activity_category_id`),
  KEY `activities_banner_file_id_foreign` (`banner_file_id`),
  KEY `activities_is_published_index` (`is_published`),
  KEY `activities_is_example_index` (`is_example`),
  KEY `activities_sort_order_index` (`sort_order`),
  KEY `activities_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `activities_activity_category_id_foreign` FOREIGN KEY (`activity_category_id`) REFERENCES `activity_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `activities_banner_file_id_foreign` FOREIGN KEY (`banner_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `activities` WRITE;
/*!40000 ALTER TABLE `activities` DISABLE KEYS */;
/*!40000 ALTER TABLE `activities` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `activity_categories_slug_unique` (`slug`),
  KEY `activity_categories_sort_order_index` (`sort_order`),
  KEY `activity_categories_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `activity_categories` WRITE;
/*!40000 ALTER TABLE `activity_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `activity_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_members` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `activity_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `activity_members_member_id_foreign` (`member_id`),
  KEY `activity_members_activity_id_sort_order_index` (`activity_id`,`sort_order`),
  CONSTRAINT `activity_members_activity_id_foreign` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `activity_members_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `activity_members` WRITE;
/*!40000 ALTER TABLE `activity_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `activity_members` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_photos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `activity_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `activity_photos_file_id_foreign` (`file_id`),
  KEY `activity_photos_activity_id_sort_order_index` (`activity_id`,`sort_order`),
  CONSTRAINT `activity_photos_activity_id_foreign` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `activity_photos_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `activity_photos` WRITE;
/*!40000 ALTER TABLE `activity_photos` DISABLE KEYS */;
/*!40000 ALTER TABLE `activity_photos` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ad_banner_dismissals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ad_banner_id` bigint unsigned NOT NULL,
  `device_id` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'sha256 of raw device id + tenant secret',
  `dismissed_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ad_banner_dismissals_unique` (`ad_banner_id`,`device_id`),
  KEY `ad_banner_dismissals_device_id_index` (`device_id`),
  CONSTRAINT `ad_banner_dismissals_ad_banner_id_foreign` FOREIGN KEY (`ad_banner_id`) REFERENCES `ad_banners` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ad_banner_dismissals` WRITE;
/*!40000 ALTER TABLE `ad_banner_dismissals` DISABLE KEYS */;
/*!40000 ALTER TABLE `ad_banner_dismissals` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ad_banner_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ad_banner_id` bigint unsigned NOT NULL,
  `event_type` enum('impression','click','dismiss') COLLATE utf8mb4_unicode_ci NOT NULL,
  `page` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Page slug or "overlay"',
  `device_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ad_banner_events_user_id_foreign` (`user_id`),
  KEY `ad_banner_events_banner_type_time_idx` (`ad_banner_id`,`event_type`,`created_at`),
  KEY `ad_banner_events_event_type_created_at_index` (`event_type`,`created_at`),
  CONSTRAINT `ad_banner_events_ad_banner_id_foreign` FOREIGN KEY (`ad_banner_id`) REFERENCES `ad_banners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ad_banner_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ad_banner_events` WRITE;
/*!40000 ALTER TABLE `ad_banner_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `ad_banner_events` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ad_banners` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `title` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Internal label, not user-visible',
  `image_file_id` bigint unsigned NOT NULL,
  `redirect_url` varchar(1024) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Normalized, always starts with https://',
  `show_from` datetime DEFAULT NULL,
  `show_until` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `target_pages` json NOT NULL COMMENT 'JSON array of page slugs: home, members, news, notice, events',
  `show_as_overlay` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Show as overlay poster on first visit',
  `show_on_web` tinyint(1) NOT NULL DEFAULT '1',
  `show_on_mobile` tinyint(1) NOT NULL DEFAULT '1',
  `click_count` int unsigned NOT NULL DEFAULT '0',
  `impression_count` int unsigned NOT NULL DEFAULT '0',
  `dismiss_count` int unsigned NOT NULL DEFAULT '0',
  `last_clicked_at` datetime DEFAULT NULL,
  `last_impression_at` datetime DEFAULT NULL,
  `last_dismissed_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ad_banners_image_file_id_foreign` (`image_file_id`),
  KEY `ad_banners_created_by_foreign` (`created_by`),
  KEY `ad_banners_updated_by_foreign` (`updated_by`),
  KEY `ad_banners_active_window_idx` (`is_active`,`show_from`,`show_until`),
  KEY `ad_banners_overlay_active_idx` (`show_as_overlay`,`is_active`),
  KEY `ad_banners_show_from_index` (`show_from`),
  KEY `ad_banners_show_until_index` (`show_until`),
  KEY `ad_banners_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `ad_banners_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ad_banners_image_file_id_foreign` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ad_banners_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ad_banners` WRITE;
/*!40000 ALTER TABLE `ad_banners` DISABLE KEYS */;
/*!40000 ALTER TABLE `ad_banners` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `addresses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `addressable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `addressable_id` bigint unsigned NOT NULL,
  `kind` enum('permanent','temporary') COLLATE utf8mb4_unicode_ci NOT NULL,
  `country_code` char(2) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ISO-3166-1 alpha-2, uppercase.',
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `ward` smallint unsigned DEFAULT NULL COMMENT 'Numbered 1..N within the local level.',
  `administrative_area` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'State / emirate / prefecture / county. Stores the subdivision CODE where one exists (e.g. "DU"), else free text.',
  `locality` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'City.',
  `dependent_locality` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `postal_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_line1` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Also carries Nepal''s "Tole / Street".',
  `address_line2` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `formatted` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `addresses_subject_kind_unique` (`addressable_type`,`addressable_id`,`kind`),
  KEY `addresses_addressable_type_addressable_id_index` (`addressable_type`,`addressable_id`),
  KEY `addresses_province_id_foreign` (`province_id`),
  KEY `addresses_district_id_foreign` (`district_id`),
  KEY `addresses_local_level_id_foreign` (`local_level_id`),
  KEY `addresses_country_code_district_id_index` (`country_code`,`district_id`),
  CONSTRAINT `addresses_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `addresses_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `addresses_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `addresses` WRITE;
/*!40000 ALTER TABLE `addresses` DISABLE KEYS */;
/*!40000 ALTER TABLE `addresses` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_mail_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `display_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_address` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `smtp_host` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `smtp_port` smallint unsigned NOT NULL DEFAULT '587',
  `smtp_encryption` enum('tls','ssl','none') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'tls',
  `smtp_username` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `smtp_password` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `imap_host` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `imap_port` smallint unsigned NOT NULL DEFAULT '993',
  `imap_encryption` enum('ssl','tls','none') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ssl',
  `imap_username` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `imap_password` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT '0',
  `last_synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admin_mail_accounts_admin_user_id_unique` (`admin_user_id`),
  KEY `admin_mail_accounts_email_address_index` (`email_address`),
  CONSTRAINT `admin_mail_accounts_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_mail_accounts` WRITE;
/*!40000 ALTER TABLE `admin_mail_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_mail_accounts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_notes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text COLLATE utf8mb4_unicode_ci,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `admin_notes_admin_user_id_order_index_index` (`admin_user_id`,`order_index`),
  CONSTRAINT `admin_notes_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_notes` WRITE;
/*!40000 ALTER TABLE `admin_notes` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_notes` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_todos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `status` enum('todo','done') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'todo',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `admin_todos_admin_user_id_status_index` (`admin_user_id`,`status`),
  KEY `admin_todos_admin_user_id_order_index_index` (`admin_user_id`,`order_index`),
  CONSTRAINT `admin_todos_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_todos` WRITE;
/*!40000 ALTER TABLE `admin_todos` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_todos` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_user_has_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admin_user_has_permissions_admin_user_id_permission_id_unique` (`admin_user_id`,`permission_id`),
  KEY `admin_user_has_permissions_permission_id_foreign` (`permission_id`),
  CONSTRAINT `admin_user_has_permissions_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `admin_user_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_user_has_permissions` WRITE;
/*!40000 ALTER TABLE `admin_user_has_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_user_has_permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_user_has_roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admin_user_has_roles_admin_user_id_role_id_unique` (`admin_user_id`,`role_id`),
  KEY `admin_user_has_roles_role_id_foreign` (`role_id`),
  CONSTRAINT `admin_user_has_roles_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `admin_user_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_user_has_roles` WRITE;
/*!40000 ALTER TABLE `admin_user_has_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_user_has_roles` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `avatar_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `username` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admin_users_username_unique` (`username`),
  UNIQUE KEY `admin_users_email_unique` (`email`),
  KEY `admin_users_sub_org_id_index` (`sub_org_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_users` WRITE;
/*!40000 ALTER TABLE `admin_users` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `adr_report_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `adr_report_id` bigint unsigned NOT NULL,
  `disk` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'private',
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size_bytes` int unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `adr_report_attachments_adr_report_id_foreign` (`adr_report_id`),
  CONSTRAINT `adr_report_attachments_adr_report_id_foreign` FOREIGN KEY (`adr_report_id`) REFERENCES `adr_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `adr_report_attachments` WRITE;
/*!40000 ALTER TABLE `adr_report_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `adr_report_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `adr_report_counters` (
  `year` smallint unsigned NOT NULL,
  `last_seq` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `adr_report_counters` WRITE;
/*!40000 ALTER TABLE `adr_report_counters` DISABLE KEYS */;
/*!40000 ALTER TABLE `adr_report_counters` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `adr_report_feedback` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `adr_report_id` bigint unsigned NOT NULL,
  `admin_user_id` bigint unsigned NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `adr_report_feedback_admin_user_id_foreign` (`admin_user_id`),
  KEY `adr_report_feedback_adr_report_id_created_at_index` (`adr_report_id`,`created_at`),
  CONSTRAINT `adr_report_feedback_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `adr_report_feedback_adr_report_id_foreign` FOREIGN KEY (`adr_report_id`) REFERENCES `adr_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `adr_report_feedback` WRITE;
/*!40000 ALTER TABLE `adr_report_feedback` DISABLE KEYS */;
/*!40000 ALTER TABLE `adr_report_feedback` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `adr_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `medicine_id` bigint unsigned DEFAULT NULL,
  `tracking_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_id` bigint unsigned NOT NULL,
  `status` enum('submitted','under_review','reviewed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'submitted',
  `submitted_at` timestamp NOT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `patient_initials` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_age` smallint unsigned NOT NULL,
  `patient_gender` enum('male','female','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_weight_kg` decimal(5,2) DEFAULT NULL,
  `drug_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `drug_strength_dose` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `drug_route` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `therapy_from` date DEFAULT NULL,
  `therapy_to` date DEFAULT NULL,
  `reaction_description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `reaction_onset_date` date DEFAULT NULL,
  `seriousness` enum('serious','non_serious') COLLATE utf8mb4_unicode_ci NOT NULL,
  `outcome` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_medicines` text COLLATE utf8mb4_unicode_ci,
  `medical_history` text COLLATE utf8mb4_unicode_ci,
  `other_comments` text COLLATE utf8mb4_unicode_ci,
  `pharmacy_name_snapshot` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dda_license_snapshot` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `adr_reports_tracking_id_unique` (`tracking_id`),
  KEY `adr_reports_member_id_status_submitted_at_index` (`member_id`,`status`,`submitted_at`),
  KEY `adr_reports_status_submitted_at_index` (`status`,`submitted_at`),
  KEY `adr_reports_status_index` (`status`),
  KEY `adr_reports_medicine_id_index` (`medicine_id`),
  CONSTRAINT `adr_reports_medicine_id_foreign` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `adr_reports_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `adr_reports` WRITE;
/*!40000 ALTER TABLE `adr_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `adr_reports` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `alert_audit_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `alert_id` bigint unsigned NOT NULL,
  `actor_admin_user_id` bigint unsigned DEFAULT NULL,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` enum('submitted','approved','hidden','restored','marked_resolved','marked_false_alarm','edited','archived') COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `alert_audit_log_actor_admin_user_id_foreign` (`actor_admin_user_id`),
  KEY `alert_audit_log_actor_user_id_foreign` (`actor_user_id`),
  KEY `alert_audit_log_alert_id_created_at_index` (`alert_id`,`created_at`),
  KEY `alert_audit_log_action_created_at_index` (`action`,`created_at`),
  CONSTRAINT `alert_audit_log_actor_admin_user_id_foreign` FOREIGN KEY (`actor_admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `alert_audit_log_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `alert_audit_log_alert_id_foreign` FOREIGN KEY (`alert_id`) REFERENCES `alerts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alert_audit_log` WRITE;
/*!40000 ALTER TABLE `alert_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `alert_audit_log` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `alert_photos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `alert_id` bigint unsigned NOT NULL,
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Private storage path under storage/app/private/alerts/{id}/',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `alert_photos_alert_id_sort_order_index` (`alert_id`,`sort_order`),
  CONSTRAINT `alert_photos_alert_id_foreign` FOREIGN KEY (`alert_id`) REFERENCES `alerts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alert_photos` WRITE;
/*!40000 ALTER TABLE `alert_photos` DISABLE KEYS */;
/*!40000 ALTER TABLE `alert_photos` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `alerts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `posted_by_user_id` bigint unsigned DEFAULT NULL,
  `posted_by_admin_user_id` bigint unsigned DEFAULT NULL,
  `category` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'From AlertCategoryCatalog::KEYS',
  `severity` enum('alert','normal') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'alert',
  `status` enum('pending','active','resolved','false_alarm','archived','hidden') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `address_text` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `show_phone` tinyint(1) NOT NULL DEFAULT '0',
  `contact_phone` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Snapshot of poster phone at publish time',
  `published_at` timestamp NULL DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL COMMENT 'Auto-archive when published_at + archive_after_days is reached',
  `hidden_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `body_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `body_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `alerts_posted_by_user_id_foreign` (`posted_by_user_id`),
  KEY `alerts_posted_by_admin_user_id_foreign` (`posted_by_admin_user_id`),
  KEY `alerts_status_published_at_index` (`status`,`published_at`),
  KEY `alerts_category_status_index` (`category`,`status`),
  KEY `alerts_expires_at_index` (`expires_at`),
  CONSTRAINT `alerts_posted_by_admin_user_id_foreign` FOREIGN KEY (`posted_by_admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `alerts_posted_by_user_id_foreign` FOREIGN KEY (`posted_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `alerts` WRITE;
/*!40000 ALTER TABLE `alerts` DISABLE KEYS */;
/*!40000 ALTER TABLE `alerts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `announcement_banners` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Admin-facing label and modal heading',
  `image_file_id` bigint unsigned DEFAULT NULL,
  `pdf_file_id` bigint unsigned DEFAULT NULL,
  `link_url` varchar(1024) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional click-through URL',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `display_order` int unsigned NOT NULL DEFAULT '0' COMMENT 'Carousel order (ascending)',
  `starts_at` datetime DEFAULT NULL COMMENT 'Null = no lower bound',
  `ends_at` datetime DEFAULT NULL COMMENT 'Null = no upper bound',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `announcement_banners_image_file_id_foreign` (`image_file_id`),
  KEY `announcement_banners_pdf_file_id_foreign` (`pdf_file_id`),
  KEY `announcement_banners_created_by_foreign` (`created_by`),
  KEY `announcement_banners_updated_by_foreign` (`updated_by`),
  KEY `ann_banners_active_window_idx` (`is_active`,`starts_at`,`ends_at`),
  KEY `ann_banners_order_idx` (`display_order`),
  KEY `announcement_banners_starts_at_index` (`starts_at`),
  KEY `announcement_banners_ends_at_index` (`ends_at`),
  KEY `announcement_banners_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `announcement_banners_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `announcement_banners_image_file_id_foreign` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `announcement_banners_pdf_file_id_foreign` FOREIGN KEY (`pdf_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `announcement_banners_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `announcement_banners` WRITE;
/*!40000 ALTER TABLE `announcement_banners` DISABLE KEYS */;
/*!40000 ALTER TABLE `announcement_banners` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value_string` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value_int` int DEFAULT NULL,
  `value_bool` tinyint(1) DEFAULT NULL,
  `value_json` json DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `app_settings_key_unique` (`key`),
  KEY `app_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `app_settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `app_settings` WRITE;
/*!40000 ALTER TABLE `app_settings` DISABLE KEYS */;
INSERT INTO `app_settings` VALUES (1,'features.dashboard.show_downloads',NULL,NULL,1,NULL,NULL,'2026-07-23 04:16:31','2026-07-23 04:16:31'),(2,'features.dashboard.show_notifications',NULL,NULL,1,NULL,NULL,'2026-07-23 04:16:31','2026-07-23 04:16:31'),(3,'banners.allowed_slots',NULL,NULL,NULL,'[\"web_home_top\", \"web_notices_sidebar\", \"dashboard_top\", \"app_home_top\"]',NULL,'2026-07-23 04:16:31','2026-07-23 04:16:31'),(4,'auth.otp_channel','email',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(5,'billing.invoice_auto_due_days',NULL,7,NULL,NULL,NULL,'2026-07-23 04:16:35','2026-07-23 04:16:35'),(6,'media.profile_default_path','placeholders/samle-profile-picture.jpeg',NULL,NULL,NULL,NULL,'2026-07-23 04:16:35','2026-07-23 04:16:35'),(7,'i18n.default_locale_web','en',NULL,NULL,NULL,NULL,'2026-07-23 04:16:40','2026-07-23 04:16:40'),(8,'i18n.default_locale_app','en',NULL,NULL,NULL,NULL,'2026-07-23 04:16:40','2026-07-23 04:16:40'),(9,'membership.requires_payment',NULL,NULL,1,NULL,NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(10,'membership.requires_approval',NULL,NULL,1,NULL,NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(11,'membership.has_types',NULL,NULL,1,NULL,NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(12,'membership.grace_period_days',NULL,7,NULL,NULL,NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(13,'membership.payment_methods',NULL,NULL,NULL,'[\"manual_slip\"]',NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(14,'membership.default_type_id',NULL,1,NULL,NULL,NULL,'2026-07-23 04:16:51','2026-07-23 04:16:51'),(15,'cms.menu_config',NULL,NULL,NULL,'[{\"id\": \"page.home\", \"type\": \"page\", \"module\": null, \"visible\": true, \"label_en\": \"Home\", \"label_ne\": \"गृहपृष्ठ\", \"page_key\": \"home\", \"placement\": \"navbar\"}, {\"id\": \"page.about\", \"type\": \"page\", \"module\": \"cms_pages\", \"visible\": true, \"label_en\": \"About Us\", \"label_ne\": \"हाम्रो बारेमा\", \"page_key\": \"about\", \"placement\": \"footer\"}, {\"id\": \"page.news\", \"type\": \"page\", \"module\": \"cms_pages\", \"visible\": true, \"label_en\": \"News\", \"label_ne\": \"समाचार\", \"page_key\": \"news\", \"placement\": \"navbar\"}, {\"id\": \"page.notices\", \"type\": \"page\", \"module\": \"cms_pages\", \"visible\": true, \"label_en\": \"Notices\", \"label_ne\": \"सूचनाहरू\", \"page_key\": \"notices\", \"placement\": \"navbar\"}, {\"id\": \"page.press_releases\", \"type\": \"page\", \"module\": \"press_releases\", \"visible\": true, \"label_en\": \"Press Releases\", \"label_ne\": \"प्रेस विज्ञप्ति\", \"page_key\": \"press_releases\", \"placement\": \"navbar\"}, {\"id\": \"page.members\", \"type\": \"page\", \"module\": \"cms_pages\", \"visible\": true, \"label_en\": \"Members\", \"label_ne\": \"सदस्यहरू\", \"page_key\": \"members\", \"placement\": \"navbar\"}, {\"id\": \"page.events\", \"type\": \"page\", \"module\": \"events\", \"visible\": true, \"label_en\": \"Events\", \"label_ne\": \"कार्यक्रमहरू\", \"page_key\": \"events\", \"placement\": \"navbar\"}, {\"id\": \"page.media\", \"type\": \"page\", \"module\": \"media_gallery\", \"visible\": true, \"label_en\": \"Media\", \"label_ne\": \"मिडिया\", \"page_key\": \"media\", \"placement\": \"navbar\"}, {\"id\": \"page.fundraiser\", \"type\": \"page\", \"module\": \"fund_raiser\", \"visible\": true, \"label_en\": \"Fundraiser\", \"label_ne\": \"कोष सङ्कलन\", \"page_key\": \"fundraiser\", \"placement\": \"navbar\"}, {\"id\": \"page.downloads\", \"type\": \"page\", \"module\": \"downloads\", \"visible\": true, \"label_en\": \"Downloads\", \"label_ne\": \"डाउनलोडहरू\", \"page_key\": \"downloads\", \"placement\": \"footer\"}, {\"id\": \"page.legal\", \"type\": \"page\", \"module\": \"legal_documents\", \"visible\": true, \"label_en\": \"Legal\", \"label_ne\": \"कानूनी\", \"page_key\": \"legal\", \"placement\": \"navbar\"}, {\"id\": \"page.businesses\", \"type\": \"page\", \"module\": \"business_directory\", \"visible\": true, \"label_en\": \"Business Directory\", \"label_ne\": \"व्यापार निर्देशिका\", \"page_key\": \"businesses\", \"placement\": \"navbar\"}, {\"id\": \"page.ncda_directory\", \"type\": \"page\", \"module\": \"ncda_business_directory\", \"visible\": true, \"label_en\": \"Business Directory\", \"label_ne\": \"व्यापार निर्देशिका\", \"page_key\": \"ncda-directory\", \"placement\": \"navbar\"}, {\"id\": \"page.professionals\", \"type\": \"page\", \"module\": \"professionals\", \"visible\": true, \"label_en\": \"Professionals\", \"label_ne\": \"पेशेवरहरू\", \"page_key\": \"professionals\", \"placement\": \"navbar\"}, {\"id\": \"page.recalls\", \"type\": \"page\", \"module\": \"recall_reporting\", \"visible\": true, \"label_en\": \"Recalls\", \"label_ne\": \"रिकल\", \"page_key\": \"recalls\", \"placement\": \"navbar\"}, {\"id\": \"page.activities\", \"type\": \"page\", \"module\": \"activities\", \"visible\": true, \"label_en\": \"Our Works\", \"label_ne\": \"Our Works\", \"page_key\": \"activities\", \"placement\": \"navbar\"}, {\"id\": \"page.services\", \"type\": \"page\", \"module\": \"services\", \"visible\": true, \"label_en\": \"Services\", \"label_ne\": \"Services\", \"page_key\": \"services\", \"placement\": \"navbar\"}, {\"id\": \"page.remittance\", \"type\": \"page\", \"module\": \"remittance\", \"visible\": true, \"label_en\": \"Remittance\", \"label_ne\": \"रेमिट्यान्स\", \"page_key\": \"remittance\", \"placement\": \"navbar\"}, {\"id\": \"page.medicine_definitions\", \"type\": \"page\", \"module\": \"medicines\", \"visible\": true, \"label_en\": \"Medicine Glossary\", \"label_ne\": \"औषधि शब्दावली\", \"page_key\": \"medicine-definitions\", \"placement\": \"navbar\"}, {\"id\": \"page.contact\", \"type\": \"page\", \"module\": \"cms_pages\", \"visible\": true, \"label_en\": \"Contact Us\", \"label_ne\": \"सम्पर्क\", \"page_key\": \"contact\", \"placement\": \"footer\"}]',NULL,'2026-07-23 04:17:02','2026-07-23 04:17:02');
/*!40000 ALTER TABLE `app_settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `areas` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `local_level_id` bigint unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `areas_local_level_id_index` (`local_level_id`),
  CONSTRAINT `areas_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `areas` WRITE;
/*!40000 ALTER TABLE `areas` DISABLE KEYS */;
/*!40000 ALTER TABLE `areas` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `associate_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `placement` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'home_section',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `associate_types_created_by_foreign` (`created_by`),
  KEY `associate_types_updated_by_foreign` (`updated_by`),
  KEY `associate_types_placement_index` (`placement`),
  KEY `associate_types_is_active_index` (`is_active`),
  KEY `associate_types_order_index_index` (`order_index`),
  CONSTRAINT `associate_types_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `associate_types_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `associate_types` WRITE;
/*!40000 ALTER TABLE `associate_types` DISABLE KEYS */;
INSERT INTO `associate_types` (`id`, `placement`, `is_active`, `order_index`, `created_by`, `updated_by`, `created_at`, `updated_at`, `name`, `description`) VALUES (1,'home_section',1,100,NULL,NULL,'2026-07-23 04:17:13','2026-07-23 04:17:13','{\"en\": \"Partners\", \"ne\": \"साझेदार\"}','{}');
/*!40000 ALTER TABLE `associate_types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `associates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `associate_type_id` bigint unsigned NOT NULL,
  `logo_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `link_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `logo_alt` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `logo_alt_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`logo_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `logo_alt_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`logo_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `logo_alt_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`logo_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `associates_associate_type_id_foreign` (`associate_type_id`),
  KEY `associates_created_by_foreign` (`created_by`),
  KEY `associates_updated_by_foreign` (`updated_by`),
  KEY `associates_is_active_index` (`is_active`),
  KEY `associates_order_index_index` (`order_index`),
  CONSTRAINT `associates_associate_type_id_foreign` FOREIGN KEY (`associate_type_id`) REFERENCES `associate_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `associates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `associates_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `associates` WRITE;
/*!40000 ALTER TABLE `associates` DISABLE KEYS */;
/*!40000 ALTER TABLE `associates` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `availability_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `network_id` bigint unsigned DEFAULT NULL,
  `submission_id` bigint unsigned DEFAULT NULL,
  `actor_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `actor_id` bigint unsigned DEFAULT NULL,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `availability_audit_logs_network_id_index` (`network_id`),
  KEY `availability_audit_logs_submission_id_index` (`submission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `availability_audit_logs` WRITE;
/*!40000 ALTER TABLE `availability_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `availability_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `availability_network_fields` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `network_id` bigint unsigned NOT NULL,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `options_json` json DEFAULT NULL,
  `validation_json` json DEFAULT NULL,
  `settings_json` json DEFAULT NULL,
  `conditional_json` json DEFAULT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `placeholder` json DEFAULT NULL,
  `help` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `help_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `help_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `help_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `availability_field_network_key_unique` (`network_id`,`key`),
  KEY `availability_network_fields_sort_order_index` (`sort_order`),
  CONSTRAINT `availability_network_fields_network_id_foreign` FOREIGN KEY (`network_id`) REFERENCES `availability_networks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `availability_network_fields` WRITE;
/*!40000 ALTER TABLE `availability_network_fields` DISABLE KEYS */;
/*!40000 ALTER TABLE `availability_network_fields` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `availability_networks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('draft','published','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `business_source` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'business_listings',
  `banner_file_id` bigint unsigned DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `availability_networks_slug_unique` (`slug`),
  KEY `availability_networks_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `availability_networks` WRITE;
/*!40000 ALTER TABLE `availability_networks` DISABLE KEYS */;
/*!40000 ALTER TABLE `availability_networks` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `availability_submissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `network_id` bigint unsigned NOT NULL,
  `business_source` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `business_name` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `is_available` tinyint(1) DEFAULT NULL,
  `custom_fields` json DEFAULT NULL,
  `pending` json DEFAULT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `availability_sub_network_biz_unique` (`network_id`,`business_source`,`business_id`),
  KEY `availability_sub_map_idx` (`network_id`,`is_published`,`is_available`,`district_id`),
  KEY `availability_sub_queue_idx` (`network_id`,`status`),
  CONSTRAINT `availability_submissions_network_id_foreign` FOREIGN KEY (`network_id`) REFERENCES `availability_networks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `availability_submissions` WRITE;
/*!40000 ALTER TABLE `availability_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `availability_submissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `banner_slot_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_id` bigint unsigned NOT NULL,
  `banner_slot_id` bigint unsigned NOT NULL,
  `weight` mediumint unsigned NOT NULL DEFAULT '100',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `banner_slot_unique` (`banner_id`,`banner_slot_id`),
  KEY `banner_slot_assignments_slot_active_order_index` (`banner_slot_id`,`is_active`,`order_index`),
  KEY `banner_slot_assignments_slot_active_weight_index` (`banner_slot_id`,`is_active`,`weight`),
  CONSTRAINT `banner_slot_assignments_banner_id_foreign` FOREIGN KEY (`banner_id`) REFERENCES `banners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `banner_slot_assignments_banner_slot_id_foreign` FOREIGN KEY (`banner_slot_id`) REFERENCES `banner_slots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `banner_slot_assignments` WRITE;
/*!40000 ALTER TABLE `banner_slot_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `banner_slot_assignments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `banner_slots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_items` tinyint unsigned NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `banner_slots_code_unique` (`code`),
  KEY `banner_slots_is_active_index` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `banner_slots` WRITE;
/*!40000 ALTER TABLE `banner_slots` DISABLE KEYS */;
INSERT INTO `banner_slots` (`id`, `code`, `max_items`, `is_active`, `created_at`, `updated_at`, `name`) VALUES (1,'app_home_top',5,1,'2026-07-23 04:16:39','2026-07-23 04:16:39','{\"en\": \"App Home Top\", \"ne\": \"एप होम माथि\"}');
/*!40000 ALTER TABLE `banner_slots` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `banners` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `image_file_id` bigint unsigned DEFAULT NULL,
  `click_url` varchar(1024) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `click_count` bigint unsigned NOT NULL DEFAULT '0',
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `valid_from` datetime DEFAULT NULL,
  `valid_to` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `alt_text` json DEFAULT NULL,
  `title_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `alt_text_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`alt_text`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `alt_text_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`alt_text`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `alt_text_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`alt_text`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `banners_image_file_id_foreign` (`image_file_id`),
  KEY `banners_created_by_foreign` (`created_by`),
  KEY `banners_updated_by_foreign` (`updated_by`),
  KEY `banners_publish_status_index` (`publish_status`),
  KEY `banners_valid_from_index` (`valid_from`),
  KEY `banners_valid_to_index` (`valid_to`),
  KEY `banners_published_at_index` (`published_at`),
  KEY `banners_click_count_index` (`click_count`),
  KEY `banners_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `banners_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `banners_image_file_id_foreign` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `banners_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `banners` WRITE;
/*!40000 ALTER TABLE `banners` DISABLE KEYS */;
/*!40000 ALTER TABLE `banners` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blocked_ips` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` enum('threshold_5','threshold_10') COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard` enum('admin','web') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin',
  `attempt_count` int unsigned NOT NULL,
  `blocked_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `unblocked_at` datetime DEFAULT NULL,
  `unblocked_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `blocked_ips_ip_address_guard_unique` (`ip_address`,`guard`),
  KEY `blocked_ips_unblocked_by_foreign` (`unblocked_by`),
  KEY `blocked_ips_ip_address_index` (`ip_address`),
  KEY `blocked_ips_expires_at_index` (`expires_at`),
  CONSTRAINT `blocked_ips_unblocked_by_foreign` FOREIGN KEY (`unblocked_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `blocked_ips` WRITE;
/*!40000 ALTER TABLE `blocked_ips` DISABLE KEYS */;
/*!40000 ALTER TABLE `blocked_ips` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `board_members` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `facebook_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `linkedin_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `full_name` json DEFAULT NULL,
  `role_title` json DEFAULT NULL,
  `bio` json DEFAULT NULL,
  `term` json DEFAULT NULL,
  `full_name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `full_name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `full_name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `role_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`role_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `role_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`role_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `role_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`role_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `term_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`term`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `term_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`term`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `term_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`term`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `board_members_created_by_foreign` (`created_by`),
  KEY `board_members_updated_by_foreign` (`updated_by`),
  KEY `board_members_is_active_order_index_index` (`is_active`,`order_index`),
  KEY `board_members_publish_status_index` (`publish_status`),
  KEY `board_members_full_name_en_idx` (`full_name_en`),
  KEY `board_members_full_name_ko_idx` (`full_name_ko`),
  CONSTRAINT `board_members_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `board_members_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `board_members` WRITE;
/*!40000 ALTER TABLE `board_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `board_members` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(140) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ko` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `business_categories_slug_unique` (`slug`),
  KEY `business_categories_is_active_index` (`is_active`),
  KEY `business_categories_is_system_index` (`is_system`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `business_categories` WRITE;
/*!40000 ALTER TABLE `business_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_directory_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `listing_id` bigint unsigned NOT NULL,
  `actor_admin_id` bigint unsigned DEFAULT NULL,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` enum('unlisted','relisted','submitted','approved','rejected','member_edited','member_resubmitted','created_by_admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta_json` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `business_directory_audit_logs_actor_admin_id_foreign` (`actor_admin_id`),
  KEY `biz_audit_listing_idx` (`listing_id`,`created_at`),
  KEY `business_directory_audit_logs_actor_user_id_foreign` (`actor_user_id`),
  CONSTRAINT `business_directory_audit_logs_actor_admin_id_foreign` FOREIGN KEY (`actor_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_directory_audit_logs_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_directory_audit_logs_listing_id_foreign` FOREIGN KEY (`listing_id`) REFERENCES `business_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `business_directory_audit_logs` WRITE;
/*!40000 ALTER TABLE `business_directory_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_directory_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_listing_field_definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('text','email','number','select','image','url','textarea','phone') COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `is_public` tinyint(1) NOT NULL DEFAULT '1',
  `options_json` json DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `business_listing_field_definitions_key_unique` (`key`),
  KEY `business_listing_field_definitions_created_by_foreign` (`created_by`),
  KEY `biz_field_defs_sort_idx` (`sort_order`),
  CONSTRAINT `business_listing_field_definitions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `business_listing_field_definitions` WRITE;
/*!40000 ALTER TABLE `business_listing_field_definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_listing_field_definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_listing_field_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `listing_id` bigint unsigned NOT NULL,
  `field_definition_id` bigint unsigned NOT NULL,
  `value_text` text COLLATE utf8mb4_unicode_ci,
  `value_number` decimal(20,4) DEFAULT NULL,
  `value_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `biz_field_values_unique` (`listing_id`,`field_definition_id`),
  KEY `biz_field_values_def_idx` (`field_definition_id`),
  CONSTRAINT `business_listing_field_values_field_definition_id_foreign` FOREIGN KEY (`field_definition_id`) REFERENCES `business_listing_field_definitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `business_listing_field_values_listing_id_foreign` FOREIGN KEY (`listing_id`) REFERENCES `business_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `business_listing_field_values` WRITE;
/*!40000 ALTER TABLE `business_listing_field_values` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_listing_field_values` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_listings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `business_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone_primary` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `gps_lat` decimal(10,7) DEFAULT NULL,
  `gps_lng` decimal(10,7) DEFAULT NULL,
  `banner_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','active','rejected','unlisted') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` text COLLATE utf8mb4_unicode_ci,
  `unlisted_at` timestamp NULL DEFAULT NULL,
  `unlisted_by` bigint unsigned DEFAULT NULL,
  `unlist_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `business_listings_slug_unique` (`slug`),
  UNIQUE KEY `biz_listings_user_unique` (`user_id`),
  KEY `biz_listings_status_idx` (`status`,`created_at`),
  KEY `biz_listings_location_idx` (`province_id`,`district_id`,`local_level_id`),
  KEY `business_listings_approved_by_foreign` (`approved_by`),
  KEY `business_listings_rejected_by_foreign` (`rejected_by`),
  KEY `business_listings_unlisted_by_foreign` (`unlisted_by`),
  KEY `business_listings_category_id_foreign` (`category_id`),
  KEY `business_listings_district_id_foreign` (`district_id`),
  KEY `business_listings_local_level_id_foreign` (`local_level_id`),
  CONSTRAINT `business_listings_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_listings_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `business_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_listings_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `business_listings_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`),
  CONSTRAINT `business_listings_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `business_listings_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_listings_unlisted_by_foreign` FOREIGN KEY (`unlisted_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `business_listings_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `business_listings` WRITE;
/*!40000 ALTER TABLE `business_listings` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_listings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cache_locks` WRITE;
/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificate_issues` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `template_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `membership_id` bigint unsigned DEFAULT NULL,
  `issued_by` bigint unsigned DEFAULT NULL,
  `issued_at` timestamp NULL DEFAULT NULL,
  `serial` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_json` json DEFAULT NULL,
  `status` enum('draft','generated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `render_status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `cache_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pdf_file_id` bigint unsigned DEFAULT NULL,
  `failure_reason` text COLLATE utf8mb4_unicode_ci,
  `visible_to_member` tinyint(1) NOT NULL DEFAULT '1',
  `member_signature_file_id` bigint unsigned DEFAULT NULL,
  `file_id` bigint unsigned DEFAULT NULL,
  `render_started_at` timestamp NULL DEFAULT NULL,
  `render_completed_at` timestamp NULL DEFAULT NULL,
  `render_error` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificate_issues_serial_unique` (`serial`),
  KEY `certificate_issues_membership_id_foreign` (`membership_id`),
  KEY `certificate_issues_issued_by_foreign` (`issued_by`),
  KEY `certificate_issues_file_id_foreign` (`file_id`),
  KEY `certificate_issues_template_id_index` (`template_id`),
  KEY `certificate_issues_member_id_index` (`member_id`),
  KEY `certificate_issues_issued_at_index` (`issued_at`),
  KEY `certificate_issues_member_signature_file_id_foreign` (`member_signature_file_id`),
  KEY `certificate_issues_pdf_file_id_foreign` (`pdf_file_id`),
  KEY `certificate_issues_render_status_index` (`render_status`),
  KEY `certificate_issues_cache_hash_index` (`cache_hash`),
  CONSTRAINT `certificate_issues_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_member_signature_file_id_foreign` FOREIGN KEY (`member_signature_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_membership_id_foreign` FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_pdf_file_id_foreign` FOREIGN KEY (`pdf_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_issues_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `certificate_templates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `certificate_issues` WRITE;
/*!40000 ALTER TABLE `certificate_issues` DISABLE KEYS */;
/*!40000 ALTER TABLE `certificate_issues` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificate_template_fields` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `template_id` bigint unsigned NOT NULL,
  `key` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('text_line','paragraph','date') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text_line',
  `is_required` tinyint(1) NOT NULL DEFAULT '1',
  `position_json` json DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `placeholder` json DEFAULT NULL,
  `label_en` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ne` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificate_template_fields_template_id_key_unique` (`template_id`,`key`),
  KEY `certificate_template_fields_template_id_order_index_index` (`template_id`,`order_index`),
  CONSTRAINT `certificate_template_fields_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `certificate_templates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `certificate_template_fields` WRITE;
/*!40000 ALTER TABLE `certificate_template_fields` DISABLE KEYS */;
INSERT INTO `certificate_template_fields` (`id`, `template_id`, `key`, `type`, `is_required`, `position_json`, `order_index`, `created_at`, `updated_at`, `label`, `placeholder`) VALUES (1,1,'entity_name','text_line',1,NULL,1,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Recipient name\", \"ne\": \"प्राप्तकर्ताको नाम\"}','{\"en\": \"Full name\", \"ne\": \".................................\"}'),(2,1,'address','text_line',0,NULL,2,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Address\", \"ne\": \"ठेगाना\"}','{\"en\": \"City, Country\", \"ne\": \".................................\"}'),(3,1,'proprietor_name','text_line',0,NULL,3,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Proprietor / Operator\", \"ne\": \"प्रमुख संचालकको नाम\"}','{\"en\": \"Authorised signatory\", \"ne\": \".................................\"}'),(4,1,'issue_date','date',1,NULL,4,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Issue date\", \"ne\": \"जारी मिति\"}','{}'),(5,2,'entity_name','text_line',1,NULL,1,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Recipient name\", \"ne\": \"प्राप्तकर्ताको नाम\"}','{\"en\": \"Full name\", \"ne\": \".................................\"}'),(6,2,'address','text_line',0,NULL,2,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Address\", \"ne\": \"ठेगाना\"}','{\"en\": \"City, Country\", \"ne\": \".................................\"}'),(7,2,'proprietor_name','text_line',0,NULL,3,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Proprietor / Operator\", \"ne\": \"प्रमुख संचालकको नाम\"}','{\"en\": \"Authorised signatory\", \"ne\": \".................................\"}'),(8,2,'issue_date','date',1,NULL,4,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Issue date\", \"ne\": \"जारी मिति\"}','{}'),(9,3,'entity_name','text_line',1,NULL,1,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Recipient name\", \"ne\": \"प्राप्तकर्ताको नाम\"}','{\"en\": \"Full name\", \"ne\": \".................................\"}'),(10,3,'address','text_line',0,NULL,2,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Address\", \"ne\": \"ठेगाना\"}','{\"en\": \"City, Country\", \"ne\": \".................................\"}'),(11,3,'proprietor_name','text_line',0,NULL,3,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Proprietor / Operator\", \"ne\": \"प्रमुख संचालकको नाम\"}','{\"en\": \"Authorised signatory\", \"ne\": \".................................\"}'),(12,3,'issue_date','date',1,NULL,4,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Issue date\", \"ne\": \"जारी मिति\"}','{}'),(13,4,'entity_name','text_line',1,NULL,1,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Recipient name\", \"ne\": \"प्राप्तकर्ताको नाम\"}','{\"en\": \"Full name\", \"ne\": \".................................\"}'),(14,4,'address','text_line',0,NULL,2,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Address\", \"ne\": \"ठेगाना\"}','{\"en\": \"City, Country\", \"ne\": \".................................\"}'),(15,4,'proprietor_name','text_line',0,NULL,3,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Proprietor / Operator\", \"ne\": \"प्रमुख संचालकको नाम\"}','{\"en\": \"Authorised signatory\", \"ne\": \".................................\"}'),(16,4,'issue_date','date',1,NULL,4,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Issue date\", \"ne\": \"जारी मिति\"}','{}'),(17,5,'entity_name','text_line',1,NULL,1,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Recipient name\", \"ne\": \"प्राप्तकर्ताको नाम\"}','{\"en\": \"Full name\", \"ne\": \".................................\"}'),(18,5,'address','text_line',0,NULL,2,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Address\", \"ne\": \"ठेगाना\"}','{\"en\": \"City, Country\", \"ne\": \".................................\"}'),(19,5,'proprietor_name','text_line',0,NULL,3,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Proprietor / Operator\", \"ne\": \"प्रमुख संचालकको नाम\"}','{\"en\": \"Authorised signatory\", \"ne\": \".................................\"}'),(20,5,'issue_date','date',1,NULL,4,'2026-07-23 04:17:04','2026-07-23 04:17:04','{\"en\": \"Issue date\", \"ne\": \"जारी मिति\"}','{}');
/*!40000 ALTER TABLE `certificate_template_fields` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificate_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'custom',
  `layout_key` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `width` int unsigned NOT NULL DEFAULT '1600',
  `height` int unsigned NOT NULL DEFAULT '1200',
  `logo_file_id` bigint unsigned DEFAULT NULL,
  `background_file_id` bigint unsigned DEFAULT NULL,
  `seal_file_id` bigint unsigned DEFAULT NULL,
  `chief_secretary_file_id` bigint unsigned DEFAULT NULL,
  `president_file_id` bigint unsigned DEFAULT NULL,
  `header_config` json DEFAULT NULL,
  `title_config` json DEFAULT NULL,
  `body_config` json DEFAULT NULL,
  `footer_config` json DEFAULT NULL,
  `options_json` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificate_templates_slug_unique` (`slug`),
  KEY `certificate_templates_logo_file_id_foreign` (`logo_file_id`),
  KEY `certificate_templates_background_file_id_foreign` (`background_file_id`),
  KEY `certificate_templates_seal_file_id_foreign` (`seal_file_id`),
  KEY `certificate_templates_chief_secretary_file_id_foreign` (`chief_secretary_file_id`),
  KEY `certificate_templates_president_file_id_foreign` (`president_file_id`),
  KEY `certificate_templates_updated_by_foreign` (`updated_by`),
  KEY `certificate_templates_is_default_index` (`is_default`),
  KEY `certificate_templates_created_by_updated_by_index` (`created_by`,`updated_by`),
  KEY `certificate_templates_source_index` (`source`),
  KEY `certificate_templates_layout_key_index` (`layout_key`),
  CONSTRAINT `certificate_templates_background_file_id_foreign` FOREIGN KEY (`background_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_chief_secretary_file_id_foreign` FOREIGN KEY (`chief_secretary_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_logo_file_id_foreign` FOREIGN KEY (`logo_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_president_file_id_foreign` FOREIGN KEY (`president_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_seal_file_id_foreign` FOREIGN KEY (`seal_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificate_templates_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `certificate_templates` WRITE;
/*!40000 ALTER TABLE `certificate_templates` DISABLE KEYS */;
INSERT INTO `certificate_templates` VALUES (1,'preset','membership-certificate','Membership Certificate','membership-certificate',1,1600,1200,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"border_color\": \"#B08968\", \"pattern_variant\": \"ribbon-crest\", \"background_color\": \"#FFFFFF\"}',NULL,NULL,'2026-07-23 04:17:04','2026-07-23 04:17:04'),(2,'preset','training-completion','Training Completion','training-completion',0,1600,1200,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"border_color\": \"#B08968\", \"pattern_variant\": \"ribbon-crest\", \"background_color\": \"#FFFFFF\"}',NULL,NULL,'2026-07-23 04:17:04','2026-07-23 04:17:04'),(3,'preset','appreciation','Appreciation','appreciation',0,1600,1200,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"border_color\": \"#B08968\", \"pattern_variant\": \"ribbon-crest\", \"background_color\": \"#FFFFFF\"}',NULL,NULL,'2026-07-23 04:17:04','2026-07-23 04:17:04'),(4,'preset','award-of-excellence','Award of Excellence','award-of-excellence',0,1600,1200,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"border_color\": \"#B08968\", \"pattern_variant\": \"ribbon-crest\", \"background_color\": \"#FFFFFF\"}',NULL,NULL,'2026-07-23 04:17:04','2026-07-23 04:17:04'),(5,'preset','renewal-confirmation','Renewal Confirmation','renewal-confirmation',0,1600,1200,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"border_color\": \"#B08968\", \"pattern_variant\": \"ribbon-crest\", \"background_color\": \"#FFFFFF\"}',NULL,NULL,'2026-07-23 04:17:04','2026-07-23 04:17:04');
/*!40000 ALTER TABLE `certificate_templates` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_join_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chat_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'pending | approved | declined',
  `message` text COLLATE utf8mb4_unicode_ci,
  `reviewed_by_user_id` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `join_request_unique` (`chat_id`,`user_id`),
  KEY `chat_join_requests_user_id_foreign` (`user_id`),
  KEY `chat_join_requests_reviewed_by_user_id_foreign` (`reviewed_by_user_id`),
  KEY `join_request_queue_idx` (`chat_id`,`status`),
  CONSTRAINT `chat_join_requests_chat_id_foreign` FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_join_requests_reviewed_by_user_id_foreign` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_join_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chat_join_requests` WRITE;
/*!40000 ALTER TABLE `chat_join_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_join_requests` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_message_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chat_id` bigint unsigned DEFAULT NULL,
  `chat_message_id` bigint unsigned DEFAULT NULL,
  `reported_user_id` bigint unsigned DEFAULT NULL,
  `reporter_user_id` bigint unsigned NOT NULL,
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'pending | reviewed | actioned | dismissed',
  `reviewed_by_admin_id` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `chat_message_reports_reviewed_by_admin_id_foreign` (`reviewed_by_admin_id`),
  KEY `report_status_idx` (`status`,`created_at`),
  KEY `chat_message_reports_chat_id_foreign` (`chat_id`),
  KEY `chat_message_reports_chat_message_id_foreign` (`chat_message_id`),
  KEY `chat_message_reports_reported_user_id_foreign` (`reported_user_id`),
  KEY `report_user_idx` (`reporter_user_id`,`reported_user_id`),
  CONSTRAINT `chat_message_reports_chat_id_foreign` FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_message_reports_chat_message_id_foreign` FOREIGN KEY (`chat_message_id`) REFERENCES `chat_messages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_message_reports_reported_user_id_foreign` FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_message_reports_reporter_user_id_foreign` FOREIGN KEY (`reporter_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_message_reports_reviewed_by_admin_id_foreign` FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chat_message_reports` WRITE;
/*!40000 ALTER TABLE `chat_message_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_message_reports` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chat_id` bigint unsigned NOT NULL,
  `sender_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `sender_user_id` bigint unsigned DEFAULT NULL,
  `sender_admin_id` bigint unsigned DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `attachment_file_id` bigint unsigned DEFAULT NULL,
  `product_listing_id` bigint unsigned DEFAULT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  `removed_by_admin_id` bigint unsigned DEFAULT NULL,
  `reply_to_message_id` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `chat_messages_sender_user_id_foreign` (`sender_user_id`),
  KEY `chat_messages_sender_admin_id_foreign` (`sender_admin_id`),
  KEY `chat_messages_attachment_file_id_foreign` (`attachment_file_id`),
  KEY `chat_messages_reply_to_message_id_foreign` (`reply_to_message_id`),
  KEY `chat_messages_chat_id_created_at_index` (`chat_id`,`created_at`),
  KEY `chat_messages_sender_type_index` (`sender_type`),
  KEY `chat_messages_chat_id_id_index` (`chat_id`,`id`),
  KEY `chat_messages_product_listing_id_foreign` (`product_listing_id`),
  KEY `chat_messages_removed_by_admin_id_foreign` (`removed_by_admin_id`),
  CONSTRAINT `chat_messages_attachment_file_id_foreign` FOREIGN KEY (`attachment_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_messages_chat_id_foreign` FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_messages_product_listing_id_foreign` FOREIGN KEY (`product_listing_id`) REFERENCES `product_listings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_messages_removed_by_admin_id_foreign` FOREIGN KEY (`removed_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_messages_reply_to_message_id_foreign` FOREIGN KEY (`reply_to_message_id`) REFERENCES `chat_messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_messages_sender_admin_id_foreign` FOREIGN KEY (`sender_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_messages_sender_user_id_foreign` FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chat_messages` WRITE;
/*!40000 ALTER TABLE `chat_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_messages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_participants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chat_id` bigint unsigned NOT NULL,
  `participant_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `admin_user_id` bigint unsigned DEFAULT NULL,
  `role` enum('member','admin','owner') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `joined_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `left_at` timestamp NULL DEFAULT NULL,
  `muted_until` timestamp NULL DEFAULT NULL,
  `last_read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chat_participants_unique` (`chat_id`,`participant_type`,`user_id`,`admin_user_id`),
  KEY `chat_participants_chat_id_left_at_index` (`chat_id`,`left_at`),
  KEY `chat_participants_user_id_left_at_index` (`user_id`,`left_at`),
  KEY `chat_participants_admin_user_id_left_at_index` (`admin_user_id`,`left_at`),
  CONSTRAINT `chat_participants_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_participants_chat_id_foreign` FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_participants_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chat_participants` WRITE;
/*!40000 ALTER TABLE `chat_participants` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_participants` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_suspensions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `chat_id` bigint unsigned DEFAULT NULL,
  `kind` enum('kick','mute','ban') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'kick = removed from a group; mute = can read but not send in a group; ban = no chat access anywhere.',
  `actor_admin_id` bigint unsigned NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `expires_at` timestamp NULL DEFAULT NULL COMMENT 'Null = permanent until revoked; otherwise auto-expires at this timestamp.',
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by_admin_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `chat_suspensions_actor_admin_id_foreign` (`actor_admin_id`),
  KEY `chat_suspensions_revoked_by_admin_id_foreign` (`revoked_by_admin_id`),
  KEY `chat_suspensions_active_idx` (`user_id`,`revoked_at`,`expires_at`),
  KEY `chat_suspensions_chat_id_kind_revoked_at_index` (`chat_id`,`kind`,`revoked_at`),
  CONSTRAINT `chat_suspensions_actor_admin_id_foreign` FOREIGN KEY (`actor_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_suspensions_chat_id_foreign` FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chat_suspensions_revoked_by_admin_id_foreign` FOREIGN KEY (`revoked_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chat_suspensions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chat_suspensions` WRITE;
/*!40000 ALTER TABLE `chat_suspensions` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_suspensions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chats` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('dm','group') COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Group name; null for DMs',
  `description` text COLLATE utf8mb4_unicode_ci COMMENT 'Group description',
  `category` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invite_code` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `visibility` enum('private','open') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'private' COMMENT 'Group visibility for discovery. DMs always private.',
  `origin` enum('head_office','branch') COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Group tier. head_office = org-wide master group; branch = scoped to one sub-org. Null for DMs or legacy rows.',
  `write_mode` enum('broadcast','discussion') COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Who may post. broadcast = only creator tier admins; discussion = all participants. Null for DMs.',
  `created_by_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by_user_id` bigint unsigned DEFAULT NULL,
  `created_by_admin_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_discoverable` tinyint(1) NOT NULL DEFAULT '1',
  `is_all_members` tinyint(1) NOT NULL DEFAULT '0',
  `last_message_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chats_invite_code_unique` (`invite_code`),
  KEY `chats_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `chats_created_by_admin_id_foreign` (`created_by_admin_id`),
  KEY `chats_type_index` (`type`),
  KEY `chats_is_active_last_message_at_index` (`is_active`,`last_message_at`),
  KEY `chats_visibility_is_active_index` (`visibility`,`is_active`),
  KEY `chats_discoverable_idx` (`type`,`is_active`,`is_discoverable`),
  KEY `chats_origin_is_active_index` (`origin`,`is_active`),
  KEY `chat_category_idx` (`category`),
  KEY `chats_is_all_members_index` (`is_all_members`),
  CONSTRAINT `chats_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chats_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `chats` WRITE;
/*!40000 ALTER TABLE `chats` DISABLE KEYS */;
/*!40000 ALTER TABLE `chats` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `companies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `country` varchar(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `business_listing_id` bigint unsigned DEFAULT NULL,
  `business_listing_source` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `companies_slug_unique` (`slug`),
  UNIQUE KEY `companies_business_listing_unique` (`business_listing_id`,`business_listing_source`),
  KEY `companies_is_active_index` (`is_active`),
  FULLTEXT KEY `companies_name_fulltext` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `companies` WRITE;
/*!40000 ALTER TABLE `companies` DISABLE KEYS */;
/*!40000 ALTER TABLE `companies` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `company_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `business_listing_id` bigint unsigned NOT NULL,
  `business_source` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `business_name` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','approved','rejected','revoked') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint unsigned DEFAULT NULL,
  `revoke_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `approved_company_id` bigint unsigned GENERATED ALWAYS AS (if((`status` = _utf8mb4'approved'),`company_id`,NULL)) VIRTUAL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_claims_company_business_unique` (`company_id`,`business_listing_id`,`business_source`),
  UNIQUE KEY `company_claims_one_approved_per_company` (`approved_company_id`),
  KEY `company_claims_queue_idx` (`status`,`created_at`),
  KEY `company_claims_business_idx` (`business_listing_id`,`business_source`),
  CONSTRAINT `company_claims_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `company_claims` WRITE;
/*!40000 ALTER TABLE `company_claims` DISABLE KEYS */;
/*!40000 ALTER TABLE `company_claims` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_messages` WRITE;
/*!40000 ALTER TABLE `contact_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_messages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_page_details` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contact_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `value` json DEFAULT NULL,
  `label_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `value_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `value_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `value_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`value`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `contact_page_details_contact_page_id_foreign` (`contact_page_id`),
  KEY `contact_page_details_created_by_foreign` (`created_by`),
  KEY `contact_page_details_updated_by_foreign` (`updated_by`),
  KEY `contact_page_details_order_index_index` (`order_index`),
  CONSTRAINT `contact_page_details_contact_page_id_foreign` FOREIGN KEY (`contact_page_id`) REFERENCES `contact_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contact_page_details_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `contact_page_details_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_page_details` WRITE;
/*!40000 ALTER TABLE `contact_page_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_page_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `map_latitude` decimal(11,8) DEFAULT NULL,
  `map_longitude` decimal(11,8) DEFAULT NULL,
  `map_zoom` tinyint unsigned DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `banner_title` json DEFAULT NULL,
  `banner_subtitle` json DEFAULT NULL,
  `intro_title` json DEFAULT NULL,
  `intro_body` json DEFAULT NULL,
  `form_heading` json DEFAULT NULL,
  `form_description` json DEFAULT NULL,
  `form_success_message` json DEFAULT NULL,
  `banner_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `banner_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_body_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_body_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `intro_body_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`intro_body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `form_heading_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_heading`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `form_heading_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_heading`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `form_heading_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_heading`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `form_description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `form_description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `form_description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `form_success_message_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_success_message`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `form_success_message_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_success_message`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `form_success_message_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`form_success_message`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `contact_pages_created_by_foreign` (`created_by`),
  KEY `contact_pages_updated_by_foreign` (`updated_by`),
  CONSTRAINT `contact_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `contact_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_pages` WRITE;
/*!40000 ALTER TABLE `contact_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `group` enum('ladder','other_words','medical_details') COLLATE utf8mb4_unicode_ci NOT NULL,
  `level` tinyint unsigned DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `explanation` json DEFAULT NULL,
  `explanation_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`explanation`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `explanation_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`explanation`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `explanation_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`explanation`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `example` json DEFAULT NULL,
  `example_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `example_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `example_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `example_explained` json DEFAULT NULL,
  `example_explained_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example_explained`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `example_explained_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example_explained`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `example_explained_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`example_explained`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `definitions_group_sort_order_index` (`group`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `definitions` WRITE;
/*!40000 ALTER TABLE `definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `platform` enum('android','ios','web') COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subscribed_topics` json DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `last_seen_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_tokens_token_unique` (`token`),
  KEY `device_tokens_user_id_index` (`user_id`),
  KEY `device_tokens_platform_is_active_index` (`platform`,`is_active`),
  CONSTRAINT `device_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `device_tokens` WRITE;
/*!40000 ALTER TABLE `device_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `device_tokens` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `districts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `province_id` bigint unsigned NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `districts_province_id_index` (`province_id`),
  KEY `districts_code_index` (`code`),
  CONSTRAINT `districts_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `districts` WRITE;
/*!40000 ALTER TABLE `districts` DISABLE KEYS */;
/*!40000 ALTER TABLE `districts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '1',
  `allowed_mime` json DEFAULT NULL,
  `max_size_kb` int unsigned NOT NULL DEFAULT '2048',
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `for_membership_type_ids` json DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_types_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `document_types` WRITE;
/*!40000 ALTER TABLE `document_types` DISABLE KEYS */;
/*!40000 ALTER TABLE `document_types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `downloads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `file_id` bigint unsigned NOT NULL,
  `publish_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `download_count` int unsigned NOT NULL DEFAULT '0',
  `sort_order` int unsigned NOT NULL DEFAULT '100',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `downloads_file_id_foreign` (`file_id`),
  KEY `downloads_created_by_foreign` (`created_by`),
  KEY `downloads_updated_by_foreign` (`updated_by`),
  KEY `downloads_publish_status_index` (`publish_status`),
  KEY `downloads_sort_order_index` (`sort_order`),
  KEY `downloads_published_at_index` (`published_at`),
  KEY `downloads_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `downloads_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `downloads_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `downloads_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `downloads` WRITE;
/*!40000 ALTER TABLE `downloads` DISABLE KEYS */;
/*!40000 ALTER TABLE `downloads` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `emergency_contacts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phone` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `ec_active_sort_idx` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `emergency_contacts` WRITE;
/*!40000 ALTER TABLE `emergency_contacts` DISABLE KEYS */;
/*!40000 ALTER TABLE `emergency_contacts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `event_attachments_file_id_foreign` (`file_id`),
  KEY `event_attachments_event_id_order_index_index` (`event_id`,`order_index`),
  CONSTRAINT `event_attachments_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_attachments_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `event_attachments` WRITE;
/*!40000 ALTER TABLE `event_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_categories_slug_unique` (`slug`),
  KEY `event_categories_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `event_categories` WRITE;
/*!40000 ALTER TABLE `event_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_category_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NOT NULL,
  `event_category_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_category_unique` (`event_id`,`event_category_id`),
  KEY `event_category_event_event_category_id_foreign` (`event_category_id`),
  CONSTRAINT `event_category_event_event_category_id_foreign` FOREIGN KEY (`event_category_id`) REFERENCES `event_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_category_event_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `event_category_event` WRITE;
/*!40000 ALTER TABLE `event_category_event` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_category_event` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_registrations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` enum('registered','cancelled','attended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'registered',
  `registered_at` timestamp NOT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `marked_attended_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_registrations_event_id_user_id_unique` (`event_id`,`user_id`),
  KEY `event_registrations_marked_attended_by_foreign` (`marked_attended_by`),
  KEY `event_registrations_event_id_status_index` (`event_id`,`status`),
  KEY `event_registrations_user_id_index` (`user_id`),
  CONSTRAINT `event_registrations_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_registrations_marked_attended_by_foreign` FOREIGN KEY (`marked_attended_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `event_registrations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `event_registrations` WRITE;
/*!40000 ALTER TABLE `event_registrations` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_registrations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `broadcast_origin_id` bigint unsigned DEFAULT NULL COMMENT 'Master row this record was cloned from. NULL = natively authored.',
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `venue_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `registration_opens_at` datetime DEFAULT NULL,
  `registration_closes_at` datetime DEFAULT NULL,
  `capacity` int unsigned DEFAULT NULL,
  `is_members_only` tinyint(1) NOT NULL DEFAULT '0',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `hero_media_id` bigint unsigned DEFAULT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `scheduled_for` timestamp NULL DEFAULT NULL,
  `author_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `summary` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `venue` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `venue_en` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`venue`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `venue_ne` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`venue`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `venue_ko` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`venue`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `events_slug_unique` (`slug`),
  KEY `events_hero_media_id_foreign` (`hero_media_id`),
  KEY `events_author_id_foreign` (`author_id`),
  KEY `events_publish_status_published_at_index` (`publish_status`,`published_at`),
  KEY `events_is_featured_starts_at_index` (`is_featured`,`starts_at`),
  KEY `events_starts_at_index` (`starts_at`),
  KEY `events_scheduled_for_idx` (`scheduled_for`),
  KEY `events_broadcast_origin_idx` (`broadcast_origin_id`),
  KEY `events_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `events_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `events_broadcast_origin_fk` FOREIGN KEY (`broadcast_origin_id`) REFERENCES `events` (`id`) ON DELETE SET NULL,
  CONSTRAINT `events_hero_media_id_foreign` FOREIGN KEY (`hero_media_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `events` WRITE;
/*!40000 ALTER TABLE `events` DISABLE KEYS */;
/*!40000 ALTER TABLE `events` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_login_attempts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard` enum('admin','web') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin',
  `username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `attempted_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `failed_login_attempts_ip_address_guard_attempted_at_index` (`ip_address`,`guard`,`attempted_at`),
  KEY `failed_login_attempts_ip_address_index` (`ip_address`),
  KEY `failed_login_attempts_attempted_at_index` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `failed_login_attempts` WRITE;
/*!40000 ALTER TABLE `failed_login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_login_attempts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `files` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `disk` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `path` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size` bigint unsigned NOT NULL DEFAULT '0',
  `scope` enum('public','private') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `collection` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_json` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `owner_user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `files_path_unique` (`path`),
  KEY `files_scope_index` (`scope`),
  KEY `files_collection_scope_index` (`collection`,`scope`),
  KEY `files_created_by_index` (`created_by`),
  KEY `files_owner_user_id_foreign` (`owner_user_id`),
  CONSTRAINT `files_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `files_owner_user_id_foreign` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `files` WRITE;
/*!40000 ALTER TABLE `files` DISABLE KEYS */;
/*!40000 ALTER TABLE `files` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_fields` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `form_id` bigint unsigned NOT NULL,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `options_json` json DEFAULT NULL,
  `validation_json` json DEFAULT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `settings_json` json DEFAULT NULL,
  `conditional_json` json DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `placeholder` json DEFAULT NULL,
  `help` json DEFAULT NULL,
  `label_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `help_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `help_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `help_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `form_fields_form_id_key_unique` (`form_id`,`key`),
  KEY `form_fields_form_id_sort_order_index` (`form_id`,`sort_order`),
  CONSTRAINT `form_fields_form_id_foreign` FOREIGN KEY (`form_id`) REFERENCES `forms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_fields` WRITE;
/*!40000 ALTER TABLE `form_fields` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_fields` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_submissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `form_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `respondent_phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `respondent_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `answers` json NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` datetime NOT NULL,
  `routing_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `routing_note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `form_submissions_form_id_submitted_at_index` (`form_id`,`submitted_at`),
  KEY `form_submissions_form_id_respondent_phone_index` (`form_id`,`respondent_phone`),
  KEY `form_submissions_member_id_index` (`member_id`),
  CONSTRAINT `form_submissions_form_id_foreign` FOREIGN KEY (`form_id`) REFERENCES `forms` (`id`) ON DELETE CASCADE,
  CONSTRAINT `form_submissions_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `form_submissions` WRITE;
/*!40000 ALTER TABLE `form_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `form_submissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `forms` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `opens_at` datetime DEFAULT NULL,
  `closes_at` datetime DEFAULT NULL,
  `max_submissions` int unsigned DEFAULT NULL,
  `member_match_field_id` bigint unsigned DEFAULT NULL,
  `banner_file_id` bigint unsigned DEFAULT NULL,
  `notify_emails` json DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `success_message` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `success_message_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`success_message`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `success_message_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`success_message`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `success_message_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`success_message`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forms_slug_unique` (`slug`),
  KEY `forms_created_by_foreign` (`created_by`),
  KEY `forms_status_index` (`status`),
  KEY `forms_member_match_field_id_foreign` (`member_match_field_id`),
  KEY `forms_banner_file_id_foreign` (`banner_file_id`),
  CONSTRAINT `forms_banner_file_id_foreign` FOREIGN KEY (`banner_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `forms_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `forms_member_match_field_id_foreign` FOREIGN KEY (`member_match_field_id`) REFERENCES `form_fields` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `forms` WRITE;
/*!40000 ALTER TABLE `forms` DISABLE KEYS */;
/*!40000 ALTER TABLE `forms` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `founding_members` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `full_name` json DEFAULT NULL,
  `bio` json DEFAULT NULL,
  `full_name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `full_name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `full_name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`full_name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `bio_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bio`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `founding_members_created_by_foreign` (`created_by`),
  KEY `founding_members_updated_by_foreign` (`updated_by`),
  KEY `founding_members_is_active_order_index_index` (`is_active`,`order_index`),
  KEY `founding_members_publish_status_index` (`publish_status`),
  CONSTRAINT `founding_members_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `founding_members_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `founding_members` WRITE;
/*!40000 ALTER TABLE `founding_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `founding_members` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fr_campaign_payment_methods` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fr_campaign_id` bigint unsigned NOT NULL,
  `payment_method_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fr_camp_pm_unique` (`fr_campaign_id`,`payment_method_id`),
  KEY `fr_campaign_payment_methods_payment_method_id_foreign` (`payment_method_id`),
  CONSTRAINT `fr_campaign_payment_methods_fr_campaign_id_foreign` FOREIGN KEY (`fr_campaign_id`) REFERENCES `fr_campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fr_campaign_payment_methods_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `fr_campaign_payment_methods` WRITE;
/*!40000 ALTER TABLE `fr_campaign_payment_methods` DISABLE KEYS */;
/*!40000 ALTER TABLE `fr_campaign_payment_methods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fr_campaign_tiers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fr_campaign_id` bigint unsigned NOT NULL,
  `amount_npr` decimal(10,2) NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `label_en` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `fr_campaign_tiers_fr_campaign_id_sort_order_index` (`fr_campaign_id`,`sort_order`),
  CONSTRAINT `fr_campaign_tiers_fr_campaign_id_foreign` FOREIGN KEY (`fr_campaign_id`) REFERENCES `fr_campaigns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `fr_campaign_tiers` WRITE;
/*!40000 ALTER TABLE `fr_campaign_tiers` DISABLE KEYS */;
/*!40000 ALTER TABLE `fr_campaign_tiers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fr_campaigns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `goal_amount_npr` decimal(14,2) DEFAULT NULL,
  `min_donation_npr` decimal(10,2) NOT NULL DEFAULT '100.00',
  `max_donation_npr` decimal(10,2) DEFAULT NULL,
  `hero_media_id` bigint unsigned DEFAULT NULL,
  `media_album_id` bigint unsigned DEFAULT NULL,
  `status` enum('draft','published','active','completed','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` datetime DEFAULT NULL,
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `allow_guest_donations` tinyint(1) NOT NULL DEFAULT '1',
  `show_donor_names` tinyint(1) NOT NULL DEFAULT '1',
  `show_progress_bar` tinyint(1) NOT NULL DEFAULT '1',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `summary` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fr_campaigns_slug_unique` (`slug`),
  KEY `fr_campaigns_hero_media_id_foreign` (`hero_media_id`),
  KEY `fr_campaigns_created_by_foreign` (`created_by`),
  KEY `fr_campaigns_status_published_at_index` (`status`,`published_at`),
  KEY `fr_campaigns_is_featured_starts_at_index` (`is_featured`,`starts_at`),
  KEY `fr_campaigns_media_album_id_index` (`media_album_id`),
  CONSTRAINT `fr_campaigns_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_campaigns_hero_media_id_foreign` FOREIGN KEY (`hero_media_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_campaigns_media_album_id_foreign` FOREIGN KEY (`media_album_id`) REFERENCES `media_albums` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `fr_campaigns` WRITE;
/*!40000 ALTER TABLE `fr_campaigns` DISABLE KEYS */;
/*!40000 ALTER TABLE `fr_campaigns` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fr_donations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fr_campaign_id` bigint unsigned NOT NULL,
  `fr_campaign_tier_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `donor_name` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `donor_email` varchar(254) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `donor_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount_npr` decimal(10,2) NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `is_anonymous` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('pending_payment','pending_review','confirmed','failed','refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_payment',
  `reference_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fr_donations_reference_no_unique` (`reference_no`),
  KEY `fr_donations_fr_campaign_tier_id_foreign` (`fr_campaign_tier_id`),
  KEY `fr_donations_fr_campaign_id_status_index` (`fr_campaign_id`,`status`),
  KEY `fr_donations_user_id_status_index` (`user_id`,`status`),
  CONSTRAINT `fr_donations_fr_campaign_id_foreign` FOREIGN KEY (`fr_campaign_id`) REFERENCES `fr_campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fr_donations_fr_campaign_tier_id_foreign` FOREIGN KEY (`fr_campaign_tier_id`) REFERENCES `fr_campaign_tiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_donations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `fr_donations` WRITE;
/*!40000 ALTER TABLE `fr_donations` DISABLE KEYS */;
/*!40000 ALTER TABLE `fr_donations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fr_payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fr_donation_id` bigint unsigned NOT NULL,
  `payment_method_id` bigint unsigned DEFAULT NULL,
  `payment_method_account_id` bigint unsigned DEFAULT NULL,
  `method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual_slip',
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual_slip',
  `amount_npr` decimal(10,2) NOT NULL,
  `status` enum('pending_review','succeeded','failed','reversed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_review',
  `review_channel` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `txn_ref` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_file_id` bigint unsigned DEFAULT NULL,
  `slip_original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_mime` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_size` bigint unsigned DEFAULT NULL,
  `submitted_by` bigint unsigned DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fr_payments_payment_method_id_foreign` (`payment_method_id`),
  KEY `fr_payments_payment_method_account_id_foreign` (`payment_method_account_id`),
  KEY `fr_payments_slip_file_id_foreign` (`slip_file_id`),
  KEY `fr_payments_submitted_by_foreign` (`submitted_by`),
  KEY `fr_payments_reviewed_by_foreign` (`reviewed_by`),
  KEY `fr_payments_fr_donation_id_status_index` (`fr_donation_id`,`status`),
  KEY `fr_payments_status_submitted_at_index` (`status`,`submitted_at`),
  CONSTRAINT `fr_payments_fr_donation_id_foreign` FOREIGN KEY (`fr_donation_id`) REFERENCES `fr_donations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fr_payments_payment_method_account_id_foreign` FOREIGN KEY (`payment_method_account_id`) REFERENCES `payment_method_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_payments_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_payments_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_payments_slip_file_id_foreign` FOREIGN KEY (`slip_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fr_payments_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `fr_payments` WRITE;
/*!40000 ALTER TABLE `fr_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `fr_payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `generic_indication` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `generic_id` bigint unsigned NOT NULL,
  `indication_id` bigint unsigned NOT NULL,
  `type` enum('indication','contra_indication') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'indication',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `generic_indication_unique` (`generic_id`,`indication_id`,`type`),
  KEY `generic_indication_indication_id_foreign` (`indication_id`),
  CONSTRAINT `generic_indication_generic_id_foreign` FOREIGN KEY (`generic_id`) REFERENCES `generics` (`id`) ON DELETE CASCADE,
  CONSTRAINT `generic_indication_indication_id_foreign` FOREIGN KEY (`indication_id`) REFERENCES `indications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `generic_indication` WRITE;
/*!40000 ALTER TABLE `generic_indication` DISABLE KEYS */;
/*!40000 ALTER TABLE `generic_indication` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `generic_therapeutic` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `generic_id` bigint unsigned NOT NULL,
  `therapeutic_id` bigint unsigned NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `generic_therapeutic_unique` (`generic_id`,`therapeutic_id`),
  KEY `generic_therapeutic_therapeutic_id_is_primary_index` (`therapeutic_id`,`is_primary`),
  CONSTRAINT `generic_therapeutic_generic_id_foreign` FOREIGN KEY (`generic_id`) REFERENCES `generics` (`id`) ON DELETE CASCADE,
  CONSTRAINT `generic_therapeutic_therapeutic_id_foreign` FOREIGN KEY (`therapeutic_id`) REFERENCES `therapeutics` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `generic_therapeutic` WRITE;
/*!40000 ALTER TABLE `generic_therapeutic` DISABLE KEYS */;
/*!40000 ALTER TABLE `generic_therapeutic` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `generics` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `adult_dose` text COLLATE utf8mb4_unicode_ci,
  `child_dose` text COLLATE utf8mb4_unicode_ci,
  `renal_dose` text COLLATE utf8mb4_unicode_ci,
  `general_dose` text COLLATE utf8mb4_unicode_ci,
  `side_effects` text COLLATE utf8mb4_unicode_ci,
  `precautions` text COLLATE utf8mb4_unicode_ci,
  `administration` text COLLATE utf8mb4_unicode_ci,
  `mode_of_action` text COLLATE utf8mb4_unicode_ci,
  `interactions` text COLLATE utf8mb4_unicode_ci,
  `indication_text` text COLLATE utf8mb4_unicode_ci,
  `contra_indication_text` text COLLATE utf8mb4_unicode_ci,
  `pregnancy_category_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `generics_name_unique` (`name`),
  UNIQUE KEY `generics_slug_unique` (`slug`),
  KEY `generics_pregnancy_category_id_foreign` (`pregnancy_category_id`),
  FULLTEXT KEY `generics_name_fulltext` (`name`),
  CONSTRAINT `generics_pregnancy_category_id_foreign` FOREIGN KEY (`pregnancy_category_id`) REFERENCES `pregnancy_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `generics` WRITE;
/*!40000 ALTER TABLE `generics` DISABLE KEYS */;
/*!40000 ALTER TABLE `generics` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `home_page_banners` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `home_page_id` bigint unsigned NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mobile_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `click_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `weight` mediumint unsigned NOT NULL DEFAULT '100',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `image_alt` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `image_alt_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`image_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `image_alt_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`image_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `image_alt_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`image_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `home_page_banners_created_by_foreign` (`created_by`),
  KEY `home_page_banners_updated_by_foreign` (`updated_by`),
  KEY `home_page_banners_home_page_id_order_index_index` (`home_page_id`,`order_index`),
  KEY `home_page_banners_is_active_index` (`is_active`),
  CONSTRAINT `home_page_banners_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `home_page_banners_home_page_id_foreign` FOREIGN KEY (`home_page_id`) REFERENCES `home_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `home_page_banners_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `home_page_banners` WRITE;
/*!40000 ALTER TABLE `home_page_banners` DISABLE KEYS */;
/*!40000 ALTER TABLE `home_page_banners` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `home_page_stats` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `home_page_id` bigint unsigned NOT NULL,
  `stat_value` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `description` json DEFAULT NULL,
  `description_en` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `home_page_stats_home_page_id_foreign` (`home_page_id`),
  KEY `home_page_stats_created_by_foreign` (`created_by`),
  KEY `home_page_stats_updated_by_foreign` (`updated_by`),
  KEY `home_page_stats_order_index_index` (`order_index`),
  KEY `home_page_stats_is_active_index` (`is_active`),
  CONSTRAINT `home_page_stats_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `home_page_stats_home_page_id_foreign` FOREIGN KEY (`home_page_id`) REFERENCES `home_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `home_page_stats_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `home_page_stats` WRITE;
/*!40000 ALTER TABLE `home_page_stats` DISABLE KEYS */;
/*!40000 ALTER TABLE `home_page_stats` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `home_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_mode` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'single',
  `banner_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `banner_mobile_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `who_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `president_photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latest_news_limit` tinyint unsigned NOT NULL DEFAULT '3',
  `mobile_app_is_active` tinyint(1) NOT NULL DEFAULT '1',
  `mobile_app_cta_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_app_ios_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_app_android_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_app_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_app_image_2_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_app_apk_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `banner_image_alt` json DEFAULT NULL,
  `who_title` json DEFAULT NULL,
  `who_subtitle` json DEFAULT NULL,
  `who_description` json DEFAULT NULL,
  `who_image_alt` json DEFAULT NULL,
  `vision` json DEFAULT NULL,
  `mission` json DEFAULT NULL,
  `objectives` json DEFAULT NULL,
  `president_title` json DEFAULT NULL,
  `president_subtitle` json DEFAULT NULL,
  `president_body` json DEFAULT NULL,
  `president_name` json DEFAULT NULL,
  `president_position` json DEFAULT NULL,
  `associates_title` json DEFAULT NULL,
  `associates_subtitle` json DEFAULT NULL,
  `latest_news_title` json DEFAULT NULL,
  `latest_news_cta` json DEFAULT NULL,
  `mobile_app_title` json DEFAULT NULL,
  `mobile_app_body` json DEFAULT NULL,
  `mobile_app_cta_label` json DEFAULT NULL,
  `mobile_app_image_alt` json DEFAULT NULL,
  `mobile_app_image_2_alt` json DEFAULT NULL,
  `banner_image_alt_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_image_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_image_alt_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_image_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_image_alt_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_image_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `who_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `who_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `who_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `who_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `who_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `who_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `who_description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `who_description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `who_description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `who_image_alt_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_image_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `who_image_alt_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_image_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `who_image_alt_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`who_image_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `vision_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`vision`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `vision_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`vision`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `vision_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`vision`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mission_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mission`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mission_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mission`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mission_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mission`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `objectives_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`objectives`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `objectives_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`objectives`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `objectives_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`objectives`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `president_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `president_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `president_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `president_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `president_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `president_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `president_body_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `president_body_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `president_body_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `president_name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `president_name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `president_name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `president_position_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_position`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `president_position_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_position`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `president_position_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`president_position`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `associates_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`associates_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_cta_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_cta`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_cta_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_cta`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `latest_news_cta_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`latest_news_cta`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_title_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_title_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_title_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_body_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_body_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_body_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_cta_label_en` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_cta_label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_cta_label_ne` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_cta_label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_cta_label_ko` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_cta_label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_alt_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_alt_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_alt_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_2_alt_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_2_alt`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_2_alt_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_2_alt`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `mobile_app_image_2_alt_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`mobile_app_image_2_alt`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `home_pages_created_by_foreign` (`created_by`),
  KEY `home_pages_updated_by_foreign` (`updated_by`),
  CONSTRAINT `home_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `home_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `home_pages` WRITE;
/*!40000 ALTER TABLE `home_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `home_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `id_card_issues` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `template_id` bigint unsigned NOT NULL,
  `recipient_type` enum('member','board_member','founding_member') COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_id` bigint unsigned NOT NULL,
  `membership_id` bigint unsigned DEFAULT NULL,
  `issued_by` bigint unsigned DEFAULT NULL,
  `issued_at` timestamp NULL DEFAULT NULL,
  `valid_from` date DEFAULT NULL,
  `valid_until` date DEFAULT NULL,
  `serial` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_json` json DEFAULT NULL,
  `status` enum('draft','generated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `render_status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `cache_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `failure_reason` text COLLATE utf8mb4_unicode_ci,
  `file_id` bigint unsigned DEFAULT NULL,
  `back_file_id` bigint unsigned DEFAULT NULL,
  `visible_to_member` tinyint(1) NOT NULL DEFAULT '1',
  `render_started_at` timestamp NULL DEFAULT NULL,
  `render_completed_at` timestamp NULL DEFAULT NULL,
  `render_error` text COLLATE utf8mb4_unicode_ci,
  `superseded_at` timestamp NULL DEFAULT NULL,
  `superseded_by` bigint unsigned DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_card_issues_serial_unique` (`serial`),
  KEY `id_card_issues_membership_id_foreign` (`membership_id`),
  KEY `id_card_issues_issued_by_foreign` (`issued_by`),
  KEY `id_card_issues_file_id_foreign` (`file_id`),
  KEY `id_card_issues_back_file_id_foreign` (`back_file_id`),
  KEY `id_card_issues_template_id_index` (`template_id`),
  KEY `id_card_issues_recipient_type_recipient_id_index` (`recipient_type`,`recipient_id`),
  KEY `id_card_issues_status_index` (`status`),
  KEY `id_card_issues_issued_at_index` (`issued_at`),
  KEY `id_card_issues_render_status_index` (`render_status`),
  KEY `id_card_issues_cache_hash_index` (`cache_hash`),
  KEY `id_card_issues_superseded_by_foreign` (`superseded_by`),
  KEY `id_card_issues_revoked_by_foreign` (`revoked_by`),
  KEY `id_card_issues_current_idx` (`superseded_at`,`revoked_at`),
  CONSTRAINT `id_card_issues_back_file_id_foreign` FOREIGN KEY (`back_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_membership_id_foreign` FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_superseded_by_foreign` FOREIGN KEY (`superseded_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_issues_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `id_card_templates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `id_card_issues` WRITE;
/*!40000 ALTER TABLE `id_card_issues` DISABLE KEYS */;
/*!40000 ALTER TABLE `id_card_issues` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `id_card_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `preset_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'preset',
  `layout_key` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `width` int unsigned NOT NULL DEFAULT '638',
  `height` int unsigned NOT NULL DEFAULT '1012',
  `has_back` tinyint(1) NOT NULL DEFAULT '0',
  `logo_file_id` bigint unsigned DEFAULT NULL,
  `president_signature_file_id` bigint unsigned DEFAULT NULL,
  `secretary_signature_file_id` bigint unsigned DEFAULT NULL,
  `primary_color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `secondary_color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accent_color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `back_config` json DEFAULT NULL,
  `options_json` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_card_templates_slug_unique` (`slug`),
  KEY `id_card_templates_logo_file_id_foreign` (`logo_file_id`),
  KEY `id_card_templates_created_by_foreign` (`created_by`),
  KEY `id_card_templates_updated_by_foreign` (`updated_by`),
  KEY `id_card_templates_is_default_index` (`is_default`),
  KEY `id_card_templates_preset_key_index` (`preset_key`),
  KEY `id_card_templates_source_index` (`source`),
  KEY `id_card_templates_layout_key_index` (`layout_key`),
  KEY `id_card_templates_president_signature_file_id_foreign` (`president_signature_file_id`),
  KEY `id_card_templates_secretary_signature_file_id_foreign` (`secretary_signature_file_id`),
  CONSTRAINT `id_card_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_templates_logo_file_id_foreign` FOREIGN KEY (`logo_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_templates_president_signature_file_id_foreign` FOREIGN KEY (`president_signature_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_templates_secretary_signature_file_id_foreign` FOREIGN KEY (`secretary_signature_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `id_card_templates_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `id_card_templates` WRITE;
/*!40000 ALTER TABLE `id_card_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `id_card_templates` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `indications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `indications_slug_unique` (`slug`),
  FULLTEXT KEY `indications_name_fulltext` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `indications` WRITE;
/*!40000 ALTER TABLE `indications` DISABLE KEYS */;
/*!40000 ALTER TABLE `indications` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `membership_request_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `membership_term_id` bigint unsigned DEFAULT NULL,
  `renewal_for_membership_id` bigint unsigned DEFAULT NULL,
  `invoice_type` enum('initial','renewal') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'initial',
  `payment_method_id` bigint unsigned DEFAULT NULL,
  `amount_npr` decimal(12,2) NOT NULL,
  `status` enum('draft','issued','paid','void') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `issued_at` timestamp NULL DEFAULT NULL,
  `scheduled_for` timestamp NULL DEFAULT NULL,
  `issued_by` bigint unsigned DEFAULT NULL,
  `marked_paid_by` bigint unsigned DEFAULT NULL,
  `marked_paid_at` datetime DEFAULT NULL,
  `manual_payment_note` text COLLATE utf8mb4_unicode_ci,
  `pdf_file_id` bigint unsigned DEFAULT NULL,
  `due_at` timestamp NULL DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `voided_at` timestamp NULL DEFAULT NULL,
  `voided_reason` text COLLATE utf8mb4_unicode_ci,
  `reference_no` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_reference_no_unique` (`reference_no`),
  KEY `invoices_membership_request_id_foreign` (`membership_request_id`),
  KEY `invoices_payment_method_id_foreign` (`payment_method_id`),
  KEY `invoices_membership_id_index` (`member_id`),
  KEY `invoices_status_index` (`status`),
  KEY `invoices_issued_at_index` (`issued_at`),
  KEY `invoices_membership_term_id_foreign` (`membership_term_id`),
  KEY `invoices_issued_by_foreign` (`issued_by`),
  KEY `invoices_invoice_type_index` (`invoice_type`),
  KEY `invoices_renewal_for_membership_id_foreign` (`renewal_for_membership_id`),
  KEY `invoices_paid_at_index` (`paid_at`),
  KEY `invoices_marked_paid_by_foreign` (`marked_paid_by`),
  KEY `invoices_pdf_file_id_foreign` (`pdf_file_id`),
  CONSTRAINT `invoices_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_marked_paid_by_foreign` FOREIGN KEY (`marked_paid_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_membership_request_id_foreign` FOREIGN KEY (`membership_request_id`) REFERENCES `membership_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoices_membership_term_id_foreign` FOREIGN KEY (`membership_term_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_pdf_file_id_foreign` FOREIGN KEY (`pdf_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_renewal_for_membership_id_foreign` FOREIGN KEY (`renewal_for_membership_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `invoices` WRITE;
/*!40000 ALTER TABLE `invoices` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `job_batches` WRITE;
/*!40000 ALTER TABLE `job_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `job_batches` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `legal_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legal_categories_slug_unique` (`slug`),
  KEY `legal_categories_is_active_index` (`is_active`),
  KEY `legal_categories_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `legal_categories` WRITE;
/*!40000 ALTER TABLE `legal_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `legal_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `legal_document_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `legal_document_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `legal_document_attachments_file_id_foreign` (`file_id`),
  KEY `legal_document_attachments_legal_document_id_order_index_index` (`legal_document_id`,`order_index`),
  CONSTRAINT `legal_document_attachments_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `legal_document_attachments_legal_document_id_foreign` FOREIGN KEY (`legal_document_id`) REFERENCES `legal_documents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `legal_document_attachments` WRITE;
/*!40000 ALTER TABLE `legal_document_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `legal_document_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `legal_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `legal_category_id` bigint unsigned NOT NULL,
  `slug` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('draft','published') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `effective_from` date DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ko` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legal_documents_slug_unique` (`slug`),
  KEY `legal_documents_legal_category_id_foreign` (`legal_category_id`),
  KEY `legal_documents_created_by_foreign` (`created_by`),
  KEY `legal_documents_updated_by_foreign` (`updated_by`),
  KEY `legal_documents_status_index` (`status`),
  KEY `legal_documents_published_at_index` (`published_at`),
  KEY `legal_documents_effective_from_index` (`effective_from`),
  CONSTRAINT `legal_documents_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `legal_documents_legal_category_id_foreign` FOREIGN KEY (`legal_category_id`) REFERENCES `legal_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `legal_documents_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `legal_documents` WRITE;
/*!40000 ALTER TABLE `legal_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `legal_documents` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_installments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `loan_id` bigint unsigned NOT NULL,
  `installment_number` smallint unsigned NOT NULL,
  `due_date` date NOT NULL,
  `opening_balance` decimal(14,2) NOT NULL,
  `installment_amount` decimal(14,2) NOT NULL,
  `principal_amount` decimal(14,2) NOT NULL,
  `interest_amount` decimal(14,2) NOT NULL,
  `paid_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `remaining_amount` decimal(14,2) NOT NULL,
  `closing_balance` decimal(14,2) NOT NULL,
  `status` enum('upcoming','due','partially_paid','paid','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'upcoming',
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `loan_installments_loan_id_index` (`loan_id`),
  KEY `loan_installments_due_date_index` (`due_date`),
  KEY `loan_installments_loan_status_index` (`loan_id`,`status`),
  KEY `loan_installments_status_index` (`status`),
  CONSTRAINT `loan_installments_loan_id_foreign` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `loan_installments` WRITE;
/*!40000 ALTER TABLE `loan_installments` DISABLE KEYS */;
/*!40000 ALTER TABLE `loan_installments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_notification_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `stage_key` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `offset_days` smallint NOT NULL,
  `recurring_every_days` smallint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint unsigned NOT NULL DEFAULT '100',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `loan_notification_rules_stage_key_unique` (`stage_key`),
  KEY `loan_notification_rules_is_active_index` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `loan_notification_rules` WRITE;
/*!40000 ALTER TABLE `loan_notification_rules` DISABLE KEYS */;
INSERT INTO `loan_notification_rules` (`id`, `stage_key`, `offset_days`, `recurring_every_days`, `is_active`, `sort_order`, `created_at`, `updated_at`, `label`) VALUES (1,'due_soon_5_days',-5,NULL,1,10,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"Due in 5 days\", \"ne\": \"५ दिनमा बाँकी\"}'),(2,'due_soon_3_days',-3,NULL,1,20,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"Due in 3 days\", \"ne\": \"३ दिनमा बाँकी\"}'),(3,'due_tomorrow',-1,NULL,1,30,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"Due tomorrow\", \"ne\": \"भोलि बाँकी\"}'),(4,'due_today',0,NULL,1,40,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"Due today\", \"ne\": \"आज बाँकी\"}'),(5,'overdue_1_day',1,NULL,1,50,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"1 day overdue\", \"ne\": \"१ दिन ढिला\"}'),(6,'overdue_3_days',3,NULL,1,60,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"3 days overdue\", \"ne\": \"३ दिन ढिला\"}'),(7,'overdue_7_days',7,7,1,70,'2026-07-23 04:17:05','2026-07-23 04:17:05','{\"en\": \"7 days overdue\", \"ne\": \"७ दिन ढिला\"}');
/*!40000 ALTER TABLE `loan_notification_rules` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `loan_id` bigint unsigned NOT NULL,
  `loan_installment_id` bigint unsigned DEFAULT NULL,
  `member_id` bigint unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `payment_date` date NOT NULL,
  `payment_method` enum('cash','bank_deposit','cheque','digital_wallet','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `receipt_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `recorded_by_admin_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `loan_payments_loan_installment_id_foreign` (`loan_installment_id`),
  KEY `loan_payments_recorded_by_admin_id_foreign` (`recorded_by_admin_id`),
  KEY `loan_payments_loan_id_index` (`loan_id`),
  KEY `loan_payments_member_id_index` (`member_id`),
  KEY `loan_payments_payment_date_index` (`payment_date`),
  CONSTRAINT `loan_payments_loan_id_foreign` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE,
  CONSTRAINT `loan_payments_loan_installment_id_foreign` FOREIGN KEY (`loan_installment_id`) REFERENCES `loan_installments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `loan_payments_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  CONSTRAINT `loan_payments_recorded_by_admin_id_foreign` FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `loan_payments` WRITE;
/*!40000 ALTER TABLE `loan_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `loan_payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_repayment_frequencies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `interval_unit` enum('days','weeks','months') COLLATE utf8mb4_unicode_ci NOT NULL,
  `interval_count` smallint unsigned NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint unsigned NOT NULL DEFAULT '100',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `loan_freq_unit_count_unique` (`interval_unit`,`interval_count`),
  KEY `loan_repayment_frequencies_is_active_index` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `loan_repayment_frequencies` WRITE;
/*!40000 ALTER TABLE `loan_repayment_frequencies` DISABLE KEYS */;
INSERT INTO `loan_repayment_frequencies` VALUES (1,'Monthly','months',1,1,10,'2026-07-23 04:17:06','2026-07-23 04:17:06',NULL);
/*!40000 ALTER TABLE `loan_repayment_frequencies` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loans` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `loan_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `principal_amount` decimal(14,2) NOT NULL,
  `annual_interest_rate` decimal(7,4) NOT NULL,
  `duration_months` smallint unsigned NOT NULL,
  `loan_repayment_frequency_id` bigint unsigned DEFAULT NULL,
  `interval_unit` enum('days','weeks','months') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `interval_count` smallint unsigned DEFAULT NULL,
  `installment_amount` decimal(14,2) NOT NULL,
  `total_interest_amount` decimal(14,2) NOT NULL,
  `total_payable_amount` decimal(14,2) NOT NULL,
  `total_paid_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `outstanding_balance` decimal(14,2) NOT NULL,
  `disbursement_date` date NOT NULL,
  `first_due_date` date NOT NULL,
  `last_due_date` date DEFAULT NULL,
  `purpose` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('draft','active','overdue','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by_admin_id` bigint unsigned DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `loans_loan_number_unique` (`loan_number`),
  KEY `loans_user_id_foreign` (`user_id`),
  KEY `loans_created_by_admin_id_foreign` (`created_by_admin_id`),
  KEY `loans_member_id_index` (`member_id`),
  KEY `loans_member_status_index` (`member_id`,`status`),
  KEY `loans_status_index` (`status`),
  KEY `loans_loan_repayment_frequency_id_foreign` (`loan_repayment_frequency_id`),
  CONSTRAINT `loans_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `loans_loan_repayment_frequency_id_foreign` FOREIGN KEY (`loan_repayment_frequency_id`) REFERENCES `loan_repayment_frequencies` (`id`) ON DELETE SET NULL,
  CONSTRAINT `loans_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  CONSTRAINT `loans_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `loans` WRITE;
/*!40000 ALTER TABLE `loans` DISABLE KEYS */;
/*!40000 ALTER TABLE `loans` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `local_levels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `district_id` bigint unsigned NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'municipality, rural_municipality, sub_metropolitan, metropolitan',
  `ward_count` tinyint unsigned DEFAULT NULL COMMENT 'Number of wards (1..N) in this local level. NULL = unknown; the UI then uses a bounded number input.',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `local_levels_district_id_index` (`district_id`),
  CONSTRAINT `local_levels_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `local_levels` WRITE;
/*!40000 ALTER TABLE `local_levels` DISABLE KEYS */;
/*!40000 ALTER TABLE `local_levels` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_activities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_type` enum('admin','member','api') COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `admin_user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `logged_in_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `login_activities_user_id_foreign` (`user_id`),
  KEY `login_activities_admin_user_id_foreign` (`admin_user_id`),
  KEY `login_activities_user_type_logged_in_at_index` (`user_type`,`logged_in_at`),
  KEY `login_activities_user_type_index` (`user_type`),
  KEY `login_activities_logged_in_at_index` (`logged_in_at`),
  CONSTRAINT `login_activities_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `login_activities_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `login_activities` WRITE;
/*!40000 ALTER TABLE `login_activities` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_activities` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `mail_message_id` bigint unsigned NOT NULL,
  `filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size_bytes` bigint unsigned NOT NULL,
  `storage_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mail_attachments_mail_message_id_index` (`mail_message_id`),
  CONSTRAINT `mail_attachments_mail_message_id_foreign` FOREIGN KEY (`mail_message_id`) REFERENCES `mail_messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `mail_attachments` WRITE;
/*!40000 ALTER TABLE `mail_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `mail_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_contacts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` enum('manual','auto') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'auto',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mail_contacts_admin_user_id_email_unique` (`admin_user_id`,`email`),
  KEY `mail_contacts_admin_user_id_name_index` (`admin_user_id`,`name`),
  CONSTRAINT `mail_contacts_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `mail_contacts` WRITE;
/*!40000 ALTER TABLE `mail_contacts` DISABLE KEYS */;
/*!40000 ALTER TABLE `mail_contacts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `direction` enum('sent','received','draft') COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `in_reply_to` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `imap_uid` bigint unsigned DEFAULT NULL,
  `imap_folder` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `from_email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_json` json NOT NULL,
  `cc_json` json DEFAULT NULL,
  `bcc_json` json DEFAULT NULL,
  `subject` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_html` longtext COLLATE utf8mb4_unicode_ci,
  `body_text` longtext COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','queued','sending','sent','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `tracking_hash` char(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opened_at` timestamp NULL DEFAULT NULL,
  `clicked_at` timestamp NULL DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mail_messages_tracking_hash_unique` (`tracking_hash`),
  KEY `mail_messages_admin_user_id_direction_created_at_index` (`admin_user_id`,`direction`,`created_at`),
  KEY `mail_messages_admin_user_id_imap_folder_imap_uid_index` (`admin_user_id`,`imap_folder`,`imap_uid`),
  KEY `mail_messages_message_id_index` (`message_id`),
  KEY `mail_messages_in_reply_to_index` (`in_reply_to`),
  CONSTRAINT `mail_messages_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `mail_messages` WRITE;
/*!40000 ALTER TABLE `mail_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `mail_messages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_tracking_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `mail_message_id` bigint unsigned NOT NULL,
  `event_type` enum('open','click') COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mail_tracking_events_mail_message_id_event_type_index` (`mail_message_id`,`event_type`),
  CONSTRAINT `mail_tracking_events_mail_message_id_foreign` FOREIGN KEY (`mail_message_id`) REFERENCES `mail_messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `mail_tracking_events` WRITE;
/*!40000 ALTER TABLE `mail_tracking_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `mail_tracking_events` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `media_albums` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `cover_file_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `media_albums_cover_file_id_foreign` (`cover_file_id`),
  KEY `media_albums_created_by_foreign` (`created_by`),
  KEY `media_albums_updated_by_foreign` (`updated_by`),
  KEY `media_albums_publish_status_published_at_index` (`publish_status`,`published_at`),
  KEY `media_albums_is_featured_order_index_index` (`is_featured`,`order_index`),
  KEY `media_albums_order_index_index` (`order_index`),
  KEY `media_albums_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `media_albums_cover_file_id_foreign` FOREIGN KEY (`cover_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `media_albums_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `media_albums_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `media_albums` WRITE;
/*!40000 ALTER TABLE `media_albums` DISABLE KEYS */;
/*!40000 ALTER TABLE `media_albums` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `media_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `media_album_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `media_items_file_id_foreign` (`file_id`),
  KEY `media_items_created_by_foreign` (`created_by`),
  KEY `media_items_updated_by_foreign` (`updated_by`),
  KEY `media_items_media_album_id_order_index_id_index` (`media_album_id`,`order_index`,`id`),
  KEY `media_items_is_active_index` (`is_active`),
  CONSTRAINT `media_items_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `media_items_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `media_items_media_album_id_foreign` FOREIGN KEY (`media_album_id`) REFERENCES `media_albums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `media_items_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `media_items` WRITE;
/*!40000 ALTER TABLE `media_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `media_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicine_catalog_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `subject_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject_id` bigint unsigned NOT NULL,
  `actor_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `actor_id` bigint unsigned DEFAULT NULL,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `med_catalog_audit_subject_idx` (`subject_type`,`subject_id`),
  KEY `med_catalog_audit_action_idx` (`action`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `medicine_catalog_audit_logs` WRITE;
/*!40000 ALTER TABLE `medicine_catalog_audit_logs` DISABLE KEYS */;
INSERT INTO `medicine_catalog_audit_logs` VALUES (1,'migration',0,'system',NULL,'legacy_lookup_migrated','{\"summary\": {\"pack_sizes\": 0, \"units_created\": 0, \"medicine_forms\": 0, \"price_rows_created\": 0, \"orphan_pack_sizes_archived\": 0}, \"pack_map\": [], \"migration\": \"2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units\", \"form_unit_map\": []}','2026-07-23 04:18:37','2026-07-23 04:18:37');
/*!40000 ALTER TABLE `medicine_catalog_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicine_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `medicine_id` bigint unsigned NOT NULL,
  `business_listing_id` bigint unsigned NOT NULL,
  `business_source` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `business_name` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT '1',
  `own_price_npr` decimal(12,2) DEFAULT NULL,
  `own_price_tier_id` bigint unsigned DEFAULT NULL,
  `status` enum('pending','approved','rejected','revoked') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint unsigned DEFAULT NULL,
  `revoke_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `medicine_claims_medicine_business_unique` (`medicine_id`,`business_listing_id`,`business_source`),
  KEY `medicine_claims_queue_idx` (`status`,`created_at`),
  KEY `medicine_claims_business_idx` (`business_listing_id`,`business_source`),
  KEY `medicine_claims_suppliers_idx` (`medicine_id`,`status`,`is_available`),
  KEY `medicine_claims_own_price_tier_id_foreign` (`own_price_tier_id`),
  CONSTRAINT `medicine_claims_medicine_id_foreign` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `medicine_claims_own_price_tier_id_foreign` FOREIGN KEY (`own_price_tier_id`) REFERENCES `price_tiers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `medicine_claims` WRITE;
/*!40000 ALTER TABLE `medicine_claims` DISABLE KEYS */;
/*!40000 ALTER TABLE `medicine_claims` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicine_prices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `medicine_id` bigint unsigned NOT NULL,
  `tier_id` bigint unsigned NOT NULL,
  `unit_id` bigint unsigned NOT NULL,
  `qty` int unsigned DEFAULT NULL,
  `price_npr` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `medicine_prices_medicine_tier_unique` (`medicine_id`,`tier_id`),
  KEY `medicine_prices_tier_id_index` (`tier_id`),
  KEY `medicine_prices_unit_id_index` (`unit_id`),
  CONSTRAINT `medicine_prices_medicine_id_foreign` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `medicine_prices_tier_id_foreign` FOREIGN KEY (`tier_id`) REFERENCES `price_tiers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `medicine_prices_unit_id_foreign` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `medicine_prices` WRITE;
/*!40000 ALTER TABLE `medicine_prices` DISABLE KEYS */;
/*!40000 ALTER TABLE `medicine_prices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `strength` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `company_id` bigint unsigned NOT NULL,
  `generic_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `status` enum('draft','pending','published','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `source` enum('seed','admin','member') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin',
  `created_by_business_id` bigint unsigned DEFAULT NULL,
  `created_by_business_source` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` text COLLATE utf8mb4_unicode_ci,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `medicines_slug_unique` (`slug`),
  KEY `medicines_company_id_is_active_index` (`company_id`,`is_active`),
  KEY `medicines_generic_id_is_active_index` (`generic_id`,`is_active`),
  KEY `medicines_approved_by_foreign` (`approved_by`),
  KEY `medicines_rejected_by_foreign` (`rejected_by`),
  KEY `medicines_status_active_idx` (`status`,`is_active`),
  KEY `medicines_creator_business_idx` (`created_by_business_id`,`created_by_business_source`),
  FULLTEXT KEY `medicines_name_fulltext` (`name`),
  CONSTRAINT `medicines_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `medicines_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `medicines_generic_id_foreign` FOREIGN KEY (`generic_id`) REFERENCES `generics` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `medicines_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `medicines` WRITE;
/*!40000 ALTER TABLE `medicines` DISABLE KEYS */;
/*!40000 ALTER TABLE `medicines` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_categories_slug_unique` (`slug`),
  KEY `member_categories_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_categories` WRITE;
/*!40000 ALTER TABLE `member_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_category_membership_type` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `member_category_id` bigint unsigned NOT NULL,
  `membership_type_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_category_membership_unique` (`member_category_id`,`membership_type_id`),
  KEY `member_category_membership_type_membership_type_id_foreign` (`membership_type_id`),
  CONSTRAINT `member_category_membership_type_member_category_id_foreign` FOREIGN KEY (`member_category_id`) REFERENCES `member_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_category_membership_type_membership_type_id_foreign` FOREIGN KEY (`membership_type_id`) REFERENCES `membership_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_category_membership_type` WRITE;
/*!40000 ALTER TABLE `member_category_membership_type` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_category_membership_type` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_code_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type_code` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `yy` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_number` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_code_sequences_unique` (`type_code`,`yy`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_code_sequences` WRITE;
/*!40000 ALTER TABLE `member_code_sequences` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_code_sequences` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `membership_id` bigint unsigned NOT NULL,
  `document_type_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `rejection_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `remarks_en` text COLLATE utf8mb4_unicode_ci,
  `remarks_ne` text COLLATE utf8mb4_unicode_ci,
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_documents_unique` (`membership_id`,`document_type_id`),
  KEY `member_documents_document_type_id_foreign` (`document_type_id`),
  KEY `member_documents_file_id_foreign` (`file_id`),
  KEY `member_documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `member_documents_reviewed_by_foreign` (`reviewed_by`),
  KEY `member_documents_membership_id_status_index` (`membership_id`,`status`),
  KEY `member_documents_status_index` (`status`),
  CONSTRAINT `member_documents_document_type_id_foreign` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_documents_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_documents_membership_id_foreign` FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_documents_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `member_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_documents` WRITE;
/*!40000 ALTER TABLE `member_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_documents` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_type_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `member_type_id` bigint unsigned NOT NULL,
  `values` json DEFAULT NULL,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo_file_id` bigint unsigned DEFAULT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mte_type_status_order_idx` (`member_type_id`,`publish_status`,`order_index`),
  KEY `member_type_entries_member_id_index` (`member_id`),
  CONSTRAINT `member_type_entries_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  CONSTRAINT `member_type_entries_member_type_id_foreign` FOREIGN KEY (`member_type_id`) REFERENCES `member_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_type_entries` WRITE;
/*!40000 ALTER TABLE `member_type_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_type_entries` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode` enum('curated','registration') COLLATE utf8mb4_unicode_ci NOT NULL,
  `membership_type_id` bigint unsigned DEFAULT NULL,
  `icon` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_token` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `public_visible` tinyint(1) NOT NULL DEFAULT '1',
  `registration_open` tinyint(1) NOT NULL DEFAULT '0',
  `field_schema` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_types_slug_unique` (`slug`),
  KEY `member_types_membership_type_id_foreign` (`membership_type_id`),
  KEY `member_types_mode_index` (`mode`),
  KEY `member_types_visibility_idx` (`is_active`,`public_visible`,`order_index`),
  CONSTRAINT `member_types_membership_type_id_foreign` FOREIGN KEY (`membership_type_id`) REFERENCES `membership_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `member_types` WRITE;
/*!40000 ALTER TABLE `member_types` DISABLE KEYS */;
/*!40000 ALTER TABLE `member_types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `members` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `membership_type_id` bigint unsigned DEFAULT NULL,
  `is_lifetime` tinyint(1) NOT NULL DEFAULT '0',
  `profile_photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_photo_file_id` bigint unsigned DEFAULT NULL,
  `member_code` char(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_source` enum('self_service','admin_manual','admin_import') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'self_service',
  `documents_pending` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True when member was imported without documents and still needs uploads',
  `import_batch_id` bigint unsigned DEFAULT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `created_by_admin_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_public` tinyint(1) NOT NULL DEFAULT '1',
  `suspended_at` timestamp NULL DEFAULT NULL,
  `suspension_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `members_user_id_unique` (`user_id`),
  UNIQUE KEY `members_member_code_unique` (`member_code`),
  KEY `members_membership_type_id_foreign` (`membership_type_id`),
  KEY `members_created_by_admin_id_foreign` (`created_by_admin_id`),
  KEY `members_profile_photo_file_id_foreign` (`profile_photo_file_id`),
  KEY `members_is_lifetime_index` (`is_lifetime`),
  KEY `members_active_type_index` (`is_active`,`membership_type_id`,`member_code`),
  KEY `members_import_batch_id_foreign` (`import_batch_id`),
  KEY `members_province_id_foreign` (`province_id`),
  KEY `members_district_id_foreign` (`district_id`),
  KEY `members_local_level_id_foreign` (`local_level_id`),
  KEY `members_is_public_index` (`is_public`),
  CONSTRAINT `members_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_import_batch_id_foreign` FOREIGN KEY (`import_batch_id`) REFERENCES `membership_import_batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_membership_type_id_foreign` FOREIGN KEY (`membership_type_id`) REFERENCES `membership_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_profile_photo_file_id_foreign` FOREIGN KEY (`profile_photo_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL,
  CONSTRAINT `members_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `members` WRITE;
/*!40000 ALTER TABLE `members` DISABLE KEYS */;
/*!40000 ALTER TABLE `members` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_import_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` bigint unsigned NOT NULL,
  `source_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_disk` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local',
  `stored_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_rows` int unsigned NOT NULL DEFAULT '0',
  `success_count` int unsigned NOT NULL DEFAULT '0',
  `failure_count` int unsigned NOT NULL DEFAULT '0',
  `status` enum('pending','processing','completed','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `error_report` json DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membership_import_batches_admin_index` (`admin_user_id`),
  KEY `membership_import_batches_status_index` (`status`),
  CONSTRAINT `membership_import_batches_admin_user_id_foreign` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_import_batches` WRITE;
/*!40000 ALTER TABLE `membership_import_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_import_batches` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_import_rows` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `row_number` int unsigned NOT NULL,
  `payload` json DEFAULT NULL,
  `status` enum('pending','succeeded','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `errors` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membership_import_rows_batch_row_index` (`batch_id`,`row_number`),
  KEY `membership_import_rows_status_index` (`status`),
  KEY `membership_import_rows_member_id_foreign` (`member_id`),
  CONSTRAINT `membership_import_rows_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `membership_import_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `membership_import_rows_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_import_rows` WRITE;
/*!40000 ALTER TABLE `membership_import_rows` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_import_rows` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_renewal_queue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `membership_id` bigint unsigned NOT NULL,
  `term_start` date NOT NULL,
  `term_end` date DEFAULT NULL,
  `scheduled_for` timestamp NOT NULL,
  `status` enum('pending','processing','completed','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `processed_at` timestamp NULL DEFAULT NULL,
  `failure_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membership_renewal_queue_membership_id_foreign` (`membership_id`),
  KEY `membership_renewal_queue_scheduled_for_index` (`scheduled_for`),
  KEY `membership_renewal_queue_status_index` (`status`),
  CONSTRAINT `membership_renewal_queue_membership_id_foreign` FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_renewal_queue` WRITE;
/*!40000 ALTER TABLE `membership_renewal_queue` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_renewal_queue` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_request_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `membership_request_id` bigint unsigned NOT NULL,
  `document_type_id` bigint unsigned NOT NULL,
  `filepath` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mime_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `filesize` bigint unsigned DEFAULT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `verified_at` timestamp NULL DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `membership_request_documents_unique` (`membership_request_id`,`document_type_id`),
  KEY `membership_request_documents_document_type_id_foreign` (`document_type_id`),
  KEY `membership_request_documents_verified_by_foreign` (`verified_by`),
  CONSTRAINT `membership_request_documents_document_type_id_foreign` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `membership_request_documents_membership_request_id_foreign` FOREIGN KEY (`membership_request_id`) REFERENCES `membership_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `membership_request_documents_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_request_documents` WRITE;
/*!40000 ALTER TABLE `membership_request_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_request_documents` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_request_field_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `membership_request_id` bigint unsigned NOT NULL,
  `registration_field_id` bigint unsigned NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mr_field_val_unique` (`membership_request_id`,`registration_field_id`),
  KEY `membership_request_field_values_registration_field_id_index` (`registration_field_id`),
  CONSTRAINT `membership_request_field_values_membership_request_id_foreign` FOREIGN KEY (`membership_request_id`) REFERENCES `membership_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `membership_request_field_values_registration_field_id_foreign` FOREIGN KEY (`registration_field_id`) REFERENCES `registration_fields` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_request_field_values` WRITE;
/*!40000 ALTER TABLE `membership_request_field_values` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_request_field_values` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_request_store_fields_backup` (
  `membership_request_id` bigint unsigned NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_lat` decimal(10,7) DEFAULT NULL,
  `user_lng` decimal(10,7) DEFAULT NULL,
  `backed_up_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`membership_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_request_store_fields_backup` WRITE;
/*!40000 ALTER TABLE `membership_request_store_fields_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_request_store_fields_backup` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `membership_type_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pan_number_en` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pan_number_ne` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `custom_field_values` json DEFAULT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_review',
  `status_changed_at` timestamp NULL DEFAULT NULL,
  `submitted_via` enum('self_service','admin_manual','admin_import') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'self_service',
  `source_form_submission_id` bigint unsigned DEFAULT NULL,
  `created_by_admin_id` bigint unsigned DEFAULT NULL,
  `payment_status` enum('pending','not_required','paid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `awaiting_payment_at` timestamp NULL DEFAULT NULL,
  `grace_expires_at` timestamp NULL DEFAULT NULL,
  `payment_slip_file_id` bigint unsigned DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `auto_verified_at` timestamp NULL DEFAULT NULL,
  `reviewer_id` bigint unsigned DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `needs_more_info_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `membership_requests_user_id_foreign` (`user_id`),
  KEY `membership_requests_membership_type_id_foreign` (`membership_type_id`),
  KEY `membership_requests_reviewer_id_foreign` (`reviewer_id`),
  KEY `membership_requests_phone_index` (`phone`),
  KEY `membership_requests_email_index` (`email`),
  KEY `membership_requests_status_index` (`status`),
  KEY `membership_requests_created_by_admin_id_foreign` (`created_by_admin_id`),
  KEY `membership_requests_pan_number_en_index` (`pan_number_en`),
  KEY `membership_requests_province_id_foreign` (`province_id`),
  KEY `membership_requests_district_id_foreign` (`district_id`),
  KEY `membership_requests_local_level_id_foreign` (`local_level_id`),
  KEY `membership_requests_grace_expires_at_index` (`grace_expires_at`),
  KEY `membership_requests_payment_slip_file_id_foreign` (`payment_slip_file_id`),
  KEY `membership_requests_source_form_submission_id_index` (`source_form_submission_id`),
  CONSTRAINT `membership_requests_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_membership_type_id_foreign` FOREIGN KEY (`membership_type_id`) REFERENCES `membership_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `membership_requests_payment_slip_file_id_foreign` FOREIGN KEY (`payment_slip_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_reviewer_id_foreign` FOREIGN KEY (`reviewer_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `membership_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_requests` WRITE;
/*!40000 ALTER TABLE `membership_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `membership_requests` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code_numeric` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_renewal_charge` decimal(12,2) NOT NULL DEFAULT '0.00',
  `registration_fee` decimal(12,2) DEFAULT NULL,
  `period_months` smallint unsigned NOT NULL DEFAULT '12',
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_lifetime` tinyint(1) NOT NULL DEFAULT '0',
  `payment_mode` enum('free','paid','mixed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'paid',
  `auto_approve` tinyint(1) NOT NULL DEFAULT '0',
  `auto_renew_free` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `membership_types_code_unique` (`code_numeric`),
  KEY `membership_types_is_lifetime_index` (`is_lifetime`),
  KEY `membership_types_name_en_idx` (`name_en`),
  KEY `membership_types_name_ko_idx` (`name_ko`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `membership_types` WRITE;
/*!40000 ALTER TABLE `membership_types` DISABLE KEYS */;
INSERT INTO `membership_types` (`id`, `code_numeric`, `default_renewal_charge`, `registration_fee`, `period_months`, `order_index`, `is_active`, `is_lifetime`, `payment_mode`, `auto_approve`, `auto_renew_free`, `created_at`, `updated_at`, `name`, `description`) VALUES (1,'_DF_',0.00,0.00,12,0,1,0,'free',0,0,'2026-07-23 04:16:51','2026-07-23 04:16:51','{\"en\": \"Default\", \"ne\": \"पूर्वनिर्धारित\"}','{}');
/*!40000 ALTER TABLE `membership_types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `memberships` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `member_id` bigint unsigned NOT NULL,
  `membership_type_id` bigint unsigned NOT NULL,
  `renewed_from_membership_id` bigint unsigned DEFAULT NULL,
  `term_start` date NOT NULL,
  `term_end` date DEFAULT NULL,
  `is_lifetime` tinyint(1) NOT NULL DEFAULT '0',
  `grace_expires_at` timestamp NULL DEFAULT NULL,
  `status` enum('pending','active','expired','suspended','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `term_generation_source` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'initial',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `memberships_membership_type_id_foreign` (`membership_type_id`),
  KEY `memberships_approved_by_foreign` (`approved_by`),
  KEY `memberships_member_status_index` (`member_id`,`status`),
  KEY `memberships_term_end_index` (`term_end`),
  KEY `memberships_status_index` (`status`),
  KEY `memberships_renewed_from_membership_id_foreign` (`renewed_from_membership_id`),
  KEY `memberships_is_lifetime_index` (`is_lifetime`),
  CONSTRAINT `memberships_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `memberships_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  CONSTRAINT `memberships_membership_type_id_foreign` FOREIGN KEY (`membership_type_id`) REFERENCES `membership_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `memberships_renewed_from_membership_id_foreign` FOREIGN KEY (`renewed_from_membership_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `memberships` WRITE;
/*!40000 ALTER TABLE `memberships` DISABLE KEYS */;
/*!40000 ALTER TABLE `memberships` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=440 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2025_10_06_195754_add_flags_and_locale_to_users_table',1),(5,'2025_10_06_195759_create_app_settings_table',1),(6,'2025_10_07_024716_create_personal_access_tokens_table',1),(7,'2025_10_07_100000_create_admin_users_table',1),(8,'2025_10_07_100100_create_membership_types_table',1),(9,'2025_10_07_100110_create_members_table',1),(10,'2025_10_07_100120_add_is_active_to_users_table',1),(11,'2025_10_08_005501_create_document_types_table',1),(12,'2025_10_08_005502_create_membership_requests_table',1),(13,'2025_10_08_005503_create_membership_request_documents_table',1),(14,'2025_10_08_005504_add_registration_fields_to_users_table',1),(15,'2025_10_08_005505_create_theme_settings_table',1),(16,'2025_10_11_150328_create_payment_methods_table',1),(17,'2025_10_11_150331_create_invoices_table',1),(18,'2025_10_11_150333_create_payments_table',1),(19,'2025_10_11_180000_create_permissions_table',1),(20,'2025_10_11_180100_create_roles_table',1),(21,'2025_10_11_180200_create_role_has_permissions_table',1),(22,'2025_10_11_180300_create_admin_user_has_roles_table',1),(23,'2025_10_11_180400_create_admin_user_has_permissions_table',1),(24,'2025_10_11_203500_update_document_types_schema',1),(25,'2025_10_11_203600_create_membership_type_document_requirements_table',1),(26,'2025_10_12_014700_update_membership_types_table',1),(27,'2025_10_12_014800_create_memberships_table',1),(28,'2025_10_12_014900_create_board_and_vision_tables',1),(29,'2025_10_12_015000_update_invoices_table',1),(30,'2025_10_12_015100_update_payments_table',1),(31,'2025_10_12_120000_create_files_table',1),(32,'2025_10_12_120413_add_account_source_to_members_table',1),(33,'2025_10_12_120416_add_admin_submission_fields_to_membership_requests_table',1),(34,'2025_10_12_120419_create_membership_import_batches_table',1),(35,'2025_10_12_140838_create_news_table',1),(36,'2025_10_12_140846_create_news_categories_table',1),(37,'2025_10_12_140848_create_news_attachments_table',1),(38,'2025_10_12_140852_create_notices_table',1),(39,'2025_10_12_140856_create_notice_attachments_table',1),(40,'2025_10_12_140859_create_notifications_tables',1),(41,'2025_10_12_170056_create_home_pages_table',1),(42,'2025_10_12_170101_create_home_page_banners_table',1),(43,'2025_10_12_170104_create_home_page_stats_table',1),(44,'2025_10_12_170107_create_home_page_associates_table',1),(45,'2025_10_12_180800_create_media_albums_table',1),(46,'2025_10_12_180900_create_media_items_table',1),(47,'2025_10_12_190600_create_pricing_plans_table',1),(48,'2025_10_12_190610_update_membership_requests_and_memberships_tables',1),(49,'2025_10_12_190620_update_members_table',1),(50,'2025_10_12_190630_update_invoices_table',1),(51,'2025_10_12_190640_update_payments_table',1),(52,'2025_10_12_190650_create_membership_renewal_queue_table',1),(53,'2025_10_12_211500_remove_content_management_module',1),(54,'2025_10_12_214300_create_static_pages_tables',1),(55,'2025_10_13_020000_create_banner_tables',1),(56,'2025_10_13_020010_migrate_home_page_banners',1),(57,'2025_10_13_020100_create_member_documents_table',1),(58,'2025_10_13_020200_create_notification_reads_table',1),(59,'2025_10_13_020300_backfill_app_settings',1),(60,'2025_10_13_020400_add_slip_file_id_to_payments',1),(61,'2025_10_13_044900_add_reports_indexes',1),(62,'2025_10_13_063500_add_mobile_app_fields_to_home_pages_table',1),(63,'2025_10_13_070500_create_certificate_templates_table',1),(64,'2025_10_13_070510_create_certificate_template_fields_table',1),(65,'2025_10_13_070520_create_certificate_issues_table',1),(66,'2025_10_14_174724_add_color_fields_to_theme_settings_table',1),(67,'2025_10_14_184752_create_seo_meta_table',1),(68,'2025_10_14_235454_add_click_count_to_banners_table',1),(69,'2025_10_15_000000_add_auth_otp_channel_setting',1),(70,'2025_10_15_035500_update_notifications_infrastructure',1),(71,'2025_10_15_140500_update_certificate_template_defaults',1),(72,'2025_10_15_193500_add_profile_photo_to_members_table',1),(73,'2025_10_15_194000_create_support_tickets_tables',1),(74,'2025_10_15_194500_create_payment_method_accounts_table',1),(75,'2025_10_15_195000_update_certificate_issues_table',1),(76,'2025_10_15_195500_add_dashboard_defaults_settings',1),(77,'2025_10_16_030000_update_invoices_and_notices_tables',1),(78,'2025_10_16_075600_add_payment_artifact_columns',1),(79,'2025_10_16_075700_create_notification_preferences_table',1),(80,'2025_10_16_075800_add_dismissed_at_to_notification_reads',1),(81,'2025_10_16_120510_add_environment_to_notification_jobs',1),(82,'2025_10_16_120520_add_delivery_environment_to_notices',1),(83,'2025_10_16_174600_add_lifetime_flags_to_membership_tables',1),(84,'2025_10_16_184500_create_login_activities_table',1),(85,'2025_10_16_190000_create_sms_batches_tables',1),(86,'2025_10_17_010700_create_member_categories_table',1),(87,'2025_10_17_031700_create_founding_members_table',1),(88,'2025_10_17_033400_add_pan_fields_to_users_and_membership_requests_table',1),(89,'2025_10_17_055100_drop_priority_from_support_tickets',1),(90,'2025_10_17_055600_add_render_metadata_to_certificate_issues',1),(91,'2025_10_17_145600_ensure_app_home_top_banner_slot',1),(92,'2026_03_28_080359_create_blocked_ips_table',1),(93,'2026_03_28_080359_create_failed_login_attempts_table',1),(94,'2026_03_31_173608_add_palette_to_theme_settings',1),(95,'2026_04_01_120000_consolidate_settings_permissions',1),(96,'2026_04_01_130000_create_registration_fields_table',1),(97,'2026_04_01_130001_create_membership_type_field_requirements_table',1),(98,'2026_04_01_130002_create_membership_request_field_values_table',1),(99,'2026_04_01_130003_add_google_and_profile_columns_to_users_table',1),(100,'2026_04_01_130004_add_custom_field_values_to_membership_requests_table',1),(101,'2026_04_02_100000_decouple_registration_from_membership',1),(102,'2026_04_02_120000_split_default_locale_settings',1),(103,'2026_04_02_140000_create_provinces_table',1),(104,'2026_04_02_140001_create_districts_table',1),(105,'2026_04_02_140002_create_local_levels_table',1),(106,'2026_04_02_140003_create_areas_table',1),(107,'2026_04_02_150000_add_documents_pending_and_import_batch_to_members_table',1),(108,'2026_04_02_150001_add_member_id_to_membership_import_rows_table',1),(109,'2026_04_02_160000_rename_store_columns_to_user_on_users_and_membership_requests',1),(110,'2026_04_02_170000_create_admin_todos_table',1),(111,'2026_04_03_100000_add_location_foreign_keys_to_membership_requests_and_members',1),(112,'2026_04_03_100001_add_district_code_to_districts',1),(113,'2026_04_03_170000_create_admin_notes_table',1),(114,'2026_04_03_200000_create_admin_mail_accounts_table',1),(115,'2026_04_03_200001_create_mail_contacts_table',1),(116,'2026_04_03_200002_create_mail_messages_table',1),(117,'2026_04_03_200003_create_mail_attachments_table',1),(118,'2026_04_03_200004_create_mail_tracking_events_table',1),(119,'2026_04_03_210000_create_events_table',1),(120,'2026_04_03_210001_create_event_categories_table',1),(121,'2026_04_03_210002_create_event_attachments_table',1),(122,'2026_04_03_210003_create_event_registrations_table',1),(123,'2026_04_03_300000_create_fr_campaigns_table',1),(124,'2026_04_03_300001_create_fr_campaign_tiers_table',1),(125,'2026_04_03_300002_create_fr_donations_table',1),(126,'2026_04_03_300003_create_fr_payments_table',1),(127,'2026_04_03_300004_create_fr_campaign_payment_methods_table',1),(128,'2026_04_03_400000_create_chat_tables',1),(129,'2026_04_03_500000_add_payment_mode_to_membership_types_table',1),(130,'2026_04_06_064718_add_banner_image_to_home_pages_table',1),(131,'2026_04_06_100000_create_id_card_templates_table',1),(132,'2026_04_06_100010_create_id_card_issues_table',1),(133,'2026_04_07_100000_add_banner_mobile_image_to_home_pages_table',1),(134,'2026_04_07_100000_create_project_types_table',1),(135,'2026_04_07_100001_create_projects_table',1),(136,'2026_04_07_120000_create_downloads_table',1),(137,'2026_04_07_130000_add_vision_fields_to_home_pages_table',1),(138,'2026_04_08_100000_change_app_settings_updated_by_to_admin_users',1),(139,'2026_04_09_100000_create_press_releases_table',1),(140,'2026_04_09_100001_create_press_release_categories_table',1),(141,'2026_04_09_100002_create_press_release_attachments_table',1),(142,'2026_04_09_120000_add_mobile_app_store_urls_to_home_pages_table',1),(143,'2026_04_11_100000_add_period_months_to_membership_types_and_remove_pricing_plans',1),(144,'2026_04_19_100000_add_media_album_id_to_projects_table',1),(145,'2026_04_19_100002_add_invite_code_and_visibility_to_chats',1),(146,'2026_04_19_100100_add_media_album_id_to_fr_campaigns_table',1),(147,'2026_04_19_100200_add_is_discoverable_to_chats_table',1),(148,'2026_04_20_171500_add_account_deletion_columns_to_users_table',1),(149,'2026_04_20_181000_add_soft_deletes_to_finance_tables',1),(150,'2026_04_20_182000_add_rejection_to_member_documents',1),(151,'2026_04_20_183000_add_scheduled_for_to_content_tables',1),(152,'2026_04_20_190000_add_broadcast_origin_to_content_tables',1),(153,'2026_04_21_100000_add_banner_mode_to_home_pages_table',1),(154,'2026_04_21_100000_add_membership_simplification_settings',1),(155,'2026_04_21_100100_add_grace_and_inline_payment_to_membership_requests',1),(156,'2026_04_21_140000_add_origin_and_write_mode_to_chats',1),(157,'2026_04_21_140100_create_chat_suspensions_table',1),(158,'2026_04_23_110000_create_chat_message_reports_table',1),(159,'2026_04_23_140000_add_category_and_join_requests_to_chats',1),(160,'2026_04_24_100000_add_avatar_url_to_admin_users_table',1),(161,'2026_04_24_100100_add_chat_all_members_and_notification_prefs',1),(162,'2026_04_24_110000_flip_id_card_templates_to_vertical',1),(163,'2026_04_26_120000_create_legal_categories_table',1),(164,'2026_04_26_120010_create_legal_documents_table',1),(165,'2026_04_27_100000_create_emergency_contacts_table',1),(166,'2026_04_27_110000_create_alerts_module_tables',1),(167,'2026_04_27_110100_add_alert_columns_to_users',1),(168,'2026_04_27_140000_create_legal_document_attachments_table',1),(169,'2026_04_30_120000_create_business_listings_table',1),(170,'2026_04_30_120100_create_business_listing_field_definitions_table',1),(171,'2026_04_30_120200_create_business_listing_field_values_table',1),(172,'2026_04_30_120300_create_business_directory_audit_logs_table',1),(173,'2026_05_10_120000_widen_membership_type_document_requirement_column',1),(174,'2026_05_10_140000_create_ad_banner_tables',1),(175,'2026_05_10_150000_deactivate_legacy_phone_registration_field',1),(176,'2026_05_10_160000_collapse_requirement_matrix_into_for_membership_type_ids',1),(177,'2026_05_10_160000_extend_business_listings_for_moderation',1),(178,'2026_05_10_160100_extend_business_listing_field_definitions_types',1),(179,'2026_05_10_160200_extend_business_directory_audit_logs_actions',1),(180,'2026_05_10_160300_add_actor_user_id_to_business_directory_audit_logs',1),(181,'2026_05_12_120000_create_training_categories_table',1),(182,'2026_05_12_120001_create_trainings_table',1),(183,'2026_05_12_120002_create_training_materials_table',1),(184,'2026_05_12_120003_create_training_enrollments_table',1),(185,'2026_05_12_130000_create_sector_pharma_dda_info_table',1),(186,'2026_05_12_130100_create_adr_report_counters_table',1),(187,'2026_05_12_130200_create_adr_reports_table',1),(188,'2026_05_12_130300_create_adr_report_attachments_table',1),(189,'2026_05_12_130400_create_adr_report_feedback_table',1),(190,'2026_05_12_140000_create_recall_notices_table',1),(191,'2026_05_12_140010_create_recall_items_table',1),(192,'2026_05_12_140020_create_recall_reports_table',1),(193,'2026_05_13_100000_create_loans_table',1),(194,'2026_05_13_100100_create_loan_installments_table',1),(195,'2026_05_13_100200_create_loan_payments_table',1),(196,'2026_05_14_120000_add_render_status_to_id_card_issues',1),(197,'2026_05_14_120100_add_source_layout_key_to_id_card_templates',1),(198,'2026_05_14_120200_add_render_status_to_certificate_issues',1),(199,'2026_05_14_120300_add_source_layout_key_to_certificate_templates',1),(200,'2026_05_15_000002_create_professional_categories_table',1),(201,'2026_05_15_000003_create_professional_field_definitions_table',1),(202,'2026_05_15_000004_create_professionals_table',1),(203,'2026_05_15_120000_create_companies_table',1),(204,'2026_05_15_120000_extend_business_directory_audit_logs_actions_created_by_admin',1),(205,'2026_05_15_120100_create_systemics_table',1),(206,'2026_05_15_120200_create_therapeutics_table',1),(207,'2026_05_15_120300_create_indications_table',1),(208,'2026_05_15_120400_create_generics_table',1),(209,'2026_05_15_120500_create_generic_indication_table',1),(210,'2026_05_15_120600_create_medicine_forms_table',1),(211,'2026_05_15_120700_create_pack_sizes_table',1),(212,'2026_05_15_120800_create_medicines_table',1),(213,'2026_05_15_120900_add_medicine_id_to_adr_and_recall_reports',1),(214,'2026_05_15_140000_create_business_categories_table',1),(215,'2026_05_15_140100_add_category_id_to_business_listings',1),(216,'2026_05_17_000000_add_data_to_notifications_table',1),(217,'2026_05_17_090000_add_medicine_id_to_recall_notices',1),(218,'2026_05_19_000000_seed_menu_tree_config',1),(219,'2026_05_19_010000_create_announcement_banners_table',1),(220,'2026_05_19_121035_add_signature_files_to_id_card_templates',1),(221,'2026_05_20_120000_backfill_document_types_for_membership_type_ids',1),(222,'2026_05_21_120000_add_image_paths_to_business_listings',1),(223,'2026_05_26_120000_create_accounting_categories_table',1),(224,'2026_05_26_120001_create_accounting_transactions_table',1),(225,'2026_05_26_150854_repair_idcard_template_layout_keys',1),(226,'2026_05_26_160000_add_profile_banner_to_members_table',1),(227,'2026_05_26_163724_seed_default_certificate_templates',1),(228,'2026_05_26_180000_move_profile_banner_to_users_table',1),(229,'2026_05_27_010000_add_profile_photo_to_users_table',1),(230,'2026_05_27_100000_add_cancelled_to_memberships_status_enum',1),(231,'2026_05_28_120000_create_loan_repayment_frequencies_table',1),(232,'2026_05_28_120100_create_loan_notification_rules_table',1),(233,'2026_05_28_120200_add_repayment_frequency_to_loans',1),(234,'2026_06_01_000000_drop_legacy_repayment_frequency_from_loans',1),(235,'2026_06_02_120000_add_location_foreign_keys_to_professionals',1),(236,'2026_06_02_120000_create_removal_requests_table',1),(237,'2026_06_02_120000_make_medicine_draft_fields_nullable',1),(238,'2026_06_02_130000_add_is_public_to_members_table',1),(239,'2026_06_03_120000_add_image_file_ids_to_professionals',1),(240,'2026_06_03_120000_make_business_listings_location_nullable',1),(241,'2026_06_07_000001_create_saving_scheme_categories_table',1),(242,'2026_06_07_000002_create_saving_schemes_table',1),(243,'2026_06_10_120000_add_detail_fields_to_board_members',1),(244,'2026_06_10_120000_create_forms_table',1),(245,'2026_06_10_120000_create_polls_table',1),(246,'2026_06_10_120001_create_form_fields_table',1),(247,'2026_06_10_120002_create_form_submissions_table',1),(248,'2026_06_10_120003_add_member_match_fk_to_forms_table',1),(249,'2026_06_10_120100_create_poll_options_table',1),(250,'2026_06_10_120200_create_poll_votes_table',1),(251,'2026_06_12_000100_create_member_types_table',1),(252,'2026_06_12_000200_create_member_type_entries_table',1),(253,'2026_06_13_103809_add_next_renewal_date_to_sector_pharma_dda_info_table',1),(254,'2026_06_15_120000_create_associates_module_tables',1),(255,'2026_06_18_100100_create_service_categories_table',1),(256,'2026_06_18_100200_create_service_field_definitions_table',1),(257,'2026_06_18_100300_create_services_table',1),(258,'2026_06_18_120000_make_associates_name_en_nullable',1),(259,'2026_06_19_100100_create_activity_categories_table',1),(260,'2026_06_19_100100_create_product_categories_table',1),(261,'2026_06_19_100200_create_activities_table',1),(262,'2026_06_19_100200_create_product_listings_table',1),(263,'2026_06_19_100300_create_activity_photos_table',1),(264,'2026_06_19_100300_create_product_images_table',1),(265,'2026_06_19_100400_create_activity_members_table',1),(266,'2026_06_19_100400_create_product_listing_audit_logs_table',1),(267,'2026_06_19_100500_add_product_listing_id_to_chat_messages_table',1),(268,'2026_06_19_140000_add_esewa_to_payment_methods_driver_enum',1),(269,'2026_06_20_000001_add_allowed_calendars_to_service_field_definitions_table',1),(270,'2026_06_20_000002_add_allowed_calendars_to_professional_field_definitions_table',1),(271,'2026_06_21_100100_create_price_categories_table',1),(272,'2026_06_21_100200_create_price_items_table',1),(273,'2026_06_21_120000_add_cover_banner_to_forms_table',1),(274,'2026_06_21_140000_add_conditional_json_to_form_fields_table',1),(275,'2026_06_22_120000_add_chat_eula_columns_to_users_table',1),(276,'2026_06_22_130000_create_user_blocks_table',1),(277,'2026_06_22_140000_add_user_report_to_chat_message_reports_table',1),(278,'2026_06_22_160000_add_admin_removal_to_chat_messages_table',1),(279,'2026_06_22_160100_add_chat_ban_to_users_table',1),(280,'2026_06_24_100100_create_price_item_tiers_table',1),(281,'2026_06_24_100200_add_image_to_price_items_table',1),(282,'2026_06_27_090000_add_source_form_submission_id_to_membership_requests_table',1),(283,'2026_06_28_120000_add_owner_user_id_to_files_table',1),(284,'2026_06_30_100100_create_remittance_field_definitions_table',1),(285,'2026_06_30_100200_create_remittance_entries_table',1),(286,'2026_06_30_100300_create_remittance_page_table',1),(287,'2026_07_03_000003_create_sub_orgs_table',1),(288,'2026_07_03_000004_add_sub_org_id_to_admin_users_table',1),(289,'2026_07_03_100000_create_ncda_business_categories_table',1),(290,'2026_07_03_100100_create_ncda_business_listing_field_definitions_table',1),(291,'2026_07_03_100200_create_ncda_business_listings_table',1),(292,'2026_07_03_100300_create_ncda_business_listing_field_values_table',1),(293,'2026_07_03_100400_create_ncda_business_directory_audit_logs_table',1),(294,'2026_07_05_000001_create_sub_org_sharing_policies_table',1),(295,'2026_07_05_000002_add_sub_org_scoping_to_news_table',1),(296,'2026_07_05_000003_add_sub_org_scoping_to_notices_table',1),(297,'2026_07_05_100010_create_availability_networks_table',1),(298,'2026_07_05_100020_create_availability_network_fields_table',1),(299,'2026_07_05_100030_create_availability_submissions_table',1),(300,'2026_07_05_100040_create_availability_audit_logs_table',1),(301,'2026_07_06_000001_add_sub_org_scoping_to_events_table',1),(302,'2026_07_06_000002_add_sub_org_scoping_to_press_releases_table',1),(303,'2026_07_06_000003_add_sub_org_scoping_to_activities_table',1),(304,'2026_07_06_000004_add_sub_org_scoping_to_media_albums_table',1),(305,'2026_07_06_000005_add_sub_org_scoping_to_downloads_table',1),(306,'2026_07_07_000001_add_sub_org_scoping_to_banners_table',1),(307,'2026_07_07_000001_convert_news_to_hybrid_json_i18n',1),(308,'2026_07_07_000002_add_sub_org_scoping_to_announcement_banners_table',1),(309,'2026_07_07_000002_convert_alerts_to_hybrid_json_i18n',1),(310,'2026_07_07_000002_convert_recall_notices_to_hybrid_json_i18n',1),(311,'2026_07_07_000003_add_sub_org_scoping_to_ad_banners_table',1),(312,'2026_07_07_000003_convert_board_members_to_hybrid_json_i18n',1),(313,'2026_07_07_000003_convert_downloads_to_hybrid_json_i18n',1),(314,'2026_07_07_000004_convert_media_albums_to_hybrid_json_i18n',1),(315,'2026_07_07_000004_convert_payment_method_accounts_to_hybrid_json_i18n',1),(316,'2026_07_07_100010_create_translations_table',1),(317,'2026_07_07_120000_add_mobile_app_extra_fields_to_home_pages_table',1),(318,'2026_07_08_000001_add_registration_fee_to_membership_types_table',1),(319,'2026_07_08_000001_convert_events_to_hybrid_json_i18n',1),(320,'2026_07_08_000001_convert_trainings_to_hybrid_json_i18n',1),(321,'2026_07_08_000002_convert_press_releases_to_hybrid_json_i18n',1),(322,'2026_07_08_000002_convert_saving_schemes_to_hybrid_json_i18n',1),(323,'2026_07_08_000003_convert_fr_campaigns_to_hybrid_json_i18n',1),(324,'2026_07_08_000003_convert_notices_to_hybrid_json_i18n',1),(325,'2026_07_08_120000_add_idempotency_key_to_sms_recipient_tables',1),(326,'2026_07_09_000001_convert_about_page_faqs_to_hybrid_json_i18n',1),(327,'2026_07_09_000001_convert_banners_to_hybrid_json_i18n',1),(328,'2026_07_09_000001_convert_forms_to_hybrid_json_i18n',1),(329,'2026_07_09_000001_convert_legal_categories_to_hybrid_json_i18n',1),(330,'2026_07_09_000001_convert_membership_types_to_hybrid_json_i18n',1),(331,'2026_07_09_000001_convert_notifications_to_hybrid_json_i18n',1),(332,'2026_07_09_000002_convert_about_page_mottoes_to_hybrid_json_i18n',1),(333,'2026_07_09_000002_convert_form_fields_to_hybrid_json_i18n',1),(334,'2026_07_09_000002_convert_fr_campaign_tiers_to_hybrid_json_i18n',1),(335,'2026_07_09_000002_convert_home_page_banners_to_hybrid_json_i18n',1),(336,'2026_07_09_000002_convert_legal_documents_to_hybrid_json_i18n',1),(337,'2026_07_09_000002_convert_member_types_to_hybrid_json_i18n',1),(338,'2026_07_09_000003_convert_associates_to_hybrid_json_i18n',1),(339,'2026_07_09_000003_convert_contact_page_details_to_hybrid_json_i18n',1),(340,'2026_07_09_000003_convert_media_items_to_hybrid_json_i18n',1),(341,'2026_07_09_000003_convert_payment_methods_to_hybrid_json_i18n',1),(342,'2026_07_09_000003_convert_registration_fields_to_hybrid_json_i18n',1),(343,'2026_07_09_000003_convert_saving_scheme_categories_to_hybrid_json_i18n',1),(344,'2026_07_09_000004_convert_activities_to_hybrid_json_i18n',1),(345,'2026_07_09_000004_convert_associate_types_to_hybrid_json_i18n',1),(346,'2026_07_09_000004_convert_availability_networks_to_hybrid_json_i18n',1),(347,'2026_07_09_000004_convert_document_types_to_hybrid_json_i18n',1),(348,'2026_07_09_000004_convert_privacy_policy_pages_to_hybrid_json_i18n',1),(349,'2026_07_09_000004_convert_training_categories_to_hybrid_json_i18n',1),(350,'2026_07_09_000005_convert_activity_categories_to_hybrid_json_i18n',1),(351,'2026_07_09_000005_convert_availability_network_fields_to_hybrid_json_i18n',1),(352,'2026_07_09_000005_convert_certificate_template_fields_to_hybrid_json_i18n',1),(353,'2026_07_09_000005_convert_founding_members_to_hybrid_json_i18n',1),(354,'2026_07_09_000005_convert_privacy_policy_sections_to_hybrid_json_i18n',1),(355,'2026_07_09_000005_convert_terms_pages_to_hybrid_json_i18n',1),(356,'2026_07_09_000006_convert_professional_categories_to_hybrid_json_i18n',1),(357,'2026_07_09_000006_convert_terms_sections_to_hybrid_json_i18n',1),(358,'2026_07_09_000007_convert_vision_pages_to_hybrid_json_i18n',1),(359,'2026_07_10_000001_convert_member_categories_to_hybrid_json_i18n',1),(360,'2026_07_10_000001_convert_news_categories_to_hybrid_json_i18n',1),(361,'2026_07_10_000001_convert_price_categories_to_hybrid_json_i18n',1),(362,'2026_07_10_000001_convert_provinces_to_hybrid_json_i18n',1),(363,'2026_07_10_000001_convert_sub_orgs_to_hybrid_json_i18n',1),(364,'2026_07_10_000002_convert_about_page_values_to_hybrid_json_i18n',1),(365,'2026_07_10_000002_convert_accounting_categories_to_hybrid_json_i18n',1),(366,'2026_07_10_000002_convert_districts_to_hybrid_json_i18n',1),(367,'2026_07_10_000002_convert_event_categories_to_hybrid_json_i18n',1),(368,'2026_07_10_000002_convert_price_items_to_hybrid_json_i18n',1),(369,'2026_07_10_000003_convert_banner_slots_to_hybrid_json_i18n',1),(370,'2026_07_10_000003_convert_local_levels_to_hybrid_json_i18n',1),(371,'2026_07_10_000003_convert_press_release_categories_to_hybrid_json_i18n',1),(372,'2026_07_10_000003_convert_price_item_tiers_to_hybrid_json_i18n',1),(373,'2026_07_10_000003_convert_project_types_to_hybrid_json_i18n',1),(374,'2026_07_10_000004_convert_areas_to_hybrid_json_i18n',1),(375,'2026_07_10_000004_convert_business_listing_field_definitions_to_hybrid_json_i18n',1),(376,'2026_07_10_000004_convert_home_page_stats_to_hybrid_json_i18n',1),(377,'2026_07_10_000004_convert_product_categories_to_hybrid_json_i18n',1),(378,'2026_07_10_000004_convert_professional_field_definitions_to_hybrid_json_i18n',1),(379,'2026_07_10_000005_convert_emergency_contacts_to_hybrid_json_i18n',1),(380,'2026_07_10_000005_convert_loan_notification_rules_to_hybrid_json_i18n',1),(381,'2026_07_10_000005_convert_ncda_business_categories_to_hybrid_json_i18n',1),(382,'2026_07_10_000005_convert_service_categories_to_hybrid_json_i18n',1),(383,'2026_07_10_000005_convert_service_field_definitions_to_hybrid_json_i18n',1),(384,'2026_07_10_000006_convert_business_categories_to_hybrid_json_i18n',1),(385,'2026_07_10_000006_convert_ncda_business_listing_field_definitions_to_hybrid_json_i18n',1),(386,'2026_07_10_000006_convert_remittance_field_definitions_to_hybrid_json_i18n',1),(387,'2026_07_10_000101_convert_news_attachments_to_hybrid_json_i18n',1),(388,'2026_07_10_000102_convert_notice_attachments_to_hybrid_json_i18n',1),(389,'2026_07_10_000103_convert_press_release_attachments_to_hybrid_json_i18n',1),(390,'2026_07_10_000104_convert_event_attachments_to_hybrid_json_i18n',1),(391,'2026_07_10_000105_convert_legal_document_attachments_to_hybrid_json_i18n',1),(392,'2026_07_10_000106_convert_activity_photos_to_hybrid_json_i18n',1),(393,'2026_07_10_000107_convert_training_materials_to_hybrid_json_i18n',1),(394,'2026_07_11_000001_convert_about_pages_to_hybrid_json_i18n',1),(395,'2026_07_11_000001_convert_home_pages_to_hybrid_json_i18n',1),(396,'2026_07_11_000002_convert_contact_pages_to_hybrid_json_i18n',1),(397,'2026_07_11_000003_convert_seo_meta_to_hybrid_json_i18n',1),(398,'2026_07_12_000001_seed_default_id_card_template',1),(399,'2026_07_12_000002_revoke_id_cards_design_from_tenant_roles',1),(400,'2026_07_12_130000_add_supersede_revoke_to_id_card_issues',1),(401,'2026_07_13_100001_add_ward_count_to_local_levels',1),(402,'2026_07_13_100002_create_addresses_table',1),(403,'2026_07_14_000000_drop_legacy_store_fields_from_users_and_membership_requests',1),(404,'2026_07_14_000001_grant_board_permissions_to_existing_tenant_roles',1),(405,'2026_07_14_090000_backfill_owner_user_id_on_profile_banner_files',1),(406,'2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files',1),(407,'2026_07_14_100000_reconcile_chats_module_mirror',1),(408,'2026_07_14_100100_backfill_chats_permissions',1),(409,'2026_07_14_101500_create_definitions_table',1),(410,'2026_07_14_102000_convert_definitions_to_hybrid_json_i18n',1),(411,'2026_07_14_110000_create_pregnancy_categories_table',1),(412,'2026_07_14_110100_add_dims_clinical_fields_to_generics_table',1),(413,'2026_07_14_110200_create_generic_therapeutic_table',1),(414,'2026_07_14_120000_drop_business_directory_address_and_details_fields',1),(415,'2026_07_14_150000_create_medicine_catalog_audit_logs_table',1),(416,'2026_07_14_150100_create_units_table',1),(417,'2026_07_14_150200_create_price_tiers_table',1),(418,'2026_07_14_150300_create_medicine_prices_table',1),(419,'2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units',1),(420,'2026_07_14_150500_add_catalog_moderation_to_medicines_table',1),(421,'2026_07_14_160000_add_is_system_to_business_categories_tables',1),(422,'2026_07_14_160100_add_business_listing_link_to_companies_table',1),(423,'2026_07_14_160200_create_company_claims_table',1),(424,'2026_07_14_160300_create_medicine_claims_table',1),(425,'2026_07_14_160500_seed_trade_role_categories',1),(426,'2026_07_14_160600_add_own_price_tier_fk_to_medicine_claims_table',1),(427,'2026_07_14_170000_seed_home_guest_cta_default_for_rolpali',1),(428,'2026_07_15_120000_remove_contact_no_from_rolpali_id_card_templates',1),(429,'2026_07_15_130000_seed_admin_photo_copy_default_for_rolpali',1),(430,'2026_07_15_140000_backfill_admin_created_member_photos_for_rolpali',1),(431,'2026_07_16_100000_add_is_active_to_definitions_table',1),(432,'2026_07_16_120000_add_unique_index_to_payments_txn_ref',1),(433,'2026_07_16_120000_backfill_accounting_adr_permissions',1),(434,'2026_07_17_000001_revoke_medicines_import_permission',1),(435,'2026_07_17_120000_debrand_founding_client_demo_content',1),(436,'2026_07_19_120000_create_refresh_tokens_table',1),(437,'2026_07_21_120000_seed_units_for_existing_tenants',1),(438,'2026_07_21_130000_make_users_email_nullable',1),(439,'2026_07_23_120000_add_routing_status_to_form_submissions_table',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ncda_business_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(140) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ko` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `ncda_business_categories_slug_unique` (`slug`),
  KEY `ncda_business_categories_is_active_index` (`is_active`),
  KEY `ncda_business_categories_is_system_index` (`is_system`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ncda_business_categories` WRITE;
/*!40000 ALTER TABLE `ncda_business_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `ncda_business_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ncda_business_directory_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `listing_id` bigint unsigned NOT NULL,
  `actor_admin_id` bigint unsigned DEFAULT NULL,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` enum('unlisted','relisted','submitted','approved','rejected','member_edited','member_resubmitted','created_by_admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta_json` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ncda_business_directory_audit_logs_actor_admin_id_foreign` (`actor_admin_id`),
  KEY `ncda_business_directory_audit_logs_actor_user_id_foreign` (`actor_user_id`),
  KEY `ncda_biz_audit_listing_idx` (`listing_id`,`created_at`),
  CONSTRAINT `ncda_business_directory_audit_logs_actor_admin_id_foreign` FOREIGN KEY (`actor_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_directory_audit_logs_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_directory_audit_logs_listing_id_foreign` FOREIGN KEY (`listing_id`) REFERENCES `ncda_business_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ncda_business_directory_audit_logs` WRITE;
/*!40000 ALTER TABLE `ncda_business_directory_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `ncda_business_directory_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ncda_business_listing_field_definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('text','email','number','select','image','url','textarea','phone') COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `is_public` tinyint(1) NOT NULL DEFAULT '1',
  `options_json` json DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ncda_business_listing_field_definitions_key_unique` (`key`),
  KEY `ncda_business_listing_field_definitions_created_by_foreign` (`created_by`),
  KEY `ncda_biz_field_defs_sort_idx` (`sort_order`),
  CONSTRAINT `ncda_business_listing_field_definitions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ncda_business_listing_field_definitions` WRITE;
/*!40000 ALTER TABLE `ncda_business_listing_field_definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `ncda_business_listing_field_definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ncda_business_listing_field_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `listing_id` bigint unsigned NOT NULL,
  `field_definition_id` bigint unsigned NOT NULL,
  `value_text` text COLLATE utf8mb4_unicode_ci,
  `value_number` decimal(20,4) DEFAULT NULL,
  `value_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ncda_biz_field_values_unique` (`listing_id`,`field_definition_id`),
  KEY `ncda_business_listing_field_values_field_definition_id_foreign` (`field_definition_id`),
  CONSTRAINT `ncda_business_listing_field_values_field_definition_id_foreign` FOREIGN KEY (`field_definition_id`) REFERENCES `ncda_business_listing_field_definitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ncda_business_listing_field_values_listing_id_foreign` FOREIGN KEY (`listing_id`) REFERENCES `ncda_business_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ncda_business_listing_field_values` WRITE;
/*!40000 ALTER TABLE `ncda_business_listing_field_values` DISABLE KEYS */;
/*!40000 ALTER TABLE `ncda_business_listing_field_values` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ncda_business_listings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `business_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone_primary` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `gps_lat` decimal(10,7) DEFAULT NULL,
  `gps_lng` decimal(10,7) DEFAULT NULL,
  `banner_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','active','rejected','unlisted') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` text COLLATE utf8mb4_unicode_ci,
  `unlisted_at` timestamp NULL DEFAULT NULL,
  `unlisted_by` bigint unsigned DEFAULT NULL,
  `unlist_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ncda_biz_listings_user_unique` (`user_id`),
  UNIQUE KEY `ncda_business_listings_slug_unique` (`slug`),
  KEY `ncda_business_listings_district_id_foreign` (`district_id`),
  KEY `ncda_business_listings_local_level_id_foreign` (`local_level_id`),
  KEY `ncda_business_listings_category_id_foreign` (`category_id`),
  KEY `ncda_business_listings_approved_by_foreign` (`approved_by`),
  KEY `ncda_business_listings_rejected_by_foreign` (`rejected_by`),
  KEY `ncda_business_listings_unlisted_by_foreign` (`unlisted_by`),
  KEY `ncda_biz_listings_status_idx` (`status`,`created_at`),
  KEY `ncda_biz_listings_location_idx` (`province_id`,`district_id`,`local_level_id`),
  CONSTRAINT `ncda_business_listings_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_listings_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `ncda_business_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_listings_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `ncda_business_listings_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`),
  CONSTRAINT `ncda_business_listings_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `ncda_business_listings_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_listings_unlisted_by_foreign` FOREIGN KEY (`unlisted_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ncda_business_listings_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ncda_business_listings` WRITE;
/*!40000 ALTER TABLE `ncda_business_listings` DISABLE KEYS */;
/*!40000 ALTER TABLE `ncda_business_listings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `news` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `broadcast_origin_id` bigint unsigned DEFAULT NULL COMMENT 'Master row this record was cloned from. NULL = natively authored.',
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hero_media_id` bigint unsigned DEFAULT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `scheduled_for` timestamp NULL DEFAULT NULL,
  `author_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `summary` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `news_slug_unique` (`slug`),
  KEY `news_hero_media_id_foreign` (`hero_media_id`),
  KEY `news_author_id_foreign` (`author_id`),
  KEY `news_publish_status_published_at_index` (`publish_status`,`published_at`),
  KEY `news_is_featured_published_at_index` (`is_featured`,`published_at`),
  KEY `news_scheduled_for_idx` (`scheduled_for`),
  KEY `news_broadcast_origin_idx` (`broadcast_origin_id`),
  KEY `news_sub_org_id_index` (`sub_org_id`),
  KEY `news_title_en_idx` (`title_en`),
  KEY `news_title_ko_idx` (`title_ko`),
  CONSTRAINT `news_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `news_broadcast_origin_fk` FOREIGN KEY (`broadcast_origin_id`) REFERENCES `news` (`id`) ON DELETE SET NULL,
  CONSTRAINT `news_hero_media_id_foreign` FOREIGN KEY (`hero_media_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `news` WRITE;
/*!40000 ALTER TABLE `news` DISABLE KEYS */;
/*!40000 ALTER TABLE `news` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `news_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `news_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `news_attachments_file_id_foreign` (`file_id`),
  KEY `news_attachments_news_id_order_index_index` (`news_id`,`order_index`),
  CONSTRAINT `news_attachments_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `news_attachments_news_id_foreign` FOREIGN KEY (`news_id`) REFERENCES `news` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `news_attachments` WRITE;
/*!40000 ALTER TABLE `news_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `news_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `news_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `news_categories_slug_unique` (`slug`),
  KEY `news_categories_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `news_categories` WRITE;
/*!40000 ALTER TABLE `news_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `news_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `news_category_news` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `news_id` bigint unsigned NOT NULL,
  `news_category_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `news_category_unique` (`news_id`,`news_category_id`),
  KEY `news_category_news_news_category_id_foreign` (`news_category_id`),
  CONSTRAINT `news_category_news_news_category_id_foreign` FOREIGN KEY (`news_category_id`) REFERENCES `news_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `news_category_news_news_id_foreign` FOREIGN KEY (`news_id`) REFERENCES `news` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `news_category_news` WRITE;
/*!40000 ALTER TABLE `news_category_news` DISABLE KEYS */;
/*!40000 ALTER TABLE `news_category_news` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notice_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notice_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `notice_attachments_file_id_foreign` (`file_id`),
  KEY `notice_attachments_notice_id_order_index_index` (`notice_id`,`order_index`),
  CONSTRAINT `notice_attachments_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notice_attachments_notice_id_foreign` FOREIGN KEY (`notice_id`) REFERENCES `notices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notice_attachments` WRITE;
/*!40000 ALTER TABLE `notice_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `notice_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `valid_from` datetime DEFAULT NULL,
  `valid_to` datetime DEFAULT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `channel_mask` int unsigned NOT NULL DEFAULT '3',
  `audience_id` bigint unsigned DEFAULT NULL,
  `audience_snapshot` json DEFAULT NULL,
  `send_email` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `scheduled_for` datetime DEFAULT NULL,
  `priority` enum('normal','high','critical') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `delivery_environment` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'production',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `notices_created_by_foreign` (`created_by`),
  KEY `notices_updated_by_foreign` (`updated_by`),
  KEY `notices_publish_status_index` (`publish_status`),
  KEY `notices_valid_from_index` (`valid_from`),
  KEY `notices_valid_to_index` (`valid_to`),
  KEY `notices_audience_id_foreign` (`audience_id`),
  KEY `notices_scheduled_for_index` (`scheduled_for`),
  KEY `notices_delivery_environment_index` (`delivery_environment`),
  KEY `notices_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `notices_audience_id_foreign` FOREIGN KEY (`audience_id`) REFERENCES `notification_audiences` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notices_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notices` WRITE;
/*!40000 ALTER TABLE `notices` DISABLE KEYS */;
/*!40000 ALTER TABLE `notices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_audiences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `filters` json NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notification_audiences_created_by_foreign` (`created_by`),
  CONSTRAINT `notification_audiences_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_audiences` WRITE;
/*!40000 ALTER TABLE `notification_audiences` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_audiences` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` bigint unsigned NOT NULL,
  `queued_by` bigint unsigned DEFAULT NULL,
  `environment` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'production',
  `channel` enum('in_app','push','sms','email') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('queued','succeeded','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `provider_response` text COLLATE utf8mb4_unicode_ci,
  `log_context` json DEFAULT NULL,
  `response_payload` json DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `last_attempt_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `error_code` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notification_jobs_notification_id_foreign` (`notification_id`),
  KEY `notification_jobs_status_index` (`status`),
  KEY `notification_jobs_channel_status_index` (`channel`,`status`),
  KEY `notification_jobs_queued_by_foreign` (`queued_by`),
  KEY `notification_jobs_delivered_at_index` (`delivered_at`),
  KEY `notification_jobs_environment_index` (`environment`),
  CONSTRAINT `notification_jobs_notification_id_foreign` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_jobs_queued_by_foreign` FOREIGN KEY (`queued_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_jobs` WRITE;
/*!40000 ALTER TABLE `notification_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_jobs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_preferences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `channel` enum('in_app','push','sms','email') COLLATE utf8mb4_unicode_ci NOT NULL,
  `topic` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_preferences_user_id_channel_topic_unique` (`user_id`,`channel`,`topic`),
  CONSTRAINT `notification_preferences_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_preferences` WRITE;
/*!40000 ALTER TABLE `notification_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_preferences` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_reads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `dismissed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_user_unique` (`notification_id`,`user_id`),
  KEY `notification_reads_user_id_read_at_index` (`user_id`,`read_at`),
  CONSTRAINT `notification_reads_notification_id_foreign` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_reads_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_reads` WRITE;
/*!40000 ALTER TABLE `notification_reads` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_reads` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_recipients` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `idempotency_key` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `queued_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `last_error_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_recipient_unique` (`notification_id`,`user_id`),
  KEY `notification_recipients_user_id_foreign` (`user_id`),
  KEY `notification_recipients_status_index` (`status`),
  KEY `notification_recipients_queued_at_index` (`queued_at`),
  CONSTRAINT `notification_recipients_notification_id_foreign` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_recipients_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification_recipients` WRITE;
/*!40000 ALTER TABLE `notification_recipients` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_recipients` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `topic` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notice_id` bigint unsigned DEFAULT NULL,
  `type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `link` varchar(1024) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data` json DEFAULT NULL,
  `channel_mask` int unsigned NOT NULL DEFAULT '1',
  `scheduled_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `notifications_created_by_foreign` (`created_by`),
  KEY `notifications_user_id_index` (`user_id`),
  KEY `notifications_topic_index` (`topic`),
  KEY `notifications_type_index` (`type`),
  KEY `notifications_scheduled_at_index` (`scheduled_at`),
  KEY `notifications_sent_at_index` (`sent_at`),
  KEY `notifications_notice_id_foreign` (`notice_id`),
  CONSTRAINT `notifications_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notifications_notice_id_foreign` FOREIGN KEY (`notice_id`) REFERENCES `notices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_method_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_method_id` bigint unsigned NOT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qr_code_file_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '10',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `account_name` json DEFAULT NULL,
  `bank_name` json DEFAULT NULL,
  `branch` json DEFAULT NULL,
  `instructions` json DEFAULT NULL,
  `account_name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`account_name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `account_name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`account_name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `account_name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`account_name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `bank_name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bank_name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `bank_name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bank_name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `bank_name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`bank_name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `branch_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`branch`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `branch_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`branch`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `branch_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`branch`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `payment_method_accounts_qr_code_file_id_foreign` (`qr_code_file_id`),
  KEY `payment_method_accounts_payment_method_id_is_active_index` (`payment_method_id`,`is_active`),
  KEY `payment_method_accounts_sort_order_index` (`sort_order`),
  CONSTRAINT `payment_method_accounts_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payment_method_accounts_qr_code_file_id_foreign` FOREIGN KEY (`qr_code_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payment_method_accounts` WRITE;
/*!40000 ALTER TABLE `payment_method_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_method_accounts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_methods` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `driver` enum('manual_slip','gateway','esewa') COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` smallint unsigned NOT NULL DEFAULT '100',
  `config` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `instructions` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `instructions_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`instructions`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_methods_code_unique` (`code`),
  KEY `payment_methods_is_active_index` (`is_active`),
  KEY `payment_methods_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payment_methods` WRITE;
/*!40000 ALTER TABLE `payment_methods` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_methods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint unsigned NOT NULL,
  `payment_method_id` bigint unsigned NOT NULL,
  `payment_method_account_id` bigint unsigned DEFAULT NULL,
  `method` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual_slip',
  `amount_npr` decimal(12,2) NOT NULL,
  `status` enum('pending_review','succeeded','failed','reversed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_review',
  `review_channel` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `txn_ref` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_file_id` bigint unsigned DEFAULT NULL,
  `receipt_file_id` bigint unsigned DEFAULT NULL,
  `slip_original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_mime` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slip_size` bigint unsigned DEFAULT NULL,
  `submitted_by` bigint unsigned NOT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `status_last_checked_at` timestamp NULL DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_txn_ref_unique` (`txn_ref`),
  KEY `payments_invoice_id_foreign` (`invoice_id`),
  KEY `payments_payment_method_id_foreign` (`payment_method_id`),
  KEY `payments_submitted_by_foreign` (`submitted_by`),
  KEY `payments_reviewed_by_foreign` (`reviewed_by`),
  KEY `payments_status_index` (`status`),
  KEY `payments_submitted_at_index` (`submitted_at`),
  KEY `payments_slip_file_id_foreign` (`slip_file_id`),
  KEY `payments_method_index` (`method`),
  KEY `payments_source_index` (`source`),
  KEY `payments_reviewed_at_index` (`reviewed_at`),
  KEY `payments_payment_method_account_id_foreign` (`payment_method_account_id`),
  KEY `payments_receipt_file_id_foreign` (`receipt_file_id`),
  CONSTRAINT `payments_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payments_payment_method_account_id_foreign` FOREIGN KEY (`payment_method_account_id`) REFERENCES `payment_method_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_payment_method_id_foreign` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payments_receipt_file_id_foreign` FOREIGN KEY (`receipt_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_slip_file_id_foreign` FOREIGN KEY (`slip_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `group` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_unique` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,'settings.manage','Manage all settings','settings','2026-07-23 04:16:39','2026-07-23 04:16:39'),(2,'board.manage','Manage board members and vision pages','content','2026-07-23 04:18:34','2026-07-23 04:18:34'),(3,'board.publish','Publish board content','content','2026-07-23 04:18:34','2026-07-23 04:18:34'),(4,'chats.manage','Manage chats','chats','2026-07-23 04:18:34','2026-07-23 04:18:34'),(5,'chats.settings','Manage chat settings','chats','2026-07-23 04:18:34','2026-07-23 04:18:34'),(6,'chats.moderate','Moderate chat messages and join requests','chats','2026-07-23 04:18:34','2026-07-23 04:18:34'),(7,'chats.suspend','Suspend users from chats','chats','2026-07-23 04:18:34','2026-07-23 04:18:34');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `personal_access_tokens` WRITE;
/*!40000 ALTER TABLE `personal_access_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `personal_access_tokens` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `poll_options` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` bigint unsigned NOT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `poll_options_poll_id_index` (`poll_id`),
  CONSTRAINT `poll_options_poll_id_foreign` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `poll_options` WRITE;
/*!40000 ALTER TABLE `poll_options` DISABLE KEYS */;
/*!40000 ALTER TABLE `poll_options` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `poll_votes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned NOT NULL,
  `poll_option_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `poll_votes_unique_choice` (`poll_id`,`member_id`,`poll_option_id`),
  KEY `poll_votes_member_id_foreign` (`member_id`),
  KEY `poll_votes_poll_option_id_foreign` (`poll_option_id`),
  KEY `poll_votes_poll_id_member_id_index` (`poll_id`,`member_id`),
  CONSTRAINT `poll_votes_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  CONSTRAINT `poll_votes_poll_id_foreign` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE,
  CONSTRAINT `poll_votes_poll_option_id_foreign` FOREIGN KEY (`poll_option_id`) REFERENCES `poll_options` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `poll_votes` WRITE;
/*!40000 ALTER TABLE `poll_votes` DISABLE KEYS */;
/*!40000 ALTER TABLE `poll_votes` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `polls` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `max_selections` int unsigned NOT NULL DEFAULT '1',
  `allow_revote` tinyint(1) NOT NULL DEFAULT '0',
  `audience_filters` json DEFAULT NULL,
  `opens_at` timestamp NULL DEFAULT NULL,
  `closes_at` timestamp NULL DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_by_admin_user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `polls_created_by_admin_user_id_foreign` (`created_by_admin_user_id`),
  KEY `polls_status_index` (`status`),
  CONSTRAINT `polls_created_by_admin_user_id_foreign` FOREIGN KEY (`created_by_admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `polls` WRITE;
/*!40000 ALTER TABLE `polls` DISABLE KEYS */;
/*!40000 ALTER TABLE `polls` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pr_category_pr` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `press_release_id` bigint unsigned NOT NULL,
  `press_release_category_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pr_category_unique` (`press_release_id`,`press_release_category_id`),
  KEY `pr_cat_pr_cat_id_fk` (`press_release_category_id`),
  CONSTRAINT `pr_cat_pr_cat_id_fk` FOREIGN KEY (`press_release_category_id`) REFERENCES `press_release_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pr_category_pr_press_release_id_foreign` FOREIGN KEY (`press_release_id`) REFERENCES `press_releases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pr_category_pr` WRITE;
/*!40000 ALTER TABLE `pr_category_pr` DISABLE KEYS */;
/*!40000 ALTER TABLE `pr_category_pr` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pregnancy_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pregnancy_categories_code_unique` (`code`),
  KEY `pregnancy_categories_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pregnancy_categories` WRITE;
/*!40000 ALTER TABLE `pregnancy_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `pregnancy_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `press_release_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `press_release_id` bigint unsigned NOT NULL,
  `file_id` bigint unsigned NOT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `caption` json DEFAULT NULL,
  `caption_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `caption_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`caption`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `press_release_attachments_file_id_foreign` (`file_id`),
  KEY `press_release_attachments_press_release_id_order_index_index` (`press_release_id`,`order_index`),
  CONSTRAINT `press_release_attachments_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `press_release_attachments_press_release_id_foreign` FOREIGN KEY (`press_release_id`) REFERENCES `press_releases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `press_release_attachments` WRITE;
/*!40000 ALTER TABLE `press_release_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `press_release_attachments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `press_release_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `press_release_categories_slug_unique` (`slug`),
  KEY `press_release_categories_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `press_release_categories` WRITE;
/*!40000 ALTER TABLE `press_release_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `press_release_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `press_releases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sub_org_id` bigint unsigned DEFAULT NULL,
  `share_scope` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'master_all',
  `share_targets` json DEFAULT NULL,
  `broadcast_origin_id` bigint unsigned DEFAULT NULL COMMENT 'Master row this record was cloned from. NULL = natively authored.',
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hero_media_id` bigint unsigned DEFAULT NULL,
  `contact_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_email` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `official_document_id` bigint unsigned DEFAULT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `scheduled_for` timestamp NULL DEFAULT NULL,
  `author_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `summary` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `source_organization` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `source_organization_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`source_organization`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `source_organization_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`source_organization`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `source_organization_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`source_organization`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `press_releases_slug_unique` (`slug`),
  KEY `press_releases_hero_media_id_foreign` (`hero_media_id`),
  KEY `press_releases_official_document_id_foreign` (`official_document_id`),
  KEY `press_releases_author_id_foreign` (`author_id`),
  KEY `press_releases_publish_status_published_at_index` (`publish_status`,`published_at`),
  KEY `press_releases_is_featured_published_at_index` (`is_featured`,`published_at`),
  KEY `press_releases_scheduled_for_idx` (`scheduled_for`),
  KEY `press_releases_broadcast_origin_idx` (`broadcast_origin_id`),
  KEY `press_releases_sub_org_id_index` (`sub_org_id`),
  CONSTRAINT `press_releases_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `press_releases_broadcast_origin_fk` FOREIGN KEY (`broadcast_origin_id`) REFERENCES `press_releases` (`id`) ON DELETE SET NULL,
  CONSTRAINT `press_releases_hero_media_id_foreign` FOREIGN KEY (`hero_media_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `press_releases_official_document_id_foreign` FOREIGN KEY (`official_document_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `press_releases` WRITE;
/*!40000 ALTER TABLE `press_releases` DISABLE KEYS */;
/*!40000 ALTER TABLE `press_releases` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `price_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `price_categories_is_active_index` (`is_active`),
  KEY `price_categories_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_categories` WRITE;
/*!40000 ALTER TABLE `price_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `price_item_tiers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `price_item_id` bigint unsigned NOT NULL,
  `tier` enum('stockist','distributor','wholesale','retail','mrp') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount_npr` decimal(12,2) DEFAULT NULL,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `notes` json DEFAULT NULL,
  `notes_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`notes`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `notes_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`notes`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `notes_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`notes`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `price_item_tiers_unique_range` (`price_item_id`,`tier`,`effective_from`,`effective_to`),
  KEY `price_item_tiers_price_item_id_tier_index` (`price_item_id`,`tier`),
  KEY `price_item_tiers_tier_index` (`tier`),
  KEY `price_item_tiers_is_active_index` (`is_active`),
  KEY `price_item_tiers_effective_from_effective_to_index` (`effective_from`,`effective_to`),
  CONSTRAINT `price_item_tiers_price_item_id_foreign` FOREIGN KEY (`price_item_id`) REFERENCES `price_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_item_tiers` WRITE;
/*!40000 ALTER TABLE `price_item_tiers` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_item_tiers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `price_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `price_category_id` bigint unsigned DEFAULT NULL,
  `brand` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pack_size` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image_file_id` bigint unsigned DEFAULT NULL,
  `price_stockist` decimal(12,2) DEFAULT NULL,
  `price_distributor` decimal(12,2) DEFAULT NULL,
  `price_wholesale` decimal(12,2) DEFAULT NULL,
  `price_retail` decimal(12,2) DEFAULT NULL,
  `price_mrp` decimal(12,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `price_items_price_category_id_foreign` (`price_category_id`),
  KEY `price_items_is_active_index` (`is_active`),
  KEY `price_items_sort_order_index` (`sort_order`),
  KEY `price_items_image_file_id_foreign` (`image_file_id`),
  CONSTRAINT `price_items_image_file_id_foreign` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `price_items_price_category_id_foreign` FOREIGN KEY (`price_category_id`) REFERENCES `price_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_items` WRITE;
/*!40000 ALTER TABLE `price_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `price_tiers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` enum('stockist','distributor','wholesale','retail','mrp') COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `price_tiers_key_unique` (`key`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_tiers` WRITE;
/*!40000 ALTER TABLE `price_tiers` DISABLE KEYS */;
INSERT INTO `price_tiers` VALUES (1,'stockist','Stockist',1,'2026-07-23 04:18:37','2026-07-23 04:18:37'),(2,'distributor','Distributor',2,'2026-07-23 04:18:37','2026-07-23 04:18:37'),(3,'wholesale','Wholesale',3,'2026-07-23 04:18:37','2026-07-23 04:18:37'),(4,'retail','Retail',4,'2026-07-23 04:18:37','2026-07-23 04:18:37'),(5,'mrp','MRP',5,'2026-07-23 04:18:37','2026-07-23 04:18:37');
/*!40000 ALTER TABLE `price_tiers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `privacy_policy_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `banner_title` json DEFAULT NULL,
  `banner_subtitle` json DEFAULT NULL,
  `banner_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `banner_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `privacy_policy_pages_created_by_foreign` (`created_by`),
  KEY `privacy_policy_pages_updated_by_foreign` (`updated_by`),
  CONSTRAINT `privacy_policy_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `privacy_policy_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `privacy_policy_pages` WRITE;
/*!40000 ALTER TABLE `privacy_policy_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `privacy_policy_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `privacy_policy_sections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `privacy_policy_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `privacy_policy_sections_privacy_policy_page_id_foreign` (`privacy_policy_page_id`),
  KEY `privacy_policy_sections_created_by_foreign` (`created_by`),
  KEY `privacy_policy_sections_updated_by_foreign` (`updated_by`),
  KEY `privacy_policy_sections_order_index_index` (`order_index`),
  CONSTRAINT `privacy_policy_sections_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `privacy_policy_sections_privacy_policy_page_id_foreign` FOREIGN KEY (`privacy_policy_page_id`) REFERENCES `privacy_policy_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `privacy_policy_sections_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `privacy_policy_sections` WRITE;
/*!40000 ALTER TABLE `privacy_policy_sections` DISABLE KEYS */;
/*!40000 ALTER TABLE `privacy_policy_sections` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `product_categories_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_categories` WRITE;
/*!40000 ALTER TABLE `product_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_listing_id` bigint unsigned NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_images_product_listing_id_sort_order_index` (`product_listing_id`,`sort_order`),
  CONSTRAINT `product_images_product_listing_id_foreign` FOREIGN KEY (`product_listing_id`) REFERENCES `product_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_images` WRITE;
/*!40000 ALTER TABLE `product_images` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_images` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_listing_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_listing_id` bigint unsigned NOT NULL,
  `actor_admin_id` bigint unsigned DEFAULT NULL,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta_json` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_listing_audit_logs_actor_admin_id_foreign` (`actor_admin_id`),
  KEY `product_listing_audit_logs_actor_user_id_foreign` (`actor_user_id`),
  KEY `product_listing_audit_logs_product_listing_id_action_index` (`product_listing_id`,`action`),
  CONSTRAINT `product_listing_audit_logs_actor_admin_id_foreign` FOREIGN KEY (`actor_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_listing_audit_logs_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_listing_audit_logs_product_listing_id_foreign` FOREIGN KEY (`product_listing_id`) REFERENCES `product_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_listing_audit_logs` WRITE;
/*!40000 ALTER TABLE `product_listing_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_listing_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_listings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `business_listing_id` bigint unsigned NOT NULL,
  `product_category_id` bigint unsigned DEFAULT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `price` decimal(12,2) DEFAULT NULL,
  `is_negotiable` tinyint(1) NOT NULL DEFAULT '0',
  `is_available` tinyint(1) NOT NULL DEFAULT '1',
  `status` enum('pending','active','rejected','unlisted') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `reject_reason` text COLLATE utf8mb4_unicode_ci,
  `unlisted_at` timestamp NULL DEFAULT NULL,
  `unlisted_by` bigint unsigned DEFAULT NULL,
  `unlist_reason` text COLLATE utf8mb4_unicode_ci,
  `sort_order` int NOT NULL DEFAULT '0',
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_listings_product_category_id_foreign` (`product_category_id`),
  KEY `product_listings_approved_by_foreign` (`approved_by`),
  KEY `product_listings_rejected_by_foreign` (`rejected_by`),
  KEY `product_listings_unlisted_by_foreign` (`unlisted_by`),
  KEY `product_listings_business_listing_id_status_index` (`business_listing_id`,`status`),
  KEY `product_listings_status_sort_order_index` (`status`,`sort_order`),
  CONSTRAINT `product_listings_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_listings_business_listing_id_foreign` FOREIGN KEY (`business_listing_id`) REFERENCES `business_listings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_listings_product_category_id_foreign` FOREIGN KEY (`product_category_id`) REFERENCES `product_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_listings_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_listings_unlisted_by_foreign` FOREIGN KEY (`unlisted_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_listings` WRITE;
/*!40000 ALTER TABLE `product_listings` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_listings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `professional_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `professional_categories_key_unique` (`key`),
  KEY `professional_categories_is_active_position_index` (`is_active`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `professional_categories` WRITE;
/*!40000 ALTER TABLE `professional_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `professional_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `professional_field_definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `professional_category_id` bigint unsigned NOT NULL,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('text','textarea','number','date','select','multiselect','file','image') COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` json DEFAULT NULL,
  `allowed_calendars` json DEFAULT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `public_visible` tinyint(1) NOT NULL DEFAULT '1',
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `prof_field_defs_category_key_unique` (`professional_category_id`,`key`),
  CONSTRAINT `professional_field_definitions_professional_category_id_foreign` FOREIGN KEY (`professional_category_id`) REFERENCES `professional_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `professional_field_definitions` WRITE;
/*!40000 ALTER TABLE `professional_field_definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `professional_field_definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `professionals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `professional_category_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `full_name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `license_number` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo_file_id` bigint unsigned DEFAULT NULL,
  `cover_file_id` bigint unsigned DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `local_level_id` bigint unsigned DEFAULT NULL,
  `custom_fields` json DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `professionals_user_id_unique` (`user_id`),
  KEY `professionals_approved_by_foreign` (`approved_by`),
  KEY `professionals_status_index` (`status`),
  KEY `professionals_professional_category_id_status_index` (`professional_category_id`,`status`),
  KEY `professionals_email_index` (`email`),
  KEY `professionals_license_number_index` (`license_number`),
  KEY `professionals_city_index` (`city`),
  KEY `professionals_province_id_foreign` (`province_id`),
  KEY `professionals_district_id_foreign` (`district_id`),
  KEY `professionals_local_level_id_foreign` (`local_level_id`),
  KEY `professionals_photo_file_id_foreign` (`photo_file_id`),
  KEY `professionals_cover_file_id_foreign` (`cover_file_id`),
  FULLTEXT KEY `professionals_full_name_fulltext` (`full_name`),
  CONSTRAINT `professionals_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_cover_file_id_foreign` FOREIGN KEY (`cover_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_local_level_id_foreign` FOREIGN KEY (`local_level_id`) REFERENCES `local_levels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_photo_file_id_foreign` FOREIGN KEY (`photo_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_professional_category_id_foreign` FOREIGN KEY (`professional_category_id`) REFERENCES `professional_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `professionals_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL,
  CONSTRAINT `professionals_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `professionals` WRITE;
/*!40000 ALTER TABLE `professionals` DISABLE KEYS */;
/*!40000 ALTER TABLE `professionals` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `project_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `project_types_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `project_types` WRITE;
/*!40000 ALTER TABLE `project_types` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `projects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `project_type_id` bigint unsigned DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `media_album_id` bigint unsigned DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `projects_created_by_foreign` (`created_by`),
  KEY `projects_project_type_id_index` (`project_type_id`),
  KEY `projects_start_date_index` (`start_date`),
  KEY `projects_deadline_index` (`deadline`),
  KEY `projects_media_album_id_index` (`media_album_id`),
  CONSTRAINT `projects_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_media_album_id_foreign` FOREIGN KEY (`media_album_id`) REFERENCES `media_albums` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_project_type_id_foreign` FOREIGN KEY (`project_type_id`) REFERENCES `project_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `projects` WRITE;
/*!40000 ALTER TABLE `projects` DISABLE KEYS */;
/*!40000 ALTER TABLE `projects` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provinces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `provinces` WRITE;
/*!40000 ALTER TABLE `provinces` DISABLE KEYS */;
/*!40000 ALTER TABLE `provinces` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `recall_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `recall_notice_id` bigint unsigned NOT NULL,
  `medicine_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mfg_date` date NOT NULL,
  `exp_date` date NOT NULL,
  `manufacturer_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `recall_items_recall_notice_id_order_index_index` (`recall_notice_id`,`order_index`),
  KEY `recall_items_batch_number_index` (`batch_number`),
  CONSTRAINT `recall_items_recall_notice_id_foreign` FOREIGN KEY (`recall_notice_id`) REFERENCES `recall_notices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `recall_items` WRITE;
/*!40000 ALTER TABLE `recall_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `recall_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `recall_notices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `medicine_id` bigint unsigned DEFAULT NULL,
  `status` enum('draft','published','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `audience_scope_at_publish` enum('registered','members_only') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attachment_file_id` bigint unsigned DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `withdrawn_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by_admin_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `reason` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `reason_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`reason`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `reason_ne` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`reason`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `reason_ko` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`reason`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `recall_notices_status_published_at_index` (`status`,`published_at`),
  KEY `recall_notices_created_by_admin_id_index` (`created_by_admin_id`),
  KEY `recall_notices_attachment_file_id_foreign` (`attachment_file_id`),
  KEY `recall_notices_medicine_id_index` (`medicine_id`),
  CONSTRAINT `recall_notices_attachment_file_id_foreign` FOREIGN KEY (`attachment_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recall_notices_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`),
  CONSTRAINT `recall_notices_medicine_id_foreign` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `recall_notices` WRITE;
/*!40000 ALTER TABLE `recall_notices` DISABLE KEYS */;
/*!40000 ALTER TABLE `recall_notices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `recall_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `medicine_id` bigint unsigned DEFAULT NULL,
  `recall_notice_id` bigint unsigned DEFAULT NULL,
  `recall_item_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned NOT NULL,
  `pharmacy_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_person_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `received_qty` int unsigned NOT NULL,
  `sold_qty` int unsigned NOT NULL,
  `stock_in_qty` int unsigned NOT NULL,
  `returned_qty` int unsigned DEFAULT NULL,
  `vendor` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` timestamp NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `recall_reports_recall_item_id_foreign` (`recall_item_id`),
  KEY `recall_reports_recall_notice_id_submitted_at_index` (`recall_notice_id`,`submitted_at`),
  KEY `recall_reports_user_id_submitted_at_index` (`user_id`,`submitted_at`),
  KEY `recall_reports_batch_number_index` (`batch_number`),
  KEY `recall_reports_submitted_at_index` (`submitted_at`),
  KEY `recall_reports_medicine_id_index` (`medicine_id`),
  CONSTRAINT `recall_reports_medicine_id_foreign` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recall_reports_recall_item_id_foreign` FOREIGN KEY (`recall_item_id`) REFERENCES `recall_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recall_reports_recall_notice_id_foreign` FOREIGN KEY (`recall_notice_id`) REFERENCES `recall_notices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recall_reports_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `recall_reports` WRITE;
/*!40000 ALTER TABLE `recall_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `recall_reports` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refresh_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `family_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `access_token_id` bigint unsigned DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `family_expires_at` timestamp NOT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `replaced_by` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `grace_payload` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `refresh_tokens_token_hash_unique` (`token_hash`),
  KEY `refresh_tokens_user_id_revoked_at_index` (`user_id`,`revoked_at`),
  KEY `refresh_tokens_expires_at_index` (`expires_at`),
  KEY `refresh_tokens_access_token_id_index` (`access_token_id`),
  KEY `refresh_tokens_family_id_index` (`family_id`),
  CONSTRAINT `refresh_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `refresh_tokens` WRITE;
/*!40000 ALTER TABLE `refresh_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `refresh_tokens` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `registration_fields` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `field_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` json DEFAULT NULL,
  `validation_rules` json DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `for_membership_type_ids` json DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `placeholder` json DEFAULT NULL,
  `help_text` json DEFAULT NULL,
  `label_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `placeholder_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`placeholder`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `help_text_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help_text`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `help_text_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help_text`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `help_text_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`help_text`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `registration_fields_code_unique` (`code`),
  KEY `registration_fields_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `registration_fields` WRITE;
/*!40000 ALTER TABLE `registration_fields` DISABLE KEYS */;
/*!40000 ALTER TABLE `registration_fields` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `remittance_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `custom_fields` json DEFAULT NULL,
  `is_example` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `remittance_entries_is_example_index` (`is_example`),
  KEY `remittance_entries_is_active_index` (`is_active`),
  KEY `remittance_entries_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `remittance_entries` WRITE;
/*!40000 ALTER TABLE `remittance_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `remittance_entries` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `remittance_field_definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope` enum('page','entry') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'entry',
  `type` enum('text','textarea','number','date','select','multiselect','boolean','image','url','color') COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` json DEFAULT NULL,
  `allowed_calendars` json DEFAULT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `remittance_field_defs_key_scope_unique` (`key`,`scope`),
  KEY `remittance_field_definitions_scope_index` (`scope`),
  KEY `remittance_field_definitions_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `remittance_field_definitions` WRITE;
/*!40000 ALTER TABLE `remittance_field_definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `remittance_field_definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `remittance_page` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `custom_fields` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `remittance_page` WRITE;
/*!40000 ALTER TABLE `remittance_page` DISABLE KEYS */;
/*!40000 ALTER TABLE `remittance_page` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `removal_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('account','data') COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','in_progress','completed','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `matched_user_id` bigint unsigned DEFAULT NULL,
  `handled_by` bigint unsigned DEFAULT NULL,
  `handled_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `removal_requests_type_status_idx` (`type`,`status`),
  KEY `removal_requests_phone_idx` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `removal_requests` WRITE;
/*!40000 ALTER TABLE `removal_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `removal_requests` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_has_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_has_permissions_role_id_permission_id_unique` (`role_id`,`permission_id`),
  KEY `role_has_permissions_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `role_has_permissions` WRITE;
/*!40000 ALTER TABLE `role_has_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_has_permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `saving_scheme_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `position` smallint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `saving_scheme_categories_is_active_position_index` (`is_active`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `saving_scheme_categories` WRITE;
/*!40000 ALTER TABLE `saving_scheme_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `saving_scheme_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `saving_schemes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `saving_scheme_category_id` bigint unsigned NOT NULL,
  `interest_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `status` enum('draft','active','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_by_admin_id` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `deposit_terms` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `deposit_terms_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`deposit_terms`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `deposit_terms_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`deposit_terms`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `deposit_terms_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`deposit_terms`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `saving_schemes_created_by_admin_id_foreign` (`created_by_admin_id`),
  KEY `saving_schemes_saving_scheme_category_id_is_published_index` (`saving_scheme_category_id`,`is_published`),
  KEY `saving_schemes_status_is_published_index` (`status`,`is_published`),
  KEY `saving_schemes_sort_order_index` (`sort_order`),
  CONSTRAINT `saving_schemes_created_by_admin_id_foreign` FOREIGN KEY (`created_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `saving_schemes_saving_scheme_category_id_foreign` FOREIGN KEY (`saving_scheme_category_id`) REFERENCES `saving_scheme_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `saving_schemes` WRITE;
/*!40000 ALTER TABLE `saving_schemes` DISABLE KEYS */;
/*!40000 ALTER TABLE `saving_schemes` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sector_pharma_dda_info` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `member_id` bigint unsigned NOT NULL,
  `dda_license_no` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pharmacist_in_charge_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pharmacist_in_charge_phone` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `next_renewal_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sector_pharma_dda_info_member_id_foreign` (`member_id`),
  KEY `sector_pharma_dda_info_dda_license_no_index` (`dda_license_no`),
  CONSTRAINT `sector_pharma_dda_info_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sector_pharma_dda_info` WRITE;
/*!40000 ALTER TABLE `sector_pharma_dda_info` DISABLE KEYS */;
/*!40000 ALTER TABLE `sector_pharma_dda_info` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `seo_meta` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `metable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `metable_id` bigint unsigned NOT NULL,
  `route_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `og_image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `og_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'website',
  `og_locale_en` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en_US',
  `og_locale_ne` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ne_NP',
  `twitter_card` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'summary_large_image',
  `twitter_site` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `twitter_creator` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `twitter_image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `canonical_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_index` tinyint(1) NOT NULL DEFAULT '0',
  `no_follow` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `meta_title` json DEFAULT NULL,
  `meta_description` json DEFAULT NULL,
  `meta_keywords` json DEFAULT NULL,
  `og_title` json DEFAULT NULL,
  `og_description` json DEFAULT NULL,
  `twitter_title` json DEFAULT NULL,
  `twitter_description` json DEFAULT NULL,
  `meta_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_keywords_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_keywords`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_keywords_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_keywords`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `meta_keywords_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`meta_keywords`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `og_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `og_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `og_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `og_description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `og_description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `og_description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`og_description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `twitter_description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`twitter_description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `seo_meta_route_name_unique` (`route_name`),
  KEY `seo_meta_metable_type_metable_id_index` (`metable_type`,`metable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `seo_meta` WRITE;
/*!40000 ALTER TABLE `seo_meta` DISABLE KEYS */;
/*!40000 ALTER TABLE `seo_meta` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `service_categories_sort_order_index` (`sort_order`),
  KEY `service_categories_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `service_categories` WRITE;
/*!40000 ALTER TABLE `service_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `service_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_field_definitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('text','textarea','number','date','select','multiselect','boolean') COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` json DEFAULT NULL,
  `allowed_calendars` json DEFAULT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `service_field_defs_key_unique` (`key`),
  KEY `service_field_definitions_sort_order_index` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `service_field_definitions` WRITE;
/*!40000 ALTER TABLE `service_field_definitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `service_field_definitions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `services` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `service_category_id` bigint unsigned DEFAULT NULL,
  `custom_fields` json DEFAULT NULL,
  `is_example` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `services_service_category_id_foreign` (`service_category_id`),
  KEY `services_is_example_index` (`is_example`),
  KEY `services_is_active_index` (`is_active`),
  KEY `services_sort_order_index` (`sort_order`),
  CONSTRAINT `services_service_category_id_foreign` FOREIGN KEY (`service_category_id`) REFERENCES `service_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `services` WRITE;
/*!40000 ALTER TABLE `services` DISABLE KEYS */;
/*!40000 ALTER TABLE `services` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sms_batch_recipients` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sms_batch_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `phone` char(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_snapshot` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message_body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `idempotency_key` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `queued_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sms_batch_recipients_sms_batch_id_user_id_unique` (`sms_batch_id`,`user_id`),
  KEY `sms_batch_recipients_user_id_foreign` (`user_id`),
  KEY `sms_batch_recipients_status_index` (`status`),
  CONSTRAINT `sms_batch_recipients_sms_batch_id_foreign` FOREIGN KEY (`sms_batch_id`) REFERENCES `sms_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_batch_recipients_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sms_batch_recipients` WRITE;
/*!40000 ALTER TABLE `sms_batch_recipients` DISABLE KEYS */;
/*!40000 ALTER TABLE `sms_batch_recipients` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sms_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `message_template` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `filters_snapshot` json DEFAULT NULL,
  `manual_recipient_ids` json DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `total_recipients` int unsigned NOT NULL DEFAULT '0',
  `sent_count` int unsigned NOT NULL DEFAULT '0',
  `failed_count` int unsigned NOT NULL DEFAULT '0',
  `skipped_count` int unsigned NOT NULL DEFAULT '0',
  `queued_at` datetime DEFAULT NULL,
  `dispatched_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sms_batches_uuid_unique` (`uuid`),
  KEY `sms_batches_created_by_created_at_index` (`created_by`,`created_at`),
  KEY `sms_batches_status_index` (`status`),
  CONSTRAINT `sms_batches_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sms_batches` WRITE;
/*!40000 ALTER TABLE `sms_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `sms_batches` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_removal_idcard_backup` (
  `id_card_template_id` bigint unsigned NOT NULL,
  `options_json` json DEFAULT NULL,
  `backed_up_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_card_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_removal_idcard_backup` WRITE;
/*!40000 ALTER TABLE `store_removal_idcard_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `store_removal_idcard_backup` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_removal_regfield_backup` (
  `registration_field_id` bigint unsigned NOT NULL,
  `code` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` json DEFAULT NULL,
  `placeholder` json DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL,
  `backed_up_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`registration_field_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_removal_regfield_backup` WRITE;
/*!40000 ALTER TABLE `store_removal_regfield_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `store_removal_regfield_backup` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sub_org_sharing_policies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `module_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mode` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'deny',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sub_org_sharing_policies_module_key_direction_unique` (`module_key`,`direction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sub_org_sharing_policies` WRITE;
/*!40000 ALTER TABLE `sub_org_sharing_policies` DISABLE KEYS */;
/*!40000 ALTER TABLE `sub_org_sharing_policies` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sub_orgs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('active','suspended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `sdui_layout_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sub_orgs_slug_unique` (`slug`),
  KEY `sub_orgs_status_index` (`status`),
  KEY `sub_orgs_name_en_idx` (`name_en`),
  KEY `sub_orgs_name_ko_idx` (`name_ko`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sub_orgs` WRITE;
/*!40000 ALTER TABLE `sub_orgs` DISABLE KEYS */;
/*!40000 ALTER TABLE `sub_orgs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `support_ticket_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `sender_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `sender_user_id` bigint unsigned DEFAULT NULL,
  `sender_admin_id` bigint unsigned DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `attachment_file_id` bigint unsigned DEFAULT NULL,
  `seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `support_ticket_messages_sender_user_id_foreign` (`sender_user_id`),
  KEY `support_ticket_messages_sender_admin_id_foreign` (`sender_admin_id`),
  KEY `support_ticket_messages_attachment_file_id_foreign` (`attachment_file_id`),
  KEY `support_ticket_messages_ticket_id_created_at_index` (`ticket_id`,`created_at`),
  KEY `support_ticket_messages_sender_type_index` (`sender_type`),
  CONSTRAINT `support_ticket_messages_attachment_file_id_foreign` FOREIGN KEY (`attachment_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `support_ticket_messages_sender_admin_id_foreign` FOREIGN KEY (`sender_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `support_ticket_messages_sender_user_id_foreign` FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `support_ticket_messages_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `support_ticket_messages` WRITE;
/*!40000 ALTER TABLE `support_ticket_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `support_ticket_messages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `support_tickets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `assigned_admin_id` bigint unsigned DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('general','billing','technical') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `status` enum('open','pending_admin','waiting_member','resolved','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `support_tickets_reference_unique` (`reference`),
  KEY `support_tickets_member_id_foreign` (`member_id`),
  KEY `support_tickets_user_id_status_index` (`user_id`,`status`),
  KEY `support_tickets_assigned_admin_id_status_index` (`assigned_admin_id`,`status`),
  KEY `support_tickets_status_index` (`status`),
  CONSTRAINT `support_tickets_assigned_admin_id_foreign` FOREIGN KEY (`assigned_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `support_tickets_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  CONSTRAINT `support_tickets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `support_tickets` WRITE;
/*!40000 ALTER TABLE `support_tickets` DISABLE KEYS */;
/*!40000 ALTER TABLE `support_tickets` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `systemics` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `systemics_slug_unique` (`slug`),
  KEY `systemics_parent_id_sort_order_index` (`parent_id`,`sort_order`),
  CONSTRAINT `systemics_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `systemics` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `systemics` WRITE;
/*!40000 ALTER TABLE `systemics` DISABLE KEYS */;
/*!40000 ALTER TABLE `systemics` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `terms_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `banner_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `banner_title` json DEFAULT NULL,
  `banner_subtitle` json DEFAULT NULL,
  `banner_title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `banner_title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `banner_subtitle_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`banner_subtitle`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `terms_pages_created_by_foreign` (`created_by`),
  KEY `terms_pages_updated_by_foreign` (`updated_by`),
  CONSTRAINT `terms_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `terms_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `terms_pages` WRITE;
/*!40000 ALTER TABLE `terms_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `terms_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `terms_sections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `terms_page_id` bigint unsigned NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `terms_sections_terms_page_id_foreign` (`terms_page_id`),
  KEY `terms_sections_created_by_foreign` (`created_by`),
  KEY `terms_sections_updated_by_foreign` (`updated_by`),
  KEY `terms_sections_order_index_index` (`order_index`),
  CONSTRAINT `terms_sections_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `terms_sections_terms_page_id_foreign` FOREIGN KEY (`terms_page_id`) REFERENCES `terms_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `terms_sections_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `terms_sections` WRITE;
/*!40000 ALTER TABLE `terms_sections` DISABLE KEYS */;
/*!40000 ALTER TABLE `terms_sections` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `theme_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value_string` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value_json` json DEFAULT NULL,
  `value_bool` tinyint(1) DEFAULT NULL,
  `value_int` int DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `theme_settings_key_unique` (`key`),
  KEY `theme_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `theme_settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `theme_settings` WRITE;
/*!40000 ALTER TABLE `theme_settings` DISABLE KEYS */;
INSERT INTO `theme_settings` VALUES (1,'theme.colors.primary','#3B82F6',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(2,'theme.colors.secondary','#10B981',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(3,'theme.colors.accent','#F59E0B',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(4,'theme.colors.text','#1F2937',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(5,'theme.colors.background','#FFFFFF',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(6,'theme.colors.surface','#F8FAFC',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(7,'theme.colors.border','#E2E8F0',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(8,'theme.colors.text_muted','#475569',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(9,'theme.colors.success','#10B981',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(10,'theme.colors.warning','#F59E0B',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(11,'theme.colors.danger','#EF4444',NULL,NULL,NULL,NULL,'2026-07-23 04:16:33','2026-07-23 04:16:33'),(12,'theme.palette','ocean-blue',NULL,NULL,NULL,NULL,'2026-07-23 04:16:39','2026-07-23 04:16:39');
/*!40000 ALTER TABLE `theme_settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `therapeutics` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `systemic_id` bigint unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `therapeutics_slug_unique` (`slug`),
  KEY `therapeutics_systemic_id_sort_order_index` (`systemic_id`,`sort_order`),
  CONSTRAINT `therapeutics_systemic_id_foreign` FOREIGN KEY (`systemic_id`) REFERENCES `systemics` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `therapeutics` WRITE;
/*!40000 ALTER TABLE `therapeutics` DISABLE KEYS */;
/*!40000 ALTER TABLE `therapeutics` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `training_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `name` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `name_en` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `name_ne` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `name_ko` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`name`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `training_categories_slug_unique` (`slug`),
  KEY `training_categories_is_active_order_index_index` (`is_active`,`order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `training_categories` WRITE;
/*!40000 ALTER TABLE `training_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `training_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `training_enrollments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `training_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `member_id` bigint unsigned DEFAULT NULL,
  `enrolled_at` timestamp NOT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `certificate_issue_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `training_enrollments_training_id_user_id_unique` (`training_id`,`user_id`),
  KEY `training_enrollments_member_id_foreign` (`member_id`),
  KEY `training_enrollments_certificate_issue_id_foreign` (`certificate_issue_id`),
  KEY `training_enrollments_user_id_completed_at_index` (`user_id`,`completed_at`),
  CONSTRAINT `training_enrollments_certificate_issue_id_foreign` FOREIGN KEY (`certificate_issue_id`) REFERENCES `certificate_issues` (`id`) ON DELETE SET NULL,
  CONSTRAINT `training_enrollments_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  CONSTRAINT `training_enrollments_training_id_foreign` FOREIGN KEY (`training_id`) REFERENCES `trainings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `training_enrollments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `training_enrollments` WRITE;
/*!40000 ALTER TABLE `training_enrollments` DISABLE KEYS */;
/*!40000 ALTER TABLE `training_enrollments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `training_materials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `training_id` bigint unsigned NOT NULL,
  `type` enum('file','link') COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url` varchar(2048) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label` json DEFAULT NULL,
  `label_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `label_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `label_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`label`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  KEY `training_materials_training_id_order_index_index` (`training_id`,`order_index`),
  CONSTRAINT `training_materials_training_id_foreign` FOREIGN KEY (`training_id`) REFERENCES `trainings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `training_materials` WRITE;
/*!40000 ALTER TABLE `training_materials` DISABLE KEYS */;
/*!40000 ALTER TABLE `training_materials` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `trainings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `training_category_id` bigint unsigned NOT NULL,
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cover_image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `access_tier` enum('public','registered','member') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `certificate_template_id` bigint unsigned DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  `published_at` timestamp NULL DEFAULT NULL,
  `order_index` int unsigned NOT NULL DEFAULT '0',
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `summary` json DEFAULT NULL,
  `description` json DEFAULT NULL,
  `title_en` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ne` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `summary_ko` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`summary`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `description_en` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ne` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `description_ko` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`description`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `trainings_slug_unique` (`slug`),
  KEY `trainings_training_category_id_foreign` (`training_category_id`),
  KEY `trainings_certificate_template_id_foreign` (`certificate_template_id`),
  KEY `trainings_is_published_published_at_index` (`is_published`,`published_at`),
  KEY `trainings_access_tier_is_published_index` (`access_tier`,`is_published`),
  CONSTRAINT `trainings_certificate_template_id_foreign` FOREIGN KEY (`certificate_template_id`) REFERENCES `certificate_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `trainings_training_category_id_foreign` FOREIGN KEY (`training_category_id`) REFERENCES `training_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `trainings` WRITE;
/*!40000 ALTER TABLE `trainings` DISABLE KEYS */;
/*!40000 ALTER TABLE `trainings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `translations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `scope` enum('master','tenant') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'tenant',
  `tenant_id` bigint unsigned DEFAULT NULL,
  `locale` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `group` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `translations_scope_locale_group_key_unique` (`scope`,`locale`,`group`,`key`),
  KEY `translations_locale_group_index` (`locale`,`group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `translations` WRITE;
/*!40000 ALTER TABLE `translations` DISABLE KEYS */;
/*!40000 ALTER TABLE `translations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `units` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `units_slug_unique` (`slug`),
  KEY `units_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
/*!40000 ALTER TABLE `units` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_blocks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `blocker_user_id` bigint unsigned NOT NULL,
  `blocked_user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_blocks_pair_unique` (`blocker_user_id`,`blocked_user_id`),
  KEY `user_blocks_blocked_user_id_index` (`blocked_user_id`),
  CONSTRAINT `user_blocks_blocked_user_id_foreign` FOREIGN KEY (`blocked_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_blocks_blocker_user_id_foreign` FOREIGN KEY (`blocker_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_blocks` WRITE;
/*!40000 ALTER TABLE `user_blocks` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_blocks` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_store_fields_backup` (
  `user_id` bigint unsigned NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_lat` decimal(10,7) DEFAULT NULL,
  `user_lng` decimal(10,7) DEFAULT NULL,
  `backed_up_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_store_fields_backup` WRITE;
/*!40000 ALTER TABLE `user_store_fields_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_store_fields_backup` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `google_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_banner_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_banner_file_id` bigint unsigned DEFAULT NULL,
  `profile_photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_photo_file_id` bigint unsigned DEFAULT NULL,
  `push_notifications_chat_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `chat_eula_version` int unsigned DEFAULT NULL,
  `chat_eula_accepted_at` timestamp NULL DEFAULT NULL,
  `chat_banned_at` timestamp NULL DEFAULT NULL,
  `chat_banned_by_admin_id` bigint unsigned DEFAULT NULL,
  `chat_ban_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `preferred_locale` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alerts_nationwide_opt_in` tinyint(1) NOT NULL DEFAULT '1',
  `alerts_mute_until` timestamp NULL DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_verified_at` timestamp NULL DEFAULT NULL,
  `pan_number_en` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pan_number_ne` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_admin` tinyint(1) NOT NULL DEFAULT '0',
  `is_member` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `onboarded_at` timestamp NULL DEFAULT NULL,
  `profile_completed_at` timestamp NULL DEFAULT NULL,
  `registered_at` timestamp NULL DEFAULT NULL,
  `membership_application_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Denormalized: null (never applied), pending, approved, rejected',
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deletion_requested_at` timestamp NULL DEFAULT NULL,
  `deletion_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_phone_unique` (`phone`),
  UNIQUE KEY `users_google_id_unique` (`google_id`),
  KEY `users_is_admin_index` (`is_admin`),
  KEY `users_is_member_index` (`is_member`),
  KEY `users_is_active_index` (`is_active`),
  KEY `users_pan_number_en_index` (`pan_number_en`),
  KEY `users_membership_application_status_index` (`membership_application_status`),
  KEY `users_deletion_requested_idx` (`deletion_requested_at`),
  KEY `users_profile_banner_file_id_foreign` (`profile_banner_file_id`),
  KEY `users_profile_photo_file_id_foreign` (`profile_photo_file_id`),
  KEY `users_chat_banned_by_admin_id_foreign` (`chat_banned_by_admin_id`),
  CONSTRAINT `users_chat_banned_by_admin_id_foreign` FOREIGN KEY (`chat_banned_by_admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_profile_banner_file_id_foreign` FOREIGN KEY (`profile_banner_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_profile_photo_file_id_foreign` FOREIGN KEY (`profile_photo_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `vision_pages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `publish_status` enum('draft','published','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `published_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `title` json DEFAULT NULL,
  `body` json DEFAULT NULL,
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `title_ne` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `title_ko` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`title`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  `body_en` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.en'),cast(_utf8mb4'null' as json)))) STORED NOT NULL,
  `body_ne` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ne'),cast(_utf8mb4'null' as json)))) STORED,
  `body_ko` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (json_unquote(nullif(json_extract(`body`,_utf8mb4'$.ko'),cast(_utf8mb4'null' as json)))) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vision_pages_slug_unique` (`slug`),
  KEY `vision_pages_created_by_foreign` (`created_by`),
  KEY `vision_pages_updated_by_foreign` (`updated_by`),
  KEY `vision_pages_publish_status_index` (`publish_status`),
  CONSTRAINT `vision_pages_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `vision_pages_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vision_pages` WRITE;
/*!40000 ALTER TABLE `vision_pages` DISABLE KEYS */;
/*!40000 ALTER TABLE `vision_pages` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

