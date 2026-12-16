# Install a new instance

This guide starts with an empty database. If you have members or posts already, follow [Updating a running instance](maintenance.md).

Choose the address first. Rede Livre uses the hostname as the instance identifier on member and post records. A subdomain such as `forum.example.org` works. Installing under `example.org/forum` does not.

## 1. Prepare the host

- Use the same PHP version for the terminal and the web server, 8.2 or newer. Enable PDO MySQL, mbstring, OpenSSL, Fileinfo, GD, Intl, DOM and XML.
- Create an empty database on MySQL 8 or MariaDB 10.11 or 11.4. Use InnoDB and `utf8mb4`. Give a dedicated database user access to this database, including permission to create tables and foreign keys.
- Set up DNS and HTTPS. Keep the site private until you have checked access and backups. On shared hosting, confirm the provider can [point a domain at the public directory](hosting.md).

If you manage MySQL yourself, run the following in an administrative database session. Replace the password locally. On a hosting panel, use its database wizard and keep the full names it assigns, including any account prefix.

```sql
CREATE DATABASE community CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'community_app'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_PASSWORD';
GRANT ALL PRIVILEGES ON community.* TO 'community_app'@'127.0.0.1';
```

These examples use TCP on `127.0.0.1`. When the provider specifies another host or a local socket, use its connection details for both the account and the installer.

## 2. Prepare the files

Extract the web ZIP or check out the source in a private directory. The examples below use `/srv/redelivre/current`. Run commands from the directory containing `composer.json`.

For a source checkout, install the versions in [composer.lock](../composer.lock) with Composer 2. The web ZIP includes these dependencies.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
```

Check the command-line environment. This step runs without database credentials and leaves the instance untouched.

```sh
php scripts/instance.php hosting
```

## 3. Create the site

Run setup as the account that will own the site. On shared hosting this is usually your hosting account.

```sh
bash scripts/setup.sh
```

Enter the full HTTPS origin, site name, database details and first administrator. The username accepts 3–30 lowercase letters, digits or underscores. Use a valid email address and a unique password of 12–72 bytes.

Setup creates `config/app.php`, independent random secrets, storage directories, tables and one administrator. It also checks the installed schema. Leave `config/app.example.php` in place. The generated configuration reads its defaults from that file.

### Running without Bash

The PHP command accepts the following environment variables. Supply the two passwords through your host’s protected job environment. Clear them when the job ends. No `.env` file is read.

| Variable | Example or default |
| --- | --- |
| `REDE_URL` | `https://forum.example.org` |
| `REDE_NAME` | Defaults to Rede Livre |
| `REDE_DB_HOST` and `REDE_DB_PORT` | `127.0.0.1` and `3306` |
| `REDE_DB_NAME` and `REDE_DB_USER` | `community` and `community_app` |
| `REDE_DB_PASSWORD` | Password for the database account |
| `REDE_ADMIN` and `REDE_ADMIN_EMAIL` | `founder` and `admin@example.org` |
| `REDE_ADMIN_PASSWORD` | Password for the first administrator |

```sh
php scripts/instance.php install
```

Use one installation method. If setup stops after creating the file or some tables, inspect the error and the database before retrying. Database changes can commit individually. Keep the configuration and run the check in step 5 to find missing columns.

## 4. Set the document root

Serve **only** `/srv/redelivre/current/public`. Keep `config/`, `storage/`, `vendor/` and the rest of the checkout private. The installer writes `config/app.php` with owner-only permissions on Unix. If PHP runs as a separate user, grant that user read access through a dedicated group. Grant write access only to the runtime paths in [Operations](operations.md). Keep directory browsing and execution of uploaded scripts disabled.

**Apache** needs rewrite support and permission to use [public/.htaccess](../public/.htaccess). Include dotfiles when uploading or extracting the release. Set the domain’s document root to `public/` in the hosting panel.

**Nginx** can use the following inside an HTTPS server block. Replace the path and PHP-FPM socket with local values.

```nginx
root /srv/redelivre/current/public;
index index.php;
client_max_body_size 32m;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
    fastcgi_param HTTPS on;
    fastcgi_param HTTP_AUTHORIZATION $http_authorization;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
location ~* \.php { return 404; }
location ~ /\. { deny all; }
```

## 5. Verify the installation

```sh
php scripts/instance.php check
```

Open `/`, `/spaces`, `/newsletters` and `/credits`. Sign in, open **Administration → Health** and follow [Your first hour](first-hour.md). Check the web PHP settings separately if the browser reports a different upload limit.

| Symptom | First place to check |
| --- | --- |
| The homepage opens but `/spaces` returns 404 | Rewrite rules and the domain’s document root |
| PHP reports a missing driver | Compare `php -m` with the web server’s PHP extensions |
| The database connection fails | Host, port, account prefix and database grants |
| The site cannot read its configuration | File owner, PHP service account and parent directory permissions |
| Changes to settings seem to disappear | Edit `config/app.php` and reload long-running workers |

## Windows preview

For local development, the source checkout includes a separate preview with fictional members. Install Composer dependencies first. With PHP, MySQL 8 server and client tools on PATH, run from PowerShell.

```powershell
.\scripts\preview\start.ps1
```

Visit [localhost](http://localhost:8000). The preview reuses its database under `%LOCALAPPDATA%\RedeLivrePreview` and uses ports 3308, 8000 and 8001. Keep this data private. Use a separate checkout for the preview because public test uploads go into its `public/uploads/` directory.
