<?php
/**
 * Name: App Show Record
 * Description: One show, in the shape the lwtv/v2/app contract defines.
 *
 * Pure: raw values in, a record out. Gathering the values is the caller's job.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

use LWTV\CPTs\Shows\Airdates;
use LWTV\CPTs\Shows\Scoring\Trigger_Warning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class App_Show_Record {

	/**
	 * Record field => taxonomy it is read from.
	 */
	const TAXONOMIES = array(
		'formats'   => 'lez_formats',
		'countries' => 'lez_country',
		'stations'  => 'lez_stations',
		'genres'    => 'lez_genres',
		'tropes'    => 'lez_tropes',
	);

	/**
	 * The trope slug that marks a show with a queer death.
	 */
	const DEATH_TROPE = 'dead-queers';

	/**
	 * Star tiers the app knows about.
	 */
	const STARS = array( 'gold', 'silver', 'bronze', 'anti' );

	/**
	 * Build one show record.
	 *
	 * @param array $raw Raw values: id, slug, title, url, added, start, finish, on_air,
	 *                   terms, trigger_term, trigger_meta, star, score, tmdb_id, similar,
	 *                   we_love, seasons.
	 *
	 * @return array The contract's show fields, in contract order.
	 */
	public static function build( array $raw ): array {
		$id    = (int) ( $raw['id'] ?? 0 );
		$terms = is_array( $raw['terms'] ?? null ) ? $raw['terms'] : array();

		$ids = array();
		foreach ( array_keys( self::TAXONOMIES ) as $field ) {
			$ids[ $field ] = self::term_ids( $terms[ $field ] ?? array() );
		}

		$on_air       = 'yes' === ( $raw['on_air'] ?? '' );
		$still_airing = $on_air || Airdates::is_still_airing( $raw['finish'] ?? '' );
		$viewer       = self::viewer( $raw['viewer_score'] ?? '', $raw['viewer_votes'] ?? '' );

		return array(
			'id'           => $id,
			'slug'         => (string) ( $raw['slug'] ?? '' ),
			'title'        => App_Envelope::plain_text( (string) ( $raw['title'] ?? '' ) ),
			'url'          => (string) ( $raw['url'] ?? '' ),
			'added'        => self::added( $raw['added'] ?? '' ),
			'year_start'   => self::year( $raw['start'] ?? '' ),
			'year_end'     => $still_airing ? null : self::year( $raw['finish'] ?? '' ),
			'on_air'       => $on_air,
			'formats'      => $ids['formats'],
			'countries'    => $ids['countries'],
			'stations'     => $ids['stations'],
			'genres'       => $ids['genres'],
			'tropes'       => $ids['tropes'],
			'queer_death'  => self::has_slug( $terms['tropes'] ?? array(), self::DEATH_TROPE ),
			'trigger'      => self::trigger( (string) ( $raw['trigger_term'] ?? '' ), $raw['trigger_meta'] ?? '' ),
			'star'         => in_array( $raw['star'] ?? '', self::STARS, true ) ? $raw['star'] : null,
			'lwtv_score'   => self::score( $raw['score'] ?? '' ),
			'viewer_score' => $viewer['score'],
			'viewer_votes' => $viewer['votes'],
			'tmdb_id'      => self::positive_int( $raw['tmdb_id'] ?? null ),
			'similar'      => self::similar( $raw['similar'] ?? array(), $id ),
			'we_love'      => 'on' === ( $raw['we_love'] ?? '' ),
			'seasons'      => self::positive_int( $raw['seasons'] ?? null ),
		);
	}

	/**
	 * Term ids as ints, ascending.
	 *
	 * @param mixed $terms Term map keyed by term id.
	 *
	 * @return int[]
	 */
	private static function term_ids( $terms ): array {
		$ids = is_array( $terms ) ? array_map( 'intval', array_keys( $terms ) ) : array();
		sort( $ids );

		return $ids;
	}

	/**
	 * Does any term in the map carry this slug?
	 *
	 * @param mixed  $terms Term map.
	 * @param string $slug  Slug to look for.
	 *
	 * @return bool
	 */
	private static function has_slug( $terms, string $slug ): bool {
		if ( ! is_array( $terms ) ) {
			return false;
		}

		foreach ( $terms as $term ) {
			if ( is_array( $term ) && ( $term['slug'] ?? null ) === $slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The leading four-digit year of an airdate, or null.
	 *
	 * @param mixed $date Airdate string.
	 *
	 * @return int|null
	 */
	private static function year( $date ): ?int {
		return 1 === preg_match( '/^(\d{4})/', (string) $date, $match ) ? (int) $match[1] : null;
	}

	/**
	 * A GMT MySQL datetime as ISO 8601 UTC, or null.
	 *
	 * Same format as the envelope's generated_at. WordPress writes
	 * 0000-00-00 00:00:00 for a date it never set; that, a blank, and
	 * anything that isn't a real calendar date come back as null.
	 *
	 * @param mixed $date Raw post_date_gmt, Y-m-d H:i:s.
	 *
	 * @return string|null
	 */
	private static function added( $date ): ?string {
		$date   = (string) $date;
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date, new \DateTimeZone( 'UTC' ) );

		if ( false === $parsed || $parsed->format( 'Y-m-d H:i:s' ) !== $date ) {
			return null;
		}

		return $parsed->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Trigger level: the term slug first, else the meta, normalised.
	 *
	 * @param string $term Lez_triggers slug, or ''.
	 * @param mixed  $meta Raw lezshows_triggerwarning meta.
	 *
	 * @return string|null 'low', 'med', 'high' or null.
	 */
	private static function trigger( string $term, $meta ): ?string {
		$level = Trigger_Warning::normalize( '' !== $term ? $term : (string) $meta );

		return 'none' === $level ? null : $level;
	}

	/**
	 * Score rounded to a whole number and clamped to 0-100, or null.
	 *
	 * @param mixed $score Raw score meta.
	 *
	 * @return int|null
	 */
	private static function score( $score ): ?int {
		if ( ! is_numeric( $score ) ) {
			return null;
		}

		return (int) max( 0, min( 100, round( (float) $score ) ) );
	}

	/**
	 * The viewer score (1 to 5, two places) and its vote count, from the meta
	 * Viewer_Score_Task writes. Both or neither: if either is missing or out of
	 * range, both are null, so the app never shows a score without its count.
	 *
	 * @param mixed $score Raw lezshows_viewer_score.
	 * @param mixed $votes Raw lezshows_viewer_votes.
	 *
	 * @return array{score: float|null, votes: int|null}
	 */
	public static function viewer( $score, $votes ): array {
		$none  = array(
			'score' => null,
			'votes' => null,
		);
		$count = self::positive_int( $votes );

		if ( ! is_numeric( $score ) || null === $count ) {
			return $none;
		}

		$score = round( (float) $score, 2 );
		if ( $score < 1 || $score > 5 ) {
			return $none;
		}

		return array(
			'score' => $score,
			'votes' => $count,
		);
	}

	/**
	 * A positive integer, or null for blank, zero or non-numeric.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null
	 */
	private static function positive_int( $value ): ?int {
		$int = is_numeric( $value ) ? (int) $value : 0;

		return $int > 0 ? $int : null;
	}

	/**
	 * Similar show ids: cast, de-duplicated, without the show itself.
	 *
	 * @param mixed $similar Raw similar-shows meta.
	 * @param int   $own_id The show's own id.
	 *
	 * @return int[]
	 */
	private static function similar( $similar, int $own_id ): array {
		if ( ! is_array( $similar ) ) {
			return array();
		}

		$ids = array();
		foreach ( $similar as $value ) {
			$id = self::positive_int( $value );
			if ( null !== $id && $id !== $own_id ) {
				$ids[ $id ] = $id;
			}
		}

		return array_values( $ids );
	}
}
