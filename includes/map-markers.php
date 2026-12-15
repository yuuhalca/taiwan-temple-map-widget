<?php
/**
 * マップ用マーカーデータ（キャッシュ＋ bbox / zoom フィルタ）。
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TT_Map_Markers {

	const CACHE_KEY   = 'tt_map_markers_v3';
	const CACHE_TTL   = DAY_IN_SECONDS;
	const MAX_RETURN  = 900;
	// ズームが深いと bbox 内の未訪問を返す。広域は訪問＋間引きサンプル。
	const MIN_ZOOM_ALL = 8;
	// 台湾全体ビューでも「登記がたくさんある」ことが分かるよう未訪問を間引き表示。
	const OVERVIEW_UNVISITED = 420;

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
				'args'                => array(
					'bbox' => array(
						'description' => 'west,south,east,north',
						'type'        => 'string',
						'required'    => false,
					),
					'zoom' => array(
						'type'    => 'number',
						'required'=> false,
					),
					'mode' => array(
						'type'    => 'string',
						'required'=> false,
						'default' => 'hybrid',
					),
				),
			)
		);
		register_rest_route(
			'taiwan-temple/v1',
			'/map-search',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_search' ),
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 */
	public static function rest_markers( $request ) {
		$mode = sanitize_key( (string) $request->get_param( 'mode' ) );
		if ( ! in_array( $mode, array( 'visited', 'all', 'unvisited', 'hybrid' ), true ) ) {
			$mode = 'hybrid';
		}
		$zoom = $request->get_param( 'zoom' );
		$zoom = is_numeric( $zoom ) ? (float) $zoom : 7.0;
		$bbox = self::parse_bbox( (string) $request->get_param( 'bbox' ) );

		$data = self::query_markers( $mode, $zoom, $bbox );
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'public, max-age=120' );
		return $response;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 */
	public static function rest_search( $request ) {
		$q = trim( (string) $request->get_param( 'q' ) );
		$q = preg_replace( '/\s+/u', ' ', $q );
		if ( $q === '' || mb_strlen( $q ) > 40 ) {
			return new WP_REST_Response( array() );
		}

		$out  = array();
		$seen = array();

		// 1) 名前（キャッシュ）
		$all = self::get_markers_compact();
		$ql  = mb_strtolower( $q );
		foreach ( $all as $row ) {
			$name = isset( $row[0] ) ? (string) $row[0] : '';
			if ( $name === '' ) {
				continue;
			}
			if ( false === mb_stripos( $name, $q ) && false === mb_strpos( mb_strtolower( $name ), $ql ) ) {
				continue;
			}
			$key = $name . '|' . round( (float) $row[1], 5 ) . '|' . round( (float) $row[2], 5 );
			$seen[ $key ] = true;
			$temple_url    = isset( $row[5] ) && $row[5] !== '' ? (string) $row[5] : (string) $row[3];
			$out[]         = array(
				'name'       => $name,
				'lat'        => (float) $row[1],
				'lng'        => (float) $row[2],
				'url'        => (string) $row[3],
				'visited'    => ! empty( $row[4] ) ? 1 : 0,
				'temple_url' => $temple_url,
				'subtitle'   => '',
			);
			if ( count( $out ) >= 12 ) {
				break;
			}
		}

		// 2) 住所・市区（DB）— 名前候補を補完
		if ( count( $out ) < 20 && post_type_exists( 'tt_temple' ) ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_name,
						MAX(CASE WHEN m.meta_key='tt_lat' THEN m.meta_value END) AS lat,
						MAX(CASE WHEN m.meta_key='tt_lng' THEN m.meta_value END) AS lng,
						MAX(CASE WHEN m.meta_key='tt_city' THEN m.meta_value END) AS city,
						MAX(CASE WHEN m.meta_key='tt_district' THEN m.meta_value END) AS district,
						MAX(CASE WHEN m.meta_key='tt_address' THEN m.meta_value END) AS address,
						MAX(CASE WHEN m.meta_key='tt_visit_posts' THEN m.meta_value END) AS visits
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
						AND m.meta_key IN ('tt_lat','tt_lng','tt_city','tt_district','tt_address','tt_visit_posts')
					 WHERE p.post_type='tt_temple' AND p.post_status='publish'
						AND p.ID IN (
							SELECT post_id FROM {$wpdb->postmeta}
							WHERE meta_key IN ('tt_city','tt_district','tt_address','tt_name_zh')
							  AND meta_value LIKE %s
						)
					 GROUP BY p.ID
					 HAVING lat IS NOT NULL AND lat <> '' AND lng IS NOT NULL AND lng <> ''
					 LIMIT 30",
					$like
				)
			);
			foreach ( (array) $rows as $row ) {
				$lat = (float) $row->lat;
				$lng = (float) $row->lng;
				if ( ! $lat || ! $lng ) {
					continue;
				}
				$name = (string) $row->post_title;
				$key  = $name . '|' . round( $lat, 5 ) . '|' . round( $lng, 5 );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$visited    = false;
				$temple_url = home_url( user_trailingslashit( 'temple/' . $row->post_name ) );
				$url        = $temple_url;
				foreach ( preg_split( '/[^0-9]+/', (string) $row->visits ) as $vid ) {
					$vid = (int) $vid;
					if ( $vid > 0 && get_post_status( $vid ) === 'publish' ) {
						$visited = true;
						$plink   = get_permalink( $vid );
						if ( $plink ) {
							$url = $plink;
						}
						break;
					}
				}
				$subtitle = trim( (string) $row->city . (string) $row->district );
				if ( $row->address ) {
					$subtitle = $subtitle !== '' ? $subtitle . ' · ' . $row->address : (string) $row->address;
				}
				$out[] = array(
					'name'       => $name,
					'lat'        => $lat,
					'lng'        => $lng,
					'url'        => $url,
					'visited'    => $visited ? 1 : 0,
					'temple_url' => $temple_url,
					'subtitle'   => $subtitle,
				);
				if ( count( $out ) >= 20 ) {
					break;
				}
			}
		}

		$response = new WP_REST_Response( $out );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/**
	 * @return array{0:float,1:float,2:float,3:float}|null west,south,east,north
	 */
	public static function parse_bbox( $raw ) {
		$raw = trim( (string) $raw );
		if ( $raw === '' ) {
			return null;
		}
		$parts = array_map( 'trim', explode( ',', $raw ) );
		if ( count( $parts ) !== 4 ) {
			return null;
		}
		$west  = (float) $parts[0];
		$south = (float) $parts[1];
		$east  = (float) $parts[2];
		$north = (float) $parts[3];
		if ( ! is_finite( $west ) || ! is_finite( $south ) || ! is_finite( $east ) || ! is_finite( $north ) ) {
			return null;
		}
		if ( $west >= $east || $south >= $north ) {
			return null;
		}
		return array( $west, $south, $east, $north );
	}

	/**
	 * @param string     $mode visited|all|unvisited|hybrid
	 * @param float      $zoom Zoom level.
	 * @param array|null $bbox BBox or null.
	 * @return array<int,array>
	 */
	public static function query_markers( $mode, $zoom, $bbox ) {
		$all = self::get_markers_compact();

		// hybrid: 広域は訪問＋間引き登記。深いズームで bbox 内の未訪問も。
		if ( 'hybrid' === $mode ) {
			$visited = self::filter_rows( $all, 'visited', null, self::MAX_RETURN );
			if ( $zoom < self::MIN_ZOOM_ALL ) {
				$sample = self::sample_unvisited( $all, self::OVERVIEW_UNVISITED );
				return array_merge( $visited, $sample );
			}
			$near = self::filter_rows( $all, 'unvisited', $bbox, self::MAX_RETURN - count( $visited ) );
			return array_merge( $visited, $near );
		}

		if ( 'all' === $mode ) {
			if ( $zoom < self::MIN_ZOOM_ALL ) {
				$visited = self::filter_rows( $all, 'visited', null, self::MAX_RETURN );
				$sample  = self::sample_unvisited( $all, self::OVERVIEW_UNVISITED );
				return array_merge( $visited, $sample );
			}
			return self::filter_rows( $all, 'all', $bbox, self::MAX_RETURN );
		}

		return self::filter_rows( $all, $mode, ( 'visited' === $mode ) ? null : $bbox, self::MAX_RETURN );
	}

	/**
	 * 未訪問を格子で間引き、台湾全体にまんべんなく散らす。
	 *
	 * @param array $rows Compact rows.
	 * @param int   $limit Max unvisited.
	 * @return array<int,array>
	 */
	public static function sample_unvisited( $rows, $limit ) {
		$limit = max( 1, (int) $limit );
		$bins  = array();
		$grid  = 18; // 約 18×18 格子
		$lat0  = 21.5;
		$lng0  = 118.0;
		$dlat  = 5.0 / $grid;
		$dlng  = 5.5 / $grid;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $row ) < 5 || ! empty( $row[4] ) ) {
				continue;
			}
			$lat = (float) $row[1];
			$lng = (float) $row[2];
			$gi  = (int) floor( ( $lat - $lat0 ) / $dlat );
			$gj  = (int) floor( ( $lng - $lng0 ) / $dlng );
			$key = $gi . ':' . $gj;
			if ( ! isset( $bins[ $key ] ) ) {
				$bins[ $key ] = $row;
			}
		}
		$out = array_values( $bins );
		if ( count( $out ) > $limit ) {
			$out = array_slice( $out, 0, $limit );
		}
		// 格子が足りない場合は追加で埋める
		if ( count( $out ) < $limit ) {
			$have = array();
			foreach ( $out as $r ) {
				$have[ $r[0] . '|' . $r[1] . '|' . $r[2] ] = true;
			}
			foreach ( $rows as $row ) {
				if ( count( $out ) >= $limit ) {
					break;
				}
				if ( ! is_array( $row ) || count( $row ) < 5 || ! empty( $row[4] ) ) {
					continue;
				}
				$k = $row[0] . '|' . $row[1] . '|' . $row[2];
				if ( isset( $have[ $k ] ) ) {
					continue;
				}
				$out[] = $row;
				$have[ $k ] = true;
			}
		}
		return $out;
	}

	/**
	 * @param array      $rows Compact rows.
	 * @param string     $mode visited|all|unvisited
	 * @param array|null $bbox BBox.
	 * @param int        $limit Max rows.
	 * @return array<int,array>
	 */
	public static function filter_rows( $rows, $mode, $bbox, $limit ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $row ) < 5 ) {
				continue;
			}
			$lat = (float) $row[1];
			$lng = (float) $row[2];
			$vis = ! empty( $row[4] );
			if ( 'visited' === $mode && ! $vis ) {
				continue;
			}
			if ( 'unvisited' === $mode && $vis ) {
				continue;
			}
			if ( $bbox ) {
				list( $west, $south, $east, $north ) = $bbox;
				if ( $lng < $west || $lng > $east || $lat < $south || $lat > $north ) {
					continue;
				}
			}
			$out[] = $row;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * コンパクト配列: [name, lat, lng, url, visited(0|1), temple_url]
	 * url = 訪問時は訪問記事、未訪問は寺廟ページ。temple_url は常に寺廟ページ。
	 *
	 * @return array<int,array>
	 */
	public static function get_markers_compact( $force = false ) {
		$file = self::cache_file();
		if ( ! $force && $file && is_readable( $file ) ) {
			$raw = file_get_contents( $file );
			$j   = json_decode( (string) $raw, true );
			// v3: 6要素。古いキャッシュは破棄。
			if ( is_array( $j ) && isset( $j[0] ) && is_array( $j[0] ) && count( $j[0] ) >= 6 ) {
				return $j;
			}
		}
		$cached = $force ? false : get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached[0] ) && is_array( $cached[0] ) && count( $cached[0] ) >= 6 ) {
			return $cached;
		}

		$rows = self::build_markers();
		$out  = array();
		foreach ( $rows as $r ) {
			$temple_url = ! empty( $r['temple_url'] ) ? $r['temple_url'] : $r['url'];
			$out[]      = array(
				$r['name'],
				round( (float) $r['lat'], 5 ),
				round( (float) $r['lng'], 5 ),
				$r['url'],
				! empty( $r['visited'] ) ? 1 : 0,
				$temple_url,
			);
		}
		set_transient( self::CACHE_KEY, $out, self::CACHE_TTL );
		if ( $file ) {
			file_put_contents( $file, wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		}
		return $out;
	}

	/**
	 * @return array<int,array{name:string,lat:float,lng:float,url:string,visited:bool,temple_url:string}>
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
				$temple_url = home_url( user_trailingslashit( 'temple/' . $row->post_name ) );
				$url        = $temple_url;
				$visited    = false;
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
					'name'       => $row->post_title,
					'lat'        => $lat,
					'lng'        => $lng,
					'url'        => $url,
					'visited'    => $visited,
					'temple_url' => $temple_url,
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
			$plink = get_permalink( $post );
			$marker_data[] = array(
				'name'       => get_the_title( $post ),
				'lat'        => $lat,
				'lng'        => $lng,
				'url'        => $plink,
				'visited'    => true,
				'temple_url' => $plink,
			);
		}
		return $marker_data;
	}
}

TT_Map_Markers::init();
