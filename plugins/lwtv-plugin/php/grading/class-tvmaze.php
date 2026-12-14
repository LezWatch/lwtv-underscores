<?php
/**
 * Calculate grades for LWTV
 */

namespace LWTV\Grading;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Components\Grading as Grading_Component;

class TVMaze {

	/**
	 * TV Maze API URL.
	 */
	public const TVMAZE_API_URL = 'https://api.tvmaze.com';

	public const TVMAZE_BASE_URL = 'https://tvmaze.com';

	/**
	 * Get All TVMaze data
	 *
	 * @param  int $show_id
	 * @return array
	 */
	public function get_all_data( int $show_id ): array {
		return array(
			'image' => LWTV_PLUGIN_URL . '/assets/images/scores/tvmaze.png',
			'name'  => 'TV Maze',
			'score' => $this->get_score( $show_id ),
			'color' => ( new Grading_Component() )->color( $this->get_score( $show_id ) ),
			'bg'    => '#3c948b',
			'fg'    => 'dark',
			'url'   => $this->get_url( $show_id ),
		);
	}

	/**
	 * Get TVMaze Score
	 *
	 * @param  int   $show_id
	 * @return float
	 */
	public function get_score( int $show_id ): float {
		$external = get_post_meta( $show_id, 'lezshows_3rd_scores', true );
		return ( isset( $external['tvmaze']['score'] ) ) ? round( (int) $external['tvmaze']['score'] ) : '0.00';
	}

	/**
	 * Update TVMaze URL
	 *
	 * @param  int    $show_id
	 * @return string
	 */
	public function get_url( int $show_id ): string {
		$external = get_post_meta( $show_id, 'lezshows_3rd_scores', true );

		return ( isset( $external['tvmaze']['url'] ) ) ? $external['tvmaze']['url'] : self::TVMAZE_BASE_URL;
	}

	/**
	 * Update TVMaze Scores
	 *
	 * @param  int   $show_id
	 * @return array
	 */
	public function update_scores( int $show_id ): array {
		$imdb_id   = get_post_meta( $show_id, 'lezshows_imdb', true );
		$tvmaze_id = get_post_meta( $show_id, 'lezshows_tvmaze_id', true );
		$recheck   = false;

		$scores = array(
			'score' => 'TBD',
			'url'   => self::TVMAZE_BASE_URL,
		);

		// Only call their service once a day.
		$transient = lwtv_plugin()->get_transient( 'lwtv_3rd_scores_tvmaze_' . $show_id );
		if ( false === $transient ) {
			$recheck = true;
		} else {
			$scores['score'] = $transient;
			$recheck         = ( 'TBD' === $scores['score'] ) ? true : false;
		}

		// If Recheck remains false, return early.
		if ( ! $recheck ) {
			return $scores;
		}

		// Build the URL based on the TVMaze or IMDB URL
		if ( $tvmaze_id ) {
			$response_url = self::TVMAZE_API_URL . '/shows/' . rawurlencode( $tvmaze_id );
		} elseif ( $imdb_id ) {
			$response_url = self::TVMAZE_API_URL . '/lookup/shows?imdb=' . rawurlencode( $imdb_id );
		} else {
			return $scores;
		}

		try {
			$response = wp_remote_get( $response_url );
			// Check the response:
			if ( is_array( $response ) && ! is_wp_error( $response ) ) {
				$body = json_decode( $response['body'], true );

				// TV Maze returns a null body sometimes.
				if ( ! is_null( $body ) ) {
					$scores['url']   = $this->build_url( $body['url'] ?? '', $tvmaze_id ?? '' );
					$scores['score'] = ( isset( $body['rating']['average'] ) && ! empty( $body['rating']['average'] ) ) ? round( $body['rating']['average'] * 10 ) : 'TBD';
				}
			}

			// Set transient and don't re-check until tomorrow.
			lwtv_plugin()->set_transient( 'lwtv_3rd_scores_tvmaze_' . $show_id, $scores['score'], 24 * HOUR_IN_SECONDS );
		} catch ( \Exception $e ) {
			lwtv_plugin()->error_log( 'tvmaze', 'Error getting TV Maze data: ' . $e->getMessage() );
		}

		return $scores;
	}

	/**
	 * Build the Show URL by relying on TVMaze ID first and then the returned URL.
	 *
	 * @param  string $maybe_url
	 * @param  string $tvmaze_id
	 * @return string
	 */
	private function build_url( string $maybe_url, string $tvmaze_id ): string {
		// Bail early if nothing.
		if ( empty( $tvmaze_id ) && empty( $maybe_url ) ) {
			return self::TVMAZE_BASE_URL;
		}

		if ( ! empty( $tvmaze_id ) ) {
			return self::TVMAZE_BASE_URL . '/shows/' . $tvmaze_id;
		}

		$maybe_host = $maybe_url ? strtolower( (string) wp_parse_url( $maybe_url, PHP_URL_HOST ) ) : '';
		// Exact host or a real subdomain — NOT "eviltvmaze.com".
		if ( 'tvmaze.com' === $maybe_host || str_ends_with( $maybe_host, '.tvmaze.com' ) ) {
			return $maybe_url;
		}

		return self::TVMAZE_BASE_URL;
	}
}
