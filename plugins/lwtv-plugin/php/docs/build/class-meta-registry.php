<?php
/**
 * Meta the code writes itself: not ACF fields, so not in acf-json.
 *
 * KEYS are documented on the Data Architecture page, under each post type's
 * "Auto-populated" table. INTERNAL keys are bookkeeping (lookup timestamps,
 * locks, search helpers): acknowledged here so the drift test passes, but left
 * off the page.
 *
 * tests/unit/Docs/MetaRegistryTest.php scans the plugin for
 * update_post_meta / add_post_meta / update_term_meta / add_term_meta calls
 * with a literal key, and fails on any key that is not an ACF field and not
 * listed here. Keys written through a class constant or built at runtime are
 * invisible to that scan, so they are listed here by hand: when you add one,
 * add it here too.
 *
 * Pure. See docs/operations/data-architecture-docs.md.
 *
 * @package LWTV
 */

namespace LWTV\Docs\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meta_Registry {

	/**
	 * Documented auto-populated meta: key => post types, label, description, writer.
	 *
	 * Writer is the class (under LWTV\) or command that writes the value.
	 */
	const KEYS = array(
		// Shows.
		'lezshows_char_count'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character Count',
			'description' => 'Number of characters on the show. Must stay a single number, not an array (see the warning in CPTs\\Shows\\Calculations).',
			'writer'      => 'CPTs\Shows\Calculations, Theme\Show_Characters',
		),
		'lezshows_dead_count'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Dead Character Count',
			'description' => 'Number of dead characters on the show.',
			'writer'      => 'CPTs\Shows\Calculations, Theme\Show_Characters',
		),
		'lezshows_queer_irl_count'           => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Queer IRL Count',
			'description' => 'Characters whose first-billed actor is queer. See docs/scoring/show-score.md.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_char_list'                 => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character List',
			'description' => 'Array of the character post IDs on the show.',
			'writer'      => 'Theme\Show_Characters',
		),
		'lezshows_char_roles'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character Roles',
			'description' => 'Array of character counts by type (regular, recurring, guest).',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_char_gender'               => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character Genders',
			'description' => 'Array of character counts by `lez_gender` term slug. Key built at runtime as lezshows_char_{taxonomy}.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_char_sexuality'            => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character Sexualities',
			'description' => 'Array of character counts by `lez_sexuality` term slug. Key built at runtime as lezshows_char_{taxonomy}.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_char_romantic'             => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Character Romantic Orientations',
			'description' => 'Array of character counts by `lez_romantic` term slug. Key built at runtime as lezshows_char_{taxonomy}.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_the_score'                 => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Show Score',
			'description' => 'Average of the four score components, clamped to 0–100. What everything reads. See docs/scoring/show-score.md.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_the_score_uncapped'        => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Show Score (uncapped)',
			'description' => 'The same average before clamping. Used to break ties at the top.',
			'writer'      => 'CPTs\Shows\Calculations',
		),
		'lezshows_on_air'                    => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'On Air',
			'description' => 'yes or no, from the air dates.',
			'writer'      => 'CPTs\Shows\Calculations, Debugger\OnAir',
		),
		'lezshows_3rd_scores'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Third-Party Scores',
			'description' => 'Array of scores from TMDB and TVMaze.',
			'writer'      => '_Components\Grading',
		),
		'lezshows_airdates'                  => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Air Dates (legacy)',
			'description' => 'Array of start and finish, kept in step with the two Air Dates fields on save for older readers.',
			'writer'      => 'Plugins\ACF',
		),
		'lezshows_tvmaze_id'                 => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'TVMaze ID',
			'description' => 'TVMaze show ID found by lookup. `lezshows_tvmaze_id_manual` overrides it.',
			'writer'      => 'Calendar\TVMaze, wp lwtv tvmaze',
		),
		'lezshows_tvmaze_timezone'           => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'TVMaze Timezone',
			'description' => 'Timezone of the show\'s network on TVMaze, so calendar times are right without asking TVMaze again.',
			'writer'      => 'Calendar\TVMaze',
		),
		'lezshows_aired_years'               => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Aired Years',
			'description' => 'Calendar years the show actually aired, from TVMaze season dates. Read by the longevity character score.',
			'writer'      => 'wp lwtv tvmaze',
		),
		'lezshows_tmdb_id'                   => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'TMDB ID',
			'description' => 'TMDB TV ID found by lookup.',
			'writer'      => 'Schedulers\TMDB_Task, Schedulers\TMDB_Batch_Task, wp lwtv tmdb',
		),
		'lezshows_watch_providers'           => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Watch Providers',
			'description' => 'JSON of TMDB streaming providers per country. See docs/architecture/watch-providers.md.',
			'writer'      => 'Schedulers\Watch_Providers_Task',
		),
		'lezshows_viewer_score'              => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score',
			'description' => 'Average viewer rating, 1 to 5, from the PWA. Only set at or above the Minimum viewer ratings setting. Sent in the app catalogue. See docs/superpowers/specs/2026-12-18-viewer-score-ingest-design.md.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_votes'              => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Votes',
			'description' => 'How many viewer ratings lezshows_viewer_score is from. Set and cleared with it.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_low'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Votes, Low',
			'description' => 'Viewer ratings of 1 or 2 (Hate, Dislike). Editors only; never in the app catalogue.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_high'               => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Votes, High',
			'description' => 'Viewer ratings of 4 or 5 (Like, Love). Editors only; never in the app catalogue.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_controversial'      => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Controversial',
			'description' => '1 when at least 30% of viewer ratings are low and at least 30% are high. Editors only until an administrator makes it public; never in the app catalogue.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_held'               => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Held',
			'description' => 'A new viewer score the hold guard kept back for an editor: score, votes, pull, was_score, was_votes. Cleared when approved or when a later pull publishes. Editors only. See docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.',
			'writer'      => 'Schedulers\Viewer_Score_Task',
		),
		'lezshows_viewer_hold_delta'         => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Hold Amount',
			'description' => 'This show\'s own hold amount, 0.1 to 4.0, overriding the PWA Settings default. Administrators only.',
			'writer'      => 'Admin_Menu\Viewer_Score_Review',
		),
		'lezshows_viewer_hold_votes'         => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Hold Vote Limit',
			'description' => 'This show\'s own vote limit: scores are held only below it, and 0 never holds. Administrators only.',
			'writer'      => 'Admin_Menu\Viewer_Score_Review',
		),
		'lezshows_viewer_split_public'       => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Controversial Public',
			'description' => '1 when an administrator has made this show\'s controversial flag public on its page.',
			'writer'      => 'Admin_Menu\Viewer_Score_Review',
		),
		'lezshows_viewer_log'                => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'Viewer Score Log',
			'description' => 'One row per approval, threshold change or switch flip: time, user, action, old, new and pull. The newest 50 are kept.',
			'writer'      => 'Admin_Menu\Viewer_Score_Review',
		),
		'lezshows_imdb_canonical'            => array(
			'post_types'  => array( 'post_type_shows' ),
			'label'       => 'IMDb ID (canonical)',
			'description' => 'The IMDb ID an outside source resolves ours to, when it differs. Deleted when they match. See docs/integrations/imdb.md.',
			'writer'      => 'Schedulers\Imdb_Verify_Task',
		),
		'lwtv_has_new_char'                  => array(
			'post_types'  => array( 'post_type_shows', 'post_type_actors' ),
			'label'       => 'New Character Flag',
			'description' => 'Set when a linked character is saved, cleared when one is deleted. With Characters Last Updated, marks the post as having new characters for 24 hours.',
			'writer'      => 'CPTs\Characters',
		),
		'lwtv_characters_last_updated'       => array(
			'post_types'  => array( 'post_type_shows', 'post_type_actors' ),
			'label'       => 'Characters Last Updated',
			'description' => 'Unix time a linked character was last saved.',
			'writer'      => 'CPTs\Characters',
		),

		// Characters.
		'lezchars_last_death'                => array(
			'post_types'  => array( 'post_type_characters' ),
			'label'       => 'Last Death',
			'description' => 'Most recent date in Date(s) of Death, as Y-m-d. Deleted when there is none, so death sorting skips the character.',
			'writer'      => 'CPTs\Characters\Calculations',
		),
		'lezchars_audit_ignore'              => array(
			'post_types'  => array( 'post_type_characters' ),
			'label'       => 'Audit Acknowledgements',
			'description' => 'Audit findings an editor acknowledged for this character, so they stop being reported.',
			'writer'      => 'Debugger\Audit',
		),

		// Actors.
		'lezactors_char_count'               => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Character Count',
			'description' => 'Number of characters the actor plays.',
			'writer'      => 'CPTs\Actors\Calculations, Theme\Actor_Characters',
		),
		'lezactors_dead_count'               => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Dead Character Count',
			'description' => 'Number of those characters who are dead.',
			'writer'      => 'CPTs\Actors\Calculations, Theme\Actor_Characters',
		),
		'lezactors_char_list'                => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Character List',
			'description' => 'Array keyed by character ID: id, title, url and show appearances.',
			'writer'      => 'Theme\Actor_Characters',
		),
		'lezactors_dead_list'                => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Dead Character List',
			'description' => 'Array keyed by character ID of the dead ones: id, title, url.',
			'writer'      => 'Theme\Actor_Characters',
		),
		'lezactors_queer'                    => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Is Queer',
			'description' => 'Whether the actor counts as queer, from Queeries\Is_Actor_Queer.',
			'writer'      => 'CPTs\Actors\Calculations',
		),
		'lezactors_saved_wikidata'           => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Saved WikiData Comparison',
			'description' => 'Our values beside WikiData\'s, per item, from the last WikiData check.',
			'writer'      => 'Debugger\Actors',
		),
		'lezactors_wikidata_qid_source'      => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'WikiData QID Source',
			'description' => 'Where the WikiData ID came from: manual, imdb, name or legacy.',
			'writer'      => 'Wikidata\Identity, Plugins\ACF',
		),
		'lezactors_tmdb_id'                  => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'TMDB ID',
			'description' => 'TMDB person ID found by lookup.',
			'writer'      => 'Schedulers\TMDB_Task, Schedulers\TMDB_Batch_Task, wp lwtv tmdb',
		),
		'lezactors_imdb_canonical'           => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'IMDb ID (canonical)',
			'description' => 'The IMDb ID an outside source resolves ours to, when it differs. Deleted when they match. See docs/integrations/imdb.md.',
			'writer'      => 'Schedulers\Imdb_Verify_Task',
		),
		'lezactors_make_option_private_date' => array(
			'post_types'  => array( 'post_type_actors' ),
			'label'       => 'Made Private On',
			'description' => 'Date (Y-m-d) the privacy options were first set.',
			'writer'      => 'CPTs\Actors\Privacy',
		),

		// Media.
		'lwtv_attribution'                   => array(
			'post_types'  => array( 'attachment' ),
			'label'       => 'Attribution',
			'description' => 'Image credit, typed into the media modal (not an ACF field).',
			'writer'      => '_Components\Features',
		),
		'lwtv_ai_signals'                    => array(
			'post_types'  => array( 'attachment' ),
			'label'       => 'AI Signals',
			'description' => "AI-generation evidence read from the uploaded file's metadata. Absent when none was found.",
			'writer'      => 'Media\Ai_Check',
		),
		'lwtv_ai_answer'                     => array(
			'post_types'  => array( 'attachment' ),
			'label'       => 'Is AI?',
			'description' => "The editor's answer: yes, no or unsure.",
			'writer'      => 'Media\Ai_Check',
		),
		'lwtv_ai_answered_by'                => array(
			'post_types'  => array( 'attachment' ),
			'label'       => 'AI Answered By',
			'description' => 'User ID of whoever last changed the answer.',
			'writer'      => 'Media\Ai_Check',
		),
		'lwtv_ai_answered_at'                => array(
			'post_types'  => array( 'attachment' ),
			'label'       => 'AI Answered At',
			'description' => 'Unix time the answer last changed.',
			'writer'      => 'Media\Ai_Check',
		),
	);

	/**
	 * Bookkeeping keys, not documented on the page: key => why it exists.
	 */
	const INTERNAL = array(
		'lezshows_tvmaze_checked'          => 'Unix time of the last TVMaze lookup attempt, so "nothing found" differs from "never asked".',
		'lezshows_tmdb_checked'            => 'Unix time of the last TMDB lookup attempt.',
		'lezshows_watch_providers_checked' => 'Unix time of the last TMDB watch-providers answer, empty answers included.',
		'lezactors_tmdb_checked'           => 'Unix time of the last TMDB lookup attempt.',
		'lezactors_wikidata_checked'       => 'Unix time of the last WikiData lookup attempt.',
		'lezactors_name_key'               => 'Comparable name keys for duplicate detection, one row per reading of the name.',
		'lezactors_name_key_ends'          => 'Looser first-and-last-part name key for duplicate detection.',
		'lwtv_of_the_day'                  => 'Unix time after which the post can be Of the Day again.',
		'lwtv_was_last_otd'                => 'Unix time the post was last Of the Day.',
		'lwtv_last_postiz_post'            => 'Unix time Of the Day was last sent to Postiz for this post.',
		'lwtv_postiz_announced'            => 'Unix time the post or show was announced on Postiz; doubles as a lock.',
	);

	/**
	 * Whether a key is documented or internal.
	 *
	 * @param string $key Meta key.
	 *
	 * @return bool
	 */
	public static function knows( string $key ): bool {
		return isset( self::KEYS[ $key ] ) || isset( self::INTERNAL[ $key ] );
	}

	/**
	 * Documented keys as rows for Format\Markdown, one per post type.
	 *
	 * @return array List of key, post_type, label, description, writer.
	 */
	public static function rows(): array {
		$rows = array();
		foreach ( self::KEYS as $key => $entry ) {
			foreach ( $entry['post_types'] as $post_type ) {
				$rows[] = array(
					'key'         => $key,
					'post_type'   => $post_type,
					'label'       => $entry['label'],
					'description' => $entry['description'],
					'writer'      => $entry['writer'],
				);
			}
		}
		return $rows;
	}

	/**
	 * Meta keys written by literal name in PHP source.
	 *
	 * Matches update_/add_ post/term meta calls whose second argument is a
	 * plain quoted string and nothing else. A constant, a concatenation or an
	 * interpolated string isn't a literal, and is skipped.
	 *
	 * @param string $source PHP source.
	 *
	 * @return array Keys, in order of first appearance.
	 */
	public static function literal_keys( string $source ): array {
		preg_match_all(
			'/\b(?:update|add)_(?:post|term)_meta\(\s*[^,;]+?,\s*([\'"])([A-Za-z0-9_]+)\1\s*,/',
			$source,
			$matches
		);
		return array_values( array_unique( $matches[2] ) );
	}
}
