/**
 * Contact form proxy (same pattern as the Plumbing Dept site).
 *
 * The browser posts the inquiry here; we add the shared secret and forward
 * it to the WordPress endpoint registered by wp-mu-plugins/tnm-contact-form.php,
 * which saves it under Contact in wp-admin and emails the notify list.
 * The secret never reaches the browser.
 *
 * Returns JSON: { ok: true } on success, { error: '<code>' } on failure.
 */
import type { APIRoute } from 'astro';

export const prerender = false;

const WP_GRAPHQL_URL = import.meta.env.WP_GRAPHQL_URL ?? '';
const WP_PROXY_SECRET = import.meta.env.WP_PROXY_SECRET ?? '';

/** WordPress REST URL, derived from the GraphQL URL (same host). */
function wpContactEndpoint(): string | null {
  if (!WP_GRAPHQL_URL) return null;
  try {
    const u = new URL(WP_GRAPHQL_URL);
    return `${u.protocol}//${u.host}/wp-json/tnm/v1/contact`;
  } catch {
    return null;
  }
}

export const POST: APIRoute = async ({ request }) => {
  const endpoint = wpContactEndpoint();
  if (!endpoint || !WP_PROXY_SECRET) {
    console.error('[api/contact] WP_GRAPHQL_URL or WP_PROXY_SECRET not set');
    return Response.json({ error: 'server_misconfigured' }, { status: 503 });
  }

  let body: Record<string, unknown>;
  try {
    body = await request.json();
  } catch {
    return Response.json({ error: 'invalid_json' }, { status: 400 });
  }

  // Only pass the fields WordPress stores; never trust a client-sent _secret.
  const payload = {
    name: String(body.name ?? '').slice(0, 200),
    email: String(body.email ?? '').slice(0, 200),
    message: String(body.message ?? '').slice(0, 10_000),
    _company: String(body._company ?? ''),
    page: String(body.page ?? '').slice(0, 300),
    _secret: WP_PROXY_SECRET,
  };

  let wpResp: globalThis.Response;
  try {
    wpResp = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      signal: AbortSignal.timeout(20_000),
    });
  } catch (err) {
    console.error('[api/contact] WP fetch failed:', (err as Error).message);
    return Response.json({ error: 'upstream_unreachable' }, { status: 502 });
  }

  const data = await wpResp.json().catch(() => ({}));
  return Response.json(data, { status: wpResp.status });
};
