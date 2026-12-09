from ._anvil_designer import ServiceCardTemplate


class ServiceCard(ServiceCardTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
