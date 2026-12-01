<?php
/**
 * Unit tests for the versioned Meilisearch index settings.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Settings;

class IndexSettingsTest extends TestCase {

	public function test_displayed_cuts_to_displayed_attributes(): void {
		$settings = array( 'displayedAttributes' => array( 'id', 'name' ) );
		$docs     = array(
			array(
				'id'          => 1,
				'name'        => 'A',
				'other_names' => array( 'B' ),
			),
		);

		$this->assertSame(
			array(
				array(
					'id'   => 1,
					'name' => 'A',
				),
			),
			Index_Settings::displayed( $settings, $docs )
		);
	}

	public function test_displayed_passes_through_without_a_list(): void {
		$docs = array(
			array(
				'id'   => 1,
				'name' => 'A',
			),
		);

		$this->assertSame( $docs, Index_Settings::displayed( array(), $docs ) );
		$this->assertSame( $docs, Index_Settings::displayed( array( 'displayedAttributes' => array( '*' ) ), $docs ) );
	}

	public function test_displayed_actors_file_hides_other_names(): void {
		$settings = Index_Defaults::for( 'actors' );
		$docs     = Index_Settings::displayed(
			$settings,
			array(
				array(
					'id'          => 1,
					'name'        => 'A',
					'other_names' => array( 'B' ),
					'bio'         => '',
				),
			)
		);

		$this->assertArrayNotHasKey( 'other_names', $docs[0] );
	}

	public function test_displayed_content_hides_body(): void {
		$docs = Index_Settings::displayed(
			Index_Defaults::for( 'content' ),
			array(
				array(
					'id'    => 1,
					'title' => 'A',
					'body'  => 'Long text',
				),
			)
		);

		$this->assertArrayNotHasKey( 'body', $docs[0] );
	}
}
