from ._anvil_designer import ConsultationQuestionFieldTemplate


class ConsultationQuestionField(ConsultationQuestionFieldTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
