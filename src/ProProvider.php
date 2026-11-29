<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by the TLDers Pro plugin. Core asks it; free plugins never talk to it directly.
 */
interface ProProvider {

	/** The site's license entitles it to Pro features. */
	public function entitled(): bool;

	/** This feature is loaded and allowed on this site. */
	public function grants( string $feature ): bool;

	/**
	 * Human-readable license state for the Free vs Pro page.
	 *
	 * @return array{status:string, label:string, expires:?string}
	 */
	public function state(): array;
}
