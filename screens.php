<?php
namespace MemberAtlas;
defined( 'ABSPATH' ) || exit;

function directory_view(): string {
    $input = wp_unslash( $_GET );
    $term  = sanitize_text_field( field( $input, 'atlas_q' ) );
    $city  = sanitize_text_field( field( $input, 'atlas_city' ) );
    $list  = search( $term, $city, absint( field( $input, 'atlas_page' ) ) );
    $base  = get_permalink();
    ob_start();
    ?>
    <section class="atlas" aria-label="Member directory">
        <h2>Find a member</h2>
        <form method="get" role="search" action="<?php echo esc_url( $base ); ?>" class="atlas-search">
            <?php if ( ! get_option( 'permalink_structure' ) ) : ?>
                <input type="hidden" name="page_id" value="<?php echo absint( get_the_ID() ); ?>">
            <?php endif; ?>
            <label>Name or specialty<input type="search" name="atlas_q" value="<?php echo esc_attr( $term ); ?>" placeholder="Try architecture"></label>
            <label>City<input name="atlas_city" value="<?php echo esc_attr( $city ); ?>" placeholder="Any city"></label>
            <button>Search</button>
            <a href="<?php echo esc_url( $base ); ?>">Reset</a>
        </form>
        <p class="atlas-count"><?php echo esc_html( sprintf( _n( '%d member', '%d members', $list['count'], 'member-atlas' ), $list['count'] ) ); ?></p>
        <?php if ( ! $list['rows'] ) : ?>
            <p>No matches yet. Try a different name or clear the city filter.</p>
        <?php endif; ?>
        <div class="atlas-grid">
        <?php foreach ( $list['rows'] as $member ) : ?>
            <article>
                <span class="atlas-city"><?php echo esc_html( $member->city ); ?></span>
                <h3><?php echo esc_html( $member->full_name ); ?></h3>
                <strong><?php echo esc_html( $member->specialty ); ?></strong>
                <p><?php echo esc_html( $member->bio ); ?></p>
                <?php if ( $member->website ) : ?>
                    <a href="<?php echo esc_url( $member->website, [ 'https' ] ); ?>" rel="ugc nofollow" aria-label="<?php echo esc_attr( 'Visit website for ' . $member->full_name ); ?>">Visit website <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ( $list['pages'] > 1 ) : ?>
        <nav aria-label="Member directory pages">
            <?php
            foreach ( [ 'Previous' => -1, 'Next' => 1 ] as $label => $step ) {
                $next = $list['page'] + $step;
                if ( $next >= 1 && $next <= $list['pages'] ) {
                    $url = add_query_arg( [ 'atlas_q' => rawurlencode( $term ), 'atlas_city' => rawurlencode( $city ), 'atlas_page' => $next ], $base );
                    echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
                }
            }
            echo esc_html( "Page {$list['page']} of {$list['pages']}" );
            ?>
        </nav>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

function form_start( ?object $member ): void {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'atlas_change' );
    echo '<input type="hidden" name="action" value="atlas_change">';
    echo '<input type="hidden" name="revision" value="' . esc_attr( $member->revision ?? '' ) . '">';
}

function profile_view(): string {
    if ( ! is_user_logged_in() ) {
        $links = '<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Sign in</a>';
        if ( get_option( 'users_can_register' ) ) {
            $links .= ' or <a href="' . esc_url( wp_registration_url() ) . '">register with WordPress</a>';
        }
        return '<p>' . $links . ' to manage your directory profile.</p>';
    }
    $member = profile( get_current_user_id() );
    ob_start();
    ?>
    <section class="atlas atlas-editor">
        <h2>My directory profile</h2>
        <p>Status: <strong><?php echo esc_html( ucfirst( $member->status ?? 'not listed' ) ); ?></strong></p>
        <p>All fields below are public after approval. Editing a listing hides it until it is reviewed again. Leave private information out of your bio.</p>
        <?php form_start( $member ); ?>
        <?php foreach ( [ 'full_name' => [ 'Public name', 80 ], 'specialty' => [ 'Specialty', 80 ], 'city' => [ 'City', 60 ] ] as $key => [ $label, $max ] ) : ?>
            <label><?php echo esc_html( $label ); ?><input required name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo (int) $max; ?>" value="<?php echo esc_attr( $member->$key ?? '' ); ?>"></label>
        <?php endforeach; ?>
        <label>Short bio (400 characters)<textarea rows="4" name="bio" required maxlength="400"><?php echo esc_textarea( $member->bio ?? '' ); ?></textarea></label>
        <label>Website (optional, HTTPS)<input name="website" type="url" maxlength="250" placeholder="https://example.com" value="<?php echo esc_attr( $member->website ?? '' ); ?>"></label>
        <label><input type="checkbox" name="consent" value="yes" required> I agree to publish this information in the directory.</label>
        <button name="operation" value="submit">Submit for review</button>
        </form>
        <?php if ( $member ) : ?>
            <details><summary>Remove my listing</summary>
            <p>This permanently deletes your directory details and keeps your WordPress account.</p>
            <?php form_start( $member ); ?>
            <button name="operation" value="delete">Delete my listing permanently</button></form>
            </details>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

function moderation(): void {
    global $wpdb;
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Administrator access required.' );
    }
    $page = max( 1, min( 1000000, absint( field( $_GET, 'paged' ) ) ) );
    $state = field( $_GET, 'state' );
    $states = [ 'pending', 'approved', 'rejected' ];
    $state = in_array( $state, $states, true ) ? $state : 'pending';
    $base = admin_url( 'users.php?page=member-atlas' );
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT * FROM %i WHERE status = %s ORDER BY updated_at DESC,user_id LIMIT 21 OFFSET %d',
        table(), $state, ( $page - 1 ) * 20
    ) );
    echo '<div class="wrap"><h1>Member Atlas</h1><p>';
    foreach ( $states as $tab ) {
        echo '<a href="' . esc_url( add_query_arg( 'state', $tab, $base ) ) . '">' . esc_html( ucfirst( $tab ) ) . '</a> &nbsp; ';
    }
    echo '</p><h2>' . esc_html( ucfirst( $state ) ) . '</h2>';
    if ( ! $rows ) {
        echo '<p>No entries on this page.</p>';
    }
    foreach ( array_slice( $rows, 0, 20 ) as $row ) {
        echo '<div class="card" style="overflow-wrap:anywhere"><h3>' . esc_html( $row->full_name ) . '</h3>';
        echo '<p>' . esc_html( $row->specialty . ' · ' . $row->city . ' · User #' . $row->user_id ) . '</p>';
        echo '<p>' . esc_html( $row->bio ) . '</p><p>' . esc_html( $row->website ) . '</p>';
        if ( 'rejected' !== $state ) {
            form_start( $row );
            echo '<input type="hidden" name="member" value="' . (int) $row->user_id . '">';
            if ( 'pending' === $state ) {
                echo '<button class="button button-primary" name="operation" value="approve">Approve</button> ';
            }
            echo '<button class="button" name="operation" value="reject">' . ( 'approved' === $state ? 'Unpublish' : 'Reject' ) . '</button></form>';
        }
        echo '</div>';
    }
    foreach ( [ 'Previous' => -1, 'Next' => 1 ] as $label => $step ) {
        if ( ( -1 === $step && $page > 1 ) || ( 1 === $step && count( $rows ) > 20 ) ) {
            echo '<a class="button" href="' . esc_url( add_query_arg( [ 'state' => $state, 'paged' => $page + $step ], $base ) ) . '">' . esc_html( $label ) . '</a> ';
        }
    }
    echo '</div>';
}
