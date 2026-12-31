<?php
/**
 * Onboarding wizard markup.
 *
 * Printed by WP_Legal_Pages_Onboarding_Wizard::render(), which sets $is_connected, $current_step, $details,
 * $questions, $answers, $questions_pending and $auto_open. It must be in the page HTML before wp-legalpages-admin-revamp.js runs: that script binds the
 * Connect button (.api-connect-to-account-btn) on load.
 *
 * @package Wplegalpages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set by WP_Legal_Pages_Onboarding_Wizard::render().
 *
 * @var bool   $is_connected
 * @var string $current_step
 * @var array  $details
 * @var array  $questions
 * @var array  $answers
 * @var bool   $questions_pending
 * @var bool   $auto_open
 */

$wplp_wizard_labels = array(
	'connect' => __( 'Connect', 'wplegalpages' ),
	'policy'  => __( 'Generate policy', 'wplegalpages' ),
);
$wplp_wizard_fields = array(
	'domain'   => array(
		'label'        => __( 'Domain Name', 'wplegalpages' ),
		'type'         => 'text',
		'autocomplete' => 'url',
		'attrs'        => ' inputmode="url" spellcheck="false" autocapitalize="off"',
		'required'     => true,
		'wide'         => true,
	),
	'business' => array(
		'label'        => __( 'Business Name', 'wplegalpages' ),
		'type'         => 'text',
		'autocomplete' => 'organization',
	),
	'trading'  => array(
		'label'        => __( 'DBA/Trading Name', 'wplegalpages' ),
		'type'         => 'text',
		'autocomplete' => 'off',
	),
	'phone'    => array(
		'label'        => __( 'Phone', 'wplegalpages' ),
		'type'         => 'tel',
		'autocomplete' => 'tel',
	),
	'email'    => array(
		'label'        => __( 'Email', 'wplegalpages' ),
		'type'         => 'email',
		'autocomplete' => 'email',
		'attrs'        => ' spellcheck="false"',
		'required'     => true,
	),
);
$wplp_wizard_domain = wp_parse_url( home_url(), PHP_URL_HOST );

// Inline icons, so the wizard needs no extra requests.
$wplp_wizard_icon_globe = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.5 2.6 3.8 5.8 3.8 9.5s-1.3 6.9-3.8 9.5c-2.5-2.6-3.8-5.8-3.8-9.5s1.3-6.9 3.8-9.5z"/></svg>';
$wplp_wizard_icon_check = '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 6.2l2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
$wplp_wizard_site_row   = static function ( $connected ) use ( $wplp_wizard_icon_globe, $wplp_wizard_domain ) {
	?>
	<div class="wplp-wizard-site">
		<span class="wplp-wizard-site-icon"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
		<span class="wplp-wizard-site-name"><?php echo esc_html( $wplp_wizard_domain ); ?></span>
		<?php if ( $connected ) : ?>
			<span class="wplp-wizard-badge is-connected"><?php esc_html_e( 'Connected', 'wplegalpages' ); ?></span>
		<?php else : ?>
			<span class="wplp-wizard-badge"><?php esc_html_e( 'Not Connected', 'wplegalpages' ); ?></span>
		<?php endif; ?>
	</div>
	<?php
};
?>
<dialog id="wplp-onboarding-wizard" class="wplp-wizard" aria-label="<?php esc_attr_e( 'Legal Pages setup', 'wplegalpages' ); ?>">
	<div class="wplp-wizard-header">
		<img class="wplp-wizard-logo" src="<?php echo esc_url( WPL_LITE_PLUGIN_URL . 'admin/images/WPLPCompliancePlatformWhite.png' ); ?>" alt="<?php esc_attr_e( 'WPLP Compliance Platform', 'wplegalpages' ); ?>"><?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
		<a class="wplp-wizard-help" href="https://wplegalpages.com/docs/wplp-docs/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Help', 'wplegalpages' ); ?></a>
	</div>

	<div class="wplp-wizard-main">
		<div class="wplp-wizard-nav">
			<?php // The current step has aria-current; the CSS marks the steps before it as done. ?>
			<ol class="wplp-wizard-stepper">
				<?php foreach ( WP_Legal_Pages_Onboarding_Wizard::STEPS as $wplp_wizard_i => $wplp_wizard_step ) : ?>
					<li class="wplp-wizard-stepper-item" data-step="<?php echo esc_attr( $wplp_wizard_step ); ?>"<?php echo $wplp_wizard_step === $current_step ? ' aria-current="step"' : ''; ?>>
						<span class="wplp-wizard-stepper-dot">
							<span class="wplp-wizard-stepper-num"><?php echo esc_html( $wplp_wizard_i + 1 ); ?></span>
							<?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</span>
						<span class="wplp-wizard-stepper-label"><?php echo esc_html( $wplp_wizard_labels[ $wplp_wizard_step ] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ol>
			<button type="button" class="wplp-wizard-exit">
				<?php esc_html_e( 'Exit Setup', 'wplegalpages' ); ?>
				<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M9 3L3 9M3 3l6 6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
			</button>
		</div>

		<?php // Step outlet: a later Vue bundle can mount here. ?>
		<div class="wplp-wizard-outlet">

			<?php // Step 1: Connect. A connected site starts on step 2 and has no way back, so it never needs this; skipping it closes the wizard. ?>
			<?php if ( ! $is_connected ) : ?>
				<section class="wplp-wizard-step" data-step="connect"<?php echo 'connect' === $current_step ? '' : ' hidden'; ?>>
					<div class="wplp-wizard-card">
						<div class="wplp-wizard-art" aria-hidden="true">
							<span class="wplp-wizard-tile"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
							<span class="wplp-wizard-dots"><i></i><i></i><i></i></span>
							<span class="wplp-wizard-link-badge">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M10 13a5 5 0 007.5.5l3-3a5 5 0 00-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 00-7.5-.5l-3 3a5 5 0 007 7l1.7-1.7"/></svg>
							</span>
							<span class="wplp-wizard-dots"><i></i><i></i><i></i></span>
							<span class="wplp-wizard-tile wplp-wizard-tile-wplp"><span class="wplp-wizard-tile-mark"></span></span>
						</div>

						<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Connect your WPLP account', 'wplegalpages' ); ?></h1>
						<p class="wplp-wizard-lead"><?php esc_html_e( 'Connect this site to create your legal pages and manage them from one place.', 'wplegalpages' ); ?></p>

						<?php $wplp_wizard_site_row( false ); ?>

						<ul class="wplp-wizard-benefits">
							<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Create a privacy policy, terms of use, DMCA notice and CCPA page for free.', 'wplegalpages' ); ?></li>
							<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Enter your business details once. WPLP adds them to every page.', 'wplegalpages' ); ?></li>
							<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Manage your site from one login. Paid plans cover 3 to 100 sites.', 'wplegalpages' ); ?></li>
						</ul>

						<div class="wplp-wizard-actions">
							<?php // .api-connect-to-account-btn: wp-legalpages-admin-revamp.js runs the existing sign-in. .gdpr-signup makes it open the signup page, which links to login; the login page doesn't link to signup. ?>
							<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-connect api-connect-to-account-btn gdpr-signup"><?php esc_html_e( 'Connect your WPLP account', 'wplegalpages' ); ?></button>
							<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-skip"><?php esc_html_e( 'Skip for now', 'wplegalpages' ); ?></button>
						</div>
					</div>
				</section>
			<?php endif; ?>

			<?php // Step 2: Generate policy, only once connected. Page 1: business details; page 2: policy questions. Both are saved by Generate. ?>
			<?php if ( $is_connected ) : ?>
				<section class="wplp-wizard-step" data-step="policy"<?php echo 'policy' === $current_step ? '' : ' hidden'; ?>>
					<div class="wplp-wizard-card wplp-wizard-card-start">
						<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Create your privacy policy', 'wplegalpages' ); ?></h1>
						<p class="wplp-wizard-lead"><?php esc_html_e( 'Answer a few questions and WPLP will create a Privacy Policy for you.', 'wplegalpages' ); ?></p>

						<?php $wplp_wizard_site_row( true ); ?>

						<hr class="wplp-wizard-divider">

						<?php // novalidate: the script shows its own messages; the server checks again on Generate. Next saves nothing. ?>
						<form class="wplp-wizard-page wplp-wizard-details" data-page="1" novalidate>
							<?php // Hidden (with Next disabled) while the "Couldn't load" screen below shows. ?>
							<div class="wplp-wizard-details-body">
								<h2 class="wplp-wizard-subtitle" tabindex="-1"><?php esc_html_e( 'Your business details', 'wplegalpages' ); ?></h2>
								<p class="wplp-wizard-desc"><?php esc_html_e( 'These details appear in your policy. You only enter them once.', 'wplegalpages' ); ?></p>

								<div class="wplp-wizard-fields">
									<?php foreach ( $wplp_wizard_fields as $wplp_wizard_key => $wplp_wizard_field ) : ?>
										<?php $wplp_wizard_id = 'wplp-wizard-' . $wplp_wizard_key; ?>
										<div class="wplp-wizard-field<?php echo empty( $wplp_wizard_field['wide'] ) ? '' : ' is-wide'; ?>">
											<label class="wplp-wizard-label" for="<?php echo esc_attr( $wplp_wizard_id ); ?>">
												<?php echo esc_html( $wplp_wizard_field['label'] ); ?>
												<?php if ( ! empty( $wplp_wizard_field['required'] ) ) : ?>
													<span class="wplp-wizard-required"><?php esc_html_e( '(required)', 'wplegalpages' ); ?></span>
												<?php endif; ?>
											</label>
											<input class="wplp-wizard-input" id="<?php echo esc_attr( $wplp_wizard_id ); ?>" name="<?php echo esc_attr( $wplp_wizard_key ); ?>" type="<?php echo esc_attr( $wplp_wizard_field['type'] ); ?>" value="<?php echo esc_attr( $details[ $wplp_wizard_key ] ); ?>" maxlength="<?php echo esc_attr( WP_Legal_Pages_Onboarding_Wizard::DETAIL_FIELDS[ $wplp_wizard_key ] ); ?>" autocomplete="<?php echo esc_attr( $wplp_wizard_field['autocomplete'] ); ?>" aria-describedby="<?php echo esc_attr( $wplp_wizard_id ); ?>-error"<?php echo empty( $wplp_wizard_field['required'] ) ? '' : ' required'; ?><?php echo $wplp_wizard_field['attrs'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attributes. ?>>
											<p class="wplp-wizard-field-error" id="<?php echo esc_attr( $wplp_wizard_id ); ?>-error" hidden></p>
										</div>
									<?php endforeach; ?>
								</div>
							</div>

							<?php // The policy's questions couldn't be had from the API (see the script's loadQuestions()). ?>
							<div class="wplp-wizard-load-error" hidden>
								<span class="wplp-wizard-tile wplp-wizard-load-error-icon" aria-hidden="true">
									<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M2 2l20 20"/><path d="M5.8 8.1A5 5 0 007 18h10.2M20.8 16.6A4 4 0 0017.5 10h-1.3A7 7 0 009.6 5.4"/></svg>
								</span>
								<h2 class="wplp-wizard-load-error-title" tabindex="-1"><?php esc_html_e( 'We couldn’t load the questions', 'wplegalpages' ); ?></h2>
								<p class="wplp-wizard-load-error-text"><?php esc_html_e( 'We couldn’t reach the WPLP server. Wait a minute and try again. The details you already saved are safe.', 'wplegalpages' ); ?></p>
								<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-retry">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 12a8 8 0 11-2.3-5.6"/><path d="M20 4v4.5h-4.5"/></svg>
									<?php esc_html_e( 'Try Again', 'wplegalpages' ); ?>
								</button>
								<a class="wplp-wizard-support" href="https://wplegalpages.com/contact-us/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact Support', 'wplegalpages' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'wplegalpages' ); ?></span></a>
							</div>

							<div class="wplp-wizard-footer">
								<?php // Only with the "Couldn't load" screen: closes the wizard, like Exit Setup. ?>
								<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-skip-now" hidden><?php esc_html_e( 'Skip for Now', 'wplegalpages' ); ?></button>
								<span class="wplp-wizard-page-count"><?php esc_html_e( 'Step 1 of 2', 'wplegalpages' ); ?></span>
								<button type="submit" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-next">
									<?php esc_html_e( 'Next', 'wplegalpages' ); ?>
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true" focusable="false"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
								</button>
							</div>
						</form>

						<?php // Page 2: the policy's questions. Generate sends both pages; see WP_Legal_Pages_Onboarding_Wizard::ajax_generate(). ?>
						<form class="wplp-wizard-page wplp-wizard-sections" data-page="2" novalidate hidden>
							<h2 class="wplp-wizard-subtitle" tabindex="-1"><?php esc_html_e( 'What your site collects', 'wplegalpages' ); ?></h2>
							<p class="wplp-wizard-desc"><?php esc_html_e( 'Your answers decide what goes in your policy.', 'wplegalpages' ); ?></p>

							<div class="wplp-wizard-alert" role="alert" hidden></div>

							<?php // data-questions="pending": none cached yet; the script fetches them when the wizard opens, and page 2 can't be shown until it has. ?>
							<div class="wplp-wizard-questions"<?php echo $questions_pending ? ' data-questions="pending"' : ''; ?>>
								<?php if ( ! $questions_pending ) : ?>
									<?php echo WP_Legal_Pages_Onboarding_Wizard::render_questions( $questions, $answers ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in partials/wplp-onboarding-wizard-questions.php. ?>
								<?php endif; ?>
							</div>

							<div class="wplp-wizard-footer">
								<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-back"><?php esc_html_e( 'Back', 'wplegalpages' ); ?></button>
								<span class="wplp-wizard-page-count"><?php esc_html_e( 'Step 2 of 2', 'wplegalpages' ); ?></span>
								<?php // Saves both pages, creates the page and opens it in the block editor. ?>
								<button type="submit" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-generate">
									<?php esc_html_e( 'Generate & preview', 'wplegalpages' ); ?>
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true" focusable="false"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
								</button>
							</div>
						</form>
					</div>
				</section>
			<?php endif; ?>

		</div>
	</div>

	<?php if ( ! $is_connected ) : ?>
		<?php // "Skip connection?" confirmation. It dims everything below the header. ?>
		<dialog class="wplp-wizard-skip-dialog" role="alertdialog" aria-labelledby="wplp-wizard-skip-title" aria-describedby="wplp-wizard-skip-desc">
			<div class="wplp-wizard-modal">
				<span class="wplp-wizard-modal-icon" aria-hidden="true">
					<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M10.3 3.9L2.4 17.6A2 2 0 004.1 20.6h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/><path d="M12 9v4.5M12 17h.01"/></svg>
				</span>
				<h2 class="wplp-wizard-modal-title" id="wplp-wizard-skip-title"><?php esc_html_e( 'Skip setting up a connection?', 'wplegalpages' ); ?></h2>
				<p class="wplp-wizard-modal-text" id="wplp-wizard-skip-desc"><?php esc_html_e( 'Without a connection, you will not be able to use premium features. Are you sure you want to skip?', 'wplegalpages' ); ?></p>
				<div class="wplp-wizard-modal-actions">
					<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-skip-confirm"><?php esc_html_e( 'Yes, skip connection', 'wplegalpages' ); ?></button>
					<?php // The safe choice gets focus when the dialog opens. ?>
					<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-skip-cancel" autofocus><?php esc_html_e( 'No, go back and connect', 'wplegalpages' ); ?></button>
				</div>
			</div>
		</dialog>
	<?php endif; ?>
</dialog>
<?php
if ( $auto_open ) {
	// Open it as soon as it's parsed, so the screen behind never shows first.
	wp_print_inline_script_tag( 'document.getElementById("wplp-onboarding-wizard").showModal();' );
}
