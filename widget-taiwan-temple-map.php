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
		$api_key      = defined( 'GOOGLE_MAPS_API_KEY' ) ? GOOGLE_MAPS_API_KEY : '';
		$markers_url  = esc_url( rest_url( 'taiwan-temple/v1/map-markers' ) );
		$search_url   = esc_url( rest_url( 'taiwan-temple/v1/map-search' ) );
		?>
		<style>
		#map-canvas .gm-svpc img { max-width: initial; }
		#taiwan-map-title {
			position: absolute; left: 50%; top: 50%;
			transform: translate(-50%, -50%);
			font-size: 5vw; color: darkslategray; opacity: 0;
			pointer-events: none; z-index: 1000;
			transition: opacity 0.8s, transform 0.8s cubic-bezier(0.165, 0.84, 0.44, 1);
			font-weight: bold; letter-spacing: 0.1em;
		}
		#taiwan-map-title.shrink {
			transform: scale(0.5) translate(calc(-120vw + 50%), calc(65vh - 50%));
			opacity: 1;
		}
		#taiwan-map-title.visible { opacity: 1; }
		.tt-map-panel {
			margin: 10px; background: rgba(255,255,255,0.96);
			border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.28);
			padding: 8px 10px; font-size: 13px; color: #333; max-width: 280px;
		}
		.tt-map-panel label { display: inline-flex; align-items: center; gap: 4px; margin-right: 8px; cursor: pointer; }
		.tt-map-legend { display: flex; gap: 10px; margin: 6px 0 8px; flex-wrap: wrap; }
		.tt-map-legend span { display: inline-flex; align-items: center; gap: 5px; }
		.tt-map-dot { width: 10px; height: 10px; border-radius: 50%; border: 1px solid #fff; box-shadow: 0 0 0 1px #999; display: inline-block; }
		.tt-map-dot.v { background: #c0392b; }
		.tt-map-dot.u { background: #2b4a4f; }
		.tt-map-search { display: flex; gap: 4px; margin-top: 4px; }
		.tt-map-search input {
			flex: 1; min-width: 0; border: 1px solid #ccc; border-radius: 4px;
			padding: 6px 8px; font-size: 13px;
		}
		.tt-map-search button {
			border: 0; border-radius: 4px; background: #2b4a4f; color: #fff;
			padding: 6px 10px; cursor: pointer; font-size: 13px;
		}
		.tt-map-suggest {
			list-style: none; margin: 6px 0 0; padding: 0; max-height: 180px; overflow: auto;
			border: 1px solid #e5e5e5; border-radius: 4px; background: #fff;
		}
		.tt-map-suggest li { margin: 0; padding: 0; }
		.tt-map-suggest button {
			display: block; width: 100%; text-align: left; border: 0; background: transparent;
			padding: 7px 8px; cursor: pointer; font-size: 12.5px; color: #333;
		}
		.tt-map-suggest button:hover { background: #f5f0e6; }
		.tt-map-suggest small { color: #888; margin-left: 4px; }
		.tt-map-hint { margin: 4px 0 0; font-size: 11px; color: #777; }
		#custom-area-control input[type=button] {
			font-size: 12px; padding: 4px 8px; cursor: pointer;
		}
		</style>
		<div style="position:relative;width:100%;height:80vh;">
			<div id="taiwan-map-title">台湾寺マップ</div>
			<div id="map-canvas" style="width:100%;height:100%;"></div>
		</div>
		<script src="//maps.googleapis.com/maps/api/js?key=<?php echo esc_attr( $api_key ); ?>&libraries=places,geometry"></script>
		<script src="https://unpkg.com/@googlemaps/markerclusterer/dist/index.min.js"></script>
		<script>
		(function(){
		var mapDiv = document.getElementById("map-canvas");
		var mapTitle = document.getElementById("taiwan-map-title");
		var markersUrl = <?php echo wp_json_encode( $markers_url ); ?>;
		var searchUrl = <?php echo wp_json_encode( $search_url ); ?>;
		var MIN_ZOOM_ALL = 8;
		var displayMode = 'hybrid'; // hybrid | visited | all
		var mapStyles = <?php
			// keep styles compact via PHP include of previous array - inline abbreviated
			echo json_encode( array(
				array( 'featureType' => 'all', 'elementType' => 'geometry', 'stylers' => array( array( 'color' => '#cb8536' ) ) ),
				array( 'featureType' => 'all', 'elementType' => 'labels.icon', 'stylers' => array( array( 'visibility' => 'off' ) ) ),
				array( 'featureType' => 'water', 'elementType' => 'all', 'stylers' => array( array( 'color' => '#ecc080' ), array( 'lightness' => -20 ) ) ),
				array( 'featureType' => 'road', 'elementType' => 'geometry', 'stylers' => array( array( 'lightness' => 10 ), array( 'saturation' => -30 ) ) ),
			) );
		?>;
		var map = new google.maps.Map(mapDiv, {
			center: new google.maps.LatLng(23.823538, 121.030859),
			zoom: 7,
			styles: mapStyles,
			mapTypeControl: false,
			streetViewControl: true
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

		function closeInfo() {
			if (openInfo) { openInfo.close(); openInfo = null; }
		}
		function makeMarker(item) {
			var m = new google.maps.Marker({
				position: { lat: item.lat, lng: item.lng },
				icon: item.visited ? visitedIcon : otherIcon,
				zIndex: item.visited ? 2 : 1,
				title: item.name
			});
			var iw = new google.maps.InfoWindow({
				content: '<div class="sample"><a href="'+item.url+'">'+item.name+'</a><br><small>'
					+ (item.visited ? '訪問記あり' : '登記データ') + '</small></div>'
			});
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
					out.push({ name: row[0], lat: row[1], lng: row[2], url: row[3], visited: !!row[4] });
				} else if (row && row.name) {
					out.push({
						name: row.name, lat: +row.lat, lng: +row.lng,
						url: row.url, visited: !!row.visited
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
					if (seq !== fetchSeq) return; // 古い応答は破棄
					var items = parseRaw(raw || []);
					var vis = [], oth = [];
					for (var i = 0; i < items.length; i++) {
						if (items[i].visited) vis.push(items[i]); else oth.push(items[i]);
					}
					// 訪問ピンは一度載せたら idle では消さない（空レスポンスでも残す）
					if (!visitedReady) {
						if (vis.length) setVisited(vis);
					} else if (force && vis.length) {
						setVisited(vis);
					}
					if (displayMode === 'visited') {
						clearOthers();
					} else if (needsNearby(zoom)) {
						setOthers(oth);
					} else {
						clearOthers();
					}
					updateHint();
				})
				.catch(function(){});
		}
		function updateHint() {
			var el = document.getElementById('tt-map-hint');
			if (!el) return;
			var z = map.getZoom();
			if (displayMode === 'visited') {
				el.textContent = '訪問記がある寺廟だけを表示しています。';
			} else if (displayMode === 'all') {
				if (z < MIN_ZOOM_ALL) {
					el.textContent = 'もう少し拡大すると、この付近の登記データも表示します。';
				} else {
					el.textContent = '画面内の寺廟を表示中（最大約900件）。';
				}
			} else if (z < MIN_ZOOM_ALL) {
				el.textContent = 'いまは赤い訪問ピンのみ。拡大／地域ボタンで付近の登記（暗色）も出ます。';
			} else {
				el.textContent = '訪問ピン＋この付近の登記データを表示中（最大約900件）。';
			}
		}

		// Area controls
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
		controlDiv.id = 'custom-area-control';
		var expandedHTML =
			'<input type="button" value="台湾全体" data-go="tw" />' +
			'<input type="button" value="台湾北部" data-go="tn" />' +
			'<input type="button" value="台湾中西部" data-go="tc" />' +
			'<input type="button" value="台湾中東部" data-go="te" />' +
			'<input type="button" value="台湾南部" data-go="ts" />' +
			'<span id="minimize-btn" style="cursor:pointer;font-size:18px;margin-left:8px;">◀</span>';
		var minimizedHTML = '<span id="expand-btn" style="cursor:pointer;font-size:18px;">▶</span>';
		controlDiv.innerHTML = expandedHTML;
		map.controls[google.maps.ControlPosition.TOP_LEFT].push(controlDiv);
		function bindAreaButtons() {
			var btns = controlDiv.querySelectorAll('input[data-go]');
			for (var i = 0; i < btns.length; i++) {
				btns[i].onclick = function() {
					var g = this.getAttribute('data-go');
					if (g === 'tw') { map.panTo({lat:23.823538,lng:121.030859}); map.setZoom(7); }
					if (g === 'tn') { map.panTo({lat:25.0169639,lng:121.2261857}); map.setZoom(10); }
					if (g === 'tc') { map.panTo({lat:24.18492,lng:120.3545689}); map.setZoom(9); }
					if (g === 'te') { map.panTo({lat:23.9973188,lng:121.638203}); map.setZoom(9); }
					if (g === 'ts') { map.panTo({lat:22.7256725,lng:120.4536938}); map.setZoom(9); }
				};
			}
		}
		function minimizeControl() {
			controlDiv.innerHTML = minimizedHTML;
			controlDiv.style.minWidth = '32px';
			controlDiv.style.width = '32px';
			controlDiv.style.padding = '8px 6px';
			var expandBtn = document.getElementById('expand-btn');
			if (expandBtn) expandBtn.onclick = function(e) {
				e.stopPropagation();
				expandControl();
			};
		}
		function expandControl() {
			controlDiv.innerHTML = expandedHTML;
			controlDiv.style.minWidth = '';
			controlDiv.style.width = '';
			controlDiv.style.padding = '8px 10px';
			bindAreaButtons();
			var minBtn = document.getElementById('minimize-btn');
			if (minBtn) minBtn.onclick = function(e) {
				e.stopPropagation();
				minimizeControl();
			};
		}
		bindAreaButtons();
		var minBtn0 = document.getElementById('minimize-btn');
		if (minBtn0) minBtn0.onclick = function(e){ e.stopPropagation(); minimizeControl(); };
		(function startMinimizeTimerWhenVisible() {
			var observer = new window.IntersectionObserver(function(entries) {
				if (entries[0].isIntersecting) {
					if (mapTitle) {
						mapTitle.classList.add('visible');
						setTimeout(function(){ mapTitle.classList.add('shrink'); }, 2000);
					}
					setTimeout(minimizeControl, 3000);
					observer.disconnect();
				}
			}, { threshold: 0.1 });
			observer.observe(mapDiv);
		})();

		// UX panel: legend, mode, search
		var panel = document.createElement('div');
		panel.className = 'tt-map-panel';
		panel.innerHTML =
			'<div class="tt-map-legend">' +
			'<span><i class="tt-map-dot v"></i>訪問記あり</span>' +
			'<span><i class="tt-map-dot u"></i>登記データ</span>' +
			'</div>' +
			'<div>' +
			'<label><input type="radio" name="tt-map-mode" value="hybrid" checked> 標準</label>' +
			'<label><input type="radio" name="tt-map-mode" value="visited"> 訪問のみ</label>' +
			'<label><input type="radio" name="tt-map-mode" value="all"> この付近</label>' +
			'</div>' +
			'<div class="tt-map-search">' +
			'<input id="tt-map-q" type="search" placeholder="寺廟名で検索" autocomplete="off" />' +
			'<button type="button" id="tt-map-go">検索</button>' +
			'</div>' +
			'<ul class="tt-map-suggest" id="tt-map-suggest" hidden></ul>' +
			'<p class="tt-map-hint" id="tt-map-hint">標準：広域は訪問ピンのみ。拡大すると付近の登記も表示。</p>';
		map.controls[google.maps.ControlPosition.LEFT_TOP].push(panel);

		panel.addEventListener('change', function(e) {
			if (e.target && e.target.name === 'tt-map-mode') {
				displayMode = e.target.value;
				lastFetchKey = '';
				loadMarkers(true);
			}
		});

		function runSearch() {
			var q = (document.getElementById('tt-map-q').value || '').trim();
			var box = document.getElementById('tt-map-suggest');
			if (!q) { box.hidden = true; box.innerHTML = ''; return; }
			fetch(searchUrl + '?q=' + encodeURIComponent(q))
				.then(function(r){ return r.json(); })
				.then(function(rows){
					box.innerHTML = '';
					if (!rows || !rows.length) {
						box.innerHTML = '<li><button type="button" disabled>見つかりません</button></li>';
						box.hidden = false;
						return;
					}
					for (var i = 0; i < rows.length; i++) {
						(function(item){
							var li = document.createElement('li');
							var b = document.createElement('button');
							b.type = 'button';
							b.innerHTML = item.name + (item.visited ? '<small>訪問</small>' : '<small>登記</small>');
							b.onclick = function() {
								map.panTo({ lat: +item.lat, lng: +item.lng });
								if (map.getZoom() < MIN_ZOOM_ALL) map.setZoom(MIN_ZOOM_ALL + 1);
								box.hidden = true;
								// 少し待ってから再取得し、該当ピンの Info を開く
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
							};
							li.appendChild(b);
							box.appendChild(li);
						})(rows[i]);
					}
					box.hidden = false;
				})
				.catch(function(){ box.hidden = true; });
		}
		document.getElementById('tt-map-go').onclick = runSearch;
		document.getElementById('tt-map-q').addEventListener('keydown', function(e){
			if (e.key === 'Enter') { e.preventDefault(); runSearch(); }
		});

		map.addListener('idle', function() {
			clearTimeout(idleTimer);
			idleTimer = setTimeout(function(){ loadMarkers(false); }, 300);
		});

		// 初回: 訪問のみを先に
		fetch(markersUrl + '?mode=visited&zoom=7')
			.then(function(r){ return r.json(); })
			.then(function(raw){
				setVisited(parseRaw(raw || []));
				updateHint();
			})
			.catch(function(){});
		})();
		</script>
		<?php
	}
}
