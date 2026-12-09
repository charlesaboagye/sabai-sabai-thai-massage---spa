from ._anvil_designer import ServiceCardTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class ServiceCard(ServiceCardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
