<?php
/**
 * Name: Site Pulse
 * Description: Pure transforms behind the Site Pulse dashboard widget.
 *
 * The widget answers "what's happening?" (Data Health answers "what's broken?").
 * Everything here takes plain arrays and returns plain arrays so the rules can
 * be unit-tested; the component reads Gravity Forms, WP_Query and the API
 * usage report and hands the results in.
 *
 * - A form is a message form unless it feeds an approvals add-on (the Slack
 *   application form, which has its own widget) or only feeds a mailing-list
 *   add-on (sign-ups, not messages). Matching on feeds, not IDs, survives a
 *   form being recreated.
 * - Weeks start on the site's start_of_week option, so the count climbs
 *   through the week and resets.
 * - API: the worst few 5xx routes, plus any route with enough 404s to suggest
 *   a broken link somewhere. A route is listed once, under 5xx if it has both.
 *   The "(unmatched)" bucket isn't a route, so the widget leaves it out (the
 *   API Usage page still lists it).
 * - Each section gets a status tone (good / warn / bad / neutral) for its pill
 *   and accent. The text is written in the template, so colour is never the
 *   only signal.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Site_Pulse {

	/**
	 * Feed add-ons that mark a form as an application, not a message.
	 */
	const APPROVAL_SLUGS = array( 'lwtv-gf-approvals', 'gravityformsapprovals' );

	/**
	 * Feed add-ons that mark a form as a mailing-list sign-up.
	 */
	const SIGNUP_SLUGS = array( 'gravityformsbrevo' );

	/**
	 * Post types counted in "Added this week", in display order.
	 */
	const TYPES = array( 'shows', 'characters', 'actors' );

	/**
	 * 404 count at which a route is flagged, and its chip turns amber.
	 */
	const MIN_404 = 10;

	/**
	 * Unread counts for the message forms.
	 *
	 * @param list<array{id:int,title:string,unread:int,is_active:bool}> $forms Forms with unread counts.
	 * @param array<int, list<string>>                                    $feeds Active feed add-on slugs per form ID.
	 * @return array{rows: list<array{id:int,title:string,unread:int}>, total:int}
	 */
	public static function inbox( array $forms, array $feeds ): array {
		$rows = array();

		foreach ( $forms as $form ) {
			if ( empty( $form['is_active'] ) ) {
				continue;
			}

			$slugs = $feeds[ (int) $form['id'] ] ?? array();
			if ( array_intersect( $slugs, self::APPROVAL_SLUGS ) ) {
				continue;
			}
			if ( $slugs && ! array_diff( $slugs, self::SIGNUP_SLUGS ) ) {
				continue;
			}

			$rows[] = array(
				'id'     => (int) $form['id'],
				'title'  => (string) $form['title'],
				'unread' => (int) $form['unread'],
			);
		}

		usort(
			$rows,
			static fn( $a, $b ) => ( $b['unread'] <=> $a['unread'] ) ?: strcasecmp( $a['title'], $b['title'] )
		);

		return array(
			'rows'  => $rows,
			'total' => array_sum( array_column( $rows, 'unread' ) ),
		);
	}

	/**
	 * First day of this week and of last week.
	 *
	 * @param string $today         Local date, Y-m-d.
	 * @param int    $start_of_week 0 (Sunday) to 6 (Saturday), as the WP option.
	 * @return array{this_start:string, last_start:string} Both Y-m-d.
	 */
	public static function week_bounds( string $today, int $start_of_week ): array {
		$day   = new \DateTimeImmutable( $today );
		$back  = ( (int) $day->format( 'w' ) - $start_of_week + 7 ) % 7;
		$start = $day->modify( '-' . $back . ' days' );

		return array(
			'this_start' => $start->format( 'Y-m-d' ),
			'last_start' => $start->modify( '-7 days' )->format( 'Y-m-d' ),
		);
	}

	/**
	 * This week's and last week's counts, per type, in display order.
	 *
	 * @param array<string,int> $this_week Counts keyed by type.
	 * @param array<string,int> $last_week Counts keyed by type.
	 * @return list<array{type:string,this:int,last:int}>
	 */
	public static function added( array $this_week, array $last_week ): array {
		$rows = array();
		foreach ( self::TYPES as $type ) {
			$rows[] = array(
				'type' => $type,
				'this' => (int) ( $this_week[ $type ] ?? 0 ),
				'last' => (int) ( $last_week[ $type ] ?? 0 ),
			);
		}
		return $rows;
	}

	/**
	 * Routes worth a look: the top 5xx routes, then any with many 404s.
	 *
	 * @param list<array<string,mixed>> $routes  Route rows from Api_Usage_Report.
	 * @param int                       $top     How many 5xx routes to keep.
	 * @param int                       $min_404 404 count at which a route is flagged.
	 * @return list<array{route:string,s5xx:int,s404:int,last_5xx:string,reason:string}>
	 */
	public static function api( array $routes, int $top = 3, int $min_404 = self::MIN_404 ): array {
		$shape = static fn( array $r, string $reason ): array => array(
			'route'    => (string) $r['route'],
			's5xx'     => (int) ( $r['s5xx'] ?? 0 ),
			's404'     => (int) ( $r['s404'] ?? 0 ),
			'last_5xx' => (string) ( $r['last_5xx'] ?? '' ),
			'reason'   => $reason,
		);

		$routes  = array_filter( $routes, static fn( $r ) => Api_Route_Matcher::UNMATCHED !== (string) $r['route'] );
		$failing = array_values( array_filter( $routes, static fn( $r ) => (int) ( $r['s5xx'] ?? 0 ) > 0 ) );
		usort( $failing, static fn( $a, $b ) => (int) $b['s5xx'] <=> (int) $a['s5xx'] );
		$failing = array_slice( $failing, 0, max( 0, $top ) );
		$listed  = array_column( $failing, 'route' );

		$missing = array_values(
			array_filter(
				$routes,
				static fn( $r ) => (int) ( $r['s404'] ?? 0 ) >= $min_404 && ! in_array( $r['route'], $listed, true )
			)
		);
		usort( $missing, static fn( $a, $b ) => (int) $b['s404'] <=> (int) $a['s404'] );

		return array_merge(
			array_map( static fn( $r ) => $shape( $r, '5xx' ), $failing ),
			array_map( static fn( $r ) => $shape( $r, '404' ), $missing )
		);
	}

	/**
	 * Inbox pill: amber while anything is unread.
	 *
	 * @param array{total:int} $inbox From inbox().
	 * @return array{tone:string, count:int}
	 */
	public static function inbox_status( array $inbox ): array {
		$count = (int) $inbox['total'];
		return array(
			'tone'  => $count > 0 ? 'warn' : 'neutral',
			'count' => $count,
		);
	}

	/**
	 * Background jobs pill: a failure is red, overdue-only is amber.
	 *
	 * @param array{available:bool, failed:int, overdue:int} $jobs Job counts.
	 */
	public static function jobs_status( array $jobs ): string {
		if ( empty( $jobs['available'] ) ) {
			return 'neutral';
		}
		if ( (int) $jobs['failed'] > 0 ) {
			return 'bad';
		}
		return (int) $jobs['overdue'] > 0 ? 'warn' : 'good';
	}

	/**
	 * API pill: red with the number of 5xx routes; green when nothing is
	 * flagged; neutral when only 404s are (worth a look, not an outage).
	 *
	 * @param list<array{reason:string}> $rows From api().
	 * @return array{tone:string, count:int}
	 */
	public static function api_status( array $rows ): array {
		$count = count( array_filter( $rows, static fn( $r ) => '5xx' === $r['reason'] ) );
		if ( $count > 0 ) {
			$tone = 'bad';
		} else {
			$tone = $rows ? 'neutral' : 'good';
		}
		return array(
			'tone'  => $tone,
			'count' => $count,
		);
	}

	/**
	 * Chip tones for one API row, and whether to show the "last 5xx" chip.
	 *
	 * @param array{s5xx:int, s404:int, last_5xx:string} $row     From api().
	 * @param int                                        $min_404 404 count that turns the chip amber.
	 * @return array{s5xx:string, s404:string, last_5xx:bool}
	 */
	public static function api_chips( array $row, int $min_404 = self::MIN_404 ): array {
		return array(
			's5xx'     => (int) $row['s5xx'] > 0 ? 'bad' : 'neutral',
			's404'     => (int) $row['s404'] >= $min_404 ? 'warn' : 'neutral',
			'last_5xx' => '' !== (string) $row['last_5xx'],
		);
	}

	/**
	 * One "Added this week" tile: direction and size of the change, and the
	 * two bar widths, scaled to the larger of the two weeks.
	 *
	 * A count above zero always gets at least 1% so its bar never vanishes.
	 *
	 * @param int $this_week Count this week.
	 * @param int $last_week Count last week.
	 * @return array{direction:string, delta:int, this_pct:int, last_pct:int}
	 */
	public static function tile( int $this_week, int $last_week ): array {
		$max = max( $this_week, $last_week );
		$pct = static fn( int $n ): int => ( $max > 0 && $n > 0 ) ? max( 1, (int) round( $n / $max * 100 ) ) : 0;

		return array(
			'direction' => match ( $this_week <=> $last_week ) {
				1  => 'up',
				-1 => 'down',
				default => 'same',
			},
			'delta'     => abs( $this_week - $last_week ),
			'this_pct'  => $pct( $this_week ),
			'last_pct'  => $pct( $last_week ),
		);
	}
}
