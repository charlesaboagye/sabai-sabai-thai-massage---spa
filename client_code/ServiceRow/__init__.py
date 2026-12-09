from ._anvil_designer import ServiceRowTemplate


class ServiceRow(ServiceRowTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
