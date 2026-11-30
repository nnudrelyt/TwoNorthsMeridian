# Architecture

Ported from the Plumbing Dept site (`~/Code/plumbing-dept`, production branch `astro`, see its `docs/isr.md`). Same hosting, same plugins, same live-update model.

```mermaid
flowchart LR
  E[Editor in wp-admin] -->|save| WP[(WordPress<br/>cms.twonorthsmeridian.com<br/>ACF Pro + WPGraphQL)]
  WP -->|"x-prerender-revalidate<br/>(tnm-live-updates.php)"| V[Vercel<br/>Astro, on-demand + ISR]
  V -->|GraphQL| WP
  V -->|each good render| B[(Vercel Blob<br/>tnm-page-snapshots)]
  B -.->|if WordPress fails| V
  U[Visitor] --> V
  U -->|inquiry form| A["/api/contact"] -->|shared secret| WP
```

## Pages

- `src/pages/[...slug].astro` renders **every** URL: it asks WordPress for the page at that URI and renders its blocks. No page → 404. New pages need no code.
- Home is the WordPress page set as the front page (Settings → Reading; the seed does this).
- With no `WP_GRAPHQL_URL`, or before WordPress has a front page, `/` renders `src/content/fallback.json` so the site is never blank.

## Blocks (ACF flexible content `pageLayout`)

| Block (wp-admin label) | Layout name | Component | Notes |
|---|---|---|---|
| Compass hero | `heroCompass` | `HeroCompass.astro` | The compass itself is code (`Compass.astro`), not editable |
| Text section | `prose` | `Prose.astro` | Optional strengths row ("framework") |
| Process steps | `processSteps` | `ProcessSteps.astro` | Dark band; animated loop |
| Team | `team` | `Team.astro` | `partners` (photo) + `advisors` tiers; phone "See more" |
| Statement | `statement` | `Statement.astro` | Lavender band; per-paragraph highlight |
| Perspectives list | `perspectives` | `Perspectives.astro` | Reads the Perspective post type |
| Contact form | `contact` | `Contact.astro` | Email comes from Site Settings |
| Rich text | `richText` | `RichText.astro` | General purpose; background option |
| Call to action | `ctaBand` | `CtaBand.astro` | General purpose; background option |

Every content block has an optional **Section ID** (`anchorId`) that menu links point to (`#who-we-are`). Off the home page, `#…` links are rewritten to `/#…`.

**Site Settings** (options page): brand name/sub-line, menu, public email, footer, home title, default description, sharing image.

**Perspectives** (post type `perspective`): title, link, source line, optional second link, author. Order = the Order field (menu order).

## How edits go live

Pages render on demand and are cached on Vercel (ISR, 24 h expiry as a safety net). `wp-mu-plugins/tnm-live-updates.php`:

- **Saving a page** queues that page + the sitemap. After WordPress has answered the editor, the same request refreshes them by GETting them with `x-prerender-revalidate: <token>`. Live in a few seconds. WP-Cron (server cron, every minute) is the backup.
- **Perspectives, Site Settings, or more than 8 queued pages** → one full refresh of every page in the sitemap, 90 s after the last such save, 6 pages per cron run.
- **Refresh live site** (admin bar) does the same full refresh by hand.
- Without `TNM_REVALIDATE_TOKEN` it falls back to one full Vercel rebuild 90 s after the last save (needs `TNM_VERCEL_DEPLOY_HOOK`).

**Safety net** (`src/middleware.ts`): every good render is saved to Vercel Blob. If WordPress is down or slow, the visitor gets that last good copy (`x-served-from: snapshot`) instead of an error. Data queries throw on WordPress failure (`wpFailed` in `src/lib/data.ts`) so a broken render is never cached.

After each production deploy, `.github/workflows/warm-cache.yml` loads every sitemap page (2 s apart) to refill the cache.

## Contact form

Browser → `src/pages/api/contact.ts` (adds `WP_PROXY_SECRET`) → `POST /wp-json/tnm/v1/contact` (`tnm-contact-form.php`, checks it against `TNM_CONTACT_SHARED_SECRET`) → saved as an Inquiry (wp-admin → Contact) → emailed to `TNM_NOTIFY_EMAIL` with Reply-To set to the sender. A hidden `_company` field traps bots. Mail goes out through WP Mail SMTP (Resend).

## Environment

| Where | Name | Value |
|---|---|---|
| Vercel (Prod + Preview) | `WP_GRAPHQL_URL` | `https://cms.twonorthsmeridian.com/graphql` |
| Vercel | `WP_PROXY_SECRET` | = `TNM_CONTACT_SHARED_SECRET` |
| Vercel | `ISR_BYPASS_TOKEN` | = `TNM_REVALIDATE_TOKEN` |
| Vercel | `BLOB_READ_WRITE_TOKEN` | Blob store `tnm-page-snapshots` (connect the store to the project) |
| Vercel | `SITE_URL` | canonical URL; change at the domain move |
| WP `_secrets.php` | `ACF_PRO_LICENSE`, `TNM_CONTACT_SHARED_SECRET`, `TNM_NOTIFY_EMAIL`, `TNM_SITE_URL` | see `_secrets.example.php` |
| WP `_revalidate-secret.php` | `TNM_REVALIDATE_TOKEN` | turns on per-page refresh |

Changing a Vercel env var does **not** redeploy; redeploy by hand.
