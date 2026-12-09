<?php
/**
 * Plugin Name: Two Norths Meridian — ACF field groups
 * Description: Site Settings, the Perspective fields, and the page blocks
 *              (ACF flexible content) the client builds pages from.
 *              Code-first, so the schema is version-controlled and identical
 *              on every server. Nothing is edited in the ACF UI.
 *
 * Everything is exposed to WPGraphQL with camelCase names that match the
 * Astro front end (src/lib/wp/queries.ts, src/lib/data.ts).
 *
 * IMPORTANT: upload this file to the server BEFORE pushing front-end code
 * that queries a new field. WordPress rejects queries for fields it doesn't
 * know, and the page render fails. See docs/runbook.md.
 *
 * GraphQL rule: two layouts may not share a field name with different types
 * (e.g. `lead` as text in one layout and a repeater in another).
 */
defined('ABSPATH') || exit;

add_action('acf/init', function () {
  if ( ! function_exists('acf_add_local_field_group') ) return;

  // Shorthand for a GraphQL-exposed field. $k = unique key suffix.
  $f = function (string $k, string $name, string $label, string $type = 'text', array $extra = []) {
    return array_merge([
      'key' => "field_tnm_{$k}", 'name' => $name, 'label' => $label, 'type' => $type, 'show_in_graphql' => 1,
    ], $extra);
  };
  $link_group = function (string $k, string $label) use ($f) {
    return $f($k, 'cta', $label, 'group', [
      'graphql_field_name' => 'cta',
      'sub_fields' => [
        $f("{$k}_label", 'label', 'Button text'),
        $f("{$k}_href", 'href', 'Link', 'text', [
          'instructions' => 'A section on the home page (#contact), a page on this site (/about/), or a full web address.',
        ]),
      ],
    ]);
  };
  $anchor = function (string $k, string $default = '') use ($f) {
    return $f("{$k}_anchor", 'anchorId', 'Section ID (for menu links)', 'text', [
      'default_value' => $default,
      'instructions'  => 'Lowercase, no spaces (e.g. who-we-are). The menu links to it as #who-we-are. Optional.',
      'wrapper'       => [ 'width' => 50 ],
    ]);
  };
  $background = function (string $k, string $default) use ($f) {
    return $f("{$k}_bg", 'background', 'Background', 'select', [
      'choices' => [ 'paper' => 'Light', 'paper-2' => 'Light lavender', 'deep' => 'Deep purple', 'deeper' => 'Darkest purple' ],
      'default_value' => $default, 'wrapper' => [ 'width' => 50 ],
    ]);
  };
  $plain_wysiwyg = [ 'tabs' => 'all', 'toolbar' => 'basic', 'media_upload' => 0 ];

  // ─────────────────────────────────────────────────────────────────────
  // Site Settings (options page)
  // ─────────────────────────────────────────────────────────────────────
  if ( function_exists('acf_add_options_page') ) {
    acf_add_options_page([
      'page_title' => 'Site Settings',
      'menu_title' => 'Site Settings',
      'menu_slug'  => 'tnm-site-settings',
      'capability' => 'edit_pages',
      'icon_url'   => 'dashicons-admin-site-alt3',
      'position'   => 3,
      'redirect'   => false,
      'show_in_graphql' => true,
      'graphql_field_name' => 'siteOptions',
    ]);
  }

  acf_add_local_field_group([
    'key' => 'group_tnm_site', 'title' => 'Site Settings',
    'show_in_graphql' => 1, 'graphql_field_name' => 'siteFields',
    'location' => [[[ 'param' => 'options_page', 'operator' => '==', 'value' => 'tnm-site-settings' ]]],
    'fields' => [
      $f('site_tab_brand', '', 'Brand', 'tab'),
      $f('site_brand_name', 'brandName', 'Brand name', 'text', [ 'required' => 1, 'instructions' => 'Type ™ at the end and it is set small and raised automatically.' ]),
      $f('site_brand_sub', 'brandSub', 'Line under the brand name'),
      $f('site_footer', 'footerText', 'Footer text'),
      $f('site_tab_menu', '', 'Menu', 'tab'),
      $f('site_nav', 'nav', 'Menu links', 'repeater', [
        'layout' => 'table', 'button_label' => 'Add link',
        'sub_fields' => [
          $f('site_nav_label', 'label', 'Label'),
          $f('site_nav_href', 'href', 'Link', 'text', [ 'instructions' => '#section-id, /page/, or https://…' ]),
          $f('site_nav_button', 'isButton', 'Show as button', 'true_false', [ 'ui' => 1 ]),
        ],
      ]),
      $f('site_tab_contact', '', 'Contact', 'tab'),
      $f('site_email', 'email', 'Public email address', 'email', [ 'instructions' => 'Shown under the contact form. (Form notifications go to the addresses set on the server.)' ]),
      $f('site_linkedin', 'linkedin', 'LinkedIn page', 'url', [ 'instructions' => 'Full company page address. Shown as a LinkedIn link in the footer; leave empty to hide it.' ]),
      $f('site_tab_seo', '', 'Search & sharing', 'tab'),
      $f('site_meta_title', 'metaTitle', 'Home page title (browser tab and search results)'),
      $f('site_meta_desc', 'metaDescription', 'Default description (search results)', 'textarea', [ 'rows' => 2, 'maxlength' => 300 ]),
      $f('site_og_image', 'ogImage', 'Sharing image (link previews)', 'image', [ 'return_format' => 'array', 'preview_size' => 'medium', 'instructions' => '1200 × 630 px works best.' ]),
    ],
  ]);

  // ─────────────────────────────────────────────────────────────────────
  // Perspective (articles listed by the Perspectives block)
  // ─────────────────────────────────────────────────────────────────────
  acf_add_local_field_group([
    'key' => 'group_tnm_perspective', 'title' => 'Article details',
    'show_in_graphql' => 1, 'graphql_field_name' => 'perspectiveFields',
    'location' => [[[ 'param' => 'post_type', 'operator' => '==', 'value' => 'perspective' ]]],
    'position' => 'acf_after_title',
    'fields' => [
      $f('p_url', 'url', 'Article link', 'url', [ 'required' => 1, 'instructions' => 'Where the title links (opens in a new tab).' ]),
      $f('p_source', 'source', 'Source line', 'text', [ 'instructions' => 'e.g. Fast Company, May 21, 2026' ]),
      $f('p_secondary_label', 'secondaryLabel', 'Second link text (optional)', 'text', [ 'wrapper' => [ 'width' => 50 ], 'instructions' => 'e.g. Also on juliomarioottino.com' ]),
      $f('p_secondary_url', 'secondaryUrl', 'Second link (optional)', 'url', [ 'wrapper' => [ 'width' => 50 ] ]),
      $f('p_author', 'author', 'Author', 'select', [
        'choices' => [ 'julio' => 'Julio M. Ottino', 'jules' => 'Jules Ottino-Löffler', 'alicia' => 'Alicia Löffler', 'bertrand' => 'Bertrand Ottino-Löffler', 'other' => 'Other' ],
        'default_value' => 'julio',
      ]),
    ],
  ]);

  // ─────────────────────────────────────────────────────────────────────
  // Page blocks
  // ─────────────────────────────────────────────────────────────────────
  acf_add_local_field_group([
    'key' => 'group_tnm_page', 'title' => 'Page content',
    'show_in_graphql' => 1, 'graphql_field_name' => 'pageFields',
    'location' => [[[ 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ]]],
    'position' => 'acf_after_title', 'style' => 'seamless',
    'fields' => [
      $f('page_meta_desc', 'metaDescription', 'Search description (optional)', 'textarea', [
        'rows' => 2, 'maxlength' => 300, 'instructions' => 'Shown in search results. Leave empty to use the default from Site Settings.',
      ]),
      $f('page_layout', 'pageLayout', 'Blocks', 'flexible_content', [
        'graphql_field_name' => 'pageLayout',
        'button_label' => 'Add block',
        'layouts' => [

          // ── Compass hero (home page opener) ──────────────────────────
          [
            'key' => 'layout_tnm_hero_compass', 'name' => 'heroCompass', 'label' => 'Compass hero', 'display' => 'block',
            'sub_fields' => [
              $f('hero_title', 'title', 'Title', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $f('hero_subtitle', 'subtitle', 'Second line', 'text', [ 'wrapper' => [ 'width' => 50 ], 'instructions' => 'Set in italic purple under the title. A trailing ™ is set small.' ]),
              $f('hero_tagline', 'taglineLines', 'Tagline', 'repeater', [
                'layout' => 'table', 'button_label' => 'Add phrase', 'instructions' => 'Each phrase stays on one line when it can.',
                'sub_fields' => [ $f('hero_tagline_text', 'text', 'Phrase') ],
              ]),
              $f('hero_question', 'question', 'Question', 'textarea', [ 'rows' => 2, 'new_lines' => '', 'instructions' => 'Press Enter where the line should break.' ]),
              $f('hero_names', 'nameLines', 'Small lines', 'repeater', [
                'layout' => 'table', 'button_label' => 'Add line',
                'sub_fields' => [ $f('hero_names_text', 'text', 'Line') ],
              ]),
              $link_group('hero_cta', 'Button'),
            ],
          ],

          // ── Text section (heading + lead + body, optional strengths) ──
          [
            'key' => 'layout_tnm_prose', 'name' => 'prose', 'label' => 'Text section', 'display' => 'block',
            'sub_fields' => [
              $f('prose_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('prose'),
              $f('prose_lead', 'lead', 'Lead (large text)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('prose_belief', 'belief', 'Highlight line (purple)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('prose_body', 'body', 'Body', 'wysiwyg', $plain_wysiwyg),
              $f('prose_framework', 'frameworkHeading', 'Strengths heading (optional)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('prose_strengths', 'strengths', 'Strengths (optional)', 'repeater', [
                'layout' => 'block', 'button_label' => 'Add strength', 'instructions' => 'Shown three across. Colour bars cycle purple, orange, blue.',
                'sub_fields' => [
                  $f('prose_strength_title', 'title', 'Title'),
                  $f('prose_strength_body', 'body', 'Text', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
                ],
              ]),
            ],
          ],

          // ── Process steps (dark band with the animated loop) ──────────
          [
            'key' => 'layout_tnm_steps', 'name' => 'processSteps', 'label' => 'Process steps', 'display' => 'block',
            'sub_fields' => [
              $f('steps_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('steps'),
              $f('steps_lead', 'lead', 'Lead (large text)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('steps_intro', 'intro', 'Intro line', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('steps_steps', 'steps', 'Steps', 'repeater', [
                'layout' => 'block', 'button_label' => 'Add step', 'min' => 1, 'instructions' => 'Three steps fit one row on wide screens.',
                'sub_fields' => [
                  $f('steps_step_title', 'title', 'Title'),
                  $f('steps_step_body', 'body', 'Text', 'textarea', [ 'rows' => 3, 'new_lines' => '' ]),
                ],
              ]),
            ],
          ],

          // ── Team ─────────────────────────────────────────────────────
          [
            'key' => 'layout_tnm_team', 'name' => 'team', 'label' => 'Team', 'display' => 'block',
            'sub_fields' => [
              $f('team_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('team'),
              $f('team_partners', 'partners', 'Founding Partners (with photo)', 'repeater', [
                'layout' => 'block', 'button_label' => 'Add partner', 'collapsed' => 'field_tnm_team_partner_name',
                'sub_fields' => [
                  $f('team_partner_portrait', 'portrait', 'Photo', 'image', [ 'return_format' => 'array', 'preview_size' => 'thumbnail', 'instructions' => 'Square, at least 320 × 320 px. Shown in a circle.' ]),
                  $f('team_partner_name', 'name', 'Name', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
                  $f('team_partner_role', 'role', 'Title', 'text', [ 'wrapper' => [ 'width' => 50 ] ]),
                  $f('team_partner_focus', 'focus', 'Focus areas'),
                  $f('team_partner_bio', 'bio', 'Bio', 'wysiwyg', $plain_wysiwyg + [ 'instructions' => 'On phones only the first paragraph shows, with a "See more" link.' ]),
                ],
              ]),
              $f('team_advisors', 'advisors', 'Advisors (no photo, smaller)', 'repeater', [
                'layout' => 'block', 'button_label' => 'Add advisor', 'collapsed' => 'field_tnm_team_advisor_name',
                'sub_fields' => [
                  $f('team_advisor_name', 'name', 'Name', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
                  $f('team_advisor_role', 'role', 'Title', 'text', [ 'wrapper' => [ 'width' => 50 ] ]),
                  $f('team_advisor_bio', 'bio', 'Bio', 'wysiwyg', $plain_wysiwyg),
                ],
              ]),
            ],
          ],

          // ── Statement (light lavender band, "Why us") ────────────────
          [
            'key' => 'layout_tnm_statement', 'name' => 'statement', 'label' => 'Statement', 'display' => 'block',
            'sub_fields' => [
              $f('stmt_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('stmt'),
              $f('stmt_lead', 'lead', 'Lead (large text)', 'textarea', [ 'rows' => 3, 'new_lines' => '' ]),
              $f('stmt_paragraphs', 'paragraphs', 'Paragraphs', 'repeater', [
                'layout' => 'table', 'button_label' => 'Add paragraph',
                'sub_fields' => [
                  $f('stmt_para_text', 'text', 'Text', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
                  $f('stmt_para_hl', 'highlight', 'Italic purple', 'true_false', [ 'ui' => 1, 'wrapper' => [ 'width' => 15 ] ]),
                ],
              ]),
            ],
          ],

          // ── Perspectives (list of Perspective posts) ─────────────────
          [
            'key' => 'layout_tnm_perspectives', 'name' => 'perspectives', 'label' => 'Perspectives list', 'display' => 'block',
            'sub_fields' => [
              $f('persp_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('persp'),
              $f('persp_limit', 'limit', 'How many to show (0 = all)', 'number', [ 'default_value' => 0, 'min' => 0, 'instructions' => 'Articles are managed under Perspectives in the menu; drag to reorder there.' ]),
            ],
          ],

          // ── Contact (dark band with the inquiry form) ────────────────
          [
            'key' => 'layout_tnm_contact', 'name' => 'contact', 'label' => 'Contact form', 'display' => 'block',
            'sub_fields' => [
              $f('contact_heading', 'heading', 'Heading', 'text', [ 'required' => 1, 'wrapper' => [ 'width' => 50 ] ]),
              $anchor('contact'),
              $f('contact_lead', 'lead', 'Lead (large text)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $f('contact_name_label', 'nameLabel', 'Name field label', 'text', [ 'default_value' => 'Name', 'wrapper' => [ 'width' => 33 ] ]),
              $f('contact_email_label', 'emailLabel', 'Email field label', 'text', [ 'default_value' => 'Email', 'wrapper' => [ 'width' => 33 ] ]),
              $f('contact_msg_label', 'messageLabel', 'Message field label', 'text', [ 'default_value' => 'Message', 'wrapper' => [ 'width' => 34 ] ]),
              $f('contact_button', 'buttonLabel', 'Button text', 'text', [ 'default_value' => 'Send', 'wrapper' => [ 'width' => 50 ] ]),
              $f('contact_email_line', 'emailLine', 'Text before the email address', 'text', [ 'wrapper' => [ 'width' => 50 ], 'instructions' => 'The address itself comes from Site Settings.' ]),
            ],
          ],

          // ── Rich text (general purpose, for new pages) ───────────────
          [
            'key' => 'layout_tnm_rich_text', 'name' => 'richText', 'label' => 'Rich text', 'display' => 'block',
            'sub_fields' => [
              $f('rt_heading', 'heading', 'Heading', 'text', [ 'required' => 1 ]),
              $anchor('rt'),
              $background('rt', 'paper'),
              $f('rt_body', 'body', 'Text', 'wysiwyg', [ 'tabs' => 'all', 'toolbar' => 'full', 'media_upload' => 0 ]),
            ],
          ],

          // ── Call to action (general purpose, for new pages) ──────────
          [
            'key' => 'layout_tnm_cta_band', 'name' => 'ctaBand', 'label' => 'Call to action', 'display' => 'block',
            'sub_fields' => [
              $f('cta_heading', 'heading', 'Heading', 'text', [ 'required' => 1 ]),
              $anchor('cta'),
              $background('cta', 'deep'),
              $f('cta_body', 'body', 'Text (large)', 'textarea', [ 'rows' => 2, 'new_lines' => '' ]),
              $link_group('cta_btn', 'Button'),
            ],
          ],
        ],
      ]),
    ],
  ]);
});

// Expose Pages to WPGraphQL. (The Perspective post type sets this itself.)
add_filter('register_post_type_args', function ($args, $post_type) {
  if ( $post_type === 'page' ) {
    $args['show_in_graphql']     = true;
    $args['graphql_single_name'] = 'page';
    $args['graphql_plural_name'] = 'pages';
  }
  return $args;
}, 10, 2);

// Collapsed blocks show their heading ("Team — Who we are") so long pages are easy to scan.
add_filter('acf/fields/flexible_content/layout_title/name=pageLayout', function ($title, $field, $layout, $i) {
  $heading = get_sub_field('heading') ?: get_sub_field('title');
  return $heading ? $title . ' — <em>' . esc_html(wp_strip_all_tags($heading)) . '</em>' : $title;
}, 10, 4);
