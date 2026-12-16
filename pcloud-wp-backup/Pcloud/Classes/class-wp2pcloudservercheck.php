<?php
/**
 * WP2PcloudServerCheck class
 *
 * @file class-wp2pcloudservercheck.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

/**
 * Tells the site owner, before and during a backup, what to expect from this server.
 *
 * Nothing is probed: PHP cannot read a web server's request limit, and provoking it would block
 * a worker for minutes. Everything here was measured while real backups and restores ran.
 */
class WP2PcloudServerCheck {

	/** A measured request limit is trusted for this long; the host may have raised it since. */
	private const LIMIT_MAX_AGE = 90 * 86400;

	/** Below this many MB/s archiving is called slow. */
	private const SLOW_MBPS = 5;

	/** Smaller measurements say more about the number of files than about the server. */
	private const MIN_BYTES   = 50000000;
	private const MIN_SECONDS = 20;

	/**
	 * Stored measurements.
	 *
	 * @return array<string, mixed>
	 */
	private static function facts(): array {
		$facts = json_decode( (string) wp2pcloudfuncs::get_stored_val( PCLOUD_SERVER_FACTS, '' ), true );
		return is_array( $facts ) ? $facts : array();
	}

	/**
	 * Remember that the server ended a request.
	 *
	 * @param int $lived Seconds it had been working.
	 *
	 * @return void
	 */
	public static function record_kill( int $lived ): void {
		$facts            = self::facts();
		$kills            = is_array( $facts['kills'] ?? null ) ? $facts['kills'] : array();
		$kills[]          = array( time(), $lived );
		$facts['kills']   = array_slice( $kills, -5 );
		wp2pcloudfuncs::set_stored_val( PCLOUD_SERVER_FACTS, wp_json_encode( $facts ) );
	}

	/**
	 * Remember how the archiving of a completed run went.
	 *
	 * @param int   $bytes         Raw bytes archived.
	 * @param float $work          Seconds spent working.
	 * @param int   $elapsed       Seconds from start to end.
	 * @param int   $archive_bytes Size of the archives.
	 *
	 * @return void
	 */
	public static function record_run( int $bytes, float $work, int $elapsed, int $archive_bytes ): void {
		$facts        = self::facts();
		$facts['run'] = array(
			'bytes'         => $bytes,
			'work'          => round( $work, 1 ),
			'elapsed'       => $elapsed,
			'archive_bytes' => $archive_bytes,
		);
		wp2pcloudfuncs::set_stored_val( PCLOUD_SERVER_FACTS, wp_json_encode( $facts ) );
	}

	/**
	 * After how many seconds this server ends a request, as far as we can tell.
	 *
	 * One ended request may have been a crash or a restart. Only two that lived about equally
	 * long are taken for a limit.
	 *
	 * @return int Seconds, 0 when unknown.
	 */
	public static function request_limit(): int {

		$lived = array();
		foreach ( (array) ( self::facts()['kills'] ?? array() ) as $kill ) {
			if ( is_array( $kill ) && time() - intval( $kill[0] ?? 0 ) < self::LIMIT_MAX_AGE && intval( $kill[1] ?? 0 ) >= 10 ) {
				$lived[] = intval( $kill[1] );
			}
		}

		sort( $lived );
		for ( $i = 1, $n = count( $lived ); $i < $n; $i++ ) {
			if ( $lived[ $i ] - $lived[ $i - 1 ] <= max( 10, 0.15 * $lived[ $i ] ) ) {
				return $lived[ $i ];
			}
		}

		return 0;
	}

	/**
	 * Archiving speed.
	 *
	 * @param int   $bytes Raw bytes archived.
	 * @param float $work  Seconds spent.
	 *
	 * @return float MB/s, 0 when there is too little to judge by.
	 */
	private static function speed( int $bytes, float $work ): float {
		return ( $bytes >= self::MIN_BYTES && $work >= self::MIN_SECONDS ) ? $bytes / 1048576 / $work : 0.0;
	}

	/**
	 * What the site owner should know right now.
	 *
	 * @param array<string, mixed> $operation Operation row.
	 *
	 * @return array{title: array, items: array} Texts as key, English text and values; translated by wp2pcl.js.
	 */
	public static function notices( array $operation ): array {

		$type    = $operation['operation'] ?? 'nothing';
		$manual  = 'auto' !== ( $operation['mode'] ?? 'manual' );
		$facts   = self::facts();
		$run     = is_array( $facts['run'] ?? null ) ? $facts['run'] : array();
		$limit   = self::request_limit();
		$items   = array();
		$add     = static function ( string $key, string $text, array $values = array(), bool $warn = false ) use ( &$items ): void {
			$items[] = array( 'key' => $key, 'text' => $text, 'values' => $values, 'warn' => $warn );
		};
		$minutes = static fn( float $seconds ): int => max( 1, (int) ceil( $seconds / 60 ) );

		if ( 'download' === $type ) {
			$title = array( 'key' => 'srv_ttl_restore', 'text' => 'Restore in progress' );
			$add( 'srv_keep_open_restore', 'Keep this page open until the restore is complete.' );
		} elseif ( 'upload' === $type ) {
			$title = array( 'key' => 'srv_ttl_during', 'text' => 'Backup in progress' );
			if ( $manual ) {
				$add( 'srv_keep_open', 'Keep this page open until the backup is complete. If you close it, the upload pauses until you open this page again.' );
			}
		} else {
			$title = array( 'key' => 'srv_ttl_before', 'text' => 'Before you start a backup' );
			$add( 'srv_keep_open', 'Keep this page open until the backup is complete. If you close it, the upload pauses until you open this page again.' );
		}

		// Request limit: what just happened, else what is known, else what is likely.
		$ended = max( intval( $operation['zip_kills'] ?? 0 ), intval( $operation['unzip']['kills'] ?? 0 ) );
		$lived = max( intval( $operation['zip_lived'] ?? 0 ), intval( $operation['unzip']['last_lived'] ?? 0 ) );
		if ( $ended > 0 ) {
			$add( 'srv_interrupted', 'The server stopped the process after about %sec% seconds. It continued from the last saved position, nothing was lost.', array( 'sec' => $lived ) );
		} elseif ( $limit > 0 ) {
			$add( 'srv_limit', 'Your server stops long requests after about %sec% seconds. The plugin has adjusted to this: the work may take longer, but it continues by itself.', array( 'sec' => $limit ) );
		} elseif ( 'litespeed' === php_sapi_name() ) {
			$add( 'srv_litespeed', 'Your server runs LiteSpeed, which may stop long requests. The plugin works in short steps and continues by itself if that happens.' );
		}

		if ( 'nothing' === $type ) {

			$speed = self::speed( intval( $run['bytes'] ?? 0 ), floatval( $run['work'] ?? 0 ) );
			if ( $speed > 0 && $speed < self::SLOW_MBPS ) {
				$add( 'srv_slow', 'Compressing files is slow on this server (about %speed% MB/s). A large website can take a long time.', array( 'speed' => round( $speed, 1 ) ) );
			}
			if ( intval( $run['elapsed'] ?? 0 ) >= 60 ) {
				$add( 'srv_last_run', 'Last time, compressing the files took about %min% minutes, plus the time for the upload.', array( 'min' => $minutes( $run['elapsed'] ) ) );
			}
			self::check_disk( intval( $run['archive_bytes'] ?? 0 ), $add );

		} elseif ( 'upload' === $type && 'zipping' === ( $operation['state'] ?? '' ) ) {

			$done  = intval( $operation['zip_bytes'] ?? 0 );
			$left  = intval( $operation['zip_bytes_total'] ?? 0 ) - $done;
			$speed = self::speed( $done, floatval( $operation['zip_work'] ?? 0 ) );
			if ( $speed > 0 && $speed < self::SLOW_MBPS ) {
				$add( 'srv_slow', 'Compressing files is slow on this server (about %speed% MB/s). A large website can take a long time.', array( 'speed' => round( $speed, 1 ) ) );
			}
			if ( $speed > 0 && $left > 0 ) {
				$add( 'srv_eta', 'Compressing the files will take about %min% more minutes. The upload follows.', array( 'min' => $minutes( $left / 1048576 / $speed ) ) );
			}
			self::check_disk( max( 0, $left ), $add );
		}

		return array( 'title' => $title, 'items' => $items );
	}

	/**
	 * Warn when the archives may not fit on the disk.
	 *
	 * @param int      $need Bytes still to be written, at most.
	 * @param callable $add  Adds a notice.
	 *
	 * @return void
	 */
	private static function check_disk( int $need, callable $add ): void {
		$free = @disk_free_space( dirname( __DIR__, 2 ) ); // phpcs:ignore
		if ( $need > 0 && is_float( $free ) && $free < $need ) {
			$add(
				'srv_disk_low',
				'Low disk space: the backup may need up to %need%, but only %free% is free. It may fail. Free some space or exclude large folders.',
				array( 'need' => wp2pcloudfuncs::format_bytes( $need ), 'free' => wp2pcloudfuncs::format_bytes( (int) $free ) ),
				true
			);
		}
	}

	/**
	 * Everything measured, in one line for the debug log, so support need not ask for it.
	 *
	 * @return string
	 */
	public static function summary(): string {
		$facts = self::facts();
		$run   = is_array( $facts['run'] ?? null ) ? $facts['run'] : array();
		$kills = array_map( static fn( $kill ): string => gmdate( 'Y-m-d H:i', intval( $kill[0] ?? 0 ) ) . ' after ' . intval( $kill[1] ?? 0 ) . 's', (array) ( $facts['kills'] ?? array() ) );
		$limit = self::request_limit();
		return 'php runs as ' . php_sapi_name()
			. ' | request limit: ' . ( $limit > 0 ? 'about ' . $limit . 's' : 'none seen' )
			. ' | requests ended by the server: ' . ( $kills ? implode( ', ', $kills ) : 'none' )
			. ' | last archiving: ' . ( $run ? round( $run['bytes'] / 1048576 ) . ' MB in ' . $run['elapsed'] . 's, ' . round( $run['bytes'] / 1048576 / max( 0.1, $run['work'] ), 1 ) . ' MB/s' : 'not measured' );
	}
}
