<?php
/**
 * Plugin Name: Two Norths Meridian — Secrets (example)
 *
 * Copy to `_secrets.php` in the server's wp-content/mu-plugins and fill in
 * the real values. `_secrets.php` is gitignored. The leading underscore makes
 * WordPress load it before the other mu-plugins (alphabetical order).
 */
defined('ABSPATH') || exit;

// ACF Pro license key (advancedcustomfields.com → My Account).
if ( ! defined('ACF_PRO_LICENSE') ) define('ACF_PRO_LICENSE', 'REPLACE_WITH_ACF_PRO_LICENSE_KEY');

// Contact form shared secret. Must equal WP_PROXY_SECRET on Vercel.
// Generate with: openssl rand -hex 32
if ( ! defined('TNM_CONTACT_SHARED_SECRET') ) define('TNM_CONTACT_SHARED_SECRET', 'REPLACE_WITH_64_HEX_CHARS');

// Who receives each inquiry (comma-separated). Add hello@ once that inbox exists.
if ( ! defined('TNM_NOTIFY_EMAIL') ) define('TNM_NOTIFY_EMAIL', 'julio@REPLACE, jules@REPLACE');

// The public site. Change when the domain moves to twonorthsmeridian.com.
if ( ! defined('TNM_SITE_URL') ) define('TNM_SITE_URL', 'https://two-norths-meridian.vercel.app');

// Fallback mode only (when per-page refresh is off): Vercel → Settings → Git → Deploy Hooks.
// if ( ! defined('TNM_VERCEL_DEPLOY_HOOK') ) define('TNM_VERCEL_DEPLOY_HOOK', 'https://api.vercel.com/v1/integrations/deploy/…');

// Per-page refresh (ISR) lives in its own file, _revalidate-secret.php, so it
// can be switched on at cutover by uploading one file:
//   <?php defined('ABSPATH') || exit;
//   define('TNM_REVALIDATE_TOKEN', '<same value as ISR_BYPASS_TOKEN on Vercel>');
