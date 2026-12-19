CREATE TABLE IF NOT EXISTS `%prefix%votemini_vote` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `type` VARCHAR(16) NOT NULL DEFAULT 'single',
  `max_select` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `deadline` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%prefix%votemini_option` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vote_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(255) NOT NULL DEFAULT '',
  `sort` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `votes` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_vote_id` (`vote_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%prefix%votemini_record` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vote_id` INT UNSIGNED NOT NULL,
  `voter_key` VARCHAR(80) NOT NULL DEFAULT '',
  `uid` INT UNSIGNED NOT NULL DEFAULT 0,
  `ip_hash` CHAR(64) NOT NULL DEFAULT '',
  `ua_hash` CHAR(64) NOT NULL DEFAULT '',
  `option_ids` TEXT NOT NULL,
  `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vote_voter` (`vote_id`, `voter_key`),
  KEY `idx_vote_id` (`vote_id`),
  KEY `idx_vote_fingerprint` (`vote_id`, `ip_hash`, `ua_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
