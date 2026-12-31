<?php
/**
 * Fired during WPLegalPages deactivation
 *
 * @link       http://wplegalpages.com/
 * @since      1.5.2
 *
 * @package    WP_Legal_Pages
 * @subpackage WP_Legal_Pages/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during WPLegalPages deactivation.
 *
 * This class defines all code necessary to run during the WPLegalPages's deactivation.
 *
 * @since      1.5.2
 * @package    WP_Legal_Pages
 * @subpackage WP_Legal_Pages/includes
 * @author     WPEka <support@wplegalpages.com>
 */
if ( ! class_exists( 'WP_Legal_Pages_Delete' ) ) {
	/**
	 * Fired during WPLegalPages deactivation.
	 *
	 * This class defines all code necessary to run during the WPLegalPages's deactivation.
	 *
	 * @since      1.5.2
	 * @package    WP_Legal_Pages
	 * @subpackage WP_Legal_Pages/includes
	 * @author     WPEka <support@wplegalpages.com>
	 */
	class WP_Legal_Pages_Delete {
		/**
		 * Short Description. (use period)
		 *
		 * Long Description.
		 *
		 * @since    1.5.2
		 */
		public static function delete() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			if ( is_multisite() ) {
				// Get all blogs in the network and activate plugin on each one.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$blog_ids = $wpdb->get_col( 'SELECT blog_id FROM ' . $wpdb->blogs ); // db call ok; no-cache ok.
				foreach ( $blog_ids as $blog_id ) {
					switch_to_blog( $blog_id );
					self::delete_db();
					restore_current_blog();
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			} else {
				self::delete_db();
			}
		}

		/**
		 * Delete database tables on plugin uninstall hook.
		 */
		public static function delete_db() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$legal_pages = new WP_Legal_Pages();
			$drop_sql    = 'DROP TABLE IF EXISTS ' . $legal_pages->tablename;
			$wpdb->query( $drop_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$drop_popup_sql = 'DROP TABLE IF EXISTS ' . $legal_pages->popuptable;
			$wpdb->query( $drop_popup_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			delete_option( '_lp_db_updated' );
			delete_option( 'lp_accept_terms' );
			delete_option( 'lp_excludePage' );
			delete_option( 'lp_general' );
			delete_option( 'lp_accept_terms' );
			delete_option( '_lp_templates_updated' );
			delete_option( 'wplp_onboarding_wizard_lp' );
			// The version that ran here: left behind, a reinstall would count as an existing site and skip the wizard.
			delete_option( APPWPLP_WPLP_SECRET_KEY_VERSION_OPTION );
			delete_option( 'wplp_lp_wizard_generating' );
			delete_transient( 'wplp_lp_wizard_spp_schema' );
			delete_transient( 'wplp_lp_wizard_spp_schema_failed' );
		}

	}
}
