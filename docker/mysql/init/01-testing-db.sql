-- Separate database for the automated test suite (dev stack only).
CREATE DATABASE IF NOT EXISTS `testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `testing`.* TO 'laravel'@'%';
-- R6v: the test restore creates and drops its scratch database, <database>_restore_test (the demo's and the tests')
GRANT ALL PRIVILEGES ON `laravel_restore_test`.* TO 'laravel'@'%';
GRANT ALL PRIVILEGES ON `testing_restore_test`.* TO 'laravel'@'%';
FLUSH PRIVILEGES;
