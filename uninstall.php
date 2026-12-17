<?php
// Retain member records unless the site owner explicitly opts into removal.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
if ( defined( 'MEMBER_ATLAS_PURGE' ) && true === MEMBER_ATLAS_PURGE && ! is_multisite() ) {
    global $wpdb;
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'member_atlas' ) );
}
