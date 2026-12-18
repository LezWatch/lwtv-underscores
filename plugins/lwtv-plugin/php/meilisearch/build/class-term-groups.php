<?php
/**
 * Name: Term Groups
 * Description: Which taxonomies search matches by term name, in which order, with which settings (issues #847, #862, #863).
 *
 * Pure. all() is the config Term_Lookup reads: each entry is a Term_Match
 * group without its terms (see Term_Match's file header), plus `stats` (the
 * statistics view, '' for none) and `stats_arg` (a query arg the term's
 * slug goes in, if the view takes one). Kept here, not in Term_Lookup, so
 * TermGroupsTest can run the real settings through Term_Match.
 *
 * Adding a taxonomy is a row here, the Other Names field on it in
 * acf-json, and, for a new icon, an entry in the two icon maps
 * (template-parts/header/searchbox-meili.php, template-parts/search/meili-terms.php).
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Term_Groups {

	/**
	 * Fixed links (#863): phrases that lead to a set page rather than a
	 * term archive, one group per results tab. Term_Lookup puts them ahead
	 * of the term groups. Each is a Term_Match group that isn't counted (a
	 * row has no count) and matches whole phrases only; `links` holds its
	 * rows as {name (the row's text), slug, url (a site path), aliases (the
	 * phrases)}. Never add a phrase that is also a term's name, slug or
	 * alias: the link would sit above the term.
	 *
	 * Decided 2026-12-16 (Mika): "best shows" and "shows we love" go to We
	 * Love It, "queer actors" and "trans actors" to the actor statistics,
	 * and a bare "dead" stays with the cliché Dead Queers. The trigger
	 * phrases, "safe shows" included (kept, 2026-12-17), go to the FAQ
	 * entry that explains the warnings (#875), by the heading's set HTML
	 * anchor `aioseo-triggers`. The trigger levels still go to the
	 * triggers statistics. Role words ("regular", "recurring", "guest" and
	 * their plurals) go to Characters → Roles (#874): role is character
	 * meta, so there's no term archive.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function links(): array {
		$group = static fn( string $tab, array $links ) => array(
			'tab'     => $tab,
			'icon'    => 'stats',
			'label'   => '%s',
			'family'  => false,
			'counted' => false,
			'stats'   => '',
			'links'   => $links,
		);

		return array(
			'links_shows'      => $group(
				'shows',
				array(
					array(
						'name'    => __( 'Shows We Love', 'lwtv-underscores' ),
						'slug'    => 'shows-we-love',
						'url'     => '/statistics/shows/we-love-it/',
						'aliases' => array( 'shows we love', 'we love it', 'best shows', 'best lesbian shows', 'best queer shows', 'best lgbtq shows' ),
					),
					array(
						'name'    => __( 'Trigger warnings', 'lwtv-underscores' ),
						'slug'    => 'trigger-warnings',
						'url'     => '/about/faq/#aioseo-triggers',
						'aliases' => array( 'trigger warning', 'content warning', 'content warnings', 'triggers', 'safe shows' ),
					),
				)
			),
			'links_characters' => $group(
				'characters',
				array(
					array(
						'name'    => __( 'Death statistics', 'lwtv-underscores' ),
						'slug'    => 'death-statistics',
						'url'     => '/statistics/death/',
						'aliases' => array( 'dead characters', 'dead queer characters', 'killed off', 'killed off characters', 'character deaths' ),
					),
					array(
						'name'    => __( 'Character roles', 'lwtv-underscores' ),
						'slug'    => 'character-roles',
						'url'     => '/statistics/characters/roles/',
						'aliases' => array( 'regular', 'regulars', 'regular characters', 'main characters', 'recurring', 'recurring characters', 'guest', 'guests', 'guest characters', 'guest stars' ),
					),
				)
			),
			'links_actors'     => $group(
				'actors',
				array(
					array(
						'name'    => __( 'Actor statistics', 'lwtv-underscores' ),
						'slug'    => 'actor-statistics',
						'url'     => '/statistics/actors/',
						'aliases' => array( 'queer actors', 'trans actors', 'lgbtq actors', 'lgbt actors' ),
					),
				)
			),
		);
	}

	/**
	 * This Year links (#863): "new shows", "canceled shows" and "shows on
	 * air" lead to the This Year pages; with a year at either end ("new
	 * shows 2025") to that year's, and a year alone ("2025") to its
	 * overview. Term_Match::find() reads the year; years run from the
	 * site's first year to $max. Shows only (Mika, 2026-12-16).
	 *
	 * @param int $max Latest year with a page (next year: This Year takes it).
	 * @return array<string, array<string, mixed>>
	 */
	public static function this_year( int $max ): array {
		$min = defined( 'LWTV_FIRST_YEAR' ) ? (int) LWTV_FIRST_YEAR : 1961;

		return array(
			'links_this_year' => array(
				'tab'     => 'shows',
				'icon'    => 'year',
				'label'   => '%s',
				'family'  => false,
				'counted' => false,
				'stats'   => '',
				'years'   => array(
					'min' => $min,
					'max' => $max,
					'url' => '/this-year/%d/',
				),
				'links'   => array(
					array(
						'name'      => __( 'This year on LezWatch.TV', 'lwtv-underscores' ),
						/* translators: %d: a year, e.g. 2025. */
						'year_name' => __( '%d on LezWatch.TV', 'lwtv-underscores' ),
						'slug'      => 'overview',
						'url'       => '/this-year/',
						'aliases'   => array( 'this year' ),
					),
					array(
						'name'      => __( 'Shows on air this year', 'lwtv-underscores' ),
						/* translators: %d: a year, e.g. 2025. */
						'year_name' => __( 'Shows on air in %d', 'lwtv-underscores' ),
						'slug'      => 'shows-on-air',
						'url'       => '/this-year/shows-on-air/',
						'aliases'   => array( 'shows on air', 'on air', 'on air shows', 'currently airing', 'airing now', 'airing shows' ),
					),
					array(
						'name'      => __( 'New shows this year', 'lwtv-underscores' ),
						/* translators: %d: a year, e.g. 2025. */
						'year_name' => __( 'New shows in %d', 'lwtv-underscores' ),
						'slug'      => 'new-shows',
						'url'       => '/this-year/new-shows/',
						'aliases'   => array( 'new shows', 'new series', 'new tv shows', 'new queer shows', 'new lesbian shows' ),
					),
					array(
						'name'      => __( 'Canceled shows this year', 'lwtv-underscores' ),
						/* translators: %d: a year, e.g. 2025. */
						'year_name' => __( 'Canceled shows in %d', 'lwtv-underscores' ),
						'slug'      => 'canceled-shows',
						'url'       => '/this-year/canceled-shows/',
						'aliases'   => array( 'canceled shows', 'cancelled shows', 'canceled', 'cancelled', 'canceled series', 'cancelled series' ),
					),
				),
			),
		);
	}

	/**
	 * The taxonomies matched, in the order their rows show, which is the
	 * order of the results tabs: Shows (stations, tropes, genres, formats,
	 * intersections, trigger levels),
	 * Characters (identities, then clichés), Actors (identities).
	 *
	 * Labels use the term's own name and read like its archive title:
	 * "Anime TV Shows" → "Anime shows", "Legal Eagle Characters" →
	 * "Legal Eagle characters", and a format's archive is its name alone
	 * ("Web Series"). Intersections say what the tag means: "Shows with
	 * positive representation of Disabilities" (Mika, 2026-12-16).
	 *
	 * - Actor identity terms are public on the site (term archives and the
	 *   actor statistics), so the actor groups use nothing that isn't
	 *   already shown.
	 * - Placeholders are excluded: Unknown and Undefined (they say what we
	 *   don't know, not who someone is), and None on tropes and clichés.
	 * - Tropes match on their whole name, slug or an alias only (no
	 *   families): their names are phrases of everyday words, so "queer",
	 *   "happy" or "bisexual" alone would otherwise find Queer for Ratings,
	 *   Happy Ending or Bisexual Love Triangle.
	 * - Clichés keep families ("crime solver" finds Crime Solver (LEO,
	 *   Military, PI, Hero, etc), which nobody types whole), but never from
	 *   a lone "queer", "gender", "just" or "non": those would find Queer
	 *   IRL, Gender Swapped, Just A Phase or Non-Human instead of, or next
	 *   to, the identity a search for them means.
	 * - Trigger levels (High, Medium, Low) match only as phrases ("high
	 *   trigger warning", "low content warnings"): "high" or "low" alone
	 *   means High School or Low Winter Sun, not a warning level (Mika,
	 *   2026-12-16).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		/* translators: %s: a network or streaming service, e.g. "BBC One". */
		$stations = Station_Match::group( array(), __( 'Shows on %s', 'lwtv-underscores' ) );
		/* translators: %s: a gender, sexuality, romantic orientation or cliché, e.g. "Non-Binary" or "Legal Eagle". */
		$characters = __( '%s characters', 'lwtv-underscores' );
		/* translators: %s: a gender, sexuality or romantic orientation, e.g. "Non-Binary". */
		$actors = __( '%s actors', 'lwtv-underscores' );
		/* translators: %s: a trope or genre, e.g. "Bury Your Queers" or "Anime". Reads like the archive's title ("Anime TV Shows"). */
		$shows = __( '%s shows', 'lwtv-underscores' );
		/* translators: %s: an intersection, e.g. "Disabilities" or "Religion". */
		$intersections = __( 'Shows with positive representation of %s', 'lwtv-underscores' );
		/* translators: %s: a trigger warning level: High, Medium or Low. */
		$triggers = __( 'Shows with %s trigger warnings', 'lwtv-underscores' );

		$exclude   = array( 'unknown', 'undefined' );
		$character = array(
			'tab'     => 'characters',
			'icon'    => 'characters',
			'label'   => $characters,
			'exclude' => $exclude,
		);
		$actor     = array(
			'tab'     => 'actors',
			'icon'    => 'actors',
			'label'   => $actors,
			'exclude' => $exclude,
		);

		return array(
			Station_Match::TAXONOMY => array_merge(
				$stations,
				array(
					'stats'     => '/statistics/stations/',
					'stats_arg' => 'station',
				)
			),
			'lez_tropes'            => array(
				'tab'     => 'shows',
				'icon'    => 'trope',
				'label'   => $shows,
				'family'  => false,
				'exclude' => array( 'none' ),
				'stats'   => '/statistics/shows/tropes/',
			),
			'lez_genres'            => array(
				'tab'   => 'shows',
				'icon'  => 'genre',
				'label' => $shows,
				'stats' => '/statistics/shows/genres/',
			),
			'lez_formats'           => array(
				'tab'   => 'shows',
				'icon'  => 'format',
				'label' => '%s',
				'stats' => '/statistics/shows/formats/',
			),
			'lez_intersections'     => array(
				'tab'   => 'shows',
				'icon'  => 'intersection',
				'label' => $intersections,
				'stats' => '/statistics/shows/intersectionality/',
			),
			'lez_triggers'          => array(
				'tab'     => 'shows',
				'icon'    => 'trigger',
				'label'   => $triggers,
				'family'  => false,
				'phrases' => array( '%s trigger warning', '%s trigger warnings', '%s triggers', '%s content warning', '%s content warnings' ),
				'stats'   => '/statistics/shows/triggers/',
			),
			'lez_gender'            => $character + array( 'stats' => '/statistics/characters/gender/' ),
			'lez_sexuality'         => $character + array( 'stats' => '/statistics/characters/sexuality/' ),
			'lez_romantic'          => $character + array( 'stats' => '' ),
			'lez_cliches'           => array(
				'tab'       => 'characters',
				'icon'      => 'cliche',
				'label'     => $characters,
				'stopwords' => array( 'queer', 'gender', 'just', 'non' ),
				'exclude'   => array( 'none' ),
				'stats'     => '/statistics/characters/cliches/',
			),
			'lez_actor_gender'      => $actor + array( 'stats' => '/statistics/actors/gender/' ),
			'lez_actor_sexuality'   => $actor + array( 'stats' => '/statistics/actors/sexuality/' ),
			'lez_actor_romantic'    => $actor + array( 'stats' => '' ),
		);
	}
}
