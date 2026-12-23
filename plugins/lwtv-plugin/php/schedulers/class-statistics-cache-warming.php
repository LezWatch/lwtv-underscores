<?php
/**
 * Statistics Cache Warming Handler
 *
 * Handles background cache warming for statistics after content changes.
 * Which view each step feeds: docs/architecture/caching.md#warm-call-to-stats-view.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Schedulers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Actors as CPT_Actors;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\CPTs\Characters as CPT_Characters;

use LWTV\This_Year\Build\Characters_Builder;
use LWTV\This_Year\Build\Shows_Builder;
use LWTV\This_Year\Build\Trends;
use LWTV\Rest_API\This_Year_JSON;
use LWTV\_Components\Statistics_Optimized;
use LWTV\Statistics\Build\Dead as Dead_Stats;
use LWTV\Statistics\Build\Stations as Stations_Stats;
use LWTV\Statistics\Build\Nations as Nations_Stats;
use LWTV\Statistics\Build\On_Air_Optimized as On_Air_Stats;
use LWTV\Statistics\Build\Taxonomy_Optimized as Build_Taxonomy_Optimized;
use LWTV\Statistics\Build\Queer_IRL as Queer_IRL_Stats;
use LWTV\Statistics\Build\Formats as Build_Formats;
use LWTV\Statistics\Build\We_Love_It as Build_Loved;
use LWTV\Statistics\Build\Worth_It as Build_Worth_It;
use LWTV\Statistics\Build\Cliche_Leaders as Build_Cliche_Leaders;
use LWTV\Statistics\Build\Character_Show_Leaders as Build_Character_Show_Leaders;
use LWTV\Statistics\Build\Character_Actor_Leaders as Build_Character_Actor_Leaders;
use LWTV\Statistics\Build\Character_Death_Leaders as Build_Character_Death_Leaders;
use LWTV\Statistics\Build\Character_Longevity_Leaders as Build_Character_Longevity_Leaders;
use LWTV\Statistics\Build\Character_Identity_Trend as Build_Character_Identity_Trend;
use LWTV\Statistics\Build\Character_Queer_Cast_Firsts as Build_Character_Queer_Cast_Firsts;
use LWTV\Statistics\Build\Character_Roles as Build_Character_Roles;
use LWTV\Statistics\Build\Actors as Build_Actors;
use LWTV\Statistics\Build\Unknown_Actor as Build_Unknown_Actor;
use LWTV\_Components\Transients;

/**
 * Class Statistics_Cache_Warming
 */
class Statistics_Cache_Warming {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'lwtv_warm_statistics_cache', array( $this, 'warm_cache_tier' ) );
	}

	/**
	 * Warm a specific cache tier
	 *
	 * @param string $tier    The cache tier to warm
	 * @param int    $post_id The post ID that triggered the warming
	 * @return void
	 */
	public function warm_cache_tier( string $tier = 'all', int $post_id = 0 ): void {
		lwtv_plugin()->debug_log( 'statistics', "Starting cache warming for tier: {$tier}, post ID: {$post_id}" );

		switch ( $tier ) {
			case 'all':
				$this->warm_all();
				break;
			case 'counts':
				$this->warm_count_caches();
				break;
			case 'derived':
				$this->warm_derived_caches();
				break;
			case 'stable':
				$this->warm_stable_caches();
				break;
		}

		lwtv_plugin()->debug_log( 'statistics', "Completed cache warming for tier: {$tier}" );
	}

	/**
	 * Warm every statistics dataset that backs a visitor-facing view.
	 *
	 * Best-effort: each step is isolated so one failing builder cannot abort the
	 * rest. A step has failed if it threw, or if it logged a statistics or death
	 * error: most builders catch their own exceptions and only log them. Failed
	 * steps are named in the return value, so the daily cron can fail its run.
	 * Clears the debounce window at the end because the burst has now been
	 * attempted in full.
	 *
	 * A PHP fatal (such as running out of memory) can't be caught here: it ends
	 * the whole process. See docs/operations/cron-schedule.md#daily-run.
	 *
	 * @return list<string> The steps that failed, in run order. Empty when all ran.
	 */
	public function warm_all(): array {
		$steps = array(
			'warm_count_caches',
			'warm_death_statistics',
			'warm_taxonomy_statistics',
			'warm_on_air_statistics',
			'warm_queer_irl_statistics',
			'warm_formats_statistics',
			'warm_loved_statistics',
			'warm_worth_it_statistics',
			'warm_nation_statistics',
			'warm_station_statistics',
			'warm_cliche_leaders_statistics',
		);

		$failed = array();
		foreach ( $steps as $step ) {
			$errors_before = $this->logged_errors();
			try {
				$this->$step();
			} catch ( \Throwable $e ) {
				lwtv_plugin()->error_log( 'statistics', "Cache warm step {$step} failed: " . $e->getMessage() );
			}
			if ( $this->logged_errors() > $errors_before ) {
				$failed[] = $step;
			}
		}

		// The burst is fully warmed — end the debounce window.
		Transients::clear_stats_warm_deadline();

		lwtv_plugin()->debug_log( 'statistics', 'Completed full statistics cache warm.' );

		return $failed;
	}

	/**
	 * How many statistics and death errors have been logged so far this request.
	 *
	 * Those are the two types the builders behind these steps log with.
	 *
	 * @return int
	 */
	private function logged_errors(): int {
		return lwtv_plugin()->error_count( 'statistics' ) + lwtv_plugin()->error_count( 'death' );
	}

	/**
	 * Warm count-related caches
	 *
	 * @param int $post_id
	 * @return void
	 */
	private function warm_count_caches(): void {
		$this->warm_character_counts();
		$this->warm_shows_counts();
		$this->warm_death_counts();
		$this->warm_actor_counts();
		$this->warm_this_year_trends();
	}

	/**
	 * Warm derived statistics caches
	 *
	 * @param int $post_id
	 * @return void
	 */
	private function warm_derived_caches(): void {
		$this->warm_death_statistics();
	}

	/**
	 * Warm stable data caches
	 *
	 * @return void
	 */
	private function warm_stable_caches(): void {
		$this->warm_station_statistics();
		$this->warm_nation_statistics();
		$this->warm_taxonomy_statistics();
		$this->warm_on_air_statistics();
		$this->warm_queer_irl_statistics();
		$this->warm_formats_statistics();
		$this->warm_loved_statistics();
		$this->warm_worth_it_statistics();
	}

	/**
	 * Warm actor character count caches
	 *
	 * @return void
	 */
	private function warm_character_counts(): void {
		$this_year_characters = ( new Characters_Builder() )->get_characters_for_year( gmdate( 'Y' ) );
		$all_characters       = ( new Statistics_Optimized() )->generate_total_counts( 'characters' );
		// One combined pass warms both the busiest-actor tally and the panel extras.
		( new Characters_Builder() )->get_overview_character_stats( (int) gmdate( 'Y' ) );

		lwtv_plugin()->debug_log( 'statistics', 'Warming actor character count caches. This year: ' . count( $this_year_characters ) . ', All: ' . $all_characters );
	}

	/**
	 * Warm shows count caches
	 *
	 * @return void
	 */
	private function warm_shows_counts(): void {
		$this_year_shows = ( new Shows_Builder() )->get_shows_for_year( gmdate( 'Y' ) );
		$all_shows       = ( new Statistics_Optimized() )->generate_total_counts( 'shows' );

		lwtv_plugin()->debug_log( 'statistics', 'Warming shows count caches. This year: ' . count( $this_year_shows ) . ', All: ' . $all_shows );
	}

	/**
	 * Warm death count caches
	 *
	 * @return void
	 */
	private function warm_death_counts(): void {
		$this_year_deaths = ( new Characters_Builder() )->get_dead_characters_for_year( gmdate( 'Y' ) );
		$all_deaths       = ( new Statistics_Optimized() )->generate_total_counts( 'characters', true );
		$total_dead_shows = ( new Dead_Stats() )->total_dead_shows();

		lwtv_plugin()->debug_log( 'statistics', 'Warming death count caches. This year: ' . count( $this_year_deaths ) . ', Characters: ' . $all_deaths . ', Shows: ' . $total_dead_shows );
	}

	/**
	 * Warm the This Year eleven-year trend count map.
	 *
	 * ten_years() is too expensive to run on page load, so it is reduced here to
	 * a small [ year => [ metric => count ] ] transient for the Overview to read.
	 *
	 * @return void
	 */
	private function warm_this_year_trends(): void {
		$year      = (int) gmdate( 'Y' );
		$ten_years = ( new This_Year_JSON() )->ten_years( $year );
		$count_map = Trends::to_count_map( $ten_years );

		lwtv_plugin()->set_transient( Trends::cache_key( $year ), $count_map, DAY_IN_SECONDS );

		lwtv_plugin()->debug_log( 'statistics', 'Warming This Year trends count map. Years: ' . count( $count_map ) );
	}

	/**
	 * Warm actor count caches
	 *
	 * @return void
	 */
	private function warm_actor_counts(): void {
		$all_actors = ( new Statistics_Optimized() )->generate_total_counts( 'actors' );
		// This year's busiest-actor tally is warmed via the combined Overview pass
		// in warm_character_counts(), so it isn't re-computed here.

		lwtv_plugin()->debug_log( 'statistics', 'Warming actor count caches. All: ' . $all_actors );
	}

	/**
	 * Warm death statistics caches
	 *
	 * @return void
	 */
	private function warm_death_statistics(): void {
		( new Dead_Stats() )->get_dead_characters_data();
		( new Dead_Stats() )->generate_years( 'array' );
		( new Dead_Stats() )->generate_years_data();
		( new Dead_Stats() )->generate_list( 'array' );
		( new Dead_Stats() )->generate_characters_by_roles( 'array' );

		$taxonomies = array( 'gender', 'sexuality' );
		foreach ( $taxonomies as $taxonomy ) {
			( new Dead_Stats() )->generate_characters_taxonomy( 'array', $taxonomy );
		}

		lwtv_plugin()->debug_log( 'statistics', 'Warming death statistics caches...' );
	}

	/**
	 * Warm station statistics caches
	 *
	 * @return void
	 */
	private function warm_station_statistics(): void {
		( new Stations_Stats() )->get_station_summaries();
		( new Stations_Stats() )->get_top_stations( 10 );

		lwtv_plugin()->debug_log( 'statistics', 'Warming station statistics caches...' );
	}

	/**
	 * Warm nation statistics caches
	 *
	 * @return void
	 */
	private function warm_nation_statistics(): void {
		( new Nations_Stats() )->get_nation_summaries();
		( new Nations_Stats() )->get_top_nations( 10 );

		lwtv_plugin()->debug_log( 'statistics', 'Warming nation statistics caches...' );
	}

	/**
	 * Warm on-air statistics caches
	 *
	 * @return void
	 */
	private function warm_on_air_statistics(): void {
		( new On_Air_Stats() )->generate( 'shows' );
		( new On_Air_Stats() )->generate( 'characters' );

		// Distinct actors on screen this year (actors overview and sexuality).
		( new Build_Actors() )->generate_active_this_year();

		lwtv_plugin()->debug_log( 'statistics', 'Warming on-air statistics caches...' );
	}

	/**
	 * Warm taxonomy statistics caches
	 *
	 * @return void
	 */
	private function warm_taxonomy_statistics(): void {
		$character_taxonomies = array( 'lez_gender', 'lez_sexuality' );
		foreach ( $character_taxonomies as $taxonomy ) {
			( new Build_Taxonomy_Optimized() )->make_comprehensive( CPT_Characters::SLUG, $taxonomy, true );
			// Mix by Decade + Firsts on characters/gender.php and sexuality.php.
			( new Build_Character_Identity_Trend() )->generate_decades( $taxonomy );
			( new Build_Character_Identity_Trend() )->generate_firsts( $taxonomy );
		}

		$show_taxonomies = array( 'lez_tropes', 'lez_genres' );
		foreach ( $show_taxonomies as $taxonomy ) {
			( new Build_Taxonomy_Optimized() )->make_comprehensive( CPT_Shows::SLUG, $taxonomy, true );
		}

		$actor_taxonomies = array( 'lez_actor_gender', 'lez_actor_sexuality' );
		foreach ( $actor_taxonomies as $taxonomy ) {
			( new Build_Taxonomy_Optimized() )->make_comprehensive( CPT_Actors::SLUG, $taxonomy, true );
		}

		// Actors → Roles (Regular/Recurring/Guest breakdown) + the Actors
		// overview Headlines band both read this same cached tally.
		( new Build_Actors() )->generate_roles_totals();

		// Actors → Sexuality: "The Overlap" callout and the most-prolific-
		// by-orientation cards.
		( new Build_Actors() )->generate_straight_queer_gap();
		( new Build_Actors() )->generate_prolific_by_orientation();

		// Actors → Gender: same two figures, mirrored for gender identity.
		( new Build_Actors() )->generate_cis_queer_gap();
		( new Build_Actors() )->generate_prolific_by_gender();

		// Actors → Unknown Actor: the whole spotlight report in one call.
		( new Build_Unknown_Actor() )->generate_report();

		// Actors → Roles: the most-prolific-actor-per-role-type cards.
		( new Build_Actors() )->generate_prolific_by_role();

		lwtv_plugin()->debug_log( 'statistics', 'Warming taxonomy statistics caches...' );
	}

	/**
	 * Warm queer IRL statistics caches
	 *
	 * @return void
	 */
	private function warm_queer_irl_statistics(): void {
		( new Queer_IRL_Stats() )->generate_all_data();

		// Queer IRL page Firsts: oldest/newest played by a queer actor,
		// oldest played by a trans actor.
		( new Build_Character_Queer_Cast_Firsts() )->generate_queer_actor_firsts();
		( new Build_Character_Queer_Cast_Firsts() )->generate_trans_actor_oldest();

		// Characters → Roles (and its card on the Characters overview).
		( new Build_Character_Roles() )->generate();

		lwtv_plugin()->debug_log( 'statistics', 'Warming queer IRL statistics caches...' );
	}

	/**
	 * Warm formats statistics caches
	 *
	 * @return void
	 */
	private function warm_formats_statistics(): void {
		( new Build_Formats() )->generate( 'array' );

		lwtv_plugin()->debug_log( 'statistics', 'Warming formats statistics caches...' );
	}

	/**
	 * Warm loved statistics caches
	 *
	 * @return void
	 */
	private function warm_loved_statistics(): void {
		( new Build_Loved() )->generate( 'array' );

		lwtv_plugin()->debug_log( 'statistics', 'Warming loved statistics caches...' );
	}

	/**
	 * Warm worth it statistics caches
	 *
	 * @return void
	 */
	private function warm_worth_it_statistics(): void {
		( new Build_Worth_It() )->generate( 'array' );

		lwtv_plugin()->debug_log( 'statistics', 'Warming worth it statistics caches...' );
	}

	/**
	 * Warm the five leaderboards behind characters/most-cliches. The limit is
	 * part of each cache key, so this warms the page's top-5 request, not the
	 * default. See docs/architecture/caching.md#warm-call-to-stats-view.
	 *
	 * @return void
	 */
	private function warm_cliche_leaders_statistics(): void {
		( new Build_Cliche_Leaders() )->generate( 5 );
		( new Build_Character_Show_Leaders() )->generate( 5 );
		( new Build_Character_Actor_Leaders() )->generate( 5 );
		( new Build_Character_Death_Leaders() )->generate( 5 );
		( new Build_Character_Longevity_Leaders() )->generate( 5 );

		lwtv_plugin()->debug_log( 'statistics', 'Warming "most" leaderboard statistics caches...' );
	}
}
