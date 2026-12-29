<?php
/**
 * Airing episode
 *
 * Pure: turns one TVMaze /episodes/<id>?embed=show answer into the row the
 * app catalogue's `airing` list is built from. No WordPress, no HTTP.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Calendar\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Airing_Episode
 */
class Airing_Episode {

	/**
	 * Normalize a TVMaze episode lookup.
	 *
	 * @param  array  $json      Decoded /episodes/<id>?embed=show response.
	 * @param  string $show_name Show name as the ICS gives it, for the name fallback.
	 * @return array{episode_id: int, tvmaze_show_id: int, show_name: string, airdate: string, airstamp: string, has_time: bool, web_channel: bool, season: ?int, number: ?int, title: ?string, show_tz: string}|null
	 *         Null when the id, show id, airdate or airstamp is missing or invalid.
	 */
	public static function normalize( array $json, string $show_name ): ?array {
		$show     = is_array( $json['_embedded']['show'] ?? null ) ? $json['_embedded']['show'] : array();
		$id       = self::int_or_null( $json['id'] ?? null );
		$show_id  = self::int_or_null( $show['id'] ?? null );
		$airdate  = is_string( $json['airdate'] ?? null ) ? $json['airdate'] : '';
		$airstamp = is_string( $json['airstamp'] ?? null ) ? $json['airstamp'] : '';

		if ( null === $id || null === $show_id || ! self::is_date( $airdate ) || ! self::is_stamp( $airstamp ) ) {
			return null;
		}

		$network = is_array( $show['network'] ?? null ) ? $show['network'] : array();
		$web     = is_array( $show['webChannel'] ?? null ) ? $show['webChannel'] : array();
		$airtime = is_string( $json['airtime'] ?? null ) ? trim( $json['airtime'] ) : '';

		return array(
			'episode_id'     => $id,
			'tvmaze_show_id' => $show_id,
			'show_name'      => $show_name,
			'airdate'        => $airdate,
			'airstamp'       => $airstamp,
			'has_time'       => '' !== $airtime,
			'web_channel'    => array() !== $web,
			'season'         => self::int_or_null( $json['season'] ?? null ),
			'number'         => self::int_or_null( $json['number'] ?? null ),
			'title'          => is_string( $json['name'] ?? null ) ? $json['name'] : null,
			'show_tz'        => self::timezone( $network ) ?: self::timezone( $web ),
		);
	}

	/**
	 * A positive-or-zero integer from an int or numeric string, else null.
	 *
	 * @param  mixed $value Raw value.
	 * @return int|null
	 */
	private static function int_or_null( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}

		return ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : null;
	}

	/**
	 * Whether a string is a real Y-m-d date.
	 *
	 * @param  string $date Candidate.
	 * @return bool
	 */
	private static function is_date( string $date ): bool {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Whether a string is an ISO 8601 timestamp with an offset.
	 *
	 * @param  string $stamp Candidate.
	 * @return bool
	 */
	private static function is_stamp( string $stamp ): bool {
		return false !== \DateTimeImmutable::createFromFormat( \DateTimeInterface::ATOM, $stamp );
	}

	/**
	 * The country timezone of a network or web channel, or ''.
	 *
	 * @param  array $channel Network or webChannel object.
	 * @return string
	 */
	private static function timezone( array $channel ): string {
		$timezone = $channel['country']['timezone'] ?? '';

		return is_string( $timezone ) ? $timezone : '';
	}
}
