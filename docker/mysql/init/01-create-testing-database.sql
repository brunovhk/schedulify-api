-- Dedicated database for running the test suite against MySQL, so tests never
-- touch development data. Executed only when the MySQL volume is first created.
CREATE DATABASE IF NOT EXISTS `schedulify_testing`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON `schedulify_testing`.* TO 'schedulify'@'%';
