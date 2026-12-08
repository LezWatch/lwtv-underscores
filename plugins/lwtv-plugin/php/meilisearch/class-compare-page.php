<?php
/**
 * Name: Compare Page
 * Description: Admin tool showing Meilisearch, WordPress and (while it's active) SearchWP results side by side.
 *
 * Meilisearch is queried from the browser with the public search key, as the
 * site's own search does. WordPress runs its own search (WP_Query with `s`)
 * on the index's post types through a read-only REST route, which is what the
 * site falls back to when Meilisearch is off. SearchWP, while its plugin is
 * active, runs its engine of the same name (`characters`, `shows`, `actors`;
 * content has no engine of its own, so it runs `default` and keeps the posts
 * and pages) through a second route. Its column and route come out when
 * SearchWP is deleted: see docs/runbooks/retiring-searchwp.md.
 *
 * Both server-side columns go through one helper that runs the search, builds
 * the index's documents and cuts them with Build\Compare_Search::cut(), so an
 * actor's other names and a post's body never reach the browser. The
 * indexing key never leaves PHP.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Meilisearch\Build\Compare_Search;
use LWTV\_Components\Meilisearch;
use LWTV\Rest_API\Schemas\Admin_Schema;

class Compare_Page {

	const SLUG       = 'lwtv_meili_compare';
	const CAPABILITY = 'manage_options';
	const LIMIT      = Compare_Search::LIMIT;

	private Config $config;
	private Indexes $indexes;

	/**
	 * @param Config  $config  Connection settings.
	 * @param Indexes $indexes Every index, used to describe WordPress and SearchWP hits.
	 */
	public function __construct( Config $config, Indexes $indexes ) {
		$this->config  = $config;
		$this->indexes = $indexes;
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Settings (20), Synonyms (21) and MS Logs (22), so Compare is listed last.
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 23 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
	}

	/**
	 * Add the page under the Search menu, labelled Compare.
	 *
	 * @return void
	 */
	public function admin_menu(): void {
		add_submenu_page( Search_Menu::PARENT, __( 'Search Compare', 'lwtv-underscores' ), __( 'Compare', 'lwtv-underscores' ), self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Whether SearchWP is active, so its column is drawn.
	 *
	 * @return bool
	 */
	private function searchwp_active(): bool {
		return class_exists( '\SearchWP\Query' );
	}

	/**
	 * The columns to draw, with their headings and (for the server-side
	 * ones) their REST routes.
	 *
	 * @return array<string, array{label:string, route:string}>
	 */
	private function columns(): array {
		$labels = array(
			'meilisearch' => __( 'Meilisearch', 'lwtv-underscores' ),
			'wordpress'   => __( 'WordPress', 'lwtv-underscores' ),
			'searchwp'    => __( 'SearchWP', 'lwtv-underscores' ),
		);

		$columns = array();
		foreach ( Compare_Search::columns( $this->searchwp_active() ) as $column ) {
			$columns[ $column ] = array(
				'label' => $labels[ $column ],
				'route' => 'meilisearch' === $column ? '' : '/' . Meilisearch::API_VERSION . '/meili-compare/' . $column,
			);
		}

		return $columns;
	}

	/**
	 * Load the script and layout on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( false === strpos( (string) $hook_suffix, self::SLUG ) ) {
			return;
		}

		$path    = __DIR__ . '/assets/compare.js';
		$version = (string) filemtime( $path );
		wp_register_style( 'lwtv-meili-compare', false, array(), $version );
		wp_enqueue_style( 'lwtv-meili-compare' );
		wp_add_inline_style( 'lwtv-meili-compare', $this->css() );
		wp_enqueue_script( 'lwtv-meili-compare', LWTV_PLUGIN_URL . '/php/meilisearch/assets/compare.js', array( 'wp-api-fetch' ), $version, true );
		wp_localize_script(
			'lwtv-meili-compare',
			'lwtvMeiliCompare',
			array(
				'url'       => $this->config->url(),
				'types'     => $this->types(),
				// Never the indexing key: a search key equal to it stays server-side.
				'searchKey' => $this->config->search_key_is_public() ? $this->config->search_key() : '',
				'columns'   => $this->columns(),
				'limit'     => self::LIMIT,
				'labels'    => array(
					'noResults' => __( 'No results.', 'lwtv-underscores' ),
					'error'     => __( 'Request failed:', 'lwtv-underscores' ),
					/* translators: %d: number of results. */
					'results'   => __( '%d results', 'lwtv-underscores' ),
					/* translators: %d: number of results. */
					'result'    => __( '%d result', 'lwtv-underscores' ),
					'ms'        => __( 'ms round trip', 'lwtv-underscores' ),
					'server'    => __( 'ms on the server', 'lwtv-underscores' ),
					'notSetUp'  => __( 'Index not set up on this environment.', 'lwtv-underscores' ),
					'noKey'     => __( 'The search key is missing or the same as the indexing key, so the browser can\'t search. Set LWTV_MEILI_SEARCH_KEY to a search-only key.', 'lwtv-underscores' ),
					'worthIt'   => __( 'Worth It:', 'lwtv-underscores' ),
					'score'     => __( 'Score:', 'lwtv-underscores' ),
					'queer'     => __( 'Queer', 'lwtv-underscores' ),
				),
			)
		);
	}

	/**
	 * Column layout: side by side where they fit, stacked at phone width.
	 * Colours come from WordPress's own .card, so every admin colour scheme
	 * applies unchanged.
	 *
	 * @return string
	 */
	private function css(): string {
		return '.lwtv-compare__types label{display:inline-block;margin:0 1rem .5rem 0}'
			. '.lwtv-compare__q{width:100%;max-width:32rem}'
			. '.lwtv-compare__columns{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:1rem;margin-top:1rem}'
			. '.lwtv-compare__column.card{max-width:none;min-width:0;margin:0;padding:.75rem 1rem}'
			. '.lwtv-compare__column h2{margin:0 0 .25rem;font-size:1.125rem}'
			. '.lwtv-compare__meta{display:block;min-height:1.5em;margin:0 0 .5rem;font-size:.8125rem}'
			. '.lwtv-compare__column ol{margin:0 0 0 1.5rem;overflow-wrap:anywhere}'
			. '.lwtv-compare__column li{margin-bottom:.5rem}';
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap lwtv-compare">
			<h1><?php esc_html_e( 'Search Compare', 'lwtv-underscores' ); ?></h1>
			<p>
				<?php
				if ( $this->searchwp_active() ) {
					esc_html_e( 'Runs one search through Meilisearch, WordPress\'s own search and SearchWP, and shows each one\'s top results, count and time side by side.', 'lwtv-underscores' );
				} else {
					esc_html_e( 'Runs one search through Meilisearch and WordPress\'s own search (what the site falls back to when Meilisearch is off), and shows each one\'s top results, count and time side by side.', 'lwtv-underscores' );
				}
				?>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: 1: Meilisearch index names, 2: number of results per column. */
					esc_html__( 'Indexes: %1$s. Up to %2$d results per column, published posts only, showing only the fields the public search key can read.', 'lwtv-underscores' ),
					implode( ', ', array_map( fn( $index ) => '<code>' . esc_html( $index->uid() ) . '</code>', $this->indexes->all() ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each uid is escaped above.
					(int) self::LIMIT
				);
				?>
			</p>
			<fieldset class="lwtv-compare__types">
				<legend class="screen-reader-text"><?php esc_html_e( 'What to search', 'lwtv-underscores' ); ?></legend>
				<?php foreach ( $this->indexes->all() as $type => $index ) : ?>
					<label>
						<input type="radio" name="lwtv-meili-type" value="<?php echo esc_attr( $type ); ?>" <?php checked( 'characters', $type ); ?> />
						<?php echo esc_html( $index->label() ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p>
				<label for="lwtv-meili-q" class="screen-reader-text"><?php esc_html_e( 'Search', 'lwtv-underscores' ); ?></label>
				<input type="search" id="lwtv-meili-q" class="lwtv-compare__q" autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. Mel from Slo-Pitch', 'lwtv-underscores' ); ?>" />
			</p>
			<div class="lwtv-compare__columns">
				<?php foreach ( $this->columns() as $column => $info ) : ?>
					<section class="card lwtv-compare__column" data-column="<?php echo esc_attr( $column ); ?>" aria-labelledby="lwtv-compare-<?php echo esc_attr( $column ); ?>">
						<h2 id="lwtv-compare-<?php echo esc_attr( $column ); ?>"><?php echo esc_html( $info['label'] ); ?></h2>
						<small class="lwtv-compare__meta" aria-live="polite"></small>
						<ol class="lwtv-compare__results"></ol>
					</section>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Per index type: the Meilisearch uid and a label, for the browser.
	 *
	 * @return array<string, array{index:string, label:string}>
	 */
	private function types(): array {
		$types = array();
		foreach ( $this->indexes->all() as $type => $index ) {
			$types[ $type ] = array(
				'index' => $index->uid(),
				'label' => $index->label(),
			);
		}

		return $types;
	}

	/**
	 * Register the WordPress and SearchWP routes. Both read only.
	 *
	 * @return void
	 */
	public function rest_api_init(): void {
		$route = array(
			'methods'             => 'GET',
			'permission_callback' => fn() => current_user_can( self::CAPABILITY ),
			'show_in_index'       => false,
			'args'                => array(
				'q'    => array(
					'description'       => __( 'The search to run.', 'lwtv-underscores' ),
					'required'          => true,
					'type'              => 'string',
					'minLength'         => 1,
					'sanitize_callback' => 'sanitize_text_field',
					'validate_callback' => fn( $value ) => is_string( $value ) && '' !== trim( $value ),
				),
				'type' => array(
					'description' => __( 'Index type to compare.', 'lwtv-underscores' ),
					'type'        => 'string',
					'enum'        => $this->indexes->types(),
					'default'     => 'characters',
				),
			),
		);

		register_rest_route(
			Meilisearch::API_VERSION,
			'/meili-compare/wordpress',
			array(
				array_merge( $route, array( 'callback' => array( $this, 'wordpress_results' ) ) ),
				'schema' => array( Admin_Schema::class, 'compare' ),
			)
		);

		// SearchWP: delete with the plugin (docs/runbooks/retiring-searchwp.md).
		register_rest_route(
			Meilisearch::API_VERSION,
			'/meili-compare/searchwp',
			array(
				array_merge( $route, array( 'callback' => array( $this, 'searchwp_results' ) ) ),
				'schema' => array( Admin_Schema::class, 'compare' ),
			)
		);
	}

	/**
	 * Run WordPress's own search on the index's post types for a term.
	 *
	 * A secondary WP_Query, so the search page's and SearchWP's main-query
	 * hooks leave it alone: this is the search the site falls back to.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function wordpress_results( \WP_REST_Request $request ): \WP_REST_Response {
		$index = $this->index( $request );
		$args  = Compare_Search::query_args( $index->post_types(), (string) $request->get_param( 'q' ), self::LIMIT );

		return $this->results(
			$index,
			function () use ( $args ) {
				return empty( $args ) ? array() : ( new \WP_Query( $args ) )->posts;
			}
		);
	}

	/**
	 * Run the SearchWP engine named like the index type for a term.
	 *
	 * SearchWP: delete with the plugin (docs/runbooks/retiring-searchwp.md).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function searchwp_results( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->searchwp_active() ) {
			return new \WP_REST_Response(
				array(
					'hits' => array(),
					'ms'   => 0,
					'note' => __( 'SearchWP is not active.', 'lwtv-underscores' ),
				)
			);
		}

		$index = $this->index( $request );
		$term  = (string) $request->get_param( 'q' );

		return $this->results(
			$index,
			function () use ( $index, $term ) {
				// Repeated here so PHPStan, which can't see the plugin, narrows on it.
				if ( ! class_exists( '\SearchWP\Query' ) ) {
					return array();
				}

				$query = new \SearchWP\Query(
					$term,
					array(
						'engine'   => $index->searchwp_engine(),
						'fields'   => 'ids',
						'per_page' => self::LIMIT,
						'page'     => 1,
					)
				);

				return $query->get_results();
			}
		);
	}

	/**
	 * The index a request names, or characters.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return Index
	 */
	private function index( \WP_REST_Request $request ): Index {
		$index = $this->indexes->get( (string) $request->get_param( 'type' ) ) ?? $this->indexes->get( 'characters' );
		if ( null === $index ) {
			// The registry always holds characters; this only guards a broken registry.
			throw new \LogicException( 'No characters index registered.' );
		}

		return $index;
	}

	/**
	 * The one way a server-side column answers: time the search, build its
	 * hits' documents (published only) and cut them to what the search key
	 * could read.
	 *
	 * @param Index    $index  Index the hits belong to.
	 * @param callable $search Returns post IDs in rank order.
	 * @return \WP_REST_Response
	 */
	private function results( Index $index, callable $search ): \WP_REST_Response {
		$started = microtime( true );
		$ids     = array_map( 'intval', (array) $search() );
		$ms      = (int) round( ( microtime( true ) - $started ) * 1000 );
		$hits    = Compare_Search::cut( $index->type(), $index->documents( $ids ) );

		return new \WP_REST_Response(
			array(
				'hits' => array_slice( $hits, 0, self::LIMIT ),
				'ms'   => $ms,
			)
		);
	}
}
