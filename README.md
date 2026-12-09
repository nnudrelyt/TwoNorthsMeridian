# Two Norths Meridian

Website for Two Norths Meridian™ | Broad Perspectives. Deeper Insights.

- **Front end:** Astro 5 on Vercel (project `two-norths-meridian`, team the-main-sequence). Push to `main` = production.
- **Content:** headless WordPress with ACF Pro + WPGraphQL at `cms.twonorthsmeridian.com` (Cloudways). Pages are built from ACF blocks in wp-admin.
- **Same architecture as the Plumbing Dept site**, with one difference: a catch-all route, so any page published in WordPress is live at its URL with no code change.

| Doc | What's in it |
|---|---|
| [docs/architecture.md](docs/architecture.md) | How the pieces fit, the blocks, how edits go live |
| [docs/runbook.md](docs/runbook.md) | Server setup checklist, deploying plugins, adding a block, cutover, rollback |
| [docs/client-guide.md](docs/client-guide.md) | How to edit the site (for Julio, Jules, and team) |
| [wp-mu-plugins/README.md](wp-mu-plugins/README.md) | The WordPress plugins and their secrets |

## Local development

```sh
npm install
npm run dev            # http://localhost:4321
```

With no `.env`, the site renders `src/content/fallback.json`, a verbatim copy of the pre-WordPress site. To work against WordPress, copy `.env.example` to `.env` and set `WP_GRAPHQL_URL` (and `WP_PROXY_SECRET` to test the form).

```sh
npm run build          # astro check + astro build (same as Vercel; type errors fail the deploy)
npm run build:seed     # regenerate wp-mu-plugins/tnm-seed.php from fallback.json
```

## Where things live

```
src/pages/[...slug].astro     every page (home included), rendered from WordPress blocks
src/components/PageBlocks.astro   block → component dispatcher
src/components/blocks/        one component per ACF block
src/lib/data.ts               all data access (WordPress, or the fallback)
src/lib/wp/queries.ts         GraphQL queries (field names match tnm-fields.php)
src/styles/global.css         the site's CSS, unchanged from the original page
src/scripts/site.ts           compass sway, nav hide, reveals, process loop, See more, form
src/middleware.ts             trailing slashes + "last good copy" safety net
wp-mu-plugins/                WordPress side (upload to wp-content/mu-plugins)
_Archive/index.static.html    the original single-file site (pre-WordPress)
```
