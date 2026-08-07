-- Runs once at first MySQL container init (mounted at /docker-entrypoint-initdb.d/init.sql).
-- The MYSQL_DATABASE / MYSQL_USER / MYSQL_PASSWORD env vars create the central DB and
-- the application user automatically. This script grants the additional privileges
-- needed for stancl/tenancy to CREATE / DROP per-tenant databases at runtime.

-- Match common stancl/tenancy database name patterns. Adjust if your tenancy.php
-- uses a different prefix (config/tenancy.php → 'database' → 'prefix').
GRANT ALL PRIVILEGES ON `fewaoms\_%`.* TO 'fewaoms'@'%';
GRANT ALL PRIVILEGES ON `tenant\_%`.*  TO 'fewaoms'@'%';
GRANT ALL PRIVILEGES ON `tenant%`.*    TO 'fewaoms'@'%';

FLUSH PRIVILEGES;
