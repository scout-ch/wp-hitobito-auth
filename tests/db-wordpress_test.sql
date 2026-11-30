-- Creates the database the PHPUnit test suite runs against (see
-- tests/phpunit/wp-tests-config.php, WORDPRESS_TEST_DB_NAME).
--
-- Runs once, automatically, the first time the `db` container initializes an
-- empty data volume (MariaDB's own /docker-entrypoint-initdb.d/*.sql
-- convention). It will NOT run again against an already-initialized volume -
-- for an existing dev environment, create the database by hand instead:
--   docker compose exec db mariadb -uroot -ppassword -e "CREATE DATABASE IF NOT EXISTS wordpress_test; GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"
--
-- WP_UnitTestCase creates its own tables on first run; this only needs to
-- provide the (empty) database and grant the app's user access to it.

CREATE DATABASE IF NOT EXISTS wordpress_test;
GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wordpress'@'%';
FLUSH PRIVILEGES;
