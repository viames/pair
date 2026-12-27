-- Extend schema.sql with two application tables and reproducible skew. No external data.
SET time_zone = '+00:00';
SET timestamp = 1798351200;
CREATE TEMPORARY TABLE nums (n INT PRIMARY KEY);
INSERT INTO nums WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<1000)
SELECT a.n+(b.n-1)*1000 FROM seq a CROSS JOIN seq b WHERE b.n<=120;

CREATE TABLE buyers (
	id INT UNSIGNED PRIMARY KEY,
	name VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE orders (
	id INT UNSIGNED PRIMARY KEY,
	tenant_id INT UNSIGNED NOT NULL,
	status TINYINT UNSIGNED NOT NULL,
	created_at DATETIME NOT NULL,
	cents INT UNSIGNED NOT NULL,
	note VARCHAR(160) NOT NULL,
	INDEX timeline (tenant_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE payments (
	id INT UNSIGNED PRIMARY KEY,
	buyer_id INT UNSIGNED NOT NULL,
	state TINYINT UNSIGNED NOT NULL,
	cents INT UNSIGNED NOT NULL,
	note VARCHAR(160) NOT NULL,
	INDEX buyer (buyer_id),
	FOREIGN KEY (buyer_id) REFERENCES buyers(id)
) ENGINE=InnoDB;

INSERT INTO buyers SELECT n, CONCAT('Buyer ',n) FROM nums WHERE n<=20001;
-- One tenant has 40% of orders. Independent cycles give common and rare statuses in each tenant.
INSERT INTO orders
SELECT n, IF(MOD(n,5)<2,1,2+MOD(FLOOR(n/5),100)),
	CASE WHEN MOD(n,47)=0 THEN 3 WHEN MOD(n,7)<2 THEN 2 ELSE 1 END,
	TIMESTAMPADD(MINUTE,n,'2026-01-01'),MOD(n*997,200003),REPEAT('o',72) FROM nums;
-- The largest account has 6,000 payments. The others have five or six each.
INSERT INTO payments
SELECT n,IF(MOD(n,20)=0,1,2+MOD(n-FLOOR(n/20)-1,20000)),
	IF(MOD(n,7)=0,2,1),MOD(n*997,200003),REPEAT('p',72) FROM nums;

INSERT INTO users (id,group_id,locale_id,username,hash,name,surname,email,enabled)
SELECT n,1+MOD(n,100),1,CONCAT('user',n),'fixture','Test','Name',CONCAT('u',n,'@example.test'),1
FROM nums WHERE n<=10000;
INSERT INTO api_tokens (id,user_id,access_token_hash,refresh_token_hash,access_expires_at,refresh_expires_at,created_at,updated_at,revoked_at)
SELECT n,1+MOD(n-1,10000),SHA2(CONCAT('a',n),256),SHA2(CONCAT('r',n),256),NOW()+INTERVAL 1 DAY,
	NOW()+INTERVAL 1 MONTH,NOW(),NOW(),IF(n>16000,NOW(),NULL) FROM nums WHERE n<=20000;
INSERT INTO user_passkeys (id,user_id,credential_id,public_key,created_at,updated_at,revoked_at)
SELECT n,1+MOD(n-1,10000),CONCAT('credential',n),REPEAT('k',80),NOW()-INTERVAL n SECOND,
	NOW(),IF(n>30000,NOW(),NULL) FROM nums WHERE n<=40000;
INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at)
SELECT n,IF(MOD(n,10)<7,'request',CONCAT('event',MOD(FLOOR(n/10),100))),
	1+MOD(n,10000),'/orders',REPEAT('x',96),'',NOW()-INTERVAL n SECOND FROM nums WHERE n<=60000;
DROP TEMPORARY TABLE nums;
