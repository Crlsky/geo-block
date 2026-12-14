<?php
/**
 * GeoLite2 database file status.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

namespace GeoBlock\Geo;

use GeoBlock\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Cheap, read-only facts about the configured .mmdb file.
 *
 * Only filesystem metadata is inspected: the MaxMind reader is never opened
 * while painting an admin screen or running the plugin status command.
 */
final class DatabaseStatus {

	/**
	 * Seconds in a day.
	 */
	private const DAY = 86400;

	/**
	 * Constructor.
	 *
	 * @param string $path       Absolute path being inspected.
	 * @param bool   $exists     Whether the file exists.
	 * @param bool   $readable   Whether the file is readable.
	 * @param int    $size       File size in bytes.
	 * @param int    $modified_at Modification timestamp (0 when unknown).
	 */
	public function __construct(
		public readonly string $path,
		public readonly bool $exists,
		public readonly bool $readable,
		public readonly int $size,
		public readonly int $modified_at
	) {}

	/**
	 * Inspects the given path, or the configured database path.
	 *
	 * @param string|null $path Optional path override.
	 *
	 * @return self
	 */
	public static function inspect( ?string $path = null ): self {
		$resolved = null === $path ? Settings::dbPath() : $path;

		if ( '' === $resolved || ! file_exists( $resolved ) ) {
			return new self( $resolved, false, false, 0, 0 );
		}

		clearstatcache( true, $resolved );

		$size     = (int) filesize( $resolved );
		$modified = (int) filemtime( $resolved );

		return new self( $resolved, true, is_readable( $resolved ), $size, $modified );
	}

	/**
	 * Age of the file in whole days.
	 *
	 * @return int|null Null when the file is missing or has no timestamp.
	 */
	public function ageDays(): ?int {
		if ( ! $this->exists || $this->modified_at <= 0 ) {
			return null;
		}

		$age = time() - $this->modified_at;

		return $age < 0 ? 0 : (int) floor( $age / self::DAY );
	}

	/**
	 * Whether the file is present and younger than the given limit.
	 *
	 * @param int $days Maximum accepted age in days.
	 *
	 * @return bool
	 */
	public function isFresh( int $days = 30 ): bool {
		$age = $this->ageDays();

		return null !== $age && $age <= $days;
	}
}
