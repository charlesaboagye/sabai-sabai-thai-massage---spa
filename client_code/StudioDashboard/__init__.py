from datetime import date, timedelta

import anvil.server
import anvil.users
from anvil import handle, open_form
from ._anvil_designer import StudioDashboardTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class StudioDashboard(StudioDashboardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        self._panels = [
            self.overview_panel,
            self.bookings_panel,
            self.invoices_panel,
            self.payments_panel,
            self.team_panel,
            self.payroll_panel,
            self.inventory_panel,
            self.services_panel,
            self.therapists_panel,
            self.clients_panel,
            self.consultations_panel,
            self.ratings_panel,
            self.sales_panel,
            self.bar_panel,
            self.website_panel,
            self.attendance_panel,
            self.bills_panel,
            self.petty_cash_panel,
            self.suppliers_panel,
            self.support_services_panel,
            self.marketing_panel,
            self.bonuses_panel,
            self.consultation_questions_panel,
        ]
        today = date.today()
        self.payroll_period.date = today
        self.attendance_date.date = today
        self.bonus_period.date = today
        self.bill_date.date = today
        self.bill_due_date.date = today + timedelta(days=14)
        self.petty_cash_date.date = today
        self.support_request_date.date = today
        self.bill_category.items = [(name, name) for name in ("Light / Electricity", "Water", "Trash", "Other")]
        self.bill_category.selected_value = "Light / Electricity"
        self.petty_cash_category.items = [(name, name) for name in ("Transport", "Cleaning", "Refreshments", "Office supplies", "Other")]
        self.petty_cash_category.selected_value = "Other"
        self.petty_cash_method.items = [(name, name) for name in ("Cash", "Bank transfer", "Visa", "Mastercard")]
        self.petty_cash_method.selected_value = "Cash"
        self.payment_method_input.items = [(name, name) for name in ("Bank transfer", "Visa", "Mastercard")]
        self.payment_method_input.selected_value = "Bank transfer"
        self.support_service_type.items = [(name, name) for name in ("Electrician", "IT support", "Air conditioning", "Plumbing", "Other")]
        self.support_service_type.selected_value = "Other"
        self.support_status.items = [(name, name) for name in ("Open", "Scheduled", "Resolved")]
        self.support_status.selected_value = "Open"
        self.marketing_type.items = [(name, name) for name in ("Promotion", "Wellness tip")]
        self.marketing_type.selected_value = "Promotion"
        self.marketing_channel.items = [("Email", "email"), ("SMS", "sms")]
        self.marketing_channel.selected_value = "email"
        self.consultation_question_active.checked = True
        self.sales_start_date.date = today.replace(day=1)
        self.sales_end_date.date = today
        self.service_duration_input.items = [("30 minutes", 30), ("60 minutes", 60), ("90 minutes", 90), ("120 minutes", 120)]
        self.service_mode_input.items = [("Both locations", "Both"), ("In-Call only", "In-Call"), ("Out-Call only", "Out-Call")]
        self.service_duration_input.selected_value = 60
        self.service_mode_input.selected_value = "Both"
        self._load_data()

    def _load_data(self):
        data = anvil.server.call("get_dashboard_data")
        if not data["ok"]:
            self.dashboard_feedback.text = data["message"]
            self.dashboard_feedback.role = "booking-error"
            self.dashboard_title.text = "Studio access"
            for panel in getattr(self, "_panels", []):
                panel.visible = False
            return

        self.data = data
        self.welcome_name.text = data["name"]
        self.role_label.text = data["role"].replace("_", " ").upper()
        self.salary_rate_label.text = "Your current hourly rate: ${:,.2f}".format(data["hourly_rate"])
        self.salary_rate_label.visible = not data["is_manager"]
        self.salary_intro.text = (
            "Review your own recorded hourly rate and gross pay history."
            if not data["is_manager"]
            else "Prepare draft salary records using regular hours and overtime at 1.5× the saved hourly rate."
        )
        stats = data["stats"]
        self.stat_today.text = str(stats["today_bookings"])
        self.stat_pending.text = str(stats["pending_bookings"])
        self.stat_team.text = str(stats["team_members"])
        self.stat_low_stock.text = str(stats["low_stock"])

        bookings = data["bookings"]
        self.all_bookings_panel.items = bookings
        upcoming = [
            item for item in bookings
            if item["appointment_date"] and item["appointment_date"] >= date.today() and item["status"] != "cancelled"
        ]
        self.recent_bookings_panel.items = upcoming[:5] if upcoming else bookings[:5]
        self.bookings_empty_label.visible = not bool(bookings)
        self.overview_empty_label.visible = not bool(bookings)

        staff = data["staff"]
        payroll = data["payroll"]
        inventory = data["inventory"]
        services = data["services"]
        therapist_profiles = data["therapist_profiles"]
        clients = data["clients"]
        consultations = data["consultations"]
        ratings = data["ratings"]
        bar_products = data["bar_products"]
        attendance = data["attendance"]
        bonuses = data["bonuses"]
        utility_bills = data["utility_bills"]
        consultation_questions = data["consultation_questions"]
        invoices = data["invoices"]
        petty_cash = data["petty_cash"]
        suppliers = data["suppliers"]
        support_services = data["support_services"]
        payments = data["payments"]
        marketing_messages = data["marketing_messages"]
        self.staff_panel.items = staff
        self.staff_empty_label.visible = not bool(staff)
        self.payroll_records_panel.items = payroll
        self.payroll_empty_label.visible = not bool(payroll)
        self.attendance_records_panel.items = attendance
        self.attendance_empty_label.visible = not bool(attendance)
        self.bonus_records_panel.items = bonuses
        self.bonus_empty_label.visible = not bool(bonuses)
        self.utility_bills_panel.items = utility_bills
        self.utility_bills_empty.visible = not bool(utility_bills)
        self.invoice_records_panel.items = invoices
        self.invoice_records_empty.visible = not bool(invoices)
        self.petty_cash_records_panel.items = petty_cash
        self.petty_cash_empty_label.visible = not bool(petty_cash)
        self.suppliers_records_panel.items = suppliers
        self.suppliers_empty_label.visible = not bool(suppliers)
        self.supplier_edit_dropdown.items = [(item["name"], item["id"]) for item in suppliers]
        supplier_ids = [item["id"] for item in suppliers]
        if supplier_ids:
            if self.supplier_edit_dropdown.selected_value not in supplier_ids:
                self.supplier_edit_dropdown.selected_value = supplier_ids[0]
            self._load_supplier_editor()
        self.support_services_records_panel.items = support_services
        self.support_services_empty_label.visible = not bool(support_services)
        self.support_edit_dropdown.items = [(item["title"], item["id"]) for item in support_services]
        support_ids = [item["id"] for item in support_services]
        if support_ids:
            if self.support_edit_dropdown.selected_value not in support_ids:
                self.support_edit_dropdown.selected_value = support_ids[0]
            self._load_support_service_editor()
        self.payments_records_panel.items = payments
        self.payments_empty_label.visible = not bool(payments)
        self.marketing_records_panel.items = marketing_messages
        self.marketing_empty_label.visible = not bool(marketing_messages)
        self.consultation_question_records_panel.items = consultation_questions
        self.consultation_questions_empty.visible = not bool(consultation_questions)
        self.inventory_items_panel.items = inventory
        self.inventory_empty_label.visible = not bool(inventory)
        self.inventory_edit_dropdown.items = [(item["name"], item["id"]) for item in inventory]
        inventory_ids = [item["id"] for item in inventory]
        if inventory_ids:
            if self.inventory_edit_dropdown.selected_value not in inventory_ids:
                self.inventory_edit_dropdown.selected_value = inventory_ids[0]
            self._load_inventory_editor()
        self.service_list_panel.items = services
        self.service_edit_dropdown.items = [
            ("{}{}".format(item["name"], " · hidden" if not item["active"] else ""), item["id"])
            for item in services
        ]
        service_ids = [item["id"] for item in services]
        if service_ids:
            if self.service_edit_dropdown.selected_value not in service_ids:
                self.service_edit_dropdown.selected_value = service_ids[0]
            self._load_service_editor()
        self.therapist_profiles_panel.items = [
            {"title": item["display_name"], "detail": "{}{}".format(
                item["detail"], " · Published" if item["active"] else " · Not published"
            )}
            for item in therapist_profiles
        ]
        self.therapist_profiles_empty.visible = not bool(therapist_profiles)
        self.crm_clients_panel.items = clients
        self.crm_empty_label.visible = not bool(clients)
        self.consultation_records_panel.items = consultations
        self.consultations_empty_label.visible = not bool(consultations)
        self.ratings_records_panel.items = ratings
        self.ratings_empty_label.visible = not bool(ratings)
        self.bar_products_panel.items = [
            {"title": item["name"], "detail": item["detail"]}
            for item in bar_products
        ]
        self.bar_sale_product.items = [
            ("{} · {} in stock · USD {:,.2f}".format(item["name"], item["quantity"], item["price"]), item["id"])
            for item in bar_products
            if item["active"]
        ]
        self.bar_product_edit_dropdown.items = [
            ("{}{}".format(item["name"], " · archived" if not item["active"] else ""), item["id"])
            for item in bar_products
        ]
        bar_product_ids = [item["id"] for item in bar_products]
        if bar_product_ids:
            if self.bar_product_edit_dropdown.selected_value not in bar_product_ids:
                self.bar_product_edit_dropdown.selected_value = bar_product_ids[0]
            self._load_bar_product_editor()
        self.payroll_employee.items = [
            ("{} · {}".format(member["full_name"], member["email"]), member["email"])
            for member in staff
            if member["role"] in ("manager", "therapist", "receptionist")
        ]
        staff_options = [
            ("{} · {}".format(member["full_name"], member["email"]), member["email"])
            for member in staff
            if member["enabled"] and member["role"] in ("manager", "therapist", "receptionist")
        ]
        if data["role"] not in ("owner", "admin", "manager"):
            staff_options = [("{} · {}".format(data["name"], data["email"]), data["email"])]
        self.attendance_employee.items = staff_options
        self.bonus_employee.items = staff_options
        if staff_options:
            staff_emails = [option[1] for option in staff_options]
            if self.attendance_employee.selected_value not in staff_emails:
                self.attendance_employee.selected_value = staff_emails[0]
            if self.bonus_employee.selected_value not in staff_emails:
                self.bonus_employee.selected_value = staff_emails[0]
        self.invoice_booking_dropdown.items = [
            ("{} · {} · {}".format(item["customer_name"], item["date_label"], item["summary"]), item["id"])
            for item in bookings
            if item["status"] != "cancelled"
        ]
        invoice_booking_ids = [option[1] for option in self.invoice_booking_dropdown.items]
        if invoice_booking_ids and self.invoice_booking_dropdown.selected_value not in invoice_booking_ids:
            self.invoice_booking_dropdown.selected_value = invoice_booking_ids[0]
        payment_options = [
            ("{} · {} · Due ${:,.2f}".format(item["invoice_number"], item["customer_name"], item["balance"]), item["booking_id"])
            for item in data["invoices"] if item["balance"] > 0
        ]
        self.payment_invoice_dropdown.items = payment_options
        payment_booking_ids = [option[1] for option in payment_options]
        if payment_booking_ids and self.payment_invoice_dropdown.selected_value not in payment_booking_ids:
            self.payment_invoice_dropdown.selected_value = payment_booking_ids[0]
        elif not payment_booking_ids:
            self.payment_invoice_dropdown.selected_value = None
            self.payment_amount_input.text = ""
        if payment_booking_ids:
            self._load_payment_amount()
        self.consultation_question_edit_dropdown.items = [
            ("{} · {}".format(item["title"], item["detail"]), item["id"])
            for item in consultation_questions
        ]
        question_ids = [item["id"] for item in consultation_questions]
        if question_ids:
            if self.consultation_question_edit_dropdown.selected_value not in question_ids:
                self.consultation_question_edit_dropdown.selected_value = question_ids[0]
            self._load_consultation_question_editor()
        therapists = [member for member in staff if member["role"] == "therapist"]
        self.therapist_employee.items = [
            ("{} · {}".format(member["full_name"], member["email"]), member["email"])
            for member in therapists
        ]
        if therapists:
            therapist_emails = [member["email"] for member in therapists]
            if self.therapist_employee.selected_value not in therapist_emails:
                self.therapist_employee.selected_value = therapist_emails[0]
            self._load_therapist_profile()
        self.crm_client_dropdown.items = [
            ("{} · {}".format(client["full_name"], client["email"]), client["email"])
            for client in clients
        ]
        if clients:
            current_client = self.crm_client_dropdown.selected_value
            valid_clients = [client["email"] for client in clients]
            self.crm_client_dropdown.selected_value = current_client if current_client in valid_clients else clients[0]["email"]
            self._load_crm_notes()
        is_manager = data["is_manager"]
        is_admin = data["role"] in ("owner", "admin")
        self.team_tab.visible = is_admin
        self.payroll_tab.visible = data["can_salary"]
        self.payroll_editor.visible = is_manager
        self.services_tab.visible = is_manager
        self.inventory_tab.visible = data["can_inventory"]
        self.therapists_tab.visible = is_admin
        self.clients_tab.visible = data["can_clients"]
        self.consultations_tab.visible = data["can_consultations"]
        self.ratings_tab.visible = is_manager
        self.sales_tab.visible = is_manager
        self.bar_tab.visible = data["can_inventory"]
        self.website_tab.visible = is_admin
        self.attendance_tab.visible = data["can_attendance"]
        self.bills_tab.visible = data["can_bills"]
        self.bonuses_tab.visible = data["can_bonus"]
        self.consultation_questions_tab.visible = data["can_edit_consultation_questions"]
        self.invoice_editor.visible = data["can_invoices"]
        self.invoices_tab.visible = data["can_invoices"]
        self.payments_tab.visible = data["can_payments"]
        self.petty_cash_tab.visible = data["can_petty_cash"]
        self.suppliers_tab.visible = data["can_suppliers"]
        self.support_services_tab.visible = data["can_support_services"]
        self.marketing_tab.visible = data["can_marketing"]
        self.bonus_editor.visible = is_manager
        self.stat_team.visible = is_manager
        if is_admin:
            website = anvil.server.call("get_admin_site_settings")
            if website["ok"]:
                self._populate_website_editor(website)
            else:
                self._show_message(website)
        self.dashboard_feedback.text = ""
        self._show_panel(self.overview_panel)
        self._refresh_marketing_clients()
        if is_manager:
            self._refresh_sales_report()

    def _show_panel(self, active_panel):
        for panel in self._panels:
            panel.visible = panel is active_panel

    def _show_message(self, result):
        self.dashboard_feedback.text = result["message"]
        self.dashboard_feedback.role = "dashboard-success" if result["ok"] else "booking-error"

    def _load_crm_notes(self):
        email = self.crm_client_dropdown.selected_value
        client = next((item for item in self.data["clients"] if item["email"] == email), None)
        self.crm_name_input.text = client["full_name"] if client else ""
        self.crm_phone_input.text = client["phone"] if client else ""
        self.crm_notes_input.text = client["notes"] if client else ""

    def _load_therapist_profile(self):
        email = self.therapist_employee.selected_value
        profile = next(
            (item for item in self.data["therapist_profiles"] if item["user_email"] == email),
            None,
        )
        self.therapist_bio.text = profile["bio"] if profile else ""
        self.therapist_specialties.text = ", ".join(profile["specialties"]) if profile else ""

    def _load_service_editor(self):
        service_id = self.service_edit_dropdown.selected_value
        service = next((item for item in self.data["services"] if item["id"] == service_id), None)
        if service is None:
            return
        self.service_name_input.text = service["name"]
        self.service_description_input.text = service["description"]
        self.service_duration_input.selected_value = service["duration_minutes"]
        self.service_price_input.text = str(service["price"])
        if len(service["modes"]) == 2:
            self.service_mode_input.selected_value = "Both"
        elif service["modes"]:
            self.service_mode_input.selected_value = service["modes"][0]
        self.service_active_input.checked = service["active"]

    def _load_inventory_editor(self):
        item_id = self.inventory_edit_dropdown.selected_value
        item = next((item for item in self.data["inventory"] if item["id"] == item_id), None)
        if item is None:
            return
        self.inventory_name.text = item["name"]
        self.inventory_category.text = item["category"]
        self.inventory_quantity.text = str(item["quantity"])
        self.inventory_unit.text = item["unit"]
        self.inventory_reorder.text = str(item["reorder_level"])
        self.inventory_cost.text = str(item["unit_cost"])

    def _load_bar_product_editor(self):
        product_id = self.bar_product_edit_dropdown.selected_value
        product = next((item for item in self.data["bar_products"] if item["id"] == product_id), None)
        if product is None:
            return
        self.bar_product_name.text = product["name"]
        self.bar_product_category.text = product["category"]
        self.bar_product_price.text = str(product["price"])
        self.bar_product_quantity.text = str(product["quantity"])
        self.bar_product_reorder.text = str(product["reorder_level"])
        self.bar_product_active_input.checked = product["active"]

    def _load_supplier_editor(self):
        supplier_id = self.supplier_edit_dropdown.selected_value
        supplier = next((item for item in self.data["suppliers"] if item["id"] == supplier_id), None)
        if supplier is None:
            return
        self.supplier_name.text = supplier["name"]
        self.supplier_category.text = supplier["category"]
        self.supplier_products.text = supplier["products_or_services"]
        self.supplier_price.text = str(supplier["quoted_price"])
        self.supplier_contact_name.text = supplier["contact_name"]
        self.supplier_contact.text = supplier["contact"]
        self.supplier_notes.text = supplier["notes"]

    def _load_support_service_editor(self):
        request_id = self.support_edit_dropdown.selected_value
        request = next((item for item in self.data["support_services"] if item["id"] == request_id), None)
        if request is None:
            return
        self.support_service_type.selected_value = request["service_type"]
        self.support_provider.text = request["provider_name"]
        self.support_contact.text = request["contact"]
        self.support_request_date.date = request["request_date"]
        self.support_amount.text = str(request["amount"])
        self.support_status.selected_value = request["status"]
        self.support_description.text = request["description"]

    def _load_payment_amount(self):
        booking_id = self.payment_invoice_dropdown.selected_value
        invoice = next((item for item in self.data["invoices"] if item["booking_id"] == booking_id), None)
        self.payment_amount_input.text = "{:.2f}".format(invoice["balance"]) if invoice else ""

    def _refresh_marketing_clients(self):
        channel = self.marketing_channel.selected_value
        consent_field = "email_marketing_opt_in" if channel == "email" else "sms_marketing_opt_in"
        options = [
            ("{} · {}".format(client["full_name"], client["email"]), client["email"])
            for client in self.data.get("clients", [])
            if client.get(consent_field) and (client.get("email") if channel == "email" else client.get("phone"))
        ]
        current_email = self.marketing_client.selected_value
        self.marketing_client.items = options
        valid_emails = [option[1] for option in options]
        self.marketing_client.selected_value = current_email if current_email in valid_emails else (valid_emails[0] if valid_emails else None)

    def _load_consultation_question_editor(self):
        question_id = self.consultation_question_edit_dropdown.selected_value
        question = next(
            (item for item in self.data["consultation_questions"] if item["id"] == question_id),
            None,
        )
        if question is None:
            return
        self.consultation_question_text.text = question["question"]
        self.consultation_question_required.checked = question["required"]
        self.consultation_question_active.checked = question["active"]

    def _populate_website_editor(self, website):
        settings = website["settings"]
        self._site_text_fields = {
            "brand_title": "site_brand_title",
            "subtitle": "site_subtitle",
            "contact_email": "site_contact_email",
            "contact_phone": "site_contact_phone",
            "contact_address": "site_contact_address",
            "hero_eyebrow": "site_hero_eyebrow",
            "hero_title": "site_hero_title",
            "hero_lede": "site_hero_lede",
            "hero_note": "site_hero_note",
            "intro_heading": "site_intro_heading",
            "intro_copy": "site_intro_copy",
            "services_eyebrow": "site_services_eyebrow",
            "services_title": "site_services_title",
            "services_description": "site_services_description",
            "incall_title": "site_incall_title",
            "incall_description": "site_incall_description",
            "outcall_title": "site_outcall_title",
            "outcall_description": "site_outcall_description",
            "therapists_eyebrow": "site_therapists_eyebrow",
            "therapists_title": "site_therapists_title",
            "therapists_description": "site_therapists_description",
            "booking_eyebrow": "site_booking_eyebrow",
            "booking_title": "site_booking_title",
            "booking_description": "site_booking_description",
            "booking_notice": "site_booking_notice",
            "consultation_eyebrow": "site_consultation_eyebrow",
            "consultation_title": "site_consultation_title",
            "consultation_description": "site_consultation_description",
            "rating_eyebrow": "site_rating_eyebrow",
            "rating_title": "site_rating_title",
            "rating_description": "site_rating_description",
            "footer_tagline": "site_footer_tagline",
        }
        for key, component_name in self._site_text_fields.items():
            getattr(self, component_name).text = settings[key]
        self.site_travel_fee.text = str(settings["travel_fee"])
        self.site_advance_days.text = str(settings["advance_days"])
        self.site_shop_latitude.text = str(settings["shop_latitude"])
        self.site_shop_longitude.text = str(settings["shop_longitude"])
        self._set_shop_map_preview(settings["shop_latitude"], settings["shop_longitude"])
        self.site_booking_slots.text = ", ".join(settings["booking_slots"])
        self.site_logo_preview.source = website["logo"] or "_/theme/SABAI SABAI LOGO.jpg"

    def _set_shop_map_preview(self, latitude, longitude):
        self.dom_nodes["site_map_preview"].src = (
            "https://www.openstreetmap.org/export/embed.html?bbox=-3.50,4.40,1.30,11.30&layer=mapnik&marker={:.6f},{:.6f}"
        ).format(float(latitude), float(longitude))

    def _refresh_shop_map_preview(self):
        try:
            latitude = float(self.site_shop_latitude.text)
            longitude = float(self.site_shop_longitude.text)
        except (TypeError, ValueError):
            return
        if 4.5 <= latitude <= 11.5 and -3.5 <= longitude <= 1.5:
            self._set_shop_map_preview(latitude, longitude)

    def _refresh_sales_report(self):
        start_date = self.sales_start_date.date
        end_date = self.sales_end_date.date
        if not start_date or not end_date:
            return
        summary = anvil.server.call("get_sales_summary", start_date, end_date)
        if not summary["ok"]:
            self._show_message(summary)
            return
        self.sales_total.text = "$" + "{:,.2f}".format(summary["total_revenue"])
        self.sales_massage.text = "$" + "{:,.2f}".format(summary["massage_revenue"])
        self.sales_sessions.text = "{} completed sessions".format(summary["completed_sessions"])
        self.sales_bar.text = "$" + "{:,.2f}".format(summary["bar_revenue"])
        self.sales_transactions.text = "{} sales".format(summary["bar_transactions"])

    @handle("overview_tab", "click")
    def overview_tab_click(self, **event_args):
        self._show_panel(self.overview_panel)

    @handle("bookings_tab", "click")
    def bookings_tab_click(self, **event_args):
        self._show_panel(self.bookings_panel)

    @handle("invoices_tab", "click")
    def invoices_tab_click(self, **event_args):
        self._show_panel(self.invoices_panel)

    @handle("payments_tab", "click")
    def payments_tab_click(self, **event_args):
        self._show_panel(self.payments_panel)

    @handle("overview_bookings_button", "click")
    def overview_bookings_button_click(self, **event_args):
        self._show_panel(self.bookings_panel)

    @handle("team_tab", "click")
    def team_tab_click(self, **event_args):
        self._show_panel(self.team_panel)

    @handle("payroll_tab", "click")
    def payroll_tab_click(self, **event_args):
        self._show_panel(self.payroll_panel)

    @handle("inventory_tab", "click")
    def inventory_tab_click(self, **event_args):
        self._show_panel(self.inventory_panel)

    @handle("services_tab", "click")
    def services_tab_click(self, **event_args):
        self._show_panel(self.services_panel)

    @handle("therapists_tab", "click")
    def therapists_tab_click(self, **event_args):
        self._show_panel(self.therapists_panel)

    @handle("clients_tab", "click")
    def clients_tab_click(self, **event_args):
        self._show_panel(self.clients_panel)

    @handle("consultations_tab", "click")
    def consultations_tab_click(self, **event_args):
        self._show_panel(self.consultations_panel)

    @handle("ratings_tab", "click")
    def ratings_tab_click(self, **event_args):
        self._show_panel(self.ratings_panel)

    @handle("sales_tab", "click")
    def sales_tab_click(self, **event_args):
        self._show_panel(self.sales_panel)

    @handle("bar_tab", "click")
    def bar_tab_click(self, **event_args):
        self._show_panel(self.bar_panel)

    @handle("website_tab", "click")
    def website_tab_click(self, **event_args):
        self._show_panel(self.website_panel)

    @handle("attendance_tab", "click")
    def attendance_tab_click(self, **event_args):
        self._show_panel(self.attendance_panel)

    @handle("bills_tab", "click")
    def bills_tab_click(self, **event_args):
        self._show_panel(self.bills_panel)

    @handle("petty_cash_tab", "click")
    def petty_cash_tab_click(self, **event_args):
        self._show_panel(self.petty_cash_panel)

    @handle("suppliers_tab", "click")
    def suppliers_tab_click(self, **event_args):
        self._show_panel(self.suppliers_panel)

    @handle("support_services_tab", "click")
    def support_services_tab_click(self, **event_args):
        self._show_panel(self.support_services_panel)

    @handle("marketing_tab", "click")
    def marketing_tab_click(self, **event_args):
        self._show_panel(self.marketing_panel)

    @handle("bonuses_tab", "click")
    def bonuses_tab_click(self, **event_args):
        self._show_panel(self.bonuses_panel)

    @handle("consultation_questions_tab", "click")
    def consultation_questions_tab_click(self, **event_args):
        self._show_panel(self.consultation_questions_panel)

    @handle("service_edit_dropdown", "change")
    def service_edit_dropdown_change(self, **event_args):
        self._load_service_editor()

    @handle("inventory_edit_dropdown", "change")
    def inventory_edit_dropdown_change(self, **event_args):
        self._load_inventory_editor()

    @handle("bar_product_edit_dropdown", "change")
    def bar_product_edit_dropdown_change(self, **event_args):
        self._load_bar_product_editor()

    @handle("supplier_edit_dropdown", "change")
    def supplier_edit_dropdown_change(self, **event_args):
        self._load_supplier_editor()

    @handle("support_edit_dropdown", "change")
    def support_edit_dropdown_change(self, **event_args):
        self._load_support_service_editor()

    @handle("consultation_question_edit_dropdown", "change")
    def consultation_question_edit_dropdown_change(self, **event_args):
        self._load_consultation_question_editor()

    @handle("site_logo_loader", "change")
    def site_logo_loader_change(self, file, **event_args):
        if file is not None:
            self.site_logo_preview.source = file

    @handle("site_shop_latitude", "change")
    def site_shop_latitude_change(self, **event_args):
        self._refresh_shop_map_preview()

    @handle("site_shop_longitude", "change")
    def site_shop_longitude_change(self, **event_args):
        self._refresh_shop_map_preview()

    @handle("therapist_employee", "change")
    def therapist_employee_change(self, **event_args):
        self._load_therapist_profile()

    @handle("crm_client_dropdown", "change")
    def crm_client_dropdown_change(self, **event_args):
        self._load_crm_notes()

    @handle("payment_invoice_dropdown", "change")
    def payment_invoice_dropdown_change(self, **event_args):
        self._load_payment_amount()

    @handle("marketing_channel", "change")
    def marketing_channel_change(self, **event_args):
        self._refresh_marketing_clients()

    @handle("refresh_sales_button", "click")
    def refresh_sales_button_click(self, **event_args):
        self._refresh_sales_report()

    @handle("sign_out_button", "click")
    def sign_out_button_click(self, **event_args):
        anvil.users.logout()
        open_form("PublicHome")

    @handle("save_website_button", "click")
    def save_website_button_click(self, **event_args):
        settings = {
            key: getattr(self, component_name).text or ""
            for key, component_name in self._site_text_fields.items()
        }
        settings["travel_fee"] = self.site_travel_fee.text
        settings["advance_days"] = self.site_advance_days.text
        settings["shop_latitude"] = self.site_shop_latitude.text
        settings["shop_longitude"] = self.site_shop_longitude.text
        settings["booking_slots"] = self.site_booking_slots.text
        result = anvil.server.call("save_site_settings", settings, self.site_logo_loader.file)
        self.website_feedback.text = result["message"]
        self.website_feedback.role = "dashboard-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.site_logo_loader.clear()
            self._load_data()
            self._show_panel(self.website_panel)

    @handle("send_invoice_email_button", "click")
    def send_invoice_email_button_click(self, **event_args):
        result = anvil.server.call(
            "send_booking_invoice",
            self.invoice_booking_dropdown.selected_value,
            "email",
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.invoices_panel)

    @handle("send_invoice_sms_button", "click")
    def send_invoice_sms_button_click(self, **event_args):
        result = anvil.server.call(
            "send_booking_invoice",
            self.invoice_booking_dropdown.selected_value,
            "sms",
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.invoices_panel)

    @handle("record_payment_button", "click")
    def record_payment_button_click(self, **event_args):
        result = anvil.server.call(
            "record_invoice_payment",
            self.payment_invoice_dropdown.selected_value,
            self.payment_amount_input.text,
            self.payment_method_input.selected_value,
            self.payment_reference_input.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.payment_reference_input.text = ""
            self._load_data()
            self._show_panel(self.payments_panel)

    @handle("add_attendance_button", "click")
    def add_attendance_button_click(self, **event_args):
        result = anvil.server.call(
            "add_attendance_record",
            self.attendance_employee.selected_value,
            self.attendance_date.date,
            self.attendance_hours.text,
            self.attendance_overtime.text or "0",
            self.attendance_notes.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.attendance_hours.text = ""
            self.attendance_overtime.text = ""
            self.attendance_notes.text = ""
            self._load_data()
            self._show_panel(self.attendance_panel)

    @handle("add_staff_bonus_button", "click")
    def add_staff_bonus_button_click(self, **event_args):
        result = anvil.server.call(
            "add_staff_bonus",
            self.bonus_employee.selected_value,
            self.bonus_period.date,
            self.bonus_amount.text,
            self.bonus_reason.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.bonus_amount.text = ""
            self.bonus_reason.text = ""
            self._load_data()
            self._show_panel(self.bonuses_panel)

    @handle("add_utility_bill_button", "click")
    def add_utility_bill_button_click(self, **event_args):
        result = anvil.server.call(
            "add_utility_bill",
            self.bill_category.selected_value,
            self.bill_vendor.text,
            self.bill_description.text,
            self.bill_amount.text,
            self.bill_date.date,
            self.bill_due_date.date,
            self.bill_photo_loader.file,
        )
        self._show_message(result)
        if result["ok"]:
            self.bill_vendor.text = ""
            self.bill_description.text = ""
            self.bill_amount.text = ""
            self.bill_photo_loader.clear()
            self._load_data()
            self._show_panel(self.bills_panel)

    @handle("add_petty_cash_button", "click")
    def add_petty_cash_button_click(self, **event_args):
        result = anvil.server.call(
            "add_petty_cash_entry",
            self.petty_cash_category.selected_value,
            self.petty_cash_description.text,
            self.petty_cash_amount.text,
            self.petty_cash_method.selected_value,
            self.petty_cash_date.date,
        )
        self._show_message(result)
        if result["ok"]:
            self.petty_cash_description.text = ""
            self.petty_cash_amount.text = ""
            self._load_data()
            self._show_panel(self.petty_cash_panel)

    @handle("add_supplier_button", "click")
    def add_supplier_button_click(self, **event_args):
        result = anvil.server.call(
            "add_supplier",
            self.supplier_name.text,
            self.supplier_category.text,
            self.supplier_products.text,
            self.supplier_price.text,
            self.supplier_contact_name.text,
            self.supplier_contact.text,
            self.supplier_notes.text,
        )
        self._show_message(result)
        if result["ok"]:
            for field in (self.supplier_name, self.supplier_category, self.supplier_products, self.supplier_price,
                          self.supplier_contact_name, self.supplier_contact, self.supplier_notes):
                field.text = ""
            self._load_data()
            self._show_panel(self.suppliers_panel)

    @handle("save_supplier_button", "click")
    def save_supplier_button_click(self, **event_args):
        result = anvil.server.call(
            "update_supplier",
            self.supplier_edit_dropdown.selected_value,
            self.supplier_name.text,
            self.supplier_category.text,
            self.supplier_products.text,
            self.supplier_price.text,
            self.supplier_contact_name.text,
            self.supplier_contact.text,
            self.supplier_notes.text,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.suppliers_panel)

    @handle("add_support_service_button", "click")
    def add_support_service_button_click(self, **event_args):
        result = anvil.server.call(
            "add_support_service",
            self.support_service_type.selected_value,
            self.support_provider.text,
            self.support_contact.text,
            self.support_request_date.date,
            self.support_amount.text or "0",
            self.support_status.selected_value,
            self.support_description.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.support_provider.text = ""
            self.support_contact.text = ""
            self.support_amount.text = ""
            self.support_description.text = ""
            self._load_data()
            self._show_panel(self.support_services_panel)

    @handle("save_support_service_button", "click")
    def save_support_service_button_click(self, **event_args):
        result = anvil.server.call(
            "update_support_service",
            self.support_edit_dropdown.selected_value,
            self.support_service_type.selected_value,
            self.support_provider.text,
            self.support_contact.text,
            self.support_request_date.date,
            self.support_amount.text or "0",
            self.support_status.selected_value,
            self.support_description.text,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.support_services_panel)

    @handle("send_marketing_button", "click")
    def send_marketing_button_click(self, **event_args):
        result = anvil.server.call(
            "send_client_marketing_message",
            self.marketing_client.selected_value,
            self.marketing_type.selected_value,
            self.marketing_channel.selected_value,
            self.marketing_subject.text,
            self.marketing_content.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.marketing_subject.text = ""
            self.marketing_content.text = ""
            self._load_data()
            self._show_panel(self.marketing_panel)

    @handle("add_consultation_question_button", "click")
    def add_consultation_question_button_click(self, **event_args):
        result = anvil.server.call(
            "save_consultation_question",
            None,
            self.consultation_question_text.text,
            self.consultation_question_required.checked,
            self.consultation_question_active.checked,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.consultation_questions_panel)

    @handle("save_consultation_question_button", "click")
    def save_consultation_question_button_click(self, **event_args):
        result = anvil.server.call(
            "save_consultation_question",
            self.consultation_question_edit_dropdown.selected_value,
            self.consultation_question_text.text,
            self.consultation_question_required.checked,
            self.consultation_question_active.checked,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.consultation_questions_panel)

    @handle("save_inventory_item_button", "click")
    def save_inventory_item_button_click(self, **event_args):
        result = anvil.server.call(
            "update_inventory_item",
            self.inventory_edit_dropdown.selected_value,
            self.inventory_name.text,
            self.inventory_category.text,
            self.inventory_quantity.text,
            self.inventory_unit.text,
            self.inventory_reorder.text,
            self.inventory_cost.text,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.inventory_panel)

    @handle("save_service_button", "click")
    def save_service_button_click(self, **event_args):
        if not self.service_duration_input.selected_value or not self.service_mode_input.selected_value:
            self._show_message({"ok": False, "message": "Choose a duration and service mode."})
            return
        result = anvil.server.call(
            "update_service",
            self.service_edit_dropdown.selected_value,
            self.service_name_input.text,
            self.service_description_input.text,
            self.service_duration_input.selected_value,
            self.service_price_input.text,
            self.service_mode_input.selected_value,
            self.service_active_input.checked,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.services_panel)

    @handle("save_bar_product_button", "click")
    def save_bar_product_button_click(self, **event_args):
        result = anvil.server.call(
            "update_bar_product",
            self.bar_product_edit_dropdown.selected_value,
            self.bar_product_name.text,
            self.bar_product_category.text,
            self.bar_product_price.text,
            self.bar_product_quantity.text,
            self.bar_product_reorder.text,
            self.bar_product_active_input.checked,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.bar_panel)

    @handle("save_therapist_button", "click")
    def save_therapist_button_click(self, **event_args):
        result = anvil.server.call(
            "save_therapist_profile",
            self.therapist_employee.selected_value,
            self.therapist_bio.text,
            self.therapist_specialties.text,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.therapists_panel)

    @handle("save_crm_notes_button", "click")
    def save_crm_notes_button_click(self, **event_args):
        result = anvil.server.call(
            "update_client_profile",
            self.crm_client_dropdown.selected_value,
            self.crm_name_input.text,
            self.crm_phone_input.text,
            self.crm_notes_input.text,
        )
        self._show_message(result)
        if result["ok"]:
            self._load_data()
            self._show_panel(self.clients_panel)

    @handle("add_bar_product_button", "click")
    def add_bar_product_button_click(self, **event_args):
        result = anvil.server.call(
            "add_bar_product",
            self.bar_product_name.text,
            self.bar_product_category.text,
            self.bar_product_price.text,
            self.bar_product_quantity.text or "0",
            self.bar_product_reorder.text or "0",
        )
        self._show_message(result)
        if result["ok"]:
            self.bar_product_name.text = ""
            self.bar_product_category.text = ""
            self.bar_product_price.text = ""
            self.bar_product_quantity.text = ""
            self.bar_product_reorder.text = ""
            self._load_data()
            self._show_panel(self.bar_panel)

    @handle("record_bar_sale_button", "click")
    def record_bar_sale_button_click(self, **event_args):
        result = anvil.server.call(
            "record_bar_sale",
            self.bar_sale_product.selected_value,
            self.bar_sale_quantity.text,
            self.bar_sale_customer.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.bar_sale_quantity.text = ""
            self._load_data()
            self._show_panel(self.bar_panel)

    @handle("restock_bar_button", "click")
    def restock_bar_button_click(self, **event_args):
        result = anvil.server.call(
            "restock_bar_product",
            self.bar_sale_product.selected_value,
            self.bar_sale_quantity.text,
        )
        self._show_message(result)
        if result["ok"]:
            self.bar_sale_quantity.text = ""
            self._load_data()
            self._show_panel(self.bar_panel)

    @handle("create_payroll_button", "click")
    def create_payroll_button_click(self, **event_args):
        employee_email = self.payroll_employee.selected_value
        period_start = self.payroll_period.date
        hours = self.payroll_hours.text
        overtime_hours = self.payroll_overtime.text or "0"
        if not employee_email or not period_start or not hours:
            self._show_message({"ok": False, "message": "Choose a team member, period start, and regular hours."})
            return
        result = anvil.server.call("add_payroll_record", employee_email, period_start, hours, overtime_hours)
        self._show_message(result)
        if result["ok"]:
            self.payroll_hours.text = ""
            self.payroll_overtime.text = ""
            self._load_data()
            self._show_panel(self.payroll_panel)

    @handle("add_inventory_button", "click")
    def add_inventory_button_click(self, **event_args):
        values = [self.inventory_quantity.text or "0", self.inventory_reorder.text or "0", self.inventory_cost.text or "0"]
        result = anvil.server.call(
            "add_inventory_item",
            self.inventory_name.text,
            self.inventory_category.text,
            values[0],
            self.inventory_unit.text,
            values[1],
            values[2],
        )
        self._show_message(result)
        if result["ok"]:
            self.inventory_name.text = ""
            self.inventory_category.text = ""
            self.inventory_quantity.text = ""
            self.inventory_unit.text = ""
            self.inventory_reorder.text = ""
            self.inventory_cost.text = ""
            self._load_data()
            self._show_panel(self.inventory_panel)

    @handle("add_service_button", "click")
    def add_service_button_click(self, **event_args):
        if not self.service_duration_input.selected_value or not self.service_mode_input.selected_value:
            self._show_message({"ok": False, "message": "Choose a duration and service mode."})
            return
        result = anvil.server.call(
            "add_service",
            self.service_name_input.text,
            self.service_description_input.text,
            self.service_duration_input.selected_value,
            self.service_price_input.text,
            self.service_mode_input.selected_value,
        )
        self._show_message(result)
        if result["ok"]:
            self.service_name_input.text = ""
            self.service_description_input.text = ""
            self.service_price_input.text = ""
            self._load_data()
            self._show_panel(self.services_panel)
