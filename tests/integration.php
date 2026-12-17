<?php
// Run with wp eval-file tests/integration.php on a disposable WordPress site.
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || ! defined( 'ATLAS_TEST' ) || ! ATLAS_TEST ) {
    exit( "Disposable sites only. Set ATLAS_TEST to true in wp-config.php.\n" );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
$check = static function ( $ok, $name ) {
    if ( ! $ok ) {
        throw new RuntimeException( 'Failed: ' . $name );
    }
    echo "PASS $name\n";
};
$ids = [];
$create = static function ( $role ) use ( &$ids ) {
    $id = wp_insert_user( [ 'user_login' => 'atlas_' . wp_generate_password( 14, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => $role ] );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( $id->get_error_message() );
    }
    $ids[] = $id;
    return $id;
};
try {
    $admin = $create( 'administrator' );
    $owner = $create( 'subscriber' );
    $other = $create( 'subscriber' );
    $data = [ 'operation' => 'submit', 'full_name' => 'AtlasSample Ada', 'city' => 'Lagos', 'specialty' => 'Architect', 'bio' => 'Studio <script>bad()</script>', 'consent' => 'yes' ];
    wp_set_current_user( 0 );
    $check( is_wp_error( MemberAtlas\change( $data ) ), 'Anonymous change blocked' );
    $check( str_contains( do_shortcode( '[member_atlas_profile]' ), 'Sign in' ), 'Login link' );
    wp_set_current_user( $owner );
    $check( is_wp_error( MemberAtlas\change( [ 'consent' => '' ] + $data ) ), 'Consent required' );
    $check( is_wp_error( MemberAtlas\change( [ 'website' => 'javascript:alert(1)' ] + $data ) ), 'URL validation' );
    $check( is_wp_error( MemberAtlas\change( [ 'city' => str_repeat( 'a', 61 ) ] + $data ) ), 'Length validation' );
    $check( 'pending' === MemberAtlas\change( $data ), 'Profile submitted' );
    $first = MemberAtlas\profile( $owner );
    $check( ! str_contains( $first->bio, '<script' ), 'Markup stripped' );
    $check( 0 === MemberAtlas\search( 'AtlasSample', '', 1 )['count'], 'Pending hidden' );
    $check( str_contains( do_shortcode( '[member_atlas_profile]' ), '_wpnonce' ), 'Profile form nonce' );
    $review = [ 'operation' => 'approve', 'member' => (string) $owner, 'revision' => $first->revision ];
    $check( is_wp_error( MemberAtlas\change( $review ) ), 'Self-approval blocked' );
    wp_set_current_user( $other );
    $check( is_wp_error( MemberAtlas\change( [ 'operation' => 'delete' ] + $review ) ) && MemberAtlas\profile( $owner ), 'Other member cannot delete listing' );
    wp_set_current_user( $admin );
    ob_start();
    MemberAtlas\moderation();
    $check( str_contains( ob_get_clean(), 'AtlasSample Ada' ), 'Admin review queue' );
    $check( 'approved' === MemberAtlas\change( $review ), 'Approval' );
    $check( 1 === MemberAtlas\search( 'AtlasSample', 'Lagos', 1 )['count'], 'Name and city' );
    $check( 0 === MemberAtlas\search( 'AtlasSample%', '', 1 )['count'], 'Literal wildcard' );
    $check( 0 === MemberAtlas\search( 'AtlasSample', 'London', 1 )['count'], 'Wrong city' );
    wp_set_current_user( $owner );
    $check( 'pending' === MemberAtlas\change( [ 'revision' => MemberAtlas\profile( $owner )->revision, 'bio' => 'Updated' ] + $data ), 'Edit requires fresh review' );
    wp_set_current_user( $admin );
    $check( is_wp_error( MemberAtlas\change( $review ) ), 'Stale approval blocked' );
    $review['revision'] = MemberAtlas\profile( $owner )->revision;
    $check( 'rejected' === MemberAtlas\change( [ 'operation' => 'reject' ] + $review ), 'Reject' );
    $check( ! str_contains( do_shortcode( '[member_atlas]' ), 'AtlasSample Ada' ), 'Rejected hidden' );
    wp_set_current_user( $owner );
    $check( 'deleted' === MemberAtlas\change( [ 'operation' => 'delete', 'revision' => MemberAtlas\profile( $owner )->revision ] ) && get_userdata( $owner ), 'Remove profile without deleting account' );
    $samples = [
        [ 'Ada Okafor', 'Lagos', 'Architect', 'I design compact homes with shaded courtyards and space for growing families.' ],
        [ 'Daniel Musa', 'Abuja', 'Surveyor', 'I prepare condition reports for residential buyers before they commit to a purchase.' ],
        [ 'Ife Bello', 'Lagos', 'Interior designer', 'I help owners turn older flats into bright, practical spaces for long-term tenants.' ],
        [ 'James Morgan', 'Leeds', 'Property manager', 'I coordinate repairs and planned maintenance for small apartment buildings.' ],
        [ 'Maya Patel', 'Bristol', 'Architect', 'I specialise in accessible conversions and energy upgrades for period homes.' ],
        [ 'Tomi Eze', 'Onitsha', 'Quantity surveyor', 'I help building teams compare supplier quotes and track renovation costs.' ],
    ];
    foreach ( $samples as [ $name, $city, $role, $bio ] ) {
        $id = $create( 'subscriber' );
        wp_set_current_user( $id );
        MemberAtlas\change( [ 'full_name' => $name, 'city' => $city, 'specialty' => $role, 'bio' => $bio ] + $data );
        wp_set_current_user( $admin );
        MemberAtlas\change( [ 'operation' => 'approve', 'member' => (string) $id, 'revision' => MemberAtlas\profile( $id )->revision ] );
    }
    wp_set_current_user( 0 );
    $check( 2 === MemberAtlas\search( 'Architect', '', 1 )['count'], 'Specialty search' );
    $one = static fn() => 1;
    add_filter( 'member_atlas_page_size', $one );
    $check( 'Maya Patel' === MemberAtlas\search( 'Architect', '', 2 )['rows'][0]->full_name, 'Pagination' );
    remove_filter( 'member_atlas_page_size', $one );
    $html = do_shortcode( '[member_atlas]' );
    $check( str_contains( $html, 'Ada Okafor' ) && ! str_contains( $html, 'user_id' ), 'Public view' );
    do_action( 'atlas_test_rendered', $html );
} finally {
    wp_set_current_user( 0 );
    foreach ( $ids as $id ) {
        wp_delete_user( $id );
    }
}
$check( null === MemberAtlas\profile( $id ), 'Account deletion removes profile' );
