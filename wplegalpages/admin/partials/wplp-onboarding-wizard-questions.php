<?php
/**
 * Onboarding wizard, step 2 page 2: the policy's questions.
 *
 * Printed by WP_Legal_Pages_Onboarding_Wizard::render_questions(), on the page and in answer to
 * wplp_lp_wizard_questions (which swaps in the API's questions). Labels may come from the API: everything
 * is escaped here.
 *
 * @package Wplegalpages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set by WP_Legal_Pages_Onboarding_Wizard::render_questions().
 *
 * @var array $questions As WP_Legal_Pages_Onboarding_Wizard::questions().
 * @var array $answers   As WP_Legal_Pages_Onboarding_Wizard::get_answers().
 */

foreach ( $questions as $wplp_wizard_qid => $wplp_wizard_question ) :
	$wplp_wizard_is_radio = 'radio' === $wplp_wizard_question['type'];
	// Radio groups carry the error (they're what the server checks); its id is the group's name.
	$wplp_wizard_error_id = 'wplp-wizard-' . ( $wplp_wizard_is_radio ? $wplp_wizard_question['name'] : $wplp_wizard_qid ) . '-error';
	?>
	<fieldset class="wplp-wizard-question" data-question="<?php echo esc_attr( $wplp_wizard_qid ); ?>"<?php echo $wplp_wizard_is_radio ? ' data-group="' . esc_attr( $wplp_wizard_question['name'] ) . '" aria-describedby="' . esc_attr( $wplp_wizard_error_id ) . '"' : ''; ?>>
		<legend class="wplp-wizard-label"><?php echo esc_html( $wplp_wizard_question['label'] ); ?></legend>
		<?php foreach ( $wplp_wizard_question['choices'] as $wplp_wizard_cid => $wplp_wizard_choice ) : ?>
			<label class="wplp-wizard-choice">
				<?php if ( $wplp_wizard_is_radio ) : ?>
					<input type="radio" name="<?php echo esc_attr( $wplp_wizard_question['name'] ); ?>" value="<?php echo esc_attr( $wplp_wizard_choice['value'] ); ?>"<?php checked( ! empty( $answers[ $wplp_wizard_cid ] ) ); ?>>
				<?php else : ?>
					<input type="checkbox" name="<?php echo esc_attr( $wplp_wizard_cid ); ?>" value="1"<?php checked( ! empty( $answers[ $wplp_wizard_cid ] ) ); ?>>
				<?php endif; ?>
				<span><?php echo esc_html( $wplp_wizard_choice['label'] ); ?></span>
			</label>
		<?php endforeach; ?>
		<?php if ( $wplp_wizard_is_radio ) : ?>
			<p class="wplp-wizard-field-error" id="<?php echo esc_attr( $wplp_wizard_error_id ); ?>" aria-live="polite" hidden></p>
		<?php endif; ?>
	</fieldset>
	<?php
endforeach;
