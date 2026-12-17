<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The template for displaying the character stats page - Optimized Version
 *
 * @package LezWatch.TV
 */

use LWTV\Statistics\Build\Taxonomy_Optimized as Build_Taxonomy_Optimized;
use LWTV\Statistics\Build\On_Air_Optimized as Build_On_Air_Optimized;
use LWTV\CPTs\Characters as CPT_Characters;

$baseurl = '/statistics/characters/';

$valid_views     = array( 'cliches', 'most-cliches', 'gender', 'sexuality', 'roles', 'queer-irl', 'on-air' );
$sent_view       = get_query_var( 'view', 'overview' );
$view            = ( ! in_array( $sent_view, $valid_views, true ) ) ? 'overview' : $sent_view;
$character_count = lwtv_plugin()->generate_total_counts( 'characters' );

// OPTIMIZED: Only the overview view consumes these aggregated datasets; the
// subpages build their own data, so skip this work (and its queries) for them.
if ( 'overview' === $view ) {
	$optimized_taxonomy       = new Build_Taxonomy_Optimized();
	$optimized_onair          = new Build_On_Air_Optimized();
	$character_gender_data    = $optimized_taxonomy->make_comprehensive( CPT_Characters::SLUG, 'lez_gender', false );
	$character_sexuality_data = $optimized_taxonomy->make_comprehensive( CPT_Characters::SLUG, 'lez_sexuality', false );
	$character_cliches_data   = $optimized_taxonomy->make_comprehensive( CPT_Characters::SLUG, 'lez_cliches', false );
	$character_onair_data     = $optimized_onair->generate( 'characters' );

	// Sort by count descending for top 10
	uasort(
		$character_gender_data,
		function ( $a, $b ) {
			return $b['count'] <=> $a['count'];
		}
	);
	uasort(
		$character_sexuality_data,
		function ( $a, $b ) {
			return $b['count'] <=> $a['count'];
		}
	);
	uasort(
		$character_cliches_data,
		function ( $a, $b ) {
			return $b['count'] <=> $a['count'];
		}
	);

	$top_genders     = array_slice( $character_gender_data, 0, 10, true );
	$top_sexualities = array_slice( $character_sexuality_data, 0, 10, true );
	$top_cliches     = array_slice( $character_cliches_data, 0, 10, true );

	// Get total counts efficiently
	$count_genders     = count( $character_gender_data );
	$count_sexualities = count( $character_sexuality_data );
	$count_cliches     = count( $character_cliches_data );

	// Redesign overview extras.
	$char_growth = lwtv_plugin()->generate_growth_series( 'characters' );
	$char_dead   = isset( $character_cliches_data['dead'] ) ? (int) $character_cliches_data['dead']['count'] : 0;

	$char_queer_raw  = lwtv_plugin()->generate_characters_statistics( 'array', 'queer-irl' );
	$char_queer_data = ( is_array( $char_queer_raw ) && ! empty( $char_queer_raw ) ) ? (array) reset( $char_queer_raw ) : array();
	$char_queer_yes  = isset( $char_queer_data['queer'] ) ? (int) $char_queer_data['queer']['count'] : 0;
	$char_queer_no   = isset( $char_queer_data['not_queer'] ) ? (int) $char_queer_data['not_queer']['count'] : 0;
}
?>
<div class="lwtv-stats-overview">
	<?php
	// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
	include plugin_dir_path( __FILE__ ) . 'characters/subnav.php';
	?>
<?php
switch ( $view ) {
	case 'overview':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/overview.php';
		break;
	case 'sexuality':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/sexuality.php';
		break;
	case 'gender':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/gender.php';
		break;
	case 'cliches':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/cliches.php';
		break;
	case 'most-cliches':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/most-cliches.php';
		break;
	case 'roles':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/roles.php';
		break;
	case 'queer-irl':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/queer-irl.php';
		break;
	case 'on-air':
		// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
		include plugin_dir_path( __FILE__ ) . 'characters/on-air.php';
		break;
}

// Performance monitoring
if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
	echo '<!-- OPTIMIZED: ' . esc_html( get_num_queries() ) . ' queries for view "' . esc_html( $view ) . '" -->';
}
?>
</div><!-- .lwtv-stats-overview -->
<?php
