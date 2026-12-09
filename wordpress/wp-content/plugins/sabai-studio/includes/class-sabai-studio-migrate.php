<?php
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
	exit;
}

final class Sabai_Studio_Migrate_Command {
	private $dry_run = false;
	private $next_dry_id = -1;
	private $service_ids = array();
	private $therapist_ids = array();
	private $product_ids = array();
	private $counts = array();
	private $logo_path = '';

	public function __invoke($args, $assoc_args) {
		$directory = isset($args[0]) ? realpath($args[0]) : false;
		if (!$directory || !is_dir($directory)) {
			WP_CLI::error('Pass a directory containing the exported Anvil Data Table CSV files.');
		}
		$this->preflight($directory);
		$this->dry_run = isset($assoc_args['dry-run']);
		if (!empty($assoc_args['logo'])) {
			$this->logo_path = realpath($assoc_args['logo']);
			if (!$this->logo_path || !is_file($this->logo_path) || !is_readable($this->logo_path) || filesize($this->logo_path) > 5 * 1024 * 1024 || !@getimagesize($this->logo_path)) {
				WP_CLI::error('The --logo file must be a readable image no larger than 5 MB.');
			}
		}
		$this->import_services($directory);
		$this->import_users($directory);
		$this->import_therapists($directory);
		$this->import_inventory($directory);
		$this->import_bar_products($directory);
		$this->import_clients($directory);
		$this->import_bookings($directory);
		$this->import_consultations($directory);
		$this->import_ratings($directory);
		$this->import_payroll($directory);
		$this->import_bar_sales($directory);
		$this->import_site_settings($directory);
		foreach ($this->counts as $table => $count) {
			WP_CLI::log($table . ': ' . $count . ' rows ' . ($this->dry_run ? 'would be imported' : 'imported/updated'));
		}
		if ($this->dry_run) {
			WP_CLI::success('Dry run complete. No WordPress data was changed.');
		} else {
			WP_CLI::success('Anvil data import complete. Review staff roles and website logo in WordPress.');
		}
	}

	private function table($name) {
		global $wpdb;
		return $wpdb->prefix . 'sabai_' . $name;
	}

	private function preflight($directory) {
		$required = array(
			'services' => array('name', 'description', 'duration_minutes', 'price', 'modes', 'active'),
			'users' => array('email', 'enabled', 'role', 'full_name', 'pay_rate'),
			'therapist_profiles' => array('user_email', 'display_name', 'bio', 'specialties', 'active', 'updated_at'),
			'inventory_items' => array('name', 'category', 'quantity', 'unit', 'reorder_level', 'unit_cost', 'updated_at'),
			'bar_products' => array('name', 'category', 'price', 'quantity', 'reorder_level', 'active', 'updated_at'),
			'crm_clients' => array('email', 'full_name', 'phone', 'notes', 'updated_at'),
			'bookings' => array('service_id', 'service_name', 'service_mode', 'duration_minutes', 'price', 'appointment_date', 'time_slot', 'customer_name', 'customer_email', 'customer_phone', 'customer_address', 'notes', 'status', 'created_at', 'therapist_profile_id', 'therapist_name', 'client_reference'),
			'consultations' => array('client_reference', 'goals', 'focus_areas', 'pressure_preference', 'allergies', 'health_notes', 'consent', 'created_at'),
			'client_ratings' => array('client_reference', 'customer_name', 'rating', 'comment', 'created_at'),
			'payroll_records' => array('employee_email', 'period_start', 'hours', 'hourly_rate', 'gross_pay', 'status', 'created_at'),
			'bar_sales' => array('product_id', 'product_name', 'quantity', 'unit_price', 'total', 'customer_email', 'sold_by', 'sold_at'),
			'site_settings' => array('config'),
		);
		foreach ($required as $name => $required_headers) {
			$path = trailingslashit($directory) . $name . '.csv';
			if (!is_readable($path)) {
				WP_CLI::error('Required export file is missing or unreadable: ' . $name . '.csv');
			}
			$handle = fopen($path, 'r');
			$headers = $handle ? fgetcsv($handle) : false;
			if (!$headers) {
				if ($handle) { fclose($handle); }
				WP_CLI::error($name . '.csv is empty or has no header row.');
			}
			$headers = array_map(function ($header) {
				$header = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header);
				return strtolower(trim($header, " \t\n\r\0\x0B\"'"));
			}, $headers);
			$missing = array_diff($required_headers, $headers);
			if ($missing) {
				fclose($handle);
				WP_CLI::error($name . '.csv is missing required columns: ' . implode(', ', $missing));
			}
			$line = 1;
			while (($values = fgetcsv($handle)) !== false) {
				$line++;
				if (count($values) === 1 && trim((string) $values[0]) === '') {
					continue;
				}
				if (count($values) !== count($headers)) {
					fclose($handle);
					WP_CLI::error($name . '.csv has a malformed row at line ' . $line . '; no data was imported.');
				}
			}
			fclose($handle);
		}
	}

	private function csv($directory, $name) {
		$path = trailingslashit($directory) . $name . '.csv';
		if (!is_readable($path)) {
			return array();
		}
		$handle = fopen($path, 'r');
		if (!$handle) {
			WP_CLI::warning('Could not read ' . $path);
			return array();
		}
		$headers = fgetcsv($handle);
		if (!$headers) {
			fclose($handle);
			return array();
		}
		$headers = array_map(function ($header) {
			$header = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header);
			return strtolower(trim($header, " \t\n\r\0\x0B\"'"));
		}, $headers);
		$rows = array();
		while (($values = fgetcsv($handle)) !== false) {
			if (count($values) !== count($headers)) {
				continue;
			}
			$row = array_combine($headers, $values);
			if ($row) {
				$rows[] = array_map(function ($value) { return is_string($value) ? trim($value) : $value; }, $row);
			}
		}
		fclose($handle);
		return $rows;
	}

	private function value($row, $keys, $default = '') {
		foreach ((array) $keys as $key) {
			$key = strtolower($key);
			if (array_key_exists($key, $row)) {
				return $row[$key];
			}
		}
		return $default;
	}

	private function source_id($row) {
		return sanitize_text_field((string) $this->value($row, array('_id', 'row_id', 'id', 'unique_id')));
	}

	private function decoded_list($value) {
		if (is_array($value)) {
			return $value;
		}
		$value = trim((string) $value);
		$decoded = json_decode($value, true);
		if (is_array($decoded)) {
			return $decoded;
		}
		$value = trim($value, "[]\"' ");
		return $value === '' ? array() : array_map('trim', preg_split('/\s*,\s*/', $value));
	}

	private function bool_value($value) {
		return in_array(strtolower((string) $value), array('1', 'true', 'yes', 'on'), true) ? 1 : 0;
	}

	private function date_value($value, $datetime = false) {
		$value = trim((string) $value);
		if ($value === '') {
			return null;
		}
		if (!$datetime && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
			$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
			return $date && $date->format('Y-m-d') === $value ? $value : null;
		}
		try {
			if (is_numeric($value)) {
				$seconds = (float) $value;
				if (abs($seconds) >= 100000000000) {
					$seconds /= 1000;
				}
				$date = new DateTimeImmutable('@' . (string) (int) $seconds);
			} else {
				$date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
			}
			$date = $date->setTimezone(new DateTimeZone('UTC'));
			return $date->format($datetime ? 'Y-m-d H:i:s' : 'Y-m-d');
		} catch (Exception $exception) {
			return null;
		}
	}

	private function upsert($table_name, $source_id, $natural_field, $natural_value, $values) {
		global $wpdb;
		$table = $this->table($table_name);
		$id = 0;
		if ($source_id !== '') {
			$id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE source_id=%s", $source_id));
		}
		if (!$id && $natural_field && $natural_value !== '' && $natural_value !== null) {
			$id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE `$natural_field`=%s", $natural_value));
		}
		if ($this->dry_run) {
			return $id ?: $this->next_dry_id--;
		}
		if ($source_id !== '') {
			$values['source_id'] = $source_id;
		}
		if ($id) {
			if ($wpdb->update($table, $values, array('id' => $id)) === false) {
				WP_CLI::error('Failed updating ' . $table_name . ' row ' . $id . ': ' . $wpdb->last_error);
			}
			return $id;
		}
		if (!$wpdb->insert($table, $values)) {
			WP_CLI::error('Failed importing ' . $table_name . ' row: ' . $wpdb->last_error);
		}
		return (int) $wpdb->insert_id;
	}

	private function imported($name) {
		$this->counts[$name] = isset($this->counts[$name]) ? $this->counts[$name] + 1 : 1;
	}

	private function import_services($directory) {
		foreach ($this->csv($directory, 'services') as $row) {
			$name = sanitize_text_field($this->value($row, 'name'));
			if (!$name) { continue; }
			$modes = array_values(array_intersect($this->decoded_list($this->value($row, 'modes', '["In-Call","Out-Call"]')), array('In-Call', 'Out-Call')));
			if (!$modes) { $modes = array('In-Call', 'Out-Call'); }
			$id = $this->upsert('services', $this->source_id($row), 'name', $name, array(
				'name' => $name, 'description' => sanitize_textarea_field($this->value($row, 'description')),
				'duration_minutes' => max(30, absint($this->value($row, 'duration_minutes', 60))),
				'price' => (float) $this->value($row, 'price', 0), 'modes' => wp_json_encode($modes),
				'active' => $this->bool_value($this->value($row, 'active', '1')),
			));
			$old_id = $this->source_id($row);
			if ($old_id && $id) { $this->service_ids[$old_id] = $id; }
			$this->imported('services');
		}
	}

	private function import_users($directory) {
		$role_map = array('owner' => 'sabai_owner', 'admin' => 'sabai_admin', 'manager' => 'sabai_manager', 'therapist' => 'sabai_therapist', 'receptionist' => 'sabai_receptionist');
		foreach ($this->csv($directory, 'users') as $row) {
			$email = sanitize_email($this->value($row, 'email'));
			$user = $email ? get_user_by('email', $email) : false;
			if (!$user) {
				if ($email) { WP_CLI::warning('Create the WordPress account for ' . $email . ' before assigning its Anvil role.'); }
				continue;
			}
			$enabled = $this->bool_value($this->value($row, 'enabled', '1'));
			$confirmed = $this->bool_value($this->value($row, 'confirmed_email', '1'));
			$source_id = $this->source_id($row);
			$old_role = sanitize_key($this->value($row, 'role', 'therapist'));
			$role = $role_map[$old_role] ?? null;
			$name = sanitize_text_field($this->value($row, array('full_name', 'name'), $user->display_name));
			$rate = max(0, (float) $this->value($row, 'pay_rate', 0));
			if (!$this->dry_run) {
				if ($source_id !== '') { update_user_meta($user->ID, 'sabai_anvil_source_id', $source_id); }
				update_user_meta($user->ID, 'sabai_anvil_enabled', $enabled);
				update_user_meta($user->ID, 'sabai_anvil_confirmed_email', $confirmed);
				update_user_meta($user->ID, 'sabai_anvil_role', $old_role);
				update_user_meta($user->ID, 'sabai_anvil_pay_rate', $rate);
				$source_dates = array(
					'signed_up' => 'sabai_anvil_signed_up',
					'last_login' => 'sabai_anvil_last_login',
				);
				foreach ($source_dates as $column => $meta_key) {
					$date = $this->date_value($this->value($row, $column), true);
					if ($date !== null) { update_user_meta($user->ID, $meta_key, $date); }
				}
				update_user_meta($user->ID, 'sabai_anvil_n_password_failures', absint($this->value($row, 'n_password_failures', 0)));
			}
			if (!$enabled || !$confirmed) {
				if (!$this->dry_run) {
					foreach ((array) $user->roles as $existing_role) {
						if (strpos($existing_role, 'sabai_') === 0) { $user->remove_role($existing_role); }
					}
				}
				WP_CLI::warning('Disabled or unconfirmed Anvil account ' . $email . '; studio access will be withheld.');
				$this->imported('users (inactive access withheld)');
				continue;
			}
			if (!isset($role_map[$old_role])) {
				if (!$this->dry_run) {
					foreach ((array) $user->roles as $existing_role) {
						if (strpos($existing_role, 'sabai_') === 0) { $user->remove_role($existing_role); }
					}
				}
				WP_CLI::warning('Unknown Anvil role for ' . $email . '; studio access will be withheld (' . $old_role . ').');
				$this->imported('users (unknown roles withheld)');
				continue;
			}
			if (!$this->dry_run) {
				$updated = wp_update_user(array('ID' => $user->ID, 'display_name' => $name));
				if (is_wp_error($updated)) {
					WP_CLI::error('Could not update the WordPress account for ' . $email . ': ' . $updated->get_error_message());
				}
				if (!in_array('administrator', (array) $user->roles, true)) {
					$user->set_role($role);
				}
				update_user_meta($user->ID, 'sabai_pay_rate', $rate);
			}
			$this->imported('users (existing WordPress accounts only)');
		}
	}

	private function import_therapists($directory) {
		foreach ($this->csv($directory, 'therapist_profiles') as $row) {
			$email = sanitize_email($this->value($row, 'user_email'));
			if (!$email) { continue; }
			$user = get_user_by('email', $email);
			$specialties = array_map(function ($item) { return sanitize_text_field($item); }, $this->decoded_list($this->value($row, 'specialties')));
			$id = $this->upsert('therapists', $this->source_id($row), 'user_email', $email, array(
				'user_id' => $user ? (int) $user->ID : null, 'user_email' => $email,
				'display_name' => sanitize_text_field($this->value($row, 'display_name', $user ? $user->display_name : $email)),
				'bio' => sanitize_textarea_field($this->value($row, 'bio')),
				'specialties' => wp_json_encode($specialties), 'active' => $this->bool_value($this->value($row, 'active', '1')),
				'updated_at' => $this->date_value($this->value($row, 'updated_at'), true) ?: current_time('mysql', true),
			));
			$old_id = $this->source_id($row);
			if ($old_id && $id) { $this->therapist_ids[$old_id] = $id; }
			$this->imported('therapist_profiles');
		}
	}

	private function import_inventory($directory) {
		foreach ($this->csv($directory, 'inventory_items') as $row) {
			$name = sanitize_text_field($this->value($row, 'name'));
			if (!$name) { continue; }
			$this->upsert('inventory', $this->source_id($row), 'name', $name, array(
				'name' => $name, 'category' => sanitize_text_field($this->value($row, 'category', 'General')),
				'quantity' => (float) $this->value($row, 'quantity', 0), 'unit' => sanitize_text_field($this->value($row, 'unit', 'units')),
				'reorder_level' => (float) $this->value($row, 'reorder_level', 0), 'unit_cost' => (float) $this->value($row, 'unit_cost', 0),
				'updated_at' => $this->date_value($this->value($row, 'updated_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('inventory_items');
		}
	}

	private function import_bar_products($directory) {
		foreach ($this->csv($directory, 'bar_products') as $row) {
			$name = sanitize_text_field($this->value($row, 'name'));
			if (!$name) { continue; }
			$id = $this->upsert('bar_products', $this->source_id($row), 'name', $name, array(
				'name' => $name, 'category' => sanitize_text_field($this->value($row, 'category', 'Refreshments')),
				'price' => (float) $this->value($row, 'price', 0), 'quantity' => (float) $this->value($row, 'quantity', 0),
				'reorder_level' => (float) $this->value($row, 'reorder_level', 0), 'active' => $this->bool_value($this->value($row, 'active', '1')),
				'updated_at' => $this->date_value($this->value($row, 'updated_at'), true) ?: current_time('mysql', true),
			));
			$old_id = $this->source_id($row);
			if ($old_id && $id) { $this->product_ids[$old_id] = $id; }
			$this->imported('bar_products');
		}
	}

	private function import_clients($directory) {
		foreach ($this->csv($directory, 'crm_clients') as $row) {
			$email = strtolower(sanitize_email($this->value($row, 'email')));
			if (!$email) { continue; }
			$this->upsert('clients', $this->source_id($row), 'email', $email, array(
				'email' => $email, 'full_name' => sanitize_text_field($this->value($row, 'full_name', $email)),
				'phone' => sanitize_text_field($this->value($row, 'phone')),
				'notes' => sanitize_textarea_field($this->value($row, 'notes')),
				'updated_at' => $this->date_value($this->value($row, 'updated_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('crm_clients');
		}
	}

	private function import_bookings($directory) {
		global $wpdb;
		foreach ($this->csv($directory, 'bookings') as $row) {
			$old_service = (string) $this->value($row, 'service_id');
			$service_id = $this->service_ids[$old_service] ?? 0;
			if (!$service_id) {
				$service_id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('services') . ' WHERE name=%s', sanitize_text_field($this->value($row, 'service_name'))));
			}
			$reference = sanitize_text_field($this->value($row, 'client_reference'));
			$appointment_date = $this->date_value($this->value($row, 'appointment_date'));
			if (!$service_id || !$reference || !$appointment_date) {
				WP_CLI::warning('Skipped a booking without a matching service, valid date or client reference.');
				continue;
			}
			$therapist_source = (string) $this->value($row, 'therapist_profile_id');
			$therapist_id = $this->therapist_ids[$therapist_source] ?? null;
			if (!$therapist_id) {
				$therapist_name = sanitize_text_field($this->value($row, 'therapist_name'));
				if ($therapist_name) {
					$therapist_id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('therapists') . ' WHERE display_name=%s', $therapist_name));
				}
			}
			$this->upsert('bookings', $this->source_id($row), 'client_reference', $reference, array(
				'service_id' => $service_id, 'therapist_id' => $therapist_id,
				'therapist_name' => sanitize_text_field($this->value($row, 'therapist_name')),
				'service_name' => sanitize_text_field($this->value($row, 'service_name')),
				'service_mode' => sanitize_text_field($this->value($row, 'service_mode')),
				'duration_minutes' => absint($this->value($row, 'duration_minutes', 60)), 'price' => (float) $this->value($row, 'price', 0),
				'appointment_date' => $appointment_date,
				'time_slot' => sanitize_text_field($this->value($row, 'time_slot')),
				'customer_name' => sanitize_text_field($this->value($row, 'customer_name')),
				'customer_email' => sanitize_email($this->value($row, 'customer_email')),
				'customer_phone' => sanitize_text_field($this->value($row, 'customer_phone')),
				'customer_address' => sanitize_text_field($this->value($row, 'customer_address')),
				'notes' => sanitize_textarea_field($this->value($row, 'notes')),
				'status' => sanitize_key($this->value($row, 'status', 'pending')),
				'created_at' => $this->date_value($this->value($row, 'created_at'), true) ?: current_time('mysql', true), 'client_reference' => $reference,
			));
			$this->imported('bookings');
		}
	}

	private function import_consultations($directory) {
		foreach ($this->csv($directory, 'consultations') as $row) {
			$reference = sanitize_text_field($this->value($row, 'client_reference'));
			if (!$reference) { continue; }
			$this->upsert('consultations', $this->source_id($row), 'client_reference', $reference, array(
				'client_reference' => $reference, 'goals' => sanitize_textarea_field($this->value($row, 'goals')),
				'focus_areas' => sanitize_textarea_field($this->value($row, 'focus_areas')),
				'pressure_preference' => sanitize_text_field($this->value($row, 'pressure_preference')),
				'allergies' => sanitize_textarea_field($this->value($row, 'allergies')),
				'health_notes' => sanitize_textarea_field($this->value($row, 'health_notes')),
				'consent' => $this->bool_value($this->value($row, 'consent')),
				'created_at' => $this->date_value($this->value($row, 'created_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('consultations');
		}
	}

	private function import_ratings($directory) {
		foreach ($this->csv($directory, 'client_ratings') as $row) {
			$reference = sanitize_text_field($this->value($row, 'client_reference'));
			if (!$reference) { continue; }
			$this->upsert('ratings', $this->source_id($row), 'client_reference', $reference, array(
				'client_reference' => $reference, 'customer_name' => sanitize_text_field($this->value($row, 'customer_name')),
				'rating' => min(5, max(1, absint($this->value($row, 'rating', 5)))),
				'comment' => sanitize_textarea_field($this->value($row, 'comment')),
				'created_at' => $this->date_value($this->value($row, 'created_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('client_ratings');
		}
	}

	private function import_payroll($directory) {
		foreach ($this->csv($directory, 'payroll_records') as $row) {
			$email = sanitize_email($this->value($row, 'employee_email'));
			$period = $this->date_value($this->value($row, 'period_start'));
			if (!$email || !$period) { continue; }
			$this->upsert('payroll', $this->source_id($row), null, null, array(
				'employee_email' => $email, 'period_start' => $period, 'hours' => (float) $this->value($row, 'hours', 0),
				'hourly_rate' => (float) $this->value($row, 'hourly_rate', 0), 'gross_pay' => (float) $this->value($row, 'gross_pay', 0),
				'status' => sanitize_key($this->value($row, 'status', 'draft')),
				'created_at' => $this->date_value($this->value($row, 'created_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('payroll_records');
		}
	}

	private function import_bar_sales($directory) {
		foreach ($this->csv($directory, 'bar_sales') as $row) {
			$old_product = (string) $this->value($row, 'product_id');
			$product_id = $this->product_ids[$old_product] ?? 0;
			if (!$product_id) {
				$product_name = sanitize_text_field($this->value($row, 'product_name'));
				if ($product_name) {
					global $wpdb;
					$product_id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $this->table('bar_products') . ' WHERE name=%s', $product_name));
				}
			}
			if (!$product_id) {
				WP_CLI::warning('Skipped a bar sale without a matching refreshment product.');
				continue;
			}
			$this->upsert('bar_sales', $this->source_id($row), null, null, array(
				'product_id' => $product_id, 'product_name' => sanitize_text_field($this->value($row, 'product_name')),
				'quantity' => (float) $this->value($row, 'quantity', 0), 'unit_price' => (float) $this->value($row, 'unit_price', 0),
				'total' => (float) $this->value($row, 'total', 0), 'customer_email' => sanitize_email($this->value($row, 'customer_email')),
				'sold_by' => sanitize_email($this->value($row, 'sold_by')), 'sold_at' => $this->date_value($this->value($row, 'sold_at'), true) ?: current_time('mysql', true),
			));
			$this->imported('bar_sales');
		}
	}

	private function import_site_settings($directory) {
		$rows = $this->csv($directory, 'site_settings');
		if (!$rows) { return; }
		$config = $this->value($rows[0], 'config', array());
		if (is_string($config)) {
			$config = json_decode($config, true);
		}
		if (!is_array($config)) {
			WP_CLI::warning('Website settings CSV did not contain a JSON config column.');
			return;
		}
		$current = wp_parse_args(get_option('sabai_studio_settings', array()), array('currency' => 'GHS'));
		$allowed = array_unique(array_merge(array_keys($current), array('currency')));
		$allowed = array_values(array_diff($allowed, array('logo_id', 'hero_image_id')));
		foreach ($allowed as $key) {
			if (array_key_exists($key, $config)) {
				$current[$key] = $config[$key];
			}
		}
		$currencies = array('GHS', 'GHC', 'USD', 'EUR', 'GBP', 'NGN', 'XOF', 'ZAR', 'CAD', 'AUD');
		$current['currency'] = strtoupper(sanitize_key((string) ($current['currency'] ?? 'GHS')));
		if (!in_array($current['currency'], $currencies, true)) {
			$current['currency'] = 'GHS';
		}
		if (!$this->dry_run) {
			if ($this->logo_path) {
				$mime = wp_check_filetype($this->logo_path);
				if (empty($mime['type']) || strpos($mime['type'], 'image/') !== 0) {
					WP_CLI::error('The --logo file is not a supported image type.');
				}
				$contents = file_get_contents($this->logo_path);
				$upload = wp_upload_bits(basename($this->logo_path), null, $contents);
				if (!empty($upload['error'])) {
					WP_CLI::error('Could not add the Anvil logo to the WordPress Media Library: ' . $upload['error']);
				}
				$attachment_id = wp_insert_attachment(array(
					'post_mime_type' => $upload['type'],
					'post_title' => sanitize_text_field(pathinfo($this->logo_path, PATHINFO_FILENAME)),
					'post_status' => 'inherit',
				), $upload['file'], 0, true);
				if (is_wp_error($attachment_id)) {
					WP_CLI::error('Could not register the Anvil logo in the WordPress Media Library: ' . $attachment_id->get_error_message());
				}
				require_once ABSPATH . 'wp-admin/includes/image.php';
				wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $upload['file']));
				$current['logo_id'] = (int) $attachment_id;
			}
			update_option('sabai_studio_settings', $current);
		} elseif ($this->logo_path) {
			WP_CLI::log('Logo image would be added to the WordPress Media Library.');
		}
		$this->imported('site_settings');
	}
}

add_action('cli_init', function () {
	WP_CLI::add_command('sabai-studio import-anvil', 'Sabai_Studio_Migrate_Command');
});
