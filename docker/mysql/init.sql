-- One MySQL server for development, one database and one user per service (decision D7).
-- A service's user can only reach its own database. Passwords are for local development only.
CREATE DATABASE IF NOT EXISTS `convie`;        CREATE USER IF NOT EXISTS 'convie'@'%' IDENTIFIED BY 'convie';             GRANT ALL ON `convie`.* TO 'convie'@'%';
CREATE DATABASE IF NOT EXISTS `auth`;          CREATE USER IF NOT EXISTS 'auth'@'%' IDENTIFIED BY 'auth';                 GRANT ALL ON `auth`.* TO 'auth'@'%';
CREATE DATABASE IF NOT EXISTS `user`;          CREATE USER IF NOT EXISTS 'user'@'%' IDENTIFIED BY 'user';                 GRANT ALL ON `user`.* TO 'user'@'%';
CREATE DATABASE IF NOT EXISTS `product`;       CREATE USER IF NOT EXISTS 'product'@'%' IDENTIFIED BY 'product';           GRANT ALL ON `product`.* TO 'product'@'%';
CREATE DATABASE IF NOT EXISTS `vendor`;        CREATE USER IF NOT EXISTS 'vendor'@'%' IDENTIFIED BY 'vendor';             GRANT ALL ON `vendor`.* TO 'vendor'@'%';
CREATE DATABASE IF NOT EXISTS `cart`;          CREATE USER IF NOT EXISTS 'cart'@'%' IDENTIFIED BY 'cart';                 GRANT ALL ON `cart`.* TO 'cart'@'%';
CREATE DATABASE IF NOT EXISTS `order`;         CREATE USER IF NOT EXISTS 'order'@'%' IDENTIFIED BY 'order';               GRANT ALL ON `order`.* TO 'order'@'%';
CREATE DATABASE IF NOT EXISTS `payment`;       CREATE USER IF NOT EXISTS 'payment'@'%' IDENTIFIED BY 'payment';           GRANT ALL ON `payment`.* TO 'payment'@'%';
CREATE DATABASE IF NOT EXISTS `payout`;        CREATE USER IF NOT EXISTS 'payout'@'%' IDENTIFIED BY 'payout';             GRANT ALL ON `payout`.* TO 'payout'@'%';
CREATE DATABASE IF NOT EXISTS `notification`;  CREATE USER IF NOT EXISTS 'notification'@'%' IDENTIFIED BY 'notification'; GRANT ALL ON `notification`.* TO 'notification'@'%';
CREATE DATABASE IF NOT EXISTS `admin`;         CREATE USER IF NOT EXISTS 'admin'@'%' IDENTIFIED BY 'admin';               GRANT ALL ON `admin`.* TO 'admin'@'%';
CREATE DATABASE IF NOT EXISTS `review`;        CREATE USER IF NOT EXISTS 'review'@'%' IDENTIFIED BY 'review';             GRANT ALL ON `review`.* TO 'review'@'%';
FLUSH PRIVILEGES;
