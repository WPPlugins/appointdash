<?php
/**
 * Guards for SQL that is assembled from fixed clause templates.
 *
 * Values always stay in $wpdb->prepare() placeholders. The fragments concatenated
 * into WHERE/OR are checked against an allow-list of characters so a future edit
 * cannot drop raw request data into the statement.
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

namespace AmtekBooking\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allow-listed SQL fragment helpers.
 */
final class Sql {

	/**
	 * Characters that appear in this plugin's clause templates.
	 *
	 * Placeholders (%d, %s, %f, %i), identifiers, comparison operators, and the
	 * quoted status literals the repositories already use. No semicolons, comments,
	 * or backticks.
	 */
	private const CLAUSE = '/^[A-Za-z0-9_\.\s\(\)=<>!,\%\'\-]+$/';

	/**
	 * Join AND clauses after each one has been allow-listed.
	 *
	 * @param string[] $clauses Fixed SQL fragments. Bound values are not included.
	 */
	public static function and_where( array $clauses ): string {
		return implode( ' AND ', self::assert_clauses( $clauses ) );
	}

	/**
	 * Join OR clauses after each one has been allow-listed.
	 *
	 * @param string[] $clauses Fixed SQL fragments. Bound values are not included.
	 */
	public static function or_where( array $clauses ): string {
		return implode( ' OR ', self::assert_clauses( $clauses ) );
	}

	/**
	 * Placeholder list for an IN (...) that matches the number of bound IDs.
	 *
	 * @param int    $count Number of values that will be passed to prepare().
	 * @param string $type  One placeholder, either %d, %s, %f, or %i.
	 */
	public static function placeholders( int $count, string $type = '%d' ): string {
		if ( $count < 1 || ! in_array( $type, array( '%d', '%s', '%f', '%i' ), true ) ) {
			return '';
		}

		return implode( ', ', array_fill( 0, $count, $type ) );
	}

	/**
	 * @param string[] $clauses Clause templates.
	 * @return string[]
	 */
	private static function assert_clauses( array $clauses ): array {
		$safe = array();

		foreach ( $clauses as $clause ) {
			if ( ! is_string( $clause ) || '' === $clause || 1 !== preg_match( self::CLAUSE, $clause ) ) {
				throw new \InvalidArgumentException( 'Refusing to concatenate an unrecognized SQL clause.' );
			}

			$safe[] = $clause;
		}

		return $safe;
	}
}
