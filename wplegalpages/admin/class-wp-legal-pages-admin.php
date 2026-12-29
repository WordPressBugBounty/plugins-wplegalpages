<?php
/**
 * The Admin-specific functionality of the WPLegalPages.
 *
 * @link       http://wplegalpages.com/
 * @since      1.5.2
 *
 * @package    WP_Legal_Pages
 * @subpackage WP_Legal_Pages/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the WPLegalPages.
 *
 * Defines the WPLegalPages name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    WP_Legal_Pages
 * @subpackage WP_Legal_Pages/includes
 * @author     WPEka <support@wplegalpages.com>
 */
if ( ! class_exists( 'WP_Legal_Pages_Admin' ) ) {
	/**
	 * The admin-specific functionality of the WPLegalPages.
	 *
	 * Defines the WPLegalPages name, version, and two examples hooks for how to
	 * enqueue the admin-specific stylesheet and JavaScript.
	 *
	 * @package    WP_Legal_Pages
	 * @subpackage WP_Legal_Pages/includes
	 * @author     WPEka <support@wplegalpages.com>
	 */
	class WP_Legal_Pages_Admin {
		/**
		 * The ID of this WPLegalPages.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $WP Legal Pages_name    The ID of this WPLegalPages.
		 */
		private $plugin_name;

		/**
		 * The version of this WPLegalPages.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $version    The current version of this WPLegalPages.
		 */
		private $version;


		protected $settings;
		/**
		 * The name of the plugin.
		 *
		 * @since    2.8.0
		 * @access   private
		 * @var      string    $WP Legal Pages_name    The name of this Plugin.
		 */
		private static $wplp_plugin_name;

		/**
		 * Initialize the class and set its properties.
		 *
		 * @since    1.0.0
		 * @param      string $plugin_name The name of this WPLegalPages.
		 * @param      string $version    The version of this WPLegalPages.
		 */
		public function __construct( $plugin_name, $version ) {
			$this->plugin_name      = $plugin_name;
			$this->version          = $version;
			self::$wplp_plugin_name = $this->plugin_name;
			// Affiliate disclosure.
			$lp_general = get_option( 'lp_general' );
			if ( isset( $lp_general['affiliate-disclosure'] ) && '1' === $lp_general['affiliate-disclosure'] ) {
				add_action( 'add_meta_boxes', array( $this, 'wplegalpages_pro_register_meta_boxes' ) );
				
				add_action( 'save_post', array( $this, 'wplegalpages_pro_save_meta_box' ) );
				add_filter( 'the_content', array( $this, 'wplegalpages_pro_post_content' ) );
			}
			add_action('wp_ajax_gdpr_install_plugin', array($this, 'wplp_gdpr_install_plugin_ajax_handler'));
			add_action( 'save_post', array($this, 'wplp_update_policy_preview'));
			add_action( 'rest_api_init', array($this, 'allow_cors_for_react_app'));
			add_action('rest_api_init', array($this, 'register_wpl_dashboard_route'));
			add_action('rest_api_init', array($this, 'wplp_generate_api_secret'));
			add_action('admin_init', array($this, 'handle_compliance_wizard_for_old_users'));
			add_action('admin_init', array($this, 'wplp_add_version_to_existing_legal_pages'));
			add_action( 'appwplp_secret_key_generated', array($this, 'appwplp_register_secret_key_with_server'));
		}

		/**
		 * Register the stylesheets for the admin area.
		 *
		 * @since    1.0.0
		 */
		public function enqueue_styles() {
			wp_register_style( $this->plugin_name . '-admin', plugin_dir_url( __FILE__ ) . 'css/wp-legal-pages-admin' . WPLPP_SUFFIX . '.css', array(), $this->version, 'all' );
			wp_register_style( $this->plugin_name . '-bootstrap', plugin_dir_url( __FILE__ ) . 'css/bootstrap.min.css', array(), $this->version, 'all' );
			wp_register_style( $this->plugin_name . '-vue-style', plugin_dir_url( __FILE__ ) . 'css/vue/vue-getting-started' . WPLPP_SUFFIX . '.css', array(), $this->version, 'all' );
			wp_register_style( $this->plugin_name . '-wizard', plugin_dir_url( __FILE__ ) . 'css/wp-legal-wizard-admin' . WPLPP_SUFFIX . '.css', array(), $this->version, 'all' );
			wp_register_style( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'wizard/libraries/select2/select2.css', array(), $this->version, 'all' );
			wp_register_style( $this->plugin_name . '-review-notice', plugin_dir_url( __FILE__ ) . 'css/wp-legal-pages-review-notice' . WPLPP_SUFFIX . '.css', array(), $this->version, 'all' );
		    wp_enqueue_style( $this->plugin_name );
		    wp_enqueue_style( $this->plugin_name . '-review-notice' );
		}
		
	/* Update Policy preview in the options table */
	public function wplp_update_policy_preview() {
		$policy_preview = array();

		global $wpdb;
		$post_tbl     = $wpdb->prefix . 'posts';
		$postmeta_tbl = $wpdb->prefix . 'postmeta';
		
		$pagesresult = $wpdb->get_results(
		    $wpdb->prepare(
		        "
		        SELECT 
		            ptbl.post_title,
		            ptbl.post_modified,
					ptbl.post_content,
		            lpt.meta_value AS legal_page_type
		        FROM %i AS ptbl
		        INNER JOIN %i AS islegal
		            ON ptbl.ID = islegal.post_id
		            AND islegal.meta_key = %s
		        INNER JOIN %i AS lpt
		            ON ptbl.ID = lpt.post_id
		            AND lpt.meta_key = %s
		        WHERE ptbl.post_status = %s
				ORDER BY ptbl.post_modified DESC
        		LIMIT 5
		        ",
		        $post_tbl,
		        $postmeta_tbl,
		        'is_legal',
		        $postmeta_tbl,
		        'legal_page_type',
		        'publish'
		    )
		); 

		foreach ( $pagesresult as $res ) {
			$policy_preview[] = array(
				'name'    		=> $res->post_title,
				'last_update' 	=> get_gmt_from_date( $res->post_modified ),
				'image_key'   	=> $res->legal_page_type,
				'content' 		=> $res->post_content,
			);
		}

		if ( get_option( 'policy_preview' ) === false ) {
		    add_option( 'policy_preview', $policy_preview );
		} else {
		    update_option( 'policy_preview', $policy_preview );
		}
	}
	
	/**
	 * Fucntion to allow cors for react app
	 */
	public function allow_cors_for_react_app(){
    	add_filter('rest_pre_serve_request', function ($value, $result, $request, $server) {

			$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
			$site_origin = site_url();

			$app_origin = rtrim(WPLEGAL_APP_URL, '/');
			$allowed_origins = [
				$app_origin,
				$site_origin,
			];

			$route = $request->get_route();

			if (
				strpos($route, '/wplp-react-gdpr/') !== 0 &&
				strpos($route, '/wplp-react/') !== 0
			) {
				return $value;
			}

			if (empty($origin)) {
				return $value;
			}

			// Block if not in allowed list
			if (!in_array($origin, $allowed_origins)) {
				status_header(403);
				echo json_encode([
					'error' => 'CORS blocked',
					'origin' => $origin
				]);
				exit;
			}
			remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');

			header( 'Access-Control-Allow-Origin: ' . esc_url_raw($origin));
			header( 'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS' );
			header( 'Access-Control-Allow-Credentials: true' );
			header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, Origin, X-Requested-With, Accept, X-WPLP-Timestamp, X-WPLP-Signature' );

			// Handle preflight requests
			if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
				status_header( 200 );
				exit;
			}

			return $value;

		}, 10, 4);
	}
	/**
	 * PHASE 2: Shared HMAC signature verification helper.
	 *
	 * Called from all three permission callbacks. Verifies the incoming
	 * request carries a valid X-WPLP-Timestamp + X-WPLP-Signature pair,
	 * proving the caller holds this site's confirmed secret key - without
	 * the key itself ever being transmitted.
	 *
	 * Returns true on success, or a WP_Error describing the failure.
	 */
	public function appwplp_verify_hmac_signature( WP_REST_Request $request ) {
		$secret_key = get_option( APPWPLP_SECRET_KEY_OPTION );
		$key_status = get_option( APPWPLP_SECRET_KEY_STATUS_OPTION );
		if ( empty( $secret_key ) ) {
			// This site hasn't completed phase-1 registration yet.
			return new WP_Error(
				'secret_key_not_configured',
				'Secret key not configured on this site.',
				array( 'status' => 401 )
			);
		}

		$timestamp = $request->get_header( 'X-WPLP-Timestamp' );
		$signature = $request->get_header( 'X-WPLP-Signature' );
		if ( empty( $timestamp ) || empty( $signature ) ) {
			return new WP_Error(
				'missing_signature',
				'Signature missing.',
				array( 'status' => 401 )
			);
		}

		// Replay protection: reject requests older than 5 minutes.
		if ( abs( time() - (int) $timestamp ) > 300 ) {
			return new WP_Error(
				'stale_request',
				'Request expired.',
				array( 'status' => 401 )
			);
		}

		$expected_signature = hash_hmac(
			'sha256',
			'wplc-req-v1|' . $timestamp . '|' . $request->get_body(),
			$secret_key
		);
		if ( ! hash_equals( $expected_signature, $signature ) ) {
			return new WP_Error(
				'invalid_signature',
				'Signature mismatch.',
				array( 'status' => 401 )
			);
		}

		return true;
	}
	/**
	 * Handle Compliance wizard for existing users
	 */
	public function handle_compliance_wizard_for_old_users() {

		$installed_version = get_option( 'wplp_legal_pages_version', '0.0.0' );

		if ( version_compare( $installed_version, '3.6.8', '<' ) ) {

			global $wpdb;
			$post_tbl     = $wpdb->prefix . 'posts';
			$postmeta_tbl = $wpdb->prefix . 'postmeta';
			$post_tbl     = esc_sql( $post_tbl );
			$postmeta_tbl = esc_sql( $postmeta_tbl );
			
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"
					SELECT COUNT(*) 
					FROM %i AS ptbl, %i AS pmtbl 
					WHERE ptbl.ID = pmtbl.post_id 
					AND ptbl.post_status = %s 
					AND pmtbl.meta_key = %s
					",
					$post_tbl,
					$postmeta_tbl,
					'publish',
					'is_legal'
				)
			);

			if ($count > 0 ) {
				update_option( 'wplp_compliance_wizard_completed', true );
			}

			$plugin_version = defined( 'GDPR_COOKIE_CONSENT_VERSION' ) ? GDPR_COOKIE_CONSENT_VERSION : '';
			update_option( 'wplp_legal_pages_version', $plugin_version );
		}
	}

	/**
	 * Stamp every legal page that already exists with the initial page version.
	 *
	 * Legal pages saved from now on carry a version of their own, but pages
	 * created before this release have no version stored against them. This
	 * runs once on update and back-fills those pages with version 1.0 so that
	 * every legal page on the site has a version to compare against..
	 */
	public function wplp_add_version_to_existing_legal_pages() {

		$migrated_version = get_option( 'wplp_legal_pages_version_migration', '0.0.0' );

		if ( version_compare( $migrated_version, APPWPLP_WPLP_SECRET_KEY_FEATURE_VERSION, '>=' ) ) {
			return;
		}

		$legal_pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'any',
				'numberposts'      => 100,
				'fields'           => 'ids',
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'     => 'is_legal',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_wplp_legal_page_version',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $legal_pages as $pid ) {
			update_post_meta( $pid, '_wplp_legal_page_version', '1' );
		}

		update_option( 'wplp_legal_pages_version_migration', APPWPLP_WPLP_SECRET_KEY_FEATURE_VERSION );
	}

		/**
		 * Register REST Route to send data to saas server
		 *
		 * @since    1.0.0
		 */
	public function register_wpl_dashboard_route() {
		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';
		global $is_user_connected, $api_user_plan; // Make global variables accessible
		$this->settings = new WP_Legal_Pages_Settings();

		$master_key = $this->settings->get('api','token');
		
		$is_user_connected = $this->settings->is_connected();
		
		register_rest_route(
			'wplp-react/v1', //New namespace for React dashboard
			'/get_dashboard-data',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_send_data_to_dashboard_appwplp_react_app'), // Function to handle the request
				'permission_callback'	=> array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',			
			'/get_legal_pages_data',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_fetch_legal_pages_data_react_app'),  // Function to handle the request
				'permission_callback'	=> array($this, 'permission_callback_for_react_app'),
			)
		);

		//API endpoint for resyncing sites
		register_rest_route( 
			'wplp-react/v1',
			'/resync-sites',
			array(
				'methods'  => 'POST',
				'callback' =>  array($this,'wplp_resync_all_sites'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);
		register_rest_route(
			'wplp-react/v1',
			'/get-page-settings',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_get_page_settings_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/save-page',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_save_page_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/save_legal_settings',
			array(
				'methods' 	=> 'POST',
				'callback' 	=> array($this, 'wplp_save_legal_settings_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/save_popup_settings',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_save_popup_settings_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/delete_popup',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_delete_popup_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/connect_to_wplp_compliance',
			array(
				'methods'	=> 'POST',
				'callback'	=> array( $this, 'wplp_connect_plugin_to_wplp_compliance' ),
				'permission_callback'	=> array( $this, 'permission_callback_for_wplp_connect_site' ),
			)
		);

		register_rest_route(
			'wplp-react/v1',
			'/delete_legal_page',
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_delete_legal_page_for_react_app'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);

		register_rest_route(
            'wplp-react/v1',
            'save_compliance_wizard',
            array(
                'methods' => 'POST',
                'callback' => array($this, 'wplp_save_business_settings_for_compliance_wizard'),
                'permission_callback' => array($this, 'permission_callback_for_react_app'),
            )
        );

		register_rest_route(
			'wpl/v2', // Namespace
			'/get_user_dashboard_data', 
			array(
				'methods'  => 'POST',
				'callback' => array($this, 'wplp_send_data_to_dashboard_appwplp_server'), // Function to handle the request
				'permission_callback' => array($this, 'permission_callback_for_react_app'),
			)
		);
		register_rest_route(
			'wpl/v2', // Namespace
			'/delete_activation', 
					array(
						'methods'  => 'POST',
						'callback' => array($this, 'disconnect_account_request'), // Function to handle the request
						'permission_callback' => array($this, 'permission_callback_for_react_app'),
					)
		);

		$appwplp_namespace  = 'appwplp/v1';

		$appwplp_payment_status_route      = 'wplp_get_payment_status';
		$appwplp_payment_status_full_route = '/' . trim( $appwplp_namespace, '/' ) . '/' . trim( $appwplp_payment_status_route, '/' );

		$appwplp_subscription_status_pending_cancel_route = 'wplp_subscription_status_pending_cancel';
		$appwplp_subscription_status_full_route           = '/' . trim( $appwplp_namespace, '/' ) . '/' . trim( $appwplp_subscription_status_pending_cancel_route, '/' );

		$rest_server = rest_get_server();
		$routes      = $rest_server->get_routes();

		// WP Cookie Consent registers this same route; whichever plugin gets here first owns it.
		if ( ! array_key_exists( '/wplp-react-gdpr/v1/connection_status', $routes ) ) {
			register_rest_route(
				'wplp-react-gdpr/v1',
				'/connection_status',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'wplp_get_connection_status' ),
					'permission_callback' => array( $this, 'permission_callback_for_react_app' ),
				)
			);
		}

		if ( ! array_key_exists( $appwplp_payment_status_full_route, $routes ) ) {
			register_rest_route(
				$appwplp_namespace,
				'/' . $appwplp_payment_status_route,
				array(
					'methods'  => 'POST',
					'callback' => array( $this, 'wplegalpages_get_wplp_payment_status' ),
					'permission_callback' => array($this, 'permission_callback_with_master_key_validation_only'),
				)
			);
		}

		if ( ! array_key_exists( $appwplp_subscription_status_full_route, $routes ) ) {
			register_rest_route(
				$appwplp_namespace,
				'/' . $appwplp_subscription_status_pending_cancel_route,
				array(
					'methods'  => 'POST',
					'callback' => array( $this, 'wplegalpages_set_subscription_payment_pending_cancel' ),
					'permission_callback' => array($this, 'permission_callback_with_master_key_validation_only'),
				)
			);
		}
		register_rest_route(
			$appwplp_namespace, 
			'/verify_connection', 
			array(
				'methods'             => 'GET',
				'callback'            => array($this, 'appwplp_verify_connection'),
				'permission_callback' => '__return_true',
				) 
		);
	}

	/**
	 * REST API callback reporting whether this site is connected to a SaaS account, and to which one.
	 *
	 * Reads the locally stored connection only; it does not ask the app to confirm it.
	 * The API token and site key are deliberately left out of the response.
	 * Keep the response in step with gdpr_get_connection_status() in WP Cookie Consent,
	 * since either plugin may serve this route.
	 *
	 * @return WP_REST_Response
	 */
	public function wplp_get_connection_status() {
		$settings  = new WP_Legal_Pages_Settings();
		$connected = (bool) $settings->is_connected();
		$account   = null;

		if ( $connected ) {
			$stored  = $settings->get( 'account' );
			$account = array(
				'email' => sanitize_email( $stored['email'] ?? '' ),
				'id'    => (string) ( $stored['id'] ?? '' ),
				'plan'  => (string) ( $stored['plan'] ?? 'free' ),
			);
		}

		return rest_ensure_response(
			array(
				'connected' => $connected,
				'site_url'  => get_site_url(),
				'account'   => $account,
			)
		);
	}

	function appwplp_verify_connection( WP_REST_Request $request ) {
		$challenge = $request->get_param( 'challenge' );
		$secret    = get_option( APPWPLP_SECRET_KEY_OPTION );
		if ( empty( $challenge ) || empty( $secret ) ) {
			return new WP_Error( 'invalid_request', 'Missing parameters.', array( 'status' => 400 ) );
		}
	
		$response_hash = hash_hmac( 'sha256', 'wplc-pair-v1|' . $challenge, $secret );
		return rest_ensure_response( array( 'response' => $response_hash ) );
	}
	function appwplp_register_secret_key_with_server( $site_key ) {

		/*
		 * WP Cookie Consent and WPLegalPages both hook this action and post the
		 * same key to the same endpoint. Whichever plugin gets here first owns
		 * the attempt; the other one stands down until the retry cron is due.
		 */
		if ( function_exists( 'appwplp_claim_secret_key_registration' ) && ! appwplp_claim_secret_key_registration() ) {
			return;
		}

		/*
		 * Spend an attempt. Counted here rather than in the caller so the plugin
		 * that stood down on the claim above does not burn one, and counted
		 * before the post rather than after so a request that dies inside the 15
		 * second timeout still spends it - otherwise a site that always dies
		 * there would never exhaust the cap.
		 */
		if ( defined( 'APPWPLP_SECRET_KEY_ATTEMPTS_OPTION' ) ) {
			update_option(
				APPWPLP_SECRET_KEY_ATTEMPTS_OPTION,
				(int) get_option( APPWPLP_SECRET_KEY_ATTEMPTS_OPTION, 0 ) + 1,
				false
			);
		}

		$site_url = site_url();
		$response = wp_remote_post(
			WPLEGAL_APP_URL . '/wp-json/appwplp/v1/signed_key_registration',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json'
				),
				'body'    => wp_json_encode( array(
					'site_key' => $site_key,
					'site_url' => $site_url,
				) ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			update_option( APPWPLP_SECRET_KEY_STATUS_OPTION, 'registration_failed', false );
			return;
		}
		update_option( APPWPLP_SECRET_KEY_STATUS_OPTION, 'confirmed', false );
	}

	/**
	 * PHASE 2: Validates a bearer token with the app, caching the verdict.
	 *
	 * The round trip to /jwt-auth/v1/token/validate is the slowest part of
	 * every permission check, so a successful verdict is cached against a
	 * SHA-256 of the exact token string. A forged or altered token hashes to a
	 * different key, misses the cache and is validated remotely - so the cache
	 * can only ever short-circuit a token the app has already vouched for.
	 *
	 * The entry is capped by the token's own `exp` claim, so a cached verdict
	 * can never outlive the token it was issued for.
	 *
	 * @param string $token Raw bearer token.
	 * @return int|string|WP_Error App user id the token belongs to, or WP_Error.
	 */
	public function appwplp_validate_bearer_token( $token ) {
		$cache_key = 'appwplp_jwt_' . hash( 'sha256', $token );

		$cached_user_id = get_transient( $cache_key );
		if ( false !== $cached_user_id ) {
			return $cached_user_id;
		}

		$validate = wp_remote_post(
			WPLEGAL_APP_URL . '/wp-json/jwt-auth/v1/token/validate',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $validate ) ) {
			return new WP_Error( 'token_validation_failed', $validate->get_error_message(), array( 'status' => 401 ) );
		}

		if ( 200 !== wp_remote_retrieve_response_code( $validate ) ) {
			return new WP_Error( 'invalid_token', 'Token validation failed.', array( 'status' => 401 ) );
		}

		/*
		 * Only now that the app has vouched for the token is its payload worth
		 * reading - nothing in here verifies the signature locally.
		 */
		$parts = explode( '.', $token );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'malformed_token', 'Unauthorized.', array( 'status' => 401 ) );
		}

		$payload = json_decode( base64_decode( strtr( $parts[1], '-_', '+/' ) ) );
		if ( ! $payload ) {
			return new WP_Error( 'malformed_token', 'Unauthorized.', array( 'status' => 401 ) );
		}

		// Tmeister's plugin nests it here.
		$saas_user_id = $payload->data->user->id ?? 0;
		if ( ! is_scalar( $saas_user_id ) || '' === (string) $saas_user_id || 0 === (int) $saas_user_id ) {
			return new WP_Error( 'malformed_token', 'Unauthorized.', array( 'status' => 401 ) );
		}

		$ttl = APPWPLP_JWT_CACHE_TTL;
		if ( ! empty( $payload->exp ) ) {
			$ttl = min( $ttl, (int) $payload->exp - time() );
		}
		if ( $ttl > 0 ) {
			set_transient( $cache_key, $saas_user_id, $ttl );
		}

		return $saas_user_id;
	}

	/**
	 * PHASE 2: Confirms a validated token belongs to the account connected here.
	 *
	 * A valid token only proves its bearer holds an account on the app - not
	 * that it is *this* site's account, since the app issues tokens to every
	 * customer. Comparing the token's user id against the connected account id
	 * is what stops somebody pointing their own token at another site.
	 *
	 * Read against the account id as it stands right now, so disconnecting or
	 * reconnecting to a different account invalidates cached verdicts for free.
	 *
	 * @param int|string $saas_user_id      Id the token belongs to.
	 * @param bool       $allow_unconnected Skip the comparison when no account is
	 *                                      connected yet - only the connect route.
	 * @return true|WP_Error
	 */
	public function appwplp_verify_token_owner( $saas_user_id, $allow_unconnected = false ) {
		$stored_user_id = $this->settings->get( 'account', 'id' );

		// get() hands back an empty array, not a string, when the key is unset.
		if ( ! is_scalar( $stored_user_id ) ) {
			$stored_user_id = '';
		}

		if ( '' === (string) $stored_user_id ) {
			/*
			 * Nothing connected yet: the connect route has no owner to compare
			 * against, every other route requires one.
			 */
			return $allow_unconnected
				? true
				: new WP_Error( 'token_validation_failed', 'Not the owner of the website!', array( 'status' => 401 ) );
		}

		if ( ! hash_equals( (string) $stored_user_id, (string) $saas_user_id ) ) {
			return new WP_Error( 'token_validation_failed', 'Not the owner of the website!', array( 'status' => 401 ) );
		}

		return true;
	}
	public function permission_callback_for_react_app(WP_REST_Request $request) {

		$this->settings = new WP_Legal_Pages_Settings();

		// Signature first - see permission_callback_for_wplp_connect_site.
		$signature_check = $this->appwplp_verify_hmac_signature( $request );
		if ( is_wp_error( $signature_check ) ) {
			return $signature_check;
		}

		$master_key = $this->settings->get('api','token');

		// Master key next: also local, also cheap.
		$body = $request->get_json_params();
		$incoming_key = isset($body['master_key']) ? sanitize_text_field($body['master_key']) : '';
		if ( empty($incoming_key) ) {
			return new WP_Error('master_key_missing', 'Master key not provided.', ['status' => 401]);
		}
		if ( ! is_scalar( $master_key ) || ! hash_equals( (string) $master_key, $incoming_key ) ) {
			return new WP_Error('invalid_master_key', 'Master key mismatch.', ['status' => 401]);
		}

		$auth_header = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '';
		if ( ! preg_match('/Bearer\s(\S+)/', $auth_header, $matches) ) {
			return new WP_Error('no_token', 'Authorization token missing.', ['status' => 401]);
		}
		$token = sanitize_text_field($matches[1]);

		$saas_user_id = $this->appwplp_validate_bearer_token( $token );
		if ( is_wp_error( $saas_user_id ) ) {
			return $saas_user_id;
		}

		$owner_check = $this->appwplp_verify_token_owner( $saas_user_id );
		if ( is_wp_error( $owner_check ) ) {
			return $owner_check;
		}

		return true; // All good → allow callback
	}

	public function permission_callback_for_wplp_connect_site(WP_REST_Request $request) {
		$this->settings = new WP_Legal_Pages_Settings();

		/*
		 * Signature first. It is local, and it is the check an unauthenticated
		 * caller cannot get past, so nothing expensive - least of all an
		 * outbound request to the app - runs ahead of it.
		 */
		$signature_check = $this->appwplp_verify_hmac_signature( $request );
		if ( is_wp_error( $signature_check ) ) {
			return $signature_check;
		}

		$auth_header = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '';

		if ( ! preg_match( '/Bearer\s(\S+)/', $auth_header, $matches ) ) {
			return new WP_Error(
				'no_token',
				'Authorization token missing.',
				[ 'status' => 401 ]
			);
		}

		$token = sanitize_text_field( $matches[1] );

		$saas_user_id = $this->appwplp_validate_bearer_token( $token );
		if ( is_wp_error( $saas_user_id ) ) {
			return $saas_user_id;
		}

		// A site connecting for the first time has no owner on record yet.
		$owner_check = $this->appwplp_verify_token_owner( $saas_user_id, true );
		if ( is_wp_error( $owner_check ) ) {
			return $owner_check;
		}

		$username = sanitize_email( $request->get_param( 'username' ) );

		if ( ! is_email( $username ) ) {
			return new WP_Error( 'invalid_email', 'A valid email address is required.', [ 'status' => 400 ] );
		}

		$user = get_user_by( 'email', $username );

		if ( ! $user ) {
			return new WP_Error(
				'invalid_user',
				'User does not exist.',
				[ 'status' => 401 ]
			);
		}

		if ( ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error(
				'invalid_user',
				'User is not an administrator.',
				[ 'status' => 403 ]
			);
		}

		return true;
	}
	public function permission_callback_with_master_key_validation_only( WP_REST_Request $request ) {
		/*
		 * No bearer token on this route - the app calls it directly - so there
		 * is no token owner to check. The signature and the master key are the
		 * whole gate, and the signature goes first.
		 */
		$signature_check = $this->appwplp_verify_hmac_signature( $request );
		if ( is_wp_error( $signature_check ) ) {
			return $signature_check;
		}

		$this->settings = new WP_Legal_Pages_Settings();
		$master_key     = $this->settings->get( 'api', 'token' );

		$body = $request->get_json_params();
		$incoming_key = isset($body['master_key']) ? sanitize_text_field($body['master_key']) : '';
		if ( empty($incoming_key) ) {
			return new WP_Error('master_key_missing', 'Master key not provided.', ['status' => 401]);
		}
		if ( ! is_scalar( $master_key ) || ! hash_equals( (string) $master_key, $incoming_key ) ) {
			return new WP_Error('invalid_master_key', 'Master key mismatch.', ['status' => 401]);
		}

		return true; // All good → allow callback
	}
	function wplp_generate_api_secret() {
	    // Check if secret already exists
	    if ( get_option('wplegalpages_api_secret') ) {
	        return get_option('wplegalpages_api_secret');
	    }

	    // Generate a 32-character alphanumeric secret
	    $secret = wp_generate_password(32, false);
	
	    // Store it in WP options
	    update_option('wplegalpages_api_secret', $secret);

	    return $secret;
	}


	/**
	 * REST API callback to update and store the subscription payment status.
	 *
	 * This endpoint is hit by the main site to inform the client site about the subscription payment status.
	 * It either sets or deletes a transient based on whether the payment is 'completed' or not.
	 *
	 * @param WP_REST_Request $request The REST request object containing the payment status.
	 *
	 * @return WP_REST_Response The response confirming the updated status.
	 */
	public function wplegalpages_get_wplp_payment_status( WP_REST_Request $request ) {

		$payment_status = $request->get_param( 'payment_status' );

		if ( 'completed' === $payment_status ) {
			delete_transient( 'app_wplp_subscription_payment_status_failed' );
			$message = 'Completed';
		} else {
			set_transient( 'app_wplp_subscription_payment_status_failed', true, 7 * DAY_IN_SECONDS );
			$message = 'Failed';
		}

		return rest_ensure_response(
			array(
				'message' => 'Status Changed to ' . $message,
			)
		);
	}

	/**
	 * REST API callback to update the local subscription status to either 'active' or 'pending-cancel'.
	 *
	 * This endpoint is called by the main site to notify the client site about the subscription status change.
	 * It updates or deletes an option based on the received status.
	 *
	 * @param WP_REST_Request $request The REST request object containing the subscription status.
	 *
	 * @return WP_REST_Response The response confirming the updated status.
	 */
	public function wplegalpages_set_subscription_payment_pending_cancel( WP_REST_Request $request ) {

		$subscription_status = $request->get_param( 'subscription_status' );

		if ( 'active' === $subscription_status ) {
			delete_option( 'app_wplp_subscription_status_pending_cancel' );
			$message = 'Active';
		} else {
			update_option( 'app_wplp_subscription_status_pending_cancel', 1 );

			require_once plugin_dir_path( __DIR__ ) . 'includes/class-wp-legal-app-auth.php';
			$auth = new WP_Legal_Pages_App_Auth();
			$auth->perform_disconnect();

			$message = 'Pending Cancel';
		}

		return rest_ensure_response(
			array(
				'message' => 'Subscription Status Changed to ' . $message,
			)
		);
	}

	/**
	 * Fucntion to disconnect account when site deleted from saas dashboard
	 */
	public function disconnect_account_request(){

		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';
		$settings   = new WP_Legal_Pages_Settings();
		$options    = $settings->get_defaults();
		$product_id = $settings->get( 'account', 'product_id' );

		global $wcam_lib_legalpages;
		$activation_status = get_option( $wcam_lib_legalpages->wc_am_activated_key );

		$args = array(
			'api_key' => $settings->get( 'api', 'token' ),
		);
		update_option( 'wpeka_api_framework_app_settings', $options );

		if ( false !== get_option( 'wplegal_api_framework_app_settings' ) ) {
			update_option( 'wplegal_api_framework_app_settings', $options );
		}

		update_option( $wcam_lib_legalpages->wc_am_activated_key, 'Deactivated' );

		if ( isset( $wcam_lib_legalpages->data[ $wcam_lib_legalpages->wc_am_activated_key ] ) ) {
			update_option( $wcam_lib_legalpages->data[ $wcam_lib_legalpages->wc_am_activated_key ], 'Deactivated' );
		}
	}

	/* Added endpoint to send dashboard data from plugin to the saas appwplp server */
	public function wplp_send_data_to_dashboard_appwplp_server(WP_REST_Request $request  ){		
		$current_user = wp_get_current_user();
		$client_site_name = get_bloginfo('name');
		
		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';
		$this->settings = new WP_Legal_Pages_Settings();
		$user_email_id         = $this->settings->get_email();


		$is_user_connected = $this->settings->is_connected();

		global $wpdb;
		$post_tbl     = $wpdb->prefix . 'posts';
		$postmeta_tbl = $wpdb->prefix . 'postmeta';
		$post_tbl     = esc_sql( $post_tbl );
		$postmeta_tbl = esc_sql( $postmeta_tbl );
		
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"
				SELECT COUNT(*) 
				FROM %i AS ptbl, %i AS pmtbl 
				WHERE ptbl.ID = pmtbl.post_id 
				AND ptbl.post_status = %s 
				AND pmtbl.meta_key = %s
				",
				$post_tbl,
				$postmeta_tbl,
				'publish',
				'is_legal'
			)
		);
				
		$pagesresult = $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT ptbl.post_title 
				FROM %i AS ptbl, %i AS pmtbl 
				WHERE ptbl.ID = pmtbl.post_id 
				AND ptbl.post_status = %s 
				AND pmtbl.meta_key = %s
				",
				$post_tbl,
				$postmeta_tbl,
				'publish',
				'is_legal'
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	

		$titles = array_column($pagesresult, 'post_title');
		$policy_preview = get_option('policy_preview', array());

		return rest_ensure_response(
			array(
				'success' => true,
				'is_user_connected'                => $is_user_connected,
				'client_site_url'                  => get_site_url(),
				'user_email_id'					   => $user_email_id,
				'legal_pages_published'			   => $count,
				'page_results'					   => $titles,
				'client_site_name'				   => $client_site_name,
				'api_secret' 					   => get_option('wplegalpages_api_secret'),
				'policy_preview'				   => $policy_preview,
			)
		);
	}

	// Function to resync all sites when user updates plan from react saas
	function wplp_resync_all_sites( WP_REST_Request $request ) {
		
		$payload = $request->get_json_params();
		if (
			empty( $payload['response'] ) ||
			empty( $payload['response']['account'] ) ||
			empty( $payload['response']['account']['product_id'] )
		) {
			return new WP_REST_Response(
				[ 'error' => 'Invalid payload' ],
				400
			);
		}

		
		global $wcam_lib_legalpages;
		$data        = $payload['response'];
		//get option first
		$existing_data = get_option( 'wpeka_api_framework_app_settings', [] );
		$data = array_replace_recursive( $existing_data, $data );

		$is_free_trial 	= $payload['is_free_trial'] ?? 0;


		if ( $is_free_trial === 0 || $is_free_trial === '0' || $is_free_trial === false || $is_free_trial === 'false' ) {
			delete_option( 'wplp_free_trial_data' );
		}
		//update option
		update_option( 'wpeka_api_framework_app_settings', $data );

		$wcam_lib_legalpages->product_id = $data['account']['product_id'] ?? '';

		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';
		if ( isset( $payload['update_options'] ) ) {

			if ( $payload['update_options'] === 'success' ) {
				update_option( $wcam_lib_legalpages->wc_am_activated_key, 'Activated' );
				update_option( $wcam_lib_legalpages->wc_am_deactivate_checkbox_key, 'off' );
			}
		} else {
			update_option( $wcam_lib_legalpages->wc_am_activated_key, 'Activated' );
		}

		return new WP_REST_Response(
			[ 'status' => 'connected', 'plan_synced' => true ],
			200
		);
	}

	/* Added endpoint to send dashboard data from plugin to the saas react dashboard */
	public function wplp_send_data_to_dashboard_appwplp_react_app(WP_REST_Request $request  ){
		ob_start();

		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

		$this->settings = new WP_Legal_Pages_Settings();
		$api_user_plan = $this->settings->get_plan();
		$product_id = $this->settings->get( 'account', 'product_id' );

		$api_key    = $this->settings->get( 'api', 'token' );
		$id = $this->settings->get_user_id();

		$args = array(
			'api_key' => $api_key,
		);

		global $wcam_lib_legalpages;

		update_option( $wcam_lib_legalpages->wc_am_product_id, $product_id );
		update_option(
			$wcam_lib_legalpages->data_key,
			array(
				$wcam_lib_legalpages->data_key . '_api_key' => $api_key,
			),
		);

		$activate_args = $wcam_lib_legalpages->activate( $args, $product_id );
		$status_args   = $wcam_lib_legalpages->status( $args, $product_id );

		$user_info[] = array(
			'id'			=> $id,
			'status_args'	=> $status_args,
			'activate_args'	=> $activate_args,
			'wc_am_activated_key' => $wcam_lib_legalpages->data
		);

		global $wpdb;
		$post_tbl     = $wpdb->prefix . 'posts';
		$postmeta_tbl = $wpdb->prefix . 'postmeta';
		$post_tbl     = esc_sql( $post_tbl );
		$postmeta_tbl = esc_sql( $postmeta_tbl );
		
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"
				SELECT COUNT(*) 
				FROM %i AS ptbl, %i AS pmtbl 
				WHERE ptbl.ID = pmtbl.post_id 
				AND ptbl.post_status = %s 
				AND pmtbl.meta_key = %s
				",
				$post_tbl,
				$postmeta_tbl,
				'publish',
				'is_legal'
			)
		);
				
		$policy_preview = get_option('policy_preview', array());
		
		ob_end_clean();
		return rest_ensure_response(
			array(
				'success' => true,
				'user_plan'                		   => $api_user_plan,
				'product_id' 					   => $product_id,
				'legal_pages_published'			   => $count,
				'policy_preview'				   => $policy_preview,
				'userInfo'						   => $user_info ?? [],
				'complianceWizardCompleted'	 	   => get_option('wplp_compliance_wizard_completed') ?? false,
			)
		);
	}

	function lp_get_option($key, $default) {
	    $value = get_option($key);

	    if ($value === false || $value === null || $value === '') {
	        return $default;
	    }

	    return $value;
	}

	/**
	 * Store SSL and Cookie Consent plugin status in lp_general,
	 * used by the GDPR Privacy Policy page settings.
	 *
	 * @return array Updated lp_general option.
	 */
	public function wplp_sync_site_status() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$lp_general = get_option( 'lp_general' );
		if ( ! is_array( $lp_general ) ) {
			$lp_general = array();
		}

		$ssl_active               = (int) ( 'https' === wp_parse_url( get_site_url(), PHP_URL_SCHEME ) );
		$cookie_consent_installed = (int) is_plugin_active( 'gdpr-cookie-consent/gdpr-cookie-consent.php' );

		if ( ! isset( $lp_general['ssl_active'], $lp_general['cookie_consent_installed'] )
			|| (int) $lp_general['ssl_active'] !== $ssl_active
			|| (int) $lp_general['cookie_consent_installed'] !== $cookie_consent_installed ) {
			$lp_general['ssl_active']               = $ssl_active;
			$lp_general['cookie_consent_installed'] = $cookie_consent_installed;
			update_option( 'lp_general', $lp_general );
		}

		return $lp_general;
	}

 	public function wplp_fetch_legal_pages_data_react_app( WP_REST_Request $request ) {
		ob_start();

		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

		$settings = new WP_Legal_Pages_Settings();
	
		if ( class_exists( 'WP_Legal_Pages' ) ) {
			$lp_obj = new WP_Legal_Pages();
		}

		$api_user_plan = $settings->get_plan();
		$product_id = $settings->get( 'account', 'product_id' );
		$api_key    = $settings->get( 'api', 'token' );
		$id = $settings->get_user_id();

		$args = array(
			'api_key' => $api_key,
		);

		global $wcam_lib_legalpages;

		update_option( $wcam_lib_legalpages->wc_am_product_id, $product_id );
		update_option(
			$wcam_lib_legalpages->data_key,
			array(
				$wcam_lib_legalpages->data_key . '_api_key' => $api_key,
			),
		);

		$activate_args = $wcam_lib_legalpages->activate( $args, $product_id );
		$status_args   = $wcam_lib_legalpages->status( $args, $product_id );

		$user_info[] = array(
			'id'			=> $id,
			'status_args'	=> $status_args,
			'activate_args'	=> $activate_args,
			'wc_am_activated_key' => $wcam_lib_legalpages->data
		);

		global $wpdb;
		$post_tbl     = $wpdb->prefix . 'posts';
		$postmeta_tbl = $wpdb->prefix . 'postmeta';
		$post_tbl     = esc_sql( $post_tbl );
		$postmeta_tbl = esc_sql( $postmeta_tbl );
		
		$pagesresult = $wpdb->get_results(
		    $wpdb->prepare(
		        "
		        SELECT 
					ptbl.ID,
					ptbl.post_title,
		            ptbl.post_modified,
		            ptbl.guid,
					ptbl.post_content,
		            lpt.meta_value AS legal_page_type,
		            lpv.meta_value AS legal_page_version
		        FROM %i AS ptbl
		        INNER JOIN %i AS islegal
		            ON ptbl.ID = islegal.post_id
		            AND islegal.meta_key = %s
		        INNER JOIN %i AS lpt
		            ON ptbl.ID = lpt.post_id
		            AND lpt.meta_key = %s
				LEFT JOIN %i AS lpv
					ON ptbl.ID = lpv.post_id
					AND lpv.meta_key = %s
		        WHERE ptbl.post_status = %s
		        ",
		        $post_tbl,
		        $postmeta_tbl,
		        'is_legal',
		        $postmeta_tbl,
		        'legal_page_type',
				$postmeta_tbl,
				'_wplp_legal_page_version',
		        'publish'
		    )
		);

		foreach ( $pagesresult as $res ) {
			$created_policies[] = array(
				'title'    		=> $res->post_title,
				'lastUpdated' 	=> get_gmt_from_date( $res->post_modified ),
				'isActive'		=> true,
				'liveLink'		=> $res->guid,
				'icon'   		=> $res->legal_page_type,
				'description' 	=> "",
				'content'		=> $res->post_content,
				'postID'		=> $res->ID,
				'version'		=> ! empty( $res->legal_page_version ) ? $res->legal_page_version : '1',
			);
		}

		foreach ( $pagesresult as $res ) {
			$page_options_array[] = array(
				'label' => $res->post_title,
				'value' => $res->ID,
			);
		}

		foreach ( $pagesresult as $res ) {
			$template_options[] = array(
				'label' => $res->post_title,
				'value' => $res->legal_page_type,
			);
		}

		$created_popups = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, popup_name, popup_template FROM %i', $lp_obj->popuptable )
		);

		$lp_general = $this->wplp_sync_site_status();
		$lp_footer_options = get_option( 'lp_footer_options' );
		$lp_banner_options = get_option( 'lp_banner_options' );

		$business_info[] = array(
			'domain' => !empty($lp_general['domain']) ? $lp_general['domain'] : get_bloginfo('url'),
			'business'			=> $lp_general['business'],
			'trading'			=> $lp_general['trading'],
			'phone'				=> $lp_general['phone'],
			'street'			=> $lp_general['street'],
			'cityState'			=> $lp_general['cityState'],
			'country'			=> $lp_general['country'],
			'email'				=> $lp_general['email'],
			'address'			=> $lp_general['address'],
			'niche'				=> $lp_general['niche'] ?? '',
			'facebookUrl'		=> $lp_general['facebook-url'],
			'googleUrl'			=> $lp_general['google-url'],
			'twitterUrl'		=> $lp_general['twitter-url'],
			'linkedInUrl'		=> $lp_general['linkedin-url'],
			'date'				=> $lp_general['date'],
			'days'				=> $lp_general['days'],
			'duration'			=> $lp_general['duration'],
			'disclosingParty'	=> $lp_general['disclosing-party'],
			'recipientParty'	=> $lp_general['recipient-party'],
			'last_updated'	    => $lp_general['last_updated'] ?? '',
			'legalForm'			=> $lp_general['legal_form'] ?? '',
			'legalFormOptions'	=> $this->get_legal_form_options() ?? array(),
			'representatives'	=> $lp_general['representatives'] ?? '',
			'registrationNo'	=> $lp_general['registration_no'] ?? '',
			'regAuthority'		=> $lp_general['reg_authority'] ?? '',
			'vatId'				=> $lp_general['vat_id'] ?? '',
			'ssl_active'		=> $lp_general['ssl_active'],
			'cookie_consent_installed'	=> $lp_general['cookie_consent_installed'],
		);

		$advanced_info[] = array(
			'search'				=> $lp_general['search'],
			'affiliate_disclosure'	=> $lp_general['affiliate-disclosure'],
			'show_credits'          => isset($lp_general['generate']) ? !boolval($lp_general['generate']) : true,
			'block_enabled'			=> get_option( 'wplegalpages_is_block_enabled' ),
		);

		$compliances_info[] = array(
			'footerSettings'    => array(
                'is_footer'                => $lp_general['is_footer'] ?? false,
                'footer_pages'            => $lp_footer_options['footer_legal_pages'] ?? [],
                'legal_page_options'    => $page_options_array ?? [],
                'footer_bg_color'        => $lp_footer_options['footer_bg_color'] ?? "#ffffff",
                'footer_font'            => $lp_footer_options['footer_font'] ?? "Open Sans",
                'footer_font_size'        => $lp_footer_options['footer_font_size'] ?? "16",
                'footer_text_color'        => $lp_footer_options['footer_text_color'] ?? "#333333",
                'footer_text_align'        => $lp_footer_options['footer_text_align'] ?? "center",
                'footer_link_color'        => $lp_footer_options['footer_link_color'] ?? "#333333",
                'footer_separator'        => $lp_footer_options['footer_separator'] ?? "",
                'footer_new_tab'        => $lp_footer_options['footer_new_tab'] ?? false,
                'footer_custom_css'        => $lp_footer_options['footer_custom_css'] ?? "",
            ),
            'announcementBannerSettings'    => array(
                'is_banner'                    => $lp_general['is_banner'] ?? false,
                'bar_position'                => $lp_banner_options['bar_position'] ?? "top",
                'bar_type'                    => $lp_banner_options['bar_type'] ?? "fixed",
                'bar_num_of_days'            => $lp_banner_options['bar_num_of_days'] ?? "1",
                'banner_message'            => $lp_banner_options['banner_message'] ?? "Our [wplegalpages_page_link] have been updated on [wplegalpages_last_updated].",
                'banner_multiple_messages'    => $lp_banner_options['banner_multiple_message'] ?? "Our [wplegalpages_page_link] pages have recently been updated.",
                'banner_close_message'        => $lp_banner_options['banner_close_message'] ?? "Close",
                'banner_bg_color'            => $lp_banner_options['banner_bg_color'] ?? "#ffffff",
                'banner_font'                => $lp_banner_options['banner_font'] ?? "Open Sans",
                'banner_font_size'            => $lp_banner_options['banner_font_size'] ?? "16",
                'banner_text_color'            => $lp_banner_options['banner_text_color'] ?? "#000000",
                'banner_link_color'            => $lp_banner_options['banner_link_color'] ?? "#000000",
                'banner_custom_css'            => $lp_banner_options['banner_custom_css'] ?? "",
            ),
			'ageVerificationSettings'	=> array(
				'is_age'					=> $this->lp_get_option( '_lp_require_for', 'content' ),
				'age_verify_for'			=> $this->lp_get_option( '_lp_always_verify', 'all' ),
				'minimum_age'				=> $this->lp_get_option( '_lp_minimum_age', 18 ),
				'age_type_option'			=> $this->lp_get_option( '_lp_display_option', 'button' ),
				'age_popup_no'				=> $this->lp_get_option( '_lp_age_popup_no', '1' ),
				'age_yes_button'			=> $this->lp_get_option( 'lp_eu_button_text', 'Yes, I am' ),
				'age_no_button'				=> $this->lp_get_option( 'lp_eu_button_text_no', 'No, I am not' ),
				'redirect_url'				=> $this->lp_get_option( '_lp_redirect_url', '' ),
				'age_description'			=> $this->lp_get_option( '_lp_description', 'You must be at least {age} years old to enter this site. {form}' ),
				'invalid_age_description'	=> $this->lp_get_option( '_lp_invalid_description', 'Sorry, you do not meet the age requirement to enter this site.' ),
			),
		);

		$create_popup_settings[] = array(
			'popupCounter'				=> count( $created_popups ) ?? 0,
			'createdPopups'				=> $created_popups ?? [],
		);

		require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-page.php';
		$lp            = new WP_Legal_Pages_Wizard_Page();
		$languages    = $lp->get_available_languages();

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$translations = wp_get_available_translations();

		$lang_options   = array();
		$lang_options[] = array(
			'value'    => 'en_US',
			'label'    => 'English (United States)',
		);
		foreach ( $languages as $locale ) {
			if ( isset( $translations[ $locale ] ) ) {
				$translation = $translations[ $locale ];
				$lang_options[]   = array(
					'value'    => $translation['language'],
					'label'    => $translation['native_name'],
				);
			}
		}
		ob_end_clean();
		return rest_ensure_response(
			array(
				'success' => true,
				'plan'                		      			=> $api_user_plan,
				'product_id' 					  			=> $product_id,
				'createdPolicies'				   			=> $created_policies ?? [],
				'businessInfo'					   			=> $business_info ?? [],
				'compliancesInfo'				   			=> $compliances_info ?? [],
				'advancedInfo'					   			=> $advanced_info ?? [],
				'languages'						   			=> $lang_options ?? [],
				'selected_lang'					   			=> $lp_general['language'] ?? 'en_US',
				'createPopupSettings'			   			=> $create_popup_settings ?? [],
				'templateOptions'				   			=> $template_options ?? [],
				'userInfo'						   			=> $user_info ?? [],
				'pro_privacy_policy_third_party_services' 	=> $this->wplegalpages_get_gdpr_sections(),
				'recommendedPolicyMap'						=> get_option( 'wplp_ai_recommended_policy_map' ) ?? [],
			)
		);
	}

	public static function wplegalpages_get_gdpr_sections() {

		$sections = array();

		// -------------------------------------------------
		// Plugin not installed
		// -------------------------------------------------
		if ( ! file_exists( WP_PLUGIN_DIR . '/gdpr-cookie-consent' ) ) {

			$sections[] = array(
				'id'          => 'gdpr_third_party_services',
				'title'       => '<strong>To scan website for third-party services, install and activate plugin <a href="https://wordpress.org/plugins/gdpr-cookie-consent/" target="_blank">GDPR Cookie Consent</a>.</strong>',
				'description' => '',
				'type'        => 'section',
				'position'    => 1,
				'parent'      => 'allow_third_party_yes',
				'collapsible' => '',
				'sub_fields'  => array(),
			);

			return $sections;
		}

		// -------------------------------------------------
		// Plugin installed but not active
		// -------------------------------------------------
		if ( ! is_plugin_active( 'gdpr-cookie-consent/gdpr-cookie-consent.php' ) ) {

			$sections[] = array(
				'id'          => 'gdpr_third_party_services',
				'title'       => '<strong><a href="' . admin_url( 'plugins.php' ) . '" target="_blank">Activate</a> plugin GDPR Cookie Consent, to scan for third-party services on your website.</strong>',
				'description' => '',
				'type'        => 'section',
				'position'    => 1,
				'parent'      => 'allow_third_party_yes',
				'collapsible' => '',
				'sub_fields'  => array(),
			);

			return $sections;
		}

		// -------------------------------------------------
		// Check last scan
		// -------------------------------------------------
		global $wpdb;

		$scan_table = $wpdb->prefix . 'wpl_cookie_scan';
		$sql        = "SELECT * FROM `$scan_table` ORDER BY id_wpl_cookie_scan DESC LIMIT 1";
		$last_scan  = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore

		// -------------------------------------------------
		// No scan yet
		// -------------------------------------------------
		if ( ! $last_scan ) {

			$sections[] = array(
				'id'          => 'gdpr_third_party_services',
				'title'       => '<strong><a href="' . admin_url( 'admin.php?page=gdpr-cookie-consent#cookie_settings#cookie_list' ) . '" target="_blank">Scan now</a> to automatically detect third-party services on your website.</strong>',
				'description' => '',
				'type'        => 'section',
				'position'    => 1,
				'parent'      => 'allow_third_party_yes',
				'collapsible' => '',
				'sub_fields'  => array(),
			);

			return $sections;
		}

		// -------------------------------------------------
		// Scan exists
		// -------------------------------------------------
		$last_scan_date = gmdate( 'F j, Y g:i a T', $last_scan['created_at'] );

		$args = array(
			'post_type'   => 'gdprpolicies',
			'post_status' => 'publish',
			'numberposts' => 100,
		);

		$gdpr_posts = get_posts( $args );

		// -------------------------------------------------
		// Services detected
		// -------------------------------------------------
		if ( ! empty( $gdpr_posts ) ) {

			$sub_fields = array();
			$position   = 1;

			foreach ( $gdpr_posts as $post ) {

				$service_name          = str_replace( ' ', '_', $post->post_title );
				$service_name_prefixed = $post->ID . 'gdpr_scanned_' . $service_name;

				$sub_fields[] = array(
					'id'          => $service_name_prefixed,
					'title'       => $post->post_title,
					'description' => '',
					'type'        => 'checkbox',
					'position'    => $position,
					'name'        => $service_name_prefixed,
					'value'       => 1,
					'checked'     => true,
					'sub_fields'  => array(),
				);

				$position++;
			}

			$sections[] = array(
				'id'          => 'gdpr_third_party_services',
				'title'       => '<strong>Last scan:</strong> ' . $last_scan_date . '<br>Third-party services detected:',
				'description' => '',
				'type'        => 'section',
				'position'    => 1,
				'parent'      => 'allow_third_party_yes',
				'collapsible' => '',
				'sub_fields'  => $sub_fields,
			);

			return $sections;
		}

		// -------------------------------------------------
		// No services detected
		// -------------------------------------------------
		$sections[] = array(
			'id'          => 'gdpr_third_party_services',
			'title'       => '<strong>Last scan:</strong> ' . $last_scan_date . '<br>No third-party services detected.',
			'description' => '',
			'type'        => 'section',
			'position'    => 1,
			'parent'      => 'allow_third_party_yes',
			'collapsible' => '',
			'sub_fields'  => array(),
		);

		return $sections;
}
	public function wplp_get_page_settings_for_react_app(WP_REST_Request $request){

		$page = $request->get_param( 'page' );
		$pid = $request->get_param( 'pid' );

		if ( empty( $page ) ) {
			return new WP_REST_Response(
				array(
					'settings' => array(),
					'options'  => array(),
				),
				400
			);
		}
			

		if ( empty( $pid ) ) {
			return array(
				'settings' => array(),
				'options'  => array(),
			);
		}

		switch ( $page ) {

			case 'terms_of_use_free':
				$settings = get_post_meta( $pid, 'legal_page_terms_of_use_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_terms_of_use_options', true );
				break;

			case 'fb_policy':
				$settings = get_post_meta( $pid, 'legal_page_fb_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_fb_policy_options', true );
				break;

			case 'affiliate_agreement':
				$settings = get_post_meta( $pid, 'legal_page_affiliate_agreement_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_affiliate_agreement_options', true );
				break;

			case 'standard_privacy_policy':
				$settings = get_post_meta( $pid, 'legal_page_standard_privacy_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_standard_privacy_policy_options', true );
				break;

			case 'terms_of_use':
				$settings = get_post_meta( $pid, 'legal_page_clauses', true );
				$options  = get_post_meta( $pid, 'legal_page_clauses_options', true );
				break;

			case 'california_privacy_policy':
				$settings = get_post_meta( $pid, 'legal_page_ccpa_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_ccpa_options', true );
				break;

			case 'gdpr_privacy_policy':
				$settings = get_post_meta( $pid, 'legal_page_gdpr_privacy_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_gdpr_privacy_policy_options', true );
				break;

			case 'privacy_policy':
				$settings = get_post_meta( $pid, 'legal_page_privacy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_privacy_options', true );
				break;

			case 'returns_refunds_policy':
				$settings = get_post_meta( $pid, 'legal_page_returns_refunds_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_returns_refunds_options', true );
				break;

			case 'impressum':
				$settings = get_post_meta( $pid, 'legal_page_impressum_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_impressum_options', true );
				break;

			case 'custom_legal':
				$settings = get_post_meta( $pid, 'legal_page_custom_legal_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_custom_legal_options', true );
				break;

			case 'end_user_license':
				$settings = get_post_meta( $pid, 'legal_page_end_user_license_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_end_user_license_options', true );
				break;

			case 'digital_goods_refund_policy':
				$settings = get_post_meta( $pid, 'legal_page_digital_goods_refund_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_digital_goods_refund_policy_options', true );
				break;

			case 'dmca':
				$settings = get_post_meta( $pid, 'legal_page_dmca_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_dmca_policy_options', true );
				break;

			case 'cookies_policy':
				$settings = get_post_meta( $pid, 'legal_page_cookies_policy_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_cookies_policy_options', true );
				break;

			case 'general_disclaimer':
				$settings = get_post_meta( $pid, 'legal_page_general_disclaimer_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_general_disclaimer_options', true );
				break;

			case 'earnings_disclaimer':
				$settings = get_post_meta( $pid, 'legal_page_earnings_disclaimer_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_earnings_disclaimer_options', true );
				break;

			case 'coppa':
				$settings = get_post_meta( $pid, 'legal_page_coppa_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_coppa_options', true );
				break;
			
			case 'cvd_policy':
				$settings = get_post_meta( $pid, 'legal_page_cvd_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_cvd_options', true );
				break;

			case 'doc_policy':
				$settings = get_post_meta( $pid, 'legal_page_doc_settings', true );
				$options  = get_post_meta( $pid, 'legal_page_doc_options', true );
				break;
			
			default:
				return array(
					'settings' => array(),
					'options'  => array(),
				);
		}

		return array(
			'page_settings' => $settings ? $this->convert_settings_to_array( $settings ) : array(),
			'options'  => $options ? $options : array(),
		);
	}

	public function wplp_save_page_for_react_app( WP_REST_Request $request ){
		$page_content = $request->get_param( 'content' );
		$page_title   = $request->get_param( 'title' );
		$page_slug    = $request->get_param( 'slug' );
		$page_settings = $request->get_param( 'settings' );
		$page_options = $request->get_param( 'options' );
		$policy_version = $request->get_param( 'policy_version' );
		$post_id	  = $request->get_param( 'post_id' ) ?? null;
		$last_updated = $request->get_param( 'last_updated' );
		$business_info = $request->get_param( 'business' );

		if ( empty( $page_slug ) || empty( $page_title ) || empty( $page_content ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Page title and content are required.',
				),
				400
			);
		}
		$post_args = array();
		if($post_id){
			$current_status = get_post_status( $post_id );
			$post_args = array(
				'ID'           => $post_id,
				'post_title'   => apply_filters( 'the_title', $page_title ),
				'post_content' => $page_content,
				'post_status'  => $current_status ?: 'draft',
			);
			$pid = wp_update_post( $post_args );
		}
		else {
			$post_args = array(
				'post_title'   => apply_filters( 'the_title', $page_title ),
				'post_content' => $page_content,
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_author'  => "",
			);
			$pid = wp_insert_post( $post_args );
		}
		/*
		 * This request runs without a logged-in WP user, so wp_insert_post()
		 * applies kses to post_content, which strips <iframe> (e.g. embedded
		 * maps). Allow iframes for this save only.
		 */
		$allow_iframe = function ( $tags, $context ) {
			if ( 'post' === $context ) {
				$tags['iframe'] = array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'style'           => true,
					'title'           => true,
					'frameborder'     => true,
					'scrolling'       => true,
					'allow'           => true,
					'allowfullscreen' => true,
					'loading'         => true,
					'referrerpolicy'  => true,
				);
			}
			return $tags;
		};
		add_filter( 'wp_kses_allowed_html', $allow_iframe, 10, 2 );
		$pid = wp_insert_post( $post_args );
		remove_filter( 'wp_kses_allowed_html', $allow_iframe, 10 );

		update_post_meta( $pid, 'is_legal', 'yes' );
		update_post_meta( $pid, 'legal_page_type', $page_slug );

		$policy_version = is_scalar( $policy_version ) ? sanitize_text_field( (string) $policy_version ) : '';
		if ( '' === $policy_version ) {
			$policy_version = get_post_meta( $pid, '_wplp_legal_page_version', true ) ?: '1';
		}
		update_post_meta( $pid, '_wplp_legal_page_version', $policy_version );

		$page_settings = $this->populate_settings_with_options( $page_settings, $page_options );

		switch ( $page_slug ) {

			case 'terms_of_use':
				update_post_meta( $pid, 'legal_page_clauses', $page_settings );
				update_post_meta( $pid, 'legal_page_clauses_options', $page_options );
				update_option( 'wplegal_terms_of_use_page', $pid );
				break;

			case 'terms_of_use_free':
				update_post_meta( $pid, 'legal_page_terms_of_use_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_terms_of_use_options', $page_options );
				update_option( 'wplegal_terms_of_use_free_page', $pid );
				break;

			case 'fb_policy':
				update_post_meta( $pid, 'legal_page_fb_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_fb_policy_options', $page_options );
				update_option( 'wplegal_fb_policy_page', $pid );
				break;

			case 'affiliate_agreement':
				update_post_meta( $pid, 'legal_page_affiliate_agreement_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_affiliate_agreement_options', $page_options );
				update_option( 'wplegal_affiliate_agreement_page', $pid );
				break;

			case 'standard_privacy_policy':
				update_post_meta( $pid, 'legal_page_standard_privacy_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_standard_privacy_policy_options', $page_options );
				update_option( 'wplegal_standard_privacy_policy_page', $pid );
				break;

			case 'california_privacy_policy':
				update_post_meta( $pid, 'legal_page_ccpa_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_ccpa_options', $page_options );
				update_option( 'wplegal_california_privacy_policy_page', $pid );
				break;

			case 'privacy_policy':
				update_post_meta( $pid, 'legal_page_privacy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_privacy_options', $page_options );
				update_option( 'wplegal_privacy_policy_page', $pid );
				break;

			case 'returns_refunds_policy':
				update_post_meta( $pid, 'legal_page_returns_refunds_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_returns_refunds_options', $page_options );
				update_option( 'wplegal_returns_refunds_policy_page', $pid );
				break;

			case 'impressum':
				update_post_meta( $pid, 'legal_page_impressum_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_impressum_options', $page_options );
				update_option( 'wplegal_impressum_page', $pid );
				break;

			case 'custom_legal':
				update_post_meta( $pid, 'legal_page_custom_legal_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_custom_legal_options', $page_options );
				update_option( 'wplegal_custom_legal_page', $pid );
				break;

			case 'end_user_license':
				update_post_meta( $pid, 'legal_page_end_user_license_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_end_user_license_options', $page_options );
				update_option( 'wplegal_end_user_license_page', $pid );
				break;

			case 'digital_goods_refund_policy':
				update_post_meta( $pid, 'legal_page_digital_goods_refund_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_digital_goods_refund_policy_options', $page_options );
				update_option( 'wplegal_digital_goods_refund_policy_page', $pid );
				break;

			case 'dmca':
				update_post_meta( $pid, 'legal_page_dmca_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_dmca_policy_options', $page_options );
				update_option( 'wplegal_dmca_page', $pid );
				break;

			case 'cookies_policy':
				update_post_meta( $pid, 'legal_page_cookies_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_cookies_policy_options', $page_options );
				update_option( 'wplegal_cookies_policy_page', $pid );
				break;

			case 'general_disclaimer':
				update_post_meta( $pid, 'legal_page_general_disclaimer_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_general_disclaimer_options', $page_options );
				update_option( 'wplegal_general_disclaimer_page', $pid );
				break;

			case 'earnings_disclaimer':
				update_post_meta( $pid, 'legal_page_earnings_disclaimer_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_earnings_disclaimer_options', $page_options );
				update_option( 'wplegal_earnings_disclaimer_page', $pid );
				break;

			case 'coppa':
				update_post_meta( $pid, 'legal_page_coppa_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_coppa_options', $page_options );
				update_option( 'wplegal_coppa_policy_page', $pid );
				break;

			case "ccpa_free":
				update_option( 'wplegal_ccpa_free_page', $pid );
				break;

			case "terms_forced":
				update_option( 'wplegal_terms_forced_policy_page', $pid );
				break;

			case "gdpr_cookie_policy":
				update_option( 'wplegal_gdpr_cookie_policy_page', $pid );
				break;

			case "gdpr_privacy_policy":
				update_post_meta( $pid, 'legal_page_gdpr_privacy_policy_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_gdpr_privacy_policy_options', $page_options );
				update_option( 'wplegal_gdpr_privacy_policy_page', $pid );
				break;

			case "blog_comments_policy":
				update_option( 'wplegal_blog_comments_policy_page', $pid );
				break;

			case "linking_policy":
				update_option( 'wplegal_linking_policy_page', $pid );
				break;

			case "external_link_policy":
				update_option( 'wplegal_external_link_policy_page' , $pid );
				break;

			case "digital_goods_refund_policy":
				update_option( 'wplegal_digital_goods_refund_policy_page', $pid );
				break;

			case "affiliate_disclosure":
				update_option( 'wplegal_affiliate_disclosure_page', $pid );
				break;

			case "amazon_affiliate_disclosure":
				update_option( 'wplegal_amazon_affiliate_disclosure_page', $pid );
				break;

			case "testimonials_disclosure":
				update_option( 'wplegal_testimonials_disclosure_page', $pid );
				break;

			case "confidentiality_disclosure":
				update_option( 'wplegal_confidentiality_disclosure_page', $pid );
				break;

			case "advertising_disclosure":
				update_option( 'wplegal_advertising_disclosure_page', $pid );
				break;

			case "medical_disclaimer":
				update_option( 'wplegal_medical_disclaimer_page', $pid );
				break;

			case "newsletters":
				update_option( 'wplegal_newsletters_page', $pid );
				break;
			
			case "antispam":
				update_option( 'wplegal_antispam_page', $pid );
				break;

			case "ftc_statement":
				update_option( 'wplegal_ftc_statement_page', $pid );
				break;

			case "double_dart":
				update_option( 'wplegal_double_dart_page', $pid );
				break;

			case "cpra":
				update_option( 'wplegal_cpra_page', $pid );
				break;

			case "about_us":
				update_option( 'wplegal_about_us_page', $pid ); 
				break;
			
			case 'cvd_policy':
				update_post_meta( $pid, 'legal_page_cvd_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_cvd_options', $page_options );
				update_option( 'wplegal_cvd_page', $pid );
				break;
			
			case 'doc_policy':
				update_post_meta( $pid, 'legal_page_doc_settings', $page_settings );
				update_post_meta( $pid, 'legal_page_doc_options', $page_options );
				update_option( 'wplegal_doc_page', $pid );
				break;
			
			default:
				return new WP_REST_Response(
					array( 'message' => 'Invalid page type' ),
					400
				);
		}

		$lp_general                 = get_option( 'lp_general' );
		$is_edit = $request->get_param( 'is_edit' ) === true;

		if ( ! is_array( $lp_general ) ) {
		    $lp_general = array();
		}
		
		$lp_general['last_updated'] = $last_updated;
		$lp_general['domain']		= $business_info['domain'] ?? '';
		$lp_general['business']		= $business_info['business'] ?? '';
		$lp_general['trading']		= $business_info['trading'] ?? '';
		$lp_general['phone']		= $business_info['phone'] ?? '';
		$lp_general['street']		= $business_info['street'] ?? '';
		$lp_general['cityState']	= $business_info['cityState'] ?? '';
		$lp_general['country']		= $business_info['country'] ?? '';
		$lp_general['email']		= $business_info['email'] ?? '';
		$lp_general['address']		= $business_info['address'] ?? '';
		$lp_general['facebook-url']	= $business_info['facebookUrl'] ?? '';
		$lp_general['google-url']	= $business_info['googleUrl'] ?? '';
		$lp_general['twitter-url']	= $business_info['twitterUrl'] ?? '';
		$lp_general['linkedin-url']	= $business_info['linkedInUrl'] ?? '';
		$lp_general['date']			= $business_info['date'] ?? '';
		$lp_general['days']			= $business_info['days'] ?? '';
		$lp_general['duration']		= $business_info['duration'] ?? '';
		$lp_general['disclosing-party']	= $business_info['disclosingParty'] ?? '';
		$lp_general['recipient-party']	= $business_info['recipientParty'] ?? '';
		$lp_general['legal_form']		= sanitize_text_field( $business_info['legalForm'] ?? '' );
		$lp_general['representatives']	= sanitize_text_field( $business_info['representatives'] ?? '' );
		$lp_general['registration_no']	= sanitize_text_field( $business_info['registrationNo'] ?? '' );
		$lp_general['reg_authority']	= sanitize_text_field( $business_info['regAuthority'] ?? '' );
		$lp_general['vat_id']			= sanitize_text_field( $business_info['vatId'] ?? '' );

		update_option( 'lp_general', $lp_general );

		$url = $is_edit ? get_permalink( $pid ) : admin_url( 'post.php?post=' . $pid . '&action=edit' );
		$url = str_replace( '&amp;', '&', $url );
		$user_email = sanitize_email( $request->get_param('user_email') ?? '' );
		$is_version_update = $request->get_param( 'is_version_update' ) === true;
		
		$this->app_wplp_track_lp_downloaded( 
			$is_version_update ? 'LP Template Updated from SaaS' : 'LP Template Downloaded from SaaS'
			, array(
					'user_email' => $user_email,
					'template'   => $page_slug,
					'title'      => $page_title,
				));
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => 'Page saved successfully.',
				'url'     => $url,
			),
			200
		);
	}

	public function populate_settings_with_options( $settings, $options ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
	
		foreach ( $settings as $index => $item ) {
			$item = (array) $item;
		
			if (
				isset( $item['type'], $item['id'] ) &&
				in_array( $item['type'], ['input', 'checkbox', 'radio', 'textarea', 'toggle'], true )
			) {
				$id = $item['id'];
			
				if ( isset( $options[ $id ] ) ) {
					if ( in_array( $item['type'], ['input', 'textarea'], true ) ) {
						$settings[$index]['value'] = $options[$id];
					} else {
						$settings[$index]['checked'] = $options[$id];
					}
				}
			}
		
			// recurse fields
			if ( !empty( $item['fields'] ) && is_array( $item['fields'] ) ) {
				$settings[$index]['fields'] = $this->populate_settings_with_options( $item['fields'], $options );
			}
		
			// recurse sub_fields
			if ( !empty( $item['sub_fields'] ) && is_array( $item['sub_fields'] ) ) {
				$settings[$index]['sub_fields'] = $this->populate_settings_with_options( $item['sub_fields'], $options );
			}
		}
	
		return $settings;
	}
	
	public function wplp_save_legal_settings_for_react_app ( WP_REST_Request $request ) {
		$lp_general = get_option( 'lp_general' );
		$lp_footer_options = get_option( 'lp_footer_options' );
		$lp_banner_options = get_option( 'lp_banner_options' );

		$lp_general = is_array( $lp_general ) ? $lp_general : array();
		$lp_footer_options = is_array( $lp_footer_options ) ? $lp_footer_options : array();
		$lp_banner_options = is_array( $lp_banner_options ) ? $lp_banner_options : array();

		$save_object = $request->get_param( 'save_object' ) ?: null;
		$footer_object = $request->get_param( 'footer_object' ) ?: null;
		$announcement_object = $request->get_param( 'announcement_object' ) ?: null;
		$age_verification_object = $request->get_param( 'age_verification_object' ) ?: null;

		if ( !empty( $save_object) && is_array( $save_object ) ) {
			if ( isset( $save_object['block_enabled'] ) ) {
				update_option( 'wplegalpages_is_block_enabled', $save_object['block_enabled'] );
			}

			if ( !empty( $footer_object ) && is_array( $footer_object ) ) {
			    $footer_object['show_footer'] = !empty( $save_object['is_footer'] ) ? '1' : '0';
			    $lp_footer_options = array_merge( $lp_footer_options, $footer_object );
			    update_option( 'lp_footer_options', $lp_footer_options );
			}

			if ( !empty( $announcement_object ) && is_array( $announcement_object ) ) {
				$lp_banner_options = array_merge( $lp_banner_options, $announcement_object );
			}
			$lp_banner_options['show_banner'] = !empty( $save_object['is_banner'] ) && 'false' !== $save_object['is_banner'] ? '1' : '0';
			update_option( 'lp_banner_options', $lp_banner_options );

			if( !empty( $age_verification_object ) && is_array( $age_verification_object ) ) {
				update_option( '_lp_require_for', $age_verification_object['is_age'] );
				update_option( '_lp_always_verify', $age_verification_object['age_verify_for'] );
				update_option( '_lp_minimum_age', $age_verification_object['minimum_age'] );
				update_option( '_lp_display_option', $age_verification_object['age_type_option'] );
				update_option( '_lp_age_popup_no', $age_verification_object['age_popup_no'] );
				update_option( 'lp_eu_button_text', $age_verification_object['age_yes_button'] );
				update_option( 'lp_eu_button_text_no', $age_verification_object['age_no_button'] );
				update_option( '_lp_redirect_url', isset( $age_verification_object['redirect_url'] ) ? esc_url_raw( $age_verification_object['redirect_url'], array( 'http', 'https' ) ) : '' );
				update_option( '_lp_description', $age_verification_object['age_description'] );
				update_option( '_lp_invalid_description', $age_verification_object['invalid_age_description'] );
			}

			// Create Popup
			$save_object['is_popup'] = '1';
			update_option( 'lp_popup_enabled', '1' );
			
			$lp_general = array_merge( $lp_general, $save_object );
			update_option( 'lp_general', $lp_general );
		}
		
		return [
			'success' => true,
			'accessed' => true
		];
	}

	public function wplp_save_popup_settings_for_react_app( WP_REST_Request $request ) {

		global $wpdb;
		$lp_obj = new WP_Legal_Pages();

		$popup_data = $request->get_param('popup');

		$popup_id       = isset( $popup_data['id'] ) ? intval( $popup_data['id'] ) : 0;
		$popup_name     = isset( $popup_data['name'] ) ? sanitize_text_field( $popup_data['name'] ) : '';
		$popup_template = isset( $popup_data['template'] ) ? sanitize_text_field( $popup_data['template'] ) : '';

		// UPDATE
		if ( ! empty( $popup_id ) ) {

			$popup_content = $this->wplegalpages_get_page_preview( $popup_template );

			$updated = $wpdb->update(
				$lp_obj->popuptable,
				array(
					'popup_name'     => $popup_name,
					'content'        => $popup_content,
					'popup_template' => $popup_template,
				),
				array( 'id' => $popup_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			if ( $updated === false ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'message' => 'Failed to update popup.',
					),
					500
				);
			}

			return new WP_REST_Response(
				array(
					'success' => true,
					'popup' => array(
						'id'              => $popup_id,
						'popup_name'      => $popup_name,
						'popup_template'  => $popup_template,
					),
				),
				200
			);
		}

		// CREATE
		$popup_content = $this->wplegalpages_get_page_preview( $popup_template );

		$inserted = $wpdb->insert(
			$lp_obj->popuptable,
			array(
				'popup_name'     	=> $popup_name,
				'content' 	  		=> $popup_content,
				'popup_template'	=> $popup_template,
			),
			array( '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Failed to create popup.',
				),
				500
			);
		}

		$new_id = $wpdb->insert_id;

		return new WP_REST_Response(
			array(
				'success' => true,
				'popup' => array(
					'id'              => $new_id,
					'popup_name'      => $popup_name,
					'popup_template'  => $popup_template,
				),
			),
			200
		);
	}

	public function wplp_delete_popup_for_react_app ( WP_REST_Request $request ) {

		global $wpdb;

		$lp_obj = new WP_Legal_Pages();
		$popup_id = $request->get_param( 'popupId' );

		if ( empty( $popup_id ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Popup ID is required.',
				),
				400
			);
		}

		$wpdb->delete(
			$lp_obj->popuptable,
			array( 'id' => $popup_id ),
			array( '%d' )
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'popupId' => $popup_id,
			),
			200
		);
	}

	public function wplp_delete_legal_page_for_react_app ( WP_REST_Request $request ) {
		if ( empty( $request->get_param( 'postID' ) ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Post ID is required.',
				),
				400
			);
		}

		ob_start();
    	$result = wp_trash_post( $request->get_param( 'postID' ) );
    	ob_end_clean();

    	if ( $result ) {
    	    return new WP_REST_Response(
    	        array(
    	            'success' => true,
    	            'postID'  => $request->get_param( 'postID' ),
    	        ),
    	        200
    	    );
    	} else {
    	    return new WP_REST_Response(
    	        array(
    	            'success' => false,
    	            'message' => 'Failed to delete legal page.',
    	        ),
    	        500
    	    );
    	}
	}

	public function wplp_save_business_settings_for_compliance_wizard( WP_REST_Request $request ){
        
        $business_info = $request->get_param( 'business' );
		$recommendedPolicyMap = $request->get_param( 'recommendedPolicyMap' );
        $lp_general                 = get_option( 'lp_general' );

        if ( ! is_array( $lp_general ) ) {
			$lp_general = array();
		}

		if ( ! is_array( $business_info ) ) {
			$business_info = array();
		}
        
        $business_key_map = array(
            'domain'          => 'domain',
            'business'        => 'business',
            'trading'         => 'trading',
            'phone'           => 'phone',
            'street'          => 'street',
            'cityState'       => 'cityState',
            'country'         => 'country',
            'email'           => 'email',
            'address'         => 'address',
            'facebookUrl'     => 'facebook-url',
            'googleUrl'       => 'google-url',
            'twitterUrl'      => 'twitter-url',
            'linkedInUrl'     => 'linkedin-url',
            'date'            => 'date',
            'days'            => 'days',
            'duration'        => 'duration',
            'disclosingParty' => 'disclosing-party',
            'recipientParty'  => 'recipient-party',
        );
        foreach ( $business_key_map as $request_key => $option_key ) {
            if ( array_key_exists( $request_key, $business_info ) ) {
                $lp_general[ $option_key ] = sanitize_text_field( (string) $business_info[ $request_key ] );
            }
        }

        update_option( 'lp_general', $lp_general );

		if ( ! empty( $recommendedPolicyMap ) && is_array( $recommendedPolicyMap ) ) {
			$sanitized_map = array();
			foreach ( $recommendedPolicyMap as $icon_key => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$sanitized_icon_key = sanitize_key( $icon_key );
				$confidence = sanitize_text_field( $entry['confidence'] ?? '' );
				if ( ! in_array( $confidence, array( 'high', 'medium', 'low' ), true ) ) {
					$confidence = '';
				}
				$sanitized_map[ $sanitized_icon_key ] = array(
					'confidence' => $confidence,
					'reason'     => sanitize_text_field( $entry['reason'] ?? '' ),
				);
			}
			update_option( 'wplp_ai_recommended_policy_map', $sanitized_map );
		}

		$compliance_wizard_completed = $request->get_param( 'complianceWizardCompleted' );

		if ( null !== $compliance_wizard_completed ) {
			update_option(
				'wplp_compliance_wizard_completed',
				$compliance_wizard_completed
			);
		}

		return [
			'success' => true,
			'accessed' => true
		];
    }

	public function wplp_connect_plugin_to_wplp_compliance( WP_REST_Request $request ) {
		
		global $wcam_lib_gdpr;

		$data_key = $wcam_lib_gdpr->data_key;
		$instance_key = $data_key . '_instance';
    
    	$instance_id      = get_option( $instance_key );
    	$object           = str_ireplace( array( 'http://', 'https://' ), '', home_url() );
    	$software_version = $wcam_lib_gdpr->software_version;

		$response = array(
			'site'				=> rawurlencode( get_site_url() ),
			'rest_url'			=> rawurlencode( get_rest_url() ),
			'instance_id'		=> rawurldecode( $instance_id ),
			'object'			=> rawurldecode( $object ),
			'software_version'	=> rawurldecode( $software_version ),
		);

		return rest_ensure_response( $response );
	}

	/**
	 * Recursively converts settings from keyed-object format to indexed-array format
	 * expected by the React frontend.
	 */
	private function convert_settings_to_array( $settings ) {
	    if ( empty( $settings ) ) {
	        return array();
	    }
	
	    // Convert stdClass to array recursively
	    if ( is_object( $settings ) ) {
	        $settings = (array) $settings;
	    }
	
	    if ( ! is_array( $settings ) ) {
	        return array();
	    }
	
	    $result = array();
	
	    foreach ( $settings as $id => $item ) {
	        // Convert stdClass item to array
	        if ( is_object( $item ) ) {
	            $item = (array) $item;
	        }
		
	        if ( ! is_array( $item ) ) {
	            continue;
	        }
		
	        // Ensure the id is set on the item
	        if ( ! isset( $item['id'] ) ) {
        	    $item['id'] = $id;
        	}
		
	        // Recursively convert "fields"
	        if ( isset( $item['fields'] ) && ( is_array( $item['fields'] ) || is_object( $item['fields'] ) ) ) {
	            $item['fields'] = $this->convert_settings_to_array( $item['fields'] );
	        }
		
	        // Recursively convert "sub_fields"
	        if ( isset( $item['sub_fields'] ) && ( is_array( $item['sub_fields'] ) || is_object( $item['sub_fields'] ) ) ) {
	            $item['sub_fields'] = $this->convert_settings_to_array( $item['sub_fields'] );
	        }
		
	        $result[] = $item;
	    }
	
	    // Sort by "position" if present
	    usort( $result, function( $a, $b ) {
	        $pos_a = isset( $a['position'] ) ? (int) $a['position'] : 0;
	        $pos_b = isset( $b['position'] ) ? (int) $b['position'] : 0;
	        return $pos_a - $pos_b;
	    });
	
	    return $result;
	}

	private function convert_settings_to_object( $settings ) {
    	if ( empty( $settings ) ) {
    	    return array();
    	}

    	// Convert stdClass to array recursively
    	if ( is_object( $settings ) ) {
    	    $settings = (array) $settings;
    	}

    	if ( ! is_array( $settings ) ) {
    	    return array();
    	}

    	$result = array();

    	foreach ( $settings as $item ) {

    	    // Convert stdClass item to array
    	    if ( is_object( $item ) ) {
    	        $item = (array) $item;
    	    }

    	    if ( ! is_array( $item ) || empty( $item['id'] ) ) {
    	        continue;
    	    }

    	    $id = $item['id'];

    	    // Recursively convert "fields"
    	    if ( isset( $item['fields'] ) && ( is_array( $item['fields'] ) || is_object( $item['fields'] ) ) ) {
    	        $item['fields'] = $this->convert_settings_to_object( $item['fields'] );
    	    }

    	    // Recursively convert "sub_fields"
    	    if ( isset( $item['sub_fields'] ) && ( is_array( $item['sub_fields'] ) || is_object( $item['sub_fields'] ) ) ) {
    	        $item['sub_fields'] = $this->convert_settings_to_object( $item['sub_fields'] );
    	    }

    	    // Use id as key
    	    $result[ $id ] = $item;
    	}

    	return $result;
	}

	/**
	 * Returns true if the array is sequential (indexed), false if associative (object-keyed).
	 */
	private function is_indexed_array( $arr ) {
	    if ( ! is_array( $arr ) || empty( $arr ) ) {
	        return false;
	    }
	    return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/**
	 * Normalizes settings to object-keyed stdClass format regardless of input format.
	 */
	private function normalize_settings( $settings ) {
	    if ( empty( $settings ) ) {
	        return (object) array();
	    }

	    // If it's an indexed array (new array format), convert to object-keyed first
	    if ( $this->is_indexed_array( $settings ) ) {
	        $settings = $this->convert_settings_to_object( $settings );
	    }

	    // Cast recursively to stdClass so -> access works
	    return json_decode( json_encode( $settings ) );
	}
	/**
	 * Function to display gdpr review notice on admin page.
	 *
	 * @return void
	 */
	public function wplp_admin_review_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wplp_review_option_exists = get_option( 'wplp_review_pending' );
		switch ( $wplp_review_option_exists ) {
			case '0':
				$check_for_review_transient = get_transient( 'wplp_review_transient' );
				if ( false === $check_for_review_transient ) {
					set_transient( 'wplp_review_transient', 'Review Pending',2592000);
					update_option( 'wplp_review_pending', '1', true );
				}
				break;
			case '1':
				$check_for_review_transient = get_transient( 'wplp_review_transient' );
				if ( false === $check_for_review_transient ) {
					wp_enqueue_style( $this->plugin_name . 'review-notice' );
					echo sprintf(
						'
						<div class="wplp-review-notice updated">

						<form method="post" action="%2$s" id="review_form">
							<div class="wplp-review-notice-text-container">
								<p><span>%3$s<strong>WPLP Legal Pages?</strong>%4$s</span></p>
								<button class="wplp-review-dismiss-btn" style="border: none;padding:0;background: none;color: #2271b1;"href="%2$s"><i class="dashicons dashicons-dismiss"></i>%5$s</button>
							</div>
							<div class="wplp-review-btns-container">
								<button class="wplp-review-btns wplp-review-rate-us-btn"><a href="%1$s" target="_blank">%6$s<i class="dashicons dashicons-thumbs-up"></i></a></button>
								<button class="wplp-review-btns wplp-review-already-done-btn" href="%2$s" >%7$s<i class="dashicons dashicons-smiley"></i></button>
							</div>
							<input type="hidden" id="wplp_review_nonce" name="wplp_review_nonce" value="' . esc_attr( wp_create_nonce( 'wplp_review' ) ) . '" />
							</form>
						</div>
						',
						esc_url( 'https://wordpress.org/support/plugin/wplegalpages/reviews/' ),
						esc_url( get_admin_url() . '?already_done=1' ),
						esc_html__( 'Love ', 'wplegalpages' ),
						esc_html__( ' Share your experience! Leave a review on WordPress.org and let others know how WPLP Legal Pages helps you in generating legal pages like privacy policy and other 25+ legal policies.', 'wplegalpages' ),
						esc_html__( 'Dismiss', 'wplegalpages' ),
						esc_html__( 'Rate Us', 'wplegalpages' ),
						esc_html__( 'I already did', 'wplegalpages' )
					);
				}
				break;
			case '2':
				break;
			default:
				break;
		}
	}
	/**
	 * Function to check the user's input on gdpr review notice.
	 *
	 * @return void
	 */

	public function wplp_review_already_done() {
		$dnd = '';
		if ( isset( $_POST['wplp_review_nonce'] ) && check_admin_referer( 'wplp_review', 'wplp_review_nonce' ) && current_user_can( 'manage_options' ) ) {
			if ( isset( $_GET['already_done'] ) && ! empty( $_GET['already_done'] ) ) {
				$dnd = sanitize_text_field( wp_unslash( $_GET['already_done'] ) );
			}
			if ( '1' === $dnd ) {
				update_option( 'wplp_review_pending', '2', true );
			}
		}
	}

		/**
		 * Register the JavaScript for the admin area.
		 *
		 * @since    1.0.0
		 */
		public function enqueue_scripts() {
			/**
			 * This function is provided for demonstration purposes only.
			 *
			 * An instance of this class should be passed to the run() function
			 * defined in Plugin_Name_Loader as all of the hooks are defined
			 * in that particular class.
			 *
			 * The Plugin_Name_Loader will then create the relationship
			 * between the defined hooks and the functions defined in this
			 * class.
			 */
			wp_register_script( $this->plugin_name . '-tooltip', plugin_dir_url( __FILE__ ) . 'js/tooltip' . WPLPP_SUFFIX . '.js', array(), $this->version, true );
			wp_register_script( $this->plugin_name . '-vue-js', plugin_dir_url( __FILE__ ) . 'js/vue/vue-getting-started.js', array( 'jquery' ), $this->version, true );
			wp_register_script( $this->plugin_name . '-vue', plugin_dir_url( __FILE__ ) . 'js/vue/vue.min.js', array(), $this->version, true );
			wp_register_script( $this->plugin_name . '-main', plugin_dir_url( __FILE__ ) . 'js/vue/wplegalpages-admin-main.js', array( 'jquery' ), $this->version, false );
			wp_register_script( $this->plugin_name . '-vue-mascot', plugin_dir_url( __FILE__ ) . 'js/vue/vue-mascot.js', array( 'jquery' ), $this->version, true );
			wp_register_script( $this->plugin_name . '-wizard-js', plugin_dir_url( __FILE__ ) . 'js/wplegalpages-admin-wizard' . WPLPP_SUFFIX . '.js', array( 'jquery' ), $this->version, true );
			wp_register_script( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'wizard/libraries/select2/select2.js', array( 'jquery' ), $this->version, false );
		   
		}
		// public function wplp_remove_dashboard_submenu() {
		// 	// Define the current version constant
		// 	$current_version = $this->version;
		
		// 	// Target version to hide the submenu
		// 	$target_version = '3.5.5';
		
			// Check if the current version is below the target version
			// if (version_compare($current_version, $target_version, '<')) {
			// 	// Remove the 'Dashboard' submenu
			// 	remove_submenu_page('wp-legal-pages', 'wplp-dashboard');
			// 	remove_submenu_page('wp-legal-pages', 'wplp-dashboard#help-page');
			// }
		// }
		/**
		 * This function is provided for WordPress dashbord menus.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in WP_Legal_Pages_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The WP_Legal_Pages_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */
		public function admin_menu() {
			$terms = get_option('lp_accept_terms');

			$installed_plugins = get_plugins();

			$legal_pages_installed     = isset( $installed_plugins['wplegalpages/wplegalpages.php'] ) ? true : false;
			$gdpr_installed     = isset( $installed_plugins['gdpr-cookie-consent/gdpr-cookie-consent.php'] ) ? true : false;
			$plugin_name                   = 'gdpr-cookie-consent/gdpr-cookie-consent.php';
			$is_gdpr_active = is_plugin_active( $plugin_name );
			$plugin_name_lp                   = 'wplegalpages/wplegalpages.php';
			$is_legalpages_active = is_plugin_active( $plugin_name_lp );
			$callback_function = $is_gdpr_active  ? array( $this, 'gdpr_cookie_consent_new_admin_screen' ) : array( $this, 'gdpr_cookie_consent_install_activate_screen' );
			if (empty($GLOBALS['admin_page_hooks']['wp-legal-pages'])) {
				add_menu_page(
				__( 'WPLP Legal Pages', 'wplegalpages' ), // Page title
				__( 'WPLP Legal Pages', 'wplegalpages' ), // Menu title
				'manage_options', // Capability
				'wp-legal-pages', // Menu slug
				$callback_function , // Callback function
				'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAiIGhlaWdodD0iMjAiIHZpZXdCb3g9IjAgMCAyMCAyMCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHBhdGggZD0iTTIuODMzMTcgOS4wMjYyOUwwLjM1NzQyMiAwLjM2MTgxNkgyLjM1NTc2TDMuNzg3OTggNi4zODIwOUgzLjg1OThMNS40Mzk4OSAwLjM2MTgxNkg3LjE1MDk1TDguNzI2ODEgNi4zOTQ3OUg4LjgwMjg2TDEwLjIzNTEgMC4zNjE4MTZIMTIuMjMzNEw5Ljc1NzY3IDkuMDI2MjlINy45NzQ3OUw2LjMyNzEgMy4zNjEzOEg2LjI1OTUxTDQuNjE2MDUgOS4wMjYyOUgyLjgzMzE3WiIgZmlsbD0iIzlDQTJBNyIvPgo8cGF0aCBkPSJNMTMuMTE1MiA5LjAwOTY4VjAuMzQ1MjE1SDE2LjUyODlDMTcuMTg1MiAwLjM0NTIxNSAxNy43NDQzIDAuNDcwNzI5IDE4LjIwNjIgMC43MjE3NDNDMTguNjY4MSAwLjk2OTk1MSAxOS4wMjAxIDEuMzE1NDUgMTkuMjYyNCAxLjc1ODI3QzE5LjUwNzQgMi4xOTgyNiAxOS42MyAyLjcwNTk1IDE5LjYzIDMuMjgxMzJDMTkuNjMgMy44NTY2OSAxOS41MDYxIDQuMzY0MzggMTkuMjU4MSA0LjgwNDM3QzE5LjAxMDMgNS4yNDQzNiAxOC42NTEyIDUuNTg3MDUgMTguMTgwOCA1LjgzMjQzQzE3LjcxMzIgNi4wNzc4MSAxNy4xNDcxIDYuMjAwNSAxNi40ODI0IDYuMjAwNUgxNC4zMDY3VjQuNzMyNDVIMTYuMTg2N0MxNi41Mzg3IDQuNzMyNDUgMTYuODI4OSA0LjY3MTggMTcuMDU3IDQuNTUwNTJDMTcuMjg4IDQuNDI2NDMgMTcuNDU5OCA0LjI1NTc5IDE3LjU3MjUgNC4wMzg2MUMxNy42ODggMy44MTg2MiAxNy43NDU2IDMuNTY2MTkgMTcuNzQ1NiAzLjI4MTMyQzE3Ljc0NTYgMi45OTM2MyAxNy42ODggMi43NDI2MSAxNy41NzI1IDIuNTI4MjVDMTcuNDU5OCAyLjMxMTA4IDE3LjI4OCAyLjE0MzI2IDE3LjA1NyAyLjAyNDhDMTYuODI2MSAxLjkwMzUzIDE2LjUzMzIgMS44NDI4OCAxNi4xNzgzIDEuODQyODhIMTQuOTQ0NlY5LjAwOTY4SDEzLjExNTJaIiBmaWxsPSIjOUNBMkE3Ii8+CjxwYXRoIGQ9Ik00LjY4MzQ0IDEzLjk2OTRDNS43NTc3MiAxMy45Njk0IDYuNjI4NiAxMy4wOTg1IDYuNjI4NiAxMi4wMjQzQzYuNjI4NiAxMC45NSA1Ljc1NzcyIDEwLjA3OTEgNC42ODM0NCAxMC4wNzkxQzMuNjA5MTYgMTAuMDc5MSAyLjczODI4IDEwLjk1IDIuNzM4MjggMTIuMDI0M0MyLjczODI4IDEzLjA5ODUgMy42MDkxNiAxMy45Njk0IDQuNjgzNDQgMTMuOTY5NFoiIGZpbGw9IiM5Q0EyQTciLz4KPHBhdGggZD0iTTQuNjgzNDQgMTguOTk5N0M1Ljc1NzcyIDE4Ljk5OTcgNi42Mjg2IDE4LjEyODggNi42Mjg2IDE3LjA1NDVDNi42Mjg2IDE1Ljk4MDMgNS43NTc3MiAxNS4xMDk0IDQuNjgzNDQgMTUuMTA5NEMzLjYwOTE2IDE1LjEwOTQgMi43MzgyOCAxNS45ODAzIDIuNzM4MjggMTcuMDU0NUMyLjczODI4IDE4LjEyODggMy42MDkxNiAxOC45OTk3IDQuNjgzNDQgMTguOTk5N1oiIGZpbGw9IiM5Q0EyQTciLz4KPHBhdGggZD0iTTEzLjEyODkgMTguOTU0VjEwLjI4OTZIMTYuNTQyNkMxNy4xOTg5IDEwLjI4OTYgMTcuNzU4IDEwLjQxNSAxOC4yMTk5IDEwLjY2NkMxOC42ODE4IDEwLjkxNDIgMTkuMDMzOCAxMS4yNTk3IDE5LjI3NiAxMS43MDI1QzE5LjUyMTEgMTIuMTQyNSAxOS42NDM2IDEyLjY1MDIgMTkuNjQzNiAxMy4yMjU2QzE5LjY0MzYgMTMuODAxIDE5LjUxOTcgMTQuMzA4NyAxOS4yNzE5IDE0Ljc0ODdDMTkuMDI0IDE1LjE4ODYgMTguNjY0OSAxNS41MzEzIDE4LjE5NDUgMTUuNzc2N0MxNy43MjcgMTYuMDIyMSAxNy4xNjA5IDE2LjE0NDggMTYuNDk2MSAxNi4xNDQ4SDE0LjMyMDRWMTQuNjc2OEgxNi4yMDA0QzE2LjU1MjUgMTQuNjc2OCAxNi44NDI2IDE0LjYxNjEgMTcuMDcwNyAxNC40OTQ4QzE3LjMwMTcgMTQuMzcwNyAxNy40NzM1IDE0LjIwMDEgMTcuNTg2MSAxMy45ODI5QzE3LjcwMTcgMTMuNzYyOSAxNy43NTkzIDEzLjUxMDUgMTcuNzU5MyAxMy4yMjU2QzE3Ljc1OTMgMTIuOTM4IDE3LjcwMTcgMTIuNjg2OSAxNy41ODYxIDEyLjQ3MjVDMTcuNDczNSAxMi4yNTUzIDE3LjMwMTcgMTIuMDg3NiAxNy4wNzA3IDExLjk2OTFDMTYuODM5OCAxMS44NDc4IDE2LjU0NjggMTEuNzg3MiAxNi4xOTIgMTEuNzg3MkgxNC45NTgzVjE4Ljk1NEgxMy4xMjg5WiIgZmlsbD0iIzlDQTJBNyIvPgo8cGF0aCBkPSJNOC4wMjM1NyAxOC45NTJMOC4wMjM0NCAxMC4wNzkxSDkuODUyOEw5Ljg1MjkyIDE3LjIzNDRIMTIuMjA1NVYxOC45NTJIOC4wMjM1N1oiIGZpbGw9IiM5Q0EyQTciLz4KPC9zdmc+Cg==', // Icon URL (choose an icon from the WordPress Dashicons library)
				67 // Position
				);
			}
			
			if($is_legalpages_active && $is_gdpr_active){
				add_submenu_page(
					'wp-legal-pages', // Parent slug (same as main menu slug)
					__( 'Dashboard', 'wplegalpages' ),  // Page title
					__( 'Dashboard', 'wplegalpages' ),     // Dashboard page title
					'manage_options',   // Capability
					'wplp-dashboard', // Menu slug
					array( $this, 'conditional_dashboard_callback'),
					90
				);
			}
			if(!$gdpr_installed || ($gdpr_installed && !$is_gdpr_active)){
				add_submenu_page(
					'wp-legal-pages', // Parent slug (same as main menu slug)
					__( 'Dashboard', 'wplegalpages' ),  // Page title
					__( 'Dashboard', 'wplegalpages' ),     // Dashboard page title
					'manage_options',   // Capability
					'wplp-dashboard', // Menu slug
					array( $this, 'wp_legalpages_new_admin_screen_dashboard' ), // Callback function
					90
				);
			}
			// Add the "WPLegalPages" sub-menu under "WP Legal Pages"
			add_submenu_page(
				'wp-legal-pages', // Parent slug (same as main menu slug)
				__( 'WPLP Legal Pages', 'wplegalpages' ), // Page title
				__( 'Legal Pages', 'wplegalpages' ), // Menu title
				'manage_options', // Capability
				'legal-pages', // Menu slug
				array( $this, 'wp_legalpages_new_admin_screen' ), // Callback function
				85
			);
			if($is_legalpages_active && $is_gdpr_active){
				add_submenu_page(
					'wp-legal-pages', // Parent slug
					__('WPLP Cookie Consent', 'wplegalpages'),  // Page title
					__('Cookie Consent', 'wplegalpages'),    // Menu title
					'manage_options',   // Capability
					'gdpr-cookie-consent', // Menu slug
					function() {
						// Call the function via the hook
						do_action('gdpr_cookie_consent_admin_screen');
					}, // Custom function to call the callback
					90
				);
			}
			if(!$gdpr_installed || ($gdpr_installed && !$is_gdpr_active)){
				add_submenu_page(
					'wp-legal-pages', // Parent slug (same as main menu slug)
					__( 'WPLP Cookie Consent', 'wplegalpages' ),  // Page title
					__( 'Cookie Consent', 'wplegalpages' ),     // Menu title
					'manage_options',   // Capability
					'gdpr-cookie-consent', // Menu slug
					array( $this, 'gdpr_cookie_consent_install_activate_screen' ), // Callback function
				);
			}
			if($is_legalpages_active && $is_gdpr_active){
				add_submenu_page(
					'wp-legal-pages', // Parent slug (same as main menu slug)
					__( 'Help', 'wplegalpages' ),  // Page title
					__( 'Help', 'wplegalpages' ),     // Dashboard page title
					'manage_options',   // Capability
					'wplp-dashboard#help-page', // Menu slug
					array( $this, 'conditional_help_callback' ), // Callback function
					91
				);
			}
			if(!$gdpr_installed || ($gdpr_installed && !$is_gdpr_active)){
				add_submenu_page(
					'wp-legal-pages', // Parent slug (same as main menu slug)
					__( 'Help', 'wplegalpages' ),  // Page title
					__( 'Help', 'wplegalpages' ),     // Dashboard page title
					'manage_options',   // Capability
					'wplp-dashboard#help-page', // Menu slug
					array( $this, 'help_page_content' ), // Callback function
					91
				);
			}
			if($legal_pages_installed || $gdpr_installed){
				remove_submenu_page('wp-legal-pages', 'wp-legal-pages');
			}
			if ( '1' === $terms ) {
				add_dashboard_page( '', '', 'manage_options', 'wplegal-wizard', '' );
			}
		}
		function conditional_dashboard_callback() {
			// Check if the action hook exists
			if ( has_action( 'gdpr_cookie_consent_new_admin_dashboard_screen' ) ) {
				// Trigger the action
				do_action( 'gdpr_cookie_consent_new_admin_dashboard_screen' );
			} else {
				// Default callback content
				$this->wp_legalpages_new_admin_screen_dashboard();
			}
		}
		function conditional_help_callback() {
			// Check if the action hook exists
			if ( has_action( 'gdpr_help_page_content' ) ) {
				// Trigger the action
				do_action( 'gdpr_help_page_content' );
			} else {
				// Default callback content
				$this->help_page_content();
			}
		}
		
		/**
		 * Admin init for database update.
		 *
		 * @since 2.3.5
		 */
		public function wplegal_admin_init() {

			if ( ! get_option( 'wplegalpages_free_version' ) || version_compare( get_option( 'wplegalpages_free_version' ), $this->version ) !== 0 ) {
				update_option( 'wplegalpages_free_version', $this->version );
			}

			$lp_templates_updated               = get_option( '_lp_templates_updated' );
			$lp_effective_date_template_updated = get_option( '_lp_effective_date_templates_updated' );
			if ( '1' !== $lp_templates_updated || '1' !== $lp_effective_date_template_updated ) {
				global $wpdb;
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				if ( is_multisite() ) {
					// Get all blogs in the network and activate plugin on each one.
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
					$blog_ids = $wpdb->get_col( 'SELECT blog_id FROM ' . $wpdb->blogs ); // db call ok; no-cache ok.
					foreach ( $blog_ids as $blog_id ) {
						switch_to_blog( $blog_id );
						$this->wplegal_admin_init_install_db();
						restore_current_blog();
					}
				} else {
					$this->wplegal_admin_init_install_db();
				}
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching	
			}

			// Set Create Popup to true
			$lp_general = get_option( 'lp_general' );

			if ( ! is_array( $lp_general ) ) {
			    $lp_general = array();
			}

			$lp_general['is_popup'] = '1';
			update_option( 'lp_general', $lp_general );
			update_option('lp_popup_enabled', '1');
		}

		/**
		 * Returns plugin action links.
		 *
		 * @param array $links Plugin action links.
		 * @return array
		 */
		public function wplegal_plugin_action_links( $links ) {
			$current_url = get_site_url();
			$current_url = $current_url . '/wp-admin/index.php?page=wplegal-wizard#';

			$lp_pro_installed = get_option( '_lp_pro_installed' );
			if ( '1' !== $lp_pro_installed ) {
				$links = array_merge(
					array(
						'<a href="' . esc_url( 'https://app.wplegalpages.com/pricing/?utm_source=plugin&utm_medium=wplegalpages&utm_campaign=upgrade' ) . '" target="_blank" rel="noopener noreferrer"><strong style="color: #11967A; display: inline;">' . __( 'Upgrade to Pro', 'wplegalpages' ) . '</strong></a>',
					),
					$links
				);
			}
			$links = array_merge(
				array(
					'<a href="' . esc_url( $current_url ) . '" target="_self" rel="noopener noreferrer"><strong style="color: #11967A; display: inline;">' . __( 'Create Legal Page', 'gdpr-cookie-consent' ) . '</strong></a>',
				),
				$links
			);
			return $links;
		}

		/**
		 * Update templates on admin init.
		 */
		public function wplegal_admin_init_install_db() {
			delete_option( '_lp_db_updated' );
			delete_option( '_lp_terms_updated' );
			delete_option( '_lp_terms_fr_de_updated' );
			global $wpdb;
			$legal_pages = new WP_Legal_Pages();
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			update_option( '_lp_templates_updated', true );
			update_option( '_lp_effective_date_templates_updated', true );
		}
		/**
		 * Registeres Affiliate disclosure metabox for posts.
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_register_meta_boxes() {
			add_meta_box( 'meta-box-id', esc_attr__( 'Add Affiliate Disclosure', 'wplegalpages' ), array( $this, 'wplegalpages_pro_display_callback' ), 'post' );
		}
		/**
		 * Save post meta data.
		 *
		 * @param int $post_id Post ID.
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_save_meta_box( $post_id ) {
			// Only save when the meta box form was submitted, never on autosaves, revisions or other save paths.
			if ( ! isset( $_POST['wplegal_custom_metadata'] ) ) {
				return;
			}
			if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
				return;
			}
			check_admin_referer( 'wplegal_save_custom_metabox', 'wplegal_custom_metadata' );
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			$legal_content = isset( $_POST['legal_content'] ) ? wp_kses_post( wp_unslash( $_POST['legal_content'] ) ) : '';
			$legal_check   = isset( $_POST['legal_check'] ) ? sanitize_text_field( wp_unslash( $_POST['legal_check'] ) ) : '';
			update_post_meta( $post_id, '_legal_content', $legal_content );
			update_post_meta( $post_id, '_legal_check', $legal_check );
		}
		/**
		 * Affiliate disclosure content for post.
		 *
		 * @param WP_Post $post Post.
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_display_callback( $post ) {
			$legal_check_status = '';
			$legal_content      = '';
			if ( ! empty( $post->ID ) ) {
				$legal_check_status = get_post_meta( $post->ID, '_legal_check', true );
				$legal_content      = get_post_meta( $post->ID, '_legal_content', true );
			}
			wp_nonce_field( 'wplegal_save_custom_metabox', 'wplegal_custom_metadata' );
			if ( '' === $legal_content ) {
				$legal_content = "Disclosure: Some of the links in this post are 'affiliate links.' This means if you click on the link and purchase the item, I will receive an affiliate commission.";
			}

			?>

			<script>
				jQuery(document).ready(function(){

					jQuery("#legal_check").click(function(){

						if(jQuery("#legal_check").is(':checked'))
						{
							jQuery("#content_area_read").hide();
							jQuery("#content_area_edit").show();
						}
						else
						{
							jQuery("#content_area_read").show();
							jQuery("#content_area_edit").hide();
						}

					});
				});
			</script>

			<table>
				<tr>
					<?php if ( 'on' !== $legal_check_status ) { ?>
						<td valign="middle" width="10%" align="center"> <input type="checkbox" name="legal_check" id="legal_check" > </td>
						<td width="90%">
							<div id="content_area_edit" style="display:none;">
								<textarea name="legal_content" cols="80" rows="2" ><?php echo esc_html( $legal_content ); ?></textarea>
							</div>
							<div id="content_area_read">
								<p><?php echo esc_html( $legal_content ); ?></p>
							</div>
						</td>
					<?php } else { ?>
						<td valign="middle" width="10%" align="center"> <input type="checkbox" checked name="legal_check" id="legal_check" > </td>
						<td width="90%">
							<div id="content_area_edit">
								<textarea name="legal_content" cols="80" rows="2" ><?php echo esc_html( $legal_content ); ?></textarea>
							</div>
							<div id="content_area_read" style="display:none;">
								<p><?php echo esc_html( $legal_content ); ?></p>
							</div>
						</td>
					<?php } ?>

				</tr>
			</table>

			<?php
		}
		/**
		 * Modify post content to include affiliate disclosure.
		 *
		 * @param string $content Post content.
		 *
		 * @return string
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_post_content( $content ) {
			global $post;
			if ( ! empty( $post->ID ) ) {
				$legal_check_status = get_post_meta( $post->ID, '_legal_check', true );
				$meta               = get_post_meta( $post->ID, '_legal_content', true );
				$meta               = "<div id='_affiliate_disclosure'><i>" . $meta . '</i></div>';
				if ( 'on' === $legal_check_status ) {
					$content = $content . $meta;
				}
			}
			return $content;
		}
		/**
		 * Register affiliate disclosure block.
		 */
		public function wplegalpages_pro_register_block_type() {
			if ( ! function_exists( 'register_block_type' ) ) {
				return;
			}
			$lp_general = get_option("lp_general");
			if ( ! is_array( $lp_general ) ) {
				$lp_general = array();
			}
		
			$affiliate_block_enabled = ! empty( $lp_general['affiliate-disclosure'] );
		
			if ( ! $affiliate_block_enabled ) {
				return;
			}
			wp_register_script(
				$this->plugin_name . '-block',
				plugin_dir_url( __FILE__ ) . 'js/blocks/wplegalpages-pro-admin-block.js',
				array(
					'jquery',
					'wp-blocks',
					'wp-i18n',
					'wp-editor',
					'wp-element',
					'wp-components',
				),
				$this->version,
				true
			);
			register_block_type(
				'wplegal/affiliate-disclosure-block',
				array(
					'editor_script' => $this->plugin_name . '-block',
				)
			);
		}
		/**
		 * Registers the WP Legal Pages Gutenberg block.
		 *
		 * @return void
		 */
		public function wplegalpages_register_legal_template_block() {
			if ( ! function_exists( 'register_block_type' ) ) {
				return;
			}
			$is_block_enabled = get_option( 'wplegalpages_is_block_enabled', 0 );
			if ( ! $is_block_enabled ) {
				return;
			}
			wp_register_script(
				$this->plugin_name . '-legal-template-block',
				plugin_dir_url( __FILE__ ) . 'js/blocks/wplegalpages-legal-template-block.js',
				array(
					'jquery',
					'wp-blocks',
					'wp-i18n',
					'wp-editor',
					'wp-element',
					'wp-components',
				),
				$this->version,
				true
			);

			wp_localize_script(
				$this->plugin_name . '-legal-template-block',
				'wplp_localize_data',
				array(
					'ajaxurl'           => admin_url( 'admin-ajax.php' ),
					'wplpurl'           => WPL_LITE_PLUGIN_URL,
					'siteurl'           => site_url(),
					'admin_url'         => admin_url(),
					'wplegal_app_url'   => WPLEGAL_APP_URL,
					'_ajax_nonce'       => wp_create_nonce( 'wp-legal-pages' ),
					'all_legal_pages'   => $this->wplegalpages_get_generated_legal_pages(),
					'is_block_enabled'  => $is_block_enabled,
				)
			);

			register_block_type(
				'wplegal/legal-template',
				array(
					'editor_script' => $this->plugin_name . '-legal-template-block',
				)
			);
		}

		/**
		 * Retrieves all published legal pages marked with the 'is_legal' post meta.
		 *
		 * This function queries the database directly to fetch all posts that are published
		 * and have the meta key 'is_legal'. It then strips shortcodes and Gutenberg block 
		 * comments from the post content for clean output.
		 *
		 * @global wpdb $wpdb WordPress database access object.
		 *
		 * @return array List of objects containing the ID, title, and cleaned post content of each legal page.
		 */
		public function wplegalpages_get_generated_legal_pages() {
			global $wpdb;
			$post_tbl     = $wpdb->prefix . 'posts';
			$postmeta_tbl = $wpdb->prefix . 'postmeta';
			$pagesresult  = $wpdb->get_results( $wpdb->prepare( 'SELECT ptbl.ID, ptbl.post_content, ptbl.post_title FROM %i as ptbl , %i as pmtbl WHERE ptbl.ID = pmtbl.post_id and ptbl.post_status = %s AND pmtbl.meta_key = %s', array( $post_tbl, $postmeta_tbl, 'publish', 'is_legal' ) ) );

			foreach ( $pagesresult as &$page ) {
				// Remove shortcodes.
				$page->post_content = strip_shortcodes( $page->post_content );

				// Remove Gutenberg block tags like <!-- wp:paragraph -->
				$page->post_content = preg_replace( '/<!--\s?\/?wp:[^>]+-->/', '', $page->post_content );

				$page->post_content = trim( $page->post_content );
			}
			unset($page);

			return $pagesresult;
		}

		/**
		 * Enqueue admin common style and scripts.
		 */
		public function enqueue_common_style_scripts() {
			wp_enqueue_style( $this->plugin_name . '-admin' );
			wp_enqueue_style( $this->plugin_name . '-bootstrap' );
			wp_enqueue_script( $this->plugin_name . '-tooltip' );
		}

		/**
		 * Callback function for Dashboard page.
		 *
		 * @since 
		 */
		public function gdpr_cookie_consent_install_activate_screen() { 

		$gdpr_install_url = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=gdpr-cookie-consent' ), 'install-plugin_gdpr-cookie-consent' );
		$plugin_name                   = 'gdpr-cookie-consent/gdpr-cookie-consent.php';
		$gdpr_activation_url = wp_nonce_url( 'plugins.php?action=activate&amp;plugin=' . $plugin_name . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin_name );
		$installed_plugins = get_plugins();
		$is_gdpr_installed     = isset( $installed_plugins['gdpr-cookie-consent/gdpr-cookie-consent.php'] ) ? true : false;
		?>
		<div class="gdpr-install-activate-screen">
			<?php 
				if(!$is_gdpr_installed) { ?>
			<a href="<?php echo esc_url($gdpr_install_url); ?>"><img id="gdpr-install-activate-img"src="<?php echo esc_url( WPL_LITE_PLUGIN_URL ) . 'admin/images/cookie-consent-install-banner-wplp.svg'; ?>" alt="WPLP Cookie Consent Logo"><?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?></a>
			<?php }
			else { ?>
			<a href="<?php echo esc_url($gdpr_activation_url); ?>"><img id="gdpr-install-activate-img"src="<?php echo esc_url( WPL_LITE_PLUGIN_URL ) . 'admin/images/cookie-consent-activate-banner-wplp.svg'; ?>" alt="WPLP Cookie Consent Logo"><?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?></a>
			<?php } ?>
			
		</div>
		
		<?php   wp_enqueue_style( $this->plugin_name . '-admin' );} 

		/**
		 * Callback function for Dashboard page.
		 *
		 * @since 2.10.0
		 */
		public function wp_legalpages_new_admin_screen() {

			$terms_accepted = get_option( 'lp_accept_terms' );

			if ( $terms_accepted ) {
				?>
    			<script>
    			document.addEventListener("DOMContentLoaded", function() {
    			    if (window.location.hash === "") {
    			        window.location.replace(window.location.href + "#settings");
    			    }
    			});
    			</script>
    			<?php
			}

			require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

			// Instantiate a new object of the wplegal_Cookie_Consent_Settings class.
			$this->settings = new WP_Legal_Pages_Settings();

			// Call the is_connected() method from the instantiated object to check if the user is connected.
			$is_user_connected = $this->settings->is_connected();
			$plan_name         = $this->settings->get_plan();

			$pro_is_activated = get_option( '_lp_pro_active' );

			$if_terms_are_accepted = get_option( 'lp_accept_terms' );

			$this->enqueue_common_style_scripts();
			$this->wplegalpages_mascot_enqueue();

			wp_enqueue_script( //phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
				'wp-legalpages-admin-revamp',
				WPL_LITE_PLUGIN_URL . 'admin/js/wp-legalpages-admin-revamp.js',
				array( 'jquery' ),
				true
			);

			wp_localize_script(
				'wp-legalpages-admin-revamp',
				'wplp_localize_data',
				array(
					'ajaxurl'           => admin_url( 'admin-ajax.php' ),
					'wplpurl'           => WPL_LITE_PLUGIN_URL,
					'siteurl'           => site_url(),
					'admin_url'         => admin_url(),
					'is_pro_activated'  => $pro_is_activated,
					'lp_terms'          => $if_terms_are_accepted,
					'wplegal_app_url'   => WPLEGAL_APP_URL,
					'is_user_connected' => $is_user_connected,
					'plan_name'         => $plan_name,
					'_ajax_nonce'       => wp_create_nonce( 'wp-legal-pages' ),

				)
			);
			include_once plugin_dir_path( __DIR__ ) . 'admin/partials/wp-legal-pages-main-screen.php';
		}
		public function wp_legalpages_new_admin_screen_dashboard() {

			require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

			// Instantiate a new object of the wplegal_Cookie_Consent_Settings class.
			$this->settings = new WP_Legal_Pages_Settings();

			// Call the is_connected() method from the instantiated object to check if the user is connected.
			$is_user_connected = $this->settings->is_connected();
			$plan_name         = $this->settings->get_plan();

			$pro_is_activated = get_option( '_lp_pro_active' );

			$if_terms_are_accepted = get_option( 'lp_accept_terms' );

			$this->enqueue_common_style_scripts();
			$this->wplegalpages_mascot_enqueue();

			wp_enqueue_script( //phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
				'wp-legalpages-admin-revamp',
				WPL_LITE_PLUGIN_URL . 'admin/js/wp-legalpages-admin-revamp.js',
				array( 'jquery' ),
				true
			);

			wp_localize_script(
				'wp-legalpages-admin-revamp',
				'wplp_localize_data',
				array(
					'ajaxurl'           => admin_url( 'admin-ajax.php' ),
					'wplpurl'           => WPL_LITE_PLUGIN_URL,
					'siteurl'           => site_url(),
					'admin_url'         => admin_url(),
					'is_pro_activated'  => $pro_is_activated,
					'lp_terms'          => $if_terms_are_accepted,
					'wplegal_app_url'   => WPLEGAL_APP_URL,
					'is_user_connected' => $is_user_connected,
					'plan_name'         => $plan_name,
					'_ajax_nonce'       => wp_create_nonce( 'wp-legal-pages' ),

				)
			);

			include_once plugin_dir_path( __DIR__ ) . 'admin/partials/wp-legal-pages-main-screen-dashboard.php';
		}
		/**
		 * This Callback function for Admin Setting menu for WPLegalpages.
		 */
		public function admin_setting() {
			$this->enqueue_common_style_scripts();
			if ( get_option( 'wplegalpages_pro_version' ) && version_compare( get_option( 'wplegalpages_pro_version' ), '8.2.0' ) < 0 ) {
				include_once plugin_dir_path( __DIR__ ) . 'admin/admin-settings-ver818.php';
			} else {
				$lp_pages = get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						'numberposts' => 100,
						'orderby'     => 'title',
						'order'       => 'ASC',
						'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query	
							array(
								'key'     => 'is_legal',
								'value'   => 'yes',
								'compare' => '=',
							),
						),
					)
				);
				$options  = array();
				if ( $lp_pages ) {
					foreach ( $lp_pages as $lp_page ) {

						$decoded_title = html_entity_decode( $lp_page->post_title );
						// Only write back plain-text titles; never turn encoded markup into real HTML.
						if ( $decoded_title !== $lp_page->post_title && wp_strip_all_tags( $decoded_title ) === $decoded_title ) {
							$lp_page->post_title = $decoded_title;
							wp_update_post( $lp_page );
						}
						$page_array = array(
							'label' => $lp_page->post_title,
							'code'  => $lp_page->ID,
						);
						array_push( $options, $page_array );
					}
				}
				$lp_options               = get_option( 'lp_general' );
				$lp_banner_options        = get_option( 'lp_banner_options' );
				$lp_footer_options        = get_option( 'lp_footer_options' );
				$lp_eu_theme_css          = get_option( 'lp_eu_theme_css' );
				$lp_eu_get_visibility     = get_option( 'lp_eu_cookie_enable' );
				$lp_eu_title              = get_option( 'lp_eu_cookie_title' );
				$lp_eu_message            = get_option( 'lp_eu_cookie_message' );
				$lp_eu_box_color          = get_option( 'lp_eu_box_color' );
				$lp_eu_button_color       = get_option( 'lp_eu_button_color' );
				$lp_eu_button_text_color  = get_option( 'lp_eu_button_text_color' );
				$lp_eu_text_color         = get_option( 'lp_eu_text_color' );
				$lp_eu_button_text        = get_option( 'lp_eu_button_text' );
				$lp_eu_link_text          = get_option( 'lp_eu_link_text' );
				$lp_eu_link_url           = get_option( 'lp_eu_link_url' );
				$lp_eu_text_size          = get_option( 'lp_eu_text_size' );
				$lp_eu_link_color         = get_option( 'lp_eu_link_color' );
				$ask_for_usage_optin      = get_option( 'wplegalpages-ask-for-usage-optin' );
				$cookie_text_size_options = array();
				for ( $i = 10; $i < 32; $i += 2 ) {
					array_push( $cookie_text_size_options, $i );
				}
				if ( ! $lp_eu_get_visibility ) {
					$lp_eu_get_visibility = 'off';
				}
				$options_object = array(
					'lp_options'               => $lp_options,
					'page_options'             => $options,
					'legal_form_options'	   => $this->get_legal_form_options(),
					'lp_footer_options'        => $lp_footer_options,
					'ajaxurl'                  => admin_url( 'admin-ajax.php' ),
					'number_of_days'           => range( 1, 30 ),
					'lp_banner_options'        => $lp_banner_options,
					'font_size_options'        => range( 8, 72 ),
					'lp_eu_theme_css'          => $lp_eu_theme_css,
					'lp_eu_cookie_enable'      => $lp_eu_get_visibility,
					'lp_eu_cookie_title'       => $lp_eu_title,
					'lp_eu_cookie_message'     => $lp_eu_message,
					'lp_eu_box_color'          => $lp_eu_box_color,
					'lp_eu_button_color'       => $lp_eu_box_color,
					'lp_eu_button_text_color'  => $lp_eu_button_text_color,
					'lp_eu_text_color'         => $lp_eu_text_color,
					'lp_eu_button_text'        => $lp_eu_button_text,
					'lp_eu_link_text'          => $lp_eu_link_text,
					'lp_eu_link_url'           => $lp_eu_link_url,
					'lp_eu_text_size'          => $lp_eu_text_size,
					'lp_eu_link_color'         => $lp_eu_link_color,
					'cookie_text_size_options' => $cookie_text_size_options,
					'ask_for_usage_optin'      => $ask_for_usage_optin,
				);

				$options_object = apply_filters( 'wplegalpages_compliances_options', $options_object );
				wp_localize_script( $this->plugin_name . '-main', 'obj', $options_object );
				wp_enqueue_script( $this->plugin_name . '-main' );
				include_once plugin_dir_path( __DIR__ ) . 'admin/wplegalpages-admin-settings.php';
				$this->wplegalpages_mascot_enqueue();
			}
		}

		public static function get_legal_form_options() {
			$legal_form_options = array(
				array(
					'label' => __( 'Sole trader/Individual', 'wplegalpages' ),
					'code'  => 'sole_trader',
				),
				array(
					'label' => __( 'Partnership', 'wplegalpages' ),
					'code'  => 'partnership',
				),
				array(
					'label' => __( 'Private Limited Company', 'wplegalpages' ),
					'code'  => 'private_limited',
				),
				array(
					'label' => __( 'Public Limited Company', 'wplegalpages' ),
					'code'  => 'public_limited',
				),
				array(
					'label' => __( 'Non-profit or association', 'wplegalpages' ),
					'code'  => 'non_profit',
				),
				array(
					'label' => __( 'Other', 'wplegalpages' ),
					'code'  => 'other',
				),
			);
			return $legal_form_options;
		}

		/**
		 * This Callback function for Show Page menu for WPLegalpages.
		 */
		public function show_pages() {
			$activated = apply_filters( 'wplegal_check_license_status', true );
			if ( $activated ) {
				$this->enqueue_common_style_scripts();
				include_once plugin_dir_path( __DIR__ ) . 'admin/show-pages.php';
				$this->wplegalpages_mascot_enqueue();
			}
		}

		/**
		 * This Callback function for Getting Started menu for WPLegalpages.
		 */
		public function getting_started() {
			wp_enqueue_style( $this->plugin_name . '-admin' );
			wp_enqueue_script( $this->plugin_name . '-tooltip' );
			include_once plugin_dir_path( __DIR__ ) . 'admin/getting-started.php';
			$this->wplegalpages_mascot_enqueue();
		}

		/**
		 * This Callback function for Help Page menu for WPLegalpages.
		 */
		public function help_page_content() {
			wp_enqueue_style( $this->plugin_name . '-admin' );
			wp_enqueue_script( $this->plugin_name . '-tooltip' );
			include_once plugin_dir_path( __DIR__ ) . 'admin/help-page.php';
			$this->wplegalpages_mascot_enqueue();
		}

		/**
		 * This Callback function for Getting Started menu for WPLegalpages.
		 */
		public function vue_getting_started() {
			$is_pro = get_option( '_lp_pro_active' );
			$installed_plugins = get_plugins();

			$legal_pages_installed     = isset( $installed_plugins['wplegalpages/wplegalpages.php'] ) ? '1' : '0';
			$gdpr_installed     = isset( $installed_plugins['gdpr-cookie-consent/gdpr-cookie-consent.php'] ) ? '1' : '0';

			$plugin_name                   = 'gdpr-cookie-consent/gdpr-cookie-consent.php';
			$is_gdpr_active = is_plugin_active( $plugin_name );
			$plugin_name_lp                   = 'wplegalpages/wplegalpages.php';
			$is_legalpages_active = is_plugin_active( $plugin_name_lp );
			if ( $is_pro ) {
				$support_url = 'https://club.wpeka.com/my-account/orders/?utm_source=wplegalpages&utm_medium=help-mascot&utm_campaign=link&utm_content=support';
			} else {
				$support_url = 'https://wordpress.org/support/plugin/wplegalpages/?utm_source=wplegalpages&utm_medium=help-mascot&utm_campaign=link&utm_content=forums';
			}
			wp_enqueue_style( $this->plugin_name . '-vue-style' );
			wp_enqueue_script( $this->plugin_name . '-vue' );
			wp_enqueue_script( $this->plugin_name . '-vue-js' );
			wp_localize_script(
				$this->plugin_name . '-vue-js',
				'obj',
				array(
					'ajax_url'             => admin_url( 'admin-ajax.php' ),
					'ajax_nonce'           => wp_create_nonce( 'admin-ajax-nonce' ),
					'is_pro'               => $is_pro,
					'video_url'            => 'https://www.youtube.com/embed/WkTqA60bGRg?si=aty3JoOdjsyWsetx',
					'image_url'            => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/',
					'welcome_text'         => __( 'Welcome to WPLP Compliance Platform!', 'wplegalpages' ),
					'welcome_subtext'      => __( 'Privacy Policy Generator For WordPress', 'wplegalpages' ),
					'welcome_description'  => __( 'Thank you for choosing WPLP Legal Pages plugin - A robust plugin for hassle-free legal compliance. ', 'wplegalpages' ),
					'legal_pages_installed' => $legal_pages_installed,
					'gdpr_installed'		=> $gdpr_installed,
					'is_gdpr_active'		=> $is_gdpr_active,
					'install_gdpr_text'		   => __('Install WPLP Cookie Consent!', 'wplegalpages'),
					'install_gdpr_subtext' => __('Seamlessly add a cookie consent banner to your WordPress website.', 'wplegalpages'),
					'install_gdpr_btn'	   => __('Install Now', 'wplegalpages'),
					'create_gdpr'         => __( 'Your Site\'s Cookie Banner', 'wplegalpages' ),
					'create_gdpr_subtext' => __( 'The banner currently displayed on your website.', 'wplegalpages' ),
					'create_legal'         => __( 'Create Your Legal Page', 'wplegalpages' ),
					'create_legal_subtext' => __( 'Generate your personalized legal policy page for enhanced protection.', 'wplegalpages' ),
					'quick_links_text'     => __( 'See Quick Links', 'wplegalpages' ),
					'link_title'           => __( 'Create Page', 'wplegalpages' ),
					'gdpr_link_title' 	   => __( 'Configure Banner', 'wplegalpages'),
					'create_legal_url'     => admin_url( 'index.php?page=wplegal-wizard#/' ),
					'create_gdpr_url' 	   => admin_url('admin.php?page=gdpr-cookie-consent#cookie_settings'),
					'feature_heading'      => __( 'WPLP Legal Pages Features', 'wplegalpages' ),
					'feature_description'  => __( 'Choose WPLP Legal Pages for seamless legal compliance.', 'wplegalpages' ),
					'feature_button'       => __( 'Upgrade Now', 'wplegalpages' ),
					'overlay'              => __( 'true', 'wplegalpages' ),
					'terms'                => array(
						'text'        => sprintf(
							/* translators: %s: Terms of use link */
							esc_html__( 'WPLP Legal Pages is a privacy policy and terms & conditions generator for WordPress. With just a few clicks you can generate %s for your WordPress website.', 'wplegalpages' ),
							sprintf(
								/* translators: %s: Terms of use link, %s Text */
								'<a href="%s" target="_blank" style="color:#0A6CD0;">%s</a>',
								esc_url( 'https://wplegalpages.com/legal-pages/' ),
								__( '25+ policy pages', 'wplegalpages' )
							)
						),
						'heading'     => __( 'Terms and Conditions', 'wplegalpages' ),
						'image'       => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/terms.svg',
						'subtext'     => __( 'These policy pages are vetted by experts and are constantly updated to keep up with the latest regulations such as GDPR, CCPA, CalOPPA and many others.', 'wplegalpages' ),
						'button_text' => __( 'Accept', 'wplegalpages' ),
						'input_text'  => sprintf(
							/* translators: %s: Terms of use link, %s Text */
							esc_html__( 'By using WPLP Legal Pages, you accept the %s.', 'wplegalpages' ),
							sprintf(
								/* translators: %s: Terms of use link */
								'<a href="%s" target="_blank" style="color:#0A6CD0;">%s</a>',
								esc_url( 'https://wplegalpages.com/product-terms-of-use/?utm_source=plugin&utm_medium=wplegalpages&utm_campaign=getting-started&utm_content=terms-of-use' ),
								__( 'terms of use', 'wplegalpages' )
							)
						),
					),
					'new_feature'          => array(
						'powerful_yet_simple'  => array(
							'title'       => __( 'Powerful yet simple', 'wplegalpages' ),
							'description' => __( 'Add 25+ legal policy pages to your WordPress website in less than 5 minutes.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/powerful_yet_simple.svg',
							'alt_text'	  => '25+ legal policy pages icon',
						),
						'pre_built_template'   => array(
							'title'       => __( 'Pre-built templates', 'wplegalpages' ),
							'description' => __( 'Choose from 25+ lawyer approved, legal policy pages from GDPR policies to affiliate disclosures.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/pre_built_template.svg',
							'alt_text'	  => 'Pre-built templates icon',
						),
						'editable_templates'   => array(
							'title'       => __( 'Editable templates', 'wplegalpages' ),
							'description' => __( 'Edit or create your own legal policy templates using the WYSIWYG WordPress editor.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/editable_templates.svg',
							'alt_text'	  => 'Editable templates icon',
						),
						'gdpr_compliance'      => array(
							'title'       => __( 'GDPR compliance', 'wplegalpages' ),
							'description' => __( 'Easy to use shortcodes to display business information in legal policy pages.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/gdpr_compliance.svg',
							'alt_text'	  => 'GDPR compliance icon',
						),
						'forced_consent'       => array(
							'title'       => __( 'Forced consent', 'wplegalpages' ),
							'description' => __( 'Force website visitors to agree to your Terms, Privacy Policy, etc using post / page lock down features.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/forced_consent.svg',
							'alt_text'	  => 'Forced consent icon',
						),
						'easy_shortcodes'      => array(
							'title'       => __( 'Easy shortcodes', 'wplegalpages' ),
							'description' => __( 'Easy to use shortcodes to display business information in legal policy pages.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/easy_shortcodes.svg',
							'alt_text'	  => 'Easy shortcodes icon',
						),
						'easy_install'         => array(
							'title'       => __( 'Easy to install', 'wplegalpages' ),
							'description' => __( 'WPLP Legal Pages is super-easy to install. Download & install takes less than 2 minutes.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/easy_to_install.svg',
							'alt_text'	  => 'Easy to install icon',
						),
						'helpful_docs'         => array(
							'title'       => __( 'Helpful docs & guides', 'wplegalpages' ),
							'description' => __( 'Even if you get stuck using WPLP Legal Pages, you can use our easy to follow docs & guides.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/helpful_docs.svg',
							'alt_text'	  => 'Helpful docs & guides icon',
						),
						'multilingual_support' => array(
							'title'       => __( 'Multilingual support', 'wplegalpages' ),
							'description' => __( 'Supports multi-language translations for English, French, Spanish, German, Italian, Portuguese.', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/multilingual_support.svg',
							'alt_text'	  => 'Multilingual support icon',
						),

					),
					'quick_link'           => array(
						'help_center'  => array(
							'title'       => __( 'Help Center', 'wplegalpages' ),
							'description' => __( 'Read the documentation to find answers to your questions.', 'wplegalpages' ),
							'link'        => 'https://wplegalpages.com/docs/wplp-docs/',
							'link_name'   => __( 'Learn More', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/help_center.svg',
							'alt_text'	  => "Help Center Icon",
						),
						'video_guides' => array(
							'title'       => __( 'Video Guides', 'wplegalpages' ),
							'description' => __( 'Explore video tutorials for insights on WPLP Legal Pages functionality.', 'wplegalpages' ),
							'link'        => 'https://wplegalpages.com/docs/non-knowledgebase/video-guides/video-resources/',
							'link_name'   => __( 'Watch Now', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/video_guides.svg',
							'alt_text'	  => 'Video Guides Icon',
						),
						'faq_answers'  => array(
							'title'       => __( 'FAQ with Answers', 'wplegalpages' ),
							'description' => __( 'Find answers to some of the most commonly asked questions.', 'wplegalpages' ),
							'link'        => 'https://wplegalpages.com/docs/wplp-docs/guides/',
							'link_name'   => __( 'Find Out', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/faq_answers.svg',
							'alt_text'	  => 'FAQ with Answers Icon',
						),
						'settings'     => array(
							'title'       => __( 'Settings', 'wplegalpages' ),
							'description' => __( 'Take a couple of minutes to set up your business info before generating pages.', 'wplegalpages' ),
							'link'        => admin_url( 'admin.php?page=legal-pages#settings' ),
							'link_name'   => __( 'Go To Settings', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/settings.svg',
							'alt_text'	  => 'Settings Icon',
						),
						'feedback'     => array(
							'title'       => __( 'Feedback', 'wplegalpages' ),
							'description' => __( 'Enjoy our WordPress plugin? Share your feedback!', 'wplegalpages' ),
							'link'        => 'https://wordpress.org/support/plugin/wplegalpages/reviews/#new-post',
							'link_name'   => __( 'Find Out', 'wplegalpages' ),
							'image_src'   => WPL_LITE_PLUGIN_URL . 'admin/js/vue/images/feedback.svg',
							'alt_text'	  => 'Feedback Icon',
						),
					),

				)
			);

			?>
			<div id="wplegal-loader">
				<div class="wplegal-loader-wrapper">
    			  <div class="wplegal-loader-content"></div>
    			  <p class="wplegal-loader-text">
    			    Loading...
    			  </p>
    			</div>
			</div>

			<div id="gettingstartedapp" v-cloak></div>
			<div id="wplegal-mascot-app"></div>
			<?php
			$this->wplegalpages_mascot_enqueue();
		}

		/**
		 * Function to enqueue mascot files
		 */
		public static function wplegalpages_mascot_enqueue() {
			$settings = new WP_Legal_Pages_Settings();

			$is_user_connected = $settings->is_connected();
			$api_user_plan = $settings->get_plan();

			$is_pro = get_option( '_lp_pro_active' );
			if ( $api_user_plan !== "free" ) {
				$support_url = 'https://club.wpeka.com/my-account/orders/?utm_source=plugin&utm_medium=wplegalpages&utm_campaign=help-mascot&utm_content=support';
			} else {
				$support_url = 'https://wordpress.org/support/plugin/wplegalpages/?utm_source=wplegalpages&utm_medium=help-mascot&utm_campaign=link&utm_content=forums';
			}
			wp_localize_script(
				self::$wplp_plugin_name . '-vue-mascot',
				'data',
				array(
					'menu_items'       => array(
						'support_text'       => __( 'Support', 'wplegalpages' ),
						'support_url'        => $support_url,
						'documentation_text' => __( 'Documentation', 'wplegalpages' ),
						'documentation_url'  => 'https://wplegalpages.com/docs/wplp-docs/',
						'faq_text'           => __( 'FAQ', 'wplegalpages' ),
						'faq_url'            => 'https://wplegalpages.com/docs/wp-legal-pages/faqs/',
						'upgrade_text'       => __( 'Upgrade to Pro &raquo;', 'wplegalpages' ),
						'upgrade_url'        => 'https://club.wpeka.com/product/wplegalpages/?utm_source=plugin&utm_medium=wplegalpages&utm_campaign=help-mascot&utm_content=upgrade-to-pro',
					),
					'is_user_connected' => $is_user_connected,
					'api_user_plan' => $api_user_plan,
					'quick_links_text' => __( 'See Quick Links', 'wplegalpages' ),
				)
			);
			wp_enqueue_style( self::$wplp_plugin_name . '-vue-style' );
			wp_enqueue_script( self::$wplp_plugin_name . '-vue' );
			wp_enqueue_script( self::$wplp_plugin_name . '-vue-mascot' );
		}


		/**
		 * Accpet terms.
		 */
		public function wplegal_accept_terms() {
			// Check nonce.
			check_admin_referer( 'lp-accept-terms' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			update_option( 'lp_accept_terms', '1' );
			add_submenu_page( 'legal-pages', __( 'Getting Started', 'wplegalpages' ), __( 'Getting Started', 'wplegalpages' ), 'manage_options', 'getting-started', array( $this, 'vue_getting_started' ) );
			wp_send_json_success( array( 'terms_accepted' => true ) );
		}

		/**
		 * Returns whether terms accepts or not.
		 */
		public function wplegal_get_accept_terms() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$result = array(
				'success' => false,
				'data'    => false,
			);
			if ( isset( $_GET['action'] ) ) {
				check_ajax_referer( 'admin-ajax-nonce', 'nonce' );
				$result['success'] = true;
				$result['data']    = get_option( 'lp_accept_terms' );
			}
			return wp_send_json( $result );
		}

		/**
		 * Accept terms.
		 */
		public function wplegal_save_accept_terms() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$result = array(
				'success' => false,
				'data'    => false,
			);
			if ( isset( $_POST['action'] ) ) {
				check_ajax_referer( 'admin-ajax-nonce', 'nonce' );
				if ( isset( $_POST['data']['lp_accept_terms'] ) ) {
					$lp_accept_terms = sanitize_text_field( wp_unslash( $_POST['data']['lp_accept_terms'] ) );
					update_option( 'lp_accept_terms', $lp_accept_terms );
					add_submenu_page( 'legal-pages', __( 'Getting Started', 'wplegalpages' ), __( 'Getting Started', 'wplegalpages' ), 'manage_options', 'getting-started', array( $this, 'vue_getting_started' ) );
					$result['success'] = true;
					$result['data']    = get_option( 'lp_accept_terms' );
				}
			}
			return wp_send_json( $result );
		}

		/**
		 * Add menu object to the theme menu screen.
		 *
		 * @param Object $object Menu object.
		 * @return mixed
		 */
		public function wplegalpages_add_menu_meta_box( $object ) {
			add_meta_box( 'wplegalpages-menu-metabox', __( 'WPLP Legal Pages', 'wplegalpages' ), array( $this, 'wplegalpages_menu_meta_box' ), 'nav-menus', 'side', 'low' );
			return $object;
		}

		/**
		 * WPLegalPages hidden metaboxes
		 */
		public function wplegalpages_hidden_meta_boxes() {
			$hidden_meta_boxes = get_user_option( 'metaboxhidden_nav-menus' );
			if ( is_array( $hidden_meta_boxes ) ) {
				$key = array_search( 'wplegalpages-menu-metabox', $hidden_meta_boxes, true );
				if ( false !== $key ) {
					unset( $hidden_meta_boxes[ $key ] );
				}
			}
			$user = wp_get_current_user();
			update_user_option( $user->ID, 'metaboxhidden_nav-menus', $hidden_meta_boxes, true );
		}

		/**
		 * WPLegalPages Menu items on theme menu screen.
		 */
		public function wplegalpages_menu_meta_box() {

			global $_nav_menu_placeholder, $nav_menu_selected_id;

			$post_type_name = 'wplegalpages';
			$post_type      = 'page';
			$tab_name       = $post_type_name . '-tab';

			// Paginate browsing for large numbers of post objects.
			$per_page = 50;
			// the phpcs ignore comment is added after referring WordPress core code.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended	
			$pagenum = isset( $_REQUEST[ $tab_name ] ) && isset( $_REQUEST['paged'] ) ? absint( $_REQUEST['paged'] ) : 1; // phpcs:ignore input var ok, CSRF ok, sanitization ok.
			// phpcs:enable WordPress.Security.NonceVerification.Recommended	
			$offset  = 0 < $pagenum ? $per_page * ( $pagenum - 1 ) : 0;

			$args = array(
				'offset'                 => $offset,
				'order'                  => 'ASC',
				'orderby'                => 'title',
				'posts_per_page'         => $per_page,
				'post_type'              => $post_type,
				'suppress_filters'       => false,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'post_status'            => 'publish',
				'meta_key'               => 'is_legal', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'             => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value	
			);

			/*
			 * If we're dealing with pages, let's prioritize the Front Page,
			 * Posts Page and Privacy Policy Page at the top of the list.
			 */
			$important_pages = array();
			if ( 'page' === $post_type_name ) {
				$suppress_page_ids = array();

				// Insert Front Page or custom Home link.
				$front_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;

				$front_page_obj = null;
				if ( ! empty( $front_page ) ) {
					$front_page_obj                = get_post( $front_page );
					$front_page_obj->front_or_home = true;

					$important_pages[]   = $front_page_obj;
					$suppress_page_ids[] = $front_page_obj->ID;
				} else {
					// phpcs comment is added after referring WordPress core code.
					$_nav_menu_placeholder = ( 0 > $_nav_menu_placeholder ) ? (int) $_nav_menu_placeholder - 1 : -1; // phpcs:ignore
					$front_page_obj        = (object) array(
						'front_or_home' => true,
						'ID'            => 0,
						'object_id'     => $_nav_menu_placeholder,
						'post_content'  => '',
						'post_excerpt'  => '',
						'post_parent'   => '',
						'post_title'    => _x( 'Home', 'nav menu home label', 'wplegalpages' ),
						'post_type'     => 'nav_menu_item',
						'type'          => 'custom',
						'url'           => home_url( '/' ),
					);

					$important_pages[] = $front_page_obj;
				}

				// Insert Posts Page.
				$posts_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;

				if ( ! empty( $posts_page ) ) {
					$posts_page_obj             = get_post( $posts_page );
					$posts_page_obj->posts_page = true;

					$important_pages[]   = $posts_page_obj;
					$suppress_page_ids[] = $posts_page_obj->ID;
				}

				// Insert Privacy Policy Page.
				$privacy_policy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );

				if ( ! empty( $privacy_policy_page_id ) ) {
					$privacy_policy_page = get_post( $privacy_policy_page_id );
					if ( $privacy_policy_page instanceof WP_Post && 'publish' === $privacy_policy_page->post_status ) {
						$privacy_policy_page->privacy_policy_page = true;

						$important_pages[]   = $privacy_policy_page;
						$suppress_page_ids[] = $privacy_policy_page->ID;
					}
				}

				// Add suppression array to arguments for WP_Query.
				if ( ! empty( $suppress_page_ids ) ) {
					$args['post__not_in'] = $suppress_page_ids; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				}
			}

			// @todo Transient caching of these results with proper invalidation on updating of a post of this type.
			$get_posts = new WP_Query();
			$posts     = $get_posts->query( $args );

			// Only suppress and insert when more than just suppression pages available.
			if ( ! $get_posts->post_count ) {
				if ( ! empty( $suppress_page_ids ) ) {
					unset( $args['post__not_in'] );
					$get_posts = new WP_Query();
					$posts     = $get_posts->query( $args );
				} else {
					echo '<p>' . esc_html_e( 'No items.', 'wplegalpages' ) . '</p>';
					return;
				}
			} elseif ( ! empty( $important_pages ) ) {
				$posts = array_merge( $important_pages, $posts );
			}

			$num_pages = $get_posts->max_num_pages;

			$page_links = paginate_links(
				array(
					'base'               => add_query_arg(
						array(
							$tab_name     => 'all',
							'paged'       => '%#%',
							'item-type'   => 'post_type',
							'item-object' => $post_type_name,
						)
					),
					'format'             => '',
					'prev_text'          => '<span aria-label="' . esc_attr__( 'Previous page', 'wplegalpages' ) . '">' . __( '&laquo;', 'wplegalpages' ) . '</span>',
					'next_text'          => '<span aria-label="' . esc_attr__( 'Next page', 'wplegalpages' ) . '">' . __( '&raquo;', 'wplegalpages' ) . '</span>',
					'before_page_number' => '<span class="screen-reader-text">' . __( 'Page', 'wplegalpages' ) . '</span> ',
					'total'              => $num_pages,
					'current'            => $pagenum,
				)
			);

			$db_fields = false;
			if ( is_post_type_hierarchical( $post_type_name ) ) {
				$db_fields = array(
					'parent' => 'post_parent',
					'id'     => 'ID',
				);
			}

			$walker = new Walker_Nav_Menu_Checklist( $db_fields );

			$current_tab = 'most-recent';
			// Added below phpcs disable after referring core code.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( isset( $_REQUEST[ $tab_name ] ) ) {
				$request_tab_name = sanitize_title( wp_unslash( $_REQUEST[ $tab_name ] ) );
				if ( in_array( $request_tab_name, array( 'all', 'search' ), true ) ) {
					$current_tab = $request_tab_name;
				}
			}
			if ( ! empty( $_REQUEST[ 'quick-search-posttype-' . $post_type_name ] ) ) {
				$current_tab = 'search';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$removed_args = array(
				'action',
				'customlink-tab',
				'edit-menu-item',
				'menu-item',
				'page-tab',
				'_wpnonce',
			);

			$most_recent_url = '';
			$view_all_url    = '';
			$search_url      = '';
			if ( $nav_menu_selected_id ) {
				$most_recent_url = esc_url( add_query_arg( $tab_name, 'most-recent', remove_query_arg( $removed_args ) ) );
				$view_all_url    = esc_url( add_query_arg( $tab_name, 'all', remove_query_arg( $removed_args ) ) );
				$search_url      = esc_url( add_query_arg( $tab_name, 'search', remove_query_arg( $removed_args ) ) );
			}
			?>
			<div id="posttype-<?php echo esc_attr( $post_type_name ); ?>" class="posttypediv">
				<ul id="posttype-<?php echo esc_attr( $post_type_name ); ?>-tabs" class="posttype-tabs add-menu-item-tabs">
					<li <?php echo ( 'most-recent' === $current_tab ? ' class="tabs"' : '' ); ?>>
						<a class="nav-tab-link" data-type="tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-most-recent" href="<?php echo esc_url( $most_recent_url ); ?>#tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-most-recent">
							<?php esc_html_e( 'Most Recent', 'wplegalpages' ); ?>
						</a>
					</li>
					<li <?php echo ( 'all' === $current_tab ? ' class="tabs"' : '' ); ?>>
						<a class="nav-tab-link" data-type="<?php echo esc_attr( $post_type_name ); ?>-all" href="<?php echo esc_url( $view_all_url ); ?>#<?php echo esc_attr( $post_type_name ); ?>-all">
							<?php esc_html_e( 'View All', 'wplegalpages' ); ?>
						</a>
					</li>
					<li <?php echo ( 'search' === $current_tab ? ' class="tabs"' : '' ); ?>>
						<a class="nav-tab-link" data-type="tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-search" href="<?php echo esc_url( $search_url ); ?>#tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-search">
							<?php esc_html_e( 'Search', 'wplegalpages' ); ?>
						</a>
					</li>
				</ul><!-- .posttype-tabs -->

				<div id="tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-most-recent" class="tabs-panel <?php echo ( 'most-recent' === $current_tab ? 'tabs-panel-active' : 'tabs-panel-inactive' ); ?>" role="region" aria-label="<?php esc_attr_e( 'Most Recent', 'wplegalpages' ); ?>" tabindex="0">
					<ul id="<?php echo esc_attr( $post_type_name ); ?>checklist-most-recent" class="categorychecklist form-no-clear">
						<?php
						$recent_args    = array_merge(
							$args,
							array(
								'orderby'        => 'post_date',
								'order'          => 'DESC',
								'posts_per_page' => 15,
							)
						);
						$most_recent    = $get_posts->query( $recent_args );
						$args['walker'] = $walker;

						/**
						 * Filters the posts displayed in the 'Most Recent' tab of the current
						 * post type's menu items meta box.
						 *
						 * The dynamic portion of the hook name, `$post_type_name`, refers to the post type name.
						 *
						 * @since 4.3.0
						 * @since 4.9.0 Added the `$recent_args` parameter.
						 *
						 * @param WP_Post[] $most_recent An array of post objects being listed.
						 * @param array     $args        An array of `WP_Query` arguments for the meta box.
						 * @param array     $box         Arguments passed to `wp_nav_menu_item_post_type_meta_box()`.
						 * @param array     $recent_args An array of `WP_Query` arguments for 'Most Recent' tab.
						 */
						$most_recent = apply_filters( "nav_menu_items_{$post_type_name}_recent", $most_recent, $args, array(), $recent_args );

						echo walk_nav_menu_tree( array_map( 'wp_setup_nav_menu_item', $most_recent ), 0, (object) $args );
						?>
					</ul>
				</div><!-- /.tabs-panel -->

				<div class="tabs-panel <?php echo ( 'search' === $current_tab ? 'tabs-panel-active' : 'tabs-panel-inactive' ); ?>" id="tabs-panel-posttype-<?php echo esc_attr( $post_type_name ); ?>-search" role="region" aria-label="<?php echo esc_attr( $post_type_name ); ?>" tabindex="0">
					<?php
					// phpcs:disable WordPress.Security.NonceVerification.Recommended	
					if ( isset( $_REQUEST[ 'quick-search-posttype-' . $post_type_name ] ) ) { // phpcs:ignore CSRF ok
						$searched       = sanitize_title( wp_unslash( $_REQUEST[ 'quick-search-posttype-' . $post_type_name ] ) ); // phpcs:ignore CSRF ok
						$search_results = get_posts(
							array(
								's'         => $searched,
								'post_type' => $post_type,
								'fields'    => 'all',
								'order'     => 'DESC',
							)
						);
					} else {
						$searched       = '';
						$search_results = array();
					}
					?>
					<p class="quick-search-wrap">
						<label for="quick-search-posttype-<?php echo esc_attr( $post_type_name ); ?>" class="screen-reader-text"><?php esc_html_e( 'Search', 'wplegalpages' ); ?></label>
						<input type="search"<?php wp_nav_menu_disabled_check( $nav_menu_selected_id ); ?> class="quick-search" value="<?php echo esc_attr( $searched ); ?>" name="quick-search-posttype-<?php echo esc_attr( $post_type ); ?>" id="quick-search-posttype-<?php echo esc_attr( $post_type_name ); ?>" />
						<span class="spinner"></span>
						<?php submit_button( __( 'Search', 'wplegalpages' ), 'small quick-search-submit hide-if-js', 'submit', false, array( 'id' => 'submit-quick-search-posttype-' . $post_type_name ) ); ?>
					</p>

					<ul id="<?php echo esc_attr( $post_type_name ); ?>-search-checklist" data-wp-lists="list:<?php echo esc_attr( $post_type_name ); ?>" class="categorychecklist form-no-clear">
						<?php if ( ! empty( $search_results ) && ! is_wp_error( $search_results ) ) : ?>
							<?php
							$args['walker'] = $walker;
							echo walk_nav_menu_tree( array_map( 'wp_setup_nav_menu_item', $search_results ), 0, (object) $args );
							?>
						<?php elseif ( is_wp_error( $search_results ) ) : ?>
							<li><?php echo esc_html( $search_results->get_error_message() ); ?></li>
						<?php elseif ( ! empty( $searched ) ) : ?>
							<li><?php esc_html_e( 'No results found.', 'wplegalpages' ); ?></li>
						<?php endif; ?>
					</ul>
				</div><!-- /.tabs-panel -->

				<div id="<?php echo esc_attr( $post_type_name ); ?>-all" class="tabs-panel tabs-panel-view-all <?php echo ( 'all' === $current_tab ? 'tabs-panel-active' : 'tabs-panel-inactive' ); ?>" role="region" aria-label="<?php echo esc_attr( $post_type_name ); ?>" tabindex="0">
					<?php if ( ! empty( $page_links ) ) : ?>
						<div class="add-menu-item-pagelinks">
							<?php echo esc_html( $page_links ); ?>
						</div>
					<?php endif; ?>
					<ul id="<?php echo esc_attr( $post_type_name ); ?>checklist" data-wp-lists="list:<?php echo esc_attr( $post_type_name ); ?>" class="categorychecklist form-no-clear">
						<?php
						$args['walker'] = $walker;

						/**
						 * Filters the posts displayed in the 'View All' tab of the current
						 * post type's menu items meta box.
						 *
						 * The dynamic portion of the hook name, `$post_type_name`, refers
						 * to the slug of the current post type.
						 *
						 * @since 3.2.0
						 * @since 4.6.0 Converted the `$post_type` parameter to accept a WP_Post_Type object.
						 *
						 * @see WP_Query::query()
						 *
						 * @param object[]     $posts     The posts for the current post type. Mostly `WP_Post` objects, but
						 *                                can also contain "fake" post objects to represent other menu items.
						 * @param array        $args      An array of `WP_Query` arguments.
						 * @param WP_Post_Type $post_type The current post type object for this menu item meta box.
						 */
						$posts = apply_filters( "nav_menu_items_{$post_type_name}", $posts, $args, $post_type );

						$checkbox_items = walk_nav_menu_tree( array_map( 'wp_setup_nav_menu_item', $posts ), 0, (object) $args );

						echo esc_html( $checkbox_items );
						?>
					</ul>
					<?php if ( ! empty( $page_links ) ) : ?>
						<div class="add-menu-item-pagelinks">
							<?php echo esc_html( $page_links ); ?>
						</div>
					<?php endif; ?>
				</div><!-- /.tabs-panel -->

				<p class="button-controls wp-clearfix" data-items-type="posttype-<?php echo esc_attr( $post_type_name ); ?>">
			<span class="list-controls hide-if-no-js">
				<input type="checkbox"<?php wp_nav_menu_disabled_check( $nav_menu_selected_id ); ?> id="<?php echo esc_attr( $tab_name ); ?>" class="select-all" />
				<label for="<?php echo esc_attr( $tab_name ); ?>"><?php esc_html_e( 'Select All', 'wplegalpages' ); ?></label>
			</span>

					<span class="add-to-menu">
				<input type="submit"<?php wp_nav_menu_disabled_check( $nav_menu_selected_id ); ?> class="button submit-add-to-menu right" value="<?php esc_attr_e( 'Add to Menu', 'wplegalpages' ); ?>" name="add-post-type-menu-item" id="<?php echo esc_attr( 'submit-posttype-' . $post_type_name ); ?>" />
				<span class="spinner"></span>
			</span>
				</p>

			</div><!-- /.posttypediv -->
			<?php
		}

		/**
		 * Set option for do not show again settings warning on create legal page submenu.
		 */
		public function wplegalpages_disable_settings_warning() {
			check_ajax_referer( 'wplegalpages_disable_settings_warning', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			update_option( 'wplegalpages_disable_settings_warning', '1' );
			return true;
		}

		/**
		 * Ajax callback for setting page
		 */
		public function wplegalpages_ajax_save_settings() {
			if ( isset( $_POST['settings_form_nonce'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['settings_form_nonce'] ) ), 'settings-form-nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			
			if ( isset( $_POST['lp-analytics-on'] ) ) {
				$ask_for_usage_analytics = true === sanitize_text_field( wp_unslash( $_POST['lp-analytics-on'] ) ) || 'true' === sanitize_text_field( wp_unslash( $_POST['lp-analytics-on'] ) ) ? '1' : '0';
				update_option( 'wplegalpages-ask-for-usage-optin', $ask_for_usage_analytics );
				update_option( 'wplegalpages-ask-for-usage-dismissed', '1' );
			}
			if ( isset( $_POST['lp-generate'] ) && ( 'true' === $_POST['lp-generate'] || true === $_POST['lp-generate'] ) ) {
				$_POST['lp-generate'] = '1';
			} else {
				$_POST['lp-generate'] = '0';
			}
			if ( isset( $_POST['lp-search'] ) && ( 'true' === $_POST['lp-search'] || true === $_POST['lp-search'] ) ) {
				$_POST['lp-search'] = '1';
			} else {
				$_POST['lp-search'] = '0';
			}
			if ( isset( $_POST['lp-affiliate-disclosure'] ) && ( 'true' === $_POST['lp-affiliate-disclosure'] || true === $_POST['lp-affiliate-disclosure'] ) ) {
				$_POST['lp-affiliate-disclosure'] = '1';
			} else {
				$_POST['lp-affiliate-disclosure'] = '0';
			}
			$is_block_enabled = '0';
			if ( isset( $_POST['lp-enable-block'] ) && ( 'true' === $_POST['lp-enable-block'] ) ) {
				$is_block_enabled = '1';
			}
			update_option( 'wplegalpages_is_block_enabled', $is_block_enabled );
			if ( isset( $_POST['lp-is_adult'] ) && ( 'true' === $_POST['lp-is_adult'] || true === $_POST['lp-is_adult'] ) ) {
				$_POST['lp-is_adult'] = '1';
			} else {
				$_POST['lp-is_adult'] = '0';
			}
			if ( isset( $_POST['lp-privacy'] ) && ( 'true' === $_POST['lp-privacy'] || true === $_POST['lp-privacy'] ) ) {
				$_POST['lp-privacy'] = '1';
			} else {
				$_POST['lp-privacy'] = '0';
			}
			if ( isset( $_POST['lp-footer'] ) && ( 'true' === $_POST['lp-footer'] || true === $_POST['lp-footer'] ) ) {
				$_POST['lp-footer'] = '1';
			} else {
				$_POST['lp-footer'] = '0';
			}
			if ( isset( $_POST['lp-banner'] ) && ( 'true' === $_POST['lp-banner'] || true === $_POST['lp-banner'] ) ) {
				$_POST['lp-banner'] = '1';
			} else {
				$_POST['lp-banner'] = '0';
			}
			$lp_general = array(
				'domain'    => isset( $_POST['lp-domain-name'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-domain-name'] ) ) : '',
				'business'  => isset( $_POST['lp-business-name'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-business-name'] ) ) : '',
				'phone'     => isset( $_POST['lp-phone'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-phone'] ) ) : '',
				'street'    => isset( $_POST['lp-street'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-street'] ) ) : '',
				'cityState' => isset( $_POST['lp-city-state'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-city-state'] ) ) : '',
				'country'   => isset( $_POST['lp-country'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-country'] ) ) : '',
				'email'     => isset( $_POST['lp-email'] ) ? sanitize_email( wp_unslash( $_POST['lp-email'] ) ) : '',
				'address'   => isset( $_POST['lp-address'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-address'] ) ) : '',
				'niche'     => isset( $_POST['lp-niche'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-niche'] ) ) : '',
				'representatives'	=> isset( $_POST['lp-legal-representative'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-legal-representative'] ) ) : '',
				'legal_form'		=> isset( $_POST['lp-legal-form'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-legal-form'] ) ) : '',
				'registration_no'	=> isset( $_POST['lp-registration-no'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-registration-no'] ) ) : '',
				'reg_authority'		=> isset( $_POST['lp-registration-authority'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-registration-authority'] ) ) : '',
				'vat_id'			=> isset( $_POST['lp-vat-id'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-vat-id'] ) ) : '',
				'generate'  => isset( $_POST['lp-generate'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-generate'] ) ) : '',
				'is_footer' => isset( $_POST['lp-footer'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer'] ) ) : '0',
				'is_banner' => isset( $_POST['lp-banner'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner'] ) ) : '0',
				'trading'   => isset( $_POST['lp-trading-name'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-trading-name'] ) ) : '',
			);
			$lp_general = apply_filters( 'wplegalpages_save_settings', $lp_general, $_POST );
			update_option( 'lp_general', $lp_general );
			$lp_footer_options                = get_option( 'lp_footer_options' );
			$lp_footer_options['show_footer'] = isset( $_POST['lp-footer'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer'] ) ) : '0';
			update_option( 'lp_footer_options', $lp_footer_options );
			$lp_banner_options                = get_option( 'lp_banner_options' );
			$lp_banner_options['show_banner'] = isset( $_POST['lp-banner'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner'] ) ) : '0';
			update_option( 'lp_banner_options', $lp_banner_options );

			if ( isset( $_POST['lp-cookie-bar'] ) ) {
				update_option( 'lp_eu_cookie_enable', sanitize_text_field( wp_unslash( $_POST['lp-cookie-bar'] ) ) );
			}

			wp_send_json_success( array( 'form_options_saved' => true ) );
		}

		/**
		 * Save WPLegalPages Pro Admin settings.
		 *
		 * @param Array $lp_general General settings.
		 * @param Array $data Data.
		 *
		 * @return mixed
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_save_settings( $lp_general, $data ) {
			$lp_general['privacy']              = isset( $data['lp-privacy'] ) ? sanitize_text_field( wp_unslash( $data['lp-privacy'] ) ) : '';
			$lp_general['privacy_page']         = isset( $data['lp-privacy-page'] ) ? sanitize_text_field( wp_unslash( $data['lp-privacy-page'] ) ) : '';
			$lp_general['facebook-url']         = isset( $data['lp-facebook-url'] ) ? sanitize_text_field( esc_attr( $data['lp-facebook-url'] ) ) : '';
			$lp_general['google-url']           = isset( $data['lp-google-url'] ) ? sanitize_text_field( esc_attr( $data['lp-google-url'] ) ) : '';
			$lp_general['twitter-url']          = isset( $data['lp-twitter-url'] ) ? sanitize_text_field( esc_attr( $data['lp-twitter-url'] ) ) : '';
			$lp_general['linkedin-url']         = isset( $data['lp-linkedin-url'] ) ? sanitize_text_field( esc_attr( $data['lp-linkedin-url'] ) ) : '';
			$lp_general['leave-url']            = isset( $data['lp-leave-url'] ) ? sanitize_text_field( esc_attr( $data['lp-leave-url'] ) ) : '';
			$lp_general['date']                 = isset( $data['lp-date'] ) ? sanitize_text_field( esc_attr( $data['lp-date'] ) ) : '';
			$lp_general['recipient-party']      = isset( $data['lp-recipient-party'] ) ? sanitize_text_field( esc_attr( $data['lp-recipient-party'] ) ) : '';
			$lp_general['disclosing-party']     = isset( $data['lp-disclosing-party'] ) ? sanitize_text_field( esc_attr( $data['lp-disclosing-party'] ) ) : '';
			$lp_general['affiliate-disclosure'] = isset( $data['lp-affiliate-disclosure'] ) ? sanitize_text_field( esc_attr( $data['lp-affiliate-disclosure'] ) ) : 0;
			$lp_general['days']                 = isset( $data['lp-days'] ) ? sanitize_text_field( esc_attr( $data['lp-days'] ) ) : '';
			$lp_general['refund_period']        = isset( $data['lp-refund-period'] ) ? sanitize_text_field( esc_attr( $data['lp-refund-period'] ) ) : '';
			$lp_general['return_period']        = isset( $data['lp-return-period'] ) ? sanitize_text_field( esc_attr( $data['lp-return-period'] ) ) : '';
			$lp_general['duration']             = isset( $data['lp-duration'] ) ? sanitize_text_field( esc_attr( $data['lp-duration'] ) ) : '';
			$lp_general['search']               = isset( $data['lp-search'] ) ? sanitize_text_field( esc_attr( $data['lp-search'] ) ) : 0;
			$lp_general['generate']             = isset( $data['lp-generate'] ) ? sanitize_text_field( esc_attr( $data['lp-generate'] ) ) : 0;
			$lp_general['is_adult']             = isset( $data['lp-is_adult'] ) ? sanitize_text_field( esc_attr( $data['lp-is_adult'] ) ) : 0;
			$lp_general['is_popup']             = '1';
			$lp_general['disable_comments']     = 1;
			update_option( 'lp_popup_enabled', '1' );
			if ( isset( $data['lp-age'] ) ) {
				update_option( '_lp_require_for', sanitize_text_field( wp_unslash( $data['lp-age'] ) ) );
			}
			return $lp_general;
		}
		/**
		 * Ajax callback for saving age form
		 */
		public function wplegalpages_pro_save_age_form() {
			if ( isset( $_POST['lp_age_nonce_data'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lp_age_nonce_data'] ) ), 'settings_age_form_nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			if ( isset( $_POST['lp-is-age'] ) ) {
				update_option( '_lp_require_for', sanitize_text_field( wp_unslash( $_POST['lp-is-age'] ) ) );
			}
			if ( isset( $_POST['lp-verify-for'] ) ) {
				'All visitors' === $_POST['lp-verify-for'] ? update_option( '_lp_always_verify', 'all' ) : update_option( '_lp_always_verify', 'guests' );
			}
			if ( isset( $_POST['lp-minimum-age'] ) ) {
				update_option( '_lp_minimum_age', sanitize_text_field( wp_unslash( $_POST['lp-minimum-age'] ) ) );
			}
			if ( isset( $_POST['lp-display-option'] ) ) {
				'Input Date of Birth' === $_POST['lp-display-option'] ? update_option( '_lp_display_option', 'date' ) : update_option( '_lp_display_option', 'button' );
			}
			if ( isset( $_POST['lp-redirect-url'] ) ) {
				update_option( '_lp_redirect_url', esc_url_raw( wp_unslash( $_POST['lp-redirect-url'] ), array( 'http', 'https' ) ) );
			}
			if ( isset( $_POST['lp-age-popup-no'] ) ) {
				update_option( '_lp_age_popup_no', sanitize_text_field( wp_unslash( $_POST['lp-age-popup-no'] ) ) );
			}
			if ( isset( $_POST['lp-yes-button-text'] ) ) {
				update_option( 'lp_eu_button_text', sanitize_text_field( wp_unslash( $_POST['lp-yes-button-text'] ) ) );
			}
			if ( isset( $_POST['lp-no-button-text'] ) ) {
				update_option( 'lp_eu_button_text_no', sanitize_text_field( wp_unslash( $_POST['lp-no-button-text'] ) ) );
			}
			if ( isset( $_POST['lp-verification-description'] ) ) {
				update_option( '_lp_description', sanitize_text_field( wp_unslash( $_POST['lp-verification-description'] ) ) );
			}
			if ( isset( $_POST['lp-verification-description-invalid'] ) ) {
				update_option( '_lp_invalid_description', sanitize_text_field( wp_unslash( $_POST['lp-verification-description-invalid'] ) ) );
			}
			wp_send_json_success( array( 'form_options_saved' => true ) );
		}

		/**
		 * Ajax callback for saving popup form
		 */
		public function wplegalpages_pro_save_popup_form() {
			if ( isset( $_POST['lp_popup_nonce_data'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lp_popup_nonce_data'] ) ), 'settings_popup_form_nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$popup = isset( $_POST['lp-is-popup'] ) && ( 'true' === $_POST['lp-is-popup'] || true === $_POST['lp-is-popup'] ) ? '1' : '0';
			update_option( 'lp_popup_enabled', sanitize_text_field( wp_unslash( $popup ) ) );
			wp_send_json_success( array( 'form_options_saved' => true ) );
		}
		/**
		 * Function to return pro options required for compliances tab
		 *
		 * @param  object $options_object data.
		 */
		public function wplegalpages_pro_compliances_options( $options_object ) {
			$age_verify              = get_option( '_lp_require_for' );
			$minimum_age             = get_option( '_lp_minimum_age' );
			$yes_button              = get_option( 'lp_eu_button_text' );
			$no_button               = get_option( 'lp_eu_button_text_no' );
			$age_description         = get_option( '_lp_description' );
			$invalid_age_description = get_option( '_lp_invalid_description' );
			$popup_enabled           = get_option( 'lp_popup_enabled' );
			$redirect_url_text       = get_option( '_lp_redirect_url' );

			if ( ! $age_verify ) {
				$age_verify = 'content';
			}
			if ( ! $minimum_age ) {
				$minimum_age = 18;
			}
			if ( ! $yes_button ) {
				$yes_button = 'Yes, I am';
			}
			if ( ! $no_button ) {
				$no_button = 'No, I am not';
			}
			if ( ! $age_description ) {
				$age_description = "To proceed, we need to verify that you're {age} or older.\n<br><span>Please verify your age.</span>\n{form}";
			}
			if ( ! $invalid_age_description ) {
				$invalid_age_description = 'We are sorry. You are not of valid age.';
			}
			if ( ! $popup_enabled ) {
				$popup_enabled = '0';
			}
			$options_object['age_verify_enable']       = $age_verify;
			$options_object['minimum_age']             = $minimum_age;
			$options_object['age_yes_button']          = $yes_button;
			$options_object['age_no_button']           = $no_button;
			$options_object['age_description']         = $age_description;
			$options_object['invalid_age_description'] = $invalid_age_description;
			$options_object['popup_enabled']           = $popup_enabled;
			$options_object['redirect_url']    		   = $redirect_url_text;
			return $options_object;
		}
		/**
		 * Function for Shortcodes tab
		 */
		public function wplegalpages_pro_shortcodes_table() {
			$shortcodes = array(
				'Facebook URL'             => '[facebook]',
				'Google URL'               => '[twitter]',
				'Twitter URL'              => '[google]',
				'LinkedIn URL'             => '[linkedin]',
				'Date'                     => '[date]',
				'Duration'                 => '[duration]',
				'Days'                     => '[days]',
				'Return Period'            => '[Return Period]',
				'Refund Processing Period' => '[Refund Processing Period]',
				'Disclosing Party Name'    => '[disclosing-party]',
				'Recipient Party Name'     => '[recipient-party]',
			);
			$i          = 1;
			foreach ( $shortcodes as $key => $val ) {
				$classname = 0 === $i % 2 ? 'wplegalpages-shortcode-table-even' : 'wplegalpages-shortcode-table-odd';
				?>
					<c-row class="<?php echo esc_attr( $classname ); ?>">
						<c-col class="col-sm-6"><?php echo esc_html( $key ); ?></c-col>
						<c-col class="col-sm-6"><?php echo esc_html( $val ); ?></c-col>
					</c-row>
					<?php
					++$i;
			}
		}
		/**
		 * Process WPLegalPages shortcodes.
		 *
		 * @param string $content Content.
		 *
		 * @return mixed
		 *
		 * @since 3.0.0
		 */
		public function wplegalpages_pro_shortcode_content( $content ) {
			$lp_general = get_option( 'lp_general' );

			$content = str_replace( '[date]', isset( $lp_general['date'] ) ? $lp_general['date'] : '', stripslashes( $content ) );
			$content = str_replace( '[recipient-party]', isset( $lp_general['recipient-party'] ) ? $lp_general['recipient-party'] : '', stripslashes( $content ) );
			$content = str_replace( '[disclosing-party]', isset( $lp_general['disclosing-party'] ) ? $lp_general['disclosing-party'] : '', stripslashes( $content ) );
			$content = str_replace( '[days]', isset( $lp_general['days'] ) ? $lp_general['days'] : '', stripslashes( $content ) );
			$content = str_replace( '[Return Period]', isset( $lp_general['return_period'] ) ? $lp_general['return_period'] : '', stripslashes( $content ) );
			$content = str_replace( '[Refund Processing Period]', isset( $lp_general['refund_period'] ) ? $lp_general['refund_period'] : '', stripslashes( $content ) );
			$content = str_replace( '[duration]', isset( $lp_general['duration'] ) ? $lp_general['duration'] : '', stripslashes( $content ) );
			if ( ! shortcode_exists( 'wpl_cookie_details' ) ) {
				$content = str_replace( '[wpl_cookie_details]', '', stripslashes( $content ) );
			}
			$latitude  = '';
			$longitude = '';
			$facebook  = '';
			$google    = '';
			$twitter   = '';
			$linkedin  = '';

			$pos = strpos( $content, '[latitude]' );
			if ( false !== $pos ) {
				$output = $this->add_map();

				if ( ! empty( $output->results ) ) {
					$latitude  = $output->results[0]->geometry->location->lat;
					$longitude = $output->results[0]->geometry->location->lng;
				}
				$lp_map_find   = array( '[latitude]', '[longitude]' );
				$map_dimension = array(
					'latitude'  => $latitude,
					'longitude' => $longitude,
				);
				$content       = str_replace( $lp_map_find, $map_dimension, stripslashes( $content ) );
			}

			$facebook_url = isset( $lp_general['facebook-url'] ) ? $lp_general['facebook-url'] : '';

			if ( $facebook_url ) {
				$facebook_url = trim( $facebook_url );
				if ( ! preg_match( '#^https?://#i', $facebook_url ) ) {
					$facebook_url = 'https://' . $facebook_url;
				}
				$facebook = array( 'facebook' => '<a style="width: 30px; height: 30px; display:inline-block" href="' . esc_url( $facebook_url ) . '"><img src="' . esc_url( WPL_LITE_PLUGIN_URL . 'admin/images/facebook.png' ) . '"/></a>' ); //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			}
			$lp_find_facebook = array( '[facebook]' );
			$content          = str_replace( $lp_find_facebook, $facebook, stripslashes( $content ) );

			$google_url = isset( $lp_general['google-url'] ) ? $lp_general['google-url'] : '';

			if ( $google_url ) {
				$google_url = trim( $google_url );
				if ( ! preg_match( '#^https?://#i', $google_url ) ) {
					$google_url = 'https://' . $google_url;
				}
				$google = array( 'google' => '<a style="width: 30px; height: 30px; display:inline-block" href="' . esc_url( $google_url ) . '"><img src="' . esc_url( WPL_LITE_PLUGIN_URL . 'admin/images/google.png' ) . '"/></a>' ); //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			}
			$lp_find_google = array( '[google]' );
			$content        = str_replace( $lp_find_google, $google, stripslashes( $content ) );

			$twitter_url = isset( $lp_general['twitter-url'] ) ? $lp_general['twitter-url'] : '';
			if ( $twitter_url ) {
				$twitter_url = trim( $twitter_url );
				if ( ! preg_match( '#^https?://#i', $twitter_url ) ) {
					$twitter_url = 'https://' . $twitter_url;
				}
				$twitter = array( 'twitter' => '<a style="width: 30px; height: 30px; display:inline-block" href="' . esc_url( $twitter_url ) . '"><img src="' . esc_url( WPL_LITE_PLUGIN_URL . 'admin/images/twitter.png' ) . '"/></a>' ); //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			}
			$lp_find_twitter = array( '[twitter]' );
			$content         = str_replace( $lp_find_twitter, $twitter, stripslashes( $content ) );

			$linkedin_url = isset( $lp_general['linkedin-url'] ) ? $lp_general['linkedin-url'] : '';
			if ( $linkedin_url ) {
				$linkedin_url = trim( $linkedin_url );
				if ( ! preg_match( '#^https?://#i', $linkedin_url ) ) {
					$linkedin_url = 'https://' . $linkedin_url;
				}
				$linkedin = array( 'linkedin' => '<a style="width: 30px; height: 30px; display:inline-block" href="' . esc_url( $linkedin_url ) . '"><img src="' . esc_url( WPL_LITE_PLUGIN_URL . 'admin/images/linkedin.png' ) . '"/></a>' ); //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			}

			$lp_find_linkedin = array( '[linkedin]' );
			$content          = str_replace( $lp_find_linkedin, $linkedin, stripslashes( $content ) );
			return $content;
		}
		/**
		 * Ajax callback for legalpages add link to footer form
		 */
		public function wplegalpages_save_footer_form() {
			if ( isset( $_POST['lp_footer_nonce_data'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lp_footer_nonce_data'] ) ), 'settings_footer_form_nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$footer_legal_pages = array();
			if ( isset( $_POST['lp-footer-pages'] ) ) {
				$footer_legal_pages = explode( ',', sanitize_text_field( wp_unslash( $_POST['lp-footer-pages'] ) ) );
			}
			$lp_footer_options = array(
				'footer_legal_pages' => $footer_legal_pages,
				'show_footer'        => isset( $_POST['lp-is-footer'] ) && ( true === $_POST['lp-is-footer'] || 'true' === $_POST['lp-is-footer'] ) ? '1' : '0',
				'footer_bg_color'    => isset( $_POST['lp-footer-link-bg-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-link-bg-color'] ) ) : '#ffffff',
				'footer_text_align'  => isset( $_POST['lp-footer-align'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-align'] ) ) : 'center',
				'footer_separator'   => isset( $_POST['lp-footer-separator'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-separator'] ) ) : '',
				'footer_new_tab'     => isset( $_POST['lp-footer-new-tab'] ) && ( true === $_POST['lp-footer-new-tab'] || 'true' === $_POST['lp-footer-new-tab'] ) ? '1' : '0',
				'footer_text_color'  => isset( $_POST['lp-footer-text-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-text-color'] ) ) : '#333333',
				'footer_link_color'  => isset( $_POST['lp-footer-link-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-link-color'] ) ) : '#333333',
				'footer_font'        => isset( $_POST['lp-footer-font'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-font'] ) ) : 'Open Sans',
				'footer_font_id'     => isset( $_POST['lp-footer-font-family-id'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-font-family-id'] ) ) : 'Open+Sans',
				'footer_font_size'   => isset( $_POST['lp-footer-font-size'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-footer-font-size'] ) ) : '16',
				'footer_custom_css'  => isset( $_POST['lp-footer-css'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lp-footer-css'] ) ) : '',
			);
			update_option( 'lp_footer_options', $lp_footer_options );
			$lp_general              = get_option( 'lp_general' );
			$lp_general['is_footer'] = isset( $_POST['lp-is-footer'] ) && ( true === $_POST['lp-is-footer'] || 'true' === $_POST['lp-is-footer'] ) ? '1' : '0';
			update_option( 'lp_general', $lp_general );
			wp_send_json_success( array( 'form_options_saved' => true ) );
		}

		/**
		 * Function to set cookie when a post is updated
		 *
		 * @param int $post_id id of post updated.
		 */
		public function wplegalpages_post_updated( $post_id ) {
			$currentTimestamp = time();
			update_option( 'updateAt', $currentTimestamp );
			if ( 'yes' === get_post_meta( $post_id, 'is_legal', true ) && 'publish' === get_post_status( $post_id ) ) {
				$lp_banner_options = get_option( 'lp_banner_options' );
				if ( $lp_banner_options ) {
					$cookie_days = $lp_banner_options['bar_num_of_days'];
					if ( false === get_option( 'banner_cookie_options' ) || ! get_option( 'banner_cookie_options' ) ) {
						update_option( 'banner_cookie_options', array() );
					}
					$banner_cookie_options             = get_option( 'banner_cookie_options' );
					$banner_cookie_options[ $post_id ] = array(
						'cookie_start' => time(),
						'cookie_end'   => time() + ( 86400 * $cookie_days ),
						'cookie_name'  => 'wplegalpages-update-notice-' . $post_id,
					);
					update_option( 'banner_cookie_options', $banner_cookie_options );
				}
			}
		}

		/**
		 * Ajax callback for banner form
		 */
		public function wplegalpages_save_banner_form() {
			if ( isset( $_POST['lp_banner_nonce_data'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lp_banner_nonce_data'] ) ), 'settings_banner_form_nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$lp_banner_options = array(
				'show_banner'             => isset( $_POST['lp-is-banner'] ) && ( true === $_POST['lp-is-banner'] || 'true' === $_POST['lp-is-banner'] ) ? '1' : '0',
				'bar_position'            => isset( $_POST['lp-bar-position'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-bar-position'] ) ) : 'top',
				'bar_type'                => isset( $_POST['lp-bar-type'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-bar-type'] ) ) : 'static',
				'banner_bg_color'         => isset( $_POST['lp-banner-bg-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-bg-color'] ) ) : '#ffffff',
				'banner_font'             => isset( $_POST['lp-banner-font'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-font'] ) ) : 'Open Sans',
				'banner_font_id'          => isset( $_POST['lp-banner-font-id'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-font-id'] ) ) : 'Open+Sans',
				'banner_text_color'       => isset( $_POST['lp-banner-text-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-text-color'] ) ) : '#000000',
				'banner_font_size'        => isset( $_POST['lp-banner-font-size'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-font-size'] ) ) : '20px',
				'banner_link_color'       => isset( $_POST['lp-banner-link-color'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-link-color'] ) ) : '#000000',
				'bar_num_of_days'         => isset( $_POST['lp-bar-num-of-days'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-bar-num-of-days'] ) ) : '1',
				'banner_custom_css'       => isset( $_POST['lp-banner-css'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lp-banner-css'] ) ) : '',
				'banner_close_message'    => isset( $_POST['lp-banner-close-message'] ) ? sanitize_text_field( wp_unslash( $_POST['lp-banner-close-message'] ) ) : 'Close',
				'banner_message'          => isset( $_POST['lp-banner-message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lp-banner-message'] ) ) : 'Our [wplegalpages_page_link] have been updated on [wplegalpages_last_updated].',
				'banner_multiple_message' => isset( $_POST['lp-banner-multiple-msg'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lp-banner-multiple-msg'] ) ) : 'Our [wplegalpages_page_link] pages have recently have recently been updated.',
			);
			update_option( 'lp_banner_options', $lp_banner_options );
			$lp_general              = get_option( 'lp_general' );
			$lp_general['is_banner'] = isset( $_POST['lp-is-banner'] ) && ( true === $_POST['lp-is-banner'] || 'true' === $_POST['lp-is-banner'] ) ? '1' : '0';
			update_option( 'lp_general', $lp_general );
			wp_send_json_success( array( 'form_options_saved' => true ) );
		}

		/**
		 * Ajax callback for Cookie Bar form
		 */
		public function wplegalpages_save_cookie_bar_form() {
			if ( isset( $_POST['lp-cookie-bar-nonce'] ) ) {
				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lp-cookie-bar-nonce'] ) ), 'settings_cookie_bar_form_nonce' ) ) {
					return;
				}
			} else {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			if ( isset( $_POST['lp-cookie-bar-enable'] ) ) {
				update_option( 'lp_eu_cookie_enable', sanitize_text_field( wp_unslash( $_POST['lp-cookie-bar-enable'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-bar-title'] ) ) {
				update_option( 'lp_eu_cookie_title', sanitize_text_field( wp_unslash( $_POST['lp-cookie-bar-title'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-message-body'] ) ) {
				update_option( 'lp_eu_cookie_message', sanitize_text_field( wp_unslash( $_POST['lp-cookie-message-body'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-button-text'] ) ) {
				update_option( 'lp_eu_button_text', sanitize_text_field( wp_unslash( $_POST['lp-cookie-button-text'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-link-text'] ) ) {
				update_option( 'lp_eu_link_text', sanitize_text_field( wp_unslash( $_POST['lp-cookie-link-text'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-link-url'] ) ) {
				update_option( 'lp_eu_link_url', sanitize_text_field( wp_unslash( $_POST['lp-cookie-link-url'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-use-theme-css'] ) ) {
				update_option( 'lp_eu_theme_css', sanitize_text_field( wp_unslash( $_POST['lp-cookie-use-theme-css'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-box-background-color'] ) ) {
				update_option( 'lp_eu_box_color', sanitize_text_field( wp_unslash( $_POST['lp-cookie-box-background-color'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-box-text-color'] ) ) {
				update_option( 'lp_eu_text_color', sanitize_text_field( wp_unslash( $_POST['lp-cookie-box-text-color'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-button-background-color'] ) ) {
				update_option( 'lp_eu_button_color', sanitize_text_field( wp_unslash( $_POST['lp-cookie-button-background-color'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-button-text-color'] ) ) {
				update_option( 'lp_eu_button_text_color', sanitize_text_field( wp_unslash( $_POST['lp-cookie-button-text-color'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-link-color'] ) ) {
				update_option( 'lp_eu_link_color', sanitize_text_field( wp_unslash( $_POST['lp-cookie-link-color'] ) ) );
			}
			if ( isset( $_POST['lp-cookie-text-size'] ) ) {
				update_option( 'lp_eu_text_size', sanitize_text_field( wp_unslash( $_POST['lp-cookie-text-size'] ) ) );
			}
			wp_send_json_success( array( 'form_options_saved' => true ) );
		}

		/**
		 * Dequeue forms.css
		 *
		 * @param string $href .
		 */
		public function wplegalpages_dequeue_styles( $href ) {
			if ( is_admin() ) {
				$my_current_screen = get_current_screen();
				if ( isset( $my_current_screen->post_type ) && ( 'toplevel_page_legal-pages' === $my_current_screen->base ) ) {
					if ( strpos( $href, 'forms.css' ) !== false || strpos( $href, 'revisions' ) ) {
						return false;
					}
					if ( version_compare( $this->version, '2.6.0', '>=' ) ) {
						if ( strpos( $href, 'bootstrap.min.css' ) !== false || strpos( $href, 'revisions' ) ) {
							return false;
						}
					}
				}
			}
			return $href;
		}

		/**
		 * Dequeue forms.css && revisions.css for newer version of WordPress.
		 *
		 * @param array $to_dos .
		 */
		public function wplegalpages_remove_forms_style( $to_dos ) {
			if ( is_admin() ) {
				$my_current_screen = get_current_screen();

				if ( isset( $my_current_screen->post_type ) && ( 'toplevel_page_legal-pages' === $my_current_screen->base ) && ( in_array( 'forms', $to_dos, true ) || in_array( 'revisions', $to_dos, true ) ) ) {
					$key = array_search( 'forms', $to_dos, true );
					unset( $to_dos[ $key ] );
					$key = array_search( 'revisions', $to_dos, true );
					unset( $to_dos[ $key ] );
				}
			}
			return $to_dos;
		}


		/**
		 * Callback for wp_trash_post hook
		 *
		 * @since 2.8.1
		 *
		 * @param int $post_id ID of the post trashed.
		 */
		public function wplegalpages_trash_page( $post_id ) {
			if ( 'yes' === get_post_meta( $post_id, 'is_legal', true ) ) {
				$footer_options = get_option( 'lp_footer_options' );
				if ( empty( $footer_options ) ) {
					return;
				}
				$footer_pages = $footer_options['footer_legal_pages'];
				if ( ! empty( $footer_pages ) && in_array( $post_id, $footer_pages, true ) ) {
					$length               = count( $footer_pages );
					$updated_footer_pages = array();
					$j                    = 0;
					for ( $i = 0; $i < $length; $i++ ) {
						if ( $footer_pages[ $i ] !== $post_id ) {
							$updated_footer_pages[ $j ] = $footer_pages[ $i ];
							++$j;
						}
					}
					$footer_options['footer_legal_pages'] = $updated_footer_pages;
					update_option( 'lp_footer_options', $footer_options );
				}
			}
		}

		/**
		 * Setup wizard.
		 */
		public function setup_legal_wizard() {
			// The below phpcs ignore comment is added after referring woocommerce plugin.]
			if ( empty( $_GET['page'] ) || 'wplegal-wizard' !== $_GET['page'] ) { // phpcs:ignore CSRF ok, input var ok.\
				return;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// Don't load the interface if doing an ajax call.
			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				return;
			}

			set_current_screen();

			// Remove an action in the Gutenberg plugin ( not core Gutenberg ) which throws an error.
			remove_action( 'admin_print_styles', 'gutenberg_block_editor_admin_print_styles' );

			$this->load_wplegal_wizard();
		}

		/**
		 * Load wizard.
		 */
		public function load_wplegal_wizard() {
			$this->wplegal_wizard_enqueue_scripts();
			$this->wplegal_wizard_header();
			$this->wplegal_wizard_content();
			$this->wplegal_wizard_footer();

			exit;
		}

		/**
		 * Enqueue wizard scripts.
		 */
		public function wplegal_wizard_enqueue_scripts() {
			wp_enqueue_style( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'wizard/libraries/select2/select2.css', array(), $this->version, '' );
			wp_enqueue_style( $this->plugin_name . '-vue-style', plugin_dir_url( __FILE__ ) . 'css/vue/vue-wizard.css', array(), $this->version, '' );
			wp_enqueue_style( $this->plugin_name . '-vue-toast-style', plugin_dir_url( __FILE__ ) . 'css/vue/vue-toast.css', array(), $this->version, '' );
			wp_enqueue_style( $this->plugin_name . '-vue-nav-tabs-style', plugin_dir_url( __FILE__ ) . 'css/vue/vue-nav-tabs.css', array(), $this->version, '' );
			wp_register_script( $this->plugin_name . '-vue', plugin_dir_url( __FILE__ ) . 'js/vue/vue.min.js', array(), $this->version, false );
			wp_register_script( $this->plugin_name . '-vue-router', plugin_dir_url( __FILE__ ) . 'js/vue/vue-router.js', array(), $this->version, false );
			wp_register_script( $this->plugin_name . '-vue-toast', plugin_dir_url( __FILE__ ) . 'js/vue/vue-toast.js', array(), $this->version, false );
			wp_register_script( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'wizard/libraries/select2/select2.js', array( 'jquery' ), $this->version, true );
			wp_register_script( $this->plugin_name . '-vue-script', WPLEGAL_API_ADMIN_URL . 'vue-wizard/vue-wizard.js', array( 'jquery' ), $this->version, false );
			wp_register_script( $this->plugin_name . '-tinymce-vue', plugin_dir_url( __FILE__ ) . 'js/vue/vue-tinymce.min.js', array( 'jquery' ), $this->version, false );
			wp_register_script( $this->plugin_name . '-tinymce', plugin_dir_url( __FILE__ ) . 'js/vue/tinymce/tinymce.min.js', array( 'jquery' ), $this->version, false );
			wp_register_script( $this->plugin_name . '-vue-nav-tabs', plugin_dir_url( __FILE__ ) . 'js/vue/vue-nav-tabs.js', array( 'jquery' ), $this->version, false );

			require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

			// Instantiate a new object of the WP_Legal_Pages_Settings class.
			$this->settings = new WP_Legal_Pages_Settings();

			// Call the is_connected() method from the instantiated object to check if the user is connected.
			$is_user_connected = $this->settings->is_connected();
			$plan_name         = $this->settings->get_plan();
			$installed_plugins = get_plugins();
			$pro_installed     = isset( $installed_plugins['wplegalpages-pro/wplegalpages-pro.php'] ) ? "Activated" : "Not Activated";

			$privacy_templates = file_get_contents( plugin_dir_path( __DIR__ ) . 'includes/privacy_templates.json' );
			$last_selected_page = get_option( 'wplegal_last_selected_page' );
			if ( empty( $last_selected_page ) ) {
				$last_selected_page = 'privacy_policy';
			}
			$lp_general = $this->wplp_sync_site_status();

			wp_localize_script(
				$this->plugin_name . '-vue-script',
				'wizard_obj',
				array(
					'return_button_text' => __( 'Exit Wizard', 'wplegalpages' ),
					'return_url'         => admin_url( 'admin.php?page=wplp-dashboard' ),
					'image_url'          => WPL_LITE_PLUGIN_URL . 'admin/js/vue/wizard_images/',
					'ajax_url'           => admin_url( 'admin-ajax.php' ),
					'ajax_nonce'         => wp_create_nonce( 'admin-ajax-nonce' ),
					'pro_active'         => $pro_installed,
					'available_tab'      => __( 'Available Templates', 'wplegalpages' ),
					'pro_tab'            => __( 'Templates', 'wplegalpages' ),
					'promotion_text'     => __( 'Can\'t find what you are looking for?', 'wplegalpages' ),
					'promotion_button'   => __( 'Go Pro', 'wplegalpages' ),
					'pro_text'           => __( "Can't find what you are looking for?", 'wplegalpages' ),
					'pro_button'         => __( 'Go Pro', 'wplegalpages' ),
					'wplegal_app_url'    => WPLEGAL_APP_URL,
					'is_user_connected'  => $is_user_connected,
					'plan_name'          => $plan_name,
					'_ajax_nonce'        => wp_create_nonce( 'wp-legal-pages' ),
					'promotion_link'     => 'https://app.wplegalpages.com/pricing/?utm_source=plugin&utm_medium=wplegalpages&utm_campaign=upgrade',
					'welcome'            => array(
						'create'     => __( 'Create', 'wplegalpages' ),
						'edit'       => __( 'Edit', 'wplegalpages' ),
						'next'       => __( 'Next', 'wplegalpages' ),
						'prev'       => __( 'Go Back', 'wplegalpages' ),
						'title'      => __( 'Welcome to WPLP Legal Pages Wizard!', 'wplegalpages' ),
						'subtitle'   => __( 'Follow the guided wizard to get started', 'wplegalpages' ),
						'inputtitle' => __( 'Select the policy template to get started.', 'wplegalpages' ),
					),
					'settings'           => array(
						'next'     => __( 'Next', 'wplegalpages' ),
						'prev'     => __( 'Go Back', 'wplegalpages' ),
						'title'    => __( 'Recommended Settings', 'wplegalpages' ),
						'subtitle' => __( 'WPLP Legal Pages recommends the following settings based on your policy template', 'wplegalpages' ),
					),
					'sections'           => array(
						'next'     => __( 'Next', 'wplegalpages' ),
						'prev'     => __( 'Go Back', 'wplegalpages' ),
						'title'    => __( 'Data Sections', 'wplegalpages' ),
						'subtitle' => __( 'Choose the appropriate sections for your policy template', 'wplegalpages' ),
					),
					'preview'            => array(
						'next'     => __( 'Create and Edit', 'wplegalpages' ),
						'prev'     => __( 'Go Back', 'wplegalpages' ),
						'title'    => __( 'Policy Template Preview', 'wplegalpages' ),
						'subtitle' => __( 'Review your policy template and publish', 'wplegalpages' ),
					),
					'templates' => json_decode( $privacy_templates, true ),
					'last_selected_page' => $last_selected_page,
					'ssl_active'         => (int) ( $lp_general['ssl_active'] ?? 1 ),
				)
			);
			wp_print_styles( $this->plugin_name . '-select2' );
		}

		/**
		 * Wizard header.
		 */
		public function wplegal_wizard_header() {
			?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta name="viewport" content="width=device-width"/>
			<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
			<title><?php esc_html_e( 'WPLP Legal Pages &rsaquo; Wizard', 'wplegalpages' ); ?></title>
			<?php do_action( 'admin_print_styles' ); ?>
			<?php do_action( 'admin_print_scripts' ); ?>
			<?php do_action( 'admin_head' ); ?>
		</head>
		<body class="wplegal-wizard">
			<?php
		}

		/**
		 * Wizard footer.
		 */
		public function wplegal_wizard_footer() {
			?>
			<?php wp_print_scripts( $this->plugin_name . '-select2' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-tinymce' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-tinymce-vue' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-vue' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-vue-nav-tabs' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-vue-router' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-vue-toast' ); ?>
			<?php wp_print_scripts( $this->plugin_name . '-vue-script' ); ?>
		</body>
		</html>
			<?php
		}
		/**
		 * Wizard content.
		 */
		public function wplegal_wizard_content() {
			?>
		<div id="wplegalwizardapp"></div>
			<?php
		}

		/**
		 * Save page section clauses.
		 *
		 * @param array $field Field.
		 * @param array $data Data options.
		 * @return array
		 */
		public function wplegalpages_page_sections_clauses_save( $field, $data = array() ) {
			switch ( $field->type ) {
				case 'section':
					if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
						foreach ( $field->sub_fields as $sub_key => $sub_field ) {
							$data = $this->wplegalpages_page_sections_clauses_save( $sub_field, $data );
						}
					}
					break;
				case 'select2':
					if ( isset( $field->value ) && ! empty( $field->value ) ) {
						$data[ $field->id ] = $field->value;
					}
					break;
				case 'input':
					if ( isset( $field->value ) && ! empty( $field->value ) ) {
						$data[ $field->id ] = $field->value;
					}
					break;
				case 'textarea':
					if ( isset( $field->value ) && ! empty( $field->value ) ) {
						$data[ $field->id ] = $field->value;
					}
					break;
				case 'checkbox':
					if ( $field->checked ) {
						$data[ $field->id ] = true;
						if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
							foreach ( $field->sub_fields as $sub_key => $sub_field ) {
								$data = $this->wplegalpages_page_sections_clauses_save( $sub_field, $data );
							}
						}
					}
					break;
				case 'radio':
					if ( $field->checked ) {
						$data[ $field->id ] = true;
						if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
							foreach ( $field->sub_fields as $sub_key => $sub_field ) {
								$data = $this->wplegalpages_page_sections_clauses_save( $sub_field, $data );
							}
						}
					}
					break;
				case 'wpeditor':
					if ( isset( $field->value ) && ! empty( $field->value ) ) {
						$data[ $field->id ] = $field->value;
					}
					break;
			}
			return $data;
		}

		/**
		 * Save page section settings.
		 *
		 * @param array $field Field.
		 * @param array $post_data Post Data.
		 * @return mixed
		 */
		public function wplegalpages_page_sections_settings_save( $field, $post_data = '' ) {
			switch ( $field->type ) {
				case 'section':
					if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
						foreach ( $field->sub_fields as $sub_field ) {
							$this->wplegalpages_page_sections_settings_save( $sub_field, $post_data );
						}
					}
					return $field;
				case 'select2':
					if ( isset( $post_data[ $field->name ] ) ) {
						$field->value = $post_data[ $field->name ];
						$sub_fields   = $field->sub_fields;
						foreach ( $post_data[ $field->name ] as $value ) {
							$sub_fields->$value->checked = true;
						}
						$field->sub_fields = $sub_fields;
					}

					break;
				case 'input':
					if ( isset( $post_data[ $field->name ] ) ) {
						$field->value = $post_data[ $field->name ];
					}
					return $field;
				case 'textarea':
					if ( isset( $post_data[ $field->name ] ) ) {
						$field->value = $post_data[ $field->name ];
					}
					return $field;
				case 'checkbox':
					if ( isset( $post_data[ $field->name ] ) ) {
						$field->checked = true;
						if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
							foreach ( $field->sub_fields as $sub_field ) {
								$this->wplegalpages_page_sections_settings_save( $sub_field, $post_data );
							}
						}
					} else {
						$field->checked = false;
					}
					return $field;
				case 'radio':
					if ( isset( $post_data[ $field->name ] ) && $post_data[ $field->name ] === $field->value ) {
						$field->checked = true;
						if ( isset( $field->sub_fields ) && ! empty( $field->sub_fields ) ) {
							foreach ( $field->sub_fields as $sub_field ) {
								$this->wplegalpages_page_sections_settings_save( $sub_field, $post_data );
							}
						}
					} else {
						$field->checked = false;
					}
					return $field;
				case 'wpeditor':
					if ( isset( $post_data[ $field->name ] ) ) {
						$field->value = $post_data[ $field->name ];
					}
					return $field;
			}
		}

		/**
		 * Create policy page and return post id.
		 *
		 * @param string $title Page title.
		 * @param string $content Page content.
		 * @return int|void|WP_Error
		 */
		public function wplegalpages_get_pid_by_insert_page( $title = '', $content = '', $page = '' ) {
			$post_args = array(
				'post_title'   => apply_filters( 'the_title', $title ),
				'post_content' => $content,
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_author'  => get_current_user_id(),
			);
			$pid       = wp_insert_post( $post_args );
			if ( ! is_wp_error( $pid ) ) {
				self::wplegalpages_set_policy_version( $pid, $page );
				return $pid;
			} else {
				return;
			}
		}

		/**
		 * Store the policy template version (from the API's policies.json) on a newly created legal page.
		 *
		 * @param int    $pid  Page ID.
		 * @param string $page Policy slug.
		 */
		public static function wplegalpages_set_policy_version( $pid, $page ) {
			if ( empty( $page ) ) {
				return;
			}
			$response = wp_remote_get( add_query_arg( 'page', $page, WPLEGAL_API_URL . 'get_policy_version' ), array( 'timeout' => 3 ) );  // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- vip_safe_wp_remote_get() only exists on VIP hosting.
			$body     = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! empty( $body['version'] ) ) {
				update_post_meta( $pid, '_wplp_legal_page_version', sanitize_text_field( $body['version'] ) );
			}
		}

		/**
		 * Save page sections.
		 */
		public function wplegalpages_page_sections_save() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-page.php';
			$lp     = new WP_Legal_Pages_Wizard_Page();
			$result = array(
				'success' => false,
			);
			if ( isset( $_POST['action'] ) ) {
				$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
				if ( wp_verify_nonce( $nonce, 'admin-ajax-nonce' ) ) {
					$page      = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : 'privacy_policy';
					$pid       = $this->wplegalpages_get_pid_by_page( $page );
					$post_data = isset( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_text_field' ) : '';
					switch ( $page ) {
						case 'terms_of_use':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages__get_pid_by_insert_page( 'Terms and Conditions' );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$clauses       = $this->wplegalpages_get_remote_data( 'get_clauses' );
								$terms_options = array();
								foreach ( $clauses as $key => $clause ) {
									if ( empty( $clause->fields ) ) {
										$clause->fields        = $this->wplegalpages_get_remote_data( 'get_clause_settings?clause=' . $key );
										$terms_options[ $key ] = $clause;
									}
								}
								$terms_options = $this->normalize_settings( $terms_options );
								update_post_meta( $pid, 'legal_page_clauses', $terms_options );
								update_option( 'wplegal_terms_of_use_page', $pid );
							} else {
								$terms_clauses = get_post_meta( $pid, 'legal_page_clauses', true );
								$terms_options = $this->normalize_settings( $terms_clauses );
							}
							$data = array();
							foreach ( $terms_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_clauses', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_clauses_options', $data );
							break;
						case 'terms_of_use_free':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Terms of Use', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$terms_of_use_free_options = $this->wplegalpages_get_remote_data( 'get_terms_of_use' );
								$terms_of_use_free_options = $this->normalize_settings( $terms_of_use_free_options );
								update_post_meta( $pid, 'legal_page_terms_of_use_settings', $terms_of_use_free_options );
								update_option( 'wplegal_terms_of_use_free_page', $pid );
							} else {
								$terms_of_use_free_settings = get_post_meta( $pid, 'legal_page_terms_of_use_settings', true );
								$terms_of_use_free_options  = $this->normalize_settings( $terms_of_use_free_settings );
							}
							$data = array();
							foreach ( $terms_of_use_free_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_terms_of_use_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_terms_of_use_options', $data );
							break;
						case 'fb_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Facebook Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$fb_policy_options = $this->wplegalpages_get_remote_data( 'get_fb_policy' );

								$fb_policy_options = $this->normalize_settings( $fb_policy_options );

								update_post_meta( $pid, 'legal_page_fb_policy_settings', $fb_policy_options );
								update_option( 'wplegal_fb_policy_page', $pid );
							} else {
								$fb_policy_settings = get_post_meta( $pid, 'legal_page_fb_policy_settings', true );
								$fb_policy_options  = $this->normalize_settings( $fb_policy_settings );
							}
							$data = array();
							foreach ( $fb_policy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_fb_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_fb_policy_options', $data );
							break;
						case 'affiliate_agreement':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Affiliate Agreement', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$affiliate_agreement_options = $this->wplegalpages_get_remote_data( 'get_affiliate_agreement' );

								$affiliate_agreement_options = $this->normalize_settings( $affiliate_agreement_options );

								update_post_meta( $pid, 'legal_page_affiliate_agreement_settings', $affiliate_agreement_options );
								update_option( 'wplegal_affiliate_agreement_page', $pid );
							} else {
								$affiliate_agreement_settings = get_post_meta( $pid, 'legal_page_affiliate_agreement_settings', true );
								$affiliate_agreement_options  = $this->normalize_settings( $affiliate_agreement_settings );
							}
							$data = array();
							foreach ( $affiliate_agreement_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_affiliate_agreement_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_affiliate_agreement_options', $data );
							break;
						case 'standard_privacy_policy':
							if ( empty( $pid ) ) {
    						    $pid = $this->wplegalpages_get_pid_by_insert_page( 'Standard Privacy Policy', '', $page );
    						    update_post_meta( $pid, 'is_legal', 'yes' );
    						    update_post_meta( $pid, 'legal_page_type', $page );
    						    $standard_privacy_policy_options = $this->wplegalpages_get_remote_data( 'get_standard_privacy_policy' );
    						    
								$standard_privacy_policy_options = $this->normalize_settings( $standard_privacy_policy_options );
													
    						    update_post_meta( $pid, 'legal_page_standard_privacy_policy_settings', $standard_privacy_policy_options );
    						    update_option( 'wplegal_standard_privacy_policy_page', $pid );
    						} else {
    						    $standard_privacy_policy_settings = get_post_meta( $pid, 'legal_page_standard_privacy_policy_settings', true );
    						    $standard_privacy_policy_options  = $this->normalize_settings( $standard_privacy_policy_settings );
    						}
							$data = array();
							foreach ( $standard_privacy_policy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_standard_privacy_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_standard_privacy_policy_options', $data );
							break;
						case 'california_privacy_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Privacy Notice For California Residents', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$ccpa_options = $this->wplegalpages_get_remote_data( 'get_ccpa_settings' );

								$ccpa_options = $this->normalize_settings( $ccpa_options );

								update_post_meta( $pid, 'legal_page_ccpa_settings', $ccpa_options );
								update_option( 'wplegal_california_privacy_policy_page', $pid );
							} else {
								$ccpa_settings = get_post_meta( $pid, 'legal_page_ccpa_settings', true );
								$ccpa_options  = $this->normalize_settings( $ccpa_settings );
							}
							$data = array();
							foreach ( $ccpa_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										if ( isset( $_POST['data'][ $field_key ] ) ) {
											$field->checked = true;
										} else {
											$field->checked = false;
										}
										$settings_data[ $field_key ] = $field;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							$options = array();
							foreach ( $data as $key => $option ) {
								if ( isset( $option->checked ) && true === $option->checked ) {
									$options[ $key ] = true;
									$fields          = $option->fields;
									foreach ( $fields as $field_key => $field ) {
										if ( isset( $field->checked ) && true === $field->checked ) {
											$options[ $field_key ] = true;
										} else {
											$options[ $field_key ] = false;
										}
									}
								} else {
									$options[ $key ] = false;
								}
							}
							update_post_meta( $pid, 'legal_page_ccpa_settings', $data );
							update_post_meta( $pid, 'legal_page_ccpa_options', $options );
							break;
						case 'returns_refunds_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Returns and Refunds Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$returns_refunds_options = $this->wplegalpages_get_remote_data( 'get_returns_refunds_settings' );
								
								$returns_refunds_options = $this->normalize_settings( $returns_refunds_options );

								update_post_meta( $pid, 'legal_page_returns_refunds_settings', $returns_refunds_options );
								update_option( 'wplegal_returns_refunds_policy_page', $pid );
							} else {
								$returns_refunds_settings = get_post_meta( $pid, 'legal_page_returns_refunds_settings', true );
								$returns_refunds_options  = $this->normalize_settings( $returns_refunds_settings );
							}
							$data = array();
							foreach ( $returns_refunds_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_returns_refunds_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_returns_refunds_options', $data );
							break;
						case 'impressum':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Impressum', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$impressum_options = $this->wplegalpages_get_remote_data( 'get_impressum_settings' );

								$impressum_options = $this->normalize_settings( $impressum_options );

								update_post_meta( $pid, 'legal_page_impressum_settings', $impressum_options );
								update_option( 'wplegal_impressum_page', $pid );
							} else {
								$impressum_settings = get_post_meta( $pid, 'legal_page_impressum_settings', true );
								$impressum_options  = $this->normalize_settings( $impressum_settings );
							}
							$data = array();
							foreach ( $impressum_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_impressum_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_impressum_options', $data );
							break;

						case 'end_user_license':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'End User License Agreement', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$end_user_license_options = $this->wplegalpages_get_remote_data( 'get_end_user_license_settings' );
								
								$end_user_license_options = $this->normalize_settings( $end_user_license_options );

								update_post_meta( $pid, 'legal_page_end_user_license_settings', $end_user_license_options );
								update_option( 'wplegal_end_user_license_page', $pid );
							} else {
								$end_user_license_settings = get_post_meta( $pid, 'legal_page_end_user_license_settings', true );
								$end_user_license_options  = $this->normalize_settings( $end_user_license_settings );
							}

							$data = array();
							foreach ( $end_user_license_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_end_user_license_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}

							update_post_meta( $pid, 'legal_page_end_user_license_options', $data );
							break;

						case 'digital_goods_refund_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Digital Goods Refund Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$digital_goods_refund_policy_options = $this->wplegalpages_get_remote_data( 'get_digital_goods_refund_policy_settings' );
								
								$digital_goods_refund_policy_options = $this->normalize_settings( $digital_goods_refund_policy_options );

								update_post_meta( $pid, 'legal_page_digital_goods_refund_policy_settings', $digital_goods_refund_policy_options );
								update_option( 'wplegal_digital_goods_refund_policy_page', $pid );
							} else {
								$digital_goods_refund_policy_settings = get_post_meta( $pid, 'legal_page_digital_goods_refund_policy_settings', true );
								$digital_goods_refund_policy_options  = $this->normalize_settings( $digital_goods_refund_policy_settings );
							}

							$data = array();
							foreach ( $digital_goods_refund_policy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_digital_goods_refund_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}

							update_post_meta( $pid, 'legal_page_digital_goods_refund_policy_options', $data );
							break;
						case 'privacy_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Privacy Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$privacy_options = $this->wplegalpages_get_remote_data( 'get_privacy_settings' );
								$privacy_options = self::wplegalpages_add_gdpr_options_to_remote_data( $privacy_options );

								$privacy_options = $this->normalize_settings( $privacy_options );

								update_post_meta( $pid, 'legal_page_privacy_settings', $privacy_options );
								update_option( 'wplegal_privacy_policy_page', $pid );
							} else {
								$privacy_settings = get_post_meta( $pid, 'legal_page_privacy_settings', true );
								$privacy_options  = $privacy_settings;
								$privacy_options  = self::wplegalpages_add_gdpr_options_to_remote_data( $privacy_options );

								$privacy_options = $this->normalize_settings( $privacy_options );
							}
							$data = array();
							foreach ( $privacy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_privacy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_privacy_options', $data );
							break;
						case 'dmca':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'DMCA', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$dmca_options = $this->wplegalpages_get_remote_data( 'get_dmca_policy_settings' );

								$dmca_options = $this->normalize_settings( $dmca_options );
								
								update_post_meta( $pid, 'legal_page_dmca_policy_settings', $dmca_options );
								update_option( 'wplegal_dmca_page', $pid );
							} else {
								$dmca_settings = get_post_meta( $pid, 'legal_page_dmca_policy_settings', true );
								$dmca_options  = $this->normalize_settings( $dmca_settings );
							}
							$data = array();
							foreach ( $dmca_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_dmca_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_dmca_policy_options', $data );
							break;
						case 'cookies_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Cookies Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$cookies_policy_options = $this->wplegalpages_get_remote_data( 'get_cookies_policy_settings' );

								$cookies_policy_options = $this->normalize_settings( $cookies_policy_options );

								update_post_meta( $pid, 'legal_page_cookies_policy_settings', $cookies_policy_options );
								update_option( 'wplegal_cookies_policy_page', $pid );
							} else {
								$cookies_policy_settings = get_post_meta( $pid, 'legal_page_cookies_policy_settings', true );
								$cookies_policy_options  = $this->normalize_settings( $cookies_policy_settings );
							}
							$data = array();
							foreach ( $cookies_policy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_cookies_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_cookies_policy_options', $data );
							break;
						case 'general_disclaimer':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'General Disclaimer', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$general_disclaimer_options = $this->wplegalpages_get_remote_data( 'get_general_disclaimer_settings' );

								$general_disclaimer_options = $this->normalize_settings( $general_disclaimer_options );

								update_post_meta( $pid, 'legal_page_general_disclaimer_settings', $general_disclaimer_options );
								update_option( 'wplegal_general_disclaimer_page', $pid );
							} else {
								$general_disclaimer_settings = get_post_meta( $pid, 'legal_page_general_disclaimer_settings', true );
								$general_disclaimer_options  = $this->normalize_settings( $general_disclaimer_settings );
							}
							$data = array();
							foreach ( $general_disclaimer_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_general_disclaimer_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_general_disclaimer_options', $data );
							break;
						case 'earnings_disclaimer':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Earnings Disclaimer', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$earnings_disclaimer_options = $this->wplegalpages_get_remote_data( 'get_earnings_disclaimer_settings' );

								$earnings_disclaimer_options = $this->normalize_settings( $earnings_disclaimer_options );

								update_post_meta( $pid, 'legal_page_earnings_disclaimer_settings', $earnings_disclaimer_options );
								update_option( 'wplegal_earnings_disclaimer_page', $pid );
							} else {
								$earnings_disclaimer_settings = get_post_meta( $pid, 'legal_page_earnings_disclaimer_settings', true );
								$earnings_disclaimer_options  = $this->normalize_settings( $earnings_disclaimer_settings );
							}
							$data = array();
							foreach ( $earnings_disclaimer_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_earnings_disclaimer_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_earnings_disclaimer_options', $data );
							break;
						case 'coppa':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'COPPA - Children’s Online Privacy Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$coppa_options = $this->wplegalpages_get_remote_data( 'get_coppa_settings' );

								$coppa_options = $this->normalize_settings( $coppa_options );

								update_post_meta( $pid, 'legal_page_coppa_settings', $coppa_options );
								update_option( 'wplegal_coppa_policy_page', $pid );
							} else {
								$earnings_disclaimer_settings = get_post_meta( $pid, 'legal_page_coppa_settings', true );
								$earnings_disclaimer_options  = $this->normalize_settings( $earnings_disclaimer_settings );
							}
							$data = array();
							foreach ( $earnings_disclaimer_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_coppa_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_coppa_options', $data );
							break;
						case 'custom_legal':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Custom Legal Page', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$custom_legal_options = $lp->get_custom_legal_page_fields();

								$custom_legal_options = $this->normalize_settings( $custom_legal_options );

								update_post_meta( $pid, 'legal_page_custom_legal_settings', $custom_legal_options );
								update_option( 'wplegal_custom_legal_page', $pid );
							} else {
								$custom_legal_settings = get_post_meta( $pid, 'legal_page_custom_legal_settings', true );
								$custom_legal_options  = $this->normalize_settings( $custom_legal_settings );
							}
							$data = array();
							foreach ( $custom_legal_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_custom_legal_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_custom_legal_options', $data );
							break;
						case 'cvd_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'Coordinated Vulnerability Disclosure (CVD) Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$cvd_options = $this->wplegalpages_get_remote_data( 'get_cvd_policy_settings' );

								$cvd_options = $this->normalize_settings( $cvd_options );

								update_post_meta( $pid, 'legal_page_cvd_settings', $cvd_options );
								update_option( 'wplegal_cvd_page', $pid );
							} else {
								$cvd_settings = get_post_meta( $pid, 'legal_page_cvd_settings', true );
								$cvd_options  = $this->normalize_settings( $cvd_settings );
							}
							$data = array();
							foreach ( $cvd_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_cvd_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_cvd_options', $data );
							break;
						case 'doc_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'EU Declaration of Conformity (DoC)', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$doc_options = $this->wplegalpages_get_remote_data( 'get_doc_policy_settings' );

								$doc_options = $this->normalize_settings( $doc_options );

								update_post_meta( $pid, 'legal_page_doc_settings', $doc_options );
								update_option( 'wplegal_doc_page', $pid );
							} else {
								$doc_settings = get_post_meta( $pid, 'legal_page_doc_settings', true );
								$doc_options  = $this->normalize_settings( $doc_settings );
							}
							$data = array();
							foreach ( $doc_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_doc_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_doc_options', $data );
							break;
						case 'gdpr_privacy_policy':
							if ( empty( $pid ) ) {
								$pid = $this->wplegalpages_get_pid_by_insert_page( 'GDPR Privacy Policy', '', $page );
								update_post_meta( $pid, 'is_legal', 'yes' );
								update_post_meta( $pid, 'legal_page_type', $page );
								$gdpr_privacy_policy_options = $this->wplegalpages_get_remote_data( 'get_gdpr_privacy_policy_settings' );

								$gdpr_privacy_policy_options = $this->normalize_settings( $gdpr_privacy_policy_options );

								update_post_meta( $pid, 'legal_page_gdpr_privacy_policy_settings', $gdpr_privacy_policy_options );
								update_option( 'wplegal_gdpr_privacy_policy_page', $pid );
							} else {
								$gdpr_privacy_policy_settings = get_post_meta( $pid, 'legal_page_gdpr_privacy_policy_settings', true );
								$gdpr_privacy_policy_options  = $this->normalize_settings( $gdpr_privacy_policy_settings );
							}
							$data = array();
							foreach ( $gdpr_privacy_policy_options as $key => $option ) {
								if ( isset( $_POST['data'][ $key ] ) ) {
									$option->checked = true;
									$fields          = $option->fields;
									$settings_data   = array();
									foreach ( $fields as $field_key => $field ) {
										$field_data                  = $this->wplegalpages_page_sections_settings_save( $field, $post_data );
										$settings_data[ $field_key ] = $field_data;
									}
									$option->fields = $settings_data;
								} else {
									$option->checked = false;
								}
								$data[ $key ] = $option;
							}
							update_post_meta( $pid, 'legal_page_gdpr_privacy_policy_settings', $data );
							$options = array();
							foreach ( $data as $key => $value ) {
								if ( $value->checked ) {
									if ( isset( $value->fields ) && ! empty( $value->fields ) ) {
										$subfields = $value->fields;
										foreach ( $subfields as $sub_key => $sub_fields ) {
											$options[ $sub_key ]         = $this->wplegalpages_page_sections_clauses_save( $sub_fields );
											$options[ $sub_key ][ $key ] = true;
										}
									}
								}
							}
							$data = array();
							foreach ( $options as $option ) {
								$data = array_merge( $data, $option );
							}
							update_post_meta( $pid, 'legal_page_gdpr_privacy_policy_options', $data );
							break;
					}
					$result['success'] = true;

				}
			}
			return wp_send_json( $result );
		}

		/**
		 * Save page settings.
		 */
		public function wplegalpages_page_settings_save() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$result = array(
				'success' => false,
			);
			$is_pro = get_option( '_lp_pro_active' );
			if ( isset( $_POST['action'] ) ) {
				$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
				if ( wp_verify_nonce( $nonce, 'admin-ajax-nonce' ) ) {
					$lp_general       = get_option( 'lp_general', array() );
					$domain_name      = isset( $lp_general['domain'] ) ? $lp_general['domain'] : '';
					$business         = isset( $lp_general['business'] ) ? $lp_general['business'] : '';
					$trading          = isset( $lp_general['trading'] ) ? $lp_general['trading'] : '';
					$phone            = isset( $lp_general['phone'] ) ? $lp_general['phone'] : '';
					$street           = isset( $lp_general['street'] ) ? $lp_general['street'] : '';
					$city_state       = isset( $lp_general['cityState'] ) ? $lp_general['cityState'] : '';
					$country          = isset( $lp_general['country'] ) ? $lp_general['country'] : '';
					$email            = isset( $lp_general['email'] ) ? $lp_general['email'] : '';
					$date             = isset( $lp_general['date'] ) ? $lp_general['date'] : '';
					$days             = isset( $lp_general['days'] ) ? $lp_general['days'] : '';
					$duration         = isset( $lp_general['duration'] ) ? $lp_general['duration'] : '';
					$disclosing_party = isset( $lp_general['disclosing-party'] ) ? $lp_general['disclosing-party'] : '';
					$recipient_party  = isset( $lp_general['recipient-party'] ) ? $lp_general['recipient-party'] : '';
					$facebook_url     = isset( $lp_general['facebook-url'] ) ? $lp_general['facebook-url'] : '';
					$google_url       = isset( $lp_general['google-url'] ) ? $lp_general['google-url'] : '';
					$twitter_url      = isset( $lp_general['twitter-url'] ) ? $lp_general['twitter-url'] : '';
					$linkedin_url     = isset( $lp_general['linkedin-url'] ) ? $lp_general['linkedin-url'] : '';
					$address          = isset( $lp_general['address'] ) ? $lp_general['address'] : '';
					$legal_form       = isset( $lp_general['legal_form'] ) ? $lp_general['legal_form'] : '';
					$representatives  = isset( $lp_general['representatives'] ) ? $lp_general['representatives'] : '';
					$registration_no  = isset( $lp_general['registration_no'] ) ? $lp_general['registration_no'] : '';
					$reg_authority    = isset( $lp_general['reg_authority'] ) ? $lp_general['reg_authority'] : '';
					$vat_id           = isset( $lp_general['vat_id'] ) ? $lp_general['vat_id'] : '';
					if ( isset( $_POST['data'] ) && ! empty( $_POST['data'] ) ) {
						$general                         = array();
						$general['date']                 = isset( $_POST['data']['lp-date'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-date'] ) ) : $date;
						$general['days']                 = isset( $_POST['data']['lp-days'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-days'] ) ) : $days;
						$general['duration']             = isset( $_POST['data']['lp-duration'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-duration'] ) ) : $duration;
						$general['disclosing-party']     = isset( $_POST['data']['lp-disclosing-party'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-disclosing-party'] ) ) : $disclosing_party;
						$general['recipient-party']      = isset( $_POST['data']['lp-recipient-party'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-recipient-party'] ) ) : $recipient_party;
						$general['facebook-url']         = isset( $_POST['data']['lp-facebook-url'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-facebook-url'] ) ) : $facebook_url;
						$general['google-url']           = isset( $_POST['data']['lp-google-url'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-google-url'] ) ) : $google_url;
						$general['twitter-url']          = isset( $_POST['data']['lp-twitter-url'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-twitter-url'] ) ) : $twitter_url;
						$general['linkedin-url']         = isset( $_POST['data']['lp-linkedin-url'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-linkedin-url'] ) ) : $linkedin_url;
						$general['domain']               = isset( $_POST['data']['lp-domain-name'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-domain-name'] ) ) : $domain_name;
						$general['business']             = isset( $_POST['data']['lp-business-name'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-business-name'] ) ) : $business;
						$general['trading']				 = isset( $_POST['data']['lp-trading-name'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-trading-name'] ) ) : $trading;
						$general['phone']                = isset( $_POST['data']['lp-phone'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-phone'] ) ) : $phone;
						$general['email']                = isset( $_POST['data']['lp-email'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-email'] ) ) : $email;
						$general['street']               = isset( $_POST['data']['lp-street'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-street'] ) ) : $street;
						$general['cityState']            = isset( $_POST['data']['lp-city-state'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-city-state'] ) ) : $city_state;
						$general['country']              = isset( $_POST['data']['lp-country'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-country'] ) ) : $country;
						$general['language']             = isset( $_POST['data']['lp-lang'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-lang'] ) ) : determine_locale();
						$general['address']              = isset( $_POST['data']['lp-address'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-address'] ) ) : $address;
						$general['legal_form']           = isset( $_POST['data']['lp-legal-form'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-legal-form'] ) ) : $legal_form;
						$general['representatives']      = isset( $_POST['data']['lp-representatives'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-representatives'] ) ) : $representatives;
						$general['registration_no']      = isset( $_POST['data']['lp-registration-no'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-registration-no'] ) ) : $registration_no;
						$general['reg_authority']        = isset( $_POST['data']['lp-registering-authority'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-registering-authority'] ) ) : $reg_authority;
						$general['vat_id']               = isset( $_POST['data']['lp-vat-id'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['lp-vat-id'] ) ) : $vat_id;
						$general['niche']                = isset( $lp_general['niche'] ) ? $lp_general['niche'] : '';
						$general['generate']             = isset( $lp_general['generate'] ) ? $lp_general['generate'] : '0';
						$general['privacy']              = isset( $lp_general['privacy'] ) ? $lp_general['privacy'] : '0';
						$general['privacy_page']         = isset( $lp_general['privacy_page'] ) ? $lp_general['privacy_page'] : '';
						$general['leave-url']            = isset( $lp_general['leave-url'] ) ? $lp_general['leave-url'] : '';
						$general['affiliate-disclosure'] = isset( $lp_general['affiliate-disclosure'] ) ? $lp_general['affiliate-disclosure'] : '0';
						$general['refund_period']        = isset( $lp_general['refund_period'] ) ? $lp_general['refund_period'] : '';
						$general['return_period']        = isset( $lp_general['return_period'] ) ? $lp_general['return_period'] : '';
						$general['search']               = isset( $lp_general['search'] ) ? $lp_general['search'] : '0';
						$general['is_adult']             = isset( $lp_general['is_adult'] ) ? $lp_general['is_adult'] : '0';
						$general['is_footer']            = isset( $lp_general['is_footer'] ) ? $lp_general['is_footer'] : '0';
						$general['is_banner']            = isset( $lp_general['is_banner'] ) ? $lp_general['is_banner'] : '0';
						foreach ( array( 'facebook-url', 'google-url', 'twitter-url', 'linkedin-url' ) as $key ) {
							if ( ! empty( $general[ $key ] ) ) {
								$general[ $key ] = trim( $general[ $key ] );
								if ( ! preg_match( '#^https?://#i', $general[ $key ] ) ) {
									$general[ $key ] = 'https://' . ltrim( $general[ $key ], '/' );
								}
							}
						}
						update_option( 'lp_general', $general );
						$result['success'] = true;
					}
				}
			}
			return wp_send_json( $result );
		}

		/**
		 * Get wizard steps.
		 */
		public function wplegalpages_step_settings() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$result = array(
				'success' => false,
				'data'    => array(),
			);
			$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
			if ( isset( $_GET['action'] ) && wp_verify_nonce( $nonce, 'admin-ajax-nonce' ) ) {
				$step  = isset( $_GET['step'] ) ? sanitize_text_field( wp_unslash( $_GET['step'] ) ) : '';
				if ( isset( $_GET['page'] ) ) {
					$page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
					update_option( 'wplegal_last_selected_page', $page );
				} else {
					$page = get_option( 'wplegal_last_selected_page', 'privacy_policy' );
				}
				$data = array();
				switch ( $step ) {
					case 'getting_started':
						$data = $this->wplegalpages_get_page_templates();
						break;
					case 'page_settings':
						$data = $this->wplegalpages_get_page_settings( $page );
						break;
					case 'page_sections':
						$data = $this->wplegalpages_get_page_sections( $page );
						break;
					case 'page_preview':
						$data = $this->wplegalpages_get_page_preview( $page );
						break;
				}
				if ( isset( $data ) && ! empty( $data ) ) {
					$result['success'] = true;
					$result['data']    = $data;
					$result['page']    = $page;
				}
			}
			return wp_send_json( $result );
		}

		/**
		 * Returns wizard getting started page templates.
		 *
		 * @return array
		 */
		public function wplegalpages_get_page_templates() {
			$data = array();
			require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-dashboard.php';
			$lp       = new WP_Legal_Pages_Wizard_Dashboard();
			$lp_pages = $lp->get_legal_pages();
			foreach ( $lp_pages as $lp_type_key => $lp_type ) {
				$data = array();
				foreach ( $lp_type as $key => $lpage ) {
					$pid = '';
					switch ( $key ) {
						case 'privacy_policy':
							$pid = get_option( 'wplegal_privacy_policy_page' );
							break;
						case 'terms_of_use_free':
							$pid = get_option( 'wplegal_terms_of_use_free_page' );
							break;
						case 'fb_policy':
							$pid = get_option( 'wplegal_fb_policy_page' );
							break;
						case 'dmca':
							$pid = get_option( 'wplegal_dmca_page' );
							break;
						case 'affiliate_agreement':
							$pid = get_option( 'wplegal_affiliate_agreement_page' );
							break;
						case 'affiliate_disclosure':
							$pid = get_option( 'wplegal_affiliate_disclosure_page' );
							break;
						case 'amazon_affiliate_disclosure':
							$pid = get_option( 'wplegal_amazon_affiliate_disclosure_page' );
							break;
						case 'testimonials_disclosure':
							$pid = get_option( 'wplegal_testimonials_disclosure_page' );
							break;
						case 'advertising_disclosure':
							$pid = get_option( 'wplegal_advertising_disclosure_page' );
							break;
						case 'antispam':
							$pid = get_option( 'wplegal_antispam_page' );
							break;
						case 'ftc_statement':
							$pid = get_option( 'wplegal_ftc_statement_page' );
							break;
						case 'double_dart':
							$pid = get_option( 'wplegal_double_dart_page' );
							break;
						case 'about_us':
							$pid = get_option( 'wplegal_about_us_page' );
							break;
						case 'cpra':
							$pid = get_option( 'wplegal_cpra_page' );
							break;
						case 'end_user_license':
							$pid = get_option( 'wplegal_end_user_license_page' );
							break;
						case 'digital_goods_refund_policy':
							$pid = get_option( 'wplegal_digital_goods_refund_policy_page' );
							break;
						case 'confidentiality_disclosure':
							$pid = get_option( 'wplegal_confidentiality_disclosure_page' );
							break;
						case 'general_disclaimer':
							$pid = get_option( 'wplegal_general_disclaimer_page' );
							break;
						case 'earnings_disclaimer':
							$pid = get_option( 'wplegal_earnings_disclaimer_page' );
							break;
						case 'medical_disclaimer':
							$pid = get_option( 'wplegal_medical_disclaimer_page' );
							break;
						case 'newsletters':
							$pid = get_option( 'wplegal_newsletters_page' );
							break;
						case 'standard_privacy_policy':
							$pid = get_option( 'wplegal_standard_privacy_policy_page' );
							break;
						case 'ccpa_free':
							$pid = get_option( 'wplegal_ccpa_free_page' );
							break;
						case 'terms_of_use':
							$pid = get_option( 'wplegal_terms_of_use_page' );
							break;
						case 'california_privacy_policy':
							$pid = get_option( 'wplegal_california_privacy_policy_page' );
							break;
						case 'coppa':
							$pid = get_option( 'wplegal_coppa_policy_page' );
							break;
						case 'terms_forced':
							$pid = get_option( 'wplegal_terms_forced_policy_page' );
							break;
						case 'gdpr_cookie_policy':
							$pid = get_option( 'wplegal_gdpr_cookie_policy_page' );
							break;
						case 'gdpr_privacy_policy':
							$pid = get_option( 'wplegal_gdpr_privacy_policy_page' );
							break;
						case 'cookies_policy':
							$pid = get_option( 'wplegal_cookies_policy_page' );
							break;
						case 'blog_comments_policy':
							$pid = get_option( 'wplegal_blog_comments_policy_page' );
							break;
						case 'linking_policy':
							$pid = get_option( 'wplegal_linking_policy_page' );
							break;
						case 'external_link_policy':
							$pid = get_option( 'wplegal_external_link_policy_page' );
							break;
						case 'returns_refunds_policy':
							$pid = get_option( 'wplegal_returns_refunds_policy_page' );
							break;
						case 'impressum':
							$pid = get_option( 'wplegal_impressum_page' );
							break;
						case 'custom_legal':
							$pid = get_option( 'wplegal_custom_legal_page' );
							break;
						case 'cvd_policy':
							$pid = get_option( 'wplegal_cvd_page' );
							break;
						case 'doc_policy':
							$pid = get_option( 'wplegal_doc_page' );
							break;
					}

					$field  = array(
						'name'        => 'policy_template',
						'label'       => $lpage['title'],
						'value'       => $key,
						'type'        => 'radio',
						'description' => $lpage['desc'],
						'pid'         => $pid,
						'pro'         => isset( $lpage['is_pro'] ) ? $lpage['is_pro'] : '',
					);
					$data[] = $field;
				}
				$return_data[ $lp_type_key ] = $data;
			}
			if ( 'Activated' !== get_option( 'wc_am_client_wplegalpages_pro_activated' ) ) {
				$lp_pro_pages = $lp->get_pro_legal_pages();
				foreach ( $lp_pro_pages as $lp_type_key => $lp_type ) {
					$data = array();
					foreach ( $lp_type as $key => $lpage ) {
						$field  = array(
							'name'        => 'policy_template',
							'label'       => $lpage['title'],
							'value'       => $key,
							'type'        => 'radio',
							'description' => $lpage['desc'],
						);
						$data[] = $field;
					}
					$pro_return_data[ $lp_type_key ] = $data;
				}
			}
			if ( empty( $pro_return_data ) ) {
				$pro_return_data = array();
			}
			return array( $return_data, $pro_return_data );
		}

		/**
		 * Returns wizard page settings.
		 *
		 * @param string $page Page.
		 * @return array
		 */
		public function wplegalpages_get_page_settings( $page ) {
			error_log("DODODO getting page settings.");
			$data = array();
			require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-page.php';
			$lp            = new WP_Legal_Pages_Wizard_Page();
			$lp_general    = get_option( 'lp_general' );
			$selected_lang = 'en_US';
			if ( $lp_general && isset( $lp_general['language'] ) ) {
				$selected_lang = $lp_general['language'];
			}
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';

			$languages    = $lp->get_available_languages();
			$translations = wp_get_available_translations();

			$options   = array();
			$options[] = array(
				'value'    => 'en_US',
				'label'    => 'English (United States)',
				'selected' => 'en_US' === $selected_lang ? true : false,
			);
			foreach ( $languages as $locale ) {

				if ( isset( $translations[ $locale ] ) ) {
					$translation = $translations[ $locale ];
					$options[]   = array(
						'value'    => $translation['language'],
						'label'    => $translation['native_name'],
						'selected' => $translation['language'] === $selected_lang ? true : false,
					);

				}
			}

			if ( 'custom_legal' !== $page ) {
				$data[] = array(
					'name'    => 'lp-lang',
					'label'   => __( 'Select Language', 'wplegalpages' ),
					'type'    => 'select',
					'options' => $options,
				);
			}

			$lp_settings = $lp->get_setting_fields_by_page( $page );
			if ( 'custom_legal' === $page ) {
				foreach ( $lp_settings as $key => $setting ) {
					$field  = array(
						'name'      => $key,
						'label'     => $setting['title'],
						'value'     => $setting['value'],
						'type'      => 'text',
						'required'  => $setting['required'],
						'shortcode' => $setting['shortcode'],
					);
					$data[] = $field;

				}
			} else {
				foreach ( $lp_settings as $key => $setting ) {
					$field  = array(
						'name'     => $key,
						'label'    => $setting['title'],
						'value'    => $setting['value'],
						'type'      => $setting['type'] ?? 'text',
						'pattern'   => $setting['pattern'] ?? '.*', // Accepts any input
						'error_msg' => $setting['error_msg'] ?? 'Invalid input',
						'required' => $setting['required'],
					);
					if ( isset( $setting['options'] ) ) {
						$field['options'] = $setting['options'];
					}
					$data[] = $field;
				}
			}

			return $data;
		}

		/**
		 * Returns wizard page sections.
		 *
		 * @param string $page Page.
		 * @return array
		 */
		public function wplegalpages_get_page_sections( $page ) {
			error_log("DODODO getting page sections.");
			require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-page.php';
			$lp          = new WP_Legal_Pages_Wizard_Page();   
			$lp_sections = (array) $lp->get_section_fields_by_page( $page );

			$lp_sections = $this->normalize_settings( $lp_sections );

			foreach ( $lp_sections as $key => $lp_section ) {
				if ( 'terms_of_use' === $page ) {
					if ( empty( $lp_section->fields ) ) {
						$lp_section->fields = $this->wplegalpages_get_remote_data( 'get_clause_settings?clause=' . $key );
					}
				}
				if ( is_array( $lp_section ) ) {
    			    $lp_section['type'] = 'heading';
    			} else {
    			    $lp_section->type = 'heading';
    			}
				$lp_sections->$key = $lp_section;
			}
			if ( 'terms_of_use' === $page ) {
				$pid = get_option( 'wplegal_terms_of_use_page' );
				update_post_meta( $pid, 'legal_page_clauses', $lp_sections );
			}

			$lp_section_fields = array();
			foreach ( $lp_sections as $key => $section ) {
				if ( ! empty( $section->fields ) ) {
					$fields         = $section->fields;
					$section_fields = array();
					foreach ( $fields as $section_key => $field ) {
						$section_fields[ $section_key ] = $field;
					}
					$section->fields = $fields;
				}
				$lp_section_fields[ $key ] = $section;
			}

			error_log("DODODO for GDPR Privacy Policy section fields are - \n" . print_r($lp_section_fields, true));

			return $lp_section_fields;
		}

		/**
		 * Returns wizard page preview.
		 *
		 * @param string $page Page.
		 * @return string
		 */
		public function wplegalpages_get_page_preview( $page ) {
			require_once plugin_dir_path( __DIR__ ) . 'admin/wizard/class-wp-legal-pages-wizard-page.php';
			$lp            = new WP_Legal_Pages_Wizard_Page();
			$lp_general    = get_option( 'lp_general' );
			$selected_lang = 'en_US';
			if ( $lp_general && isset( $lp_general['language'] ) ) {
				$selected_lang = $lp_general['language'];
			}
			$preview_text = $lp->get_preview_by_page( $page, $selected_lang );
			return $preview_text;
		}

		/**
		 * Save page preview.
		 */
		public function wplegalpages_page_preview_save() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}
			$result = array(
				'success' => false,
				'url'     => '',
			);
			if ( isset( $_POST['action'] ) ) {
				$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
				if ( wp_verify_nonce( $nonce, 'admin-ajax-nonce' ) ) {
					$page = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : 'privacy_policy';
					switch ( $page ) {
						case 'privacy_policy':
							$pid = get_option( 'wplegal_privacy_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'terms_of_use':
							$pid = get_option( 'wplegal_terms_of_use_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'impressum':
							$pid = get_option( 'wplegal_impressum_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'terms_of_use_free':
							$pid = get_option( 'wplegal_terms_of_use_free_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'fb_policy':
							$pid = get_option( 'wplegal_fb_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'affiliate_agreement':
							$pid = get_option( 'wplegal_affiliate_agreement_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'affiliate_disclosure':
							$pid = get_option( 'wplegal_affiliate_disclosure_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'amazon_affiliate_disclosure':
							$pid = get_option( 'wplegal_amazon_affiliate_disclosure_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'testimonials_disclosure':
							$pid = get_option( 'wplegal_testimonials_disclosure_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'advertising_disclosure':
							$pid = get_option( 'wplegal_advertising_disclosure_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'confidentiality_disclosure':
							$pid = get_option( 'wplegal_confidentiality_disclosure_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'cvd_policy':
							$pid = get_option( 'wplegal_cvd_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'doc_policy':
							$pid = get_option( 'wplegal_doc_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'general_disclaimer':
							$pid = get_option( 'wplegal_general_disclaimer_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'medical_disclaimer':
							$pid = get_option( 'wplegal_medical_disclaimer_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'antispam':
							$pid = get_option( 'wplegal_antispam_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'ftc_statement':
							$pid = get_option( 'wplegal_ftc_statement_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'double_dart':
							$pid = get_option( 'wplegal_double_dart_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'about_us':
							$pid = get_option( 'wplegal_about_us_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'cpra':
							$pid = get_option( 'wplegal_cpra_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'end_user_license':
							$pid = get_option( 'wplegal_end_user_license_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'digital_goods_refund_policy':
							$pid = get_option( 'wplegal_digital_goods_refund_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'earnings_disclaimer':
							$pid = get_option( 'wplegal_earnings_disclaimer_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'newsletters':
							$pid = get_option( 'wplegal_newsletters_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'standard_privacy_policy':
							$pid = get_option( 'wplegal_standard_privacy_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'ccpa_free':
							$pid = get_option( 'wplegal_ccpa_free_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'dmca':
							$pid = get_option( 'wplegal_dmca_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'california_privacy_policy':
							$pid = get_option( 'wplegal_california_privacy_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'coppa':
							$pid = get_option( 'wplegal_coppa_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'terms_forced':
							$pid = get_option( 'wplegal_terms_forced_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'gdpr_cookie_policy':
							$pid = get_option( 'wplegal_gdpr_cookie_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'gdpr_privacy_policy':
							$pid = get_option( 'wplegal_gdpr_privacy_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'cookies_policy':
							$pid = get_option( 'wplegal_cookies_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'blog_comments_policy':
							$pid = get_option( 'wplegal_blog_comments_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'external_link_policy':
							$pid = get_option( 'wplegal_external_link_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'linking_policy':
							$pid = get_option( 'wplegal_linking_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'returns_refunds_policy':
							$pid = get_option( 'wplegal_returns_refunds_policy_page' );
							$url = get_edit_post_link( $pid );
							break;
						case 'custom_legal':
							$pid = get_option( 'wplegal_custom_legal_page' );
							$url = get_edit_post_link( $pid );
							delete_option( 'wplegal_custom_legal_page' );
							break;
					}
					$args    = array(
						'template' => $page,
					);
					$this->app_wplp_track_lp_downloaded( 'LP Template Downloaded from plugin', $args );
					$url               = str_replace( '&amp;', '&', $url );
					$result['success'] = true;
					$result['url']     = $url;
				}
			}
			return wp_send_json( $result );
		}

		/**
		 * Fetch data from remote.
		 *
		 * @param string $data Data to be fetched.
		 * @return array|mixed
		 */
		public function wplegalpages_get_remote_data( $data = '' ) {
			$content         = array();
			$response        = wp_remote_get( WPLEGAL_API_URL . $data );
			$response_status = wp_remote_retrieve_response_code( $response );
			if ( 200 === $response_status ) {
				$content = json_decode( wp_remote_retrieve_body( $response ) );
			}
			return $content;
		}

		/**
		 * Return post id for the policy page.
		 *
		 * @param string $page Page.
		 * @return mixed|void
		 */
		public function wplegalpages_get_pid_by_page( $page ) {
			switch ( $page ) {
				case 'terms_of_use':
					$pid = get_option( 'wplegal_terms_of_use_page' );
					break;
				case 'california_privacy_policy':
					$pid = get_option( 'wplegal_california_privacy_policy_page' );
					break;
				case 'privacy_policy':
					$pid = get_option( 'wplegal_privacy_policy_page' );
					break;
				case 'returns_refunds_policy':
					$pid = get_option( 'wplegal_returns_refunds_policy_page' );
					break;
				case 'impressum':
					$pid = get_option( 'wplegal_impressum_page' );
					break;
				case 'custom_legal':
					$pid = get_option( 'wplegal_custom_legal_page' );
					break;
				case 'terms_of_use_free':
					$pid = get_option( 'wplegal_terms_of_use_free_page' );
					break;
				case 'fb_policy':
					$pid = get_option( 'wplegal_fb_policy_page' );
					break;
				case 'affiliate_agreement':
					$pid = get_option( 'wplegal_affiliate_agreement_page' );
					break;
				case 'affiliate_disclosure':
					$pid = get_option( 'wplegal_affiliate_disclosure_page' );
					break;
				case 'amazon_affiliate_disclosure':
					$pid = get_option( 'wplegal_amazon_affiliate_disclosure_page' );
					break;
				case 'testimonials_disclosure':
					$pid = get_option( 'wplegal_testimonials_disclosure_page' );
					break;
				case 'advertising_disclosure':
					$pid = get_option( 'wplegal_advertising_disclosure_page' );
					break;
				case 'antispam':
					$pid = get_option( 'wplegal_antispam_page' );
					break;
				case 'ftc_statement':
					$pid = get_option( 'wplegal_ftc_statement_page' );
					break;
				case 'double_dart':
					$pid = get_option( 'wplegal_double_dart_page' );
					break;
				case 'about_us':
					$pid = get_option( 'wplegal_about_us_page' );
					break;
				case 'cpra':
					$pid = get_option( 'wplegal_cpra_page' );
					break;
				case 'end_user_license':
					$pid = get_option( 'wplegal_end_user_license_page' );
					break;
				case 'digital_goods_refund_policy':
					$pid = get_option( 'wplegal_digital_goods_refund_policy_page' );
					break;
				case 'confidentiality_disclosure':
					$pid = get_option( 'wplegal_confidentiality_disclosure_page' );
					break;
				case 'general_disclaimer':
					$pid = get_option( 'wplegal_general_disclaimer_page' );
					break;
				case 'earnings_disclaimer':
					$pid = get_option( 'wplegal_earnings_disclaimer_page' );
					break;
				case 'medical_disclaimer':
					$pid = get_option( 'wplegal_medical_disclaimer_page' );
					break;
				case 'newsletters':
					$pid = get_option( 'wplegal_newsletters_page' );
					break;
				case 'standard_privacy_policy':
					$pid = get_option( 'wplegal_standard_privacy_policy_page' );
					break;
				case 'ccpa_free':
					$pid = get_option( 'wplegal_ccpa_free_page' );
					break;
				case 'coppa':
					$pid = get_option( 'wplegal_coppa_policy_page' );
					break;
				case 'terms_forced':
					$pid = get_option( 'wplegal_terms_forced_policy_page' );
					break;
				case 'gdpr_cookie_policy':
					$pid = get_option( 'wplegal_gdpr_cookie_policy_page' );
					break;
				case 'gdpr_privacy_policy':
					$pid = get_option( 'wplegal_gdpr_privacy_policy_page' );
					break;
				case 'cookies_policy':
					$pid = get_option( 'wplegal_cookies_policy_page' );
					break;
				case 'blog_comments_policy':
					$pid = get_option( 'wplegal_blog_comments_policy_page' );
					break;
				case 'linking_policy':
					$pid = get_option( 'wplegal_linking_policy_page' );
					break;
				case 'external_link_policy':
					$pid = get_option( 'wplegal_external_link_policy_page' );
					break;
				case 'dmca':
					$pid = get_option( 'wplegal_dmca_page' );
					break;
				case 'cvd_policy':
					$pid = get_option( 'wplegal_cvd_page' );
					break;
				case 'doc_policy':
					$pid = get_option( 'wplegal_doc_page' );
					break;
			}
			return $pid;
		}

		/**
		 * Adds gdpr scanned services to remote data from api.
		 *
		 * @param  object $lp_sections data.
		 * @return object
		 */
		public static function wplegalpages_add_gdpr_options_to_remote_data( $lp_sections ) {

			if ( ! file_exists( WP_PLUGIN_DIR . '/gdpr-cookie-consent' ) ) {

				$gdpr_services = array(
					'id'          => 'gdpr_third_party_services',
					'title'       => '<strong>To scan website for third-party services, install and activate plugin <a href="https://wordpress.org/plugins/gdpr-cookie-consent/" target="_blank">GDPR Cookie Consent</a>.</strong>',
					'description' => '',
					'type'        => 'section',
					'position'    => 1,
					'parent'      => 'allow_third_party_yes',
					'collapsible' => '',
					'sub_fields'  => '',

				);

				$lp_sections = self::wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services );
				return $lp_sections;

			}

			if ( ! is_plugin_active( 'gdpr-cookie-consent/gdpr-cookie-consent.php' ) ) {

				$gdpr_services = array(
					'id'          => 'gdpr_third_party_services',
					'title'       => '<strong><a href="' . admin_url() . 'plugins.php" target="_blank">Activate</a> plugin GDPR Cookie Consent, to scan for third-party services on your website.</strong>',
					'description' => '',
					'type'        => 'section',
					'position'    => 1,
					'parent'      => 'allow_third_party_yes',
					'collapsible' => '',
					'sub_fields'  => '',

				);

				$lp_sections = self::wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services );
				return $lp_sections;
			}

			global $wpdb;
			$scan_table = $wpdb->prefix . 'wpl_cookie_scan';
			$sql        = "SELECT * FROM `$scan_table` ORDER BY id_wpl_cookie_scan DESC LIMIT 1";
			$last_scan  = $wpdb->get_row( $sql, ARRAY_A ); //phpcs:ignore

			if ( $last_scan ) {
				$last_scan = gmdate( 'F j, Y g:i a T', $last_scan['created_at'] );

				$gdpr_services = array();
				$cookies_table = $wpdb->prefix . 'wpl_cookie_scan_cookies';

				$args = array(
					'post_type'   => 'gdprpolicies',
					'post_status' => 'publish',
				);

				$gdpr_services = new WP_Query( $args );
				if ( $gdpr_services->have_posts() ) {
						$gdpr_services_fields  = array();
						$gdpr_service_position = 1;
					while ( $gdpr_services->have_posts() ) {
						$gdpr_services->the_post();

						$service_name          = str_replace( ' ', '_', get_the_title() );
						$service_name_prefixed = get_the_ID() . 'gdpr_scanned_' . $service_name;
						$gdpr_sub_fields       = self::wplegalpages_get_to_path( $lp_sections, array( 'general_information', 'fields', 'allow_third_party', 'sub_fields', 'allow_third_party_yes', 'sub_fields', 'gdpr_third_party_services', 'sub_fields' ) );

						if ( ! isset( $gdpr_sub_fields->$service_name_prefixed ) ) {

								$gdpr_services_fields[ $service_name_prefixed ] = (object) array(
									'id'          => $service_name_prefixed,
									'title'       => get_the_title(),
									'description' => '',
									'type'        => 'checkbox',
									'position'    => $gdpr_service_position,
									'name'        => $service_name_prefixed,
									'value'       => 1,
									'checked'     => true,
									'sub_fields'  => '',
								);
						} else {
							$gdpr_services_fields[ $service_name_prefixed ] = (object) array(
								'id'          => $service_name_prefixed,
								'title'       => get_the_title(),
								'description' => '',
								'type'        => 'checkbox',
								'position'    => $gdpr_service_position,
								'name'        => $service_name_prefixed,
								'value'       => 1,
								'checked'     => $gdpr_sub_fields->$service_name_prefixed->checked,
								'sub_fields'  => '',
							);
						}

								++$gdpr_service_position;

					}
					wp_reset_postdata();

					$gdpr_services = array(
						'id'          => 'gdpr_third_party_services',
						'title'       => '<strong>Last scan:</strong> ' . $last_scan . '<br>Third-party services detected:',
						'description' => '',
						'type'        => 'section',
						'position'    => 1,
						'parent'      => 'allow_third_party_yes',
						'collapsible' => '',
						'sub_fields'  => (object) $gdpr_services_fields,

					);

							$lp_sections = self::wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services );
							return $lp_sections;

				} else {
					$gdpr_services = array(
						'id'          => 'gdpr_third_party_services',
						'title'       => '<strong>Last scan:</strong> ' . $last_scan . '<br>No third-party services detected.',
						'description' => '',
						'type'        => 'section',
						'position'    => 1,
						'parent'      => 'allow_third_party_yes',
						'collapsible' => '',
						'sub_fields'  => '',

					);
					$lp_sections = self::wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services );
					return $lp_sections;

				}
			} else {

				$gdpr_services = array(
					'id'          => 'gdpr_third_party_services',
					'title'       => '<strong><a href="' . admin_url() . 'admin.php?page=gdpr-cookie-consent#cookie_settings#cookie_list" target="_blank">Scan now</a> to automatically detect third-party services on your website.</strong>',
					'description' => '',
					'type'        => 'section',
					'position'    => 1,
					'parent'      => 'allow_third_party_yes',
					'collapsible' => '',
					'sub_fields'  => '',

				);
				$lp_sections = self::wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services );
				return $lp_sections;

			}
		}

		/**
		 * Set order of allowed third party services.
		 *
		 * @param  object $lp_sections data.
		 * @param  object $gdpr_services data.
		 * @return object
		 */
		public static function wplegalpages_set_gdpr_options_order( $lp_sections, $gdpr_services ) {
		    $lp_sections = (array) $lp_sections;

		    if ( !isset($lp_sections['general_information']) || !is_object($lp_sections['general_information']) ) {
		        return $lp_sections;
		    }
		
		    if ( !isset($lp_sections['general_information']->fields) ) {
				$lp_sections['general_information']->fields = (object) [];
			} elseif ( is_array($lp_sections['general_information']->fields) ) {
				$lp_sections['general_information']->fields = (object) $lp_sections['general_information']->fields;
			}
		
		    $stored_third_party_services = self::wplegalpages_get_to_path( $lp_sections, array( 'general_information', 'fields', 'allow_third_party', 'sub_fields', 'allow_third_party_yes', 'sub_fields', 'third_party_services' ) );
		
		    $allowed_third_party_yes_sub_fields = (object) array();
		    $allowed_third_party_yes_sub_fields->gdpr_third_party_services = (object) $gdpr_services;
		    $allowed_third_party_yes_sub_fields->third_party_services = $stored_third_party_services;
		
		    if (is_object($allowed_third_party_yes_sub_fields->third_party_services)) {
		        $allowed_third_party_yes_sub_fields->third_party_services->position = 2;
		    }

		    if ( isset($lp_sections['general_information']->fields->allow_third_party->sub_fields->allow_third_party_yes) ) {
		        $lp_sections['general_information']->fields->allow_third_party->sub_fields->allow_third_party_yes->sub_fields = $allowed_third_party_yes_sub_fields;
		    }
		
		    return $lp_sections;
		}

		/**
		 * Adds description to selected gdpr scanned policies and send as options to api.
		 *
		 * @param  object $options options to be sent to api.
		 * @return object
		 */
		public static function wplegalpages_add_gdpr_policy_description( $options ) {
			foreach ( $options as $key => $value ) {

				if ( strpos( $key, 'gdpr_scanned_' ) !== false ) {

					$service_id   = substr( $key, 0, strpos( $key, 'gdpr_scanned_' ) );
					$purpose      = get_post_field( 'post_content', $service_id );
					$links        = get_post_meta( $service_id, '_gdpr_policies_links_editor', true );
					$links        = explode( "\n", $links );
					$privacy_link = '';
					$opt_out_link = '';
					foreach ( $links as $link ) {

						if ( $link ) {
							$dom = new DomDocument();
							$dom->loadHTML( $link );
							$output = array();
							foreach ( $dom->getElementsByTagName( 'a' ) as $item ) {

								if ( strpos( $link, 'privacy' ) !== false ) {
									if ( ! $privacy_link ) {
										$privacy_link = $item->getAttribute( 'href' );
									}
								}
								if ( strpos( $link, 'Opt Out' ) !== false ) {
									if ( ! $opt_out_link ) {
										$opt_out_link = $item->getAttribute( 'href' );
									}
								}
							}
						}
					}

					$service_description  = $purpose . '<br>';
					$service_description .= $privacy_link ? '<a href=' . $privacy_link . ' target="_blank">Privacy Policy</a>' : '';
					$service_description .= $privacy_link && $opt_out_link ? ' - ' : '';
					$service_description .= $opt_out_link ? '<a href=' . $opt_out_link . ' target="_blank">Opt Out</a>' : '';
					$options[ 'gs_' . str_replace( $service_id . 'gdpr_scanned_', '', $key ) . '_description' ] = $service_description;

				}
			}
			return $options;
		}

		/**
		 * Delete entry from options when policy page is moved to trash
		 *
		 * @param int $post_id Post ID.
		 */
		public function wplegalpages_pro_trash_post( $post_id ) {
			$legal_page_type = get_post_meta( $post_id, 'legal_page_type', true );
			if ( $legal_page_type && ! empty( $legal_page_type ) ) {
				switch ( $legal_page_type ) {
					case 'terms_of_use':
						delete_option( 'wplegal_terms_of_use_page' );
						break;
					case 'california_privacy_policy':
						delete_option( 'wplegal_california_privacy_policy_page' );
						break;
					case 'privacy_policy':
						delete_option( 'wplegal_privacy_policy_page' );
						break;
					case 'returns_refunds_policy':
						delete_option( 'wplegal_returns_refunds_policy_page' );
						break;
					case 'impressum':
						delete_option( 'wplegal_impressum_page' );
						break;
					case 'standard_privacy_policy':
						delete_option( 'wplegal_standard_privacy_policy_page' );
						break;
					case 'terms_of_use_free':
						delete_option( 'wplegal_terms_of_use_free_page' );
						break;
					case 'dmca':
						delete_option( 'wplegal_dmca_page' );
						break;
					case 'ccpa_free':
						delete_option( 'wplegal_ccpa_free_page' );
						break;
					case 'coppa':
						delete_option( 'wplegal_coppa_policy_page' );
						break;
					case 'terms_forced':
						delete_option( 'wplegal_terms_forced_policy_page' );
						break;
					case 'gdpr_cookie_policy':
						delete_option( 'wplegal_gdpr_cookie_policy_page' );
						break;
					case 'gdpr_privacy_policy':
						delete_option( 'wplegal_gdpr_privacy_policy_page' );
						break;
					case 'cookies_policy':
						delete_option( 'wplegal_cookies_policy_page' );
						break;
					case 'blog_comments_policy':
						delete_option( 'wplegal_blog_comments_policy_page' );
						break;
					case 'linking_policy':
						delete_option( 'wplegal_linking_policy_page' );
						break;
					case 'external_link_policy':
						delete_option( 'wplegal_external_link_policy_page' );
						break;
					case 'fb_policy':
						delete_option( 'wplegal_fb_policy_page' );
						break;
					case 'affiliate_disclosure':
						delete_option( 'wplegal_affiliate_disclosure_page' );
						break;
					case 'amazon_affiliate_disclosure':
						delete_option( 'wplegal_amazon_affiliate_disclosure_page' );
						break;
					case 'testimonials_disclosure':
						delete_option( 'wplegal_testimonials_disclosure_page' );
						break;
					case 'advertising_disclosure':
						delete_option( 'wplegal_advertising_disclosure_page' );
						break;
					case 'confidentiality_disclosure':
						delete_option( 'wplegal_confidentiality_disclosure_page' );
						break;
					case 'general_disclaimer':
						delete_option( 'wplegal_general_disclaimer_page' );
						break;
					case 'earnings_disclaimer':
						delete_option( 'wplegal_earnings_disclaimer_page' );
						break;
					case 'medical_disclaimer':
						delete_option( 'wplegal_medical_disclaimer_page' );
						break;
					case 'newsletters':
						delete_option( 'wplegal_newsletters_page' );
						break;
					case 'affiliate_agreement':
						delete_option( 'wplegal_affiliate_agreement_page' );
						break;
					case 'antispam':
						delete_option( 'wplegal_antispam_page' );
						break;
					case 'ftc_statement':
						delete_option( 'wplegal_ftc_statement_page' );
						break;
					case 'double_dart':
						delete_option( 'wplegal_double_dart_page' );
						break;
					case 'about_us':
						delete_option( 'wplegal_about_us_page' );
						break;
					case 'cpra':
						delete_option( 'wplegal_cpra_page' );
						break;
					case 'end_user_license':
						delete_option( 'wplegal_end_user_license_page' );
						break;
					case 'digital_goods_refund_policy':
						delete_option( 'wplegal_digital_goods_refund_policy_page' );
						break;
					case 'custom_legal':
						if ( intval( get_option( 'wplegal_custom_legal_page' ) ) === intval( $post_id ) ) {
							delete_option( 'wplegal_custom_legal_page' );
						}
						break;
					case 'cvd_policy':
						delete_option( 'wplegal_cvd_page' );
						break;
					case 'doc_policy':
						delete_option( 'wplegal_doc_page' );
						break;
				}
				echo '<script>window.location.replace("' . esc_js( esc_url( admin_url( 'admin.php?page=legal-pages#all_legal_pages' ) ) ) . '");</script>';
			}
		}

		/**
		 * Get to the path of required directory from the stored or remote data.
		 *
		 * @param  object $directory data.
		 * @param  array  $path values of sub directories.
		 * @return object
		 */
		public static function wplegalpages_get_to_path( $directory, $path ) {
			$current_dir = $directory;
			foreach ( $path as $path ) {

				if ( is_array( $current_dir ) ) {
					if ( isset( $current_dir[ $path ] ) ) {
						$current_dir = $current_dir[ $path ];
					} else {
						return false;
					}
				} elseif ( is_object( $current_dir ) ) {
					if ( isset( $current_dir->$path ) ) {
						$current_dir = $current_dir->$path;

					} else {
						return false;
					}
				}
			}

			return $current_dir;
		}

		/**
		 * Create Popup Delete Process.
		 *
		 * @since 2.3.5
		 */
		public function create_popup_delete_process() {
			global $wpdb;

			if ( class_exists( 'WP_Legal_Pages' ) ) {
				$lp_obj = new WP_Legal_Pages();
			}

			if ( isset( $_REQUEST['mode'] ) && 'deletepopup' === $_REQUEST['mode'] && current_user_can( 'manage_options' ) ) {
				if ( isset( $_REQUEST['nonce'] ) ) {
					$nonce = sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) );
					
					// Verify the nonce and stop execution if it is invalid.
					if ( ! wp_verify_nonce( $nonce, 'lp-submit-create-popups' ) ) {
						wp_die( esc_html__( 'Security check failed. Please try again.', 'wplegalpages' ) );
					}
				} else {
					wp_die( esc_html__( 'Missing nonce. Please try again.', 'wplegalpages' ) );
				}

				$lpid = isset( $_REQUEST['lpid'] ) ? intval( sanitize_text_field( wp_unslash( $_REQUEST['lpid'] ) ) ) : 0;

				// Proceed only if a valid ID is provided.
				if ( $lpid > 0 ) {
					$wpdb->delete( $lp_obj->popuptable, array( 'id' => $lpid ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}

				wp_redirect( admin_url( 'admin.php?page=legal-pages#create_popup' ) );
				exit; // Always exit after a redirect.
			}
		}


		/**
		 * Create Popup Edit Process.
		 *
		 * @since 2.3.5
		 */
		public function create_popup_edit_process() {

				global $wpdb;

			if ( class_exists( 'WP_Legal_Pages' ) ) {

				$lp_obj = new WP_Legal_Pages();
			}

			if ( isset( $_GET['page'] ) && ( $_GET['page'] == 'legal-pages' ) ) {
				$flag = false;

				if ( isset( $_REQUEST['mode'] ) && 'edit' === $_REQUEST['mode'] && isset( $_REQUEST['lpid'] ) ) {
					if ( ! current_user_can( 'manage_options' ) ) {
						wp_die( esc_html__( 'You do not have permission to perform this action.', 'wplegalpages' ), 403 );
					}

					if ( isset( $_REQUEST['nonce'] ) ) {
						$nonce = sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) );
						if ( ! wp_verify_nonce( $nonce, 'lp-submit-create-popups' ) ) {
							wp_die( esc_html__( 'Security check failed. Please try again.', 'wplegalpages' ) );
						}
					} else {
						wp_die( esc_html__( 'Missing nonce. Please try again.', 'wplegalpages' ) );
					}
					$lpid = isset( $_REQUEST['lpid'] ) ? absint( sanitize_text_field( wp_unslash( $_REQUEST['lpid'] ) ) ) : 0;

					
					$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * from ' . $lp_obj->popuptable . ' where id=%d', $lpid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

					if ( $row ) {

						// The option key
						$option_key = 'wplegalpalges_create_popup';

						$serialized_object = serialize( $row );
						// The new option value
						$option_value = $serialized_object;

						// Check if the option key already exists
						$existing_value = get_option( $option_key );

						if ( false === $existing_value ) {
							// Option key doesn't exist, so add it
							add_option( $option_key, $option_value );
						} else {
							// Option key exists, so update its value
							update_option( $option_key, $option_value );
						}

						// flag key

						$option_key_flag = 'wplegalpalges_flag_key';
						$flag            = true;
						// Check if the option key already exists
						$existing_value_flag = get_option( $option_key_flag );

						if ( false === $existing_value_flag ) {
							// Option key doesn't exist, so add it
							add_option( $option_key_flag, $flag );
						} else {

							// Option key exists, so update its value
							update_option( $option_key_flag, $flag );
						}
					}

					wp_redirect( admin_url( 'admin.php?page=legal-pages#create_popup' ) );
					exit;

				}
			}
		}

		/**
		 * Displays admin notices related to WPLegalPages plugin.
		 *
		 * This function is responsible for displaying admin notices based on the
		 * connection status of the user to the WPLegalPages plugin.
		 *
		 * @since 3.0.0
		 */
		public function wplegal_api_admin_notices() {

			require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

			// Instantiate a new object of the wplegal_Cookie_Consent_Settings class.
			$this->settings = new WP_Legal_Pages_Settings();

			// Call the is_connected() method from the instantiated object to check if the user is connected.
			$is_user_connected = $this->settings->is_connected();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		
		// GDPR Plugin Installation code
		public function wplp_gdpr_install_plugin_ajax_handler() {

			if ( ! current_user_can( 'install_plugins' ) ) {
    		    wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'wp-legal-pages' ) ) );
    		    wp_die();
    		}

			// Check nonce for security
			check_ajax_referer( 'wp-legal-pages', '_ajax_nonce' );
		
		
			// Load necessary WordPress plugin installer classes
			if ( ! class_exists( 'Plugin_Upgrader' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			}
			if ( ! function_exists( 'plugins_api' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			}
		
			$plugin_slug = isset( $_POST['plugin_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin_slug'] ) ) : '';
		
			// Get plugin information
			$api = plugins_api(
				'plugin_information',
				array(
					'slug'   => $plugin_slug,
					'fields' => array(
						'sections' => false,
					),
				)
			);
		
			if ( is_wp_error( $api ) ) {
				wp_send_json_error( array( 'message' => $api->get_error_message() ) );
			}
		
			// Install the plugin
			$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
			$result   = $upgrader->install( $api->download_link );
		
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}
		
			// Activate the plugin
			$activate = activate_plugin( $plugin_slug . '/' . $plugin_slug . '.php' );
			if ( is_wp_error( $activate ) ) {
				wp_send_json_error( array( 'message' => $activate->get_error_message() ) );
			}
		
			// Success response
			wp_send_json_success( array( 'message' => __( 'Plugin installed and activated successfully.', 'wplegalpages' ) ) );
		}



	public function wplegalpages_support_request_handler() {
		// Verify nonce for security
		if (! isset( $_POST['wplegalpages_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wplegalpages_nonce'] ) ), 'wplegalpages_support_request_nonce' )) {
			wp_send_json_error(['message' => 'Security check failed.']);
		}

		// Sanitize and validate input
		$name = isset( $_POST['name'] ) ? sanitize_text_field(wp_unslash( $_POST['name'] )) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email(wp_unslash( $_POST['email'] )) : '';
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field(wp_unslash( $_POST['message'] )) : '';

		// Support email details
		$to = "hello@wpeka.com"; // Replace with your support email
		$subject = "Support Request from $name";
		$body = "Name: $name\nEmail: $email\n\nMessage:\n$message";
		$headers = ['Reply-To: ' . $email];

		// Send the email and respond with JSON
		if (wp_mail($to, $subject, $body, $headers)) {
			wp_send_json_success(['message' => 'Your message has been sent successfully.']);
		} else {
			wp_send_json_error(['message' => 'There was an error sending your message. Please try again later.']);
		}
	}

	function lp_update_popup_table() {
	    global $wpdb;

		if ( class_exists( 'WP_Legal_Pages' ) ) {
			$lp_obj = new WP_Legal_Pages();
		}

	    $installed_version = get_option('lp_db_version');
	    $current_version   = '1.1';  //Update as per the new version of popup table structure

	    if ($installed_version === $current_version) {
	        return;
	    }

	    $table = $lp_obj->popuptable;

	    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
	        return;
	    }

	    $column = $wpdb->get_results(
	        $wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'popup_template')
	    );

	    if (empty($column)) {
	        $wpdb->query(
	            $wpdb->prepare(
	                "ALTER TABLE %i ADD COLUMN popup_template VARCHAR(191) NOT NULL DEFAULT ''",
	                $table
	            )
	        );
	    }

	    update_option('lp_db_version', $current_version);
	}

	public function wplp_admin_new_clause_addition_notice(){
		$screen = get_current_screen();
		// Show notice only on Plugins page
		if ($screen->id !== 'plugins') {
			return;
		}
	
		// Check if dismissed
		if (get_option('wplp_template_notice_dismissed')) {
			return;
		}
		// Dismiss Notice via URL
		if ( isset( $_GET['wplp_template_dismiss_notice'], $_GET['_wplp_nonce'] )
			&& current_user_can( 'manage_options' )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wplp_nonce'] ) ), 'wplp_template_dismiss_notice' ) ) {
			update_option('wplp_template_notice_dismissed', true);
			return;
		}
		?>
	
		<div class="notice notice-success">
			<div style="display: flex; justify-content: space-between; align-items: center;padding: 5px;">
			<div style="max-width: 80%;">
				<p style="margin: 0;">
					<strong><?php esc_html_e('WPLP Legal Pages: ','wplegalpages'); ?></strong>
					<?php esc_html_e('We\'ve recently updated our DMCA, Professional Privacy Policy, COPPA, General Disclaimer, Earnings Disclaimer, Terms and Conditions Pro, and Cookies Policy templates. These updates include additional clauses related to AI-generated media usage to help you stay compliant with evolving standards. Kindly update your policies to stay compliant.', 'wplegalpages'); ?>
				</p>
			</div>
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'wplp_template_dismiss_notice', '1' ), 'wplp_template_dismiss_notice', '_wplp_nonce' ) ); ?>" class="button"><?php esc_html_e('Dismiss','wplegalpages'); ?></a>
			</div>
		</div>

		<?php
	}

		/**
		 * Fetches the Age Verification popup markup from the WP Legal Pages API.
		 *
		 * Constructs the API request URL by switching to v1 of the endpoint and appending 
		 * necessary query arguments based on site options such as minimum age, button texts, 
		 * and redirect URL. Sends a GET request to retrieve the popup markup.
		 *
		 * @return array|null The decoded JSON response containing the markup, or null on failure.
		 */
		public function wplegalpages_fetch_age_verification_popup_markup() {
			
			$api_url = WPLEGAL_API_URL;

			$updated_api_url = str_replace('/v2/', '/v1/', $api_url);

			$url = $updated_api_url . 'get_age_verification_popup_markup';

			$lp_show_improved_ui = true;
			$lp_pro_installed    = get_option( '_lp_pro_installed' );
			if ( $lp_pro_installed && get_option( 'wplegalpages_pro_version' ) && version_compare( get_option( 'wplegalpages_pro_version' ), '8.4.0' ) < 0 ) {
				$lp_show_improved_ui = false;
			}
			$minimum_age       = get_option( '_lp_minimum_age' );
			$yes_button_text   = get_option( 'lp_eu_button_text' );
			$no_button_text    = get_option( 'lp_eu_button_text_no' );
			$redirect_url_text = get_option( '_lp_redirect_url' );

			$args = array(
				'source'              => 'wplegalpages',
				'lp_show_improved_ui' => $lp_show_improved_ui,
				'minimum_age'         => $minimum_age,
				'yes_button_text'     => $yes_button_text,
				'no_button_text'      => $no_button_text,
				'redirect_url_text'   => $redirect_url_text,
			);

			$request_url = add_query_arg( $args, $url );

			$response = wp_remote_get( $request_url, array( 'timeout' => 10 ) );

			$status_code = wp_remote_retrieve_response_code( $response );

			if ( 200 !== (int) $status_code ) {
				return;
			}

			$raw_body = wp_remote_retrieve_body( $response );
			$body     = json_decode( $raw_body, true );

			return $body;
		}

		/**
		 * Handles AJAX request when the upgrade to Pro popup is clicked.
		 *
		 * Sends event data to server and returns a JSON success response.
		 */
		public function wplegalpages_upgrade_to_pro_popup_clicked() {
			check_ajax_referer( 'admin-ajax-nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( null, 403 );
			}

			$response = $this->wplegalpages_send_shared_usage_data( 'LP Upgrade Popup' );
			if ( $response ) {
				wp_send_json_success(
					array(
						'message' => 'Data Sent Successfully',
					)
				);
			} else {
				wp_send_json_success(
					array(
						'message' => 'Failed to Send Data',
					)
				);
			}
		}

		/**
		 * Determines the operating system of the user based on the HTTP User-Agent string.
		 *
		 * @return string The detected operating system name or 'Unknown OS' if not identified.
		 */
		public function wplegalpages_get_user_os() {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__HTTP_USER_AGENT__ -- Called only during AJAX/admin, not page-cached.
		
			if ( stripos( $user_agent, 'Windows' ) !== false ) return 'Windows';
			if ( stripos( $user_agent, 'Mac' ) !== false ) return 'Mac OS';
			if ( stripos( $user_agent, 'Linux' ) !== false ) return 'Linux';
			if ( stripos( $user_agent, 'Android' ) !== false ) return 'Android';
			if ( stripos( $user_agent, 'iPhone' ) !== false || stripos( $user_agent, 'iPad' ) !== false ) return 'iOS';
		
			return 'Unknown OS';
		}

		/**
		 * Determines the type of device based on the user agent.
		 *
		 * This function inspects the `HTTP_USER_AGENT` server variable to identify whether 
		 * the device is a mobile, tablet, or desktop.
		 *
		 * @return string Returns 'Mobile' if a mobile device is detected, 'Tablet' if a tablet is detected, 
		 *               and 'Desktop' otherwise.
		 */
		public function wplegalpages_get_device_type() {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__HTTP_USER_AGENT__ -- Called only during AJAX/admin, not page-cached.

			if ( preg_match( '/mobile|android|iphone|ipod|blackberry|opera mini|windows phone|webos/i', $user_agent ) ) {
				return 'Mobile';
			}

			if ( preg_match( '/tablet|ipad/i', $user_agent ) ) {
				return 'Tablet';
			}

			return 'Desktop';
		}

		/**
		 * Retrieves the user's IP address.
		 *
		 * This function checks various server variables to determine the user's IP address,
		 * including `HTTP_CLIENT_IP`, `HTTP_X_FORWARDED_FOR`, and `REMOTE_ADDR`.
		 *
		 * @return string The detected IP address of the user.
		 */
		public function wplegalpages_get_user_ip() {
			$ipaddress = 'UNKNOWN';

			if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
				$remote = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );  // phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders -- Validated with FILTER_VALIDATE_IP.

				if ( $remote ) {
					$ipaddress = $remote;

					$trusted_proxies = (array) apply_filters( 'gdpr_cookie_consent_trusted_proxies', array() );

					if (
						! empty( $trusted_proxies )
						&& isset( $_SERVER['HTTP_X_FORWARDED_FOR'] )
						&& $this->wplegalpages_ip_matches( $remote, $trusted_proxies )
					) {
						$ip_list = array_reverse( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) );  // phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders

						foreach ( $ip_list as $candidate ) {
							$candidate = filter_var( $candidate, FILTER_VALIDATE_IP );
							if ( ! $candidate ) {
								break;
							}
							$ipaddress = $candidate;
							if ( ! $this->wplegalpages_ip_matches( $candidate, $trusted_proxies ) ) {
								break;
							}
						}
					}
				}
			}

			return $ipaddress;
		}

		private function wplegalpages_ip_matches( $ip, array $list ) {
			$ip_bin = inet_pton( $ip );
			if ( false === $ip_bin ) {
				return false;
			}
			foreach ( $list as $entry ) {
				$parts = explode( '/', trim( (string) $entry ), 2 );
				if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
					continue;
				}
				$net   = inet_pton( $parts[0] );
				if ( false === $net || strlen( $net ) !== strlen( $ip_bin ) ) {
					continue;
				}
				$max_bits = strlen( $net ) * 8;
				$bits     = isset( $parts[1] ) ? (int) $parts[1] : $max_bits;
				if ( $bits < 0 || $bits > $max_bits ) {
					continue;
				}
				$bytes = intdiv( $bits, 8 );
				if ( substr( $ip_bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
					continue;
				}
				$rem = $bits % 8;
				if ( 0 === $rem ) {
					return true;
				}
				$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
				if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Retrieves the user's country code based on their IP address using the country.is API.
		 *
		 * @return string|null Two-letter country code (e.g., 'US') or null on failure.
		 */
		public function wplegalpages_get_user_country() {
			$geoData = wp_remote_get( "https://api.country.is/" );
		
			if ( is_wp_error( $geoData ) ) {
				return null;
			}
		
			$body = wp_remote_retrieve_body( $geoData );
			$data = json_decode( $body, true );
			
			return $data['country'];
		}

		/**
		 * Sends shared usage data if opt-in is allowed.
		 *
		 * @param string $event Event name to be tracked.
		 * @param array  $args  Optional. Additional event-specific data to send.
		 *
		 * @return bool True on successful request, false otherwise or if opt-in is not enabled.
		 */
		public function wplegalpages_send_shared_usage_data( $event, $args = array() ) {

			if ( ! get_option( 'wplegalpages-ask-for-usage-optin' ) ) {
				return false;
			}
	
			$url     = WPLEGAL_APP_URL . '/wp-json/api/v1/plugin/app_wplp_collect_shared_usage_data';
			$user_id = get_current_user_id();
			
			if ( $user_id ) { 
				$user       = get_userdata( $user_id );
				$user_email = $user ? $user->user_email : null;
			} else {
				$user_email = null;
			}
		
			$data = array(
				'event'       => $event,
				'src'         => 'wplegalpages',
				'site_url'    => site_url(),
				'email'       => $user_email,
				'os_name'     => $this->wplegalpages_get_user_os(),
				'device_type' => $this->wplegalpages_get_device_type(),
				'ip'          => $this->wplegalpages_get_user_ip(),
				'country'     => $this->wplegalpages_get_user_country(),
				'time'        => time() * 1000,
				'args'        => $args,
			);
	
			$response = wp_safe_remote_post(
				$url,
				array(
					'body'    => json_encode($data),
					'headers' => array( 'Content-Type' => 'application/json' ),
					'method'  => 'POST',
					'timeout' => 20,
				)
			);

			if ( 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				return true;
			}
			return false;
		}
		/**
		 * Sends LP template downloaded event in amplitude
		 *
		 * @param string $event Event name to be tracked.
		 * @param array  $args  Optional. Additional event-specific data to send.
		 */
		public function app_wplp_track_lp_downloaded( $event, $args = array() ) {

			$url = WPLEGAL_APP_URL . '/wp-json/api/v1/plugin/app_wplp_track_lp_downloaded';
			// Get connected account email
			$settings    = get_option( 'wpeka_api_framework_app_settings' );
			$connected_email = isset( $settings['account']['email'] )
								? sanitize_email( $settings['account']['email'] )
								: '';
			$user_id    = get_current_user_id();
			$user_email = '';

			if ( ! empty( $args['user_email'] ) ) {  //from saas
				$user_email = sanitize_email( $args['user_email'] );
			} elseif ( ! empty( $connected_email ) ) {
        		$user_email = $connected_email; // from connected account in plugin
    	    } else {
				if ( $user_id ) { 
					$user       = get_userdata( $user_id );
					$user_email = $user ? $user->user_email : null;
				} else {
					$user_email = null;
				}
			}

			$data = array(
				'event'       => $event,
				'src'         => 'wplegalpages',
				'site_url'    => site_url(),
				'email'       => $user_email,
				'os_name'     => $this->wplegalpages_get_user_os(),
				'device_type' => $this->wplegalpages_get_device_type(),
				'ip'          => $this->wplegalpages_get_user_ip(),
				'country'     => $this->wplegalpages_get_user_country(),
				'time'        => time() * 1000,
				'args'        => $args,
			);

			$response = wp_safe_remote_post(
				$url,
				array(
					'body'    => wp_json_encode( $data ),
					'headers' => array(
						'Content-Type' => 'application/json',
					),
					'method'  => 'POST',
					'timeout' => 20,
				)
			);

			if ( is_wp_error( $response ) ) {
				return false;
			}

			return 200 === (int) wp_remote_retrieve_response_code( $response );
		}
		public function wplegalpages_inline_onload_admin_styles(){
		?>
			<style>
				
				[v-cloak] {
					display: none !important;
				}

				#wplegal-loader {
					background: #fff;
					position: fixed;
					z-index: 99999;
					width: 100%;
					height: 100%;
					top: 4%;
					left: 10%;
					display: flex;
					align-items: center;
					justify-content: center;
					font-size: 16px;
					color: #444;
				}
			
			</style>
	<?php
		}
	}
	
	
}
