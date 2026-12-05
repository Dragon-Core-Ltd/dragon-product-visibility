<?php
/**
 * Minimal in-memory stand-in for $wpdb. Records every query, honours
 * START TRANSACTION / COMMIT / ROLLBACK against its row store, and can be told
 * to fail a given insert, the delete, or any query matching a substring.
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility\Tests;

final class Fake_Wpdb {

	public string $prefix = 'wp_';

	public string $postmeta = 'wp_postmeta';

	public string $posts = 'wp_posts';

	public string $users = 'wp_users';

	public string $usermeta = 'wp_usermeta';

	public string $options = 'wp_options';

	public string $comments = 'wp_comments';

	/** When false, START TRANSACTION / ROLLBACK are accepted but do nothing (MyISAM). */
	public bool $transactions_supported = true;

	/** Engine reported for any table with no entry in $engines. Null = information_schema unreadable. */
	public ?string $default_engine = 'InnoDB';

	/** @var array<string, string|null> Engine per table name, as information_schema reports it. */
	public array $engines = array();

	/** @var array<int, array<string, mixed>> Every delete() call: table + where. */
	public array $deletes = array();

	public int $insert_calls = 0;

	public int $show_tables_calls = 0;

	public string $last_error = '';

	/** @var string[] Every SQL string passed to query(). */
	public array $queries = array();

	/** @var string[] Table names that "exist". */
	public array $tables = array();

	/** @var array<string, array<int, array<string, mixed>>> Rows per table. */
	public array $rows = array();

	/** 1-based index of the insert() call that should fail (0 = never). */
	public int $fail_insert_at = 0;

	public bool $fail_delete = false;

	/** 1-based index of the delete() call that should fail (0 = never). */
	public int $fail_delete_at = 0;

	public int $delete_calls = 0;

	/**
	 * When true, get_col() behaves like a failed read: an empty array plus an
	 * error, which is indistinguishable from "no rows" unless the error is read.
	 *
	 * @var bool
	 */
	public bool $fail_get_col = false;

	/** When true, the restriction-mode lookup matches whitelist/blacklist in any case, as a _ci collation does. */
	public bool $case_insensitive_mode_lookup = false;

	/** Renames that landed on a key the object already had (two rows in MySQL). */
	public int $duplicate_meta_rows = 0;

	/** @var string[] query() fails when the SQL contains any of these. */
	public array $fail_query_containing = array();

	private ?array $snapshot = null;

	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return preg_replace_callback(
			'/%[isd]/',
			function ( $m ) use ( &$i, $args ) {
				$value = $args[ $i++ ] ?? '';
				if ( '%i' === $m[0] ) {
					return '`' . $value . '`';
				}
				if ( '%d' === $m[0] ) {
					return (string) (int) $value;
				}
				return "'" . $value . "'";
			},
			$query
		);
	}

	public function query( string $sql ) {
		$this->queries[] = $sql;
		foreach ( $this->fail_query_containing as $needle ) {
			if ( false !== stripos( $sql, $needle ) ) {
				$this->last_error = 'forced failure: ' . $needle;
				return false;
			}
		}
		if ( preg_match( '/^DELETE cur_meta FROM `(wp_postmeta|wp_usermeta)` AS cur_meta INNER JOIN `\\1` AS old_meta ON old_meta.`(post_id|user_id)` = cur_meta.`\\2` WHERE (.*)$/s', $sql, $m ) ) {
			preg_match_all( "/cur_meta.meta_key = '([^']+)' AND old_meta.meta_key = '([^']+)'/", $m[3], $pairs, PREG_SET_ORDER );
			$store = 'wp_usermeta' === $m[1] ? 'dpv_test_user_meta' : 'dpv_test_meta';
			$count = 0;
			foreach ( (array) $GLOBALS[ $store ] as $id => $meta ) {
				foreach ( $pairs as $pair ) {
					if ( array_key_exists( $pair[1], (array) $meta ) && array_key_exists( $pair[2], (array) $meta ) ) {
						unset( $GLOBALS[ $store ][ $id ][ $pair[1] ] );
						++$count;
					}
				}
			}
			return $count;
		}
		if ( preg_match( '/^UPDATE `(wp_postmeta|wp_usermeta)` SET meta_key = CASE meta_key (.*) ELSE meta_key END WHERE meta_key IN \((.*)\)$/s', $sql, $m ) ) {
			preg_match_all( "/WHEN '([^']+)' THEN '([^']+)'/", $m[2], $pairs, PREG_SET_ORDER );
			$store = 'wp_usermeta' === $m[1] ? 'dpv_test_user_meta' : 'dpv_test_meta';
			$count = 0;
			foreach ( (array) $GLOBALS[ $store ] as $id => $meta ) {
				foreach ( $pairs as $pair ) {
					if ( array_key_exists( $pair[1], (array) $meta ) ) {
						// A rename onto a key the object already has leaves two
						// rows; reads return the older one, so it is kept here.
						if ( array_key_exists( $pair[2], (array) $meta ) ) {
							++$this->duplicate_meta_rows;
						} else {
							$GLOBALS[ $store ][ $id ][ $pair[2] ] = $meta[ $pair[1] ];
						}
						unset( $GLOBALS[ $store ][ $id ][ $pair[1] ] );
						++$count;
					}
				}
			}
			return $count;
		}
		if ( ! $this->transactions_supported ) {
			return 0;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->snapshot = $this->rows;
		} elseif ( 'ROLLBACK' === $sql ) {
			if ( null !== $this->snapshot ) {
				$this->rows = $this->snapshot;
			}
			$this->snapshot = null;
		} elseif ( 'COMMIT' === $sql ) {
			$this->snapshot = null;
		}
		return 0;
	}

	public function delete( string $table, array $where, $format = null ) {
		unset( $format );
		++$this->delete_calls;
		$this->deletes[] = array( 'table' => $table, 'where' => $where );
		if ( $this->fail_delete || $this->delete_calls === $this->fail_delete_at ) {
			$this->last_error = 'forced delete failure';
			return false;
		}
		$kept  = array();
		$count = 0;
		foreach ( $this->rows[ $table ] ?? array() as $row ) {
			if ( array_intersect_assoc( $where, $row ) === $where ) {
				++$count;
				continue;
			}
			$kept[] = $row;
		}
		$this->rows[ $table ] = $kept;
		return $count;
	}

	public function insert( string $table, array $data, $format = null ) {
		unset( $format );
		++$this->insert_calls;
		if ( $this->insert_calls === $this->fail_insert_at ) {
			$this->last_error = 'forced insert failure';
			return false;
		}
		$this->rows[ $table ][] = $data;
		return 1;
	}

	/**
	 * Meta store and key list of a "FROM `<meta table>` WHERE meta_key IN (...)" query.
	 *
	 * @return array{0: string, 1: string[]}|null
	 */
	private function meta_in_query( string $sql ): ?array {
		if ( ! preg_match( "/FROM `(wp_postmeta|wp_usermeta)` WHERE meta_key IN \\(([^)]*)\\)/", $sql, $m ) ) {
			return null;
		}
		preg_match_all( "/'([^']+)'/", $m[2], $keys );
		return array( 'wp_usermeta' === $m[1] ? 'dpv_test_user_meta' : 'dpv_test_meta', $keys[1] );
	}

	/** Object IDs in a meta store holding any of the keys. */
	private function meta_ids_with( string $store, array $keys ): array {
		$ids = array();
		foreach ( (array) ( $GLOBALS[ $store ] ?? array() ) as $id => $meta ) {
			if ( array() !== array_intersect( $keys, array_keys( (array) $meta ) ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	public function get_var( string $sql ) {
		if ( 0 === strpos( $sql, 'SELECT 1 FROM' ) && null !== ( $in = $this->meta_in_query( $sql ) ) ) {
			return array() === $this->meta_ids_with( $in[0], $in[1] ) ? null : '1';
		}
		if ( 0 === strpos( $sql, 'SELECT COUNT(*)' ) && null !== ( $in = $this->meta_in_query( $sql ) ) ) {
			$count = 0;
			foreach ( (array) ( $GLOBALS[ $in[0] ] ?? array() ) as $meta ) {
				$count += count( array_intersect( $in[1], array_keys( (array) $meta ) ) );
			}
			return (string) $count;
		}
		if ( preg_match( "/FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE\\(\\) AND TABLE_NAME = '([^']+)'/", $sql, $m ) ) {
			return array_key_exists( $m[1], $this->engines ) ? $this->engines[ $m[1] ] : $this->default_engine;
		}
		if ( preg_match( "/SELECT ID FROM wp_posts WHERE post_name = '([^']*)' AND post_type = 'product_variation'/", $sql, $m ) ) {
			foreach ( $GLOBALS['dpv_test_posts'] as $post ) {
				if ( ( $post->post_name ?? '' ) === $m[1] && 'product_variation' === $post->post_type ) {
					return (string) $post->ID;
				}
			}
			return null;
		}
		if ( preg_match( "/FROM wp_postmeta WHERE post_id = (\\d+) AND meta_key = '([^']+)'/", $sql, $m ) ) {
			$value = $GLOBALS['dpv_test_meta'][ (int) $m[1] ][ $m[2] ] ?? null;
			return null === $value ? null : \maybe_serialize( $value );
		}
		++$this->show_tables_calls;
		foreach ( $this->tables as $table ) {
			if ( false !== strpos( $sql, "'" . $table . "'" ) ) {
				return $table;
			}
		}
		return null;
	}

	public function get_col( string $sql ): array {
		if ( $this->fail_get_col ) {
			$this->last_error = 'forced read failure';
			return array();
		}
		if ( preg_match( '/SELECT customer_id FROM `([^`]+)` WHERE product_id = (\\d+)/', $sql, $m ) ) {
			$out = array();
			foreach ( $this->rows[ $m[1] ] ?? array() as $row ) {
				if ( (int) $row['product_id'] === (int) $m[2] ) {
					$out[] = (string) $row['customer_id'];
				}
			}
			return $out;
		}
		if ( preg_match( '/SELECT product_id FROM `([^`]+)` WHERE customer_id = (\\d+)/', $sql, $m ) ) {
			$out = array();
			foreach ( $this->rows[ $m[1] ] ?? array() as $row ) {
				if ( (int) $row['customer_id'] === (int) $m[2] ) {
					$out[] = (string) $row['product_id'];
				}
			}
			return $out;
		}
		if ( 0 === strpos( $sql, 'SELECT DISTINCT `' ) && null !== ( $in = $this->meta_in_query( $sql ) ) ) {
			return $this->meta_ids_with( $in[0], $in[1] );
		}
		if ( false !== strpos( $sql, 'SELECT DISTINCT post_id FROM wp_postmeta' ) && preg_match( '/meta_key IN \\(([^)]*)\\)/', $sql, $in ) ) {
			preg_match_all( "/'([^']+)'/", $in[1], $keys );
			$out = array();
			foreach ( $GLOBALS['dpv_test_meta'] as $post_id => $meta ) {
				foreach ( $keys[1] as $key ) {
					$mode = $meta[ $key ] ?? null;
					if ( $this->case_insensitive_mode_lookup && is_string( $mode ) ) {
						$mode = strtolower( $mode );
					}
					if ( in_array( $mode, array( 'whitelist', 'blacklist' ), true ) ) {
						$out[] = (string) $post_id;
						break;
					}
				}
			}
			return $out;
		}
		return array();
	}

	public int $get_results_calls = 0;

	public function get_results( string $sql ): array {
		unset( $sql );
		++$this->get_results_calls;
		return array();
	}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function get_charset_collate(): string {
		return '';
	}

	/**
	 * Put the fake on storage that cannot roll back: MyISAM tables, and
	 * transaction statements that are accepted but do nothing.
	 */
	public function use_non_transactional_storage(): void {
		$this->default_engine         = 'MyISAM';
		$this->transactions_supported = false;
	}

	/** Rows stored for a table, in insertion order. */
	public function rows_in( string $table ): array {
		return $this->rows[ $table ] ?? array();
	}
}
