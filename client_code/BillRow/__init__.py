from ._anvil_designer import BillRowTemplate


class BillRow(BillRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
