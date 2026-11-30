<?php
/**
 * Plugin Name: Two Norths Meridian — Contact form endpoint
 * Description: Receives the site's inquiry form (proxied by the Astro
 *              front end at /api/contact), saves each one under Contact in
 *              wp-admin, and emails the notify list.
 *
 * Secrets (wp-mu-plugins/_secrets.php, never committed):
 *   - TNM_CONTACT_SHARED_SECRET — must equal WP_PROXY_SECRET on Vercel.
 *   - TNM_NOTIFY_EMAIL — who gets each inquiry. A comma-separated list,
 *     e.g. 'julio@…, jules@…'.
 * Same design as the Plumbing Dept site's plumbing-contact-form.php.
 */
defined('ABSPATH') || exit;

// ─── where submissions are kept ────────────────────────────────────────────
add_action('init', function () {
  register_post_type('contact_submission', [
    'labels' => [
      'name'          => 'Inquiries',
      'singular_name' => 'Inquiry',
      'all_items'     => 'All inquiries',
      'menu_name'     => 'Contact',
    ],
    'public'              => false,
    'show_ui'             => true,
    'show_in_menu'        => true,
    'menu_position'       => 26,
    'menu_icon'           => 'dashicons-email-alt',
    'capability_type'     => 'post',
    'capabilities'        => [ 'create_posts' => 'do_not_allow' ], // inquiries only arrive from the site
    'map_meta_cap'        => true,
    'supports'            => ['title'],
    'show_in_rest'        => false,
    'exclude_from_search' => true,
    'has_archive'         => false,
  ]);
});

add_filter('manage_contact_submission_posts_columns', function ($cols) {
  return [ 'cb' => $cols['cb'] ?? '', 'title' => 'Name', 'email' => 'Email', 'date' => 'Received' ];
});
add_action('manage_contact_submission_posts_custom_column', function ($col, $post_id) {
  echo esc_html(get_post_meta($post_id, $col, true));
}, 10, 2);

add_action('add_meta_boxes', function () {
  add_meta_box('tnm_submission_details', 'Inquiry', function ($post) {
    echo '<dl style="line-height:1.6;">';
    foreach (['email' => 'Email', 'message' => 'Message', 'page' => 'Sent from'] as $key => $label) {
      $v = get_post_meta($post->ID, $key, true);
      if ($v) printf('<dt><strong>%s</strong></dt><dd style="margin:0 0 .75rem 0;">%s</dd>', esc_html($label), nl2br(esc_html($v)));
    }
    echo '</dl>';
  }, 'contact_submission', 'normal', 'high');
});

// ─── REST endpoint ─────────────────────────────────────────────────────────
add_action('rest_api_init', function () {
  register_rest_route('tnm/v1', '/contact', [
    'methods'             => 'POST',
    'permission_callback' => '__return_true', // checked with the shared secret below
    'callback'            => 'tnm_handle_contact',
  ]);
});

function tnm_notify_recipients(): array {
  $raw = defined('TNM_NOTIFY_EMAIL') ? TNM_NOTIFY_EMAIL : get_option('admin_email');
  $list = is_array($raw) ? $raw : explode(',', (string) $raw);
  return array_values(array_filter(array_map('sanitize_email', array_map('trim', $list)), 'is_email'));
}

function tnm_handle_contact(WP_REST_Request $request) {
  // Refuse to operate without the shared secret: fails closed.
  if ( ! defined('TNM_CONTACT_SHARED_SECRET') || ! TNM_CONTACT_SHARED_SECRET ) {
    error_log('[tnm] TNM_CONTACT_SHARED_SECRET not configured — refusing submission');
    return new WP_REST_Response(['error' => 'server_misconfigured'], 503);
  }

  $body = $request->get_json_params() ?: $request->get_body_params();

  if ( ! hash_equals(TNM_CONTACT_SHARED_SECRET, (string) ($body['_secret'] ?? '')) ) {
    return new WP_REST_Response(['error' => 'unauthorized'], 401);
  }

  // Spam trap: a hidden field people never see but bots fill in.
  if ( ! empty($body['_company']) ) {
    return new WP_REST_Response(['ok' => true], 200);
  }

  $name    = sanitize_text_field($body['name'] ?? '');
  $email   = sanitize_email($body['email'] ?? '');
  $message = sanitize_textarea_field($body['message'] ?? '');
  $page    = sanitize_text_field($body['page'] ?? '');
  if ( ! $name || ! $email || ! $message ) {
    return new WP_REST_Response([
      'error'  => 'missing_required_fields',
      'fields' => array_keys(array_filter(['name' => ! $name, 'email' => ! $email, 'message' => ! $message])),
    ], 422);
  }
  if ( ! is_email($email) ) {
    return new WP_REST_Response(['error' => 'invalid_email'], 422);
  }

  $post_id = wp_insert_post([
    'post_type'   => 'contact_submission',
    'post_status' => 'publish',
    'post_title'  => $name,
    'meta_input'  => [
      'email'        => $email,
      'message'      => $message,
      'page'         => $page,
      'submitted_at' => current_time('mysql'),
    ],
  ], true);

  if ( is_wp_error($post_id) ) {
    error_log('[tnm] contact submission failed: ' . $post_id->get_error_message());
    return new WP_REST_Response(['error' => 'storage_failed'], 500);
  }

  $to = tnm_notify_recipients();
  if ( $to ) {
    $subject = sprintf('[Two Norths Meridian] New inquiry from %s', $name);
    $lines = [
      'New inquiry from the Two Norths Meridian website',
      '',
      "Name:  $name",
      "Email: $email",
      '',
      $message,
      '',
      'Reply to this email to answer them directly.',
      'All inquiries: ' . admin_url('edit.php?post_type=contact_submission'),
    ];
    $sent = wp_mail($to, $subject, implode("\n", $lines), ['Reply-To: ' . $name . ' <' . $email . '>']);
    if ( ! $sent ) error_log('[tnm] inquiry saved but email failed to send (id ' . $post_id . ')');
  }

  return new WP_REST_Response(['ok' => true], 200);
}
