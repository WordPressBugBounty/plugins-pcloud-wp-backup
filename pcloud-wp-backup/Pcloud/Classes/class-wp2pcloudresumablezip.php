<?php
/**
 * WP2PcloudResumableZip class
 *
 * @file class-wp2pcloudresumablezip.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

use Pcloud\Classes\ZipFile\Util\DateTimeConverter;
use Pcloud\Classes\ZipFile\Util\FilesUtil;
use Throwable;
use ZipArchive;

/**
 * Builds the NNN_archive.zip files in small steps that survive a killed PHP worker.
 *
 * Every byte goes straight to disk and the position is saved ("committed") every few
 * seconds, also in the middle of a file. When a worker disappears, the next step cuts the
 * archive back to the last commit and carries on from there, so a server that ends long
 * requests costs a few seconds of work instead of the whole backup.
 *
 * How a file can be resumed half-way: at each commit the deflate stream is flushed to a byte
 * boundary (ZLIB_FULL_FLUSH). A fresh deflate context may continue from there, because raw
 * deflate blocks can simply be concatenated. The CRC of the parts is joined with crc32_combine().
 *
 * Working files, all in the plugin's tmp directory (removed by clear_all_tmp_files()):
 *  - zip_files.lst           one escaped absolute path per line
 *  - zip_state.json          the last committed position
 *  - zip_cd.part             central directory records of the archive being written
 *  - NNN_archive.zip.temp    the archive being written
 *
 * No archive can reach 4 GB or 65535 entries (see the MAX_* limits), so ZIP64 is not needed.
 */
class WP2PcloudResumableZip {

	private const LIST_FILE  = 'zip_files.lst';
	private const STATE_FILE = 'zip_state.json';
	private const CD_FILE    = 'zip_cd.part';

	private const READ_SIZE      = 262144;
	private const DEFLATE_LEVEL  = 5;
	private const COMMIT_SECONDS = 5;

	/** Files of this size or more are left out, as they always have been. */
	public const MAX_FILE_BYTES = 3600000000;

	/** Upper limits for the split settings, whatever a filter returns. */
	public const MAX_ARCHIVE_BYTES   = 3600000000;
	public const MAX_ARCHIVE_ENTRIES = 65000;

	/** Steps in a row that may die without saving any progress before the backup is failed. */
	private const MAX_IDLE_STEPS = 10;

	/** How often one file may start over because it changed while it was being archived. */
	private const MAX_ENTRY_RESTARTS = 2;

	/**
	 * Working directory, no trailing slash.
	 *
	 * @var string $dir
	 */
	private string $dir;

	/**
	 * Site root; stripped from the paths to get the entry names.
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
	 * Called after each commit and each finished archive with the current state.
	 *
	 * @var callable|null $on_progress
	 */
	private $on_progress;

	/**
	 * Last committed state plus the changes made since.
	 *
	 * @var array<string, mixed> $state
	 */
	private array $state = array();

	/**
	 * Archive being written.
	 *
	 * @var resource|null $zip
	 */
	private $zip = null;

	/**
	 * Central directory records of the archive being written.
	 *
	 * @var resource|null $cd
	 */
	private $cd = null;

	/**
	 * Time of the last commit.
	 *
	 * @var float $last_commit
	 */
	private float $last_commit = 0.0;

	/**
	 * Class constructor.
	 *
	 * @param string        $dir         Working directory.
	 * @param string        $root        Site root (ABSPATH).
	 * @param callable      $logger      function ( string $line ): void.
	 * @param callable|null $on_progress function ( array $state ): void.
	 */
	public function __construct( string $dir, string $root, callable $logger, ?callable $on_progress = null ) {
		$this->dir         = rtrim( $dir, '/' );
		$this->root        = $root;
		$this->logger      = $logger;
		$this->on_progress = $on_progress;
	}

	/**
	 * Save the file list and an empty position. Nothing is archived yet.
	 *
	 * @param string[] $files       Absolute paths.
	 * @param int      $max_entries Entries per archive.
	 * @param int      $max_bytes   Raw bytes per archive; a single larger file gets its own.
	 * @param int      $bytes_total Size of all the files, for the estimate of the remaining time.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException When the working files cannot be written.
	 */
	public function prepare( array $files, int $max_entries, int $max_bytes, int $bytes_total = 0 ): void {

		$handle = fopen( $this->dir . '/' . self::LIST_FILE, 'wb' ); // phpcs:ignore
		if ( ! is_resource( $handle ) ) {
			throw new WP2PcloudBackupException( 'cannot create the file list in ' . $this->dir );
		}
		foreach ( $files as $file ) {
			$this->put( $handle, str_replace( array( '%', "\n", "\r" ), array( '%25', '%0A', '%0D' ), $file ) . "\n" );
		}
		fclose( $handle ); // phpcs:ignore

		$this->state = array(
			'run'          => uniqid( '', true ),
			'list_pos'     => 0,
			'seen'         => 0,   // Files handled, whether added or skipped.
			'added'        => 0,
			'total'        => count( $files ),
			'max_entries'  => max( 100, min( self::MAX_ARCHIVE_ENTRIES, $max_entries ) ),
			'max_bytes'    => max( 10000000, min( self::MAX_ARCHIVE_BYTES, $max_bytes ) ),
			'index'        => 1,   // Archive being written, 1-based.
			'archives'     => array(),
			'zip_len'      => 0,   // Committed length of the archive being written.
			'cd_len'       => 0,
			'entries'      => 0,   // Entries in the archive being written.
			'raw'          => 0,   // Their raw size.
			'entry'        => null, // File being written when the commit happened.
			'skipped'      => 0,
			'started'      => time(),
			'steps'        => 0,
			'step_started' => 0,   // Non-zero while a step runs; left behind by a killed one.
			'step_seen_at' => 0,   // Last commit of that step.
			'idle_steps'   => 0,
			'safe_seconds' => 0,   // Learned from killed steps; 0 = no limit seen.
			'kills'        => 0,   // Steps ended by the server.
			'last_lived'   => 0,   // How long the last of them had worked.
			'bytes_total'  => $bytes_total,
			'bytes_done'   => 0,   // Raw size of the files completed, in all archives.
			'work'         => 0.0, // Seconds worked, without the pauses between steps.
		);
		$this->write_state();
	}

	/**
	 * Whether a prepared run exists in the working directory.
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return is_file( $this->dir . '/' . self::STATE_FILE );
	}

	/**
	 * Work for about $budget seconds.
	 *
	 * @param float $budget Seconds.
	 *
	 * @return array<string, mixed> The state; its 'done' key is true once every archive is ready.
	 * @throws WP2PcloudBackupException When the archives cannot be completed.
	 * @throws WP2PcloudZipAbortedException When this run was replaced by another one.
	 */
	public function step( float $budget ): array {

		$this->state = $this->read_state();

		$this->begin_step();

		if ( $this->state['safe_seconds'] > 0 ) {
			$budget = min( $budget, (float) $this->state['safe_seconds'] );
		}
		$deadline = microtime( true ) + $budget;

		$list = fopen( $this->dir . '/' . self::LIST_FILE, 'rb' ); // phpcs:ignore
		if ( ! is_resource( $list ) ) {
			throw new WP2PcloudBackupException( 'the file list is missing from the working directory' );
		}

		try {
			$this->open_archive();
			fseek( $list, $this->state['list_pos'] );

			$finished = true;

			while ( true ) {

				if ( null === $this->state['entry'] ) {

					if ( microtime( true ) >= $deadline ) {
						$finished = false;
						break;
					}

					$line = fgets( $list );
					if ( false === $line ) {
						break; // Every file has been handled.
					}
					$next_pos = $this->state['list_pos'] + strlen( $line );
					$path     = str_replace( array( '%0D', '%0A', '%25' ), array( "\r", "\n", '%' ), rtrim( $line, "\n" ) );

					$entry = $this->describe_file( $path );

					if ( null === $entry ) {
						$this->state['list_pos'] = $next_pos;
						++$this->state['seen'];
						$this->commit_if_due();
						continue;
					}

					$this->split_before( $entry['size'] );

					$this->state['list_pos'] = $next_pos;
					$this->begin_entry( $entry );
				}

				if ( ! $this->write_entry( $deadline ) ) {
					$finished = false;
					break;
				}
				$this->commit_if_due();
			}

			if ( $finished ) {
				if ( $this->state['entries'] > 0 ) {
					$this->close_archive();
				}
				if ( 0 === count( $this->state['archives'] ) ) {
					throw new WP2PcloudBackupException( 'none of the ' . $this->state['total'] . ' files could be archived' );
				}
			}

			$this->state['step_started'] = 0;
			$this->commit();

		} finally {
			fclose( $list ); // phpcs:ignore
			$this->close_handles();
		}

		if ( $finished ) {
			$this->remove_leftovers();
		}

		return $this->state + array( 'done' => $finished );
	}

	/**
	 * Remove the helper files. The state file stays, so finishing the backup can be retried.
	 *
	 * @return void
	 */
	private function remove_leftovers(): void {
		foreach ( array( self::CD_FILE, sprintf( '%03d_archive.zip.temp', $this->state['index'] ) ) as $name ) {
			if ( is_file( $this->dir . '/' . $name ) ) {
				unlink( $this->dir . '/' . $name ); // phpcs:ignore
			}
		}
	}

	/**
	 * Look at how the previous step ended and mark this one as running.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException When step after step dies without any progress.
	 */
	private function begin_step(): void {

		if ( $this->state['step_started'] > 0 ) {

			// The previous worker never reached the end of its step: the server ended it.
			$lived = max( 0, $this->state['step_seen_at'] - $this->state['step_started'] );

			++$this->state['kills'];
			$this->state['last_lived']   = $lived;
			$this->state['safe_seconds'] = max( 10, (int) floor( $lived * 0.7 ) );

			$this->log(
				'ZIP: the previous worker was ended by the server about ' . $lived . 's into its step; '
				. 'resuming from the last saved position ( ' . $this->position() . ' ), steps now limited to '
				. $this->state['safe_seconds'] . 's'
			);

			if ( $this->state['idle_steps'] >= self::MAX_IDLE_STEPS ) {
				throw new WP2PcloudBackupException(
					'the server ended ' . $this->state['idle_steps'] . ' requests in a row before any progress could be saved ( ' . $this->position() . ' )'
				);
			}
		}

		++$this->state['idle_steps']; // Cleared by the first commit that follows.
		++$this->state['steps'];
		$this->state['step_started'] = time();
		$this->state['step_seen_at'] = time();
		$this->write_state();
		$this->report();

		$this->last_commit = microtime( true );
	}

	/**
	 * Open the working files of the current archive, cut back to the last commit.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException When they cannot be opened or are shorter than committed.
	 */
	private function open_archive(): void {

		$temp  = $this->archive_path() . '.temp';
		$final = $this->archive_path();

		// Killed between the rename and the commit in close_archive(): the archive is complete.
		if ( $this->state['entries'] > 0 && ! is_file( $temp ) && is_file( $final ) ) {
			$this->archive_closed();
			$temp = $this->archive_path() . '.temp';
		}

		$this->zip = $this->open_at( $temp, $this->state['zip_len'] );
		$this->cd  = $this->open_at( $this->dir . '/' . self::CD_FILE, $this->state['cd_len'] );
	}

	/**
	 * Open a working file and cut it back to a known length.
	 *
	 * @param string $path   File.
	 * @param int    $length Committed length.
	 *
	 * @return resource
	 * @throws WP2PcloudBackupException On failure.
	 */
	private function open_at( string $path, int $length ) {

		$handle = fopen( $path, 'c+b' ); // phpcs:ignore
		if ( ! is_resource( $handle ) ) {
			throw new WP2PcloudBackupException( 'cannot open ' . $path . ' for writing' );
		}

		$stat = fstat( $handle );
		if ( ! is_array( $stat ) || $stat['size'] < $length || ! ftruncate( $handle, $length ) ) {
			fclose( $handle ); // phpcs:ignore
			throw new WP2PcloudBackupException( basename( $path ) . ' is damaged: shorter than the ' . $length . ' bytes already saved' );
		}
		fseek( $handle, $length );

		return $handle;
	}

	/**
	 * Collect what is needed to archive a file, or explain in the log why it is left out.
	 *
	 * @param string $path Absolute path.
	 *
	 * @return array<string, mixed>|null
	 */
	private function describe_file( string $path ): ?array {

		$name = ltrim( str_starts_with( $path, $this->root ) ? substr( $path, strlen( $this->root ) ) : $path, '/\\' );

		clearstatcache( true, $path );

		if ( '' === $name || ! is_file( $path ) ) {
			return null; // Deleted since the file list was made; normal on a live site.
		}
		if ( ! is_readable( $path ) ) {
			$this->skip( $name, 'not readable' );
			return null;
		}

		$size = filesize( $path );
		if ( ! is_int( $size ) ) {
			$this->skip( $name, 'unknown size' );
			return null;
		}
		if ( $size >= self::MAX_FILE_BYTES ) {
			$this->skip( $name, round( $size / 1000000000, 2 ) . ' GB, the limit is ' . ( self::MAX_FILE_BYTES / 1000000000 ) . ' GB' );
			return null;
		}
		if ( strlen( $name ) > 0xFFFF ) {
			$this->skip( substr( $name, 0, 100 ) . '...', 'name too long' );
			return null;
		}

		$stored = $size < 512;
		if ( ! $stored ) {
			try {
				$stored = FilesUtil::is_bad_compression_file( $path );
			} catch ( Throwable ) {
				$stored = false;
			}
		}

		return array(
			'path'     => base64_encode( $path ), // phpcs:ignore -- JSON cannot hold non-UTF-8 file names.
			'name'     => base64_encode( $name ), // phpcs:ignore
			'size'     => $size,
			'mtime'    => (int) filemtime( $path ), // To notice changes.
			'time'     => (int) filemtime( $path ), // Written to the headers.
			'mode'     => (int) fileperms( $path ),
			'method'   => $stored ? 0 : 8,
			'offset'   => 0,  // Local header position in the archive.
			'read'     => 0,  // Raw bytes archived so far.
			'crc'      => 0,  // CRC of those bytes.
			'restarts' => 0,
		);
	}

	/**
	 * Close the current archive if the next file does not fit in it.
	 *
	 * @param int $size Raw size of the next file.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On write failure.
	 */
	private function split_before( int $size ): void {

		if ( 0 === $this->state['entries'] ) {
			return;
		}

		$over_entries = $this->state['entries'] >= $this->state['max_entries'];
		$over_bytes   = $this->state['raw'] + $size > $this->state['max_bytes'];

		if ( $over_entries || $over_bytes ) {
			$this->log(
				'ZIP split triggered by ' . ( $over_entries ? 'entry count' : 'size' ) . ' [ '
				. $this->state['entries'] . ' entries, ' . $this->mb( $this->state['raw'] ) . ' raw ]'
			);
			$this->close_archive();
			$this->open_archive();
		}
	}

	/**
	 * Write the local header of a file. CRC and compressed size are filled in afterwards.
	 *
	 * @param array<string, mixed> $entry Entry from describe_file().
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On write failure.
	 */
	private function begin_entry( array $entry ): void {

		$entry['offset'] = ftell( $this->zip );
		$name            = (string) base64_decode( $entry['name'] ); // phpcs:ignore

		$this->put(
			$this->zip,
			pack(
				'VvvvVVVVvv',
				0x04034b50,
				20,
				$this->name_flag( $name ),
				$entry['method'],
				$this->dos_time( $entry['time'] ),
				0,
				0,
				0,
				strlen( $name ),
				0
			) . $name
		);

		$this->state['entry'] = $entry;
	}

	/**
	 * Write (the rest of) the current file.
	 *
	 * @param float $deadline Stop, with the position saved, once this time has passed.
	 *
	 * @return bool True when the file is complete, false when the deadline came first.
	 * @throws WP2PcloudBackupException On write failure.
	 */
	private function write_entry( float $deadline ): bool {

		$entry = $this->state['entry'];
		$path  = (string) base64_decode( $entry['path'] ); // phpcs:ignore
		$name  = (string) base64_decode( $entry['name'] ); // phpcs:ignore

		clearstatcache( true, $path );
		$source = is_file( $path ) ? @fopen( $path, 'rb' ) : false; // phpcs:ignore

		if ( ! is_resource( $source ) ) {
			$this->drop_entry( $name, 'disappeared or became unreadable during the backup' );
			return true;
		}

		if ( $entry['read'] > 0 ) {
			// Resuming half-way: a file that changed meanwhile would end up as a mix of two
			// versions, so start it over. A file that keeps changing (a log) is taken as it is.
			if ( ( filesize( $path ) !== $entry['size'] || filemtime( $path ) !== $entry['mtime'] ) && $entry['restarts'] < self::MAX_ENTRY_RESTARTS ) {
				fclose( $source ); // phpcs:ignore
				$this->restart_entry( $name );
				return null === $this->state['entry'] || $this->write_entry( $deadline );
			}
			fseek( $source, $entry['read'] );
		}

		$deflated  = 8 === $entry['method'];
		$deflate   = $deflated ? $this->new_deflate() : null;
		$hash      = hash_init( 'crc32b' );
		$part_size = 0; // Raw bytes in $hash, not yet joined into $entry['crc'].

		try {
			while ( $entry['read'] < $entry['size'] ) {

				$buffer = fread( $source, min( self::READ_SIZE, $entry['size'] - $entry['read'] ) ); // phpcs:ignore
				if ( false === $buffer || '' === $buffer ) {
					break; // The file shrank; archive what there is.
				}

				hash_update( $hash, $buffer );
				$part_size     += strlen( $buffer );
				$entry['read'] += strlen( $buffer );

				$now      = microtime( true );
				$time_up  = $now >= $deadline;
				$save_now = $entry['read'] < $entry['size'] && ( $time_up || ( $now - $this->last_commit ) >= self::COMMIT_SECONDS );

				if ( $deflated ) {
					// The flush must go with the data: deflate_add() ignores a flush that comes with
					// an empty string, and whatever zlib still held back would be lost on resume.
					$compressed = deflate_add( $deflate, $buffer, $save_now ? ZLIB_FULL_FLUSH : ZLIB_NO_FLUSH );
					if ( false === $compressed ) {
						throw new WP2PcloudBackupException( 'zlib failed to compress "' . $name . '"' );
					}
					$buffer = $compressed;
				}
				$this->put( $this->zip, $buffer );

				if ( $save_now ) {

					$entry['crc'] = self::crc32_combine( $entry['crc'], (int) hexdec( hash_final( $hash ) ), $part_size );
					$hash         = hash_init( 'crc32b' );
					$part_size    = 0;

					$this->state['entry'] = $entry;
					$this->commit();

					if ( $time_up ) {
						return false;
					}
				}
			}
		} finally {
			fclose( $source ); // phpcs:ignore
		}

		if ( $deflated ) {
			$this->put( $this->zip, (string) deflate_add( $deflate, '', ZLIB_FINISH ) );
		}
		$entry['crc'] = self::crc32_combine( $entry['crc'], (int) hexdec( hash_final( $hash ) ), $part_size );

		if ( $entry['read'] !== $entry['size'] ) {
			$this->log( 'ZIP: "' . $name . '" changed size during the backup: expected ' . $entry['size'] . ', archived ' . $entry['read'] );
		}

		$this->finish_entry( $entry, $name );

		return true;
	}

	/**
	 * Complete the local header and add the central directory record.
	 *
	 * @param array<string, mixed> $entry Entry.
	 * @param string               $name  Entry name.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On write failure.
	 */
	private function finish_entry( array $entry, string $name ): void {

		$end        = ftell( $this->zip );
		$compressed = $end - ( $entry['offset'] + 30 + strlen( $name ) );

		fseek( $this->zip, $entry['offset'] + 14 );
		$this->put( $this->zip, pack( 'VVV', $entry['crc'], $compressed, $entry['read'] ) );
		fseek( $this->zip, $end );

		$this->put(
			$this->cd,
			pack(
				'VvvvvVVVVvvvvvVV',
				0x02014b50,
				( 3 << 8 ) | 20, // Made by: Unix, so the permissions below are understood.
				20,
				$this->name_flag( $name ),
				$entry['method'],
				$this->dos_time( $entry['time'] ),
				$entry['crc'],
				$compressed,
				$entry['read'],
				strlen( $name ),
				0,
				0,
				0,
				0,
				( $entry['mode'] & 0xFFFF ) << 16,
				$entry['offset']
			) . $name
		);

		$this->state['entry'] = null;
		$this->state['raw']  += $entry['read'];
		$this->state['bytes_done'] += $entry['read'];
		++$this->state['entries'];
		++$this->state['added'];
		++$this->state['seen'];
	}

	/**
	 * Start the current file over.
	 *
	 * @param string $name Entry name.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On write failure.
	 */
	private function restart_entry( string $name ): void {

		$path  = (string) base64_decode( $this->state['entry']['path'] ); // phpcs:ignore
		$size  = (int) filesize( $path );
		$start = $this->state['entry']['offset'] + 30 + strlen( $name );

		if ( $size >= self::MAX_FILE_BYTES ) {
			$this->drop_entry( $name, 'grew past the size limit during the backup' );
			return;
		}

		$this->log( 'ZIP: "' . $name . '" changed while it was being archived, starting it over' );

		// The local header stays as it is; only the data is written again.
		$this->state['entry']['size']  = $size;
		$this->state['entry']['mtime'] = (int) filemtime( $path );
		$this->state['entry']['read']  = 0;
		$this->state['entry']['crc']   = 0;
		++$this->state['entry']['restarts'];
		$this->cut_archive( $start );
	}

	/**
	 * Take the current, incomplete file out of the archive.
	 *
	 * @param string $name   Entry name.
	 * @param string $reason Reason for the log.
	 *
	 * @return void
	 */
	private function drop_entry( string $name, string $reason ): void {
		$offset               = $this->state['entry']['offset'];
		$this->state['entry'] = null;
		++$this->state['seen'];
		$this->skip( $name, $reason );
		$this->cut_archive( $offset );
	}

	/**
	 * Cut the archive being written, after the caller has updated the rest of the state.
	 *
	 * The shorter length is saved before the file is cut: a worker killed in between leaves an
	 * archive that is longer than the state says, which open_at() repairs. The other way round
	 * would look like a damaged archive.
	 *
	 * @param int $length New length.
	 *
	 * @return void
	 */
	private function cut_archive( int $length ): void {
		fflush( $this->cd );
		$this->state['zip_len'] = $length;
		$this->state['cd_len']  = ftell( $this->cd );
		$this->write_state();
		ftruncate( $this->zip, $length );
		fseek( $this->zip, $length );
	}

	/**
	 * Append the central directory, check the archive and move it to its final name.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On write failure or when the archive does not validate.
	 */
	private function close_archive(): void {

		$this->commit();

		$cd_offset = $this->state['zip_len'];
		$cd_length = $this->state['cd_len'];
		$entries   = $this->state['entries'];
		$path      = $this->archive_path();

		fseek( $this->cd, 0 );
		while ( ! feof( $this->cd ) ) {
			$this->put( $this->zip, (string) fread( $this->cd, self::READ_SIZE ) ); // phpcs:ignore
		}
		$this->put( $this->zip, pack( 'VvvvvVVv', 0x06054b50, 0, 0, $entries, $entries, $cd_length, $cd_offset, 0 ) );

		$this->close_handles();

		$check  = new ZipArchive();
		$opened = $check->open( $path . '.temp', ZipArchive::CHECKCONS );
		if ( true !== $opened || $check->numFiles !== $entries ) { // phpcs:ignore
			throw new WP2PcloudBackupException( basename( $path ) . ' did not pass validation ( ' . ( true === $opened ? 'entry count' : 'code ' . $opened ) . ' )' );
		}
		$check->close();

		if ( ! rename( $path . '.temp', $path ) ) { // phpcs:ignore
			throw new WP2PcloudBackupException( 'cannot rename ' . basename( $path ) . '.temp' );
		}

		$this->archive_closed();
	}

	/**
	 * Book the current archive as finished and move on to the next one.
	 *
	 * @return void
	 */
	private function archive_closed(): void {

		$name = basename( $this->archive_path() );

		$this->log(
			'ZIP File ' . $this->state['index'] . ' successfully closed! [ ' . $this->mb( (int) filesize( $this->archive_path() ) )
			. ', ' . $this->state['entries'] . ' entries, ' . $this->mb( $this->state['raw'] ) . ' raw ]'
		);

		$this->state['archives'][] = $name;
		$this->state['zip_len']    = 0;
		$this->state['cd_len']     = 0;
		$this->state['entries']    = 0;
		$this->state['raw']        = 0;
		++$this->state['index'];
		$this->write_state();
		$this->report();
	}

	/**
	 * Commit when the last one is old enough.
	 *
	 * @return void
	 */
	private function commit_if_due(): void {
		if ( ( microtime( true ) - $this->last_commit ) >= self::COMMIT_SECONDS ) {
			$this->commit();
		}
	}

	/**
	 * Save the current position. Everything written before this call survives a killed worker.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException When the data cannot be flushed.
	 */
	private function commit(): void {

		if ( is_resource( $this->zip ) && is_resource( $this->cd ) ) {
			if ( ! fflush( $this->zip ) || ! fflush( $this->cd ) ) {
				throw new WP2PcloudBackupException( 'cannot write to the working directory ( disk full? )' );
			}
			$this->state['zip_len'] = ftell( $this->zip );
			$this->state['cd_len']  = ftell( $this->cd );
		}

		$now = microtime( true );

		$this->state['idle_steps']   = 0;
		$this->state['step_seen_at'] = time();
		$this->state['work']         = round( $this->state['work'] + $now - $this->last_commit, 2 );
		$this->write_state();
		$this->report();

		$this->last_commit = $now;
	}

	/**
	 * Write the state file atomically.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException On failure.
	 * @throws WP2PcloudZipAbortedException When another run has taken over the directory.
	 */
	private function write_state(): void {

		$path = $this->dir . '/' . self::STATE_FILE;

		// A worker that outlived its backup (stopped, or started again) must not touch the new one.
		if ( $this->state['steps'] > 0 ) {
			$saved = is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore
			if ( ! is_array( $saved ) || $saved['run'] !== $this->state['run'] ) {
				throw new WP2PcloudZipAbortedException( 'this backup was stopped or replaced by a newer one' );
			}
		}

		$json = json_encode( $this->state ); // phpcs:ignore
		if ( ! is_string( $json ) || strlen( $json ) !== @file_put_contents( $path . '.new', $json ) || ! rename( $path . '.new', $path ) ) { // phpcs:ignore
			throw new WP2PcloudBackupException( 'cannot save the progress in the working directory ( disk full? )' );
		}
	}

	/**
	 * Read the state file.
	 *
	 * @return array<string, mixed>
	 * @throws WP2PcloudBackupException When it is missing or damaged.
	 */
	private function read_state(): array {
		$path  = $this->dir . '/' . self::STATE_FILE;
		$state = is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore
		if ( ! is_array( $state ) || ! isset( $state['run'], $state['list_pos'] ) ) {
			throw new WP2PcloudBackupException( 'the saved progress is missing from the working directory' );
		}
		return $state;
	}

	/**
	 * Write everything or fail.
	 *
	 * @param resource $handle Handle.
	 * @param string   $data   Data.
	 *
	 * @return void
	 * @throws WP2PcloudBackupException When not all of it could be written.
	 */
	private function put( $handle, string $data ): void {
		if ( '' !== $data && strlen( $data ) !== @fwrite( $handle, $data ) ) { // phpcs:ignore
			throw new WP2PcloudBackupException( 'cannot write to the working directory ( disk full? )' );
		}
	}

	/**
	 * Close the archive handles.
	 *
	 * @return void
	 */
	private function close_handles(): void {
		foreach ( array( $this->zip, $this->cd ) as $handle ) {
			if ( is_resource( $handle ) ) {
				fclose( $handle ); // phpcs:ignore
			}
		}
		$this->zip = null;
		$this->cd  = null;
	}

	/**
	 * Count and log a file that is left out.
	 *
	 * @param string $name   Entry name.
	 * @param string $reason Reason.
	 *
	 * @return void
	 */
	private function skip( string $name, string $reason ): void {
		++$this->state['skipped'];
		if ( $this->state['skipped'] <= 50 ) {
			$this->log( 'ZIP: skipped "' . $name . '" - ' . $reason );
		}
	}

	/**
	 * Path of the archive being written.
	 *
	 * @return string
	 */
	private function archive_path(): string {
		return $this->dir . '/' . sprintf( '%03d_archive.zip', $this->state['index'] );
	}

	/**
	 * Current position, for the log.
	 *
	 * @return string
	 */
	private function position(): string {
		$text = $this->state['seen'] . '/' . $this->state['total'] . ' files, archive #' . $this->state['index'] . ' at ' . $this->mb( $this->state['zip_len'] );
		if ( null !== $this->state['entry'] ) {
			$text .= ', inside "' . base64_decode( $this->state['entry']['name'] ) . '" at ' // phpcs:ignore
				. $this->mb( $this->state['entry']['read'] ) . ' of ' . $this->mb( $this->state['entry']['size'] );
		}
		return $text;
	}

	/**
	 * Report progress to the owner.
	 *
	 * @return void
	 */
	private function report(): void {
		if ( null !== $this->on_progress ) {
			call_user_func( $this->on_progress, $this->state + array( 'position' => $this->position() ) );
		}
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
		return round( $bytes / 1048576, 2 ) . ' MB';
	}

	/**
	 * General purpose flag: bit 11 marks a UTF-8 name.
	 *
	 * @param string $name Entry name.
	 *
	 * @return int
	 */
	private function name_flag( string $name ): int {
		return ( preg_match( '/[^\x00-\x7F]/', $name ) && preg_match( '//u', $name ) ) ? 0x0800 : 0;
	}

	/**
	 * DOS timestamp of a Unix time.
	 *
	 * @param int $time Unix time.
	 *
	 * @return int
	 */
	private function dos_time( int $time ): int {
		return DateTimeConverter::unix_to_ms_dos( max( 315619200, $time ) ); // Not before 1980-01-02.
	}

	/**
	 * New raw deflate context.
	 *
	 * @return \DeflateContext
	 * @throws WP2PcloudBackupException When zlib refuses.
	 */
	private function new_deflate() {
		$context = deflate_init( ZLIB_ENCODING_RAW, array( 'level' => self::DEFLATE_LEVEL ) );
		if ( false === $context ) {
			throw new WP2PcloudBackupException( 'zlib is not available' );
		}
		return $context;
	}

	/**
	 * CRC-32 of A.B from crc(A), crc(B) and the length of B (same method as zlib).
	 *
	 * @param int $crc1 CRC of the first part.
	 * @param int $crc2 CRC of the second part.
	 * @param int $len2 Length of the second part.
	 *
	 * @return int
	 */
	public static function crc32_combine( int $crc1, int $crc2, int $len2 ): int {

		if ( $len2 <= 0 ) {
			return $crc1;
		}

		$times = static function ( array $matrix, int $vector ): int {
			$sum = 0;
			for ( $i = 0; $vector; $i++, $vector >>= 1 ) {
				if ( $vector & 1 ) {
					$sum ^= $matrix[ $i ];
				}
			}
			return $sum;
		};
		$square = static fn( array $matrix ): array => array_map( static fn( int $row ): int => $times( $matrix, $row ), $matrix );

		$matrix = array( 0xEDB88320 ); // One zero bit.
		for ( $i = 0; $i < 31; $i++ ) {
			$matrix[] = 1 << $i;
		}
		$matrix = $square( $square( $matrix ) ); // Four zero bits.

		for ( ; $len2; $len2 >>= 1 ) {
			$matrix = $square( $matrix ); // One zero byte, then 2, 4, 8, ...
			if ( $len2 & 1 ) {
				$crc1 = $times( $matrix, $crc1 );
			}
		}

		return $crc1 ^ $crc2;
	}
}
