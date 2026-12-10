from datetime import date, timedelta

import anvil.server
import anvil.users
from anvil import handle, open_form
from ._anvil_designer import PublicHomeTemplate
import stripe.checkout
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive
from anvil.google.drive import app_files


class PublicHome(PublicHomeTemplate):
    def __init__(self, **properties):
        super().__init__(**properties)
        site = anvil.server.call("get_public_site_settings")
        settings = site["settings"]
        self.site_settings = settings
        self.brand_title.text = settings["brand_title"]
        self.hero_eyebrow.text = settings["hero_eyebrow"]
        self.hero_title.text = settings["hero_title"]
        self.hero_lede.text = settings["hero_lede"]
        self.hero_note.text = settings["hero_note"]
        self.intro_heading.text = settings["intro_heading"]
        self.intro_copy.text = settings["intro_copy"]
        self.services_eyebrow.text = settings["services_eyebrow"]
        self.services_title.text = settings["services_title"]
        self.services_description.text = settings["services_description"]
        self.incall_title.text = settings["incall_title"]
        self.incall_description.text = settings["incall_description"]
        self.outcall_title.text = settings["outcall_title"]
        self.outcall_description.text = settings["outcall_description"]
        self.therapists_eyebrow.text = settings["therapists_eyebrow"]
        self.therapists_title.text = settings["therapists_title"]
        self.therapists_description.text = settings["therapists_description"]
        self.booking_eyebrow.text = settings["booking_eyebrow"]
        self.booking_title.text = settings["booking_title"]
        self.booking_description.text = settings["booking_description"]
        self.travel_fee_note.text = "Out-Call sessions include a ${:,.2f} travel fee.".format(settings["travel_fee"])
        self.booking_notice.text = settings["booking_notice"]
        self.consultation_eyebrow.text = settings["consultation_eyebrow"]
        self.consultation_title.text = settings["consultation_title"]
        self.consultation_description.text = settings["consultation_description"]
        self.rating_eyebrow.text = settings["rating_eyebrow"]
        self.rating_title.text = settings["rating_title"]
        self.rating_description.text = settings["rating_description"]
        self.footer_brand.text = settings["brand_title"]
        self.footer_tagline.text = settings["footer_tagline"]
        self.footer_contact.text = " · ".join(
            value for value in (settings["contact_phone"], settings["contact_email"], settings["contact_address"])
            if value
        )
        self.site_logo_image.source = site["logo"] or "_/theme/SABAI SABAI LOGO.jpg"
        latitude = settings["shop_latitude"]
        longitude = settings["shop_longitude"]
        self.dom_nodes["shop_location_map"].src = (
            "https://www.openstreetmap.org/export/embed.html?bbox=-3.50,4.40,1.30,11.30&layer=mapnik&marker={:.6f},{:.6f}"
        ).format(latitude, longitude)
        self.services = anvil.server.call("get_public_services")
        self.therapists = anvil.server.call("get_public_therapists")
        self.consultation_questions = anvil.server.call("get_public_consultation_questions")
        self.custom_consultation_questions.items = [{
            "id": question["id"],
            "label": question["question"] + (" · Required" if question["required"] else " · Optional"),
            "answer": "",
        } for question in self.consultation_questions]
        self.services_panel.items = self.services
        self.therapists_panel.items = self.therapists
        self.therapist_dropdown.items = [
            ("{} · {}".format(item["display_name"], item["detail"]), item["id"])
            for item in self.therapists
        ]
        if self.therapists:
            self.therapist_dropdown.selected_value = self.therapists[0]["id"]
        self.therapist_empty_label.visible = not bool(self.therapists)
        self.service_dropdown.items = [
            ("{} · {} min · ${:,.0f}".format(item["name"], item["duration_minutes"], item["price"]), item["id"])
            for item in self.services
        ]
        if self.services:
            self.service_dropdown.selected_value = self.services[0]["id"]
        self._update_mode_options()
        self.booking_date.date = date.today() + timedelta(days=1)
        self.booking_date.min_date = date.today() + timedelta(days=1)
        self.booking_date.max_date = date.today() + timedelta(days=settings["advance_days"])
        self.time_dropdown.items = []
        self.consultation_pressure.items = [
            ("Light", "Light"),
            ("Medium", "Medium"),
            ("Firm", "Firm"),
            ("Discuss first", "Discuss first"),
        ]
        self.consultation_pressure.selected_value = "Medium"
        self.rating_score.items = [(str(score) + " stars", score) for score in (5, 4, 3, 2, 1)]
        self.rating_score.selected_value = 5
        self._refresh_times()

    def _refresh_times(self):
        service_id = self.service_dropdown.selected_value
        therapist_id = self.therapist_dropdown.selected_value
        selected_date = self.booking_date.date
        if not service_id or not therapist_id or not selected_date:
            self.time_dropdown.items = []
            return
        slots = anvil.server.call("get_open_slots", selected_date, service_id, therapist_id)
        self.time_dropdown.items = [(self._format_time(slot), slot) for slot in slots]
        if slots:
            self.time_dropdown.selected_value = slots[0]

    def _update_mode_options(self):
        service_id = self.service_dropdown.selected_value
        service = next((item for item in self.services if item["id"] == service_id), None)
        modes = service["modes"] if service else []
        labels = {
            "In-Call": "In-Call · {} studio".format(self.site_settings["brand_title"]),
            "Out-Call": "Out-Call · Your location (+${:,.2f} travel)".format(self.site_settings["travel_fee"]),
        }
        self.mode_dropdown.items = [(labels[mode], mode) for mode in modes if mode in labels]
        if modes:
            current_mode = self.mode_dropdown.selected_value
            valid_modes = [mode for _, mode in self.mode_dropdown.items]
            self.mode_dropdown.selected_value = current_mode if current_mode in valid_modes else valid_modes[0]

    @staticmethod
    def _format_time(slot):
        hour, minute = [int(value) for value in slot.split(":")]
        suffix = "AM" if hour < 12 else "PM"
        display_hour = hour % 12 or 12
        return "{}:{:02d} {}".format(display_hour, minute, suffix)

    @handle("staff_login_button", "click")
    def staff_login_button_click(self, **event_args):
        if anvil.users.get_user() is None:
            anvil.users.login_with_form(show_signup_option=False)
        if anvil.users.get_user() is not None:
            open_form("StudioDashboard")

    @handle("service_dropdown", "change")
    def service_dropdown_change(self, **event_args):
        self._update_mode_options()
        self._refresh_times()

    @handle("booking_date", "change")
    def booking_date_change(self, **event_args):
        self._refresh_times()

    @handle("therapist_dropdown", "change")
    def therapist_dropdown_change(self, **event_args):
        self._refresh_times()

    @handle("submit_booking_button", "click")
    def submit_booking_button_click(self, **event_args):
        self.booking_feedback.text = ""
        service_id = self.service_dropdown.selected_value
        service_mode = self.mode_dropdown.selected_value
        therapist_id = self.therapist_dropdown.selected_value
        appointment_date = self.booking_date.date
        time_slot = self.time_dropdown.selected_value
        if not service_id or not service_mode or not therapist_id or not appointment_date or not time_slot:
            self.booking_feedback.text = "Choose a service, location, therapist, date, and available time."
            self.booking_feedback.role = "booking-error"
            return

        result = anvil.server.call(
            "submit_booking",
            service_id,
            service_mode,
            therapist_id,
            appointment_date,
            time_slot,
            self.customer_name.text,
            self.customer_email.text,
            self.customer_phone.text,
            self.customer_address.text,
            self.booking_notes.text,
            self.email_marketing_opt_in.checked,
            self.sms_marketing_opt_in.checked,
        )
        self.booking_feedback.text = result["message"]
        if result["ok"]:
            self.consultation_reference.text = result["reference"]
            self.rating_reference.text = result["reference"]
            self.booking_feedback.text += " Private reference: " + result["reference"]
        self.booking_feedback.role = "booking-success" if result["ok"] else "booking-error"
        if result["ok"]:
            self.customer_name.text = ""
            self.customer_email.text = ""
            self.customer_phone.text = ""
            self.customer_address.text = ""
            self.booking_notes.text = ""
            self.email_marketing_opt_in.checked = False
            self.sms_marketing_opt_in.checked = False
            self._refresh_times()

    @handle("submit_consultation_button", "click")
    def submit_consultation_button_click(self, **event_args):
        result = anvil.server.call(
            "submit_consultation",
            self.consultation_reference.text,
            self.consultation_goals.text,
            self.consultation_focus.text,
            self.consultation_pressure.selected_value,
            self.consultation_allergies.text,
            self.consultation_health_notes.text,
            self.consultation_consent.checked,
            [{"id": item["id"], "answer": item["answer"]} for item in self.custom_consultation_questions.items],
        )
        self.consultation_feedback.text = result["message"]
        self.consultation_feedback.role = "booking-success" if result["ok"] else "booking-error"

    @handle("submit_rating_button", "click")
    def submit_rating_button_click(self, **event_args):
        result = anvil.server.call(
            "submit_client_rating",
            self.rating_reference.text,
            self.rating_score.selected_value,
            self.rating_comment.text,
        )
        self.rating_feedback.text = result["message"]
        self.rating_feedback.role = "booking-success" if result["ok"] else "booking-error"
