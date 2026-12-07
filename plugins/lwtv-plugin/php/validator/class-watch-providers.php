<?php
/*
 * Validation: Watch Providers For LezWatch.TV
 *
 * Hosts with no provider term (a stored worklist, fixable here) and hosts
 * claimed by two terms (read live, report only). A tab on the admin-only
 * Watch Data Check page.
 * See docs/architecture/watch-providers.md#watch-providers-tab.
 */

namespace LWTV\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Helpers\Admin_Notice;
use LWTV\Admin_Menu\Watch_Data_Check;
use LWTV\CPTs\Shows\Watching\Watch_Host_Names;
use LWTV\CPTs\Shows\Watching\Watch_Hosts;
use LWTV\CPTs\Shows\Watching\Watch_Term_Match;
use LWTV\Debugger\Findings_Store;
use LWTV\Theme\Ways_To_Watch as Theme_Ways_To_Watch;

class Watch_Providers {

	/**
	 * admin-post actions.
	 */
	const ACTION_CREATE = 'lwtv_watch_create_term';
	const ACTION_ASSIGN = 'lwtv_watch_assign_term';
	const ACTION_LOOKUP = 'lwtv_watch_lookup_names';

	/**
	 * Nonce for the scan form.
	 *
	 * Spelled out rather than derived, but deliberately identical to what
	 * Validator\Report builds from a tab slug ('run_' . $tab . '_clicked'), so
	 * this tab's scan form is indistinguishable from the other ten.
	 */
	const NONCE = 'run_watch_providers_clicked';

	/**
	 * Transient prefix for one-shot admin notices, per user.
	 */
	const NOTICE_PREFIX = 'lwtv_watch_notice_';

	/**
	 * Capability for the tab and every admin-post action on it.
	 *
	 * Admins only: these actions create and assign provider terms. Editors have
	 * manage_categories, so that was not enough. Checked in each handler as
	 * well as on the page, because a POST to admin-post.php never sees the menu.
	 */
	const CAP_MANAGE = Watch_Data_Check::CAPABILITY;

	/**
	 * Hook the admin-post handlers.
	 *
	 * Must be called from somewhere that runs on *every* admin request.
	 * Admin_Menu\Validation::init() will not do -- it fires on `admin_menu`,
	 * which admin-post.php never triggers.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_' . self::ACTION_CREATE, array( $this, 'handle_create' ) );
		add_action( 'admin_post_' . self::ACTION_ASSIGN, array( $this, 'handle_assign' ) );
		add_action( 'admin_post_' . self::ACTION_LOOKUP, array( $this, 'handle_lookup' ) );
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public static function make(): void {
		// The menu guards the route, not the method; see Validator\Report::make().
		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this report.', 'lwtv-underscores' ) . '</p>';
			return;
		}

		self::show_notice();

		$items = Findings_Store::load( Watch_Hosts::FINDINGS_UNREGISTERED );

		// Same nonce, field names and cold-cache auto-scan as Validator\Report.
		if ( ( isset( $_POST['rerun'] ) && check_admin_referer( self::NONCE ) ) || false === $items ) {
			$items = Watch_Hosts::scan_unregistered();
		}

		if ( isset( $_POST['recheck'] ) && check_admin_referer( self::NONCE ) && ! empty( $items ) ) {
			$items = Watch_Hosts::scan_unregistered( (array) $items );
		}

		$items        = is_array( $items ) ? $items : array();
		$unregistered = array();

		// Keyed by host, but the whole row is kept: the Shows cell needs the post
		// IDs alongside the count, and flattening to a count threw those away.
		foreach ( $items as $item ) {
			$host = (string) ( $item['host'] ?? '' );

			if ( '' !== $host ) {
				$unregistered[ $host ] = $item;
			}
		}

		Affected_Shows::prime( $unregistered );

		// Collisions stay live: free from the host map, and urgent.
		$collisions = Watch_Hosts::host_collisions();
		$total      = count( Watch_Hosts::in_use() );
		$can_manage = current_user_can( self::CAP_MANAGE );

		self::render_summary( count( $unregistered ), count( $collisions ), $total );

		if ( ! empty( $collisions ) ) {
			self::render_collisions( $collisions );
		}

		if ( ! empty( $unregistered ) ) {
			self::render_lookup_form( $unregistered );

			$terms = get_terms(
				array(
					'taxonomy'   => Theme_Ways_To_Watch::TAXONOMY,
					'hide_empty' => false,
					'orderby'    => 'name',
					'fields'     => 'id=>name',
				)
			);
			$terms = is_wp_error( $terms ) ? array() : $terms;

			if ( $can_manage ) {
				self::render_bulk_toggle();
			}
			?>
			<div class="lwtv-tools-table">
				<table class="widefat fixed" cellspacing="0">
					<colgroup>
						<col style="width:24%" />
						<col style="width:14%" />
						<col style="width:20%" />
						<col style="width:42%" />
					</colgroup>
					<thead><tr>
						<th class="manage-column column-title column-primary" scope="col"><?php esc_html_e( 'Host', 'lwtv-underscores' ); ?></th>
						<th class="manage-column column-comments num" scope="col"><?php esc_html_e( 'Shows', 'lwtv-underscores' ); ?></th>
						<th class="manage-column column-author" scope="col"><?php esc_html_e( 'Renders as', 'lwtv-underscores' ); ?></th>
						<th class="manage-column column-watchurl_term" scope="col"><?php esc_html_e( 'Provider term', 'lwtv-underscores' ); ?></th>
					</tr></thead>
					<tbody>
						<?php
						$number = 0;
						foreach ( $unregistered as $host => $row ) {
							++$number;
							self::render_row( (string) $host, (array) $row, $can_manage, 0 === $number % 2, $terms );
						}
						?>
					</tbody>
				</table>
			</div>

			<?php
			if ( $can_manage ) {
				self::render_term_options( $terms );
			} else {
				?>
				<p><em><?php esc_html_e( 'You need permission to manage categories to create or assign provider terms.', 'lwtv-underscores' ); ?></em></p>
				<?php
			}
		}

		// Last, below the table, where Validator\Report puts it.
		self::render_scan_form( ! empty( $unregistered ) );
	}

	/**
	 * The count line above the table.
	 *
	 * Every host in use is accounted for here, which is why the table below can
	 * be problems-only: a host with a term is not a problem and does not need a
	 * row.
	 *
	 * @param int $unresolved Hosts with no term.
	 * @param int $contested  Hosts claimed by more than one term.
	 * @param int $total      Hosts in use.
	 * @return void
	 */
	private static function render_summary( int $unresolved, int $contested, int $total ): void {
		$clean = ( 0 === $unresolved && 0 === $contested );
		?>
		<div class="lwtv-tools-container lwtv-tools-container__alert">
			<h3>
				<span class="dashicons <?php echo esc_attr( $clean ? 'dashicons-yes' : 'dashicons-warning' ); ?>"></span>
				<?php
				if ( $clean ) {
					esc_html_e( 'Excellent!', 'lwtv-underscores' );
				} else {
					printf(
						/* translators: %d: number of hosts. */
						esc_html( _n( '%d host needs a provider term', '%d hosts need a provider term', $unresolved, 'lwtv-underscores' ) ),
						absint( $unresolved )
					);
				}
				?>
			</h3>
			<div id="lwtv-tools-alerts">
				<p>
					<?php
					printf(
						/* translators: 1: hosts with no term, 2: total hosts in use. */
						esc_html__( '%1$d of %2$d hosts in use have no term, so the front end guesses a name from the hostname. A term fixes the name permanently and lets you use Hide Display.', 'lwtv-underscores' ),
						absint( $unresolved ),
						absint( $total )
					);

					if ( $contested ) {
						echo ' ';
						printf(
							/* translators: %d: number of contested hosts. */
							esc_html( _n( '%d host is claimed by more than one term.', '%d hosts are claimed by more than one term.', $contested, 'lwtv-underscores' ) ),
							absint( $contested )
						);
					}
					?>
				</p>
				<p>
					<?php esc_html_e( 'Web series each live on their own domain, so this list will never be empty. Work down from the top: those are the hosts most readers actually reach.', 'lwtv-underscores' ); ?>
				</p>
				<p class="description">
					<?php esc_html_e( 'Contested hosts below are always current. The list of hosts needing a term is stored, so press Recheck after creating terms elsewhere — it clears anything that has since been given one, whoever did it.', 'lwtv-underscores' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Run Scan / Recheck, as every other validator tab has it.
	 *
	 * Self-POSTs back to the tab rather than through admin-post.php, matching
	 * Validator\Report. The two write actions on this tab do go through
	 * admin-post.php, because they redirect with a notice; a scan just re-renders.
	 *
	 * @param bool $has_items Whether the worklist currently holds anything.
	 * @return void
	 */
	private static function render_scan_form( bool $has_items ): void {
		$field = $has_items ? 'recheck' : 'rerun';
		$label = $has_items ? __( 'Recheck', 'lwtv-underscores' ) : __( 'Run Scan', 'lwtv-underscores' );
		?>
		<form action="<?php echo esc_url( admin_url( 'admin.php?page=' . Watch_Data_Check::PAGE . '&tab=tab_watch_providers' ) ); ?>" method="post">
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" value="true" name="<?php echo esc_attr( $field ); ?>" />
			<p class="submit">
				<?php submit_button( $label, 'primary', '', false ); ?>
			</p>
			<p class="description">
				<?php
				if ( $has_items ) {
					esc_html_e( 'Re-checks the hosts already listed and drops any that now have a term, however it got one. It will not look for hosts that have appeared since the last full scan — use Run Scan for that.', 'lwtv-underscores' );
				} else {
					esc_html_e( 'Checks every host in the Ways to Watch fields against the provider terms.', 'lwtv-underscores' );
				}
				?>
			</p>
		</form>
		<?php
	}

	/**
	 * Hosts claimed by more than one provider term.
	 *
	 * Read live, never from the `watchhosts` findings. No fix button: only a
	 * human can pick the right term. See docs/architecture/watch-providers.md#contested-hosts.
	 *
	 * @param array<string, array<int, string>> $collisions host => term_id => name.
	 * @return void
	 */
	private static function render_collisions( array $collisions ): void {
		?>
		<div class="lwtv-tools-table">
			<h3><?php esc_html_e( 'Contested hosts', 'lwtv-underscores' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'Two terms claim the same host. The front end renders whichever sorts first by name, which is stable but arbitrary. Remove the URL from whichever term is wrong, or merge them with wp lwtv waystowatch merge.', 'lwtv-underscores' ); ?>
			</p>
			<table class="widefat fixed" cellspacing="0">
				<thead><tr>
					<th class="manage-column column-title column-primary" scope="col"><?php esc_html_e( 'Host', 'lwtv-underscores' ); ?></th>
					<th class="manage-column column-author" scope="col"><?php esc_html_e( 'Claimed by', 'lwtv-underscores' ); ?></th>
				</tr></thead>
				<tbody>
					<?php
					$number = 0;
					foreach ( $collisions as $host => $terms ) {
						++$number;
						?>
						<tr class="<?php echo esc_attr( 0 === $number % 2 ? 'alternate' : '' ); ?>">
							<td><strong><?php echo esc_html( $host ); ?></strong></td>
							<td>
								<?php
								$links   = array();
								$winning = array_key_first( $terms );

								foreach ( $terms as $term_id => $term_name ) {
									$edit  = get_edit_term_link( (int) $term_id, Theme_Ways_To_Watch::TAXONOMY );
									$label = Theme_Ways_To_Watch::term_name( $term_name );

									if ( $term_id === $winning ) {
										/* translators: %s: provider term name. */
										$label = sprintf( __( '%s (wins)', 'lwtv-underscores' ), $label );
									}

									$links[] = $edit
										? '<a href="' . esc_url( $edit ) . '">' . esc_html( $label ) . '</a>'
										: esc_html( $label );
								}

								echo wp_kses_post( implode( ' &middot; ', $links ) );
								?>
							</td>
						</tr>
						<?php
					}
					?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * One table row.
	 *
	 * @param string $host       Hostname.
	 * @param array  $row        Worklist row: the show count and the IDs behind it.
	 * @param bool   $can_manage Whether the user may create terms.
	 * @param bool   $alt        Zebra striping.
	 * @param array  $terms      term_id => name, for the suggestion match.
	 * @return void
	 */
	private static function render_row( string $host, array $row, bool $can_manage, bool $alt, array $terms = array() ): void {
		$proposed   = Watch_Hosts::proposed_name( $host );
		$discovered = Watch_Host_Names::get( $host );
		$slug       = md5( $host );
		$field_id   = 'lwtv-watch-name-' . $slug;
		$select_id  = 'lwtv-watch-term-' . $slug;
		$panel_id   = 'lwtv-watch-panel-' . $slug;

		// Does a term already exist under a slightly different spelling?
		$suggested_id   = Watch_Term_Match::suggest( $host, $proposed, $terms );
		$suggested_name = $suggested_id ? Theme_Ways_To_Watch::term_name( (string) ( $terms[ $suggested_id ] ?? '' ) ) : '';
		?>
		<tr class="<?php echo esc_attr( $alt ? 'alternate' : '' ); ?>">
			<td>
				<strong><a href="<?php echo esc_url( 'https://' . $host ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $host ); ?></a></strong>
			</td>
			<td><?php Affected_Shows::cell( (array) ( $row['show_ids'] ?? array() ), (int) ( $row['shows'] ?? 0 ) ); ?></td>
			<td>
				<?php echo esc_html( $proposed ); ?>
				<span class="lwtv-watch-provenance">
					<?php
					echo ' &middot; ';

					/*
					 * Three provenances, not two. "Guessed" alone does not say
					 * whether asking the site would help -- and for a host that has
					 * stopped answering, it never will. Worth saying so on the row
					 * rather than leaving it to be rediscovered.
					 */
					if ( null !== $discovered && '' !== $discovered ) {
						esc_html_e( 'from the site', 'lwtv-underscores' );
					} elseif ( ! Watch_Host_Names::should_ask( $host ) && Watch_Host_Names::attempts( $host ) ) {
						esc_html_e( 'guessed — host does not answer', 'lwtv-underscores' );
					} else {
						esc_html_e( 'guessed', 'lwtv-underscores' );
					}
					?>
				</span>
				<?php if ( $suggested_id ) : ?>
					<span class="lwtv-watch-suggestion">
						<?php
						printf(
							/* translators: %s: existing provider term name. */
							esc_html__( 'Looks like the existing term “%s”.', 'lwtv-underscores' ),
							esc_html( $suggested_name )
						);
						?>
					</span>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( ! $can_manage ) : ?>
					&mdash;
				<?php else : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="lwtv-watch-assign">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_ASSIGN ); ?>" />
						<input type="hidden" name="host" value="<?php echo esc_attr( $host ); ?>" />
						<?php wp_nonce_field( self::ACTION_ASSIGN . '_' . $host ); ?>

						<div class="lwtv-watch-primary">
							<?php
							/*
							 * Submits are told apart by `do`, never by which fields are
							 * filled in. `suggest` carries its term in a hidden field so
							 * it works without JavaScript (the select starts empty).
							 */
							if ( $suggested_id ) :
								?>
								<input type="hidden" name="suggested_term_id" value="<?php echo esc_attr( (string) $suggested_id ); ?>" />
								<button type="submit" name="do" value="suggest" class="button button-primary">
									<?php
									printf(
										/* translators: %s: existing provider term name. */
										esc_html__( 'Assign to “%s”', 'lwtv-underscores' ),
										esc_html( $suggested_name )
									);
									?>
								</button>
							<?php else : ?>
								<button type="submit" name="do" value="create" class="button button-secondary lwtv-watch-create">
									<?php
									printf(
										/* translators: %s: proposed provider name. */
										esc_html__( 'Create “%s”', 'lwtv-underscores' ),
										esc_html( $proposed )
									);
									?>
								</button>
							<?php endif; ?>
							<button type="button" class="button-link lwtv-watch-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>" hidden>
								<?php esc_html_e( 'more', 'lwtv-underscores' ); ?>
							</button>
						</div>

						<div class="lwtv-watch-panel" id="<?php echo esc_attr( $panel_id ); ?>" hidden>
							<p class="lwtv-watch-line">
								<label class="screen-reader-text" for="<?php echo esc_attr( $select_id ); ?>">
									<?php
									printf(
										/* translators: %s: hostname. */
										esc_html__( 'Existing provider term for %s', 'lwtv-underscores' ),
										esc_html( $host )
									);
									?>
								</label>
								<select id="<?php echo esc_attr( $select_id ); ?>" name="term_id" class="lwtv-watch-term">
									<option value="0"><?php esc_html_e( 'Assign to an existing term…', 'lwtv-underscores' ); ?></option>
								</select>
								<button type="submit" name="do" value="assign" class="button"><?php esc_html_e( 'Assign', 'lwtv-underscores' ); ?></button>
							</p>
							<p class="lwtv-watch-line">
								<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>">
									<?php
									printf(
										/* translators: %s: hostname. */
										esc_html__( 'Name for the new term for %s', 'lwtv-underscores' ),
										esc_html( $host )
									);
									?>
								</label>
								<input type="text" id="<?php echo esc_attr( $field_id ); ?>" name="provider_name" value="<?php echo esc_attr( $proposed ); ?>" class="lwtv-watch-name" />
								<button type="submit" name="do" value="create" class="button"><?php esc_html_e( 'Create', 'lwtv-underscores' ); ?></button>
							</p>
						</div>
					</form>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * The one copy of the provider-term options, plus the script that clones it.
	 *
	 * Rendered once and cloned into every row's select instead of repeated per
	 * row. Inline, like the tab picker script: small progressive enhancement.
	 * Without JavaScript, Create still works with the proposed name.
	 *
	 * @param array<int, string> $terms term_id => name.
	 * @return void
	 */
	private static function render_term_options( array $terms ): void {
		?>
		<template id="lwtv-watch-term-options">
			<?php foreach ( $terms as $term_id => $term_name ) : ?>
				<option value="<?php echo esc_attr( (string) $term_id ); ?>"><?php echo esc_html( Theme_Ways_To_Watch::term_name( $term_name ) ); ?></option>
			<?php endforeach; ?>
		</template>
		<noscript>
			<p class="description">
				<?php esc_html_e( 'Assigning a host to an existing term, and renaming before you create one, both need JavaScript. Without it the Create button still works with the proposed name, and the Watch Urls taxonomy screen can do the rest.', 'lwtv-underscores' ); ?>
			</p>
		</noscript>
		<script>
		( function () {
			var options = document.getElementById( 'lwtv-watch-term-options' );
			var forms   = document.querySelectorAll( '.lwtv-watch-assign' );
			var bulk    = document.getElementById( 'lwtv-watch-showall' );
			var labels  =
			<?php
				echo wp_json_encode(
					array(
						'more' => __( 'more', 'lwtv-underscores' ),
						'less' => __( 'less', 'lwtv-underscores' ),
						'show' => __( 'Show all options', 'lwtv-underscores' ),
						'hide' => __( 'Hide all options', 'lwtv-underscores' ),
						/* translators: %s: provider name. */
						'make' => __( 'Create “%s”', 'lwtv-underscores' ),
					)
				);
			?>
			;

			if ( ! forms.length ) {
				return;
			}

			var rows = [];

			forms.forEach( function ( form ) {
				var toggle = form.querySelector( '.lwtv-watch-toggle' );
				var panel  = form.querySelector( '.lwtv-watch-panel' );
				var select = form.querySelector( '.lwtv-watch-term' );
				var name   = form.querySelector( '.lwtv-watch-name' );
				var create = form.querySelector( '.lwtv-watch-create' );

				if ( ! toggle || ! panel ) {
					return;
				}

				// The options exist once in the document and are cloned per row.
				if ( options && select ) {
					select.appendChild( options.content.cloneNode( true ) );

					// A suggested row already names its term on the primary
					// button; pre-selecting it here means opening the panel shows
					// the same answer rather than an empty control that looks like
					// the suggestion was lost.
					var suggested = form.querySelector( 'input[name="suggested_term_id"]' );

					if ( suggested ) {
						select.value = suggested.value;
					}
				}

				// Only offered now we know the panel can be reached again.
				toggle.hidden = false;

				var show = function ( open ) {
					panel.hidden = ! open;
					toggle.setAttribute( 'aria-expanded', String( open ) );
					toggle.textContent = open ? labels.less : labels.more;
				};

				toggle.addEventListener( 'click', function () {
					show( panel.hidden );
				} );

				// Keep the primary button honest about what it will create.
				if ( name && create ) {
					name.addEventListener( 'input', function () {
						var value = name.value.trim();

						create.textContent = labels.make.replace( '%s', value );
						create.disabled    = ( '' === value );
					} );
				}

				rows.push( show );
			} );

			if ( bulk ) {
				bulk.hidden = false;

				bulk.addEventListener( 'click', function () {
					var opening = 'true' !== bulk.getAttribute( 'aria-expanded' );

					rows.forEach( function ( show ) {
						show( opening );
					} );

					bulk.setAttribute( 'aria-expanded', String( opening ) );
					bulk.textContent = opening ? labels.hide : labels.show;
				} );
			}
		}() );
		</script>
		<?php
	}

	/**
	 * Open every row's options at once, for assigning a batch of hosts in one
	 * sitting. Hidden until the script unhides it, so it is never a dead button.
	 *
	 * @return void
	 */
	private static function render_bulk_toggle(): void {
		?>
		<p class="lwtv-watch-bulk">
			<button type="button" class="button-link" id="lwtv-watch-showall" aria-expanded="false" hidden>
				<?php esc_html_e( 'Show all options', 'lwtv-underscores' ); ?>
			</button>
		</p>
		<?php
	}

	/**
	 * The bounded "go and ask the hosts" form.
	 *
	 * @param array $unregistered host => worklist row.
	 * @return void
	 */
	private static function render_lookup_form( array $unregistered ): void {
		$pending = 0;
		foreach ( array_keys( $unregistered ) as $host ) {
			if ( Watch_Host_Names::should_ask( $host ) ) {
				++$pending;
			}
		}

		if ( ! $pending || ! current_user_can( self::CAP_MANAGE ) ) {
			return;
		}

		$batch = min( $pending, Watch_Hosts::UI_BATCH );
		?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="margin: 1em 0;">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_LOOKUP ); ?>" />
			<?php wp_nonce_field( self::ACTION_LOOKUP ); ?>
			<button type="submit" class="button">
				<?php
				printf(
					/* translators: %d: number of hosts. */
					esc_html( _n( 'Look up %d name', 'Look up %d names', $batch, 'lwtv-underscores' ) ),
					(int) $batch
				);
				?>
			</button>
			<span class="description">
				<?php
				printf(
					/* translators: 1: number of hosts still to check, 2: WP-CLI command, already wrapped in a code element, 3: maximum attempts per host. */
					wp_kses_post( __( 'Asks each site what it calls itself, a few at a time. %1$d still to check; %2$s does the rest. A host that does not answer is asked again on later runs, up to %3$d times, then left for you to name by hand.', 'lwtv-underscores' ) ),
					(int) $pending,
					'<code>wp lwtv waystowatch enrich --all</code>',
					(int) Watch_Host_Names::MAX_ATTEMPTS
				);
				?>
			</span>
		</form>
		<?php
	}

	/**
	 * Create a term for one host.
	 *
	 * Kept registered although the tab does not post here: a stale page can still
	 * hold a form that does, and dropping the action would give that editor a
	 * blank screen instead of a created term.
	 *
	 * @return void
	 */
	public function handle_create(): void {
		$host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';

		check_admin_referer( self::ACTION_CREATE . '_' . $host );

		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to create provider terms.', 'lwtv-underscores' ), '', array( 'response' => 403 ) );
		}

		$this->create_and_notify( $host );
	}

	/**
	 * Create a term named by the request and point it at a host.
	 *
	 * Shared by handle_create() and handle_assign(); the caller has already
	 * checked the nonce and the capability, and which nonce is theirs to know.
	 *
	 * @param string $host Hostname.
	 * @return void
	 */
	private function create_and_notify( string $host ): void {
		$name   = isset( $_POST['provider_name'] ) ? sanitize_text_field( wp_unslash( $_POST['provider_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the calling handler.
		$result = Watch_Hosts::create_term( $host, $name );

		if ( is_wp_error( $result ) ) {
			self::set_notice( 'error', $result->get_error_message() );
			self::redirect_back();
		}

		$term = get_term( (int) $result, Theme_Ways_To_Watch::TAXONOMY );
		$link = ( $term instanceof \WP_Term ) ? get_edit_term_link( $term->term_id, Theme_Ways_To_Watch::TAXONOMY ) : '';

		Watch_Hosts::forget_unregistered( $host );

		self::set_notice(
			'success',
			sprintf(
				/* translators: 1: provider name, 2: hostname. */
				__( 'Created “%1$s” and pointed it at %2$s.', 'lwtv-underscores' ),
				$name,
				$host
			),
			$link
		);

		self::redirect_back();
	}

	/**
	 * Point a host at a term: an existing one, or a new one.
	 *
	 * One handler for both, because from the editor's side it is one decision
	 * made in one control. `term_id` of 0 means "create", which is what the
	 * select's first option submits.
	 *
	 * @return void
	 */
	public function handle_assign(): void {
		$host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';

		check_admin_referer( self::ACTION_ASSIGN . '_' . $host );

		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to assign provider terms.', 'lwtv-underscores' ), '', array( 'response' => 403 ) );
		}

		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		if ( 'suggest' === $action ) {
			$term_id = isset( $_POST['suggested_term_id'] ) ? absint( $_POST['suggested_term_id'] ) : 0;
		} elseif ( 'assign' === $action ) {
			$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
		} else {
			$this->create_and_notify( $host );
			return;
		}

		if ( ! $term_id ) {
			self::set_notice( 'error', __( 'Pick a provider term to assign, or use the Create button.', 'lwtv-underscores' ) );
			self::redirect_back();
		}

		$result = Watch_Hosts::attach_host( $term_id, $host );

		if ( is_wp_error( $result ) ) {
			self::set_notice( 'error', $result->get_error_message() );
			self::redirect_back();
		}

		$term = get_term( (int) $result, Theme_Ways_To_Watch::TAXONOMY );
		$name = ( $term instanceof \WP_Term ) ? Theme_Ways_To_Watch::term_name( $term->name ) : '';

		Watch_Hosts::forget_unregistered( $host );

		self::set_notice(
			'success',
			sprintf(
				/* translators: 1: hostname, 2: provider name. */
				__( 'Pointed %1$s at “%2$s”.', 'lwtv-underscores' ),
				$host,
				$name
			),
			( $term instanceof \WP_Term ) ? get_edit_term_link( $term->term_id, Theme_Ways_To_Watch::TAXONOMY ) : ''
		);

		self::redirect_back();
	}

	/**
	 * Look up a small batch of host names.
	 *
	 * @return void
	 */
	public function handle_lookup(): void {
		check_admin_referer( self::ACTION_LOOKUP );

		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lwtv-underscores' ), '', array( 'response' => 403 ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@set_time_limit( Watch_Hosts::UI_TIME_BUDGET * 2 );
		}

		$started   = microtime( true );
		$found     = 0;
		$asked     = 0;
		$failed    = 0;
		$remaining = 0;

		foreach ( array_keys( Watch_Hosts::unregistered() ) as $host ) {
			if ( ! Watch_Host_Names::should_ask( $host ) ) {
				continue;
			}

			// Stop before starting a request that could run past the budget.
			$elapsed     = microtime( true ) - $started;
			$out_of_time = ( $elapsed + Watch_Hosts::UI_TIMEOUT ) > Watch_Hosts::UI_TIME_BUDGET;

			if ( $asked >= Watch_Hosts::UI_BATCH || $out_of_time ) {
				++$remaining;
				continue;
			}

			++$asked;
			$result = Watch_Hosts::discover_name( $host, Watch_Hosts::UI_TIMEOUT );

			if ( 'error' === $result['status'] ) {
				++$failed;
				Watch_Host_Names::fail( $host );
				continue;
			}

			if ( '' !== $result['name'] ) {
				++$found;
				Watch_Host_Names::set( $host, $result['name'], $result['source'] );
				continue;
			}

			// Asked, published nothing usable. Recorded so we don't re-ask;
			// errors go through fail() above, so a blip can retry.
			Watch_Host_Names::set( $host, '', Watch_Host_Names::SOURCE_NONE );
		}

		if ( ! $asked ) {
			self::set_notice( 'info', __( 'Every unregistered host has already been asked.', 'lwtv-underscores' ) );
			self::redirect_back();
		}

		$message = sprintf(
			/* translators: 1: hosts asked, 2: names found, 3: hosts unreachable, 4: maximum attempts per host. */
			__( 'Asked %1$d host(s): %2$d published a name, %3$d were unreachable. Unreachable hosts are retried, up to %4$d attempts each.', 'lwtv-underscores' ),
			$asked,
			$found,
			$failed,
			(int) Watch_Host_Names::MAX_ATTEMPTS
		);

		if ( $remaining ) {
			$message .= ' ' . sprintf(
				/* translators: 1: hosts not yet asked, 2: WP-CLI command in a code element. */
				__( '%1$d still to check — press the button again, or run %2$s for the rest.', 'lwtv-underscores' ),
				$remaining,
				'<code>wp lwtv waystowatch enrich --all</code>'
			);
		}

		self::set_notice( $found ? 'success' : 'info', $message );
		self::redirect_back();
	}

	/**
	 * Stash a one-shot notice for the current user.
	 *
	 * @param string $type    'success', 'error' or 'info'.
	 * @param string $message Text.
	 * @param string $link    Optional URL to offer afterwards.
	 * @return void
	 */
	private static function set_notice( string $type, string $message, string $link = '' ): void {
		Admin_Notice::set( self::NOTICE_PREFIX, $type, $message, $link );
	}

	/**
	 * Print and clear any pending notice.
	 *
	 * Markup allowed: these messages are ours and some carry a <code> element
	 * naming a WP-CLI command. One exception worth knowing about is the
	 * get_error_message() passed in above -- still ours or WP core's, and
	 * wp_kses_post would strip anything executable regardless.
	 *
	 * @return void
	 */
	private static function show_notice(): void {
		Admin_Notice::show( self::NOTICE_PREFIX, __( 'Edit the term', 'lwtv-underscores' ), true );
	}

	/**
	 * Back to the tab.
	 *
	 * @return void
	 */
	private static function redirect_back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . Watch_Data_Check::PAGE . '&tab=tab_watch_providers' ) );
		exit;
	}
}
