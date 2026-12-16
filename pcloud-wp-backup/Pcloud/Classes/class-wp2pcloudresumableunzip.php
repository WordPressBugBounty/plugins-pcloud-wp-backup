<?php
/**
 * WP2PcloudResumableUnzip class
 *
 * @file class-wp2pcloudresumableunzip.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Restores the site files from the downloaded archives in small steps that survive a killed
 * PHP worker.
 *
 * Phase `unpack`: the archives are unpacked into a staging directory next to them, a few
 * seconds at a time. The site is not touched, so it keeps working between two steps, and a
 * problem found here (disk full, no progress) leaves it exactly as it was.
 *
 * Phase `place`: the unpacked files are moved over the site in one go. Never unpack straight
 * into the site in steps: every step is a new request, and it would have to boot a WordPress
 * that is half old and half new. Moving needs no copying and takes seconds; if it is
 * interrupted all the same, the files still in the staging directory are the ones left to do.
 */
class WP2PcloudResumableUnzip {

	private const READ_SIZE      = 262144;
	private const COMMIT_SECONDS = 5;
	private const MAX_IDLE_STEPS = 10;

	/** Left free on the disk, for the site itself. */
	private const SPARE_BYTES = 50000000;

	/**
	 * Directory holding the archives, no trailing slash.
	 *
	 * @var string $dir
	 */
	private string $dir;

	/**
	 * Site root, no trailing slash.
	 *
	 * @var string $root
	 */
	private string $root;

	/**
	 * Receives debug-log lines.
	 *
	 * @var callable $logger
	 */
	private $logger;

	/**
	 * Saves the state: function ( array $state ): void.
	 *
	 * @var callable $save
	 */
	private $save;

	/**
	 * Position, see prepare().
	 *
	 * @var array<string, mixed> $state
	 */
	private array $state = array();

	/**
	 * Time of the last commit.
	 *
	 * @var float $last_commit
	 */
	private float $last_commit = 0.0;

	/**
	 * Class constructor.
	 *
	 * @param string   $dir    Directory holding the archives.
	 * @param string   $root   Site root.
	 * @param callable $logger function ( string $line ): void.
	 * @param callable $save   function ( array $state ): void; has to store the state durably.
	 */
	public function __construct( string $dir, string $root, callable $logger, callable $save ) {
		$this->dir    = rtrim( $dir, '/' );
		$this->root   = rtrim( $root, '/' );
		$this->logger = $logger;
		$this->save   = $save;
	}

	/**
	 * Work out the size of the job. Nothing is unpacked yet.
	 *
	 * @param string[] $archives Archive names.
	 *
	 * @return array<string, mixed> The state for the first step().
	 * @throws WP2PcloudRestoreException When the disk is too small.
	 */
	public function prepare( array $archives ): array {

		$total = 0;
		$freed = 0;
		$need  = 0;

		foreach ( $archives as $name ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $this->dir . '/' . $name ) ) {
				throw new WP2PcloudRestoreException( $name . ' cannot be opened' );
			}
			for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore
				$total += (int) ( $zip->statIndex( $i )['size'] ?? 0 );
			}
			$zip->close();

			// An archive is deleted as soon as it has been unpacked.
			$need   = max( $need, $total - $freed );
			$freed += (int) filesize( $this->dir . '/' . $name );
		}

		$free = @disk_free_space( $this->dir ); // phpcs:ignore
		if ( is_float( $free ) && $free < $need + self::SPARE_BYTES ) {
			throw new WP2PcloudRestoreException(
				'not enough disk space, about ' . $this->mb( $need + self::SPARE_BYTES ) . ' is needed and ' . $this->mb( (int) $free ) . ' is free'
			);
		}

		$this->log( 'UNZIP plan: ' . count( $archives ) . ' archive(s), ' . $this->mb( $total ) . ' to unpack, up to ' . $this->mb( $need ) . ' of extra disk space' );

		return array(
			'phase'        => 'unpack',
			// Not guessable: the directory is under wp-content, and not every server honours .htaccess.
			'stage'        => 'stage_' . bin2hex( random_bytes( 8 ) ),
			'archives'     => array_values( $archives ),
			'archive'      => 0,   // Archive being unpacked.
			'index'        => 0,   // Entry being unpacked.
			'offset'       => 0,   // Bytes of it already written.
			'crc'          => 0,   // CRC of those bytes.
			'bytes'        => 0,   // Unpacked in total.
			'bytes_total'  => $total,
			'placed'       => 0,
			'problems'     => 0,
			'steps'        => 0,
			'step_started' => 0,   // Non-zero while a step runs; left behind by a killed one.
			'step_seen_at' => 0,
			'idle_steps'   => 0,
			'safe_seconds' => 0,
			'kills'        => 0,
			'last_lived'   => 0,
		);
	}

	/**
	 * Work for about $budget seconds. Moving the files into place is never cut short.
	 *
	 * @param array<string, mixed> $state  State returned by prepare() or the previous step.
	 * @param float                $budget Seconds.
	 *
	 * @return array<string, mixed> The state; 'phase' is 'done' once every file is in place.
	 * @throws WP2PcloudRestoreException When the files cannot be unpacked; the site is unchanged.
	 */
	public function step( array $state, float $budget ): array {

		$this->state = $state;
		$this->begin_step();

		if ( $this->state['safe_seconds'] > 0 ) {
			$budget = min( $budget, (float) $this->state['safe_seconds'] );
		}

		if ( 'unpack' === $this->state['phase'] ) {
			if ( $this->unpack( microtime( true ) + $budget ) ) {
				// Moving starts in a fresh request, which has its whole lifetime ahead of it.
				$this->state['phase'] = 'place';
			}
		} elseif ( 'place' === $this->state['phase'] ) {
			$this->place();
			$this->state['phase'] = 'done';
		}

		$this->state['step_started'] = 0;
		$this->commit();

		return $this->state;
	}

	/**
	 * Look at how the previous step ended and mark this one as running.
	 *
	 * @return void
	 * @throws WP2PcloudRestoreException When step after step dies without any progress.
	 */
	private function begin_step(): void {

		if ( $this->state['step_started'] > 0 ) {

			$lived = max( 0, $this->state['step_seen_at'] - $this->state['step_started'] );

			++$this->state['kills'];
			$this->state['last_lived']   = $lived;
			$this->state['safe_seconds'] = max( 10, (int) floor( $lived * 0.7 ) );

			$this->log(
				'UNZIP: the previous worker was ended by the server about ' . $lived . 's into its step; resuming ( '
				. $this->position() . ' ), steps now limited to ' . $this->state['safe_seconds'] . 's'
			);

			// While placing, giving up would leave a half-restored site: always try again.
			if ( $this->state['idle_steps'] >= self::MAX_IDLE_STEPS && 'unpack' === $this->state['phase'] ) {
				throw new WP2PcloudRestoreException(
					'the server ended ' . $this->state['idle_steps'] . ' requests in a row before any progress could be saved ( ' . $this->position() . ' )'
				);
			}
		}

		++$this->state['idle_steps']; // Cleared by the first commit that follows.
		++$this->state['steps'];
		$this->state['step_started'] = time();
		$this->state['step_seen_at'] = time();
		call_user_func( $this->save, $this->state );

		$this->last_commit = microtime( true );
	}

	/**
	 * Unpack until the deadline.
	 *
	 * @param float $deadline Time to stop.
	 *
	 * @return bool True when every archive has been unpacked.
	 * @throws WP2PcloudRestoreException On write failure.
	 */
	private function unpack( float $deadline ): bool {

		$count = count( $this->state['archives'] );

		while ( $this->state['archive'] < $count ) {

			$path = $this->dir . '/' . $this->state['archives'][ $this->state['archive'] ];
			$zip  = new ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				throw new WP2PcloudRestoreException( basename( $path ) . ' disappeared or cannot be opened any more' );
			}
			$entries = $zip->numFiles; // phpcs:ignore

			while ( $this->state['index'] < $entries ) {
				if ( ! $this->unpack_entry( $zip, $this->state['index'], $deadline ) ) {
					$zip->close();
					return false;
				}
				++$this->state['index'];
				$this->state['offset'] = 0;
				$this->state['crc']    = 0;

				$now = microtime( true );
				if ( $now >= $deadline ) {
					$zip->close();
					return false; // step() commits.
				}
				if ( $now - $this->last_commit >= self::COMMIT_SECONDS ) {
					$this->commit();
				}
			}
			$zip->close();

			$this->log( 'UNZIP: ' . basename( $path ) . ' unpacked, ' . $entries . ' entries' );

			// Deleted only once the position behind it has been saved.
			++$this->state['archive'];
			$this->state['index'] = 0;
			$this->commit();
			unlink( $path ); // phpcs:ignore
		}

		return true;
	}

	/**
	 * Unpack (the rest of) one entry into the staging directory.
	 *
	 * A damaged entry is left out and counted; the site then keeps its own version of the file.
	 *
	 * @param ZipArchive $zip      Archive.
	 * @param int        $index    Entry.
	 * @param float      $deadline Time to stop, with the position updated.
	 *
	 * @return bool True when done with this entry, false when the deadline came first.
	 * @throws WP2PcloudRestoreException On write failure.
	 */
	private function unpack_entry( ZipArchive $zip, int $index, float $deadline ): bool {

		$stat = $zip->statIndex( $index, ZipArchive::FL_ENC_RAW );
		if ( ! is_array( $stat ) ) {
			$this->problem( 'entry #' . $index, 'unreadable' );
			return true;
		}

		$raw_name = str_replace( '\\', '/', (string) $stat['name'] );
		$parts    = array_filter( explode( '/', $raw_name ), static fn( string $part ): bool => '' !== $part && '.' !== $part );
		if ( ! $parts || in_array( '..', $parts, true ) || str_contains( $raw_name, "\0" ) ) {
			$this->problem( $raw_name, 'not a valid file name' );
			return true;
		}

		$target = $this->stage() . '/' . implode( '/', $parts );
		$is_dir = str_ends_with( $raw_name, '/' );
		$parent = $is_dir ? $target : dirname( $target );
		if ( ! is_dir( $parent ) && ! @mkdir( $parent, 0777, true ) && ! is_dir( $parent ) ) { // phpcs:ignore
			throw new WP2PcloudRestoreException( 'cannot write to the working directory ( disk full? )' );
		}
		if ( $is_dir ) {
			return true;
		}

		$size = (int) $stat['size'];

		// What the interrupted step had written after its last commit is cut off again.
		if ( $this->state['offset'] > 0 && ( ! is_file( $target ) || filesize( $target ) < $this->state['offset'] ) ) {
			$this->state['bytes'] -= $this->state['offset'];
			$this->state['offset'] = 0;
			$this->state['crc']    = 0;
		}

		$out = @fopen( $target, 'c+b' ); // phpcs:ignore
		if ( ! is_resource( $out ) || ! ftruncate( $out, $this->state['offset'] ) || 0 !== fseek( $out, $this->state['offset'] ) ) {
			throw new WP2PcloudRestoreException( 'cannot write to the working directory ( disk full? )' );
		}

		$in     = @$zip->getStreamIndex( $index ); // phpcs:ignore
		$result = true;

		try {
			$hash = hash_init( 'crc32b' );
			$part = 0; // Bytes in $hash, not yet joined into the saved CRC.

			if ( is_resource( $in ) && $this->skip_to( $in, $this->state['offset'] ) ) {

				while ( $this->state['offset'] < $size ) {

					$buffer = @stream_get_contents( $in, min( self::READ_SIZE, $size - $this->state['offset'] ) ); // phpcs:ignore -- fread() returns 8 KB at a time here.
					if ( ! is_string( $buffer ) || '' === $buffer ) {
						break; // Damaged; noticed below.
					}
					if ( strlen( $buffer ) !== @fwrite( $out, $buffer ) ) { // phpcs:ignore
						throw new WP2PcloudRestoreException( 'cannot write to the working directory ( disk full? )' );
					}

					hash_update( $hash, $buffer );
					$part                  += strlen( $buffer );
					$this->state['offset'] += strlen( $buffer );
					$this->state['bytes']  += strlen( $buffer );

					$now     = microtime( true );
					$time_up = $now >= $deadline;
					if ( $this->state['offset'] < $size && ( $time_up || $now - $this->last_commit >= self::COMMIT_SECONDS ) ) {

						if ( ! fflush( $out ) ) {
							throw new WP2PcloudRestoreException( 'cannot write to the working directory ( disk full? )' );
						}
						$this->state['crc'] = WP2PcloudResumableZip::crc32_combine( $this->state['crc'], (int) hexdec( hash_final( $hash ) ), $part );
						$hash               = hash_init( 'crc32b' );
						$part               = 0;

						if ( $time_up ) {
							$result = false;
							break; // step() commits.
						}
						$this->commit();
					}
				}
			}

			if ( $result ) {
				$crc = WP2PcloudResumableZip::crc32_combine( $this->state['crc'], (int) hexdec( hash_final( $hash ) ), $part );
				$bad = $this->state['offset'] !== $size || $crc !== ( (int) $stat['crc'] & 0xFFFFFFFF );
			}
		} finally {
			if ( is_resource( $in ) ) {
				fclose( $in ); // phpcs:ignore
			}
			$closed = fclose( $out ); // phpcs:ignore
		}

		if ( ! $closed ) {
			throw new WP2PcloudRestoreException( 'cannot write to the working directory ( disk full? )' );
		}
		if ( $result && $bad ) {
			unlink( $target ); // phpcs:ignore
			$this->problem( $raw_name, 'damaged in the archive' );
		}

		return $result;
	}

	/**
	 * Move a fresh archive stream forward. Compressed data has to be read to get past it.
	 *
	 * @param resource $stream Stream from getStreamIndex().
	 * @param int      $offset Wanted position.
	 *
	 * @return bool
	 */
	private function skip_to( $stream, int $offset ): bool {
		while ( $offset > 0 ) {
			$buffer = @stream_get_contents( $stream, min( self::READ_SIZE, $offset ) ); // phpcs:ignore
			if ( ! is_string( $buffer ) || '' === $buffer ) {
				return false;
			}
			$offset -= strlen( $buffer );
		}
		return true;
	}

	/**
	 * Move everything from the staging directory over the site.
	 *
	 * @return void
	 */
	private function place(): void {

		$stage = $this->stage();
		if ( ! is_dir( $stage ) ) {
			return; // Interrupted after the last file.
		}

		// Code last, so that the time in which old and new PHP files are mixed is short.
		$files = array( array(), array() );
		$dirs  = array();

		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $stage, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $iterator as $item ) {
			$relative = substr( $item->getPathname(), strlen( $stage ) );
			if ( $item->isDir() ) {
				$dirs[] = $relative;
			} else {
				$files[ str_ends_with( strtolower( $relative ), '.php' ) ? 1 : 0 ][] = $relative;
			}
		}

		$this->log( 'UNZIP: moving ' . ( count( $files[0] ) + count( $files[1] ) ) . ' files into place' );

		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $this->root . $dir ) ) {
				@mkdir( $this->root . $dir, 0777, true ); // phpcs:ignore -- a failure shows at its files.
			}
		}

		foreach ( $files as $group ) {
			foreach ( $group as $relative ) {
				if ( $this->place_file( $stage . $relative, $this->root . $relative ) ) {
					++$this->state['placed'];
				} else {
					$this->problem( $relative, 'cannot be written' );
					@unlink( $stage . $relative ); // phpcs:ignore -- not again after an interruption.
				}
				if ( microtime( true ) - $this->last_commit >= self::COMMIT_SECONDS ) {
					$this->commit();
				}
			}
		}

		foreach ( array_reverse( $dirs ) as $dir ) {
			@rmdir( $stage . $dir ); // phpcs:ignore
		}
		@rmdir( $stage ); // phpcs:ignore
	}

	/**
	 * Move one file over the site's own, which keeps its permissions and its owner.
	 *
	 * @param string $from Unpacked file.
	 * @param string $to   Place in the site.
	 *
	 * @return bool
	 */
	private function place_file( string $from, string $to ): bool {

		if ( is_dir( $to ) ) {
			return false;
		}

		$exists = file_exists( $to );

		// A symbolic link or a file of another user has to be written to, not replaced.
		if ( ! is_link( $to ) && ( ! $exists || fileowner( $to ) === fileowner( $from ) ) ) {
			if ( $exists ) {
				@chmod( $from, fileperms( $to ) & 07777 ); // phpcs:ignore
			}
			if ( @rename( $from, $to ) ) { // phpcs:ignore
				return true;
			}
		}

		if ( @copy( $from, $to ) ) { // phpcs:ignore
			@unlink( $from ); // phpcs:ignore
			return true;
		}

		return false;
	}

	/**
	 * Staging directory.
	 *
	 * @return string
	 */
	private function stage(): string {
		return $this->dir . '/' . $this->state['stage'];
	}

	/**
	 * Save the current position. Everything written before this call survives a killed worker.
	 *
	 * @return void
	 */
	private function commit(): void {
		$this->state['idle_steps']   = 0;
		$this->state['step_seen_at'] = time();
		call_user_func( $this->save, $this->state );
		$this->last_commit = microtime( true );
	}

	/**
	 * Count and log a file that could not be restored.
	 *
	 * @param string $name   Entry name.
	 * @param string $reason Reason.
	 *
	 * @return void
	 */
	private function problem( string $name, string $reason ): void {
		++$this->state['problems'];
		if ( $this->state['problems'] <= 50 ) {
			$this->log( 'UNZIP: not restored "' . $name . '" - ' . $reason );
		}
	}

	/**
	 * Current position, for the log.
	 *
	 * @return string
	 */
	private function position(): string {
		return 'unpack' === $this->state['phase']
			? 'archive ' . ( $this->state['archive'] + 1 ) . '/' . count( $this->state['archives'] ) . ', entry ' . $this->state['index'] . ', ' . $this->mb( $this->state['bytes'] ) . ' of ' . $this->mb( $this->state['bytes_total'] )
			: $this->state['placed'] . ' files in place';
	}

	/**
	 * Log a line.
	 *
	 * @param string $line Text.
	 *
	 * @return void
	 */
	private function log( string $line ): void {
		call_user_func( $this->logger, $line );
	}

	/**
	 * Bytes as MB for the log.
	 *
	 * @param int $bytes Bytes.
	 *
	 * @return string
	 */
	private function mb( int $bytes ): string {
		return round( $bytes / 1048576, 1 ) . ' MB';
	}
}
