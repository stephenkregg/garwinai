# GoDaddy cPanel deployment

This guide prepares Garwin AI for a GoDaddy Linux cPanel hosting account.
It does not deploy or configure the application for you.

## 1. Confirm the hosting plan

Before uploading the repository, confirm that the plan provides:

- Linux cPanel hosting, SSH or Terminal access, and SFTP
- PHP 8.2 or newer
- MySQL or MariaDB
- outbound HTTPS/cURL
- the `pdo_mysql`, `curl`, `mbstring`, `openssl`, `session`, and `simplexml`
  PHP extensions
- permission to set the domain's document root to `public/`

A GoDaddy Managed WordPress-only plan is not a suitable host for this PHP
application. Hosting tiers and available features can differ, so verify the
selected plan before purchasing or moving DNS.

## 2. Prepare the server-side layout

Use cPanel **File Manager** or SFTP to upload the repository outside the
document root, for example:

```text
/home/<cpanel-user>/garwinai/
`-- public/       <-- set the domain document root here
```

Do not set the domain document root to `/home/<cpanel-user>/garwinai/`,
because that would expose source files, `.env`, vendor dependencies, and
repository metadata.

Set the domain or subdomain document root through cPanel **Domains**. The
document root must end in `/garwinai/public`.

Apache must load `mod_rewrite` and permit `.htaccess` overrides. The included
`public/.htaccess` is required for application routes.

## 3. Create the production database

In cPanel, open **MySQL Database Wizard** and create:

- a dedicated database
- a dedicated database user
- a unique strong password
- all privileges on that database

Use the full database and username displayed by cPanel. GoDaddy commonly
prefixes names with the cPanel account name. The default database host is
usually `localhost`; use the host shown in cPanel if it differs.

Create the project-root `.env` file, copy settings from `.env.example`, and set:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://www.garwinai.com
SESSION_SECURE_COOKIE=true
APP_KEY=

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<full-cpanel-database-name>
DB_USERNAME=<full-cpanel-database-user>
DB_PASSWORD=<database-password>
```

Keep `.env` outside `public/` and never upload real credentials to Git.
Generate `APP_KEY` with the server Terminal after dependencies are installed:

```sh
cd ~/garwinai
php bin/console key:generate
```

Save the generated key in `.env`. Do not change it after encrypted integration
credentials have been saved.

## 4. Upload the repository

The preferred method is cPanel **Git Version Control** or an existing SSH
Git remote:

```sh
cd ~
git clone https://github.com/stephenkregg/garwinai.git garwinai
cd garwinai
```

Do not clone directly into `public_html` when cPanel allows the application
root to live outside the document root.

If cPanel does not provide SSH/Terminal access, upload a complete local export
with SFTP instead. The upload must include `vendor/`, after running Composer
locally, or dependencies must be installed by another supported terminal.

After installation, build assets locally or on the server:

```sh
npm ci
npm run build
composer install --no-dev --optimize-autoloader
```

GoDaddy cPanel and PHP versions are not guaranteed to expose Node.js or
Composer globally. Do not select an account solely for this application unless
the plan can run PHP 8.2+; build assets locally and upload `public/assets/`
when Node.js is unavailable.

## 5. Run migrations and bootstrap the administrator

Use cPanel Terminal or SSH:

```sh
cd ~/garwinai
php bin/console migrate
```

Set a strong temporary administrator password and email in the project-root
`.env`:

```dotenv
GARWIN_ADMIN_EMAIL=support@garwinai.com
GARWIN_ADMIN_PASSWORD=<strong-temporary-password>
```

Then run:

```sh
php bin/console admin:bootstrap
```

Remove `GARWIN_ADMIN_PASSWORD` from `.env` immediately after bootstrapping.
Do not leave an administrator bootstrap password in production storage.

## 6. Configure storage

The default production setup can store private files in
`var/private-storage`, but cPanel's private application directory is outside
the document root and must remain outside `public/`.

For a database-backed file store, set:

```dotenv
APP_STORAGE_DRIVER=database
```

For cPanel Web Disk or WebDAV hosting, use a dedicated restricted WebDAV
account rather than the main cPanel password. Configure it through the
project-root `.env`:

```dotenv
APP_STORAGE_DRIVER=webdav
APP_STORAGE_WEBDAV_URL=https://<webdav-host>:2078/
APP_STORAGE_WEBDAV_USERNAME=<dedicated-webdav-user>
APP_STORAGE_WEBDAV_PASSWORD=<dedicated-webdav-password>
APP_STORAGE_WEBDAV_ROOT=
```

Use the exact WebDAV endpoint and directory shown by GoDaddy cPanel. Do not
expose the storage directory through the web root.

## 7. Enable SSL and DNS

- In cPanel SSL/TLS or GoDaddy's SSL control, install and verify the domain
  certificate.
- Configure DNS only after the hosting and SSL setup is verified.
- Open `https://www.garwinai.com` and verify that assets, routing, cookies,
  database migrations, and the login page work.
- If a redirect is required, prefer an HTTPS redirect in cPanel or `.htaccess`
  rather than application-only redirects.

## 8. Security verification

Before launch:

1. Confirm `.env`, `.git/`, `app/`, `vendor/`, `composer.json`, and
   `composer.lock` are not accessible over HTTPS.
2. Confirm MySQL credentials and the application key are not in Git.
3. Confirm `APP_ENV=production`, `APP_DEBUG=false`, and secure session cookies
   are enabled.
4. Confirm the launch checklist reports PHP, MySQL, migrations, the `public/`
   web root, storage, HTTPS, secure cookies, and disabled debug as ready.
5. Test registration, login/logout, file upload/download/delete, backups, and
   restore procedures.

Do not expose public setup endpoints or leave temporary passwords deployed.
