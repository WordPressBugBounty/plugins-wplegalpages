<?php
/**
 * WPLegalPages: what to push to the app's All Sites list, and when.
 *
 * @package WP_Legal_Pages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appwplp-dashboard-push.php';

appwplp_register_dashboard_push_source( 'wpl', WPL_LITE_PLUGIN_VERSION );

/**
 * The small snapshot the All Sites list needs: one count query.
 *
 * @return array
 */
function wplegalpages_dashboard_push_data() {
	global $wpdb;

	// Same count as WP_Legal_Pages_Admin::wplp_send_data_to_dashboard_appwplp_server().
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} AS ptbl, {$wpdb->postmeta} AS pmtbl
			WHERE ptbl.ID = pmtbl.post_id AND ptbl.post_status = %s AND pmtbl.meta_key = %s",
			'publish',
			'is_legal'
		)
	);
	// phpcs:enable

	$app_settings = get_option( 'wpeka_api_framework_app_settings' );

	return array(
		'is_user_connected'     => is_array( $app_settings ) && ! empty( $app_settings['account']['connected'] ),
		'legal_pages_published' => $count,
		'client_site_url'       => get_site_url(),
		'client_site_name'      => get_bloginfo( 'name' ),
	);
}
add_filter( 'appwplp_dashboard_push_data_wpl', 'wplegalpages_dashboard_push_data' );

/**
 * A legal page was published, unpublished, trashed or restored.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function wplegalpages_push_on_status_change( $new_status, $old_status, $post ) {
	if ( $new_status === $old_status || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
		return;
	}
	if ( $post instanceof WP_Post && metadata_exists( 'post', $post->ID, 'is_legal' ) ) {
		appwplp_queue_dashboard_push( 'wpl' );
	}
}
add_action( 'transition_post_status', 'wplegalpages_push_on_status_change', 10, 3 );

/**
 * A page was marked (or unmarked) as a legal page. Pages get the 'is_legal'
 * meta after wp_insert_post(), so the status hook alone would miss new pages.
 *
 * @param int|int[] $meta_id  Meta ID(s).
 * @param int       $post_id  Post ID.
 * @param string    $meta_key Meta key.
 */
function wplegalpages_push_on_legal_meta( $meta_id, $post_id, $meta_key ) {
	if ( 'is_legal' === $meta_key ) {
		appwplp_queue_dashboard_push( 'wpl' );
	}
}
add_action( 'added_post_meta', 'wplegalpages_push_on_legal_meta', 10, 3 );
add_action( 'deleted_post_meta', 'wplegalpages_push_on_legal_meta', 10, 3 );
