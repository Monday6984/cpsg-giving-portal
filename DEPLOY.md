# Automatic deployment

Every push to the `main` branch of this repository uploads the changed files to
give.publicsecgov.org through FTP (see `.github/workflows/deploy.yml`).

Never uploaded or overwritten: `private/config.php` (keys, bank details, admin login)
and `private/data/` (the gift database). Edit those on the server only.

## One-time setup

1. cPanel > **FTP Accounts** > create an account, e.g. `deploy@give.publicsecgov.org`,
   with **Directory** set to the subdomain's folder (the one holding index.html).
   Note the FTP server name shown under "Configure FTP Client" (usually
   `ftp.publicsecgov.org` or the server hostname).
2. GitHub repository > **Settings** > **Secrets and variables** > **Actions** >
   **New repository secret**, three times:
   - `FTP_SERVER`: the FTP server name
   - `FTP_USERNAME`: the full FTP username, e.g. `deploy@give.publicsecgov.org`
   - `FTP_PASSWORD`: its password
3. GitHub > **Actions** tab > "Deploy to give.publicsecgov.org" > **Run workflow**.
   The first run uploads everything; later runs upload only what changed.

If a run fails, open it in the Actions tab: the red step says why (wrong password,
FTP blocked, PHP syntax error). A failed run changes nothing on the live site.
