/**
 * CMS images are served through Vercel's image optimizer instead of straight
 * from cms.twonorthsmeridian.com. The CMS host's firewall (Imunify360) blocks
 * some visitors' IPs — mobile carriers, VPNs — so hotlinked photos showed up
 * broken for them (Dec 9 2026). Vercel fetches each image once, caches it,
 * and serves AVIF/WebP. Off Vercel (astro dev) the original URL is used.
 */
const CMS_UPLOADS = 'https://cms.twonorthsmeridian.com/wp-content/uploads/';
/** Must match imagesConfig.sizes in astro.config.mjs. */
export const IMAGE_SIZES = [320, 640, 960, 1280, 1920];

export function mediaSrc(src: string, width?: number | null): string {
  if (!process.env.VERCEL || !src.startsWith(CMS_UPLOADS)) return src;
  const want = Math.min(width || 640, IMAGE_SIZES[IMAGE_SIZES.length - 1]);
  const w = IMAGE_SIZES.find((s) => s >= want) ?? IMAGE_SIZES[IMAGE_SIZES.length - 1];
  return `/_vercel/image?url=${encodeURIComponent(src)}&w=${w}&q=80`;
}
