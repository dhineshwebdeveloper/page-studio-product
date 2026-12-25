<?php
/**
 * Plugin Name: Page Studio Connector
 * Description: Lets Intelligent Page Studio publish approved pages to this website and improve titles, descriptions, links, image texts and company details.
 * Version: 1.3.1
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

const PSC_ID    = '_page_studio_id';
const PSC_TITLE = '_page_studio_title';
const PSC_DESC  = '_page_studio_description';
const PSC_SCHEMA = '_page_studio_schema';
const PSC_BEFORE = '_page_studio_before';
const PSC_EMPTY = '_page_studio_empty_parent';
const PSC_ATTRIBUTE = '/\s+([^\s=>"\'\/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/';

add_action( 'rest_api_init', function () {
	$may = function () {
		return current_user_can( 'publish_pages' ) && current_user_can( 'edit_others_pages' );
	};
	register_rest_route( 'page-studio/v1', '/status', array(
		'methods'             => 'GET',
		'callback'            => 'psc_status',
		'permission_callback' => 'is_user_logged_in',
	) );
	register_rest_route( 'page-studio/v1', '/pages', array(
		'methods'             => 'POST',
		'callback'            => 'psc_save',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/pages/offline', array(
		'methods'             => 'POST',
		'callback'            => 'psc_offline',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/links', array(
		'methods'             => 'POST',
		'callback'            => 'psc_links',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/links/undo', array(
		'methods'             => 'POST',
		'callback'            => 'psc_links_undo',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/images', array(
		'methods'             => 'POST',
		'callback'            => 'psc_images',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/company', array(
		'methods'             => 'POST',
		'callback'            => 'psc_company',
		'permission_callback' => $may,
	) );
	register_rest_route( 'page-studio/v1', '/snippet', array(
		'methods'             => 'POST',
		'callback'            => 'psc_snippet',
		'permission_callback' => $may,
	) );
} );

function psc_status() {
	return array(
		'version'      => '1.3.1',
		'can_publish'  => current_user_can( 'publish_pages' ) && current_user_can( 'edit_others_pages' ),
		'pretty_links' => (bool) get_option( 'permalink_structure' ),
	);
}

/** The WordPress page made for a Page Studio page, whatever its status. */
function psc_find( $id ) {
	$found = get_posts( array(
		'post_type'        => 'page',
		'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
		'meta_key'         => PSC_ID,
		'meta_value'       => $id,
		'numberposts'      => 1,
		'suppress_filters' => true,
	) );
	return $found ? $found[0] : null;
}

function psc_save( WP_REST_Request $r ) {
	$id    = (string) $r['id'];
	$path  = trim( (string) $r['path'], '/' );
	$title = sanitize_text_field( (string) $r['title'] );
	if ( ! preg_match( '/^[0-9a-z]{26}$/i', $id ) || ! preg_match( '#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $path ) || '' === $title ) {
		return new WP_Error( 'psc_invalid', 'The page data is not complete.', array( 'status' => 400 ) );
	}

	$mine  = psc_find( $id );
	$there = get_page_by_path( $path );
	// An empty parent this plugin made earlier becomes the real page, so the pages below it keep their address.
	if ( $there && ! $mine && 'draft' === $there->post_status && '' === $there->post_content && get_post_meta( $there->ID, PSC_EMPTY, true ) ) {
		$mine = $there;
	}
	// A page Page Studio made and took offline, whose row was deleted there and came back.
	if ( $there && ! $mine && 'draft' === $there->post_status && get_post_meta( $there->ID, PSC_ID, true ) ) {
		$mine = $there;
	}
	if ( $there && ( ! $mine || $there->ID !== $mine->ID ) ) {
		return new WP_Error( 'psc_taken', "The website already has another page at /$path/. It was not changed.", array( 'status' => 409 ) );
	}

	// /solar-panels/exeter/ needs a page "solar-panels" above it. A missing one is made as a draft, which visitors do not see.
	$parts  = explode( '/', $path );
	$slug   = array_pop( $parts );
	$parent = 0;
	$so_far = '';
	foreach ( $parts as $part ) {
		$so_far = ltrim( "$so_far/$part", '/' );
		$above  = get_page_by_path( $so_far );
		if ( $above ) {
			$parent = $above->ID;
			continue;
		}
		$parent = wp_insert_post( array(
			'post_type'   => 'page',
			'post_status' => 'draft',
			'post_title'  => ucfirst( str_replace( array( '-', '_' ), ' ', $part ) ),
			'post_name'   => $part,
			'post_parent' => $parent,
			'meta_input'  => array( PSC_EMPTY => 1 ),
		), true );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
	}

	$post = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => wp_slash( $title ),
		'post_name'    => $slug,
		'post_parent'  => $parent,
		'post_content' => wp_slash( "<!-- wp:html -->\n" . wp_kses_post( (string) $r['html'] ) . "\n<!-- /wp:html -->" ),
		'meta_input'   => psc_meta( $id, sanitize_text_field( (string) $r['meta_title'] ), sanitize_text_field( (string) $r['meta_description'] ) ),
	);
	if ( $mine ) {
		$post['ID'] = $mine->ID;
	}
	$saved = $mine ? wp_update_post( $post, true ) : wp_insert_post( $post, true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	delete_post_meta( $saved, PSC_EMPTY );
	if ( is_array( $r['schema'] ) ) {
		update_post_meta( $saved, PSC_SCHEMA, wp_slash( psc_json( $r['schema'] ) ) );
	} else {
		delete_post_meta( $saved, PSC_SCHEMA );
	}
	// WordPress quietly renames a page when something else, such as an image, has its address.
	if ( get_page_uri( $saved ) !== $path ) {
		wp_update_post( array( 'ID' => $saved, 'post_status' => 'draft' ) );
		return new WP_Error( 'psc_taken', "Something else on the website, for example an image, already uses /$path/.", array( 'status' => 409 ) );
	}
	return array( 'post_id' => $saved, 'url' => get_permalink( $saved ) );
}

/** Search title and description, also for Yoast SEO and Rank Math when they are in use. */
function psc_meta( $id, $title, $description ) {
	$meta = array( PSC_ID => $id, PSC_TITLE => wp_slash( $title ), PSC_DESC => wp_slash( $description ) );
	if ( defined( 'WPSEO_VERSION' ) ) {
		$meta['_yoast_wpseo_title']    = wp_slash( $title );
		$meta['_yoast_wpseo_metadesc'] = wp_slash( $description );
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		$meta['rank_math_title']       = wp_slash( $title );
		$meta['rank_math_description'] = wp_slash( $description );
	}
	return $meta;
}

/** Where the search title and description of a page are kept: the SEO plugin in use, or this one. */
function psc_snippet_keys() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' );
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return array( 'rank_math_title', 'rank_math_description' );
	}
	return array( PSC_TITLE, PSC_DESC );
}

/** The page or post at an address that this user may change. */
function psc_post( $url ) {
	$url  = esc_url_raw( $url );
	$post = url_to_postid( $url );
	if ( ! $post && 'page' === get_option( 'show_on_front' ) && untrailingslashit( $url ) === untrailingslashit( home_url() ) ) {
		$post = (int) get_option( 'page_on_front' );
	}
	if ( ! $post ) {
		return new WP_Error( 'psc_no_post', 'This address is not a single page or post, so the theme or a plugin decides what it shows.', array( 'status' => 422 ) );
	}
	if ( ! current_user_can( 'edit_post', $post ) ) {
		return new WP_Error( 'psc_forbidden', 'This user may not change that page.', array( 'status' => 403 ) );
	}
	return $post;
}

/** Change, remove or add links in the text of one page. Nothing else in the text changes. */
function psc_links( WP_REST_Request $r ) {
	$post = psc_post( (string) $r['url'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( psc_builder( $post ) ) {
		return new WP_Error( 'psc_builder', 'This page is made with a page builder that keeps its text elsewhere. Change the link there.', array( 'status' => 422 ) );
	}
	$old  = (string) get_post_field( 'post_content', $post, 'raw' );
	$new  = $old;
	$done = array();
	foreach ( (array) $r['edits'] as $i => $edit ) {
		$to = esc_url_raw( (string) ( isset( $edit['to'] ) ? $edit['to'] : '' ) );
		if ( isset( $edit['from'] ) ) {
			$next = psc_replace_link( $new, (string) $edit['from'], $to );
		} else {
			$next = '' === $to ? $new : psc_add_link( $new, (string) ( isset( $edit['text'] ) ? $edit['text'] : '' ), $to );
		}
		if ( $next !== $new ) {
			$done[] = (int) $i;
			$new    = $next;
		}
	}
	if ( ! $done || $r['check'] ) {
		return array( 'post_id' => $post, 'done' => $done );
	}
	$saved = psc_save_text( $post, $new );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	$after = md5( (string) get_post_field( 'post_content', $post, 'raw' ) );
	update_post_meta( $post, PSC_BEFORE, wp_slash( wp_json_encode( array( 'after' => $after, 'content' => base64_encode( $old ) ) ) ) );
	return array( 'post_id' => $post, 'done' => $done, 'after' => $after );
}

/** Page builders keep the text of a page elsewhere. */
function psc_builder( $post ) {
	return get_post_meta( $post, '_elementor_edit_mode', true ) || get_post_meta( $post, '_fl_builder_enabled', true );
}

function psc_save_text( $post, $text ) {
	// For a user without this right WordPress would also strip embeds and scripts that others put in the page.
	if ( ! current_user_can( 'unfiltered_html' ) && wp_kses_post( $text ) !== $text ) {
		return new WP_Error( 'psc_filtered', 'This WordPress user may not save the embeds on that page. Connect with an Administrator.', array( 'status' => 422 ) );
	}
	return wp_update_post( array( 'ID' => $post, 'post_content' => wp_slash( $text ) ), true );
}

/** Give images without an alternative text one, in the media library and in the page. "undo" takes exactly these texts away again. */
function psc_images( WP_REST_Request $r ) {
	$post = psc_post( (string) $r['url'] );
	if ( is_wp_error( $post ) ) {
		if ( 'psc_no_post' !== $post->get_error_code() ) {
			return $post;
		}
		$post = 0; // A list of posts, for example: its images still come from the media library.
	}
	$undo = (bool) $r['undo'];
	$old  = $post && ! psc_builder( $post ) ? (string) get_post_field( 'post_content', $post, 'raw' ) : '';
	$new  = $old;
	$done = array();
	$meta = array();
	foreach ( (array) $r['images'] as $i => $image ) {
		$src = (string) ( isset( $image['src'] ) ? $image['src'] : '' );
		$alt = sanitize_text_field( (string) ( isset( $image['alt'] ) ? $image['alt'] : '' ) );
		if ( '' === $src || '' === $alt ) {
			continue;
		}
		$media = psc_media( $src );
		if ( $media && trim( (string) get_post_meta( $media, '_wp_attachment_image_alt', true ) ) === ( $undo ? $alt : '' ) ) {
			$meta[ $media ] = $undo ? '' : $alt;
			$done[]         = (int) $i;
		}
		$next = psc_image_alt( $new, $src, $undo ? $alt : '', $undo ? '' : $alt );
		if ( $next !== $new ) {
			$new    = $next;
			$done[] = (int) $i;
		}
	}
	$done = array_values( array_unique( $done ) );
	if ( ! $done || $r['check'] ) {
		return array( 'done' => $done );
	}
	if ( $new !== $old ) {
		$saved = psc_save_text( $post, $new );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
	}
	foreach ( $meta as $media => $alt ) {
		if ( '' === $alt ) {
			delete_post_meta( $media, '_wp_attachment_image_alt' );
		} else {
			update_post_meta( $media, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
	}
	return array( 'done' => $done );
}

/** The media library entry of an image address, whatever its size. Only when this user may change it. */
function psc_media( $src ) {
	$src  = preg_replace( '/[?#].*$/', '', $src );
	$full = preg_replace( '/-\d{2,5}x\d{2,5}(?=\.[a-z]{3,4}$)/i', '', $src );
	foreach ( array_unique( array( $src, $full, preg_replace( '/(?=\.[a-z]{3,4}$)/i', '-scaled', $full ) ) ) as $try ) {
		$id = attachment_url_to_postid( $try );
		if ( $id && current_user_can( 'edit_post', $id ) ) {
			return $id;
		}
	}
	return 0;
}

function psc_image_key( $src ) {
	$path = rawurldecode( (string) wp_parse_url( html_entity_decode( trim( $src ), ENT_QUOTES ), PHP_URL_PATH ) );
	return strtolower( (string) preg_replace( '/-\d{2,5}x\d{2,5}(?=\.[a-z]{3,4}$)/i', '', basename( $path ) ) );
}

/** Every attribute of a tag: name => value. */
function psc_attributes( $tag ) {
	preg_match_all( PSC_ATTRIBUTE, $tag, $all, PREG_SET_ORDER );
	$out = array();
	foreach ( $all as $m ) {
		$out += array( strtolower( $m[1] ) => html_entity_decode( implode( '', array_slice( $m, 2 ) ), ENT_QUOTES ) );
	}
	return $out;
}

/** Change the alternative text of one image from $is to $to, wherever it stands in the text. */
function psc_image_alt( $html, $src, $is, $to ) {
	$key = psc_image_key( $src );
	if ( '' === $key || '' === $html ) {
		return $html;
	}
	$out = preg_replace_callback( '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', function ( $m ) use ( $key, $is, $to ) {
		$a = psc_attributes( $m[0] );
		if ( ! isset( $a['src'] ) || psc_image_key( $a['src'] ) !== $key || trim( isset( $a['alt'] ) ? $a['alt'] : '' ) !== $is ) {
			return $m[0];
		}
		$tag = preg_replace_callback( PSC_ATTRIBUTE, function ( $n ) {
			return 'alt' === strtolower( $n[1] ) ? '' : $n[0];
		}, $m[0] );
		return substr( $tag, 0, 4 ) . ' alt="' . esc_attr( $to ) . '"' . substr( $tag, 4 );
	}, $html );
	return null === $out ? $html : $out;
}

/** Put the text from before our last link change back, unless someone worked on the page since. */
function psc_links_undo( WP_REST_Request $r ) {
	$post = psc_post( (string) $r['url'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$kept = json_decode( (string) get_post_meta( $post, PSC_BEFORE, true ), true );
	// Only the last change can be taken back, and only by the one who asks for that change.
	if ( ! $kept || md5( (string) get_post_field( 'post_content', $post, 'raw' ) ) !== $kept['after'] || ( $r['after'] && $r['after'] !== $kept['after'] ) ) {
		return new WP_Error( 'psc_changed', 'The page was changed again since. Use Revisions in WordPress to go back.', array( 'status' => 409 ) );
	}
	$saved = wp_update_post( array( 'ID' => $post, 'post_content' => wp_slash( base64_decode( $kept['content'] ) ) ), true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	delete_post_meta( $post, PSC_BEFORE );
	return array( 'post_id' => $post );
}

/** One way to write an address of this website, so that /a, /a/ and https://site/a are the same. */
function psc_same( $href ) {
	$href = html_entity_decode( $href, ENT_QUOTES );
	$own  = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) ) );
	$path = (string) wp_parse_url( $href, PHP_URL_PATH );
	if ( ( '' !== $host && $host !== $own ) || '' === $path || '/' !== $path[0] || wp_parse_url( $href, PHP_URL_QUERY ) ) {
		return null;
	}
	return untrailingslashit( rawurldecode( $path ) );
}

/** Without $to the link goes and its words stay. */
function psc_replace_link( $html, $from, $to ) {
	$from = psc_same( $from );
	if ( null === $from ) {
		return $html;
	}
	$out = preg_replace_callback( '#(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2([^>]*>)(.*?)</a>#is', function ( $m ) use ( $from, $to ) {
		if ( psc_same( $m[3] ) !== $from ) {
			return $m[0];
		}
		return '' === $to ? $m[5] : $m[1] . $m[2] . esc_url( $to ) . $m[2] . $m[4] . $m[5] . '</a>';
	}, $html );
	return null === $out ? $html : $out;
}

/** Link the first place in the running text where these words stand. */
function psc_add_link( $html, $text, $to ) {
	if ( strlen( $text ) < 4 ) {
		return $html;
	}
	$find  = '/(?<![\p{L}\p{N}])(' . preg_quote( $text, '/' ) . '|' . preg_quote( esc_html( $text ), '/' ) . ')(?![\p{L}\p{N}])/u';
	$parts = preg_split( '/(<!--.*?-->|<[^>]*>|\[[^\]]*\])/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$deep  = 0;
	foreach ( $parts as $i => $part ) {
		if ( $i % 2 ) {
			if ( preg_match( '#^<(/?)(a|h[1-6]|button|script|style|pre|code|figcaption|textarea)\b#i', $part, $m ) ) {
				$deep = max( 0, $deep + ( $m[1] ? -1 : 1 ) );
			}
		} elseif ( ! $deep && preg_match( $find, $part ) ) {
			$parts[ $i ] = preg_replace_callback( $find, function ( $m ) use ( $to ) {
				return '<a href="' . esc_url( $to ) . '">' . $m[1] . '</a>';
			}, $part, 1 );
			return implode( '', $parts );
		}
	}
	return $html;
}

function psc_json( $data ) {
	return wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/** Who the company is, for the home page. Without data ours goes away. */
function psc_company( WP_REST_Request $r ) {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return new WP_Error( 'psc_forbidden', 'Only an Administrator may change what the whole website says. Connect with one.', array( 'status' => 403 ) );
	}
	if ( $r['check'] ) {
		return array( 'ok' => true );
	}
	if ( is_array( $r['schema'] ) && $r['schema'] ) {
		update_option( 'page_studio_company', psc_json( $r['schema'] ) );
	} else {
		delete_option( 'page_studio_company' );
	}
	return array( 'ok' => true );
}

add_action( 'wp_head', function () {
	$all = array( is_front_page() ? get_option( 'page_studio_company' ) : '', is_singular( 'page' ) ? get_post_meta( get_queried_object_id(), PSC_SCHEMA, true ) : '' );
	foreach ( array_filter( $all ) as $json ) {
		$data = json_decode( $json, true );
		if ( $data ) {
			echo '<script type="application/ld+json">' . psc_json( $data ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON with every < and > escaped
		}
	}
} );

/** Change only the search title and description of an existing page or post. An empty value takes ours away again. */
function psc_snippet( WP_REST_Request $r ) {
	$post = psc_post( (string) $r['url'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( $r['check'] ) {
		return array( 'post_id' => $post );
	}
	$new    = array( sanitize_text_field( (string) $r['title'] ), sanitize_text_field( (string) $r['description'] ) );
	$before = array();
	foreach ( psc_snippet_keys() as $i => $key ) {
		$before[] = (string) get_post_meta( $post, $key, true );
		if ( '' === $new[ $i ] ) {
			delete_post_meta( $post, $key );
		} else {
			update_post_meta( $post, $key, wp_slash( $new[ $i ] ) );
		}
	}
	clean_post_cache( $post );
	return array( 'post_id' => $post, 'before' => array( 'title' => $before[0], 'description' => $before[1] ) );
}

function psc_offline( WP_REST_Request $r ) {
	$mine = psc_find( (string) $r['id'] );
	if ( $mine && 'publish' === $mine->post_status ) {
		$done = wp_update_post( array( 'ID' => $mine->ID, 'post_status' => 'draft' ), true );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	return array( 'offline' => true );
}

function psc_has_seo_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
}

add_filter( 'pre_get_document_title', function ( $title ) {
	$own = is_singular() && ! psc_has_seo_plugin() ? get_post_meta( get_queried_object_id(), PSC_TITLE, true ) : '';
	return $own ? esc_html( $own ) : $title;
} );

add_action( 'wp_head', function () {
	$own = is_singular() && ! psc_has_seo_plugin() ? get_post_meta( get_queried_object_id(), PSC_DESC, true ) : '';
	if ( $own ) {
		echo '<meta name="description" content="' . esc_attr( $own ) . '">' . "\n";
	}
}, 1 );
