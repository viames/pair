-- Opt-in Pair 5 template for the original starter schema. Prefer db:indexes --sql for the installed schema.
-- Verify both full unique token hashes and all index definitions before use. Save the reverse statements.
ALTER TABLE `acl` ADD INDEX `pair_acl_default` (group_id,is_default,rule_id) USING BTREE;
ALTER TABLE `api_tokens` DROP INDEX `api_tokens_access_lookup_idx`, DROP INDEX `api_tokens_refresh_lookup_idx`;
ALTER TABLE `oauth2_tokens` ADD INDEX `pair_oauth_token` (token(32)) USING BTREE, ADD INDEX `pair_oauth_client_time` (client_id,updated_at) USING BTREE;
ALTER TABLE `sessions` ADD INDEX `pair_sessions_user` (user_id) USING BTREE, ADD INDEX `pair_sessions_start` (start_time) USING BTREE;
ALTER TABLE `users` ADD INDEX `pair_users_email` (email) USING BTREE;
-- Undo ALTER TABLE `users` DROP INDEX `pair_users_email`;
-- Undo ALTER TABLE `sessions` DROP INDEX `pair_sessions_user`, DROP INDEX `pair_sessions_start`;
-- Undo ALTER TABLE `oauth2_tokens` DROP INDEX `pair_oauth_token`, DROP INDEX `pair_oauth_client_time`;
-- Undo ALTER TABLE `api_tokens` ADD INDEX `api_tokens_access_lookup_idx` (access_token_hash,access_expires_at,revoked_at) USING BTREE, ADD INDEX `api_tokens_refresh_lookup_idx` (refresh_token_hash,refresh_expires_at,revoked_at) USING BTREE;
-- Undo ALTER TABLE `acl` DROP INDEX `pair_acl_default`;
