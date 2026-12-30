<?php
/**
 * Name: Edit Row
 * Description: Pure To Add row for an edit suggestion from a show, character or actor page.
 *
 * Name, Actor and Show are filled from the page itself (its title, and for a
 * character the shows and actors LWTV already links), never from the
 * suggestion. The proposed changes go in Description, so the controlled
 * columns (Queerness, Sexuality, Gender, Cliches) stay blank for a human.
 * Already Exists is always Yes. No WordPress calls, so it is unit-testable.
 *
 * @package LWTV
 */

namespace LWTV\Plugins\Gravity_Forms\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Edit_Row {

	/**
	 * Post type => singular name used in the description.
	 */
	const TYPE_NAMES = array(
		'shows'      => 'show',
		'characters' => 'character',
		'actors'     => 'actor',
	);

	/**
	 * Build a complete new row.
	 *
	 * @param array<string,int> $map       Header label => 0-based column.
	 * @param array             $context   array{post_type:string, post_id:int, title:string, permalink:string, shows:string[], actors:string[]}.
	 * @param array             $diff      Edit_Diff::parse() or ::empty_diff() result.
	 * @param string            $text      Submitted text.
	 * @param string            $submitter Submitter's name ('' if none).
	 * @param int               $entry_id  Form entry ID.
	 * @param string            $ai_error  Short reason the AI step failed, or ''.
	 * @return string[]
	 */
	public static function new_row( array $map, array $context, array $diff, string $text, string $submitter, int $entry_id, string $ai_error = '' ): array {
		$row   = array_fill( 0, ( $map ? max( $map ) : -1 ) + 1, '' );
		$type  = (string) ( $context['post_type'] ?? '' );
		$title = (string) ( $context['title'] ?? '' );

		$values = array(
			'Status'               => Row_Builder::STATUS,
			'Description'          => self::description( $context, $diff, $text, $submitter, $ai_error ),
			'Form Entry'           => (string) $entry_id,
			Already_Exists::HEADER => Already_Exists::for_edit(),
		);

		switch ( $type ) {
			case 'shows':
				$values['Show'] = $title;
				break;
			case 'characters':
				$values['Name']  = $title;
				$values['Show']  = implode( ', ', self::strings( $context['shows'] ?? array() ) );
				$values['Actor'] = implode( ', ', self::strings( $context['actors'] ?? array() ) );
				break;
			case 'actors':
				$values['Actor'] = $title;
				break;
		}

		foreach ( $values as $header => $value ) {
			if ( isset( $map[ $header ] ) ) {
				$row[ $map[ $header ] ] = $value;
			}
		}

		return $row;
	}

	/**
	 * The Description cell: link, spam flag, summary, proposed changes, submitter, raw text.
	 *
	 * @param array  $context   See new_row().
	 * @param array  $diff      See new_row().
	 * @param string $text      Submitted text.
	 * @param string $submitter Submitter's name ('' if none).
	 * @param string $ai_error  Short reason the AI step failed, or ''.
	 * @return string
	 */
	public static function description( array $context, array $diff, string $text, string $submitter, string $ai_error = '' ): string {
		$type    = self::TYPE_NAMES[ (string) ( $context['post_type'] ?? '' ) ] ?? 'page';
		$post_id = (int) ( $context['post_id'] ?? 0 );
		$link    = trim( (string) ( $context['permalink'] ?? '' ) );

		$head = 'Suggested edit for ' . $type . ' "' . (string) ( $context['title'] ?? '' ) . '"';
		if ( $post_id > 0 ) {
			$head .= ' (post ' . $post_id . ')';
		}
		if ( '' !== $link ) {
			$head .= ': ' . $link;
		}

		$lines = array( $head );

		if ( '' !== $ai_error ) {
			$lines[] = 'AI review unavailable (' . $ai_error . ').';
		} else {
			if ( ! empty( $diff['spam'] ) ) {
				$reason  = trim( (string) ( $diff['spam_reason'] ?? '' ) );
				$lines[] = 'Possible spam (AI): ' . ( '' !== $reason ? $reason : 'no reason given.' );
			}

			$summary = trim( (string) ( $diff['summary'] ?? '' ) );
			if ( '' !== $summary ) {
				$lines[] = 'Summary: ' . $summary;
			}

			$changes = (array) ( $diff['changes'] ?? array() );
			if ( empty( $changes ) ) {
				$lines[] = 'Proposed changes: none found.';
			} else {
				$lines[] = 'Proposed changes:';
				foreach ( $changes as $change ) {
					$current = trim( (string) ( $change['current'] ?? '' ) );
					$line    = '- ' . (string) ( $change['label'] ?? '' ) . ': ' . ( '' !== $current ? $current : '(blank)' ) . ' → ' . (string) ( $change['suggested'] ?? '' );
					$note    = trim( (string) ( $change['note'] ?? '' ) );
					if ( '' !== $note ) {
						$line .= ' (' . $note . ')';
					}
					$lines[] = $line;
				}
			}

			$dropped = (int) ( $diff['dropped'] ?? 0 );
			if ( $dropped > 0 ) {
				$lines[] = $dropped . ' AI ' . ( 1 === $dropped ? 'suggestion' : 'suggestions' ) . ' about sexuality, gender, romantic orientation, pronouns or actors ' . ( 1 === $dropped ? 'was' : 'were' ) . ' left out because the text does not state ' . ( 1 === $dropped ? 'it' : 'them' ) . '.';
			}
		}

		$submitter = trim( $submitter );
		if ( '' !== $submitter ) {
			$lines[] = 'Suggested by: ' . $submitter;
		}

		$lines[] = '— Submitted text —';
		$lines[] = trim( $text );

		return implode( "\n", $lines );
	}

	/**
	 * Row this entry already wrote on To Add, for retry safety.
	 *
	 * @param array $rows     Sheet_Table::rows() for To Add.
	 * @param int   $entry_id Form entry ID.
	 * @return int 1-based row, or 0.
	 */
	public static function written_row( array $rows, int $entry_id ): int {
		foreach ( $rows as $row ) {
			if ( Triage_Decision::entry_listed( (string) ( $row['cells']['Form Entry'] ?? '' ), $entry_id ) ) {
				return (int) $row['row'];
			}
		}
		return 0;
	}

	/**
	 * Non-blank strings from a list.
	 *
	 * @param mixed $values List.
	 * @return string[]
	 */
	private static function strings( $values ): array {
		$out = array();
		foreach ( (array) $values as $value ) {
			$value = trim( (string) $value );
			if ( '' !== $value ) {
				$out[] = $value;
			}
		}
		return $out;
	}
}
