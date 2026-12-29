<?php
/*
 * WP CLI Commands for LezWatch.TV
 *
 * These commands are 'migration' tools.
 */

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

use LWTV\_Helpers\Bootstrap6_Markup;
use LWTV\CPTs\Shows\Watching\Watch_Hosts as CPT_Watch_Hosts;
use LWTV\Debugger\Actors as Debug_Actors;
use LWTV\Debugger\Characters as Debug_Characters;
use LWTV\Debugger\Dupes as Debug_Dupes;
use LWTV\Debugger\Findings_Store;
use LWTV\Debugger\OnAir as Debug_OnAir;
use LWTV\Debugger\Queers as Debug_Queers;
use LWTV\Debugger\Shows as Debug_Shows;
use LWTV\Debugger\Status;
use LWTV\Debugger\Watch_Host_Collisions as Debug_Watch_Host_Collisions;
use LWTV\Debugger\Watch_URLs as Debug_Watch_URLs;
use LWTV\CPTs\Shows\Scoring\Trope_Categories;
use LWTV\CPTs\Shows\Trope_Category_Store;
use LWTV\Meilisearch\Build\Other_Names;

/**
 * LezWatch.TV commands to migrate content.
 */
class WP_CLI_LWTV_Migrate {

	/**
	 * Debugger status keys belonging to checks that no longer exist.
	 *
	 * - show_url: `find_shows_bad_url()`, replaced by `wp lwtv debug watchurls`,
	 *   which checks the provider terms instead of every show.
	 */
	const RETIRED_STATUS_KEYS = array( 'show_url' );

	/**
	 * @var string
	 */
	public $format;

	/**
	 * @var string
	 */
	public $migrate_type;

	/**
	 * @var string
	 */
	public $migrate_subtype;

	/**
	 * @var bool
	 */
	public $dry_run = false;

	/**
	 * @var bool
	 */
	public $yes = false;

	/**
	 * @var bool
	 */
	public $show_review = false;

	/**
	 * @var string
	 */
	public $clear = '';

	/**
	 * Construct to block facet from munging results.
	 */
	public function __construct() {
		// phpcs:disable
		// Remove <!--fwp-loop--> from output
		add_filter( 'facetwp_is_main_query', function( $is_main_query, $query ) {
			return false;
		}, 10, 2 );
		// phpcs:enable
	}

	/**
	 * Run the migrator.
	 * ## OPTIONS
	 *
	 * <type>
	 * : Type to content to migrate (i.e. 'acf').
	 * options:
	 * - acf
	 * - bootstrap6
	 * - othernames
	 * - tropecategories
	 * ---
	 *
	 *
	 * [<subtype>]
	 * : Optional. Secondary data. ACF uses [airdates|waystowatch|shownames|similarshows|charactor|chardeath|charimages|charimages-to-gallery|charshowgroup|autoposting|watchtermurls|debuglogging|debugstatus|debugfindings].
	 * ---
	 *
	 * [--dry-run]
	 * : bootstrap6, othernames and tropecategories only. Report what would change. Writes nothing.
	 *
	 * [--yes]
	 * : bootstrap6 and othernames only. Skip the confirmation prompt.
	 *
	 * [--show-review]
	 * : othernames only. Also print the full excerpt of every actor left for a
	 * human (review/skip rows). Off by default, because excerpts can hold
	 * dead names and the report is meant to be safe to paste.
	 *
	 * [--clear=<ids>]
	 * : othernames only. Comma-separated actor IDs whose excerpt has been dealt
	 * with by hand: empties it and does nothing else.
	 *
	 * [--format=<format>]
	 * : bootstrap6, othernames and tropecategories only. Report format (table, csv, json, ...).
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # What would the Bootstrap 6 class migration change?
	 *     $ wp lwtv migrate bootstrap6 --dry-run
	 *
	 *     # Run it. See docs/operations/migrations/bootstrap-6.md first.
	 *     $ wp lwtv migrate bootstrap6
	 *
	 *     # Which actor excerpts would move to Other Names? Writes nothing.
	 *     $ wp lwtv migrate othernames --dry-run
	 *
	 *     # Move them. See docs/integrations/meilisearch.md.
	 *     $ wp lwtv migrate othernames
	 *
	 *     # Which tropes would get their pre-8.3.0 category stored? Writes nothing.
	 *     $ wp lwtv migrate tropecategories --dry-run
	 *
	 *     # Store them. Safe to re-run: tropes that already have a category are kept.
	 *     $ wp lwtv migrate tropecategories
	 *
	 *     # Print the excerpts left for a human, then clear two once handled.
	 *     $ wp lwtv migrate othernames --dry-run --show-review
	 *     $ wp lwtv migrate othernames --clear=123,456
	 *
	 * @param string $migrate_type         The type of migrator to run.
	 * @param string|null $migrate_subtype An optional second argument for certain migrations.
	 */
	public function __invoke( array $args, array $assoc_args = array() ) {

		$this->format          = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$this->migrate_type    = $args[0];
		$this->migrate_subtype = ( isset( $args[1] ) ) ? $args[1] : null;
		$this->dry_run         = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$this->yes             = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false );
		$this->show_review     = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'show-review', false );
		$this->clear           = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'clear', '' );

		try {
			$this->run_migrator( $this->migrate_type, $this->migrate_subtype );
		} catch ( Exception $exception ) {
			\WP_CLI::error( $exception->getMessage(), false );
		}
	}

	/**
	 * Run the migrator based on type and subtype.
	 *
	 * @param string $type The type of migrator to run.
	 * @param string|null $subtype An optional second argument for certain migrations.
	 */
	private function run_migrator( $type, $subtype = null ) {
		if ( 'acf' === $type ) {
			if ( is_null( $subtype ) ) {
				\WP_CLI::error( 'ACF migration requires a subtype. Please specify one.' );
			}

			switch ( $subtype ) {
				case 'waystowatch':
					$this->migrate_waystowatch();
					break;
				case 'shownames':
					$this->migrate_shownames();
					break;
				case 'similarshows':
					$this->migrate_similarshows();
					break;
				case 'charactor':
					$this->migrate_charactor();
					break;
				case 'chardeath':
					$this->migrate_chardeath();
					break;
				case 'charimages':
					$this->migrate_charimages();
					break;
				case 'charimages-to-gallery':
					$this->migrate_charimages_to_gallery();
					break;
				case 'charshowgroup':
					$this->migrate_charshowgroup();
					break;
				case 'autoposting':
					$this->migrate_autoposting();
					break;
				case 'watchtermurls':
					$this->migrate_watchtermurls();
					break;
				case 'airdates':
					$this->migrate_airdates();
					break;
				case 'debuglogging':
					$this->migrate_debuglogging();
					break;
				case 'debugstatus':
					$this->migrate_debugstatus();
					break;
				case 'debugfindings':
					$this->migrate_debugfindings();
					break;
				default:
					\WP_CLI::error( 'Unknown ACF migration subtype: ' . $subtype . ' does not exist.' );
			}
		} elseif ( 'bootstrap6' === $type ) {
			$this->migrate_bootstrap6();
		} elseif ( 'othernames' === $type ) {
			if ( '' !== $this->clear ) {
				$this->clear_othernames_excerpts( $this->clear );
			} else {
				$this->migrate_othernames();
			}
		} elseif ( 'tropecategories' === $type ) {
			$this->migrate_tropecategories();
		} else {
			\WP_CLI::error( 'Unknown migration type: ' . $type . ' does not exist.' );
		}
	}

	/**
	 * Migrate Ways to Watch URLs from old flat array to ACF repeater format.
	 * This is a one-time migration to convert existing data to the new ACF structure.
	 *
	 * Complete - 21-08-2026
	 */
	public function migrate_waystowatch() {
		\WP_CLI::success( 'All posts have had their Ways to Watch migrated to ACF.' );
	}

	/**
	 * Migrate Show Names from CMB2 group array to ACF repeater format.
	 *
	 * Old format: array( 0 => array( 'lezshows_alt_show_name' => 'Name', 'type' => 'en' ) )
	 * New format: ACF repeater row meta keys + reference keys.
	 */
	public function migrate_shownames() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_shows',
				'posts_per_page' => -1,
				'meta_key'       => 'lezshows_show_names',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezshows_show_names' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d shows ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			// Already migrated: ACF reference key exists.
			if ( get_post_meta( $post->ID, '_lezshows_show_names', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezshows_show_names', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			$count = 0;
			foreach ( $value as $row ) {
				$alt_name = isset( $row['lezshows_alt_show_name'] ) ? (string) $row['lezshows_alt_show_name'] : '';
				$type     = isset( $row['type'] ) ? (string) $row['type'] : '';

				update_post_meta( $post->ID, "lezshows_show_names_{$count}_lezshows_alt_show_name", $alt_name );
				update_post_meta( $post->ID, "_lezshows_show_names_{$count}_lezshows_alt_show_name", 'field_lwtv_lezshows_alt_show_name' );
				update_post_meta( $post->ID, "lezshows_show_names_{$count}_type", $type );
				update_post_meta( $post->ID, "_lezshows_show_names_{$count}_type", 'field_lwtv_lezshows_show_name_type' );
				++$count;
			}

			update_post_meta( $post->ID, 'lezshows_show_names', $count );
			update_post_meta( $post->ID, '_lezshows_show_names', 'field_lwtv_lezshows_show_names' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate Similar Shows from CMB2 serialized string IDs to ACF relationship format.
	 *
	 * Old format: serialized array of string post IDs — same shape ACF uses, but missing
	 * the _lezshows_similar_shows reference key and IDs need to be integers.
	 */
	public function migrate_similarshows() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_shows',
				'posts_per_page' => -1,
				'meta_key'       => 'lezshows_similar_shows',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezshows_similar_shows' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d shows ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			// Already migrated: ACF reference key exists.
			if ( get_post_meta( $post->ID, '_lezshows_similar_shows', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezshows_similar_shows', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			// ACF relationship field stores integer IDs; CMB2 stored string IDs.
			$ids = array_values( array_filter( array_map( 'absint', $value ) ) );

			if ( empty( $ids ) ) {
				$progress_bar->tick();
				continue;
			}

			update_post_meta( $post->ID, 'lezshows_similar_shows', $ids );
			update_post_meta( $post->ID, '_lezshows_similar_shows', 'field_lwtv_lezshows_similar_shows' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}
	/**
	 * Migrate lezchars_actor from CMB2 flat array of string IDs to ACF relationship format.
	 *
	 * Same pattern as lezshows_similar_shows: convert string IDs to integers, add reference key.
	 */
	public function migrate_charactor() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_characters',
				'posts_per_page' => -1,
				'meta_key'       => 'lezchars_actor',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezchars_actor' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d characters ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_lezchars_actor', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezchars_actor', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			$ids = array_values( array_filter( array_map( 'absint', $value ) ) );

			if ( empty( $ids ) ) {
				$progress_bar->tick();
				continue;
			}

			update_post_meta( $post->ID, 'lezchars_actor', $ids );
			update_post_meta( $post->ID, '_lezchars_actor', 'field_lwtv_lezchars_actor' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate lezchars_death_year from CMB2 flat date array to ACF repeater format.
	 *
	 * Old format: array( '2014-10-08', '2016-05-19', ... )
	 * New format: ACF repeater rows with a 'date' sub-field per entry.
	 */
	public function migrate_chardeath() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_characters',
				'posts_per_page' => -1,
				'meta_key'       => 'lezchars_death_year',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezchars_death_year' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d characters ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_lezchars_death_year', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezchars_death_year', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			$count = 0;
			foreach ( $value as $date ) {
				$date = (string) $date;
				if ( empty( $date ) ) {
					continue;
				}
				update_post_meta( $post->ID, "lezchars_death_year_{$count}_date", $date );
				update_post_meta( $post->ID, "_lezchars_death_year_{$count}_date", 'field_lwtv_lezchars_death_year_date' );
				++$count;
			}

			update_post_meta( $post->ID, 'lezchars_death_year', $count );
			update_post_meta( $post->ID, '_lezchars_death_year', 'field_lwtv_lezchars_death_year' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate lezchars_character_image_group from CMB2 group to ACF repeater format.
	 *
	 * Old format: array( 0 => array( 'alt_image_text' => 'Male', 'alt_image_file_id' => 87693, 'alt_image_file' => 'https://...' ) )
	 * New format: ACF repeater rows; alt_image_file sub-field stores attachment ID (integer).
	 */
	public function migrate_charimages() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_characters',
				'posts_per_page' => -1,
				'meta_key'       => 'lezchars_character_image_group',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezchars_character_image_group' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d characters ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_lezchars_character_image_group', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezchars_character_image_group', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			$count = 0;
			foreach ( $value as $row ) {
				$text      = isset( $row['alt_image_text'] ) ? (string) $row['alt_image_text'] : '';
				$attach_id = isset( $row['alt_image_file_id'] ) ? absint( $row['alt_image_file_id'] ) : 0;

				if ( empty( $attach_id ) ) {
					continue;
				}

				update_post_meta( $post->ID, "lezchars_character_image_group_{$count}_alt_image_text", $text );
				update_post_meta( $post->ID, "_lezchars_character_image_group_{$count}_alt_image_text", 'field_lwtv_lezchars_alt_image_text' );
				update_post_meta( $post->ID, "lezchars_character_image_group_{$count}_alt_image_file", $attach_id );
				update_post_meta( $post->ID, "_lezchars_character_image_group_{$count}_alt_image_file", 'field_lwtv_lezchars_alt_image_file' );
				++$count;
			}

			update_post_meta( $post->ID, 'lezchars_character_image_group', $count );
			update_post_meta( $post->ID, '_lezchars_character_image_group', 'field_lwtv_lezchars_character_image_group' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate lezchars_character_image_group from ACF repeater format to ACF Gallery field.
	 * Run after charimages. See docs/operations/migrations/cmb2-to-acf.md#post-meta-mappings.
	 */
	public function migrate_charimages_to_gallery() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_characters',
				'posts_per_page' => -1,
				'meta_key'       => 'lezchars_character_image_group',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezchars_character_image_group' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d characters ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			$raw = get_post_meta( $post->ID, 'lezchars_character_image_group', true );

			// Already migrated: Gallery stores a serialized array; repeater stores an integer count.
			if ( ! is_numeric( $raw ) ) {
				$progress_bar->tick();
				continue;
			}

			$count = (int) $raw;
			if ( $count <= 0 ) {
				$progress_bar->tick();
				continue;
			}

			$ids = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$attach_id = absint( get_post_meta( $post->ID, "lezchars_character_image_group_{$i}_alt_image_file", true ) );
				if ( empty( $attach_id ) ) {
					continue;
				}

				$label = (string) get_post_meta( $post->ID, "lezchars_character_image_group_{$i}_alt_image_text", true );
				if ( ! empty( $label ) ) {
					$current_title = get_the_title( $attach_id );
					// Only overwrite if the attachment title looks like a raw filename (no spaces).
					if ( ! str_contains( $current_title, ' ' ) ) {
						wp_update_post(
							array(
								'ID'         => $attach_id,
								'post_title' => $label,
							)
						);
					}
				}

				$ids[] = $attach_id;

				delete_post_meta( $post->ID, "lezchars_character_image_group_{$i}_alt_image_text" );
				delete_post_meta( $post->ID, "_lezchars_character_image_group_{$i}_alt_image_text" );
				delete_post_meta( $post->ID, "lezchars_character_image_group_{$i}_alt_image_file" );
				delete_post_meta( $post->ID, "_lezchars_character_image_group_{$i}_alt_image_file" );
			}

			if ( empty( $ids ) ) {
				$progress_bar->tick();
				continue;
			}

			update_post_meta( $post->ID, 'lezchars_character_image_group', $ids );
			update_post_meta( $post->ID, '_lezchars_character_image_group', 'field_lwtv_lezchars_character_image_group' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate lezchars_show_group from CMB2 repeatable group to ACF repeater format.
	 *
	 * Old format: array( 0 => array( 'show' => array(0 => '1607') OR '1607', 'type' => 'regular', 'appears' => array('2022', ...) ) )
	 * New format: ACF repeater rows with show (post ID int), type (string), appears (array) sub-fields.
	 *
	 * NOTE: After running this, LIKE meta queries against lezchars_show_group will stop
	 * working.
	 */
	public function migrate_charshowgroup() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_characters',
				'posts_per_page' => -1,
				'meta_key'       => 'lezchars_show_group',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezchars_show_group' meta key." );
			return;
		}

		$post_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d characters ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_lezchars_show_group', true ) ) {
				$progress_bar->tick();
				continue;
			}

			$value = get_post_meta( $post->ID, 'lezchars_show_group', true );

			if ( ! is_array( $value ) ) {
				$progress_bar->tick();
				continue;
			}

			$count = 0;
			foreach ( $value as $row ) {
				if ( ! isset( $row['show'] ) ) {
					continue;
				}

				// CMB2 stored show as array(0 => 'ID') in most records, plain string in older ones.
				$show_id = is_array( $row['show'] ) ? ( $row['show'][0] ?? 0 ) : $row['show'];
				$show_id = absint( $show_id );

				if ( empty( $show_id ) ) {
					continue;
				}

				$type    = isset( $row['type'] ) ? (string) $row['type'] : '';
				$appears = isset( $row['appears'] ) && is_array( $row['appears'] ) ? $row['appears'] : array();

				update_post_meta( $post->ID, "lezchars_show_group_{$count}_show", $show_id );
				update_post_meta( $post->ID, "_lezchars_show_group_{$count}_show", 'field_lwtv_lezchars_show_group_show' );
				update_post_meta( $post->ID, "lezchars_show_group_{$count}_type", $type );
				update_post_meta( $post->ID, "_lezchars_show_group_{$count}_type", 'field_lwtv_lezchars_show_group_type' );
				update_post_meta( $post->ID, "lezchars_show_group_{$count}_appears", $appears );
				update_post_meta( $post->ID, "_lezchars_show_group_{$count}_appears", 'field_lwtv_lezchars_show_group_appears' );
				++$count;
			}

			update_post_meta( $post->ID, 'lezchars_show_group', $count );
			update_post_meta( $post->ID, '_lezchars_show_group', 'field_lwtv_lezchars_show_group' );

			$progress_bar->tick();
			++$post_count;
		}

		$progress_bar->finish();

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate Auto-Posting (Postiz) settings from CMB2 options page to ACF options page.
	 * Run AFTER syncing group_lwtv_auto_posting.json in ACF → Sync.
	 * See docs/operations/migrations/cmb2-to-acf.md#term-and-option-mappings.
	 */
	public function migrate_autoposting() {
		$old_options = get_option( 'lwtv_auto_posting_options', array() );

		if ( empty( $old_options ) ) {
			\WP_CLI::log( 'No auto-posting options found in lwtv_auto_posting_options. Nothing to migrate.' );
			return;
		}

		$migrated = 0;

		// Simple scalar fields.
		$simple = array(
			'lwtv_postiz_api_key'   => 'field_lwtv_postiz_api_key',
			'lwtv_postiz_api_url'   => 'field_lwtv_postiz_api_url',
			'lwtv_postiz_post_type' => 'field_lwtv_postiz_post_type',
			'lwtv_postiz_triggers'  => 'field_lwtv_postiz_triggers',
		);

		foreach ( $simple as $key => $field_key ) {
			if ( array_key_exists( $key, $old_options ) ) {
				update_option( $key, $old_options[ $key ] );
				update_option( '_' . $key, $field_key );
				++$migrated;
				\WP_CLI::log( "Migrated: {$key}" );
			}
		}

		// Channels repeater.
		$channels = $old_options['lwtv_postiz_channels'] ?? array();
		if ( ! empty( $channels ) && is_array( $channels ) ) {
			$count = 0;
			foreach ( $channels as $channel ) {
				update_option( "lwtv_postiz_channels_{$count}_name", $channel['name'] ?? '' );
				update_option( "_lwtv_postiz_channels_{$count}_name", 'field_lwtv_postiz_channels_name' );

				update_option( "lwtv_postiz_channels_{$count}_channel_id", $channel['channel_id'] ?? '' );
				update_option( "_lwtv_postiz_channels_{$count}_channel_id", 'field_lwtv_postiz_channels_channel_id' );

				// CMB2 checkbox stores 'on'; ACF true_false stores '1'/'0'.
				$active = ( isset( $channel['active'] ) && 'on' === $channel['active'] ) ? '1' : '0';
				update_option( "lwtv_postiz_channels_{$count}_active", $active );
				update_option( "_lwtv_postiz_channels_{$count}_active", 'field_lwtv_postiz_channels_active' );

				\WP_CLI::log( "Migrated channel {$count}: " . ( $channel['name'] ?? '(unnamed)' ) );
				++$count;
			}
			update_option( 'lwtv_postiz_channels', $count );
			update_option( '_lwtv_postiz_channels', 'field_lwtv_postiz_channels' );
			++$migrated;
		}

		if ( 0 === $migrated ) {
			\WP_CLI::log( 'No fields required migration.' );
		} else {
			\WP_CLI::success( "Migration completed. {$migrated} setting group(s) migrated." );
		}
	}

	/**
	 * Migrate lez_watch_urls term meta from CMB2 format to ACF repeater format.
	 * Run AFTER syncing group_lwtv_term_watch_urls.json in ACF → Sync.
	 * See docs/operations/migrations/cmb2-to-acf.md#term-and-option-mappings.
	 */
	public function migrate_watchtermurls() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'lez_watch_urls',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			\WP_CLI::log( 'No lez_watch_urls terms found.' );
			return;
		}

		$term_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d terms ...', count( $terms ) ), count( $terms ) );

		foreach ( $terms as $term ) {
			$term_id = $term->term_id;

			// Migrate lezwatchurls_all (serialized array → ACF repeater rows).
			if ( ! get_term_meta( $term_id, '_lezwatchurls_all', true ) ) {
				$value = get_term_meta( $term_id, 'lezwatchurls_all', true );

				if ( is_array( $value ) ) {
					$count = 0;
					foreach ( $value as $url ) {
						$url = esc_url_raw( trim( $url ) );
						if ( empty( $url ) ) {
							continue;
						}
						update_term_meta( $term_id, "lezwatchurls_all_{$count}_url", $url );
						update_term_meta( $term_id, "_lezwatchurls_all_{$count}_url", 'field_lwtv_lezwatchurls_all_url' );
						++$count;
					}
					update_term_meta( $term_id, 'lezwatchurls_all', $count );
					update_term_meta( $term_id, '_lezwatchurls_all', 'field_lwtv_lezwatchurls_all' );
					\WP_CLI::log( "Migrated URLs for term {$term_id}: {$term->name} ({$count} rows)" );
					++$term_count;
				}
			}

			// Migrate lezwatchurls_setting_hide_display: CMB2 'on' → ACF '1'.
			$hide = get_term_meta( $term_id, 'lezwatchurls_setting_hide_display', true );
			if ( 'on' === $hide ) {
				update_term_meta( $term_id, 'lezwatchurls_setting_hide_display', '1' );
				update_term_meta( $term_id, '_lezwatchurls_setting_hide_display', 'field_lwtv_lezwatchurls_setting_hide_display' );
				\WP_CLI::log( "Migrated hide_display for term {$term_id}: {$term->name}" );
			}

			$progress_bar->tick();
		}

		$progress_bar->finish();

		if ( 0 === $term_count ) {
			\WP_CLI::log( 'No terms required URL migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $term_count . ' term(s).' );
		}
	}

	/**
	 * Migrate lezshows_airdates start/finish to separate ACF meta keys, so direct
	 * get_post_meta() reads work. Skips keys that already have a value.
	 * See docs/architecture/meta-storage-quirks.md#show-airdates.
	 */
	public function migrate_airdates() {
		$posts = get_posts(
			array(
				'post_type'      => 'post_type_shows',
				'posts_per_page' => -1,
				'meta_key'       => 'lezshows_airdates',
				'meta_compare'   => 'EXISTS',
			)
		);

		if ( empty( $posts ) ) {
			\WP_CLI::log( "No posts found with 'lezshows_airdates' meta key." );
			return;
		}

		$post_count   = 0;
		$skip_count   = 0;
		$progress_bar = \WP_CLI\Utils\make_progress_bar( sprintf( 'Starting migration. Found %d shows ...', count( $posts ) ), count( $posts ) );

		foreach ( $posts as $post ) {
			$legacy = get_post_meta( $post->ID, 'lezshows_airdates', true );

			if ( ! is_array( $legacy ) ) {
				$progress_bar->tick();
				continue;
			}

			$legacy_start  = isset( $legacy['start'] ) ? (string) $legacy['start'] : '';
			$legacy_finish = isset( $legacy['finish'] ) ? (string) $legacy['finish'] : '';

			if ( empty( $legacy_start ) && empty( $legacy_finish ) ) {
				$progress_bar->tick();
				continue;
			}

			$current_start  = get_post_meta( $post->ID, 'lezshows_airdates_start', true );
			$current_finish = get_post_meta( $post->ID, 'lezshows_airdates_finish', true );

			$wrote = false;

			if ( empty( $current_start ) && ! empty( $legacy_start ) ) {
				update_post_meta( $post->ID, 'lezshows_airdates_start', $legacy_start );
				update_post_meta( $post->ID, '_lezshows_airdates_start', 'field_lwtv_lezshows_airdates_start' );
				$wrote = true;
			}

			if ( empty( $current_finish ) && ! empty( $legacy_finish ) ) {
				update_post_meta( $post->ID, 'lezshows_airdates_finish', $legacy_finish );
				update_post_meta( $post->ID, '_lezshows_airdates_finish', 'field_lwtv_lezshows_airdates_finish' );
				$wrote = true;
			}

			if ( $wrote ) {
				++$post_count;
			} else {
				++$skip_count;
			}

			$progress_bar->tick();
		}

		$progress_bar->finish();

		\WP_CLI::log( sprintf( '%d show(s) skipped (separate keys already populated).', $skip_count ) );

		if ( 0 === $post_count ) {
			\WP_CLI::log( 'No posts required migration.' );
		} else {
			\WP_CLI::success( 'Migration completed for ' . $post_count . ' post(s).' );
		}
	}

	/**
	 * Migrate Debug Logging settings from CMB2 options page to ACF options page.
	 * Run AFTER syncing group_lwtv_debugging.json in ACF → Sync.
	 * See docs/operations/migrations/cmb2-to-acf.md#term-and-option-mappings.
	 */
	public function migrate_debuglogging() {
		$old_options = get_option( 'lwtv_debug_logging_options', array() );

		if ( empty( $old_options ) ) {
			\WP_CLI::log( 'No debug logging options found in lwtv_debug_logging_options. Nothing to migrate.' );
			return;
		}

		$migrated = 0;

		// debug_mode: CMB2 checkbox 'on' → ACF true_false '1'.
		if ( array_key_exists( 'debug_mode', $old_options ) ) {
			$value = ( 'on' === $old_options['debug_mode'] ) ? '1' : '0';
			update_option( 'options_debug_mode', $value );
			update_option( '_options_debug_mode', 'field_lwtv_debug_mode' );
			++$migrated;
			\WP_CLI::log( 'Migrated: debug_mode = ' . $value );
		}

		// log_topics: CMB2 multicheck array → ACF checkbox array (values are the same).
		if ( array_key_exists( 'log_topics', $old_options ) && is_array( $old_options['log_topics'] ) ) {
			update_option( 'options_log_topics', $old_options['log_topics'] );
			update_option( '_options_log_topics', 'field_lwtv_log_topics' );
			++$migrated;
			\WP_CLI::log( 'Migrated: log_topics (' . count( $old_options['log_topics'] ) . ' topics)' );
		}

		if ( 0 === $migrated ) {
			\WP_CLI::log( 'No fields required migration.' );
		} else {
			\WP_CLI::success( "Migration completed. {$migrated} field(s) migrated." );
		}
	}

	/**
	 * Prune retired checks out of the debugger status option. Add to
	 * RETIRED_STATUS_KEYS whenever a check is removed, and run this once.
	 * See docs/architecture/validation-screen.md#retired-checks.
	 */
	public function migrate_debugstatus() {
		$removed = Status::forget( self::RETIRED_STATUS_KEYS );

		if ( empty( $removed ) ) {
			\WP_CLI::log( 'No retired checks left in the debugger status option. Nothing to prune.' );
			return;
		}

		foreach ( $removed as $key ) {
			\WP_CLI::log( 'Pruned: ' . $key );
		}

		\WP_CLI::success( count( $removed ) . ' retired check(s) pruned.' );
	}

	/**
	 * Move debugger findings out of transients and into the findings option store.
	 *
	 * Run once, from WP-CLI, after deploying Debugger\Findings_Store. Reads the
	 * `_transient_*` option rows directly (never get_transient()) and keeps each
	 * row's remaining lifetime. See docs/operations/migrations/cmb2-to-acf.md#debugger-findings-to-options.
	 */
	public function migrate_debugfindings() {
		$migrated = 0;
		$expired  = 0;
		$now      = time();

		foreach ( self::findings_keys() as $key ) {
			$raw = get_option( '_transient_' . $key );

			// Nothing in the DB tier for this check. Either it never ran, or it
			// already migrated, or its findings only ever existed in an object
			// cache we cannot reach from here. All three are "nothing to do".
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$timeout = (int) get_option( '_transient_timeout_' . $key );

			if ( Findings_Store::expired( $timeout, $now ) ) {
				self::drop_findings_transient( $key );
				++$expired;
				\WP_CLI::log( 'Expired, dropped: ' . $key );
				continue;
			}

			/*
			 * A missing timeout row would mean "never expires", which would leave
			 * this check unable to age out and re-scan. Give it a fresh TTL instead
			 * -- nothing writes findings without an expiry, so this is a corrupted
			 * row rather than a deliberate one.
			 */
			Findings_Store::save( $key, $raw, $timeout > 0 ? $timeout : null );
			self::drop_findings_transient( $key );

			++$migrated;
			\WP_CLI::log(
				sprintf(
					'Migrated: %1$s (%2$d row(s), %3$s left)',
					$key,
					count( $raw ),
					human_time_diff( $now, $now + Findings_Store::remaining( $timeout, $now ) )
				)
			);
		}

		if ( 0 === $migrated && 0 === $expired ) {
			\WP_CLI::log( 'No findings transients found. Nothing to migrate.' );
			return;
		}

		\WP_CLI::success(
			sprintf( '%1$d check(s) migrated, %2$d expired and dropped.', $migrated, $expired )
		);
	}

	/**
	 * Remove a migrated findings transient from both tiers. delete_transient()
	 * alone can leave the option rows behind, which would break idempotency.
	 * See docs/architecture/caching.md#delete_transient-and-option-rows.
	 *
	 * @param  string $key Findings key.
	 * @return void
	 */
	private static function drop_findings_transient( string $key ): void {
		delete_transient( $key );
		delete_option( '_transient_' . $key );
		delete_option( '_transient_timeout_' . $key );
	}

	/**
	 * Every findings key, read off the classes that own them.
	 *
	 * Listed by constant rather than by literal so a renamed key cannot leave this
	 * migration quietly pointing at a string nothing writes any more.
	 *
	 * @return array<int, string>
	 */
	private static function findings_keys(): array {
		return array(
			Debug_Queers::FINDINGS_QUEERCHECK,
			Debug_Dupes::FINDINGS_DUPES,
			Debug_Characters::FINDINGS_BYQ,
			Debug_Characters::FINDINGS_PROBLEMS,
			Debug_Actors::FINDINGS_PROBLEMS,
			Debug_Actors::FINDINGS_EMPTY,
			Debug_Actors::FINDINGS_IMDB,
			Debug_Shows::FINDINGS_PROBLEMS,
			Debug_Shows::FINDINGS_IMDB,
			Debug_OnAir::FINDINGS_PROBLEMS,
			Debug_Watch_URLs::FINDINGS_PROBLEMS,
			Debug_Watch_Host_Collisions::FINDINGS_PROBLEMS,
			CPT_Watch_Hosts::FINDINGS_UNREGISTERED,
		);
	}

	/**
	 * Rewrite Bootstrap 5 class names in stored post content to Bootstrap 6.
	 *
	 * Hand-written markup only: Spoiler, Grade and Screener blocks are skipped
	 * (Bootstrap6_Markup explains why) and upgraded by the browser re-save in
	 * docs/operations/migrations/bootstrap-6.md. Writes post_content directly,
	 * not through wp_update_post(): under WP-CLI there's no user with
	 * unfiltered_html, so kses would strip markup on save. A revision of each
	 * post is stored first, so any change can be rolled back from the editor.
	 * Once nothing is left, scss/addons/_bootstrap-legacy.scss can go.
	 */
	public function migrate_bootstrap6() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type NOT IN ( 'revision', 'nav_menu_item' )
				AND post_status NOT IN ( 'trash', 'auto-draft' )
				AND post_content REGEXP '(alert|text-bg|btn-outline|btn)-(primary|secondary|success|danger|warning|info|dark|light)'
			ORDER BY ID"
		);
		// phpcs:enable

		if ( empty( $ids ) ) {
			\WP_CLI::success( 'No Bootstrap 5 classes found in post content. Nothing to migrate.' );
			return;
		}

		$rows    = array();
		$pending = array();

		foreach ( $ids as $id ) {
			$post   = get_post( (int) $id );
			$result = Bootstrap6_Markup::migrate( $post->post_content );
			$change = ( $result['html'] !== $post->post_content );

			if ( ! $change && empty( $result['unmapped'] ) ) {
				// Only skipped blocks matched; the re-save handles those.
				continue;
			}

			$summary = array();
			foreach ( $result['changes'] as $class => $count ) {
				$summary[] = $class . ' x' . $count;
			}

			$rows[] = array(
				'ID'       => $post->ID,
				'type'     => $post->post_type,
				'status'   => $post->post_status,
				'title'    => $post->post_title,
				'changes'  => implode( ', ', $summary ),
				'unmapped' => implode( ', ', $result['unmapped'] ),
			);

			if ( $change ) {
				$pending[ $post->ID ] = $result['html'];
			}
		}

		if ( empty( $rows ) ) {
			\WP_CLI::success( 'Only Spoiler, Grade or Screener blocks matched; re-save those as described in docs/operations/migrations/bootstrap-6.md.' );
			return;
		}

		\WP_CLI\Utils\format_items( $this->format, $rows, array( 'ID', 'type', 'status', 'title', 'changes', 'unmapped' ) );

		$count = count( $pending );
		if ( $this->dry_run || 0 === $count ) {
			\WP_CLI::log( sprintf( '%d post(s) would change. Rows with only "unmapped" classes need a manual edit.', $count ) );
			return;
		}

		if ( ! $this->yes ) {
			\WP_CLI::confirm( sprintf( 'Rewrite classes in %d post(s)? A revision of each is saved first.', $count ) );
		}

		$now     = current_time( 'mysql' );
		$now_gmt = current_time( 'mysql', true );
		$done    = 0;

		foreach ( $pending as $post_id => $html ) {
			if ( post_type_supports( get_post_type( $post_id ), 'revisions' ) ) {
				wp_save_post_revision( $post_id );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- see docblock: kses would strip markup under WP-CLI.
			$updated = $wpdb->update(
				$wpdb->posts,
				array(
					'post_content'      => $html,
					'post_modified'     => $now,
					'post_modified_gmt' => $now_gmt,
				),
				array( 'ID' => $post_id )
			);

			if ( false === $updated ) {
				\WP_CLI::warning( 'Could not update post ' . $post_id . ': ' . $wpdb->last_error );
				continue;
			}

			clean_post_cache( $post_id );
			++$done;
		}

		\WP_CLI::success( sprintf( 'Migrated %d of %d post(s).', $done, $count ) );
	}

	/**
	 * Move actors' other names from the old excerpt ("Additional Notes") to
	 * the Other Names repeater, then clear the excerpts that moved.
	 *
	 * Each actor with an excerpt gets one decision, from
	 * Meilisearch\Build\Other_Names: `move` (a list of names), `clear` (blank
	 * text), `review` (prose, a URL, a quote: a human decides) or `skip`
	 * (Other Names already has rows; nothing is merged). Only `move` and
	 * `clear` write. Names and excerpt text are never printed unless
	 * --show-review is given. Writes go straight to the database, so no
	 * save hooks fire: reindex Meilisearch's actors afterwards (see
	 * docs/integrations/meilisearch.md), or live dead-name search stops working.
	 */
	public function migrate_othernames() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = $wpdb->get_results(
			"SELECT ID, post_title, post_status, post_excerpt FROM {$wpdb->posts}
			WHERE post_type = 'post_type_actors'
				AND post_status NOT IN ( 'auto-draft', 'inherit' )
				AND TRIM( post_excerpt ) <> ''
			ORDER BY ID"
		);
		// phpcs:enable

		if ( empty( $posts ) ) {
			\WP_CLI::success( 'No actor has an excerpt. Nothing to migrate.' );
			return;
		}

		$rows   = array();
		$moves  = array();
		$counts = array_fill_keys( array( 'move', 'clear', 'review', 'skip' ), 0 );

		foreach ( $posts as $post ) {
			$id       = (int) $post->ID;
			$existing = get_field( 'lezactors_other_names', $id, false );
			$names    = Other_Names::from_excerpt( (string) $post->post_excerpt );

			if ( is_array( $existing ) && ! empty( $existing ) ) {
				$decision = 'skip';
			} elseif ( null === $names ) {
				$decision = 'review';
			} elseif ( empty( $names ) ) {
				$decision = 'clear';
			} else {
				$decision = 'move';
			}

			++$counts[ $decision ];
			if ( in_array( $decision, array( 'move', 'clear' ), true ) ) {
				$moves[ $id ] = (array) $names;
			}

			$rows[] = array(
				'id'       => $id,
				'title'    => html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'status'   => (string) $post->post_status,
				'decision' => $decision,
				'names'    => is_array( $names ) ? count( $names ) : '',
			);
		}

		\WP_CLI\Utils\format_items( $this->format, $rows, array( 'id', 'title', 'status', 'decision', 'names' ) );

		if ( $this->show_review ) {
			foreach ( $posts as $post ) {
				$id = (int) $post->ID;
				if ( isset( $moves[ $id ] ) ) {
					continue;
				}

				\WP_CLI::log( '' );
				\WP_CLI::log( sprintf( '#%d %s', $id, admin_url( 'post.php?post=' . $id . '&action=edit' ) ) );
				\WP_CLI::log( (string) $post->post_excerpt );
			}
		}

		$summary = sprintf( '%d to move, %d blank to clear, %d for review, %d skipped (Other Names already set).', $counts['move'], $counts['clear'], $counts['review'], $counts['skip'] );

		if ( $this->dry_run || empty( $moves ) ) {
			\WP_CLI::log( ( $this->dry_run ? 'Dry run: ' : '' ) . $summary );
			return;
		}

		// Without the field definition ACF can't write the repeater, and the
		// excerpt is about to be the only copy: stop before touching anything.
		if ( ! function_exists( 'acf_get_field' ) || ! acf_get_field( 'field_lwtv_lezactors_other_names' ) ) {
			\WP_CLI::error( 'The Other Names field (field_lwtv_lezactors_other_names) is not loaded. Is this the right theme version? Nothing was written.' );
		}

		if ( ! $this->yes ) {
			\WP_CLI::confirm( $summary . ' Write now?' );
		}

		$moved   = 0;
		$cleared = 0;
		$failed  = 0;
		foreach ( $moves as $id => $names ) {
			if ( ! empty( $names ) ) {
				$value = array_map( fn( $name ) => array( 'field_lwtv_lezactors_other_name' => $name ), $names );
				update_field( 'field_lwtv_lezactors_other_names', $value, $id );

				// Clear the excerpt only once the names read back intact.
				if ( ! Other_Names::saved( get_field( 'lezactors_other_names', $id, false ), $names ) ) {
					\WP_CLI::warning( sprintf( 'Other Names did not save for #%d. Its excerpt was left alone.', $id ) );
					++$failed;
					continue;
				}
				++$moved;
			} else {
				++$cleared;
			}
			$this->clear_actor_excerpt( $id );
		}

		$result = sprintf( 'Moved %d, cleared %d blank. %d left for review, %d skipped, %d failed.', $moved, $cleared, $counts['review'], $counts['skip'], $failed );
		if ( $failed > 0 ) {
			\WP_CLI::warning( $result );
		} else {
			\WP_CLI::success( $result );
		}
		\WP_CLI::log( 'Next: run `wp lwtv meili reindex --type=actors`.' );
	}

	/**
	 * Empty the excerpt of actors handled by hand (`--clear=<ids>`).
	 *
	 * @param string $id_list Comma-separated actor IDs.
	 */
	private function clear_othernames_excerpts( string $id_list ) {
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', $id_list ) ) ) ) );
		$done = 0;

		foreach ( $ids as $id ) {
			if ( 'post_type_actors' !== get_post_type( $id ) ) {
				\WP_CLI::warning( sprintf( '%d is not an actor. Skipped.', $id ) );
				continue;
			}

			if ( $this->dry_run ) {
				\WP_CLI::log( sprintf( 'Dry run: would clear the excerpt of #%d.', $id ) );
				continue;
			}

			$this->clear_actor_excerpt( $id );
			++$done;
		}

		if ( ! $this->dry_run ) {
			\WP_CLI::success( sprintf( 'Cleared %d excerpt(s). Run `wp lwtv meili reindex --type=actors` when done.', $done ) );
		}
	}

	/**
	 * Empty an actor's excerpt everywhere it's stored.
	 *
	 * post_excerpt directly (no save hooks), plus the ACF `excerpt` meta,
	 * which ACF::load_excerpt_from_post() would otherwise load back.
	 *
	 * @param int $id Actor post ID.
	 */
	private function clear_actor_excerpt( int $id ) {
		global $wpdb;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->posts,
			array( 'post_excerpt' => '' ),
			array( 'ID' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		delete_post_meta( $id, 'excerpt' );
		delete_post_meta( $id, '_excerpt' );
		clean_post_cache( $id );
	}

	/**
	 * Store each seed trope's pre-8.3.0 category on its term.
	 *
	 * Scores don't depend on this: a trope with no stored category already
	 * falls back to Trope_Categories::SEED. It makes the categories explicit
	 * so the admin screens show what is stored. Tropes that already have a
	 * value are never overwritten, so it is safe to re-run.
	 */
	public function migrate_tropecategories() {
		$rows    = array();
		$written = 0;

		foreach ( Trope_Categories::SEED as $category => $slugs ) {
			foreach ( $slugs as $slug ) {
				$term = get_term_by( 'slug', $slug, 'lez_tropes' );

				if ( ! $term instanceof WP_Term ) {
					$rows[] = array(
						'slug'   => $slug,
						'status' => 'not found',
					);
					continue;
				}

				$stored = (string) get_term_meta( $term->term_id, Trope_Categories::META_KEY, true );

				if ( '' !== $stored ) {
					$rows[] = array(
						'slug'   => $slug,
						'status' => 'kept ' . $stored,
					);
					continue;
				}

				if ( ! $this->dry_run ) {
					update_field( Trope_Categories::FIELD_KEY, $category, 'term_' . $term->term_id );
					++$written;
				}

				$rows[] = array(
					'slug'   => $slug,
					'status' => ( $this->dry_run ? 'would set ' : 'set ' ) . $category,
				);
			}
		}

		Trope_Category_Store::flush();

		\WP_CLI\Utils\format_items( $this->format, $rows, array( 'slug', 'status' ) );

		if ( $this->dry_run ) {
			\WP_CLI::success( 'Dry run: nothing written.' );
		} else {
			\WP_CLI::success( sprintf( 'Stored %d trope categories.', $written ) );
		}
	}
}

\WP_CLI::add_command( 'lwtv migrate', 'WP_CLI_LWTV_Migrate' );
