<?php
/**
 * マップ用マーカーデータ（キャッシュ付き）。
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TT_Map_Markers {

	const CACHE_KEY = 'tt_map_markers_v2';
	const CACHE_TTL = DAY_IN_SECONDS;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'save_post_tt_temple', array( __CLASS__, 'bust_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'bust_cache_if_temple' ) );
	}

	public static function bust_cache_if_temple( $post_id ) {
		if ( get_post_type( $post_id ) === 'tt_temple' ) {
			self::bust_cache();
		}
	}

	public static function bust_cache() {
		delete_transient( self::CACHE_KEY );
		$file = self::cache_file();
		if ( $file && file_exists( $file ) ) {
			@unlink( $file );
		}
	}

	public static function cache_file() {
		$up = wp_upload_dir();
		if ( empty( $up['basedir'] ) ) {
			return '';
		}
		$dir = trailingslashit( $up['basedir'] ) . 'tt-cache';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir . '/map-markers.json';
	}

	public static function register_rest() {
		register_rest_route(
			'taiwan-temple/v1',
			'/map-markers',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_markers' ),
			)
		);
	}

	public static function rest_markers() {
		$data = self::get_markers_compact();
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'public, max-age=3600' );
		return $response;
	}

	/**
	 * コンパクト配列: [name, lat, lng, url, visited(0|1)]
	 *
	 * @return array<int,array>
	 */
	public static function get_markers_compact( $force = false ) {
		$file = self::cache_file();
		if ( ! $force && $file && is_readable( $file ) ) {
			$raw = file_get_contents( $file );
			$j   = json_decode( (string) $raw, true );
			if ( is_array( $j ) ) {
				return $j;
			}
		}
		$cached = $force ? false : get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows = self::build_markers();
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				$r['name'],
				round( (float) $r['lat'], 5 ),
				round( (float) $r['lng'], 5 ),
				$r['url'],
				! empty( $r['visited'] ) ? 1 : 0,
			);
		}
		set_transient( self::CACHE_KEY, $out, self::CACHE_TTL );
		if ( $file ) {
			file_put_contents( $file, wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		}
		return $out;
	}

	/**
	 * @return array<int,array{name:string,lat:float,lng:float,url:string,visited:bool}>
	 */
	public static function build_markers() {
		$marker_data = array();
		if ( post_type_exists( 'tt_temple' ) ) {
			global $wpdb;
			$rows = $wpdb->get_results(
				"SELECT p.ID, p.post_title, p.post_name,
					MAX(CASE WHEN m.meta_key='tt_lat' THEN m.meta_value END) AS lat,
					MAX(CASE WHEN m.meta_key='tt_lng' THEN m.meta_value END) AS lng,
					MAX(CASE WHEN m.meta_key='tt_visit_posts' THEN m.meta_value END) AS visits
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ('tt_lat','tt_lng','tt_visit_posts')
				 WHERE p.post_type='tt_temple' AND p.post_status='publish'
				 GROUP BY p.ID
				 HAVING lat IS NOT NULL AND lat <> '' AND lng IS NOT NULL AND lng <> ''"
			);
			$visit_permalinks = array();
			foreach ( (array) $rows as $row ) {
				$lat = (float) $row->lat;
				$lng = (float) $row->lng;
				if ( ! $lat || ! $lng ) {
					continue;
				}
				if ( $lat < 21.5 || $lat > 26.5 || $lng < 118.0 || $lng > 123.5 ) {
					continue;
				}
				$visited = false;
				$url     = home_url( user_trailingslashit( 'temple/' . $row->post_name ) );
				foreach ( preg_split( '/[^0-9]+/', (string) $row->visits ) as $vid ) {
					$vid = (int) $vid;
					if ( $vid <= 0 ) {
						continue;
					}
					if ( ! isset( $visit_permalinks[ $vid ] ) ) {
						$visit_permalinks[ $vid ] = ( get_post_status( $vid ) === 'publish' ) ? get_permalink( $vid ) : '';
					}
					if ( $visit_permalinks[ $vid ] ) {
						$visited = true;
						$url     = $visit_permalinks[ $vid ];
						break;
					}
				}
				$marker_data[] = array(
					'name'    => $row->post_title,
					'lat'     => $lat,
					'lng'     => $lng,
					'url'     => $url,
					'visited' => $visited,
				);
			}
			return $marker_data;
		}

		$posts = get_posts(
			array(
				'posts_per_page' => -1,
				'post_type'      => 'post',
				'meta_query'     => array(
					array(
						'key'     => 'geo_latitude',
						'compare' => '!=',
						'value'   => '',
					),
				),
			)
		);
		foreach ( $posts as $post ) {
			$lat = (float) get_post_meta( $post->ID, 'geo_latitude', true );
			$lng = (float) get_post_meta( $post->ID, 'geo_longitude', true );
			if ( ! $lat || ! $lng ) {
				continue;
			}
			if ( $lat < 21.5 || $lat > 26.5 || $lng < 118.0 || $lng > 123.5 ) {
				continue;
			}
			$marker_data[] = array(
				'name'    => get_the_title( $post ),
				'lat'     => $lat,
				'lng'     => $lng,
				'url'     => get_permalink( $post ),
				'visited' => true,
			);
		}
		return $marker_data;
	}
}

TT_Map_Markers::init();
