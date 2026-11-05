<?php
/**
 * Email notifications for backup events (v2.0.12).
 *
 * @file class-wp2pcloudnotifier.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

use Throwable;

/**
 * Sends the "backup completed" / "backup failed" emails the user opted into on the
 * settings page. Every public method is a no-op unless the matching option is on, and
 * nothing in here may ever throw into the state machine: a mail problem must never
 * turn a finished backup into a failed one.
 */
class WP2PcloudNotifier {

	/**
	 * Transient that throttles failure emails to one per hour. A backup that is stuck in a
	 * retry loop would otherwise send one email per tick.
	 */
	private const FAIL_THROTTLE_KEY = 'wp2pcl_notify_fail_sent';

	/**
	 * Recipient: the stored address, or the site admin email when none is stored / valid.
	 *
	 * @return string Empty when no usable address exists.
	 */
	public static function recipient(): string {
		$stored = trim( (string) wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_EMAIL, '' ) );
		if ( '' !== $stored && is_email( $stored ) ) {
			return $stored;
		}
		$admin = (string) get_option( 'admin_email', '' );

		return is_email( $admin ) ? $admin : '';
	}

	/**
	 * Is the "backup completed" email switched on?
	 *
	 * @return bool
	 */
	public static function wants_success(): bool {
		return '1' === (string) wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_ON_SUCCESS, '0' );
	}

	/**
	 * Is the "backup failed" email switched on?
	 *
	 * @return bool
	 */
	public static function wants_failure(): bool {
		return '1' === (string) wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_ON_FAIL, '0' );
	}

	/**
	 * A backup finished and every archive was saved on pCloud.
	 *
	 * @param string   $mode          'manual' or 'auto'.
	 * @param string[] $files         Archive names that were uploaded.
	 * @param int      $total_bytes   Their combined size (0 when unknown).
	 * @param string[] $pruned        Backup folders removed by the retention rule, if any.
	 *
	 * @return void
	 */
	public static function backup_succeeded( string $mode, array $files, int $total_bytes, array $pruned = array() ): void {

		if ( ! self::wants_success() ) {
			return;
		}

		$lines   = array();
		$lines[] = sprintf( 'The %s backup of %s finished successfully.', ( 'auto' === $mode ? 'scheduled' : 'manual' ), self::site_label() );
		$lines[] = '';
		$lines[] = 'Finished at: ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC';
		$lines[] = 'Archives uploaded: ' . count( $files ) . ( $total_bytes > 0 ? ' (' . size_format( $total_bytes, 1 ) . ')' : '' );
		foreach ( $files as $file ) {
			$lines[] = '  - ' . $file;
		}
		$lines[] = 'Stored in pCloud under: /' . PCLOUD_BACKUP_DIR . '/';
		if ( ! empty( $pruned ) ) {
			$lines[] = '';
			$lines[] = 'Old backups removed by your retention setting: ' . implode( ', ', $pruned );
		}

		self::send( '[' . self::site_label() . '] Backup completed', $lines );
	}

	/**
	 * A backup stopped and will not be retried by the plugin.
	 *
	 * @param string $reason One-line, human-readable cause.
	 *
	 * @return void
	 */
	public static function backup_failed( string $reason ): void {

		if ( ! self::wants_failure() ) {
			return;
		}

		// At most one failure email per hour, whatever happens in between.
		if ( false !== get_transient( self::FAIL_THROTTLE_KEY ) ) {
			wp2pclouddebugger::log( 'notifier: failure email suppressed (one already sent this hour): ' . $reason );
			return;
		}
		set_transient( self::FAIL_THROTTLE_KEY, time(), HOUR_IN_SECONDS );

		$lines   = array();
		$lines[] = 'The backup of ' . self::site_label() . ' did not complete.';
		$lines[] = '';
		$lines[] = 'Time: ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC';
		$lines[] = 'Reason: ' . $reason;
		$lines[] = '';
		$lines[] = 'Open the pCloud Backup page in your WordPress admin and press the small "debug" button for the full log.';

		self::send( '[' . self::site_label() . '] Backup FAILED', $lines );
	}

	/**
	 * Site name with URL, for subjects and bodies.
	 *
	 * @return string
	 */
	private static function site_label(): string {
		$name = trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
		$url  = (string) get_bloginfo( 'url' );

		return '' !== $name ? $name . ' (' . $url . ')' : $url;
	}

	/**
	 * Deliver one plain-text email. Logs the outcome; never throws.
	 *
	 * @param string   $subject Subject line.
	 * @param string[] $lines   Body lines.
	 *
	 * @return void
	 */
	private static function send( string $subject, array $lines ): void {

		$to = self::recipient();
		if ( '' === $to ) {
			wp2pclouddebugger::log( 'notifier: no valid recipient address, email not sent' );
			return;
		}

		$lines[] = '';
		$lines[] = 'Settings: ' . admin_url( 'admin.php?page=wp2pcloud_settings' );
		$lines[] = '-- pCloud WP Backup ' . PCLOUD_PLUGIN_VERSION;

		try {
			$sent = wp_mail( $to, $subject, implode( "\n", $lines ), array( 'Content-Type: text/plain; charset=UTF-8' ) );
			wp2pclouddebugger::log( 'notifier: "' . $subject . '" to ' . $to . ' - ' . ( $sent ? 'sent' : 'wp_mail() returned false' ) );
		} catch ( Throwable $e ) {
			wp2pclouddebugger::log( 'notifier: wp_mail() threw: ' . $e->getMessage() );
		}
	}
}
