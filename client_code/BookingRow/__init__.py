import anvil.server
from anvil import handle
from ._anvil_designer import BookingRowTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class BookingRow(BookingRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        role = self.item.get("user_role", "therapist")
        if role == "therapist":
            statuses = ("confirmed", "completed")
        else:
            statuses = ("pending", "confirmed", "completed", "cancelled")
        self.status_picker.items = [(status.title(), status) for status in statuses]
        current_status = self.item.get("status", "pending")
        self.status_picker.selected_value = current_status if current_status in statuses else statuses[0]
        if role == "therapist" and current_status not in statuses:
            self.status_picker.enabled = False
            self.save_status_button.enabled = False

    @handle("save_status_button", "click")
    def save_status_button_click(self, **event_args):
        result = anvil.server.call(
            "update_booking_status",
            self.item["id"],
            self.status_picker.selected_value,
        )
        self.row_feedback.text = result["message"]
        self.row_feedback.role = "row-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.item["status"] = self.status_picker.selected_value
            self.status_label.text = self.status_picker.selected_value
