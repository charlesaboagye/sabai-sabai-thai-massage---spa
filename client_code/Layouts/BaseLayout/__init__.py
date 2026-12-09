from ._anvil_designer import BaseLayoutTemplate
from anvil import *
import anvil.server


class BaseLayout(BaseLayoutTemplate):
  def __init__(self, **properties):
    super().__init__(**properties)
    site = anvil.server.call("get_public_site_settings")
    self.subtitle_text.text = site["settings"]["subtitle"]
