-- Pair starter table shapes. Omit foreign keys to isolate index costs from parent writes.
CREATE TABLE `users` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`group_id` int unsigned NOT NULL,
	`locale_id` smallint unsigned NOT NULL,
	`username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`hash` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`surname` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
	`super` tinyint(1) NOT NULL DEFAULT '0',
	`enabled` int unsigned NOT NULL,
	`last_login` datetime DEFAULT NULL,
	`faults` int unsigned NOT NULL DEFAULT '0',
	`pw_reset` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `username` (`username`),
	UNIQUE KEY `pw_reset` (`pw_reset`),
	KEY `group_id` (`group_id`),
	KEY `super` (`super`),
	KEY `locale_id` (`locale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `api_tokens` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`user_id` int unsigned NOT NULL,
	`access_token_hash` char(64) NOT NULL,
	`refresh_token_hash` char(64) DEFAULT NULL,
	`access_expires_at` datetime NOT NULL,
	`refresh_expires_at` datetime DEFAULT NULL,
	`device_hash` varchar(64) DEFAULT NULL,
	`password_version_hash` char(64) DEFAULT NULL,
	`device_name` varchar(120) DEFAULT NULL,
	`ip_address` varchar(45) DEFAULT NULL,
	`user_agent` varchar(255) DEFAULT NULL,
	`last_used_at` datetime DEFAULT NULL,
	`revoked_at` datetime DEFAULT NULL,
	`created_at` datetime NOT NULL,
	`updated_at` datetime NOT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `api_tokens_access_token_hash_unique` (`access_token_hash`),
	UNIQUE KEY `api_tokens_refresh_token_hash_unique` (`refresh_token_hash`),
	KEY `api_tokens_user_id_idx` (`user_id`),
	KEY `api_tokens_access_lookup_idx` (`access_token_hash`,`access_expires_at`,`revoked_at`),
	KEY `api_tokens_refresh_lookup_idx` (`refresh_token_hash`,`refresh_expires_at`,`revoked_at`),
	KEY `api_tokens_user_device_idx` (`user_id`,`device_hash`,`revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oauth2_clients` (
	`id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`secret` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`enabled` tinyint unsigned NOT NULL DEFAULT '1',
	`created_at` timestamp NULL DEFAULT NULL,
	`updated_at` timestamp NULL DEFAULT NULL,
	PRIMARY KEY (`id`),
	KEY `enabled` (`enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oauth2_tokens` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`client_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`token` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
	`created_at` timestamp NOT NULL,
	`updated_at` timestamp NOT NULL,
	PRIMARY KEY (`id`),
	KEY `client_id` (`client_id`),
	FULLTEXT KEY `token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sessions` (
	`id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`user_id` int unsigned DEFAULT NULL,
	`start_time` datetime NOT NULL,
	`timezone_offset` decimal(2,1) DEFAULT NULL,
	`timezone_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
	`former_user_id` int unsigned DEFAULT NULL,
	PRIMARY KEY (`id`),
	KEY `user_id` (`user_id`,`start_time`)
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acl` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`rule_id` int unsigned NOT NULL,
	`group_id` int unsigned DEFAULT NULL,
	`is_default` tinyint unsigned NOT NULL DEFAULT '0',
	PRIMARY KEY (`id`),
	UNIQUE KEY `rule_id` (`rule_id`,`group_id`),
	KEY `group_id` (`group_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_passkeys` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`user_id` int unsigned NOT NULL,
	`credential_id` varchar(255) NOT NULL,
	`public_key` text NOT NULL,
	`sign_count` int unsigned NOT NULL DEFAULT 0,
	`label` varchar(120) DEFAULT NULL,
	`transports` varchar(255) DEFAULT NULL,
	`last_used_at` datetime DEFAULT NULL,
	`revoked_at` datetime DEFAULT NULL,
	`created_at` datetime NOT NULL,
	`updated_at` datetime NOT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `user_passkeys_credential_id_unique` (`credential_id`),
	KEY `user_passkeys_user_id_idx` (`user_id`),
	KEY `user_passkeys_active_user_idx` (`user_id`, `revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `log_events` (
	`id` int unsigned NOT NULL AUTO_INCREMENT,
	`level` int unsigned DEFAULT '8',
	`event_name` varchar(128) DEFAULT NULL,
	`user_id` int unsigned DEFAULT NULL,
	`path` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
	`request_method` varchar(16) DEFAULT NULL,
	`request_data` json DEFAULT NULL,
	`description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
	`referer` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
	`client_ip` varchar(45) DEFAULT NULL,
	`user_agent` varchar(512) DEFAULT NULL,
	`context_data` json DEFAULT NULL,
	`server_data` json DEFAULT NULL,
	`app_version` varchar(64) DEFAULT NULL,
	`environment` varchar(64) DEFAULT NULL,
	`correlation_id` varchar(128) DEFAULT NULL,
	`trace_id` char(32) DEFAULT NULL,
	`fingerprint` char(64) DEFAULT NULL,
	`exception_class` varchar(255) DEFAULT NULL,
	`exception_file` varchar(512) DEFAULT NULL,
	`exception_line` int unsigned DEFAULT NULL,
	`exception_trace` mediumtext DEFAULT NULL,
	`created_at` timestamp NOT NULL,
	PRIMARY KEY (`id`),
	KEY `idx_log_events_event_name` (`event_name`),
	KEY `user_id` (`user_id`),
	KEY `created_at` (`created_at`),
	KEY `idx_log_events_app_version` (`app_version`),
	KEY `idx_log_events_environment` (`environment`),
	KEY `idx_log_events_correlation_id` (`correlation_id`),
	KEY `idx_log_events_trace_id` (`trace_id`),
	KEY `idx_log_events_fingerprint` (`fingerprint`),
	KEY `idx_log_events_exception_class` (`exception_class`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_remembers` (
	`user_id` int unsigned NOT NULL,
	`remember_me` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
	`created_at` timestamp NOT NULL,
	PRIMARY KEY (`user_id`,`remember_me`),
	KEY `remember_me` (`remember_me`),
	KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
