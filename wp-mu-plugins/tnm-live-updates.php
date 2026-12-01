<?php
/**
 * Plugin Name: Two Norths Meridian — Live site updates
 * Description: Pushes WordPress edits to the live site without piling up
 *              full-site rebuilds.
 *
 * Two modes, picked automatically by which secrets are defined:
 *
 * 1. Page refresh (TNM_REVALIDATE_TOKEN defined) — the normal mode.
 *    The site's WordPress-driven pages are rendered on demand and cached on
 *    Vercel (ISR). Saving a page queues it, and right after the save
 *    finishes WordPress refreshes it by requesting it with the bypass token
 *    (live within a few seconds). Edits that show up on many pages
 *    (Perspectives articles, Site Settings) also queue a refresh of
 *    every page, which runs once, 90 seconds after the LAST such save, a few
 *    pages at a time so the server never gets flooded.
 *
 * 2. Batched rebuild (only TNM_VERCEL_DEPLOY_HOOK defined) — fallback.
 *    Every save pushes back a single full rebuild until 90 seconds after the
 *    last save, so a round of edits means one build that includes them all.
 *
 * Admins also get a "Refresh live site" item in the admin bar that queues a
 * refresh of every page (or a rebuild, in fallback mode).
 *
 * Secrets (in _secrets.php or a separate gitignored mu-plugin):
 *   - TNM_REVALIDATE_TOKEN   — same value as ISR_BYPASS_TOKEN on Vercel.
 *   - TNM_VERCEL_DEPLOY_HOOK — Vercel project → Settings → Git → Deploy Hooks.
 * Optional: TNM_SITE_URL (default https://two-norths-meridian.vercel.app).
 * Ported from the Plumbing Dept site's plumbing-vercel-deploy-hook.php.
 */
defined('ABSPATH') || exit;

const TNM_DEPLOY_POST_TYPES = ['page', 'perspective'];
// Post types whose content appears on more than their own page.
const TNM_SITEWIDE_POST_TYPES = ['perspective'];
const TNM_SWEEP_DELAY   = 90;   // seconds after the last save
const TNM_REBUILD_DELAY = 90;   // seconds after the last save (fallback mode)
const TNM_SWEEP_BATCH   = 6;    // pages refreshed per cron run
const TNM_COLLECT_SECONDS  = 2; // wait after a save for others in the same burst
const TNM_MAX_PAGE_REFRESH = 8; // more queued pages than this → one full refresh

function tnm_isr_enabled(): bool {
  return defined('TNM_REVALIDATE_TOKEN') && TNM_REVALIDATE_TOKEN;
}
// tnm_site_url() lives in tnm-admin.php (loaded first, alphabetically).

// ─── triggers ───────────────────────────────────────────────────────────────

// Core save (title, slug, status). ACF fields aren't stored yet at this point.
add_action('save_post', function ($post_id, $post) {
  if ( wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) ) return;
  if ( ! in_array($post->post_type, TNM_DEPLOY_POST_TYPES, true) ) return;
  if ( $post->post_status !== 'publish' ) return;
  tnm_content_changed($post);
}, 10, 2);

// ACF save runs after the fields are stored. Refresh again so the cached page
// has the new field values (pages are built almost entirely from ACF).
add_action('acf/save_post', function ($post_id) {
  if ( $post_id === 'options' || (is_string($post_id) && str_starts_with($post_id, 'options')) ) {
    tnm_queue_sitewide('acf:options');
    return;
  }
  $post = is_numeric($post_id) ? get_post((int) $post_id) : null;
  if ( ! $post || wp_is_post_revision($post) ) return;
  if ( ! in_array($post->post_type, TNM_DEPLOY_POST_TYPES, true) ) return;
  if ( $post->post_status !== 'publish' ) return;
  tnm_content_changed($post);
}, 20);

// Unpublishing or trashing something that was live.
add_action('transition_post_status', function ($new, $old, $post) {
  if ( $old !== 'publish' || $new === 'publish' ) return;
  if ( ! in_array($post->post_type, TNM_DEPLOY_POST_TYPES, true) ) return;
  tnm_content_changed($post, true);
}, 10, 3);

// Deleted outright (skipping the Trash, e.g. "Delete Permanently" or WP-CLI) while still live.
add_action('before_delete_post', function ($post_id, $post) {
  if ( ! $post || $post->post_status !== 'publish' ) return;
  if ( ! in_array($post->post_type, TNM_DEPLOY_POST_TYPES, true) ) return;
  tnm_content_changed($post, true);
}, 10, 2);

function tnm_content_changed(WP_Post $post, bool $sitewide = false): void {
  if ( ! empty($GLOBALS['tnm_suppress_refresh']) ) return; // bulk seeding: one refresh at the end instead
  $reason = $post->post_type . ':' . $post->ID;
  if ( ! tnm_isr_enabled() ) {
    tnm_queue_rebuild($reason);
    return;
  }
  tnm_queue_paths(tnm_paths_for($post));
  if ( $sitewide || in_array($post->post_type, TNM_SITEWIDE_POST_TYPES, true) ) {
    tnm_queue_sitewide($reason);
  }
}

/** Site paths (trailing slash, the canonical form) that show this post. */
function tnm_paths_for(WP_Post $post): array {
  switch ( $post->post_type ) {
    case 'page':
      // The sitemap too, so a newly published page is listed right away.
      if ( (int) get_option('page_on_front') === $post->ID ) return ['/', '/sitemap-0.xml'];
      return ['/' . trim(get_page_uri($post), '/') . '/', '/sitemap-0.xml'];
    case 'perspective':  return []; // shown on whichever pages list them: covered by the full refresh
    default:             return [];
  }
}

// ─── page refresh (ISR) ─────────────────────────────────────────────────────

/**
 * Ask Vercel to re-render these paths now. Called from WP-Cron only, with
 * blocking requests so pages render one at a time.
 */
function tnm_revalidate(array $paths, bool $blocking): array {
  $results = [];
  foreach ( array_unique($paths) as $path ) {
    $res = wp_remote_get( tnm_site_url() . $path, [
      'headers'     => [ 'x-prerender-revalidate' => TNM_REVALIDATE_TOKEN ],
      'blocking'    => $blocking,
      'timeout'     => $blocking ? 60 : 3,
      'redirection' => 0,
    ]);
    $code = $blocking ? (is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_response_code($res)) : 'sent';
    $results[$path] = $code;
    error_log("[tnm] refresh $path -> $code");
  }
  return $results;
}

/**
 * Saves never talk to Vercel while the editor waits (that made every save
 * slow and turned bulk edits into a flood of renders). They add the page to a
 * queue. Then, after WordPress has already sent "Saved" back to the browser
 * (fastcgi_finish_request), the same PHP process waits a moment to collect
 * any other saves in the burst (the block editor saves ACF fields in a second
 * request) and refreshes the queued pages one at a time. If many pages pile
 * up (bulk edits), it does one full refresh of every page instead.
 *
 * A WP-Cron event is also scheduled as a backup in case the after-response
 * step can't run; the server cron job runs WP-Cron every minute.
 */
function tnm_queue_paths(array $paths): void {
  if ( ! $paths ) return;
  $queue = get_option('tnm_refresh_queue', []);
  update_option('tnm_refresh_queue', array_values(array_unique(array_merge($queue, $paths))), false);
  if ( ! wp_next_scheduled('tnm_refresh_pages') ) {
    wp_schedule_single_event(time() + 60, 'tnm_refresh_pages');
  }
  if ( ! has_action('shutdown', 'tnm_refresh_after_response') ) {
    add_action('shutdown', 'tnm_refresh_after_response', 999);
  }
}

function tnm_refresh_after_response(): void {
  if ( ! function_exists('fastcgi_finish_request') ) return; // backup cron handles it
  fastcgi_finish_request();   // the editor gets its response now
  ignore_user_abort(true);
  @set_time_limit(180);
  tnm_process_refresh_queue();
}

function tnm_process_refresh_queue(): void {
  // One worker at a time; a save that arrives while one is running just adds
  // to the queue, and the running worker picks it up before it finishes.
  if ( get_transient('tnm_refresh_running') ) return;
  set_transient('tnm_refresh_running', 1, 180);
  sleep(TNM_COLLECT_SECONDS);
  for ( $round = 0; $round < 5; $round++ ) {
    $queue = get_option('tnm_refresh_queue', []);
    if ( ! $queue ) break;
    update_option('tnm_refresh_queue', [], false);
    if ( count($queue) > TNM_MAX_PAGE_REFRESH ) {
      error_log('[tnm] ' . count($queue) . ' pages queued, doing a full refresh instead');
      tnm_queue_sitewide('bulk');
      break;
    }
    tnm_revalidate($queue, true);
  }
  delete_transient('tnm_refresh_running');
}

add_action('tnm_refresh_pages', 'tnm_process_refresh_queue'); // backup path

/** (Re)start the 90-second countdown to a full refresh of every page. */
function tnm_queue_sitewide(string $reason): void {
  if ( ! empty($GLOBALS['tnm_suppress_refresh']) ) return;
  if ( ! tnm_isr_enabled() ) { tnm_queue_rebuild($reason); return; }
  wp_clear_scheduled_hook('tnm_sweep_start');
  wp_schedule_single_event(time() + TNM_SWEEP_DELAY, 'tnm_sweep_start');
  error_log("[tnm] full refresh queued ($reason)");
}

add_action('tnm_sweep_start', function () {
  // Refresh the sitemap first: it's the list of every page, and it picks up
  // newly published pages.
  tnm_revalidate(['/sitemap-0.xml'], true);
  $res = wp_remote_get(tnm_site_url() . '/sitemap-0.xml', ['timeout' => 30]);
  $xml = is_wp_error($res) ? '' : wp_remote_retrieve_body($res);
  preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);
  $paths = array_values(array_filter(array_map(fn($u) => wp_parse_url($u, PHP_URL_PATH), $m[1] ?? [])));
  if ( ! $paths ) { error_log('[tnm] full refresh: could not read sitemap'); return; }
  update_option('tnm_sweep_queue', $paths, false);
  wp_schedule_single_event(time(), 'tnm_sweep_batch');
});

add_action('tnm_sweep_batch', function () {
  $queue = get_option('tnm_sweep_queue', []);
  if ( ! $queue ) return;
  $batch = array_splice($queue, 0, TNM_SWEEP_BATCH);
  update_option('tnm_sweep_queue', $queue, false);
  tnm_revalidate($batch, true);
  if ( $queue ) wp_schedule_single_event(time() + 5, 'tnm_sweep_batch');
  else error_log('[tnm] full refresh done');
});

// ─── batched rebuild (fallback) ─────────────────────────────────────────────

/** (Re)start the 90-second countdown to one full rebuild. */
function tnm_queue_rebuild(string $reason): void {
  if ( ! defined('TNM_VERCEL_DEPLOY_HOOK') || ! TNM_VERCEL_DEPLOY_HOOK ) return; // local dev
  wp_clear_scheduled_hook('tnm_rebuild');
  wp_schedule_single_event(time() + TNM_REBUILD_DELAY, 'tnm_rebuild');
  error_log("[tnm] rebuild queued ($reason)");
}

add_action('tnm_rebuild', function () {
  wp_remote_post( TNM_VERCEL_DEPLOY_HOOK, [ 'blocking' => false, 'timeout' => 3 ] );
  error_log('[tnm] rebuild triggered');
});

// ─── admin bar: Refresh live site ───────────────────────────────────────────

add_action('admin_bar_menu', function ($bar) {
  if ( ! current_user_can('edit_pages') ) return;
  $pending = wp_next_scheduled('tnm_sweep_start') || wp_next_scheduled('tnm_rebuild') || wp_next_scheduled('tnm_refresh_pages') || get_option('tnm_sweep_queue') || get_option('tnm_refresh_queue');
  $bar->add_node([
    'id'    => 'tnm-refresh',
    'title' => $pending ? 'Live site: updating…' : 'Refresh live site',
    'href'  => wp_nonce_url(admin_url('admin-post.php?action=tnm_refresh'), 'tnm_refresh'),
    'meta'  => [ 'title' => 'Refresh every page on the live site (takes a minute or two)' ],
  ]);
}, 100);

add_action('admin_post_tnm_refresh', function () {
  if ( ! current_user_can('edit_pages') ) wp_die('Not allowed.');
  check_admin_referer('tnm_refresh');
  tnm_queue_sitewide('admin bar');
  wp_safe_redirect( wp_get_referer() ?: admin_url() );
  exit;
});
