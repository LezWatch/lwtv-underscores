<?php
/**
 * Unit tests for the statistics cache tiers: which transients a content save
 * clears. get_cache_dependencies() is a plain array, so it's tested directly.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Components;

use PHPUnit\Framework\TestCase;
use LWTV\_Components\Transients;

class CacheTiersTest extends TestCase {

	/**
	 * Patterns in the tier that every CPT save clears.
	 *
	 * @return string[]
	 */
	private function derived_patterns(): array {
		$tiers = ( new Transients() )->get_cache_dependencies();
		return $tiers['derived']['patterns'];
	}

	// Characters → Roles reads character role meta, so a character save clears it.
	public function test_character_roles_tally_is_cleared_on_save(): void {
		$this->assertContains( 'character_roles_tally', $this->derived_patterns() );
	}

	// Actors → Roles reads the same character role meta, so it has to go too.
	public function test_actor_roles_totals_is_cleared_on_save(): void {
		$this->assertContains( 'actor_roles_totals', $this->derived_patterns() );
	}

	// 'stable' is never cleared on save, so a roles cache must not land there.
	public function test_roles_caches_are_not_in_the_preserved_tier(): void {
		$tiers = ( new Transients() )->get_cache_dependencies();
		$this->assertSame( 'preserve', $tiers['stable']['priority'] );
		$this->assertNotContains( 'actor_roles_totals', $tiers['stable']['patterns'] );
		$this->assertNotContains( 'character_roles_tally', $tiers['stable']['patterns'] );
	}
}
