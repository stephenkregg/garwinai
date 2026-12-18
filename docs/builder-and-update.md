# Builder site and the Update button

ONSLO runs as two copies on the same GoDaddy hosting account:

| Site | Folder on the server | Purpose |
| --- | --- | --- |
| **builder.onsloai.com** | its own folder, e.g. `~/builder.onsloai.com` | Where new work goes first, so you can try it. |
| **www.onsloai.com** | `~/public_html` | The live site members use. |

**Admin → Settings → Update Live Site** on the builder site (Super Admins only) copies the builder's code into the live site's folder.
No GitHub is involved (`app/Services/SitePublishService.php`).

## What Update does

- **Copies only code:** `.htaccess`, `app/`, `bin/`, `bootstrap.php`, `composer.*`, `database/`,
  `index.php`, `public/`, `resources/`, `vendor/`. Only files that differ are copied.
- **Never touches** the live `.env`, the live database (`var/`), member uploads (`public/uploads`),
  SSL files (`.well-known`) or logs. It deletes nothing on the live site.
- **Saves first:** every live file about to be replaced goes to `var/publish-backups/` on the
  builder site. The 5 newest versions are kept.
- **Roll back** puts back the last saved version and removes files that Update added (only if
  nobody changed them since).
- Super Admins only, Admin PIN required, and every press is recorded in the admin audit log.

If an Update adds database changes, open **Super Admin → System Overview** on www.onsloai.com
and press **Fix** on "database updates".

## One-time setup

1. **Create the subdomain:** in cPanel, go to **Domains → Create a New Domain** →
   `builder.onsloai.com`. Use a folder next to `public_html`, never inside it.
2. **Point DNS at it:** if your DNS is on Cloudflare, add an **A** record `builder` → the cPanel
   shared IP, then run **SSL/TLS Status → Run AutoSSL** in cPanel.
3. **Upload the site** (`onsloai-site.zip`) into the builder folder and extract it.
4. **Create the builder's `.env`** (copy `.env.example`). Use its own database so tests never touch
   live data. Then add the live folder:

   ```
   APP_URL=https://builder.onsloai.com
   DB_CONNECTION=sqlite
   DB_DATABASE=var/garwin.sqlite
   LIVE_SITE_PATH=/home/YOUR-CPANEL-USERNAME/public_html
   ```

   Your cPanel username is shown in cPanel's **General Information** panel. Only the builder site
   gets `LIVE_SITE_PATH`, so the Update button only appears there.
5. **Set up the builder's database once:** in cPanel → **Advanced → Terminal**, run:

   ```
   cd ~/builder.onsloai.com
   php bin/console migrate
   php bin/console admin:bootstrap
   ```

6. **Sign in** to builder.onsloai.com, set your **Admin PIN** (Admin → Settings → Security), then
   open **Admin → Settings → Update Live Site**. It lists the files that differ from the live site.

## Everyday flow

1. Put new code on builder.onsloai.com (upload a new zip into the builder folder).
2. Check it there.
3. Go to **Admin → Settings → Update Live Site** on the builder site (Super Admins only). www.onsloai.com changes right away.
4. If something looks wrong, press **Roll back** on the same tab.
