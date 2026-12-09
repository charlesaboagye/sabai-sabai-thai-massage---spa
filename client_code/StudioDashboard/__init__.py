from datetime import date

import anvil.server
import anvil.users
from anvil import handle, open_form
from ._anvil_designer import StudioDashboardTemplate


class StudioDashboard(StudioDashboardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        self._panels = [
            self.overview_panel,
            self.bookings_panel,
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
        ]
        today = date.today()
        self.payroll_period.date = today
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
        self.staff_panel.items = staff
        self.staff_empty_label.visible = not bool(staff)
        self.payroll_records_panel.items = payroll
        self.payroll_empty_label.visible = not bool(payroll)
        self.inventory_items_panel.items = inventory
        self.inventory_empty_label.visible = not bool(inventory)
        self.service_list_panel.items = services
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
        ]
        self.payroll_employee.items = [
            ("{} · {}".format(member["full_name"], member["email"]), member["email"])
            for member in staff
            if member["role"] in ("manager", "therapist", "receptionist")
        ]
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
        self.team_tab.visible = data["role"] == "owner"
        self.payroll_tab.visible = is_manager
        self.services_tab.visible = is_manager
        self.inventory_tab.visible = data["can_inventory"]
        self.therapists_tab.visible = data["role"] == "owner"
        self.clients_tab.visible = data["can_clients"]
        self.consultations_tab.visible = data["can_consultations"]
        self.ratings_tab.visible = is_manager
        self.sales_tab.visible = is_manager
        self.bar_tab.visible = data["can_inventory"]
        self.stat_team.visible = is_manager
        self.dashboard_feedback.text = ""
        self._show_panel(self.overview_panel)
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
        self.crm_notes_input.text = client["notes"] if client else ""

    def _load_therapist_profile(self):
        email = self.therapist_employee.selected_value
        profile = next(
            (item for item in self.data["therapist_profiles"] if item["user_email"] == email),
            None,
        )
        self.therapist_bio.text = profile["bio"] if profile else ""
        self.therapist_specialties.text = ", ".join(profile["specialties"]) if profile else ""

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

    @handle("therapist_employee", "change")
    def therapist_employee_change(self, **event_args):
        self._load_therapist_profile()

    @handle("crm_client_dropdown", "change")
    def crm_client_dropdown_change(self, **event_args):
        self._load_crm_notes()

    @handle("refresh_sales_button", "click")
    def refresh_sales_button_click(self, **event_args):
        self._refresh_sales_report()

    @handle("sign_out_button", "click")
    def sign_out_button_click(self, **event_args):
        anvil.users.logout()
        open_form("PublicHome")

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
            "update_client_notes",
            self.crm_client_dropdown.selected_value,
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
        if not employee_email or not period_start or not hours:
            self._show_message({"ok": False, "message": "Choose a team member, period start, and hours."})
            return
        result = anvil.server.call("add_payroll_record", employee_email, period_start, hours)
        self._show_message(result)
        if result["ok"]:
            self.payroll_hours.text = ""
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
