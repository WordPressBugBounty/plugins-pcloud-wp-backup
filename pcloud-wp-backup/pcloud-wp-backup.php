<?php
/**
 * Pcloud WP Backup plugin
 *
 * @package pcloud_wp_backup
 * @author pCloud
 *
 * Plugin Name: pCloud WP Backup
 * Plugin URI: https://www.pcloud.com
 * Summary: pCloud WP Backup plugin
 * Description: pCloud WP Backup has been created to make instant backups of your blog and its data, regularly.
 * Version: 2.0.13
 * Requires PHP: 8.0
 * Author: pCloud
 * URI: https://www.pcloud.com
 * License: Copyright 2013-2023 - pCloud
 * This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License, version 2, as published by the Free Software Foundation.
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License along with this program; if not, write to the Free Software Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA 02110-1301 USA
 */

use Pcloud\Classes\wp2pclouddbbackup;
use Pcloud\Classes\wp2pclouddebugger;
use Pcloud\Classes\wp2pcloudfilebackup;
use Pcloud\Classes\wp2pcloudfilerestore;
use Pcloud\Classes\wp2pcloudfuncs;
use Pcloud\Classes\wp2pcloudlogger;
use Pcloud\Classes\WP2PcloudBackupException;
use Pcloud\Classes\WP2PcloudNotifier;
use Pcloud\Classes\WP2PcloudRatingPrompt;
use Pcloud\Classes\WP2PcloudRestoreException;
use Pcloud\Classes\WP2PcloudServerCheck;
use Pcloud\Classes\WP2PcloudUploadException;
use Pcloud\Classes\WP2PcloudZipAbortedException;

require plugin_dir_path( __FILE__ ) . 'Pcloud/class-autoloader.php';

if ( ! defined( 'PCLOUD_API_LOCATIONID' ) ) {
	define( 'PCLOUD_API_LOCATIONID', 'wp2pcl_api_locationid' );
}
if ( ! defined( 'PCLOUD_AUTH_KEY' ) ) {
	define( 'PCLOUD_AUTH_KEY', 'wp2pcl_auth' );
}
if ( ! defined( 'PCLOUD_AUTH_MAIL' ) ) {
	define( 'PCLOUD_AUTH_MAIL', 'wp2pcl_auth_mail' );
}
if ( ! defined( 'PCLOUD_SCHDATA_KEY' ) ) {
	define( 'PCLOUD_SCHDATA_KEY', 'wp2pcl_schdata' );
}
if ( ! defined( 'PCLOUD_SCHHOUR_FROM_KEY' ) ) {
	define( 'PCLOUD_SCHHOUR_FROM_KEY', 'wp2pcl_schhour_from' );
}
if ( ! defined( 'PCLOUD_SCHHOUR_TO_KEY' ) ) {
	define( 'PCLOUD_SCHHOUR_TO_KEY', 'wp2pcl_schhour_to' );
}
if ( ! defined( 'PCLOUD_SCHDATA_INCLUDE_MYSQL' ) ) {
	define( 'PCLOUD_SCHDATA_INCLUDE_MYSQL', 'wp2pcl_include_mysql' );
}
if ( ! defined( 'PCLOUD_EXCLUDE_FILES' ) ) {
	define( 'PCLOUD_EXCLUDE_FILES', 'wp2pcl_exclude_files' ); // Newline-separated paths/patterns relative to ABSPATH.
}
if ( ! defined( 'PCLOUD_EXCLUDE_TABLES' ) ) {
	define( 'PCLOUD_EXCLUDE_TABLES', 'wp2pcl_exclude_tables' ); // Newline-separated table names left out of the DB dump.
}
// v2.0.12 — retention (opt-in) and email notifications (opt-in).
if ( ! defined( 'PCLOUD_RETENTION_ENABLED' ) ) {
	define( 'PCLOUD_RETENTION_ENABLED', 'wp2pcl_retention_enabled' ); // '1' = delete old backup folders on pCloud after each successful backup.
}
if ( ! defined( 'PCLOUD_RETENTION_KEEP' ) ) {
	define( 'PCLOUD_RETENTION_KEEP', 'wp2pcl_retention_keep' ); // How many most-recent backups to keep (min 2).
}
if ( ! defined( 'PCLOUD_NOTIFY_EMAIL' ) ) {
	define( 'PCLOUD_NOTIFY_EMAIL', 'wp2pcl_notify_email' ); // Recipient; empty = the site admin email.
}
if ( ! defined( 'PCLOUD_NOTIFY_ON_FAIL' ) ) {
	define( 'PCLOUD_NOTIFY_ON_FAIL', 'wp2pcl_notify_on_fail' ); // '1' = email when a backup fails.
}
if ( ! defined( 'PCLOUD_NOTIFY_ON_SUCCESS' ) ) {
	define( 'PCLOUD_NOTIFY_ON_SUCCESS', 'wp2pcl_notify_on_success' ); // '1' = email when a backup completes.
}
if ( ! defined( 'PCLOUD_OPERATION' ) ) {
	define( 'PCLOUD_OPERATION', 'wp2pcl_operation' );
}
// v2.0.13 — what earlier backups and restores taught us about this server, see WP2PcloudServerCheck.
if ( ! defined( 'PCLOUD_SERVER_FACTS' ) ) {
	define( 'PCLOUD_SERVER_FACTS', 'wp2pcl_server_facts' );
}
if ( ! defined( 'PCLOUD_HAS_ACTIVITY' ) ) {
	define( 'PCLOUD_HAS_ACTIVITY', 'wp2pcl_has_activity' );
}
if ( ! defined( 'PCLOUD_LOG' ) ) {
	define( 'PCLOUD_LOG', 'wp2pcl_logs' );
}
if ( ! defined( 'PCLOUD_DBG_LOG' ) ) {
	define( 'PCLOUD_DBG_LOG', 'wp2pcl_dbg_logs' );
}
if ( ! defined( 'PCLOUD_NOTIFICATIONS' ) ) {
	define( 'PCLOUD_NOTIFICATIONS', 'wp2pcl_notifications' );
}
if ( ! defined( 'PCLOUD_LAST_BACKUPDT' ) ) {
	define( 'PCLOUD_LAST_BACKUPDT', 'wp2pcl_last_backupdt' );
}
if ( ! defined( 'PCLOUD_QUOTA' ) ) {
	define( 'PCLOUD_QUOTA', 'wp2pcl_quota' );
}
if ( ! defined( 'PCLOUD_USEDQUOTA' ) ) {
	define( 'PCLOUD_USEDQUOTA', 'wp2pcl_usedquota' );
}
if ( ! defined( 'PCLOUD_MAX_NUM_FAILURES_NAME' ) ) {
	define( 'PCLOUD_MAX_NUM_FAILURES_NAME', 'wp2pcl_max_num_failures' );
}
if ( ! defined( 'PCLOUD_ASYNC_UPDATE_VAL' ) ) {
	define( 'PCLOUD_ASYNC_UPDATE_VAL', 'wp2pcl_async_upd_item' );
}
if ( ! defined( 'PCLOUD_BACKUP_FILE_INDEX' ) ) {
	define( 'PCLOUD_BACKUP_FILE_INDEX', 'wp2pcl_backup_file_index' );
}
if ( ! defined( 'PCLOUD_OAUTH_CLIENT_ID' ) ) {
	define( 'PCLOUD_OAUTH_CLIENT_ID', 'beFbFDM0paj' );
}
if ( ! defined( 'PCLOUD_TEMP_DIR' ) ) {
	$backup_dir = rtrim( WP_CONTENT_DIR, '/' ) . '/pcloud_tmp';
	define( 'PCLOUD_TEMP_DIR', $backup_dir );
}
if ( ! defined( 'PCLOUD_DEBUG' ) ) {
	define( 'PCLOUD_DEBUG', false );
}
if ( ! defined( 'PCLOUD_PLUGIN_MIN_PHP_VERSION' ) ) {
	define( 'PCLOUD_PLUGIN_MIN_PHP_VERSION', '8.0' );
}
if ( ! defined( 'PCLOUD_PLUGIN_VERSION' ) ) {
	// Single source of truth for the running version: drives the upgrade routine and the
	// cache-busting `ver` on our JS/CSS. Keep in sync with the `Version:` header above.
	define( 'PCLOUD_PLUGIN_VERSION', '2.0.13' );
}

// The maximum number of failures allowed.
$max_num_failures = 1800;

// Cron event args — must be identical everywhere we schedule, check, or clear init_autobackup.
// WordPress matches cron events by BOTH hook name AND args. The original code used array(false)
// but some call sites omitted it, causing wp_next_scheduled() to return false even when the
// event existed. This constant ensures every call site agrees.
if ( ! defined( 'PCLOUD_CRON_ARGS' ) ) {
	define( 'PCLOUD_CRON_ARGS', serialize( array( false ) ) );
}
/**
 * Helper — returns the cron args array. Using a function because define() can't hold arrays
 * directly on PHP < 8.1 in all contexts, and we want a single source of truth.
 */
function wp2pcl_cron_args(): array {
	return array( false );
}

/**
 * Raise the HTTP timeout for pCloud API calls, which otherwise give up after 5-10 sec.
 *
 * Two things changed in 2.0.8:
 *
 * 1. **Scoped to pCloud.** This is a global filter — it previously lengthened the
 *    timeout of every `wp_remote_*` call made by WordPress, any theme and any other
 *    plugin, for as long as this plugin was active. It now only applies to our own
 *    API hosts.
 * 2. **180s -> 60s.** Many hosts cap a request at around 120s (php-fpm
 *    `request_terminate_timeout`), which a 180s HTTP timeout outlives: the worker is
 *    killed before the call can time out, be retried and logged. A ceiling below the
 *    common cap means we handle the failure instead of dying from it. Chunk uploads
 *    are unaffected — `write()` passes its own explicit `timeout` in `$args`, which
 *    takes precedence over this filter.
 *
 * @param mixed  $timeout Current timeout in seconds.
 * @param string $url     Request URL (passed by WP core).
 *
 * @return int
 * @noinspection PhpUnused
 */
function pcl_wb_bkup_timeout_extend( $timeout = 5, string $url = '' ): int {

	// Only touch our own traffic. Anything else keeps WordPress's own timeout.
	if ( '' !== $url && ! str_contains( $url, 'pcloud.com' ) ) {
		return intval( $timeout );
	}

	$pcl_timeout = intval( apply_filters( 'pcloud_http_timeout', 60 ) );

	return ( $pcl_timeout > 0 ) ? $pcl_timeout : 60;
}

add_filter( 'http_request_timeout', 'pcl_wb_bkup_timeout_extend', 10, 2 );

$sitename = preg_replace( '/http(s?):\/\//', '', get_bloginfo( 'url' ) );
$sitename = str_replace( '.', '_', $sitename );

define( 'PCLOUD_BACKUP_DIR', 'WORDPRESS_BACKUPS/' . strtoupper( $sitename ) );

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$plugin_path_base = __DIR__;

$num_failures = wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME );
if ( empty( $num_failures ) ) {
	wp2pcloudfuncs::set_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, $max_num_failures );
}

$backup_file_index = wp2pcloudfuncs::get_stored_val( PCLOUD_BACKUP_FILE_INDEX );
if ( empty( $backup_file_index ) ) {
	$backup_file_index = time();
	wp2pcloudfuncs::set_stored_val( PCLOUD_BACKUP_FILE_INDEX, $backup_file_index );
}

/**
 * This function creates a menu item
 *
 * @return void
 * @noinspection PhpUnused
 */
function backup_to_pcloud_admin_menu(): void {
	$img_url = rtrim( plugins_url( '/assets/img/logo_16.png', __FILE__ ) );
	add_menu_page( 'WP2pCloud', 'pCloud Backup', 'administrator', 'wp2pcloud_settings', 'wp2pcloud_display_settings', $img_url );
}

/**
 * This function handles all ajax request sent back to the plugin
 *
 * @throws Exception Standart exception will be thrown.
 * @noinspection PhpUnused
 */
function wp2pcl_ajax_process_request(): void {

	global $sitename;

	try {
		wp2pcl_ajax_process_request_inner();
	} catch ( \Pcloud\Classes\WP2PcloudBackupException $e ) {
		wp2pcl_backup_aborted( array( 'mode' => 'manual' ), $e->getMessage() );
		echo wp_json_encode( array(
			'status'   => 90,
			'message'  => 'Backup failed: ' . $e->getMessage(),
			'sitename' => $sitename,
		) );
	} catch ( \Pcloud\Classes\WP2PcloudRestoreException $e ) {
		wp2pclouddebugger::log( 'ajax: restore exception caught: ' . $e->getMessage() );
		wp2pcloudfuncs::set_operation();
		echo wp_json_encode( array(
			'status'   => 91,
			'message'  => 'Restore failed: ' . $e->getMessage(),
			'sitename' => $sitename,
		) );
	}
	die();
}

/**
 * GET a pCloud API endpoint and decode the JSON reply, retrying transport failures.
 *
 * v2.0.12: `restore_archive()` used to call `getfilelink` once per file and silently
 * dropped any file whose call failed, so a single transient network error produced a
 * partial restore (site files without the database, or a missing archive) that still
 * ended with "Backup - restored!". Seen in the integration suite's `slow` scenario.
 *
 * @param string $url      Full API URL (with access_token).
 * @param string $what     Short label for the debug log.
 * @param int    $attempts Attempts before giving up (filter `pcloud_api_get_attempts`).
 *
 * @return object|null Decoded reply with `result === 0`, or null when every attempt failed.
 */
function wp2pcl_pcloud_api_get( string $url, string $what, int $attempts = 3 ): ?object {
	$attempts = max( 1, intval( apply_filters( 'pcloud_api_get_attempts', $attempts ) ) );
	// Metadata calls answer in well under a second; 20 s each keeps three attempts plus the
	// pauses (~64 s) inside a 120-s php-fpm request even when every one of them hangs.
	// An explicit `timeout` wins over the 60-s `http_request_timeout` filter.
	for ( $try = 1; $try <= $attempts; $try++ ) {
		$response = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
		} else {
			$r = json_decode( (string) wp_remote_retrieve_body( $response ) );
			if ( is_object( $r ) && property_exists( $r, 'result' ) && 0 === intval( $r->result ) ) {
				return $r;
			}
			$err = is_object( $r ) && property_exists( $r, 'error' ) ? 'pCloud: ' . $r->error . ' (' . intval( $r->result ?? -1 ) . ')' : 'HTTP ' . intval( wp_remote_retrieve_response_code( $response ) ) . ', unreadable reply';
			// A definite API answer (bad file id, expired token) does not get better by retrying.
			if ( is_object( $r ) && property_exists( $r, 'result' ) && 0 !== intval( $r->result ) ) {
				wp2pclouddebugger::log( $what . ' - ' . $err );
				return null;
			}
		}
		wp2pclouddebugger::log( $what . ' - attempt ' . $try . '/' . $attempts . ' failed: ' . $err . ( $try < $attempts ? '; retrying' : '' ) );
		if ( $try < $attempts ) {
			sleep( 2 );
		}
	}
	return null;
}

/**
 * Inner body of the AJAX handler. Kept separate so top-level `wp2pcl_ajax_process_request`
 * can uniformly catch typed backup/restore exceptions and reset state, instead of each
 * deep call site having to die() on its own.
 *
 * @return void
 * @throws Exception
 */
function wp2pcl_ajax_process_request_inner(): void {

	global $sitename;

	$result = array(
		'status'  => 1, // 0: OK, 1+: error
		'message' => '',
	);

	$m = isset( $_GET['method'] ) ? sanitize_text_field( wp_unslash( $_GET['method'] ) ) : false;

	$dbg_mode = false;
	if ( isset( $_GET['dbg'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['dbg'] ) ) ) {
		$dbg_mode = true;
	}

	// Authorization gate for every AJAX method below. The wp_ajax_pcloudbackup hook only
	// guarantees the requester is logged in; is_admin() in admin-ajax context is NOT a
	// capability check. Without this, a subscriber-level user could reach state-changing
	// branches such as start_backup and unlink_acc (CVE-2026-14503). The plugin is
	// administrator-only (see the admin menu capability), so require that here too.
	if ( ! current_user_can( 'administrator' ) ) {
		$result['status']   = 15;
		$result['msg']      = '<p>You do not have permission to perform this action.</p>';
		$result['sitename'] = $sitename;

		echo wp_json_encode( $result );

		return;
	}

	if ( 'unlink_acc' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		wp2pcloudfuncs::set_stored_val( PCLOUD_AUTH_KEY, '' );
		wp2pcloudfuncs::set_stored_val( PCLOUD_AUTH_MAIL, '' );
		wp2pcloudfuncs::set_stored_val( PCLOUD_QUOTA, '1' );
		wp2pcloudfuncs::set_stored_val( PCLOUD_USEDQUOTA, '1' );
		wp2pcloudfuncs::set_stored_val( PCLOUD_API_LOCATIONID, '1' );
		wp2pcloudfuncs::set_stored_val( PCLOUD_SCHDATA_INCLUDE_MYSQL, '1' );

		$result['status'] = 0;

	} elseif ( 'set_with_mysql' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		$withmysql = isset( $_POST['wp2pcl_withmysql'] ) ? '1' : '0';

		wp2pcloudfuncs::set_stored_val( PCLOUD_SCHDATA_INCLUDE_MYSQL, $withmysql );

		$result['status'] = 0;

	} elseif ( 'set_exclusions' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// File / folder patterns: one per line, relative to the WordPress root.
		$files_raw = isset( $_POST['wp2pcl_exclude_files'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wp2pcl_exclude_files'] ) ) : '';
		$patterns  = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $files_raw ) as $line ) {
			$line = wp2pcloudfuncs::normalize_exclude_pattern( (string) $line );
			if ( '' === $line || '..' === $line || str_contains( $line, '../' ) || preg_match( '/^[*?\/]+$/', $line ) ) {
				continue; // Empty, path-escaping, or "exclude everything" entries are dropped.
			}
			$patterns[] = $line;
		}
		$patterns = array_values( array_unique( $patterns ) );

		// Database tables: checkbox list of existing table names.
		$tables = array();
		if ( isset( $_POST['wp2pcl_exclude_tables'] ) ) {
			$raw_tables = wp_unslash( $_POST['wp2pcl_exclude_tables'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each item sanitised below.
			$raw_tables = is_array( $raw_tables ) ? $raw_tables : preg_split( '/\r\n|\r|\n|,/', (string) $raw_tables );
			foreach ( array_map( 'sanitize_text_field', (array) $raw_tables ) as $table ) {
				$table = trim( (string) $table );
				if ( preg_match( '/^[A-Za-z0-9_$\-]+$/', $table ) ) {
					$tables[] = $table;
				}
			}
		}
		$tables = array_values( array_unique( $tables ) );

		wp2pcloudfuncs::set_stored_val( PCLOUD_EXCLUDE_FILES, implode( "\n", $patterns ) );
		wp2pcloudfuncs::set_stored_val( PCLOUD_EXCLUDE_TABLES, implode( "\n", $tables ) );

		wp2pclouddebugger::log( 'set_exclusions() - ' . count( $patterns ) . ' file pattern(s), ' . count( $tables ) . ' table(s)' );

		$result['status']         = 0;
		$result['exclude_files']  = $patterns;
		$result['exclude_tables'] = $tables;

	} elseif ( 'set_extras' === $m ) {

		// v2.0.12: retention + email notification settings. Auto-saved on change, like the
		// exclusions block.
		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// Checkboxes only arrive when ticked.
		$retention_enabled = ( isset( $_POST['wp2pcl_retention_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['wp2pcl_retention_enabled'] ) ) ) ? '1' : '0';
		$notify_on_fail    = ( isset( $_POST['wp2pcl_notify_on_fail'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['wp2pcl_notify_on_fail'] ) ) ) ? '1' : '0';
		$notify_on_success = ( isset( $_POST['wp2pcl_notify_on_success'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['wp2pcl_notify_on_success'] ) ) ) ? '1' : '0';

		$retention_keep = isset( $_POST['wp2pcl_retention_keep'] ) ? intval( sanitize_text_field( wp_unslash( $_POST['wp2pcl_retention_keep'] ) ) ) : 10;
		$retention_keep = max( 2, min( 999, $retention_keep ) ); // Never fewer than two backups on pCloud.

		// sanitize_email() strips an invalid address down to '', so judge validity on the raw input.
		$notify_email_raw = isset( $_POST['wp2pcl_notify_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wp2pcl_notify_email'] ) ) ) : '';
		$notify_email     = sanitize_email( $notify_email_raw );
		$email_invalid    = false;
		if ( '' !== $notify_email_raw && ( '' === $notify_email || ! is_email( $notify_email ) ) ) {
			$notify_email  = '';
			$email_invalid = true;
		}

		wp2pcloudfuncs::set_stored_val( PCLOUD_RETENTION_ENABLED, $retention_enabled );
		wp2pcloudfuncs::set_stored_val( PCLOUD_RETENTION_KEEP, $retention_keep );
		wp2pcloudfuncs::set_stored_val( PCLOUD_NOTIFY_EMAIL, $notify_email );
		wp2pcloudfuncs::set_stored_val( PCLOUD_NOTIFY_ON_FAIL, $notify_on_fail );
		wp2pcloudfuncs::set_stored_val( PCLOUD_NOTIFY_ON_SUCCESS, $notify_on_success );

		wp2pclouddebugger::log( 'set_extras() - retention=' . $retention_enabled . ' keep=' . $retention_keep . ' notify_fail=' . $notify_on_fail . ' notify_success=' . $notify_on_success . ' email=' . ( '' !== $notify_email ? 'custom' : 'admin' ) );

		$result['status']            = 0;
		$result['retention_enabled'] = $retention_enabled;
		$result['retention_keep']    = $retention_keep;
		$result['notify_email']      = $notify_email;
		$result['notify_on_fail']    = $notify_on_fail;
		$result['notify_on_success'] = $notify_on_success;
		$result['email_invalid']     = $email_invalid;

	} elseif ( 'get_download_link' === $m ) {

		// v2.0.12: direct download links for one backup. Up to 2.0.11 the Download button was
		// a hard-coded my.pcloud.com "#folder=…" deep link: the fragment is lost across the
		// pCloud login redirect, so a browser that was not already logged in landed on
		// "Explore", and EU accounts were sent to the US web app. Links expire, so they are
		// fetched on click. A backup folder yields one forced-download link per archive
		// (`files`); pCloud's getziplink is not available to OAuth tokens ("Log in required",
		// verified 2026-11-04), so there is no single-ZIP-of-the-folder option.
		if ( ! isset( $_GET['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		$folder_id = isset( $_GET['folder_id'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['folder_id'] ) ) ) : 0;
		$file_id   = isset( $_GET['file_id'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['file_id'] ) ) ) : 0;

		$authkey = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
		$apiep   = 'https://' . wp2pcloudfuncs::get_api_ep_hostname();
		$web_app = ( 2 === intval( wp2pcloudfuncs::get_stored_val( PCLOUD_API_LOCATIONID, '1' ) ) ) ? 'https://e.pcloud.com/' : 'https://my.pcloud.com/';

		if ( $folder_id > 0 ) {

			$result['web_url'] = $web_app . '#page=filemanager&folder=' . $folder_id;
			$result['status']  = 66;
			$result['msg']     = '<p>Could not prepare the download links.</p>';
			$result['files']   = array();

			$response = wp_remote_get( $apiep . '/listfolder?folderid=' . $folder_id . '&access_token=' . $authkey );
			if ( is_array( $response ) && ! is_wp_error( $response ) ) {
				$l = json_decode( wp_remote_retrieve_body( $response ) );
				if ( is_object( $l ) && property_exists( $l, 'result' ) && 0 === intval( $l->result )
					&& property_exists( $l, 'metadata' ) && property_exists( $l->metadata, 'contents' ) && is_array( $l->metadata->contents ) ) {
					foreach ( $l->metadata->contents as $item ) {
						if ( ! is_object( $item ) || ! empty( $item->isfolder ) || ! isset( $item->name, $item->fileid ) ) {
							continue;
						}
						if ( 'backup.sql.zip' !== $item->name && ! preg_match( '/^\d{3}_archive\.zip$/', (string) $item->name ) ) {
							continue;
						}
						$link = wp_remote_get( $apiep . '/getfilelink?fileid=' . intval( $item->fileid ) . '&forcedownload=1&access_token=' . $authkey );
						if ( is_array( $link ) && ! is_wp_error( $link ) ) {
							$r = json_decode( wp_remote_retrieve_body( $link ) );
							if ( is_object( $r ) && property_exists( $r, 'result' ) && 0 === intval( $r->result )
								&& property_exists( $r, 'hosts' ) && is_array( $r->hosts ) && ! empty( $r->hosts )
								&& property_exists( $r, 'path' ) ) {
								$result['files'][] = array(
									'name' => (string) $item->name,
									'size' => isset( $item->size ) ? intval( $item->size ) : 0,
									'url'  => 'https://' . reset( $r->hosts ) . $r->path,
								);
							}
						}
					}
					if ( ! empty( $result['files'] ) ) {
						usort( $result['files'], static function ( array $a, array $b ): int {
							return strcmp( $a['name'], $b['name'] );
						} );
						$result['status'] = 0;
						unset( $result['msg'] );
					}
				} else {
					wp2pclouddebugger::log( 'get_download_link() - listfolder refused: ' . substr( (string) wp_remote_retrieve_body( $response ), 0, 200 ) );
				}
			} else {
				wp2pclouddebugger::log( 'get_download_link() - transport error: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'no response' ) );
			}

			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;

		} elseif ( $file_id > 0 ) {
			$url = $apiep . '/getfilelink?fileid=' . $file_id . '&forcedownload=1&access_token=' . $authkey;

			$result['web_url'] = $web_app . '#page=filemanager&file=' . $file_id;
		} else {
			$result['status'] = 80;
			$result['msg']    = '<p>File/Folder ID not provided!</p>';

			echo wp_json_encode( $result );

			return;
		}

		$result['status'] = 66;
		$result['msg']    = '<p>Could not prepare the download link.</p>';

		$response = wp_remote_get( $url );
		if ( is_array( $response ) && ! is_wp_error( $response ) ) {
			$r = json_decode( wp_remote_retrieve_body( $response ) );
			if ( is_object( $r ) && property_exists( $r, 'result' ) && 0 === intval( $r->result )
				&& property_exists( $r, 'hosts' ) && is_array( $r->hosts ) && ! empty( $r->hosts )
				&& property_exists( $r, 'path' ) ) {
				$result['status'] = 0;
				$result['url']    = 'https://' . reset( $r->hosts ) . $r->path;
				unset( $result['msg'] );
			} elseif ( is_object( $r ) && property_exists( $r, 'error' ) ) {
				wp2pclouddebugger::log( 'get_download_link() - pCloud refused: ' . wp_json_encode( $r ) );
			}
		} else {
			wp2pclouddebugger::log( 'get_download_link() - transport error: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'no response' ) );
		}

	} elseif ( 'list_dir' === $m ) {

		if ( ! isset( $_GET['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// Directory listing for the exclusion picker. Read-only (names, type, size), and
		// confined to the WordPress root: `..` is rejected and the resolved directory must
		// stay under realpath( ABSPATH ).
		$rel  = isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : '';
		$rel  = wp2pcloudfuncs::normalize_exclude_pattern( $rel );
		$root = wp_normalize_path( (string) realpath( ABSPATH ) );
		$abs  = ( '' === $rel ) ? $root : realpath( $root . '/' . $rel );
		$abs  = is_string( $abs ) ? wp_normalize_path( $abs ) : '';

		if ( '' === $root || '' === $abs || str_contains( $rel, '..' ) || ! is_dir( $abs ) || ( $abs !== $root && ! str_starts_with( $abs, $root . '/' ) ) ) {
			$result['status'] = 16;
			$result['msg']    = 'Invalid directory';

			echo wp_json_encode( $result );

			return;
		}

		$dirs      = array();
		$files     = array();
		$truncated = false;
		$max       = 1500;

		$handle = opendir( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false !== $handle ) {
			while ( false !== ( $name = readdir( $handle ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				if ( is_dir( $abs . '/' . $name ) ) {
					$dirs[] = $name;
				} else {
					$files[ $name ] = (int) @filesize( $abs . '/' . $name ); // phpcs:ignore
				}
				if ( count( $dirs ) + count( $files ) >= $max ) {
					$truncated = true;
					break;
				}
			}
			closedir( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		natcasesort( $dirs );
		ksort( $files, SORT_NATURAL | SORT_FLAG_CASE );

		$entries = array();
		foreach ( $dirs as $name ) {
			$entries[] = array( 'name' => $name, 'type' => 'dir' );
		}
		foreach ( $files as $name => $size ) {
			$entries[] = array( 'name' => $name, 'type' => 'file', 'size' => $size );
		}

		$result['status']    = 0;
		$result['path']      = ( $abs === $root ) ? '' : ltrim( substr( $abs, strlen( $root ) ), '/' );
		$result['entries']   = $entries;
		$result['truncated'] = $truncated;

	} elseif ( 'userinfo' === $m ) {

		if ( ! isset( $_GET['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		$result['status'] = 0;

		$authkey  = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
		$apiep    = 'https://' . wp2pcloudfuncs::get_api_ep_hostname();
		$url      = $apiep . '/userinfo?access_token=' . $authkey;
		$response = wp_remote_get( $url );
		if ( is_array( $response ) && ! is_wp_error( $response ) ) {
			$response_body_list = json_decode( $response['body'] );
			if ( is_object( $response_body_list ) && property_exists( $response_body_list, 'result' ) ) {
				$resp_result = intval( $response_body_list->result );
				if ( 0 === $resp_result ) {
					$result['data'] = $response_body_list;
				}
			}
		}
	} elseif ( 'listfolder' === $m ) {

		if ( ! isset( $_GET['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		$result['status']   = 0;
		$result['contents'] = array();

		$authkey  = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
		$apiep    = 'https://' . wp2pcloudfuncs::get_api_ep_hostname();
		// recursive=1 (v2.0.12): the reply also carries each backup folder's files, so the
		// list can show a size per backup and whether it holds a database dump. The nested
		// file lists are summarised and dropped before the reply goes to the browser.
		$url      = $apiep . '/listfolder?path=/' . PCLOUD_BACKUP_DIR . '&recursive=1&access_token=' . $authkey;
		$response = wp_remote_get( $url );
		if ( is_array( $response ) && ! is_wp_error( $response ) ) {
			$response_body_list = json_decode( $response['body'] );
			if ( is_object( $response_body_list ) && property_exists( $response_body_list, 'result' ) ) {
				$resp_result = intval( $response_body_list->result );
				if ( ( 0 === $resp_result ) && property_exists( $response_body_list, 'metadata' ) && property_exists( $response_body_list->metadata, 'contents' ) ) {
					$contents = is_array( $response_body_list->metadata->contents ) ? $response_body_list->metadata->contents : array();
					foreach ( $contents as $item ) {
						if ( ! is_object( $item ) || empty( $item->isfolder ) ) {
							continue;
						}
						$sum       = 0;
						$has_db    = false;
						$has_files = false;
						if ( property_exists( $item, 'contents' ) && is_array( $item->contents ) ) {
							foreach ( $item->contents as $child ) {
								if ( ! is_object( $child ) || ! empty( $child->isfolder ) || ! isset( $child->name ) ) {
									continue;
								}
								$sum += isset( $child->size ) ? intval( $child->size ) : 0;
								if ( 'backup.sql.zip' === $child->name ) {
									$has_db = true;
								} elseif ( preg_match( '/^\d{3}_archive\.zip$/', (string) $child->name ) ) {
									$has_files = true;
								}
							}
							unset( $item->contents );
						}
						$item->size      = $sum;
						$item->has_db    = $has_db;
						$item->has_files = $has_files;
					}
					$result['folderid'] = $response_body_list->metadata->folderid;
					$result['contents'] = $contents;
				} else {
					pcl_verify_directory_structure();
				}
			}
		} else {
			$result['status'] = 65;
			$result['msg']    = '<p>Failed to get backup files list!</p>';
		}
	} elseif ( 'set_schedule' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		$freq      = isset( $_POST['freq'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['freq'] ) ) ) : 't';
		$hour_from = isset( $_POST['hour_from'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['hour_from'] ) ) ) : '-1';
		$hour_to   = isset( $_POST['hour_to'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['hour_to'] ) ) ) : '-1';

		if ( 't' === $freq ) {

			wp2pclouddebugger::log( 'Test initiated !' );

			$freq = 'daily';

			wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, '0' );

			wp_clear_scheduled_hook( 'init_autobackup', wp2pcl_cron_args() );

			wp2pcl_run_pcloud_backup_hook();
		}

		wp2pcloudfuncs::set_stored_val( PCLOUD_SCHDATA_KEY, $freq );
		wp2pcloudfuncs::set_stored_val( PCLOUD_SCHHOUR_FROM_KEY, $hour_from );
		wp2pcloudfuncs::set_stored_val( PCLOUD_SCHHOUR_TO_KEY, $hour_to );

		$result['status'] = 0;

	} elseif ( 'restore_archive' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {

			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// v2.0.12: what to restore. Both default to "yes" so an older page / a direct call
		// behaves exactly as before. "Database only" never downloads the site archives.
		$restore_files = ! isset( $_POST['restore_files'] ) || '0' !== sanitize_text_field( wp_unslash( $_POST['restore_files'] ) );
		$restore_db    = ! isset( $_POST['restore_db'] ) || '0' !== sanitize_text_field( wp_unslash( $_POST['restore_db'] ) );

		if ( ! $restore_files && ! $restore_db ) {
			$result['status']   = 76;
			$result['msg']      = '<p>Nothing selected to restore.</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// A restore whose download is stuck may be started again; one that is already changing the
		// site, or a running backup, must not be replaced.
		$running = wp2pcloudfuncs::get_operation();
		if ( ( 'upload' === ( $running['operation'] ?? '' ) && ! wp2pcl_zip_is_stalled( $running ) )
			|| ( 'download' === ( $running['operation'] ?? '' ) && in_array( $running['state'] ?? '', array( 'extract', 'restoredb', 'cleanup' ), true ) ) ) {
			$result['status']   = 90;
			$result['msg']      = '<p>Another backup or restore is already running.</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		wp2pclouddebugger::generate_new( 'restore_archive at: ' . gmdate( 'Y-m-d H:i:s' ) );

		$memlimit    = ( defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '---' );
		$memlimitini = ini_get( 'memory_limit' );
		wp2pclouddebugger::log( 'Memory limits: ' . $memlimit . ' / ' . $memlimitini );

		wp2pcloudfuncs::set_execution_limits();

		wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '1' );

		wp2pcloudlogger::generate_new( "<span class='pcl_transl' data-i10nk='start_restore_at'>Start restore at</span> " . gmdate( 'Y-m-d H:i:s' ) );
		wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='prep_dwl_file_wait'>Preparing Download file request, please wait...</span>" );
		wp2pclouddebugger::log( 'restore_archive() - files=' . ( $restore_files ? 'yes' : 'no' ) . ' database=' . ( $restore_db ? 'yes' : 'no' ) );

		$file_id   = isset( $_POST['file_id'] ) ? intval( sanitize_text_field( wp_unslash( $_POST['file_id'] ) ) ) : 0;
		$folder_id = isset( $_POST['folder_id'] ) ? intval( sanitize_text_field( wp_unslash( $_POST['folder_id'] ) ) ) : 0;

		$doc_root_arr = explode( DIRECTORY_SEPARATOR, dirname( __FILE__ ) );
		array_pop( $doc_root_arr );
		array_pop( $doc_root_arr );
		array_pop( $doc_root_arr );

		$authkey  = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
		$hostname = wp2pcloudfuncs::get_api_ep_hostname();

		if ( $file_id > 0 || $folder_id > 0 || empty( $hostname ) ) {

			$apiep      = 'https://' . wp2pcloudfuncs::get_api_ep_hostname();
			$archives   = array();
			$total_size = 0;

			if ( $folder_id > 0 ) {

				// v2.0.12: every API call is retried and a file whose download link cannot be
				// obtained aborts the restore instead of being silently left out of it.
				$link_failed = '';

				$url                = $apiep . '/listfolder?folderid=' . $folder_id . '&access_token=' . $authkey;
				$response_body_list = wp2pcl_pcloud_api_get( $url, 'restore_archive() listfolder ' . $folder_id );
				if ( is_object( $response_body_list ) && property_exists( $response_body_list, 'metadata' ) && property_exists( $response_body_list->metadata, 'contents' ) ) {
					foreach ( $response_body_list->metadata->contents as $item ) {
						if ( property_exists( $item, 'name' ) && property_exists( $item, 'fileid' ) ) {
							$is_db_dump   = ( 'backup.sql.zip' === $item->name );
							$is_site_file = (bool) preg_match( '/^\d{3}_archive\.zip$/', $item->name );
							if ( ( $is_db_dump && $restore_db ) || ( $is_site_file && $restore_files ) ) {

								$url = $apiep . '/getfilelink?fileid=' . $item->fileid . '&access_token=' . $authkey;
								$r   = wp2pcl_pcloud_api_get( $url, 'restore_archive() getfilelink ' . $item->name );
								if ( is_object( $r ) && property_exists( $r, 'hosts' ) && is_array( $r->hosts ) && ! empty( $r->hosts )
									&& property_exists( $r, 'path' ) ) {
									$url         = 'https://' . reset( $r->hosts ) . $r->path;
									$archives[]  = array(
										'fileid' => $item->fileid,
										'name' => $item->name,
										'size' => $item->size,
										'dwlurl' => $url,
									);
									$total_size += $item->size;
								} else {
									$link_failed = (string) $item->name;
									break;
								}
							}
						}
					}
				}

				if ( '' !== $link_failed ) {
					$result['status']   = 77;
					$result['msg']      = '<p>Could not get a download link for ' . esc_html( $link_failed ) . '; the restore was not started. Please try again.</p>';
					$result['sitename'] = $sitename;

					wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_get_download_link'>ERROR: Could not get a download link for a backup file, the restore was not started. Please try again.</span> [" . esc_html( $link_failed ) . ']' );
					wp2pclouddebugger::log( 'restore_archive() - no download link for ' . $link_failed . '; restore not started' );
					wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '0' );

					echo wp_json_encode( $result );

					return;
				}
			} else {
				$url = $apiep . '/getfilelink?fileid=' . $file_id . '&access_token=' . $authkey;
				$r   = wp2pcl_pcloud_api_get( $url, 'restore_archive() getfilelink ' . $file_id );
				if ( is_object( $r ) && property_exists( $r, 'hosts' ) && is_array( $r->hosts ) && ! empty( $r->hosts )
					&& property_exists( $r, 'path' ) && property_exists( $r, 'size' ) ) {
					$url        = 'https://' . reset( $r->hosts ) . $r->path;
					$archives[] = array(
						'fileid' => $file_id,
						'name'   => 'restore_' . time() . '.zip',
						'size'   => $r->size,
						'dwlurl' => $url,
					);
					$total_size = $r->size;
				}
			}

			if ( count( $archives ) < 1 ) {
				// Up to 2.0.11 this still wrote a download operation with an empty archive list,
				// which the processor then had to notice and reset (audit H9).
				$result['status']   = 75;
				$result['msg']      = '<p>Failed to get backup file!</p>';
				$result['sitename'] = $sitename;

				wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_no_archive_file_to_download'>ERROR: No Archive to download!</span>" );
				wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '0' );

				echo wp_json_encode( $result );

				return;
			}

			$op_data = array(
				'operation'     => 'download',
				'state'         => 'init',
				'mode'          => 'manual',
				'archive_num'   => 0,
				'archives'      => wp_json_encode( $archives ),
				'offset'        => 0,
				'downloaded'    => 0,
				'total_size'    => $total_size,
				'failures'      => 0,
				'restore_files' => $restore_files ? '1' : '0',
				'restore_db'    => $restore_db ? '1' : '0',
			);

			wp2pcloudfuncs::set_operation( $op_data );

		} else {

			$result['status'] = 80;
			$result['msg']    = '<p>File/Folder ID not provided, or maybe hostname is missing!</p>';

		}
	} elseif ( 'get_log' === $m ) {

		$nonce = isset( $_GET['wp2pcl_nonce'] ) ? sanitize_key( $_GET['wp2pcl_nonce'] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;
			echo wp_json_encode( $result );
			return;
		}

		if ( ! current_user_can( 'administrator' ) ) {
			$result['status']   = 16;
			$result['msg']      = '<p>Insufficient permissions.</p>';
			$result['sitename'] = $sitename;
			echo wp_json_encode( $result );
			return;
		}

		$operation = wp2pcloudfuncs::get_operation();

		$op_type  = $operation['operation'] ?? 'nothing';
		$op_state = $operation['state'] ?? 'sleep';
		$op_mode  = $operation['mode'] ?? '';

		// Decide whether the poll should advance the state machine or just report.
		//
		// Heavy phases (init, preparing) run only from the cron context — they do
		// synchronous ZIP creation and folder setup that would block the AJAX
		// response. The poll just reports a human-readable status for these.
		//
		// Lightweight phases (ready_to_push, uploading_chunks, download states)
		// CAN be advanced by the poll. This is essential: it means auto backups
		// upload at the same speed as manual when the admin page is open, instead
		// of only moving one chunk per 2-minute cron tick.

		$poll_can_advance = in_array( $op_state, array(
			'zipping',          // bounded step, see wp2pcl_zip_step_seconds()
			'ready_to_push',
			'uploading_chunks',
			'init',             // download init (trivial state transition)
			'download_chunks',
			'extract',
			'restoredb',
			'cleanup',
		), true );

		// For upload init/preparing, the cron handles the heavy lifting.
		$is_upload_prep = ( 'upload' === $op_type && in_array( $op_state, array( 'init', 'preparing' ), true ) );

		if ( $is_upload_prep ) {

			// The poll is the only thing still running when the ZIP worker has been killed
			// (manual backups never reach the cron's in-progress path), so this is where a
			// stalled backup has to be caught. Costs one timestamp comparison per poll.
			if ( wp2pcl_zip_is_stalled( $operation ) ) {
				// Re-read: the watchdog reset it. hasactivity is refreshed from storage
				// a few lines below, which now reports '0'.
				$operation = wp2pcloudfuncs::get_operation();
			} else {
				// Show a status message while the worker creates the ZIP archive.
				$result['hasactivity'] = '1';
				if ( 'init' === $op_state ) {
					$result['log'] = '<br/>' . gmdate( 'Y-m-d H:i:s' ) . ' - <span class="pcl_transl" data-i10nk="start_auto_backup_at">Automatic backup is starting, please wait...</span>';
				}
				// For 'preparing', the worker is writing to the user/debug log in real
				// time; we'll pick up those entries below via read_last_log.
			}
		} elseif ( ( 'upload' === $op_type || 'download' === $op_type ) && $poll_can_advance ) {
			$proc   = wp2pcl_event_processor();
			$result = $proc['result'];

			// Also when another worker is doing the archiving right now (`busy`).
			if ( 'zipping' === $op_state && intval( $operation['zip_total'] ?? 0 ) > 0 ) {
				$zip_op              = ( 'zipping' === ( $proc['operation']['state'] ?? '' ) ) ? $proc['operation'] : $operation;
				$result['perc']      = round( min( 100, 100 * intval( $zip_op['zip_done'] ?? 0 ) / intval( $zip_op['zip_total'] ) ), 2 );
				$result['sizefancy'] = intval( $zip_op['zip_done'] ?? 0 ) . ' / ' . intval( $zip_op['zip_total'] );
			}

			$unzip = $proc['operation']['unzip'] ?? ( $operation['unzip'] ?? array() );
			if ( 'extract' === $op_state && intval( $unzip['bytes_total'] ?? 0 ) > 0 ) {
				$result['perc']      = round( min( 100, 100 * intval( $unzip['bytes'] ) / intval( $unzip['bytes_total'] ) ), 2 );
				$result['sizefancy'] = wp2pcloudfuncs::format_bytes( intval( $unzip['bytes'] ) ) . ' / ' . wp2pcloudfuncs::format_bytes( intval( $unzip['bytes_total'] ) );
			}
		}

		$result['hasactivity'] = wp2pcloudfuncs::get_stored_val( PCLOUD_HAS_ACTIVITY, '0' );

		if ( $dbg_mode ) {
			$result['log'] = wp2pclouddebugger::read_last_log( false );
		} else {
			$result['log'] = wp2pcloudlogger::read_last_log( false );
		}

		$quota     = wp2pcloudfuncs::get_stored_val( PCLOUD_QUOTA, '1' );
		$usedquota = wp2pcloudfuncs::get_stored_val( PCLOUD_USEDQUOTA, '1' );

		if ( $quota > 0 && $usedquota > 0 ) {
			$perc                = round( ( $usedquota / ( $quota / 100 ) ), 2 );
			$result['quotaperc'] = $perc;
		}

		if ( isset( $operation['mode'] ) && 'nothing' !== $operation['mode'] ) {
			$result['operation'] = $operation;
		}

		// What to expect from this server, before and during the work.
		$result['notices'] = WP2PcloudServerCheck::notices( wp2pcloudfuncs::get_operation() );

		// Auto-mode backups now show the same progress bar as manual. Previously
		// the percentage was stripped here, leaving no visible indication that an
		// auto backup was running — the #1 user complaint about scheduled backups.

		$result['memlimit']    = ( defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '---' );
		$result['memlimitini'] = ini_get( 'memory_limit' );
		$result['failures']    = $operation['failures'] ?? 0;
		$result['maxfailures'] = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME ) );

	} elseif ( 'check_can_restore' === $m ) {

		$pl_dir_arr = dirname( __FILE__ );

		if ( ! is_writable( $pl_dir_arr . '/' ) ) {
			$result['status'] = 80;
			$result['msg']    = '<p>Path ' . $pl_dir_arr . '/ is not writable!</p>';
		} elseif ( ! is_writable( sys_get_temp_dir() ) ) {
			$result['status'] = 82;
			$result['msg']    = '<p>Path ' . sys_get_temp_dir() . ' is not writable!</p>';
		} else {
			$result['status'] = 0;
		}
	} elseif ( 'start_backup' === $m ) {

		if ( ! isset( $_POST['wp2pcl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wp2pcl_nonce'] ) ) ) {
			$result['status']   = 15;
			$result['msg']      = '<p>Failed to validate the request!</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		// Before anything is touched: starting empties the working directory and both logs, which
		// belong to the running operation. The button is only disabled on pages that know about it.
		if ( ! wp2pcl_claim_backup_start() ) {
			$result['status']   = 90;
			$result['msg']      = '<p>Another backup or restore is already running.</p>';
			$result['sitename'] = $sitename;

			echo wp_json_encode( $result );

			return;
		}

		wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() );
		wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '1' );

		wp2pclouddebugger::generate_new( 'start_backup at: ' . gmdate( 'Y-m-d H:i:s' ) . ' | instance: ' . $sitename );

		$memlimit    = ( defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '---' );
		$memlimitini = ini_get( 'memory_limit' );

		wp2pclouddebugger::log( 'Memory limits: ' . $memlimit . ' / ' . $memlimitini );

		wp2pcl_perform_manual_backup();

		echo '{}';
		die();

	}

	$result['sitename'] = $sitename;

	echo wp_json_encode( $result );
	die();
}


/**
 * The operation row as it is in the database now.
 *
 * get_option() answers from a copy made earlier in the same request. A worker that has just got the
 * lock would act on the state from before the previous worker's last step: upload an archive that
 * is finished and gone, and report a completed backup as failed (wp.cincev.com, 2026-12-15).
 * The logs are refreshed too, or this worker would write back its old copy of them.
 *
 * @return array
 */
function wp2pcl_fresh_operation(): array {
	foreach ( array( PCLOUD_OPERATION, PCLOUD_ASYNC_UPDATE_VAL, PCLOUD_LOG, PCLOUD_DBG_LOG, PCLOUD_HAS_ACTIVITY, PCLOUD_LAST_BACKUPDT, 'alloptions' ) as $key ) {
		wp_cache_delete( $key, 'options' );
	}
	return wp2pcloudfuncs::get_operation();
}


/**
 * Take the lock that covers the start of a backup and the database part of a restore, until this request's database connection closes.
 *
 * @return bool False when another request holds it. True as well where GET_LOCK() is unavailable.
 */
function wp2pcl_lock_start(): bool {
	global $wpdb;
	$lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', 'wp2pcl_start_' . md5( DB_NAME . '|' . $wpdb->prefix ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return '0' !== (string) $lock;
}


/**
 * May a manual backup start now? Only while no other backup or restore is running.
 *
 * The lock covers the database dump, during which the operation row still says "nothing"; it is
 * released when the request's database connection closes. Without GET_LOCK() the row alone decides.
 *
 * @return bool
 */
function wp2pcl_claim_backup_start(): bool {

	if ( ! wp2pcl_lock_start() ) {
		wp2pclouddebugger::log( 'start_backup refused: another backup is being started right now' );
		return false;
	}

	$operation = wp2pcl_fresh_operation();

	if ( 'nothing' === ( $operation['operation'] ?? 'nothing' ) || wp2pcl_zip_is_stalled( $operation ) ) {
		return true;
	}

	wp2pclouddebugger::log( 'start_backup refused: "' . $operation['operation'] . '" is running, state "' . ( $operation['state'] ?? '?' ) . '"' );

	return false;
}


/**
 * Is the archive about to be uploaded still the one that was created?
 *
 * Up to 2.0.12 a missing archive was skipped and the backup still reported as completed.
 *
 * @param string $path      Archive path.
 * @param array  $operation Operation row; `upload_sizes` is absent in backups started by older versions.
 *
 * @return string The problem, or an empty string.
 */
function wp2pcl_archive_problem( string $path, array $operation ): string {

	clearstatcache( true, $path );

	$name = basename( $path );
	if ( ! is_file( $path ) || ! is_readable( $path ) ) {
		return 'the archive ' . $name . ' disappeared from the working directory before it was uploaded';
	}

	$size     = (int) filesize( $path );
	$sizes    = json_decode( (string) ( $operation['upload_sizes'] ?? '' ), true );
	$expected = intval( $sizes[ $name ] ?? $size );
	if ( $size < 1 || $size !== $expected ) {
		return 'the archive ' . $name . ' changed before it was uploaded ( ' . $size . ' bytes instead of ' . $expected . ' )';
	}

	return '';
}


/**
 * Detect a backup whose worker died while preparing the archives, and clear it.
 *
 * The `preparing` state is produced by WP2PcloudFileBackup::start(), which dumps the database
 * and lists the site files inside whichever request triggered the backup (up to 2.0.12 it also
 * built every archive; that is now the resumable `zipping` state, where a dead worker is simply
 * replaced by the next step, see wp2pcl_zip_step_is_hung()). If that worker
 * is killed — php-fpm `request_terminate_timeout` (which set_time_limit(0) does not
 * override), a gateway timeout, or the container OOM killer — no PHP error is raised
 * and no code runs to reset the state. Before 2.0.7 the result was a permanently frozen
 * progress screen: the browser poll deliberately never advances `init`/`preparing`, and
 * the cron's in-progress override only applies to `mode = auto`, so a manual backup sat
 * in `preparing` until the failure counter aged out — days, at a 2-minute tick.
 *
 * Liveness comes from `zip_heartbeat` / `preparing_since` and the archive files themselves.
 *
 * @param array $operation Current operation state.
 *
 * @return bool True if the operation was found stalled and has been reset.
 */
function wp2pcl_zip_is_stalled( array $operation ): bool {

	if ( ! isset( $operation['operation'], $operation['state'] ) ) {
		return false;
	}
	if ( 'upload' !== $operation['operation'] || ! in_array( $operation['state'], array( 'init', 'preparing' ), true ) ) {
		return false;
	}

	$heartbeat = intval( $operation['zip_heartbeat'] ?? 0 );
	$since     = intval( $operation['preparing_since'] ?? 0 );
	$last_sign = max( $heartbeat, $since );

	// An operation started under <= 2.0.6 carries neither stamp. Adopt it rather than
	// judging it — otherwise an in-flight backup would be killed by the upgrade itself.
	if ( $last_sign < 1 ) {
		$operation['preparing_since'] = time();
		$operation['zip_heartbeat']   = time();
		wp2pcloudfuncs::set_operation( $operation );
		return false;
	}

	// Generous by design: a single very large file can sit inside one compression call
	// for a long time without touching the heartbeat.
	$timeout = intval( apply_filters( 'pcloud_zip_stall_timeout', 1200 ) );
	if ( $timeout < 300 ) {
		$timeout = 300;
	}

	$silent_for = time() - $last_sign;
	if ( $silent_for <= $timeout ) {
		return false;
	}

	// Second opinion before we reset anything. The heartbeat cannot fire during a single
	// save_as_file() call, and on a slow disk one archive can take a long time to write —
	// but the archive file itself keeps growing while that happens. A recent mtime in the
	// working directory means the worker is alive and this is a slow backup, not a dead one.
	clearstatcache();

	// '*.zip*', not '*.zip': ZipFile::save_as_file() writes to "NNN_archive.zip.temp<uniqid>"
	// and only renames it once the whole archive is done. Up to 2.0.9 this glob matched
	// finished archives only, so it could not see the one file actually being written.
	$tmp_dir   = plugin_dir_path( __FILE__ ) . 'tmp';
	$newest    = 0;
	$tmp_files = is_dir( $tmp_dir ) ? glob( $tmp_dir . '/*.zip*' ) : array();

	if ( is_array( $tmp_files ) ) {
		foreach ( $tmp_files as $tmp_file ) {
			$mtime = @filemtime( $tmp_file ); // phpcs:ignore
			if ( is_int( $mtime ) && $mtime > $newest ) {
				$newest = $mtime;
			}
		}
	}

	if ( $newest > 0 && ( time() - $newest ) <= $timeout ) {
		wp2pclouddebugger::log(
			'Stall check: no heartbeat for ' . $silent_for . 's, but the working directory was '
			. 'written ' . ( time() - $newest ) . 's ago — worker still alive, not resetting.'
		);

		return false;
	}

	wp2pcl_declare_stalled( $operation, $silent_for, $timeout );

	return true;
}


/**
 * Detect a `zipping` step that holds the lock but has stopped working (e.g. blocked on a dead
 * network drive), and clear the backup. Call only when the lock turned out to be taken.
 *
 * A step that merely died releases the lock and is resumed, however long ago that was.
 *
 * @param array $operation Current operation state.
 *
 * @return bool True if the backup was found hung and has been reset.
 */
function wp2pcl_zip_step_is_hung( array $operation ): bool {

	$timeout = max( 300, intval( apply_filters( 'pcloud_zip_stall_timeout', 1200 ) ) );
	$is_old  = static function ( array $op ) use ( $timeout ): bool {
		return 'upload' === ( $op['operation'] ?? '' ) && 'zipping' === ( $op['state'] ?? '' )
			&& time() - intval( $op['zip_heartbeat'] ?? 0 ) > $timeout;
	};

	if ( ! $is_old( $operation ) ) {
		return false;
	}

	// The lock may have been taken a moment ago by a step resuming an old backup: give it
	// time to report, then look at what is really in the database.
	sleep( 3 );
	$operation = wp2pcl_fresh_operation();
	if ( ! $is_old( $operation ) ) {
		return false;
	}

	// Removing the working files also makes the hung worker give up should it ever wake up.
	( new wp2pcloudfilebackup( __DIR__ ) )->clear_all_tmp_files();

	wp2pcl_declare_stalled( $operation, time() - intval( $operation['zip_heartbeat'] ?? 0 ), $timeout );

	return true;
}


/**
 * Reset a stalled backup and tell the site owner.
 *
 * @param array $operation  Operation row.
 * @param int   $silent_for Seconds without a sign of life.
 * @param int   $timeout    The limit that was exceeded.
 *
 * @return void
 */
function wp2pcl_declare_stalled( array $operation, int $silent_for, int $timeout ): void {

	$sapi = php_sapi_name();

	wp2pclouddebugger::log(
		'== STALLED == no ZIP progress for ' . $silent_for . 's (limit ' . $timeout . 's) in state "'
		. $operation['state'] . '". The worker building the archives was terminated without '
		. 'raising a PHP error. PHP runs as "' . $sapi . '": ' . wp2pcl_stall_cause_hint( $sapi )
		. ' Resetting so a new backup can be started.'
	);

	wp2pcloudlogger::info(
		"<span style='color: red' class='pcl_transl' data-i10nk='backup_stalled'>Backup stopped: the server ended the process while archives were being created. Please try again — if it repeats, the site may be too large for this server's limits.</span>"
	);

	// Server-specific advice the site owner can act on (or forward to their host).
	if ( 'litespeed' === $sapi ) {
		wp2pcloudlogger::info(
			"<span class='pcl_transl' data-i10nk='backup_stalled_litespeed'>Your server runs LiteSpeed, which stops long-running requests. Ask your hosting provider to enable the \"noabort\" and \"noconntimeout\" settings for this site, then try again.</span>"
		);
	} elseif ( 'fpm-fcgi' === $sapi ) {
		wp2pcloudlogger::info(
			"<span class='pcl_transl' data-i10nk='backup_stalled_fpm'>Your server runs PHP-FPM, which stops requests that take too long. Ask your hosting provider to raise \"request_terminate_timeout\" for this site, then try again.</span>"
		);
	}

	wp2pcl_reset_failed_backup( $operation );

	WP2PcloudNotifier::backup_failed( 'The server ended the process while the archives were being created (no progress for ' . $silent_for . 's; PHP runs as "' . $sapi . '").' );
}


/**
 * Show why a restore did not (completely) work, instead of "Backup - restored!".
 *
 * @param string $reason Reason.
 *
 * @return void
 */
function wp2pcl_restore_failed( string $reason ): void {

	wp2pclouddebugger::log( '== ERROR == restore: ' . esc_html( $reason ) );
	wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='error'>ERROR</span>: " . esc_html( $reason ) );
	wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '1' );
}


/**
 * Put the plugin back to idle after a failed backup.
 *
 * @param array $operation Operation row of the failed backup.
 *
 * @return void
 */
function wp2pcl_reset_failed_backup( array $operation ): void {

	wp2pcloudfuncs::set_operation();

	// The settings page hides the log while there is "no activity". Up to 2.0.12 this was set
	// to '0' here, so the reason for the failure was written but never seen.
	wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '1' );

	// Otherwise the scheduler starts the same backup again on its next 2-minute run, forever.
	if ( 'auto' === ( $operation['mode'] ?? '' ) ) {
		wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() );
	}
}


/**
 * End a backup that cannot be completed: reset, clean up, show and send the reason.
 *
 * @param array  $operation Operation row of the failed backup.
 * @param string $reason    Reason.
 *
 * @return void
 */
function wp2pcl_backup_aborted( array $operation, string $reason ): void {

	wp2pclouddebugger::log( '== ERROR == backup aborted: ' . esc_html( $reason ) );
	wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='error'>ERROR</span>: " . esc_html( $reason ) );

	( new wp2pcloudfilebackup( __DIR__ ) )->clear_all_tmp_files();

	wp2pcl_reset_failed_backup( $operation );

	WP2PcloudNotifier::backup_failed( $reason );
}


/**
 * How long one `zipping` or `extract` step may work.
 *
 * Short in the browser poll, which has to answer. Long in WP-Cron, which only comes round every
 * two minutes; if the server ends such a request earlier, only the seconds since the last commit
 * are lost, and the following steps stay below the limit that was hit.
 *
 * @param string $lock_via How the step is serialised: 'mysql' or 'transient'.
 *
 * @return float Seconds.
 */
function wp2pcl_zip_step_seconds( string $lock_via ): float {

	$cron    = wp_doing_cron();
	$seconds = floatval( apply_filters( 'pcloud_zip_step_seconds', $cron ? 600 : 15, $cron ) );

	// Stay below a limit that is already known, instead of running into it once per backup.
	$limit = WP2PcloudServerCheck::request_limit();
	if ( $limit > 0 ) {
		$seconds = min( $seconds, max( 10.0, $limit * 0.7 ) );
	}

	// The fallback lock expires after 30 s, after which a second worker would join in.
	return max( 1.0, min( $seconds, 'mysql' === $lock_via ? 3600.0 : 15.0 ) );
}


/**
 * Everything that happens once the last archive has been saved on pCloud.
 *
 * v2.0.12: pulled out of the two completion branches of wp2pcl_event_processor() so the
 * retention rule and the "backup completed" email have one home. Order matters: the state is
 * reset FIRST, exactly as before; retention and email run after that and can neither undo
 * the completion nor leave the operation in a non-idle state, whatever goes wrong in them.
 *
 * @param array $operation    The operation row as it was when the last file finished.
 * @param array $upload_files Names of the archives that were uploaded (tmp/ basenames).
 *
 * @return void
 */
function wp2pcl_backup_completed( array $operation, array $upload_files ): void {

	global $plugin_path_base;

	$mode = ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) ? 'auto' : 'manual';

	// Sizes are only knowable while the archives still exist locally.
	$total_bytes = 0;
	$names       = array();
	foreach ( $upload_files as $file ) {
		$base    = basename( (string) $file );
		$names[] = $base;
		$local   = rtrim( $plugin_path_base, '/' ) . '/tmp/' . $base;
		if ( is_file( $local ) ) {
			$total_bytes += (int) filesize( $local );
		}
	}

	wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='upload_completed'>Upload completed!</span>" );
	wp2pclouddebugger::log( 'UPLOAD COMPLETED, scheduler should be OFF!' );

	$file_op = new wp2pcloudfilebackup( $plugin_path_base );
	$file_op->clear_all_tmp_files();

	WP2PcloudRatingPrompt::record_successful_backup();

	if ( 'auto' === $mode ) {
		wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() );
	}

	wp2pcloudfuncs::set_operation();

	// ---- The backup is complete and idle from here on. Nothing below may change that. ----

	$pruned = array();
	if ( '1' === (string) wp2pcloudfuncs::get_stored_val( PCLOUD_RETENTION_ENABLED, '0' ) ) {
		try {
			$keep   = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_RETENTION_KEEP, '10' ) );
			$pruned = $file_op->prune_old_backups( $keep, intval( $operation['folder_id'] ?? 0 ) );
			if ( ! empty( $pruned ) ) {
				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='old_backups_removed'>Old backups removed:</span> " . esc_html( implode( ', ', $pruned ) ) );
			}
		} catch ( Throwable $e ) {
			wp2pclouddebugger::log( 'retention: ' . $e->getMessage() );
		}
	}

	try {
		WP2PcloudNotifier::backup_succeeded( $mode, $names, $total_bytes, $pruned );
	} catch ( Throwable $e ) {
		wp2pclouddebugger::log( 'notifier: ' . $e->getMessage() );
	}
}


/**
 * Explain, for the debug log, what usually kills a PHP worker silently under a given SAPI.
 *
 * Up to 2.0.9 the STALLED line always blamed "an fpm request_terminate_timeout or an
 * out-of-memory kill" — wrong on LiteSpeed and other non-fpm hosts, and misleading for support.
 *
 * @param string $sapi Value of php_sapi_name().
 *
 * @return string
 */
function wp2pcl_stall_cause_hint( string $sapi ): string {

	switch ( $sapi ) {
		case 'litespeed':
			return 'LiteSpeed ends a PHP request when the client disconnects or the connection times out; '
				. 'ignore_user_abort() and set_time_limit() do not prevent that — the host must set the '
				. '"noabort" and "noconntimeout" environment variables. Otherwise an out-of-memory kill.';
		case 'fpm-fcgi':
			return 'typically php-fpm request_terminate_timeout (not overridable by set_time_limit()) '
				. 'or an out-of-memory kill.';
		case 'cgi-fcgi':
			return 'typically the FastCGI process manager\'s timeout (e.g. mod_fcgid FcgidIOTimeout / '
				. 'FcgidBusyTimeout) or an out-of-memory kill.';
		case 'apache2handler':
			return 'typically a host-level process limit (e.g. RLimitCPU, a watchdog on long requests) '
				. 'or an out-of-memory kill.';
		default:
			return 'typically a host-level request time limit or an out-of-memory kill.';
	}
}


/**
 * This function handles the processes required by the plugin
 *
 * @throws Exception Standard exception will be thrown.
 */
function wp2pcl_event_processor(): array {

	global $plugin_path_base, $wpdb;

	$result = array(
		'status'  => 1, // 0: OK, 1+: error
		'message' => '',
	);

	$operation = wp2pcloudfuncs::get_operation();

	// Prevent concurrent state transitions. Two poll requests (e.g. admin opens the page in
	// two tabs, or cron fires while a poll is in flight) used to race and could double-advance
	// the state machine — e.g., both transitioning `ready_to_push` -> `uploading_chunks` and
	// racing to upload chunks against the same upload_id.
	//
	// The lock has to be atomic. The original transient lock was check-then-set (get_transient,
	// then set_transient) and two polls arriving within the same few milliseconds — a second
	// admin tab, a reload while the old tab still polls, a cron tick spawned by the poll
	// itself — both got through and pushed the same chunk to pCloud; the second write then
	// failed with 2068. Seen live on wp.cincev.com 2026-09-18 (three times in one manual
	// backup). MySQL's GET_LOCK() is atomic, connection-scoped, and released automatically
	// when the request's DB connection closes, so a fatal mid-chunk cannot leave it stuck.
	// The transient stays as a best-effort fallback where GET_LOCK() is unavailable.
	$lock_key  = 'wp2pcl_op_lock';
	$lock_ttl  = 30; // seconds (transient fallback only)
	$lock_name = 'wp2pcl_op_' . md5( DB_NAME . '|' . $wpdb->prefix );
	$lock_held = false;
	$lock_via  = '';

	$got_lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '1' === (string) $got_lock ) {
		$lock_held = true;
		$lock_via  = 'mysql';
	} elseif ( '0' === (string) $got_lock ) {
		// Someone else holds it right now.
		wp2pcl_zip_step_is_hung( $operation );
		$result['status'] = 0;
		$result['busy']   = true;
		return array(
			'operation' => $operation,
			'result'    => $result,
		);
	} elseif ( function_exists( 'get_transient' ) ) {
		// GET_LOCK() unavailable (NULL / error): fall back to the transient.
		if ( false !== get_transient( $lock_key ) ) {
			$result['status'] = 0;
			$result['busy']   = true;
			return array(
				'operation' => $operation,
				'result'    => $result,
			);
		}
		set_transient( $lock_key, 1, $lock_ttl );
		$lock_held = true;
		$lock_via  = 'transient';
	}

	// Re-read under the lock: the copy fetched above may predate another worker's last write.
	$operation = wp2pcl_fresh_operation();

	try {

	if ( 'upload' === $operation['operation'] && 'zipping' !== $operation['state'] ) {
		wp2pclouddebugger::log( 'uploading' );
	} else {
		if ( 'nothing' !== $operation['operation'] && 'zipping' !== $operation['state'] ) {
			wp2pclouddebugger::log( 'wp2pcl_event_processor() - op:' . $operation['operation'] );
		}
	}

	if ( isset( $operation['operation'] ) ) {

		if ( isset( $operation['cleanat'] ) ) {

			unset( $operation['perc'] );

			if ( time() > $operation['cleanat'] ) {
				wp2pcloudlogger::clear_log();
				wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '0' );
			}
		} else {

			if ( 'upload' === $operation['operation'] || 'download' === $operation['operation'] ) {
				wp2pcloudfuncs::set_execution_limits();
			}

			if ( 'upload' === $operation['operation'] && 'ready_to_push' === $operation['state'] ) {

				wp2pclouddebugger::log( 'Upload: ready_to_push!<br/>' );

				$operation['state'] = 'uploading_chunks';
				wp2pcloudfuncs::set_operation( $operation );

			} elseif ( 'upload' === $operation['operation'] && 'zipping' === $operation['state'] ) {

				$file_op = new wp2pcloudfilebackup( $plugin_path_base );

				try {
					$operation = $file_op->zip_step( $operation, wp2pcl_zip_step_seconds( $lock_via ) );
				} catch ( WP2PcloudZipAbortedException $e ) {
					// The operation row belongs to a newer backup now; do not touch it.
					wp2pclouddebugger::log( 'zip step left: ' . $e->getMessage() );
				} catch ( Exception $e ) {
					wp2pcl_backup_aborted( $operation, $e->getMessage() );
					$operation = wp2pcloudfuncs::get_operation();
				}

				$result['status'] = 0;

			} elseif ( 'upload' === $operation['operation'] && 'preparing' === $operation['state'] ) {

				// Catch a killed ZIP worker here too — this is the path the cron takes for
				// auto backups, which never touch the browser poll.
				if ( wp2pcl_zip_is_stalled( $operation ) ) {
					$result['status'] = 0;

					return array(
						'operation' => wp2pcloudfuncs::get_operation(),
						'result'    => $result,
					);
				}

				$operation['failures'] += 1;

				wp2pcloudfuncs::set_operation( $operation );

				$max_num_failures = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME ) );

				if ( $operation['failures'] > $max_num_failures ) {

					wp2pclouddebugger::log( '== ERROR == Too many failures ( ' . $operation['failures'] . ' / ' . $max_num_failures . ' ), leaving.. !' );

					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='too_many_failures'>ERROR: Too many failures, try to disable/enable the plugin !</span>" );
					wp2pcloudfuncs::set_operation();

					if ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) {
						wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() - 5 );
					}

					WP2PcloudNotifier::backup_failed( 'Too many failures (' . $operation['failures'] . ') while the archives were being prepared.' );
				}
			} elseif ( 'upload' === $operation['operation'] && 'uploading_chunks' === $operation['state'] ) {

				$upload_files = trim( $operation['upload_files'] );
				$current_file = intval( $operation['current_file'] );
				$folder_id    = intval( $operation['folder_id'] );
				$upload_id    = intval( $operation['upload_id'] );
				$offset       = intval( $operation['offset'] );
				$upload_files = json_decode( $upload_files, true );
				if ( ! is_array( $upload_files ) ) {
					$upload_files = array();
				}

				if ( 1 > count( $upload_files ) ) {

					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='err_no_archive_files_found'>ERROR: No Archive files found!</span>" );
					wp2pcloudfuncs::set_operation();

					$result['newoffset'] = $offset + 99999;

					if ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) {
						wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() - 5 );
					}

					wp2pcloudfuncs::set_operation();

					WP2PcloudNotifier::backup_failed( 'No archive files were found to upload.' );

				} else {

					if ( ! isset( $upload_files[ $current_file ] ) ) {

						wp2pcl_backup_completed( $operation, $upload_files );

					} elseif ( '' !== ( $problem = wp2pcl_archive_problem( rtrim( $plugin_path_base, '/' ) . '/tmp/' . $upload_files[ $current_file ], $operation ) ) ) { // phpcs:ignore

						wp2pcl_backup_aborted( $operation, $problem );
						$operation = wp2pcloudfuncs::get_operation();

					} else {

						$selected_file = $upload_files[ $current_file ];

						$path = rtrim( $plugin_path_base, '/' ) . '/tmp/' . $selected_file;

						$size = abs( filesize( $path ) );

						$result['offset']    = $offset;
						$result['size']      = $size;
						$result['sizefancy'] = '~' . round( ( $size / 1024 / 1024 ), 2 ) . ' MB';

						// A worker killed mid-chunk leaves chunkstate = 'uploading' behind forever, and
						// every later tick would then count a failure without ever uploading. Treat a
						// chunk that has been "in flight" for too long as dead and let the next tick
						// retry it (the 2068 resync in the upload routines sorts out the real offset).
						if ( 'uploading' === $operation['chunkstate'] ) {
							$chunk_since   = intval( $operation['chunk_since'] ?? 0 );
							$stall_timeout = intval( apply_filters( 'pcloud_chunk_stall_timeout', 15 * MINUTE_IN_SECONDS ) );
							if ( $chunk_since > 0 && ( time() - $chunk_since ) > $stall_timeout ) {
								wp2pclouddebugger::log( 'event_processor() - chunk in flight since ' . gmdate( 'Y-m-d H:i:s', $chunk_since ) . ' looks dead; resetting chunkstate' );
								$operation['chunkstate'] = 'OK';
							}
						}

						if ( 'OK' === $operation['chunkstate'] ) {

							$operation['chunkstate']  = 'uploading';
							$operation['chunk_since'] = time();

							wp2pcloudfuncs::set_operation( $operation );

							$file_op = new wp2pcloudfilebackup( $plugin_path_base );

							try {
								if ( isset( $operation['mode'] ) && 'manual' === $operation['mode'] ) {
									$newoffset = $file_op->upload_chunk( $path, $folder_id, $upload_id, $offset, $operation['failures'] );
								} else {
									$time_limit = ini_get( 'max_execution_time' );
									if ( ! is_bool( $time_limit ) && intval( $time_limit ) <= 0 ) {
										$newoffset = $file_op->upload( $path, $upload_id, $offset );
									} else {
										$newoffset = $file_op->upload_chunk( $path, $folder_id, $upload_id, $offset, $operation['failures'] );
									}
								}
							} catch ( WP2PcloudUploadException $e ) {
								wp2pclouddebugger::log( 'event_processor() upload exception: ' . $e->getMessage() );
								wp2pcloudlogger::info( 'Upload error: ' . $e->getMessage() );

								if ( $e->is_session_unusable() ) {
									// pCloud will never accept this session again: open a fresh one and
									// upload the current file again from the start.
									try {
										$upload                 = $file_op->create_upload();
										$operation['upload_id'] = intval( $upload->uploadid );
										$operation['offset']    = 0;
										$offset                 = 0;
										$newoffset              = 0;
										// The failure streak belonged to the old session; the new one starts
										// clean (the <= check below makes this tick count as its first). A
										// site that keeps losing sessions still gives up: after
										// `pcloud_upload_max_session_restarts` restarts the max-failures guard fires.
										$operation['failures']         = 0;
										$operation['session_restarts'] = intval( $operation['session_restarts'] ?? 0 ) + 1;
										$max_restarts                  = max( 1, intval( apply_filters( 'pcloud_upload_max_session_restarts', 10 ) ) );
										if ( $operation['session_restarts'] > $max_restarts ) {
											wp2pclouddebugger::log( 'event_processor() - ' . $operation['session_restarts'] . ' upload session restarts for file ' . $current_file . '; giving up' );
											$operation['failures'] = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME ) );
										}
										wp2pclouddebugger::log( 'event_processor() - restarting file ' . $current_file . ' on new upload session ' . $operation['upload_id'] );
										wp2pcloudlogger::info( 'Restarting upload of ' . esc_html( basename( $selected_file ) ) . ' on a new pCloud upload session.' );
									} catch ( Exception $create_e ) {
										wp2pclouddebugger::log( 'event_processor() create_upload failed while restarting file: ' . $create_e->getMessage() );
										$newoffset = $offset; // Counts as a failure; try again next tick.
									}
								} else {
									// Keep whatever progress the upload routine made before it gave up.
									$newoffset = max( $offset, $e->get_reached_offset() );
								}
							} catch ( Exception $e ) {
								wp2pclouddebugger::log( 'event_processor() upload exception: ' . $e->getMessage() );
								wp2pcloudlogger::info( 'Upload error: ' . $e->getMessage() );
								$newoffset = $offset; // Counts as a failure via the <= check below.
							}

							$result['newoffset']     = $newoffset;
							$operation['chunkstate'] = 'OK';
							unset( $operation['chunk_since'] );

						} else {
							// Another worker is pushing this chunk right now. Persisting our copy of
							// the operation here would overwrite whatever it writes when it finishes
							// (e.g. its chunkstate = 'OK' and advanced offset) and leave the backup
							// wedged in 'uploading'. Only make sure the in-flight marker is dated so
							// the stall check above can reclaim it, then leave.
							$fresh = wp2pcloudfuncs::get_operation();
							if ( 'uploading' === ( $fresh['chunkstate'] ?? '' ) && empty( $fresh['chunk_since'] ) ) {
								$fresh['chunk_since'] = time();
								wp2pcloudfuncs::set_operation( $fresh );
							}

							$result['status']    = 0;
							$result['busy']      = true;
							$result['newoffset'] = $offset;

							return array(
								'operation' => $fresh,
								'result'    => $result,
							);
						}

						if ( $newoffset <= $offset ) {
							if ( ! isset( $operation['failures'] ) ) {
								$operation['failures'] = 1;
							}
							$operation['failures'] ++;
						} else {
							$operation['failures'] = 0;
						}

						if ( $newoffset > 0 ) {

							$operation['offset'] = $newoffset;
							$result['perc']      = 0;

							if ( $size > 0 ) {
								$result['perc'] = round( abs( $newoffset / ( $size / 100 ) ), 2 );
							}
						}

						wp2pcloudfuncs::set_operation( $operation );

						$max_num_failures = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME ) );

						if ( $operation['failures'] > $max_num_failures ) {

							$operation['current_file'] = -1;

							wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='too_many_failures'>ERROR: Too many failures, try to disable/enable the plugin !</span>" );
							wp2pcloudfuncs::set_operation();

							$file_op = new wp2pcloudfilebackup( $plugin_path_base );
							$file_op->clear_all_tmp_files();

							if ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) {

								wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() );

								wp2pclouddebugger::log( 'UPLOAD COMPLETED, scheduler should be OFF!' );
							}

							WP2PcloudNotifier::backup_failed( 'Too many failed upload attempts (' . $operation['failures'] . ') while uploading ' . basename( (string) $selected_file ) . '.' );
						} else {

							if ( $newoffset >= $size ) {

								// It may have been removed or replaced while this request was sending it.
								$problem = wp2pcl_archive_problem( $path, $operation );
								if ( '' !== $problem ) {
									wp2pcl_backup_aborted( $operation, $problem );
									return array(
										'operation' => wp2pcloudfuncs::get_operation(),
										'result'    => array( 'status' => 1, 'message' => $problem ),
									);
								}

								$filename = basename( $upload_files[ $current_file ] );

								$file_op = new wp2pcloudfilebackup( $plugin_path_base );

								try {
									$file_op->save( $upload_id, $filename, $folder_id, (int) $size );
								} catch ( WP2PcloudBackupException $e ) {
									// The offset is already at the end, so the next step only repeats the save.
									$operation['save_failures'] = intval( $operation['save_failures'] ?? 0 ) + 1;
									if ( $operation['save_failures'] >= 10 ) {
										wp2pcl_backup_aborted( $operation, $e->getMessage() );
										$operation = wp2pcloudfuncs::get_operation();
									} else {
										wp2pcloudfuncs::set_operation( $operation );
										sleep( min( 2 * $operation['save_failures'], 10 ) );
									}
									return array(
										'operation' => $operation,
										'result'    => array( 'status' => 1, 'message' => $e->getMessage() ),
									);
								}

								wp2pclouddebugger::log( '[ ' . $current_file . ' ] File upload completed!' );

								$new_file_index = $current_file + 1;

								if ( isset( $upload_files[ $new_file_index ] ) ) {

									wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='upload_completed_wait_next' style='color: green'>File upload completed! Please wait for the next file to be uploaded!</span>" );

									try {
										$upload = $file_op->create_upload();
									} catch ( Exception $e ) {
										wp2pclouddebugger::log( 'event_processor() create_upload failed: ' . $e->getMessage() );
										wp2pcloudlogger::info( "<span style='color: red'>ERROR:</span> " . esc_html( $e->getMessage() ) );
										$file_op->clear_all_tmp_files();
										if ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) {
											wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() );
										}
										wp2pcloudfuncs::set_operation();
										WP2PcloudNotifier::backup_failed( 'pCloud did not open an upload session for the next archive: ' . $e->getMessage() );
										return array(
											'operation' => wp2pcloudfuncs::get_operation(),
											'result'    => array( 'status' => 1, 'message' => $e->getMessage() ),
										);
									}

									$operation['current_file'] = $new_file_index;
									$operation['upload_id']    = $upload->uploadid;
									$operation['failures']     = 0;
									unset( $operation['session_restarts'], $operation['save_failures'] ); // Per-file budget.
									$operation['offset']       = 0;

									wp2pcloudfuncs::set_operation( $operation );

								} else {

									wp2pcl_backup_completed( $operation, $upload_files );
								}
							}
						}
					}
				}
			}

			if ( 'download' === $operation['operation'] && 'init' === $operation['state'] ) {

				$operation['state'] = 'download_chunks';
				wp2pcloudfuncs::set_operation( $operation );

			} elseif ( 'download' === $operation['operation'] && 'extract' === $operation['state'] ) {

				$file_op = new wp2pcloudfilerestore();

				try {
					if ( empty( $operation['unzip'] ) ) {

						wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='start_extr_file_folders'>Start extracting files and folders, please wait...</span>" );

						// All of them first: a damaged backup must not leave a half-restored site behind.
						$archives = json_decode( $operation['archives'], true );
						foreach ( is_array( $archives ) ? $archives : array() as $archive ) {
							$problem = $file_op->archive_problem( PCLOUD_TEMP_DIR . '/' . $archive['name'], intval( $archive['size'] ) );
							if ( '' !== $problem ) {
								throw new WP2PcloudRestoreException( $problem );
							}
						}
					}

					$operation = $file_op->extract_step( $operation, wp2pcl_zip_step_seconds( $lock_via ) );

				} catch ( WP2PcloudRestoreException $e ) {

					$file_op->remove_files( PCLOUD_TEMP_DIR . '/001_archive.zip' ); // Empties the whole directory.
					wp2pcloudfuncs::set_operation();
					wp2pcl_restore_failed( 'nothing was restored, the site has not been changed: ' . $e->getMessage() );

					return array(
						'operation' => wp2pcloudfuncs::get_operation(),
						'result'    => array( 'status' => 1, 'message' => $e->getMessage() ),
					);
				}

				if ( 'done' === $operation['unzip']['phase'] ) {

					if ( $operation['unzip']['problems'] > 0 ) {
						$operation['restore_problems'][] = $operation['unzip']['problems'] . ' file(s) could not be restored, see the debug log';
					}

					// v2.0.12: "files only" restores skip the database step entirely. A missing
					// key (restore started on an older version) keeps the old behaviour.
					if ( '0' === (string) ( $operation['restore_db'] ?? '1' ) ) {
						wp2pclouddebugger::log( 'restore: database step skipped (files only)' );
						$operation['state'] = 'cleanup';
					} else {
						$operation['state'] = 'restoredb';
					}
					wp2pcloudfuncs::set_operation( $operation );
				}

				$result['status'] = 0;

			} elseif ( 'download' === $operation['operation'] && 'restoredb' === $operation['state'] ) {

				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='start_extr_db'>Start reconstructing the database, please wait...</span>" );

				// While wp_options is being rewritten the scheduler would read the operation and the
				// schedule of the backup, and could start a new one in the middle of the restore.
				wp2pcl_lock_start();

				$file_op = new wp2pcloudfilerestore();
				$problem = $file_op->restore_db();
				if ( '' !== $problem ) {
					$operation['restore_problems'][] = $problem;
				}

				$operation['state'] = 'cleanup';
				wp2pcloudfuncs::set_operation( $operation );

			} elseif ( 'download' === $operation['operation'] && 'cleanup' === $operation['state'] ) {

				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='clean_up_pls_wait'>Cleaning up, please wait...</span>" );

				$file_op = new wp2pcloudfilerestore();

				$archives = json_decode( $operation['archives'], true );
				if ( is_array( $archives ) ) {
					foreach ( $archives as $archive ) {
						$file_op->remove_files( PCLOUD_TEMP_DIR . '/' . $archive['name'] );
					}
				}

				wp2pcloudfuncs::set_operation();

				if ( empty( $operation['restore_problems'] ) ) {
					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='bk_restored'>Backup - restored! You can refresh the page now!</span>" );
				} else {
					wp2pcl_restore_failed( 'the backup was restored only partly: ' . implode( '; ', (array) $operation['restore_problems'] ) );
				}

			} elseif ( 'download' === $operation['operation'] && 'download_chunks' === $operation['state'] ) {

				if ( PCLOUD_DEBUG ) {
					$result['msg'] = 'Download chunks ...!';
				}

				$offset      = intval( $operation['offset'] );
				$archives    = trim( $operation['archives'] );
				$archive_num = intval( $operation['archive_num'] );
				$total_size  = intval( $operation['total_size'] );
				$archives    = json_decode( $archives, true );
				if ( ! is_array( $archives ) ) {
					$archives = array();
				}

				if ( 1 > count( $archives ) ) {

					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='failed_no_archive_file_to_download'>ERROR: No Archive to download!</span>" );
					wp2pcloudfuncs::set_operation();

					$result['newoffset'] = $offset + 99999;

					if ( isset( $operation['mode'] ) && 'auto' === $operation['mode'] ) {
						wp2pcloudfuncs::set_stored_val( PCLOUD_LAST_BACKUPDT, time() - 5 );
					}

					wp2pcloudfuncs::set_operation();

				} elseif ( ! isset( $archives[ $archive_num ] ) ) {

					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='dwl_completed'>Download completed!</span>" );
					wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='unzip_pls_wait'>Unzipping the archive, please wait:</span>" );

					$operation['state'] = 'extract';
					wp2pcloudfuncs::set_operation( $operation );

				} else {

					$archive = $archives[ $archive_num ];

					$dwlurl              = trim( $archive['dwlurl'] );
					$size                = intval( $archive['size'] );
					$archive_name        = PCLOUD_TEMP_DIR . '/' . trim( $archive['name'] );
					$result['offset']    = $offset;
					$result['size']      = $size;
					$result['sizefancy'] = '~' . round( ( $total_size / 1024 / 1024 ), 2 ) . ' MB';

					$file_op             = new wp2pcloudfilerestore();
					$newoffset           = $file_op->download_chunk_curl( $dwlurl, $offset, $archive_name );
					$result['newoffset'] = $newoffset;

					if ( $newoffset > $offset ) {
						$operation['downloaded'] += $newoffset - $offset;
						$operation['offset']      = $newoffset;
						$operation['failures']    = 0;

						$result['perc'] = 0;
						if ( $total_size > 0 ) {
							$result['perc'] = round( abs( $operation['downloaded'] / ( $total_size / 100 ) ), 2 );
						}
					} else {
						// No progress this tick — count as a failure so we can eventually abort.
						$operation['failures'] = intval( $operation['failures'] ?? 0 ) + 1;
					}

					if ( $newoffset >= $size ) {
						$operation['archive_num'] = $archive_num + 1;
						$operation['offset']      = 0;
						$operation['failures']    = 0;
					}

					$max_num_failures = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME ) );
					if ( intval( $operation['failures'] ?? 0 ) > $max_num_failures ) {
						wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='too_many_failures'>ERROR: Too many failures, try to disable/enable the plugin !</span>" );
						wp2pclouddebugger::log( 'Download failed - max_num_failures exceeded at archive ' . $archive_num . ' offset ' . $offset );
						$file_op = new wp2pcloudfilerestore();
						$file_op->remove_files( $archive_name );
						wp2pcloudfuncs::set_operation();
					} else {
						wp2pcloudfuncs::set_operation( $operation );
					}
				}
			}

			if ( isset( $result['perc'] ) && $result['perc'] > 100 ) {
				$result['perc'] = 100;
			}
		}
	}
	} finally {
		if ( $lock_held && 'mysql' === $lock_via ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( $lock_held && function_exists( 'delete_transient' ) ) {
			delete_transient( $lock_key );
		}
	}

	return array(
		'operation' => $operation,
		'result'    => $result,
	);
}

/**
 * Start manual backup procedure
 *
 * @throws Exception Standart exception will be thrown.
 */
function wp2pcl_perform_manual_backup(): void {

	global $plugin_path_base;

	wp2pcloudfuncs::set_execution_limits();

	wp2pcloudlogger::generate_new( "<span class='pcl_transl' data-i10nk='start_backup_at'>Start backup at</span> " . gmdate( 'Y-m-d H:i:s' ) );

	$f = new wp2pcloudfilebackup( $plugin_path_base );

	$wp2pcl_withmysql = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_INCLUDE_MYSQL );
	if ( ! empty( $wp2pcl_withmysql ) && 1 === intval( $wp2pcl_withmysql ) ) {
		wp2pclouddebugger::log( 'Database backup will start now!' );
		try {
			$b    = new wp2pclouddbbackup();
			$file = $b->start();
			if ( ! is_bool( $file ) ) {
				$f->set_mysql_backup_filename( $file );
				wp2pclouddebugger::log( 'Database backup - ready!' );
			} else {
				wp2pclouddebugger::log( 'Database backup - failed!' );
				wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_to_backup_db'>Database backup - failed!</span>" );
				WP2PcloudNotifier::backup_failed( 'The database dump failed; the backup continued with the site files only.' );
			}
		} catch ( Exception $db_ex ) {
			wp2pclouddebugger::log( 'Database backup constructor failed: ' . $db_ex->getMessage() );
			wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_to_backup_db'>Database backup - failed!</span> " . esc_html( $db_ex->getMessage() ) );
			WP2PcloudNotifier::backup_failed( 'The database dump failed (' . $db_ex->getMessage() . '); the backup continued with the site files only.' );
			// File backup will proceed without a DB snapshot.
		}
	}

	wp2pclouddebugger::log( 'File backup will start now!' );

	$f->start();
}


/**
 * This function performce auto-backup
 *
 * @throws Exception Standart exception will be thrown.
 */
function wp2pcl_perform_auto_backup(): void {

	global $plugin_path_base;

	$operation = wp2pcloudfuncs::get_operation();

	if ( 'init' === $operation['state'] ) {

		// The state stays "init" during the database dump. If that takes longer than two minutes,
		// the next cron run must not start the same backup a second time.
		if ( ! wp2pcl_lock_start() ) {
			wp2pclouddebugger::log( 'wp2pcl_perform_auto_backup() - already being started by another worker' );
			return;
		}
		$operation = wp2pcl_fresh_operation();
		if ( 'upload' !== ( $operation['operation'] ?? '' ) || 'init' !== ( $operation['state'] ?? '' ) ) {
			return;
		}

		pcl_verify_directory_structure();

		wp2pclouddebugger::log( 'wp2pcl_perform_auto_backup() - op:init !' );

		wp2pcloudlogger::generate_new( "<span class='pcl_transl' data-i10nk='start_auto_backup_at'>Start auto backup at</span> " . gmdate( 'Y-m-d H:i:s' ) );

		$f = new wp2pcloudfilebackup( $plugin_path_base );

		$wp2pcl_withmysql = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_INCLUDE_MYSQL );
		if ( ! empty( $wp2pcl_withmysql ) && 1 === intval( $wp2pcl_withmysql ) ) {
			try {
				$b    = new wp2pclouddbbackup();
				$file = $b->start();
				if ( ! is_bool( $file ) ) {
					$f->set_mysql_backup_filename( $file );
					wp2pclouddebugger::log( 'Database backup - ready!' );
				} else {
					wp2pclouddebugger::log( 'Database backup - failed!' );
					wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_to_backup_db'>Database backup - failed!</span>" );
					WP2PcloudNotifier::backup_failed( 'The database dump failed; the scheduled backup continued with the site files only.' );
				}
			} catch ( Exception $db_ex ) {
				wp2pclouddebugger::log( 'Database backup constructor failed: ' . $db_ex->getMessage() );
				wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='failed_to_backup_db'>Database backup - failed!</span> " . esc_html( $db_ex->getMessage() ) );
				WP2PcloudNotifier::backup_failed( 'The database dump failed (' . $db_ex->getMessage() . '); the scheduled backup continued with the site files only.' );
				// File backup will proceed without a DB snapshot.
			}
		}

		try {
			$f->start( 'auto' );
		} catch ( \Pcloud\Classes\WP2PcloudBackupException $e ) {
			// v2.0.12: up to 2.0.11 this escaped the cron worker as an uncaught exception. The
			// thrower has already reset the operation; mark the attempt so the scheduler does
			// not re-zip the whole site on the very next 2-minute tick, and tell the owner.
			wp2pcl_backup_aborted( array( 'mode' => 'auto' ), $e->getMessage() );
			return;
		}

		wp2pcloudfuncs::set_stored_val( PCLOUD_HAS_ACTIVITY, '1' );

		// Go straight on with the archives instead of waiting for the next cron run.
		wp2pcl_event_processor();

	} else {

		wp2pclouddebugger::log( 'wp2pcl_perform_auto_backup() - op:processor !' );

		wp2pcl_event_processor();

	}
}


/**
 * Earliest time the next automatic backup can start, for display on the settings page.
 *
 * Mirrors the gates in wp2pcl_run_pcloud_backup_hook(): the backup is due once the last
 * backup is older than the chosen frequency, must fall inside the optional hour window
 * (GMT), and is only noticed on the next run of the 2-minute `init_autobackup` event.
 * The cron event's own next run is NOT the next backup — it is just the next check.
 * WP-Cron needs site traffic, so on a quiet site the real start can be later.
 *
 * @return int Unix timestamp, or 0 when no automatic backup can be predicted (cron event
 *             missing or unknown frequency).
 */
function wp2pcl_next_auto_backup_ts(): int {

	$next_tick = wp_next_scheduled( 'init_autobackup', wp2pcl_cron_args() );
	if ( ! $next_tick ) {
		return 0;
	}

	$lastbackupdt_tm = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_LAST_BACKUPDT ) );
	$freq            = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_KEY );
	$after_hour      = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_FROM_KEY ) );
	$before_hour     = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_TO_KEY ) );

	$intervals = array(
		'2_minute' => '+2 minutes',
		'1_hour'   => '+1 hour',
		'4_hours'  => '+4 hours',
		'daily'    => '+1 day',
		'weekly'   => '+1 week',
		'monthly'  => '+1 month',
	);

	if ( ! isset( $intervals[ $freq ] ) ) {
		return 0;
	}

	$due = ( $lastbackupdt_tm > 0 ) ? intval( strtotime( $intervals[ $freq ], $lastbackupdt_tm ) ) : 0;

	// Nothing can start before the next scheduler check.
	$candidate = max( $due, intval( $next_tick ) );

	// Hour window, same test as the cron hook. Walk forward hour by hour (at most two days)
	// to the first moment the window is open.
	for ( $step = 0; $step <= 48; $step++ ) {
		$ts = ( 0 === $step ) ? $candidate : ( intval( floor( $candidate / 3600 ) ) + $step ) * 3600;

		if ( wp2pcl_hour_in_window( intval( gmdate( 'H', $ts ) ), $after_hour, $before_hour ) ) {
			return $ts;
		}
	}

	return 0;
}


/**
 * Is a GMT hour inside the "start between X and Y" window from the settings page?
 *
 * -1 means "not set" for either bound. Y is exclusive. A window whose start is later than
 * its end runs across midnight (22 → 6 means 22:00–05:59). Up to 2.0.10 such a window
 * could never match (hour >= 22 AND hour < 6), so automatic backups silently never ran.
 * Equal bounds (5 → 5) mean "during that hour only" — it used to never match either.
 *
 * @param int $hour        Hour to test, 0–23 (GMT).
 * @param int $after_hour  Window start, 0–23, or -1 for none.
 * @param int $before_hour Window end (exclusive), 0–23, or -1 for none.
 *
 * @return bool
 */
function wp2pcl_hour_in_window( int $hour, int $after_hour, int $before_hour ): bool {

	$has_after  = $after_hour >= 0;
	$has_before = $before_hour >= 0;

	if ( ! $has_after && ! $has_before ) {
		return true;
	}
	if ( $has_after && ! $has_before ) {
		return $hour >= $after_hour;
	}
	if ( ! $has_after && $has_before ) {
		return $hour < $before_hour;
	}
	if ( $after_hour === $before_hour ) {
		return $hour === $after_hour;
	}
	if ( $after_hour < $before_hour ) {
		return $hour >= $after_hour && $hour < $before_hour;
	}

	// Window runs across midnight.
	return $hour >= $after_hour || $hour < $before_hour;
}


/**
 * Auto-backup hook function
 *
 * @throws Exception Standart exception will be thrown.
 */
function wp2pcl_run_pcloud_backup_hook(): void {

	$lastbackupdt_tm = intval( wp2pcloudfuncs::get_stored_val( PCLOUD_LAST_BACKUPDT ) );

	$freq        = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_KEY );
	$after_hour  = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_FROM_KEY );
	$before_hour = wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_TO_KEY );

	$rejected       = false;
	$reject_reasons = array(); // diagnostic — surfaced in debug log

	if ( $lastbackupdt_tm > 0 ) {

		if ( '2_minute' === $freq ) {
			if ( $lastbackupdt_tm > ( time() - 120 ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=2_minute, last=' . $lastbackupdt_tm . ' < 120s ago';
			}
		} elseif ( '1_hour' === $freq ) {
			if ( $lastbackupdt_tm > ( time() - 3600 ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=1_hour, last=' . $lastbackupdt_tm . ' < 1h ago';
			}
		} elseif ( '4_hours' === $freq ) {
			if ( $lastbackupdt_tm > ( time() - ( 3600 * 4 ) ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=4_hours, last=' . $lastbackupdt_tm . ' < 4h ago';
			}
		} elseif ( 'daily' === $freq ) {
			if ( $lastbackupdt_tm > ( time() - 86400 ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=daily, last=' . $lastbackupdt_tm . ' < 24h ago';
			}
		} elseif ( 'weekly' === $freq ) {
			if ( $lastbackupdt_tm > strtotime( '-1 week' ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=weekly, last=' . $lastbackupdt_tm . ' < 1w ago';
			}
		} elseif ( 'monthly' === $freq ) {
			if ( $lastbackupdt_tm > strtotime( '-1 month' ) ) {
				$rejected         = true;
				$reject_reasons[] = 'freq=monthly, last=' . $lastbackupdt_tm . ' < 1mo ago';
			}
		} else {
			$rejected         = true;
			$reject_reasons[] = 'unexpected freq value: ' . $freq;
		}
	}

	$current_hour = intval( gmdate( 'H' ) );
	$after_hour   = intval( $after_hour );
	$before_hour  = intval( $before_hour );

	if ( ! wp2pcl_hour_in_window( $current_hour, $after_hour, $before_hour ) ) {
		$rejected         = true;
		$reject_reasons[] = 'hour_window: current_hour=' . $current_hour . ' outside ' . $after_hour . '..' . $before_hour . ' (GMT)';
	}

	$operation = wp2pcloudfuncs::get_operation();

	// If there's an auto backup already in progress (any state other than 'nothing'),
	// always let it continue — even if the frequency/hour-window check says "not yet".
	$auto_in_progress = isset( $operation['operation'] )
		&& 'nothing' !== $operation['operation']
		&& isset( $operation['mode'] )
		&& 'auto' === $operation['mode'];

	// Archiving can take hours on a slow server; keep a manual backup going as well when its
	// browser tab has been closed or throttled.
	$zipping = 'upload' === ( $operation['operation'] ?? '' ) && 'zipping' === ( $operation['state'] ?? '' );

	// The same for a restore that has begun to change the site: it must not stop half-way.
	$restoring = 'download' === ( $operation['operation'] ?? '' ) && in_array( $operation['state'] ?? '', array( 'extract', 'restoredb', 'cleanup' ), true );

	if ( $zipping || $restoring ) {
		wp2pcl_event_processor();
		return;
	}

	if ( $auto_in_progress ) {
		wp2pclouddebugger::log( 'cron_hook() - auto backup in progress (state=' . ( $operation['state'] ?? '?' ) . '), continuing.' );
		wp2pcl_perform_auto_backup();
		return;
	}

	if ( $rejected ) {
		return;
	}

	wp2pclouddebugger::log(
		'cron_hook() - PASSED all gates. freq=' . $freq
		. ' last_backup=' . $lastbackupdt_tm
		. ' (' . ( $lastbackupdt_tm > 0 ? gmdate( 'Y-m-d H:i:s', $lastbackupdt_tm ) : 'never' ) . ')'
		. ' hours=' . $after_hour . '-' . $before_hour
		. ' current_hour=' . $current_hour
		. ' op=' . ( $operation['operation'] ?? '?' )
	);

	if ( isset( $operation['operation'] ) && ( 'nothing' === $operation['operation'] ) ) {

		if ( ! wp2pcl_lock_start() || 'nothing' !== ( wp2pcl_fresh_operation()['operation'] ?? 'nothing' ) ) {
			return; // A restore is rewriting the database, or a backup has just been started.
		}

		wp2pclouddebugger::log( 'wp2pcl_run_pcloud_backup_hook() - op:nothing, going to init !' );

		$op_data = array(
			'operation'  => 'upload',
			'state'      => 'init',
			'mode'       => 'auto',
			'status'     => '',
			'chunkstate' => 'OK',
			'failures'   => 0,
			'folder_id'  => 0,
			'offset'     => 0,
		);

		$json_data = wp_json_encode( $op_data );

		wp2pcloudfuncs::set_stored_val( 'wp2pcl_operation', $json_data );

		if ( ! wp_next_scheduled( 'init_autobackup', wp2pcl_cron_args() ) ) { // This will always be false.
			wp_schedule_event( time(), '2_minute', 'init_autobackup', wp2pcl_cron_args() );
		}
	} else {

		wp2pclouddebugger::log( 'wp2pcl_run_pcloud_backup_hook() - uploading... ' );

		wp2pcl_perform_auto_backup();
	}
}

/**
 * This function calls the settings page file and loads some JS and CSS files
 *
 * @throws Exception Standart exception will be thrown.
 * @noinspection PhpUnused
 */
function wp2pcloud_display_settings(): void {

	if ( ! extension_loaded( 'zip' ) ) {
		print( '<h2 style="color: red">PHP ZIP extension not loaded</h2><small>Please, contact the server administrator!</small>' );
		return;
	}

	$do         = '';
	$auth_key   = '';
	$locationid = 1;

	if ( isset( $_GET['do'] ) ) { // phpcs:ignore
		$do = sanitize_text_field( wp_unslash( $_GET['do'] ) ); // phpcs:ignore
	}
	if ( isset( $_GET['access_token'] ) ) { // phpcs:ignore
		$auth_key = trim( sanitize_text_field( wp_unslash( $_GET['access_token'] ) ) ); // phpcs:ignore
	}
	if ( isset( $_GET['locationid'] ) ) { // phpcs:ignore
		$locationid = intval( sanitize_key( wp_unslash( $_GET['locationid'] ) ) ); // phpcs:ignore
	}

	$oauth_nonce = '';
	if ( isset( $_GET['wp2pcl_oauth'] ) ) { // phpcs:ignore
		$oauth_nonce = sanitize_key( wp_unslash( $_GET['wp2pcl_oauth'] ) ); // phpcs:ignore
	}

	if ( ( 'pcloud_auth' === $do ) && ! empty( $auth_key ) ) {

		// CSRF protection (CVE-2026-57757). The pCloud token returns via a GET redirect,
		// so it cannot carry a request nonce directly — we carry one through the OAuth
		// `state` parameter (set in views/wp2pcl-config.php) and verify it before storing.
		if ( ! wp_verify_nonce( $oauth_nonce, 'wp2pcl_oauth' ) ) {

			wp2pclouddebugger::log( 'OAuth callback rejected: state could not be verified.' );
			print '<h2 style="color: red;text-align: center" class="wp2pcloud-login-failed">Login could not be verified. Please start the pCloud connection again from this page.</h2>';

		} else {

			if ( $locationid > 0 && $locationid < 100 ) {
				wp2pcloudfuncs::set_stored_val( PCLOUD_API_LOCATIONID, $locationid );
				$result['status'] = 0;
			}

			wp2pcloudfuncs::set_stored_val( PCLOUD_AUTH_KEY, $auth_key );

			pcl_verify_directory_structure();

			print '<h2 style="color: green;text-align: center" class="wp2pcloud-login-succcess">You are successfully logged in!</h2>';
		}
	}

	// Was a hard-coded '2.0.0.1' that never changed, so browsers kept serving cached
	// wp2pcl.js / CSS from older releases after every update.
	$static_files_ver = PCLOUD_PLUGIN_VERSION;

	wp_enqueue_script( 'wp2pcl-scr', plugins_url( '/assets/js/wp2pcl.js', __FILE__ ), array(), $static_files_ver, true );
	wp_enqueue_style( 'wpb2pcloud', plugins_url( '/assets/css/wpb2pcloud.css', __FILE__ ), array(), $static_files_ver );

	$data = array(
		'blog_name'         => get_bloginfo( 'name' ),
		'blog_url'          => get_bloginfo( 'url' ),
		'archive_icon'      => plugins_url( '/assets/img/zip.png', __FILE__ ),
		'api_hostname'      => wp2pcloudfuncs::get_api_ep_hostname(),
		'PCLOUD_BACKUP_DIR' => PCLOUD_BACKUP_DIR,
		// Cache-busts translate.json, which the JS fetches itself (was a fixed "?v=2.0.01").
		'plugin_version'    => PCLOUD_PLUGIN_VERSION,
	);

	wp_localize_script( 'wp2pcl-scr', 'php_data', $data );

	$plugin_path = plugins_url( '/', __FILE__ );

	include 'views/wp2pcl-config.php';
}

/**
 * This function will be called after the plugins is installed
 *
 * @return void
 * @noinspection PhpUnused
 */
function wp2pcl_install(): void {

	global $max_num_failures;

	wp2pcloudfuncs::get_stored_val( PCLOUD_API_LOCATIONID, '1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
	wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_MAIL );
	wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_KEY, 'daily' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_FROM_KEY, '-1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_SCHHOUR_TO_KEY, '-1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_SCHDATA_INCLUDE_MYSQL, '1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_EXCLUDE_FILES, '' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_EXCLUDE_TABLES, '' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_RETENTION_ENABLED, '0' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_RETENTION_KEEP, '10' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_EMAIL, '' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_ON_FAIL, '0' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFY_ON_SUCCESS, '0' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_OPERATION );
	wp2pcloudfuncs::get_stored_val( PCLOUD_HAS_ACTIVITY, '0' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_LOG );
	wp2pcloudfuncs::get_stored_val( PCLOUD_DBG_LOG );
	wp2pcloudfuncs::get_stored_val( PCLOUD_NOTIFICATIONS );
	wp2pcloudfuncs::get_stored_val( PCLOUD_LAST_BACKUPDT, strval( time() ) );
	wp2pcloudfuncs::get_stored_val( PCLOUD_QUOTA, '1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_USEDQUOTA, '1' );
	wp2pcloudfuncs::get_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, strval( $max_num_failures ) );
	wp2pcloudfuncs::get_stored_val( PCLOUD_ASYNC_UPDATE_VAL );
	wp2pcloudfuncs::get_stored_val( PCLOUD_BACKUP_FILE_INDEX );
	// Note: PCLOUD_OAUTH_CLIENT_ID, PCLOUD_TEMP_DIR and PCLOUD_PLUGIN_MIN_PHP_VERSION are
	// constant *values* (not option names). Passing them into get_stored_val used to create
	// junk rows in wp_options keyed by the value itself (e.g. "beFbFDM0paj"). No longer done.

	// The '2_minute' interval comes from backup_to_pcloud_cron_schedules(), which is
	// registered when this file loads and is therefore already active here. (Up to 2.0.10 a
	// duplicate inline filter lived here too, also defining an unused '10_sec' interval.)
	wp_schedule_event( time(), '2_minute', 'init_autobackup', wp2pcl_cron_args() );

	WP2PcloudRatingPrompt::on_activate();
}

/**
 * Deactivation hook. Stops scheduled backups but preserves the user's configuration
 * (OAuth token, schedule, retention settings, etc.) so reactivation is transparent.
 *
 * Previously this wiped every plugin option. That turned any troubleshooting deactivation
 * into a full re-setup including re-authentication.
 *
 * @return void
 * @noinspection PhpUnused
 */
function wp2pcl_deactivate(): void {
	wp_clear_scheduled_hook( 'init_autobackup', wp2pcl_cron_args() );
	spl_autoload_unregister( '\Pcloud\Autoloader::loader' );
}

/**
 * Uninstall hook. Runs only when the admin explicitly deletes the plugin.
 * This is the correct place to wipe every plugin option.
 *
 * @return void
 * @noinspection PhpUnused
 */
function wp2pcl_uninstall(): void {

	delete_option( PCLOUD_API_LOCATIONID );
	delete_option( PCLOUD_AUTH_KEY );
	delete_option( PCLOUD_AUTH_MAIL );
	delete_option( PCLOUD_SCHDATA_KEY );
	delete_option( PCLOUD_SCHHOUR_FROM_KEY );
	delete_option( PCLOUD_SCHHOUR_TO_KEY );
	delete_option( PCLOUD_SCHDATA_INCLUDE_MYSQL );
	delete_option( PCLOUD_EXCLUDE_FILES );
	delete_option( PCLOUD_EXCLUDE_TABLES );
	delete_option( PCLOUD_RETENTION_ENABLED );
	delete_option( PCLOUD_RETENTION_KEEP );
	delete_option( PCLOUD_NOTIFY_EMAIL );
	delete_option( PCLOUD_NOTIFY_ON_FAIL );
	delete_option( PCLOUD_NOTIFY_ON_SUCCESS );
	delete_transient( 'wp2pcl_notify_fail_sent' );
	delete_option( PCLOUD_OPERATION );
	delete_option( PCLOUD_HAS_ACTIVITY );
	delete_option( PCLOUD_SERVER_FACTS );
	delete_option( PCLOUD_LOG );
	delete_option( PCLOUD_DBG_LOG );
	delete_option( PCLOUD_NOTIFICATIONS );
	delete_option( PCLOUD_LAST_BACKUPDT );
	delete_option( PCLOUD_MAX_NUM_FAILURES_NAME );
	delete_option( PCLOUD_QUOTA );
	delete_option( PCLOUD_USEDQUOTA );
	delete_option( PCLOUD_ASYNC_UPDATE_VAL );
	delete_option( PCLOUD_BACKUP_FILE_INDEX );
	delete_option( 'wp2pcl_plugin_version' );
	WP2PcloudRatingPrompt::on_uninstall();
	wp_clear_scheduled_hook( 'init_autobackup', wp2pcl_cron_args() );
}

/**
 * This func creates
 *
 * @param array|null $schedules Array of previews schedules.
 *
 * @return array
 * @noinspection PhpUnused
 */
function backup_to_pcloud_cron_schedules( ?array $schedules ): array {

	$new_schedules = array(
		'2_minute' => array(
			'interval' => 120,
			'display'  => __( '2 minute' ),
		),
		'1_hour'   => array(
			'interval' => 3600,
			'display'  => __( '1 hour' ),
		),
		'4_hours'  => array(
			'interval' => 3600 * 4,
			'display'  => __( '4 hours' ),
		),
		'daily'    => array(
			'interval' => 86400,
			'display'  => __( 'Daily' ),
		),
		'weekly'   => array(
			'interval' => 604800,
			'display'  => __( 'Weekly' ),
		),
		'monthly'  => array(
			'interval' => 2592000,
			'display'  => __( 'Monthly' ),
		),
	);

	return array_merge( (array) $schedules, $new_schedules );
}

/**
 * Verify that the folder exists on pCloud servers.
 *
 * @return void
 */
function pcl_verify_directory_structure(): void {

	$authkey = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
	if ( ! is_string( $authkey ) || empty( $authkey ) ) {
		return;
	}

	$hostname = wp2pcloudfuncs::get_api_ep_hostname();
	if ( empty( $hostname ) ) {
		return;
	}

	$backup_file_index = wp2pcloudfuncs::get_stored_val( PCLOUD_BACKUP_FILE_INDEX );
	if ( empty( $backup_file_index ) ) {
		$backup_file_index = time();
		wp2pcloudfuncs::set_stored_val( PCLOUD_BACKUP_FILE_INDEX, $backup_file_index );
	}

	$apiep = 'https://' . $hostname;
	$url   = $apiep . '/listfolder?path=/' . PCLOUD_BACKUP_DIR . '&access_token=' . $authkey;

	$response = wp_remote_get( $url );
	if ( is_array( $response ) && ! is_wp_error( $response ) ) {
		$response_body_list = json_decode( $response['body'] );
		if ( is_object( $response_body_list ) && property_exists( $response_body_list, 'result' ) ) {
			$resp_result = intval( $response_body_list->result );
			if ( 2005 === $resp_result ) {

				$backup_directories = explode( '/', PCLOUD_BACKUP_DIR );

				if ( is_array( $backup_directories ) && 0 < count( $backup_directories ) ) {
					$url                       = $apiep . '/createfolder?path=/' . $backup_directories[0] . '&name=' . $backup_directories[0] . '&access_token=' . $authkey;
					$response_main_folder      = wp_remote_get( $url );
					$response_main_folder_body = is_array( $response_main_folder ) && ! is_wp_error( $response_main_folder )
						? json_decode( wp_remote_retrieve_body( $response_main_folder ) )
						: null;
					if ( is_object( $response_main_folder_body ) && property_exists( $response_main_folder_body, 'result' ) && ( 0 === intval( $response_main_folder_body->result ) ) ) {
						$url = $apiep . '/createfolder?path=/' . PCLOUD_BACKUP_DIR . '&name=' . $backup_directories[1] . '&access_token=' . $authkey;
						wp_remote_get( $url );
					}
				}
			}
		}
	}
}

add_filter( 'cron_schedules', 'backup_to_pcloud_cron_schedules' );

if ( ! function_exists( 'pcloud_plugin_check' ) ) {

	/**
	 * Check if the PHP version is compatible with the plugin.
	 *
	 * @return void
	 */
	function pcloud_plugin_check(): void {
		if ( version_compare( PHP_VERSION, PCLOUD_PLUGIN_MIN_PHP_VERSION, '<' ) ) {
			// Deactivate the plugin if the current PHP version is lower than the required.
			deactivate_plugins( plugin_basename( __FILE__ ) );
			// Display an error message to the admin.
			add_action( 'admin_notices', 'pcloud_plugin_php_version_error' );
		}

		$current_limit = WP2PcloudFuncs::get_memory_limit();
		if ( $current_limit < 64 ) {
			add_action( 'admin_notices', 'pcloud_plugin_php_memory_limit_error' );
		}
	}
}

/**
 * Error notice for admins if PHP version is too low.
 */
if ( ! function_exists( 'pcloud_plugin_php_version_error' ) ) {

	/**
	 * Function to display an error message if the PHP version is too low.
	 *
	 * @return void
	 */
	function pcloud_plugin_php_version_error(): void {
		$message = sprintf(
			'[pCloud WP Backup] Your PHP version is %s, but the Your Plugin Name requires at least PHP %s to run. Please update PHP or contact your hosting provider for assistance.',
			PHP_VERSION,
			PCLOUD_PLUGIN_MIN_PHP_VERSION
		);
		printf( '<div class="error"><p>%s</p></div>', esc_html( $message ) );
	}
}

/**
 * Error notice for admins if PHP Memory Limit is too low.
 */
if ( ! function_exists( 'pcloud_plugin_php_memory_limit_error' ) ) {

	/**
	 * Function to display an error message if the PHP memory limit is too low.
	 *
	 * @return void
	 */
	function pcloud_plugin_php_memory_limit_error(): void {
		$current_limit = WP2PcloudFuncs::get_memory_limit();
		$message       = sprintf(
			"[pCloud WP Backup] Your PHP 'memory_limit' setting is currently too low at [ %dM ]; it must be at least 64Mb for the plugin to function properly.",
			$current_limit
		);
		printf( '<div class="error"><p>%s</p></div>', esc_html( $message ) );
	}
}

/**
 * Run any pending upgrade routines. WordPress does NOT fire the activation hook on
 * plugin updates — only on explicit activate. So anything that must happen once per
 * new version (cron re-registration, new options seeding) goes here.
 *
 * @return void
 */
function wp2pcl_maybe_upgrade(): void {

	$version_key     = 'wp2pcl_plugin_version';
	$current_version = PCLOUD_PLUGIN_VERSION;
	$stored_version  = get_option( $version_key, '' );

	if ( $stored_version === $current_version ) {
		return; // Already up to date — nothing to do.
	}

	// --- Ensure cron is registered (may have been lost on deactivate/reactivate
	//     during an older version, or simply never existed for fresh upgrades). ---
	$cron_was_missing = false;
	if ( ! wp_next_scheduled( 'init_autobackup', wp2pcl_cron_args() ) ) {
		wp_schedule_event( time(), '2_minute', 'init_autobackup', wp2pcl_cron_args() );
		$cron_was_missing = true;
	}

	// --- Seed options introduced in 2.0.2 ---
	WP2PcloudRatingPrompt::on_activate();

	// --- 2.0.4 security: harden the working directories on sites that already have
	//     them from a pre-patch version, so any leftover archive stops being
	//     web-downloadable immediately on upgrade (CVE-2026-14503). ---
	wp2pcloudfuncs::harden_dir( plugin_dir_path( __FILE__ ) . 'tmp' );
	wp2pcloudfuncs::harden_dir( PCLOUD_TEMP_DIR );

	// --- Mark as upgraded ---
	update_option( $version_key, $current_version, true );

	// Diagnostic — visible in the debug panel on the plugin page.
	wp2pclouddebugger::log(
		'wp2pcl_maybe_upgrade() - upgraded to ' . $current_version
		. ' (from ' . ( $stored_version ?: 'none' ) . ')'
		. ( $cron_was_missing ? ' — cron was MISSING, re-registered init_autobackup' : ' — cron already scheduled' )
		. ' — next run: ' . ( wp_next_scheduled( 'init_autobackup', wp2pcl_cron_args() ) ?: 'FAILED' )
	);
}

/**
 * Ensure init_autobackup is always registered.
 *
 * wp2pcl_maybe_upgrade() only re-schedules cron on a version change. Once the
 * stored version matches, that path is a no-op — and the plugin has no way to
 * recover if init_autobackup has been cleared since (deactivate/reactivate of
 * another plugin, conflict with a cron-management tool, direct DB edit). This
 * runs on every admin pageview, so a missing event is restored on the next
 * admin visit and WP core's spawn_cron() then fires it normally.
 *
 * Cost: one autoloaded option read per admin pageview (already in cache).
 *
 * @return void
 */
function wp2pcl_ensure_cron_scheduled(): void {

	if ( wp_doing_ajax() || wp_doing_cron() || wp_installing() ) {
		return;
	}

	if ( false === wp_next_scheduled( 'init_autobackup', wp2pcl_cron_args() ) ) {
		wp_schedule_event( time(), '2_minute', 'init_autobackup', wp2pcl_cron_args() );
		wp2pclouddebugger::log( 'wp2pcl_ensure_cron_scheduled() - init_autobackup was missing, re-registered' );
	}
}

// Hook into 'admin_init' to check PHP version and run upgrades as early as possible.
add_action( 'admin_init', 'wp2pcl_maybe_upgrade' );
add_action( 'admin_init', 'wp2pcl_ensure_cron_scheduled' );
add_action( 'admin_init', 'pcloud_plugin_check' );

register_activation_hook( __FILE__, 'wp2pcl_install' );
register_deactivation_hook( __FILE__, 'wp2pcl_deactivate' );
register_uninstall_hook( __FILE__, 'wp2pcl_uninstall' );
add_action( 'admin_menu', 'backup_to_pcloud_admin_menu' );
add_action( 'init_autobackup', 'wp2pcl_run_pcloud_backup_hook' );
if ( is_admin() ) {
	add_action( 'wp_ajax_pcloudbackup', 'wp2pcl_ajax_process_request' );
	add_action( 'wp_ajax_wp2pcl_rating_dismiss', array( WP2PcloudRatingPrompt::class, 'handle_ajax' ) );
	add_action( 'admin_notices', array( WP2PcloudRatingPrompt::class, 'maybe_render' ) );
}

if ( ! function_exists( 'debug_wp_remote_post_and_get_request' ) ) :
	/**
	 * Debug hook for pCloud HTTP calls. Redacts access_token from URL/body before logging.
	 *
	 * @param mixed  $response HTTP response or WP_Error.
	 * @param string $context  Context.
	 * @param string $class    Transport class.
	 * @param array  $request  Request args.
	 * @param string $url      Request URL.
	 */
	function debug_wp_remote_post_and_get_request( $response, $context, $class, $request, $url ): void {

		if ( ! PCLOUD_DEBUG || ! str_contains( $url, 'pcloud' ) ) {
			return;
		}

		$redact = static function ( $value ) {
			if ( is_string( $value ) ) {
				return preg_replace( '/access_token=[^&\s"\']+/i', 'access_token=REDACTED', $value );
			}
			if ( is_array( $value ) ) {
				return array_map( static function ( $v ) {
					return is_string( $v ) ? preg_replace( '/access_token=[^&\s"\']+/i', 'access_token=REDACTED', $v ) : $v;
				}, $value );
			}
			return $value;
		};

		$safe_url      = $redact( $url );
		$safe_request  = $redact( $request );
		$safe_response = is_array( $response ) ? $response : (string) $response;
		$safe_response = $redact( $safe_response );

		error_log( '------------------------------------------------------------------------------------------' );
		error_log( 'URL: ' . $safe_url );
		error_log( 'Request: ' . wp_json_encode( $safe_request ) );
		error_log( 'Response: ' . wp_json_encode( $safe_response ) );
	}
	add_action( 'http_api_debug', 'debug_wp_remote_post_and_get_request', 10, 5 );
endif;