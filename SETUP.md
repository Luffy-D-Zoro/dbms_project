# Local setup

## Software and extensions

Install PHP **8.2 or later** with CLI support, and the MariaDB server and command-line client. Start MariaDB before creating the databases. PHP needs `mysqli`, `mysqlnd`, `curl` and `session`.

```sh
php -v
php -m
mariadb --version
```

## Create the databases and import the schema

Run from the repository root. Connect as a MariaDB administrator with `mariadb -u root -p`. If your MariaDB administrator uses socket authentication, use `sudo mariadb` in place of `mariadb -u root -p` throughout this guide.

Replace the example password below with your own local password. Create the demo database and grant access to it only if you plan to use the offline demo.

```sql
CREATE DATABASE oss_phase1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE oss_phase1_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'oss_app'@'localhost' IDENTIFIED BY 'replace-with-your-local-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON oss_phase1.* TO 'oss_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON oss_phase1_demo.* TO 'oss_app'@'localhost';
EXIT;
```

Import the baseline into the new database. For offline testing, import the baseline and then load the sample data once into the separate demo database.

```sh
mariadb -u root -p oss_phase1 < database/schema.sql

# Optional offline demo
mariadb -u root -p oss_phase1_demo < database/schema.sql
mariadb -u root -p oss_phase1_demo < database/seed.sql
```

## Local configuration

```sh
cp -n config/config.example.php config/.env.php
chmod 600 config/.env.php
```

Set `db_name` to `oss_phase1`, `db_user` to `oss_app`, and `db_password` to the local password you chose. Set `db_host`, `db_port` or `db_socket` if your MariaDB uses a different connection. Keep local credentials in the ignored `config/.env.php` file.

## Start the PHP server

Run either command and open <http://127.0.0.1:8000>.

```sh
# Local development database
php -S 127.0.0.1:8000 -t public

# Offline demo database
OSS_DB_NAME=oss_phase1_demo OSS_DEMO_ENABLED=1 php -S 127.0.0.1:8000 -t public
```

## Optional GitHub OAuth

1. Create a GitHub OAuth App. Use homepage `http://127.0.0.1:8000` and callback `http://127.0.0.1:8000/auth/github_callback.php`. [GitHub OAuth app registration](https://docs.github.com/en/apps/oauth-apps/building-oauth-apps/creating-an-oauth-app)
2. Set `github_client_id`, `github_client_secret` and `github_callback_url` in `config/.env.php`. Use the same host and port in the browser.
3. Start the local development database variant. Register or log in, then open **My account → Connect GitHub Account**. For GitHub organization-owner checks, choose **Connect with organization read access**.

## Demo accounts

These fictional accounts are available after loading the demo seed and starting the demo variant. All three use the sample password `CollegeDemo2026!`.

| Role | Email |
| --- | --- |
| Maintainer | `maintainer@example.test` |
| Contributor | `contributor@example.test` |
| Second contributor | `editor@example.test` |

## Module directories

| Module | Directory |
| --- | --- |
| Users and authentication | `public/modules/users/`, `public/auth/` |
| Organizations and teams | `public/modules/organizations/` |
| Projects and repositories | `public/modules/projects/`, `public/modules/repositories/` |
| Assignments and contributions | `public/modules/assignments/`, `public/modules/contributions/` |
| Branches and reviews | `public/modules/reviews/` |
| Discussions and activity | `public/modules/discussions/` |

Shared PHP functions live in `config/`, `includes/` and `services/`. SQL files live in `database/`.

## Apply database migrations

A new import of `database/schema.sql` already includes the latest schema. For an existing database, back it up and apply the pending files once, in order, using a MariaDB administrator. If you already applied 001 and 002, run only 003. Substitute the intended database name if it differs.

```sh
mariadb -u root -p oss_phase1 < database/migrations/001_assignment_pull_request.sql
mariadb -u root -p oss_phase1 < database/migrations/002_github_history.sql
mariadb -u root -p oss_phase1 < database/migrations/003_github_issue_assignees.sql
```

The migrations preserve existing rows. After 003, manually sync each live repository to load GitHub assignees. Imported issues await an assignee snapshot before they can be claimed. For the complete offline presentation dataset, use a new demo database and load the current schema and seed.
