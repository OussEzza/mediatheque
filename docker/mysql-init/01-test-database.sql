-- Let the application user create/drop the dedicated test database (never the production one).
CREATE DATABASE IF NOT EXISTS `mediatheque_test` CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON `mediatheque_test`.* TO 'mediatheque'@'%';
FLUSH PRIVILEGES;
