# Deploying Biponon to shared cPanel hosting

How the app gets from GitHub to `https://saas-backend.mypersonalwork.com`.

## How it works

```
push to main ──► GitHub Action: tests, composer --no-dev, npm run build
                       │
                       ▼
                 `production` branch (code + vendor/ + public/build, ready to run)
                       │
                       ▼
same GitHub Action, over SSH: auto-deploy.sh on the server
   git fast-forward to production, php artisan migrate --force, php artisan optimize
                       │
                       ▼
                 check https://saas-backend.mypersonalwork.com/up
```

- The server never builds anything: it has PHP but no composer or npm.
- `main` stays clean; only the `production` branch carries `vendor/` and `public/build`.
- Every green build deploys itself, migrations included (step 10). Pause that when a risky
  migration is coming and deploy by hand instead.
- By hand still works: cPanel Git Version Control "Update from Remote" → "Deploy HEAD Commit"
  runs `.cpanel.yml`, which has the same two artisan commands.
- Server-only files never touch git: `backend/.env`, `storage/` contents (logs, sessions, backups).

| Piece | File |
|---|---|
| Build + publish + deploy | `.github/workflows/production-build.yml` |
| Ignore rules on `production` | `.github/deploy/production.gitignore` |
| Deploy steps (automatic, over SSH) | `.github/deploy/auto-deploy.sh` |
| Deploy steps (cPanel button) | `.cpanel.yml` |
| Production settings template | `backend/.env.production.example` |
| Queue + backup schedule | `backend/routes/console.php` |

**Folders on the server**

```
/home/myperson/biponon/                  ← the git clone (production branch), NOT web-reachable
/home/myperson/biponon/backend/public/   ← the only public folder
/home/myperson/public_html/saas-backend/public
        → symbolic link to /home/myperson/biponon/backend/public  (the subdomain's document root)
```

The app lives outside `public_html` because the main domain serves all of `public_html`; inside it,
`.env` could be downloaded through `mypersonalwork.com/...`.

---

## One-time setup

### 1. GitHub

1. Revoke any personal access token stored in your local git remote URL, and reset the URL:
   `git remote set-url origin https://github.com/akmsadi/biponon-saas.git`
2. Push `main`. Open the repo's **Actions** tab and wait for **Production build** to go green.
   It creates the `production` branch.
   - If it fails at "Publish to the production branch" with a permission error: repo **Settings →
     Actions → General → Workflow permissions → Read and write permissions**, then re-run.

### 2. Check the server (cPanel → Terminal)

```bash
php -v                 # must be 8.3 or newer. PHP 8.4.27 (cli) (built: Oct 24 2026 00:00:00) (NTS)
which php              # note the full path, used for the cron job, /usr/local/bin/php
php -m                 # must list: bcmath ctype fileinfo intl mbstring openssl pdo_mysql tokenizer xml zip. OK all exists
which mysqldump        # needed for backups; if empty, ask the host for its folder → DB_DUMP_PATH. /bin/mysqldump
```

In **MultiPHP Manager**, set `saas-backend.mypersonalwork.com` to the same PHP version (8.4).
Missing extensions can usually be switched on in **Select PHP Version → Extensions**.

### 3. Database

cPanel → **MySQL Databases**:
1. Create a database (cPanel adds your prefix, e.g. `myperson_biponon`).
2. Create a user with a strong password.
3. Add the user to the database with **ALL PRIVILEGES**.

Keep the three full names and the password for step 6.

### 4. Deploy key (so the server can read the private repo)

In the Terminal:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N "" -C "cpanel-biponon"
cat ~/.ssh/id_ed25519.pub
```

Copy the printed line into GitHub → repo **Settings → Deploy keys → Add deploy key**
(title "cPanel", leave **Allow write access** unticked). Then check it:

```bash
ssh -T git@github.com     # type "yes" once; expect: "Hi akmsadi/biponon-saas! You've successfully authenticated"
```

### 5. Clone the production branch

```bash
git clone --branch production git@github.com:akmsadi/biponon-saas.git ~/biponon
```

Then cPanel → **Git™ Version Control → Create**: switch **Clone a Repository** off, set
**Repository Path** to `biponon`, name it `biponon`. cPanel now manages the existing clone.

### 6. Production settings

```bash
cd ~/biponon/backend
cp .env.production.example .env
```

Edit `.env` (cPanel **File Manager** → right-click → Edit, or `nano .env`) and fill every `CHANGE_ME`:
- `APP_URL=https://saas-backend.mypersonalwork.com`
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` from step 3
- `MAIL_FROM_ADDRESS`, `BACKUP_NOTIFICATION_EMAIL`
- `DB_DUMP_PATH` only if `which mysqldump` found nothing

Then:

```bash
php artisan key:generate --force
php artisan migrate --force
php artisan optimize
```

**Never run `php artisan db:seed` here**: the seeders create demo data and a development account.

### 7. Point the subdomain at the app

The document root is `/public_html/saas-backend/public`. Replace that folder with a link:

```bash
ls -la ~/public_html/saas-backend/public     # should be empty (or only cPanel's placeholder files)
rm -rf ~/public_html/saas-backend/public
ln -s ~/biponon/backend/public ~/public_html/saas-backend/public
```

Then cPanel → **Domains**: turn on **Force HTTPS Redirect** for `saas-backend.mypersonalwork.com`
(the SSL certificate comes from AutoSSL; cookies are HTTPS-only).

Open `https://saas-backend.mypersonalwork.com/up`: it should say the application is up.
- **403 Forbidden** there means the host doesn't follow symbolic links. Tell me and we'll switch to
  the fallback (app inside `public_html`, everything but `public/` blocked by `.htaccess`).

### 8. Cron job (queue + backups)

**Why:** shared hosting can't keep background programs running. Instead, cPanel runs one command
every minute, and Laravel decides what is due each time: sending queued invitation emails (every
minute) and the database backup (nightly).

**a. Find PHP's full path.** Cron jobs don't know what plain `php` means the way the Terminal does.
In the Terminal:

```bash
which php        # e.g. /usr/local/bin/php
```

**b. Add the job.** cPanel → **Cron Jobs** → **Add New Cron Job**:
- **Common Settings:** pick **Once Per Minute (\* \* \* \* \*)**. All five time boxes fill with `*`.
- **Command:** paste this, with `/usr/local/bin/php` replaced by what step a printed:

```bash
cd /home/myperson/biponon/backend && /usr/local/bin/php artisan schedule:run >> /home/myperson/cron.log 2>&1
```

What each part does:
- `cd /home/myperson/biponon/backend`: go to the app folder.
- `/usr/local/bin/php artisan schedule:run`: run whatever is due right now.
- `>> /home/myperson/cron.log 2>&1`: write the output to `cron.log` in your home folder so you can
  see that it ran.

Click **Add New Cron Job**.

**c. Check it runs.** Wait two minutes, then in the Terminal:

```bash
cat ~/cron.log
```

- Lines like `Running [...queue:work...]` → working.
- `No scheduled commands are ready to run.` → also working (nothing was due).
- Empty or missing file → the job isn't running; check the command for typos.
- An error mentioning the PHP version → the path from step a is an older PHP; tell me.

**d. Stop the log growing.** Once it works, edit the cron job and change the end of the command
from `>> /home/myperson/cron.log 2>&1` to `>> /dev/null 2>&1` (discard the output), then
`rm ~/cron.log`.

### 9. First login

```bash
cd ~/biponon/backend
php artisan biponon:super-admin you@example.com --create
```

It asks for your name and a password (typed hidden) and creates a verified super-admin account.
Log in, then **Organizations → New organization** with the organization's admin email. You get an
invitation link to copy (no mail provider yet); the admin opens it to set up their account.

### 10. Auto deploy over SSH

**Why:** so a green build goes live without clicking the two cPanel buttons. After publishing the
build, the GitHub Action logs in to the server over SSH with a key made only for this, runs
`.github/deploy/auto-deploy.sh` there, then checks `/up`. Password logins over SSH are refused by
this host; key logins work.

**a. Make a key just for GitHub** (on your PC, PowerShell; no passphrase, because GitHub uses it
unattended):

```powershell
ssh-keygen -t ed25519 -f "$HOME\.ssh\biponon_deploy" -C "github-deploy-biponon" -N '""'
Get-Content "$HOME\.ssh\biponon_deploy.pub"
```

**b. Authorize it on the server.** cPanel → **SSH Access → Manage SSH Keys → Import Key**: name
`github-deploy`, paste the `ssh-ed25519 …` line into the public key box, **Import**. Back in the
list: **Manage → Authorize**. Check from your PC:

```powershell
ssh -i "$HOME\.ssh\biponon_deploy" myperson@mypersonalwork.com    # a shell prompt = works; type exit
```

**c. Give it to GitHub.** Repo **Settings → Secrets and variables → Actions → New repository secret**:

| Secret | Value |
|---|---|
| `SSH_HOST` | `mypersonalwork.com` |
| `SSH_USER` | the cPanel username (`myperson`) |
| `SSH_PRIVATE_KEY` | `Get-Content -Raw "$HOME\.ssh\biponon_deploy" \| Set-Clipboard`, paste all of it |
| `SSH_KNOWN_HOSTS` | `ssh-keyscan mypersonalwork.com 2>$null \| Set-Clipboard`, paste all lines |

`SSH_KNOWN_HOSTS` pins the server's identity: the Action refuses to talk to anything else. If the
host ever changes the server's key, the deploy fails with "Host key verification failed"; run the
`ssh-keyscan` line again and update the secret.

The private key file `biponon_deploy` stays on your PC and in that secret only. To revoke it:
cPanel → Manage SSH Keys → `github-deploy` → **Deauthorize** (or Delete).

**d. Check.** GitHub → **Actions → Production build → Run workflow**. The **Deploy to the server**
step shows the git update and the migrate/optimize output (or "Already on the newest build"), and
**Check the site is up** must pass.

**Pause / resume** (e.g. before a migration you want to run by hand), in the server Terminal:

```bash
touch ~/auto-deploy.off    # pause: builds still publish, the deploy step only says "paused"
rm ~/auto-deploy.off       # resume; then Run workflow (or push) to deploy what was skipped
```

---

## Every update

1. Push to `main` (or merge into it).
2. Watch **Production build** in GitHub → Actions: tests, build, publish to `production`, deploy,
   check `/up`. A red build never reaches `production` or the server.
3. Nothing else to do. If the deploy step failed, fix the cause and click **Run workflow** (it
   retries the deploy; the server only updates when it is behind).

To deploy by hand instead (e.g. while paused): cPanel → **Git™ Version Control → biponon → Manage →
Pull or Deploy**: **Update from Remote**, then **Deploy HEAD Commit** (runs `.cpanel.yml`; its log
is on the same page). Or in the server Terminal: `bash ~/biponon/.github/deploy/auto-deploy.sh`
(remove `~/auto-deploy.off` first if paused).

**Rolled back by hand?** Pause auto deploy first (`touch ~/auto-deploy.off`), or the next build
deploys the latest version again.

If `.env` changes later, run `php artisan optimize` again (settings are cached).

**Roll back** (code only; migrations stay applied):

```bash
cd ~/biponon && git log --oneline -5
git reset --hard <previous commit>
cd backend && php artisan optimize
```

---

## Backups

- Nightly at 02:00 (Asia/Dhaka): `storage/app/private/biponon/<date>.zip` containing a MySQL dump.
  Old copies are pruned automatically (all for 7 days, then daily for 16 days, then weekly/monthly).
- Failures are emailed to `BACKUP_NOTIFICATION_EMAIL` once real mail is set up; until then they
  appear in `storage/logs`.
- Run one by hand: `php artisan backup:run --only-db`. List them: `php artisan backup:list`.
- The backups sit on the same server. Download one now and then (File Manager) or use cPanel's own
  account backups as a second copy.

**Restore:** unzip the file, then
`mysql -u DB_USERNAME -p DB_DATABASE < db-dumps/mysql-DB_DATABASE.sql`.

## Email

Mail (invitations, password resets, backup alerts) goes out through **Resend** over HTTPS. Sending
straight from cPanel landed in spam: the shared server's IP (151.158.44.99) is on the Barracuda
blocklist, which no cPanel setting can fix. Resend sends from its own servers, signed for our domain.
Free plan: 3,000 emails a month, 100 a day.

**Setup (once):**
1. resend.com → **Domains → Add domain** `mypersonalwork.com`. Add the records it lists in cPanel →
   **Zone Editor** (a DKIM TXT `resend._domainkey`, plus an MX and a TXT on `send`). They don't touch
   the cPanel mailboxes. Wait for **Verified**.
2. resend.com → **API Keys → Create** (permission "Sending access", this domain only).
3. Server `backend/.env`:

   ```
   MAIL_MAILER=resend
   RESEND_API_KEY=re_...
   MAIL_FROM_ADDRESS="no-reply@mypersonalwork.com"
   ```

   Then `php artisan optimize`.
4. Test: `php artisan biponon:test-mail you@gmail.com`. It prints the mailer and sender, sends right
   away (not queued) and shows Resend's error if it fails. Check the inbox, not just the spam folder.

Sent mail, bounces and spam complaints are listed in Resend → **Emails**. `MAIL_MAILER=log` writes
emails to `storage/logs` instead (invitation links can always be copied from the dialog).

## Self sign-up and Stripe payments

With `REGISTRATION_ENABLED=true`, anyone can sign up at `/register`, which creates their organization.
It pays one month at a time through Stripe Checkout ($50 by default); nothing renews automatically.
Organizations created by a super-admin never pay.

**Setup (once per mode: do it in Stripe test mode first, then again in live mode):**
1. Stripe → **Developers → API keys**: copy the secret key (`sk_test_…` / `sk_live_…`).
2. Stripe → **Developers → Webhooks → Add endpoint** (newer dashboards: **Workbench → Webhooks →
   Create an event destination**):
   - URL: `https://saas-backend.mypersonalwork.com/stripe/webhook`
   - Events: `checkout.session.completed` and `checkout.session.async_payment_succeeded`
   - After saving, **Reveal** the signing secret (`whsec_…`).
3. Server `backend/.env`:

   ```
   REGISTRATION_ENABLED=true
   STRIPE_API_SECRET=sk_live_...
   STRIPE_WEBHOOK_SECRET=whsec_...
   STRIPE_REGULAR_PRODUCT=prod_...   # optional
   BILLING_MONTHLY_AMOUNT=5000
   BILLING_CURRENCY=usd
   ```

   Then `php artisan optimize`.
4. Test: sign up with a test account, pay, and check Stripe → **Webhooks → (endpoint)** shows the
   event delivered with `200`. The organization's paid-until date appears in **Organizations**.

The payment is checked with Stripe when the payer returns to the site; the webhook is the backup for
payers who close the tab first. Both record the same payment once. Admins get a reminder email 3 days
before their month ends (`biponon:billing-reminders`, daily via cron), keep access for 3 grace days
after it ends, and are then sent to the payment page. Their data is never deleted.

**Local testing:** `stripe listen --forward-to http://backend.biponon.local/stripe/webhook` (Stripe CLI)
prints a `whsec_…` for `STRIPE_WEBHOOK_SECRET`. Test card `4242 4242 4242 4242`, any future date and CVC.

## When something breaks

- Errors: `storage/logs/laravel-<date>.log` (only errors are logged).
- Blank page or 500 right after a deploy: `php artisan optimize:clear`, then `php artisan optimize`.
- Never set `APP_DEBUG=true` on the live site; it shows secrets on error pages.
