<?php
if (!defined('ABSPATH')) { exit; }
get_header('sabai');
if (shortcode_exists('sabai_studio')) {
	echo do_shortcode('[sabai_studio]');
} else {
	?><section class="sabai-plugin-missing"><h1>Sabai Studio is not active</h1><p>Activate the Sabai Studio plugin to display bookings and studio information.</p></section><?php
}
get_footer('sabai');
