<?php
/**
 * Name: Count Drift
 * Description: Whether an index holds as many documents as it has posts to hold.
 *
 * Pure. Shared by the daily cron, `wp lwtv meili counts` and the Search
 * Settings Status tab, so all three report the same gap.
 *
 * The expected count comes from the index's own rules (see
 * Index_Counts::expected()), so a deliberate gap (a hide_all actor, a
 * password-protected page) never shows up here.
 *
 * Threshold: a gap is allowed up to the number of the index's posts changed
 * in the last WINDOW seconds (any status, so an unpublish or a trash counts
 * too). Each save queues an Action Scheduler task DELAY seconds out, but the
 * queue runner can take a minute or two to reach it on a quiet hour, and a
 * bulk edit queues many at once. Ten minutes covers that with room to spare,
 * and allowing only as many as changed means a real failure among them
 * still shows up the next day, when those posts are no longer recent. Past
 * that there is no slack: a reindex prunes stale documents, so a settled
 * index matches exactly.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Count_Drift {

	/**
	 * Seconds after a change during which its document may still be on its way.
	 */
	const WINDOW = 10 * MINUTE_IN_SECONDS;

	/**
	 * Compare one index's counts.
	 *
	 * @param int $expected Posts the index should hold.
	 * @param int $actual   Documents it holds (numberOfDocuments).
	 * @param int $recent   The index's posts changed in the last WINDOW seconds.
	 * @return array{expected:int, actual:int, gap:int, allowed:int, drifted:bool} gap is actual minus expected.
	 */
	public static function check( int $expected, int $actual, int $recent ): array {
		$expected = max( 0, $expected );
		$actual   = max( 0, $actual );
		$allowed  = max( 0, $recent );
		$gap      = $actual - $expected;

		return array(
			'expected' => $expected,
			'actual'   => $actual,
			'gap'      => $gap,
			'allowed'  => $allowed,
			'drifted'  => abs( $gap ) > $allowed,
		);
	}

	/**
	 * Keys of the rows that drifted, in their order.
	 *
	 * @param array<string, array{drifted:bool}> $rows check() results by index type.
	 * @return string[]
	 */
	public static function drifted( array $rows ): array {
		$drifted = array();
		foreach ( $rows as $type => $row ) {
			if ( ! empty( $row['drifted'] ) ) {
				$drifted[] = (string) $type;
			}
		}

		return $drifted;
	}

	/**
	 * One line for a row: "Characters: 117 documents, 120 published (3 missing)."
	 *
	 * @param string $label Index label.
	 * @param array  $row   A check() result.
	 * @return string
	 */
	public static function summary( string $label, array $row ): string {
		$actual   = (int) $row['actual'];
		$expected = (int) $row['expected'];
		$gap      = (int) $row['gap'];
		$allowed  = (int) $row['allowed'];

		$line = sprintf(
			/* translators: 1: index label, 2: document count, 3: published post count */
			_n( '%1$s: %2$d document, %3$d published', '%1$s: %2$d documents, %3$d published', $actual, 'lwtv-underscores' ),
			$label,
			$actual,
			$expected
		);

		if ( 0 === $gap ) {
			return $line . '.';
		}

		$notes = array(
			$gap < 0
				/* translators: %d: how many documents are missing */
				? sprintf( __( '%d missing', 'lwtv-underscores' ), -$gap )
				/* translators: %d: how many documents are extra */
				: sprintf( __( '%d extra', 'lwtv-underscores' ), $gap ),
		);
		if ( $allowed > 0 ) {
			/* translators: 1: number of posts, 2: minutes */
			$notes[] = sprintf( __( '%1$d changed in the last %2$d minutes', 'lwtv-underscores' ), $allowed, (int) ( self::WINDOW / MINUTE_IN_SECONDS ) );
		}

		return $line . ' (' . implode( ', ', $notes ) . ').';
	}
}
