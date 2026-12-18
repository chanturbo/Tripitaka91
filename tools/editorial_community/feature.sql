-- Default OFF. In the same session set @enable_review=1 only after explicit release approval.
UPDATE review_settings SET enabled=IF(@enable_review <=> 1,1,0)
WHERE id=1 AND ready=1 AND schema_version=2;
SET @enable_review=NULL;
SELECT id,schema_version,ready,enabled FROM review_settings;
