# WordPress mu-plugins

Upload to `wp-content/mu-plugins/` on the Cloudways server (SFTP). Must-use plugins load automatically, in alphabetical order, and can't be switched off from wp-admin.

| File | Purpose |
|---|---|
| `_secrets.php` | **Server only, never committed.** Copy from `_secrets.example.php`. Loads first (underscore). |
| `_revalidate-secret.php` | **Server only.** `TNM_REVALIDATE_TOKEN`; turns on per-page refresh. |
| `setup-permalinks.php` | Forces `/%postname%/` permalinks (WPGraphQL URI lookups need them). |
| `tnm-acf-license.php` | Admin warning if the ACF Pro license constant is missing. |
| `tnm-admin.php` | Admin tidy-up: hides Posts/Comments/content editor, links point at the live site, front end redirects there. Defines `tnm_site_url()`. |
| `tnm-contact-form.php` | `POST /wp-json/tnm/v1/contact`, Inquiries list under Contact, notification email. |
| `tnm-cpts.php` | Perspective post type. |
| `tnm-fields.php` | All ACF field groups: Site Settings, Perspective fields, page blocks. **Upload before pushing code that queries new fields.** |
| `tnm-live-updates.php` | Refreshes the live site's cached pages on save (port of Plumbing Dept's `plumbing-vercel-deploy-hook.php`). |
| `tnm-seed.php` | **Generated** (`npm run build:seed`), gitignored. One-time content import; delete after running. |

Secrets: `ACF_PRO_LICENSE`, `TNM_CONTACT_SHARED_SECRET` (= Vercel `WP_PROXY_SECRET`), `TNM_NOTIFY_EMAIL` (comma-separated), `TNM_SITE_URL`, optional `TNM_VERCEL_DEPLOY_HOOK` (fallback rebuild mode), and `TNM_REVALIDATE_TOKEN` (= Vercel `ISR_BYPASS_TOKEN`) in its own file.
