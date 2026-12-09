from ._anvil_designer import RecordRowTemplate


class RecordRow(RecordRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
