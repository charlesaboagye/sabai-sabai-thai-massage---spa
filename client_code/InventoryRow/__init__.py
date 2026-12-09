import anvil.server
from anvil import handle
from ._anvil_designer import InventoryRowTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class InventoryRow(InventoryRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        if self.item["low_stock"]:
            self.stock_state_label.role = ["status-chip", "low-stock-chip"]

    @handle("adjust_stock_button", "click")
    def adjust_stock_button_click(self, **event_args):
        raw_change = self.quantity_change_input.text
        result = anvil.server.call("adjust_inventory", self.item["id"], raw_change)
        self.row_feedback.text = result["message"]
        self.row_feedback.role = "row-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.item["quantity"] = result["quantity"]
            self.item["low_stock"] = self.item["quantity"] <= self.item["reorder_level"]
            self.item["stock_label"] = "LOW STOCK" if self.item["low_stock"] else "IN STOCK"
            self.item["inventory_detail"] = "{} {} · Reorder at {} {} · {}".format(
                self.item["quantity"],
                self.item["unit"],
                self.item["reorder_level"],
                self.item["unit"],
                self.item["category"],
            )
            self.inventory_detail_label.text = self.item["inventory_detail"]
            self.stock_state_label.text = self.item["stock_label"]
            self.stock_state_label.role = ["status-chip", "low-stock-chip"] if self.item["low_stock"] else "status-chip"
            self.quantity_change_input.text = ""
