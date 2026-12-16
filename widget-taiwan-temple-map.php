<?php
use Elementor\Widget_Base;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
		return array( 'general' );
	}
	public function render() {
		$api_key     = defined( 'GOOGLE_MAPS_API_KEY' ) ? GOOGLE_MAPS_API_KEY : '';
		$markers_url = esc_url( rest_url( 'taiwan-temple/v1/map-markers' ) );
		$search_url  = esc_url( rest_url( 'taiwan-temple/v1/map-search' ) );
		?>
		<style>
		#map-canvas .gm-svpc img { max-width: initial; }
		.tt-map-section {
			max-width: 1140px; margin: 0 auto; padding: 8px 16px 28px;
			color: #333; font-size: 15px; line-height: 1.55;
		}
		.tt-map-head { margin: 0 0 14px; }
		.tt-map-head h2 {
			margin: 0 0 6px; font-size: 23px; line-height: 1.35;
			color: #2b4a4f; letter-spacing: .04em; font-weight: 700;
		}
		.tt-map-head h2:after {
			content: ""; display: block; width: 56px; height: 3px;
			background: #d9453a; margin-top: 8px;
		}
		.tt-map-head p { margin: 10px 0 0; color: #555; font-size: 14.5px; }
		.tt-map-toolbar { margin: 0 0 12px; }
		.tt-map-search { display: flex; gap: 8px; }
		.tt-map-search input {
			flex: 1; min-width: 0; border: 2px solid #c9a96e; border-radius: 8px;
			padding: 12px 14px; font-size: 16px; font-family: inherit; background: #fff; color: #333;
		}
		.tt-map-search input:focus { outline: 0; border-color: #2b4a4f; }
		.tt-map-search button {
			border: 0; border-radius: 8px; background: #2b4a4f; color: #fff;
			padding: 0 18px; cursor: pointer; font-size: 15px; font-weight: 600; font-family: inherit;
			min-height: 48px;
		}
		.tt-map-search button:hover { background: #1f383c; }
		.tt-map-suggest {
			list-style: none; margin: 8px 0 0; padding: 0; max-height: 240px; overflow: auto;
			border: 1px solid #e5e5e5; border-radius: 8px; background: #fff;
		}
		.tt-map-suggest[hidden] { display: none !important; }
		.tt-map-suggest li { margin: 0; padding: 0; border-bottom: 1px solid #f0f0f0; }
		.tt-map-suggest li:last-child { border-bottom: 0; }
		.tt-map-suggest button {
			display: block; width: 100%; text-align: left; border: 0; background: transparent;
			padding: 10px 12px; cursor: pointer; font-size: 14px; color: #333; font-family: inherit;
		}
		.tt-map-suggest button:hover { background: #f7efe0; }
		.tt-map-suggest .tt-map-s-meta { display: block; margin-top: 2px; font-size: 12px; color: #888; }
		.tt-map-suggest .tt-map-tag {
			display: inline-block; margin-left: 6px; padding: 1px 6px; border-radius: 3px;
			font-size: 11px; line-height: 1.4; vertical-align: 1px;
		}
		.tt-map-tag.v { background: #fdecea; color: #c0392b; }
		.tt-map-tag.u { background: #e8eef0; color: #2b4a4f; }
		.tt-map-tag.p { background: #f5f0e6; color: #7a6540; }
		.tt-map-meta-row {
			display: flex; flex-wrap: wrap; gap: 12px 18px; align-items: center;
			margin-top: 10px; font-size: 13.5px;
		}
		.tt-map-legend { display: flex; gap: 14px; flex-wrap: wrap; }
		.tt-map-legend span { display: inline-flex; align-items: center; gap: 6px; }
		.tt-map-dot {
			width: 11px; height: 11px; border-radius: 50%; border: 1px solid #fff;
			box-shadow: 0 0 0 1px #999; display: inline-block;
		}
		.tt-map-dot.v { background: #c0392b; }
		.tt-map-dot.u { background: #2b4a4f; }
		.tt-map-modes { display: flex; flex-wrap: wrap; gap: 10px 14px; }
		.tt-map-modes label { display: inline-flex; align-items: center; gap: 5px; cursor: pointer; }
		.tt-map-hint { margin: 8px 0 0; font-size: 12.5px; color: #777; }
		.tt-map-tools { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
		.tt-map-tools button {
			border: 1px solid #2b4a4f; border-radius: 8px; background: #fff; color: #2b4a4f;
			padding: 8px 14px; min-height: 42px; cursor: pointer; font-size: 13.5px;
			font-family: inherit; font-weight: 600;
		}
		.tt-map-tools button:hover { background: #f5f0e6; }
		.tt-map-tools button:disabled { opacity: .55; cursor: wait; }
		.tt-map-frame {
			position: relative; width: 100%; height: min(70vh, 640px);
			border-radius: 10px; overflow: hidden; border: 1px solid #e5e5e5;
			background: #ecc080; touch-action: manipulation;
		}
		.tt-map-frame.is-loading:after {
			content: "地図を読み込み中…"; position: absolute; inset: 0; z-index: 3;
			display: flex; align-items: center; justify-content: center;
			background: rgba(236,192,128,.55); color: #2b4a4f; font-size: 14px; font-weight: 600;
		}
		.tt-map-frame.is-error:after {
			content: "地図を表示できませんでした。再読み込みしてください。";
			position: absolute; inset: 0; z-index: 3; display: flex; align-items: center;
			justify-content: center; text-align: center; padding: 16px;
			background: rgba(255,255,255,.8); color: #833; font-size: 14px;
		}
		.tt-map-frame.is-fs {
			position: fixed; inset: 0; z-index: 100000; width: 100%; height: 100%;
			border-radius: 0; border: 0; max-height: none;
		}
		.tt-map-frame.is-fs #taiwan-map-title { display: none; }
		#map-canvas { width: 100%; height: 100%; touch-action: manipulation; }
		.tt-map-frame.is-fs #map-canvas { touch-action: none; }
		#taiwan-map-title {
			position: absolute; left: 50%; top: 42%;
			transform: translate(-50%, -50%);
			font-size: clamp(28px, 5vw, 56px); color: darkslategray; opacity: 0;
			pointer-events: none; z-index: 2;
			transition: opacity 0.8s, transform 0.8s cubic-bezier(0.165, 0.84, 0.44, 1);
			font-weight: bold; letter-spacing: 0.1em; white-space: nowrap;
		}
		#taiwan-map-title.visible { opacity: 0.85; }
		#taiwan-map-title.shrink {
			top: 18px; left: 18px; transform: none; font-size: 16px;
			letter-spacing: 0.06em; opacity: 0.7;
		}
		.tt-iw { font-size: 13px; line-height: 1.45; max-width: 220px; color: #333; }
		.tt-iw a { color: #cc3366; font-weight: 700; text-decoration: none; }
		.tt-iw small { display: block; margin-top: 2px; color: #777; font-weight: 400; }
		.tt-iw-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
		.tt-iw-actions a {
			display: inline-flex; align-items: center; justify-content: center;
			min-height: 32px; padding: 4px 10px; border-radius: 6px; font-size: 12.5px; font-weight: 700;
		}
		.tt-iw-nav { background: #d9453a; color: #fff !important; }
		.tt-iw-detail { background: #f5f0e6; color: #2b4a4f !important; }
		/* 全画面ボタン: 地図右上に重ねるアイコン（Google マップ標準コントロール風）。全画面中も地図枠の中にあるので押せる */
		.tt-map-fs-btn {
			position: absolute; top: 10px; right: 10px; z-index: 5;
			width: 44px; height: 44px; padding: 0; margin: 0;
			display: flex; align-items: center; justify-content: center;
			border: 0; border-radius: 2px; background: #fff; color: #666; cursor: pointer;
			box-shadow: rgba(0, 0, 0, 0.3) 0 1px 4px -1px;
			-webkit-tap-highlight-color: transparent;
		}
		/* テーマ（Hello Elementor）の button:hover / button:focus の配色を打ち消す */
		.tt-map-frame .tt-map-fs-btn,
		.tt-map-frame .tt-map-fs-btn:hover,
		.tt-map-frame .tt-map-fs-btn:focus,
		.tt-map-frame .tt-map-fs-btn:active {
			background-color: #fff; color: #666; border: 0;
		}
		.tt-map-frame .tt-map-fs-btn:hover { background-color: #f5f5f5; }
		.tt-map-frame .tt-map-fs-btn:focus-visible { outline: 2px solid #2b4a4f; outline-offset: 2px; }
		.tt-map-fs-btn svg { width: 20px; height: 20px; display: block; fill: currentColor; pointer-events: none; }
		.tt-map-fs-btn .tt-map-fs-ico-exit { display: none; }
		.tt-map-frame.is-fs .tt-map-fs-btn .tt-map-fs-ico-enter { display: none; }
		.tt-map-frame.is-fs .tt-map-fs-btn .tt-map-fs-ico-exit { display: block; }
		.tt-map-frame.is-fs .tt-map-fs-btn {
			top: calc(10px + env(safe-area-inset-top, 0px));
			right: calc(10px + env(safe-area-inset-right, 0px));
		}
		body.tt-map-fs-lock { overflow: hidden; touch-action: none; }
		@media (min-width: 821px) {
			.tt-map-section { padding: 12px 24px 36px; }
			.tt-map-head h2 { font-size: 28px; }
			.tt-map-frame { height: min(80vh, 720px); }
		}
		</style>
		<section class="tt-map-section" id="tt-map-section" aria-labelledby="tt-map-heading">
			<header class="tt-map-head">
				<h2 id="tt-map-heading">地図から探す</h2>
				<p>台湾の登記寺廟（約1.2万件）を地図と検索で探せます。赤いピンは訪問記あり、暗色は登記データです。広域では登記を間引き表示し、ズームすると付近のすべてが出ます。</p>
			</header>
			<div class="tt-map-toolbar">
				<div class="tt-map-search">
					<input id="tt-map-q" type="search" placeholder="例：龍山寺／台北駅／高雄市苓雅區" autocomplete="off" enterkeyhint="search" />
					<button type="button" id="tt-map-go">検索</button>
				</div>
				<ul class="tt-map-suggest" id="tt-map-suggest" hidden></ul>
				<div class="tt-map-meta-row">
					<div class="tt-map-legend" aria-label="凡例">
						<span><i class="tt-map-dot v"></i>訪問記あり</span>
						<span><i class="tt-map-dot u"></i>登記データ</span>
					</div>
					<div class="tt-map-modes" role="radiogroup" aria-label="表示切替">
						<label><input type="radio" name="tt-map-mode" value="hybrid" checked> 標準</label>
						<label><input type="radio" name="tt-map-mode" value="visited"> 訪問のみ</label>
						<label><input type="radio" name="tt-map-mode" value="all"> この付近</label>
					</div>
				</div>
				<div class="tt-map-tools">
					<button type="button" id="tt-map-near">現在地付近</button>
				</div>
				<p class="tt-map-hint" id="tt-map-hint">標準：広域でも登記ピンを間引き表示（約1.2万件中）。拡大するとこの付近の詳細が出ます。名前検索でも全件から探せます。</p>
			</div>
			<div class="tt-map-frame" id="tt-map-frame">
				<div id="taiwan-map-title">台湾寺マップ</div>
				<div id="map-canvas"></div>
				<button type="button" class="tt-map-fs-btn" id="tt-map-fs" aria-label="地図を全画面" aria-pressed="false" title="地図を全画面">
					<svg class="tt-map-fs-ico-enter" viewBox="0 0 18 18" aria-hidden="true" focusable="false"><path d="M0 0v6h2V2h4V0H0zm16 0h-4v2h4v4h2V0h-2zm0 16h-4v2h6v-6h-2v4zM2 12H0v6h6v-2H2v-4z"/></svg>
					<svg class="tt-map-fs-ico-exit" viewBox="0 0 18 18" aria-hidden="true" focusable="false"><path d="M4 4H0v2h6V0H4v4zm10 0V0h-2v6h6V4h-4zm-2 14h2v-4h4v-2h-6v6zM0 14h4v4h2v-6H0v2z"/></svg>
				</button>
			</div>
		</section>
		<script>
		window.TT_MAP_BOOT = {
			key: <?php echo wp_json_encode( $api_key ); ?>,
			markersUrl: <?php echo wp_json_encode( $markers_url ); ?>,
			searchUrl: <?php echo wp_json_encode( $search_url ); ?>,
			styles: <?php
				echo wp_json_encode( array(
					array( 'featureType' => 'all', 'elementType' => 'geometry', 'stylers' => array( array( 'color' => '#cb8536' ) ) ),
					array( 'featureType' => 'all', 'elementType' => 'labels.icon', 'stylers' => array( array( 'visibility' => 'off' ) ) ),
					array( 'featureType' => 'water', 'elementType' => 'all', 'stylers' => array( array( 'color' => '#ecc080' ), array( 'lightness' => -20 ) ) ),
					array( 'featureType' => 'road', 'elementType' => 'geometry', 'stylers' => array( array( 'lightness' => 10 ), array( 'saturation' => -30 ) ) ),
				) );
			?>
		};
		(function(){
			var frame = document.getElementById('tt-map-frame');
			if (!frame) return;
			var started = false;
			function loadScript(src) {
				return new Promise(function(resolve, reject) {
					var s = document.createElement('script');
					s.src = src;
					s.async = true;
					s.onload = function(){ resolve(); };
					s.onerror = function(){ reject(new Error('script')); };
					document.head.appendChild(s);
				});
			}
			function boot() {
				if (started) return;
				started = true;
				frame.classList.add('is-loading');
				frame.classList.remove('is-error');
				var key = (window.TT_MAP_BOOT && window.TT_MAP_BOOT.key) || '';
				var mapsUrl = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&libraries=places,geometry';
				var clusterUrl = 'https://unpkg.com/@googlemaps/markerclusterer/dist/index.min.js';
				Promise.resolve()
					.then(function(){ return (window.google && google.maps) ? null : loadScript(mapsUrl); })
					.then(function(){ return (window.markerClusterer) ? null : loadScript(clusterUrl); })
					.then(function(){
						if (typeof window.ttMapInit === 'function') window.ttMapInit();
						frame.classList.remove('is-loading');
					})
					.catch(function(){
						frame.classList.remove('is-loading');
						frame.classList.add('is-error');
					});
			}
			if ('IntersectionObserver' in window) {
				var io = new IntersectionObserver(function(entries){
					if (entries[0] && entries[0].isIntersecting) {
						io.disconnect();
						boot();
					}
				}, { rootMargin: '240px 0px' });
				io.observe(frame);
			} else {
				boot();
			}
			document.addEventListener('click', function(e){
				var t = e.target;
				if (!started && t && (t.id === 'tt-map-near' || t.id === 'tt-map-fs' || t.id === 'tt-map-go' || (t.closest && t.closest('#tt-map-fs')))) boot();
			});
		})();
		</script>
		<script>
		window.ttMapInit = function(){
		if (window.__ttMapInited) return;
		window.__ttMapInited = true;
		var cfg = window.TT_MAP_BOOT || {};
		var mapDiv = document.getElementById("map-canvas");
		var mapFrame = document.getElementById("tt-map-frame");
		var mapTitle = document.getElementById("taiwan-map-title");
		var markersUrl = cfg.markersUrl;
		var searchUrl = cfg.searchUrl;
		var MIN_ZOOM_ALL = 8;
		var PLACE_ZOOM = 14;
		var NEAR_ZOOM = 14;
		var displayMode = 'hybrid';
		var isTouch = window.matchMedia('(hover: none), (pointer: coarse)').matches;
		var mapStyles = cfg.styles || [];
		var map = new google.maps.Map(mapDiv, {
			center: new google.maps.LatLng(23.823538, 121.030859),
			zoom: 7,
			styles: mapStyles,
			mapTypeControl: false,
			streetViewControl: true,
			fullscreenControl: false,
			// スマホ: 1本指スクロールはページ優先、地図移動は2本指（ページ拡大との衝突を減らす）
			gestureHandling: isTouch ? 'cooperative' : 'greedy'
		});

		var visitedIcon = {
			path: google.maps.SymbolPath.CIRCLE, scale: 8,
			fillColor: '#c0392b', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2
		};
		var otherIcon = {
			path: google.maps.SymbolPath.CIRCLE, scale: 5,
			fillColor: '#2b4a4f', fillOpacity: 0.85, strokeColor: '#fff', strokeWeight: 1
		};

		var visitedMarkers = [];
		var visitedReady = false;
		var otherMarkers = [];
		var otherCluster = null;
		var openInfo = null;
		var idleTimer = null;
		var lastFetchKey = '';
		var fetchSeq = 0;
		var searchTimer = null;
		var searchSeq = 0;
		var meMarker = null;
		var meAccuracy = null;
		var placesService = null;
		var autocompleteService = null;
		try {
			placesService = new google.maps.places.PlacesService(map);
			autocompleteService = new google.maps.places.AutocompleteService();
		} catch (e) {}

		function esc(s) {
			return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
				return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
			});
		}
		function navUrl(lat, lng) {
			return 'https://www.google.com/maps/dir/?api=1&destination='
				+ encodeURIComponent((+lat) + ',' + (+lng)) + '&travelmode=walking';
		}
		function closeInfo() {
			if (openInfo) { openInfo.close(); openInfo = null; }
		}
		function iwHtml(item) {
			var templeUrl = item.temple_url || item.url;
			var actions = '<div class="tt-iw-actions">'
				+ '<a class="tt-iw-nav" href="'+esc(navUrl(item.lat, item.lng))+'" target="_blank" rel="noopener">ナビ</a>';
			if (item.visited) {
				actions += '<a class="tt-iw-detail" href="'+esc(item.url)+'">訪問記</a>'
					+ '<a class="tt-iw-detail" href="'+esc(templeUrl)+'">寺廟DB</a>';
			} else {
				actions += '<a class="tt-iw-detail" href="'+esc(templeUrl)+'">寺廟DB</a>';
			}
			actions += '</div>';
			return '<div class="tt-iw">'
				+ '<strong>'+esc(item.name)+'</strong>'
				+ '<small>'+(item.visited ? '訪問記あり' : '登記データ')+'</small>'
				+ actions + '</div>';
		}
		function makeMarker(item) {
			var m = new google.maps.Marker({
				position: { lat: item.lat, lng: item.lng },
				icon: item.visited ? visitedIcon : otherIcon,
				zIndex: item.visited ? 2 : 1,
				title: item.name
			});
			var iw = new google.maps.InfoWindow({ content: iwHtml(item) });
			m.addListener('click', function() {
				closeInfo();
				iw.open(map, m);
				openInfo = iw;
			});
			m.__ttItem = item;
			m.__ttInfo = iw;
			return m;
		}
		function parseRaw(raw) {
			var out = [];
			for (var i = 0; i < raw.length; i++) {
				var row = raw[i];
				if (Array.isArray(row)) {
					out.push({
						name: row[0], lat: row[1], lng: row[2], url: row[3],
						visited: !!row[4], temple_url: row[5] || row[3]
					});
				} else if (row && row.name) {
					out.push({
						name: row.name, lat: +row.lat, lng: +row.lng,
						url: row.url, visited: !!row.visited,
						temple_url: row.temple_url || row.url,
						subtitle: row.subtitle || ''
					});
				}
			}
			return out;
		}
		function clearOthers() {
			if (otherCluster) {
				otherCluster.clearMarkers();
				otherCluster.setMap(null);
				otherCluster = null;
			}
			for (var i = 0; i < otherMarkers.length; i++) {
				otherMarkers[i].setMap(null);
			}
			otherMarkers = [];
		}
		function setVisited(list) {
			for (var i = 0; i < visitedMarkers.length; i++) {
				visitedMarkers[i].setMap(null);
			}
			visitedMarkers = [];
			for (var j = 0; j < list.length; j++) {
				if (!list[j].visited) continue;
				var m = makeMarker(list[j]);
				m.setMap(map);
				visitedMarkers.push(m);
			}
			visitedReady = true;
		}
		function setOthers(list) {
			clearOthers();
			var arr = [];
			for (var i = 0; i < list.length; i++) {
				if (list[i].visited) continue;
				arr.push(makeMarker(list[i]));
			}
			otherMarkers = arr;
			if (!arr.length) return;
			if (window.markerClusterer && markerClusterer.MarkerClusterer) {
				otherCluster = new markerClusterer.MarkerClusterer({ map: map, markers: arr });
			} else {
				for (var k = 0; k < arr.length; k++) arr[k].setMap(map);
			}
		}
		function currentBbox() {
			var b = map.getBounds();
			if (!b) return '';
			var sw = b.getSouthWest(), ne = b.getNorthEast();
			return [sw.lng(), sw.lat(), ne.lng(), ne.lat()].join(',');
		}
		function fetchKey() {
			return displayMode + '|' + Math.floor(map.getZoom()) + '|' + currentBbox();
		}
		function needsNearby(zoom) {
			return displayMode !== 'visited' && zoom >= MIN_ZOOM_ALL;
		}
		function loadMarkers(force) {
			var key = fetchKey();
			if (!force && key === lastFetchKey) return;
			lastFetchKey = key;
			var zoom = map.getZoom();
			var seq = ++fetchSeq;
			var params = new URLSearchParams();
			params.set('mode', displayMode === 'all' ? 'all' : (displayMode === 'visited' ? 'visited' : 'hybrid'));
			params.set('zoom', String(Math.floor(zoom)));
			var bbox = currentBbox();
			if (bbox && needsNearby(zoom)) {
				params.set('bbox', bbox);
			}
			fetch(markersUrl + '?' + params.toString())
				.then(function(r){ return r.json(); })
				.then(function(raw){
					if (seq !== fetchSeq) return;
					var items = parseRaw(raw || []);
					var vis = [], oth = [];
					for (var i = 0; i < items.length; i++) {
						if (items[i].visited) vis.push(items[i]); else oth.push(items[i]);
					}
					if (!visitedReady) {
						if (vis.length) setVisited(vis);
					} else if (force && vis.length) {
						setVisited(vis);
					}
					if (displayMode === 'visited') {
						clearOthers();
					} else {
						// 広域は間引き登記、ズーム後は付近の登記
						setOthers(oth);
					}
					updateHint();
				})
				.catch(function(){});
		}
		function updateHint() {
			var el = document.getElementById('tt-map-hint');
			if (!el) return;
			var z = map.getZoom();
			var othN = otherMarkers.length;
			if (displayMode === 'visited') {
				el.textContent = '訪問記がある寺廟だけを表示しています。';
			} else if (z < MIN_ZOOM_ALL) {
				el.textContent = '広域表示：訪問ピン＋登記の間引き（いま暗色 ' + othN + '件）。拡大するとこの付近の詳細が出ます。検索窓からは全件を探せます。';
			} else {
				el.textContent = 'この付近の寺廟を表示中（訪問＋登記、最大約900件）。';
			}
		}

		function goToLatLng(lat, lng, zoom) {
			map.panTo({ lat: +lat, lng: +lng });
			if (typeof zoom === 'number') {
				map.setZoom(zoom);
			} else if (map.getZoom() < MIN_ZOOM_ALL) {
				map.setZoom(MIN_ZOOM_ALL + 1);
			}
		}
		function openTempleInfo(item) {
			setTimeout(function(){
				loadMarkers(true);
				setTimeout(function(){
					var pool = visitedMarkers.concat(otherMarkers);
					for (var k = 0; k < pool.length; k++) {
						var it = pool[k].__ttItem;
						if (it && it.name === item.name && Math.abs(it.lat - item.lat) < 0.0002) {
							closeInfo();
							pool[k].__ttInfo.open(map, pool[k]);
							openInfo = pool[k].__ttInfo;
							break;
						}
					}
				}, 400);
			}, 200);
		}
		function hideSuggest() {
			var box = document.getElementById('tt-map-suggest');
			box.hidden = true;
			box.innerHTML = '';
		}
		function renderSuggest(items) {
			var box = document.getElementById('tt-map-suggest');
			box.innerHTML = '';
			if (!items.length) {
				box.innerHTML = '<li><button type="button" disabled>見つかりません</button></li>';
				box.hidden = false;
				return;
			}
			items.forEach(function(item){
				var li = document.createElement('li');
				var b = document.createElement('button');
				b.type = 'button';
				var tag = item.kind === 'place'
					? '<span class="tt-map-tag p">場所</span>'
					: (item.visited
						? '<span class="tt-map-tag v">訪問</span>'
						: '<span class="tt-map-tag u">登記</span>');
				b.innerHTML = esc(item.name) + tag
					+ (item.subtitle ? '<span class="tt-map-s-meta">' + esc(item.subtitle) + '</span>' : '');
				b.onclick = function() {
					hideSuggest();
					if (item.kind === 'place') {
						resolvePlace(item.placeId);
						return;
					}
					goToLatLng(item.lat, item.lng);
					openTempleInfo(item);
				};
				li.appendChild(b);
				box.appendChild(li);
			});
			box.hidden = false;
		}
		function resolvePlace(placeId) {
			if (!placesService || !placeId) return;
			placesService.getDetails({
				placeId: placeId,
				fields: ['geometry', 'name', 'formatted_address']
			}, function(place, status) {
				if (status !== google.maps.places.PlacesServiceStatus.OK || !place || !place.geometry) return;
				var loc = place.geometry.location;
				var lat = loc.lat(), lng = loc.lng();
				if (place.geometry.viewport) {
					map.fitBounds(place.geometry.viewport);
					if (map.getZoom() > 16) map.setZoom(16);
					if (map.getZoom() < MIN_ZOOM_ALL) map.setZoom(MIN_ZOOM_ALL + 1);
				} else {
					goToLatLng(lat, lng, PLACE_ZOOM);
				}
				closeInfo();
				var iw = new google.maps.InfoWindow({
					content: '<div class="tt-iw"><strong>' + esc(place.name || '場所') + '</strong>'
						+ '<small>' + esc(place.formatted_address || '地図上の場所') + '</small>'
						+ '<div class="tt-iw-actions">'
						+ '<a class="tt-iw-nav" href="'+esc(navUrl(lat, lng))+'" target="_blank" rel="noopener">ナビ</a>'
						+ '</div></div>',
					position: { lat: lat, lng: lng }
				});
				iw.open(map);
				openInfo = iw;
				setTimeout(function(){ loadMarkers(true); }, 250);
			});
		}
		function fetchTempleResults(q) {
			return fetch(searchUrl + '?q=' + encodeURIComponent(q))
				.then(function(r){ return r.json(); })
				.then(function(rows){
					return (rows || []).map(function(row){
						return {
							kind: 'temple',
							name: row.name,
							lat: +row.lat,
							lng: +row.lng,
							url: row.url,
							visited: !!row.visited,
							subtitle: row.subtitle || ''
						};
					});
				})
				.catch(function(){ return []; });
		}
		function fetchPlaceResults(q) {
			return new Promise(function(resolve){
				if (!autocompleteService) { resolve([]); return; }
				autocompleteService.getPlacePredictions({
					input: q,
					componentRestrictions: { country: 'tw' },
					language: 'ja'
				}, function(preds, status) {
					if (status !== google.maps.places.PlacesServiceStatus.OK || !preds) {
						resolve([]);
						return;
					}
					resolve(preds.slice(0, 6).map(function(p){
						return {
							kind: 'place',
							name: p.structured_formatting && p.structured_formatting.main_text
								? p.structured_formatting.main_text
								: p.description,
							subtitle: p.structured_formatting && p.structured_formatting.secondary_text
								? p.structured_formatting.secondary_text
								: (p.description || ''),
							placeId: p.place_id
						};
					}));
				});
			});
		}
		function runSearch() {
			var q = (document.getElementById('tt-map-q').value || '').trim();
			if (!q) { hideSuggest(); return; }
			var seq = ++searchSeq;
			Promise.all([fetchTempleResults(q), fetchPlaceResults(q)])
				.then(function(parts){
					if (seq !== searchSeq) return;
					var temples = parts[0] || [];
					var places = parts[1] || [];
					// 寺廟を優先し、合計は多すぎないよう抑える
					var merged = temples.slice(0, 12).concat(places);
					renderSuggest(merged.slice(0, 16));
				});
		}
		function scheduleSearch() {
			clearTimeout(searchTimer);
			searchTimer = setTimeout(runSearch, 280);
		}

		function setFullscreen(on) {
			if (!mapFrame) return;
			var btn = document.getElementById('tt-map-fs');
			if (on) {
				mapFrame.classList.add('is-fs');
				document.body.classList.add('tt-map-fs-lock');
				map.setOptions({ gestureHandling: 'greedy' });
				if (btn) {
					btn.setAttribute('aria-label', '全画面を閉じる');
					btn.setAttribute('title', '全画面を閉じる');
					btn.setAttribute('aria-pressed', 'true');
				}
			} else {
				mapFrame.classList.remove('is-fs');
				document.body.classList.remove('tt-map-fs-lock');
				map.setOptions({ gestureHandling: isTouch ? 'cooperative' : 'greedy' });
				if (btn) {
					btn.setAttribute('aria-label', '地図を全画面');
					btn.setAttribute('title', '地図を全画面');
					btn.setAttribute('aria-pressed', 'false');
				}
			}
			setTimeout(function(){ google.maps.event.trigger(map, 'resize'); }, 50);
		}
		function goNearMe() {
			var btn = document.getElementById('tt-map-near');
			var hint = document.getElementById('tt-map-hint');
			if (!navigator.geolocation) {
				if (hint) hint.textContent = 'この端末では現在地を取得できません。地名検索をご利用ください。';
				return;
			}
			if (btn) btn.disabled = true;
			if (hint) hint.textContent = '現在地を取得しています…';
			navigator.geolocation.getCurrentPosition(function(pos) {
				if (btn) btn.disabled = false;
				var lat = pos.coords.latitude, lng = pos.coords.longitude;
				if (meMarker) meMarker.setMap(null);
				if (meAccuracy) meAccuracy.setMap(null);
				meMarker = new google.maps.Marker({
					position: { lat: lat, lng: lng },
					map: map,
					title: '現在地',
					zIndex: 5,
					icon: {
						path: google.maps.SymbolPath.CIRCLE, scale: 9,
						fillColor: '#1a73e8', fillOpacity: 1,
						strokeColor: '#fff', strokeWeight: 2
					}
				});
				var acc = pos.coords.accuracy || 80;
				meAccuracy = new google.maps.Circle({
					map: map, center: { lat: lat, lng: lng },
					radius: Math.min(Math.max(acc, 40), 400),
					fillColor: '#1a73e8', fillOpacity: 0.12,
					strokeColor: '#1a73e8', strokeOpacity: 0.35, strokeWeight: 1
				});
				map.panTo({ lat: lat, lng: lng });
				map.setZoom(NEAR_ZOOM);
				displayMode = 'hybrid';
				var radios = document.querySelectorAll('input[name="tt-map-mode"]');
				for (var i = 0; i < radios.length; i++) {
					radios[i].checked = (radios[i].value === 'hybrid');
				}
				lastFetchKey = '';
				loadMarkers(true);
				if (hint) hint.textContent = '現在地付近の寺廟を表示しています。ピンを押すとナビできます。';
				if (isTouch && mapFrame && !mapFrame.classList.contains('is-fs')) {
					setFullscreen(true);
				}
			}, function(err) {
				if (btn) btn.disabled = false;
				var msg = '現在地を取得できませんでした。';
				if (err && err.code === 1) msg = '現在地の許可が必要です。ブラウザの設定で位置情報を許可してください。';
				if (hint) hint.textContent = msg + ' 地名検索でも探せます。';
			}, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
		}

		document.querySelector('.tt-map-modes').addEventListener('change', function(e) {
			if (e.target && e.target.name === 'tt-map-mode') {
				displayMode = e.target.value;
				lastFetchKey = '';
				loadMarkers(true);
			}
		});
		document.getElementById('tt-map-near').onclick = goNearMe;
		document.getElementById('tt-map-fs').onclick = function() {
			setFullscreen(!(mapFrame && mapFrame.classList.contains('is-fs')));
		};
		document.addEventListener('keydown', function(e){
			if (e.key === 'Escape' && mapFrame && mapFrame.classList.contains('is-fs')) setFullscreen(false);
		});
		document.getElementById('tt-map-go').onclick = runSearch;
		document.getElementById('tt-map-q').addEventListener('keydown', function(e){
			if (e.key === 'Enter') { e.preventDefault(); clearTimeout(searchTimer); runSearch(); }
		});
		document.getElementById('tt-map-q').addEventListener('input', function(){
			var q = (this.value || '').trim();
			if (q.length < 2) { hideSuggest(); return; }
			scheduleSearch();
		});
		document.addEventListener('click', function(e){
			var box = document.getElementById('tt-map-suggest');
			var toolbar = document.querySelector('.tt-map-toolbar');
			if (box && toolbar && !toolbar.contains(e.target)) hideSuggest();
		});

		(function titleAnim() {
			var observer = new window.IntersectionObserver(function(entries) {
				if (entries[0].isIntersecting) {
					if (mapTitle) {
						mapTitle.classList.add('visible');
						setTimeout(function(){ mapTitle.classList.add('shrink'); }, 1800);
					}
					observer.disconnect();
				}
			}, { threshold: 0.15 });
			observer.observe(mapDiv);
		})();

		map.addListener('idle', function() {
			clearTimeout(idleTimer);
			idleTimer = setTimeout(function(){ loadMarkers(false); }, 300);
		});

		// 初回から hybrid（訪問＋広域の間引き登記）を載せる
		fetch(markersUrl + '?mode=hybrid&zoom=7')
			.then(function(r){ return r.json(); })
			.then(function(raw){
				var items = parseRaw(raw || []);
				var vis = [], oth = [];
				for (var i = 0; i < items.length; i++) {
					if (items[i].visited) vis.push(items[i]); else oth.push(items[i]);
				}
				if (vis.length) setVisited(vis);
				setOthers(oth);
				updateHint();
			})
			.catch(function(){});
		};
		</script>
		<?php
	}
}
