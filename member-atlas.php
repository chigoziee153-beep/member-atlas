<?php
/**
 * Plugin Name: Member Atlas
 * Description: A searchable, opt-in member directory with profile moderation.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Chigozie Emmanuel
 * License: GPL-2.0-or-later
 * Text Domain: member-atlas
 */
namespace MemberAtlas;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/screens.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\install' );
add_shortcode( 'member_atlas', __NAMESPACE__ . '\\directory_view' );
add_shortcode( 'member_atlas_profile', __NAMESPACE__ . '\\profile_view' );
add_action( 'admin_post_atlas_change', __NAMESPACE__ . '\\handle_change' );
add_action( 'deleted_user', __NAMESPACE__ . '\\remove_profile' );
add_action( 'admin_menu', function () {
    add_users_page( 'Member Atlas', 'Member Atlas', 'manage_options', 'member-atlas', __NAMESPACE__ . '\\moderation' );
} );
add_action( 'wp_enqueue_scripts', function () {
    $page = get_post();
    if ( $page && str_contains( $page->post_content, '[member_atlas' ) ) {
        wp_enqueue_style( 'member-atlas', plugins_url( 'assets/atlas.css', __FILE__ ), [], '1.0.0' );
    }
} );

function handle_change(): void {
    if ( ! is_user_logged_in() || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
        wp_die( 'Sign in and use the form.', '', [ 'response' => 403 ] );
    }
    check_admin_referer( 'atlas_change' );
    $data = wp_unslash( $_POST );
    $result = change( $data );
    if ( is_wp_error( $result ) ) {
        wp_die( esc_html( $result->get_error_message() ), 'Member Atlas', [ 'response' => 400, 'back_link' => true ] );
    }
    $back = wp_get_referer() ?: home_url( '/' );
    wp_safe_redirect( add_query_arg( 'atlas_result', $result, $back ), 303 );
    exit;
}
