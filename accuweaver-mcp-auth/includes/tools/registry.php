<?php
/**
 * The 17 tool definitions. Source: wordpress-mcp-server/src/index.ts (users, posts, comments, categories).
 *
 * Each definition: label, description, input_schema, scopes (all required), method, route ({placeholders} come from
 * the input), map (input field => array( REST param, mode )), fixed (REST params always sent), cap (callable that
 * returns array( capability, ...args ) or null, checked before dispatch), destructive (bool, or callable on the
 * input), readonly, shape (callable( data, input ) => array, the fields returned to the client).
 *
 * Map modes: set (when present), truthy (when present and truthy, as the TS `if ( x )`), join (array joined by commas).
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth\Tools;
defined( 'ABSPATH' ) || exit;
const ABILITY_NAMESPACE = 'accuweaver';
const ABILITY_CATEGORY  = 'accuweaver';
/**
 * Schema for a number: integer with optional bounds and default.
 *
 * @param string   $desc    Description.
 * @param int|null $min     Minimum.
 * @param int|null $max     Maximum.
 * @param int|null $default Default.
 * @return array
 */
function s_int( $desc, $min = null, $max = null, $default = null ) {
	$s = array(
		'type'        => 'integer',
		'description' => $desc,
	);
	if ( null !== $min ) {
		$s['minimum'] = $min;
	}
	if ( null !== $max ) {
		$s['maximum'] = $max;
	}
	if ( null !== $default ) {
		$s['default'] = $default;
	}
	return $s;
}
/**
 * Schema for a string, with optional enum, format and default.
 *
 * @param string      $desc    Description.
 * @param string[]    $enum    Allowed values.
 * @param string|null $default Default.
 * @param string|null $format  JSON Schema format.
 * @return array
 */
function s_str( $desc, array $enum = array(), $default = null, $format = null ) {
	$s = array(
		'type'        => 'string',
		'description' => $desc,
	);
	if ( $enum ) {
		$s['enum'] = $enum;
	}
	if ( null !== $default ) {
		$s['default'] = $default;
	}
	if ( null !== $format ) {
		$s['format'] = $format;
	}
	return $s;
}
/**
 * Schema for a boolean.
 *
 * @param string    $desc    Description.
 * @param bool|null $default Default.
 * @return array
 */
function s_bool( $desc, $default = null ) {
	$s = array(
		'type'        => 'boolean',
		'description' => $desc,
	);
	if ( null !== $default ) {
		$s['default'] = $default;
	}
	return $s;
}
/**
 * Schema for a list of integers.
 *
 * @param string $desc Description.
 * @return array
 */
function s_ints( $desc ) {
	return array(
		'type'        => 'array',
		'description' => $desc,
		'items'       => array( 'type' => 'integer' ),
	);
}
/**
 * Schema for a list of strings, optionally limited to an enum.
 *
 * @param string   $desc    Description.
 * @param string[] $enum    Allowed items.
 * @param array    $default Default.
 * @return array
 */
function s_strs( $desc, array $enum = array(), array $default = array() ) {
	$s = array(
		'type'        => 'array',
		'description' => $desc,
		'items'       => $enum ? array(
			'type' => 'string',
			'enum' => $enum,
		) : array( 'type' => 'string' ),
	);
	if ( $default ) {
		$s['default'] = $default;
	}
	return $s;
}
/**
 * Schema for a free-form object (meta fields).
 *
 * @param string $desc Description.
 * @return array
 */
function s_meta( $desc ) {
	return array(
		'type'                 => 'object',
		'description'          => $desc,
		'additionalProperties' => true,
	);
}
/**
 * Schema for a user id: a number or the word me. The pattern keeps input from changing the internal route.
 *
 * @param string $desc Description.
 * @return array
 */
function s_user_id( $desc ) {
	return array(
		'type'        => array( 'string', 'integer' ),
		'description' => $desc,
		'pattern'     => '^(me|[0-9]+)$',
		'minimum'     => 0,
	);
}
/**
 * Object schema.
 *
 * @param array    $props    Properties.
 * @param string[] $required Required property names.
 * @return array
 */
function s_object( array $props, array $required = array() ) {
	$s = array(
		'type'       => 'object',
		'properties' => $props,
	);
	if ( $required ) {
		$s['required'] = $required;
	}
	return $s;
}
/**
 * The context property shared by the read tools.
 *
 * @return array
 */
function s_context() {
	return s_str( 'Scope under which the request is made', array( 'view', 'embed', 'edit' ), 'view' );
}
/**
 * Resolve a user or object id from input. me is the current user. Anything else that is not a positive integer
 * gives 0, so a pre-flight check is skipped and schema validation reports the bad input.
 *
 * @param mixed $value Input value.
 * @return int
 */
function resolve_id( $value ) {
	if ( 'me' === $value ) {
		return (int) get_current_user_id();
	}
	if ( is_int( $value ) ) {
		return $value > 0 ? $value : 0;
	}
	return is_string( $value ) && preg_match( '/^[0-9]+$/', $value ) ? (int) $value : 0;
}
/**
 * Pre-flight capability on an id taken from the input.
 *
 * @param string $cap Capability.
 * @param string $key Input field holding the id.
 * @return callable
 */
function cap_on( $cap, $key ) {
	return static function ( $input ) use ( $cap, $key ) {
		$id = resolve_id( is_array( $input ) ? ( $input[ $key ] ?? null ) : null );
		return $id > 0 ? array( $cap, $id ) : null;
	};
}
/**
 * Pre-flight capability without an object.
 *
 * @param string $cap Capability.
 * @return callable
 */
function cap_plain( $cap ) {
	return static function () use ( $cap ) {
		return array( $cap );
	};
}
/**
 * Shaper: keep the listed fields of a REST item. Missing fields stay absent.
 *
 * @param string[] $fields Fields.
 * @return callable
 */
function pick( array $fields ) {
	return static function ( $data ) use ( $fields ) {
		return pick_fields( is_array( $data ) ? $data : array(), $fields );
	};
}
/**
 * Keep the listed fields of one item. title, excerpt, content and rendered text are unwrapped from their
 * { rendered } object.
 *
 * @param array    $item   REST item.
 * @param string[] $fields Fields.
 * @return array
 */
function pick_fields( array $item, array $fields ) {
	$out = array();
	foreach ( $fields as $field ) {
		if ( ! array_key_exists( $field, $item ) ) {
			continue;
		}
		$value         = $item[ $field ];
		$out[ $field ] = is_array( $value ) && array_key_exists( 'rendered', $value ) ? $value['rendered'] : $value;
	}
	return $out;
}
/**
 * Shaper: a list of REST items under one key.
 *
 * @param string   $key    Result key.
 * @param string[] $fields Fields of each item.
 * @return callable
 */
function pick_list( $key, array $fields ) {
	return static function ( $data ) use ( $key, $fields ) {
		$items = array();
		foreach ( is_array( $data ) ? $data : array() as $item ) {
			if ( is_array( $item ) ) {
				$items[] = pick_fields( $item, $fields );
			}
		}
		return array( $key => $items );
	};
}
/**
 * The 17 definitions, keyed by tool key (the ability is accuweaver/<key>, the MCP tool accuweaver-<key>).
 *
 * @return array<string,array>
 */
function registry() {
	static $defs = null;
	if ( null !== $defs ) {
		return $defs;
	}
	$user_fields = array( 'id', 'name', 'slug', 'roles' );
	$post_fields = array( 'id', 'title', 'date', 'status', 'author', 'excerpt' );
	$cat_fields  = array( 'id', 'name', 'slug', 'description', 'parent', 'count' );
	$user_write  = array(
		'newUsername' => array( 'username', 'truthy' ),
		'email'       => array( 'email', 'truthy' ),
		'newPassword' => array( 'password', 'truthy' ),
		'name'        => array( 'name', 'truthy' ),
		'firstName'   => array( 'first_name', 'truthy' ),
		'lastName'    => array( 'last_name', 'truthy' ),
		'url'         => array( 'url', 'truthy' ),
		'description' => array( 'description', 'truthy' ),
		'locale'      => array( 'locale', 'truthy' ),
		'nickname'    => array( 'nickname', 'truthy' ),
		'slug'        => array( 'slug', 'truthy' ),
		'roles'       => array( 'roles', 'truthy' ),
	);
	$user_props  = array(
		'name'        => s_str( 'Display name for the user' ),
		'firstName'   => s_str( 'First name for the user' ),
		'lastName'    => s_str( 'Last name for the user' ),
		'url'         => s_str( 'URL of the user', array(), null, 'uri' ),
		'description' => s_str( 'Description of the user' ),
		'locale'      => s_str( 'Locale for the user', array( '', 'en_US' ) ),
		'nickname'    => s_str( 'The nickname for the user' ),
		'slug'        => s_str( 'An alphanumeric identifier for the user' ),
		'roles'       => s_strs( 'Roles assigned to the user' ),
	);
	$post_status = array( 'publish', 'future', 'draft', 'pending', 'private' );
	$formats     = array( 'standard', 'aside', 'chat', 'gallery', 'link', 'image', 'quote', 'status', 'video', 'audio' );
	$post_write  = array(
		'date'          => array( 'date', 'truthy' ),
		'dateGmt'       => array( 'date_gmt', 'truthy' ),
		'slug'          => array( 'slug', 'truthy' ),
		'postPassword'  => array( 'password', 'truthy' ),
		'author'        => array( 'author', 'truthy' ),
		'excerpt'       => array( 'excerpt', 'truthy' ),
		'featuredMedia' => array( 'featured_media', 'truthy' ),
		'sticky'        => array( 'sticky', 'set' ),
		'template'      => array( 'template', 'truthy' ),
		'categories'    => array( 'categories', 'truthy' ),
		'tags'          => array( 'tags', 'truthy' ),
		'meta'          => array( 'meta', 'truthy' ),
	);
	$post_props  = array(
		'date'          => s_str( "The date the post was published, in the site's timezone" ),
		'dateGmt'       => s_str( 'The date the post was published, as GMT' ),
		'slug'          => s_str( 'An alphanumeric identifier for the post unique to its type' ),
		'postPassword'  => s_str( 'A password to protect access to the content and excerpt' ),
		'author'        => s_int( 'The ID for the author of the post' ),
		'excerpt'       => s_str( 'The excerpt for the post' ),
		'featuredMedia' => s_int( 'The ID of the featured media for the post' ),
		'sticky'        => s_bool( 'Whether or not the post should be treated as sticky' ),
		'template'      => s_str( 'The theme file to use to display the post' ),
		'categories'    => s_ints( 'The terms assigned to the post in the category taxonomy' ),
		'tags'          => s_ints( 'The terms assigned to the post in the post_tag taxonomy' ),
		'meta'          => s_meta( 'Meta fields' ),
	);
	$term_write  = array(
		'name'        => array( 'name', 'truthy' ),
		'description' => array( 'description', 'truthy' ),
		'slug'        => array( 'slug', 'truthy' ),
		'parent'      => array( 'parent', 'truthy' ),
		'meta'        => array( 'meta', 'truthy' ),
	);
	$defs        = array(
		'get-users'       => array(
			'label'       => 'Get users',
			'description' => 'Get a list of users from a WordPress site with advanced filtering options',
			'input_schema' => s_object(
				array(
					'context'           => s_context(),
					'page'              => s_int( 'Current page of the collection', 1, null, 1 ),
					'perPage'           => s_int( 'Maximum number of items to be returned', 1, 100, 10 ),
					'search'            => s_str( 'Limit results to those matching a string' ),
					'exclude'           => s_ints( 'Ensure result set excludes specific IDs' ),
					'include'           => s_ints( 'Limit result set to specific IDs' ),
					'offset'            => s_int( 'Offset the result set by a specific number of items' ),
					'order'             => s_str( 'Order sort attribute ascending or descending', array( 'asc', 'desc' ), 'asc' ),
					'orderby'           => s_str( 'Sort collection by user attribute', array( 'id', 'include', 'name', 'registered_date', 'slug', 'include_slugs', 'email', 'url' ), 'name' ),
					'slug'              => s_strs( 'Limit result set to users with one or more specific slugs' ),
					'roles'             => s_strs( 'Limit result set to users matching at least one specific role' ),
					'capabilities'      => s_strs( 'Limit result set to users matching at least one specific capability' ),
					'who'               => s_str( 'Limit result set to users who are considered authors', array( 'authors' ) ),
					'hasPublishedPosts' => s_bool( 'Limit result set to users who have published posts' ),
				)
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/users',
			'map'         => array(
				'context'           => array( 'context', 'set' ),
				'page'              => array( 'page', 'set' ),
				'perPage'           => array( 'per_page', 'set' ),
				'order'             => array( 'order', 'set' ),
				'orderby'           => array( 'orderby', 'set' ),
				'search'            => array( 'search', 'truthy' ),
				'exclude'           => array( 'exclude', 'join' ),
				'include'           => array( 'include', 'join' ),
				'offset'            => array( 'offset', 'truthy' ),
				'slug'              => array( 'slug', 'join' ),
				'roles'             => array( 'roles', 'join' ),
				'capabilities'      => array( 'capabilities', 'join' ),
				'who'               => array( 'who', 'truthy' ),
				'hasPublishedPosts' => array( 'has_published_posts', 'set' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick_list( 'users', $user_fields ),
		),
		'get-user'        => array(
			'label'       => 'Get user',
			'description' => 'Get a specific user by ID',
			'input_schema' => s_object(
				array(
					'userId'  => s_user_id( "User ID or 'me' for current user" ),
					'context' => s_context(),
				),
				array( 'userId' )
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/users/{userId}',
			'map'         => array( 'context' => array( 'context', 'set' ) ),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick( $user_fields ),
		),
		'create-user'     => array(
			'label'       => 'Create user',
			'description' => 'Create a new WordPress user',
			'input_schema' => s_object(
				array(
					'newUsername' => s_str( 'Login name for the new user' ),
					'email'       => s_str( 'Email address for the new user', array(), null, 'email' ),
					'newPassword' => s_str( 'Password for the new user' ),
				) + $user_props,
				array( 'newUsername', 'email', 'newPassword' )
			),
			'scopes'      => array( 'create', 'users' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/users',
			'map'         => $user_write,
			'cap'         => cap_plain( 'create_users' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => static function ( $data, $input ) {
				return pick_fields( (array) $data, array( 'id' ) ) + array(
					'username' => $input['newUsername'] ?? '',
					'email'    => $input['email'] ?? '',
				);
			},
		),
		'update-user'     => array(
			'label'       => 'Update user',
			'description' => 'Update an existing WordPress user',
			'input_schema' => s_object(
				array(
					'userId'      => s_user_id( "User ID or 'me' for current user" ),
					'newUsername' => s_str( 'New login name for the user' ),
					'email'       => s_str( 'New email address for the user', array(), null, 'email' ),
					'newPassword' => s_str( 'New password for the user' ),
				) + $user_props,
				array( 'userId' )
			),
			'scopes'      => array( 'update', 'users' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/users/{userId}',
			'map'         => $user_write,
			'cap'         => cap_on( 'edit_user', 'userId' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => pick( $user_fields ),
		),
		'delete-user'     => array(
			'label'       => 'Delete user',
			'description' => 'Delete a WordPress user',
			'input_schema' => s_object(
				array(
					'userId'     => s_user_id( "User ID or 'me' for current user" ),
					'reassignId' => s_int( 'ID of the user to reassign posts to', 1 ),
				),
				array( 'userId', 'reassignId' )
			),
			'scopes'      => array( 'delete', 'users' ),
			'method'      => 'DELETE',
			'route'       => '/wp/v2/users/{userId}',
			'map'         => array( 'reassignId' => array( 'reassign', 'set' ) ),
			'fixed'       => array( 'force' => true ),
			'cap'         => cap_on( 'delete_user', 'userId' ),
			'destructive' => true,
			'readonly'    => false,
			'shape'       => static function ( $data, $input ) {
				return array(
					'deleted'    => true,
					'userId'     => (string) ( $input['userId'] ?? '' ),
					'reassignId' => $input['reassignId'] ?? null,
				);
			},
		),
		'list-posts'      => array(
			'label'       => 'List posts',
			'description' => 'Get a list of posts with comprehensive filtering options',
			'input_schema' => s_object(
				array(
					'context'           => s_context(),
					'page'              => s_int( 'Current page of the collection', 1, null, 1 ),
					'perPage'           => s_int( 'Maximum number of items to be returned', 1, 100, 10 ),
					'search'            => s_str( 'Limit results to those matching a string' ),
					'after'             => s_str( 'Limit response to posts published after a given ISO8601 compliant date' ),
					'modifiedAfter'     => s_str( 'Limit response to posts modified after a given ISO8601 compliant date' ),
					'author'            => s_ints( 'Limit result set to posts assigned to specific authors' ),
					'authorExclude'     => s_ints( 'Ensure result set excludes posts assigned to specific authors' ),
					'before'            => s_str( 'Limit response to posts published before a given ISO8601 compliant date' ),
					'modifiedBefore'    => s_str( 'Limit response to posts modified before a given ISO8601 compliant date' ),
					'exclude'           => s_ints( 'Ensure result set excludes specific IDs' ),
					'include'           => s_ints( 'Limit result set to specific IDs' ),
					'offset'            => s_int( 'Offset the result set by a specific number of items' ),
					'order'             => s_str( 'Order sort attribute ascending or descending', array( 'asc', 'desc' ), 'desc' ),
					'orderby'           => s_str( 'Sort collection by post attribute', array( 'author', 'date', 'id', 'include', 'modified', 'parent', 'relevance', 'slug', 'include_slugs', 'title' ), 'date' ),
					'searchColumns'     => s_strs( 'Array of column names to be searched' ),
					'slug'              => s_strs( 'Limit result set to posts with one or more specific slugs' ),
					'status'            => s_strs( 'Limit result set to posts assigned one or more statuses', $post_status, array( 'publish' ) ),
					'taxRelation'       => s_str( 'Limit result set based on relationship between multiple taxonomies', array( 'AND', 'OR' ) ),
					'categories'        => s_ints( 'Limit result set to items with specific terms assigned in the categories taxonomy' ),
					'categoriesExclude' => s_ints( 'Limit result set to items except those with specific terms assigned in the categories taxonomy' ),
					'tags'              => s_ints( 'Limit result set to items with specific terms assigned in the tags taxonomy' ),
					'tagsExclude'       => s_ints( 'Limit result set to items except those with specific terms assigned in the tags taxonomy' ),
					'sticky'            => s_bool( 'Limit result set to items that are sticky' ),
				)
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/posts',
			'map'         => array(
				'context'           => array( 'context', 'set' ),
				'page'              => array( 'page', 'set' ),
				'perPage'           => array( 'per_page', 'set' ),
				'order'             => array( 'order', 'set' ),
				'orderby'           => array( 'orderby', 'set' ),
				'status'            => array( 'status', 'join' ),
				'search'            => array( 'search', 'truthy' ),
				'after'             => array( 'after', 'truthy' ),
				'modifiedAfter'     => array( 'modified_after', 'truthy' ),
				'author'            => array( 'author', 'join' ),
				'authorExclude'     => array( 'author_exclude', 'join' ),
				'before'            => array( 'before', 'truthy' ),
				'modifiedBefore'    => array( 'modified_before', 'truthy' ),
				'exclude'           => array( 'exclude', 'join' ),
				'include'           => array( 'include', 'join' ),
				'offset'            => array( 'offset', 'truthy' ),
				'searchColumns'     => array( 'search_columns', 'join' ),
				'slug'              => array( 'slug', 'join' ),
				'taxRelation'       => array( 'tax_relation', 'truthy' ),
				'categories'        => array( 'categories', 'join' ),
				'categoriesExclude' => array( 'categories_exclude', 'join' ),
				'tags'              => array( 'tags', 'join' ),
				'tagsExclude'       => array( 'tags_exclude', 'join' ),
				'sticky'            => array( 'sticky', 'set' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick_list( 'posts', $post_fields ),
		),
		'get-post'        => array(
			'label'       => 'Get post',
			'description' => 'Get a specific post by ID',
			'input_schema' => s_object(
				array(
					'postId'       => s_int( 'ID of the post to retrieve', 1 ),
					'context'      => s_context(),
					'postPassword' => s_str( 'The password for the post if it is password protected' ),
				),
				array( 'postId' )
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/posts/{postId}',
			'map'         => array(
				'context'      => array( 'context', 'set' ),
				'postPassword' => array( 'password', 'truthy' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick( array_merge( $post_fields, array( 'content' ) ) ),
		),
		'create-post'     => array(
			'label'       => 'Create post',
			'description' => 'Create a new WordPress post',
			'input_schema' => s_object(
				array(
					'title'         => s_str( 'The title for the post' ),
					'content'       => s_str( 'The content for the post' ),
					'status'        => s_str( 'A named status for the post', $post_status, 'draft' ),
					'commentStatus' => s_str( 'Whether or not comments are open on the post', array( 'open', 'closed' ), 'open' ),
					'pingStatus'    => s_str( 'Whether or not the post can be pinged', array( 'open', 'closed' ), 'open' ),
					'format'        => s_str( 'The format for the post', $formats, 'standard' ),
				) + $post_props,
				array( 'title', 'content' )
			),
			'scopes'      => array( 'create' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/posts',
			'map'         => array(
				'title'         => array( 'title', 'set' ),
				'content'       => array( 'content', 'set' ),
				'status'        => array( 'status', 'set' ),
				'commentStatus' => array( 'comment_status', 'set' ),
				'pingStatus'    => array( 'ping_status', 'set' ),
				'format'        => array( 'format', 'set' ),
			) + $post_write,
			'cap'         => cap_plain( 'edit_posts' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => pick( array( 'id', 'title', 'status' ) ),
		),
		'update-post'     => array(
			'label'       => 'Update post',
			'description' => 'Update an existing WordPress post',
			'input_schema' => s_object(
				array(
					'postId'        => s_int( 'ID of the post to update', 1 ),
					'title'         => s_str( 'New title for the post' ),
					'content'       => s_str( 'New content for the post' ),
					'status'        => s_str( 'New status for the post', $post_status ),
					'commentStatus' => s_str( 'New comment status for the post', array( 'open', 'closed' ) ),
					'pingStatus'    => s_str( 'New ping status for the post', array( 'open', 'closed' ) ),
					'format'        => s_str( 'New format for the post', $formats ),
				) + $post_props,
				array( 'postId' )
			),
			'scopes'      => array( 'update' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/posts/{postId}',
			'map'         => array(
				'title'         => array( 'title', 'truthy' ),
				'content'       => array( 'content', 'truthy' ),
				'status'        => array( 'status', 'truthy' ),
				'commentStatus' => array( 'comment_status', 'truthy' ),
				'pingStatus'    => array( 'ping_status', 'truthy' ),
				'format'        => array( 'format', 'truthy' ),
			) + $post_write,
			'cap'         => cap_on( 'edit_post', 'postId' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => pick( array( 'id', 'title', 'status' ) ),
		),
		'delete-post'     => array(
			'label'       => 'Delete post',
			'description' => 'Delete a WordPress post',
			'input_schema' => s_object(
				array(
					'postId' => s_int( 'ID of the post to delete', 1 ),
					'force'  => s_bool( 'Whether to bypass Trash and force deletion', false ),
				),
				array( 'postId' )
			),
			'scopes'      => array( 'delete' ),
			'method'      => 'DELETE',
			'route'       => '/wp/v2/posts/{postId}',
			'map'         => array( 'force' => array( 'force', 'set' ) ),
			'cap'         => cap_on( 'delete_post', 'postId' ),
			'destructive' => static function ( $input ) {
				return ! empty( $input['force'] );
			},
			'readonly'    => false,
			'shape'       => static function ( $data, $input ) {
				$force = ! empty( $input['force'] );
				return array(
					'deleted' => true,
					'postId'  => (int) ( $input['postId'] ?? 0 ),
					'trashed' => ! $force,
				);
			},
		),
		'get-comments'    => array(
			'label'       => 'Get comments',
			'description' => 'Get a list of comments from a WordPress site',
			'input_schema' => s_object(
				array(
					'postId'  => s_int( 'Filter comments by post ID', 1 ),
					'perPage' => s_int( 'Number of comments per page', 1, 100, 10 ),
					'page'    => s_int( 'Page number', 1, null, 1 ),
				)
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/comments',
			'map'         => array(
				'perPage' => array( 'per_page', 'set' ),
				'page'    => array( 'page', 'set' ),
				'postId'  => array( 'post', 'set' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick_list( 'comments', array( 'id', 'author_name', 'content', 'post', 'date' ) ),
		),
		'create-comment'  => array(
			'label'       => 'Create comment',
			'description' => 'Create a new comment on a WordPress post',
			'input_schema' => s_object(
				array(
					'postId'       => s_int( 'ID of the post to comment on', 1 ),
					'content'      => s_str( 'Comment content' ),
					'author_name'  => s_str( "Comment author name (for users who can't set this)" ),
					'author_email' => s_str( "Comment author email (for users who can't set this)", array(), null, 'email' ),
				),
				array( 'postId', 'content' )
			),
			'scopes'      => array( 'create' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/comments',
			'map'         => array(
				'postId'       => array( 'post', 'set' ),
				'content'      => array( 'content', 'set' ),
				'author_name'  => array( 'author_name', 'truthy' ),
				'author_email' => array( 'author_email', 'truthy' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => false,
			'shape'       => static function ( $data, $input ) {
				return pick_fields( (array) $data, array( 'id' ) ) + array( 'post' => (int) ( $input['postId'] ?? 0 ) );
			},
		),
		'list-categories' => array(
			'label'       => 'List categories',
			'description' => 'Get a list of categories with filtering options',
			'input_schema' => s_object(
				array(
					'context'   => s_context(),
					'page'      => s_int( 'Current page of the collection', 1, null, 1 ),
					'perPage'   => s_int( 'Maximum number of items to be returned', 1, 100, 10 ),
					'search'    => s_str( 'Limit results to those matching a string' ),
					'exclude'   => s_ints( 'Ensure result set excludes specific IDs' ),
					'include'   => s_ints( 'Limit result set to specific IDs' ),
					'order'     => s_str( 'Order sort attribute ascending or descending', array( 'asc', 'desc' ), 'asc' ),
					'orderby'   => s_str( 'Sort collection by term attribute', array( 'id', 'include', 'name', 'slug', 'include_slugs', 'term_group', 'description', 'count' ), 'name' ),
					'hideEmpty' => s_bool( 'Whether to hide terms not assigned to any posts' ),
					'parent'    => s_int( 'Limit result set to terms assigned to a specific parent' ),
					'post'      => s_int( 'Limit result set to terms assigned to a specific post' ),
					'slug'      => s_strs( 'Limit result set to terms with one or more specific slugs' ),
				)
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/categories',
			'map'         => array(
				'context'   => array( 'context', 'set' ),
				'page'      => array( 'page', 'set' ),
				'perPage'   => array( 'per_page', 'set' ),
				'order'     => array( 'order', 'set' ),
				'orderby'   => array( 'orderby', 'set' ),
				'search'    => array( 'search', 'truthy' ),
				'exclude'   => array( 'exclude', 'join' ),
				'include'   => array( 'include', 'join' ),
				'hideEmpty' => array( 'hide_empty', 'set' ),
				'parent'    => array( 'parent', 'truthy' ),
				'post'      => array( 'post', 'truthy' ),
				'slug'      => array( 'slug', 'join' ),
			),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick_list( 'categories', $cat_fields ),
		),
		'get-category'    => array(
			'label'       => 'Get category',
			'description' => 'Get a specific category by ID',
			'input_schema' => s_object(
				array(
					'categoryId' => s_int( 'ID of the category to retrieve', 1 ),
					'context'    => s_context(),
				),
				array( 'categoryId' )
			),
			'scopes'      => array( 'read' ),
			'method'      => 'GET',
			'route'       => '/wp/v2/categories/{categoryId}',
			'map'         => array( 'context' => array( 'context', 'set' ) ),
			'cap'         => null,
			'destructive' => false,
			'readonly'    => true,
			'shape'       => pick( $cat_fields ),
		),
		'create-category' => array(
			'label'       => 'Create category',
			'description' => 'Create a new WordPress category',
			'input_schema' => s_object(
				array(
					'name'        => s_str( 'HTML title for the term' ),
					'description' => s_str( 'HTML description of the term' ),
					'slug'        => s_str( 'An alphanumeric identifier for the term unique to its type' ),
					'parent'      => s_int( 'The parent term ID' ),
					'meta'        => s_meta( 'Meta fields' ),
				),
				array( 'name' )
			),
			'scopes'      => array( 'create' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/categories',
			'map'         => array( 'name' => array( 'name', 'set' ) ) + $term_write,
			'cap'         => cap_plain( 'manage_categories' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => pick( array( 'id', 'name', 'slug' ) ),
		),
		'update-category' => array(
			'label'       => 'Update category',
			'description' => 'Update an existing WordPress category',
			'input_schema' => s_object(
				array(
					'categoryId'  => s_int( 'ID of the category to update', 1 ),
					'name'        => s_str( 'New HTML title for the term' ),
					'description' => s_str( 'New HTML description of the term' ),
					'slug'        => s_str( 'New alphanumeric identifier for the term' ),
					'parent'      => s_int( 'New parent term ID' ),
					'meta'        => s_meta( 'New meta fields' ),
				),
				array( 'categoryId' )
			),
			'scopes'      => array( 'update' ),
			'method'      => 'POST',
			'route'       => '/wp/v2/categories/{categoryId}',
			'map'         => $term_write,
			'cap'         => cap_on( 'edit_term', 'categoryId' ),
			'destructive' => false,
			'readonly'    => false,
			'shape'       => pick( array( 'id', 'name', 'slug' ) ),
		),
		'delete-category' => array(
			'label'       => 'Delete category',
			'description' => 'Delete a WordPress category',
			'input_schema' => s_object(
				array(
					'categoryId' => s_int( 'ID of the category to delete', 1 ),
					'force'      => s_bool( 'Required to be true, as terms do not support trashing', true ),
				),
				array( 'categoryId' )
			),
			'scopes'      => array( 'delete' ),
			'method'      => 'DELETE',
			'route'       => '/wp/v2/categories/{categoryId}',
			'map'         => array( 'force' => array( 'force', 'set' ) ),
			'cap'         => cap_on( 'delete_term', 'categoryId' ),
			'destructive' => true,
			'readonly'    => false,
			'shape'       => static function ( $data, $input ) {
				return array(
					'deleted'    => true,
					'categoryId' => (int) ( $input['categoryId'] ?? 0 ),
				);
			},
		),
	);
	return $defs;
}
