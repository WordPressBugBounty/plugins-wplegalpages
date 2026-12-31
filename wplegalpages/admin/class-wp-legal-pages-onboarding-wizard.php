<?php
/**
 * Onboarding wizard: saved progress, rendering and the AJAX handlers.
 *
 * @package Wplegalpages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full-screen onboarding wizard shown on the plugin screens.
 */
class WP_Legal_Pages_Onboarding_Wizard {

	/**
	 * Progress option, per plugin (Cookie Consent keeps its own). Kept on deactivation, deleted on uninstall.
	 */
	const OPTION = 'wplp_onboarding_wizard_lp';

	/**
	 * AJAX action that saves progress. Not Cookie Consent's 'wplp_wizard_save': with both plugins active,
	 * its handler would run instead.
	 */
	const AJAX_ACTION = 'wplp_lp_wizard_save';

	/**
	 * AJAX action behind "Generate & Preview": saves the business details and the policy answers, creates or
	 * updates the policy page and answers with its editor link. Nothing in the step is saved before this.
	 */
	const GENERATE_ACTION = 'wplp_lp_wizard_generate';

	/**
	 * The policy this step generates: its slug in the API and in the plugin's page mapping.
	 */
	const POLICY = 'standard_privacy_policy';

	/**
	 * Option holding the id of the page made for POLICY. The same one the legal pages wizard uses.
	 */
	const PAGE_OPTION = 'wplegal_standard_privacy_policy_page';

	/**
	 * Post meta: the policy's settings tree, and the flat answers the API renders with. Same keys as the
	 * legal pages wizard, so the page can be edited from there afterwards.
	 */
	const SETTINGS_META = 'legal_page_standard_privacy_policy_settings';
	const OPTIONS_META  = 'legal_page_standard_privacy_policy_options';

	/**
	 * Cache of the API's settings tree for POLICY (the questions, their labels and defaults): the API is asked
	 * for it at most once a day.
	 */
	const SCHEMA_TRANSIENT = 'wplp_lp_wizard_spp_schema';

	/**
	 * Set for a while after the API couldn't be reached, so opening the wizard doesn't keep asking.
	 * Generate still asks: the user is waiting for it.
	 */
	const SCHEMA_BACKOFF_TRANSIENT = 'wplp_lp_wizard_spp_schema_failed';

	/**
	 * AJAX action that fetches the API's questions in the background when the wizard opens with none cached.
	 */
	const QUESTIONS_ACTION = 'wplp_lp_wizard_questions';

	/**
	 * Held while a generate runs, so a second request can't create a second page.
	 */
	const LOCK_OPTION = 'wplp_lp_wizard_generating';

	/**
	 * Plugin admin instance, for its section-saving helpers. Set by WP_Legal_Pages::define_admin_hooks().
	 *
	 * @var WP_Legal_Pages_Admin|null
	 */
	public static $admin = null;

	/**
	 * The cached settings tree's JSON, read once per request ('' when there's none). See get_cached_schema().
	 *
	 * @var string|null
	 */
	private static $schema_body = null;

	/**
	 * The first release with the wizard, and the day it came out. A site that ran an older one is an existing site.
	 */
	const FIRST_VERSION  = '3.8.6';
	const FIRST_RELEASED = '2026-12-29';

	/**
	 * The only screen where the wizard opens by itself.
	 */
	const AUTO_OPEN_PAGE = 'legal-pages';

	/**
	 * Every status. 'not_started' and 'in_progress' open the wizard by itself; 'completed' comes with the last step,
	 * or from check_existing_site(), and then neither the wizard nor its setup card is shown any more.
	 */
	const STATUSES = array( 'not_started', 'in_progress', 'dismissed', 'completed' );

	/**
	 * Statuses the browser may save: "Resume Setup" and closing the wizard.
	 */
	const CLIENT_STATUSES = array( 'in_progress', 'dismissed' );

	/**
	 * Steps, in order.
	 */
	const STEPS = array( 'connect', 'policy' );

	/**
	 * Business details the "Generate policy" step edits: their lp_general key => maximum length.
	 * The same settings the Settings tab edits and the policy templates use; nothing else in lp_general is touched.
	 */
	const DETAIL_FIELDS = array(
		'domain'   => 255,
		'business' => 200,
		'trading'  => 200,
		'phone'    => 30,
		'email'    => 254,
	);

	/**
	 * The policy questions on page 2: the API's (its labels and defaults) when its settings tree is cached,
	 * otherwise the built-in copy. Checkboxes post their own id, radios post their group's name with the value.
	 *
	 * @param bool $fetch Ask the API when nothing is cached (Generate). Rendering never does: the browser
	 *                    asks in the background instead (ajax_questions()).
	 * @return array Section id => { type, name (radio group), label, choices: field id => { label, value, checked } }.
	 */
	public static function questions( $fetch = false ) {
		$tree      = $fetch ? self::get_schema() : self::get_cached_schema();
		$questions = $tree ? self::questions_from_tree( $tree ) : array();

		return $questions ? $questions : self::fallback_questions();
	}

	/**
	 * Whether the API's settings tree is cached, so page 2 can be printed with the page. Otherwise the
	 * browser asks for the questions when the wizard opens (ajax_questions()).
	 *
	 * @return bool
	 */
	public static function has_cached_questions() {
		return (bool) self::get_cached_schema();
	}

	/**
	 * Page 2's questions read from the API's settings tree, in the API's order. Empty when the tree has
	 * anything the wizard can't show (a type other than checkbox or radio groups, nested choices, odd ids):
	 * then the built-in copy is used whole, so the page never shows half of each.
	 *
	 * @param object $tree Settings tree (to_settings_tree()).
	 * @return array As questions().
	 */
	private static function questions_from_tree( $tree ) {
		$questions = array();
		foreach ( $tree as $top ) {
			if ( ! is_object( $top ) || empty( $top->fields ) || ! is_object( $top->fields ) ) {
				continue;
			}
			foreach ( self::by_position( $top->fields ) as $id => $section ) {
				$question = self::question_from_section( $id, $section );
				if ( ! $question ) {
					return array();
				}
				$questions[ $id ] = $question;
			}
		}

		return $questions;
	}

	/**
	 * One question from a section of the API's settings tree, or null when it isn't one the wizard can show.
	 *
	 * @param string $id      Section id.
	 * @param mixed  $section Section.
	 * @return array|null As one entry of questions().
	 */
	private static function question_from_section( $id, $section ) {
		if ( ! is_object( $section ) || ! isset( $section->type ) || 'section' !== $section->type || ! self::is_id( $id )
			|| empty( $section->sub_fields ) || ! is_object( $section->sub_fields ) ) {
			return null;
		}
		$label = self::clean_label( isset( $section->title ) ? $section->title : '' );
		if ( '' === $label ) {
			return null;
		}

		$type    = null;
		$name    = null;
		$choices = array();
		foreach ( self::by_position( $section->sub_fields ) as $cid => $field ) {
			if ( ! is_object( $field ) || ! isset( $field->type, $field->name ) || ! in_array( $field->type, array( 'checkbox', 'radio' ), true )
				|| ! self::is_id( $cid ) || ! empty( $field->sub_fields ) ) {
				return null;
			}
			$type = $type ? $type : $field->type;
			if ( $type !== $field->type ) {
				return null;
			}
			if ( 'checkbox' === $type ) {
				// A checkbox is posted, and saved by the sections helper, under its name: here that's its id.
				if ( $field->name !== $cid ) {
					return null;
				}
				$choice = array();
			} else {
				$name = $name ? $name : $field->name;
				if ( $name !== $field->name || ! self::is_id( $name ) || ! isset( $field->value ) || ! self::is_id( $field->value ) ) {
					return null;
				}
				$choice = array( 'value' => $field->value );
			}
			$choice['label']   = self::clean_label( isset( $field->title ) ? $field->title : '' );
			$choice['checked'] = ! empty( $field->checked );
			if ( '' === $choice['label'] ) {
				return null;
			}
			$choices[ $cid ] = $choice;
		}

		$question = array(
			'type'    => $type,
			'label'   => $label,
			'choices' => $choices,
		);
		if ( 'radio' === $type ) {
			$question['name'] = $name;
		}

		return $question;
	}

	/**
	 * A tree node's children, ordered by their position.
	 *
	 * @param object $children Children keyed by id.
	 * @return array
	 */
	private static function by_position( $children ) {
		$children = (array) $children;
		uasort(
			$children,
			static function ( $a, $b ) {
				return ( is_object( $a ) && isset( $a->position ) ? (int) $a->position : 0 ) <=> ( is_object( $b ) && isset( $b->position ) ? (int) $b->position : 0 );
			}
		);

		return $children;
	}

	/**
	 * Whether a value from the API is usable as a field id, group name or radio value (it goes into ids,
	 * names and $_POST keys).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_id( $value ) {
		return is_string( $value ) && '' !== $value && sanitize_key( $value ) === $value;
	}

	/**
	 * A label from the API as plain text on one line. It's escaped again where it's printed.
	 *
	 * @param mixed $value Title.
	 * @return string
	 */
	private static function clean_label( $value ) {
		return is_string( $value ) ? trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) ) : '';
	}

	/**
	 * The built-in copy of the API's questions for POLICY, used until the API's are cached (and whenever
	 * the API can't be reached). Same ids and defaults as the API's settings tree.
	 *
	 * @return array As questions().
	 */
	private static function fallback_questions() {
		$yes_no = static function ( $prefix, $yes_checked ) {
			return array(
				$prefix . '_yes' => array(
					'label'   => __( 'Yes', 'wplegalpages' ),
					'value'   => 'yes',
					'checked' => $yes_checked,
				),
				$prefix . '_no'  => array(
					'label'   => __( 'No', 'wplegalpages' ),
					'value'   => 'no',
					'checked' => false,
				),
			);
		};

		return array(
			'personal_info'       => array(
				'type'    => 'checkbox',
				'label'   => __( 'What kind of personal information is collected?', 'wplegalpages' ),
				'choices' => array(
					'personal_info_name'         => array(
						'label'   => __( 'Name', 'wplegalpages' ),
						'checked' => true,
					),
					'personal_info_email'        => array(
						'label'   => __( 'Email', 'wplegalpages' ),
						'checked' => true,
					),
					'personal_info_phone'        => array(
						'label'   => __( 'Phone', 'wplegalpages' ),
						'checked' => true,
					),
					'personal_info_address'      => array(
						'label'   => __( 'Address', 'wplegalpages' ),
						'checked' => true,
					),
					'personal_info_social_media' => array(
						'label'   => __( 'Social Media Profile information (Sign in with Facebook, Twitter, etc)', 'wplegalpages' ),
						'checked' => true,
					),
					'personal_info_business'     => array(
						'label'   => __( 'Nature & Size of the Business', 'wplegalpages' ),
						'checked' => false,
					),
					'personal_info_advertising'  => array(
						'label'   => __( 'Nature & Size of the Advertising Inventory', 'wplegalpages' ),
						'checked' => false,
					),
				),
			),
			'disclose_of_info'    => array(
				'type'    => 'radio',
				'name'    => 'disclose_of_info_radio',
				'label'   => __( 'If required by law or subpoena, will you disclose personal information of users to law enforcement agents?', 'wplegalpages' ),
				'choices' => $yes_no( 'disclose_of_info', true ),
			),
			'google_adsense_info' => array(
				'type'    => 'radio',
				'name'    => 'google_adsense_info_radio',
				'label'   => __( 'Do you show ads with Google AdSense on your website?', 'wplegalpages' ),
				'choices' => $yes_no( 'google_adsense_info', true ),
			),
		);
	}

	/**
	 * The policy's page, when it still exists (not trashed). The mapping option can outlive the page.
	 *
	 * @return WP_Post|null
	 */
	public static function get_policy_page() {
		$pid  = absint( get_option( self::PAGE_OPTION ) );
		$post = $pid ? get_post( $pid ) : null;

		return ( $post instanceof WP_Post && 'page' === $post->post_type && 'trash' !== $post->post_status ) ? $post : null;
	}

	/**
	 * Which choices start selected: the page's saved answers when there is a page, otherwise the questions'
	 * defaults (the API's, or the built-in copy's).
	 *
	 * @param array $questions As questions().
	 * @return array Field id => true, for each selected checkbox and radio.
	 */
	public static function get_answers( $questions ) {
		$page    = self::get_policy_page();
		$options = $page ? get_post_meta( $page->ID, self::OPTIONS_META, true ) : '';
		$saved   = is_array( $options ) && $options;

		$answers = array();
		foreach ( $questions as $question ) {
			foreach ( $question['choices'] as $id => $choice ) {
				if ( $saved ? ! empty( $options[ $id ] ) : ! empty( $choice['checked'] ) ) {
					$answers[ $id ] = true;
				}
			}
		}

		return $answers;
	}

	/**
	 * Page 2's questions as HTML (partials/wplp-onboarding-wizard-questions.php).
	 *
	 * @param array $questions As questions().
	 * @param array $answers   As get_answers().
	 * @return string
	 */
	public static function render_questions( $questions, $answers ) {
		ob_start();
		include plugin_dir_path( __FILE__ ) . 'partials/wplp-onboarding-wizard-questions.php';

		return (string) ob_get_clean();
	}

	/**
	 * Saved progress, with defaults for a fresh install and anything invalid.
	 *
	 * @return array { status, current_step, updated_at, and existing once check_existing_site() has run }
	 */
	public static function get_state() {
		$stored = get_option( self::OPTION );
		$state  = array_merge(
			array(
				'status'       => 'not_started',
				'current_step' => 'connect',
				'updated_at'   => 0,
			),
			is_array( $stored ) ? $stored : array()
		);

		if ( ! in_array( $state['status'], self::STATUSES, true ) ) {
			$state['status'] = 'not_started';
		}
		if ( ! in_array( $state['current_step'], self::STEPS, true ) ) {
			$state['current_step'] = 'connect';
		}

		return $state;
	}

	/**
	 * Finds out, once per site, whether the plugin was already in use before the wizard existed, and saves it
	 * as 'existing'. An existing site with a connected account is already set up, so its wizard is marked completed.
	 *
	 * Hooked to admin_init before priority 10, where wplp_appwplp_secret_key_version_check() overwrites the
	 * version this reads. That happens on AJAX requests too, so this can't skip them.
	 *
	 * Once only: an existing site can connect its account in the wizard's first step, and must still get the
	 * next one after the page reloads.
	 *
	 * @return void
	 */
	public static function check_existing_site() {
		// The version before the state: a request running at the same time saves its answer before it overwrites
		// the version, so with a new version read here, the state read next already has the answer.
		$last_version = get_option( APPWPLP_WPLP_SECRET_KEY_VERSION_OPTION );
		$state        = self::get_state();
		if ( 'completed' === $state['status'] || isset( $state['existing'] ) ) {
			return;
		}

		$state['existing'] = self::is_existing_site( $last_version );
		if ( $state['existing'] && self::is_connected() ) {
			$state['status']     = 'completed';
			$state['updated_at'] = time();
		}
		if ( ! update_option( self::OPTION, $state, false ) ) {
			// Another request saved the same answer first. WordPress then keeps the old value cached, and this
			// page would still show the wizard.
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Whether the site ran a version older than the wizard.
	 *
	 * @param string|false $last_version The version of the last admin request, so the old one right after an update.
	 * @return bool
	 */
	private static function is_existing_site( $last_version ) {
		if ( $last_version && version_compare( $last_version, self::FIRST_VERSION, '<' ) ) {
			return true;
		}
		// Not saved before 3.7.2. A new install hasn't had the chance to accept the terms yet.
		if ( ! $last_version && '1' === get_option( 'lp_accept_terms' ) ) {
			return true;
		}

		// Already updated to the first wizard release, which overwrote the older version, or the terms were reset
		// by a deactivation: a legal page from before the wizard came out can't be a new install's.
		global $wpdb;
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs once per site.
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = 'is_legal' AND p.post_date < %s LIMIT 1",
				self::FIRST_RELEASED
			)
		);
	}

	/**
	 * After the plugin is activated: a wizard that was closed before opens again on the Legal Pages section.
	 * Saved rather than passed in the URL, as the terms may have to be accepted first. Completed stays completed.
	 */
	public static function reopen() {
		$state = self::get_state();
		if ( 'dismissed' !== $state['status'] ) {
			return;
		}
		$state['status']     = 'in_progress';
		$state['updated_at'] = time();
		update_option( self::OPTION, $state, false );
	}

	/**
	 * The business details as saved in lp_general. The domain defaults to the site address, as on the Settings tab.
	 *
	 * @return array Field => value, for each of DETAIL_FIELDS.
	 */
	public static function get_details() {
		$general = get_option( 'lp_general' );
		$details = array();
		foreach ( array_keys( self::DETAIL_FIELDS ) as $key ) {
			$details[ $key ] = ( is_array( $general ) && isset( $general[ $key ] ) && is_scalar( $general[ $key ] ) ) ? (string) $general[ $key ] : '';
		}
		if ( '' === $details['domain'] ) {
			$details['domain'] = home_url();
		}

		return $details;
	}

	/**
	 * Messages for the form, shared by the server checks and the browser checks (localized to the script).
	 *
	 * @return array Message key => text.
	 */
	public static function messages() {
		return array(
			'domain_required' => __( 'Enter your website\'s domain name.', 'wplegalpages' ),
			'domain_invalid'  => __( 'Enter a valid domain, like example.com or https://example.com.', 'wplegalpages' ),
			'email_required'  => __( 'Enter an email address.', 'wplegalpages' ),
			'email_invalid'   => __( 'Enter a valid email address, like name@example.com.', 'wplegalpages' ),
			'phone_invalid'   => __( 'Enter a valid phone number: 7 to 15 digits, optionally with +, spaces, dashes, dots or brackets.', 'wplegalpages' ),
			/* translators: %d: maximum number of characters. */
			'too_long'        => __( 'Use %d characters or fewer.', 'wplegalpages' ),
			'answer_required' => __( 'Choose an answer.', 'wplegalpages' ),
			'save_failed'     => __( 'Your policy couldn\'t be generated. Check your connection and try again.', 'wplegalpages' ),
			'remote_failed'   => __( 'Your policy couldn\'t be generated right now. Nothing was saved; try again in a few minutes.', 'wplegalpages' ),
			'busy'            => __( 'Your policy is already being generated. Wait a moment, then try again.', 'wplegalpages' ),
			'no_edit'         => __( 'You can\'t edit the existing Privacy Policy page, so it wasn\'t changed.', 'wplegalpages' ),
			'saved_elsewhere' => __( 'Your policy was saved. Open it from Pages to edit it.', 'wplegalpages' ),
			'not_connected'   => __( 'Connect your WPLP account to generate a policy.', 'wplegalpages' ),
			'session_expired' => __( 'Your session has expired. Reload the page and try again.', 'wplegalpages' ),
		);
	}

	/**
	 * Checks the business details. Domain and email are required; phone is checked when given.
	 * The browser runs the same checks (admin/js/wplp-onboarding-wizard.js); keep them in step.
	 *
	 * @param array $values Field => sanitized value, for each of DETAIL_FIELDS.
	 * @return array Field => error message, for the fields that fail.
	 */
	public static function validate_details( $values ) {
		$messages = self::messages();
		$errors   = array();

		foreach ( self::DETAIL_FIELDS as $key => $max ) {
			if ( mb_strlen( $values[ $key ] ) > $max ) {
				$errors[ $key ] = sprintf( $messages['too_long'], $max );
			}
		}
		if ( ! isset( $errors['domain'] ) ) {
			if ( '' === $values['domain'] ) {
				$errors['domain'] = $messages['domain_required'];
			} elseif ( ! self::is_valid_domain( $values['domain'] ) ) {
				$errors['domain'] = $messages['domain_invalid'];
			}
		}
		if ( ! isset( $errors['email'] ) ) {
			if ( '' === $values['email'] ) {
				$errors['email'] = $messages['email_required'];
			} elseif ( ! is_email( $values['email'] ) ) {
				$errors['email'] = $messages['email_invalid'];
			}
		}
		if ( ! isset( $errors['phone'] ) && '' !== $values['phone'] && ! self::is_valid_phone( $values['phone'] ) ) {
			$errors['phone'] = $messages['phone_invalid'];
		}

		return $errors;
	}

	/**
	 * A domain (example.com), optionally as an http(s) address with a port or path. "localhost" is allowed
	 * because it's what a local site's address contains.
	 *
	 * @param string $value Domain or address.
	 * @return bool
	 */
	private static function is_valid_domain( $value ) {
		if ( preg_match( '/\s/', $value ) ) {
			return false;
		}
		$host = wp_parse_url( preg_match( '#^https?://#i', $value ) ? $value : 'https://' . $value, PHP_URL_HOST );
		if ( ! is_string( $host ) ) {
			return false;
		}

		// Labels of letters, digits and inner hyphens, then a top-level domain. \p{L} lets international domains through.
		return 'localhost' === strtolower( $host )
			|| (bool) preg_match( '/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+(?:\p{L}{2,63}|xn--[a-z0-9-]{1,59})$/iu', $host );
	}

	/**
	 * 7 to 15 digits (the international maximum), with an optional leading + and spaces, dashes, dots or brackets.
	 *
	 * @param string $value Phone number.
	 * @return bool
	 */
	private static function is_valid_phone( $value ) {
		$digits = preg_match_all( '/\d/', $value );

		return (bool) preg_match( '/^\+?[\d\s().-]+$/', $value ) && $digits >= 7 && $digits <= 15;
	}

	/**
	 * The step the wizard is on. A connected site is past Connect.
	 *
	 * @param string $current_step The saved step.
	 * @param bool   $is_connected Whether the WPLP account is connected.
	 * @return string
	 */
	private static function get_current_step( $current_step, $is_connected ) {
		return $is_connected ? 'policy' : $current_step;
	}

	/**
	 * Prints the setup card, which opens the wizard. Called from the plugin screens' templates, once the terms
	 * are accepted. Needs render() first, for the styles and the script. Not shown once the wizard is completed,
	 * and hidden until it has been exited once: the script shows it then.
	 *
	 * @param mixed $is_connected See render().
	 */
	public static function render_card( $is_connected ) {
		$state = self::get_state();
		if ( 'completed' === $state['status'] ) {
			return;
		}
		$is_connected = filter_var( $is_connected, FILTER_VALIDATE_BOOLEAN );
		$current_step = self::get_current_step( $state['current_step'], $is_connected );
		$is_hidden    = 'not_started' === $state['status'];

		include plugin_dir_path( __FILE__ ) . 'partials/wplp-onboarding-wizard-card.php';
	}

	/**
	 * Prints the wizard. Called from the Legal Pages section's template (not on the dashboard), before its navbar,
	 * once the terms are accepted.
	 * Once completed it can't be run again, so nothing is printed or loaded.
	 *
	 * @param mixed $is_connected WP_Legal_Pages_Settings::is_connected(). The connection is shared with
	 * Cookie Consent, so connecting there also skips the Connect step here.
	 */
	public static function render( $is_connected ) {
		$state = self::get_state();
		if ( 'completed' === $state['status'] ) {
			return;
		}
		$is_connected = filter_var( $is_connected, FILTER_VALIDATE_BOOLEAN );
		$current_step = self::get_current_step( $state['current_step'], $is_connected );
		$details      = self::get_details();
		$questions    = self::questions();
		$answers      = self::get_answers( $questions );
		// Without the API's settings cached, page 2 starts empty and the browser asks for it when the wizard opens.
		$questions_pending = ! self::has_cached_questions();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the screen slug.
		$page      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$auto_open = self::AUTO_OPEN_PAGE === $page && in_array( $state['status'], array( 'not_started', 'in_progress' ), true );

		// Screens enqueue from their render callback, after <head>, so WordPress would only print this
		// stylesheet in the footer and an auto-opened wizard would show unstyled until then.
		wp_enqueue_style( 'wplegalpages-onboarding-wizard', WPL_LITE_PLUGIN_URL . 'admin/css/wplp-onboarding-wizard.css', array(), WPL_LITE_PLUGIN_VERSION );
		wp_print_styles( 'wplegalpages-onboarding-wizard' );
		wp_enqueue_script( 'wplegalpages-onboarding-wizard', WPL_LITE_PLUGIN_URL . 'admin/js/wplp-onboarding-wizard.js', array( 'jquery' ), WPL_LITE_PLUGIN_VERSION, true );
		wp_localize_script( 'wplegalpages-onboarding-wizard', 'wplpWizardMessages', self::messages() );

		include plugin_dir_path( __FILE__ ) . 'partials/wplp-onboarding-wizard.php';
	}

	/**
	 * AJAX (wplp_lp_wizard_save): saves a status and/or a step. Uses the screens' wplp_localize_data nonce.
	 */
	public static function ajax_save() {
		check_ajax_referer( 'wp-legal-pages' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$state = self::get_state();
		// A tab still open from before must not bring a completed wizard back.
		if ( 'completed' === $state['status'] ) {
			wp_send_json_success( $state );
		}

		$changed = false;
		$fields  = array(
			'status'       => self::CLIENT_STATUSES,
			'current_step' => self::STEPS,
		);
		foreach ( $fields as $key => $allowed ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$value = is_string( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( ! in_array( $value, $allowed, true ) ) {
				wp_send_json_error( null, 400 );
			}
			$state[ $key ] = $value;
			$changed       = true;
		}
		if ( ! $changed ) {
			wp_send_json_error( null, 400 );
		}

		$state['updated_at'] = time();
		update_option( self::OPTION, $state, false );
		wp_send_json_success( $state );
	}

	/**
	 * Whether the site is connected to a WPLP account. Policies can only be generated once it is.
	 * Reads the setting directly: WP_Legal_Pages_Settings::is_connected() also writes an option each call.
	 *
	 * @return bool
	 */
	private static function is_connected() {
		require_once plugin_dir_path( __DIR__ ) . 'includes/settings/class-wp-legal-pages-settings.php';

		return filter_var( WP_Legal_Pages_Settings::get_instance()->get( 'account', 'connected' ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * AJAX (wplp_lp_wizard_questions): page 2's questions from the API, as HTML. The browser asks when the
	 * wizard opens with none cached, so the screen never waits for the API. Fails (503) when the API can't
	 * be reached: the wizard then shows its "Couldn't load the policy questions" screen. After a failure the
	 * API isn't asked again for a while, except when the user clicks Try Again (retry=1).
	 */
	public static function ajax_questions() {
		check_ajax_referer( 'wp-legal-pages' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! self::is_connected() ) {
			wp_send_json_error( array( 'message' => self::messages()['not_connected'] ), 403 );
		}

		$tree  = self::get_cached_schema();
		$retry = isset( $_POST['retry'] ) && '1' === $_POST['retry']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a literal.
		if ( ! $tree && ( $retry || false === get_transient( self::SCHEMA_BACKOFF_TRANSIENT ) ) ) {
			$tree = self::get_schema();
		}
		if ( ! $tree ) {
			wp_send_json_error( null, 503 );
		}
		// A tree the wizard can't show (questions_from_tree() is empty) gets the built-in copy.
		$questions = self::questions( false );

		wp_send_json_success( array( 'html' => self::render_questions( $questions, self::get_answers( $questions ) ) ) );
	}

	/**
	 * AJAX (wplp_lp_wizard_generate): "Generate & Preview". Checks the business details and the policy answers,
	 * has the API write the policy, then saves everything and creates (or updates) the policy page. Answers
	 * { url } with the page's block editor link.
	 *
	 * Invalid input gets a 400 with { errors: { field: message } }. Nothing is saved until the API has
	 * answered, so a failure leaves the site as it was.
	 */
	public static function ajax_generate() {
		check_ajax_referer( 'wp-legal-pages' );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( null, 403 );
		}
		$messages = self::messages();
		if ( ! self::is_connected() ) {
			wp_send_json_error( array( 'message' => $messages['not_connected'] ), 403 );
		}

		// Business details, checked as page 1 checks them.
		$values = array();
		foreach ( array_keys( self::DETAIL_FIELDS ) as $key ) {
			$values[ $key ] = ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		$errors = self::validate_details( $values );
		// Before the questions, which may have to come from the API.
		if ( $errors ) {
			wp_send_json_error( array( 'errors' => $errors ), 400 );
		}

		// Answers, in the shape the legal pages wizard posts them: checkbox id => '1', radio group => value.
		// Only the known ids and values are read. An unanswered radio group takes its default, when it has one:
		// page 2 may have shown the built-in questions while these are the API's.
		$answers = array();
		foreach ( self::questions( true ) as $question ) {
			if ( 'checkbox' === $question['type'] ) {
				foreach ( array_keys( $question['choices'] ) as $id ) {
					if ( isset( $_POST[ $id ] ) && '1' === $_POST[ $id ] ) {
						$answers[ $id ] = '1';
					}
				}
				continue;
			}
			$name    = $question['name'];
			$value   = ( isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) ? sanitize_key( wp_unslash( $_POST[ $name ] ) ) : '';
			$default = '';
			foreach ( $question['choices'] as $choice ) {
				if ( ! empty( $choice['checked'] ) ) {
					$default = $choice['value'];
				}
			}
			if ( '' === $value ) {
				$value = $default;
			}
			if ( in_array( $value, wp_list_pluck( $question['choices'], 'value' ), true ) ) {
				$answers[ $name ] = $value;
			} else {
				$errors[ $name ] = $messages['answer_required'];
			}
		}

		if ( $errors ) {
			wp_send_json_error( array( 'errors' => $errors ), 400 );
		}
		$values['email'] = sanitize_email( $values['email'] );

		// One generate at a time, so two requests can't create two pages.
		$lock = self::lock();
		if ( '' === $lock ) {
			wp_send_json_error( array( 'message' => $messages['busy'] ), 409 );
		}
		try {
			$result = self::generate( $values, $answers );
		} catch ( Throwable $e ) {
			$result = new WP_Error( 'save_failed' );
		} finally {
			self::unlock( $lock );
		}

		if ( is_wp_error( $result ) ) {
			$code   = $result->get_error_code();
			$status = array(
				'remote_failed' => 502,
				'no_edit'       => 403,
			);
			wp_send_json_error( array( 'message' => isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['save_failed'] ), isset( $status[ $code ] ) ? $status[ $code ] : 500 );
		}
		if ( '' === $result['url'] ) {
			// Saved, but the editor link is filtered away: say so rather than report a failure.
			$result['message'] = $messages['saved_elsewhere'];
		}
		wp_send_json_success( $result );
	}

	/**
	 * Takes the generate lock. Atomic: INSERT IGNORE adds the row only when it isn't there, and a lock left by a
	 * request that died is taken over after a minute only by the request whose UPDATE matches its old value.
	 * Straight SQL, because get_option()/add_option() read caches that two requests can both find empty.
	 *
	 * The value is the time, which the takeover reads, and a random part that makes it this request's own.
	 *
	 * @return string The lock's value, for unlock(), or '' when another request holds it.
	 */
	private static function lock() {
		global $wpdb;
		$now  = time();
		$lock = $now . ':' . wp_generate_password( 12, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a lock must not be read from the cache.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK_OPTION, $lock ) ) ) {
			return $lock;
		}
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( null === $held || $now - (int) $held < MINUTE_IN_SECONDS ) {
			return '';
		}
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $lock, self::LOCK_OPTION, $held ) );
		// phpcs:enable

		return 1 === $taken ? $lock : '';
	}

	/**
	 * Releases the generate lock, unless another request has taken it over since.
	 *
	 * @param string $lock The value lock() returned.
	 */
	private static function unlock( $lock ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see lock().
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => self::LOCK_OPTION,
				'option_value' => $lock,
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );
	}

	/**
	 * Writes the policy and saves it: what "Generate & Preview" does once the input has been checked.
	 *
	 * Requests to the API: get_content, once. Also, only when there's no settings tree yet (first policy on
	 * the site, cached for a day), get_standard_privacy_policy; and, for a new page, its template version.
	 *
	 * @param array $values  Business details: field => clean value, for each of DETAIL_FIELDS.
	 * @param array $answers Policy answers: checkbox id => '1', radio group name => value.
	 * @return array|WP_Error { url } on success; url is '' when the editor link is filtered away.
	 */
	private static function generate( $values, $answers ) {
		$admin = self::$admin;
		if ( ! $admin instanceof WP_Legal_Pages_Admin ) {
			return new WP_Error( 'save_failed' );
		}

		$page = self::get_policy_page();
		if ( $page && ! current_user_can( 'edit_post', $page->ID ) ) {
			return new WP_Error( 'no_edit' );
		}
		$settings = $page ? self::to_settings_tree( get_post_meta( $page->ID, self::SETTINGS_META, true ) ) : null;
		if ( ! $settings ) {
			$settings = self::get_schema();
			if ( ! $settings ) {
				return new WP_Error( 'remote_failed' );
			}
		}

		// Apply the answers to the tree and flatten it to the API's clauses, the same way the legal pages
		// wizard's sections step does (WP_Legal_Pages_Admin::wplegalpages_page_sections_save()).
		$options = array();
		foreach ( $settings as $key => $section ) {
			if ( ! is_object( $section ) ) {
				continue;
			}
			$section->checked = true;
			if ( empty( $section->fields ) || ( ! is_object( $section->fields ) && ! is_array( $section->fields ) ) ) {
				continue;
			}
			foreach ( $section->fields as $field ) {
				if ( is_object( $field ) && isset( $field->type ) ) {
					$admin->wplegalpages_page_sections_settings_save( $field, $answers );
					$options = array_merge( $options, $admin->wplegalpages_page_sections_clauses_save( $field ), array( $key => true ) );
				}
			}
		}

		$general = get_option( 'lp_general' );
		$general = is_array( $general ) ? $general : array();
		$locale  = ( isset( $general['language'] ) && is_string( $general['language'] ) && '' !== $general['language'] ) ? $general['language'] : determine_locale();
		if ( ! preg_match( '/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]+){0,2}$/', $locale ) ) {
			$locale = 'en_US';
		}
		$updated = gmdate( 'F j, Y' );

		// Only what the template uses leaves the site.
		$content = self::fetch_content(
			$options,
			array(
				'domain'       => $values['domain'],
				'business'     => $values['business'],
				'trading'      => $values['trading'],
				'email'        => $values['email'],
				'last_updated' => $updated,
				'language'     => $locale,
			),
			$locale
		);
		if ( '' === $content ) {
			return new WP_Error( 'remote_failed' );
		}

		// Everything is saved from here on. The content is slashed because wp_insert_post() unslashes it.
		if ( $page ) {
			$pid = wp_update_post(
				array(
					'ID'           => $page->ID,
					'post_content' => wp_slash( $content ),
				),
				true
			);
		} else {
			$pid = wp_insert_post(
				array(
					'post_title'   => wp_slash( __( 'Privacy Policy', 'wplegalpages' ) ),
					'post_content' => wp_slash( $content ),
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_author'  => get_current_user_id(),
				),
				true
			);
		}
		if ( is_wp_error( $pid ) || ! $pid ) {
			return new WP_Error( 'save_failed' );
		}

		if ( ! $page ) {
			update_post_meta( $pid, 'is_legal', 'yes' );
			update_post_meta( $pid, 'legal_page_type', self::POLICY );
			update_option( self::PAGE_OPTION, $pid );
			WP_Legal_Pages_Admin::wplegalpages_set_policy_version( $pid, self::POLICY );
		}
		update_post_meta( $pid, self::SETTINGS_META, $settings );
		update_post_meta( $pid, self::OPTIONS_META, $options );

		$general['last_updated'] = $updated;
		if ( empty( $general['language'] ) ) {
			$general['language'] = $locale;
		}
		update_option( 'lp_general', array_merge( $general, $values ) );

		update_option(
			self::OPTION,
			array(
				'status'       => 'completed',
				'current_step' => 'policy',
				'updated_at'   => time(),
			),
			false
		);

		return array( 'url' => (string) get_edit_post_link( $pid, 'raw' ) );
	}

	/**
	 * A settings tree for POLICY as objects, or null when it isn't one (missing, or another format).
	 *
	 * @param mixed $value Saved or fetched tree.
	 * @return object|null
	 */
	private static function to_settings_tree( $value ) {
		if ( empty( $value ) || ( ! is_array( $value ) && ! is_object( $value ) ) ) {
			return null;
		}
		$tree = json_decode( wp_json_encode( $value ) );

		return ( is_object( $tree ) && isset( $tree->general_information->fields ) && is_object( $tree->general_information->fields ) ) ? $tree : null;
	}

	/**
	 * POLICY's default settings tree from the cache, or null. Never asks the API.
	 *
	 * @return object|null
	 */
	private static function get_cached_schema() {
		if ( null === self::$schema_body ) {
			$body              = get_transient( self::SCHEMA_TRANSIENT );
			self::$schema_body = is_string( $body ) ? $body : '';
		}

		// A fresh copy each time: generate() changes the tree it's given.
		return '' === self::$schema_body ? null : self::to_settings_tree( json_decode( self::$schema_body ) );
	}

	/**
	 * POLICY's default settings tree, from the cache or else the API (then cached for a day). Null when the
	 * API can't be reached; that also holds off the background request for a quarter of an hour.
	 *
	 * @return object|null
	 */
	private static function get_schema() {
		$tree = self::get_cached_schema();
		if ( $tree ) {
			return $tree;
		}

		$response = wp_remote_get( WPLEGAL_API_URL . 'get_standard_privacy_policy', array( 'timeout' => 10 ) ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get, WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- vip_safe_wp_remote_get() only exists on VIP hosting; the API can take longer than 3 seconds.
		$body     = ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) ? wp_remote_retrieve_body( $response ) : '';
		$tree     = '' === $body ? null : self::to_settings_tree( json_decode( $body ) );
		if ( $tree ) {
			set_transient( self::SCHEMA_TRANSIENT, $body, DAY_IN_SECONDS );
			delete_transient( self::SCHEMA_BACKOFF_TRANSIENT );
			self::$schema_body = $body;
		} else {
			set_transient( self::SCHEMA_BACKOFF_TRANSIENT, 1, 15 * MINUTE_IN_SECONDS );
		}

		return $tree;
	}

	/**
	 * The policy's content from the API (block markup), or '' when it can't be had. The API doesn't escape
	 * the values it puts into its templates, so the result is filtered like post content from an author.
	 *
	 * @param array  $options    Clauses: field id => true.
	 * @param array  $lp_general Business details the template uses.
	 * @param string $locale     Policy language.
	 * @return string
	 */
	private static function fetch_content( $options, $lp_general, $locale ) {
		$response = wp_remote_post(
			WPLEGAL_API_URL . 'get_content',
			array(
				'timeout' => 15, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- the API can take longer than 3 seconds to build the policy.
				'body'    => array(
					'page'       => self::POLICY,
					'options'    => $options,
					'lp_general' => $lp_general,
					'lang'       => $locale,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$content = json_decode( wp_remote_retrieve_body( $response ) );

		return is_string( $content ) ? trim( wp_kses_post( $content ) ) : '';
	}
}
