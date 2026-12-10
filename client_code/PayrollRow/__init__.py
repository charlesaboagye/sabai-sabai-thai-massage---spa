import anvil.server
from anvil import handle
from ._anvil_designer import PayrollRowTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class PayrollRow(PayrollRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        self._set_button()

    def _set_button(self):
        self.payroll_status_button.visible = self.item.get("can_manage", False)
        self.payroll_status_button.text = "Mark paid" if self.item["status"] == "draft" else "Reopen draft"

    @handle("payroll_status_button", "click")
    def payroll_status_button_click(self, **event_args):
        next_status = "paid" if self.item["status"] == "draft" else "draft"
        result = anvil.server.call("update_payroll_status", self.item["id"], next_status)
        self.row_feedback.text = result["message"]
        self.row_feedback.role = "row-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.item["status"] = next_status
            self.payroll_status_button.text = "Mark paid" if next_status == "draft" else "Reopen draft"
