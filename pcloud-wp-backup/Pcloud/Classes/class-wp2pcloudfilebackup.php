<?php
/**
 * WP2PcloudFileBackup class
 *
 * @file class-wp2pcloudfilebackup.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

use Exception;
use Pcloud\Classes\ZipFile\ZipFile;
use stdClass;
use ZipArchive;

/**
 * Class WP2PcloudFileBackup
 */
class WP2PcloudFileBackup {

	/**
	 * pCloud `upload_write` result when the request offset does not match what the
	 * session already holds ("Error writing to upload.").
	 *
	 * @var int
	 */
	public const PCLOUD_ERR_UPLOAD_WRITE = 2068;

	/**
	 * Authentication key
	 *
	 * @var string|null $authkey API authentication key.
	 */
	private ?string $authkey;

	/**
	 * API endpoint
	 *
	 * @var string|null $apiep API endpoint
	 */
	private ?string $apiep;

	/**
	 * Backup File name
	 *
	 * @var string|null $sql_backup_file SQL backup file name
	 */
	private ?string $sql_backup_file;

	/**
	 * Skip this folder on backup.
	 *
	 * @var string[] $skip_folders
	 */
	private array $skip_folders = array( '.idea', '.code', 'wp-pcloud-backup', 'pcloud-wp-backup', 'wp2pcloud_tmp' );

	/**
	 * User-configured exclusion patterns (relative to the WordPress root), loaded in start().
	 *
	 * @var string[] $exclude_patterns
	 */
	private array $exclude_patterns = array();

	/**
	 * Root of the current file walk with forward slashes, used to build relative paths.
	 *
	 * @var string $scan_root
	 */
	private string $scan_root = '';

	/**
	 * Files and folders skipped by the exclusion patterns during the current walk.
	 *
	 * @var int $excluded_count
	 */
	private int $excluded_count = 0;

	/**
	 * The size in bytes of each uploaded/downloaded chunk.
	 *
	 * @var int $part_size
	 */
	private int $part_size;

	/**
	 * Base plugin dir
	 *
	 * @var string|null $base_dir
	 */
	private ?string $base_dir;

	/**
	 * Class constructor
	 *
	 * @param string|null $base_dir Base directory.
	 */
	public function __construct( ?string $base_dir ) {

		$this->sql_backup_file = '';
		$this->base_dir        = $base_dir;
		$this->authkey         = wp2pcloudfuncs::get_stored_val( PCLOUD_AUTH_KEY );
		$this->apiep           = 'https://' . wp2pcloudfuncs::get_api_ep_hostname();
		$this->part_size       = 3 * 1000 * 1000;

		$this_dirs_path = explode( DIRECTORY_SEPARATOR, __DIR__ );
		if ( is_array( $this_dirs_path ) && count( $this_dirs_path ) > 2 ) {
			if ( isset( $this_dirs_path[ count( $this_dirs_path ) - 2 ] ) ) {
				$plugin_dir = $this_dirs_path[ count( $this_dirs_path ) - 2 ];
				if ( str_contains( $plugin_dir, 'pcloud' ) ) {
					$this->skip_folders[] = $plugin_dir;
				}
			}
		}
	}

	/**
	 * Set MySQL backup file name
	 *
	 * @param string $file_name File name.
	 *
	 * @return void
	 */
	public function set_mysql_backup_filename( string $file_name ): void {
		$this->sql_backup_file = $file_name;
	}

	/**
	 * Start the backup process
	 *
	 * @param string|null $mode Backup process mode.
	 *
	 * @return void
	 * @throws Exception Standart Exception can be thrown.
	 */
	public function start( ?string $mode = 'manual' ): void {

		wp2pcloudfuncs::set_stored_val( PCLOUD_BACKUP_FILE_INDEX, '' );
		wp2pcloudfuncs::set_execution_limits();

		$local_backup_path_name = $this->base_dir . '/tmp';

		if ( ! is_dir( $local_backup_path_name ) ) {
			mkdir( $local_backup_path_name );
			wp2pclouddebugger::log( 'TMP directory created!' );
		}

		$op_data = array(
			'operation'  => 'upload',
			'state'      => 'preparing',
			'mode'       => $mode,
			'chunkstate' => 'OK',
			'failures'   => 0,
			'folder_id'  => 0,
			'offset'     => 0,
			// Watchdog timestamps (2.0.7). 'preparing' is the one state nothing could
			// recover from: the browser poll refuses to advance it and the cron's
			// in-progress override only covers auto mode, so a worker that died here
			// left the plugin stuck until the failure counter aged out days later.
			'preparing_since' => time(),
			'zip_heartbeat'   => time(),
		);
		wp2pcloudfuncs::set_operation( $op_data );

		$this->clear_all_tmp_files();

		// Deny web access to the archives we are about to write here (see CVE-2026-14503).
		wp2pcloudfuncs::harden_dir( $local_backup_path_name );

		wp2pclouddebugger::log( 'All temporary files - cleared!' );

		// Environment snapshot: everything that decides whether this backup survives,
		// recorded once so a support ticket arrives with the host already described.
		foreach ( wp2pcloudfuncs::environment_snapshot( $local_backup_path_name ) as $key => $value ) {
			wp2pclouddebugger::log( 'env | ' . $key . ': ' . $value );
		}

		$root_dir = rtrim( ABSPATH, '/' );

		wp2pclouddebugger::log( 'Creating a list of files to be compressed!' );

		// User-configured exclusions (settings page, filter `pcloud_exclude_patterns`).
		$this->scan_root        = rtrim( str_replace( '\\', '/', $root_dir ), '/' );
		$this->exclude_patterns = wp2pcloudfuncs::get_exclude_patterns();
		$this->excluded_count   = 0;
		if ( ! empty( $this->exclude_patterns ) ) {
			wp2pclouddebugger::log( 'Exclusion patterns: ' . implode( ' | ', $this->exclude_patterns ) );
		}

		$scan_started = time();

		$files = self::find_all_files( $root_dir );

		wp2pclouddebugger::log(
			'The List of all files is ready and will be sent for compression! [ '
			. count( $files ) . ' files found in ' . ( time() - $scan_started ) . 's, '
			. $this->excluded_count . ' entries skipped by exclusion rules ]'
		);

		if ( $this->excluded_count > 0 ) {
			wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='excluded_by_rules'>Files/folders skipped by your exclusion rules:</span> " . intval( $this->excluded_count ) );
		}

		$sql_backup_file_name      = '';
		$php_extensions            = get_loaded_extensions();
		$has_archive_ext_installed = array_search( 'zip', $php_extensions, true );

		if ( $has_archive_ext_installed ) { // TODO: check if this is actually needed.

			wp2pclouddebugger::log( 'Start creating ZIP archives!' );

			/**
			 * STEP 1 -> we will archive the database.
			 */
			if ( ! empty( $this->sql_backup_file ) ) {
				if ( file_exists( $this->sql_backup_file ) && is_readable( $this->sql_backup_file ) ) {

					wp2pclouddebugger::log( 'ZIP state - zipping the database file!' );

					$sql_backup_file_name = 'backup.sql';

					$zip = new ZipFile();

					// We need to remove from PCLOUD_TEMP_DIR the ABSPATH and add the file name.
					$db_path = rtrim( str_replace( ABSPATH, '', PCLOUD_TEMP_DIR ) );

					try {
						$zip->add_file( $this->sql_backup_file, $db_path . '/' . $sql_backup_file_name );
						wp2pclouddebugger::log( 'ZIP DB file - added!' );
					} catch ( Exception $e ) {
						wp2pclouddebugger::log( 'ZIP - failed to add DB file to archive! Error: ' . $e->getMessage() );
					}

					try {
						$zip->save_as_file( $local_backup_path_name . '/' . $sql_backup_file_name . '.zip' );
						$zip->close();
						$size = wp2pcloudfuncs::format_bytes( filesize( $local_backup_path_name . '/' . $sql_backup_file_name . '.zip' ) );
						wp2pcloudlogger::info( "<span style='color: #00ff00' class='pcl_transl' data-i10nk='db_backup_file_created_with_size'>DB Backup file created, size</span>: ( $size )" );
						wp2pclouddebugger::log( 'DB ZIP File successfully closed! [ ' . $size . ' ]' );
					} catch ( Exception $e ) {
						wp2pcloudlogger::info( "<span style='color: red'>Error:</span> failed to create database zip archive! Check the 'debug' info ( right/top ) button for more info!" );
						wp2pclouddebugger::log( '--------- |||| -------- Failed to create database ZIP file!' );
						wp2pclouddebugger::log( '--------- |||| -------- Error:' );
						wp2pclouddebugger::log( $e->getMessage() );
					}

					$zip = null;
				}
			}

			for ( $try = 0; $try < 5; $try ++ ) {

				if ( $try > 0 ) {
					// Remove any partial NNN_archive.zip files left by the previous attempt.
					// Keep backup.sql.zip (created outside this retry loop and still valid).
					$stale = glob( $local_backup_path_name . '/[0-9][0-9][0-9]_archive.zip' );
					if ( is_array( $stale ) ) {
						foreach ( $stale as $stale_file ) {
							if ( is_writable( $stale_file ) ) {
								@unlink( $stale_file ); // phpcs:ignore
							}
						}
					}
				}

				wp2pclouddebugger::log( 'Attempt [ #' . ( $try + 1 ) . ' ] to create the ZIP archive!' );

				$archive_files = $this->create_zip( $files, $local_backup_path_name );
				if ( 0 < count( $archive_files ) ) {
					break;
				}

				$operation             = wp2pcloudfuncs::get_operation();
				$operation['failures'] = 0;
				wp2pcloudfuncs::set_operation( $operation );

				wp2pcloudfuncs::add_item_for_async_update( 'failures', 0 );

				wp2pclouddebugger::log( 'Closing ZIP archive with attempt: ' . ( $try + 1 ) . ' failed, retrying!' );

				$files = self::find_all_files( $root_dir );
			}

			if ( 0 === count( $archive_files ) ) {

				wp2pcloudfuncs::set_operation();

				wp2pcloudlogger::info( '<span>ERROR: Failed to create backup ZIP files !</span>' );
				wp2pclouddebugger::log( 'Failed to create valid ZIP archives after all 5 tries!' );

			} else {

				sleep( 3 );

				try {

					wp2pclouddebugger::log( 'Archive seems ready, trying to validate it!' );

					$this->validate_zip_archive_in_dir( $local_backup_path_name );

					wp2pclouddebugger::log( 'Zip Archive - seems valid!' );

				} catch ( Exception $e ) {

					wp2pcloudlogger::info( '<span>ERROR: Backup archives not valid!</span>' );
					wp2pclouddebugger::log( 'Invalid backup files detected, error: ' . $e->getMessage() );

					wp2pcloudfuncs::set_operation();

					throw new WP2PcloudBackupException( 'Backup archives failed validation: ' . $e->getMessage(), 0, $e );
				}
			}
		} else {

			wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='err_backup_arch_no_file'>ERROR: Backup archive file don't exist!</span>" );
			wp2pclouddebugger::log( 'Backup file does not exist! PHP Zip extension is missing!' );

			wp2pcloudfuncs::set_operation();

			throw new WP2PcloudBackupException( 'PHP zip extension is missing; cannot create backup archive.' );
		}

		wp2pclouddebugger::log( 'Archiving process - COMPLETED!' );

		wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='zip_file_created'>Zip file is created! Uploading to pCloud</span>" );

		if ( 'auto' === $mode ) {
			$time_limit = ini_get( 'max_execution_time' );
			if ( ! is_bool( $time_limit ) && intval( $time_limit ) === 0 ) {
				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='upd_strategy_once'>Upload strategy - at once !</span>" );
				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='pls_wait_may_take_time'>Please wait, may take time!</span>" );
				wp2pclouddebugger::log( 'Upload strategy - at once !' );
			} else {
				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='upd_strategy_chunks'>Upload strategy - chunk by chunk !</span>" );
				wp2pclouddebugger::log( 'Upload strategy - chunk by chunk !' );
			}
		}

		$folder_id = self::get_upload_dir_id();

		$upload = $this->create_upload();
		if ( ! is_object( $upload ) ) {
			wp2pclouddebugger::log( 'File -> upload -> "createUpload" not returning the expected data!' );
			throw new Exception( 'File -> upload -> "createUpload" not returning the expected data!' );
		} else {

			$files_to_upload = array();
			if ( ! empty( $sql_backup_file_name ) ) {
				$files_to_upload[] = $sql_backup_file_name . '.zip';
			}
			foreach ( $archive_files as $file ) {
				$files_to_upload[] = basename( $file );
			}

			$op_data['state']            = 'ready_to_push';
			$op_data['folder_id']        = $folder_id;
			$op_data['upload_id']        = $upload->uploadid;
			$op_data['upload_files']     = wp_json_encode( $files_to_upload );
			$op_data['current_file']     = 0;
			$op_data['local_backup_dir'] = $local_backup_path_name;
			$op_data['failures']         = 0;

			wp2pcloudfuncs::set_operation( $op_data );
		}
	}

	/**
	 * Clear all temporary files
	 *
	 * @return void
	 */
	public function clear_all_tmp_files(): void {

		$dir   = $this->base_dir . '/tmp';
		$files = glob( $dir . '/*' );

		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				// Never remove the web-access guard files; glob() matches them.
				// See WP2PcloudFuncs::guard_files().
				if ( wp2pcloudfuncs::is_guard_file( basename( $file ) ) ) {
					continue;
				}
				if ( is_file( $file ) && is_writable( $file ) ) {
					unlink( $file );
				}
			}
		}

		// Re-assert the directory hardening on every cleanup, so the invariant holds
		// regardless of how this directory was reached.
		wp2pcloudfuncs::harden_dir( $dir );
	}

	/**
	 * Collect all files in directory
	 *
	 * @param string $dir Directory to scan for files.
	 *
	 * @return array
	 */
	private function find_all_files( string $dir ): array {

		$root = scandir( $dir );

		if ( is_array( $root ) ) {

			$result = array();
			foreach ( $root as $value ) {
				if ( '.' === $value || '..' === $value ) {
					continue;
				}
				if ( in_array( $value, $this->skip_folders, true ) ) {
					continue;
				}

				// User exclusions: a matching folder is pruned here, so its subtree is never walked.
				if ( ! empty( $this->exclude_patterns ) ) {
					$relative = ltrim( substr( str_replace( '\\', '/', "$dir/$value" ), strlen( $this->scan_root ) ), '/' );
					if ( wp2pcloudfuncs::is_excluded_path( $relative, $this->exclude_patterns ) ) {
						$this->excluded_count++;
						continue;
					}
				}

				if ( is_file( "$dir/$value" ) ) {
					$result[] = "$dir/$value";
					continue;
				}
				foreach ( self::find_all_files( "$dir/$value" ) as $val ) {
					$result[] = $val;
				}
			}

			return $result;
		}

		return array();
	}

	/**
	 * Create ZIP archive procedure.
	 *
	 * @param array $files Array of files to be added to the ZIP archive.
	 * @param string $local_backup_dir Local backup directory.
	 *
	 * @return array
	 * @throws WP2PcloudBackupException
	 */
	private function create_zip( array $files, string $local_backup_dir ): array {

		wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='start_create_zip'>Starting with creating ZIP archive, please wait...</span>" );

		$final_zip_files = array();

		/**
		 * STEP 2 -> we will archive the rest of the files.
		 */

		wp2pclouddebugger::log( 'ZIP state - start zipping the rest of the files!' );

		$files_skipped  = array();
		$num_files      = count( $files );
		$actually_added = 0;

		// Split archives when PHP memory climbs past the working budget. This budget is
		// ALWAYS a positive number — see WP2PcloudFuncs::get_zip_memory_budget_mb(). Up to
		// 2.0.6 an unlimited memory_limit (which we set ourselves in set_execution_limits)
		// made this PHP_INT_MAX, disabling splitting entirely: the whole site went into one
		// archive, built by a single save_as_file() that logged nothing for its entire
		// duration and could not be survived on a memory-capped host.
		$max_memory_allowed = WP2PcloudFuncs::get_zip_memory_budget_mb();

		// Second, independent ceiling. Memory is a lagging indicator — ZipContainer holds a
		// ZipEntry per file, so a site with very many small files accumulates entries far
		// faster than it accumulates megabytes. Capping entries bounds both the per-archive
		// flush time and the blast radius of a killed worker.
		$max_entries_per_archive = (int) apply_filters( 'pcloud_zip_max_entries', 5000 );
		if ( $max_entries_per_archive < 100 ) {
			$max_entries_per_archive = 100;
		}

		// How often to emit a progress line. Doubles as the liveness heartbeat that the
		// stuck-backup watchdog reads (see wp2pcl_zip_is_stalled).
		$heartbeat_every = (int) apply_filters( 'pcloud_zip_heartbeat_entries', 250 );
		if ( $heartbeat_every < 1 ) {
			$heartbeat_every = 250;
		}

		$zip_started_at     = time();
		$entries_in_current = 0;
		$bytes_in_current   = 0;

		wp2pclouddebugger::log(
			'ZIP plan: ' . $num_files . ' files | split at ' . $max_memory_allowed . 'M or '
			. $max_entries_per_archive . ' entries | heartbeat every ' . $heartbeat_every
		);

		if ( $num_files > 500000 ) {
			wp2pcloudfuncs::set_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, 15000 );
		} elseif ( $num_files > 100000 ) {
			wp2pcloudfuncs::set_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, 6000 );
		} elseif ( $num_files > 40000 ) {
			wp2pcloudfuncs::set_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, 3000 );
		} elseif ( $num_files > 10000 ) {
			wp2pcloudfuncs::set_stored_val( PCLOUD_MAX_NUM_FAILURES_NAME, 1000 );
		}

		$zip = new ZipFile();

		$archive_index     = 1;
		$all_skipped_files = array();

		foreach ( $files as $file ) {
			if ( file_exists( $file ) && is_readable( $file ) ) {

				$file_limit       = 3.6;
				$file_limit_bytes = $file_limit * 1000 * 1000 * 1000; // 36000000... bytes

				$file_size       = filesize( $file );
				$file_path_short = str_replace( ABSPATH, '', $file );

				if ( is_bool( $file_size ) ) {
					$files_skipped[]     = $file_path_short . ' [ unknown size ]';
					$all_skipped_files[] = $file_path_short . ' [ unknown size ]';
					continue;
				}

				if ( intval( $file_size ) >= $file_limit_bytes ) {
					$file_size = round( ( $file_size / 1000 / 1000 ), 2 );
					if ( $file_size > 1000 ) {
						$file_size = round( ( $file_size / 1000 ), 2 ) . ' Gb';
					} else {
						$file_size .= ' Mb';
					}

					$files_skipped[]     = $file_path_short . ' [ ' . $file_size . ' / ' . $file_limit . ' Gb ]';
					$all_skipped_files[] = $file_path_short . ' [ ' . $file_size . ' / ' . $file_limit . ' Gb ]';
					continue;
				}

				try {
					$zip->add_file( $file, $file_path_short );
					$actually_added ++;
					$entries_in_current ++;
					$bytes_in_current += intval( $file_size );
				} catch ( Exception $e ) {
					wp2pclouddebugger::log( 'ZIP - failed to add file! Error: ' . $e->getMessage() . ' file: ' . $file_path_short );
				}

				// Progress heartbeat. Before 2.0.7 this loop was completely silent, so a
				// worker killed mid-ZIP left a debug log whose last line was "start zipping
				// the rest of the files" — indistinguishable from a backup still running.
				if ( 0 === ( $actually_added % $heartbeat_every ) ) {
					self::zip_heartbeat( $actually_added, $num_files, $archive_index, $zip_started_at );
				}

				$current_mem_usage = floatval( ( memory_get_usage() / 1024 / 1024 ) );

				$over_memory  = $current_mem_usage > $max_memory_allowed;
				$over_entries = $entries_in_current >= $max_entries_per_archive;

				if ( $over_memory || $over_entries ) {

					wp2pclouddebugger::log(
						'ZIP split triggered by ' . ( $over_memory ? 'memory' : 'entry count' )
						. ' [ mem ' . round( $current_mem_usage, 2 ) . 'M / ' . $max_memory_allowed . 'M, '
						. $entries_in_current . ' entries, ' . wp2pcloudfuncs::format_bytes( $bytes_in_current ) . ' raw ]'
					);

					try {

						$archive_index_str = str_pad( $archive_index, 3, '0', STR_PAD_LEFT );
						$final_zip_file    = $local_backup_dir . '/' . $archive_index_str . '_archive.zip';

						// Refresh the liveness stamp on both sides of the write: compressing a
						// full archive is the longest single operation in the phase and must
						// not be mistaken for a dead worker.
						self::zip_heartbeat( $actually_added, $num_files, $archive_index, $zip_started_at );

						$save_started = time();

						$zip->set_write_progress_callback( self::make_write_heartbeat( $archive_index, $actually_added, $num_files, $heartbeat_every ) );
						$zip->save_as_file( $final_zip_file );
						$zip->close();

						$final_zip_files[] = $final_zip_file;

						$size = wp2pcloudfuncs::format_bytes( filesize( $final_zip_file ) );

						wp2pcloudlogger::info( "[ $archive_index ] <span class='pcl_transl' data-i10nk='backup_file_size'>Backup file size:</span> ( $size )" );
						wp2pclouddebugger::log(
							'ZIP File ' . $archive_index . ' successfully closed! [ ' . $size . ' ] '
							. '( ' . $entries_in_current . ' entries in ' . ( time() - $save_started ) . 's write, '
							. wp2pcloudfuncs::format_bytes( memory_get_peak_usage( true ) ) . ' peak )'
						);

						self::zip_heartbeat( $actually_added, $num_files, $archive_index, $zip_started_at );

					} catch ( Exception $e ) {

						wp2pcloudlogger::info( "Error: failed to create zip archive! Check the 'debug' info ( right/top ) button for more info!" );
						wp2pclouddebugger::log( '--------- |||| -------- Failed to create ZIP file!' );
						wp2pclouddebugger::log( '--------- |||| -------- Error: ' . $e->getMessage() );

						throw new WP2PcloudBackupException( 'create_zip() save_as_file failed: ' . $e->getMessage(), 0, $e );
					}

					$archive_index++;

					$entries_in_current = 0;
					$bytes_in_current   = 0;

					$zip = null;

					sleep( 2 );

					$zip = new ZipFile();
				}
			}
		}

		if ( count( $all_skipped_files ) > 0 ) {
			foreach ( $all_skipped_files as $file ) {
				wp2pcloudlogger::notification( $file . ' was not added to the archive because of size or permissions!' );
			}
		}

		try {

			$archive_index_str = str_pad( $archive_index, 3, '0', STR_PAD_LEFT );
			$final_zip_file    = $local_backup_dir . '/' . $archive_index_str . '_archive.zip';

			self::zip_heartbeat( $actually_added, $num_files, $archive_index, $zip_started_at );

			$save_started = time();

			$zip->set_write_progress_callback( self::make_write_heartbeat( $archive_index, $actually_added, $num_files, $heartbeat_every ) );
			$zip->save_as_file( $final_zip_file );
			$zip->close();

			$final_zip_files[] = $final_zip_file;

			$size = wp2pcloudfuncs::format_bytes( filesize( $final_zip_file ) );

			wp2pcloudlogger::info( "[ $archive_index ] <span class='pcl_transl' data-i10nk='backup_file_size'>Backup file size:</span> ( $size )" );
			wp2pclouddebugger::log(
				'ZIP File ' . $archive_index . ' successfully closed! [ ' . $size . ' ] '
				. '( ' . $entries_in_current . ' entries in ' . ( time() - $save_started ) . 's write, '
				. wp2pcloudfuncs::format_bytes( memory_get_peak_usage( true ) ) . ' peak )'
			);

		} catch ( Exception $e ) {

			wp2pcloudlogger::info( "Error: failed to create zip archive! Check the 'debug' info ( right/top ) button for more info!" );
			wp2pclouddebugger::log( '--------- |||| -------- Failed to create ZIP file!' );
			wp2pclouddebugger::log( '--------- |||| -------- Error:' );
			wp2pclouddebugger::log( $e->getMessage() );
		}

		$zip = null;

		wp2pclouddebugger::log(
			'ZIP entries added [ ' . $actually_added . ' from ' . $num_files . ' ] in '
			. count( $final_zip_files ) . ' archive(s), ' . ( time() - $zip_started_at ) . 's total, '
			. wp2pcloudfuncs::format_bytes( memory_get_peak_usage( true ) ) . ' peak memory'
		);

		$num_skipped = count( $files_skipped );

		if ( $num_skipped > 0 ) {

			if ( $num_skipped > 50 ) {
				$files_skipped   = array_slice( $files_skipped, 0, 50 );
				$files_skipped[] = ' ... + ' . ( 50 - $num_skipped ) . ' entries';
			}

			$files_skipped_list = implode( '<br>', $files_skipped );
			wp2pcloudlogger::info( "<span style='color: red' class='pcl_transl' data-i10nk='error'>ERROR</span>: " . $num_skipped . " <span class='pcl_transl' data-i10nk='n_files_not_added_2_archive'>was not added to the archive, check the debug log for more details!</span>" );
			wp2pclouddebugger::log( "<span style='color: red'>ERROR:</span> files been skipped:" );
			wp2pclouddebugger::log( $files_skipped_list );
		}

		wp2pclouddebugger::log( 'ZIP archive - filling-up and closing' );

		return $final_zip_files;
	}

	/**
	 * Emit a ZIP-phase progress heartbeat.
	 *
	 * Two jobs. First, it writes a progress line to the debug log so the phase is no
	 * longer a silent black box — before 2.0.7 nothing at all was logged between
	 * "start zipping the rest of the files" and the first closed archive, so a worker
	 * killed by an fpm timeout or the OOM killer produced a log that looked identical
	 * to one still running. Second, it stamps `zip_heartbeat` into the operation state,
	 * which is the liveness signal the stalled-backup watchdog reads
	 * (see wp2pcl_zip_is_stalled() in the main plugin file).
	 *
	 * @param int $done          Entries added so far.
	 * @param int $total         Total candidate files.
	 * @param int $archive_index Archive currently being filled (1-based).
	 * @param int $started_at    Unix time the ZIP phase began.
	 *
	 * @return void
	 */
	private static function zip_heartbeat( int $done, int $total, int $archive_index, int $started_at ): void {

		static $beats = 0;

		$beats ++;

		$elapsed = time() - $started_at;
		$percent = ( $total > 0 ) ? round( ( $done / $total ) * 100, 1 ) : 0.0;

		wp2pclouddebugger::log(
			'ZIP progress: ' . $done . '/' . $total . ' (' . $percent . '%) | archive #'
			. $archive_index . ' | ' . $elapsed . 's elapsed'
		);

		self::stamp_zip_liveness( $done, $total );

		// The user-facing log is capped at 20 KB, so it gets a much coarser cadence than
		// the debug log — enough to show the backup is alive, not enough to flood it.
		if ( 0 === ( $beats % 10 ) ) {
			wp2pcloudlogger::info(
				"<span class='pcl_transl' data-i10nk='zip_progress'>Compressing files</span>: "
				. $done . '/' . $total . ' (' . $percent . '%)'
			);
		}
	}

	/**
	 * Stamp the watchdog's liveness signal into the operation row.
	 *
	 * Kept in the operation row so any other request (browser poll or cron tick) can
	 * tell a working backup from a dead one — see wp2pcl_zip_is_stalled().
	 *
	 * @param int $done  Entries added so far.
	 * @param int $total Total candidate files.
	 *
	 * @return void
	 */
	private static function stamp_zip_liveness( int $done, int $total ): void {

		$operation = wp2pcloudfuncs::get_operation();

		if ( isset( $operation['operation'] ) && 'upload' === $operation['operation'] ) {
			$operation['zip_heartbeat'] = time();
			$operation['zip_done']      = $done;
			$operation['zip_total']     = $total;
			wp2pcloudfuncs::set_operation( $operation );
		}
	}

	/**
	 * Build the progress callback used while one archive is written to disk.
	 *
	 * save_as_file() is the longest single call of the ZIP phase — adding entries only
	 * records them, the actual reading/compressing/writing of every byte happens here.
	 * Up to 2.0.9 it ran without a single log line or liveness stamp, so a worker killed
	 * mid-write left no trace of how far it got. The callback logs and stamps every
	 * $every entries or every 15 seconds, whichever comes first.
	 *
	 * @param int $archive_index Archive being written (1-based).
	 * @param int $done          Entries added in the ZIP phase so far (for the stamp).
	 * @param int $total         Total candidate files (for the stamp).
	 * @param int $every         Entry interval between beats.
	 *
	 * @return callable
	 */
	private static function make_write_heartbeat( int $archive_index, int $done, int $total, int $every ): callable {

		$started_at = time();
		$last_beat  = $started_at;

		return static function ( int $written, int $entries, int $bytes ) use ( $archive_index, $done, $total, $every, $started_at, &$last_beat ): void {

			$now = time();

			if ( $written < $entries && 0 !== ( $written % $every ) && ( $now - $last_beat ) < 15 ) {
				return;
			}

			$last_beat = $now;

			wp2pclouddebugger::log(
				'ZIP write: archive #' . $archive_index . ' | ' . $written . '/' . $entries . ' entries | '
				. wp2pcloudfuncs::format_bytes( $bytes ) . ' written | ' . ( $now - $started_at ) . 's'
			);

			self::stamp_zip_liveness( $done, $total );
		};
	}

	/**
	 * Create a remote directory
	 *
	 * @param string $dir_name Remote directory name.
	 *
	 * @return stdClass
	 */
	private function make_directory( string $dir_name = '/WORDPRESS_BACKUPS' ): stdClass {

		$dir_name = rtrim( $dir_name, '/' );

		$response = new stdClass();

		for ( $i = 1; $i < 4; $i ++ ) {
			$api_response = wp_remote_get( $this->apiep . '/createfolder?path=' . $dir_name . '&name=' . trim( $dir_name, '/' ) . '&access_token=' . $this->authkey );
			if ( is_array( $api_response ) && ! is_wp_error( $api_response ) ) {
				$response_raw = wp_remote_retrieve_body( $api_response );
				if ( is_string( $response_raw ) && ! is_wp_error( $response_raw ) ) {
					$response_json = json_decode( $response_raw );
					if ( ! is_bool( $response_json ) ) {
						$response = $response_json;
						wp2pclouddebugger::log( 'make_directory() - OK' );
						break;
					} else {
						wp2pclouddebugger::log( 'make_directory() - failed to convert the response JSON to object! Will retry!' );
					}
				} else {
					wp2pclouddebugger::log( 'make_directory() - no response body detected! Will retry!' );
				}
			} else {
				$error = '';
				if ( is_wp_error( $api_response ) ) {
					$error = $api_response->get_error_message();
				}
				wp2pclouddebugger::log( 'make_directory() - api call failed ! [ ' . $error . ' ] Will retry!' );
			}

			sleep( 5 * $i );
		}

		return $response;
	}

	/**
	 * Get Upload directory ID
	 *
	 * @return int
	 * @throws WP2PcloudBackupException
	 */
	private function get_upload_dir_id(): int {
		$last_error = '';

		$backup_file_index = wp2pcloudfuncs::get_stored_val( PCLOUD_BACKUP_FILE_INDEX );
		if ( empty( $backup_file_index ) ) {
			$backup_file_index = time();
			wp2pcloudfuncs::set_stored_val( PCLOUD_BACKUP_FILE_INDEX, $backup_file_index );
		}

		$dir_name       = gmdate( 'Ymd_Hi', $backup_file_index );
		$final_dir_name = rtrim( PCLOUD_BACKUP_DIR, '/' ) . '/' . $dir_name;
		$final_dir_name = ltrim( $final_dir_name, '/' );

		wp2pclouddebugger::log( 'get_upload_dir_id() - target path: /' . $final_dir_name );

		$folder_id = 0;
		for ( $i = 1; $i < 4; $i++ ) {

			$response     = null;
			$response_raw = '';

			$list_folder_url = $this->apiep . '/listfolder?path=/' . rawurlencode( $final_dir_name ) . '&access_token=' . $this->authkey;
			// Replace the encoded slashes so pCloud receives the path unchanged.
			$list_folder_url = str_replace( '%2F', '/', $list_folder_url );

			$api_response = wp_remote_get( $list_folder_url );
			if ( is_wp_error( $api_response ) ) {
				$last_error = $api_response->get_error_message();
				wp2pclouddebugger::log( 'get_upload_dir_id() - transport error: ' . $last_error );
			} elseif ( is_array( $api_response ) ) {
				$response_raw = (string) wp_remote_retrieve_body( $api_response );
				$status_code  = (int) wp_remote_retrieve_response_code( $api_response );
				if ( '' === $response_raw ) {
					$last_error = 'empty body (HTTP ' . $status_code . ')';
					wp2pclouddebugger::log( 'get_upload_dir_id() - ' . $last_error );
				} else {
					$response = json_decode( $response_raw );
					if ( ! is_object( $response ) ) {
						$last_error = 'malformed JSON (HTTP ' . $status_code . '): ' . substr( $response_raw, 0, 200 );
						wp2pclouddebugger::log( 'get_upload_dir_id() - ' . $last_error );
						$response = null;
					}
				}
			}

			if ( is_object( $response ) && property_exists( $response, 'metadata' ) && property_exists( $response->metadata, 'folderid' ) ) {

				$folder_id = intval( $response->metadata->folderid );

			} elseif ( is_object( $response ) && property_exists( $response, 'result' ) && 2005 === intval( $response->result ) ) {

				// Target folder doesn't exist yet — create the chain.
				wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='backup_in_fld'>Backup will be in folder:</span> " . esc_html( $final_dir_name ) );

				$folders     = explode( '/', $final_dir_name );
				$num_folders = count( $folders );
				$final_path  = '';
				$res         = new stdClass();

				for ( $n = 0; $n < $num_folders; $n++ ) {
					if ( ! empty( $folders[ $n ] ) ) {
						$final_path .= '/' . $folders[ $n ];
						$res         = self::make_directory( $final_path . '/' );
					}
				}

				if ( is_object( $res ) && property_exists( $res, 'metadata' ) && property_exists( $res->metadata, 'folderid' ) ) {
					$folder_id = intval( $res->metadata->folderid );
				} else {
					$last_error = 'chain createfolder did not return a folderid';
					wp2pclouddebugger::log( 'get_upload_dir_id() - ' . $last_error . ' — last response: ' . wp_json_encode( $res ) );
				}
			} elseif ( is_object( $response ) && property_exists( $response, 'result' ) ) {

				// pCloud returned a non-zero, non-2005 result. Surface the actual reason so
				// support can diagnose it instead of the previous blank "Check below:" log.
				$result_code = intval( $response->result );
				$error_text  = property_exists( $response, 'error' ) && is_string( $response->error ) ? $response->error : '';

				switch ( $result_code ) {
					case 1000:
					case 2000:
					case 2094:
						$hint = 'your pCloud access token appears to be invalid or expired — please re-authenticate';
						break;
					case 2003:
						$hint = 'access denied — the access token does not have permission for this folder';
						break;
					case 2010:
						$hint = 'invalid path — check PCLOUD_BACKUP_DIR (' . PCLOUD_BACKUP_DIR . ')';
						break;
					default:
						$hint = '';
				}

				$last_error = 'pCloud result=' . $result_code . ( '' !== $error_text ? ' (' . $error_text . ')' : '' ) . ( '' !== $hint ? ' — ' . $hint : '' );
				wp2pclouddebugger::log( 'get_upload_dir_id() - ' . $last_error );
				wp2pcloudlogger::info( '<span style="color: red">pCloud error:</span> ' . esc_html( $last_error ) );
			} else {

				wp2pclouddebugger::log(
					'get_upload_dir_id() - unrecognized response shape. Raw body (first 500 bytes): '
					. substr( $response_raw, 0, 500 )
				);
			}

			if ( 0 < $folder_id ) {
				break;
			}

			sleep( 5 * $i );
		}

		if ( 0 === $folder_id ) {

			wp2pclouddebugger::log( 'get_upload_dir_id() - exhausted retries; last error: ' . $last_error );
			wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='invalid_resp_from_server'>Invalid response from the server:</span> " . esc_html( $last_error ) );
			wp2pcloudfuncs::set_operation();

			throw new WP2PcloudBackupException( 'get_upload_dir_id() failed to resolve a remote folder id: ' . $last_error );
		}

		return $folder_id;
	}

	/**
	 * Chunked upload procedure
	 *
	 * @param string $path File path to be backed-up.
	 * @param int    $folder_id pCloud Folder ID.
	 * @param int    $upload_id pCloud Upload ID.
	 * @param int    $uploadoffset Upload offset.
	 * @param int    $num_failures Number of failures, will increase the wait time before the next try.
	 *
	 * @return int
	 */
	public function upload_chunk( string $path, int $folder_id = 0, int $upload_id = 0, int $uploadoffset = 0, int $num_failures = 0 ): int {

		if ( ! file_exists( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='invalid_file_provided'>Invalid file provided!</span>" );
			wp2pclouddebugger::log( 'upload_chunk() - Invalid file provided! [ ' . $path . ' ]' );

			// Advance past this file so the state machine moves on to the next one.
			return intval( $uploadoffset + $this->part_size );
		}

		$filesize = abs( filesize( $path ) );
		$this->set_chunk_size( $filesize );

		if ( $uploadoffset >= $filesize ) {
			return $uploadoffset;
		}

		$params = array(
			'uploadid'     => $upload_id,
			'uploadoffset' => $uploadoffset,
		);

		// Complicated file operations, currently not supported by: WP_Filesystem.
		$file = fopen( $path, 'rb' ); // phpcs:ignore
		if ( false === $file ) {
			wp2pclouddebugger::log( 'upload_chunk() - fopen failed [ ' . $path . ' ]' );
			return $uploadoffset;
		}

		try {
			if ( $uploadoffset > 0 ) {
				fseek( $file, $uploadoffset ); // phpcs:ignore
			}
			$content = fread( $file, $this->part_size ); // phpcs:ignore
			$bytes   = is_string( $content ) ? strlen( $content ) : 0;

			if ( $bytes > 0 ) {
				try {
					$this->write( $content, $params );
					$uploadoffset += $bytes;
				} catch ( Exception $e ) {
					$dbg_msg = $e->getMessage();

					if ( self::PCLOUD_ERR_UPLOAD_WRITE === $e->getCode() ) {
						// Offset mismatch: resume where pCloud says the session is, or give the file up.
						$resume_from = $this->resync_upload_offset( $upload_id, $uploadoffset, $filesize );
						if ( $resume_from < 0 ) {
							throw new WP2PcloudUploadException( 'upload_chunk() - pCloud rejects upload session ' . $upload_id . ' at offset ' . $uploadoffset . ' and it cannot be resumed', $uploadoffset, true, self::PCLOUD_ERR_UPLOAD_WRITE );
						}
						return $resume_from; // Next poll continues from the corrected offset.
					}

					wp2pclouddebugger::log( 'upload_chunk() - write exception: ' . $dbg_msg );

					// Transport error / timeout. After a few in a row at the same offset ask pCloud
					// what the session really holds (a chunk may have landed although its response
					// was lost) and give a wedged session up instead of retrying it for days.
					$resume_from = $this->recover_after_write_failure( $upload_id, $uploadoffset, $filesize, $num_failures + 1 );
					if ( $resume_from > $uploadoffset ) {
						return $resume_from;
					}

					$retry_in = $num_failures * 2;
					if ( $retry_in > 60 ) {
						$retry_in = 60;
					}
					wp2pcloudlogger::info( 'Upload failed with message: ' . $dbg_msg . ' will retry in: ' . $retry_in . ' sec.' );
					if ( $retry_in > 0 ) {
						sleep( $retry_in );
					}
					// Return unchanged offset so the event processor counts this as a failure.
				}
			}
		} finally {
			fclose( $file ); // phpcs:ignore
		}

		return $uploadoffset;
	}


	/**
	 * Upload procedure
	 *
	 * @param string $path File path to be backed-up.
	 * @param int    $upload_id Upload ID.
	 * @param int    $uploadoffset Upload Offset.
	 *
	 * @return int
	 * @throws Exception Standart Exception can be thrown.
	 */
	public function upload( string $path, int $upload_id = 0, int $uploadoffset = 0 ): int {
		if ( ! file_exists( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			wp2pcloudlogger::info( "<span class='pcl_transl' data-i10nk='invalid_file_provided'>Invalid file provided!</span>" );
			wp2pclouddebugger::log( 'upload() -> Invalid file provided!' );

			return intval( $uploadoffset + $this->part_size );
		}

		$filesize = abs( filesize( $path ) );
		$this->set_chunk_size( $filesize );

		if ( $uploadoffset >= $filesize ) {
			return $uploadoffset;
		}

		$params = array(
			'uploadid'     => $upload_id,
			'uploadoffset' => $uploadoffset,
		);

		$file = fopen( $path, 'rb' ); // phpcs:ignore
		if ( false === $file ) {
			throw new Exception( 'upload() -> fopen failed for ' . $path );
		}

		if ( $uploadoffset > 0 ) {
			fseek( $file, $uploadoffset ); // phpcs:ignore
		}

		try {
			while ( ! feof( $file ) ) {
				$content = fread( $file, $this->part_size ); // phpcs:ignore
				$bytes   = is_string( $content ) ? strlen( $content ) : 0;
				if ( $bytes < 1 ) {
					break;
				}

				$num_failures = 0;
				do {
					try {
						if ( PCLOUD_DEBUG ) {
							wp2pclouddebugger::log( 'upload() -> prep2write (offset=' . $uploadoffset . ', bytes=' . $bytes . ')' );
						}

						$this->write( $content, $params );

						$params['uploadoffset'] += $bytes;
						$uploadoffset           += $bytes;
						$num_failures            = 0;
						continue 2; // Next chunk.

					} catch ( Exception $e ) {
						$dbg_ex = $e->getMessage();
						wp2pcloudlogger::info( 'ERR: ' . $dbg_ex . ' [id: ' . $upload_id . ' | offset: ' . $uploadoffset . ']' );
						wp2pclouddebugger::log( 'upload() -> Exception: ' . $dbg_ex );

						if ( self::PCLOUD_ERR_UPLOAD_WRITE === $e->getCode() ) {
							// Offset mismatch: retrying the same offset can never succeed. Ask pCloud
							// where the session is and carry on from there, or give the file up.
							$resume_from = $this->resync_upload_offset( $upload_id, $uploadoffset, $filesize );
							if ( $resume_from < 0 ) {
								throw new WP2PcloudUploadException( 'upload() - pCloud rejects upload session ' . $upload_id . ' at offset ' . $uploadoffset . ' and it cannot be resumed', $uploadoffset, true, self::PCLOUD_ERR_UPLOAD_WRITE );
							}
							$uploadoffset           = $resume_from;
							$params['uploadoffset'] = $resume_from;
							fseek( $file, $resume_from ); // phpcs:ignore
							continue 2; // Re-read the chunk from the corrected offset.
						}

						$num_failures++;

						$resume_from = $this->recover_after_write_failure( $upload_id, $uploadoffset, $filesize, $num_failures );
						if ( $resume_from > $uploadoffset ) {
							$uploadoffset           = $resume_from;
							$params['uploadoffset'] = $resume_from;
							fseek( $file, $resume_from ); // phpcs:ignore
							continue 2; // A chunk did land on pCloud; carry on after it.
						}

						$retry_in = min( $num_failures * 5, 30 );
						sleep( $retry_in );
					}
				} while ( $num_failures < 10 );

				// Retries exhausted for this chunk: do not silently advance — the chunk is missing on
				// pCloud. Report the offset we did reach so the caller can persist that progress.
				throw new WP2PcloudUploadException( 'upload() - chunk upload exhausted retries at offset ' . $uploadoffset, $uploadoffset );
			}
		} finally {
			fclose( $file ); // phpcs:ignore
		}

		return $uploadoffset;
	}

	/**
	 * Ask pCloud how many bytes an upload session already holds (`upload_info`).
	 *
	 * @param int $upload_id pCloud Upload ID.
	 *
	 * @return int Bytes held by the session, or -1 when pCloud could not tell us.
	 */
	public function get_upload_session_size( int $upload_id ): int {

		$get_params = array(
			'uploadid'     => $upload_id,
			'access_token' => $this->authkey,
		);

		$api_response = wp_remote_get( $this->apiep . '/upload_info?' . http_build_query( $get_params ) );
		if ( is_wp_error( $api_response ) || ! is_array( $api_response ) ) {
			$error = is_wp_error( $api_response ) ? $api_response->get_error_message() : 'unknown transport error';
			wp2pclouddebugger::log( 'get_upload_session_size() - api call failed ! [ ' . $error . ' ]' );
			return -1;
		}

		$response_json = json_decode( wp_remote_retrieve_body( $api_response ), true );
		if ( is_array( $response_json ) && isset( $response_json['result'], $response_json['size'] ) && 0 === intval( $response_json['result'] ) ) {
			return max( 0, intval( $response_json['size'] ) );
		}

		wp2pclouddebugger::log( 'get_upload_session_size() - unexpected response: ' . wp_json_encode( $response_json ) );

		return -1;
	}

	/**
	 * Recover from repeated transport failures (timeouts, connection errors) of `upload_write`.
	 *
	 * pCloud answers a write at a stale offset with 2068 (handled by resync_upload_offset()),
	 * but two other shapes were seen on wp.cincev.com (2026-11-04):
	 *  - the chunk reached pCloud and only the response was lost — the next write at our
	 *    offset would get 2068 anyway, so ask `upload_info` straight away and resume behind
	 *    the bytes pCloud holds;
	 *  - a wedged session: `upload_info` answers instantly, yet every `upload_write` to that
	 *    session (any offset, even an append) hangs until the client times out. Retrying it
	 *    would spin for up to `max_num_failures` ticks (days). Abandon the session instead;
	 *    the event processor then opens a fresh one and uploads the file again.
	 * When `upload_info` fails too the network itself is down: keep retrying as before.
	 *
	 * @param int $upload_id    pCloud Upload ID.
	 * @param int $uploadoffset Offset the failed write was aimed at.
	 * @param int $filesize     Size of the local file being uploaded.
	 * @param int $consecutive  Consecutive failed writes at this offset, including this one.
	 *
	 * @return int Offset to resume from (greater than $uploadoffset), or -1 to retry as usual.
	 * @throws WP2PcloudUploadException When the session must be abandoned (session_unusable = true).
	 */
	private function recover_after_write_failure( int $upload_id, int $uploadoffset, int $filesize, int $consecutive ): int {

		$probe_after   = max( 1, intval( apply_filters( 'pcloud_upload_probe_after_failures', 3 ) ) );
		$abandon_after = max( $probe_after, intval( apply_filters( 'pcloud_upload_abandon_after_failures', 6 ) ) );

		if ( $consecutive < $probe_after || $upload_id <= 0 ) {
			return -1;
		}

		$remote_size = $this->get_upload_session_size( $upload_id );

		if ( $remote_size < 0 ) {
			wp2pclouddebugger::log( 'recover_after_write_failure() - session ' . $upload_id . ': upload_info failed as well after ' . $consecutive . ' failed writes; network trouble, keep retrying' );
			return -1;
		}

		if ( $remote_size > $uploadoffset && $remote_size <= $filesize ) {
			wp2pclouddebugger::log( 'recover_after_write_failure() - session ' . $upload_id . ': local offset ' . $uploadoffset . ', pCloud holds ' . $remote_size . ' bytes (a write landed without a response); resuming from ' . $remote_size );
			wp2pcloudlogger::info( 'Upload offset resynced with pCloud: resuming from ' . $remote_size . ' bytes.' );
			return $remote_size;
		}

		if ( $consecutive >= $abandon_after ) {
			wp2pclouddebugger::log( 'recover_after_write_failure() - session ' . $upload_id . ' answers upload_info (' . $remote_size . ' bytes) but ' . $consecutive . ' consecutive writes at offset ' . $uploadoffset . ' failed; abandoning session' );
			throw new WP2PcloudUploadException( 'upload session ' . $upload_id . ' no longer accepts writes at offset ' . $uploadoffset . ' (' . $consecutive . ' failures in a row); abandoning it', $uploadoffset, true );
		}

		wp2pclouddebugger::log( 'recover_after_write_failure() - session ' . $upload_id . ': pCloud holds ' . $remote_size . ' bytes, local offset ' . $uploadoffset . '; failure ' . $consecutive . '/' . $abandon_after . ' before the session is abandoned' );

		return -1;
	}

	/**
	 * Recover from pCloud result 2068 ("Error writing to upload.").
	 *
	 * pCloud keeps every byte that reached it before a chunk request was cut short, so its
	 * idea of the session offset can drift away from ours; it then rejects every write at
	 * our offset with 2068. Ask it where the session really is and resume from there — the
	 * bytes it holds are a prefix of the local file, so no data is lost.
	 *
	 * @param int $upload_id    pCloud Upload ID.
	 * @param int $local_offset Offset we tried to write at.
	 * @param int $filesize     Size of the local file being uploaded.
	 *
	 * @return int Offset to resume from, or -1 when the session cannot be reused.
	 */
	private function resync_upload_offset( int $upload_id, int $local_offset, int $filesize ): int {

		$remote_size = $this->get_upload_session_size( $upload_id );

		if ( $remote_size < 0 || $remote_size > $filesize ) {
			wp2pclouddebugger::log( 'resync_upload_offset() - session ' . $upload_id . ' unusable (pCloud reports ' . $remote_size . ' bytes, local file is ' . $filesize . ')' );
			return -1;
		}

		if ( $remote_size === $local_offset ) {
			// pCloud agrees with our offset yet still rejects the write: nothing left to resync.
			wp2pclouddebugger::log( 'resync_upload_offset() - session ' . $upload_id . ' rejects offset ' . $local_offset . ' although pCloud reports the same size; abandoning session' );
			return -1;
		}

		wp2pclouddebugger::log( 'resync_upload_offset() - session ' . $upload_id . ': local offset ' . $local_offset . ', pCloud holds ' . $remote_size . ' bytes; resuming from ' . $remote_size );
		wp2pcloudlogger::info( 'Upload offset resynced with pCloud: resuming from ' . $remote_size . ' bytes.' );

		return $remote_size;
	}

	/**
	 * Prepare to initiate the Upload process
	 *
	 * @return stdClass
	 * @throws Exception Standart Exception can be thrown.
	 */
	public function create_upload(): stdClass {

		for ( $i = 1; $i < 4; $i++ ) {

			wp2pclouddebugger::log( 'create_upload() - trying to get new upload_id from: ' . $this->apiep . '/upload_create?access_token=...' );

			$api_response = wp_remote_get( $this->apiep . '/upload_create?access_token=' . $this->authkey );
			if ( is_array( $api_response ) && ! is_wp_error( $api_response ) ) {
				$response_raw = wp_remote_retrieve_body( $api_response );
				if ( is_string( $response_raw ) && '' !== $response_raw ) {
					$response_json = json_decode( $response_raw );
					if ( is_object( $response_json ) && property_exists( $response_json, 'uploadid' ) ) {
						wp2pclouddebugger::log( 'create_upload() - OK' );
						return $response_json;
					}
					$last_error = 'response missing uploadid';
					wp2pclouddebugger::log( 'create_upload() - ' . $last_error );
				} else {
					$last_error = 'no response body';
					wp2pclouddebugger::log( 'create_upload() - ' . $last_error );
				}
			} else {
				$last_error = is_wp_error( $api_response ) ? $api_response->get_error_message() : 'unknown transport error';
				wp2pclouddebugger::log( 'create_upload() - api call failed ! [ ' . $last_error . ' ]' );
			}

			sleep( 5 * $i );
		}

		// All retries exhausted; do not return an empty stdClass (which callers accepted as
		// "success" and then read an undefined ->uploadid, yielding int 0 on coerce, which in
		// turn led pCloud to reject every chunk for hours).
		throw new Exception( 'create_upload() exhausted retries: ' . $last_error );
	}

	/**
	 * After successfully upload - we need to call "save" procedure.
	 *
	 * @param int    $upload_id pCloud Upload ID.
	 * @param string $name File name to save.
	 * @param int    $folder_id pCloud Folder ID.
	 *
	 * @return void
	 * @throws Exception Standart Exception can be thrown.
	 */
	public function save( int $upload_id, string $name, int $folder_id ): void {

		$get_params = array(
			'uploadid'     => $upload_id,
			'name'         => rawurlencode( $name ),
			'folderid'     => $folder_id,
			'access_token' => rawurlencode( $this->authkey ),
		);

		$api_response = wp_remote_get( $this->apiep . '/upload_save?' . http_build_query( $get_params ) );
		if ( is_array( $api_response ) && ! is_wp_error( $api_response ) ) {
			$response_raw = wp_remote_retrieve_body( $api_response );
			if ( is_string( $response_raw ) && ! is_wp_error( $response_raw ) ) {
				wp2pclouddebugger::log( 'save() - File remotelly saved ! [ uplid: ' . $upload_id . ', name: ' . $name . ', fldid: ' . $folder_id . ' ]' );
			} else {
				wp2pclouddebugger::log( 'save() - no response body detected!' );
			}
		} else {
			$error = '';
			if ( is_wp_error( $api_response ) ) {
				$error = $api_response->get_error_message();
			}
			wp2pclouddebugger::log( 'save() - api call failed ! [ ' . $error . ' ]' );
		}
	}

	/**
	 * Upload - write content chunk
	 *
	 * @param string     $content String content to be writen.
	 * @param array|null $get_params Additinal request params.
	 *
	 * @return void
	 * @throws Exception Standart Exception can be thrown.
	 */
	private function write( string $content, ?array $get_params ): void {

		$err_message = 'failed to write to upload!';
		$err_code    = 0; // pCloud `result` code; carried on the exception so callers can react to 2068.

		$get_params['access_token'] = $this->authkey;

		$args = array(
			'method'      => 'POST', // Adjust as needed
			'timeout'     => 45,
			'redirection' => 5,
			// 'httpversion' => '1.0',
			'blocking'    => true,
			'headers'     => array(
				'Content-Type'   => 'application/octet-stream',
				'Content-Length' => strlen( $content ),
				'Expect'         => '',
			),
			'body'        => $content, // Ensure this matches the server's expected format
			'cookies'     => array(),
		);

		$api_response = wp_remote_request( $this->apiep . '/upload_write?' . http_build_query( $get_params ), $args );
		if ( is_array( $api_response ) && ! is_wp_error( $api_response ) ) {
			$response_body = wp_remote_retrieve_body( $api_response );

			$response_json = json_decode( $response_body, true );
			if ( ! is_bool( $response_json ) ) {
				if ( is_array( $response_json ) && isset( $response_json['result'] ) ) {
					if ( 0 === intval( $response_json['result'] ) ) {
						return;
					}
					$err_code = intval( $response_json['result'] );
					if ( isset( $response_json['error'] ) && is_string( $response_json['error'] ) ) {
						$err_message = trim( $response_json['error'] );
					} else {
						wp2pclouddebugger::log( 'write() - unexpected msg returned: ' . wp_json_encode( $response_json ) );
					}
				}
			} else {
				$err_message = 'write error json decode message:' . json_last_error_msg();
			}
		} else {
			if ( is_wp_error( $api_response ) ) {
				$err_message = $api_response->get_error_message();
			}
		}

		wp2pclouddebugger::log( 'write() - api call failed ! [ ' . $err_message . ' ] (code ' . $err_code . ', uploadid ' . intval( $get_params['uploadid'] ?? 0 ) . ', offset ' . intval( $get_params['uploadoffset'] ?? 0 ) . ')' );

		throw new Exception( $err_message, $err_code );
	}

	/**
	 * Validate the ZIP archives in the folder.
	 *
	 * @param string $target_folder Target folder.
	 *
	 * @return void
	 * @throws Exception Throws exception if issue is detected.
	 */
	private function validate_zip_archive_in_dir( string $target_folder ): void {

		$target_folder = rtrim( $target_folder, '/' ) . '/';
		$handle        = opendir( $target_folder );
		if ( $handle ) {
			while ( $entry = readdir( $handle ) ) {
				if ( preg_match( '/\.zip$/', $entry ) ) {

					$file = $target_folder . $entry;

					$zip          = new ZipArchive();
					$open_archive = $zip->open( $file, ZIPARCHIVE::CHECKCONS );

					if ( is_bool( $open_archive ) && ! $open_archive ) {

						$zip->close();
						$zip = null;

						throw new Exception( 'error opening zip for validation! [ ' . $file . ' ]' );

					}

					if ( is_int( $open_archive ) ) {
						switch ( $open_archive ) {

							case ZipArchive::ER_MULTIDISK:
							case ZipArchive::ER_OK:
								break;

							case ZipArchive::ER_NOZIP:
								throw new Exception( 'not a zip archive [ ' . $entry . ' ]' );
							case ZipArchive::ER_INCONS:
								throw new Exception( 'zip archive inconsistent [ ' . $entry . ' ]' );
							case ZipArchive::ER_CRC:
								throw new Exception( 'checksum failed [ ' . $entry . ' ]' );
							case ZipArchive::ER_INTERNAL:
								throw new Exception( 'internal error [ ' . $entry . ' ]' );
							case ZipArchive::ER_EOF:
								throw new Exception( 'premature EOF [ ' . $entry . ' ]' );
							case ZipArchive::ER_CHANGED:
								throw new Exception( 'entry has been changed [ ' . $entry . ' ]' );
							case ZipArchive::ER_MEMORY:
								throw new Exception( 'memory allocation failure [ ' . $entry . ' ]' );
							case ZipArchive::ER_ZLIB:
								throw new Exception( 'zlib error [ ' . $entry . ' ]' );
							case ZipArchive::ER_TMPOPEN:
								throw new Exception( 'failure to create temporary file. [ ' . $entry . ' ]' );
							case ZipArchive::ER_OPEN:
								throw new Exception( 'can\'t open file [ ' . $entry . ' ]' );
							case ZipArchive::ER_SEEK:
								throw new Exception( 'seek error [ ' . $entry . ' ]' );
							case ZipArchive::ER_NOENT:
								throw new Exception( 'ZIP file not found! [ ' . $entry . ' ]' );

							default:
								throw new Exception( 'unknown error occurred: ' . $open_archive . ' [ ' . $entry . ' ]' );
						}
					}

					if ( ! is_bool( $zip ) ) {
						$zip->close();
					}
					$zip = null;

					wp2pclouddebugger::log( $entry . ' seems valid ZIP archive!' );
				}
			}

			closedir( $handle );
		}
	}

	/**
	 * Set the chunk size, based on the archive size.
	 *
	 * @param int $filesize ZIP Archive file.
	 *
	 * @return void
	 */
	public function set_chunk_size( int $filesize ): void {

		if ( ! is_numeric( $filesize ) ) {
			return;
		}

		if ( $filesize > ( 100 * 1000 * 1000 ) ) { // If Archive size is higher than 100MB.
			$this->part_size = 10 * 1000 * 1000;
		}
	}

	/**
	 * Get a new upload_id in case it's not recognized.
	 *
	 * @return void
	 * @throws Exception
	 * @deprecated Do we need this method?
	 */
	public function get_new_upload_id(): void {

		wp2pclouddebugger::log( 'get_new_upload_id() - started!' );

		$op_data = wp2pcloudfuncs::get_operation();

		$upload = $this->create_upload();
		if ( ! is_object( $upload ) ) {
			wp2pclouddebugger::log( 'File -> upload -> "get_new_upload_id" not returning the expected data!' );
			throw new Exception( 'File -> upload -> "get_new_upload_id" not returning the expected data!' );
		} else if ( property_exists( $upload, 'uploadid' ) || isset( $upload->uploadid ) ) {

			$op_data['state']        = 'ready_to_push';
			$op_data['upload_id']    = $upload->uploadid;
			$op_data['current_file'] = 0;
			$op_data['failures']     = 0;

			wp2pclouddebugger::log( 'get_new_upload_id() - new upload_id provided: ' . $upload->uploadid );

			wp2pcloudfuncs::set_operation( $op_data );
		}
	}

	/**
	 * Retention (v2.0.12): remove this site's oldest backup folders on pCloud so that at most
	 * `$keep` remain. Opt-in; called only after a backup has completed and its state was reset.
	 *
	 * Deliberately conservative:
	 *  - Looks only inside this site's own folder (PCLOUD_BACKUP_DIR).
	 *  - Considers only sub-folders named like the plugin names them (`YYYYMMDD_HHMM`). Anything
	 *    else — older naming schemes, folders the user created by hand — is never touched.
	 *  - Never deletes the folder of the backup that just finished (`$current_folder_id`), and
	 *    never goes below two remaining backups whatever `$keep` says.
	 *  - A listing or delete failure is logged and skipped; nothing is retried, nothing throws.
	 *  - At most `$max_per_run` folders go per call. This runs inside the poll / cron request
	 *    that finished the backup, and each delete is one pCloud round-trip; a site enabling
	 *    retention with 80 old backups must not turn that request into a minute-long one. The
	 *    rest goes after the next backups.
	 *
	 * @param int $keep              How many most-recent backups to keep.
	 * @param int $current_folder_id pCloud folder id of the backup that just completed.
	 * @param int $max_per_run       Upper bound on deletions per call.
	 *
	 * @return string[] Names of the folders that were deleted.
	 */
	public function prune_old_backups( int $keep, int $current_folder_id = 0, int $max_per_run = 5 ): array {

		$keep        = max( 2, $keep );
		$max_per_run = max( 1, $max_per_run );

		$list_url = $this->apiep . '/listfolder?path=/' . str_replace( '%2F', '/', rawurlencode( PCLOUD_BACKUP_DIR ) ) . '&access_token=' . $this->authkey;
		$response = wp_remote_get( $list_url );
		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			wp2pclouddebugger::log( 'prune_old_backups() - listfolder failed: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'no response' ) );
			return array();
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ) );
		if ( ! is_object( $body ) || ! property_exists( $body, 'result' ) || 0 !== intval( $body->result )
			|| ! property_exists( $body, 'metadata' ) || ! property_exists( $body->metadata, 'contents' ) || ! is_array( $body->metadata->contents ) ) {
			wp2pclouddebugger::log( 'prune_old_backups() - unexpected listfolder response: ' . substr( (string) wp_remote_retrieve_body( $response ), 0, 200 ) );
			return array();
		}

		$backups = array();
		foreach ( $body->metadata->contents as $item ) {
			if ( ! is_object( $item ) || empty( $item->isfolder ) || ! isset( $item->name, $item->folderid ) ) {
				continue;
			}
			if ( ! preg_match( '/^\d{8}_\d{4}$/', (string) $item->name ) ) {
				continue; // Not one of ours.
			}
			$backups[ (string) $item->name ] = intval( $item->folderid );
		}

		// Folder names are UTC timestamps, so sorting by name is sorting by age.
		krsort( $backups, SORT_STRING );

		if ( count( $backups ) <= $keep ) {
			wp2pclouddebugger::log( 'prune_old_backups() - ' . count( $backups ) . ' backup(s) on pCloud, keeping ' . $keep . ': nothing to remove' );
			return array();
		}

		// Oldest first, so a capped run always removes the oldest ones.
		$victims = array_reverse( array_slice( $backups, $keep, null, true ), true );
		$deleted = array();

		wp2pclouddebugger::log( 'prune_old_backups() - ' . count( $backups ) . ' backup(s) on pCloud, keeping ' . $keep . ', ' . count( $victims ) . ' to remove (max ' . $max_per_run . ' now)' );

		foreach ( $victims as $name => $folder_id ) {
			if ( count( $deleted ) >= $max_per_run ) {
				break;
			}
			if ( $folder_id < 1 || $folder_id === $current_folder_id ) {
				continue;
			}

			$del_url = $this->apiep . '/deletefolderrecursive?folderid=' . $folder_id . '&access_token=' . $this->authkey;
			$del     = wp_remote_get( $del_url );
			$del_ok  = false;
			if ( ! is_wp_error( $del ) && is_array( $del ) ) {
				$del_body = json_decode( (string) wp_remote_retrieve_body( $del ) );
				$del_ok   = is_object( $del_body ) && property_exists( $del_body, 'result' ) && 0 === intval( $del_body->result );
				if ( ! $del_ok ) {
					wp2pclouddebugger::log( 'prune_old_backups() - delete of ' . $name . ' (folderid ' . $folder_id . ') refused: ' . substr( (string) wp_remote_retrieve_body( $del ), 0, 200 ) );
				}
			} else {
				wp2pclouddebugger::log( 'prune_old_backups() - delete of ' . $name . ' failed: ' . ( is_wp_error( $del ) ? $del->get_error_message() : 'no response' ) );
			}

			if ( $del_ok ) {
				$deleted[] = (string) $name;
				wp2pclouddebugger::log( 'prune_old_backups() - removed old backup ' . $name . ' (folderid ' . $folder_id . ')' );
			}
		}

		return $deleted;
	}

}
