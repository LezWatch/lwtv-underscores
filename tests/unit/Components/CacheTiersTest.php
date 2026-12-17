<?php
/**
 * Unit tests for the statistics cache tiers: which transients a content save
 * clears. get_cache_dependencies() is a plain array, so it's tested directly.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Components;

use PHPUnit\Framework\Attributes\DataProvider;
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

	/**
	 * Every actor statistics cache, as a real key it is stored under. A
	 * per-year key stands in for its pattern.
	 *
	 * @return array<string, array{string}>
	 */
	public static function actor_stat_keys(): array {
		return array(
			'roles totals'                 => array( 'actor_roles_totals' ),
			'active this year'             => array( 'actor_active_this_year_2026' ),
			'straight/queer gap'           => array( 'actor_straight_queer_gap' ),
			'cis/queer gap'                => array( 'actor_cis_queer_gap' ),
			'prolific by orientation'      => array( 'actor_prolific_by_orientation' ),
			'prolific by gender'           => array( 'actor_prolific_by_gender' ),
			'prolific by role'             => array( 'actor_prolific_by_role' ),
			'unknown actor report'         => array( 'unknown_actor_report' ),
			'actor roster CSV'             => array( 'lwtv_actor_roster_csv' ),
			'queer actor firsts'           => array( 'character_queer_actor_firsts' ),
			'oldest trans-actor character' => array( 'character_trans_actor_oldest' ),
		);
	}

	/**
	 * Actor stats read actor, character and show data, so any CPT save
	 * clears them.
	 */
	#[DataProvider( 'actor_stat_keys' )]
	public function test_actor_stat_cache_is_cleared_on_save( string $key ): void {
		$matches = new \ReflectionMethod( Transients::class, 'key_matches_pattern' );

		$hit = array_filter(
			$this->derived_patterns(),
			static fn( $pattern ) => $matches->invoke( null, $key, $pattern )
		);

		$this->assertNotEmpty( $hit, "{$key} is in no pattern of the derived tier" );
	}

	// 'stable' is never cleared on save, so a roles cache must not land there.
	public function test_roles_caches_are_not_in_the_preserved_tier(): void {
		$tiers = ( new Transients() )->get_cache_dependencies();
		$this->assertSame( 'preserve', $tiers['stable']['priority'] );
		$this->assertNotContains( 'actor_roles_totals', $tiers['stable']['patterns'] );
		$this->assertNotContains( 'character_roles_tally', $tiers['stable']['patterns'] );
	}
}
