<?php
/**
 * Plugin Name: Two Norths Meridian — Post types
 * Description: "Perspectives": articles and essays listed by the Perspectives
 *              block. Each one links out to where it was published. Drag to
 *              reorder (Order field / menu order); the site shows them in
 *              that order.
 */
defined('ABSPATH') || exit;

add_action('init', function () {
  register_post_type('perspective', [
    'labels' => [
      'name'          => 'Perspectives',
      'singular_name' => 'Perspective',
      'add_new_item'  => 'Add article',
      'edit_item'     => 'Edit article',
      'all_items'     => 'All articles',
      'menu_name'     => 'Perspectives',
    ],
    // Public so WPGraphQL serves it to the site, but no page of its own: it links out.
    'public'              => true,
    'publicly_queryable'  => false,
    'rewrite'             => false,
    'query_var'           => false,
    'show_ui'             => true,
    'show_in_menu'        => true,
    'menu_position'       => 21,
    'menu_icon'           => 'dashicons-media-document',
    'supports'            => ['title', 'page-attributes'],
    'hierarchical'        => false,
    'show_in_rest'        => false,
    'show_in_graphql'     => true,
    'graphql_single_name' => 'perspective',
    'graphql_plural_name' => 'perspectives',
    'exclude_from_search' => true,
    'has_archive'         => false,
  ]);
});

// List them in the order they appear on the site.
add_action('pre_get_posts', function ($q) {
  if ( is_admin() && $q->is_main_query() && $q->get('post_type') === 'perspective' && ! $q->get('orderby') ) {
    $q->set('orderby', 'menu_order');
    $q->set('order', 'ASC');
  }
});
