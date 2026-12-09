<?php
if (!defined('ABSPATH')) {
	exit;
}

final class Sabai_Studio {
	private static $instance;
	private $version = '1.1.0';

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
		update_option('sabai_studio_version', $plugin->version);
	}

	private function __construct() {
		add_action('init', array($this, 'maybe_upgrade'));
		add_action('rest_api_init', array($this, 'register_routes'));
		add_shortcode('sabai_studio', array($this, 'render_public_page'));
		add_action('wp_enqueue_scripts', array($this, 'enqueue_public_assets'));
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
			update_option('sabai_studio_version', $this->version);
		}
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
		$bar_products_table = $this->table('bar_products');
		$bar_sales_table = $this->table('bar_sales');
		$tables = array(
			"CREATE TABLE {$services_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id varchar(128) DEFAULT NULL,
				name varchar(120) NOT NULL,
				description text NOT NULL,
				duration_minutes int(10) unsigned NOT NULL DEFAULT 60,
				price decimal(10,2) NOT NULL DEFAULT 0.00,
				modes text NOT NULL,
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
				hours decimal(8,2) NOT NULL,
				hourly_rate decimal(10,2) NOT NULL,
				gross_pay decimal(12,2) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'draft',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_id (source_id),
				KEY period_start (period_start),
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
				$plugin_caps = array('manage_sabai_bookings', 'manage_sabai_inventory', 'manage_sabai_bar', 'manage_sabai_payroll', 'manage_sabai_services', 'manage_sabai_clients', 'manage_sabai_consultations', 'manage_sabai_ratings', 'manage_sabai_reports', 'manage_sabai_staff', 'manage_sabai_site', 'manage_sabai_therapists');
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
			'booking_notice' => 'No payment is taken online. Your appointment is confirmed by our team.',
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
			'travel_fee' => 25,
			'advance_days' => 90,
			'booking_slots' => array('09:00', '11:00', '13:00', '15:00', '17:00'),
			'logo_id' => 0,
		);
	}

	private function settings() {
		$saved = get_option('sabai_studio_settings', array());
		return wp_parse_args(is_array($saved) ? $saved : array(), $this->defaults());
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
	}

	private function public_services() {
		global $wpdb;
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('services') . ' WHERE active=1 ORDER BY name', ARRAY_A);
		foreach ($rows as &$row) {
			$row['modes'] = json_decode($row['modes'], true) ?: array('In-Call', 'Out-Call');
			$row['id'] = (int) $row['id'];
			$row['duration_minutes'] = (int) $row['duration_minutes'];
			$row['price'] = (float) $row['price'];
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
			unset($row['user_id'], $row['user_email'], $row['source_id']);
		}
		return array_values(array_filter($rows, function ($row) { return empty($row['unavailable']); }));
	}

	public function rest_public_data() {
		$settings = $this->settings();
		$settings['logo_url'] = !empty($settings['logo_id']) ? wp_get_attachment_image_url((int) $settings['logo_id'], 'full') : '';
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
		if (!$this->upsert_client(strtolower($email), $name, $phone)) {
			$wpdb->query('ROLLBACK');
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
			return $this->error_response('booking_failed', 'We could not save the booking. Please try again.', 500);
		}
		$wpdb->query('COMMIT');
		$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
		return rest_ensure_response(array(
			'ok' => true,
			'message' => 'Your request is in. Save your private booking reference to submit your consultation and rating.',
			'reference' => $reference,
		));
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
		$has_shortcode = is_singular() && $post instanceof WP_Post && has_shortcode($post->post_content, 'sabai_studio');
		if (!$has_shortcode && !is_front_page()) {
			return;
		}
		wp_enqueue_style('sabai-studio-public', SABAI_STUDIO_URL . 'assets/public.css', array(), $this->version);
		wp_enqueue_script('sabai-studio-public', SABAI_STUDIO_URL . 'assets/public.js', array(), $this->version, true);
		wp_localize_script('sabai-studio-public', 'SabaiStudioConfig', array(
			'apiUrl' => esc_url_raw(rest_url('sabai-studio/v1')),
		));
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
			'bookings' => array('Bookings', 'manage_sabai_bookings'),
			'team' => array('Team & roles', 'manage_sabai_staff'),
			'payroll' => array('Payroll', 'manage_sabai_payroll'),
			'inventory' => array('Inventory', 'manage_sabai_inventory'),
			'services' => array('Services', 'manage_sabai_services'),
			'therapists' => array('Therapists', 'manage_sabai_therapists'),
			'clients' => array('CRM', 'manage_sabai_clients'),
			'consultations' => array('Consultations', 'manage_sabai_consultations'),
			'ratings' => array('Ratings', 'manage_sabai_ratings'),
			'sales' => array('Sales', 'manage_sabai_reports'),
			'bar' => array('Refreshments', 'manage_sabai_bar'),
			'website' => array('Website', 'manage_sabai_site'),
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
			'failed' => 'The change could not be saved. Check the values and try again.',
			'notfound' => 'That record could not be found. Refresh the dashboard.',
		);
		?>
		<div class="wrap sabai-admin-wrap">
			<h1>Sabai Studio</h1>
			<p class="description">Studio operations, bookings and website content. <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Sign out</a></p>
			<?php if (isset($messages[$notice])) : ?><div class="notice <?php echo $notice === 'failed' || $notice === 'notfound' ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html($messages[$notice]); ?></p></div><?php endif; ?>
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

	private function redirect_admin($view, $notice) {
		$views = array('overview', 'bookings', 'team', 'payroll', 'inventory', 'services', 'therapists', 'clients', 'consultations', 'ratings', 'sales', 'bar', 'website');
		if (!in_array($view, $views, true)) {
			$view = 'overview';
		}
		wp_safe_redirect(add_query_arg(array('page' => 'sabai-studio', 'view' => $view, 'notice' => $notice), admin_url('admin.php')));
		exit;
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
			'service_save' => 'manage_sabai_services',
			'therapist_save' => 'manage_sabai_site',
			'client_save' => 'manage_sabai_clients',
			'bar_save' => 'manage_sabai_bar',
			'bar_sale' => 'manage_sabai_bar',
			'bar_restock' => 'manage_sabai_bar',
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

			case 'payroll_add':
				$email = sanitize_email($this->post_value('employee_email'));
				$date = sanitize_text_field($this->post_value('period_start'));
				$hours = $this->numeric_value($this->post_value('hours'), 0.01, 400);
				$employee = get_user_by('email', $email);
				if ($employee && $hours !== false && $this->valid_date($date) && $date <= wp_date('Y-m-d') && array_intersect((array) $employee->roles, array('sabai_manager', 'sabai_therapist', 'sabai_receptionist'))) {
					$rate = (float) get_user_meta($employee->ID, 'sabai_pay_rate', true);
					if ($rate > 0) {
						$notice = $wpdb->insert($this->table('payroll'), array('employee_email' => $email, 'period_start' => $date, 'hours' => $hours, 'hourly_rate' => $rate, 'gross_pay' => round($hours * $rate, 2), 'status' => 'draft', 'created_at' => current_time('mysql', true))) ? 'created' : 'failed';
					}
				}
				break;

			case 'payroll_status':
				$id = absint($this->post_value('id'));
				$status = sanitize_key($this->post_value('status'));
				if ($id && in_array($status, array('draft', 'paid'), true)) {
					$notice = $wpdb->update($this->table('payroll'), array('status' => $status), array('id' => $id)) !== false ? 'updated' : 'failed';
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
					$values = array('name' => $name, 'description' => $description, 'duration_minutes' => $duration, 'price' => $price, 'modes' => wp_json_encode($mode === 'Both' ? array('In-Call', 'Out-Call') : array($mode)), 'active' => $active);
					if ($id) {
						$notice = $wpdb->update($this->table('services'), $values, array('id' => $id)) !== false ? 'updated' : 'failed';
					} else {
						$notice = $wpdb->insert($this->table('services'), $values) ? 'created' : 'failed';
					}
				}
				break;

			case 'therapist_save':
				$email = sanitize_email($this->post_value('email'));
				$bio = sanitize_textarea_field($this->post_value('bio'));
				$specialties = array_slice(array_filter(array_map('trim', explode(',', sanitize_text_field($this->post_value('specialties'))))), 0, 8);
				$user = get_user_by('email', $email);
				if ($user && in_array('sabai_therapist', (array) $user->roles, true) && strlen($bio) <= 600) {
					$existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('therapists') . ' WHERE user_id=%d', $user->ID));
					$values = array('user_id' => $user->ID, 'user_email' => $user->user_email, 'display_name' => $user->display_name, 'bio' => $bio, 'specialties' => wp_json_encode($specialties), 'active' => 1, 'updated_at' => current_time('mysql', true));
					if ($existing) {
						$notice = $wpdb->update($this->table('therapists'), $values, array('id' => (int) $existing)) !== false ? 'updated' : 'failed';
					} else {
						$notice = $wpdb->insert($this->table('therapists'), $values) ? 'created' : 'failed';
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
			$settings['travel_fee'] = round($travel_fee, 2);
		$settings['advance_days'] = $advance_days;
		$settings['booking_slots'] = $slots;
		if (!empty($_FILES['logo']['name'])) {
			if ((int) $_FILES['logo']['size'] > 5 * MB_IN_BYTES) {
				return 'failed';
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment_id = media_handle_upload('logo', 0);
			if (is_wp_error($attachment_id)) {
				return 'failed';
			}
			$settings['logo_id'] = (int) $attachment_id;
		}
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
			?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Appointment</th><th>Client</th><th>Service</th><th>Contact / notes</th><th>Status</th></tr></thead><tbody><?php
			foreach ($rows as $row) :
			?><tr><td><?php echo esc_html($this->display_date($row['appointment_date'], 'D, M j, Y') . ' · ' . $row['time_slot']); ?><br><?php echo esc_html($row['therapist_name'] ?: ($row['therapist_id'] ? $this->therapist_name($row['therapist_id']) : 'Therapist to be assigned')); ?></td><td><strong><?php echo esc_html($row['customer_name']); ?></strong><br><?php echo esc_html($row['customer_email']); ?></td><td><?php echo esc_html($row['service_name']); ?><br><?php echo esc_html($row['service_mode'] . ' · ' . (int) $row['duration_minutes'] . ' min · $' . number_format((float) $row['price'], 2)); ?></td><td><?php echo esc_html($row['customer_phone']); ?><?php if ($row['customer_address']) : ?><br><?php echo esc_html($row['customer_address']); ?><?php endif; ?><br><?php echo esc_html($row['notes'] ?: 'No client note'); ?></td><td><?php $this->start_form('bookings', 'booking_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $states = $this->is_therapist_user() ? array('confirmed' => 'Confirmed', 'completed' => 'Completed') : array('pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'); $this->select('Status', 'status', $row['status'], $states); $this->end_form('Update', 'button button-small'); ?></td></tr><?php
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
				?><div class="sabai-form-card"><?php $this->start_form('team', 'staff_save'); ?><input type="hidden" name="user_id" value="<?php echo esc_attr($user->ID); ?>"><?php $this->input('Name', 'full_name', $user->display_name); ?><small><?php echo esc_html($user->user_email); ?></small><?php $this->select('Role', 'role', $role, $roles); $this->input('Rate ($/hr)', 'pay_rate', get_user_meta($user->ID, 'sabai_pay_rate', true), 'number', array('step' => '0.01', 'min' => '0')); $this->end_form('Save role and pay'); ?></div><?php
			endforeach;
			?></div><?php
		}
		$this->close_panel();
	}

	private function render_payroll() {
		global $wpdb;
		$this->panel('Payroll', 'Create draft payroll records from each team member’s saved hourly rate.');
		$this->start_form('payroll', 'payroll_add');
		$employees = array();
		foreach ($this->staff_users() as $user) {
			if (array_intersect((array) $user->roles, array('sabai_manager', 'sabai_therapist', 'sabai_receptionist'))) {
				$employees[$user->user_email] = $user->display_name . ' · ' . $user->user_email;
			}
		}
		$this->select('Team member', 'employee_email', '', $employees ?: array('' => 'No eligible staff accounts'));
		$this->input('Period start', 'period_start', wp_date('Y-m-01'), 'date');
		$this->input('Hours', 'hours', '', 'number', array('min' => '0.01', 'max' => '400', 'step' => '0.01'));
		$this->end_form('Create draft payroll');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('payroll') . ' ORDER BY period_start DESC LIMIT 300', ARRAY_A);
		?><div class="sabai-table-wrap"><table class="widefat striped"><thead><tr><th>Employee</th><th>Period</th><th>Hours and rate</th><th>Gross pay</th><th>Status</th></tr></thead><tbody><?php
		foreach ($rows as $row) :
			?><tr><td><?php echo esc_html($row['employee_email']); ?></td><td><?php echo esc_html($this->display_date($row['period_start'])); ?></td><td><?php echo esc_html(number_format((float) $row['hours'], 2) . ' hrs · $' . number_format((float) $row['hourly_rate'], 2) . '/hr'); ?></td><td>$<?php echo esc_html(number_format((float) $row['gross_pay'], 2)); ?></td><td><?php $this->start_form('payroll', 'payroll_status'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->select('Status', 'status', $row['status'], array('draft' => 'Draft', 'paid' => 'Paid')); $this->end_form('Update', 'button button-small'); ?></td></tr><?php
		endforeach;
		?></tbody></table></div><?php
		$this->close_panel();
	}

	private function render_inventory() {
		global $wpdb;
		$this->panel('Inventory', 'Track studio supplies and record quantity changes.');
		$this->start_form('inventory', 'inventory_save');
		$this->input('Item', 'name'); $this->input('Category', 'category', 'General'); $this->input('Quantity', 'quantity', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Unit', 'unit', 'units'); $this->input('Reorder at', 'reorder_level', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Unit cost', 'unit_cost', '0', 'number', array('min' => '0', 'step' => '0.01')); $this->end_form('Add inventory item');
		$rows = $wpdb->get_results('SELECT * FROM ' . $this->table('inventory') . ' ORDER BY name', ARRAY_A);
		?><div class="sabai-admin-card-grid"><?php
		foreach ($rows as $row) :
			?><div class="sabai-form-card"><h3><?php echo esc_html($row['name']); ?></h3><?php $this->start_form('inventory', 'inventory_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Name', 'name', $row['name']); $this->input('Category', 'category', $row['category']); $this->input('Quantity', 'quantity', $row['quantity'], 'number', array('step' => '0.001')); $this->input('Unit', 'unit', $row['unit']); $this->input('Reorder at', 'reorder_level', $row['reorder_level'], 'number', array('step' => '0.001')); $this->input('Unit cost', 'unit_cost', $row['unit_cost'], 'number', array('step' => '0.01')); $this->end_form('Save item'); $this->start_form('inventory', 'inventory_adjust'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Stock adjustment (+/-)', 'quantity_change', '', 'number', array('step' => '0.001')); $this->end_form('Adjust stock', 'button button-secondary'); ?></div><?php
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
		$this->select('Duration', 'duration_minutes', $row['duration_minutes'] ?? 60, array(30 => '30 minutes', 60 => '60 minutes', 90 => '90 minutes', 120 => '120 minutes'));
		$this->input('Price ($)', 'price', $row['price'] ?? '', 'number', array('min' => '0.01', 'step' => '0.01'));
		$this->select('Location', 'mode', $mode ?: 'Both', array('Both' => 'In-Call and Out-Call', 'In-Call' => 'In-Call only', 'Out-Call' => 'Out-Call only'));
		?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" <?php checked(!isset($row['active']) || (int) $row['active'] === 1); ?>> Available for online booking</label><?php
		$this->end_form(empty($row['id']) ? 'Add service' : 'Save service');
		?></div><?php
	}

	private function render_therapists() {
		global $wpdb;
		$this->panel('Therapist profiles', 'Publish a short profile so clients can choose a practitioner when booking.');
		$profiles = $wpdb->get_results('SELECT * FROM ' . $this->table('therapists') . ' ORDER BY display_name', ARRAY_A);
		foreach ($profiles as $profile) {
			?><div class="sabai-record"><strong><?php echo esc_html($profile['display_name']); ?></strong><span><?php echo esc_html($profile['user_email']); ?></span><p><?php echo esc_html($profile['bio']); ?></p><small><?php echo esc_html(implode(' · ', json_decode($profile['specialties'], true) ?: array())); ?></small></div><?php
		}
		$therapists = array();
		foreach ($this->staff_users() as $user) {
			if (in_array('sabai_therapist', (array) $user->roles, true)) {
				$therapists[$user->user_email] = $user->display_name . ' · ' . $user->user_email;
			}
		}
		if (!current_user_can('manage_sabai_site')) {
			?><p>Only studio owners and admins can publish or edit therapist profiles.</p><?php
		} elseif (!$therapists) {
			?><p>Create or assign a WordPress user the Therapist role before publishing a profile.</p><?php
		} else {
			$this->start_form('therapists', 'therapist_save');
			$this->select('Therapist account', 'email', '', $therapists);
			$this->textarea('Public bio', 'bio', '', array('maxlength' => '600'));
			$this->input('Specialties (comma separated)', 'specialties', 'Swedish, deep tissue');
			$this->end_form('Publish profile');
		}
		$this->close_panel();
	}

	private function render_clients() {
		global $wpdb;
		$this->panel('Client relationships', 'Booking contacts and visit history. Health consultation answers are managed separately.');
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
		?><div class="sabai-stat-grid"><div class="sabai-stat"><span>Total sales</span><strong>$<?php echo esc_html(number_format($massage + $bar, 2)); ?></strong></div><div class="sabai-stat"><span>Massage revenue</span><strong>$<?php echo esc_html(number_format($massage, 2)); ?></strong><small><?php echo esc_html($sessions . ' completed sessions'); ?></small></div><div class="sabai-stat"><span>Bar revenue</span><strong>$<?php echo esc_html(number_format($bar, 2)); ?></strong><small><?php echo esc_html($transactions . ' sales'); ?></small></div></div><?php
		$this->close_panel();
	}

	private function render_bar() {
		global $wpdb;
		$this->panel('Refreshment bar', 'Record sales, update product details and restock. Sales reduce available quantity.');
		$this->start_form('bar', 'bar_save');
		$this->input('Drink', 'name'); $this->input('Category', 'category', 'Refreshments'); $this->input('Price ($)', 'price', '', 'number', array('min' => '0.01', 'step' => '0.01')); $this->input('Starting stock', 'quantity', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->input('Reorder at', 'reorder_level', '0', 'number', array('min' => '0', 'step' => '0.001')); $this->end_form('Add drink');
		$products = $wpdb->get_results('SELECT * FROM ' . $this->table('bar_products') . ' ORDER BY name', ARRAY_A);
		foreach ($products as $row) :
			?><div class="sabai-form-card"><h3><?php echo esc_html($row['name']); ?> <small><?php echo esc_html(number_format((float) $row['quantity'], 2) . ' in stock'); ?></small></h3><?php
			$this->start_form('bar', 'bar_save'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php
			$this->input('Drink', 'name', $row['name']); $this->input('Category', 'category', $row['category']); $this->input('Price', 'price', $row['price'], 'number', array('step' => '0.01')); $this->input('Stock', 'quantity', $row['quantity'], 'number', array('step' => '0.001')); $this->input('Reorder at', 'reorder_level', $row['reorder_level'], 'number', array('step' => '0.001')); ?><label class="sabai-checkbox"><input type="checkbox" name="active" value="1" <?php checked((int) $row['active'] === 1); ?>> Available for sale</label><?php $this->end_form('Save drink');
			$this->start_form('bar', 'bar_sale'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Sale quantity', 'quantity', '1', 'number', array('min' => '0.01', 'step' => '0.01')); $this->input('Client email (optional)', 'customer_email', '', 'email'); $this->end_form('Record sale', 'button button-secondary');
			$this->start_form('bar', 'bar_restock'); ?><input type="hidden" name="id" value="<?php echo esc_attr($row['id']); ?>"><?php $this->input('Add stock quantity', 'quantity', '', 'number', array('min' => '0.01', 'step' => '0.01')); $this->end_form('Restock', 'button button-secondary'); ?>
			</div>
		<?php endforeach;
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
		?></div><div class="sabai-form-card"><h3>Online booking</h3><?php
		$this->input('Out-Call travel fee ($)', 'travel_fee', $settings['travel_fee'], 'number', array('min' => '0', 'step' => '0.01'));
		$this->input('Booking window (days)', 'advance_days', $settings['advance_days'], 'number', array('min' => '1', 'max' => '365', 'step' => '1'));
		$this->input('Appointment times (24-hour, comma separated)', 'booking_slots', implode(', ', $settings['booking_slots']));
		$logo_url = !empty($settings['logo_id']) ? wp_get_attachment_image_url((int) $settings['logo_id'], 'thumbnail') : '';
		if ($logo_url) : ?><p><img class="sabai-logo-preview" src="<?php echo esc_url($logo_url); ?>" alt="Current site logo"></p><?php endif;
		?><label class="sabai-field"><span>Site logo (image under 5 MB)</span><input type="file" name="logo" accept="image/*"></label></div><p><button type="submit" class="button button-primary">Save website settings</button></p></form><?php
		$this->close_panel();
	}

	private function public_text($settings, $key) {
		return esc_html((string) ($settings[$key] ?? ''));
	}

	private function public_multiline($settings, $key) {
		return nl2br($this->public_text($settings, $key));
	}

	public function render_public_page() {
		$settings = $this->settings();
		$services = $this->public_services();
		$therapists = $this->public_therapists();
		$logo = !empty($settings['logo_id']) ? wp_get_attachment_image_url((int) $settings['logo_id'], 'full') : '';
		if (!$logo) {
			$logo = SABAI_STUDIO_URL . 'assets/sabai-sabai-logo.jpg';
		}
		$login_url = wp_login_url(admin_url('admin.php?page=sabai-studio'));
		ob_start();
		?>
		<div class="ss-page">
			<header class="ss-header">
				<a class="ss-brand" href="#top"><img src="<?php echo esc_url($logo); ?>" alt=""><span><strong><?php echo $this->public_text($settings, 'brand_title'); ?></strong><small><?php echo $this->public_text($settings, 'subtitle'); ?></small></span></a>
				<nav aria-label="Main navigation"><a href="#services">Services</a><a href="#therapists">Therapists</a><a href="#booking">Book</a><a class="ss-signin" href="<?php echo esc_url($login_url); ?>">Studio sign in</a></nav>
			</header>
			<main id="top">
				<section class="ss-hero"><div class="ss-hero-copy"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'hero_eyebrow'); ?></p><h1><?php echo $this->public_multiline($settings, 'hero_title'); ?></h1><p class="ss-lede"><?php echo $this->public_text($settings, 'hero_lede'); ?></p><p class="ss-hero-note"><?php echo $this->public_text($settings, 'hero_note'); ?></p><a class="ss-button" href="#booking">Find your session <span aria-hidden="true">↗</span></a></div><div class="ss-hero-mark" aria-hidden="true"><span>SS</span><i></i><i></i><i></i></div></section>
				<section class="ss-intro"><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'intro_heading'); ?></p><p><?php echo $this->public_text($settings, 'intro_copy'); ?></p></section>
				<section id="services" class="ss-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'services_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'services_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'services_description'); ?></p></div><div class="ss-card-grid ss-service-grid">
					<?php foreach ($services as $service) : ?><article class="ss-card"><p class="ss-eyebrow"><?php echo esc_html((int) $service['duration_minutes'] . ' MIN SESSION'); ?></p><h3><?php echo esc_html($service['name']); ?></h3><p><?php echo esc_html($service['description']); ?></p><div class="ss-card-meta"><strong>$<?php echo esc_html(number_format((float) $service['price'], 0)); ?></strong><span><?php echo esc_html(implode(' · ', $service['modes'])); ?></span></div></article><?php endforeach; ?>
					<?php if (!$services) : ?><p class="ss-empty">Online services will appear here soon. Please contact the studio.</p><?php endif; ?>
				</div></section>
				<section class="ss-location-grid"><article><p class="ss-eyebrow">IN-CALL</p><h2><?php echo $this->public_text($settings, 'incall_title'); ?></h2><p><?php echo $this->public_text($settings, 'incall_description'); ?></p></article><article><p class="ss-eyebrow">OUT-CALL</p><h2><?php echo $this->public_text($settings, 'outcall_title'); ?></h2><p><?php echo $this->public_text($settings, 'outcall_description'); ?></p><small>Out-Call sessions include a $<?php echo esc_html(number_format((float) $settings['travel_fee'], 2)); ?> travel fee.</small></article></section>
				<section id="therapists" class="ss-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'therapists_eyebrow'); ?></p><h2><?php echo $this->public_text($settings, 'therapists_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'therapists_description'); ?></p></div><div class="ss-card-grid ss-therapist-grid">
					<?php foreach ($therapists as $therapist) : ?><article class="ss-card ss-therapist-card"><span class="ss-avatar" aria-hidden="true"><?php echo esc_html(strtoupper(substr($therapist['display_name'], 0, 1))); ?></span><h3><?php echo esc_html($therapist['display_name']); ?></h3><p><?php echo esc_html(implode(' · ', $therapist['specialties']) ?: 'Massage therapist'); ?></p><?php if ($therapist['bio']) : ?><p><?php echo esc_html($therapist['bio']); ?></p><?php endif; ?></article><?php endforeach; ?>
					<?php if (!$therapists) : ?><p class="ss-empty">Online therapist profiles will appear here soon. Please contact the studio to book.</p><?php endif; ?>
				</div></section>
				<section id="booking" class="ss-booking-section"><div class="ss-section-heading"><div><p class="ss-eyebrow"><?php echo $this->public_text($settings, 'booking_eyebrow'); ?></p><h2><?php echo $this->public_multiline($settings, 'booking_title'); ?></h2></div><p><?php echo $this->public_text($settings, 'booking_description'); ?></p></div>
					<form class="ss-form" data-ss-form="booking" novalidate>
						<div class="ss-fields">
							<label>Service<select name="service_id" data-ss-service required><option value="">Choose a service</option><?php foreach ($services as $service) : ?><option value="<?php echo esc_attr($service['id']); ?>" data-modes="<?php echo esc_attr(wp_json_encode($service['modes'])); ?>"><?php echo esc_html($service['name'] . ' · ' . $service['duration_minutes'] . ' min · $' . number_format((float) $service['price'], 0)); ?></option><?php endforeach; ?></select></label>
							<label>Location<select name="service_mode" data-ss-mode required><option value="In-Call">In-Call · Studio</option><option value="Out-Call">Out-Call · Your location</option></select></label>
							<label>Therapist<select name="therapist_id" data-ss-therapist required><option value="">Choose a therapist</option><?php foreach ($therapists as $therapist) : ?><option value="<?php echo esc_attr($therapist['id']); ?>"><?php echo esc_html($therapist['display_name'] . ' · ' . (implode(', ', $therapist['specialties']) ?: 'Massage therapist')); ?></option><?php endforeach; ?></select></label>
							<label>Date<input name="appointment_date" type="date" data-ss-date required></label>
							<label>Time<select name="time_slot" data-ss-time required><option value="">Choose a date and therapist first</option></select></label>
							<label>Your name<input name="customer_name" autocomplete="name" maxlength="120" required></label>
							<label>Email<input name="customer_email" type="email" autocomplete="email" maxlength="254" required></label>
							<label>Phone<input name="customer_phone" type="tel" autocomplete="tel" maxlength="40" required></label>
							<label class="ss-outcall-field" data-ss-address-wrap>Home or hotel address<input name="customer_address" autocomplete="street-address" maxlength="240"></label>
							<label class="ss-field-wide">Anything we should know?<textarea name="notes" maxlength="500" rows="3"></textarea></label>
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
