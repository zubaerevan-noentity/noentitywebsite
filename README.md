# NoEntity. — Launch-Ready Publication & Owner Studio

NoEntity (`noentity.com`) is a quiet, non-clinical literary publication for unspoken inner experiences, paired with a separate Supabase-Auth-protected Owner Studio (`/studio/`).

> **Important:** NoEntity is not therapy or medical advice.

---

## Project Structure

- `index.html` — Public website (`/`), with clean URL routing (`/explore`, `/stories`, `/stories/<slug>`, `/about`, `/subscribe`, `/unsubscribe`, `/contact`, `/privacy`, `/terms`, `/page/<slug>`). Contains **zero** admin UI or secrets.
- `studio/index.html` — Private Owner Studio (`/studio/` or `studio.noentity.com`) protected by **Supabase Auth** (`email + password`) and `public.admin_users` RLS checks.
- `config.js` — Public non-secret runtime config (`SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SITE_URL`). Never put `service_role` keys here.
- `stories-data.js` — Shared 10 chapters, 50 initial essays, 22 local asset references, and XSS escaping helpers.
- `images/` — 22 curated local photos + `favicon.svg` + `icon.webp`.
- `.htaccess` — Apache/Hostinger security headers (`CSP`, `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`), sensitive file blocking, custom `404.html`, and clean URL rewrites.
- `supabase/migrations/20261204_launch_readiness_rls.sql` — Idempotent migration hardening RLS on every table, adding `admin_users`, `resonance_events`, `subscribe_member` / `unsubscribe_member` RPCs, and dropping client-side password/secret-hash columns.
- `supabase-schema.sql` — Full hardened schema for fresh Supabase installs.
- `sitemap.xml`, `robots.txt`, `404.html` — Search engine discovery and error page.
- `.env.example` — Environment template (copy to `.env` locally if needed; `.env*` is gitignored).

---

## Setup & Supabase Migrations

### 1. Rotate Exposed Credentials (If Upgraded from Prototype)
1. In **Supabase Dashboard → Project Settings → API**, rotate your keys if any sensitive token was ever shared, and verify `config.js` contains **only** the public `anon` / `publishable` key—never the `service_role` key.
2. Delete any old `admin_password` row values if you previously stored a real password in `site_settings`.

### 2. Create Your Single Admin User (Supabase Auth)
1. Open **Supabase Dashboard → Authentication → Providers → Email**:
   - Keep Email provider enabled.
   - Open **Authentication → Settings** (or User Signups) and **disable "Allow new users to sign up"** so visitors cannot self-register.
2. Open **Authentication → Users → Add user → Create new user**:
   - Enter your admin email and a strong password, and check **Auto Confirm User**.

### 3. Run SQL Migration
1. Open **Supabase Dashboard → SQL Editor → New query**.
2. Paste and run `supabase/migrations/20261204_launch_readiness_rls.sql` (or `supabase-schema.sql` on a brand new project).
3. Verify your new admin user appears inside `public.admin_users`:
   ```sql
   select * from public.admin_users;
   ```
   *(If you created your admin user after running the migration, insert them manually:)*
   ```sql
   insert into public.admin_users (user_id, email)
   select id, email from auth.users where email = 'your-admin@noentity.com'
   on conflict do nothing;
   ```

---

## Deploying to Hostinger

1. Connect **Hostinger → Advanced → GIT** to your GitHub repository (`main` branch, root directory `public_html`).
2. Ensure `.htaccess`, `index.html`, `config.js`, `stories-data.js`, `404.html`, `robots.txt`, `sitemap.xml`, `images/`, and `studio/` are deployed in `public_html`.
3. Do **not** expose `.env`, `.git`, `supabase/`, or `.sql` files (blocked by `.htaccess`).
4. **Optional `studio.noentity.com` subdomain**: Point `studio.noentity.com` to the same build or deploy `/studio/` as its root (`studio.noentity.com` automatically redirects `/` to `/studio/`).

---

## Newsletter Compliance & Email DNS Checklist

Both `insider@noentity.com` (The Quiet Letter) and `hello@noentity.com` (contact/privacy) require proper DNS authentication before sending live emails via Resend, Brevo, or Hostinger Mail.

### DNS Records Checklist (Obtain exact values from your email provider & Hostinger)
- [ ] **SPF (`TXT` record on `@` / `noentity.com`)**: Authorize your mail servers (e.g., Hostinger + Resend/Brevo include mechanisms) in a **single** SPF TXT record (`v=spf1 ... ~all`). Never create two separate SPF records on the root domain.
- [ ] **DKIM (`TXT` or `CNAME` records)**: Add the exact DKIM selector records provided by Resend/Brevo and your mailbox host for `noentity.com`.
- [ ] **DMARC (`TXT` record on `_dmarc.noentity.com`)**: Start with monitoring (`v=DMARC1; p=none; rua=mailto:hello@noentity.com`) and move to `p=quarantine` or `p=reject` once DKIM & SPF alignment pass.
- [ ] **Custom Return-Path / Bounce Domain**: Configure the provider's CNAME if required (e.g., `send.noentity.com`).

### Unsubscribe & Double Opt-In
- Every newsletter draft in Owner Studio includes the sender identity (`NoEntity · [LEGAL NAME / OWNER] · hello@noentity.com`) and the one-click unsubscribe URL `https://noentity.com/unsubscribe?email={{email}}&token={{unsubscribe_token}}`.
- The `/unsubscribe` page calls `public.unsubscribe_member(p_email, p_token)` in Supabase to remove the subscriber immediately without exposing any other subscriber emails.
- **TODO (Double Opt-In):** When connecting Resend or Brevo via a Supabase Edge Function, add a `confirmed boolean default false` column on `subscribers`, send a verification email containing a confirmation link on signup, and filter live dispatches to `confirmed = true`.

---

## Backups & Restore

1. Open `/studio/` and sign in with your Supabase Auth credentials.
2. Go to **Settings → Full Backup & Restore**.
3. Click **Export Full Backup (JSON) ↓**.
   - Exported JSON files contain **zero** passwords, API keys, or session secrets (`containsSecrets: false`).
4. Keep backups stored securely offline or in encrypted cloud storage, as they contain subscriber emails and private contact messages.
