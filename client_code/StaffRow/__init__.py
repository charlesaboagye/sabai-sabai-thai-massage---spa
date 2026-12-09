import anvil.server
from anvil import handle
from ._anvil_designer import StaffRowTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class StaffRow(StaffRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        self.member_name_input.text = self.item["full_name"]
        self.member_rate_input.text = "{:.2f}".format(self.item["pay_rate"])
        self.member_role_input.items = [
            ("Admin · full dashboard access", "admin"),
            ("Owner · full dashboard access", "owner"),
            ("Manager", "manager"),
            ("Therapist", "therapist"),
            ("Receptionist", "receptionist"),
        ]
        self.member_role_input.selected_value = self.item["role"]

    @handle("save_member_button", "click")
    def save_member_button_click(self, **event_args):
        result = anvil.server.call(
            "update_staff_profile",
            self.item["id"],
            self.member_role_input.selected_value,
            self.member_name_input.text,
            self.member_rate_input.text,
        )
        self.row_feedback.text = result["message"]
        self.row_feedback.role = "row-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.item["full_name"] = self.member_name_input.text
            self.item["role"] = self.member_role_input.selected_value
            self.member_name_label.text = self.member_name_input.text
