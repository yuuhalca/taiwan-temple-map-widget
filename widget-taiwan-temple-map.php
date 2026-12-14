<?php
use Elementor\Widget_Base;
use Elementor\Controls_Manager;

if (!defined('ABSPATH')) exit;

class Taiwan_Temple_Map_Widget extends Widget_Base {
    public function get_name() {
        return 'taiwan_temple_map';
    }
    public function get_title() {
        return '台湾寺院マップ';
    }
    public function get_icon() {
        return 'eicon-google-maps';
    }
    public function get_categories() {
        return ['general'];
    }
    public function render() {
        // wp-config.php で define('GOOGLE_MAPS_API_KEY', 'xxxx'); と設定してください
        $api_key = defined('GOOGLE_MAPS_API_KEY') ? GOOGLE_MAPS_API_KEY : '';
        ?>
        <style>
        #map-canvas .gm-svpc img {
            max-width: initial;
        }
        #taiwan-map-title {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            font-size: 5vw;
            color: darkslategray;
            opacity: 0;
            pointer-events: none;
            z-index: 1000;
            transition: opacity 0.8s, transform 0.8s cubic-bezier(0.165, 0.84, 0.44, 1);
            font-weight: bold;
            letter-spacing: 0.1em;
        }
        #taiwan-map-title.shrink {
            /* 中央→左下の内側へ自然に移動 */
            transform: scale(0.5) translate(calc(-120vw + 50%), calc(65vh - 50%));
            opacity: 1;
        }
        #taiwan-map-title.visible {
            opacity: 1;
        }
        </style>
        <div style="position:relative;width:100%;height:80vh;">
            <div id="taiwan-map-title">台湾寺マップ</div>
            <div id="map-canvas" style="width:100%;height:100%;"></div>
        </div>
        <?php
        // 寺廟DB (tt_temple) があればそれをデータ源に。なければ従来の訪問記事 geo_*。
        $markerData = [];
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
            $visit_permalinks = [];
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
                        if ( get_post_status( $vid ) === 'publish' ) {
                            $visit_permalinks[ $vid ] = get_permalink( $vid );
                        } else {
                            $visit_permalinks[ $vid ] = '';
                        }
                    }
                    if ( $visit_permalinks[ $vid ] ) {
                        $visited = true;
                        $url     = $visit_permalinks[ $vid ];
                        break;
                    }
                }
                $markerData[] = [
                    'name'    => $row->post_title,
                    'lat'     => $lat,
                    'lng'     => $lng,
                    'url'     => $url,
                    'visited' => $visited,
                ];
            }
        } else {
            $posts = get_posts([
                'posts_per_page' => -1,
                'post_type'      => 'post',
                'meta_query'     => [
                    [
                        'key'     => 'geo_latitude',
                        'compare' => '!=',
                        'value'   => '',
                    ],
                ],
            ]);
            foreach ( $posts as $post ) {
                $lat = (float) get_post_meta( $post->ID, 'geo_latitude', true );
                $lng = (float) get_post_meta( $post->ID, 'geo_longitude', true );
                if ( ! $lat || ! $lng ) {
                    continue;
                }
                if ( $lat < 21.5 || $lat > 26.5 || $lng < 118.0 || $lng > 123.5 ) {
                    continue;
                }
                $markerData[] = [
                    'name'    => get_the_title( $post ),
                    'lat'     => $lat,
                    'lng'     => $lng,
                    'url'     => get_permalink( $post ),
                    'visited' => true,
                ];
            }
        }
        ?>
        <script src="//maps.googleapis.com/maps/api/js?key=<?php echo esc_attr($api_key); ?>&libraries=places,geometry,places"></script>
        <script src="https://unpkg.com/@googlemaps/markerclusterer/dist/index.min.js"></script>
        <script>
        var marker = [], infoWindow = [];
    var mapDiv = document.getElementById("map-canvas");
    var mapTitle = document.getElementById("taiwan-map-title");
        var mapStyles = [
            {
                "featureType": "all",
                "elementType": "all",
                "stylers": [
                    {
                        "color": "#ff7000"
                    },
                    {
                        "lightness": "69"
                    },
                    {
                        "saturation": "100"
                    },
                    {
                        "weight": "1.17"
                    },
                    {
                        "gamma": "2.04"
                    }
                ]
            },
            {
                "featureType": "all",
                "elementType": "geometry",
                "stylers": [
                    {
                        "color": "#cb8536"
                    }
                ]
            },
            {
                "featureType": "all",
                "elementType": "labels",
                "stylers": [
                    {
                        "color": "#ffb471"
                    },
                    {
                        "lightness": "66"
                    },
                    {
                        "saturation": "100"
                    }
                ]
            },
            {
                "featureType": "all",
                "elementType": "labels.text.fill",
                "stylers": [
                    {
                        "gamma": 0.01
                    },
                    {
                        "lightness": 20
                    }
                ]
            },
            {
                "featureType": "all",
                "elementType": "labels.text.stroke",
                "stylers": [
                    {
                        "saturation": -31
                    },
                    {
                        "lightness": -33
                    },
                    {
                        "weight": 2
                    },
                    {
                        "gamma": 0.8
                    }
                ]
            },
            {
                "featureType": "all",
                "elementType": "labels.icon",
                "stylers": [
                    {
                        "visibility": "off"
                    }
                ]
            },
            {
                "featureType": "landscape",
                "elementType": "all",
                "stylers": [
                    {
                        "lightness": "-8"
                    },
                    {
                        "gamma": "0.98"
                    },
                    {
                        "weight": "2.45"
                    },
                    {
                        "saturation": "26"
                    }
                ]
            },
            {
                "featureType": "landscape",
                "elementType": "geometry",
                "stylers": [
                    {
                        "lightness": 30
                    },
                    {
                        "saturation": 30
                    }
                ]
            },
            {
                "featureType": "poi",
                "elementType": "geometry",
                "stylers": [
                    {
                        "saturation": 20
                    }
                ]
            },
            {
                "featureType": "poi.park",
                "elementType": "geometry",
                "stylers": [
                    {
                        "lightness": 20
                    },
                    {
                        "saturation": -20
                    }
                ]
            },
            {
                "featureType": "road",
                "elementType": "geometry",
                "stylers": [
                    {
                        "lightness": 10
                    },
                    {
                        "saturation": -30
                    }
                ]
            },
            {
                "featureType": "road",
                "elementType": "geometry.stroke",
                "stylers": [
                    {
                        "saturation": 25
                    },
                    {
                        "lightness": 25
                    }
                ]
            },
            {
                "featureType": "water",
                "elementType": "all",
                "stylers": [
                    {
                        "lightness": -20
                    },
                    {
                        "color": "#ecc080"
                    }
                ]
            }
        ];
        var opts = {
            center: new google.maps.LatLng(23.823538, 121.030859),
            zoom: 7,
            styles: mapStyles,
            mapTypeControl: false, // 地図・航空写真ボタンを非表示
            streetViewControl: true // ペグマン（ストリートビュー）を必ず表示
        };
        var map = new google.maps.Map(mapDiv, opts);

        // カスタムコントロール（エリア拡大ボタン・最小化対応）
        var controlDiv = document.createElement('div');
        controlDiv.style.margin = '10px';
        controlDiv.style.background = 'rgba(255,255,255,0.95)';
        controlDiv.style.borderRadius = '8px';
        controlDiv.style.boxShadow = '0 2px 6px rgba(0,0,0,0.3)';
        controlDiv.style.padding = '8px 10px';
        controlDiv.style.display = 'flex';
        controlDiv.style.flexWrap = 'wrap';
        controlDiv.style.gap = '4px';
        controlDiv.style.alignItems = 'center';
        controlDiv.style.transition = 'width 0.3s, min-width 0.3s, padding 0.3s';
        controlDiv.id = 'custom-area-control';

        // 展開状態のHTML
        var expandedHTML = `
            <input type="button" value="台湾全体" onclick="toTaiwan()" />
            <input type="button" value="台湾北部" onclick="toTN()" />
            <input type="button" value="台湾中西部" onclick="toTC()" />
            <input type="button" value="台湾中東部" onclick="toTE()" />
            <input type="button" value="台湾南部" onclick="toTS()" />
            <span id="minimize-btn" style="cursor:pointer;font-size:18px;margin-left:8px;">◀</span>
        `;
        // 最小化状態のHTML
        var minimizedHTML = `<span id="expand-btn" style="cursor:pointer;font-size:18px;">▶</span>`;

        controlDiv.innerHTML = expandedHTML;
        map.controls[google.maps.ControlPosition.TOP_LEFT].push(controlDiv);

        // 最小化・展開の切り替え
        function minimizeControl() {
            controlDiv.innerHTML = minimizedHTML;
            controlDiv.style.minWidth = '32px';
            controlDiv.style.width = '32px';
            controlDiv.style.padding = '8px 6px';
            // ▶ボタンにイベントを付与
            var expandBtn = document.getElementById('expand-btn');
            if(expandBtn) expandBtn.onclick = function(e) {
                e.stopPropagation();
                expandControl();
            };
        }
        function expandControl() {
            controlDiv.innerHTML = expandedHTML;
            controlDiv.style.minWidth = '';
            controlDiv.style.width = '';
            controlDiv.style.padding = '8px 10px';
            setMinimizeEvent();
        }
        function setMinimizeEvent() {
            var minBtn = document.getElementById('minimize-btn');
            if(minBtn) minBtn.onclick = function(e) {
                e.stopPropagation();
                minimizeControl();
            };
        }
        // 地図が表示されたら3秒後に最小化（IntersectionObserver使用）
        function startMinimizeTimerWhenVisible() {
            var observer = new window.IntersectionObserver(function(entries) {
                if(entries[0].isIntersecting) {
                    // タイトルアニメーション
                    if(mapTitle) {
                        mapTitle.classList.add('visible');
                        setTimeout(function(){
                            mapTitle.classList.add('shrink');
                        }, 2000);
                    }
                    setTimeout(minimizeControl, 3000);
                    observer.disconnect();
                }
            }, { threshold: 0.1 });
            observer.observe(mapDiv);
        }
        startMinimizeTimerWhenVisible();
        setMinimizeEvent();
        var markerData = <?php echo json_encode($markerData, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
        var centerLat = 0, centerLng = 0;
        var visitedIcon = {
            path: google.maps.SymbolPath.CIRCLE,
            scale: 7,
            fillColor: '#c0392b',
            fillOpacity: 1,
            strokeColor: '#fff',
            strokeWeight: 1.5
        };
        var otherIcon = {
            path: google.maps.SymbolPath.CIRCLE,
            scale: 5,
            fillColor: '#2b4a4f',
            fillOpacity: 0.85,
            strokeColor: '#fff',
            strokeWeight: 1
        };
        var allMarkers = [];
        for (var i = 0; i < markerData.length; i++) {
            centerLat += markerData[i]['lat'];
            centerLng += markerData[i]['lng'];
            var markerLatLng = new google.maps.LatLng({
                lat: markerData[i]['lat'],
                lng: markerData[i]['lng']
            });
            marker[i] = new google.maps.Marker({
                position: markerLatLng,
                icon: markerData[i]['visited'] ? visitedIcon : otherIcon,
                zIndex: markerData[i]['visited'] ? 2 : 1
            });
            infoWindow[i] = new google.maps.InfoWindow({
                content: '<div class="sample"><a href="'+markerData[i]['url']+'">' + markerData[i]['name'] + '</a>'
                    + (markerData[i]['visited'] ? '<br><small>訪問記あり</small>' : '<br><small>登記データ</small>') + '</div>'
            });
            (function(idx){
                marker[idx].addListener('click', function() {
                    for(var s = 0; s<markerData.length; s++){
                        infoWindow[s].close();
                    }
                    infoWindow[idx].open(map, marker[idx]);
                });
            })(i);
            allMarkers.push(marker[i]);
        }
        if (window.markerClusterer && markerClusterer.MarkerClusterer) {
            new markerClusterer.MarkerClusterer({ map: map, markers: allMarkers });
        } else {
            for (var j = 0; j < allMarkers.length; j++) {
                allMarkers[j].setMap(map);
            }
        }
        function toTaiwan() {
            map.panTo(new google.maps.LatLng(23.823538, 121.030859));
            map.setZoom(7);
        }
        function toTN() {
            map.panTo(new google.maps.LatLng(25.0169639,121.2261857));
            map.setZoom(10);
        }
        function toTC() {
            map.panTo(new google.maps.LatLng(24.18492,120.3545689));
            map.setZoom(9.61);
        }
        function toTE() {
            map.panTo(new google.maps.LatLng(23.9973188,121.638203));
            map.setZoom(9.3);
        }
        function toTS() {
            map.panTo(new google.maps.LatLng(22.7256725,120.4536938));
            map.setZoom(9.13);
        }
        </script>
        <?php
    }
}
