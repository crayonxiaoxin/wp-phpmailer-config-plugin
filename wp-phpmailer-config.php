<?php
/**
 * Plugin Name: WP PHPMailer Config
 * Description: Configure WordPress PHPMailer (From email/name and optional SMTP) to customize outgoing sender.
 * Version: 1.0.0
 * Author: Cursor AI
 * License: GPLv2 or later
 * Text Domain: wp-phpmailer-config
 */

if (!defined('ABSPATH')) {
	exit;
}

define('WPCFG_OPTION_KEY', 'wpcfg_phpmailer_options');

function wpcfg_default_options() {
	return array(
		'force_from'      => 1,
		'from_email'      => '',
		'from_name'       => '',
		'return_path'     => '',

		'smtp_enabled'    => 0,
		'smtp_host'       => '',
		'smtp_port'       => 465,
		'smtp_secure'     => 'tls', // '', 'tls', 'ssl'
		'smtp_auth'       => 1,
		'smtp_username'   => '',
		'smtp_password'   => '',
	);
}

function wpcfg_get_options() {
	$opts = get_option(WPCFG_OPTION_KEY, array());
	if (!is_array($opts)) {
		$opts = array();
	}
	return array_merge(wpcfg_default_options(), $opts);
}

function wpcfg_sanitize_options($input) {
	$defaults = wpcfg_default_options();
	$out = array();

	$out['force_from'] = !empty($input['force_from']) ? 1 : 0;

	$from_email = isset($input['from_email']) ? sanitize_email($input['from_email']) : '';
	$out['from_email'] = $from_email;

	$from_name = isset($input['from_name']) ? sanitize_text_field($input['from_name']) : '';
	$out['from_name'] = $from_name;

	$return_path = isset($input['return_path']) ? sanitize_email($input['return_path']) : '';
	$out['return_path'] = $return_path;

	$out['smtp_enabled'] = !empty($input['smtp_enabled']) ? 1 : 0;
	$out['smtp_host'] = isset($input['smtp_host']) ? sanitize_text_field($input['smtp_host']) : '';
	$out['smtp_port'] = isset($input['smtp_port']) ? max(1, min(65535, intval($input['smtp_port']))) : intval($defaults['smtp_port']);

	$secure = isset($input['smtp_secure']) ? sanitize_text_field($input['smtp_secure']) : $defaults['smtp_secure'];
	$secure = in_array($secure, array('', 'tls', 'ssl'), true) ? $secure : $defaults['smtp_secure'];
	$out['smtp_secure'] = $secure;

	$out['smtp_auth'] = !empty($input['smtp_auth']) ? 1 : 0;
	$out['smtp_username'] = isset($input['smtp_username']) ? sanitize_text_field($input['smtp_username']) : '';

	// Password is stored as-is to allow SMTP auth. Consider using a plugin-specific secret manager if needed.
	$out['smtp_password'] = isset($input['smtp_password']) ? (string) $input['smtp_password'] : '';

	return $out;
}

add_action('admin_menu', function () {
	add_options_page(
		__('PHPMailer Config', 'wp-phpmailer-config'),
		__('PHPMailer Config', 'wp-phpmailer-config'),
		'manage_options',
		'wpcfg-phpmailer-config',
		'wpcfg_render_settings_page'
	);
});

add_action('admin_init', function () {
	register_setting(
		'wpcfg_phpmailer_group',
		WPCFG_OPTION_KEY,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'wpcfg_sanitize_options',
			'default'           => wpcfg_default_options(),
		)
	);

	add_settings_section(
		'wpcfg_section_sender',
		__('Sender', 'wp-phpmailer-config'),
		function () {
			echo '<p>' . esc_html__('Customize the From email/name used by wp_mail().', 'wp-phpmailer-config') . '</p>';
		},
		'wpcfg-phpmailer-config'
	);

	add_settings_section(
		'wpcfg_section_smtp',
		__('SMTP (optional)', 'wp-phpmailer-config'),
		function () {
			echo '<p>' . esc_html__('If enabled, WordPress will send mail via your SMTP server.', 'wp-phpmailer-config') . '</p>';
		},
		'wpcfg-phpmailer-config'
	);
});

function wpcfg_render_settings_page() {
	if (!current_user_can('manage_options')) {
		return;
	}

	$opts = wpcfg_get_options();

	// Handle test email submission
	if (isset($_POST['wpcfg_send_test'])) {
		check_admin_referer('wpcfg_send_test_email');

		$to = isset($_POST['wpcfg_test_to']) ? sanitize_email(wp_unslash($_POST['wpcfg_test_to'])) : '';
		if (!$to || !is_email($to)) {
			add_settings_error('wpcfg_messages', 'wpcfg_test_invalid', __('Test email address is invalid.', 'wp-phpmailer-config'), 'error');
		} else {
			$subject = __('Test email from WordPress', 'wp-phpmailer-config');
			$body = sprintf(
				__("This is a test email sent at %s.\n\nIf you received this, your PHPMailer/SMTP settings are working.", 'wp-phpmailer-config'),
				wp_date('Y-m-d H:i:s')
			);
			$sent = wp_mail($to, $subject, $body);
			if ($sent) {
				add_settings_error('wpcfg_messages', 'wpcfg_test_sent', __('Test email sent successfully.', 'wp-phpmailer-config'), 'updated');
			} else {
				add_settings_error('wpcfg_messages', 'wpcfg_test_failed', __('Failed to send test email. Check your SMTP settings and server mail logs.', 'wp-phpmailer-config'), 'error');
			}
		}
	}

	settings_errors('wpcfg_messages');

	?>
	<div class="wrap">
		<h1><?php echo esc_html__('PHPMailer Config', 'wp-phpmailer-config'); ?></h1>

		<form method="post" action="options.php">
			<?php
			settings_fields('wpcfg_phpmailer_group');
			do_settings_sections('wpcfg-phpmailer-config');

			$option_name = WPCFG_OPTION_KEY;
			?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__('Force From', 'wp-phpmailer-config'); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr($option_name); ?>[force_from]" value="1" <?php checked(1, (int) $opts['force_from']); ?> />
							<?php echo esc_html__('Override the default From email/name for all wp_mail() calls.', 'wp-phpmailer-config'); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_from_email"><?php echo esc_html__('From Email', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<input id="wpcfg_from_email" type="email" class="regular-text" name="<?php echo esc_attr($option_name); ?>[from_email]" value="<?php echo esc_attr($opts['from_email']); ?>" placeholder="no-reply@example.com" />
						<p class="description"><?php echo esc_html__('Recommended: an address under your domain and properly set up with SPF/DKIM/DMARC.', 'wp-phpmailer-config'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_from_name"><?php echo esc_html__('From Name', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<input id="wpcfg_from_name" type="text" class="regular-text" name="<?php echo esc_attr($option_name); ?>[from_name]" value="<?php echo esc_attr($opts['from_name']); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_return_path"><?php echo esc_html__('Return-Path (optional)', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<input id="wpcfg_return_path" type="email" class="regular-text" name="<?php echo esc_attr($option_name); ?>[return_path]" value="<?php echo esc_attr($opts['return_path']); ?>" placeholder="bounces@example.com" />
						<p class="description"><?php echo esc_html__('If set, will be used as the envelope sender (bounce address) when possible.', 'wp-phpmailer-config'); ?></p>
					</td>
				</tr>
			</table>

			<hr />

			<h2><?php echo esc_html__('SMTP (optional)', 'wp-phpmailer-config'); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__('Enable SMTP', 'wp-phpmailer-config'); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr($option_name); ?>[smtp_enabled]" value="1" <?php checked(1, (int) $opts['smtp_enabled']); ?> />
							<?php echo esc_html__('Send all mail via SMTP.', 'wp-phpmailer-config'); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_smtp_host"><?php echo esc_html__('SMTP Host', 'wp-phpmailer-config'); ?></label></th>
					<td><input id="wpcfg_smtp_host" type="text" class="regular-text" name="<?php echo esc_attr($option_name); ?>[smtp_host]" value="<?php echo esc_attr($opts['smtp_host']); ?>" placeholder="smtp.example.com" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_smtp_port"><?php echo esc_html__('SMTP Port', 'wp-phpmailer-config'); ?></label></th>
					<td><input id="wpcfg_smtp_port" type="number" class="small-text" name="<?php echo esc_attr($option_name); ?>[smtp_port]" value="<?php echo esc_attr($opts['smtp_port']); ?>" min="1" max="65535" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_smtp_secure"><?php echo esc_html__('Encryption', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<select id="wpcfg_smtp_secure" name="<?php echo esc_attr($option_name); ?>[smtp_secure]">
							<option value="" <?php selected('', $opts['smtp_secure']); ?>><?php echo esc_html__('None', 'wp-phpmailer-config'); ?></option>
							<option value="tls" <?php selected('tls', $opts['smtp_secure']); ?>>TLS</option>
							<option value="ssl" <?php selected('ssl', $opts['smtp_secure']); ?>>SSL</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__('SMTP Auth', 'wp-phpmailer-config'); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr($option_name); ?>[smtp_auth]" value="1" <?php checked(1, (int) $opts['smtp_auth']); ?> />
							<?php echo esc_html__('Use username/password authentication.', 'wp-phpmailer-config'); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_smtp_username"><?php echo esc_html__('SMTP Username', 'wp-phpmailer-config'); ?></label></th>
					<td><input id="wpcfg_smtp_username" type="text" class="regular-text" name="<?php echo esc_attr($option_name); ?>[smtp_username]" value="<?php echo esc_attr($opts['smtp_username']); ?>" autocomplete="off" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpcfg_smtp_password"><?php echo esc_html__('SMTP Password', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<input id="wpcfg_smtp_password" type="password" class="regular-text" name="<?php echo esc_attr($option_name); ?>[smtp_password]" value="<?php echo esc_attr($opts['smtp_password']); ?>" autocomplete="new-password" />
						<p class="description"><?php echo esc_html__('Stored in wp_options (plain text). Ensure your database is secured.', 'wp-phpmailer-config'); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<hr />

		<h2><?php echo esc_html__('Send Test Email', 'wp-phpmailer-config'); ?></h2>
		<form method="post">
			<?php wp_nonce_field('wpcfg_send_test_email'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpcfg_test_to"><?php echo esc_html__('To', 'wp-phpmailer-config'); ?></label></th>
					<td>
						<input id="wpcfg_test_to" type="email" class="regular-text" name="wpcfg_test_to" value="<?php echo esc_attr(wp_get_current_user()->user_email); ?>" />
						<p class="description"><?php echo esc_html__('Send a test email using the current settings.', 'wp-phpmailer-config'); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(__('Send Test Email', 'wp-phpmailer-config'), 'secondary', 'wpcfg_send_test'); ?>
		</form>
	</div>
	<?php
}

add_filter('wp_mail_from', function ($from_email) {
	$opts = wpcfg_get_options();
	if (empty($opts['force_from'])) {
		return $from_email;
	}
	if (!empty($opts['from_email']) && is_email($opts['from_email'])) {
		return $opts['from_email'];
	}
	return $from_email;
}, 1000);

add_filter('wp_mail_from_name', function ($from_name) {
	$opts = wpcfg_get_options();
	if (empty($opts['force_from'])) {
		return $from_name;
	}
	if ($opts['from_name'] !== '') {
		return $opts['from_name'];
	}
	return $from_name;
}, 1000);

add_action('phpmailer_init', function ($phpmailer) {
	$opts = wpcfg_get_options();

	// Force From at PHPMailer level too (some plugins set headers directly).
	if (!empty($opts['force_from'])) {
		if (!empty($opts['from_email']) && is_email($opts['from_email'])) {
			$from_name = ($opts['from_name'] !== '') ? $opts['from_name'] : $phpmailer->FromName;
			try {
				$phpmailer->setFrom($opts['from_email'], $from_name, false);
			} catch (Exception $e) {
				// Ignore and let WP handle any errors.
			}
		}
	}

	// Return-Path / envelope sender (best effort; some hosts override).
	if (!empty($opts['return_path']) && is_email($opts['return_path'])) {
		$phpmailer->Sender = $opts['return_path'];
	}

	if (empty($opts['smtp_enabled'])) {
		return;
	}

	$host = trim((string) $opts['smtp_host']);
	if ($host === '') {
		return;
	}

	$phpmailer->isSMTP();
	$phpmailer->Host = $host;
	$phpmailer->Port = (int) $opts['smtp_port'];
	$phpmailer->SMTPAuth = !empty($opts['smtp_auth']);

	$secure = (string) $opts['smtp_secure'];
	if ($secure === 'tls' || $secure === 'ssl') {
		$phpmailer->SMTPSecure = $secure;
	} else {
		$phpmailer->SMTPSecure = '';
	}

	if (!empty($opts['smtp_auth'])) {
		$phpmailer->Username = (string) $opts['smtp_username'];
		$phpmailer->Password = (string) $opts['smtp_password'];
	}
});

