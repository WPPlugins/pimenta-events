<?php
/**
 * Deinstallation: löscht Daten nur, wenn das in den Einstellungen ausdrücklich gewählt wurde.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$chili_ev_settings = get_option( 'chili_ev_settings', array() );
if ( empty( $chili_ev_settings['delete_on_uninstall'] ) ) {
	return;
}

$chili_ev_posts = get_posts(
	array(
		'post_type'      => array( 'chili_event', 'chili_speaker' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $chili_ev_posts as $chili_ev_post_id ) {
	wp_delete_post( (int) $chili_ev_post_id, true );
}

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'chili_ev_attendees' ); // phpcs:ignore WordPress.DB
delete_option( 'chili_ev_settings' );
delete_option( 'chili_ev_db' );
