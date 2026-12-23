<?php
/*
 * WP CLI Commands for the Meilisearch prototype.
 *
 * status reads the server and each index (not its version: /version needs a
 * global key, and the indexing key is scoped to this environment's indexes),
 * settings applies the default settings, reindex builds an index, and
 * sync re-syncs everything one post affects, and synonyms and dictionary
 * apply or show the saved synonyms and dictionary. status, settings and reindex take
 * --type=characters|shows|actors|content|all (default characters). Every command names the
 * index and host before it touches anything.
 *
 * The synonyms and dictionary live in an option (edited on Search > Rules and
 * Search > Settings > Dictionary in wp-admin), not in the defaults, so settings and reindex --fresh merge them
 * in, and status checks them against the option.
 */

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

use LWTV\Meilisearch\Build\Dictionary;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Overrides;
use LWTV\Meilisearch\Build\Index_Settings;
use LWTV\Meilisearch\Build\Index_State;
use LWTV\Meilisearch\Build\Search_Rules;
use LWTV\Meilisearch\Build\Settings_Drift;
use LWTV\Meilisearch\Build\Type_Option;
use LWTV\Meilisearch\Client;
use LWTV\Meilisearch\Config;
use LWTV\Meilisearch\Count_Check;
use LWTV\Meilisearch\Index;
use LWTV\Meilisearch\Index_Jobs;
use LWTV\Meilisearch\Index_Settings_Store;
use LWTV\Meilisearch\Indexes;
use LWTV\Meilisearch\Reindexer;
use LWTV\Meilisearch\Search_Log_Masks;
use LWTV\Meilisearch\Search_Log_Store;
use LWTV\Meilisearch\Search_Rules_Store;
use LWTV\Meilisearch\Typo_Store;

/**
 * LezWatch.TV command to manage the Meilisearch indexes.
 */
class WP_CLI_LWTV_Meili {

	/**
	 * Posts per batch.
	 */
	public const BATCH = 500;

	private Config $config;
	private Client $client;
	private Indexes $indexes;
	private Search_Rules_Store $store;
	private Reindexer $reindexer;
	private Index_Settings_Store $index_settings;
	private Typo_Store $typo;
	private Index_Jobs $jobs;

	/**
	 * Show server health and, per index, its document count and whether
	 * its settings match the defaults.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : characters, shows, actors, content, or all. Default characters.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili status
	 *     wp lwtv meili status --type=all
	 *
	 * @subcommand status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function status( $args = array(), $assoc_args = array() ) {
		$this->boot();

		$health = $this->client->health();
		if ( is_wp_error( $health ) ) {
			\WP_CLI::error( 'Server unreachable: ' . $health->get_error_message() );
		}
		\WP_CLI::log( 'Health: ' . (string) ( $health['status'] ?? 'unknown' ) );

		foreach ( $this->selected( $assoc_args ) as $index ) {
			$this->name( $index );

			$stats = $this->client->index_stats( $index->uid() );
			if ( is_wp_error( $stats ) ) {
				\WP_CLI::warning( 'Index stats: ' . $stats->get_error_message() );
				continue;
			}
			\WP_CLI::log( 'Documents: ' . (int) ( $stats['numberOfDocuments'] ?? 0 ) . ( ! empty( $stats['isIndexing'] ) ? ' (indexing)' : '' ) );

			$live = $this->client->get_settings( $index->uid() );
			if ( is_wp_error( $live ) ) {
				\WP_CLI::warning( 'Settings: ' . $live->get_error_message() );
				continue;
			}

			// Synonyms come from the option, checked below; typo tolerance from its own option.
			$state = $this->index_state( $index );
			$drift = Settings_Drift::differs( $state['settings'], $live, $this->typo->payload( $index ) );
			$typo  = in_array( 'typoTolerance', $drift, true );
			$drift = array_values( array_diff( $drift, array( 'typoTolerance' ) ) );

			if ( empty( $drift ) && ! $typo ) {
				\WP_CLI::success( 'Settings match the saved settings.' );
			}
			if ( ! empty( $drift ) ) {
				\WP_CLI::warning( sprintf( 'Settings differ from the saved settings: %s. Run `wp lwtv meili settings --type=%s`.', implode( ', ', $drift ), $index->type() ) );
			}
			if ( $typo ) {
				\WP_CLI::warning( sprintf( 'Typo tolerance differs from Search → Settings → Typo tolerance. Use Apply settings on the Status tab, or run `wp lwtv meili settings --type=%s`.', $index->type() ) );
			}

			$this->report_customised( $state );

			$live_synonyms = is_array( $live['synonyms'] ?? null ) ? $live['synonyms'] : array();
			if ( Search_Rules::same( $live_synonyms, $this->store->synonyms_map() ) ) {
				\WP_CLI::success( 'Synonyms match the Search Synonyms page.' );
			} else {
				\WP_CLI::warning( 'Settings differ from the Search Synonyms page: synonyms. Run `wp lwtv meili synonyms apply`.' );
			}

			$live_dictionary = is_array( $live['dictionary'] ?? null ) ? $live['dictionary'] : array();
			if ( Dictionary::same( $live_dictionary, $this->store->dictionary() ) ) {
				\WP_CLI::success( 'Dictionary matches Search > Settings > Dictionary.' );
			} else {
				\WP_CLI::warning( 'Settings differ from Search > Settings > Dictionary. Run `wp lwtv meili dictionary apply`.' );
			}
		}
	}

	/**
	 * Compare each index's document count with the published posts it
	 * should hold, by the index's own rules (no hidden actors, no
	 * password-protected pages). The daily cron runs the same check.
	 *
	 * A gap no bigger than the posts changed in the last 10 minutes is
	 * allowed: their sync tasks may not have run yet. Exits with an error
	 * when an index drifted, is missing or can't be read.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : characters, shows, actors, content, or all. Default all.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili counts
	 *     wp lwtv meili counts --type=characters
	 *
	 * @subcommand counts
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function counts( $args = array(), $assoc_args = array() ) {
		$this->boot();

		$types  = array_map( static fn( Index $index ): string => $index->type(), $this->selected( $assoc_args + array( 'type' => 'all' ) ) );
		$rows   = ( new Count_Check( $this->indexes, $this->client ) )->run( $types );
		$failed = array();
		foreach ( $rows as $type => $row ) {
			if ( $row['failed'] ) {
				$failed[] = $type;
				\WP_CLI::warning( $row['line'] . ' [' . $row['uid'] . ']' );
			} else {
				\WP_CLI::log( $row['line'] . ' [' . $row['uid'] . ']' );
			}
		}

		if ( ! empty( $failed ) ) {
			\WP_CLI::error( sprintf( 'Index counts off: %s. Run `wp lwtv meili reindex --type=<type>` to rebuild one.', implode( ', ', $failed ) ) );
		}

		$settling = array_filter( $rows, static fn( array $row ): bool => 0 !== (int) ( $row['count']['gap'] ?? 0 ) );
		\WP_CLI::success( empty( $settling ) ? 'Every index matches its published posts.' : 'No index is off by more than its recent edits.' );
	}

	/**
	 * Create an index if it is missing and apply its default settings.
	 *
	 * This is also what switches an index on for an environment: sync never
	 * creates an index.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : characters, shows, actors, content, or all. Default characters.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili settings
	 *     wp lwtv meili settings --type=shows
	 *
	 * @subcommand settings
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function settings( $args = array(), $assoc_args = array() ) {
		$this->boot();
		$selected = $this->selected( $assoc_args );
		$this->refuse_while_jobs( $selected );
		foreach ( $selected as $index ) {
			$this->name( $index );
			$this->apply_settings( $index, false );
			\WP_CLI::success( 'Settings applied.' );
		}
	}

	/**
	 * Build an index from published posts.
	 *
	 * Re-sends every published post, then removes any document whose post
	 * is no longer published (deleted, trashed, unpublished), so a plain
	 * reindex repairs drift without emptying the index.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : characters, shows, actors, content, or all. Default characters.
	 *
	 * [--fresh]
	 * : Delete and recreate the index, and apply settings, first. Also the
	 *   upgrade path after a Meilisearch version change.
	 *
	 * [--batch=<n>]
	 * : Posts per request. Default 500.
	 *
	 * [--dry-run]
	 * : Build documents and print a count and one sample. Sends nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili reindex --dry-run
	 *     wp lwtv meili reindex --type=shows --fresh
	 *     wp lwtv meili reindex --type=content --dry-run
	 *
	 * @subcommand reindex
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function reindex( $args, $assoc_args = array() ) {
		$this->boot();

		$fresh   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'fresh', false );
		$dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$batch   = max( 1, (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'batch', self::BATCH ) );

		$selected = $this->selected( $assoc_args );
		if ( ! $dry_run ) {
			$this->refuse_while_jobs( $selected );
		}
		foreach ( $selected as $index ) {
			$this->name( $index );
			$this->reindex_one( $index, $fresh, $dry_run, $batch );
		}
	}

	/**
	 * Sync one post now: its own document, and every document in every
	 * index that quotes it.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID (character, show, actor, post or page).
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili sync 123
	 *
	 * @subcommand sync
	 *
	 * @param array $args Positional arguments.
	 */
	public function sync( $args ) {
		$this->boot();

		$id = (int) ( $args[0] ?? 0 );
		if ( $id <= 0 ) {
			\WP_CLI::error( 'Give a post ID.' );
		}

		$post_type = get_post_type( $id );
		$failed    = false;

		foreach ( $this->indexes->all() as $index ) {
			$ids = ( false === $post_type ) ? array() : $index->affected_by( (string) $post_type, $id );
			$own = ( false === $post_type || $index->holds( (string) $post_type ) );
			if ( empty( $ids ) && ! $own ) {
				continue;
			}

			$this->name( $index );
			if ( Index_State::EXISTS !== $index->state() ) {
				\WP_CLI::warning( sprintf( 'Skipped: the index is not set up or not reachable. Run `wp lwtv meili settings --type=%s` first.', $index->type() ) );
				continue;
			}

			if ( $own ) {
				\WP_CLI::log( null === $index->document( $id ) ? "Post {$id} is not a published {$index->type()} post: removing its document." : "Indexing post {$id}." );
				$failed = ! $index->sync( $id ) || $failed;
				continue;
			}

			$sent = $index->sync_many( $ids );
			\WP_CLI::log( sprintf( 'Re-sent %d of %d linked document(s).', $sent, count( $ids ) ) );
			$failed = ( $sent < count( $ids ) ) || $failed;
		}

		if ( $failed ) {
			\WP_CLI::error( 'Sync failed for at least one index; see the meilisearch debug log.' );
		}

		\WP_CLI::success( 'Queued on the search server.' );
	}

	/**
	 * Apply or show the Search Synonyms page's synonyms.
	 *
	 * apply re-sends the saved list to every index that exists (for runbooks
	 * and after a restore) and waits for each. show prints the saved list as
	 * JSON. Both cover every index, so --type doesn't apply.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : apply or show.
	 * ---
	 * options:
	 *   - apply
	 *   - show
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili synonyms apply
	 *     wp lwtv meili synonyms show
	 *
	 * @subcommand synonyms
	 *
	 * @param array $args Positional arguments.
	 */
	public function synonyms( $args ) {
		$this->rules_command( (string) ( $args[0] ?? '' ), 'synonyms' );
	}

	/**
	 * Apply or show the saved dictionary (Search > Settings > Dictionary).
	 *
	 * apply re-sends the saved dictionary to every index that exists and
	 * waits for each. Meilisearch reprocesses each index when its dictionary
	 * changes. show prints the saved list as JSON. Both cover every index,
	 * so --type doesn't apply.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : apply or show.
	 * ---
	 * options:
	 *   - apply
	 *   - show
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili dictionary apply
	 *     wp lwtv meili dictionary show
	 *
	 * @subcommand dictionary
	 *
	 * @param array $args Positional arguments.
	 */
	public function dictionary( $args ) {
		$this->rules_command( (string) ( $args[0] ?? '' ), 'dictionary' );
	}

	/**
	 * Show or apply one part of the Search Synonyms page.
	 *
	 * @param string $action apply or show.
	 * @param string $key    synonyms or dictionary.
	 * @return void
	 */
	private function rules_command( string $action, string $key ): void {
		$this->boot();

		if ( 'show' === $action ) {
			\WP_CLI::log( (string) wp_json_encode( $this->store->get()[ $key ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		if ( 'apply' !== $action ) {
			\WP_CLI::error( 'Say apply or show.' );
		}
		$this->refuse_while_jobs( array_values( $this->indexes->all() ) );

		if ( 'dictionary' === $key ) {
			\WP_CLI::log( sprintf( 'Applying %d dictionary term(s) to every set-up index on %s. Each index is reprocessed.', count( $this->store->dictionary() ), $this->config->host() ) );
		} else {
			\WP_CLI::log( sprintf( 'Applying %d synonym key(s) to every set-up index on %s.', count( $this->store->synonyms_map() ), $this->config->host() ) );
		}

		$applied  = $this->store->apply( array( $key ) );
		$deadline = microtime( true ) + 30;
		while ( $this->any_applying( $applied ) && microtime( true ) < $deadline ) {
			usleep( 500000 );
			$applied = $this->store->refresh( $key );
		}

		$failed = false;
		foreach ( $this->indexes->all() as $type => $index ) {
			$status = (string) ( $applied['indexes'][ $type ]['status'] ?? 'not applied' );
			\WP_CLI::log( sprintf( '%s: %s', $index->uid(), $status ) );
			$failed = $failed || ! in_array( $status, array( Search_Rules_Store::OK, Search_Rules_Store::NOT_SET_UP ), true );
		}

		if ( $failed ) {
			\WP_CLI::error( sprintf( 'At least one index did not take the %s.', $key ) );
		}

		\WP_CLI::success( 'dictionary' === $key ? 'Dictionary applied.' : 'Synonyms applied.' );
	}

	/**
	 * Maintain the search analytics log.
	 *
	 * prune deletes rows older than 90 days (the daily cron does this too).
	 * masks rebuilds the list of actors' other names that the log hides, then
	 * always masks any old rows that match (even when the list is unchanged),
	 * and prints only counts: how many names it holds and how many rows it
	 * masked. The names themselves can be dead names and are never printed.
	 * Neither talks to Meilisearch.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : prune or masks.
	 * ---
	 * options:
	 *   - prune
	 *   - masks
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv meili analytics prune
	 *     wp lwtv meili analytics masks
	 *
	 * @subcommand analytics
	 *
	 * @param array $args Positional arguments.
	 */
	public function analytics( $args ) {
		$action = (string) ( $args[0] ?? '' );

		if ( 'prune' === $action ) {
			\WP_CLI::success( sprintf( 'Pruned %d search log rows.', Search_Log_Store::prune( time() ) ) );
			return;
		}

		if ( 'masks' === $action ) {
			Search_Log_Masks::rebuild();
			$names = Search_Log_Masks::names();
			if ( null === $names ) {
				\WP_CLI::error( 'The other-names list could not be built (is ACF active?).' );
			}

			// Always re-mask, even when the list didn't change: this is the
			// recovery for a mask pass that failed. Counts only, never names.
			$masked = Search_Log_Store::mask_existing( $names );
			\WP_CLI::success( sprintf( 'The search log masks %1$d other name(s); %2$d old row(s) masked.', count( $names ), $masked ) );
			return;
		}

		\WP_CLI::error( 'Say prune or masks.' );
	}

	/**
	 * Whether any index is still applying.
	 *
	 * @param array $applied The store's applied value.
	 * @return bool
	 */
	private function any_applying( array $applied ): bool {
		foreach ( (array) ( $applied['indexes'] ?? array() ) as $entry ) {
			if ( Search_Rules_Store::APPLYING === ( $entry['status'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build one index.
	 *
	 * @param Index $index   Index.
	 * @param bool  $fresh   Delete and recreate first.
	 * @param bool  $dry_run Send nothing.
	 * @param int   $batch   Posts per request.
	 * @return void
	 */
	private function reindex_one( Index $index, bool $fresh, bool $dry_run, int $batch ): void {
		$started = microtime( true );

		if ( $fresh && ! $dry_run ) {
			$this->apply_settings( $index, true );
		} elseif ( ! $dry_run ) {
			// Adding documents would create a missing index with default settings.
			$stats = $this->client->index_stats( $index->uid() );
			if ( Index_State::MISSING === Index_State::classify( is_wp_error( $stats ) ? $stats->get_error_message() : null ) ) {
				\WP_CLI::error( sprintf( '%s is not set up on this environment. Run `wp lwtv meili reindex --type=%s --fresh` (or `wp lwtv meili settings --type=%2$s` first).', $index->uid(), $index->type() ) );
			}
		}

		$built     = 0;
		$sample    = null;
		$published = array();
		$page      = 1;

		do {
			$ids   = $this->reindexer->page_ids( $index, $page, $batch );
			$found = count( $ids );

			if ( empty( $ids ) ) {
				break;
			}

			$sent      = $this->reindexer->send_page( $index, $ids, $dry_run );
			$documents = $sent['documents'];
			$published = array_merge( $published, $sent['built'] );
			$built    += count( $documents );
			$sample    = $sample ?? ( $documents[0] ?? null );

			if ( null !== $sent['result'] ) {
				$this->wait( $sent['result'], "batch {$page}" );
			}

			\WP_CLI::log( sprintf( 'Batch %d: %d document(s).', $page, count( $documents ) ) );

			++$page;
			wp_cache_flush_runtime();
		} while ( $found === $batch );

		if ( ! $dry_run && ! $fresh ) {
			$this->prune( $index, $published );
		}

		$elapsed = microtime( true ) - $started;

		if ( $dry_run ) {
			// Only the fields the index returns: an actor's other names stay out of the terminal.
			$shown = null === $sample ? null : ( Index_Settings::displayed( $this->defaults( $index ), array( $sample ) )[0] ?? null );
			\WP_CLI::log( (string) wp_json_encode( $shown, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			\WP_CLI::success( sprintf( 'Dry run: built %d document(s) in %.1fs. Nothing was sent.', $built, $elapsed ) );
			return;
		}

		$stats = $this->client->index_stats( $index->uid() );
		$count = is_wp_error( $stats ) ? 'unknown' : (string) (int) ( $stats['numberOfDocuments'] ?? 0 );

		\WP_CLI::success( sprintf( 'Sent %d document(s); index holds %s. Elapsed %.1fs.', $built, $count, $elapsed ) );
	}

	/**
	 * Delete documents for posts that are no longer published.
	 *
	 * @param Index $index     Index.
	 * @param int[] $published Every post ID this run built a document for.
	 * @return void
	 */
	private function prune( Index $index, array $published ): void {
		$result = $this->reindexer->prune( $index, $published );
		if ( null === $result ) {
			\WP_CLI::warning( 'No published posts found; skipping the stale-document cleanup.' );
			return;
		}

		$hint = sprintf( ' If this says `id` is not filterable, run `wp lwtv meili settings --type=%s` first.', $index->type() );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( 'Stale-document cleanup: ' . $result->get_error_message() . $hint );
		}

		if ( ! isset( $result['taskUid'] ) ) {
			\WP_CLI::error( 'Stale-document cleanup: the server did not return a task to wait for.' );
		}

		$task = $this->client->wait_for_task( (int) $result['taskUid'], 300 );
		if ( is_wp_error( $task ) ) {
			\WP_CLI::error( 'Stale-document cleanup: ' . $task->get_error_message() . $hint );
		}

		\WP_CLI::log( sprintf( 'Removed %d stale document(s).', (int) ( $task['details']['deletedDocuments'] ?? 0 ) ) );
	}

	/**
	 * Read config and set up the client and indexes.
	 *
	 * @return void
	 */
	private function boot(): void {
		$this->config = Config::load();

		if ( ! $this->config->is_configured() ) {
			\WP_CLI::error( 'Meilisearch is not configured. Missing in wp-config.php: ' . implode( ', ', $this->config->missing() ) );
		}

		$this->client         = new Client( $this->config );
		$this->indexes        = new Indexes( $this->client, $this->config );
		$this->index_settings = new Index_Settings_Store();
		$this->store          = new Search_Rules_Store( $this->indexes, $this->client, $this->index_settings );
		$this->typo           = new Typo_Store( $this->index_settings );
		$this->reindexer      = new Reindexer( $this->client, $this->store, $this->typo, $this->index_settings );
		$this->jobs           = new Index_Jobs( $this->indexes, $this->client, $this->reindexer );
	}

	/**
	 * Stop if a Search Settings job holds any of these indexes, so the CLI
	 * never deletes, recreates or rewrites an index under a running job.
	 *
	 * @param Index[] $indexes Indexes the command would touch.
	 * @return void
	 */
	private function refuse_while_jobs( array $indexes ): void {
		foreach ( $indexes as $index ) {
			// An Apply finishes only when its task is checked; check it now.
			$this->jobs->refresh( $index->type() );
			$job = $this->jobs->running( $index->type() );
			if ( null !== $job ) {
				\WP_CLI::error( sprintf( 'A %s job is running on %s (started %s). Cancel it on Search → Settings, or wait.', (string) $job['kind'], $index->uid(), wp_date( 'Y-m-d H:i', (int) $job['started'] ) ) );
			}
		}
	}

	/**
	 * The indexes --type selects.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return Index[]
	 */
	private function selected( array $assoc_args ): array {
		try {
			$types = Type_Option::parse( isset( $assoc_args['type'] ) ? (string) $assoc_args['type'] : null, $this->indexes->types() );
		} catch ( \InvalidArgumentException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		return array_values( array_filter( array_map( array( $this->indexes, 'get' ), $types ) ) );
	}

	/**
	 * Say which index and host a command is about to touch.
	 *
	 * @param Index $index Index.
	 * @return void
	 */
	private function name( Index $index ): void {
		\WP_CLI::log( sprintf( 'Index: %s on %s', $index->uid(), $this->config->host() ) );
	}

	/**
	 * An index's settings in effect (defaults plus saved overrides), and what is customised.
	 *
	 * @param Index $index Index.
	 * @return array An Index_Settings_Store::state() result.
	 */
	private function index_state( Index $index ): array {
		try {
			return $this->index_settings->state( $index );
		} catch ( \InvalidArgumentException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * Print which settings an admin has customised, and warn about stale or unused ones.
	 *
	 * @param array $state An Index_Settings_Store::state() result.
	 * @return void
	 */
	private function report_customised( array $state ): void {
		$label = static fn( string $key ): string => Index_Overrides::LABELS[ $key ] ?? $key;

		\WP_CLI::log( 'Customised: ' . ( empty( $state['customised'] ) ? 'none' : implode( ', ', array_map( $label, $state['customised'] ) ) ) );

		foreach ( $state['stale'] as $key ) {
			\WP_CLI::warning( sprintf( '%s: the default changed since this was customised. Review it in Search → Settings → Ranking & fields.', $label( $key ) ) );
		}
		foreach ( $state['invalid'] as $key ) {
			\WP_CLI::warning( sprintf( '%s: the saved value isn\'t in use. Review it in Search → Settings → Ranking & fields.', $label( $key ) ) );
		}
	}

	/**
	 * An index's built-in default settings.
	 *
	 * @param Index $index Index.
	 * @return array
	 */
	private function defaults( Index $index ): array {
		try {
			return Index_Defaults::for( $index->type() );
		} catch ( \InvalidArgumentException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * Optionally delete the index, create it if missing, and apply settings:
	 * the defaults plus the Search Synonyms page's synonyms, so this never
	 * wipes them.
	 *
	 * @param Index $index Index.
	 * @param bool  $fresh Delete first.
	 * @return void
	 */
	private function apply_settings( Index $index, bool $fresh ): void {
		$uid      = $index->uid();
		$settings = array();
		try {
			$settings = $this->reindexer->settings_payload( $index );
		} catch ( \InvalidArgumentException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		if ( $fresh ) {
			$deleted = $this->client->delete_index( $uid );
			if ( ! $this->is_missing_index( $deleted ) ) {
				$this->wait( $deleted, 'delete index', true );
			}
			$index->forget_state();
			\WP_CLI::log( "Deleted {$uid} (if it existed)." );
		}

		if ( $this->is_missing_index( $this->client->index_stats( $uid ) ) ) {
			$this->wait( $this->client->create_index( $uid, Index_Settings::PRIMARY_KEY ), 'create index' );
			$index->forget_state();
			\WP_CLI::log( "Created {$uid}." );
		}

		$this->wait( $this->client->update_settings( $uid, $settings ), 'update settings' );
	}

	/**
	 * Whether a response or task says the index does not exist.
	 *
	 * @param array|\WP_Error $result Client result.
	 * @return bool
	 */
	private function is_missing_index( $result ): bool {
		return is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'index_not_found' );
	}

	/**
	 * Wait for the task a call returned; stop on any error.
	 *
	 * @param array|\WP_Error $result       Client result holding a taskUid.
	 * @param string          $label        What the task was, for messages.
	 * @param bool            $allow_absent Treat index_not_found as done.
	 * @return void
	 */
	private function wait( $result, string $label, bool $allow_absent = false ): void {
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( "{$label}: " . $result->get_error_message() );
		}

		if ( ! isset( $result['taskUid'] ) ) {
			\WP_CLI::error( "{$label}: the server did not return a task to wait for." );
		}

		$task = $this->client->wait_for_task( (int) $result['taskUid'], 300 );
		if ( is_wp_error( $task ) && ! ( $allow_absent && $this->is_missing_index( $task ) ) ) {
			\WP_CLI::error( "{$label}: " . $task->get_error_message() );
		}
	}
}

\WP_CLI::add_command( 'lwtv meili', 'WP_CLI_LWTV_Meili' );
