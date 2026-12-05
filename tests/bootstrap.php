<?php
/**
 * PHPUnit bootstrap. The classes under test only touch a handful of core
 * helpers, stubbed here over small in-memory stores that can be told to fail.
 * Real table creation (dbDelta) and the WooCommerce save hooks are verified in
 * wp-env.
 *
 * @package DragonProductVisibility
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
defined( 'OBJECT' ) || define( 'OBJECT', 'OBJECT' );
defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'DRAGONPRODUCTVISIBILITY_VERSION' ) || define( 'DRAGONPRODUCTVISIBILITY_VERSION', '9.9.9-test' );
defined( 'DRAGONPRODUCTVISIBILITY_PLUGIN_PATH' ) || define( 'DRAGONPRODUCTVISIBILITY_PLUGIN_PATH', dirname( __DIR__ ) . '/' );

require_once __DIR__ . '/class-fake-wpdb.php';

/**
 * Thrown by the wp_send_json_* stubs so a handler stops where WordPress would
 * have exited, carrying what it tried to send.
 */
final class Dpv_Test_Json_Sent extends \RuntimeException {
	public bool $success;
	public $data;

	public function __construct( bool $success, $data ) {
		parent::__construct( $success ? 'success' : 'error' );
		$this->success = $success;
		$this->data    = $data;
	}
}

/**
 * Reset every store and install a fresh fake $wpdb. Called from setUp().
 */
$GLOBALS['dpv_test_roles'] = array();

if ( ! function_exists( 'wp_roles' ) ) {
	// Core: the WP_Roles registry; ->roles maps role key => array( name, capabilities ).
	function wp_roles() {
		return (object) array( 'roles' => $GLOBALS['dpv_test_roles'] );
	}
}

if ( ! function_exists( 'translate_user_role' ) ) {
	// Core: the role name translated in the "User role" context.
	function translate_user_role( $name, $domain = 'default' ) {
		unset( $domain );
		return $name;
	}
}

function dpv_test_reset(): \DragonProductVisibility\Tests\Fake_Wpdb {
	$GLOBALS['wpdb']                       = new \DragonProductVisibility\Tests\Fake_Wpdb();
	$GLOBALS['dpv_test_options']           = array();
	$GLOBALS['dpv_test_meta_delete_fail']  = array();
	$GLOBALS['dpv_test_doing_cron']        = false;
	$GLOBALS['dpv_test_user_meta']         = array();
	$GLOBALS['dpv_test_option_write_fail'] = false;
	$GLOBALS['dpv_test_meta']              = array();
	$GLOBALS['dpv_test_meta_write_fail']   = array();
	$GLOBALS['dpv_test_cache_deletes']     = array();
	$GLOBALS['dpv_test_transients']        = array();
	$GLOBALS['dpv_test_dbdelta_calls']     = 0;
	$GLOBALS['dpv_test_dbdelta_sql']       = '';
	$GLOBALS['dpv_test_dbdelta_creates']   = true;
	$GLOBALS['dpv_test_current_user']      = 1;
	$GLOBALS['dpv_test_can']               = null;
	$GLOBALS['dpv_test_posts']             = array();
	$GLOBALS['dpv_test_filters']           = array();
	$GLOBALS['dpv_test_get_post_meta']     = 0;
	$GLOBALS['dpv_test_actions']           = array();
	$GLOBALS['dpv_test_is_admin']          = false;
	$GLOBALS['dpv_test_doing_ajax']        = false;
	$GLOBALS['dpv_test_user_roles']        = array( 'customer' );
	$GLOBALS['dpv_test_notices']           = array();
	$GLOBALS['dpv_test_wc']                = class_exists( 'Dpv_Test_Wc_Session', false ) ? (object) array( 'session' => new Dpv_Test_Wc_Session() ) : null;
	$GLOBALS['dpv_test_comments']          = array();
	$GLOBALS['dpv_test_skus']              = array();
	$GLOBALS['dpv_test_is_product']        = false;
	$GLOBALS['dpv_test_is_attachment']     = false;
	$GLOBALS['dpv_test_status_header']     = null;
	$GLOBALS['shortcode_tags']             = array();
	$GLOBALS['post']                       = null;
	$GLOBALS['wp_query']                   = null;
	$GLOBALS['dpv_test_terms']             = array();
	$GLOBALS['dpv_test_term_products']     = array();
	$GLOBALS['dpv_test_term_parents']      = array();
	$GLOBALS['dpv_test_meta_primed']       = array();
	$GLOBALS['dpv_test_query_vars']        = array();
	$GLOBALS['dpv_test_url_posts']         = array();
	$GLOBALS['dpv_test_url_lookups']       = 0;
	$GLOBALS['dpv_test_pre_get_posts']     = null;
	$GLOBALS['dpv_test_users']             = array();
	$GLOBALS['dpv_test_user_queries']      = array();
	$GLOBALS['dpv_test_multisite']         = false;
	$GLOBALS['wp_registered_widgets']      = array();
	$_POST                                 = array();
	$_GET                                  = array();
	$_REQUEST                              = array();
	return $GLOBALS['wpdb'];
}

function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

function _n( $single, $plural, $number, $domain = 'default' ) {
	unset( $domain );
	return 1 === (int) $number ? $single : $plural;
}

function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, absint( $decimals ) );
}

function esc_html__( $text, $domain = 'default' ) {
	unset( $domain );
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

function esc_html_e( $text, $domain = 'default' ) {
	unset( $domain );
	echo esc_html( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

function esc_html( $text ) {
	// Core runs wp_check_invalid_utf8() first, which returns an EMPTY STRING for
	// text that is not valid UTF-8. A pass-through stub hides every bug where bad
	// input silently blanks the output.
	$text = (string) $text;

	if ( '' !== $text && 1 !== preg_match( '//u', $text ) ) {
		return '';
	}

	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false );
}

function esc_attr( $text ) {
	// Core shares esc_html()'s rules for attribute values.
	return esc_html( $text );
}

/**
 * Mirrors core's selected(): compares as strings and prints the attribute.
 */
function selected( $selected, $current = true, $display = true ) {
	$result = ( (string) $selected === (string) $current ) ? " selected='selected'" : '';
	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	return $result;
}

/**
 * Mirrors core's wp_nonce_field(): the nonce input plus the referer input.
 */
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( dpv_test_nonce( $action ) ) . '" />';
	if ( $referer ) {
		$field .= '<input type="hidden" name="_wp_http_referer" value="/wp-admin/post.php" />';
	}
	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	return $field;
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function sanitize_text_field( $str ) {
	/*
	 * Mirrors core's _sanitize_text_fields( $str, false ): invalid UTF-8 is
	 * dropped, tags are stripped whenever the value contains "<", runs of
	 * whitespace fold to one space, and percent-encoded sequences such as %20
	 * are REMOVED entirely. That last rule surprises people and matters for a
	 * fleet that handles URLs, so a stub that only folds whitespace hides it.
	 */
	if ( is_object( $str ) || is_array( $str ) ) {
		return '';
	}

	$filtered = (string) $str;

	if ( '' !== $filtered && 1 !== preg_match( '//u', $filtered ) ) {
		$filtered = (string) preg_replace( '/[\x80-\xFF]/', '', $filtered );
	}

	if ( str_contains( $filtered, '<' ) ) {
		$filtered = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $filtered );
		$filtered = strip_tags( $filtered );
		$filtered = (string) preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
	}

	$filtered = trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $filtered ) );

	$found = false;
	while ( preg_match( '/%[a-f0-9]{2}/i', $filtered, $match ) ) {
		$filtered = str_replace( $match[0], '', $filtered );
		$found    = true;
	}

	if ( $found ) {
		$filtered = trim( (string) preg_replace( '/ +/', ' ', $filtered ) );
	}

	return $filtered;
}

function sanitize_key( $key ) {
	// Core answers an empty string for anything that is not a scalar.
	if ( ! is_scalar( $key ) ) {
		return '';
	}

	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function wp_unslash( $value ) {
	// Core strips one level of slashes; a pass-through hides every slash bug,
	// because core unslashes on write and callers must slash on the way in.
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['dpv_test_actions'][] = array( $tag, $callback, $priority, $accepted_args );
	return true;
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['dpv_test_filters'][ $tag ][] = $callback;
	$GLOBALS['dpv_test_actions'][]         = array( $tag, $callback, $priority, $accepted_args );
	return true;
}

function apply_filters( $tag, $value, ...$args ) {
	unset( $tag, $args );
	return $value;
}

function is_admin() {
	return (bool) $GLOBALS['dpv_test_is_admin'];
}

function wp_doing_ajax() {
	return (bool) ( $GLOBALS['dpv_test_doing_ajax'] ?? false );
}

function wp_doing_cron() {
	return (bool) ( $GLOBALS['dpv_test_doing_cron'] ?? false );
}

function get_userdata( $user_id ) {
	return $user_id ? (object) array(
		'ID'           => (int) $user_id,
		'roles'        => $GLOBALS['dpv_test_user_roles'],
		'display_name' => 'Customer ' . (int) $user_id,
		'user_email'   => 'customer' . (int) $user_id . '@example.com',
	) : false;
}

function wp_get_current_user() {
	$user = get_userdata( get_current_user_id() );
	return $user ? $user : (object) array(
		'ID'    => 0,
		'roles' => array(),
	);
}

/*
 * Product terms live in one map, dpv_test_term_products[ taxonomy ][ term_id ]
 * = product IDs, with category parents in dpv_test_term_parents[ taxonomy ][
 * term_id ] = parent term ID. get_the_terms(), get_ancestors() and the
 * tax_query of get_posts() all read it, so they agree the way core's do.
 */

/**
 * Mirrors core: the product's terms in a taxonomy, false when it has none.
 */
function get_the_terms( $post, $taxonomy ) {
	$terms = array();
	foreach ( (array) ( $GLOBALS['dpv_test_term_products'][ $taxonomy ] ?? array() ) as $term_id => $products ) {
		if ( in_array( (int) $post, array_map( 'intval', (array) $products ), true ) ) {
			$terms[] = (object) array(
				'term_id'  => (int) $term_id,
				'taxonomy' => $taxonomy,
			);
		}
	}
	return $terms ? $terms : false;
}

/**
 * Mirrors core for a hierarchical taxonomy: the parent, its parent, and so on.
 */
function get_ancestors( $object_id = 0, $object_type = '', $resource_type = '' ) {
	unset( $resource_type );
	$ancestors = array();
	$parents   = (array) ( $GLOBALS['dpv_test_term_parents'][ $object_type ] ?? array() );
	$current   = (int) $object_id;
	while ( ! empty( $parents[ $current ] ) && ! in_array( (int) $parents[ $current ], $ancestors, true ) ) {
		$current     = (int) $parents[ $current ];
		$ancestors[] = $current;
	}
	return $ancestors;
}

/**
 * Records which objects had their meta loaded.
 */
function update_meta_cache( $meta_type, $object_ids ) {
	$GLOBALS['dpv_test_meta_primed'][] = array( $meta_type, array_values( array_map( 'intval', (array) $object_ids ) ) );
	return array();
}

function update_object_term_cache( $object_ids, $object_type ) {
	unset( $object_ids, $object_type );
	return null;
}

/**
 * Mirrors core for what the plugin asks: product IDs matching an OR'd
 * tax_query of term_id clauses, include_children covering descendants.
 */
function get_posts( $args = null ) {
	$args = (array) $args;
	if ( empty( $args['tax_query'] ) ) {
		return array();
	}

	$ids = array();
	foreach ( $args['tax_query'] as $key => $clause ) {
		if ( 'relation' === $key || ! is_array( $clause ) ) {
			continue;
		}
		$taxonomy = $clause['taxonomy'];
		$wanted   = array( (int) $clause['terms'] );
		if ( ! empty( $clause['include_children'] ) ) {
			foreach ( array_keys( (array) ( $GLOBALS['dpv_test_term_products'][ $taxonomy ] ?? array() ) ) as $term_id ) {
				if ( in_array( (int) $clause['terms'], get_ancestors( (int) $term_id, $taxonomy ), true ) ) {
					$wanted[] = (int) $term_id;
				}
			}
		}
		foreach ( $wanted as $term_id ) {
			foreach ( (array) ( $GLOBALS['dpv_test_term_products'][ $taxonomy ][ $term_id ] ?? array() ) as $product_id ) {
				$ids[] = (int) $product_id;
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Mirrors core: a query variable of the main query.
 */
function get_query_var( $query_var, $default_value = '' ) {
	return $GLOBALS['dpv_test_query_vars'][ $query_var ] ?? $default_value;
}

/**
 * Mirrors core: the post ID a URL resolves to, found by a WP_Query, so the
 * query passes through pre_get_posts (dpv_test_pre_get_posts stands for the
 * callbacks hooked there). 0 when the query would not return the post.
 */
function url_to_postid( $url ) {
	++$GLOBALS['dpv_test_url_lookups'];
	$post_id = (int) ( $GLOBALS['dpv_test_url_posts'][ (string) $url ] ?? 0 );
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post ) {
		return 0;
	}

	$query = new WP_Query(
		array(
			'post_type' => $post->post_type,
			'name'      => $post->post_name ?? '',
		)
	);
	if ( is_callable( $GLOBALS['dpv_test_pre_get_posts'] ) ) {
		call_user_func( $GLOBALS['dpv_test_pre_get_posts'], $query );
	}

	$excluded = array_map( 'intval', (array) $query->get( 'post__not_in' ) );
	$included = array_map( 'intval', (array) $query->get( 'post__in' ) );
	if ( in_array( $post_id, $excluded, true ) || ( $included && ! in_array( $post_id, $included, true ) ) ) {
		return 0;
	}

	return $post_id;
}

function is_multisite() {
	return (bool) $GLOBALS['dpv_test_multisite'];
}

function get_current_blog_id() {
	return 1;
}

/**
 * Mirrors core: whether the user belongs to the site (always true on a
 * single site). dpv_test_users[ id ]['blogs'] lists a user's sites.
 */
function is_user_member_of_blog( $user_id = 0, $blog_id = 0 ) {
	if ( ! is_multisite() ) {
		return true;
	}
	$blog_id = $blog_id ? (int) $blog_id : get_current_blog_id();
	return in_array( $blog_id, (array) ( $GLOBALS['dpv_test_users'][ (int) $user_id ]['blogs'] ?? array( 1 ) ), true );
}

/**
 * Mirrors core's sanitize_title_with_dashes() for ASCII input: disallowed
 * characters (a slash included) are dropped, whitespace becomes a dash, and
 * dash runs collapse.
 */
function sanitize_title( $title ) {
	$title = strtolower( (string) $title );
	$title = (string) preg_replace( '/[^%a-z0-9 _-]/', '', $title );
	$title = (string) preg_replace( '/\s+/', '-', $title );
	$title = (string) preg_replace( '|-+|', '-', $title );
	return trim( $title, '-' );
}

/**
 * Mirrors core: the post of the given type whose post_name is the path.
 */
function get_page_by_path( $page_path, $output = 'OBJECT', $post_type = 'page' ) {
	unset( $output );
	foreach ( $GLOBALS['dpv_test_posts'] as $post ) {
		if ( ( $post->post_name ?? '' ) === $page_path && $post->post_type === $post_type ) {
			return $post;
		}
	}
	return null;
}

/**
 * Mirrors core: a list from an array or a comma/space separated string.
 */
function wp_parse_list( $input_list ): array {
	if ( ! is_array( $input_list ) ) {
		$parsed_list = preg_split( '/[\s,]+/', (string) $input_list, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parsed_list ) ? $parsed_list : array();
	}
	return array_filter( $input_list, 'is_scalar' );
}

/**
 * Mirrors core: unique absint IDs (keys preserved, as array_unique does).
 */
function wp_parse_id_list( $input_list ): array {
	return array_unique( array_map( 'absint', wp_parse_list( $input_list ) ) );
}

function is_wp_error( $thing ) {
	return $thing instanceof \WP_Error;
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * WP_Error double.
 */
/**
 * WP_User_Query double over dpv_test_users[ id ] = array( user_login,
 * user_email, display_name, blogs ). Mirrors core for the arguments the
 * plugin passes: search with * wildcards across search_columns (LIKE, case
 * insensitive), include, the default blog_id scoping (members of the current
 * site only on multisite), orderby display_name, number, and fields as a
 * list of column names. Each construction is recorded.
 */
class WP_User_Query {
	public array $query_vars;
	private array $results = array();

	public function __construct( $query = null ) {
		$this->query_vars                   = (array) $query;
		$GLOBALS['dpv_test_user_queries'][] = $this->query_vars;

		$qv     = $this->query_vars;
		$search = trim( (string) ( $qv['search'] ?? '' ) );
		$search = trim( $search, '*' );
		$rows   = array();

		foreach ( $GLOBALS['dpv_test_users'] as $id => $user ) {
			if ( isset( $qv['include'] ) && ! in_array( (int) $id, array_map( 'intval', (array) $qv['include'] ), true ) ) {
				continue;
			}
			if ( is_multisite() && ! in_array( (int) ( $qv['blog_id'] ?? get_current_blog_id() ), (array) ( $user['blogs'] ?? array( 1 ) ), true ) ) {
				continue;
			}
			if ( '' !== $search ) {
				$hit = false;
				foreach ( (array) ( $qv['search_columns'] ?? array( 'user_login', 'user_email', 'display_name' ) ) as $column ) {
					if ( false !== stripos( (string) ( $user[ $column ] ?? '' ), $search ) ) {
						$hit = true;
					}
				}
				if ( ! $hit ) {
					continue;
				}
			}
			$row = array( 'ID' => (string) $id ) + $user;
			unset( $row['blogs'] );
			$rows[] = $row;
		}

		if ( 'display_name' === ( $qv['orderby'] ?? '' ) ) {
			usort(
				$rows,
				static function ( $a, $b ) {
					return strcmp( $a['display_name'], $b['display_name'] );
				}
			);
		}
		if ( isset( $qv['number'] ) && (int) $qv['number'] > 0 ) {
			$rows = array_slice( $rows, 0, (int) $qv['number'] );
		}

		foreach ( $rows as $row ) {
			$fields          = is_array( $qv['fields'] ?? null ) ? $qv['fields'] : array_keys( $row );
			$this->results[] = (object) array_intersect_key( $row, array_flip( $fields ) );
		}
	}

	public function get_results() {
		return $this->results;
	}
}

class WP_Error {
	public $code;
	public $message;
	public $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}

/**
 * WP_REST_Request double: a route plus body, URL and query-string params,
 * read in core's default parameter order (body before GET before URL).
 */
class WP_REST_Request {
	private string $route;
	private string $method;
	private array $params = array(
		'POST' => array(),
		'GET'  => array(),
		'URL'  => array(),
	);

	public function __construct( $method = '', $route = '' ) {
		$this->method = strtoupper( (string) $method );
		$this->route  = (string) $route;
	}

	public function get_route() {
		return $this->route;
	}

	public function get_method() {
		return $this->method;
	}

	public function set_url_params( $params ) {
		$this->params['URL'] = (array) $params;
	}

	public function set_query_params( $params ) {
		$this->params['GET'] = (array) $params;
	}

	public function set_body_params( $params ) {
		$this->params['POST'] = (array) $params;
	}

	public function get_param( $key ) {
		foreach ( array( 'POST', 'GET', 'URL' ) as $type ) {
			if ( isset( $this->params[ $type ][ $key ] ) ) {
				return $this->params[ $type ][ $key ];
			}
		}
		return null;
	}
}

/**
 * Stand-in for core's posts controller, so a handler can name it.
 */
class WP_REST_Posts_Controller {
	public function get_item( $request ) {
		return $request;
	}
}

/**
 * Stand-in for core's attachments controller (a posts controller subclass).
 */
class WP_REST_Attachments_Controller extends WP_REST_Posts_Controller {
}

/**
 * Stand-in for core's comments controller.
 */
class WP_REST_Comments_Controller {
	public function get_item( $request ) {
		return $request;
	}
}

/**
 * WP_Comment_Query double: only the query vars pre_get_comments sees.
 */
class WP_Comment_Query {
	public array $query_vars = array();

	public function __construct( array $vars = array() ) {
		$this->query_vars = $vars;
	}
}

/**
 * WP_Query double: query vars plus the flags parse_query() would have set.
 */
class WP_Query {
	public array $query_vars = array();
	public bool $main        = false;
	public bool $is_singular = false;
	public bool $is_search   = false;
	public bool $is_404      = false;

	public function __construct( array $vars = array() ) {
		// parse_query() runs fill_query_vars() before pre_get_posts, which turns
		// every missing list var into an empty array.
		$lists = array( 'post__in', 'post__not_in', 'post_parent__in', 'post_parent__not_in', 'post_name__in', 'author__in', 'author__not_in', 'category__in', 'category__not_in', 'tag__in', 'tag__not_in' );
		foreach ( $lists as $key ) {
			$vars[ $key ] = $vars[ $key ] ?? array();
		}
		$this->query_vars = $vars;
	}

	public function get( $key, $default_value = '' ) {
		return $this->query_vars[ $key ] ?? $default_value;
	}

	public function set( $key, $value ) {
		$this->query_vars[ $key ] = $value;
	}

	public function is_main_query() {
		return $this->main;
	}

	public function is_singular( $post_types = '' ) {
		unset( $post_types );
		return $this->is_singular;
	}

	public function is_search() {
		return $this->is_search;
	}

	public function set_404() {
		$this->is_404      = true;
		$this->is_singular = false;
	}
}

function add_query_arg( ...$args ) {
	// Core takes ( key, value, url ) or ( array of pairs, url ) and does not encode values.
	if ( is_array( $args[0] ) ) {
		$pairs = $args[0];
		$url   = (string) ( $args[1] ?? '' );
	} else {
		$pairs = array( $args[0] => $args[1] );
		$url   = (string) ( $args[2] ?? '' );
	}

	foreach ( $pairs as $key => $value ) {
		$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . $key . '=' . $value;
	}

	return $url;
}

/**
 * Mirrors core: the comment object, or null when there is none.
 */
function get_comment( $comment = null, $output = 'OBJECT' ) {
	unset( $output );
	if ( is_object( $comment ) ) {
		return $comment;
	}
	return $GLOBALS['dpv_test_comments'][ (int) $comment ] ?? null;
}

function is_attachment( $attachment = '' ) {
	unset( $attachment );
	return (bool) $GLOBALS['dpv_test_is_attachment'];
}

function status_header( $code, $description = '' ) {
	unset( $description );
	$GLOBALS['dpv_test_status_header'] = (int) $code;
}

function nocache_headers() {
}

function get_post( $post = null ) {
	return $GLOBALS['dpv_test_posts'][ (int) $post ] ?? null;
}

function maybe_serialize( $data ) {
	return ( is_array( $data ) || is_object( $data ) ) ? serialize( $data ) : $data;
}

function maybe_unserialize( $data ) {
	if ( is_string( $data ) && preg_match( '/^[aOs]:/', $data ) ) {
		return unserialize( $data );
	}
	return $data;
}

/**
 * A nonce that verifies for one action only.
 */
function dpv_test_nonce( $action ): string {
	return 'nonce:' . $action;
}

function wp_verify_nonce( $nonce, $action = -1 ) {
	// 'valid' stands for a nonce minted for whichever action is being checked;
	// dpv_test_nonce() mints one that passes for its own action and no other.
	if ( ! is_string( $nonce ) ) {
		return false;
	}

	return ( 'valid' === $nonce || dpv_test_nonce( $action ) === $nonce ) ? 1 : false;
}

function current_user_can( $cap, ...$args ) {
	$can = $GLOBALS['dpv_test_can'];
	return $can ? (bool) $can( $cap, $args ) : true;
}

function get_current_user_id() {
	return $GLOBALS['dpv_test_current_user'];
}

function wp_send_json_success( $data = null ) {
	throw new Dpv_Test_Json_Sent( true, $data );
}

function wp_send_json( $response = null ) {
	throw new Dpv_Test_Json_Sent( true, $response );
}

function get_user_meta( $user_id, $key = '', $single = false ) {
	$value = $GLOBALS['dpv_test_user_meta'][ (int) $user_id ][ $key ] ?? null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}

// Core: removes the key from every object of the type when $delete_all is true; false when no row matched.
function delete_metadata( $meta_type, $object_id, $meta_key, $meta_value = '', $delete_all = false ) {
	unset( $meta_value );
	$store = 'user' === $meta_type ? 'dpv_test_user_meta' : 'dpv_test_meta';
	$found = false;
	foreach ( (array) ( $GLOBALS[ $store ] ?? array() ) as $id => $meta ) {
		if ( ! $delete_all && (int) $id !== (int) $object_id ) {
			continue;
		}
		if ( array_key_exists( $meta_key, (array) $meta ) ) {
			unset( $GLOBALS[ $store ][ $id ][ $meta_key ] );
			$found = true;
		}
	}
	return $found;
}

// Core: delete_metadata( 'post', null, $key, '', true ).
function delete_post_meta_by_key( $post_meta_key ) {
	return delete_metadata( 'post', null, $post_meta_key, '', true );
}

function wp_send_json_error( $data = null ) {
	throw new Dpv_Test_Json_Sent( false, $data );
}

// Options.
function get_option( $name, $default_value = false ) {
	$options = (array) ( $GLOBALS['dpv_test_options'] ?? array() );
	return array_key_exists( $name, $options ) ? $options[ $name ] : $default_value;
}

function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$options = (array) ( $GLOBALS['dpv_test_options'] ?? array() );
	if ( array_key_exists( $name, $options ) && $options[ $name ] === $value ) {
		return false; // Unchanged: WordPress returns false without writing.
	}
	if ( ! empty( $GLOBALS['dpv_test_option_write_fail'] ) ) {
		return false;
	}
	$GLOBALS['dpv_test_options'][ $name ] = $value;
	return true;
}

function add_option( $name, $value ) {
	// Core refuses and leaves the stored value alone when the option exists.
	if ( array_key_exists( $name, (array) ( $GLOBALS['dpv_test_options'] ?? array() ) ) ) {
		return false;
	}

	return update_option( $name, $value );
}

function delete_option( $name ) {
	unset( $GLOBALS['dpv_test_options'][ $name ] );
	return true;
}

// Post meta.
function get_post_meta( $post_id, $key = '', $single = false ) {
	++$GLOBALS['dpv_test_get_post_meta'];
	$value = $GLOBALS['dpv_test_meta'][ $post_id ][ $key ] ?? null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}

function update_post_meta( $post_id, $key, $value, $prev_value = '' ) {
	$current = $GLOBALS['dpv_test_meta'][ $post_id ][ $key ] ?? null;
	// With $prev_value core updates only a row that still holds it, which is what
	// makes the write a compare-and-swap.
	if ( '' !== $prev_value && $current !== $prev_value ) {
		return false;
	}
	if ( null !== $current && $current === $value ) {
		return false; // Unchanged: WordPress returns false without writing.
	}
	if ( in_array( $key, (array) ( $GLOBALS['dpv_test_meta_write_fail'] ?? array() ), true ) ) {
		return false;
	}
	$GLOBALS['dpv_test_meta'][ $post_id ][ $key ] = $value;
	return true;
}

// Core: deletes the post's rows for the key; false when none was deleted.
function delete_post_meta( $post_id, $meta_key, $meta_value = '' ) {
	unset( $meta_value );
	if ( in_array( $meta_key, (array) ( $GLOBALS['dpv_test_meta_delete_fail'] ?? array() ), true ) ) {
		return false;
	}
	if ( ! array_key_exists( $meta_key, (array) ( $GLOBALS['dpv_test_meta'][ $post_id ] ?? array() ) ) ) {
		return false;
	}
	unset( $GLOBALS['dpv_test_meta'][ $post_id ][ $meta_key ] );
	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['dpv_test_cache_deletes'][] = $group . ':' . $key;
	return true;
}

function wp_cache_flush() {
	return true;
}

// Transients.
function set_transient( $name, $value, $expiration = 0 ) {
	unset( $expiration );
	$GLOBALS['dpv_test_transients'][ $name ] = $value;
	return true;
}

function get_transient( $name ) {
	return $GLOBALS['dpv_test_transients'][ $name ] ?? false;
}

function delete_transient( $name ) {
	unset( $GLOBALS['dpv_test_transients'][ $name ] );
	return true;
}

function wp_clear_scheduled_hook( ...$args ) {
	unset( $args );
	return 0;
}

// dbDelta: creates the visibility table in the fake $wpdb unless told not to.
function dbDelta( $queries ) {
	$GLOBALS['dpv_test_dbdelta_sql'] = is_array( $queries ) ? implode( "\n", $queries ) : (string) $queries;
	++$GLOBALS['dpv_test_dbdelta_calls'];
	if ( $GLOBALS['dpv_test_dbdelta_creates'] ) {
		$GLOBALS['wpdb']->tables[] = $GLOBALS['wpdb']->prefix . 'dpv_customer_visibility';
	}
	return array();
}

// WooCommerce's own functions and classes. DPV_TEST_WITHOUT_WOOCOMMERCE leaves
// them undefined, as in a request where WooCommerce is not loaded.
if ( ! getenv( 'DPV_TEST_WITHOUT_WOOCOMMERCE' ) ) {
	require_once __DIR__ . '/stubs-woocommerce.php';
	require_once __DIR__ . '/stubs-store-api.php';
}
require_once __DIR__ . '/wporg-scan-stubs.php';
require_once dirname( __DIR__ ) . '/includes/class-install.php';
require_once dirname( __DIR__ ) . '/includes/class-bulk-rules.php';
if ( file_exists( dirname( __DIR__ ) . '/includes/class-customer-visibility.php' ) ) {
	require_once dirname( __DIR__ ) . '/includes/class-customer-visibility.php';
}
require_once dirname( __DIR__ ) . '/includes/class-visibility-filter.php';
require_once dirname( __DIR__ ) . '/includes/class-ajax.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-product-metabox.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-admin.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-bulk-rules-admin.php';
