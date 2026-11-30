/**
 * Every public page, built on demand from WordPress, so a newly published
 * page shows up without a rebuild. Cached like the pages; WordPress refreshes
 * it on a full refresh and reads it to know which pages to refresh.
 */
import type { APIRoute } from 'astro';
import { getAllPagePaths } from '../lib/data';

export const prerender = false;

export const GET: APIRoute = async ({ site }) => {
  const base = (site ?? new URL('https://two-norths-meridian.vercel.app')).toString().replace(/\/$/, '');
  const paths = await getAllPagePaths();
  const xml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${paths.map((p) => `<url><loc>${base}${p}</loc></url>`).join('')}</urlset>`;
  return new Response(xml, { headers: { 'content-type': 'application/xml; charset=utf-8' } });
};
