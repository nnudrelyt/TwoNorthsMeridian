<?php
/**
 * Plugin Name: Two Norths Meridian — Admin tidy-up
 * Description: WordPress here only manages content; the public site is the
 *              Astro front end on Vercel. This keeps the admin focused:
 *   - hides Posts and Comments (unused)
 *   - pages are built from blocks, so the classic content editor is hidden
 *   - "View page" / permalinks point at the live site, not this server
 *   - visitors who land on this server's front end are sent to the live site
 */
defined('ABSPATH') || exit;

function tnm_site_url(): string {
  return rtrim(defined('TNM_SITE_URL') ? TNM_SITE_URL : 'https://two-norths-meridian.vercel.app', '/');
}

// ─── unused menus ──────────────────────────────────────────────────────────
add_action('admin_menu', function () {
  remove_menu_page('edit.php');          // Posts
  remove_menu_page('edit-comments.php'); // Comments
}, 999);
add_action('admin_bar_menu', function ($bar) {
  $bar->remove_node('comments');
  $bar->remove_node('new-post');
}, 999);
add_action('init', function () {
  remove_post_type_support('post', 'comments');
  remove_post_type_support('page', 'comments');
  // Pages are built from blocks (Page content); the content editor is unused.
  remove_post_type_support('page', 'editor');
}, 100);
add_filter('comments_open', '__return_false', 20);
add_filter('use_block_editor_for_post_type', function ($use, $type) {
  return $type === 'page' ? false : $use;
}, 10, 2);

// ─── links point at the live site ──────────────────────────────────────────
// Admin screens only: WPGraphQL derives page URIs from permalinks, so they must stay untouched there.
function tnm_to_live(string $url): string {
  if ( ! is_admin() || wp_doing_ajax() ) return $url;
  $home = rtrim(home_url(), '/');
  return str_starts_with($url, $home) ? tnm_site_url() . substr($url, strlen($home)) : $url;
}
add_filter('page_link', fn($url) => tnm_to_live($url), 20);
add_filter('preview_page_link', fn($url) => $url, 20); // previews stay on WP (not used)

// ─── this server's front end redirects to the live site ───────────────────
add_action('template_redirect', function () {
  if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) return;
  if ( defined('REST_REQUEST') || defined('GRAPHQL_REQUEST') ) return;
  if ( is_user_logged_in() && isset($_GET['preview']) ) return;
  $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
  wp_redirect(tnm_site_url() . $path, 301);
  exit;
});

// Login page logo links to the live site, not WordPress.org.
add_filter('login_headerurl', fn() => tnm_site_url());
