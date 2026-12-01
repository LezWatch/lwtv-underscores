<?php
/**
 * Unit tests for search-log entry validation and the same-site check.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Entry;

class SearchLogEntryTest extends TestCase {

	private function body( array $override = array() ): array {
		return array_merge(
			array(
				'q'        => 'Kara Danvers',
				'scope'    => 'shows',
				'hits'     => 3,
				'ms'       => 120,
				'fallback' => false,
				'token'    => str_repeat( 'a', 32 ),
			),
			$override
		);
	}

	public function test_valid_entry_is_cleaned(): void {
		$this->assertSame(
			array(
				'term'     => 'Kara Danvers',
				'scope'    => 'shows',
				'hits'     => 3,
				'ms'       => 120,
				'fallback' => false,
				'token'    => str_repeat( 'a', 32 ),
			),
			Search_Log_Entry::validate( $this->body( array( 'q' => "  Kara \t Danvers " ) ) )
		);
	}

	public static function rejects(): array {
		$missing_token = array(
			'q'        => 'x',
			'scope'    => 'all',
			'hits'     => 1,
			'ms'       => 1,
			'fallback' => false,
		);
		return array(
			'non-array'       => array( 'nope', null ),
			'empty q'         => array( null, array( 'q' => '' ) ),
			'space q'         => array( null, array( 'q' => "  \t " ) ),
			'long q'          => array( null, array( 'q' => str_repeat( 'a', 192 ) ) ),
			'bad scope'       => array( null, array( 'scope' => 'posts' ) ),
			'negative hits'   => array( null, array( 'hits' => -1 ) ),
			'huge hits'       => array( null, array( 'hits' => 10000001 ) ),
			'string hits'     => array( null, array( 'hits' => '3' ) ),
			'float hits'      => array( null, array( 'hits' => 3.5 ) ),
			'huge ms'         => array( null, array( 'ms' => 60001 ) ),
			'string fallback' => array( null, array( 'fallback' => 'yes' ) ),
			'short token'     => array( null, array( 'token' => 'abc' ) ),
			'upper token'     => array( null, array( 'token' => str_repeat( 'A', 32 ) ) ),
			'newline token'   => array( null, array( 'token' => str_repeat( 'a', 32 ) . "\n" ) ),
			'missing token'   => array( $missing_token, null ),
		);
	}

	#[DataProvider( 'rejects' )]
	public function test_rejects( $raw, ?array $override ): void {
		$body = null !== $raw ? $raw : $this->body( $override );
		$this->assertNull( Search_Log_Entry::validate( $body ) );
	}

	public function test_fallback_accepts_0_and_1(): void {
		$this->assertFalse( Search_Log_Entry::validate( $this->body( array( 'fallback' => 0 ) ) )['fallback'] );
		$this->assertTrue( Search_Log_Entry::validate( $this->body( array( 'fallback' => 1 ) ) )['fallback'] );
	}

	public function test_term_length_counts_characters(): void {
		$this->assertNotNull( Search_Log_Entry::validate( $this->body( array( 'q' => str_repeat( 'é', 191 ) ) ) ) );
		$this->assertNull( Search_Log_Entry::validate( $this->body( array( 'q' => str_repeat( 'é', 192 ) ) ) ) );
	}

	public function test_scopes(): void {
		$this->assertSame( array( 'all', 'shows', 'characters', 'actors', 'content' ), Search_Log_Entry::SCOPES );
	}

	public function test_same_site(): void {
		$host = 'lezwatchtv.com';
		$this->assertTrue( Search_Log_Entry::same_site( 'https://lezwatchtv.com', null, $host ) );
		$this->assertFalse( Search_Log_Entry::same_site( 'https://evil.test', null, $host ) );
		$this->assertTrue( Search_Log_Entry::same_site( null, 'https://lezwatchtv.com/?s=x', $host ) );
		$this->assertFalse( Search_Log_Entry::same_site( null, null, $host ) );
		$this->assertFalse( Search_Log_Entry::same_site( 'null', null, $host ) );
		$this->assertTrue( Search_Log_Entry::same_site( 'https://LezWatchTV.com', null, 'LEZWATCHTV.com' ) );
		$this->assertFalse( Search_Log_Entry::same_site( 'https://lezwatchtv.com.evil.test', null, $host ) );
	}
}
