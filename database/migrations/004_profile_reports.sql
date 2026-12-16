-- After 002 and 003. Append to the enum so previous values retain their ordinal.
ALTER TABLE content_reports
    MODIFY COLUMN kind ENUM('post','space','newsletter','issue','comment','chat','message','user') NOT NULL;
