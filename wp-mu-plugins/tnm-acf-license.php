<?php
/**
 * Plugin Name: Two Norths Meridian — ACF Pro license check
 * Description: Shows an admin warning if ACF_PRO_LICENSE isn't defined
 *              (set it in wp-mu-plugins/_secrets.php). ACF Pro reads the
 *              constant directly to activate and enable updates.
 */
defined('ABSPATH') || exit;

add_action('admin_notices', function () {
  if ( defined('ACF_PRO_LICENSE') && ACF_PRO_LICENSE ) return;
  if ( ! current_user_can('manage_options') ) return;
  echo '<div class="notice notice-warning"><p><strong>ACF Pro license missing.</strong> ';
  echo 'Add <code>define(\'ACF_PRO_LICENSE\', \'YOUR_KEY\');</code> to <code>wp-content/mu-plugins/_secrets.php</code>.</p></div>';
});
