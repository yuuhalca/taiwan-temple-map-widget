<?php
/*
Plugin Name: 台湾寺院マップウィジェット
Description: Elementor用のGoogle Mapsウィジェット。tt_temple / 訪問記事からマーカーを表示。
Version: 1.4.2
Author: taiwan-temple.com
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/map-markers.php';

add_action(
	'elementor/widgets/widgets_registered',
	function () {
		if ( defined( 'ELEMENTOR_PATH' ) || class_exists( 'Elementor\Widget_Base' ) ) {
			require_once __DIR__ . '/widget-taiwan-temple-map.php';
			\Elementor\Plugin::instance()->widgets_manager->register_widget_type( new \Taiwan_Temple_Map_Widget() );
		}
	}
);
