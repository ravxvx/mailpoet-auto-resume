<?php
/**
 * Plugin Name:       MailPoet Auto-Resume
 * Description:       When MailPoet pauses sending after an error (for example the SMTP provider's daily limit), resume it automatically after a chosen number of hours. Settings, status and history: Tools → MailPoet Auto-Resume.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            SmartSite.ie
 * Author URI:        https://smartsite.ie
 * License:           GPL-2.0-or-later
 * Text Domain:       mailpoet-auto-resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * MailPoet auto-resume: when MailPoet pauses sending after an error (e.g. the SMTP provider's daily limit),
 * resume it by itself after a chosen number of hours. Settings and status: Tools → MailPoet Auto-Resume.
 */
function mpar_opts() {
	return wp_parse_args( (array) get_option( 'mpar_ar', array() ), array( 'on' => 1, 'hours' => 24 ) );
}

function mpar_log() {
	$cls = '\MailPoet\Mailer\MailerLog';
	if ( ! class_exists( $cls ) || ! method_exists( $cls, 'getMailerLog' ) ) {
		return null;
	}
	$log = call_user_func( array( $cls, 'getMailerLog' ) );
	return is_array( $log ) ? $log : array();
}

function mpar_resume( $reason ) {
	$cls = '\MailPoet\Mailer\MailerLog';
	if ( ! class_exists( $cls ) || ! method_exists( $cls, 'resumeSending' ) ) {
		return false;
	}
	$log = mpar_log();
	call_user_func( array( $cls, 'resumeSending' ) );
	delete_option( 'mpar_paused_at' );
	$hist   = (array) get_option( 'mpar_resumed', array() );
	$hist[] = array(
		'at'     => time(),
		'how'    => $reason,
		'error'  => isset( $log['error']['error_message'] ) ? substr( wp_strip_all_tags( (string) $log['error']['error_message'] ), 0, 200 ) : '',
	);
	update_option( 'mpar_resumed', array_slice( $hist, -20 ), false );
	return true;
}

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mpar_check' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'mpar_check' );
	}
} );
add_action( 'mpar_check', 'mpar_check' );
function mpar_check() {
	$log = mpar_log();
	if ( null === $log ) {
		return;
	}
	$paused = isset( $log['status'] ) && 'paused' === $log['status'];
	if ( ! $paused ) {
		delete_option( 'mpar_paused_at' );
		return;
	}
	$since = (int) get_option( 'mpar_paused_at' );
	if ( ! $since ) {
		update_option( 'mpar_paused_at', time(), false );
		return;
	}
	$o = mpar_opts();
	if ( $o['on'] && time() - $since >= (int) $o['hours'] * HOUR_IN_SECONDS ) {
		mpar_resume( 'auto' );
	}
}

add_action( 'admin_menu', function () {
	add_management_page( 'MailPoet Auto-Resume', 'MailPoet Auto-Resume', 'manage_options', 'mailpoet-auto-resume', 'mpar_page' );
} );

add_action( 'admin_post_mpar_save', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mpar_save' ) ) {
		wp_die( 'Not allowed.' );
	}
	$hours = (int) ( $_POST['hours'] ?? 24 ); // phpcs:ignore
	update_option( 'mpar_ar', array( 'on' => empty( $_POST['on'] ) ? 0 : 1, 'hours' => in_array( $hours, array( 1, 2, 3, 6, 12, 24, 48 ), true ) ? $hours : 24 ), false ); // phpcs:ignore
	$msg = 'saved';
	if ( ! empty( $_POST['resume_now'] ) ) { // phpcs:ignore
		$msg = mpar_resume( 'manual' ) ? 'resumed' : 'nomp';
	}
	wp_safe_redirect( admin_url( 'tools.php?page=mailpoet-auto-resume&msg=' . $msg ) );
	exit;
} );

function mpar_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$o      = mpar_opts();
	$log    = mpar_log();
	$paused = is_array( $log ) && isset( $log['status'] ) && 'paused' === $log['status'];
	$since  = (int) get_option( 'mpar_paused_at' );
	$fmt    = function ( $t ) {
		return $t ? wp_date( 'D j M Y, H:i', $t ) : '–';
	};
	$msgs = array( 'saved' => 'Settings saved.', 'resumed' => 'Sending resumed.', 'nomp' => 'MailPoet is not active.' );
	$m    = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
	?>
	<div class="wrap">
		<h1>MailPoet Auto-Resume</h1>
		<?php if ( isset( $msgs[ $m ] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msgs[ $m ] ); ?></p></div><?php endif; ?>
		<p>When MailPoet pauses sending after an error (for example when the SMTP provider's daily limit is reached), this resumes it automatically after the time you choose. Checked every hour.</p>

		<h2>Status</h2>
		<table class="widefat striped" style="max-width:720px">
			<tbody>
			<?php if ( null === $log ) : ?>
				<tr><td colspan="2">MailPoet is not active.</td></tr>
			<?php else : ?>
				<tr><th style="width:220px">Sending</th><td><?php echo $paused ? '<strong style="color:#b32d2e">Paused</strong>' : '<strong style="color:#2f5f2c">Running</strong>'; ?></td></tr>
				<?php if ( $paused ) : ?>
					<tr><th>Error</th><td><?php echo esc_html( isset( $log['error']['error_message'] ) ? wp_strip_all_tags( (string) $log['error']['error_message'] ) : '–' ); ?></td></tr>
					<tr><th>Noticed paused at</th><td><?php echo esc_html( $since ? $fmt( $since ) : 'not yet (next hourly check)' ); ?></td></tr>
					<tr><th>Will resume at</th><td><?php echo esc_html( ! $o['on'] ? 'never (auto-resume is off)' : ( $since ? $fmt( $since + (int) $o['hours'] * HOUR_IN_SECONDS ) : 'about ' . (int) $o['hours'] . ' h after the next check' ) ); ?></td></tr>
				<?php endif; ?>
				<tr><th>Next check</th><td><?php echo esc_html( $fmt( (int) wp_next_scheduled( 'mpar_check' ) ) ); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>

		<h2>Settings</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mpar_save">
			<?php wp_nonce_field( 'mpar_save' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Auto-resume</th><td><label><input type="checkbox" name="on" value="1" <?php checked( $o['on'] ); ?>> Resume sending automatically</label></td></tr>
				<tr><th scope="row"><label for="mpar-hours">Resume after</label></th><td>
					<select id="mpar-hours" name="hours">
						<?php foreach ( array( 1, 2, 3, 6, 12, 24, 48 ) as $h ) : ?>
							<option value="<?php echo (int) $h; ?>" <?php selected( (int) $o['hours'], $h ); ?>><?php echo (int) $h; ?> <?php echo 1 === $h ? 'hour' : 'hours'; ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">For a daily sending limit choose 24 hours.</p>
				</td></tr>
			</table>
			<p>
				<?php submit_button( 'Save settings', 'primary', 'save', false ); ?>
				<?php if ( $paused ) : ?>&nbsp; <button type="submit" name="resume_now" value="1" class="button">Save and resume sending now</button><?php endif; ?>
			</p>
		</form>

		<h2>Recent resumes</h2>
		<?php $hist = array_reverse( (array) get_option( 'mpar_resumed', array() ) ); ?>
		<?php if ( ! $hist ) : ?>
			<p>None yet.</p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:720px"><thead><tr><th>When</th><th>How</th><th>Error before resuming</th></tr></thead><tbody>
			<?php foreach ( $hist as $h ) : ?>
				<tr><td><?php echo esc_html( $fmt( (int) ( $h['at'] ?? 0 ) ) ); ?></td><td><?php echo esc_html( 'manual' === ( $h['how'] ?? 'auto' ) ? 'Manual' : 'Automatic' ); ?></td><td><?php echo esc_html( (string) ( $h['error'] ?? '' ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'mpar_check' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=mailpoet-auto-resume' ) ) . '">Settings</a>' );
	return $links;
} );
