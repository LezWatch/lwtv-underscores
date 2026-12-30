<?php
/**
 * Name: Edit Context
 * Description: The page an edit suggestion is about, and its current values.
 *
 * Finds the post (the hidden Post ID field first, then the page URL), and
 * reads the fields Gemini may propose changes to, as display strings. Only
 * show, character and actor posts count. Actors' other names are never read
 * (they can be dead names), and a date of birth or social links an actor
 * has marked private are left out.
 *
 * @package LWTV
 */

namespace LWTV\Plugins\Gravity_Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Relationships\Character_Links;

class Edit_Context {

	/**
	 * Post types an edit suggestion can be about, by their registered name.
	 */
	const POST_TYPES = array(
		'post_type_shows'      => 'shows',
		'post_type_characters' => 'characters',
		'post_type_actors'     => 'actors',
	);

	/**
	 * Most linked names listed for one field (a show can have hundreds of characters).
	 */
	const MAX_LINKED = 150;

	/**
	 * Taxonomy fields by post type: key => [ taxonomy, label ].
	 */
	const TAXONOMIES = array(
		'shows'      => array(
			'stations'      => array( 'lez_stations', 'TV Station(s)' ),
			'nations'       => array( 'lez_country', 'Country of Origin' ),
			'formats'       => array( 'lez_formats', 'Media Format' ),
			'genres'        => array( 'lez_genres', 'Genre' ),
			'tropes'        => array( 'lez_tropes', 'Trope Plots' ),
			'triggers'      => array( 'lez_triggers', 'Trigger Warning' ),
			'intersections' => array( 'lez_intersections', 'Intersectionality' ),
		),
		'characters' => array(
			'gender'    => array( 'lez_gender', 'Gender' ),
			'sexuality' => array( 'lez_sexuality', 'Sexuality' ),
			'romantic'  => array( 'lez_romantic', 'Romantic' ),
			'cliches'   => array( 'lez_cliches', 'Character Clichés' ),
		),
		'actors'     => array(
			'gender'    => array( 'lez_actor_gender', 'Gender' ),
			'sexuality' => array( 'lez_actor_sexuality', 'Sexuality' ),
			'romantic'  => array( 'lez_actor_romantic', 'Romantic Nature' ),
			'pronouns'  => array( 'lez_actor_pronouns', 'Pronouns' ),
		),
	);

	/**
	 * Plain meta fields by post type: key => [ meta key, label ].
	 */
	const META = array(
		'shows'  => array(
			'airdates_start'  => array( 'lezshows_airdates_start', 'Air Dates: Start' ),
			'airdates_finish' => array( 'lezshows_airdates_finish', 'Air Dates: End' ),
			'seasons'         => array( 'lezshows_seasons', 'Seasons Aired' ),
			'imdb'            => array( 'lezshows_imdb', 'IMDb ID' ),
			'worthit'         => array( 'lezshows_worthit_rating', 'Worth Watching?' ),
			'ships'           => array( 'lezshows_ships', '#Ships' ),
		),
		'actors' => array(
			'birth'     => array( 'lezactors_birth', 'Date of Birth' ),
			'death'     => array( 'lezactors_death', 'Date of Death' ),
			'imdb'      => array( 'lezactors_imdb', 'IMDb' ),
			'wikipedia' => array( 'lezactors_wikipedia', 'WikiPedia URL' ),
			'homepage'  => array( 'lezactors_homepage', 'Homepage URL' ),
			'bluesky'   => array( 'lezactors_bluesky', 'BlueSky' ),
			'instagram' => array( 'lezactors_instagram', 'Instagram' ),
			'tiktok'    => array( 'lezactors_tiktok', 'TikTok' ),
		),
	);

	/**
	 * Actor fields hidden by each lezactors_make_option_private choice.
	 */
	const PRIVATE_FIELDS = array(
		'hide_dob'     => array( 'birth' ),
		'hide_socials' => array( 'bluesky', 'instagram', 'tiktok' ),
		'hide_all'     => array( 'birth', 'bluesky', 'instagram', 'tiktok' ),
	);

	/**
	 * The post an edit entry is about, or 0.
	 *
	 * @param array $entry Entry.
	 * @return int
	 */
	public static function post_id( array $entry ): int {
		$config = Submission_Triage::config();

		$id = absint( $entry[ (string) $config['field_edit_post_id'] ] ?? 0 );
		if ( self::is_edit_post( $id ) ) {
			return $id;
		}

		// Entries from before the Post ID field, or a page that did not fill it.
		foreach ( array( (string) ( $entry[ (string) $config['field_edit_url'] ] ?? '' ), (string) ( $entry['source_url'] ?? '' ) ) as $url ) {
			$url = trim( $url );
			if ( '' === $url ) {
				continue;
			}
			$id = url_to_postid( $url );
			if ( self::is_edit_post( $id ) ) {
				return $id;
			}
		}

		return 0;
	}

	/**
	 * Context for Edit_Row: post type, ID, title, permalink, linked shows and actors.
	 *
	 * @param int   $post_id Post ID from post_id(), or 0.
	 * @param array $entry   Entry, for the title and URL when the post is unknown.
	 * @return array{post_type:string, post_id:int, title:string, permalink:string, shows:string[], actors:string[]}
	 */
	public static function context( int $post_id, array $entry ): array {
		$config = Submission_Triage::config();

		if ( $post_id <= 0 ) {
			$url = trim( (string) ( $entry[ (string) $config['field_edit_url'] ] ?? '' ) );
			return array(
				'post_type' => '',
				'post_id'   => 0,
				'title'     => trim( (string) ( $entry[ (string) $config['field_edit_title'] ] ?? '' ) ),
				'permalink' => '' !== $url ? $url : trim( (string) ( $entry['source_url'] ?? '' ) ),
				'shows'     => array(),
				'actors'    => array(),
			);
		}

		$type    = self::type( $post_id );
		$context = array(
			'post_type' => $type,
			'post_id'   => $post_id,
			'title'     => self::title( $post_id ),
			'permalink' => (string) get_permalink( $post_id ),
			'shows'     => array(),
			'actors'    => array(),
		);

		if ( 'characters' === $type ) {
			$links             = new Character_Links();
			$context['shows']  = self::titles( $links->shows_for_character( $post_id ) );
			$context['actors'] = self::titles( $links->actors_for_character( $post_id ) );
		}

		return $context;
	}

	/**
	 * The fields Gemini is shown, with their current values.
	 *
	 * @param int $post_id Post ID from post_id(), or 0 (no fields).
	 * @return array<string, array{label:string, value:string}>
	 */
	public static function fields( int $post_id ): array {
		$type = $post_id > 0 ? self::type( $post_id ) : '';
		if ( '' === $type ) {
			return array();
		}

		$fields = array(
			'title' => self::field( 'actors' === $type || 'characters' === $type ? 'Name' : 'Title', self::title( $post_id ) ),
		);

		foreach ( self::META[ $type ] ?? array() as $key => $meta ) {
			$value = trim( (string) get_post_meta( $post_id, $meta[0], true ) );
			if ( in_array( $key, array( 'birth', 'death' ), true ) ) {
				$value = self::date( $value );
			}
			$fields[ $key ] = self::field( $meta[1], $value );
		}

		foreach ( self::TAXONOMIES[ $type ] ?? array() as $key => $taxonomy ) {
			$fields[ $key ] = self::field( $taxonomy[1], self::terms( $post_id, $taxonomy[0] ) );
		}

		$links = new Character_Links();
		switch ( $type ) {
			case 'shows':
				$fields['alt_names']  = self::field( 'Alternative Show Names', implode( ', ', self::repeater( $post_id, 'lezshows_show_names', 'lezshows_alt_show_name' ) ) );
				$fields['characters'] = self::field( 'Characters', self::list( self::titles( $links->characters_for_show( $post_id ) ) ) );
				break;
			case 'characters':
				$fields['shows']  = self::field( 'Show Appearances', implode( '; ', self::appearances( $post_id ) ) );
				$fields['actors'] = self::field( 'Actor Name(s)', self::list( self::titles( $links->actors_for_character( $post_id ) ) ) );
				$fields['death']  = self::field( 'Date(s) of Death', implode( ', ', array_map( array( __CLASS__, 'date' ), self::repeater( $post_id, 'lezchars_death_year', 'date' ) ) ) );
				break;
			case 'actors':
				$fields['characters'] = self::field( 'Characters Played', self::list( self::titles( $links->characters_for_actor( $post_id ) ) ) );
				foreach ( self::private_fields( $post_id ) as $key ) {
					unset( $fields[ $key ] );
				}
				break;
		}

		return $fields;
	}

	/**
	 * Is this a show, character or actor that is not trashed?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_edit_post( int $post_id ): bool {
		if ( $post_id <= 0 || '' === self::type( $post_id ) ) {
			return false;
		}
		return ! in_array( get_post_status( $post_id ), array( false, 'trash', 'auto-draft', 'inherit' ), true );
	}

	/**
	 * shows, characters, actors, or ''.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function type( int $post_id ): string {
		return self::POST_TYPES[ (string) get_post_type( $post_id ) ] ?? '';
	}

	/**
	 * Decoded post title.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function title( int $post_id ): string {
		return html_entity_decode( (string) get_post_field( 'post_title', $post_id, 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Titles of the given posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return string[]
	 */
	private static function titles( array $ids ): array {
		$titles = array();
		foreach ( $ids as $id ) {
			$title = self::title( (int) $id );
			if ( '' !== $title ) {
				$titles[] = $title;
			}
		}
		return array_values( array_unique( $titles ) );
	}

	/**
	 * A comma list, capped at MAX_LINKED names.
	 *
	 * @param string[] $names Names.
	 * @return string
	 */
	private static function list( array $names ): string {
		$more  = count( $names ) - self::MAX_LINKED;
		$names = array_slice( $names, 0, self::MAX_LINKED );
		return implode( ', ', $names ) . ( $more > 0 ? ', and ' . $more . ' more' : '' );
	}

	/**
	 * Term names, comma-separated.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private static function terms( int $post_id, string $taxonomy ): string {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return '';
		}
		return implode(
			', ',
			array_map(
				static function ( $term ): string {
					return html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				},
				$terms
			)
		);
	}

	/**
	 * Non-blank values of one ACF repeater sub-field, read from raw meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $name    Repeater meta key.
	 * @param string $sub     Sub-field name.
	 * @return string[]
	 */
	private static function repeater( int $post_id, string $name, string $sub ): array {
		$count  = (int) get_post_meta( $post_id, $name, true );
		$values = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$value = trim( (string) get_post_meta( $post_id, $name . '_' . $i . '_' . $sub, true ) );
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}
		return $values;
	}

	/**
	 * A character's show appearances: "Show (type, years)".
	 *
	 * @param int $post_id Character post ID.
	 * @return string[]
	 */
	private static function appearances( int $post_id ): array {
		$count = (int) get_post_meta( $post_id, 'lezchars_show_group', true );
		$out   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$prefix = 'lezchars_show_group_' . $i . '_';
			$show   = self::title( (int) get_post_meta( $post_id, $prefix . 'show', true ) );
			if ( '' === $show ) {
				continue;
			}
			$details = array_filter(
				array(
					trim( (string) get_post_meta( $post_id, $prefix . 'type', true ) ),
					implode( ', ', array_map( 'strval', (array) maybe_unserialize( get_post_meta( $post_id, $prefix . 'appears', true ) ) ) ),
				)
			);
			$out[]   = $show . ( $details ? ' (' . implode( '; ', $details ) . ')' : '' );
		}
		return $out;
	}

	/**
	 * Fields an actor has marked private.
	 *
	 * @param int $post_id Actor post ID.
	 * @return string[]
	 */
	private static function private_fields( int $post_id ): array {
		$hidden = array();
		foreach ( (array) maybe_unserialize( get_post_meta( $post_id, 'lezactors_make_option_private', true ) ) as $option ) {
			$hidden = array_merge( $hidden, self::PRIVATE_FIELDS[ (string) $option ] ?? array() );
		}
		return array_values( array_unique( $hidden ) );
	}

	/**
	 * ACF date_picker raw value (Ymd, sometimes Y-m-d) as Y-m-d.
	 *
	 * @param string $value Raw date.
	 * @return string
	 */
	private static function date( string $value ): string {
		$value = trim( $value );
		if ( 1 === preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return $value;
	}

	/**
	 * One field entry.
	 *
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @return array{label:string, value:string}
	 */
	private static function field( string $label, string $value ): array {
		return array(
			'label' => $label,
			'value' => $value,
		);
	}
}
