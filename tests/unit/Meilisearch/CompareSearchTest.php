<?php
/**
 * Unit tests for Search Compare's shared search helpers.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Compare_Search;

class CompareSearchTest extends TestCase {

	public function test_columns_without_searchwp(): void {
		$this->assertSame( array( 'meilisearch', 'wordpress' ), Compare_Search::columns( false ) );
	}

	public function test_columns_with_searchwp(): void {
		$this->assertSame( array( 'meilisearch', 'wordpress', 'searchwp' ), Compare_Search::columns( true ) );
	}

	public function test_query_args_search_published_ids_of_the_post_types(): void {
		$this->assertSame(
			array(
				's'                   => 'kara danvers',
				'post_type'           => array( 'post', 'page' ),
				'post_status'         => 'publish',
				'posts_per_page'      => 20,
				'paged'               => 1,
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			),
			Compare_Search::query_args( array( 'post', 'page' ), '  kara danvers ' )
		);
	}

	public function test_query_args_take_a_limit(): void {
		$args = Compare_Search::query_args( array( 'post_type_actors' ), 'mel', 5 );

		$this->assertSame( 5, $args['posts_per_page'] );
		$this->assertSame( array( 'post_type_actors' ), $args['post_type'] );
	}

	public function test_query_args_clamp_the_limit_to_at_least_one(): void {
		$this->assertSame( 1, Compare_Search::query_args( array( 'post' ), 'x', 0 )['posts_per_page'] );
	}

	public function test_query_args_drop_duplicate_and_empty_post_types(): void {
		$this->assertSame(
			array( 'post', 'page' ),
			Compare_Search::query_args( array( 'post', '', 'page', 'post' ), 'x' )['post_type']
		);
	}

	public function test_query_args_with_no_post_types_are_empty(): void {
		$this->assertSame( array(), Compare_Search::query_args( array(), 'x' ) );
	}

	public function test_query_args_with_a_blank_term_are_empty(): void {
		$this->assertSame( array(), Compare_Search::query_args( array( 'post' ), '   ' ) );
	}

	public function test_cut_drops_an_actors_other_names(): void {
		$cut = Compare_Search::cut(
			'actors',
			array(
				array(
					'id'          => 7,
					'name'        => 'A',
					'other_names' => array( 'B' ),
					'url'         => 'https://example.com/actor/a/',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'   => 7,
					'name' => 'A',
					'url'  => 'https://example.com/actor/a/',
				),
			),
			$cut
		);
	}

	public function test_cut_drops_contents_body(): void {
		$cut = Compare_Search::cut(
			'content',
			array(
				array(
					'id'    => 3,
					'title' => 'T',
					'body'  => 'Full text',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'    => 3,
					'title' => 'T',
				),
			),
			$cut
		);
	}

	public function test_cut_keeps_every_field_of_a_type_that_displays_all(): void {
		$doc = array(
			'id'        => 1,
			'name'      => 'Show',
			'qualifier' => '2004',
		);

		$this->assertSame( array( $doc ), Compare_Search::cut( 'shows', array( $doc ) ) );
	}

	public function test_cut_drops_private_fields_even_when_all_are_displayed(): void {
		$cut = Compare_Search::cut(
			'content',
			array(
				array(
					'id'   => 3,
					'body' => 'x',
				),
			),
			array( 'displayedAttributes' => array( '*' ) )
		);

		$this->assertSame( array( array( 'id' => 3 ) ), $cut );
	}

	public function test_cut_reindexes_the_list(): void {
		$cut = Compare_Search::cut(
			'shows',
			array(
				4 => array( 'id' => 1 ),
				9 => array( 'id' => 2 ),
			)
		);

		$this->assertSame( array( 0, 1 ), array_keys( $cut ) );
	}

	public function test_cut_of_an_unknown_type_returns_nothing(): void {
		$this->assertSame( array(), Compare_Search::cut( 'nope', array( array( 'id' => 1 ) ) ) );
	}
}
