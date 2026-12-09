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
        ]
        self._load_data()
        self.payroll_period.date = date.today()
        self.service_duration_input.items = [("30 minutes", 30), ("60 minutes", 60), ("90 minutes", 90), ("120 minutes", 120)]
        self.service_mode_input.items = [("Both locations", "Both"), ("In-Call only", "In-Call"), ("Out-Call only", "Out-Call")]
        self.service_duration_input.selected_value = 60
        self.service_mode_input.selected_value = "Both"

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
        self.staff_panel.items = staff
        self.staff_empty_label.visible = not bool(staff)
        self.payroll_records_panel.items = payroll
        self.payroll_empty_label.visible = not bool(payroll)
        self.inventory_items_panel.items = inventory
        self.inventory_empty_label.visible = not bool(inventory)
        self.service_list_panel.items = services
        self.payroll_employee.items = [
            ("{} · {}".format(member["full_name"], member["email"]), member["email"])
            for member in staff
            if member["role"] in ("manager", "therapist", "receptionist")
        ]

        is_manager = data["is_manager"]
        self.team_tab.visible = data["role"] == "owner"
        self.payroll_tab.visible = is_manager
        self.services_tab.visible = is_manager
        self.inventory_tab.visible = data["can_inventory"]
        self.stat_team.visible = is_manager
        self.dashboard_feedback.text = ""
        if not hasattr(self, "_panels"):
            self._panels = [
                self.overview_panel,
                self.bookings_panel,
                self.team_panel,
                self.payroll_panel,
                self.inventory_panel,
                self.services_panel,
            ]
        self._show_panel(self.overview_panel)

    def _show_panel(self, active_panel):
        for panel in self._panels:
            panel.visible = panel is active_panel

    def _show_message(self, result):
        self.dashboard_feedback.text = result["message"]
        self.dashboard_feedback.role = "dashboard-success" if result["ok"] else "booking-error"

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

    @handle("sign_out_button", "click")
    def sign_out_button_click(self, **event_args):
        anvil.users.logout()
        open_form("PublicHome")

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
