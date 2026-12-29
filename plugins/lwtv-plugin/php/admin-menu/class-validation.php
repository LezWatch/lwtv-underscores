<?php
/*
 * Data Sync Checks For LezWatch.TV
 *
 * @since 2.4
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Build\Tool_Pages;
use LWTV\Validator\Report;
use LWTV\CPTs\Shows\Watching\Watch_Hosts as CPT_Watch_Hosts;
use LWTV\Validator\Watch_Providers;
use LWTV\Validator\Watch_Term_Check;

use LWTV\Debugger\Actors;
use LWTV\Debugger\Build\Baseline;
use LWTV\Debugger\Build\Findings;
use LWTV\Debugger\Characters;
use LWTV\Debugger\Dupes;
use LWTV\Debugger\Findings_Store;
use LWTV\Debugger\Media;
use LWTV\Debugger\OnAir;
use LWTV\Debugger\Queers;
use LWTV\Debugger\Repair;
use LWTV\Debugger\Shows;
use LWTV\Debugger\Status;
use LWTV\Debugger\Watch_Host_Collisions;
use LWTV\Debugger\Watch_URLs;

class Validation {

	/**
	 * Data Validation's page slug: where every TOOL_TABS entry without a
	 * `page` key is listed.
	 */
	const PAGE = Tool_Pages::DEFAULT_PAGE;

	/**
	 * Capability for Data Validation.
	 *
	 * One constant so the submenu, Validator\Report and the dashboard widget
	 * can't drift apart. Editors and data editors have it.
	 */
	const CAPABILITY = 'upload_files';

	/**
	 * Cached copy of the debugger status option.
	 */
	private static $options = array();

	/**
	 * Request-level memo of tab_counts().
	 *
	 * The tab picker and the intro's Current Status table both want it, and it
	 * reads one option per check.
	 *
	 * @var array<string, array{count: int, new: int, cached: bool, stored: int, run_new: int, resolved: int, last: int}>|null
	 */
	private static $counts = null;

	/**
	 * Tool Tabs
	 *
	 * One entry per tab; report tabs are rendered entirely from their entry by
	 * Validator\Report. An entry with a `page` key is listed on that page
	 * instead of Data Validation. Keys: docs/architecture/validation-screen.md#the-tab-registry.
	 */
	private const TOOL_TABS = array(
		'queer_checker'     => array(
			'severity' => 'fix_now',
			'name'     => 'QIRL Characters have Queer Actors',
			'desc'     => 'Checks that all characters with queer actors have the queer cliché, and all actors with queer characters are, in fact, queer.',
			'option'   => 'queercheck',
			'findings' => Queers::FINDINGS_QUEERCHECK,
			'scanner'  => array( Queers::class, 'find_queer_chars' ),
			'column'   => 'Character',
			'clean'    => "Every character's queerness matches their actors.",
			'dirty'    => array(
				'The following character needs your attention. Please edit the actor or character queerness as indicated.',
				'The following characters need your attention. Please edit the actor or character queerness as indicated.',
			),
		),
		'dupe_checker'      => array(
			'severity' => 'fix_now',
			'name'     => 'Duplicate Actors and Shows',
			'desc'     => 'Actors and Shows that are duplicates.',
			'option'   => 'duplicates',
			'findings' => Dupes::FINDINGS_DUPES,
			'scanner'  => array( Dupes::class, 'find_duplicates' ),
			'column'   => 'Duplicate',
			'clean'    => 'We have no duplicate content!',
			'dirty'    => array(
				"The following duplicate has been found. Please review and update as needed. If the flagged show/actor is not a duplicate, edit it and check the 'Not a Duplicate' flag.",
				"The following duplicates have been found. Please review and update as needed. If a flagged show/actor is not a duplicate, edit it and check the 'Not a Duplicate' flag.",
			),
		),
		'byq_checker'       => array(
			'severity' => 'attention',
			'name'     => 'Bury Your Queers',
			'desc'     => 'Checks all characters with death cliché have proper death year meta data and shows have dead-queers trope. This may be okay, because Sara Lance.',
			'option'   => 'byq_problems',
			'findings' => Characters::FINDINGS_BYQ,
			'scanner'  => array( Characters::class, 'find_byq_problems' ),
			'column'   => 'Character',
			'clean'    => 'All the death data looks good and the data looks sane.',
			'dirty'    => array(
				'The following character needs your attention.',
				'The following characters need your attention.',
			),
		),
		'actor_checker'     => array(
			'severity' => 'attention',
			'name'     => 'Actors Info',
			'desc'     => 'Checks that all information for actors appears correct. This includes social media and links.',
			'option'   => 'actor_problems',
			'findings' => Actors::FINDINGS_PROBLEMS,
			'scanner'  => array( Actors::class, 'find_actors_problems' ),
			'column'   => 'Actor',
			'clean'    => 'Every actor has at least one character and their data looks sane.',
			'dirty'    => array(
				'The following actor needs your attention.',
				'The following actors need your attention.',
			),
		),
		'character_checker' => array(
			'severity' => 'attention',
			'name'     => 'Characters Info',
			'desc'     => 'Checks that all information for characters appears correct, like if they have a show and years-on-air added.',
			'option'   => 'character_problems',
			'findings' => Characters::FINDINGS_PROBLEMS,
			'scanner'  => array( Characters::class, 'find_characters_problems' ),
			'column'   => 'Character',
			'clean'    => 'All characters look good and their data looks sane. Even Sara Lance.',
			'dirty'    => array(
				'The following character needs your attention.',
				'The following characters need your attention.',
			),
		),
		// Backlog, not attention: confirmed AI images stay listed as the record.
		'ai_images'         => array(
			'severity' => 'backlog',
			'name'     => 'AI Images',
			'desc'     => 'Uploaded images whose metadata says they may be AI-generated, or that an editor marked as AI, and any an editor said were not AI despite the evidence.',
			'option'   => 'ai_images',
			'findings' => Media::FINDINGS_AI,
			'scanner'  => array( Media::class, 'find_ai_images' ),
			'column'   => 'Image',
			'clean'    => 'No uploaded images are flagged as AI.',
			'dirty'    => array(
				'The following image is flagged as AI or disputed.',
				'The following images are flagged as AI or disputed.',
			),
		),
		'show_checker'      => array(
			'severity' => 'attention',
			'name'     => 'Shows Info',
			'desc'     => 'Checks that all information for shows appears correct. Like do they have characters and ratings etc, does intersectionality seem to match.',
			'option'   => 'show_problems',
			'findings' => Shows::FINDINGS_PROBLEMS,
			'scanner'  => array( Shows::class, 'find_shows_problems' ),
			'column'   => 'Show',
			'clean'    => 'All shows look good and the data looks sane.',
			'dirty'    => array(
				'The following show needs your attention.',
				'The following shows need your attention.',
			),
			'note'     => 'Note: Remember that intersectionality is meant to be a <em>positive</em> representation. If it\'s bad disability rep (like Grey\'s Anatomy with Arizona), do not list them.',
		),
		'actor_empty'       => array(
			'severity' => 'backlog',
			'name'     => 'Incomplete Actors',
			'desc'     => 'Actors with no photo or no biography. A completeness report rather than a fault report - a brand new actor legitimately has neither yet.',
			'option'   => 'actor_empty',
			'findings' => Actors::FINDINGS_EMPTY,
			'scanner'  => array( Actors::class, 'find_actors_incomplete' ),
			'column'   => 'Actor',
			'clean'    => 'Every actor has a photo and a biography.',
			'dirty'    => array(
				'The following actor is missing a photo, a biography, or both.',
				'The following actors are missing a photo, a biography, or both.',
			),
		),
		'actor_imdb'        => array(
			'severity' => 'backlog',
			'name'     => 'Actors missing IMDb',
			'desc'     => 'Actors who have no IMDb value. This may actually be okay as not all webseries/international shows are listed.',
			'option'   => 'actor_imdb',
			'findings' => Actors::FINDINGS_IMDB,
			'scanner'  => array( Actors::class, 'find_actors_no_imdb' ),
			'column'   => 'Actor',
			'clean'    => 'All actors have an IMDb entry.',
			'dirty'    => array(
				"The following actor has invalid IMDb data, or none at all. Not all will be possible to fix, as many webseries and international shows aren't listed on IMDb.",
				"The following actors have invalid IMDb data, or none at all. Not all will be possible to fix, as many webseries and international shows aren't listed on IMDb.",
			),
		),
		'show_imdb'         => array(
			'severity' => 'backlog',
			'name'     => 'Shows missing IMDb',
			'desc'     => 'Shows that have no IMDb value. This may actually be okay as not all webseries/international shows are listed.',
			'option'   => 'show_imdb',
			'findings' => Shows::FINDINGS_IMDB,
			'scanner'  => array( Shows::class, 'find_shows_no_imdb' ),
			'column'   => 'Show',
			'clean'    => 'All shows have an IMDb entry. (Web series are exempt from this check, so some may still have none.)',
			'dirty'    => array(
				"The following show has invalid IMDb data, or none at all. Not all will be possible to fix, as many webseries and international shows aren't listed on IMDb.",
				"The following shows have invalid IMDb data, or none at all. Not all will be possible to fix, as many webseries and international shows aren't listed on IMDb.",
			),
		),
		'onair_checker'     => array(
			'severity' => 'fix_now',
			'name'     => 'On Air',
			'desc'     => 'Checks that all shows have the correct on-air status.',
			'option'   => 'onair_problems',
			'findings' => OnAir::FINDINGS_PROBLEMS,
			'scanner'  => array( OnAir::class, 'find_on_air_problems' ),
			'column'   => 'Show',
			'clean'    => 'All shows have the correct on-air status.',
			'dirty'    => array(
				'The following show has an on-air status that does not match its airdates. Please review and update as needed.',
				'The following shows have on-air statuses that do not match their airdates. Please review and update as needed.',
			),
		),
		'watch_providers'   => array(
			'severity' => 'attention',
			'page'     => Watch_Data_Check::PAGE,
			// Scans when its tab is opened, not on the weekly cron rotation.
			'cron'     => false,
			'name'     => 'Watch Providers',
			'desc'     => 'Ways to Watch hosts with no provider term, so the front end is guessing their name. Assign an existing term or create one.',
			// Counts hosts with no term; contested hosts have their own entry below.
			'option'   => CPT_Watch_Hosts::STATUS_KEY,
			'findings' => CPT_Watch_Hosts::FINDINGS_UNREGISTERED,
			'render'   => array( Watch_Providers::class, 'make' ),
		),
		'watch_hosts'       => array(
			'severity' => 'fix_now',
			'page'     => Watch_Data_Check::PAGE,
			// Reported inside the Watch Providers tab: no picker entry, and its
			// row links to `tab`. See docs/architecture/watch-providers.md#contested-hosts.
			'name'     => 'Contested Watch Hosts',
			'desc'     => 'Hosts claimed by more than one provider term. The front end has to pick one, and it picks whichever sorts first by name — stable, but arbitrary. Reported on the Watch Providers tab.',
			'option'   => Watch_Host_Collisions::STATUS_KEY,
			'findings' => Watch_Host_Collisions::FINDINGS_PROBLEMS,
			'show_tab' => false,
			'tab'      => 'watch_providers',
		),
		'watch_term_check'  => array(
			'severity' => 'fix_now',
			'page'     => Watch_Data_Check::PAGE,
			'name'     => 'Watch Term Check',
			'desc'     => 'The other half of Watch Providers: of the terms we do have, do their URLs still work and still belong to that provider? A shut-down service whose domain was resold still answers HTTP 200.',
			'option'   => Watch_URLs::STATUS_KEY,
			'findings' => Watch_URLs::FINDINGS_PROBLEMS,
			'render'   => array( Watch_Term_Check::class, 'make' ),
		),
	);

	public function __construct() {
		self::$options = Status::all();
	}

	/**
	 * Setup dashboard.
	 *
	 * @return void
	 */
	public function init() {
		$hook = add_submenu_page( 'lwtv', 'Data Validation', 'Data Validation', self::CAPABILITY, self::PAGE, array( $this, 'settings_page' ) );

		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'redirect_moved_tab' ) );
		}
	}

	/**
	 * Send an old Data Validation bookmark for a moved check to its new page.
	 *
	 * Runs on `load-{hook}`, before any output. Only when the viewer can open
	 * the new page: anyone else stays here and render() shows them the intro,
	 * since the tab isn't on this page any more.
	 *
	 * @return void
	 */
	public static function redirect_moved_tab(): void {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$target     = Tool_Pages::moved_to( self::TOOL_TABS, $active_tab, self::PAGE );

		if ( '' === $target || ! current_user_can( self::page_capability( $target ) ) ) {
			return;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => $target,
					'tab'  => $active_tab,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The capability a page is registered with.
	 *
	 * @param  string $page Page slug.
	 * @return string
	 */
	private static function page_capability( string $page ): string {
		return ( Watch_Data_Check::PAGE === $page ) ? Watch_Data_Check::CAPABILITY : self::CAPABILITY;
	}

	/**
	 * Last Run
	 *
	 * @param  string $tool
	 * @return string When was a tool last run.
	 */
	public static function last_run( $tool ) {
		$options = is_array( self::$options ) ? self::$options : Status::all();

		// Get the timestamp from the individual last run OR the global.
		if ( 'intro' !== $tool && isset( $options[ $tool ]['last'] ) ) {
			$timestamp = (int) $options[ $tool ]['last'];
			$tool      = 'checker';
		} else {
			$timestamp = (int) ( $options['timestamp'] ?? 0 );
		}

		// Nothing has ever run (fresh install, or the status option was reset).
		if ( ! $timestamp ) {
			return '<p>The ' . str_replace( '_', ' ', $tool ) . ' has not been run yet.</p>';
		}

		$last_run_time = '<strong>' . get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ), 'F j, Y H:i:s' ) . '</strong> (' . human_time_diff( $timestamp ) . ' ago).';
		$last_run_echo = '<p>The ' . str_replace( '_', ' ', $tool ) . ' was last run on ' . $last_run_time . '</p>';

		return $last_run_echo;
	}

	/**
	 * Outstanding count per tab, taken from the findings each tab renders.
	 *
	 * The picker badge, the intro table and the tab body all read this. Counted
	 * from the findings, not the status option, which never expires; `stored` and
	 * `last` are the dated fallback. See docs/architecture/validation-screen.md#per-tab-counts.
	 *
	 * @return array<string, array{count: int, new: int, cached: bool, stored: int, run_new: int, resolved: int, last: int}> Keyed by tab slug.
	 */
	private static function tab_counts(): array {
		if ( null !== self::$counts ) {
			return self::$counts;
		}

		$counts  = array();
		$options = is_array( self::$options ) && ! empty( self::$options ) ? self::$options : Status::all();

		foreach ( self::TOOL_TABS as $tab => $value ) {
			$items = ( ! empty( $value['findings'] ) )
				? Findings_Store::load( $value['findings'] )
				: false;

			$rows = is_array( $items ) ? $items : array();
			$new  = 0;

			// Count "new" from the same rows as the total (not the status
			// summary, which counts findings), so the badge compares like with like.
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && Baseline::NEW_ISSUE === ( $row['status'] ?? '' ) ) {
					++$new;
				}
			}

			$option = (string) ( $value['option'] ?? '' );
			$status = ( '' !== $option && isset( $options[ $option ] ) && is_array( $options[ $option ] ) )
				? $options[ $option ]
				: array();

			$counts[ $tab ] = array(
				'count'    => count( $rows ),
				'new'      => $new,
				'cached'   => is_array( $items ),
				'stored'   => (int) ( $status['count'] ?? 0 ),
				// The last full run's baseline diff, in issues (not rows). A
				// Recheck doesn't touch it. The widget's trend reads both halves
				// from here so "+N new, N fixed" counts one thing.
				'run_new'  => (int) ( $status['summary']['new'] ?? 0 ),
				'resolved' => (int) ( $status['summary']['resolved'] ?? 0 ),
				'last'     => (int) ( $status['last'] ?? 0 ),
			);
		}

		self::$counts = $counts;

		return self::$counts;
	}

	/**
	 * One optional string key from a TOOL_TABS entry, '' when absent.
	 *
	 * Takes the entry as a plain array on purpose: read in place, PHPStan
	 * knows every current entry has the key and calls a `??` fallback dead
	 * code, so a future entry without it would warn on every dashboard load.
	 *
	 * @param  array<string, mixed> $entry One TOOL_TABS entry.
	 * @param  string               $key   Key to read.
	 * @return string
	 */
	private static function entry_string( array $entry, string $key ): string {
		return isset( $entry[ $key ] ) && is_string( $entry[ $key ] ) ? $entry[ $key ] : '';
	}

	/**
	 * Per-check inputs for the dashboard Data Health widget.
	 *
	 * The same counts the intro table shows, so the widget and this screen
	 * can't disagree, plus each check's severity, the page and tab its row
	 * opens, and whether only admins can open that page.
	 *
	 * @return array<string, array{name: string, severity: string, link_tab: string, page: string, admin_only: bool, cron: bool, count: int, cached: bool, stored: int, new: int, resolved: int, last: int}> Keyed by tab slug.
	 */
	public static function health_checks(): array {
		$counts = self::tab_counts();
		$checks = array();

		foreach ( self::TOOL_TABS as $tab => $value ) {
			$count = $counts[ $tab ];
			$page  = Tool_Pages::page_of( $value );

			$checks[ $tab ] = array(
				'name'       => (string) $value['name'],
				'severity'   => self::entry_string( $value, 'severity' ),
				'link_tab'   => (string) ( $value['tab'] ?? $tab ),
				'page'       => $page,
				'admin_only' => self::CAPABILITY !== self::page_capability( $page ),
				'cron'       => (bool) ( $value['cron'] ?? true ),
				'count'      => $count['count'],
				'cached'     => $count['cached'],
				'stored'     => $count['stored'],
				// Issues new at the last full run, the same unit as `resolved`.
				// The picker badge's `new` counts rows instead.
				'new'        => $count['run_new'],
				'resolved'   => $count['resolved'],
				'last'       => $count['last'],
			);
		}

		return $checks;
	}

	/*
	 * Settings Page Content
	 *
	 * @return void
	 */
	public static function settings_page() {
		self::render( self::PAGE, __( 'Validation Checks', 'lwtv-underscores' ) );
	}

	/**
	 * Render one page of checks: Data Validation, or Watch Data Check.
	 *
	 * Both share the picker, intro and per-tab rendering below; each lists only
	 * the TOOL_TABS entries whose page it is. A `tab` for an entry on another
	 * page falls through to the intro (see redirect_moved_tab()).
	 *
	 * @param  string $page  Page slug, Validation::PAGE or Watch_Data_Check::PAGE.
	 * @param  string $title Page heading.
	 * @return void
	 */
	public static function render( string $page, string $title ): void {
		// Defence in depth: the submenu cap guards the route, not this method.
		if ( ! current_user_can( self::page_capability( $page ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'lwtv-underscores' ), '', array( 'response' => 403 ) );
		}

		// Get the active tab for later
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'intro'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs       = Tool_Pages::for_page( self::TOOL_TABS, $page );
		?>
		<div class="wrap">

			<h1><?php echo esc_html( $title ); ?></h1>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="lwtv-tools-tabpicker">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>" />
				<label for="lwtv-tools-tab"><strong><?php esc_html_e( 'Check:', 'lwtv-underscores' ); ?></strong></label>
				<select name="tab" id="lwtv-tools-tab">
					<option value="intro" <?php selected( 'intro', $active_tab ); ?>><?php esc_html_e( 'Introduction', 'lwtv-underscores' ); ?></option>
					<?php
					$counts = self::tab_counts();

					foreach ( $tabs as $tab => $value ) {
						// Reports into another tab; it has no page to pick.
						if ( isset( $value['show_tab'] ) && false === $value['show_tab'] ) {
							continue;
						}

						$count = $counts[ $tab ]['count'];
						$new   = $counts[ $tab ]['new'];

						if ( $count > 0 && $new > 0 ) {
							/* translators: 1: check name, 2: new items, 3: total outstanding. */
							$label = sprintf( '%1$s (%2$d new / %3$d)', $value['name'], $new, $count );
						} elseif ( $count > 0 ) {
							/* translators: 1: check name, 2: number of outstanding items. */
							$label = sprintf( '%1$s (%2$d)', $value['name'], $count );
						} else {
							$label = $value['name'];
						}
						?>
						<option value="<?php echo esc_attr( 'tab_' . $tab ); ?>" <?php selected( 'tab_' . $tab, $active_tab ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
						<?php
					}
					?>
				</select>
				<?php submit_button( __( 'Go', 'lwtv-underscores' ), 'secondary', '', false ); ?>
			</form>

			<script>
				// Progressive enhancement only -- the Go button works without it.
				document.getElementById( 'lwtv-tools-tab' ).addEventListener( 'change', function () {
					this.form.submit();
				} );
			</script>

			<div id="dashboard" class="lwtvtab">
				<?php
				// One place, so every tab reports the result of a repair.
				Repair::show_notice();

				/*
				 * One lookup, not a switch. Every report tab renders from its
				 * TOOL_TABS entry; the two that are not reports name their own
				 * renderer with a `render` key.
				 */
				$slug   = str_starts_with( $active_tab, 'tab_' ) ? substr( $active_tab, 4 ) : '';
				$config = $tabs[ $slug ] ?? array();

				/*
				 * An entry that reports into another tab has no page of its own,
				 * so a hand-typed or bookmarked URL for it gets sent where its
				 * findings actually render. Without this it would fall through to
				 * Report::make() with no scanner and no copy.
				 */
				if ( ! empty( $config['tab'] ) && $config['tab'] !== $slug ) {
					$slug   = $config['tab'];
					$config = $tabs[ $slug ] ?? array();
				}

				if ( empty( $config ) ) {
					self::tab_introduction( $page );
				} elseif ( isset( $config['render'] ) ) {
					call_user_func( $config['render'] );
				} else {
					Report::make( $slug, $config );
				}
				?>
			</div>

		</div>
		<?php
	}

	/**
	 * Build Table content
	 *
	 * @param  array  $items
	 * @return string Table Content
	 */
	public static function table_content( $items ) {
		$number = 1;
		foreach ( $items as $item ) {
			// Post-shaped rows only: a term row would render a plausible wrong row.
			// See docs/architecture/validation-screen.md#term-shaped-findings.
			if ( ! Findings::is_post( $item ) ) {
				continue;
			}

			$class     = ( 0 === $number % 2 ) ? '' : 'alternate';
			$modified  = get_post_timestamp( (int) $item['id'], 'modified' );
			$published = get_post_timestamp( (int) $item['id'], 'date' );
			$current   = current_datetime()->format( 'U' );
			$time_diff = 'never modified';
			if ( ! empty( $modified ) ) {
				$time      = date_i18n( get_option( 'date_format' ), $modified );
				$time_diff = human_time_diff( $modified, $current );
			} else {
				$time = date_i18n( get_option( 'date_format' ), $published );
			}

			$problem = self::problem_cell( $item );

			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- problem_cell() escapes every part it assembles, and the repair buttons are form markup wp_kses_post() would strip.
			echo '
			<tr class="' . esc_attr( $class ) . '">
				<td><strong><a href="' . esc_url( get_edit_post_link( (int) $item['id'] ) ) . '" target="_blank" rel="noopener noreferrer">' . wp_kses_post( get_the_title( (int) $item['id'] ) ) . '</a></strong>

				<div class="row-actions"><span class="edit"><a href="' . esc_url( get_edit_post_link( (int) $item['id'] ) ) . '" target="_blank" rel="noopener noreferrer" aria-label="Edit ' . wp_kses_post( get_the_title( (int) $item['id'] ) ) . ' (opens in a new tab)">Edit</a>
				| </span><span class="view"><a href="' . esc_url( get_permalink( (int) $item['id'] ) ) . '" target="_blank" rel="bookmark noopener noreferrer" aria-label="View ' . wp_kses_post( get_the_title( (int) $item['id'] ) ) . ' (opens in a new tab)">View</a></span></div>
				</td>
				<td>' . $problem . '</td>
				<td>' . esc_html( $time ) . '<br/>(' . esc_html( $time_diff ) . ' ago)</td>
			</tr>
			';
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			++$number;
		}
	}

	/**
	 * The Problem cell for one finding row.
	 *
	 * Typed rows are rendered one issue per line, each with its own repair
	 * button where a repair exists. Rows cached before findings were typed have
	 * no `issues` key, so they fall back to the pre-rendered `problem` blob --
	 * which is also what checks that have not been converted yet still send.
	 *
	 * @param  array  $item One finding row.
	 * @return string Escaped markup.
	 */
	private static function problem_cell( array $item ): string {
		$issues   = isset( $item['issues'] ) && is_array( $item['issues'] ) ? array_values( $item['issues'] ) : array();
		$messages = isset( $item['messages'] ) && is_array( $item['messages'] ) ? array_values( $item['messages'] ) : array();

		if ( empty( $issues ) || empty( $messages ) ) {
			return wp_kses_post( $item['problem'] ?? '' );
		}

		$post_id  = (int) $item['id'];
		$statuses = isset( $item['statuses'] ) && is_array( $item['statuses'] ) ? array_values( $item['statuses'] ) : array();
		$lines    = array();

		foreach ( $messages as $index => $message ) {
			$issue_type = (string) ( $issues[ $index ] ?? '' );
			$button     = Repair::button( $post_id, $issue_type );

			// Flag only what is new. Marking everything else "open" would be
			// noise on a report where most rows are long-standing by nature.
			$flag = ( Baseline::NEW_ISSUE === ( $statuses[ $index ] ?? '' ) )
				? '<span class="lwtv-debug-new" style="font-weight:600;">' . esc_html__( 'New', 'lwtv-underscores' ) . '</span> '
				: '';

			$lines[] = '<div class="lwtv-debug-issue">'
				. $flag
				. wp_kses_post( $message )
				. ( '' !== $button ? ' ' . $button : '' )
				. '</div>';
		}

		return implode( '', $lines );
	}

	/**
	 * The overview: every check, what it looks for, and what it last found.
	 *
	 * One row per check, with its count in it, so nothing has to be matched up
	 * by eye across separate lists.
	 *
	 * Counts come from tab_counts(), the same place the tab picker's badges do, so
	 * this table cannot disagree with the badge or with the report it links to.
	 *
	 * @param  string $page Page slug whose checks are listed.
	 * @return void
	 */
	public static function tab_introduction( string $page = self::PAGE ) {
		$counts = self::tab_counts();
		?>
		<div class="tab-block">
			<p class="lwtv-tools-intro">
				<?php esc_html_e( 'If data gets out of sync or we update things incorrectly, these checkers can help identify those errors before people notice. They run on an automated cycle, each check once a week, to try and catch things early.', 'lwtv-underscores' ); ?>
			</p>

			<div class="lwtv-tools-callout">
				<p><?php esc_html_e( 'When visiting the individual checker, it will show you the status of the last run. To re-run the tool, press the \'Run Scan\' button at the bottom of the page.', 'lwtv-underscores' ); ?></p>
			</div>

			<h2 class="lwtv-tools-subhead"><?php esc_html_e( 'Current Status', 'lwtv-underscores' ); ?></h2>

			<table class="widefat striped lwtv-tools-checkers">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Checker', 'lwtv-underscores' ); ?></th>
						<th scope="col" class="lwtv-tools-checkers__count"><?php esc_html_e( 'Issues Found', 'lwtv-underscores' ); ?></th>
						<th scope="col" class="lwtv-tools-checkers__action">
							<span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lwtv-underscores' ); ?></span>
						</th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( Tool_Pages::for_page( self::TOOL_TABS, $page ) as $tab => $value ) {
						$url    = add_query_arg(
							array(
								'page' => $page,
								'tab'  => 'tab_' . ( $value['tab'] ?? $tab ),
							),
							admin_url( 'admin.php' )
						);
						$count  = $counts[ $tab ]['count'];
						$cached = $counts[ $tab ]['cached'];
						$stored = $counts[ $tab ]['stored'];
						$last   = $counts[ $tab ]['last'];
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url( $url ); ?>" class="lwtv-tools-checkers__name"><?php echo esc_html( $value['name'] ); ?></a>
								<span class="lwtv-tools-checkers__desc"><?php echo esc_html( $value['desc'] ); ?></span>
							</td>
							<td class="lwtv-tools-checkers__count">
								<?php
								// Four states: outstanding, clean, stale (dated), never run.
								// See docs/architecture/validation-screen.md#count-states.
								if ( $count > 0 ) {
									?>
									<span class="lwtv-tools-pill"><?php echo esc_html( (string) $count ); ?></span>
									<?php
								} elseif ( $cached ) {
									?>
									<span class="lwtv-tools-checkers__none" aria-label="<?php esc_attr_e( 'No issues', 'lwtv-underscores' ); ?>">&mdash;</span>
									<?php
								} elseif ( $last ) {
									// `last`, not `stored`, says it has run: a clean
									// run records zero against a real timestamp.
									if ( $stored > 0 ) {
										?>
										<span class="lwtv-tools-pill lwtv-tools-pill--stale"><?php echo esc_html( (string) $stored ); ?></span>
										<?php
									} else {
										?>
										<span class="lwtv-tools-checkers__none">&mdash;</span>
										<?php
									}
									?>
									<span class="lwtv-tools-checkers__asof">
										<?php
										printf(
											/* translators: %s: human-readable time difference, e.g. "3 days". */
											esc_html__( 'as of %s ago', 'lwtv-underscores' ),
											esc_html( human_time_diff( $last ) )
										);
										?>
									</span>
									<?php
								} else {
									?>
									<span class="lwtv-tools-checkers__none"><?php esc_html_e( 'Not run', 'lwtv-underscores' ); ?></span>
									<?php
								}
								?>
							</td>
							<td class="lwtv-tools-checkers__action">
								<a href="<?php echo esc_url( $url ); ?>" class="button button-small"><?php esc_html_e( 'View report', 'lwtv-underscores' ); ?></a>
							</td>
						</tr>
						<?php
					}
					?>
				</tbody>
			</table>

			<?php
			// Echoed: last_run() returns its markup rather than printing it.
			echo wp_kses_post( self::last_run( 'intro' ) );
			?>
		</div>
		<?php
	}
}
