<?php
/**
 * Unit tests for the Streaming Services report rows.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\App_Availability;
use LWTV\Rest_API\Build\App_Envelope;
use LWTV\Rest_API\Build\Service_Report;

class ServiceReportTest extends TestCase {

	private function provider( int $id, string $name ): array {
		return array(
			'id'   => $id,
			'name' => $name,
			'logo' => '/' . $id . '.jpg',
		);
	}

	private function region( array $types ): array {
		return array_merge(
			array(
				'link'     => 'https://example.test/',
				'flatrate' => array(),
				'free'     => array(),
				'ads'      => array(),
				'rent'     => array(),
				'buy'      => array(),
			),
			$types
		);
	}

	/**
	 * The availability payload as the page sees it: built, wrapped, encoded and decoded.
	 */
	private function payload( array $stored, array $overrides = array() ): array {
		$body = App_Envelope::wrap( App_Availability::build( $stored, $overrides, array() ), 0 );

		return json_decode( json_encode( $body ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}

	private function row( array $report, string $slug ): array {
		foreach ( $report['rows'] as $row ) {
			if ( $slug === $row['slug'] ) {
				return $row;
			}
		}

		$this->fail( 'No row for ' . $slug );
	}

	public function test_rows_carry_providers_reasons_and_counts(): void {
		$netflix = array(
			$this->provider( 8, 'Netflix' ),
			$this->provider( 1796, 'Netflix Standard with Ads' ),
		);
		$report  = Service_Report::build(
			$this->payload(
				array(
					1 => array( 'US' => $this->region( array( 'flatrate' => $netflix ) ) ),
					2 => array(
						'US' => $this->region( array( 'flatrate' => $netflix ) ),
						'GB' => $this->region( array( 'flatrate' => $netflix ) ),
					),
				)
			),
			array(),
			array()
		);

		$row = $this->row( $report, 'netflix' );
		$this->assertSame( 'Netflix', $row['name'] );
		$this->assertSame( 2, $row['shows'] );
		$this->assertSame( 2, $row['regions'] );
		$this->assertNull( $row['term_id'] );
		$this->assertSame( array( 'no_term' ), $row['flags'] );
		$this->assertSame(
			array(
				array(
					'id'       => 8,
					'name'     => 'Netflix',
					'reason'   => 'automatic',
					'reseller' => false,
					'stale'    => false,
				),
				array(
					'id'       => 1796,
					'name'     => 'Netflix Standard with Ads',
					'reason'   => 'ad_tier',
					'reseller' => false,
					'stale'    => false,
				),
			),
			$row['providers']
		);
	}

	public function test_override_row_has_term_and_no_no_term_flag(): void {
		$overrides = array(
			15 => array(
				'slug' => 'hulu',
				'name' => 'Hulu',
			),
		);
		$report    = Service_Report::build(
			$this->payload( array( 1 => array( 'US' => $this->region( array( 'flatrate' => array( $this->provider( 15, 'Hulu' ) ) ) ) ) ), $overrides ),
			$overrides,
			array( 'hulu' => 42 )
		);

		$row = $this->row( $report, 'hulu' );
		$this->assertSame( 42, $row['term_id'] );
		$this->assertSame( array(), $row['flags'] );
		$this->assertSame( 'override', $row['providers'][0]['reason'] );
		$this->assertFalse( $row['providers'][0]['stale'] );
		$this->assertSame( 0, $report['totals']['stale'] );
	}

	public function test_reseller_marked(): void {
		$report = Service_Report::build(
			$this->payload(
				array(
					1 => array(
						'US' => $this->region(
							array(
								'flatrate' => array(
									$this->provider( 526, 'AMC+' ),
									$this->provider( 528, 'AMC+ Amazon Channel' ),
								),
							)
						),
					),
				)
			),
			array(),
			array()
		);

		$row = $this->row( $report, 'amc-plus' );
		$this->assertSame( array( 526, 528 ), array_column( $row['providers'], 'id' ) );
		$this->assertSame( array( false, true ), array_column( $row['providers'], 'reseller' ) );
	}

	public function test_symbol_only_name_flags_fallback(): void {
		$report = Service_Report::build(
			$this->payload( array( 1 => array( 'JP' => $this->region( array( 'flatrate' => array( $this->provider( 2311, '★' ) ) ) ) ) ) ),
			array(),
			array()
		);

		$this->assertSame( array( 'fallback', 'no_term' ), $this->row( $report, 'service-2311' )['flags'] );
	}

	public function test_term_fallback_flag(): void {
		$overrides = array(
			7 => array(
				'slug' => 'service-term-55',
				'name' => '★',
			),
		);
		$report    = Service_Report::build(
			$this->payload( array( 1 => array( 'US' => $this->region( array( 'flatrate' => array( $this->provider( 7, 'Star' ) ) ) ) ) ), $overrides ),
			$overrides,
			array( 'service-term-55' => 55 )
		);

		$this->assertSame( array( 'term_fallback' ), $this->row( $report, 'service-term-55' )['flags'] );
	}

	public function test_collision_flag(): void {
		$report = Service_Report::build(
			$this->payload(
				array(
					1 => array( 'FR' => $this->region( array( 'flatrate' => array( $this->provider( 3, 'Café' ) ) ) ) ),
					2 => array( 'FR' => $this->region( array( 'flatrate' => array( $this->provider( 9, 'Cafe' ) ) ) ) ),
				)
			),
			array(),
			array()
		);

		$this->assertSame( array( 'no_term' ), $this->row( $report, 'cafe' )['flags'] );
		$this->assertSame( array( 'collision', 'no_term' ), $this->row( $report, 'cafe-9' )['flags'] );
	}

	public function test_all_digit_name_is_not_a_fallback(): void {
		$report = Service_Report::build(
			$this->payload( array( 1 => array( 'AU' => $this->region( array( 'free' => array( $this->provider( 77, '10' ) ) ) ) ) ) ),
			array(),
			array()
		);

		$this->assertSame( array( 'no_term' ), $this->row( $report, 'service-10' )['flags'] );
	}

	public function test_rent_only_service_listed_last_with_zero_counts(): void {
		$report = Service_Report::build(
			$this->payload(
				array(
					1 => array(
						'US' => $this->region(
							array(
								'flatrate' => array( $this->provider( 8, 'Netflix' ) ),
								'rent'     => array( $this->provider( 2, 'Apple TV' ) ),
							)
						),
					),
				)
			),
			array(),
			array()
		);

		$this->assertSame( array( 'netflix', 'apple-tv' ), array_column( $report['rows'], 'slug' ) );
		$apple = $this->row( $report, 'apple-tv' );
		$this->assertSame( 0, $apple['shows'] );
		$this->assertSame( 0, $apple['regions'] );
	}

	public function test_null_service_provider_counted_as_unassigned(): void {
		$payload = $this->payload(
			array(
				1 => array(
					'US' => $this->region(
						array(
							'flatrate' => array(
								$this->provider( 8, 'Netflix' ),
								$this->provider( 15, 'Hulu' ),
							),
						),
					),
				),
			)
		);

		$payload['providers']['8']['service'] = null;

		$notices = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $errno, $errstr ) use ( &$notices ) {
				$notices[] = $errstr;
				return true;
			}
		);
		$report = Service_Report::build( $payload, array(), array() );
		restore_error_handler();

		$this->assertSame( array(), $notices );
		$this->assertSame( 1, $report['totals']['unassigned'] );
		foreach ( $report['rows'] as $row ) {
			$this->assertNotContains( 8, array_column( $row['providers'], 'id' ) );
		}
	}

	public function test_empty_payload(): void {
		$report = Service_Report::build( $this->payload( array() ), array(), array() );

		$this->assertSame( '1970-01-01T00:00:00Z', $report['generated_at'] );
		$this->assertSame(
			array(
				'services'   => 0,
				'providers'  => 0,
				'regions'    => 0,
				'unassigned' => 0,
				'stale'      => 0,
			),
			$report['totals']
		);
		$this->assertSame( array(), $report['rows'] );
	}

	public function test_sort_ties_break_on_name_then_slug(): void {
		$report = Service_Report::build(
			$this->payload(
				array(
					1 => array(
						'US' => $this->region(
							array(
								'flatrate' => array(
									$this->provider( 1, 'Zee5' ),
									$this->provider( 2, 'acorn TV' ),
									$this->provider( 3, 'BritBox' ),
								),
							)
						),
					),
				)
			),
			array(),
			array()
		);

		$this->assertSame( array( 'acorn-tv', 'britbox', 'zee5' ), array_column( $report['rows'], 'slug' ) );
	}

	public function test_totals(): void {
		$report = Service_Report::build(
			$this->payload(
				array(
					1 => array(
						'US' => $this->region( array( 'flatrate' => array( $this->provider( 8, 'Netflix' ), $this->provider( 1796, 'Netflix Standard with Ads' ) ) ) ),
						'CA' => $this->region( array( 'ads' => array( $this->provider( 15, 'Hulu' ) ) ) ),
					),
				)
			),
			array(),
			array()
		);

		$this->assertSame(
			array(
				'services'   => 2,
				'providers'  => 3,
				'regions'    => 2,
				'unassigned' => 0,
				'stale'      => 0,
			),
			$report['totals']
		);
	}

	public function test_override_added_after_cache_is_marked_stale(): void {
		$report = Service_Report::build(
			$this->payload( array( 1 => array( 'US' => $this->region( array( 'flatrate' => array( $this->provider( 15, 'Hulu' ) ) ) ) ) ) ),
			array(
				15 => array(
					'slug' => 'hulu-tv',
					'name' => 'Hulu TV',
				),
			),
			array( 'hulu-tv' => 42 )
		);

		$row = $this->row( $report, 'hulu' );
		$this->assertSame( 'override', $row['providers'][0]['reason'] );
		$this->assertTrue( $row['providers'][0]['stale'] );
		$this->assertNull( $row['term_id'] );
		$this->assertSame( array( 'no_term' ), $row['flags'] );
		$this->assertSame( 1, $report['totals']['stale'] );
	}

	public function test_override_removed_after_cache_is_marked_stale(): void {
		$cached = array(
			15 => array(
				'slug' => 'hulu-tv',
				'name' => 'Hulu TV',
			),
		);
		$report = Service_Report::build(
			$this->payload( array( 1 => array( 'US' => $this->region( array( 'flatrate' => array( $this->provider( 15, 'Hulu' ) ) ) ) ) ), $cached ),
			array(),
			array()
		);

		$row = $this->row( $report, 'hulu-tv' );
		$this->assertSame( 'automatic', $row['providers'][0]['reason'] );
		$this->assertTrue( $row['providers'][0]['stale'] );
		$this->assertSame( 1, $report['totals']['stale'] );
	}

	public function test_term_link_needs_an_override_the_app_has(): void {
		$report = Service_Report::build(
			$this->payload( array( 1 => array( 'US' => $this->region( array( 'flatrate' => array( $this->provider( 8, 'Netflix' ) ) ) ) ) ) ),
			array(),
			array( 'netflix' => 42 )
		);

		$this->assertNull( $this->row( $report, 'netflix' )['term_id'] );
	}
}
