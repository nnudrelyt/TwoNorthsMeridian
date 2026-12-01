# Runbook

## 1. Server setup (one time)

1. **Cloudways:** a new server (smallest DigitalOcean is plenty) with a WordPress app. Application URL `cms.twonorthsmeridian.com`.
2. **DNS** (Tyler): `cms` A record → the server IP, DNS only (no proxy). Then add the domain + free SSL in Cloudways.
3. **Cloudways settings**
   - Cron job: `wp-cron.php` every minute (PHP). Add `define('DISABLE_WP_CRON', true);` to `wp-config.php`.
   - Firewall: **Anti-Bot Protection OFF** (or allowlist `/graphql` and `/wp-json/`), so Vercel's servers are never challenged. Keep DOS protection on. (On Plumbing Dept the bot firewall blocked Vercel and took pages down.)
4. **Plugins:** ACF Pro (zip in Dropbox `Plumbing Dept/Website/advanced-custom-fields-pro.zip`, or a fresh download from the ACF account), WPGraphQL, WPGraphQL for ACF, WP Mail SMTP. Activate all four.
5. **Email (done Nov 30 2026):** Resend (mainsequence team) has twonorthsmeridian.com verified (DKIM `resend._domainkey`, `send`/`rsend` CNAMEs, `_dmarc` p=none in Hover; Titan MX untouched). WP Mail SMTP mailer = Resend, from `website@twonorthsmeridian.com` / "Two Norths Meridian Website". To set or rotate the key: copy it in Resend, then run `scripts/set-resend-key.sh` (clipboard → server over SSH, never displayed).
6. **mu-plugins:** upload everything in `wp-mu-plugins/` **except** `_secrets.example.php` to `wp-content/mu-plugins/` (Cyberduck, SFTP port 22, `/home/master/applications/<app>/public_html/wp-content/mu-plugins`). Then create `_secrets.php` from the example on the server with real values (`openssl rand -hex 32` for the secret).
7. **Seed:** `npm run build:seed`, upload `wp-mu-plugins/tnm-seed.php`, open `https://cms.twonorthsmeridian.com/wp-admin/?run_tnm_seed=1` **once** while logged in (don't refresh; it takes ~10 s). Then **delete `tnm-seed.php`** from the server.
8. **Tidy:** delete the "Sample Page", "Hello world!" post, unused themes/plugins. Settings → General → site title "Two Norths Meridian".
9. **Users:** one Administrator account (Tyler) for now. Client accounts later as Editors.

## 2. Vercel

1. Blob: Storage → create Blob store `tnm-page-snapshots` → connect to project `two-norths-meridian` (adds `BLOB_READ_WRITE_TOKEN`).
2. Env vars (Production **and** Preview): `WP_GRAPHQL_URL`, `WP_PROXY_SECRET`, `ISR_BYPASS_TOKEN` (`openssl rand -hex 32`), `SITE_URL`.
3. Redeploy (env changes don't redeploy on their own).

## 3. Cutover (static → WordPress) — DONE Dec 1 2026 (main 8ea27a3; rollback target two-norths-meridian-6tm0yyk2p)

1. Push branch `wordpress` → check the Vercel preview: home matches production, `/sitemap-0.xml` lists pages, `/no-such-page/` is a 404, form test lands under Contact in wp-admin and in the inboxes.
2. Safety-copy test on the preview: `curl -sI -H 'x-test-wp-fail: 1' <preview-url>/` → `x-served-from: snapshot` (only works after a normal load has saved a copy).
3. Merge `wordpress` → `main` and push (**= production**; confirm with Tyler first). Note the current production deployment URL first: it's the rollback target.
4. Upload `_revalidate-secret.php` (`TNM_REVALIDATE_TOKEN` = `ISR_BYPASS_TOKEN`) to turn on per-page refresh.
5. Edit one bio in wp-admin → live within ~10 s. Publish a test page → live at its URL → delete it.

**Rollback:** Vercel → Deployments → the last static deployment → Promote. After a rollback, new builds don't go live until you `vercel promote` one.

## Deploy a mu-plugin change

Upload the changed file over SFTP. Keep the repo copy identical to the server.

**Order matters when fields change:** upload `tnm-fields.php` *before* pushing front-end code that queries a new field. WordPress rejects a GraphQL query that asks for a field it doesn't know, the page render fails, and visitors get the safety copy until you fix it. Uploading the PHP first is always safe: the old front end simply doesn't ask for the new field.

## Add a block

1. `wp-mu-plugins/tnm-fields.php`: add the layout. Keys must be unique (`field_tnm_<something>`). Don't reuse a field name that another layout uses with a different type.
2. Upload it to the server (see above).
3. `src/lib/wp/queries.ts`: add `... on PageFieldsPageLayout<Name>Layout { … }`.
4. `src/lib/types.ts`: add the block type; `src/lib/data.ts`: add a case to `mapBlock()`.
5. `src/components/blocks/<Name>.astro` + a case in `PageBlocks.astro`. Reuse the existing classes in `global.css` where possible.
6. If it should fade in on scroll, add its selector to the list in `src/scripts/site.ts`.
7. `npm run build`, then push.

## Move to twonorthsmeridian.com — DONE Dec 1 2026 (A @ 216.150.1.1, www CNAME → Vercel project target, www 308 → apex)

1. Vercel → Domains: add `twonorthsmeridian.com` + `www`; Tyler adds the DNS records.
2. Vercel env `SITE_URL` → `https://twonorthsmeridian.com`, redeploy.
3. Server `_secrets.php`: `TNM_SITE_URL` → `https://twonorthsmeridian.com`.
4. GitHub repo → Settings → Variables: `SITE_URL` (used by the cache-warm action).

## Local WordPress (testing plugins)

Playground CLI runs a throwaway WordPress with the repo's mu-plugins mounted (see the `tnm-wp-local` entry in `~/Desktop/.claude/launch.json`): plugins ACF Pro / WPGraphQL / WPGraphQL for ACF copied from `~/.wp-now/wp-content/playground/plugins`, a local `_secrets.php`, login admin / password. Point `.env` `WP_GRAPHQL_URL` at `http://127.0.0.1:8891/graphql` and restart `npm run dev`. It's in-memory: re-run the seed after each restart.
