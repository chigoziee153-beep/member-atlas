<?php
namespace MemberAtlas;
defined( 'ABSPATH' ) || exit;

function table(): string {
    global $wpdb;
    return $wpdb->prefix . 'member_atlas';
}

function install( bool $network = false ): void {
    global $wpdb;
    if ( $network || is_multisite() ) {
        wp_die( 'Member Atlas supports single-site installations only.' );
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $name = table();
    dbDelta( "CREATE TABLE $name (
        user_id bigint(20) unsigned NOT NULL,
        full_name varchar(80) NOT NULL,
        specialty varchar(80) NOT NULL,
        city varchar(60) NOT NULL,
        bio text NOT NULL,
        website varchar(250) NOT NULL DEFAULT '',
        status varchar(12) NOT NULL,
        revision char(36) NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (user_id),
        KEY public_list (status,full_name,user_id),
        KEY by_city (status,city),
        KEY review_queue (status,updated_at)
    ) {$wpdb->get_charset_collate()};" );
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) !== $name ) {
        wp_die( 'The directory table could not be created.' );
    }
}

function remove_profile( int $id ): void {
    global $wpdb;
    $wpdb->delete( table(), [ 'user_id' => $id ] );
}

function profile( int $id ): ?object {
    global $wpdb;
    return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', table(), $id ) );
}

function field( array $input, string $key ): string {
    return is_string( $input[ $key ] ?? null ) ? trim( $input[ $key ] ) : '';
}

function validate( array $input ): array|\WP_Error {
    if ( 'yes' !== field( $input, 'consent' ) ) {
        return new \WP_Error( 'consent', 'Please confirm that your profile may be published.' );
    }
    $row = [];
    foreach ( [ 'full_name' => 80, 'specialty' => 80, 'city' => 60, 'bio' => 400, 'website' => 250 ] as $key => $max ) {
        $value = sanitize_text_field( field( $input, $key ) );
        if ( ( '' === $value && 'website' !== $key ) || preg_match( '/^.{'. $max .'}./us', $value ) ) {
            return new \WP_Error( 'invalid', 'Check the length and required fields on your profile.' );
        }
        if ( 'website' === $key && '' !== $value ) {
            if ( ! filter_var( $value, FILTER_VALIDATE_URL ) || 'https' !== wp_parse_url( $value, PHP_URL_SCHEME )
                || null !== wp_parse_url( $value, PHP_URL_USER ) ) {
                return new \WP_Error( 'website', 'Enter a full HTTPS website URL without credentials.' );
            }
        }
        $row[ $key ] = $value;
    }
    return $row;
}

// The revision token binds each change to the exact content reviewed.
function change( array $input ): string|\WP_Error {
    global $wpdb;
    $op = field( $input, 'operation' );
    $id = get_current_user_id();
    if ( ! $id || ! in_array( $op, [ 'submit', 'delete', 'approve', 'reject' ], true ) ) {
        return new \WP_Error( 'forbidden', 'Invalid action.' );
    }
    if ( in_array( $op, [ 'approve', 'reject' ], true ) ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'forbidden', 'Administrator access required.' );
        }
        $id = absint( field( $input, 'member' ) );
    }
    $where = [ 'user_id' => $id, 'revision' => field( $input, 'revision' ) ];
    if ( 'delete' === $op ) {
        $result = $wpdb->delete( table(), $where );
        $status = 'deleted';
    } else {
        $row = [];
        if ( 'submit' === $op ) {
            $row = validate( $input );
            if ( is_wp_error( $row ) ) {
                return $row;
            }
            $status = 'pending';
        } else {
            $status = 'approve' === $op ? 'approved' : 'rejected';
            if ( 'approve' === $op ) {
                $where['status'] = 'pending';
            }
        }
        $row['revision'] = wp_generate_uuid4();
        $row['updated_at'] = current_time( 'mysql', true );
        $row['status'] = $status;
        $result = 'submit' === $op && '' === $where['revision']
            ? $wpdb->insert( table(), $row + [ 'user_id' => $id ] )
            : $wpdb->update( table(), $row, $where );
    }
    if ( 1 !== $result ) {
        return new \WP_Error( 'conflict', 'The change could not be saved. Reload the page and try again.' );
    }
    do_action( 'member_atlas_changed', $id, $status );
    return $status;
}

function search( string $term, string $city, int $page ): array {
    global $wpdb;
    $size = max( 1, min( 48, (int) apply_filters( 'member_atlas_page_size', 9 ) ) );
    $where = "status = 'approved'";
    $params = [ table() ];
    if ( '' !== $city ) {
        $where .= ' AND city = %s';
        $params[] = $city;
    }
    if ( '' !== $term ) {
        $where .= ' AND (full_name LIKE %s OR specialty LIKE %s)';
        $pattern = '%' . $wpdb->esc_like( $term ) . '%';
        array_push( $params, $pattern, $pattern );
    }
    $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $params ) );
    $pages = max( 1, (int) ceil( $count / $size ) );
    $page = min( $pages, max( 1, $page ) );
    $sql = "SELECT full_name,specialty,city,bio,website FROM %i WHERE $where ORDER BY full_name,user_id LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, [ $size, ( $page - 1 ) * $size ] ) ) );
    return compact( 'rows', 'page', 'pages', 'count' );
}
