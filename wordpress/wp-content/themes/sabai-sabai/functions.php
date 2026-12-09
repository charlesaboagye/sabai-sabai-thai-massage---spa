<?php
if (!defined('ABSPATH')) {
	exit;
}

function sabai_sabai_setup() {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('custom-logo', array('height' => 180, 'width' => 180, 'flex-height' => true, 'flex-width' => true));
	register_nav_menus(array('primary' => __('Primary navigation', 'sabai-sabai')));
}
add_action('after_setup_theme', 'sabai_sabai_setup');

function sabai_sabai_assets() {
	wp_enqueue_style('sabai-sabai-theme', get_stylesheet_uri(), array(), '1.0.0');
	wp_enqueue_style('sabai-sabai-layout', get_theme_file_uri('assets/theme.css'), array('sabai-sabai-theme'), '1.0.0');
}
add_action('wp_enqueue_scripts', 'sabai_sabai_assets');
