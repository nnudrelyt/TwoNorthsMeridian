/**
 * Data-access layer. Every piece of editable content comes through here.
 *
 * Source is picked by the WP_GRAPHQL_URL env var (same rules as the Plumbing
 * Dept site):
 *   - Unset → local fallback content (src/content/fallback.json, a verbatim
 *     copy of the pre-WordPress site). Used for local dev and as the seed.
 *   - Set   → WordPress (WPGraphQL + ACF).
 *
 * When WordPress is configured but a query FAILS (timeout, 5xx, firewall), we
 * throw instead of quietly rendering fallback content. Pages render on demand
 * and are cached (ISR); a thrown error is a 500, which is never cached, and
 * the middleware serves the page's last good copy instead (src/middleware.ts).
 */
import fallback from '../content/fallback.json';
import { wpQuery } from './wp/client';
import { QUERY_PAGE_BY_URI, QUERY_PAGE_URIS, QUERY_PERSPECTIVES, QUERY_SITE_SETTINGS } from './wp/queries';
import type { Block, Img, Link, Page, Perspective, SectionBackground, SiteSettings } from './types';

const WP_GRAPHQL_URL = import.meta.env.WP_GRAPHQL_URL ?? '';

/** True when a WPGraphQL endpoint is configured. */
export const useWP = (): boolean => Boolean(WP_GRAPHQL_URL);

function wpFailed(context: string, err: unknown): never {
  console.error(`[data] ${context} failed:`, (err as Error)?.message ?? err);
  throw new Error(`WordPress query failed: ${context}`, { cause: err });
}

const FALLBACK_SITE = fallback.site as unknown as SiteSettings;
const FALLBACK_HOME = fallback.home as unknown as Page;
const FALLBACK_PERSPECTIVES = fallback.perspectives as unknown as Perspective[];

// ─── helpers ────────────────────────────────────────────────────────────────

/**
 * WordPress runs titles through wptexturize, which turns quotes and dashes
 * into entities (&#8217; …). Text rendered by Astro would show them
 * literally, so decode at the data boundary.
 */
export function decodeEntities(s: string | null | undefined): string {
  return (s ?? '')
    .replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(Number(n)))
    .replace(/&#x([0-9a-fA-F]+);/g, (_, n) => String.fromCodePoint(parseInt(n, 16)))
    .replace(/&hellip;/g, '…')
    .replace(/&mdash;/g, '—')
    .replace(/&ndash;/g, '–')
    .replace(/&lsquo;/g, '‘')
    .replace(/&rsquo;/g, '’')
    .replace(/&ldquo;/g, '“')
    .replace(/&rdquo;/g, '”')
    .replace(/&nbsp;/g, ' ')
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&'); // last, so chained entities aren't double-decoded
}

const str = (v: unknown): string => (typeof v === 'string' ? decodeEntities(v).trim() : '');
const html = (v: unknown): string => (typeof v === 'string' ? v.trim() : '');
const num = (v: unknown, d = 0): number => (typeof v === 'number' && Number.isFinite(v) ? v : d);

/** WPGraphQL for ACF returns select values as one-element arrays. */
function pick<T extends string>(v: unknown, allowed: readonly T[], d: T): T {
  const val = Array.isArray(v) ? v[0] : v;
  return allowed.includes(val as T) ? (val as T) : d;
}

type WPImage = { node?: { sourceUrl?: string; altText?: string | null; mediaDetails?: { width?: number; height?: number } | null } | null } | null;
function img(v: WPImage | undefined): Img | null {
  const n = v?.node;
  if (!n?.sourceUrl) return null;
  return { src: n.sourceUrl, alt: str(n.altText), width: n.mediaDetails?.width ?? null, height: n.mediaDetails?.height ?? null };
}

function link(v: { label?: string | null; href?: string | null } | null | undefined): Link | null {
  const label = str(v?.label);
  const href = str(v?.href);
  return label && href ? { label, href } : null;
}

const BACKGROUNDS = ['paper', 'paper-2', 'deep', 'deeper'] as const satisfies readonly SectionBackground[];
const rows = <T,>(v: T[] | null | undefined): T[] => (Array.isArray(v) ? v : []);

// ─── blocks ─────────────────────────────────────────────────────────────────

// Raw layout rows as WPGraphQL returns them. Loosely typed on purpose: every
// field is optional/nullable there, and the mapper below normalizes it.
type Raw = Record<string, any>;

function mapBlock(b: Raw): Block | null {
  const kind = String(b.__typename ?? '').replace(/^PageFieldsPageLayout/, '').replace(/Layout$/, '');
  switch (kind) {
    case 'HeroCompass':
      return {
        type: 'heroCompass',
        title: str(b.title),
        subtitle: str(b.subtitle),
        taglineLines: rows<Raw>(b.taglineLines).map((r) => str(r.text)).filter(Boolean),
        question: str(b.question),
        nameLines: rows<Raw>(b.nameLines).map((r) => str(r.text)).filter(Boolean),
        cta: link(b.cta),
      };
    case 'Prose':
      return {
        type: 'prose',
        anchorId: str(b.anchorId),
        heading: str(b.heading),
        lead: str(b.lead),
        belief: str(b.belief),
        body: html(b.body),
        frameworkHeading: str(b.frameworkHeading),
        strengths: rows<Raw>(b.strengths).map((r) => ({ title: str(r.title), body: str(r.body) })).filter((r) => r.title || r.body),
      };
    case 'ProcessSteps':
      return {
        type: 'processSteps',
        anchorId: str(b.anchorId),
        heading: str(b.heading),
        lead: str(b.lead),
        intro: str(b.intro),
        steps: rows<Raw>(b.steps).map((r) => ({ title: str(r.title), body: str(r.body) })).filter((r) => r.title || r.body),
      };
    case 'Team':
      return {
        type: 'team',
        anchorId: str(b.anchorId),
        heading: str(b.heading),
        partners: rows<Raw>(b.partners).map((r) => ({
          portrait: img(r.portrait), name: str(r.name), role: str(r.role), focus: str(r.focus), bio: html(r.bio),
        })).filter((r) => r.name),
        advisors: rows<Raw>(b.advisors).map((r) => ({ name: str(r.name), role: str(r.role), bio: html(r.bio) })).filter((r) => r.name),
      };
    case 'Statement':
      return {
        type: 'statement',
        anchorId: str(b.anchorId),
        heading: str(b.heading),
        lead: str(b.lead),
        paragraphs: rows<Raw>(b.paragraphs).map((r) => ({ text: str(r.text), highlight: Boolean(r.highlight) })).filter((r) => r.text),
      };
    case 'Perspectives':
      return { type: 'perspectives', anchorId: str(b.anchorId), heading: str(b.heading), limit: num(b.limit) };
    case 'Contact':
      return {
        type: 'contact',
        anchorId: str(b.anchorId),
        heading: str(b.heading),
        lead: str(b.lead),
        nameLabel: str(b.nameLabel) || 'Name',
        emailLabel: str(b.emailLabel) || 'Email',
        messageLabel: str(b.messageLabel) || 'Message',
        buttonLabel: str(b.buttonLabel) || 'Send',
        emailLine: str(b.emailLine),
      };
    case 'RichText':
      return {
        type: 'richText',
        anchorId: str(b.anchorId),
        background: pick(b.background, BACKGROUNDS, 'paper'),
        heading: str(b.heading),
        body: html(b.body),
      };
    case 'CtaBand':
      return {
        type: 'ctaBand',
        anchorId: str(b.anchorId),
        background: pick(b.background, BACKGROUNDS, 'deep'),
        heading: str(b.heading),
        body: str(b.body),
        cta: link(b.cta),
      };
    default:
      console.warn(`[data] unknown block ${b.__typename} — add it to mapBlock()`);
      return null;
  }
}

// ─── public API ─────────────────────────────────────────────────────────────

interface WPPageResponse {
  page: {
    title: string;
    uri: string;
    isFrontPage: boolean;
    pageFields?: { metaDescription?: string | null; pageLayout?: Raw[] | null } | null;
  } | null;
}

/**
 * A page by its URI ("/", "/about/"). Returns null when no published page
 * exists there. For "/" with no WordPress front page yet (or no WordPress at
 * all), returns the fallback home page so the site never goes blank.
 */
export async function getPageByUri(uri: string): Promise<(Page & { fromFallback: boolean }) | null> {
  const normalized = uri.endsWith('/') ? uri : `${uri}/`;
  const isHome = normalized === '/';
  if (!useWP()) return isHome ? { ...FALLBACK_HOME, fromFallback: true } : null;
  try {
    const data = await wpQuery<WPPageResponse, { uri: string }>(QUERY_PAGE_BY_URI, { uri: normalized });
    if (!data.page) return isHome ? { ...FALLBACK_HOME, fromFallback: true } : null;
    return {
      title: str(data.page.title),
      uri: data.page.uri,
      metaDescription: str(data.page.pageFields?.metaDescription),
      blocks: rows(data.page.pageFields?.pageLayout).map(mapBlock).filter((b): b is Block => b !== null),
      fromFallback: false,
    };
  } catch (err) {
    wpFailed(`getPageByUri(${normalized})`, err);
  }
}

interface WPSiteResponse { siteOptions?: { siteFields?: Raw | null } | null }

/** Brand, nav, contact email, footer and default meta (WordPress → Site Settings). */
export async function getSiteSettings(): Promise<SiteSettings> {
  if (!useWP()) return FALLBACK_SITE;
  try {
    const data = await wpQuery<WPSiteResponse>(QUERY_SITE_SETTINGS);
    const f = data.siteOptions?.siteFields;
    // Not filled in yet (fresh install, before the seed) → keep the site whole.
    if (!f || !str(f.brandName)) return FALLBACK_SITE;
    return {
      brandName: str(f.brandName),
      brandSub: str(f.brandSub),
      nav: rows<Raw>(f.nav).map((n) => ({ label: str(n.label), href: str(n.href), isButton: Boolean(n.isButton) })).filter((n) => n.label && n.href),
      email: str(f.email),
      linkedin: str(f.linkedin),
      footerText: str(f.footerText),
      metaTitle: str(f.metaTitle) || FALLBACK_SITE.metaTitle,
      metaDescription: str(f.metaDescription),
      ogImage: img(f.ogImage),
    };
  } catch (err) {
    wpFailed('getSiteSettings()', err);
  }
}

interface WPPerspectivesResponse {
  perspectives: { nodes: Array<{ title: string; perspectiveFields?: Raw | null }> } | null;
}

/** Articles for the Perspectives block, in the order set in WordPress. */
export async function getPerspectives(fromFallback = false): Promise<Perspective[]> {
  // A fallback page (no WordPress, or no front page yet) pairs with the fallback list.
  if (!useWP() || fromFallback) return FALLBACK_PERSPECTIVES;
  try {
    const data = await wpQuery<WPPerspectivesResponse>(QUERY_PERSPECTIVES);
    return (data.perspectives?.nodes ?? []).map((n) => {
      const f = n.perspectiveFields ?? {};
      return {
        title: str(n.title),
        url: str(f.url),
        source: str(f.source),
        secondaryLabel: str(f.secondaryLabel),
        secondaryUrl: str(f.secondaryUrl),
        author: pick(f.author, ['julio', 'jules', 'alicia', 'bertrand', 'other'] as const, 'other'),
      };
    }).filter((p) => p.title && p.url);
  } catch (err) {
    wpFailed('getPerspectives()', err);
  }
}

interface WPPageUrisResponse { pages: { nodes: Array<{ uri: string; isFrontPage: boolean }> } }

/** Every public page path ("/", "/about/"), for the sitemap. */
export async function getAllPagePaths(): Promise<string[]> {
  if (!useWP()) return ['/'];
  try {
    const data = await wpQuery<WPPageUrisResponse>(QUERY_PAGE_URIS);
    const paths = data.pages.nodes.map((n) => (n.isFrontPage ? '/' : n.uri)).filter(Boolean);
    return [...new Set(['/', ...paths])].sort((a, b) => (a === '/' ? -1 : b === '/' ? 1 : a.localeCompare(b)));
  } catch (err) {
    wpFailed('getAllPagePaths()', err);
  }
}
