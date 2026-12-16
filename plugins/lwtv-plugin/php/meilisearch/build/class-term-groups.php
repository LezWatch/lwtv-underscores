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
	 * The taxonomies matched, in the order their rows show, which is the
	 * order of the results tabs: Shows (stations, tropes, genres, formats,
	 * intersections),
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
