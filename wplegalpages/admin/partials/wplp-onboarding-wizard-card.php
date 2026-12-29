<?php
/**
 * Setup card on the plugin screens: shows how far the onboarding wizard got and opens it.
 *
 * Printed by WP_Legal_Pages_Onboarding_Wizard::render_card(). When the wizard changes step without a page
 * reload, its JS moves aria-current here too.
 *
 * @package Wplegalpages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set by WP_Legal_Pages_Onboarding_Wizard::render_card().
 *
 * @var bool   $is_connected
 * @var string $current_step
 * @var bool   $is_hidden
 */

$wplp_card_labels = array(
	'connect' => __( 'Connect', 'wplegalpages' ),
	'policy'  => __( 'Generate policy', 'wplegalpages' ),
);
?>
<section class="wplp-setup-card" aria-labelledby="wplp-setup-card-title"<?php echo $is_hidden ? ' hidden' : ''; ?>>
	<div class="wplp-setup-card-inner">
		<span class="wplp-setup-card-icon" aria-hidden="true">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17.5h3.5"/></svg>
		</span>

		<div class="wplp-setup-card-body">
			<h2 id="wplp-setup-card-title" class="wplp-setup-card-title"><?php esc_html_e( 'Finish setting up WPLP Legal Pages', 'wplegalpages' ); ?></h2>
			<p class="wplp-setup-card-text"><?php esc_html_e( 'You left the setup before it was finished. Complete the remaining steps to get WPLP Legal Pages fully set up on your site.', 'wplegalpages' ); ?></p>

			<?php // aria-current is the current step; the CSS marks the steps before it as done, except data-skipped (Connect, without a connection). ?>
			<ol class="wplp-setup-card-steps">
				<?php foreach ( self::STEPS as $wplp_card_i => $wplp_card_step ) : ?>
					<?php $wplp_card_skipped = 'connect' === $wplp_card_step && ! $is_connected; ?>
					<li class="wplp-setup-card-step" data-step="<?php echo esc_attr( $wplp_card_step ); ?>"<?php echo $wplp_card_step === $current_step ? ' aria-current="step"' : ''; ?><?php echo $wplp_card_skipped ? ' data-skipped' : ''; ?>>
						<span class="wplp-setup-card-dot">
							<span class="wplp-setup-card-num"><?php echo esc_html( $wplp_card_i + 1 ); ?></span>
							<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 6.2l2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</span>
						<span class="wplp-setup-card-label"><?php echo esc_html( $wplp_card_labels[ $wplp_card_step ] ); ?></span>
						<?php // For screen readers; the CSS only includes it for the steps before the current one. ?>
						<span class="wplp-setup-card-status"><span class="screen-reader-text"><?php echo $wplp_card_skipped ? esc_html__( '(skipped)', 'wplegalpages' ) : esc_html__( '(completed)', 'wplegalpages' ); ?></span></span>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>

		<button type="button" class="wplp-setup-card-btn wplp-wizard-start">
			<?php esc_html_e( 'Resume Setup', 'wplegalpages' ); ?>
			<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1.5 8h13M10 3.5L14.5 8 10 12.5"/></svg>
		</button>
	</div>
</section>
