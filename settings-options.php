<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The Mailer's settings screen (Unyson+ → Extensions → Mailer → Settings): the send method,
 * the SMTP server and the From name and address, the same fields a contact form shows under
 * Settings → Mailer. Both save to fw_ext_settings_options:mailer, so either place edits them.
 */
$type    = fw()->backend->option_type( 'mailer' );
$options = $type instanceof FW_Option_Type_Mailer ? $type->get_settings_page_options() : array();
