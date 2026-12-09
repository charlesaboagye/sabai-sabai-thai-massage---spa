from ._anvil_designer import TherapistCardTemplate


class TherapistCard(TherapistCardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
