import type { APIRoute } from 'astro';

export const GET: APIRoute = ({ site }) => {
  const base = (site ?? new URL('https://two-norths-meridian.vercel.app')).toString().replace(/\/$/, '');
  // Build stamp: lets the cache-warm action (.github/workflows/warm-cache.yml)
  // tell when a new deployment has taken over the domain.
  const build = process.env.VERCEL_GIT_COMMIT_SHA || 'local';
  return new Response(`User-agent: *\nAllow: /\n\nSitemap: ${base}/sitemap-index.xml\n# build: ${build}\n`, {
    headers: { 'content-type': 'text/plain; charset=utf-8' },
  });
};
