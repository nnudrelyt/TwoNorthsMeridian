import { defineConfig } from 'astro/config';
import vercel from '@astrojs/vercel';

// Same setup as the Plumbing Dept site (see docs/architecture.md):
// WordPress-driven pages render on demand and are cached on Vercel (ISR).
// Saving in WordPress refreshes just the affected pages by requesting them
// with the bypass token, instead of rebuilding the whole site.
export default defineConfig({
  // Canonical site URL (sitemap, og:url). Switch SITE_URL in Vercel when the
  // production domain moves to twonorthsmeridian.com.
  site: process.env.SITE_URL || 'https://two-norths-meridian.vercel.app',
  output: 'static',
  trailingSlash: 'ignore',
  build: {
    format: 'directory',
  },
  adapter: vercel({
    webAnalytics: { enabled: false },
    isr: {
      bypassToken: process.env.ISR_BYPASS_TOKEN,
      // Safety net: anything WordPress fails to refresh is re-rendered in
      // the background after a day. Visitors always get the cached copy.
      expiration: 60 * 60 * 24,
      // The contact form proxy must run on every request, never cached.
      exclude: ['/api/contact'],
    },
    maxDuration: 60,
  }),
  server: {
    port: 4321,
    host: true,
  },
});
