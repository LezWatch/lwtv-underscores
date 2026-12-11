<?php
/**
 * Unit tests for the worklist's Google search.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Google;

class SearchLogGoogleTest extends TestCase {

	public function test_each_scope_adds_its_own_words(): void {
		$this->assertSame( '"Dustfall" tv show', Search_Log_Google::query( 'Dustfall', array( 'shows' ) ) );
		$this->assertSame( '"Dustfall" character', Search_Log_Google::query( 'Dustfall', array( 'characters' ) ) );
		$this->assertSame( '"Dustfall" actor', Search_Log_Google::query( 'Dustfall', array( 'actors' ) ) );
		$this->assertSame( '"Dustfall"', Search_Log_Google::query( 'Dustfall', array( 'all' ) ) );
		$this->assertSame( '"Dustfall"', Search_Log_Google::query( 'Dustfall', array( 'content' ) ) );
		$this->assertSame( '"Dustfall"', Search_Log_Google::query( 'Dustfall', array() ) );
	}

	public function test_a_specific_scope_wins_over_all_and_content(): void {
		$this->assertSame( '"Dustfall" tv show', Search_Log_Google::query( 'Dustfall', array( 'all', 'content', 'shows' ) ) );
	}

	public function test_the_most_searched_specific_scope_wins(): void {
		// Scopes arrive most searched first.
		$this->assertSame( '"Dustfall" character', Search_Log_Google::query( 'Dustfall', array( 'all', 'characters', 'shows' ) ) );
	}

	public function test_unknown_scopes_are_ignored(): void {
		$this->assertSame( '"Dustfall"', Search_Log_Google::query( 'Dustfall', array( 'nope' ) ) );
	}

	public function test_the_phrase_cannot_be_broken_by_quotes_or_spacing(): void {
		$this->assertSame( '"Say hi"', Search_Log_Google::query( '  Say  "hi" ', array() ) );
		$this->assertSame( '"Say hi" actor', Search_Log_Google::query( "Say\u{201C}hi\u{201D}", array( 'actors' ) ) );
	}

	public function test_url_encodes_the_query(): void {
		$this->assertSame(
			'https://www.google.com/search?q=%22The%20Hunting%20Wives%22%20tv%20show',
			Search_Log_Google::url( 'The Hunting Wives', array( 'shows' ) )
		);
		$this->assertSame(
			'https://www.google.com/search?q=%22%D0%A2%D0%B5%D0%BB%D0%BE%20%26%20co%3F%23%22',
			Search_Log_Google::url( 'Тело & co?#', array( 'all' ) )
		);
	}
}
