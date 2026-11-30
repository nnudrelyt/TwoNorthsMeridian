/**
 * WPGraphQL client — fetcher for headless WordPress data.
 *
 * Reads the endpoint from the `WP_GRAPHQL_URL` env var. When unset, the data
 * layer (`src/lib/data.ts`) falls back to locally-imported content modules.
 *
 * Auth: anonymous reads only for published content. We don't set an auth
 * header here. Draft preview support would require a JWT or app-password,
 * but we're not in that scope yet (Phase 5+).
 */

import { GraphQLClient } from 'graphql-request';

const WP_GRAPHQL_URL = import.meta.env.WP_GRAPHQL_URL ?? '';
const WP_TIMEOUT_MS = 25_000;

/** Returns a singleton client. Throws if WP_GRAPHQL_URL isn't set. */
let _client: GraphQLClient | null = null;
export function wpClient(): GraphQLClient {
  if (!WP_GRAPHQL_URL) {
    throw new Error(
      'WP_GRAPHQL_URL is not set. Either set it in .env to use headless WP, ' +
      'or call the data layer functions, which fall back to src/content/fallback.json.',
    );
  }
  if (!_client) {
    _client = new GraphQLClient(WP_GRAPHQL_URL, {
      headers: { 'content-type': 'application/json' },
      // Give up on a stuck WordPress well before the serverless function's
      // own limit, so the render fails cleanly and the cached page stays up.
      fetch: (input: RequestInfo | URL, init?: RequestInit) =>
        fetch(input, { ...init, signal: AbortSignal.timeout(WP_TIMEOUT_MS) }),
    });
  }
  return _client;
}

/** Convenience: run an arbitrary GraphQL query/mutation. */
export async function wpQuery<TData = unknown, TVars extends object = object>(
  query: string,
  variables?: TVars,
): Promise<TData> {
  return wpClient().request<TData>(query, variables ?? ({} as TVars));
}

export const WP_ENDPOINT = WP_GRAPHQL_URL;
