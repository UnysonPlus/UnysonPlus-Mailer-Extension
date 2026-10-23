<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * AI Assistant ability for the Mailer: the sender identity only.
 *
 *   mailer-sender  read, and optionally set, the From name and address every site email uses
 *                  (form notifications, CRM confirmations, campaigns)
 *
 * Deliberately NOT here: the send method and SMTP credentials. A password must never pass through an
 * AI conversation, so the person enters SMTP details on the Mailer screen themselves.
 */

if ( ! function_exists( 'fw_ext_mailer_ai_register' ) ) :

	function fw_ext_mailer_ai_register() {
		if ( ! function_exists( 'fw_ai_register_ability' ) || ! fw_ext( 'mailer' ) ) {
			return;
		}

		fw_ai_register_ability( 'mailer-sender', array(
			'label'       => __( 'Set the email sender', 'fw' ),
			'description' => 'Reads, and when given sets, the From name and From address on every email the site sends (form notifications, newsletter confirmations, campaigns). Call with no input to read. Use an address on the site\'s own domain where possible. Also reports the send method: WordPress mail by default; SMTP (recommended on a live site so emails do not land in spam) is set up by the owner on the Mailer screen, never through this ability. Undo with undo_change.',
			'input'       => array(
				'from_name'    => array( 'type' => 'string' ),
				'from_address' => array( 'type' => 'string' ),
			),
			'permission'  => 'manage_options',
			'idempotent'  => true,
			'execute'     => 'fw_ext_mailer_ai_sender',
		) );
	}
	add_action( 'fw_ai_assistant_register_abilities', 'fw_ext_mailer_ai_register' );

	/**
	 * @param array $in
	 * @return array|WP_Error
	 */
	function fw_ext_mailer_ai_sender( $in ) {
		$mailer  = fw_ext( 'mailer' );
		$in      = (array) $in;
		$changes = array();

		if ( isset( $in['from_name'] ) ) {
			$changes['from_name'] = sanitize_text_field( (string) $in['from_name'] );
		}
		if ( isset( $in['from_address'] ) ) {
			$address = sanitize_email( (string) $in['from_address'] );
			if ( '' !== (string) $in['from_address'] && ! is_email( $address ) ) {
				return new WP_Error( 'fw_mailer_ai_address', 'from_address is not a valid email address. Nothing was changed.' );
			}
			$changes['from_address'] = $address;
		}

		$rev = 0;
		if ( $changes ) {
			$rev = ! function_exists( 'fw_ai_snapshot' ) ? 0 : fw_ai_snapshot( array( 'options' => array( 'fw_ext_settings_options:mailer' ) ), 'unysonplus/mailer-sender', 'Changed the email sender' );
			foreach ( $changes as $k => $v ) {
				fw_set_db_ext_settings_option( 'mailer', 'general/' . $k, $v );
			}
		}

		$method = (string) $mailer->get_db_settings_option( 'method' );

		return array(
			'ok'               => true,
			'message'          => $changes ? 'Changed: ' . implode( ', ', array_keys( $changes ) ) . '.' : 'No change; current sender below.',
			'from_name'        => (string) $mailer->get_db_settings_option( 'general/from_name' ),
			'from_address'     => (string) $mailer->get_db_settings_option( 'general/from_address' ),
			'send_method'      => '' !== $method ? $method : 'wpmail (default)',
			'configured'       => (bool) $mailer->is_configured(),
			'undo_revision_id' => $rev,
		);
	}
endif;
