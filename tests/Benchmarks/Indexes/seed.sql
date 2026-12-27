-- Synthetic values only. Keep both data sets identical down to the timestamps.
SET timestamp=1798351200;
CREATE TEMPORARY TABLE nums (n INT PRIMARY KEY);
INSERT INTO nums WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<1000)
SELECT a.n+(b.n-1)*1000 FROM seq a CROSS JOIN seq b WHERE b.n<=100;
INSERT INTO users (id,group_id,locale_id,username,hash,name,surname,email,enabled)
SELECT n,1+MOD(n,100),1,CONCAT('user',n),'fixture','Test','Name',CONCAT('u',n,'@example.test'),1 FROM nums WHERE n<=10000;
INSERT INTO api_tokens (id,user_id,access_token_hash,refresh_token_hash,device_hash,access_expires_at,refresh_expires_at,created_at,updated_at,revoked_at)
SELECT n,1+MOD(n-1,10000),SHA2(CONCAT('a',n),256),SHA2(CONCAT('r',n),256),SHA2(CONCAT('d',n),256),NOW()+INTERVAL 1 DAY,NOW()+INTERVAL 1 MONTH,NOW(),NOW(),IF(n>80000,NOW(),NULL) FROM nums;
INSERT INTO oauth2_clients (id,enabled) SELECT CONCAT('app',n),1 FROM nums WHERE n<=100;
INSERT INTO oauth2_tokens (id,client_id,token,created_at,updated_at)
SELECT n,CONCAT('app',1+MOD(n-1,100)),REPEAT(SHA2(CONCAT('t',n),256),8),NOW()-INTERVAL n SECOND,NOW()-INTERVAL n SECOND FROM nums WHERE n<=20000;
INSERT INTO sessions (id,user_id,start_time) SELECT CONCAT('sid',n),n,IF(n<=100,NOW()-INTERVAL 2 DAY,NOW()) FROM nums WHERE n<=10000;
INSERT INTO acl (rule_id,group_id,is_default) SELECT 1+MOD(n-1,200),1+FLOOR((n-1)/200),MOD(n,200)=0 FROM nums WHERE n<=20000;
INSERT INTO user_passkeys (id,user_id,credential_id,public_key,created_at,updated_at,revoked_at)
SELECT n,1+MOD(n-1,10000),CONCAT('credential',n),'fixture',NOW()-INTERVAL n SECOND,NOW(),IF(n>30000,NOW(),NULL) FROM nums WHERE n<=40000;
INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at)
SELECT n,CONCAT('event',MOD(n,50)),1+MOD(n,10000),'/test','example','',NOW()-INTERVAL n SECOND FROM nums WHERE n<=20000;
INSERT INTO user_remembers SELECT 1+MOD(n-1,10000),SHA2(CONCAT('remember',n),256),NOW() FROM nums WHERE n<=20000;
DROP TEMPORARY TABLE nums;
