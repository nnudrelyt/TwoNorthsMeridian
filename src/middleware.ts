/**
 * Runs in front of every on-demand page (static files never reach it).
 *
 * 1. One URL per page: /about → 308 → /about/ (the canonical form the static
 *    site always used). Pages are cached per exact path, so without this
 *    /about and /about/ would be two cached copies WordPress must refresh.
 *
 * 2. Safety copy. Pages render from WordPress on demand and are cached
 *    (ISR, see docs/isr.md). Every successful render also saves its HTML to
 *    Vercel Blob as the page's "last good copy". If a render ever fails
 *    (WordPress down, slow, or blocked by its firewall), the visitor gets
 *    that last good copy instead of an error page. It's returned as a normal
 *    200, so the ISR cache holds the last good copy too, and the next
 *    successful refresh replaces it.
 */
import { defineMiddleware } from 'astro:middleware';
import { put, head } from '@vercel/blob';

const SNAPSHOT_TTL_SECONDS = 60; // blob CDN cache; reads are only on failure

function snapshotKey(pathname: string): string {
  // "/" → "production/pages/index.html", "/about/" → ".../pages/about/index.html",
  // "/sitemap-0.xml" → ".../pages/sitemap-0.xml"
  // Previews keep their own copies so they never overwrite production's.
  const env = process.env.VERCEL_ENV === 'production' ? 'production' : 'preview';
  const p = pathname.endsWith('/') ? `${pathname}index.html` : pathname;
  return `${env}/pages${p}`;
}

/**
 * Internal links written without the trailing slash ("/about", many of them
 * typed into WordPress link fields) would cost visitors a 308 redirect hop
 * on every tap. Rewrite them to the canonical "/about/" form in the HTML.
 * Leaves alone: "/", files ("/img/x.webp"), /api and /_ paths, external
 * links, and keeps any ?query or #hash.
 */
function addTrailingSlashes(html: string): string {
  return html.replace(/href="(\/[^"#?]*)([?#][^"]*)?"/g, (match, path: string, rest = '') => {
    if (path === '/' || path.endsWith('/') || path.startsWith('//')) return match;
    if (path.startsWith('/api/') || path.startsWith('/_')) return match;
    if (/\.[a-z0-9]+$/i.test(path)) return match;
    return `href="${path}/${rest}"`;
  });
}

const snapshotsEnabled = (): boolean => Boolean(process.env.BLOB_READ_WRITE_TOKEN);

async function saveSnapshot(pathname: string, body: string, contentType: string): Promise<void> {
  try {
    await put(snapshotKey(pathname), body, {
      access: 'public',
      addRandomSuffix: false,
      allowOverwrite: true,
      contentType,
      cacheControlMaxAge: SNAPSHOT_TTL_SECONDS,
    });
  } catch (err) {
    // Never let a storage problem affect the page itself.
    console.error(`[snapshot] save failed for ${pathname}:`, (err as Error).message);
  }
}

async function loadSnapshot(pathname: string): Promise<Response | null> {
  try {
    const meta = await head(snapshotKey(pathname));
    const res = await fetch(meta.url, { signal: AbortSignal.timeout(10_000) });
    if (!res.ok) return null;
    return new Response(await res.text(), {
      status: 200,
      headers: {
        'content-type': meta.contentType || 'text/html; charset=utf-8',
        'x-served-from': 'snapshot',
      },
    });
  } catch (err) {
    console.error(`[snapshot] no copy for ${pathname}:`, (err as Error).message);
    return null;
  }
}

export const onRequest = defineMiddleware(async (context, next) => {
  const { pathname, search } = context.url;
  if (context.isPrerendered || pathname.startsWith('/api/') || pathname.startsWith('/_')) {
    return next();
  }

  if (!pathname.endsWith('/') && !/\.[a-z0-9]+$/i.test(pathname)) {
    return context.redirect(pathname + '/' + search, 308);
  }

  // Preview-only test switch: a request carrying this header behaves as if
  // WordPress failed, to exercise the safety copy. Ignored in production.
  const simulateFailure =
    process.env.VERCEL_ENV !== 'production' && context.request.headers.get('x-test-wp-fail') === '1';

  let res: Response | null = null;
  try {
    if (simulateFailure) throw new Error('simulated WordPress failure (x-test-wp-fail)');
    res = await next();
  } catch (err) {
    console.error(`[render] ${pathname} threw:`, (err as Error).message);
  }

  if (res && res.status === 200) {
    const contentType = res.headers.get('content-type') || 'text/html; charset=utf-8';
    let body = await res.text();
    if (contentType.includes('text/html')) body = addTrailingSlashes(body);
    if (snapshotsEnabled()) await saveSnapshot(pathname, body, contentType);
    return new Response(body, { status: 200, headers: res.headers });
  }

  if (!snapshotsEnabled()) return res ?? new Response('Server error', { status: 500 });

  // 404s and redirects are real answers, not failures.
  if (res && res.status < 500) return res;

  console.error(`[render] ${pathname} failed (${res?.status ?? 'exception'}), serving last good copy`);
  return (await loadSnapshot(pathname)) ?? res ?? new Response('Server error', { status: 500 });
});
