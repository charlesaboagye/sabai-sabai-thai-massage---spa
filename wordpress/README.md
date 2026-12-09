# Sabai Sabai WordPress conversion

This directory contains the WordPress implementation of the Anvil app:

- `wp-content/plugins/sabai-studio/` provides public bookings, consultation and rating forms, the staff dashboard, WordPress roles, custom tables, REST endpoints, and an Anvil CSV importer.
- `wp-content/themes/sabai-sabai/` provides the branded front page and theme styling.

The existing Anvil files remain in the app checkout as the source for this conversion. The WordPress files are isolated under `wordpress/`. The plugin now preserves booking-time therapist names, and its dashboard role tabs match the Anvil role visibility.

## Install on a staging WordPress site

1. In WordPress, open Plugins → Add New → Upload Plugin and upload `dist/sabai-studio.zip`; install and activate it.
2. Open Appearance → Themes → Add New → Upload Theme and upload `dist/sabai-sabai-theme.zip`; install and activate it.
3. Plugin activation creates its tables and studio roles, then seeds the three starter services if the service table is empty.
4. The theme's front-page template displays the booking site. To use another theme, create a page and add the shortcode `[sabai_studio]`.
5. In WordPress Users, create accounts for staff. Open **Sabai Studio → Team & roles** and assign the studio role and hourly rate. Existing Anvil password hashes are not imported; staff set or reset their WordPress passwords.

You can also install by copying the `wp-content/plugins/sabai-studio` and `wp-content/themes/sabai-sabai` folders into their matching directories on the staging site.

The default role permissions follow the Anvil dashboard: owners/admins manage everything, managers handle operations and reports, therapists see their own bookings and assigned consultation forms, and receptionists handle bookings and stock. WordPress administrators also have full studio access.

## Move Anvil data

This checkout contains app code and the Data Table schema, not the live Anvil database. Export the tables from the Anvil Editor as CSV files and place them in one directory using these exact filenames:

- `services.csv`
- `users.csv`
- `therapist_profiles.csv`
- `inventory_items.csv`
- `bar_products.csv`
- `crm_clients.csv`
- `bookings.csv`
- `consultations.csv`
- `client_ratings.csv`
- `payroll_records.csv`
- `bar_sales.csv`
- `site_settings.csv`

Export all 12 tables, including empty ones, so the importer can verify that the export is complete before changing WordPress. The importer checks required files, headers, and CSV row shapes before it starts writing.

On the staging WordPress installation, first run a dry run:

```sh
wp sabai-studio import-anvil /path/to/anvil-csv-export --dry-run
```

Then run the same command without `--dry-run` to import. Import services, users, therapists and products before bookings; the command does this ordering for you. It matches exported row IDs when available, then falls back to service/product names, email addresses, or booking references. Check the dry-run output and the resulting bookings before using the new site. The importer only links staff records to WordPress accounts with matching email addresses. Create those accounts in WordPress first; the importer does not create passwords or send invitations.

To bring over the Anvil site logo as well, save its image file separately and pass it on the import command. The importer adds it to the WordPress Media Library and selects it as the site logo:

```sh
wp sabai-studio import-anvil /path/to/anvil-csv-export --dry-run --logo=/path/to/site-logo.jpg
wp sabai-studio import-anvil /path/to/anvil-csv-export --logo=/path/to/site-logo.jpg
```

The logo file must be a readable image no larger than 5 MB. If there is no exported logo image, the included Sabai logo remains the fallback.

Review staff role assignments and therapist-to-booking links after importing; exports without row IDs may require manual correction where names are duplicated. Booking records keep the original therapist name as a snapshot even when a matching WordPress therapist account is not available.

## Data coverage

All 12 Anvil Data Tables have a WordPress destination. Custom table names use the WordPress installation's configured prefix (shown as `{$wpdb->prefix}` below):

| Anvil table | WordPress destination | Mapping notes |
| --- | --- | --- |
| `services` | `{$wpdb->prefix}sabai_services` | Name, description, duration, price, modes, active flag, source row ID. |
| `therapist_profiles` | `{$wpdb->prefix}sabai_therapists` | Profile fields and source row ID; linked to a WordPress user by email. |
| `bookings` | `{$wpdb->prefix}sabai_bookings` | Booking fields, private reference, source row ID; service and therapist IDs are translated, and therapist name is preserved. |
| `consultations` | `{$wpdb->prefix}sabai_consultations` | All consultation answers, consent, booking reference, timestamp, and source row ID. |
| `client_ratings` | `{$wpdb->prefix}sabai_ratings` | Rating, comment, customer, booking reference, timestamp, and source row ID. |
| `crm_clients` | `{$wpdb->prefix}sabai_clients` | Email, name, phone, notes, timestamp, and source row ID. |
| `inventory_items` | `{$wpdb->prefix}sabai_inventory` | All stock, unit, reorder, cost, timestamp, and source row ID fields. |
| `payroll_records` | `{$wpdb->prefix}sabai_payroll` | Employee email, period, hours, rate, gross pay, status, timestamp, and source row ID. |
| `bar_products` | `{$wpdb->prefix}sabai_bar_products` | Product, stock, reorder, active, timestamp, and source row ID fields. |
| `bar_sales` | `{$wpdb->prefix}sabai_bar_sales` | Product link, sale snapshot, quantity, prices, customer, staff email, timestamp, and source row ID. |
| `site_settings` | `sabai_studio_settings` option | Recognized `config` settings are copied; the logo image is imported separately with `--logo`. |
| `users` | WordPress core user accounts and user meta | Existing WordPress users are matched by email. Name, role, pay rate, source ID, enabled/confirmed flags, signup/last-login dates, and password-failure count are mapped. |

Anvil `password_hash` and `remembered_logins` values are intentionally not copied because they are tied to Anvil authentication. Disabled or unconfirmed Anvil accounts have their migration status recorded but are not granted a Sabai role. The WordPress site administrator's existing role is retained. Create or reset passwords through WordPress. The live Anvil database is not present in this checkout, so no live rows have been imported yet.

## Included workflows

- Public service and therapist directory, appointment availability, booking requests, private consultation forms, and post-completion ratings.
- Booking status management, team roles and pay rates, draft/paid payroll, inventory, services, therapist profiles, client notes, private consultations, ratings, date-range sales, refreshment products and sales, and editable homepage settings.
- No online payment is taken, matching the Anvil app.

The WordPress login replaces Anvil Users. Disabled and unconfirmed Anvil accounts have their migration flags recorded in user meta and are not assigned a Sabai role. Google/Facebook sign-in requires a separately configured WordPress social-login plugin; the Anvil OAuth service configuration is not portable to WordPress.

Consultation answers are stored in the WordPress database and restricted in the dashboard to managers/admins and the assigned therapist. Configure the WordPress hosting and backup access for that sensitive data accordingly.
