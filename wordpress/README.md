# Sabai Sabai WordPress conversion

This directory contains the WordPress implementation of the Anvil app:

- `wp-content/plugins/sabai-studio/` provides public bookings, customer and staff dashboards, consultation and rating forms, WordPress roles, custom tables, REST endpoints, and an Anvil CSV importer.
- `wp-content/themes/sabai-sabai/` provides the branded front page and theme styling.

The existing Anvil files remain in the app checkout as the source for this conversion. The WordPress files are isolated under `wordpress/`. The plugin now preserves booking-time therapist names, and its dashboard role tabs match the Anvil role visibility.

## Install on a staging WordPress site

1. In WordPress, open Plugins → Add New → Upload Plugin and upload `dist/sabai-studio.zip`; install and activate it.
2. Open Appearance → Themes → Add New → Upload Theme and upload `dist/sabai-sabai-theme.zip`; install and activate it.
3. Plugin activation creates its tables and studio roles, creates the Customer Dashboard page, then seeds the three starter services if the service table is empty.
4. The theme's front-page template displays the booking site. To use another theme, create a page and add the shortcode `[sabai_studio]`.
5. In WordPress Users, create accounts for staff. Open **Sabai Studio → Team & roles** and assign the studio role and hourly rate. Set pay rates before creating payroll. Existing Anvil password hashes are not imported; staff set or reset their WordPress passwords.

You can also install by copying the `wp-content/plugins/sabai-studio` and `wp-content/themes/sabai-sabai` folders into their matching directories on the staging site.

The default role permissions follow the Anvil dashboard: owners/admins manage everything, managers handle operations and reports, therapists see their own bookings and assigned consultation forms, and receptionists handle bookings and stock. WordPress administrators also have full studio access.

## Currency and pictures

Open **Sabai Studio → Website** to choose the site-wide currency. It defaults to **GHS (Ghana cedi)** and also supports the legacy **GHC** code, USD, EUR, GBP, NGN, XOF, ZAR, CAD, and AUD. Currency selection changes how amounts are labelled and displayed; it does not convert stored prices or provide exchange rates. Update the stored prices when changing the currency.

Picture uploads are available in the Studio dashboard: use Website to upload the site logo and homepage hero image, Services to upload service pictures, and Therapists to upload profile pictures. Image uploads are limited to 5 MB. Video uploads are available in those same sections for the homepage hero, services, and therapist profiles; videos must be MP4 or WebM and no larger than 50 MB. The hosting provider's PHP and WordPress upload limits may be lower than these plugin limits.

## Payments, invoices, messaging and operations

Open **Sabai Studio → Website** and select Paystack, Stripe, or the combined option. The combined option sends GHS/GHC payments through Paystack and other currencies through Stripe. Stripe does not process GHS/GHC in this integration. GHC is translated to the ISO currency code GHS for Paystack. Credentials are read from `wp-config.php`, so they are not saved in the WordPress options table:

~~~php
define('SABAI_PAYSTACK_SECRET_KEY', 'replace-with-paystack-secret');
define('SABAI_PAYSTACK_WEBHOOK_SECRET', 'replace-with-paystack-whsec-secret');
define('SABAI_STRIPE_SECRET_KEY', 'replace-with-stripe-secret');
define('SABAI_STRIPE_WEBHOOK_SECRET', 'replace-with-stripe-webhook-secret');
define('SABAI_TWILIO_ACCOUNT_SID', 'replace-with-twilio-account-sid');
define('SABAI_TWILIO_AUTH_TOKEN', 'replace-with-twilio-auth-token');
define('SABAI_TWILIO_FROM', '+15551234567');
~~~

Use Paystack's webhook endpoint shown in Website for `charge.success`, and set the Paystack signing secret (the `whsec_` value) as `SABAI_PAYSTACK_WEBHOOK_SECRET`. The plugin also accepts Paystack's legacy `x-paystack-signature` during migration. Configure Stripe's endpoint shown there for Checkout Session completion events, and copy its signing secret into `SABAI_STRIPE_WEBHOOK_SECRET`. Payment returns are verified server to server before the invoice is marked paid. Paystack checkout requests card and bank-transfer channels for GHS/GHC; availability depends on the Paystack account and enabled channels. Stripe Checkout uses the methods enabled for that Stripe account. Confirm that the selected provider supports the site's currency and account country; availability varies by provider and account.

The Invoices dashboard records payment methods and supports staff recording confirmed payments by bank transfer, Visa, Mastercard, cash, or other. Online Paystack payments can record a bank-transfer channel or detected Visa/Mastercard brand; Stripe payments are recorded as Stripe online payment. The method selector is an accounting record and does not initiate a charge.

### Customer and staff dashboards

Plugin activation or upgrade creates a **Customer Dashboard** page. Customers sign in with a WordPress account whose email matches their booking email; the dashboard shows only that account's appointments and invoices. It does not show consultation answers or internal notes. Create low-privilege customer accounts in WordPress Users and match the email exactly to the booking contact. The homepage's **Customer sign in** link opens the dashboard after login. A logged-out visitor sees only a sign-in prompt.

The **Staff dashboard** appears in Sabai Studio for studio roles. It shows upcoming appointments (therapists see only their assignments), pending requests, personal attendance and overtime totals, clock-in/clock-out controls, and that staff member's payroll history. The **Attendance** dashboard lets managers record or correct shifts and set the daily hours threshold and overtime multiplier. It allows one shift per employee per date. **Salaries & payroll** shows each employee's hourly rate, draft payroll, year-to-date paid amount, and detailed pay periods. Draft payroll totals completed attendance records in the selected period; staff can enter a manual hours override when needed. Owners and admins manage roles and pay rates in **Team & roles**; managers can create payroll and mark it paid.

Attendance is stored in the WordPress-only `sabai_attendance` table and is not part of the Anvil CSV import. Each shift's elapsed clock-in/out time is counted as work time; there is no break deduction field. Configure the daily threshold and overtime multiplier in **Attendance** to match your payroll policy.

The **Utilities** dashboard categorizes bills as light/electricity, water, trash collection, internet/phone, or other. It tracks billing periods, due dates, paid status, and the recorded payment method. Staff can upload or replace a bill picture/receipt (image under 5 MB) when adding a bill or updating it; a thumbnail opens the full picture. **Support services** tracks electricians, IT support, air-conditioning, plumbing, and other providers with contacts, work descriptions, estimated prices, scheduled dates, status, and notes.

Each new booking creates an invoice. The booking form accepts an optional tip and promotion code; promotions are created in **Promotions** and can be fixed-price or percentage discounts with optional dates. **Invoices** lets staff email or text invoices and record offline payments. Text invoices go to the phone number on the booking and include the due date and available checkout link. Configure Twilio in `wp-config.php` to send texts. **Petty cash** records small expenses, **Utilities** tracks bills and payment status, and **Suppliers** stores supplier name, item/service, unit price and contact details.

Email uses the WordPress `wp_mail()` configuration. SMS uses Twilio and requires all three Twilio constants above. Booking confirmations and invoice emails are sent automatically, and staff can send individual email or SMS messages from **SMS & email**. The dashboard records whether WordPress or Twilio accepted each send attempt; that does not confirm final delivery. Configure SMTP or an email delivery service on the WordPress host if its default mail transport is unavailable.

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
| `payroll_records` | `{$wpdb->prefix}sabai_payroll` | Employee email, period, hours, rate, gross pay, status, timestamp, and source row ID. Imported historical rows have no overtime hours or period end; new WordPress payroll can include attendance-based overtime. |
| `bar_products` | `{$wpdb->prefix}sabai_bar_products` | Product, stock, reorder, active, timestamp, and source row ID fields. |
| `bar_sales` | `{$wpdb->prefix}sabai_bar_sales` | Product link, sale snapshot, quantity, prices, customer, staff email, timestamp, and source row ID. |
| `site_settings` | `sabai_studio_settings` option | Recognized `config` settings are copied; the logo image is imported separately with `--logo`. |
| `users` | WordPress core user accounts and user meta | Existing WordPress users are matched by email. Name, role, pay rate, source ID, enabled/confirmed flags, signup/last-login dates, and password-failure count are mapped. |

Anvil `password_hash` and `remembered_logins` values are intentionally not copied because they are tied to Anvil authentication. Disabled or unconfirmed Anvil accounts have their migration status recorded but are not granted a Sabai role. The WordPress site administrator's existing role is retained. Create or reset passwords through WordPress. The live Anvil database is not present in this checkout, so no live rows have been imported yet.

## Included workflows

- Public service and therapist directory, appointment availability, booking requests, private consultation forms, and post-completion ratings.
- Customer appointment and invoice dashboard, staff appointment/attendance/overtime and personal payroll dashboards, booking status management, optional online checkout, invoice payment method tracking, team roles and pay rates, attendance-based draft payroll with overtime, inventory, services, therapist profiles, client notes, private consultations, ratings, date-range sales, refreshment products and sales, promotions, tips, petty cash, categorized utility bills, suppliers, electrician/IT/air-conditioning support service tracking, SMS/email tools, and editable homepage settings.

The WordPress login replaces Anvil Users. Disabled and unconfirmed Anvil accounts have their migration flags recorded in user meta and are not assigned a Sabai role. Google/Facebook sign-in requires a separately configured WordPress social-login plugin; the Anvil OAuth service configuration is not portable to WordPress.

Consultation answers are stored in the WordPress database and restricted in the dashboard to managers/admins and the assigned therapist. Configure the WordPress hosting and backup access for that sensitive data accordingly.
