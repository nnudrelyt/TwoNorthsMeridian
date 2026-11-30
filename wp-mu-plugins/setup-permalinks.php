<?php
/**
 * Plugin Name: Two Norths Meridian — Pretty permalinks
 * Description: Sets permalink_structure to /%postname%/ so pages and posts get
 *              clean URIs (e.g., /about/ instead of /?page_id=N). Required for
 *              WPGraphQL URI lookups to work.
 */
defined('ABSPATH') || exit;
add_action('init', function() {
  if ( get_option('permalink_structure') !== '/%postname%/' ) {
    update_option('permalink_structure', '/%postname%/');
    if ( function_exists('flush_rewrite_rules') ) {
      flush_rewrite_rules(false);
    }
  }
}, 5);
