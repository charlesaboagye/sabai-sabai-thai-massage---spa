from ._anvil_designer import TherapistCardTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class TherapistCard(TherapistCardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
