<?php if (!defined('FW')) die('Forbidden');

class FW_Extension_Mailer extends FW_Extension
{
	private $is_configured_cache = null;

	/**
	 * @var FW_Ext_Mailer_Send_Method[]
	 */
	private $send_methods;

	/**
	 * @internal
	 */
	protected function _init()
	{
		// AI Assistant ability (only registered while that extension is active).
		require_once dirname(__FILE__) . '/includes/ai-abilities.php';

		if (is_admin()) {
			add_action(
				'fw_extension_settings_form_render:'. $this->get_name(),
				array($this, '_action_extension_settings_form_render')
			);
		}

		// The settings also govern wp_mail(), so WordPress's own email (and every extension that
		// calls wp_mail, such as the CRM) goes out the same way. Early priority: a dedicated SMTP
		// plugin or a more specific sender (a CRM sender profile) still wins.
		add_action('phpmailer_init', array($this, '_action_phpmailer_init'), 5);
		add_filter('wp_mail_from', array($this, '_filter_wp_mail_from'), 5);
		add_filter('wp_mail_from_name', array($this, '_filter_wp_mail_from_name'), 5);
	}

	/**
	 * Whether the saved settings should apply to wp_mail().
	 *
	 * @return bool
	 */
	private function handles_wp_mail()
	{
		/** Filters whether the Mailer settings apply to every wp_mail() email (default true). */
		return (bool) apply_filters('fw_ext_mailer_handle_wp_mail', true);
	}

	/**
	 * @internal Send wp_mail() through the SMTP server when SMTP is the chosen, working method.
	 * @param object $phpmailer
	 */
	public function _action_phpmailer_init($phpmailer)
	{
		if (!$this->handles_wp_mail() || 'smtp' !== (string) $this->get_db_settings_option('method')) {
			return;
		}
		$smtp = $this->get_send_method('smtp');
		if (!$smtp) {
			return;
		}
		$conf = $smtp->prepare_settings_options_values($this->get_db_settings_option('smtp'));
		if (is_wp_error($conf)) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $conf['host'];
		$phpmailer->Port       = $conf['port'];
		$phpmailer->SMTPSecure = $conf['secure'];
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = $conf['username'];
		$phpmailer->Password   = $conf['password'];
	}

	/**
	 * @internal The Mailer's From address replaces WordPress's default (wordpress@yourdomain) only.
	 * @param string $from
	 * @return string
	 */
	public function _filter_wp_mail_from($from)
	{
		$address = trim((string) $this->get_db_settings_option('general/from_address'));
		if ($this->handles_wp_mail() && is_email($address) && 0 === stripos((string) $from, 'wordpress@')) {
			return $address;
		}
		return $from;
	}

	/**
	 * @internal The Mailer's From name replaces WordPress's default ("WordPress") only.
	 * @param string $name
	 * @return string
	 */
	public function _filter_wp_mail_from_name($name)
	{
		$custom = trim((string) $this->get_db_settings_option('general/from_name'));
		if ($this->handles_wp_mail() && '' !== $custom && 'WordPress' === (string) $name) {
			return $custom;
		}
		return $name;
	}

	/**
	 * @internal
	 */
	public function _action_extension_settings_form_render()
	{
		// Show only the chosen send method's fields, as the form's Mailer tab does.
		wp_enqueue_script('jquery');
		wp_add_inline_script(
			'jquery',
			'jQuery(function($){var $s=$("select[data-select-method]");$s.on("change",function(){$(".fw-backend-options-group[data-method]").hide().filter("[data-method=\\""+this.value+"\\"]").show();}).trigger("change");});'
		);
	}

	/**
	 * @param string $to
	 * @param string $subject
	 * @param string $message
	 * @param array $data 'reply_to', 'cc', 'bcc', 'from_name'
	 * @param array $settings Use this settings instead of db settings | Since 1.2.7
	 * @return array {status: 0, message: '...'}
	 */
	public function send($to, $subject, $message, $data = array(), $settings = array())
	{
		if (empty($settings)) {
			$settings = $this->get_db_settings_option();
		}

		if (!is_array($settings)) {
			$settings = array();
		}

		$send_method = $this->get_send_method($this->method_or_default($settings['method'] ?? ''));

		if (!$send_method) {
			return array(
				'status'  => 0,
				'message' => __('Invalid send method', 'fw')
			);
		}

		if (is_wp_error(
			$send_method_configuration = $send_method->prepare_settings_options_values(
				fw_akg($send_method->get_id(), $settings)
			)
		)) {
			return array(
				'status'  => 0,
				'message' => $send_method_configuration->get_error_message()
			);
		}

		$email = new FW_Ext_Mailer_Email();
		$email->set_to($to);
		$email->set_subject($subject);
		$email->set_body($message);

		// A sender name for this one email (e.g. a form's "From name"); the address stays the site's.
		if (!empty($data['from_name'])) {
			$email->set_from_name((string) $data['from_name']);
		}
		if (!empty($data['reply_to']) && method_exists($email, 'set_reply_to')) {
			$email->set_reply_to($data['reply_to']);
		}
		if (!empty($data['cc'])) {
			foreach ($data['cc'] as $_address => $_name) {
				$email->add_cc($_address, $_name);
			}
		}
		if (!empty($data['bcc'])) {
			foreach ($data['bcc'] as $_address => $_name) {
				$email->add_bcc($_address, $_name);
			}
		}
		if (!empty($data['attachments']) && method_exists($email, 'set_attachments')) {
			$email->set_attachments($data['attachments']);
		}

		/**
		 * Filters the email object just before it is dispatched by the mailer send method.
		 *
		 * @since 1.2.10
		 */
		$email = apply_filters('fw_ext_mailer_before_send', $email);

		$result = $send_method->send(
			$email,
			fw_akg($send_method->get_id(), $settings),
			$data
		);

		return is_wp_error($result)
			? array(
				'status'  => 0,
				'message' => $result->get_error_message()
			)
			: array(
				'status'  => 1,
				'message' => __('The message has been successfully sent!', 'fw')
			);
	}

	/**
	 * Check if extension settings options are valid
	 * @return bool
	 */
	public function is_configured()
	{
		if (is_null($this->is_configured_cache)) {
			$send_method = $this->get_send_method(
				$this->method_or_default((string) $this->get_db_settings_option('method'))
			);

			if ($send_method) {
				$this->is_configured_cache = !is_wp_error(
					$send_method->prepare_settings_options_values(
						$this->get_db_settings_option($send_method->get_id())
					)
				);
			} else {
				$this->is_configured_cache = false;
			}
		}

		return $this->is_configured_cache;
	}

	/**
	 * A site or form that never chose a send method uses WordPress mail, which needs no settings,
	 * so a new site's forms can send instead of failing with "Invalid send method".
	 *
	 * @param string $method_id
	 * @return string
	 */
	private function method_or_default($method_id)
	{
		$method_id = (string) $method_id;

		/** Filters the send method used when none has been chosen (default: WordPress mail). */
		return $method_id !== '' ? $method_id : (string) apply_filters('fw_ext_mailer_default_method', 'wpmail');
	}

	public function get_send_methods()
	{
		if (empty($this->send_methods)) {
			require_once dirname(__FILE__) . '/includes/classes/class-fw-ext-mailer-email.php';
			require_once dirname(__FILE__) . '/includes/classes/class-fw-ext-mailer-send-method.php';

			$this->send_methods = array();
			/** Filters the available mailer send methods, letting listeners register additional delivery backends. */
			foreach (apply_filters('fw_ext_mailer_send_methods', array()) as $send_method) {
				$this->send_methods[ $send_method->get_id() ] = $send_method;
			}
		}

		return $this->send_methods;
	}

	public function get_send_method($method_id)
	{
		$this->get_send_methods(); // init cache

		if (isset($this->send_methods[$method_id])) {
			return $this->send_methods[$method_id];
		} else {
			return null;
		}
	}
}
