<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Characters → Roles (#874): how many characters are Regular, Recurring or
 * Guest, each counted once by their biggest role, on the same amber ramp
 * as Actors → Roles (same statistic, same colours). Actors → Roles counts
 * show appearances instead; this page links there.
 * See docs/statistics/pages.md#character-roles.
 *
 * @package LezWatch.TV
 */

use LWTV\Statistics\Build\Character_Roles;
use LWTV\Statistics\Build\Role_Podium;

$croles       = ( new Character_Roles() )->generate();
$croles_facts = Role_Podium::facts( $croles['counts'] );

$croles_names = array(
	'regular'   => __( 'Regular', 'lwtv-underscores' ),
	'recurring' => __( 'Recurring', 'lwtv-underscores' ),
	'guest'     => __( 'Guest', 'lwtv-underscores' ),
);
$croles_ramp  = array(
	'regular'   => 'amber',
	'recurring' => 'medamber',
	'guest'     => 'ltamber',
);

$croles_segments = array();
foreach ( Role_Podium::ORDER as $croles_type ) {
	if ( $croles['counts'][ $croles_type ] <= 0 ) {
		continue;
	}
	$croles_segments[] = array(
		'label' => $croles_names[ $croles_type ],
		'count' => $croles['counts'][ $croles_type ],
		'pct'   => $croles_facts['levels'][ $croles_type ]['share'],
		'class' => $croles_ramp[ $croles_type ],
	);
}

$croles_headline = ( '' !== $croles_facts['leader'] )
	/* translators: %1$s: the most common biggest role (e.g. "Regular"), %2$s: its share of all characters. */
	? sprintf( __( '%1$s characters lead, at %2$s%%', 'lwtv-underscores' ), $croles_names[ $croles_facts['leader'] ], number_format_i18n( $croles_facts['leader_share_pct'] ) )
	: __( 'Character roles', 'lwtv-underscores' );

$donut = array(
	'segments'    => $croles_segments,
	'center'      => $croles['characters'],
	'center_sub'  => __( 'characters', 'lwtv-underscores' ),
	'eyebrow'     => __( 'Character Roles', 'lwtv-underscores' ),
	'headline'    => $croles_headline,
	'description' => __( 'Each character is counted once, by their biggest role on any show: Regular, then Recurring, then Guest. A guest on one show who is a regular on another counts as a regular.', 'lwtv-underscores' ),
);

// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
include plugin_dir_path( __DIR__ ) . 'partials/donut.php';

// ---- Pullstats: one per role type, as a share of all characters ----
$croles_labels = array(
	'regular'   => __( 'Are a regular or main character on at least one show.', 'lwtv-underscores' ),
	'recurring' => __( 'Are recurring at most: never a regular anywhere.', 'lwtv-underscores' ),
	'guest'     => __( 'Have only ever been a guest.', 'lwtv-underscores' ),
);
$croles_icons  = array(
	'regular'   => 'star.svg',
	'recurring' => 'calendar-alt.svg',
	'guest'     => 'user.svg',
);

if ( $croles['characters'] > 0 ) :
	?>
	<div class="lwtv-pullstats lwtv-pullstats--three lwtv-statcards lwtv-bars--actors">
		<?php foreach ( Role_Podium::ORDER as $croles_type ) : ?>
			<div class="lwtv-statcard">
				<span class="lwtv-statcard-icon">
					<?php echo lwtv_plugin()->get_symbolicon( svg: $croles_icons[ $croles_type ], icon: 'svg-' . str_replace( '.svg', '', $croles_icons[ $croles_type ] ), max_size: '18' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<?php /* translators: %s: share of all characters (one decimal). */ ?>
				<span class="lwtv-statcard-number"><?php echo esc_html( sprintf( __( '%s%%', 'lwtv-underscores' ), number_format_i18n( $croles_facts['levels'][ $croles_type ]['share'], 1 ) ) ); ?></span>
				<p class="lwtv-statcard-label"><?php echo esc_html( $croles_labels[ $croles_type ] ); ?></p>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
endif;

// ---- Callout: characters who've had more than one role type ----
if ( $croles['multi'] > 0 ) {
	$croles_mix_names = array(
		'regular+recurring'       => __( 'recurring and regular', 'lwtv-underscores' ),
		'regular+guest'           => __( 'a guest and a regular', 'lwtv-underscores' ),
		'recurring+guest'         => __( 'a guest and recurring', 'lwtv-underscores' ),
		'regular+recurring+guest' => __( 'all three', 'lwtv-underscores' ),
	);

	$croles_mix_parts = array();
	foreach ( $croles['mixes'] as $croles_mix => $croles_mix_count ) {
		$croles_mix_parts[] = sprintf(
			/* translators: %1$s: number of characters, %2$s: the role types they've had (e.g. "a guest and a regular"). */
			__( '%1$s have been %2$s', 'lwtv-underscores' ),
			number_format_i18n( $croles_mix_count ),
			$croles_mix_names[ $croles_mix ] ?? $croles_mix
		);
	}

	$lwtv_callouts = array(
		array(
			'label'  => __( 'More than one role', 'lwtv-underscores' ),
			'text'   => sprintf(
				/* translators: %1$s: number of characters with more than one role type, %2$s: list of how they split (e.g. "48 have been a guest and a regular; 46 have been recurring and regular"). */
				_n( '%1$s character has had more than one kind of role: %2$s.', '%1$s characters have had more than one kind of role: %2$s.', $croles['multi'], 'lwtv-underscores' ),
				number_format_i18n( $croles['multi'] ),
				implode( '; ', $croles_mix_parts )
			),
			'icon'   => 'theater_masks.svg',
			'family' => 'actors',
		),
	);

	// phpcs:ignore PEAR.Files.IncludingFile.UseRequire
	include plugin_dir_path( __DIR__ ) . 'partials/callouts.php';
}
?>
<p class="lwtv-donut-desc">
	<?php
	printf(
		/* translators: %s: link to the Actors → Roles statistics. */
		esc_html__( 'Counting every show appearance instead, where a character on three shows counts three times? See %s.', 'lwtv-underscores' ),
		'<a href="' . esc_url( '/statistics/actors/roles/' ) . '">' . esc_html__( 'roles by appearance', 'lwtv-underscores' ) . '</a>'
	);
	?>
</p>
