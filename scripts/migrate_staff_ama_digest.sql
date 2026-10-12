-- Migration: weekly staff AMA expiring-soon digest
-- Idempotent: safe to run multiple times.

CREATE TABLE IF NOT EXISTS `staff_ama_digest_deliveries` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `week` varchar(8) NOT NULL COMMENT 'ISO week YYYY-Www',
  `window_days` smallint unsigned NOT NULL DEFAULT 60,
  `recipients` text NOT NULL,
  `status` enum('claimed','sending','sent','failed') NOT NULL DEFAULT 'claimed',
  `error_message` text DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_ama_digest_week` (`week`),
  KEY `idx_staff_ama_digest_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `system_config` (`config_key`, `config_value`) VALUES
  ('staff_ama_digest_enabled', '0'),
  ('staff_ama_digest_weekday', '1'),
  ('staff_ama_digest_window', '60'),
  ('staff_ama_digest_recipients', '');
