# Two Norths Meridian — notes for Claude

- Headless WordPress (ACF blocks) + Astro on Vercel; same architecture as the Plumbing Dept site. Read `docs/architecture.md` and `docs/runbook.md` first.
- `main` = production. Pushing `main` deploys the live site: confirm with Tyler before pushing it.
- Page content lives in WordPress, not the repo. `src/content/fallback.json` is only the fallback/seed (a verbatim copy of the original site); editing it doesn't change the live site once WordPress is connected.
- `src/styles/global.css` is the original site's CSS, kept verbatim so the WordPress build renders identically. Add rules; don't restyle existing ones without being asked.
- Field changes: upload `wp-mu-plugins/tnm-fields.php` to the server BEFORE pushing code that queries new fields.
- Run `npm run build` (astro check + build) before pushing; type errors fail the Vercel deploy.
- Client-facing copy never mentions Astro, Vercel internals, or the Plumbing Dept site.
