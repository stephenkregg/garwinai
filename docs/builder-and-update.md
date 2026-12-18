# Builder site and the Update button

ONSLO runs as two copies of the same code on your GoDaddy hosting:

| Site | GitHub branch | Folder on the server | Purpose |
| --- | --- | --- | --- |
| **builder.onsloai.com** | `builder` | `BUILDER_DEPLOY_DIR` (e.g. `builder.onsloai.com/`) | Where new work lands first, so you can try it out. |
| **www.onsloai.com** | `main` | `DEPLOY_DIR` (default `public_html/`) | The live site members use. |

Every push to either branch runs `.github/workflows/deploy.yml`, which uploads that branch to its folder.

## What Settings → Update does

Super Admins see an **Update the live site** card at the top of Settings. It lists the changes on
builder that are not live yet. Pressing **Update** (and entering your Admin PIN):

1. **Merges** `builder` into `main` with a normal merge commit. Nothing is force-pushed.
2. **Mirrors** `builder` to that same commit (a fast-forward), so both branches are identical.
3. The push to `main` deploys **www.onsloai.com**, and the push to `builder` redeploys
   **builder.onsloai.com**. Within a few minutes both sites run the same version.

If the two branches conflict, nothing is published and no branch changes. Merge `main` into
`builder` on GitHub to fix the conflict, then press Update again. Every press is recorded in the
admin audit log.

## One-time setup

1. **Create the subdomain in cPanel:** Domains → Create a New Domain → `builder.onsloai.com`.
   Note its document root (for example `builder.onsloai.com/`). It must be a different folder
   from the live site; the deploy refuses to upload builder into the live folder.
2. **Give the builder site its own `.env`** in that folder: copy the live `.env`, then change
   `APP_URL` to `https://builder.onsloai.com`. We strongly recommend a **separate database**
   (`DB_DATABASE`, or a different SQLite path). With a shared database, database updates made on
   builder would hit live data before the code is published.
3. **Tell the deploy where builder goes:** GitHub → repository Settings → Secrets and variables →
   Actions → **Variables** → New variable `BUILDER_DEPLOY_DIR` = the folder from step 1. Until this
   is set, pushes to `builder` are skipped and nothing is uploaded.
4. **Create a GitHub token for the button:** github.com → Settings → Developer settings →
   Fine-grained tokens. Give it access to **only** the `onsloai` repository, with
   **Contents: Read and write** and **Actions: Read and write**. Add it as `GITHUB_DEPLOY_TOKEN`
   to the `.env` of **both** sites in cPanel File Manager. (The existing Admin → Update button
   uses the same token.)
5. **Set your Admin PIN** on Admin → Terminal if you have not already done so.

## Everyday flow

1. Work is merged into `builder` (for example by merging a pull request whose base is `builder`).
2. Check it on builder.onsloai.com.
3. Go to Settings → **Update**. www.onsloai.com is updated and both sites match.

Hotfixes pushed straight to `main` are picked up too: the next Update brings `builder` level
with the live site.
