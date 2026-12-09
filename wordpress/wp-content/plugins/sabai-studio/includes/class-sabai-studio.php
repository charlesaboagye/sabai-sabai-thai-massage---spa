<?php
if (!defined('ABSPATH')) {
	exit;
}

final class Sabai_Studio {
	private static $instance;
	private $version = '1.6.0';

	public static function boot() {
		if (!self::$instance) {
			self::$instance = new self();
		}
	}

	public static function activate() {
		$plugin = new self();
		$plugin->install_schema();
		$plugin->install_roles();
		$plugin->seed_defaults();
		$plugin->ensure_customer_dashboard_page();
		update_option('sabai_studio_version', $plugin->version);
	}

	private function __construct() {
		add_action('init', array($this, 'maybe_upgrade'));
		add_action('rest_api_init', array($this, 'register_routes'));
		add_shortcode('sabai_studio', array($this, 'render_public_page'));
		add_shortcode('sabai_customer_dashboard', array($this, 'render_customer_dashboard'));
		add_action('wp_enqueue_scripts', array($this, 'enqueue_public_assets'));
		add_action('template_redirect', array($this, 'prevent_customer_dashboard_cache'), 0);
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
		add_action('admin_menu', array($this, 'register_admin_menu'));
		add_action('admin_post_sabai_studio_action', array($this, 'handle_admin_action'));
	}

	private function table($name) {
		global $wpdb;
		return $wpdb->prefix . 'sabai_' . $name;
	}

	public function maybe_upgrade() {
		if (get_option('sabai_studio_version') !== $this->version) {
			$this->install_schema();
			$this->install_roles();
			$this->seed_defaults();
			$this->ensure_customer_dashboard_page();
			update_option('sabai_studio_version', $this->version);
		}
	}

	private function ensure_customer_dashboard_page() {
		$page_id = absint(get_option('sabai_customer_dashboard_page_id'));
		$page = $page_id ? get_post($page_id) : null;
		if ($page && $page->post_status !== 'trash' && has_shortcode($page->post_content, 'sabai_customer_dashboard')) {
			return $page_id;
		}
		$existing = get_page_by_path('sabai-customer-dashboard', OBJECT, 'page');
		if ($existing && has_shortcode($existing->post_content, 'sabai_customer_dashboard')) {
			update_option('sabai_customer_dashboard_page_id', (int) $existing->ID);
			return (int) $existing->ID;
		}
		$created = wp_insert_post(array(
			'post_type' => 'page',
			'post_status' => 'publish',
			'post_title' => 'Customer Dashboard',
			'post_name' => 'sabai-customer-dashboard',
			'post_content' => '[sabai_customer_dashboard]',
		), true);
		if (is_wp_error($created)) {
			return 0;
		}
		update_option('sabai_customer_dashboard_page_id', (int) $created);
		return (int) $created;
	}

	private function customer_dashboard_url() {
		$page_id = absint(get_option('sabai_customer_dashboard_page_id'));
		$url = $page_id ? get_permalink($page_id) : false;
		return $url ? $url : home_url('/sabai-customer-dashboard/');
	}

	private function install_schema() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$services_table = $this->table('services');
		$therapists_table = $this->table('therapists');
		$bookings_table = $this->table('bookings');
		$consultations_table = $this->table('consultations');
		$ratings_table = $this->table('ratings');
		$clients_table = $this->table('clients');
		$inventory_table = $this->table('inventory');
		$payroll_table = $this->table('payroll');
		$attendance_table = $this->table('attendance');
		$bar_products_table = $this->table('bar_products');
		$bar_sales_table = $this->table('bar_sales');
		$invoices_table = $this->table('invoices');
		$petty_cash_table = $this->table('petty_cash');
		$utilities_table = $this->table('utilities');
		$suppliers_table = $this->table('suppliers');
		$promotions_table = $this->table('promotions');
		$messages_table = $this->table('messages');
		$support_services_table = $this->table('support_services');
		$tables = array(
			"CREATE TABLE {$services_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				name varchar(120) NOT NULL,
				description text NOT NULL,
				duration_minutes int(10) unsigned NOT NULL DEFAULT 60,
				price decimal(10,2) NOT NULL DEFAULT 0.00,
				modes text NOT NULL,
				image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				video_id bigint(20) unsigned NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY active (active)
			) $collate;",
			"CREATE TABLE {$therapists_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				user_id bigint(20) unsigned DEFAULT NULL,
				user_email varchar(254) NOT NULL,
				display_name varchar(120) NOT NULL,
				bio text NOT NULL,
				specialties text NOT NULL,
				image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				video_id bigint(20) unsigned NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				UNIQUE KEY user_id (user_id),
				KEY active (active)
			) $collate;",
			"CREATE TABLE {$bookings_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				service_id bigint(20) unsigned NOT NULL,
				therapist_id bigint(20) unsigned DEFAULT NULL,
				therapist_name varchar(120) NOT NULL DEFAULT '',
				service_name varchar(120) NOT NULL,
				service_mode varchar(20) NOT NULL,
				duration_minutes int(10) unsigned NOT NULL,
				price decimal(10,2) NOT NULL,
				tip_amount decimal(10,2) NOT NULL DEFAULT 0.00,
				discount_amount decimal(10,2) NOT NULL DEFAULT 0.00,
				promo_code varchar(40) NOT NULL DEFAULT '',
				currency char(3) NOT NULL DEFAULT 'GHS',
				payment_provider varchar(20) NOT NULL DEFAULT '',
				payment_method varchar(40) NOT NULL DEFAULT '',
				payment_status varchar(20) NOT NULL DEFAULT 'unpaid',
				payment_reference varchar(120) NOT NULL DEFAULT '',
				payment_url varchar(255) NOT NULL DEFAULT '',
				payment_url_expires datetime DEFAULT NULL,
				appointment_date date NOT NULL,
				time_slot char(5) NOT NULL,
				customer_name varchar(120) NOT NULL,
				customer_email varchar(254) NOT NULL,
				customer_phone varchar(40) NOT NULL,
				customer_address varchar(240) NOT NULL DEFAULT '',
				notes varchar(500) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'pending',
				created_at datetime NOT NULL,
				client_reference varchar(128) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				UNIQUE KEY client_reference (client_reference),
				KEY appointment_status (appointment_date,status),
				KEY therapist_date (therapist_id,appointment_date),
				KEY customer_email (customer_email)
			) $collate;",
			"CREATE TABLE {$consultations_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				client_reference varchar(128) NOT NULL,
				goals text NOT NULL,
				focus_areas text NOT NULL,
				pressure_preference varchar(120) NOT NULL DEFAULT '',
				allergies text NOT NULL,
				health_notes text NOT NULL,
				consent tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				UNIQUE KEY client_reference (client_reference)
			) $collate;",
			"CREATE TABLE {$ratings_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				client_reference varchar(128) NOT NULL,
				customer_name varchar(120) NOT NULL,
				rating tinyint(1) unsigned NOT NULL,
				comment text NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				UNIQUE KEY client_reference (client_reference)
			) $collate;",
			"CREATE TABLE {$clients_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				email varchar(254) NOT NULL,
				full_name varchar(120) NOT NULL,
				phone varchar(40) NOT NULL DEFAULT '',
				notes text NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				UNIQUE KEY email (email)
			) $collate;",
			"CREATE TABLE {$inventory_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				name varchar(100) NOT NULL,
				category varchar(80) NOT NULL DEFAULT 'General',
				quantity decimal(12,3) NOT NULL DEFAULT 0,
				unit varchar(40) NOT NULL DEFAULT 'units',
				reorder_level decimal(12,3) NOT NULL DEFAULT 0,
				unit_cost decimal(10,2) NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY name (name)
			) $collate;",
			"CREATE TABLE {$payroll_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				employee_email varchar(254) NOT NULL,
				period_start date NOT NULL,
				period_end date DEFAULT NULL,
				hours decimal(8,2) NOT NULL,
				overtime_hours decimal(8,2) NOT NULL DEFAULT 0.00,
				hourly_rate decimal(10,2) NOT NULL,
				overtime_multiplier decimal(5,2) NOT NULL DEFAULT 1.50,
				gross_pay decimal(12,2) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'draft',
				payment_method varchar(40) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY period_start (period_start),
				KEY employee_email (employee_email)
			) $collate;",
			"CREATE TABLE {$attendance_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				employee_email varchar(254) NOT NULL,
				work_date date NOT NULL,
				clock_in datetime NOT NULL,
				clock_out datetime DEFAULT NULL,
				hours decimal(8,2) NOT NULL DEFAULT 0.00,
				overtime_hours decimal(8,2) NOT NULL DEFAULT 0.00,
				notes text NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY employee_date (user_id,work_date),
				KEY work_date (work_date),
				KEY employee_email (employee_email)
			) $collate;",
			"CREATE TABLE {$bar_products_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				name varchar(100) NOT NULL,
				category varchar(80) NOT NULL DEFAULT 'Refreshments',
				price decimal(10,2) NOT NULL,
				quantity decimal(12,3) NOT NULL DEFAULT 0,
				reorder_level decimal(12,3) NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY active (active)
			) $collate;",
			"CREATE TABLE {$bar_sales_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				product_id bigint(20) unsigned NOT NULL,
				product_name varchar(100) NOT NULL,
				quantity decimal(12,3) NOT NULL,
				unit_price decimal(10,2) NOT NULL,
				total decimal(12,2) NOT NULL,
				customer_email varchar(254) NOT NULL DEFAULT '',
				sold_by varchar(254) NOT NULL,
				sold_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY sold_at (sold_at)
			) $collate;",
			"CREATE TABLE {$invoices_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				booking_id bigint(20) unsigned NOT NULL,
				invoice_number varchar(40) NOT NULL,
				customer_name varchar(120) NOT NULL,
				customer_email varchar(254) NOT NULL,
				amount decimal(12,2) NOT NULL,
				currency char(3) NOT NULL DEFAULT 'GHS',
				status varchar(20) NOT NULL DEFAULT 'unpaid',
				payment_method varchar(40) NOT NULL DEFAULT '',
				due_date date DEFAULT NULL,
				created_at datetime NOT NULL,
				paid_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY booking_id (booking_id),
				UNIQUE KEY invoice_number (invoice_number),
				KEY status (status),
				KEY customer_email (customer_email)
			) $collate;",
			"CREATE TABLE {$petty_cash_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				description varchar(180) NOT NULL,
				amount decimal(12,2) NOT NULL,
				spent_by varchar(254) NOT NULL,
				receipt varchar(255) NOT NULL DEFAULT '',
				spent_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY spent_at (spent_at)
			) $collate;",
			"CREATE TABLE {$utilities_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				category varchar(30) NOT NULL DEFAULT 'other',
				utility_name varchar(100) NOT NULL,
				billing_period varchar(30) NOT NULL DEFAULT '',
				amount decimal(12,2) NOT NULL,
				due_date date DEFAULT NULL,
				status varchar(20) NOT NULL DEFAULT 'unpaid',
				payment_method varchar(40) NOT NULL DEFAULT '',
				receipt_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				paid_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY due_date (due_date),
				KEY status (status)
			) $collate;",
			"CREATE TABLE {$support_services_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				category varchar(40) NOT NULL DEFAULT 'other',
				provider_name varchar(120) NOT NULL,
				service_name varchar(120) NOT NULL,
				contact varchar(254) NOT NULL DEFAULT '',
				price decimal(12,2) NOT NULL DEFAULT 0.00,
				scheduled_date date DEFAULT NULL,
				status varchar(20) NOT NULL DEFAULT 'requested',
				notes text NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY category (category),
				KEY status (status),
				KEY scheduled_date (scheduled_date)
			) $collate;",
			"CREATE TABLE {$suppliers_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				supplier_name varchar(120) NOT NULL,
				item_name varchar(120) NOT NULL,
				unit_price decimal(10,2) NOT NULL DEFAULT 0.00,
				contact varchar(254) NOT NULL DEFAULT '',
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY supplier_name (supplier_name),
				KEY item_name (item_name)
			) $collate;",
			"CREATE TABLE {$promotions_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(40) NOT NULL,
				discount_type varchar(20) NOT NULL DEFAULT 'percent',
				amount decimal(10,2) NOT NULL,
				starts_at date DEFAULT NULL,
				ends_at date DEFAULT NULL,
				active tinyint(1) NOT NULL DEFAULT 1,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code),
				KEY active (active)
			) $collate;",
			"CREATE TABLE {$messages_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				channel varchar(20) NOT NULL,
				recipient varchar(254) NOT NULL,
				subject varchar(200) NOT NULL DEFAULT '',
				message text NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'sent',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY channel (channel),
				KEY created_at (created_at)
			) $collate;",
		);
		foreach ($tables as $sql) {
			dbDelta($sql);
		}
	}

	private function role_caps($role) {
		$base = array('read' => true, 'manage_sabai_bookings' => true);
		$inventory = array('manage_sabai_inventory' => true, 'manage_sabai_bar' => true);
		$manager = array(
			'manage_sabai_payroll' => true,
			'manage_sabai_services' => true,
			'manage_sabai_clients' => true,
			'manage_sabai_consultations' => true,
			'manage_sabai_ratings' => true,
			'manage_sabai_reports' => true,
			'manage_sabai_finance' => true,
			'manage_sabai_suppliers' => true,
			'manage_sabai_marketing' => true,
			'manage_sabai_communications' => true,
		);
		$all = array_merge($base, $inventory, $manager, array(
			'manage_sabai_staff' => true,
			'manage_sabai_site' => true,
			'manage_sabai_therapists' => true,
		));
		if (in_array($role, array('sabai_owner', 'sabai_admin'), true)) {
			return $all;
		}
		if ($role === 'sabai_manager') {
			return array_merge($base, $inventory, $manager);
		}
		if ($role === 'sabai_therapist') {
			return array_merge($base, array('manage_sabai_consultations' => true));
		}
		if ($role === 'sabai_receptionist') {
			return array_merge($base, $inventory);
		}
		return $base;
	}

	private function install_roles() {
		$roles = array(
			'sabai_owner' => 'Studio Owner',
			'sabai_admin' => 'Studio Admin',
			'sabai_manager' => 'Studio Manager',
			'sabai_therapist' => 'Studio Therapist',
			'sabai_receptionist' => 'Studio Receptionist',
		);
		foreach ($roles as $key => $label) {
			add_role($key, $label, $this->role_caps($key));
			$role = get_role($key);
			if ($role) {
				$role_caps = $this->role_caps($key);
				$plugin_caps = array('manage_sabai_bookings', 'manage_sabai_inventory', 'manage_sabai_bar', 'manage_sabai_payroll', 'manage_sabai_services', 'manage_sabai_clients', 'manage_sabai_consultations', 'manage_sabai_ratings', 'manage_sabai_reports', 'manage_sabai_staff', 'manage_sabai_site', 'manage_sabai_therapists', 'manage_sabai_finance', 'manage_sabai_suppliers', 'manage_sabai_marketing', 'manage_sabai_communications');
				foreach ($plugin_caps as $cap) {
					if (isset($role_caps[$cap])) {
						$role->add_cap($cap, true);
					} else {
						$role->remove_cap($cap);
					}
				}
			}
		}
		$administrator = get_role('administrator');
		if ($administrator) {
			foreach ($this->role_caps('sabai_owner') as $cap => $granted) {
				$administrator->add_cap($cap, $granted);
			}
		}
	}

	private function defaults() {
		return array(
			'brand_title' => 'SABAI SABAI THAI MASSAGE & SPA',
			'subtitle' => 'THAI MASSAGE & SPA · CARE THAT MEETS YOU HERE',
			'hero_eyebrow' => 'A slower kind of care',
			'hero_title' => "Make room to\nfeel like yourself.",
			'hero_lede' => 'Thoughtful massage, tailored to the way you live. Settle into our quiet studio or let us bring the calm to you.',
			'hero_note' => 'Unhurried care. Experienced hands. Your pace.',
			'intro_heading' => 'THE SABAI SABAI WAY',
			'intro_copy' => 'Better days begin with a little space to breathe. We make every session personal, grounded, and easy to fit into real life.',
			'services_eyebrow' => 'Choose what you need',
			'services_title' => 'Care, at your pace.',
			'services_description' => 'Every session is shaped around you. Start with a favorite or let us help you find the right fit.',
			'incall_title' => 'Come in and exhale.',
			'incall_description' => 'Unplug in our welcoming treatment room. Your session, your quiet, your time.',
			'outcall_title' => 'We’ll meet you there.',
			'outcall_description' => 'Enjoy the same considered care in your home, hotel, or private space.',
			'therapists_eyebrow' => 'Meet your practitioners',
			'therapists_title' => 'Find your therapist.',
			'therapists_description' => 'Choose a practitioner who fits your needs. Online appointments are available with published therapist profiles.',
			'booking_eyebrow' => 'Your time starts here',
			'booking_title' => "Book a moment\nfor yourself.",
			'booking_description' => 'Choose a treatment, where you’d like it, and a time that works. We’ll follow up to confirm your request.',
			'booking_notice' => 'Secure online payment is available when checkout is enabled. Your appointment is confirmed by our team.',
			'consultation_eyebrow' => 'Prepare for your visit',
			'consultation_title' => 'Private consultation.',
			'consultation_description' => 'Use the private booking reference shown after you request a session. Only your studio manager and assigned therapist can review these answers.',
			'rating_eyebrow' => 'After your session',
			'rating_title' => 'Share a rating.',
			'rating_description' => 'Ratings are accepted after the studio marks your session complete.',
			'footer_tagline' => 'CARE THAT MEETS YOU HERE',
			'contact_email' => '',
			'contact_phone' => '',
			'contact_address' => '',
			'currency' => 'GHS',
			'travel_fee' => 25,
			'advance_days' => 90,
			'booking_slots' => array('09:00', '11:00', '13:00', '15:00', '17:00'),
			'logo_id' => 0,
			'hero_image_id' => 0,
			'hero_video_id' => 0,
			'payment_provider' => 'none',
		);
	}

	private function currency_options() {
		return array(
			'GHS' => 'GHS — Ghana cedi',
			'GHC' => 'GHC — Ghana cedi (legacy code)',
			'USD' => 'USD — US dollar',
			'EUR' => 'EUR — Euro',
			'GBP' => 'GBP — British pound',
			'NGN' => 'NGN — Nigerian naira',
			'XOF' => 'XOF — West African CFA franc',
			'ZAR' => 'ZAR — South African rand',
			'CAD' => 'CAD — Canadian dollar',
			'AUD' => 'AUD — Australian dollar',
		);
	}

	private function utility_categories() {
		return array(
			'electricity' => 'Light / electricity',
			'water' => 'Water',
			'trash' => 'Trash collection',
			'internet' => 'Internet / phone',
			'other' => 'Other utility',
		);
	}

	private function support_service_categories() {
		return array(
			'electrician' => 'Electrician',
			'it_support' => 'IT support',
			'air_conditioning' => 'Air conditioning',
			'plumbing' => 'Plumbing',
			'other' => 'Other support service',
		);
	}

	private function payment_method_options() {
		return array(
			'' => 'Select payment method',
			'bank_transfer' => 'Bank transfer',
			'visa' => 'Visa card',
			'mastercard' => 'Mastercard',
			'paystack_bank' => 'Paystack bank payment',
			'paystack_bank_transfer' => 'Paystack bank transfer',
			'paystack_card' => 'Paystack card',
			'paystack_online' => 'Paystack online payment',
			'stripe_card' => 'Stripe card',
			'stripe_online' => 'Stripe online payment',
			'cash' => 'Cash',
			'other' => 'Other',
		);
	}

	private function payment_method_label($method) {
		$options = $this->payment_method_options();
		return isset($options[$method]) && $method !== '' ? $options[$method] : 'Not recorded';
	}

	private function valid_payment_method($method) {
		$options = $this->payment_method_options();
		return $method !== '' && isset($options[$method]);
	}

	private function settings() {
		$saved = get_option('sabai_studio_settings', array());
		$settings = wp_parse_args(is_array($saved) ? $saved : array(), $this->defaults());
		$currencies = $this->currency_options();
		if (!is_string($settings['currency']) || !isset($currencies[$settings['currency']])) {
			$settings['currency'] = 'GHS';
		}
		return $settings;
	}

	private function currency_code() {
		return $this->settings()['currency'];
	}

	private function currency_symbol($currency = null) {
		$currency = $currency ?: $this->currency_code();
		$symbols = array(
			'GHS' => 'GH₵', 'GHC' => 'GH₵', 'USD' => '$', 'EUR' => '€',
			'GBP' => '£', 'NGN' => '₦', 'XOF' => 'CFA', 'ZAR' => 'R',
			'CAD' => 'CA$', 'AUD' => 'A$',
		);
		return $symbols[$currency] ?? 'GH₵';
	}

	private function format_money($amount, $decimals = 2, $currency = null) {
		$currency = $currency ?: $this->currency_code();
		return $this->currency_symbol($currency) . ' ' . number_format((float) $amount, $decimals) . ' ' . $currency;
	}

	private function seed_defaults() {
		if (!get_option('sabai_studio_settings')) {
			add_option('sabai_studio_settings', $this->defaults());
		}
		global $wpdb;
		$table = $this->table('services');
		if ((int) $wpdb->get_var("SELECT COUNT(*) FROM $table") === 0) {
			$services = array(
				array('Restorative Swedish', 'A calming full-body massage to ease tension and help you reset.', 60, 95, array('In-Call', 'Out-Call')),
				array('Deep Tissue', 'Focused, firm-pressure work for stubborn knots and tired muscles.', 60, 115, array('In-Call', 'Out-Call')),
				array('Therapeutic Reset', 'A longer session tailored to your goals and areas of concern.', 90, 155, array('In-Call', 'Out-Call')),
			);
			foreach ($services as $service) {
				$wpdb->insert($table, array(
					'name' => $service[0], 'description' => $service[1],
					'duration_minutes' => $service[2], 'price' => $service[3],
					'modes' => wp_json_encode($service[4]), 'active' => 1,
				));
			}
		}
	}

	public function register_routes() {
		register_rest_route('sabai-studio/v1', '/public', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array($this, 'rest_public_data'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/availability', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array($this, 'rest_availability'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/bookings', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array($this, 'rest_create_booking'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/consultations', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array($this, 'rest_create_consultation'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/ratings', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array($this, 'rest_create_rating'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/paystack-return', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array($this, 'rest_paystack_return'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/stripe-return', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array($this, 'rest_stripe_return'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/paystack-webhook', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array($this, 'rest_paystack_webhook'),
			'permission_callback' => '__return_true',
		));
		register_rest_route('sabai-studio/v1', '/stripe-webhook', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array($this, 'rest_stripe_webhook'),
			'permission_callback' => '__return_true',
		));
	}

	private function public_services() {
		global $wpdb;
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('services') . ' WHERE active=1 ORDER BY name', ARRAY_A);
		foreach ($rows as &$row) {
			$row['modes'] = json_decode($row['modes'], true) ?: array('In-Call', 'Out-Call');
			$row['id'] = (int) $row['id'];
			$row['duration_minutes'] = (int) $row['duration_minutes'];
			$row['price'] = (float) $row['price'];
			$row['image_url'] = !empty($row['image_id']) ? (wp_get_attachment_image_url((int) $row['image_id'], 'large') ?: '') : '';
			$row['video_url'] = !empty($row['video_id']) ? (wp_get_attachment_url((int) $row['video_id']) ?: '') : '';
			$row['video_type'] = !empty($row['video_id']) ? (get_post_mime_type((int) $row['video_id']) ?: 'video/mp4') : '';
			unset($row['image_id'], $row['video_id'], $row['source_id']);
		}
		return $rows;
	}

	private function public_therapists() {
		global $wpdb;
		$sql = 'SELECT t.* FROM ' . $this->table('therapists') . ' t INNER JOIN ' . $wpdb->users . ' u ON u.ID=t.user_id WHERE t.active=1 ORDER BY t.display_name';
		$rows = $wpdb->get_results($sql, ARRAY_A);
		foreach ($rows as &$row) {
			$user = get_user_by('id', (int) $row['user_id']);
			if (!$user || !in_array('sabai_therapist', (array) $user->roles, true)) {
				$row['unavailable'] = true;
				continue;
			}
			$row['specialties'] = json_decode($row['specialties'], true) ?: array();
			$row['id'] = (int) $row['id'];
			$row['image_url'] = !empty($row['image_id']) ? (wp_get_attachment_image_url((int) $row['image_id'], 'large') ?: '') : '';
			$row['video_url'] = !empty($row['video_id']) ? (wp_get_attachment_url((int) $row['video_id']) ?: '') : '';
			$row['video_type'] = !empty($row['video_id']) ? (get_post_mime_type((int) $row['video_id']) ?: 'video/mp4') : '';
			unset($row['user_id'], $row['user_email'], $row['source_id'], $row['image_id'], $row['video_id']);
		}
		return array_values(array_filter($rows, function ($row) { return empty($row['unavailable']); }));
	}

	public function rest_public_data() {
		$settings = $this->settings();
		if ($settings['payment_provider'] !== 'none' && $settings['booking_notice'] === 'No payment is taken online. Your appointment is confirmed by our team.') {
			$settings['booking_notice'] = 'Secure online payment is available after you submit your request. Your appointment is confirmed by our team.';
		}
		$settings['logo_url'] = !empty($settings['logo_id']) ? wp_get_attachment_image_url((int) $settings['logo_id'], 'full') : '';
		$settings['hero_image_url'] = !empty($settings['hero_image_id']) ? wp_get_attachment_image_url((int) $settings['hero_image_id'], 'full') : '';
		$settings['hero_video_url'] = !empty($settings['hero_video_id']) ? wp_get_attachment_url((int) $settings['hero_video_id']) : '';
		$settings['hero_video_type'] = !empty($settings['hero_video_id']) ? (get_post_mime_type((int) $settings['hero_video_id']) ?: 'video/mp4') : '';
		$settings['currency_symbol'] = $this->currency_symbol($settings['currency']);
		return rest_ensure_response(array(
			'settings' => $settings,
			'services' => $this->public_services(),
			'therapists' => $this->public_therapists(),
		));
	}

	private function valid_date($value) {
		if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
			return false;
		}
		$parsed = DateTime::createFromFormat('!Y-m-d', $value, wp_timezone());
		return $parsed && $parsed->format('Y-m-d') === $value;
	}

	private function latest_booking_date($days) {
		$today = new DateTimeImmutable('today', wp_timezone());
		return $today->modify('+' . absint($days) . ' days')->format('Y-m-d');
	}

	private function display_date($date, $format = 'M j, Y') {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date, wp_timezone());
		return $parsed ? $parsed->format($format) : '';
 	}

	private function minute_of_day($slot) {
		if (!is_string($slot) || !preg_match('/^(\d{2}):(00|30)$/', $slot, $matches)) {
			return false;
		}
		$hour = (int) $matches[1];
		return $hour < 24 ? $hour * 60 + (int) $matches[2] : false;
	}

	private function slot_is_open($date, $slot, $duration, $therapist_id, $lock = false) {
		global $wpdb;
		$start = $this->minute_of_day($slot);
		if ($start === false) {
			return false;
		}
		$query = $wpdb->prepare(
			'SELECT time_slot,duration_minutes FROM ' . $this->table('bookings') . ' WHERE appointment_date=%s AND status<>%s AND (therapist_id=%d OR therapist_id IS NULL)' . ($lock ? ' FOR UPDATE' : ''),
			$date, 'cancelled', (int) $therapist_id
		);
		$bookings = $wpdb->get_results($query, ARRAY_A);
		foreach ($bookings as $booking) {
			$booked_start = $this->minute_of_day($booking['time_slot']);
			if ($booked_start !== false && $start < $booked_start + (int) $booking['duration_minutes'] && $booked_start < $start + (int) $duration) {
				return false;
			}
		}
		return true;
	}

	public function rest_availability($request) {
		$date = (string) $request->get_param('date');
		$service_id = absint($request->get_param('service_id'));
		$therapist_id = absint($request->get_param('therapist_id'));
		$settings = $this->settings();
		if (!$this->valid_date($date) || $date <= wp_date('Y-m-d') || $date > $this->latest_booking_date($settings['advance_days'])) {
			return rest_ensure_response(array('slots' => array()));
		}
		global $wpdb;
		$service = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('services') . ' WHERE id=%d AND active=1', $service_id), ARRAY_A);
		$therapist = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('therapists') . ' WHERE id=%d AND active=1', $therapist_id), ARRAY_A);
		if (!$service || !$therapist || !in_array($therapist_id, array_column($this->public_therapists(), 'id'), true)) {
			return rest_ensure_response(array('slots' => array()));
		}
		$slots = array_values(array_filter((array) $settings['booking_slots'], function ($slot) use ($date, $service, $therapist_id) {
			return $this->slot_is_open($date, $slot, (int) $service['duration_minutes'], $therapist_id);
		}));
		return rest_ensure_response(array('slots' => $slots));
	}

	private function error_response($code, $message, $status = 400) {
		return new WP_Error($code, $message, array('status' => $status));
	}

	private function promotion_discount($code, $price) {
		if ($code === '') {
			return 0.0;
		}
		global $wpdb;
		$today = wp_date('Y-m-d');
		$promotion = $wpdb->get_row($wpdb->prepare(
			'SELECT * FROM ' . $this->table('promotions') . ' WHERE code=%s AND active=1 AND (starts_at IS NULL OR starts_at<=%s) AND (ends_at IS NULL OR ends_at>=%s)',
			$code, $today, $today
		), ARRAY_A);
		if (!$promotion) {
			return false;
		}
		$amount = (float) $promotion['amount'];
		$discount = $promotion['discount_type'] === 'percent' ? $price * min(100, $amount) / 100 : $amount;
		return round(min($price, max(0, $discount)), 2);
	}

	public function rest_create_booking($request) {
		$data = $request->get_json_params();
		$data = is_array($data) ? $data : array();
		$settings = $this->settings();
		$date = sanitize_text_field($data['appointment_date'] ?? '');
		$service_id = absint($data['service_id'] ?? 0);
		$therapist_id = absint($data['therapist_id'] ?? 0);
		$mode = sanitize_text_field($data['service_mode'] ?? '');
		$slot = sanitize_text_field($data['time_slot'] ?? '');
		$name = sanitize_text_field($data['customer_name'] ?? '');
		$email = sanitize_email($data['customer_email'] ?? '');
		$phone = sanitize_text_field($data['customer_phone'] ?? '');
		$address = sanitize_text_field($data['customer_address'] ?? '');
		$notes = sanitize_textarea_field($data['notes'] ?? '');
		if (!$this->valid_date($date) || $date <= wp_date('Y-m-d')) {
			return $this->error_response('invalid_date', 'Choose a date starting tomorrow.');
		}
		if ($date > $this->latest_booking_date($settings['advance_days'])) {
			return $this->error_response('date_too_far', 'Bookings are available up to ' . (int) $settings['advance_days'] . ' days ahead.');
		}
		if (!$name || strlen($name) > 120) {
			return $this->error_response('invalid_name', 'Enter your name (up to 120 characters).');
		}
		if (!$email || !is_email($email) || strlen($email) > 254) {
			return $this->error_response('invalid_email', 'Enter a valid email address.');
		}
		if (!$phone || strlen($phone) > 40) {
			return $this->error_response('invalid_phone', 'Enter a phone number we can reach you at.');
		}
		if ($mode === 'Out-Call' && (!$address || strlen($address) > 240)) {
			return $this->error_response('invalid_address', 'Enter the home or hotel address for an Out-Call session (up to 240 characters).');
		}
		if (strlen($notes) > 500) {
			return $this->error_response('invalid_notes', 'Keep your note under 500 characters.');
		}
		if ($mode === 'In-Call') {
			$address = '';
		}
		global $wpdb;
		$service = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('services') . ' WHERE id=%d AND active=1', $service_id), ARRAY_A);
		$therapist = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('therapists') . ' WHERE id=%d AND active=1', $therapist_id), ARRAY_A);
		if (!$service) {
			return $this->error_response('service_unavailable', 'That service is no longer available. Please choose another.');
		}
		$modes = json_decode($service['modes'], true) ?: array();
		if (!in_array($mode, $modes, true) || !in_array($mode, array('In-Call', 'Out-Call'), true)) {
			return $this->error_response('invalid_mode', 'Choose an available service location.');
		}
		if (!$therapist || !in_array($therapist_id, array_column($this->public_therapists(), 'id'), true)) {
			return $this->error_response('therapist_unavailable', 'Choose a therapist who is accepting bookings.');
		}
		if (!in_array($slot, (array) $settings['booking_slots'], true)) {
			return $this->error_response('invalid_slot', 'Choose a listed appointment time.');
		}
		$price = (float) $service['price'] + ($mode === 'Out-Call' ? (float) $settings['travel_fee'] : 0);
		$tip = $data['tip_amount'] ?? '';
		$tip = $tip === '' ? 0.0 : $this->numeric_value($tip, 0, 10000);
		$promo_code = strtoupper(sanitize_text_field($data['promo_code'] ?? ''));
		if ($tip === false || strlen($promo_code) > 40 || !preg_match('/^[A-Z0-9_-]*$/', $promo_code)) {
			return $this->error_response('invalid_adjustment', 'Check the tip amount and promotion code.');
		}
		$discount = $this->promotion_discount($promo_code, $price);
		if ($discount === false) {
			return $this->error_response('invalid_promotion', 'That promotion code is not valid today.');
		}
		$total = round(max(0, $price - $discount + $tip), 2);
		$lock_name = 'sabai_booking_' . substr(hash('sha256', $wpdb->prefix . '|' . $date . '|' . $therapist_id), 0, 48);
		$locked = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $lock_name));
		if ($locked !== 1) {
			return $this->error_response('booking_busy', 'Availability is being updated. Please try again in a moment.', 503);
		}
		$wpdb->query('START TRANSACTION');
		if (!$this->slot_is_open($date, $slot, (int) $service['duration_minutes'], $therapist_id, true)) {
			$wpdb->query('ROLLBACK');
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
			return $this->error_response('slot_taken', 'That time has just been booked. Please choose another.');
		}
		$reference = bin2hex(random_bytes(32));
		$inserted = $wpdb->insert($this->table('bookings'), array(
			'service_id' => $service_id, 'therapist_id' => $therapist_id,
			'therapist_name' => $therapist['display_name'],
			'service_name' => $service['name'], 'service_mode' => $mode,
			'duration_minutes' => (int) $service['duration_minutes'], 'price' => round($price, 2),
			'tip_amount' => round($tip, 2), 'discount_amount' => $discount, 'promo_code' => $promo_code,
			'currency' => $settings['currency'], 'payment_status' => $total === 0.0 ? 'paid' : 'unpaid',
			'appointment_date' => $date, 'time_slot' => $slot,
			'customer_name' => $name, 'customer_email' => strtolower($email),
			'customer_phone' => $phone, 'customer_address' => $address, 'notes' => $notes,
			'status' => 'pending', 'created_at' => current_time('mysql', true),
			'client_reference' => $reference,
		));
		if (!$inserted) {
			$wpdb->query('ROLLBACK');
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
			return $this->error_response('booking_failed', 'We could not save the booking. Please try again.', 500);
		}
		$booking_id = (int) $wpdb->insert_id;
		$invoice_number = 'SS-' . wp_date('Ymd') . '-' . str_pad((string) $booking_id, 5, '0', STR_PAD_LEFT);
		$invoice_inserted = $wpdb->insert($this->table('invoices'), array(
			'booking_id' => $booking_id, 'invoice_number' => $invoice_number,
			'customer_name' => $name, 'customer_email' => strtolower($email), 'amount' => $total,
			'currency' => $settings['currency'], 'status' => $total === 0.0 ? 'paid' : 'unpaid',
			'due_date' => (new DateTimeImmutable('today', wp_timezone()))->modify('+7 days')->format('Y-m-d'), 'created_at' => current_time('mysql', true),
			'paid_at' => $total === 0.0 ? current_time('mysql', true) : null,
		));
		if (!$invoice_inserted) {
			$wpdb->query('ROLLBACK');
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
			return $this->error_response('booking_failed', 'We could not save the booking. Please try again.', 500);
		}
		if (!$this->upsert_client(strtolower($email), $name, $phone)) {
			$wpdb->query('ROLLBACK');
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
			return $this->error_response('booking_failed', 'We could not save the booking. Please try again.', 500);
		}
		$wpdb->query('COMMIT');
		$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
		$checkout = $this->initialize_checkout(array(
			'id' => $booking_id, 'reference' => $reference, 'invoice_number' => $invoice_number,
			'customer_name' => $name, 'customer_email' => strtolower($email), 'customer_phone' => $phone,
			'service_name' => $service['name'], 'appointment_date' => $date, 'time_slot' => $slot,
			'total' => $total, 'currency' => $settings['currency'],
		));
		$this->notify_booking(array(
			'customer_name' => $name, 'customer_email' => strtolower($email), 'customer_phone' => $phone,
			'service_name' => $service['name'], 'appointment_date' => $date, 'time_slot' => $slot,
			'reference' => $reference,
			'invoice_number' => $invoice_number, 'total' => $total, 'currency' => $settings['currency'],
		), $checkout['url'] ?? '');
		$message = 'Your request is in. Save your private booking reference to submit your consultation and rating.';
		if (!empty($checkout['error'])) {
			$message .= ' The booking was saved, but online payment could not start; please contact the studio to arrange payment.';
		}
		return rest_ensure_response(array(
			'ok' => true,
			'message' => $message,
			'reference' => $reference,
			'checkout_url' => $checkout['url'] ?? '',
			'invoice_number' => $invoice_number,
		));
	}

	private function initialize_checkout($booking) {
		global $wpdb;
		$payment_state = !empty($booking['id']) ? $wpdb->get_row($wpdb->prepare(
			'SELECT payment_provider,payment_status,payment_reference,payment_url,payment_url_expires FROM ' . $this->table('bookings') . ' WHERE id=%d',
			(int) $booking['id']
		), ARRAY_A) : null;
		if ($payment_state) {
			$booking = array_merge($booking, $payment_state);
		}
		$provider_setting = $this->settings()['payment_provider'];
		if ($provider_setting === 'none' || (float) $booking['total'] <= 0) {
			return array('url' => '');
		}
		$ghana_currency = in_array($booking['currency'], array('GHS', 'GHC'), true);
		$provider = $provider_setting === 'both' ? ($ghana_currency ? 'paystack' : 'stripe') : $provider_setting;
		if ($provider === 'stripe' && $ghana_currency) {
			if (defined('SABAI_PAYSTACK_SECRET_KEY') && SABAI_PAYSTACK_SECRET_KEY) {
				$provider = 'paystack';
			} else {
				return array('url' => '', 'error' => 'unsupported_currency');
			}
		}
		$existing_url = $booking['payment_url'] ?? '';
		$expires_at = $booking['payment_url_expires'] ?? null;
		$not_expired = !$expires_at || (strtotime($expires_at . ' UTC') !== false && strtotime($expires_at . ' UTC') > time());
		if (($booking['payment_status'] ?? '') === 'pending' && ($booking['payment_provider'] ?? '') === $provider
			&& !empty($booking['payment_reference']) && $existing_url && wp_http_validate_url($existing_url)
			&& strpos($existing_url, 'https://') === 0 && $not_expired) {
			return array('url' => esc_url_raw($existing_url));
		}
		$reference = 'sabai_' . (int) $booking['id'] . '_' . wp_generate_password(12, false, false);
		$amount = $this->minor_amount($booking['total'], $booking['currency']);
		if ($amount < 1) {
			return array('url' => '', 'error' => 'invalid_amount');
		}
		$payment_url_expires = null;
		if ($provider === 'paystack') {
			$secret = defined('SABAI_PAYSTACK_SECRET_KEY') ? SABAI_PAYSTACK_SECRET_KEY : '';
			if (!$secret) {
				return array('url' => '', 'error' => 'missing_credentials');
			}
			$currency = $booking['currency'] === 'GHC' ? 'GHS' : $booking['currency'];
			$body = array(
				'email' => $booking['customer_email'], 'amount' => $amount, 'currency' => $currency,
				'channels' => $ghana_currency ? array('card', 'bank_transfer') : array('card'),
				'reference' => $reference, 'callback_url' => rest_url('sabai-studio/v1/paystack-return'),
				'metadata' => array('booking_reference' => $booking['reference'], 'invoice_number' => $booking['invoice_number']),
			);
			$response = wp_remote_post('https://api.paystack.co/transaction/initialize', array(
				'timeout' => 20,
				'headers' => array('Authorization' => 'Bearer ' . $secret, 'Content-Type' => 'application/json'),
				'body' => wp_json_encode($body),
			));
			if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300) {
				return array('url' => '', 'error' => 'provider_unavailable');
			}
			$data = json_decode(wp_remote_retrieve_body($response), true);
			$url = $data['data']['authorization_url'] ?? '';
			if (empty($data['status']) || !$url || !wp_http_validate_url($url) || strpos($url, 'https://') !== 0) {
				return array('url' => '', 'error' => 'provider_response');
			}
		} else {
			$secret = defined('SABAI_STRIPE_SECRET_KEY') ? SABAI_STRIPE_SECRET_KEY : '';
			if (!$secret) {
				return array('url' => '', 'error' => 'missing_credentials');
			}
			$currency = strtolower($booking['currency']);
			$success_url = rest_url('sabai-studio/v1/stripe-return') . '?session_id={CHECKOUT_SESSION_ID}';
			$body = array(
				'mode' => 'payment', 'success_url' => $success_url,
				'cancel_url' => add_query_arg('sabai_payment', 'cancel', home_url('/')),
				'client_reference_id' => $booking['reference'], 'customer_email' => $booking['customer_email'],
				'line_items[0][quantity]' => 1,
				'line_items[0][price_data][currency]' => $currency,
				'line_items[0][price_data][unit_amount]' => $amount,
				'line_items[0][price_data][product_data][name]' => $booking['service_name'],
				'metadata[booking_reference]' => $booking['reference'],
				'metadata[invoice_number]' => $booking['invoice_number'],
			);
			$response = wp_remote_post('https://api.stripe.com/v1/checkout/sessions', array(
				'timeout' => 20,
				'headers' => array('Authorization' => 'Bearer ' . $secret),
				'body' => $body,
			));
			if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300) {
				return array('url' => '', 'error' => 'provider_unavailable');
			}
			$data = json_decode(wp_remote_retrieve_body($response), true);
			$url = $data['url'] ?? '';
			$provider_expiry = absint($data['expires_at'] ?? 0);
			if (empty($data['id']) || !$url || !wp_http_validate_url($url) || strpos($url, 'https://') !== 0 || !$provider_expiry || $provider_expiry <= time()) {
				return array('url' => '', 'error' => 'provider_response');
			}
			$reference = sanitize_text_field($data['id']);
			$payment_url_expires = gmdate('Y-m-d H:i:s', $provider_expiry);
		}
		$wpdb->update($this->table('bookings'), array(
			'payment_provider' => $provider, 'payment_status' => 'pending', 'payment_reference' => $reference,
			'payment_url' => esc_url_raw($url), 'payment_url_expires' => $payment_url_expires,
		), array('id' => (int) $booking['id']));
		return array('url' => esc_url_raw($url));
	}

	private function minor_amount($amount, $currency) {
		$zero_decimal = array('XOF');
		return (int) round((float) $amount * (in_array($currency, $zero_decimal, true) ? 1 : 100));
	}

	private function notify_booking($booking, $checkout_url = '') {
		$message = 'Hello ' . $booking['customer_name'] . ",\n\nYour booking request for " . $booking['service_name'] . ' on ' . $booking['appointment_date'] . ' at ' . $booking['time_slot'] . " has been received.\nInvoice: " . $booking['invoice_number'] . "\nAmount: " . number_format((float) $booking['total'], 2) . ' ' . $booking['currency'];
		if ($checkout_url) {
			$message .= "\nPay securely: " . $checkout_url;
		}
		$message .= "\nPrivate booking reference: " . $booking['reference'] . "\n\nWe will contact you to confirm the appointment. Keep this reference for the consultation form.";
		$this->send_email($booking['customer_email'], 'Booking request and invoice ' . $booking['invoice_number'], $message);
		$settings = $this->settings();
		if (!empty($settings['contact_email']) && is_email($settings['contact_email'])) {
			$this->send_email($settings['contact_email'], 'New booking request · ' . $booking['customer_name'], $message);
		}
		$sms = 'Booking request received for ' . $booking['appointment_date'] . ' ' . $booking['time_slot'] . '. Invoice ' . $booking['invoice_number'] . ': ' . number_format((float) $booking['total'], 2) . ' ' . $booking['currency'];
		if ($checkout_url) {
			$sms .= ' Pay: ' . $checkout_url;
		}
		$this->send_sms($booking['customer_phone'], $sms);
	}

	private function log_message($channel, $recipient, $subject, $message, $success) {
		global $wpdb;
		$wpdb->insert($this->table('messages'), array(
			'channel' => $channel, 'recipient' => $recipient, 'subject' => $subject,
			'message' => $message, 'status' => $success ? 'sent' : 'failed',
			'created_at' => current_time('mysql', true),
		));
	}

	private function send_email($recipient, $subject, $message) {
		$success = is_email($recipient) && wp_mail($recipient, $subject, $message);
		$this->log_message('email', sanitize_text_field($recipient), sanitize_text_field($subject), $message, $success);
		return (bool) $success;
	}

	private function send_sms($recipient, $message) {
		$sid = defined('SABAI_TWILIO_ACCOUNT_SID') ? SABAI_TWILIO_ACCOUNT_SID : '';
		$token = defined('SABAI_TWILIO_AUTH_TOKEN') ? SABAI_TWILIO_AUTH_TOKEN : '';
		$from = defined('SABAI_TWILIO_FROM') ? SABAI_TWILIO_FROM : '';
		if (!$sid || !$token || !$from || !$recipient) {
			if ($recipient) {
				$this->log_message('sms', sanitize_text_field($recipient), '', $message, false);
			}
			return false;
		}
		$endpoint = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
		$response = wp_remote_post($endpoint, array(
			'timeout' => 20,
			'headers' => array('Authorization' => 'Basic ' . base64_encode($sid . ':' . $token)),
			'body' => array('To' => $recipient, 'From' => $from, 'Body' => $message),
		));
		$success = !is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) >= 200 && (int) wp_remote_retrieve_response_code($response) < 300;
		$this->log_message('sms', sanitize_text_field($recipient), '', $message, $success);
		return $success;
	}

	private function mark_payment_paid($booking_reference, $provider, $payment_method) {
		global $wpdb;
		$booking = $wpdb->get_row($wpdb->prepare(
			'SELECT * FROM ' . $this->table('bookings') . ' WHERE client_reference=%s AND payment_provider=%s',
			$booking_reference, $provider
		), ARRAY_A);
		if (!$booking) {
			return false;
		}
		if ($booking['payment_status'] === 'paid') {
			return true;
		}
		$updated = $wpdb->update($this->table('bookings'), array(
			'payment_status' => 'paid', 'payment_method' => $payment_method,
		), array('id' => (int) $booking['id']));
		if ($updated === false) {
			return false;
		}
		$wpdb->update($this->table('invoices'), array(
			'status' => 'paid', 'payment_method' => $payment_method, 'paid_at' => current_time('mysql', true),
		), array('booking_id' => (int) $booking['id']));
		$invoice_number = $wpdb->get_var($wpdb->prepare('SELECT invoice_number FROM ' . $this->table('invoices') . ' WHERE booking_id=%d', (int) $booking['id']));
		$this->send_email($booking['customer_email'], 'Payment received for invoice ' . $invoice_number, 'We received your payment for ' . $booking['service_name'] . ' (invoice ' . $invoice_number . '). Your appointment remains subject to studio confirmation.');
		return true;
	}

	private function verify_paystack($payment_reference) {
		$secret = defined('SABAI_PAYSTACK_SECRET_KEY') ? SABAI_PAYSTACK_SECRET_KEY : '';
		if (!$secret || !$payment_reference) {
			return false;
		}
		$response = wp_remote_get('https://api.paystack.co/transaction/verify/' . rawurlencode($payment_reference), array(
			'timeout' => 20, 'headers' => array('Authorization' => 'Bearer ' . $secret),
		));
		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300) {
			return false;
		}
		$data = json_decode(wp_remote_retrieve_body($response), true);
		$transaction = $data['data'] ?? array();
		if (empty($data['status']) || ($transaction['status'] ?? '') !== 'success') {
			return false;
		}
		global $wpdb;
		$booking_id = 0;
		if (preg_match('/^sabai_(\d+)_[A-Za-z0-9]+$/', $payment_reference, $matches)) {
			$booking_id = absint($matches[1]);
		}
		$booking = $booking_id
			? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE id=%d AND payment_provider=%s', $booking_id, 'paystack'), ARRAY_A)
			: $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE payment_reference=%s AND payment_provider=%s', $payment_reference, 'paystack'), ARRAY_A);
		$expected_currency = $booking && $booking['currency'] === 'GHC' ? 'GHS' : ($booking['currency'] ?? '');
		$transaction_metadata = $transaction['metadata'] ?? array();
		$metadata_reference = is_array($transaction_metadata) ? sanitize_text_field($transaction_metadata['booking_reference'] ?? '') : '';
		if (!$booking || ($transaction['reference'] ?? '') !== $payment_reference || ($metadata_reference && !hash_equals($booking['client_reference'], $metadata_reference)) || (int) ($transaction['amount'] ?? 0) !== $this->minor_amount((float) $booking['price'] - (float) $booking['discount_amount'] + (float) $booking['tip_amount'], $booking['currency']) || strtoupper((string) ($transaction['currency'] ?? '')) !== $expected_currency) {
			return false;
		}
		$channel = sanitize_key($transaction['channel'] ?? '');
		if ($channel === 'bank') {
			$payment_method = 'paystack_bank';
		} elseif ($channel === 'bank_transfer') {
			$payment_method = 'paystack_bank_transfer';
		} elseif ($channel === 'card') {
			$authorization = is_array($transaction['authorization'] ?? null) ? $transaction['authorization'] : array();
			$brand = strtolower(sanitize_text_field($authorization['brand'] ?? $authorization['card_type'] ?? ''));
			$payment_method = strpos($brand, 'visa') !== false ? 'visa' : (strpos($brand, 'mastercard') !== false ? 'mastercard' : 'paystack_card');
		} else {
			$payment_method = 'paystack_online';
		}
		return $this->mark_payment_paid($booking['client_reference'], 'paystack', $payment_method);
	}

	private function mark_stripe_session_paid($session) {
		$metadata = $session['metadata'] ?? array();
		$booking_reference = is_array($metadata) ? sanitize_text_field($metadata['booking_reference'] ?? '') : '';
		if (!$booking_reference || ($session['payment_status'] ?? '') !== 'paid') {
			return false;
		}
		global $wpdb;
		$booking = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE client_reference=%s AND payment_provider=%s', $booking_reference, 'stripe'), ARRAY_A);
		if (!$booking) {
			return false;
		}
		$expected = $this->minor_amount((float) $booking['price'] - (float) $booking['discount_amount'] + (float) $booking['tip_amount'], $booking['currency']);
		if ((int) ($session['amount_total'] ?? -1) !== $expected || strtolower((string) ($session['currency'] ?? '')) !== strtolower($booking['currency']) || !empty($session['client_reference_id']) && $session['client_reference_id'] !== $booking_reference) {
			return false;
		}
		return $this->mark_payment_paid($booking_reference, 'stripe', 'stripe_online');
	}

	public function rest_paystack_return($request) {
		$reference = sanitize_text_field($request->get_param('reference'));
		$paid = $this->verify_paystack($reference);
		wp_safe_redirect(add_query_arg('sabai_payment', $paid ? 'success' : 'failed', home_url('/')));
		exit;
	}

	public function rest_stripe_return($request) {
		$session_id = sanitize_text_field($request->get_param('session_id'));
		$secret = defined('SABAI_STRIPE_SECRET_KEY') ? SABAI_STRIPE_SECRET_KEY : '';
		$paid = false;
		if ($secret && preg_match('/^cs_[A-Za-z0-9_]+$/', $session_id)) {
			$response = wp_remote_get('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($session_id), array(
				'timeout' => 20, 'headers' => array('Authorization' => 'Bearer ' . $secret),
			));
			if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) < 300) {
				$session = json_decode(wp_remote_retrieve_body($response), true);
				$paid = $this->mark_stripe_session_paid($session);
			}
		}
		wp_safe_redirect(add_query_arg('sabai_payment', $paid ? 'success' : 'failed', home_url('/')));
		exit;
	}

	public function rest_paystack_webhook($request) {
		$secret = defined('SABAI_PAYSTACK_SECRET_KEY') ? SABAI_PAYSTACK_SECRET_KEY : '';
		$webhook_secret = defined('SABAI_PAYSTACK_WEBHOOK_SECRET') ? SABAI_PAYSTACK_WEBHOOK_SECRET : '';
		$signature_header = (string) $request->get_header('paystack-signature');
		$legacy_signature = (string) $request->get_header('x-paystack-signature');
		$body = $request->get_body();
		$valid = false;
		if ($signature_header && $webhook_secret) {
			$parts = array();
			foreach (explode(',', $signature_header) as $part) {
				$pair = explode('=', trim($part), 2);
				if (count($pair) === 2) {
					$parts[$pair[0]][] = $pair[1];
				}
			}
			$timestamp = (int) ($parts['t'][0] ?? 0);
			$expected = $timestamp ? hash_hmac('sha512', $timestamp . '.' . $body, $webhook_secret) : '';
			if ($expected && abs(time() - $timestamp) <= 300) {
				foreach ($parts['v1'] ?? array() as $value) {
					$signature_pair = explode(':', $value, 2);
					$candidate = count($signature_pair) === 2 ? $signature_pair[1] : '';
					if (preg_match('/^[a-f0-9]{128}$/i', $candidate) && hash_equals($expected, $candidate)) {
						$valid = true;
						break;
					}
				}
			}
		} elseif ($secret && $legacy_signature) {
			$valid = preg_match('/^[a-f0-9]{128}$/i', $legacy_signature) && hash_equals(hash_hmac('sha512', $body, $secret), $legacy_signature);
		}
		if (!$valid) {
			return new WP_REST_Response(array('ok' => false), 401);
		}
		$event = json_decode($body, true);
		$reference = sanitize_text_field($event['data']['reference'] ?? '');
		if (($event['event'] ?? '') === 'charge.success' && $reference) {
			$this->verify_paystack($reference);
		}
		return rest_ensure_response(array('ok' => true));
	}

	public function rest_stripe_webhook($request) {
		$secret = defined('SABAI_STRIPE_WEBHOOK_SECRET') ? SABAI_STRIPE_WEBHOOK_SECRET : '';
		$header = (string) $request->get_header('stripe-signature');
		$body = $request->get_body();
		$parts = array();
		foreach (explode(',', $header) as $part) {
			$pair = explode('=', trim($part), 2);
			if (count($pair) === 2) {
				$parts[$pair[0]][] = $pair[1];
			}
		}
		$timestamp = (int) ($parts['t'][0] ?? 0);
		$expected = $timestamp ? hash_hmac('sha256', $timestamp . '.' . $body, $secret) : '';
		$valid = $secret && $expected && abs(time() - $timestamp) <= 300 && !empty($parts['v1']);
		if ($valid) {
			$valid = false;
			foreach ($parts['v1'] as $candidate) {
				if (hash_equals($expected, $candidate)) {
					$valid = true;
					break;
				}
			}
		}
		if (!$valid) {
			return new WP_REST_Response(array('ok' => false), 401);
		}
		$event = json_decode($body, true);
		$session = $event['data']['object'] ?? array();
		if (in_array($event['type'] ?? '', array('checkout.session.completed', 'checkout.session.async_payment_succeeded'), true) && ($session['payment_status'] ?? '') === 'paid') {
			$this->mark_stripe_session_paid($session);
		}
		return rest_ensure_response(array('ok' => true));
	}

	private function upsert_client($email, $name, $phone) {
		global $wpdb;
		$table = $this->table('clients');
		$sql = $wpdb->prepare(
			"INSERT INTO $table (email,full_name,phone,notes,updated_at) VALUES (%s,%s,%s,'',%s) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),phone=VALUES(phone),updated_at=VALUES(updated_at)",
			$email, $name, $phone, current_time('mysql', true)
		);
		return $wpdb->query($sql) !== false;
	}

	public function rest_create_consultation($request) {
		$data = $request->get_json_params();
		$data = is_array($data) ? $data : array();
		$reference = sanitize_text_field($data['client_reference'] ?? '');
		$consent = in_array($data['consent'] ?? null, array(true, 1, '1'), true);
		$fields = array('goals', 'focus_areas', 'pressure_preference', 'allergies', 'health_notes');
		$values = array();
		foreach ($fields as $field) {
			$values[$field] = sanitize_textarea_field($data[$field] ?? '');
			if (strlen($values[$field]) > 1200) {
				return $this->error_response('answer_too_long', 'Keep each consultation answer under 1,200 characters.');
			}
		}
		if (!$reference) {
			return $this->error_response('invalid_reference', 'That booking reference could not be verified.');
		}
		if (!$consent) {
			return $this->error_response('consent_required', 'Please confirm that the therapist may review this information for your session.');
		}
		global $wpdb;
		$booking = $wpdb->get_row($wpdb->prepare('SELECT id FROM ' . $this->table('bookings') . ' WHERE client_reference=%s', $reference));
		if (!$booking) {
			return $this->error_response('invalid_reference', 'That booking reference could not be verified.');
		}
		$inserted = $wpdb->insert($this->table('consultations'), array_merge($values, array(
			'client_reference' => $reference, 'consent' => 1, 'created_at' => current_time('mysql', true),
		)));
		if (!$inserted) {
			$exists = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('consultations') . ' WHERE client_reference=%s', $reference));
			return $exists
				? $this->error_response('consultation_exists', 'A consultation form is already saved for this booking.')
				: $this->error_response('consultation_failed', 'We could not save the consultation. Please try again.', 500);
		}
		return rest_ensure_response(array('ok' => true, 'message' => 'Your private consultation form has been saved for the therapist.'));
	}

	public function rest_create_rating($request) {
		$data = $request->get_json_params();
		$data = is_array($data) ? $data : array();
		$reference = sanitize_text_field($data['client_reference'] ?? '');
		$rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_INT);
		$comment = sanitize_textarea_field($data['comment'] ?? '');
		if (!$reference) {
			return $this->error_response('invalid_reference', 'That booking reference could not be verified.');
		}
		if ($rating < 1 || $rating > 5) {
			return $this->error_response('invalid_rating', 'Choose a rating from 1 to 5.');
		}
		if (strlen($comment) > 1000) {
			return $this->error_response('comment_too_long', 'Keep your comment under 1,000 characters.');
		}
		global $wpdb;
		$booking = $wpdb->get_row($wpdb->prepare('SELECT customer_name,status FROM ' . $this->table('bookings') . ' WHERE client_reference=%s', $reference), ARRAY_A);
		if (!$booking) {
			return $this->error_response('invalid_reference', 'That booking reference could not be verified.');
		}
		if ($booking['status'] !== 'completed') {
			return $this->error_response('booking_incomplete', 'You can rate a session after the studio marks it complete.');
		}
		$inserted = $wpdb->insert($this->table('ratings'), array(
			'client_reference' => $reference, 'customer_name' => $booking['customer_name'],
			'rating' => $rating, 'comment' => $comment, 'created_at' => current_time('mysql', true),
		));
		if (!$inserted) {
			$exists = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('ratings') . ' WHERE client_reference=%s', $reference));
			return $exists
				? $this->error_response('rating_exists', 'A rating has already been submitted for this session.')
				: $this->error_response('rating_failed', 'We could not save the rating. Please try again.', 500);
		}
		return rest_ensure_response(array('ok' => true, 'message' => 'Thank you for sharing your feedback.'));
	}

	public function enqueue_public_assets() {
		global $post;
		$has_shortcode = is_singular() && $post instanceof WP_Post && (
			has_shortcode($post->post_content, 'sabai_studio') ||
			has_shortcode($post->post_content, 'sabai_customer_dashboard')
		);
		if (!$has_shortcode && !is_front_page()) {
			return;
		}
		wp_enqueue_style('sabai-studio-public', SABAI_STUDIO_URL . 'assets/public.css', array(), $this->version);
		wp_enqueue_script('sabai-studio-public', SABAI_STUDIO_URL . 'assets/public.js', array(), $this->version, true);
		wp_localize_script('sabai-studio-public', 'SabaiStudioConfig', array(
			'apiUrl' => esc_url_raw(rest_url('sabai-studio/v1')),
		));
	}

	public function prevent_customer_dashboard_cache() {
		global $post;
		if (is_singular() && $post instanceof WP_Post && has_shortcode($post->post_content, 'sabai_customer_dashboard')) {
			if (!defined('DONOTCACHEPAGE')) {
				define('DONOTCACHEPAGE', true);
			}
			nocache_headers();
		}
	}

	public function enqueue_admin_assets($hook) {
		if ($hook !== 'toplevel_page_sabai-studio') {
			return;
		}
		wp_enqueue_style('sabai-studio-admin', SABAI_STUDIO_URL . 'assets/admin.css', array(), $this->version);
		wp_enqueue_media();
	}

	public function register_admin_menu() {
		add_menu_page(
			'Sabai Studio', 'Sabai Studio', 'manage_sabai_bookings', 'sabai-studio',
			array($this, 'render_admin_page'), 'dashicons-heart', 26
		);
	}

	private function role_label($role) {
		$labels = array(
			'sabai_owner' => 'Owner', 'sabai_admin' => 'Admin', 'sabai_manager' => 'Manager',
			'sabai_therapist' => 'Therapist', 'sabai_receptionist' => 'Receptionist',
			'administrator' => 'WordPress administrator',
		);
		return $labels[$role] ?? ucfirst(str_replace('_', ' ', $role));
	}

	private function staff_users() {
		return get_users(array(
			'role__in' => array('administrator', 'sabai_owner', 'sabai_admin', 'sabai_manager', 'sabai_therapist', 'sabai_receptionist'),
			'orderby' => 'display_name', 'order' => 'ASC',
		));
	}

	private function current_therapist_id() {
		global $wpdb;
		return (int) $wpdb->get_var($wpdb->prepare(
			'SELECT id FROM ' . $this->table('therapists') . ' WHERE user_id=%d', get_current_user_id()
		));
	}

	private function admin_tabs() {
		$tabs = array(
			'overview' => array('Overview', 'manage_sabai_bookings'),
			'staff_dashboard' => array('Staff dashboard', 'manage_sabai_bookings'),
			'bookings' => array('Bookings', 'manage_sabai_bookings'),
			'team' => array('Team & roles', 'manage_sabai_staff'),
			'attendance' => array('Attendance', 'manage_sabai_payroll'),
			'payroll' => array('Salaries & payroll', 'manage_sabai_payroll'),
			'inventory' => array('Inventory', 'manage_sabai_inventory'),
			'services' => array('Services', 'manage_sabai_services'),
			'therapists' => array('Therapists', 'manage_sabai_therapists'),
			'clients' => array('CRM', 'manage_sabai_clients'),
			'consultations' => array('Consultations', 'manage_sabai_consultations'),
			'ratings' => array('Ratings', 'manage_sabai_ratings'),
			'sales' => array('Sales', 'manage_sabai_reports'),
			'bar' => array('Refreshments', 'manage_sabai_bar'),
			'website' => array('Website', 'manage_sabai_site'),
			'invoices' => array('Invoices', 'manage_sabai_finance'),
			'petty_cash' => array('Petty cash', 'manage_sabai_finance'),
			'utilities' => array('Utilities', 'manage_sabai_finance'),
			'suppliers' => array('Suppliers', 'manage_sabai_suppliers'),
			'support_services' => array('Support services', 'manage_sabai_suppliers'),
			'promotions' => array('Promotions', 'manage_sabai_marketing'),
			'communications' => array('SMS & email', 'manage_sabai_communications'),
		);
		return array_filter($tabs, function ($tab) { return current_user_can($tab[1]); });
	}

	public function render_admin_page() {
		if (!current_user_can('manage_sabai_bookings')) {
			wp_die(esc_html__('You do not have access to the studio dashboard.', 'sabai-studio'));
		}
		$tabs = $this->admin_tabs();
		$view = sanitize_key($_GET['view'] ?? 'overview');
		if (!isset($tabs[$view])) {
			$view = 'overview';
		}
		$notice = sanitize_key($_GET['notice'] ?? '');
		$messages = array(
			'saved' => 'Changes saved.', 'created' => 'Record added.', 'updated' => 'Record updated.',
			'sent' => 'Message sent.',
			'attendance_saved' => 'Attendance record saved.',
			'clocked_in' => 'You are clocked in.',
			'clocked_out' => 'You are clocked out.',
			'overtime_settings_saved' => 'Overtime settings saved.',
			'attendance_required' => 'No completed attendance records were found for that pay period. Enter hours manually or adjust the period.',
			'attendance_duplicate' => 'An attendance record already exists for this employee and date. Update that record instead.',
			'attendance_invalid' => 'Check the employee, date, and clock times. The end time must follow the start time and the shift must be no longer than 24 hours.',
			'attendance_late' => 'This open shift is over 24 hours old. Ask a manager to correct it in the Attendance dashboard.',
			'clock_open' => 'You already have an open attendance record. Clock out before starting another shift.',
			'payroll_duplicate' => 'A payroll record already exists for this employee and date range.',
			'salary_rate_missing' => 'Set a non-zero hourly pay rate for this employee in Team & roles before creating payroll.',
			'sms_missing_phone' => 'This customer has no phone number on the booking.',
			'sms_not_configured' => 'SMS was not sent. Add the Twilio account SID, auth token, and sender number to wp-config.php.',
			'sms_failed' => 'Twilio could not send the invoice text. Check the SMS log and Twilio account settings.',
			'failed' => 'The change could not be saved. Check the values and try again.',
			'upload_failed' => 'Choose a supported image under 5 MB or an MP4/WebM video under 50 MB, then try again.',
			'notfound' => 'That record could not be found. Refresh the dashboard.',
		);
		?>
		<div class="wrap sabai-admin-wrap">
			<h1>Sabai Studio</h1>
			<p class="description">Studio operations, bookings and website content. <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Sign out</a></p>
			<?php if (isset($messages[$notice])) : ?><div class="notice <?php echo in_array($notice, array('failed', 'notfound', 'attendance_required', 'attendance_duplicate', 'attendance_invalid', 'attendance_late', 'clock_open', 'payroll_duplicate', 'salary_rate_missing'), true) ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html($messages[$notice]); ?></p></div><?php endif; ?>
			<nav class="nav-tab-wrapper sabai-tabs" aria-label="Studio sections">
				<?php foreach ($tabs as $key => $tab) : ?>
					<a class="nav-tab <?php echo $view === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('page' => 'sabai-studio', 'view' => $key), admin_url('admin.php'))); ?>"><?php echo esc_html($tab[0]); ?></a>
				<?php endforeach; ?>
			</nav>
			<section class="sabai-admin-content">
				<?php $this->{'render_' . $view}(); ?>
			</section>
		</div>
		<?php
	}

	private function start_form($view, $action) {
		?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="sabai-admin-form">
			<input type="hidden" name="action" value="sabai_studio_action">
			<input type="hidden" name="sabai_action" value="<?php echo esc_attr($action); ?>">
			<input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
			<?php wp_nonce_field('sabai-studio-admin'); ?>
		<?php
	}

	private function end_form($label = 'Save changes', $class = 'button button-primary') {
		?><p><button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button></p></form><?php
	}

	private function input($label, $name, $value = '', $type = 'text', $attrs = array()) {
		$attributes = '';
		foreach ($attrs as $key => $attr_value) {
			$attributes .= ' ' . esc_attr($key) . '="' . esc_attr($attr_value) . '"';
		}
		?>
		<label class="sabai-field"><span><?php echo esc_html($label); ?></span><input type="<?php echo esc_attr($type); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>"<?php echo $attributes; ?>></label>
		<?php
	}

	private function image_upload_field($label, $name, $attachment_id = 0) {
		$attachment_id = absint($attachment_id);
		if ($attachment_id && wp_attachment_is_image($attachment_id)) {
			echo '<div class="sabai-image-current">' . wp_get_attachment_image($attachment_id, 'medium', false, array('class' => 'sabai-image-preview')) . '</div>';
		}
		?>
		<label class="sabai-field"><span><?php echo esc_html($label); ?> (image under 5 MB)</span><input type="file" name="<?php echo esc_attr($name); ?>" accept="image/*"></label>
		<?php if ($attachment_id && wp_attachment_is_image($attachment_id)) : ?>
			<label class="sabai-checkbox"><input type="checkbox" name="remove_<?php echo esc_attr($name); ?>" value="1"> Remove current image</label>
		<?php endif;
	}

	private function video_upload_field($label, $name, $attachment_id = 0) {
		$attachment_id = absint($attachment_id);
		$video_url = $attachment_id ? wp_get_attachment_url($attachment_id) : '';
		if ($video_url) {
			echo '<div class="sabai-image-current"><video class="sabai-video-preview" controls preload="metadata"><source src="' . esc_url($video_url) . '"></video></div>';
		}
		?>
		<label class="sabai-field"><span><?php echo esc_html($label); ?> (MP4 or WebM, under 50 MB)</span><input type="file" name="<?php echo esc_attr($name); ?>" accept="video/mp4,video/webm"></label>
		<?php if ($video_url) : ?>
			<label class="sabai-checkbox"><input type="checkbox" name="remove_<?php echo esc_attr($name); ?>" value="1"> Remove current video</label>
		<?php endif;
	}

	private function textarea($label, $name, $value = '', $attrs = array()) {
		$attributes = '';
		foreach ($attrs as $key => $attr_value) {
			$attributes .= ' ' . esc_attr($key) . '="' . esc_attr($attr_value) . '"';
		}
		?><label class="sabai-field"><span><?php echo esc_html($label); ?></span><textarea name="<?php echo esc_attr($name); ?>"<?php echo $attributes; ?>><?php echo esc_textarea($value); ?></textarea></label><?php
	}

	private function select($label, $name, $value, $options, $attrs = array()) {
		$attributes = '';
		foreach ($attrs as $key => $attr_value) {
			$attributes .= ' ' . esc_attr($key) . '="' . esc_attr($attr_value) . '"';
		}
		?><label class="sabai-field"><span><?php echo esc_html($label); ?></span><select name="<?php echo esc_attr($name); ?>"<?php echo $attributes; ?>><?php foreach ($options as $key => $text) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected((string) $value, (string) $key); ?>><?php echo esc_html($text); ?></option><?php endforeach; ?></select></label><?php
	}

	private function panel($title, $description = '') {
		?><div class="sabai-admin-panel"><div class="sabai-admin-panel-heading"><h2><?php echo esc_html($title); ?></h2><?php if ($description) : ?><p><?php echo esc_html($description); ?></p><?php endif; ?></div><?php
	}

	private function close_panel() {
		?></div><?php
	}

	private function post_value($key, $default = '') {
		return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
	}

	private function uploaded_image_id($field, $remove_key, $current_id = 0) {
		if (!empty($_POST[$remove_key])) {
			return 0;
		}
		if (!isset($_FILES[$field])) {
			return absint($current_id);
		}
		$file = $_FILES[$field];
		if (!is_array($file)) {
			return false;
		}
		$error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ($error === UPLOAD_ERR_NO_FILE) {
			return absint($current_id);
		}
		if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || empty($file['name']) || !is_string($file['name']) || empty($file['size']) || (int) $file['size'] > 5 * MB_IN_BYTES) {
			return false;
		}
		$image = getimagesize($file['tmp_name']);
		$filetype = wp_check_filetype_and_ext($file['tmp_name'], $file['name'] ?? '');
		if (!$image || empty($filetype['type']) || strpos($filetype['type'], 'image/') !== 0) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_upload($field, 0);
		if (is_wp_error($attachment_id)) {
			return false;
		}
		if (!wp_attachment_is_image($attachment_id)) {
			wp_delete_attachment($attachment_id, true);
			return false;
		}
		return (int) $attachment_id;
	}

	private function uploaded_video_id($field, $remove_key, $current_id = 0) {
		if (!empty($_POST[$remove_key])) {
			return 0;
		}
		if (!isset($_FILES[$field])) {
			return absint($current_id);
		}
		$file = $_FILES[$field];
		if (!is_array($file)) {
			return false;
		}
		$error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ($error === UPLOAD_ERR_NO_FILE) {
			return absint($current_id);
		}
		if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || empty($file['name']) || !is_string($file['name']) || empty($file['size']) || (int) $file['size'] > 50 * MB_IN_BYTES) {
			return false;
		}
		$filetype = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
		if (empty($filetype['type']) || !in_array($filetype['type'], array('video/mp4', 'video/webm'), true)) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_upload($field, 0);
		if (is_wp_error($attachment_id)) {
			return false;
		}
		$saved_type = get_post_mime_type($attachment_id);
		if (!$saved_type || strpos($saved_type, 'video/') !== 0) {
			wp_delete_attachment($attachment_id, true);
			return false;
		}
		return (int) $attachment_id;
	}

	private function redirect_admin($view, $notice) {
		$views = array('overview', 'staff_dashboard', 'bookings', 'team', 'attendance', 'payroll', 'inventory', 'services', 'therapists', 'clients', 'consultations', 'ratings', 'sales', 'bar', 'website', 'invoices', 'petty_cash', 'utilities', 'suppliers', 'support_services', 'promotions', 'communications');
		if (!in_array($view, $views, true)) {
			$view = 'overview';
		}
		wp_safe_redirect(add_query_arg(array('page' => 'sabai-studio', 'view' => $view, 'notice' => $notice), admin_url('admin.php')));
		exit;
	}

	private function overtime_policy() {
		$daily_hours = (float) get_option('sabai_overtime_daily_hours', 8);
		$multiplier = (float) get_option('sabai_overtime_multiplier', 1.5);
		return array(
			'daily_hours' => $daily_hours > 0 ? $daily_hours : 8,
			'multiplier' => $multiplier > 0 ? $multiplier : 1.5,
		);
	}

	private function eligible_payroll_employee($user) {
		return $user && array_intersect((array) $user->roles, array('sabai_manager', 'sabai_therapist', 'sabai_receptionist'));
	}

	private function display_attendance_time($utc_datetime) {
		return $utc_datetime ? get_date_from_gmt($utc_datetime, 'H:i') : '—';
	}

	private function attendance_time_values($date, $clock_in, $clock_out) {
		if (!$this->valid_date($date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $clock_in)) {
			return false;
		}
		$timezone = wp_timezone();
		$start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $clock_in, $timezone);
		$start_errors = DateTimeImmutable::getLastErrors();
		if (!$start || ($start_errors && ($start_errors['warning_count'] || $start_errors['error_count']))) {
			return false;
		}
		$now = new DateTimeImmutable('now', $timezone);
		if ($start > $now) {
			return false;
		}
		$values = array(
			'clock_in' => get_gmt_from_date($start->format('Y-m-d H:i:s')),
			'clock_out' => null,
			'hours' => 0,
			'overtime_hours' => 0,
		);
		if ($clock_out === '') {
			return $values;
		}
		if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $clock_out)) {
			return false;
		}
		$end = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $clock_out, $timezone);
		$end_errors = DateTimeImmutable::getLastErrors();
		if (!$end || ($end_errors && ($end_errors['warning_count'] || $end_errors['error_count'])) || $end <= $start || $end > $now) {
			return false;
		}
		$seconds = $end->getTimestamp() - $start->getTimestamp();
		if ($seconds <= 0 || $seconds > 24 * HOUR_IN_SECONDS) {
			return false;
		}
		$hours = round($seconds / HOUR_IN_SECONDS, 2);
		$policy = $this->overtime_policy();
		$values['clock_out'] = get_gmt_from_date($end->format('Y-m-d H:i:s'));
		$values['hours'] = $hours;
		$values['overtime_hours'] = round(max(0, $hours - $policy['daily_hours']), 2);
		return $values;
	}

	public function handle_admin_action() {
		check_admin_referer('sabai-studio-admin');
		$action = sanitize_key($this->post_value('sabai_action'));
		$view = sanitize_key($this->post_value('view', 'overview'));
		$capabilities = array(
			'booking_status' => 'manage_sabai_bookings',
			'staff_save' => 'manage_sabai_staff',
			'inventory_save' => 'manage_sabai_inventory',
			'inventory_adjust' => 'manage_sabai_inventory',
			'payroll_add' => 'manage_sabai_payroll',
			'payroll_status' => 'manage_sabai_payroll',
			'attendance_clock' => 'manage_sabai_bookings',
			'attendance_save' => 'manage_sabai_payroll',
			'attendance_settings' => 'manage_sabai_payroll',
			'service_save' => 'manage_sabai_services',
			'therapist_save' => 'manage_sabai_site',
			'client_save' => 'manage_sabai_clients',
			'bar_save' => 'manage_sabai_bar',
			'bar_sale' => 'manage_sabai_bar',
			'bar_restock' => 'manage_sabai_bar',
			'invoice_status' => 'manage_sabai_finance',
			'invoice_send' => 'manage_sabai_finance',
			'invoice_sms' => 'manage_sabai_finance',
			'invoice_create' => 'manage_sabai_finance',
			'petty_cash_add' => 'manage_sabai_finance',
			'utility_add' => 'manage_sabai_finance',
			'utility_status' => 'manage_sabai_finance',
			'supplier_save' => 'manage_sabai_suppliers',
			'support_service_save' => 'manage_sabai_suppliers',
			'promotion_save' => 'manage_sabai_marketing',
			'communication_send' => 'manage_sabai_communications',
			'settings_save' => 'manage_sabai_site',
		);
		if (!isset($capabilities[$action]) || !current_user_can($capabilities[$action])) {
			wp_die(esc_html__('You do not have permission to perform this action.', 'sabai-studio'), 403);
		}
		$notice = 'failed';
		global $wpdb;
		switch ($action) {
			case 'booking_status':
				$id = absint($this->post_value('id'));
				$status = sanitize_key($this->post_value('status'));
				$booking = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE id=%d', $id), ARRAY_A);
				$allowed = array('pending', 'confirmed', 'completed', 'cancelled');
				if ($this->is_therapist_user()) {
					$allowed = array('confirmed', 'completed');
					$assigned = $booking && (int) $booking['therapist_id'] === $this->current_therapist_id();
				} else {
					$assigned = true;
				}
				if ($booking && $assigned && in_array($status, $allowed, true)) {
					$notice = $wpdb->update($this->table('bookings'), array('status' => $status), array('id' => $id)) !== false ? 'updated' : 'failed';
				} else {
					$notice = $booking ? 'failed' : 'notfound';
				}
				break;

			case 'staff_save':
				$id = absint($this->post_value('user_id'));
				$user = get_user_by('id', $id);
				$role = sanitize_key($this->post_value('role'));
				$name = sanitize_text_field($this->post_value('full_name'));
				$rate = $this->numeric_value($this->post_value('pay_rate'), 0, 1000);
				$roles = array('sabai_owner', 'sabai_admin', 'sabai_manager', 'sabai_therapist', 'sabai_receptionist');
				if ($user && in_array($role, $roles, true) && $name && strlen($name) <= 120 && $rate !== false && $this->can_keep_admin($user, $role)) {
					$result = wp_update_user(array('ID' => $id, 'display_name' => $name));
					if (!is_wp_error($result)) {
						$user->set_role($role);
						update_user_meta($id, 'sabai_pay_rate', round($rate, 2));
						$notice = 'updated';
					}
				}
				break;

			case 'inventory_save':
				$id = absint($this->post_value('id'));
				$name = sanitize_text_field($this->post_value('name'));
				$category = sanitize_text_field($this->post_value('category', 'General'));
				$unit = sanitize_text_field($this->post_value('unit', 'units'));
				$quantity = $this->numeric_value($this->post_value('quantity'), 0, 1000000);
				$reorder = $this->numeric_value($this->post_value('reorder_level'), 0, 1000000);
			$cost = $this->numeric_value($this->post_value('unit_cost'), 0, 1000000);
				if ($name && strlen($name) <= 100 && $quantity !== false && $reorder !== false && $cost !== false) {
					$values = array('name' => $name, 'category' => substr($category ?: 'General', 0, 80), 'quantity' => $quantity, 'unit' => substr($unit ?: 'units', 0, 40), 'reorder_level' => $reorder, 'unit_cost' => $cost, 'updated_at' => current_time('mysql', true));
					if ($id) {
						$notice = $wpdb->update($this->table('inventory'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
					} else {
						$notice = $wpdb->insert($this->table('inventory'), $values) ? 'created' : 'failed';
					}
				}
				break;

			case 'inventory_adjust':
				$id = absint($this->post_value('id'));
				$change = $this->numeric_value($this->post_value('quantity_change'), -1000000, 1000000);
				if ($id && $change !== false && $change != 0) {
					$wpdb->query('START TRANSACTION');
					$updated = $wpdb->query($wpdb->prepare('UPDATE ' . $this->table('inventory') . ' SET quantity=quantity+%f,updated_at=%s WHERE id=%d AND quantity+%f>=0', $change, current_time('mysql', true), $id, $change));
					$updated ? $wpdb->query('COMMIT') : $wpdb->query('ROLLBACK');
					$notice = $updated === 1 ? 'updated' : 'failed';
				}
				break;

			case 'attendance_clock':
				$user = wp_get_current_user();
				$mode = sanitize_key($this->post_value('mode'));
				if (!$this->eligible_payroll_employee($user) || !in_array($mode, array('in', 'out'), true)) {
					$notice = 'attendance_invalid';
					break;
				}
				$attendance_table = $this->table('attendance');
				if ($mode === 'in') {
					$open = $wpdb->get_var($wpdb->prepare("SELECT id FROM $attendance_table WHERE user_id=%d AND clock_out IS NULL LIMIT 1", (int) $user->ID));
					if ($open) {
						$notice = 'clock_open';
						break;
					}
					$date = wp_date('Y-m-d');
					$existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $attendance_table WHERE user_id=%d AND work_date=%s", (int) $user->ID, $date));
					if ($existing) {
						$notice = 'attendance_duplicate';
						break;
					}
					$notice = $wpdb->insert($attendance_table, array(
						'user_id' => (int) $user->ID, 'employee_email' => sanitize_email($user->user_email),
						'work_date' => $date, 'clock_in' => current_time('mysql', true), 'hours' => 0,
						'overtime_hours' => 0, 'notes' => '', 'created_at' => current_time('mysql', true),
						'updated_at' => current_time('mysql', true),
					)) ? 'clocked_in' : 'failed';
				} else {
					$attendance = $wpdb->get_row($wpdb->prepare("SELECT * FROM $attendance_table WHERE user_id=%d AND clock_out IS NULL ORDER BY clock_in DESC LIMIT 1", (int) $user->ID), ARRAY_A);
					if (!$attendance) {
						$notice = 'attendance_invalid';
						break;
					}
					$start = new DateTimeImmutable($attendance['clock_in'], new DateTimeZone('UTC'));
					$end = new DateTimeImmutable('now', new DateTimeZone('UTC'));
					$seconds = $end->getTimestamp() - $start->getTimestamp();
					if ($seconds <= 0) {
						$notice = 'attendance_invalid';
						break;
					}
					if ($seconds > 24 * HOUR_IN_SECONDS) {
						$notice = 'attendance_late';
						break;
					}
					$hours = round($seconds / HOUR_IN_SECONDS, 2);
					$policy = $this->overtime_policy();
					$notice = $wpdb->update($attendance_table, array(
						'clock_out' => current_time('mysql', true), 'hours' => $hours,
						'overtime_hours' => round(max(0, $hours - $policy['daily_hours']), 2),
						'updated_at' => current_time('mysql', true),
					), array('id' => (int) $attendance['id'])) !== false ? 'clocked_out' : 'failed';
				}
				break;

			case 'attendance_settings':
				$daily_hours = $this->numeric_value($this->post_value('daily_hours'), 1, 24);
				$multiplier = $this->numeric_value($this->post_value('multiplier'), 1, 5);
				if ($daily_hours !== false && $multiplier !== false) {
					update_option('sabai_overtime_daily_hours', round($daily_hours, 2));
					update_option('sabai_overtime_multiplier', round($multiplier, 2));
					$notice = 'overtime_settings_saved';
				} else {
					$notice = 'attendance_invalid';
				}
				break;

			case 'attendance_save':
				$email = sanitize_email($this->post_value('employee_email'));
				$date = sanitize_text_field($this->post_value('work_date'));
				$clock_in = sanitize_text_field($this->post_value('clock_in'));
				$clock_out = sanitize_text_field($this->post_value('clock_out'));
				$notes = sanitize_textarea_field($this->post_value('notes'));
				$employee = get_user_by('email', $email);
				$shift = $this->attendance_time_values($date, $clock_in, $clock_out);
				if ($this->eligible_payroll_employee($employee) && $date <= wp_date('Y-m-d') && $shift && strlen($notes) <= 1000) {
					$attendance_table = $this->table('attendance');
					$existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $attendance_table WHERE user_id=%d AND work_date=%s", (int) $employee->ID, $date));
					$values = array_merge($shift, array(
						'user_id' => (int) $employee->ID, 'employee_email' => sanitize_email($employee->user_email),
						'work_date' => $date, 'notes' => $notes, 'updated_at' => current_time('mysql', true),
					));
					if ($existing) {
						$notice = $wpdb->update($attendance_table, $values, array('id' => (int) $existing)) !== false ? 'attendance_saved' : 'failed';
					} else {
						$values['created_at'] = current_time('mysql', true);
						$notice = $wpdb->insert($attendance_table, $values) ? 'attendance_saved' : 'failed';
					}
				} else {
					$notice = 'attendance_invalid';
				}
				break;

			case 'payroll_add':
				$email = sanitize_email($this->post_value('employee_email'));
				$period_start = sanitize_text_field($this->post_value('period_start'));
				$period_end = sanitize_text_field($this->post_value('period_end'));
				$hours_input = trim((string) $this->post_value('hours'));
				$overtime_input = trim((string) $this->post_value('overtime_hours'));
				$employee = get_user_by('email', $email);
				if ($this->eligible_payroll_employee($employee) && $this->valid_date($period_start) && $this->valid_date($period_end) && $period_start <= $period_end && $period_end <= wp_date('Y-m-d')) {
					$rate = (float) get_user_meta($employee->ID, 'sabai_pay_rate', true);
					if ($rate <= 0) {
						$notice = 'salary_rate_missing';
						break;
					}
					$attendance_table = $this->table('attendance');
					if ($hours_input !== '') {
						$hours = $this->numeric_value($hours_input, 0.01, 744);
						$overtime_hours = $overtime_input === '' ? 0 : $this->numeric_value($overtime_input, 0, 744);
						if ($hours === false || $overtime_hours === false || $overtime_hours > $hours) {
							$notice = 'attendance_invalid';
							break;
						}
					} elseif ($overtime_input !== '') {
						$notice = 'attendance_invalid';
						break;
					} else {
						$totals = $wpdb->get_row($wpdb->prepare(
							"SELECT COALESCE(SUM(hours),0) AS hours,COALESCE(SUM(overtime_hours),0) AS overtime_hours FROM $attendance_table WHERE user_id=%d AND work_date BETWEEN %s AND %s AND clock_out IS NOT NULL",
							(int) $employee->ID, $period_start, $period_end
						), ARRAY_A);
						$hours = $totals ? (float) $totals['hours'] : 0;
						$overtime_hours = $totals ? (float) $totals['overtime_hours'] : 0;
						if ($hours <= 0) {
							$notice = 'attendance_required';
							break;
						}
					}
					$payroll_table = $this->table('payroll');
					$existing = $wpdb->get_var($wpdb->prepare(
						"SELECT id FROM $payroll_table WHERE employee_email=%s AND period_start=%s AND period_end=%s",
						$email, $period_start, $period_end
					));
					if ($existing) {
						$notice = 'payroll_duplicate';
						break;
					}
					$policy = $this->overtime_policy();
					$gross_pay = round(max(0, $hours - $overtime_hours) * $rate + $overtime_hours * $rate * $policy['multiplier'], 2);
					$notice = $wpdb->insert($payroll_table, array(
						'employee_email' => $email, 'period_start' => $period_start, 'period_end' => $period_end,
						'hours' => $hours, 'overtime_hours' => $overtime_hours, 'hourly_rate' => $rate,
						'overtime_multiplier' => $policy['multiplier'], 'gross_pay' => $gross_pay,
						'status' => 'draft', 'created_at' => current_time('mysql', true),
					)) ? 'created' : 'failed';
					}
				break;

			case 'payroll_status':
				$id = absint($this->post_value('id'));
				$status = sanitize_key($this->post_value('status'));
				$payment_method = sanitize_key($this->post_value('payment_method'));
				if ($id && in_array($status, array('draft', 'paid'), true) && ($status !== 'paid' || $this->valid_payment_method($payment_method))) {
					$values = array('status' => $status, 'payment_method' => $status === 'paid' ? $payment_method : '');
					$notice = $wpdb->update($this->table('payroll'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
				}
				break;

			case 'service_save':
				$id = absint($this->post_value('id'));
				$name = sanitize_text_field($this->post_value('name'));
				$description = sanitize_textarea_field($this->post_value('description'));
				$duration = absint($this->post_value('duration_minutes'));
				$price = $this->numeric_value($this->post_value('price'), 0.01, 10000);
				$mode = sanitize_text_field($this->post_value('mode'));
				$active = !empty($_POST['active']) ? 1 : 0;
				if ($name && strlen($name) <= 100 && strlen($description) <= 500 && in_array($duration, array(30, 60, 90, 120), true) && $price !== false && in_array($mode, array('Both', 'In-Call', 'Out-Call'), true)) {
					$current_media = $id ? $wpdb->get_row($wpdb->prepare('SELECT image_id,video_id FROM ' . $this->table('services') . ' WHERE id=%d', $id), ARRAY_A) : array();
					$current_image_id = $current_media ? (int) $current_media['image_id'] : 0;
					$current_video_id = $current_media ? (int) $current_media['video_id'] : 0;
					$image_id = $this->uploaded_image_id('service_image', 'remove_service_image', $current_image_id);
					$video_id = $this->uploaded_video_id('video_service', 'remove_video_service', $current_video_id);
					if ($image_id === false || $video_id === false) {
						if ($image_id && $image_id !== $current_image_id) {
							wp_delete_attachment($image_id, true);
						}
						if ($video_id && $video_id !== $current_video_id) {
							wp_delete_attachment($video_id, true);
						}
						$notice = 'upload_failed';
					} else {
						$values = array('name' => $name, 'description' => $description, 'duration_minutes' => $duration, 'price' => $price, 'modes' => wp_json_encode($mode === 'Both' ? array('In-Call', 'Out-Call') : array($mode)), 'image_id' => $image_id, 'video_id' => $video_id, 'active' => $active);
						if ($id) {
							$saved = $wpdb->update($this->table('services'), $values, array('id' => $id)) !== false;
						} else {
							$saved = (bool) $wpdb->insert($this->table('services'), $values);
						}
						$notice = $saved ? ($id ? 'updated' : 'created') : 'failed';
						if (!$saved && $image_id && $image_id !== $current_image_id) {
							wp_delete_attachment($image_id, true);
						}
						if (!$saved && $video_id && $video_id !== $current_video_id) {
							wp_delete_attachment($video_id, true);
						}
					}
				}
				break;

			case 'therapist_save':
				$email = sanitize_email($this->post_value('email'));
				$bio = sanitize_textarea_field($this->post_value('bio'));
				$specialties = array_slice(array_filter(array_map('trim', explode(',', sanitize_text_field($this->post_value('specialties'))))), 0, 8);
				$user = get_user_by('email', $email);
				if ($user && in_array('sabai_therapist', (array) $user->roles, true) && strlen($bio) <= 600) {
					$existing = $wpdb->get_row($wpdb->prepare('SELECT id,image_id,video_id FROM ' . $this->table('therapists') . ' WHERE user_id=%d', $user->ID), ARRAY_A);
					$current_image_id = $existing ? (int) $existing['image_id'] : 0;
					$image_id = $this->uploaded_image_id('therapist_image', 'remove_therapist_image', $current_image_id);
					$current_video_id = $existing ? (int) $existing['video_id'] : 0;
					$video_id = $this->uploaded_video_id('video_therapist', 'remove_video_therapist', $current_video_id);
					if ($image_id === false || $video_id === false) {
						if ($image_id && $image_id !== $current_image_id) {
							wp_delete_attachment($image_id, true);
						}
						if ($video_id && $video_id !== $current_video_id) {
							wp_delete_attachment($video_id, true);
						}
						$notice = 'upload_failed';
					} else {
						$values = array('user_id' => $user->ID, 'user_email' => $user->user_email, 'display_name' => $user->display_name, 'bio' => $bio, 'specialties' => wp_json_encode($specialties), 'image_id' => $image_id, 'video_id' => $video_id, 'active' => 1, 'updated_at' => current_time('mysql', true));
						if ($existing) {
							$saved = $wpdb->update($this->table('therapists'), $values, array('id' => (int) $existing['id'])) !== false;
						} else {
							$saved = (bool) $wpdb->insert($this->table('therapists'), $values);
						}
						$notice = $saved ? ($existing ? 'updated' : 'created') : 'failed';
						if (!$saved && $image_id && $image_id !== $current_image_id) {
							wp_delete_attachment($image_id, true);
						}
						if (!$saved && $video_id && $video_id !== $current_video_id) {
							wp_delete_attachment($video_id, true);
						}
					}
				}
				break;

			case 'client_save':
				$email = strtolower(sanitize_email($this->post_value('email')));
				$name = sanitize_text_field($this->post_value('full_name'));
				$phone = sanitize_text_field($this->post_value('phone'));
				$notes = sanitize_textarea_field($this->post_value('notes'));
				if ($email && $name && strlen($name) <= 120 && strlen($phone) <= 40 && strlen($notes) <= 1200) {
					$id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('clients') . ' WHERE email=%s', $email));
					$values = array('full_name' => $name, 'phone' => $phone, 'notes' => $notes, 'updated_at' => current_time('mysql', true));
					$notice = $id ? ($wpdb->update($this->table('clients'), $values, array('id' => (int) $id)) !== false ? 'updated' : 'failed') : ($wpdb->insert($this->table('clients'), array_merge($values, array('email' => $email))) ? 'created' : 'failed');
				}
				break;

			case 'bar_save':
				$id = absint($this->post_value('id'));
				$name = sanitize_text_field($this->post_value('name'));
				$category = sanitize_text_field($this->post_value('category', 'Refreshments'));
				$price = $this->numeric_value($this->post_value('price'), 0.01, 1000000);
				$quantity = $this->numeric_value($this->post_value('quantity'), 0, 1000000);
				$reorder = $this->numeric_value($this->post_value('reorder_level'), 0, 1000000);
				if ($name && strlen($name) <= 100 && $price !== false && $quantity !== false && $reorder !== false) {
					$values = array('name' => $name, 'category' => substr($category ?: 'Refreshments', 0, 80), 'price' => $price, 'quantity' => $quantity, 'reorder_level' => $reorder, 'active' => !empty($_POST['active']) ? 1 : 0, 'updated_at' => current_time('mysql', true));
					if ($id) {
						$notice = $wpdb->update($this->table('bar_products'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
					} else {
						$values['active'] = 1;
						$notice = $wpdb->insert($this->table('bar_products'), $values) ? 'created' : 'failed';
					}
				}
				break;

			case 'bar_sale':
				$id = absint($this->post_value('id'));
				$quantity = $this->numeric_value($this->post_value('quantity'), 0.01, 1000);
				$email = sanitize_email($this->post_value('customer_email'));
				$product = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bar_products') . ' WHERE id=%d AND active=1', $id), ARRAY_A);
				if ($product && $quantity !== false && (float) $product['quantity'] >= $quantity) {
					$wpdb->query('START TRANSACTION');
					$changed = $wpdb->query($wpdb->prepare('UPDATE ' . $this->table('bar_products') . ' SET quantity=quantity-%f,updated_at=%s WHERE id=%d AND active=1 AND quantity>=%f', $quantity, current_time('mysql', true), $id, $quantity));
					if ($changed === 1) {
						$total = round((float) $product['price'] * $quantity, 2);
						$inserted = $wpdb->insert($this->table('bar_sales'), array('product_id' => $id, 'product_name' => $product['name'], 'quantity' => $quantity, 'unit_price' => $product['price'], 'total' => $total, 'customer_email' => $email, 'sold_by' => wp_get_current_user()->user_email, 'sold_at' => current_time('mysql', true)));
						$inserted ? $wpdb->query('COMMIT') : $wpdb->query('ROLLBACK');
						$notice = $inserted ? 'created' : 'failed';
					} else {
						$wpdb->query('ROLLBACK');
					}
				}
				break;

			case 'bar_restock':
				$id = absint($this->post_value('id'));
				$quantity = $this->numeric_value($this->post_value('quantity'), 0.01, 1000000);
				if ($id && $quantity !== false) {
					$notice = $wpdb->query($wpdb->prepare('UPDATE ' . $this->table('bar_products') . ' SET quantity=quantity+%f,updated_at=%s WHERE id=%d AND active=1 AND quantity+%f<=1000000', $quantity, current_time('mysql', true), $id, $quantity)) === 1 ? 'updated' : 'failed';
				}
				break;

			case 'invoice_status':
				$id = absint($this->post_value('id'));
				$status = sanitize_key($this->post_value('status'));
				$payment_method = sanitize_key($this->post_value('payment_method'));
				if ($id && in_array($status, array('unpaid', 'paid', 'void'), true)) {
					$invoice = $wpdb->get_row($wpdb->prepare('SELECT booking_id,payment_method FROM ' . $this->table('invoices') . ' WHERE id=%d', $id), ARRAY_A);
					if ($invoice && ($status !== 'paid' || $this->valid_payment_method($payment_method))) {
						$paid_at = $status === 'paid' ? current_time('mysql', true) : null;
						$values = array(
							'status' => $status,
							'payment_method' => $status === 'paid' ? $payment_method : '',
							'paid_at' => $paid_at,
						);
						$updated = $wpdb->update($this->table('invoices'), $values, array('id' => $id));
						if ($updated !== false) {
							if ($status !== 'void') {
								$wpdb->update($this->table('bookings'), array(
									'payment_status' => $status,
									'payment_method' => $status === 'paid' ? $payment_method : '',
								), array('id' => (int) $invoice['booking_id']));
							}
							$notice = 'updated';
						}
					}
				}
				break;

			case 'invoice_send':
				$id = absint($this->post_value('id'));
				$invoice = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('invoices') . ' WHERE id=%d', $id), ARRAY_A);
				$booking = $invoice ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE id=%d', (int) $invoice['booking_id']), ARRAY_A) : null;
				if ($invoice && $booking && $invoice['status'] !== 'void') {
					$checkout = $invoice['status'] === 'unpaid' ? $this->initialize_checkout(array(
						'id' => (int) $booking['id'], 'reference' => $booking['client_reference'],
						'invoice_number' => $invoice['invoice_number'], 'customer_email' => $invoice['customer_email'],
						'service_name' => $booking['service_name'], 'total' => (float) $invoice['amount'],
						'currency' => $invoice['currency'],
					)) : array('url' => '');
					$paid_message = $invoice['status'] === 'paid' ? 'This invoice is already marked paid.' : 'is due.';
					$message = 'Hello ' . $invoice['customer_name'] . ",\n\nInvoice " . $invoice['invoice_number'] . ' for ' . number_format((float) $invoice['amount'], 2) . ' ' . $invoice['currency'] . ' ' . $paid_message;
					if (!empty($checkout['url'])) {
						$message .= "\nPay securely: " . $checkout['url'];
					}
					$notice = $this->send_email($invoice['customer_email'], 'Invoice ' . $invoice['invoice_number'], $message) ? 'sent' : 'failed';
				}
				break;

			case 'invoice_sms':
				$id = absint($this->post_value('id'));
				$invoice = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('invoices') . ' WHERE id=%d', $id), ARRAY_A);
				$booking = $invoice ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE id=%d', (int) $invoice['booking_id']), ARRAY_A) : null;
				if ($invoice && $booking && $invoice['status'] !== 'void') {
					$recipient = sanitize_text_field($booking['customer_phone']);
					if (!$recipient) {
						$notice = 'sms_missing_phone';
					} else {
						$paid_message = $invoice['status'] === 'paid' ? ' This invoice is already marked paid.' : '';
						$message = 'Invoice ' . $invoice['invoice_number'] . ': ' . number_format((float) $invoice['amount'], 2) . ' ' . $invoice['currency'] . '.' . $paid_message;
						if (!empty($invoice['due_date'])) {
							$message .= ' Due ' . $this->display_date($invoice['due_date']) . '.';
						}
						$twilio_configured = defined('SABAI_TWILIO_ACCOUNT_SID') && SABAI_TWILIO_ACCOUNT_SID
							&& defined('SABAI_TWILIO_AUTH_TOKEN') && SABAI_TWILIO_AUTH_TOKEN
							&& defined('SABAI_TWILIO_FROM') && SABAI_TWILIO_FROM;
						if ($twilio_configured && $invoice['status'] === 'unpaid') {
							$checkout = $this->initialize_checkout(array(
								'id' => (int) $booking['id'], 'reference' => $booking['client_reference'],
								'invoice_number' => $invoice['invoice_number'], 'customer_email' => $invoice['customer_email'],
								'service_name' => $booking['service_name'], 'total' => (float) $invoice['amount'],
								'currency' => $invoice['currency'],
							));
							if (!empty($checkout['url'])) {
								$message .= ' Pay securely: ' . $checkout['url'];
							}
						}
						$sent = $this->send_sms($recipient, $message);
						$notice = !$twilio_configured ? 'sms_not_configured' : ($sent ? 'sent' : 'sms_failed');
					}
				}
				break;

			case 'invoice_create':
				$booking_id = absint($this->post_value('booking_id'));
				$booking = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('bookings') . ' WHERE id=%d AND status<>%s', $booking_id, 'cancelled'), ARRAY_A);
				$existing_invoice = $booking ? $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('invoices') . ' WHERE booking_id=%d', $booking_id)) : 0;
				if ($booking && !$existing_invoice) {
					$amount = round(max(0, (float) $booking['price'] - (float) $booking['discount_amount'] + (float) $booking['tip_amount']), 2);
					$invoice_number = 'SS-' . preg_replace('/[^0-9]/', '', $booking['appointment_date']) . '-' . str_pad((string) $booking_id, 5, '0', STR_PAD_LEFT);
					$notice = $wpdb->insert($this->table('invoices'), array(
						'booking_id' => $booking_id, 'invoice_number' => $invoice_number,
						'customer_name' => $booking['customer_name'], 'customer_email' => $booking['customer_email'],
						'amount' => $amount, 'currency' => $booking['currency'] ?: $this->currency_code(),
						'status' => $amount === 0.0 ? 'paid' : 'unpaid',
						'due_date' => (new DateTimeImmutable('today', wp_timezone()))->modify('+7 days')->format('Y-m-d'),
						'created_at' => current_time('mysql', true), 'paid_at' => $amount === 0.0 ? current_time('mysql', true) : null,
					)) ? 'created' : 'failed';
				}
				break;

			case 'petty_cash_add':
				$description = sanitize_text_field($this->post_value('description'));
				$amount = $this->numeric_value($this->post_value('amount'), 0.01, 1000000);
				$date = sanitize_text_field($this->post_value('spent_date'));
				$receipt = esc_url_raw($this->post_value('receipt'));
				if ($description && strlen($description) <= 180 && $amount !== false && $this->valid_date($date) && $date <= wp_date('Y-m-d')) {
					$notice = $wpdb->insert($this->table('petty_cash'), array(
						'description' => $description, 'amount' => round($amount, 2),
						'spent_by' => wp_get_current_user()->user_email, 'receipt' => $receipt,
						'spent_at' => $date . ' 12:00:00',
					)) ? 'created' : 'failed';
				}
				break;

			case 'utility_add':
				$category = sanitize_key($this->post_value('category', 'other'));
				$name = sanitize_text_field($this->post_value('utility_name'));
				$period = sanitize_text_field($this->post_value('billing_period'));
				$amount = $this->numeric_value($this->post_value('amount'), 0.01, 10000000);
				$due_date = sanitize_text_field($this->post_value('due_date'));
				if (isset($this->utility_categories()[$category]) && $name && strlen($name) <= 100 && strlen($period) <= 30 && $amount !== false && (!$due_date || $this->valid_date($due_date))) {
					$receipt_image_id = $this->uploaded_image_id('utility_receipt_image', 'remove_utility_receipt_image');
					if ($receipt_image_id === false) {
						$notice = 'upload_failed';
						break;
					}
					$notice = $wpdb->insert($this->table('utilities'), array(
						'category' => $category, 'utility_name' => $name, 'billing_period' => $period, 'amount' => round($amount, 2),
						'due_date' => $due_date ?: null, 'status' => 'unpaid', 'receipt_image_id' => $receipt_image_id,
						'created_at' => current_time('mysql', true),
					)) ? 'created' : 'failed';
				}
				break;

			case 'utility_status':
				$id = absint($this->post_value('id'));
				$status = sanitize_key($this->post_value('status'));
				$payment_method = sanitize_key($this->post_value('payment_method'));
				$utility = $id ? $wpdb->get_row($wpdb->prepare('SELECT receipt_image_id FROM ' . $this->table('utilities') . ' WHERE id=%d', $id), ARRAY_A) : null;
				if ($id && $utility && in_array($status, array('unpaid', 'paid'), true) && ($status !== 'paid' || $this->valid_payment_method($payment_method))) {
					$receipt_image_id = $this->uploaded_image_id('utility_receipt_image', 'remove_utility_receipt_image', (int) $utility['receipt_image_id']);
					if ($receipt_image_id === false) {
						$notice = 'upload_failed';
						break;
					}
					$notice = $wpdb->update($this->table('utilities'), array(
						'status' => $status,
						'payment_method' => $status === 'paid' ? $payment_method : '',
						'receipt_image_id' => $receipt_image_id,
						'paid_at' => $status === 'paid' ? current_time('mysql', true) : null,
					), array('id' => $id)) !== false ? 'updated' : 'failed';
				} elseif ($id && !$utility) {
					$notice = 'notfound';
				}
				break;

			case 'supplier_save':
				$id = absint($this->post_value('id'));
				$supplier = sanitize_text_field($this->post_value('supplier_name'));
				$item = sanitize_text_field($this->post_value('item_name'));
				$price = $this->numeric_value($this->post_value('unit_price'), 0, 10000000);
				$contact = sanitize_text_field($this->post_value('contact'));
				if ($supplier && $item && strlen($supplier) <= 120 && strlen($item) <= 120 && strlen($contact) <= 254 && $price !== false) {
					$values = array('supplier_name' => $supplier, 'item_name' => $item, 'unit_price' => round($price, 2), 'contact' => $contact, 'updated_at' => current_time('mysql', true));
					$notice = $id
						? ($wpdb->update($this->table('suppliers'), $values, array('id' => $id)) !== false ? 'updated' : 'failed')
						: ($wpdb->insert($this->table('suppliers'), $values) ? 'created' : 'failed');
				}
				break;

			case 'support_service_save':
				$id = absint($this->post_value('id'));
				$category = sanitize_key($this->post_value('category', 'other'));
				$provider = sanitize_text_field($this->post_value('provider_name'));
				$service = sanitize_text_field($this->post_value('service_name'));
				$contact = sanitize_text_field($this->post_value('contact'));
				$price = $this->numeric_value($this->post_value('price'), 0, 10000000);
				$date = sanitize_text_field($this->post_value('scheduled_date'));
				$status = sanitize_key($this->post_value('status', 'requested'));
				$notes = sanitize_textarea_field($this->post_value('notes'));
				$statuses = array('requested', 'scheduled', 'completed', 'cancelled');
				if (isset($this->support_service_categories()[$category]) && $provider && strlen($provider) <= 120 && $service && strlen($service) <= 120 && strlen($contact) <= 254 && $price !== false && (!$date || $this->valid_date($date)) && in_array($status, $statuses, true) && strlen($notes) <= 1000) {
					$values = array(
						'category' => $category, 'provider_name' => $provider, 'service_name' => $service,
						'contact' => $contact, 'price' => round($price, 2), 'scheduled_date' => $date ?: null,
						'status' => $status, 'notes' => $notes, 'updated_at' => current_time('mysql', true),
					);
					if ($id) {
						$notice = $wpdb->update($this->table('support_services'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
					} else {
						$values['created_at'] = current_time('mysql', true);
						$notice = $wpdb->insert($this->table('support_services'), $values) ? 'created' : 'failed';
					}
				}
				break;

			case 'promotion_save':
				$id = absint($this->post_value('id'));
				$code = strtoupper(sanitize_text_field($this->post_value('code')));
				$type = sanitize_key($this->post_value('discount_type'));
				$amount = $this->numeric_value($this->post_value('amount'), 0.01, $type === 'percent' ? 100 : 1000000);
				$starts = sanitize_text_field($this->post_value('starts_at'));
				$ends = sanitize_text_field($this->post_value('ends_at'));
				$active = !empty($_POST['active']) ? 1 : 0;
				if ($code && strlen($code) <= 40 && preg_match('/^[A-Z0-9_-]+$/', $code) && in_array($type, array('percent', 'fixed'), true) && $amount !== false && (!$starts || $this->valid_date($starts)) && (!$ends || $this->valid_date($ends)) && (!$starts || !$ends || $starts <= $ends)) {
					$values = array('code' => $code, 'discount_type' => $type, 'amount' => round($amount, 2), 'starts_at' => $starts ?: null, 'ends_at' => $ends ?: null, 'active' => $active);
					if ($id) {
						$notice = $wpdb->update($this->table('promotions'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
					} else {
						$values['created_at'] = current_time('mysql', true);
						$notice = $wpdb->insert($this->table('promotions'), $values) ? 'created' : 'failed';
					}
				}
				break;

			case 'communication_send':
				$channel = sanitize_key($this->post_value('channel'));
				$recipient = sanitize_text_field($this->post_value('recipient'));
				$subject = sanitize_text_field($this->post_value('subject'));
				$message = sanitize_textarea_field($this->post_value('message'));
				if (strlen($message) > 2000 || !$message) {
					break;
				}
				if ($channel === 'email' && is_email($recipient) && $subject && strlen($subject) <= 200) {
					$notice = $this->send_email($recipient, $subject, $message) ? 'sent' : 'failed';
				} elseif ($channel === 'sms' && preg_match('/^\+?[0-9 ()-]{7,25}$/', $recipient)) {
					$notice = $this->send_sms($recipient, $message) ? 'sent' : 'failed';
				}
				break;

			case 'settings_save':
				$notice = $this->save_settings_from_post();
				break;
		}
		$this->redirect_admin($view, $notice);
	}

	private function numeric_value($value, $min, $max) {
		if ($value === '' || !is_numeric($value)) {
			return false;
		}
		$number = (float) $value;
		return is_finite($number) && $number >= $min && $number <= $max ? $number : false;
	}

	private function can_keep_admin($target, $new_role) {
		$full_roles = array('administrator', 'sabai_owner', 'sabai_admin');
		$current_roles = (array) $target->roles;
		if ((int) $target->ID === get_current_user_id() && !in_array($new_role, $full_roles, true)) {
			return false;
		}
		if (array_intersect($current_roles, $full_roles) && !in_array($new_role, $full_roles, true)) {
			$users = $this->staff_users();
			$count = 0;
			foreach ($users as $user) {
				if ((int) $user->ID !== (int) $target->ID && array_intersect((array) $user->roles, $full_roles)) {
					$count++;
				}
			}
			if ($count === 0) {
				return false;
			}
		}
		return true;
	}

	private function save_settings_from_post() {
		$settings = $this->settings();
		$limits = array(
			'brand_title' => 80, 'subtitle' => 120, 'hero_eyebrow' => 100, 'hero_title' => 120,
			'hero_lede' => 500, 'hero_note' => 160, 'intro_heading' => 100, 'intro_copy' => 500,
			'services_eyebrow' => 100, 'services_title' => 120, 'services_description' => 500,
			'incall_title' => 120, 'incall_description' => 500, 'outcall_title' => 120,
			'outcall_description' => 500, 'therapists_eyebrow' => 100, 'therapists_title' => 120,
			'therapists_description' => 500, 'booking_eyebrow' => 100, 'booking_title' => 120,
			'booking_description' => 500, 'booking_notice' => 300, 'consultation_eyebrow' => 100,
			'consultation_title' => 120, 'consultation_description' => 500, 'rating_eyebrow' => 100,
			'rating_title' => 120, 'rating_description' => 500, 'footer_tagline' => 120,
			'contact_phone' => 40, 'contact_address' => 240,
		);
		foreach ($limits as $key => $limit) {
			$value = sanitize_textarea_field($this->post_value($key, $settings[$key]));
			if (strlen($value) > $limit) {
				return 'failed';
			}
			$settings[$key] = $value;
		}
		$email = sanitize_email($this->post_value('contact_email', $settings['contact_email']));
		if ($email && !is_email($email)) {
			return 'failed';
		}
		$settings['contact_email'] = $email;
		if (!$settings['brand_title']) {
			return 'failed';
		}
		$currency = strtoupper(sanitize_key($this->post_value('currency', $settings['currency'])));
		$currencies = $this->currency_options();
		if (!isset($currencies[$currency])) {
			return 'failed';
		}
		$provider = sanitize_key($this->post_value('payment_provider', $settings['payment_provider']));
		if (!in_array($provider, array('none', 'paystack', 'stripe', 'both'), true)) {
			return 'failed';
		}
		$travel_fee = $this->numeric_value($this->post_value('travel_fee'), 0, 5000);
		$advance_days = absint($this->post_value('advance_days'));
		if ($travel_fee === false || $advance_days < 1 || $advance_days > 365) {
			return 'failed';
		}
		$slots = array_values(array_unique(array_filter(array_map('trim', explode(',', sanitize_text_field($this->post_value('booking_slots')))))));
		if (!$slots) {
			return 'failed';
		}
		foreach ($slots as $slot) {
			if (!preg_match('/^(0[8-9]|1[0-9]|20|21):(00|30)$/', $slot)) {
				return 'failed';
			}
		}
		sort($slots);
		$settings['currency'] = $currency;
		$settings['payment_provider'] = $provider;
		$settings['travel_fee'] = round($travel_fee, 2);
		$settings['advance_days'] = $advance_days;
		$settings['booking_slots'] = $slots;
		$logo_id = $this->uploaded_image_id('logo', 'remove_logo', $settings['logo_id']);
		if ($logo_id === false) {
			return 'upload_failed';
		}
		$hero_image_id = $this->uploaded_image_id('hero_image', 'remove_hero_image', $settings['hero_image_id']);
		if ($hero_image_id === false) {
			if ($logo_id && $logo_id !== absint($settings['logo_id'])) {
				wp_delete_attachment($logo_id, true);
			}
			return 'upload_failed';
		}
		$hero_video_id = $this->uploaded_video_id('hero_video', 'remove_hero_video', $settings['hero_video_id']);
		if ($hero_video_id === false) {
			if ($logo_id && $logo_id !== absint($settings['logo_id'])) {
				wp_delete_attachment($logo_id, true);
			}
			if ($hero_image_id && $hero_image_id !== absint($settings['hero_image_id'])) {
				wp_delete_attachment($hero_image_id, true);
			}
			return 'upload_failed';
		}
		$settings['logo_id'] = $logo_id;
		$settings['hero_image_id'] = $hero_image_id;
		$settings['hero_video_id'] = $hero_video_id;
		update_option('sabai_studio_settings', $settings);
		return 'saved';
	}

	private function is_therapist_user() {
		$user = wp_get_current_user();
		return in_array('sabai_therapist', (array) $user->roles, true);
	}

	private function render_overview() {
		global $wpdb;
		$today = wp_date('Y-m-d');
		$bookings = $this->table('bookings');
		$inventory = $this->table('inventory');
		$bar = $this->table('bar_products');
		$therapist_id = $this->current_therapist_id();
		$where = '';
		if ($this->is_therapist_user()) {
			$where = $wpdb->prepare(' AND therapist_id=%d', $therapist_id);
		}
		$today_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $bookings WHERE appointment_date=%s AND status<>'cancelled'$where", $today));
		$pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM $bookings WHERE status='pending'$where");
		$low_inventory = current_user_can('manage_sabai_inventory') ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $inventory WHERE quantity<=reorder_level") : 0;
		$low_bar = current_user_can('manage_sabai_bar') ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $bar WHERE active=1 AND quantity<=reorder_level") : 0;
		$this->panel('Today at the studio', 'Current bookings and stock alerts.');
		?><div class="sabai-stat-grid">
			<div class="sabai-stat"><span>Today’s bookings</span><strong><?php echo esc_html($today_count); ?></strong></div>
			<div class="sabai-stat"><span>Pending requests</span><strong><?php echo esc_html($pending); ?></strong></div>
			<?php if (current_user_can('manage_sabai_inventory')) : ?><div class="sabai-stat"><span>Low inventory items</span><strong><?php echo esc_html($low_inventory); ?></strong></div><?php endif; ?>
			<?php if (current_user_can('manage_sabai_bar')) : ?><div class="sabai-stat"><span>Low bar stock</span><strong><?php echo esc_html($low_bar); ?></strong></div><?php endif; ?>
		</div><p><a class="button button-primary" href="<?php echo esc_url(add_query_arg(array('page' => 'sabai-studio', 'view' => 'bookings'), admin_url('admin.php'))); ?>">Open bookings</a></p><?php
		$this->close_panel();
	}

	private function render_staff_dashboard() {
		global $wpdb;
		$user = wp_get_current_user();
		$email = strtolower((string) $user->user_email);
		$today = wp_date('Y-m-d');
		$bookings_table = $this->table('bookings');
		$payroll_table = $this->table('payroll');
		$attendance_table = $this->table('attendance');
		$booking_scope = '';
		if ($this->is_therapist_user()) {
			$booking_scope = $wpdb->prepare(' AND therapist_id=%d', $this->current_therapist_id());
		}
		$upcoming_count = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM $bookings_table WHERE appointment_date>=%s AND status<>'cancelled'$booking_scope",
			$today
		));
		$pending_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $bookings_table WHERE status='pending'$booking_scope");
		$draft_pay = (float) $wpdb->get_var($wpdb->prepare(
			"SELECT COALESCE(SUM(gross_pay),0) FROM $payroll_table WHERE employee_email=%s AND status='draft'",
			$email
		));
		$month_start = wp_date('Y-m-01');
		$attendance_totals = $wpdb->get_row($wpdb->prepare(
			"SELECT COALESCE(SUM(hours),0) AS hours,COALESCE(SUM(overtime_hours),0) AS overtime_hours FROM $attendance_table WHERE user_id=%d AND work_date BETWEEN %s AND %s AND clock_out IS NOT NULL",
			get_current_user_id(), $month_start, $today
		), ARRAY_A);
		$open_attendance = $wpdb->get_row($wpdb->prepare(
			"SELECT * FROM $attendance_table WHERE user_id=%d AND clock_out IS NULL ORDER BY clock_in DESC LIMIT 1",
			get_current_user_id()
		), ARRAY_A);
		$this->panel('Staff dashboard', 'Your upcoming studio work, attendance and personal salary summary.');
		?><div class="sabai-stat-grid">
			<div class="sabai-stat"><span>Upcoming appointments</span><strong><?php echo esc_html($upcoming_count); ?></strong></div>
			<div class="sabai-stat"><span>Pending requests</span><strong><?php echo esc_html($pending_count); ?></strong></div>
			<div class="sabai-stat"><span>Your draft payroll</span><strong><?php echo esc_html($this->format_money($draft_pay)); ?></strong></div>
			<div class="sabai-stat"><span>Hours this month</span><strong><?php echo esc_html(number_format((float) ($attendance_totals['hours'] ?? 0), 2)); ?></strong></div>
			<div class="sabai-stat"><span>Overtime this month</span><strong><?php echo esc_html(number_format((float) ($attendance_totals['overtime_hours'] ?? 0), 2)); ?></strong></div>
		</div>
		<p class="description">Attendance and payroll shown here belong to your signed-in account. Overtime hours are calculated from the daily threshold set by studio management.</p>
		<?php if ($this->eligible_payroll_employee($user)) : ?>
			<?php if ($open_attendance) : ?>
				<p>You are clocked in since <?php echo esc_html($this->display_attendance_time($open_attendance['clock_in'])); ?> on <?php echo esc_html($this->display_date($open_attendance['work_date'])); ?>.</p>
				<?php $this->start_form('staff_dashboard', 'attendance_clock'); ?><input type="hidden" name="mode" value="out"><?php $this->end_form('Clock out', 'button button-primary'); ?>
			<?php else : ?>
				<?php $this->start_form('staff_dashboard', 'attendance_clock'); ?><input type="hidden" name="mode" value="in"><?php $this->end_form('Clock in', 'button button-primary'); ?>
			<?php endif; ?>
		<?php endif; ?>
		<?php if (current_user_can('manage_sabai_staff')) : ?><p><a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'sabai-studio', 'view' => 'team'), admin_url('admin.php'))); ?>">Team and roles</a> <a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'sabai-studio', 'view' => 'attendance'), admin_url('admin.php'))); ?>">Attendance dashboard</a> <a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'sabai-studio', 'view' => 'payroll'), admin_url('admin.php'))); ?>">Salaries dashboard</a></p><?php endif;
		$bookings = $wpdb->get_results($wpdb->prepare(
			"SELECT appointment_date,time_slot,customer_name,service_name,duration_minutes,status FROM $bookings_table WHERE appointment_date>=%s AND status<>'cancelled'$booking_scope ORDER BY appointment_date,time_slot LIMIT 20",
			$today
		), ARRAY_A);
		?><h3>Upcoming appointments</h3><?php
		if (!$bookings) {
			?><p>No upcoming appointments are assigned.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Date and time</th><th>Customer</th><th>Service</th><th>Status</th></tr></thead><tbody><?php
			foreach ($bookings as $booking) :
				?><tr><td><?php echo esc_html($this->display_date($booking['appointment_date'], 'D, M j, Y') . ' · ' . $booking['time_slot']); ?></td><td><?php echo esc_html($booking['customer_name']); ?></td><td><?php echo esc_html($booking['service_name'] . ' · ' . (int) $booking['duration_minutes'] . ' min'); ?></td><td><?php echo esc_html(ucfirst($booking['status'])); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$attendance_rows = $wpdb->get_results($wpdb->prepare(
			"SELECT work_date,clock_in,clock_out,hours,overtime_hours FROM $attendance_table WHERE user_id=%d ORDER BY work_date DESC LIMIT 12",
			get_current_user_id()
		), ARRAY_A);
		?><h3>Your recent attendance</h3><?php
		if (!$attendance_rows) {
			?><p>No attendance records yet.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Date</th><th>Clock in</th><th>Clock out</th><th>Hours</th><th>Overtime</th></tr></thead><tbody><?php
			foreach ($attendance_rows as $row) :
				?><tr><td><?php echo esc_html($this->display_date($row['work_date'])); ?></td><td><?php echo esc_html($this->display_attendance_time($row['clock_in'])); ?></td><td><?php echo esc_html($this->display_attendance_time($row['clock_out'])); ?></td><td><?php echo esc_html(number_format((float) $row['hours'], 2)); ?></td><td><?php echo esc_html(number_format((float) $row['overtime_hours'], 2)); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$payroll = $wpdb->get_results($wpdb->prepare(
			"SELECT period_start,period_end,hours,overtime_hours,hourly_rate,overtime_multiplier,gross_pay,status,payment_method FROM $payroll_table WHERE employee_email=%s ORDER BY period_start DESC LIMIT 12",
			$email
		), ARRAY_A);
		?><h3>Your payroll history</h3><?php
		if (!$payroll) {
			?><p>No payroll records are linked to this account yet.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Pay period</th><th>Hours</th><th>Overtime</th><th>Gross pay</th><th>Status</th><th>Payment method</th></tr></thead><tbody><?php
			foreach ($payroll as $row) :
				?><tr><td><?php echo esc_html($this->display_date($row['period_start']) . ($row['period_end'] ? ' – ' . $this->display_date($row['period_end']) : '')); ?></td><td><?php echo esc_html(number_format((float) $row['hours'], 2)); ?></td><td><?php echo esc_html(number_format((float) $row['overtime_hours'], 2)); ?></td><td><?php echo esc_html($this->format_money($row['gross_pay'])); ?></td><td><?php echo esc_html(ucfirst($row['status'])); ?></td><td><?php echo esc_html($this->payment_method_label($row['payment_method'])); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$this->close_panel();
	}

	private function render_bookings() {
		global $wpdb;
		$this->panel('Bookings', 'New requests start as pending. Therapists can confirm or complete only their assigned sessions.');
		$sql = 'SELECT * FROM ' . $this->table('bookings');
		if ($this->is_therapist_user()) {
			$sql .= $wpdb->prepare(' WHERE therapist_id=%d', $this->current_therapist_id());
		}
		$sql .= ' ORDER BY appointment_date DESC,time_slot DESC LIMIT 300';
		$rows = $wpdb->get_results($sql, ARRAY_A);
		if (!$rows) {
			?><p>No bookings yet.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Appointment</th><th>Client</th><th>Service</th><th>Contact / notes</th><th>Payment</th><th>Status</th></tr></thead><tbody><?php
			foreach ($rows as $row) :
			?><tr><td><?php echo esc_html($this->display_date($row['appointment_date'], 'D, M j, Y') . ' · ' . $row['time_slot']); ?><br><?php echo esc_html($row['therapist_name'] ?: ($row['therapist_id'] ? $this->therapist_name($row['therapist_id']) : 'Therapist to be assigned')); ?></td><td><strong><?php echo esc_html($row['customer_name']); ?></strong><br><?php echo esc_html($row['customer_email']); ?></td><td><?php echo esc_html($row['service_name']); ?><br><?php echo esc_html($row['service_mode'] . ' · ' . (int) $row['duration_minutes'] . ' min · ' . $this->format_money($row['price'])); ?></td><td><?php echo esc_html($row['customer_phone']); ?><?php if ($row['customer_address']) : ?><br><?php echo esc_html($row['customer_address']); ?><?php endif; ?><br><?php echo esc_html($row['notes'] ?: 'No client note'); ?></td><td><?php echo esc_html(ucfirst($row['payment_status'] ?: 'unpaid')); ?><br><?php echo esc_html($this->format_money((float) $row['price'] - (float) $row['discount_amount'] + (float) $row['tip_amount'], 2, $row['currency'] ?: $this->currency_code())); ?><?php if ($row['promo_code']) : ?><br><small><?php echo esc_html('Promo ' . $row['promo_code']); ?></small><?php endif; ?></td><td><?php $this->start_form('bookings', 'booking_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $states = $this->is_therapist_user() ? array('confirmed' => 'Confirmed', 'completed' => 'Completed') : array('pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'); $this->select('Status', 'status', $row['status'], $states); $this->end_form('Update', 'button button-small'); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$this->close_panel();
	}

	private function therapist_name($id) {
		global $wpdb;
		return (string) $wpdb->get_var($wpdb->prepare('SELECT display_name FROM ' . $this->table('therapists') . ' WHERE id=%d', (int) $id));
	}

	private function render_team() {
		$this->panel('Team and access', 'Create accounts in WordPress Users first, then assign a studio role and pay rate here.');
		?><p><a class="button" href="<?php echo esc_url(admin_url('user-new.php')); ?>">Add a WordPress user</a></p><?php
		$roles = array('sabai_owner' => 'Owner', 'sabai_admin' => 'Admin', 'sabai_manager' => 'Manager', 'sabai_therapist' => 'Therapist', 'sabai_receptionist' => 'Receptionist');
		$users = $this->staff_users();
		if (!$users) {
			?><p>No studio team accounts are assigned yet.</p><?php
		} else {
			?><div class="sabai-admin-card-grid"><?php
			foreach ($users as $user) :
				$role = reset($user->roles);
				if ($role === 'administrator') {
					?><div class="sabai-form-card"><strong><?php echo esc_html($user->display_name); ?></strong><p><?php echo esc_html($user->user_email); ?></p><small>WordPress administrator · Full access</small></div><?php
					continue;
				}
				?><div class="sabai-form-card"><?php $this->start_form('team', 'staff_save'); ?><input type="hidden" name="user_id" value="<?php echo esc_attr($user->ID); ?>"><?php $this->input('Name', 'full_name', $user->display_name); ?><small><?php echo esc_html($user->user_email); ?></small><?php $this->select('Role', 'role', $role, $roles); $this->input('Rate (' . $this->currency_code() . '/hr)', 'pay_rate', get_user_meta($user->ID, 'sabai_pay_rate', true), 'number', array('step' => '0.01', 'min' => '0')); $this->end_form('Save role and pay'); ?></div><?php
			endforeach;
			?></div><?php
		}
		$this->close_panel();
	}

	private function render_attendance() {
		global $wpdb;
		$table = $this->table('attendance');
		$today = wp_date('Y-m-d');
		$month_start = wp_date('Y-m-01');
		$policy = $this->overtime_policy();
		$open_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE clock_out IS NULL");
		$month_overtime = (float) $wpdb->get_var($wpdb->prepare(
			"SELECT COALESCE(SUM(overtime_hours),0) FROM $table WHERE work_date BETWEEN %s AND %s AND clock_out IS NOT NULL",
			$month_start, $today
		));
		$this->panel('Staff attendance and overtime', 'Review shifts, correct attendance times, and track overtime hours. Each employee has one attendance entry per work date.');
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Open shifts</span><strong><?php echo esc_html($open_count); ?></strong></div><div class="sabai-stat"><span>Overtime hours this month</span><strong><?php echo esc_html(number_format($month_overtime, 2)); ?></strong></div><div class="sabai-stat"><span>Daily regular hours</span><strong><?php echo esc_html(number_format($policy['daily_hours'], 2)); ?></strong></div></div><?php
		$this->start_form('attendance', 'attendance_settings');
		$this->input('Regular hours per day before overtime', 'daily_hours', $policy['daily_hours'], 'number', array('min' => '1', 'max' => '24', 'step' => '0.25'));
		$this->input('Overtime pay multiplier', 'multiplier', $policy['multiplier'], 'number', array('min' => '1', 'max' => '5', 'step' => '0.05'));
		$this->end_form('Save overtime policy', 'button button-secondary');
		?><p class="description">The daily threshold applies to future clock-outs; the multiplier is saved with each new payroll calculation. Set them to match your payroll policy.</p>
		<h3>Add or correct an attendance record</h3><p class="description">Choose the employee and date; saving an existing employee/date updates that record. Leave clock-out blank for an open shift.</p><?php
		$employees = array();
		$employee_names = array();
		foreach ($this->staff_users() as $user) {
			if ($this->eligible_payroll_employee($user)) {
				$employees[$user->user_email] = $user->display_name . ' · ' . $user->user_email;
				$employee_names[strtolower($user->user_email)] = $user->display_name;
			}
		}
		$this->start_form('attendance', 'attendance_save');
		$this->select('Team member', 'employee_email', '', $employees ?: array('' => 'No eligible staff accounts'));
		$this->input('Work date', 'work_date', $today, 'date');
		$this->input('Clock in (site time)', 'clock_in', '', 'time');
		$this->input('Clock out (optional)', 'clock_out', '', 'time');
		$this->textarea('Notes', 'notes', '', array('maxlength' => '1000', 'rows' => 2));
		$this->end_form('Save attendance');
		$rows = $wpdb->get_results("SELECT * FROM $table ORDER BY work_date DESC,clock_in DESC LIMIT 300", ARRAY_A);
		if (!$rows) {
			?><p>No attendance records yet. Staff can clock in from their Staff dashboard.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Employee</th><th>Date</th><th>Clock in</th><th>Clock out</th><th>Total hours</th><th>Overtime</th><th>Notes</th></tr></thead><tbody><?php
			foreach ($rows as $row) :
				$employee_name = $employee_names[strtolower($row['employee_email'])] ?? $row['employee_email'];
				?><tr><td><?php echo esc_html($employee_name . ' · ' . $row['employee_email']); ?></td><td><?php echo esc_html($this->display_date($row['work_date'])); ?></td><td><?php echo esc_html($this->display_attendance_time($row['clock_in'])); ?></td><td><?php echo esc_html($this->display_attendance_time($row['clock_out'])); ?></td><td><?php echo esc_html(number_format((float) $row['hours'], 2)); ?></td><td><?php echo esc_html(number_format((float) $row['overtime_hours'], 2)); ?></td><td><?php echo esc_html($row['notes']); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$this->close_panel();
	}

	private function render_payroll() {
		global $wpdb;
		$payroll_table = $this->table('payroll');
		$policy = $this->overtime_policy();
		$year_start = wp_date('Y-01-01');
		$today = wp_date('Y-m-d');
		$summary_rows = $wpdb->get_results($wpdb->prepare(
			"SELECT employee_email,SUM(CASE WHEN status='draft' THEN gross_pay ELSE 0 END) AS draft_pay,SUM(CASE WHEN status='paid' AND period_start BETWEEN %s AND %s THEN gross_pay ELSE 0 END) AS paid_ytd FROM $payroll_table GROUP BY employee_email",
			$year_start, $today
		), ARRAY_A);
		$summaries = array();
		foreach ($summary_rows as $summary) {
			$summaries[strtolower($summary['employee_email'])] = $summary;
		}
		$this->panel('Employee salaries and payroll', 'View current staff pay rates, payroll totals, overtime and payment status.');
		?><h3>Salary overview</h3><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Employee</th><th>Hourly rate</th><th>Draft payroll</th><th>Paid this year</th></tr></thead><tbody><?php
		$salary_users = 0;
		foreach ($this->staff_users() as $user) :
			if (!$this->eligible_payroll_employee($user)) {
				continue;
			}
			$salary_users++;
			$summary = $summaries[strtolower($user->user_email)] ?? array('draft_pay' => 0, 'paid_ytd' => 0);
			$rate = (float) get_user_meta($user->ID, 'sabai_pay_rate', true);
			?><tr><td><?php echo esc_html($user->display_name . ' · ' . $user->user_email); ?></td><td><?php echo esc_html($rate > 0 ? $this->format_money($rate) . '/hr' : 'Not set'); ?></td><td><?php echo esc_html($this->format_money($summary['draft_pay'])); ?></td><td><?php echo esc_html($this->format_money($summary['paid_ytd'])); ?></td></tr><?php
		endforeach;
		if (!$salary_users) : ?><tr><td colspan="4">No eligible staff accounts are assigned.</td></tr><?php endif;
		?></tbody></table></div>
		<h3>Create draft payroll</h3><p class="description">Enter a pay period to total completed attendance. Optionally enter total hours and overtime hours to use a manual override. Overtime currently uses <?php echo esc_html(number_format($policy['multiplier'], 2)); ?>× the hourly rate.</p><?php
		$employees = array();
		foreach ($this->staff_users() as $user) {
			if ($this->eligible_payroll_employee($user)) {
				$employees[$user->user_email] = $user->display_name . ' · ' . $user->user_email;
			}
		}
		$this->start_form('payroll', 'payroll_add');
		$this->select('Team member', 'employee_email', '', $employees ?: array('' => 'No eligible staff accounts'));
		$this->input('Period start', 'period_start', wp_date('Y-m-01'), 'date');
		$this->input('Period end', 'period_end', $today, 'date');
		$this->input('Total hours (manual override, optional)', 'hours', '', 'number', array('min' => '0.01', 'max' => '744', 'step' => '0.01'));
		$this->input('Overtime hours (manual override)', 'overtime_hours', '', 'number', array('min' => '0', 'max' => '744', 'step' => '0.01'));
		$this->end_form('Create draft payroll');
		$rows = $wpdb->get_results("SELECT * FROM $payroll_table ORDER BY period_start DESC LIMIT 300", ARRAY_A);
		if (!$rows) {
			?><p>No payroll records yet.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Employee</th><th>Pay period</th><th>Regular hours</th><th>Overtime hours</th><th>Rate and multiplier</th><th>Gross pay</th><th>Status</th><th>Payment method</th><th>Update</th></tr></thead><tbody><?php
			foreach ($rows as $row) :
				$regular_hours = max(0, (float) $row['hours'] - (float) $row['overtime_hours']);
				$period = $this->display_date($row['period_start']) . ($row['period_end'] ? ' – ' . $this->display_date($row['period_end']) : '');
				?><tr><td><?php echo esc_html($row['employee_email']); ?></td><td><?php echo esc_html($period); ?></td><td><?php echo esc_html(number_format($regular_hours, 2)); ?></td><td><?php echo esc_html(number_format((float) $row['overtime_hours'], 2)); ?></td><td><?php echo esc_html($this->format_money($row['hourly_rate']) . '/hr · ' . number_format((float) $row['overtime_multiplier'], 2) . '× OT'); ?></td><td><?php echo esc_html($this->format_money($row['gross_pay'])); ?></td><td><?php echo esc_html(ucfirst($row['status'])); ?></td><td><?php echo esc_html($this->payment_method_label($row['payment_method'])); ?></td><td><?php $this->start_form('payroll', 'payroll_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->select('Status', 'status', $row['status'], array('draft' => 'Draft', 'paid' => 'Paid')); $this->select('Payment method', 'payment_method', $row['payment_method'], $this->payment_method_options()); $this->end_form('Update', 'button button-small'); ?></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$this->close_panel();
	}

	private function render_inventory() {
		global $wpdb;
		$this->panel('Inventory', 'Track studio supplies and record quantity changes.');
		$this->start_form('inventory', 'inventory_save');
		$this->input('Item', 'name'); $this->input('Category', 'category', 'General'); $this->input('Quantity', 'quantity', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Unit', 'unit', 'units'); $this->input('Reorder at', 'reorder_level', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Unit cost (' . $this->currency_code() . ')', 'unit_cost', '0', 'number', array('min' => '0', 'step' => '0.01')); $this->end_form('Add inventory item');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('inventory') . ' ORDER BY name', ARRAY_A);
		?><div class="sabai-admin-card-grid"><?php
		foreach ($rows as $row) :
			?><div class="sabai-form-card"><h3><?php echo esc_html($row['name']); ?></h3><?php $this->start_form('inventory', 'inventory_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Name', 'name', $row['name']); $this->input('Category', 'category', $row['category']); $this->input('Quantity', 'quantity', $row['quantity'], 'number', array('step' => '0.001')); $this->input('Unit', 'unit', $row['unit']); $this->input('Reorder at', 'reorder_level', $row['reorder_level'], 'number', array('step' => '0.001')); $this->input('Unit cost (' . $this->currency_code() . ')', 'unit_cost', $row['unit_cost'], 'number', array('step' => '0.01')); $this->end_form('Save item'); $this->start_form('inventory', 'inventory_adjust'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Stock adjustment (+/-)', 'quantity_change', '', 'number', array('step' => '0.001')); $this->end_form('Adjust stock', 'button button-secondary'); ?></div><?php
		endforeach;
		?></div><?php
		$this->close_panel();
	}

	private function render_services() {
		global $wpdb;
		$this->panel('Bookable services', 'Set session length, price, service location and online availability.');
		$this->render_service_form(array());
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('services') . ' ORDER BY name', ARRAY_A);
		?><div class="sabai-admin-card-grid"><?php foreach ($rows as $row) : $this->render_service_form($row); endforeach; ?></div><?php
		$this->close_panel();
	}

	private function render_service_form($row) {
		$modes = isset($row['modes']) ? (json_decode($row['modes'], true) ?: array()) : array('In-Call', 'Out-Call');
		$mode = count($modes) === 2 ? 'Both' : reset($modes);
		?><div class="sabai-form-card"><?php $this->start_form('services', 'service_save'); if (!empty($row['id'])) : ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php else : ?><h3>Add a service</h3><?php endif; ?><?php
		$this->input('Name', 'name', $row['name'] ?? '');
		$this->textarea('Description', 'description', $row['description'] ?? '', array('rows' => 3));
		$this->image_upload_field('Service picture', 'service_image', $row['image_id'] ?? 0);
		$this->video_upload_field('Service video', 'video_service', $row['video_id'] ?? 0);
		$this->select('Duration', 'duration_minutes', $row['duration_minutes'] ?? 60, array(30 => '30 minutes', 60 => '60 minutes', 90 => '90 minutes', 120 => '120 minutes'));
		$this->input('Price (' . $this->currency_code() . ')', 'price', $row['price'] ?? '', 'number', array('min' => '0.01', 'step' => '0.01'));
		$this->select('Location', 'mode', $mode ?: 'Both', array('Both' => 'In-Call and Out-Call', 'In-Call' => 'In-Call only', 'Out-Call' => 'Out-Call only'));
		?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" <?php checked(!isset($row['active']) || (int) $row['active'] === 1); ?>> Available for online booking</label><?php
		$this->end_form(empty($row['id']) ? 'Add service' : 'Save service');
		?></div><?php
	}

	private function render_therapists() {
		global $wpdb;
		$this->panel('Therapist profiles', 'Upload a profile picture and publish a short profile so clients can choose a practitioner when booking.');
		$profiles = $wpdb->get_results('SELECT * FROM ' . $this->table('therapists') . ' ORDER BY display_name', ARRAY_A);
		$profiles_by_user_id = array();
		foreach ($profiles as $profile) {
			$profiles_by_user_id[(int) $profile['user_id']] = $profile;
		}
		$therapists = array();
		foreach ($this->staff_users() as $user) {
			if (in_array('sabai_therapist', (array) $user->roles, true)) {
				$therapists[] = $user;
			}
		}
		if (!current_user_can('manage_sabai_site')) {
			?><p>Only studio owners and admins can publish or edit therapist profiles.</p><?php
		} elseif (!$therapists) {
			?><p>Create or assign a WordPress user the Therapist role before publishing a profile.</p><?php
		} else {
			?><div class="sabai-admin-card-grid"><?php
			foreach ($therapists as $user) {
				$profile = $profiles_by_user_id[(int) $user->ID] ?? array();
				$specialties = isset($profile['specialties']) ? implode(', ', json_decode($profile['specialties'], true) ?: array()) : 'Swedish, deep tissue';
				?><div class="sabai-form-card"><?php $this->start_form('therapists', 'therapist_save');
				if ($profile) {
					?><strong><?php echo esc_html($user->display_name); ?></strong><small><?php echo esc_html($user->user_email); ?></small><input type="hidden" name="email" value="<?php echo esc_attr($user->user_email); ?>"><?php
				} else {
					$this->select('Therapist account', 'email', $user->user_email, array($user->user_email => $user->display_name . ' · ' . $user->user_email));
				}
				$this->textarea('Public bio', 'bio', $profile['bio'] ?? '', array('maxlength' => '600'));
				$this->input('Specialties (comma separated)', 'specialties', $specialties);
				$this->image_upload_field('Therapist picture', 'therapist_image', $profile['image_id'] ?? 0);
				$this->video_upload_field('Therapist introduction video', 'video_therapist', $profile['video_id'] ?? 0);
				$this->end_form($profile ? 'Save therapist profile' : 'Publish profile'); ?></div><?php
			}
			?></div><?php
		}
		$this->close_panel();
	}

	private function render_clients() {
		global $wpdb;
		$this->panel('Customer dashboard and CRM', 'Review customer contact details and visit history. Customers can use their account dashboard to see only their own appointments and invoices.');
		?><p><a class="button" href="<?php echo esc_url($this->customer_dashboard_url()); ?>" target="_blank" rel="noopener">Open customer dashboard</a></p><?php
		$rows = $wpdb->get_results('SELECT c.*, (SELECT COUNT(*) FROM ' . $this->table('bookings') . ' b WHERE b.customer_email=c.email AND b.status=\'completed\') AS visits FROM ' . $this->table('clients') . ' c ORDER BY c.full_name LIMIT 500', ARRAY_A);
		if (!$rows) {
			?><p>Client profiles appear after someone requests a booking.</p><?php
		}
		foreach ($rows as $row) {
			?><div class="sabai-form-card"><?php $this->start_form('clients', 'client_save'); ?><strong><?php echo esc_html($row['email']); ?></strong><input type="hidden" name="email" value="<?php echo esc_attr($row['email']); ?>"><?php
			$this->input('Name', 'full_name', $row['full_name']);
			$this->input('Phone', 'phone', $row['phone']);
			$this->textarea('Private CRM notes', 'notes', $row['notes'], array('rows' => 3, 'maxlength' => '1200'));
			?><p><?php echo esc_html((int) $row['visits'] . ' completed visit' . ((int) $row['visits'] === 1 ? '' : 's')); ?></p><?php $this->end_form('Save client profile'); ?></div><?php
		}
		$this->close_panel();
	}

	private function render_consultations() {
		global $wpdb;
		$this->panel('Private consultations', 'Visible only to studio managers and the therapist assigned to the booking.');
		$sql = 'SELECT c.*,b.customer_name,b.appointment_date,b.therapist_id FROM ' . $this->table('consultations') . ' c INNER JOIN ' . $this->table('bookings') . ' b ON b.client_reference=c.client_reference';
		if ($this->is_therapist_user()) {
			$sql .= $wpdb->prepare(' WHERE b.therapist_id=%d', $this->current_therapist_id());
		}
		$sql .= ' ORDER BY c.created_at DESC LIMIT 500';
		$rows = $wpdb->get_results($sql, ARRAY_A);
		if (!$rows) : ?><p>Submitted consultation forms will appear here.</p><?php endif;
		foreach ($rows as $row) : ?>
			<article class="sabai-record"><h3><?php echo esc_html($row['customer_name'] . ' · ' . $this->display_date($row['appointment_date'])); ?></h3><dl><?php foreach (array('goals' => 'Goals', 'focus_areas' => 'Focus areas', 'pressure_preference' => 'Pressure', 'allergies' => 'Allergies', 'health_notes' => 'Health notes') as $key => $label) : ?><dt><?php echo esc_html($label); ?></dt><dd><?php echo nl2br(esc_html($row[$key] ?: 'Not provided')); ?></dd><?php endforeach; ?></dl></article>
		<?php endforeach;
		$this->close_panel();
	}

	private function render_ratings() {
		global $wpdb;
		$this->panel('Client ratings', 'Ratings are accepted only after a session is marked complete.');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('ratings') . ' ORDER BY created_at DESC LIMIT 500', ARRAY_A);
		if (!$rows) : ?><p>Client ratings will appear after completed sessions.</p><?php endif;
		foreach ($rows as $row) : ?><article class="sabai-record"><h3><?php echo esc_html((int) $row['rating'] . '/5 · ' . $row['customer_name']); ?></h3><p><?php echo esc_html($row['comment'] ?: 'No written comment'); ?></p><small><?php echo esc_html(wp_date('M j, Y', strtotime($row['created_at']))); ?></small></article><?php endforeach;
		$this->close_panel();
	}

	private function render_sales() {
		global $wpdb;
		$start = sanitize_text_field($_GET['start'] ?? wp_date('Y-m-01'));
		$end = sanitize_text_field($_GET['end'] ?? wp_date('Y-m-d'));
		if (!$this->valid_date($start) || !$this->valid_date($end) || $end < $start) {
			$start = wp_date('Y-m-01'); $end = wp_date('Y-m-d');
		}
		$this->panel('Sales dashboard', 'Completed massage sessions and refreshment sales for the selected dates.');
		?><form method="get" class="sabai-admin-form"><input type="hidden" name="page" value="sabai-studio"><input type="hidden" name="view" value="sales"><?php
		$this->input('From', 'start', $start, 'date'); $this->input('Through', 'end', $end, 'date'); ?><p><button class="button button-primary">Update report</button></p></form><?php
		$massage = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(price),0) FROM " . $this->table('bookings') . " WHERE status='completed' AND appointment_date BETWEEN %s AND %s", $start, $end));
		$sessions = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . $this->table('bookings') . " WHERE status='completed' AND appointment_date BETWEEN %s AND %s", $start, $end));
		$bar = (float) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(total),0) FROM ' . $this->table('bar_sales') . ' WHERE DATE(sold_at) BETWEEN %s AND %s', $start, $end));
		$transactions = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $this->table('bar_sales') . ' WHERE DATE(sold_at) BETWEEN %s AND %s', $start, $end));
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Total sales</span><strong><?php echo esc_html($this->format_money($massage + $bar)); ?></strong></div><div class="sabai-stat"><span>Massage revenue</span><strong><?php echo esc_html($this->format_money($massage)); ?></strong><small><?php echo esc_html($sessions . ' completed sessions'); ?></small></div><div class="sabai-stat"><span>Bar revenue</span><strong><?php echo esc_html($this->format_money($bar)); ?></strong><small><?php echo esc_html($transactions . ' sales'); ?></small></div></div><?php
		$this->close_panel();
	}

	private function render_bar() {
		global $wpdb;
		$this->panel('Refreshment bar', 'Record sales, update product details and restock. Sales reduce available quantity.');
		$this->start_form('bar', 'bar_save');
		$this->input('Drink', 'name'); $this->input('Category', 'category', 'Refreshments'); $this->input('Price (' . $this->currency_code() . ')', 'price', '', 'number', array('min' => '0.01', 'step' => '0.01')); $this->input('Starting stock', 'quantity', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Reorder at', 'reorder_level', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->end_form('Add drink');
		$products = $wpdb->get_results('SELECT * FROM ' . $this->table('bar_products') . ' ORDER BY name', ARRAY_A);
		foreach ($products as $row) :
			?><div class="sabai-form-card"><h3><?php echo esc_html($row['name']); ?> <small><?php echo esc_html(number_format((float) $row['quantity'], 2) . ' in stock'); ?></small></h3><?php
			$this->start_form('bar', 'bar_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php
			$this->input('Drink', 'name', $row['name']); $this->input('Category', 'category', $row['category']); $this->input('Price (' . $this->currency_code() . ')', 'price', $row['price'], 'number', array('step' => '0.01')); $this->input('Stock', 'quantity', $row['quantity'], 'number', array('step' => '0.001')); $this->input('Reorder at', 'reorder_level', $row['reorder_level'], 'number', array('step' => '0.001')); ?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" <?php checked((int) $row['active'] === 1); ?>> Available for sale</label><?php $this->end_form('Save drink');
			$this->start_form('bar', 'bar_sale'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Sale quantity', 'quantity', '1', 'number', array('min' => '0.01', 'step' => '0.01')); $this->input('Client email (optional)', 'customer_email', '', 'email'); $this->end_form('Record sale', 'button button-secondary');
			$this->start_form('bar', 'bar_restock'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Add stock quantity', 'quantity', '', 'number', array('min' => '0.01', 'step' => '0.01')); $this->end_form('Restock', 'button button-secondary'); ?>
			</div>
		<?php endforeach;
		$this->close_panel();
	}

	private function render_invoices() {
		global $wpdb;
		$this->panel('Invoices dashboard', 'Every booking creates an invoice. Email unpaid invoices and record the payment method after confirming an offline payment. The selector records a payment; it does not charge a card or bank account.');
		$invoice_table = $this->table('invoices');
		$unpaid_total = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM $invoice_table WHERE status='unpaid'");
		$paid_total = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM $invoice_table WHERE status='paid'");
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Outstanding invoices</span><strong><?php echo esc_html($this->format_money($unpaid_total)); ?></strong></div><div class="sabai-stat"><span>Paid invoices</span><strong><?php echo esc_html($this->format_money($paid_total)); ?></strong></div></div><?php
		$missing = $wpdb->get_results('SELECT b.* FROM ' . $this->table('bookings') . ' b LEFT JOIN ' . $this->table('invoices') . ' i ON i.booking_id=b.id WHERE i.id IS NULL AND b.status<>\'cancelled\' ORDER BY b.created_at DESC LIMIT 300', ARRAY_A);
		if ($missing) {
			$options = array();
			foreach ($missing as $booking) {
				$booking_total = max(0, (float) $booking['price'] - (float) $booking['discount_amount'] + (float) $booking['tip_amount']);
				$options[$booking['id']] = $booking['customer_name'] . ' · ' . $this->display_date($booking['appointment_date']) . ' · ' . $this->format_money($booking_total, 2, $booking['currency'] ?: $this->currency_code());
			}
			$this->start_form('invoices', 'invoice_create');
			$this->select('Booking without an invoice', 'booking_id', '', $options);
			$this->end_form('Create invoice');
		}
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('invoices') . ' ORDER BY created_at DESC LIMIT 500', ARRAY_A);
		if (!$rows) {
			?><p>Invoices will appear when clients submit booking requests.</p><?php
		} else {
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Invoice</th><th>Client</th><th>Amount</th><th>Due</th><th>Status</th><th>Payment method</th><th>Actions</th></tr></thead><tbody><?php
			foreach ($rows as $row) :
				?><tr><td><?php echo esc_html($row['invoice_number']); ?></td><td><?php echo esc_html($row['customer_name'] . ' · ' . $row['customer_email']); ?></td><td><?php echo esc_html($this->format_money($row['amount'], 2, $row['currency'])); ?></td><td><?php echo esc_html($row['due_date'] ? $this->display_date($row['due_date']) : '—'); ?></td><td><?php echo esc_html(ucfirst($row['status'])); ?></td><td><?php echo esc_html($this->payment_method_label($row['payment_method'])); ?></td><td><div class="sabai-admin-actions"><?php $this->start_form('invoices', 'invoice_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->select('Status', 'status', $row['status'], array('unpaid' => 'Unpaid', 'paid' => 'Paid', 'void' => 'Void')); $this->select('Payment method', 'payment_method', $row['payment_method'], $this->payment_method_options()); $this->end_form('Update', 'button button-small'); $this->start_form('invoices', 'invoice_send'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->end_form('Email invoice', 'button button-small button-secondary'); $this->start_form('invoices', 'invoice_sms'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->end_form('Text invoice', 'button button-small button-secondary'); ?></div></td></tr><?php
			endforeach;
			?></tbody></table></div><?php
		}
		$this->close_panel();
	}

	private function render_petty_cash() {
		global $wpdb;
		$table = $this->table('petty_cash');
		$total = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $table WHERE DATE(spent_at)=%s", wp_date('Y-m-d')));
		$this->panel('Petty cash', 'Record small cash expenses and attach an optional receipt link.');
		?><div class="sabai-stat"><span>Recorded today</span><strong><?php echo esc_html($this->format_money($total)); ?></strong></div><?php
		$this->start_form('petty_cash', 'petty_cash_add');
		$this->input('Expense description', 'description');
		$this->input('Amount (' . $this->currency_code() . ')', 'amount', '', 'number', array('min' => '0.01', 'step' => '0.01'));
		$this->input('Date spent', 'spent_date', wp_date('Y-m-d'), 'date');
		$this->input('Receipt link (optional)', 'receipt', '', 'url');
		$this->end_form('Record cash expense');
		$rows = $wpdb->get_results('SELECT * FROM ' . $table . ' ORDER BY spent_at DESC LIMIT 300', ARRAY_A);
		if ($rows) : ?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Date</th><th>Description</th><th>Amount</th><th>Recorded by</th><th>Receipt</th></tr></thead><tbody><?php foreach ($rows as $row) : ?><tr><td><?php echo esc_html($this->display_date(substr($row['spent_at'], 0, 10))); ?></td><td><?php echo esc_html($row['description']); ?></td><td><?php echo esc_html($this->format_money($row['amount'])); ?></td><td><?php echo esc_html($row['spent_by']); ?></td><td><?php if ($row['receipt']) : ?><a href="<?php echo esc_url($row['receipt']); ?>" target="_blank" rel="noopener">Open receipt</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif;
		$this->close_panel();
	}

	private function render_utilities() {
		global $wpdb;
		$table = $this->table('utilities');
		$unpaid = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM $table WHERE status='unpaid'");
		$overdue = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status='unpaid' AND due_date IS NOT NULL AND due_date<%s", wp_date('Y-m-d')));
		$paid_this_month = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $table WHERE status='paid' AND DATE(paid_at) BETWEEN %s AND %s", wp_date('Y-m-01'), wp_date('Y-m-d')));
		$categories = $this->utility_categories();
		$this->panel('Utilities bill dashboard', 'Track light/electricity, water, trash collection, internet, and other operating bills. Choose the payment method when you mark a bill paid.');
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Unpaid bills</span><strong><?php echo esc_html($this->format_money($unpaid)); ?></strong></div><div class="sabai-stat"><span>Overdue bills</span><strong><?php echo esc_html($overdue); ?></strong></div><div class="sabai-stat"><span>Paid this month</span><strong><?php echo esc_html($this->format_money($paid_this_month)); ?></strong></div></div><?php
		$this->start_form('utilities', 'utility_add');
		$this->select('Bill type', 'category', 'electricity', $categories);
		$this->input('Utility or provider name', 'utility_name');
		$this->input('Billing period', 'billing_period', wp_date('F Y'));
		$this->input('Amount (' . $this->currency_code() . ')', 'amount', '', 'number', array('min' => '0.01', 'step' => '0.01'));
		$this->input('Due date (optional)', 'due_date', '', 'date');
		$this->image_upload_field('Bill picture / receipt', 'utility_receipt_image');
		$this->end_form('Add utility bill');
		$rows = $wpdb->get_results('SELECT * FROM ' . $table . ' ORDER BY due_date DESC,created_at DESC LIMIT 300', ARRAY_A);
		if ($rows) : ?>
			<div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Type</th><th>Utility / provider</th><th>Period</th><th>Amount</th><th>Due</th><th>Status</th><th>Payment method</th><th>Picture</th><th>Update</th></tr></thead><tbody>
			<?php foreach ($rows as $row) : ?>
				<tr>
					<td><?php echo esc_html($categories[$row['category']] ?? 'Other utility'); ?></td>
					<td><?php echo esc_html($row['utility_name']); ?></td>
					<td><?php echo esc_html($row['billing_period']); ?></td>
					<td><?php echo esc_html($this->format_money($row['amount'])); ?></td>
					<td><?php echo esc_html($row['due_date'] ? $this->display_date($row['due_date']) : '—'); ?></td>
					<td><?php echo esc_html(ucfirst($row['status'])); ?></td>
					<td><?php echo esc_html($this->payment_method_label($row['payment_method'])); ?></td>
					<td><?php $image_id = absint($row['receipt_image_id']); $image_url = $image_id ? wp_get_attachment_url($image_id) : ''; if ($image_url && wp_attachment_is_image($image_id)) : ?><a href="<?php echo esc_url($image_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_get_attachment_image($image_id, 'thumbnail', false, array('class' => 'sabai-image-preview', 'alt' => 'Utility bill picture')); ?></a><?php else : ?>—<?php endif; ?></td>
					<td><?php $this->start_form('utilities', 'utility_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->select('Status', 'status', $row['status'], array('unpaid' => 'Unpaid', 'paid' => 'Paid')); $this->select('Payment method', 'payment_method', $row['payment_method'], $this->payment_method_options()); $this->image_upload_field('Bill picture / receipt', 'utility_receipt_image', $image_id); $this->end_form('Update', 'button button-small'); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table></div>
		<?php endif;
		$this->close_panel();
	}

	private function render_suppliers() {
		global $wpdb;
		$this->panel('Suppliers', 'Keep supplier names, supplied items, unit prices and contact details in one list.');
		$this->start_form('suppliers', 'supplier_save');
		$this->input('Supplier name', 'supplier_name');
		$this->input('Item or service', 'item_name');
		$this->input('Unit price (' . $this->currency_code() . ')', 'unit_price', '', 'number', array('min' => '0', 'step' => '0.01'));
		$this->input('Contact details', 'contact');
		$this->end_form('Add supplier price');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('suppliers') . ' ORDER BY supplier_name,item_name LIMIT 500', ARRAY_A);
		if (!$rows) : ?><p>Add supplier records to start the price list.</p><?php else : ?><div class="sabai-admin-card-grid"><?php foreach ($rows as $row) : ?><div class="sabai-form-card"><h3><?php echo esc_html($row['supplier_name']); ?></h3><?php $this->start_form('suppliers', 'supplier_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Supplier name', 'supplier_name', $row['supplier_name']); $this->input('Item or service', 'item_name', $row['item_name']); $this->input('Unit price (' . $this->currency_code() . ')', 'unit_price', $row['unit_price'], 'number', array('min' => '0', 'step' => '0.01')); $this->input('Contact details', 'contact', $row['contact']); $this->end_form('Save supplier'); ?></div><?php endforeach; ?></div><?php endif;
		$this->close_panel();
	}

	private function render_support_services() {
		global $wpdb;
		$table = $this->table('support_services');
		$categories = $this->support_service_categories();
		$statuses = array('requested' => 'Requested', 'scheduled' => 'Scheduled', 'completed' => 'Completed', 'cancelled' => 'Cancelled');
		$open_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status IN ('requested','scheduled')");
		$open_cost = (float) $wpdb->get_var("SELECT COALESCE(SUM(price),0) FROM $table WHERE status IN ('requested','scheduled')");
		$this->panel('Support services dashboard', 'Track repair and technical support providers, estimates, dates, contacts, and progress.');
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Open service requests</span><strong><?php echo esc_html($open_count); ?></strong></div><div class="sabai-stat"><span>Open estimated cost</span><strong><?php echo esc_html($this->format_money($open_cost)); ?></strong></div></div><?php
		$this->start_form('support_services', 'support_service_save');
		$this->select('Service type', 'category', 'electrician', $categories);
		$this->input('Provider / company', 'provider_name');
		$this->input('Work required', 'service_name');
		$this->input('Contact details', 'contact');
		$this->input('Estimated price (' . $this->currency_code() . ')', 'price', '0', 'number', array('min' => '0', 'step' => '0.01'));
		$this->input('Scheduled date (optional)', 'scheduled_date', '', 'date');
		$this->select('Status', 'status', 'requested', $statuses);
		$this->textarea('Notes', 'notes', '', array('rows' => 3, 'maxlength' => '1000'));
		$this->end_form('Add support service');
		$rows = $wpdb->get_results("SELECT * FROM $table ORDER BY CASE WHEN scheduled_date IS NULL THEN 1 ELSE 0 END,scheduled_date DESC,updated_at DESC LIMIT 500", ARRAY_A);
		if (!$rows) {
			?><p>Add an electrician, IT support contact, air conditioning technician, or other service provider to start the dashboard.</p><?php
		} else {
			?><div class="sabai-admin-card-grid"><?php foreach ($rows as $row) : ?>
				<div class="sabai-form-card"><h3><?php echo esc_html($categories[$row['category']] ?? 'Other support service'); ?></h3><?php $this->start_form('support_services', 'support_service_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php
				$this->select('Service type', 'category', $row['category'], $categories);
				$this->input('Provider / company', 'provider_name', $row['provider_name']);
				$this->input('Work required', 'service_name', $row['service_name']);
				$this->input('Contact details', 'contact', $row['contact']);
				$this->input('Estimated price (' . $this->currency_code() . ')', 'price', $row['price'], 'number', array('min' => '0', 'step' => '0.01'));
				$this->input('Scheduled date (optional)', 'scheduled_date', $row['scheduled_date'], 'date');
				$this->select('Status', 'status', $row['status'], $statuses);
				$this->textarea('Notes', 'notes', $row['notes'], array('rows' => 3, 'maxlength' => '1000'));
				$this->end_form('Save service'); ?></div>
			<?php endforeach; ?></div><?php
		}
		$this->close_panel();
	}

	private function render_promotions() {
		global $wpdb;
		$this->panel('Promotions', 'Create percent or fixed discounts. Customers enter the code when requesting a booking.');
		$this->start_form('promotions', 'promotion_save');
		$this->input('Promotion code', 'code');
		$this->select('Discount type', 'discount_type', 'percent', array('percent' => 'Percent', 'fixed' => 'Fixed amount'));
		$this->input('Discount value', 'amount', '', 'number', array('min' => '0.01', 'step' => '0.01'));
		$this->input('Starts (optional)', 'starts_at', '', 'date');
		$this->input('Ends (optional)', 'ends_at', '', 'date');
		?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" checked> Active</label><?php $this->end_form('Create promotion');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('promotions') . ' ORDER BY created_at DESC LIMIT 300', ARRAY_A);
		if ($rows) : ?><div class="sabai-admin-card-grid"><?php foreach ($rows as $row) : ?><div class="sabai-form-card"><h3><?php echo esc_html($row['code']); ?></h3><?php $this->start_form('promotions', 'promotion_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Code', 'code', $row['code']); $this->select('Discount type', 'discount_type', $row['discount_type'], array('percent' => 'Percent', 'fixed' => 'Fixed amount')); $this->input('Discount value', 'amount', $row['amount'], 'number', array('min' => '0.01', 'step' => '0.01')); $this->input('Starts', 'starts_at', $row['starts_at'], 'date'); $this->input('Ends', 'ends_at', $row['ends_at'], 'date'); ?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" <?php checked((int) $row['active'] === 1); ?>> Active</label><?php $this->end_form('Save promotion'); ?></div><?php endforeach; ?></div><?php endif;
		$this->close_panel();
	}

	private function render_communications() {
		global $wpdb;
		$this->panel('SMS and email', 'Send an email or SMS and review send attempts. A successful status means WordPress or Twilio accepted the request; it does not confirm final delivery. SMS requires Twilio credentials in wp-config.php.');
		$this->start_form('communications', 'communication_send');
		$this->select('Channel', 'channel', 'email', array('email' => 'Email', 'sms' => 'SMS'));
		$this->input('Recipient email or phone', 'recipient');
		$this->input('Email subject (required for email)', 'subject');
		$this->textarea('Message', 'message', '', array('rows' => 5, 'maxlength' => '2000'));
		$this->end_form('Send message');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('messages') . ' ORDER BY created_at DESC LIMIT 100', ARRAY_A);
		if ($rows) : ?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Time</th><th>Channel</th><th>Recipient</th><th>Subject</th><th>Status</th><th>Message</th></tr></thead><tbody><?php foreach ($rows as $row) : ?><tr><td><?php echo esc_html(wp_date('M j, Y H:i', strtotime($row['created_at']))); ?></td><td><?php echo esc_html(strtoupper($row['channel'])); ?></td><td><?php echo esc_html($row['recipient']); ?></td><td><?php echo esc_html($row['subject']); ?></td><td><?php echo esc_html(ucfirst($row['status'])); ?></td><td><?php echo esc_html(wp_trim_words($row['message'], 18)); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif;
		$this->close_panel();
	}

	private function render_website() {
		$settings = $this->settings();
		$this->panel('Website settings', 'Edit the public homepage, contact details and online booking rules.');
		$this->start_form('website', 'settings_save');
		?><div class="sabai-admin-card-grid"><?php
		foreach (array(
			'Brand and contact' => array('brand_title' => 'Site name', 'subtitle' => 'Header tagline', 'contact_email' => 'Contact email', 'contact_phone' => 'Contact phone', 'contact_address' => 'Studio address'),
			'Homepage' => array('hero_eyebrow' => 'Hero eyebrow', 'hero_title' => 'Hero heading', 'hero_lede' => 'Hero introduction', 'hero_note' => 'Hero note', 'intro_heading' => 'Intro section label', 'intro_copy' => 'Intro section text', 'services_eyebrow' => 'Services label', 'services_title' => 'Services heading', 'services_description' => 'Services introduction', 'incall_title' => 'In-Call heading', 'incall_description' => 'In-Call description', 'outcall_title' => 'Out-Call heading', 'outcall_description' => 'Out-Call description', 'therapists_eyebrow' => 'Therapist label', 'therapists_title' => 'Therapist heading', 'therapists_description' => 'Therapist introduction', 'booking_eyebrow' => 'Booking label', 'booking_title' => 'Booking heading', 'booking_description' => 'Booking introduction', 'booking_notice' => 'Booking notice', 'consultation_eyebrow' => 'Consultation label', 'consultation_title' => 'Consultation heading', 'consultation_description' => 'Consultation introduction', 'rating_eyebrow' => 'Rating label', 'rating_title' => 'Rating heading', 'rating_description' => 'Rating introduction', 'footer_tagline' => 'Footer tagline'),
		) as $section => $fields) {
			?><div class="sabai-form-card"><h3><?php echo esc_html($section); ?></h3><?php
			foreach ($fields as $key => $label) {
				if (strlen((string) $settings[$key]) > 140 || strpos($key, '_copy') !== false || strpos($key, '_lede') !== false || strpos($key, '_description') !== false || in_array($key, array('hero_title', 'booking_title', 'booking_notice'), true)) {
					$this->textarea($label, $key, $settings[$key], array('rows' => 3));
				} else {
					$type = $key === 'contact_email' ? 'email' : 'text';
					$this->input($label, $key, $settings[$key], $type);
				}
			}
			?></div><?php
		}
		?></div><div class="sabai-form-card"><h3>Currency and online booking</h3><?php
		$this->select('Default currency', 'currency', $settings['currency'], $this->currency_options());
		?><p class="description">Amounts use this currency site-wide. Changing it updates labels only; it does not convert existing prices.</p><?php
		$this->input('Out-Call travel fee (' . $settings['currency'] . ')', 'travel_fee', $settings['travel_fee'], 'number', array('min' => '0', 'step' => '0.01'));
		$this->input('Booking window (days)', 'advance_days', $settings['advance_days'], 'number', array('min' => '1', 'max' => '365', 'step' => '1'));
		$this->input('Appointment times (24-hour, comma separated)', 'booking_slots', implode(', ', $settings['booking_slots']));
		$this->select('Online payment provider', 'payment_provider', $settings['payment_provider'], array('none' => 'Disabled', 'paystack' => 'Paystack', 'stripe' => 'Stripe', 'both' => 'Paystack for GHS/GHC + Stripe for other currencies'));
		$paystack_ready = defined('SABAI_PAYSTACK_SECRET_KEY') && SABAI_PAYSTACK_SECRET_KEY;
		$paystack_webhook_ready = defined('SABAI_PAYSTACK_WEBHOOK_SECRET') && SABAI_PAYSTACK_WEBHOOK_SECRET;
		$stripe_ready = defined('SABAI_STRIPE_SECRET_KEY') && SABAI_STRIPE_SECRET_KEY;
		$stripe_webhook_ready = defined('SABAI_STRIPE_WEBHOOK_SECRET') && SABAI_STRIPE_WEBHOOK_SECRET;
		$twilio_ready = defined('SABAI_TWILIO_ACCOUNT_SID') && SABAI_TWILIO_ACCOUNT_SID && defined('SABAI_TWILIO_AUTH_TOKEN') && SABAI_TWILIO_AUTH_TOKEN && defined('SABAI_TWILIO_FROM') && SABAI_TWILIO_FROM;
		?><p class="description">Paystack checkout offers card and bank transfer channels for GHS/GHC where enabled on your Paystack account. Stripe Checkout uses the payment methods enabled for your Stripe account, including Visa and Mastercard cards where supported. The combined option routes GHS/GHC to Paystack and other currencies to Stripe. Configure API credentials in wp-config.php; never paste secret keys into a public page.</p>
		<ul class="sabai-integration-status"><li>Paystack: <?php echo $paystack_ready ? 'API key configured' : 'API key missing'; ?>; <?php echo $paystack_webhook_ready ? 'webhook signing secret configured' : 'webhook signing secret missing'; ?></li><li>Stripe: <?php echo $stripe_ready ? 'secret key configured' : 'secret key missing'; ?>; <?php echo $stripe_webhook_ready ? 'webhook configured' : 'webhook secret missing'; ?></li><li>SMS (Twilio): <?php echo $twilio_ready ? 'credentials configured' : 'credentials missing'; ?></li></ul>
		<p class="description">Webhook endpoints — Paystack: <code><?php echo esc_html(rest_url('sabai-studio/v1/paystack-webhook')); ?></code> · Stripe: <code><?php echo esc_html(rest_url('sabai-studio/v1/stripe-webhook')); ?></code></p><?php
		$this->image_upload_field('Site logo', 'logo', $settings['logo_id']);
		$this->image_upload_field('Homepage hero picture', 'hero_image', $settings['hero_image_id']);
		$this->video_upload_field('Homepage hero video', 'hero_video', $settings['hero_video_id']);
		?></div><p><button type="submit" class="button button-primary">Save website settings</button></p></form><?php
		$this->close_panel();
	}

	private function public_text($settings, $key) {
		return esc_html((string) ($settings[$key] ?? ''));
	}

	private function public_multiline($settings, $key) {
		return nl2br($this->public_text($settings, $key));
	}

	public function render_customer_dashboard() {
		if (!is_user_logged_in()) {
			$login_url = wp_login_url($this->customer_dashboard_url());
			return '<section class="ss-customer-dashboard"><h2>Customer dashboard</h2><p>Sign in to view appointments and invoices linked to your account email.</p><p><a class="ss-button" href="' . esc_url($login_url) . '">Customer sign in</a></p></section>';
		}
		$user = wp_get_current_user();
		$email = strtolower(sanitize_email($user->user_email));
		if (!$email || !is_email($email)) {
			return '<section class="ss-customer-dashboard"><h2>Customer dashboard</h2><p>This account does not have a valid email address. Contact the studio for help.</p></section>';
		}
		global $wpdb;
		$bookings = $wpdb->get_results($wpdb->prepare(
			'SELECT service_name,appointment_date,time_slot,status,payment_status,price,currency,discount_amount,tip_amount FROM ' . $this->table('bookings') . ' WHERE customer_email=%s ORDER BY appointment_date DESC,time_slot DESC LIMIT 100',
			$email
		), ARRAY_A);
		$invoices = $wpdb->get_results($wpdb->prepare(
			'SELECT invoice_number,amount,currency,status,payment_method,due_date,created_at FROM ' . $this->table('invoices') . ' WHERE customer_email=%s ORDER BY created_at DESC LIMIT 100',
			$email
		), ARRAY_A);
		ob_start();
		?>
		<section class="ss-customer-dashboard">
			<header class="ss-customer-heading"><p class="ss-eyebrow">Your studio account</p><h2>Customer dashboard</h2><p>Signed in as <?php echo esc_html($email); ?>.</p><a class="ss-button ss-button-secondary" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Sign out</a></header>
			<section class="ss-customer-section"><h3>Your appointments</h3>
				<?php if (!$bookings) : ?><p class="ss-empty">No appointments are linked to this account yet.</p><?php else : ?>
				<div class="ss-customer-table-wrap"><table class="ss-customer-table"><thead><tr><th>Date</th><th>Service</th><th>Booking status</th><th>Payment</th></tr></thead><tbody>
				<?php foreach ($bookings as $booking) : $total = max(0, (float) $booking['price'] - (float) $booking['discount_amount'] + (float) $booking['tip_amount']); ?>
					<tr><td><?php echo esc_html($this->display_date($booking['appointment_date'], 'D, M j, Y') . ' · ' . $booking['time_slot']); ?></td><td><?php echo esc_html($booking['service_name']); ?></td><td><?php echo esc_html(ucfirst($booking['status'])); ?></td><td><?php echo esc_html(ucfirst($booking['payment_status']) . ' · ' . $this->format_money($total, 2, $booking['currency'] ?: $this->currency_code())); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></div><?php endif; ?>
			</section>
			<section class="ss-customer-section"><h3>Your invoices</h3>
				<?php if (!$invoices) : ?><p class="ss-empty">No invoices are linked to this account yet.</p><?php else : ?>
				<div class="ss-customer-table-wrap"><table class="ss-customer-table"><thead><tr><th>Invoice</th><th>Amount</th><th>Due date</th><th>Status</th><th>Payment method</th></tr></thead><tbody>
				<?php foreach ($invoices as $invoice) : ?>
					<tr><td><?php echo esc_html($invoice['invoice_number']); ?></td><td><?php echo esc_html($this->format_money($invoice['amount'], 2, $invoice['currency'])); ?></td><td><?php echo esc_html($invoice['due_date'] ? $this->display_date($invoice['due_date']) : '—'); ?></td><td><?php echo esc_html(ucfirst($invoice['status'])); ?></td><td><?php echo esc_html($this->payment_method_label($invoice['payment_method'])); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></div><?php endif; ?>
			</section>
		</section>
		<?php
		return ob_get_clean();
	}

	public function render_public_page() {
		$settings = $this->settings();
		if ($settings['payment_provider'] !== 'none' && $settings['booking_notice'] === 'No payment is taken online. Your appointment is confirmed by our team.') {
			$settings['booking_notice'] = 'Secure online payment is available after you submit your request. Your appointment is confirmed by our team.';
		}
		$services = $this->public_services();
		$therapists = $this->public_therapists();
		$logo = !empty($settings['logo_id']) ? wp_get_attachment_image_url((int) $settings['logo_id'], 'full') : '';
		if (!$logo) {
			$logo = SABAI_STUDIO_URL . 'assets/sabai-sabai-logo.jpg';
		}
		$hero_image = !empty($settings['hero_image_id']) ? wp_get_attachment_image_url((int) $settings['hero_image_id'], 'large') : '';
		$hero_video = !empty($settings['hero_video_id']) ? wp_get_attachment_url((int) $settings['hero_video_id']) : '';
		$hero_video_type = !empty($settings['hero_video_id']) ? (get_post_mime_type((int) $settings['hero_video_id']) ?: 'video/mp4') : 'video/mp4';
		$login_url = wp_login_url(admin_url('admin.php?page=sabai-studio'));
		$customer_login_url = wp_login_url($this->customer_dashboard_url());
		$payment_state = sanitize_key($_GET['sabai_payment'] ?? '');
		ob_start();
		?>
		<div class="ss-page">
			<header class="ss-header">
				<a class="ss-brand" href="#top"><img src="<?php echo esc_url($logo); ?>" alt=""><span><strong><?php echo $this->public_text($settings, 'brand_title'); ?></strong><small><?php echo $this->public_text($settings, 'subtitle'); ?></small></span></a>
				<nav aria-label="Main navigation"><a href="#services">Services</a><a href="#therapists">Therapists</a><a href="#booking">Book</a><a class="ss-signin" href="<?php echo esc_url(is_user_logged_in() ? $this->customer_dashboard_url() : $customer_login_url); ?>"><?php echo is_user_logged_in() ? 'My dashboard' : 'Customer sign in'; ?></a><a class="ss-signin" href="<?php echo esc_url($login_url); ?>">Staff sign in</a></nav>
			</header>
			<main id="top">
				<?php if ($payment_state === 'success') : ?><p class="ss-payment-feedback is-success" role="status">Payment received. Your booking request is with the studio for confirmation.</p><?php elseif ($payment_state === 'cancel') : ?><p class="ss-payment-feedback" role="status">Checkout was canceled. Your booking request is saved; contact the studio to arrange payment.</p><?php elseif ($payment_state === 'failed') : ?><p class="ss-payment-feedback is-error" role="status">We could not confirm the payment. Contact the studio with your booking reference.</p><?php endif; ?>
				<section class="ss-hero"><div class="ss-hero-copy"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'hero_eyebrow'); ?></p><h1><?php echo $this->public_multiline($settings, 'hero_title'); ?></h1><p class="ss-lede"><?php echo $this->public_text($settings, 'hero_lede'); ?></p><p class="ss-hero-note"><?php echo $this->public_text($settings, 'hero_note'); ?></p><a class="ss-button" href="#booking">Find your session <span aria-hidden="true">↗</span></a></div><?php if ($hero_video) : ?><div class="ss-hero-image"><video controls playsinline preload="metadata" <?php if ($hero_image) : ?>poster="<?php echo esc_url($hero_image); ?>"<?php endif; ?>><source src="<?php echo esc_url($hero_video); ?>" type="<?php echo esc_attr($hero_video_type); ?>"></video></div><?php elseif ($hero_image) : ?><div class="ss-hero-image"><img src="<?php echo esc_url($hero_image); ?>" alt="" fetchpriority="high"></div><?php else : ?><div class="ss-hero-mark" aria-hidden="true"><span>SS</span><i></i><i></i><i></i></div><?php endif; ?></section>
				<section class="ss-intro"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'intro_heading'); ?></p><p><?php echo $this->public_text($settings, 'intro_copy'); ?></p></section>
				<section id="services" class="ss-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'services_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'services_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'services_description'); ?></p></div><div class="ss-card-grid ss-service-grid">
					<?php foreach ($services as $service) : ?><article class="ss-card ss-service-card"><?php if ($service['video_url']) : ?><video class="ss-service-photo" controls playsinline preload="metadata" <?php if ($service['image_url']) : ?>poster="<?php echo esc_url($service['image_url']); ?>"<?php endif; ?>><source src="<?php echo esc_url($service['video_url']); ?>" type="<?php echo esc_attr($service['video_type']); ?>"></video><?php elseif ($service['image_url']) : ?><img class="ss-service-photo" src="<?php echo esc_url($service['image_url']); ?>" alt="<?php echo esc_attr($service['name']); ?>" loading="lazy"><?php endif; ?><p class="ss-eyebrow"><?php echo esc_html((int) $service['duration_minutes'] . ' MIN SESSION'); ?></p><h3><?php echo esc_html($service['name']); ?></h3><p><?php echo esc_html($service['description']); ?></p><div class="ss-card-meta"><strong><?php echo esc_html($this->format_money($service['price'])); ?></strong><span><?php echo esc_html(implode(' · ', $service['modes'])); ?></span></div></article><?php endforeach; ?>
					<?php if (!$services) : ?><p class="ss-empty">Online services will appear here soon. Please contact the studio.</p><?php endif; ?>
				</div></section>
				<section class="ss-location-grid"><article><p class="ss-eyebrow">IN-CALL</p><h2><?php echo $this->public_text($settings, 'incall_title'); ?></h2><p><?php echo $this->public_text($settings, 'incall_description'); ?></p></article><article><p class="ss-eyebrow">OUT-CALL</p><h2><?php echo $this->public_text($settings, 'outcall_title'); ?></h2><p><?php echo $this->public_text($settings, 'outcall_description'); ?></p><small>Out-Call sessions include <?php echo esc_html($this->format_money($settings['travel_fee'])); ?> travel fee.</small></article></section>
				<section id="therapists" class="ss-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'therapists_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'therapists_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'therapists_description'); ?></p></div><div class="ss-card-grid ss-therapist-grid">
					<?php foreach ($therapists as $therapist) : ?><article class="ss-card ss-therapist-card"><?php if ($therapist['video_url']) : ?><video class="ss-therapist-photo" controls playsinline preload="metadata" <?php if ($therapist['image_url']) : ?>poster="<?php echo esc_url($therapist['image_url']); ?>"<?php endif; ?>><source src="<?php echo esc_url($therapist['video_url']); ?>" type="<?php echo esc_attr($therapist['video_type']); ?>"></video><?php elseif ($therapist['image_url']) : ?><img class="ss-therapist-photo" src="<?php echo esc_url($therapist['image_url']); ?>" alt="<?php echo esc_attr($therapist['display_name']); ?>" loading="lazy"><?php else : ?><span class="ss-avatar" aria-hidden="true"><?php echo esc_html(strtoupper(substr($therapist['display_name'], 0, 1))); ?></span><?php endif; ?><h3><?php echo esc_html($therapist['display_name']); ?></h3><p><?php echo esc_html(implode(' · ', $therapist['specialties']) ?: 'Massage therapist'); ?></p><?php if ($therapist['bio']) : ?><p><?php echo esc_html($therapist['bio']); ?></p><?php endif; ?></article><?php endforeach; ?>
					<?php if (!$therapists) : ?><p class="ss-empty">Online therapist profiles will appear here soon. Please contact the studio to book.</p><?php endif; ?>
				</div></section>
				<section id="booking" class="ss-booking-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'booking_eyebrow'); ?></p><h2><?php echo $this->public_multiline($settings, 'booking_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'booking_description'); ?></p></div>
					<form class="ss-form" data-ss-form="booking" novalidate>
						<div class="ss-fields">
							<label>Service<select name="service_id" data-ss-service required><option value="">Choose a service</option><?php foreach ($services as $service) : ?><option value="<?php echo esc_attr($service['id']); ?>" data-modes="<?php echo esc_attr(wp_json_encode($service['modes'])); ?>"><?php echo esc_html($service['name'] . ' · ' . $service['duration_minutes'] . ' min · ' . $this->format_money($service['price'])); ?></option><?php endforeach; ?></select></label>
							<label>Location<select name="service_mode" data-ss-mode required><option value="In-Call">In-Call · Studio</option><option value="Out-Call">Out-Call · Your location</option></select></label>
							<label>Therapist<select name="therapist_id" data-ss-therapist required><option value="">Choose a therapist</option><?php foreach ($therapists as $therapist) : ?><option value="<?php echo esc_attr($therapist['id']); ?>"><?php echo esc_html($therapist['display_name'] . ' · ' . (implode(', ', $therapist['specialties']) ?: 'Massage therapist')); ?></option><?php endforeach; ?></select></label>
							<label>Date<input name="appointment_date" type="date" data-ss-date required></label>
							<label>Time<select name="time_slot" data-ss-time required><option value="">Choose a date and therapist first</option></select></label>
							<label>Your name<input name="customer_name" autocomplete="name" maxlength="120" required></label>
							<label>Email<input name="customer_email" type="email" autocomplete="email" maxlength="254" required></label>
							<label>Phone<input name="customer_phone" type="tel" autocomplete="tel" maxlength="40" required></label>
							<label class="ss-outcall-field" data-ss-address-wrap>Home or hotel address<input name="customer_address" autocomplete="street-address" maxlength="240"></label>
							<label class="ss-field-wide">Anything we should know?<textarea name="notes" maxlength="500" rows="3"></textarea></label>
							<label>Optional tip (<?php echo esc_html($settings['currency']); ?>)<input name="tip_amount" type="number" min="0" step="0.01" value="0"></label>
							<label>Promotion code (optional)<input name="promo_code" maxlength="40" autocomplete="off"></label>
						</div>
						<p class="ss-notice"><?php echo $this->public_text($settings, 'booking_notice'); ?></p>
						<p class="ss-feedback" data-ss-feedback aria-live="polite"></p>
						<button class="ss-button" type="submit">Request this session</button>
					</form>
				</section>
				<section class="ss-client-forms"><article class="ss-client-form-card"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'consultation_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'consultation_title'); ?></h2><p><?php echo $this->public_text($settings, 'consultation_description'); ?></p>
					<form class="ss-form" data-ss-form="consultation"><label>Private booking reference<input name="client_reference" required></label><label>Your goals<textarea name="goals" maxlength="1200"></textarea></label><label>Areas to focus on or avoid<textarea name="focus_areas" maxlength="1200"></textarea></label><label>Pressure preference<select name="pressure_preference"><option>Light</option><option selected>Medium</option><option>Firm</option><option>Discuss first</option></select></label><label>Allergies or sensitivities<textarea name="allergies" maxlength="1200"></textarea></label><label>Health information relevant to massage<textarea name="health_notes" maxlength="1200"></textarea></label><label class="ss-consent"><input name="consent" type="checkbox" value="1" required> I consent to my therapist reviewing this information for my session.</label><p class="ss-feedback" data-ss-feedback aria-live="polite"></p><button class="ss-button ss-button-secondary" type="submit">Save private consultation</button></form>
					</article><article class="ss-client-form-card"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'rating_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'rating_title'); ?></h2><p><?php echo $this->public_text($settings, 'rating_description'); ?></p>
					<form class="ss-form" data-ss-form="rating"><label>Private booking reference<input name="client_reference" required></label><label>Rating<select name="rating" required><option value="5">5 stars</option><option value="4">4 stars</option><option value="3">3 stars</option><option value="2">2 stars</option><option value="1">1 star</option></select></label><label>Comment<textarea name="comment" maxlength="1000"></textarea></label><p class="ss-feedback" data-ss-feedback aria-live="polite"></p><button class="ss-button ss-button-secondary" type="submit">Share your rating</button></form>
					</article></section>
			</main>
			<footer class="ss-footer"><strong><?php echo $this->public_text($settings, 'brand_title'); ?></strong><span><?php echo $this->public_text($settings, 'footer_tagline'); ?></span><span><?php echo esc_html(implode(' · ', array_filter(array($settings['contact_phone'], $settings['contact_email'], $settings['contact_address'])))); ?></span></footer>
		</div>
		<?php
		return ob_get_clean();
	}
}

Sabai_Studio::boot();
