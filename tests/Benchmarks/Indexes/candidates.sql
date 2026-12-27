-- Exploratory additions excluded from the standard plan.
ALTER TABLE user_passkeys ADD INDEX pair_passkeys_recent (user_id,revoked_at,created_at);
ALTER TABLE log_events ADD INDEX pair_logs_recent (event_name,created_at);
