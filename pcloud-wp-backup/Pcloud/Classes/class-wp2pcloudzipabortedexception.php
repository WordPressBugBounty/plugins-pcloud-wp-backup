<?php
/**
 * WP2PcloudZipAbortedException class
 *
 * @file class-wp2pcloudzipabortedexception.php
 * @package pcloud_wp_backup
 */

namespace Pcloud\Classes;

use Exception;

/**
 * Thrown by a ZIP worker that finds its backup was stopped or replaced by a newer one. The
 * worker must leave quietly: the operation state no longer belongs to it.
 */
class WP2PcloudZipAbortedException extends Exception {}
