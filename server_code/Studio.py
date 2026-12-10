import anvil.stripe
import anvil.facebook.auth
import anvil.google.auth, anvil.google.drive, anvil.google.mail
from anvil.google.drive import app_files
from datetime import date, datetime, timedelta
import math
import json
import secrets
from typing import Any

from anvil import Media
import anvil.email
import anvil.http
import anvil.secrets
import anvil.server
import anvil.users
from anvil.tables import app_tables, in_transaction


IN_CALL = "In-Call"
OUT_CALL = "Out-Call"
DEFAULT_BOOKING_SLOTS = ["09:00", "11:00", "13:00", "15:00", "17:00"]
TRAVEL_FEE = 25.0
ADMIN_ROLES = ("owner", "admin")
MANAGER_ROLES = ADMIN_ROLES + ("manager",)
BOOKING_ROLES = MANAGER_ROLES + ("receptionist", "therapist")
INVENTORY_ROLES = MANAGER_ROLES + ("receptionist",)
ROLES = ADMIN_ROLES + ("manager", "therapist", "receptionist")
QUESTION_EDITOR_ROLES = ROLES
BOOKING_STATUSES = ("pending", "confirmed", "completed", "cancelled")

DEFAULT_SITE_SETTINGS: dict[str, Any] = {
    "brand_title": "SABAI SABAI THAI MASSAGE & SPA",
    "subtitle": "THAI MASSAGE & SPA · CARE THAT MEETS YOU HERE",
    "hero_eyebrow": "A slower kind of care",
    "hero_title": "Make room to\nfeel like yourself.",
    "hero_lede": "Thoughtful massage, tailored to the way you live. Settle into our quiet studio or let us bring the calm to you.",
    "hero_note": "Unhurried care. Experienced hands. Your pace.",
    "intro_heading": "THE SABAI SABAI WAY",
    "intro_copy": "Better days begin with a little space to breathe. We make every session personal, grounded, and easy to fit into real life.",
    "services_eyebrow": "Choose what you need",
    "services_title": "Care, at your pace.",
    "services_description": "Every session is shaped around you. Start with a favorite or let us help you find the right fit.",
    "incall_title": "Come in and exhale.",
    "incall_description": "Unplug in our welcoming treatment room. Your session, your quiet, your time.",
    "outcall_title": "We’ll meet you there.",
    "outcall_description": "Enjoy the same considered care in your home, hotel, or private space.",
    "therapists_eyebrow": "Meet your practitioners",
    "therapists_title": "Find your therapist.",
    "therapists_description": "Choose a practitioner who fits your needs. Online appointments are available with published therapist profiles.",
    "booking_eyebrow": "Your time starts here",
    "booking_title": "Book a moment\nfor yourself.",
    "booking_description": "Choose a treatment, where you’d like it, and a time that works. We’ll follow up to confirm your request.",
    "booking_notice": "No payment is taken online. Your appointment is confirmed by our team.",
    "consultation_eyebrow": "Prepare for your visit",
    "consultation_title": "Private consultation.",
    "consultation_description": "Use the private booking reference shown after you request a session. Only your studio manager and assigned therapist can review these answers.",
    "rating_eyebrow": "After your session",
    "rating_title": "Share a rating.",
    "rating_description": "Ratings are accepted after the studio marks your session complete.",
    "footer_tagline": "CARE THAT MEETS YOU HERE",
    "contact_email": "",
    "contact_phone": "",
    "contact_address": "",
    "shop_latitude": 5.6037,
    "shop_longitude": -0.1870,
    "travel_fee": TRAVEL_FEE,
    "advance_days": 90,
    "booking_slots": list(DEFAULT_BOOKING_SLOTS),
}

SITE_TEXT_LIMITS = {
    "brand_title": 80, "subtitle": 120, "hero_eyebrow": 100,
    "hero_title": 120, "hero_lede": 500, "hero_note": 160,
    "intro_heading": 100, "intro_copy": 500, "services_eyebrow": 100,
    "services_title": 120, "services_description": 500,
    "incall_title": 120, "incall_description": 500,
    "outcall_title": 120, "outcall_description": 500,
    "therapists_eyebrow": 100, "therapists_title": 120,
    "therapists_description": 500, "booking_eyebrow": 100,
    "booking_title": 120, "booking_description": 500,
    "booking_notice": 300, "consultation_eyebrow": 100,
    "consultation_title": 120, "consultation_description": 500,
    "rating_eyebrow": 100, "rating_title": 120,
    "rating_description": 500, "footer_tagline": 120,
    "contact_email": 254, "contact_phone": 40, "contact_address": 240,
}


def _site_settings_row() -> Any:
    return next(iter(app_tables.site_settings.search()), None)


def _site_configuration() -> tuple[dict[str, Any], Any]:
    row = _site_settings_row()
    config = dict(DEFAULT_SITE_SETTINGS)
    if row is not None:
        saved = row["config"] or {}
        config.update({key: value for key, value in saved.items() if key in DEFAULT_SITE_SETTINGS})
    logo = row["logo"] if row is not None else None
    return config, logo


def _booking_slots() -> list[str]:
    config, _ = _site_configuration()
    return list(config["booking_slots"])


@anvil.server.callable
def get_public_site_settings() -> dict[str, Any]:
    config, logo = _site_configuration()
    return {"settings": config, "logo": logo}


@anvil.server.callable(require_user=True)
def get_admin_site_settings() -> dict[str, Any]:
    if not _has_role(_profile(), ADMIN_ROLES):
        return {"ok": False, "message": "Only an admin or owner can edit website settings."}
    config, logo = _site_configuration()
    return {"ok": True, "settings": config, "logo": logo}


@anvil.server.callable(require_user=True)
def save_site_settings(settings: dict[str, Any], logo: Media | None = None) -> dict[str, Any]:
    if not _has_role(_profile(), ADMIN_ROLES):
        return {"ok": False, "message": "Only an admin or owner can edit website settings."}
    if not isinstance(settings, dict):
        return {"ok": False, "message": "Website settings were not received. Refresh and try again."}

    normalized = dict(DEFAULT_SITE_SETTINGS)
    for key, limit in SITE_TEXT_LIMITS.items():
        value = settings.get(key, DEFAULT_SITE_SETTINGS[key])
        if not isinstance(value, str):
            return {"ok": False, "message": "Check the website text fields and try again."}
        value = value.strip()
        if len(value) > limit:
            return {"ok": False, "message": "Keep each website text field under its character limit."}
        normalized[key] = value
    if not normalized["brand_title"]:
        return {"ok": False, "message": "The site name cannot be blank."}

    try:
        travel_fee = float(settings.get("travel_fee", TRAVEL_FEE))
        advance_days = int(settings.get("advance_days", 90))
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid travel fee and booking window."}
    if not math.isfinite(travel_fee) or travel_fee < 0 or travel_fee > 5000:
        return {"ok": False, "message": "Travel fee must be between $0 and $5,000."}
    if advance_days < 1 or advance_days > 365:
        return {"ok": False, "message": "Online bookings can be open from 1 to 365 days ahead."}
    slots_text = settings.get("booking_slots", "")
    if not isinstance(slots_text, str):
        return {"ok": False, "message": "Enter booking times separated by commas."}
    slots = sorted({slot.strip() for slot in slots_text.split(",") if slot.strip()})
    if not slots:
        return {"ok": False, "message": "Add at least one available booking time."}
    for slot in slots:
        parts = slot.split(":")
        if len(parts) != 2 or not all(part.isdigit() for part in parts):
            return {"ok": False, "message": "Use 24-hour times such as 09:00, 13:30."}
        hour, minute = int(parts[0]), int(parts[1])
        if hour < 8 or hour > 21 or minute not in (0, 30) or len(parts[0]) != 2 or len(parts[1]) != 2:
            return {"ok": False, "message": "Booking times must use 30-minute steps between 08:00 and 21:30."}
    normalized["travel_fee"] = round(travel_fee, 2)
    normalized["advance_days"] = advance_days
    normalized["booking_slots"] = slots
    try:
        shop_latitude = float(settings.get("shop_latitude", DEFAULT_SITE_SETTINGS["shop_latitude"]))
        shop_longitude = float(settings.get("shop_longitude", DEFAULT_SITE_SETTINGS["shop_longitude"]))
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid shop coordinates for Ghana."}
    if (
        not math.isfinite(shop_latitude)
        or not math.isfinite(shop_longitude)
        or not 4.5 <= shop_latitude <= 11.5
        or not -3.5 <= shop_longitude <= 1.5
    ):
        return {"ok": False, "message": "Choose shop coordinates within Ghana."}
    normalized["shop_latitude"] = round(shop_latitude, 6)
    normalized["shop_longitude"] = round(shop_longitude, 6)

    if logo is not None:
        if not logo.content_type.startswith("image/"):
            return {"ok": False, "message": "Choose an image file for the site logo."}
        if logo.length > 5 * 1024 * 1024:
            return {"ok": False, "message": "Choose a logo image under 5 MB."}

    row = _site_settings_row()
    if row is None:
        app_tables.site_settings.add_row(config=normalized, logo=logo)
    elif logo is None:
        row.update(config=normalized)
    else:
        row.update(config=normalized, logo=logo)
    return {"ok": True, "message": "Website settings saved."}


@in_transaction
def _seed_services() -> None:
    if len(app_tables.services.search()) > 0:
        return

    app_tables.services.add_rows([
        {
            "name": "Restorative Swedish",
            "description": "A calming full-body massage to ease tension and help you reset.",
            "duration_minutes": 60,
            "price": 95.0,
            "modes": [IN_CALL, OUT_CALL],
            "active": True,
        },
        {
            "name": "Deep Tissue",
            "description": "Focused, firm-pressure work for stubborn knots and tired muscles.",
            "duration_minutes": 60,
            "price": 115.0,
            "modes": [IN_CALL, OUT_CALL],
            "active": True,
        },
        {
            "name": "Therapeutic Reset",
            "description": "A longer session tailored to your goals and areas of concern.",
            "duration_minutes": 90,
            "price": 155.0,
            "modes": [IN_CALL, OUT_CALL],
            "active": True,
        },
    ])


def _profile() -> Any:
    user = anvil.users.get_user()
    if user is None:
        return None

    if not user.get("role"):
        if (
            len(app_tables.users.search(role="owner")) == 0
            and len(app_tables.users.search(role="admin")) == 0
        ):
            role = "admin"
        else:
            role = "therapist"
        user.update(
            role=role,
            full_name=user.get("full_name") or user["email"].split("@")[0],
            pay_rate=user.get("pay_rate") or 0.0,
        )
    return user


def _money(value: Any) -> float:
    return round(float(value or 0), 2)


def _service_record(row: Any) -> dict[str, Any]:
    duration = int(row["duration_minutes"] or 60)
    price = _money(row["price"])
    modes = list(row["modes"] or [IN_CALL, OUT_CALL])
    return {
        "id": row.get_id(),
        "name": row["name"],
        "description": row["description"] or "",
        "duration_minutes": duration,
        "duration_label": "{} MIN SESSION".format(duration),
        "price": price,
        "price_label": "${:,.0f}".format(price),
        "modes": modes,
        "modes_label": " · ".join(modes),
        "active": bool(row["active"]),
    }


def _booking_record(row: Any) -> dict[str, Any]:
    appointment_date = row["appointment_date"]
    date_label = appointment_date.strftime("%a, %b %d") if appointment_date else ""
    duration = int(row["duration_minutes"] or 60)
    mode = row["service_mode"]
    price = _money(row["price"])
    return {
        "id": row.get_id(),
        "customer_name": row["customer_name"],
        "customer_email": row["customer_email"],
        "customer_phone": row["customer_phone"],
        "customer_address": row.get("customer_address") or "",
        "therapist_profile_id": row.get("therapist_profile_id") or "",
        "therapist_name": row.get("therapist_name") or "Therapist to be assigned",
        "service_name": row["service_name"],
        "service_mode": row["service_mode"],
        "appointment_date": row["appointment_date"],
        "date_label": date_label,
        "time_slot": row["time_slot"],
        "duration_minutes": duration,
        "price": price,
        "summary": "{} · {} · {} · with {} · {} min · USD {:,.0f}".format(
            row["service_name"],
            mode,
            date_label,
            row.get("therapist_name") or "Therapist to be assigned",
            duration,
            price,
        ),
        "contact": "{} · {}{}".format(
            row["customer_email"],
            row["customer_phone"],
            " · " + (row.get("customer_address") or "") if mode == OUT_CALL else "",
        ),
        "notes": row["notes"] or "",
        "notes_label": row["notes"] or "No client note",
        "status": row["status"],
    }


def _minute_of_day(slot: str) -> int | None:
    if not isinstance(slot, str) or len(slot) != 5 or slot[2] != ":":
        return None
    try:
        hour = int(slot[:2])
        minute = int(slot[3:])
    except ValueError:
        return None
    if hour < 0 or hour > 23 or minute not in (0, 30):
        return None
    return hour * 60 + minute


def _slot_is_open(
    appointment_date: date,
    slot: str,
    duration: int,
    therapist_profile_id: str,
) -> bool:
    start = _minute_of_day(slot)
    if start is None:
        return False
    end = start + duration
    for booking in app_tables.bookings.search(appointment_date=appointment_date):
        if booking["status"] == "cancelled":
            continue
        booked_therapist_id = booking.get("therapist_profile_id") or ""
        if booked_therapist_id and booked_therapist_id != therapist_profile_id:
            continue
        booked_start = _minute_of_day(booking["time_slot"])
        if booked_start is None:
            continue
        booked_end = booked_start + int(booking["duration_minutes"] or 60)
        if start < booked_end and booked_start < end:
            return False
    return True


@in_transaction
def _reserve_booking(
    service_id: str,
    service_name: str,
    service_mode: str,
    therapist_profile_id: str,
    therapist_name: str,
    duration: int,
    price: float,
    appointment_date: date,
    time_slot: str,
    customer_name: str,
    customer_email: str,
    customer_phone: str,
    customer_address: str,
    notes: str,
) -> str | None:
    if not _slot_is_open(appointment_date, time_slot, duration, therapist_profile_id):
        return None
    client_reference = secrets.token_urlsafe(32)
    app_tables.bookings.add_row(
        service_id=service_id,
        service_name=service_name,
        service_mode=service_mode,
        therapist_profile_id=therapist_profile_id,
        therapist_name=therapist_name,
        duration_minutes=duration,
        price=price,
        appointment_date=appointment_date,
        time_slot=time_slot,
        customer_name=customer_name,
        customer_email=customer_email,
        customer_phone=customer_phone,
        customer_address=customer_address,
        notes=notes,
        status="pending",
        created_at=datetime.now(),
        client_reference=client_reference,
    )
    _upsert_crm_client(customer_email, customer_name, customer_phone)
    return client_reference


def _upsert_crm_client(email: str, full_name: str, phone: str) -> None:
    row = app_tables.crm_clients.get(email=email)
    if row is None:
        app_tables.crm_clients.add_row(
            email=email,
            full_name=full_name,
            phone=phone,
            notes="",
            updated_at=datetime.now(),
        )
        return
    row.update(full_name=full_name, phone=phone, updated_at=datetime.now())


def _therapist_record(row: Any) -> dict[str, Any]:
    specialties = list(row["specialties"] or [])
    return {
        "id": row.get_id(),
        "title": row["display_name"],
        "display_name": row["display_name"],
        "bio": row["bio"] or "",
        "specialties": specialties,
        "detail": " · ".join(specialties) if specialties else "Massage therapist",
        "card_detail": "{}{}".format(
            " · ".join(specialties) if specialties else "Massage therapist",
            "\n" + (row["bio"] or "") if row["bio"] else "",
        ),
    }


def _has_role(user: Any, allowed: tuple[str, ...]) -> bool:
    return user is not None and user.get("role") in allowed


def _consultation_detail(row: Any) -> str:
    detail = "Goals: {} | Focus: {} | Pressure: {} | Allergies: {} | Health notes: {}".format(
        row["goals"] or "Not specified",
        row["focus_areas"] or "Not specified",
        row["pressure_preference"] or "Not specified",
        row["allergies"] or "None reported",
        row["health_notes"] or "None reported",
    )
    additional = row.get("custom_answers") or []
    if additional:
        detail += " | Additional answers: " + " · ".join(
            "{}: {}".format(item.get("question", "Question"), item.get("answer", ""))
            for item in additional
        )
    return detail


def _active_consultation_questions() -> list[Any]:
    return sorted(
        list(app_tables.consultation_questions.search(active=True)),
        key=lambda row: (int(row["sort_order"] or 0), str(row["question"] or "").lower()),
    )


@anvil.server.callable
def get_public_consultation_questions() -> list[dict[str, Any]]:
    return [{
        "id": str(row.get_id()),
        "question": row["question"],
        "required": bool(row["required"]),
    } for row in _active_consultation_questions()]


@anvil.server.callable
def get_public_services() -> list[dict[str, Any]]:
    _seed_services()
    rows = [row for row in app_tables.services.search(active=True)]
    return [_service_record(row) for row in rows]


@anvil.server.callable
def get_public_therapists() -> list[dict[str, Any]]:
    profiles = []
    for row in app_tables.therapist_profiles.search(active=True):
        member = app_tables.users.get(email=row["user_email"])
        if member is None or not member.get("enabled", True) or member.get("role") != "therapist":
            continue
        profiles.append(_therapist_record(row))
    profiles.sort(key=lambda item: item["display_name"].lower())
    return profiles


@anvil.server.callable
def get_open_slots(
    appointment_date: date,
    service_id: str,
    therapist_profile_id: str,
) -> list[str]:
    if isinstance(appointment_date, datetime):
        appointment_date = appointment_date.date()
    if not isinstance(appointment_date, date) or appointment_date <= date.today():
        return []
    config, _ = _site_configuration()
    if appointment_date > date.today() + timedelta(days=int(config["advance_days"])):
        return []
    if (
        not isinstance(service_id, str) or not service_id
        or not isinstance(therapist_profile_id, str) or not therapist_profile_id
    ):
        return []
    _seed_services()
    service = app_tables.services.get_by_id(service_id)
    therapist = app_tables.therapist_profiles.get_by_id(therapist_profile_id)
    if (
        service is None or not service["active"]
        or therapist is None or not therapist["active"]
    ):
        return []
    therapist_user = app_tables.users.get(email=therapist["user_email"])
    if therapist_user is None or not therapist_user.get("enabled", True) or therapist_user.get("role") != "therapist":
        return []
    duration = int(service["duration_minutes"] or 60)
    return [
        slot for slot in list(config["booking_slots"])
        if _slot_is_open(appointment_date, slot, duration, therapist_profile_id)
    ]


@anvil.server.callable
def submit_booking(
    service_id: str,
    service_mode: str,
    therapist_profile_id: str,
    appointment_date: date,
    time_slot: str,
    customer_name: str,
    customer_email: str,
    customer_phone: str,
    customer_address: str,
    notes: str = "",
    email_marketing_opt_in: bool = False,
    sms_marketing_opt_in: bool = False,
) -> dict[str, Any]:
    _seed_services()
    config, _ = _site_configuration()
    if isinstance(appointment_date, datetime):
        appointment_date = appointment_date.date()
    if not isinstance(appointment_date, date) or appointment_date <= date.today():
        return {"ok": False, "message": "Choose a date starting tomorrow."}
    if appointment_date > date.today() + timedelta(days=int(config["advance_days"])):
        return {"ok": False, "message": "Bookings are available up to {} days ahead.".format(config["advance_days"])}

    name = customer_name.strip() if isinstance(customer_name, str) else ""
    email = customer_email.strip().lower() if isinstance(customer_email, str) else ""
    phone = customer_phone.strip() if isinstance(customer_phone, str) else ""
    address = customer_address.strip() if isinstance(customer_address, str) else ""
    note = notes.strip() if isinstance(notes, str) else ""
    if not name or len(name) > 120:
        return {"ok": False, "message": "Enter your name (up to 120 characters)."}
    local_part, separator, domain = email.partition("@")
    if (
        separator != "@"
        or "@" in domain
        or not local_part
        or "." not in domain
        or domain.startswith(".")
        or domain.endswith(".")
        or " " in email
        or len(email) > 254
    ):
        return {"ok": False, "message": "Enter a valid email address."}
    if not phone or len(phone) > 40:
        return {"ok": False, "message": "Enter a phone number we can reach you at."}
    if service_mode == OUT_CALL and (not address or len(address) > 240):
        return {"ok": False, "message": "Enter the home or hotel address for an Out-Call session (up to 240 characters)."}
    if service_mode == IN_CALL:
        address = ""
    if len(note) > 500:
        return {"ok": False, "message": "Keep your note under 500 characters."}
    if not isinstance(email_marketing_opt_in, bool) or not isinstance(sms_marketing_opt_in, bool):
        return {"ok": False, "message": "Choose valid communication preferences."}

    if not isinstance(service_id, str) or not service_id:
        return {"ok": False, "message": "Choose a service from the menu."}
    service = app_tables.services.get_by_id(service_id)
    if service is None or not service["active"]:
        return {"ok": False, "message": "That service is no longer available. Please choose another."}
    modes = list(service["modes"] or [])
    if service_mode not in modes or service_mode not in (IN_CALL, OUT_CALL):
        return {"ok": False, "message": "Choose an available service location."}
    duration = int(service["duration_minutes"] or 60)
    price = _money(service["price"])
    if service_mode == OUT_CALL:
        price = round(price + float(config["travel_fee"]), 2)
    if time_slot not in list(config["booking_slots"]):
        return {"ok": False, "message": "Choose a listed appointment time."}
    therapist = app_tables.therapist_profiles.get_by_id(therapist_profile_id) if isinstance(therapist_profile_id, str) else None
    if therapist is None or not therapist["active"]:
        return {"ok": False, "message": "Choose a therapist who is accepting bookings."}
    therapist_user = app_tables.users.get(email=therapist["user_email"])
    if therapist_user is None or not therapist_user.get("enabled", True) or therapist_user.get("role") != "therapist":
        return {"ok": False, "message": "That therapist is not available for online booking."}
    reference = _reserve_booking(
        service_id,
        str(service["name"]),
        service_mode,
        therapist_profile_id,
        str(therapist["display_name"]),
        duration,
        price,
        appointment_date,
        time_slot,
        name,
        email,
        phone,
        address,
        note,
    )
    if not reference:
        return {"ok": False, "message": "That time has just been booked. Please choose another."}
    client = app_tables.crm_clients.get(email=email)
    if client is None:
        app_tables.crm_clients.add_row(
            email=email,
            full_name=name,
            phone=phone,
            notes="",
            email_marketing_opt_in=email_marketing_opt_in,
            sms_marketing_opt_in=sms_marketing_opt_in,
            updated_at=datetime.now(),
        )
    else:
        client.update(
            full_name=name,
            phone=phone,
            email_marketing_opt_in=email_marketing_opt_in,
            sms_marketing_opt_in=sms_marketing_opt_in,
            updated_at=datetime.now(),
        )
    return {
        "ok": True,
        "message": "Your request is in. Save your private booking reference to submit your consultation and rating.",
        "reference": reference,
    }


@anvil.server.callable(require_user=True)
def get_dashboard_data() -> dict[str, Any]:
    user = _profile()
    if not _has_role(user, ROLES):
        return {"ok": False, "message": "This account does not have studio access."}
    _seed_services()
    role = user["role"]
    is_manager = role in MANAGER_ROLES
    can_bookings = role in BOOKING_ROLES
    can_inventory = role in INVENTORY_ROLES
    can_clients = role in MANAGER_ROLES
    today = date.today()

    own_therapist = app_tables.therapist_profiles.get(user_email=user["email"]) if role == "therapist" else None
    own_therapist_id = own_therapist.get_id() if own_therapist else ""
    booking_rows = list(app_tables.bookings.search()) if can_bookings else []
    if role == "therapist":
        booking_rows = [
            row for row in booking_rows
            if own_therapist_id and row.get("therapist_profile_id") == own_therapist_id
        ]
    bookings = [_booking_record(row) for row in booking_rows]
    for booking in bookings:
        booking["user_role"] = role
    bookings.sort(key=lambda item: (item["appointment_date"] or today, item["time_slot"]))

    services = [_service_record(row) for row in app_tables.services.search()]
    inventory = []
    if can_inventory:
        for row in app_tables.inventory_items.search():
            quantity = float(row["quantity"] or 0)
            reorder_level = float(row["reorder_level"] or 0)
            low_stock = quantity <= reorder_level
            inventory.append({
                "id": row.get_id(),
                "name": row["name"],
                "category": row["category"] or "General",
                "quantity": quantity,
                "unit": row["unit"] or "units",
                "reorder_level": reorder_level,
                "low_stock": low_stock,
                "stock_label": "LOW STOCK" if low_stock else "IN STOCK",
                "inventory_detail": "{} {} · Reorder at {} {} · {}".format(
                    quantity,
                    row["unit"] or "units",
                    reorder_level,
                    row["unit"] or "units",
                    row["category"] or "General",
                ),
            })
        inventory.sort(key=lambda item: str(item["name"]).lower())

    bar_products = []
    if can_inventory:
        for row in app_tables.bar_products.search():
            quantity = float(row["quantity"] or 0)
            reorder_level = float(row["reorder_level"] or 0)
            low_stock = quantity <= reorder_level
            bar_products.append({
                "id": row.get_id(),
                "name": row["name"],
                "category": row["category"] or "Refreshments",
                "price": _money(row["price"]),
                "quantity": quantity,
                "reorder_level": reorder_level,
                "active": bool(row["active"]),
                "low_stock": low_stock,
                "detail": "{} in stock · USD {:,.2f} · {}".format(
                    quantity, _money(row["price"]),
                    "Archived" if not row["active"] else "RESTOCK" if low_stock else row["category"] or "Ready to serve"
                ),
            })
        bar_products.sort(key=lambda item: str(item["name"]).lower())

    staff = []
    payroll = []
    therapist_profiles = []
    clients = []
    consultation_records = []
    ratings = []
    if is_manager:
        for row in app_tables.users.search():
            staff.append({
                "id": row.get_id(),
                "email": row["email"],
                "full_name": row.get("full_name") or row["email"].split("@")[0],
                "role": row.get("role") or "therapist",
                "pay_rate": _money(row.get("pay_rate")),
                "enabled": bool(row.get("enabled", True)),
            })
        staff.sort(key=lambda item: str(item["email"]).lower())
        payroll = [{
            "id": row.get_id(),
            "employee_email": row["employee_email"],
            "period_start": row["period_start"],
            "period_label": row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
            "hours": float(row["hours"] or 0),
            "overtime_hours": float(row["overtime_hours"] or 0),
            "hourly_rate": _money(row["hourly_rate"]),
            "gross_pay": _money(row["gross_pay"]),
            "status": row["status"],
            "can_manage": True,
            "payroll_detail": "{} · {} regular + {} overtime hours at ${:,.2f}/hr · {}".format(
                row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
                float(row["hours"] or 0),
                float(row["overtime_hours"] or 0),
                _money(row["hourly_rate"]),
                row["status"].title(),
            ),
            "gross_pay_label": "${:,.2f}".format(_money(row["gross_pay"])),
        } for row in app_tables.payroll_records.search()]
        payroll.sort(key=lambda item: item["period_start"] or date.min, reverse=True)

        for row in app_tables.therapist_profiles.search():
            member = app_tables.users.get(email=row["user_email"])
            if member is not None and member.get("enabled", True) and member.get("role") == "therapist":
                item = _therapist_record(row)
                item["user_email"] = row["user_email"]
                item["active"] = bool(row["active"])
                therapist_profiles.append(item)
        therapist_profiles.sort(key=lambda item: item["display_name"].lower())

        completed_by_email: dict[str, list[Any]] = {}
        for row in app_tables.bookings.search(status="completed"):
            email = str(row["customer_email"] or "").lower()
            completed_by_email.setdefault(email, []).append(row)
        crm_by_email = {
            str(row["email"] or "").lower(): row
            for row in app_tables.crm_clients.search()
        }
        booked_clients: dict[str, dict[str, str]] = {}
        for booking in app_tables.bookings.search():
            email = str(booking["customer_email"] or "").lower()
            if email and email not in booked_clients:
                booked_clients[email] = {
                    "email": email,
                    "full_name": booking["customer_name"] or email,
                    "phone": booking["customer_phone"] or "",
                }
        client_emails = set(crm_by_email) | set(booked_clients)
        for email in client_emails:
            profile = crm_by_email.get(email)
            legacy_profile = booked_clients.get(email, {})
            visits = completed_by_email.get(email, [])
            last_visit = max(
                (visit["appointment_date"] for visit in visits if visit["appointment_date"]),
                default=None,
            )
            full_name = profile["full_name"] if profile else legacy_profile["full_name"]
            phone = profile["phone"] if profile else legacy_profile["phone"]
            notes = profile["notes"] if profile else ""
            clients.append({
                "email": email,
                "full_name": full_name,
                "title": full_name,
                "phone": phone or "",
                "notes": notes or "",
                "email_marketing_opt_in": bool(profile["email_marketing_opt_in"]) if profile else False,
                "sms_marketing_opt_in": bool(profile["sms_marketing_opt_in"]) if profile else False,
                "visit_detail": "{} completed visit{}{}".format(
                    len(visits),
                    "" if len(visits) == 1 else "s",
                    " · Last " + last_visit.strftime("%b %d, %Y") if last_visit else "",
                ),
                "contact": "{} · {}".format(email, phone or "No phone"),
                "detail": "{} · {} · {}{}".format(
                    email,
                    phone or "No phone",
                    "{} completed visit{}".format(len(visits), "" if len(visits) == 1 else "s"),
                    " · Last " + last_visit.strftime("%b %d, %Y") if last_visit else "",
                ) + " · Marketing: email {} / SMS {}".format(
                    "yes" if profile and profile["email_marketing_opt_in"] else "no",
                    "yes" if profile and profile["sms_marketing_opt_in"] else "no",
                ),
            })
        clients.sort(key=lambda item: str(item["full_name"]).lower())

        booking_by_reference = {
            row["client_reference"]: row
            for row in app_tables.bookings.search()
            if row.get("client_reference")
        }
        for row in app_tables.consultations.search():
            booking = booking_by_reference.get(row["client_reference"])
            if booking is None:
                continue
            consultation_records.append({
                "title": "{} · {}".format(booking["customer_name"], booking["appointment_date"].strftime("%b %d, %Y") if booking["appointment_date"] else ""),
                "detail": _consultation_detail(row),
            })
        consultation_records.sort(key=lambda item: item["title"].lower())
        ratings = [{
            "title": "{}/5 · {}".format(int(row["rating"]), row["customer_name"]),
            "detail": row["comment"] or "No written comment",
        } for row in app_tables.client_ratings.search()]
        ratings.sort(key=lambda item: item["title"].lower(), reverse=True)
    elif role == "therapist" and own_therapist_id:
        visible_references = {
            row["client_reference"] for row in booking_rows if row.get("client_reference")
        }
        for row in app_tables.consultations.search():
            if row["client_reference"] not in visible_references:
                continue
            booking = next(
                (item for item in booking_rows if item.get("client_reference") == row["client_reference"]),
                None,
            )
            if booking is None:
                continue
            consultation_records.append({
                "title": "{} · {}".format(booking["customer_name"], booking["appointment_date"].strftime("%b %d, %Y") if booking["appointment_date"] else ""),
                "detail": _consultation_detail(row),
            })

    if not is_manager:
        payroll = [{
            "id": row.get_id(),
            "employee_email": row["employee_email"],
            "period_start": row["period_start"],
            "period_label": row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
            "hours": float(row["hours"] or 0),
            "overtime_hours": float(row["overtime_hours"] or 0),
            "hourly_rate": _money(row["hourly_rate"]),
            "gross_pay": _money(row["gross_pay"]),
            "status": row["status"],
            "can_manage": False,
            "payroll_detail": "{} · {} regular + {} overtime hours at ${:,.2f}/hr · {}".format(
                row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
                float(row["hours"] or 0),
                float(row["overtime_hours"] or 0),
                _money(row["hourly_rate"]),
                row["status"].title(),
            ),
            "gross_pay_label": "${:,.2f}".format(_money(row["gross_pay"])),
        } for row in app_tables.payroll_records.search(employee_email=user["email"])]
        payroll.sort(key=lambda item: item["period_start"] or date.min, reverse=True)

    attendance = []
    attendance_rows = list(app_tables.attendance_records.search()) if is_manager else list(
        app_tables.attendance_records.search(employee_email=user["email"])
    )
    for row in attendance_rows:
        attendance.append({
            "title": "{} · {}".format(
                row["employee_email"],
                row["work_date"].strftime("%b %d, %Y") if row["work_date"] else "",
            ),
            "detail": "{} regular hours · {} overtime hours{}".format(
                float(row["hours"] or 0),
                float(row["overtime_hours"] or 0),
                " · " + (row["notes"] or "") if row["notes"] else "",
            ),
        })
    attendance.sort(key=lambda item: item["title"], reverse=True)

    bonuses = []
    bonus_rows = list(app_tables.staff_bonuses.search()) if is_manager else list(
        app_tables.staff_bonuses.search(employee_email=user["email"])
    )
    for row in bonus_rows:
        bonuses.append({
            "title": "{} · ${:,.2f}".format(row["employee_email"], _money(row["amount"])),
            "detail": "{} · {}".format(
                row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
                row["reason"] or "Staff bonus",
            ),
        })
    bonuses.sort(key=lambda item: item["title"].lower())

    utility_bills = []
    invoices = []
    payments = []
    petty_cash = []
    suppliers = []
    support_services = []
    marketing_messages = []
    if is_manager:
        payment_totals: dict[str, float] = {}
        for payment in app_tables.invoice_payments.search():
            booking_id = str(payment["booking_id"] or "")
            payment_totals[booking_id] = payment_totals.get(booking_id, 0.0) + _money(payment["amount"])
            payments.append({
                "title": "{} · ${:,.2f} · {}".format(
                    payment["invoice_number"], _money(payment["amount"]), payment["method"]
                ),
                "detail": "{} · {}{}".format(
                    payment["customer_email"],
                    payment["paid_at"].strftime("%b %d, %Y %H:%M") if payment["paid_at"] else "",
                    " · Ref " + payment["reference"] if payment["reference"] else "",
                ),
            })
        payments.sort(key=lambda item: item["title"].lower(), reverse=True)
        utility_bills = [{
            "vendor": row["vendor"],
            "description": "{} · {}".format(row["category"] or "Other", row["description"] or "Utility bill"),
            "amount_label": "${:,.2f}".format(_money(row["amount"])),
            "bill_date_label": row["bill_date"].strftime("%b %d, %Y") if row["bill_date"] else "",
            "due_date_label": row["due_date"].strftime("%b %d, %Y") if row["due_date"] else "",
            "date_detail": "Bill {} · Due {}".format(
                row["bill_date"].strftime("%b %d, %Y") if row["bill_date"] else "",
                row["due_date"].strftime("%b %d, %Y") if row["due_date"] else "",
            ),
            "photo": row["photo"],
        } for row in app_tables.utility_bills.search()]
        for row in app_tables.invoices.search():
            booking = app_tables.bookings.get_by_id(row["booking_id"])
            paid = payment_totals.get(str(row["booking_id"]), 0.0)
            amount = _money(row["amount"])
            invoices.append({
                "id": str(row.get_id()),
                "booking_id": str(row["booking_id"]),
                "invoice_number": row["invoice_number"],
                "customer_name": booking["customer_name"] if booking else "Client",
                "customer_email": booking["customer_email"] if booking else "",
                "amount": amount,
                "paid": round(paid, 2),
                "balance": max(round(amount - paid, 2), 0.0),
                "title": "{} · {} · ${:,.2f}".format(
                    row["invoice_number"], booking["customer_name"] if booking else "Client", amount
                ),
                "detail": "Paid ${:,.2f} · Balance ${:,.2f} · Email {} · SMS {}".format(
                    paid, max(round(amount - paid, 2), 0.0),
                    row["email_sent_at"].strftime("%b %d, %Y %H:%M") if row["email_sent_at"] else "No",
                    row["sms_sent_at"].strftime("%b %d, %Y %H:%M") if row["sms_sent_at"] else "No",
                ),
            })
        invoices.sort(key=lambda item: str(item["title"]).lower(), reverse=True)
        petty_cash = [{
            "title": "{} · ${:,.2f}".format(row["category"], _money(row["amount"])),
            "detail": "{} · {} · {}".format(
                row["expense_date"].strftime("%b %d, %Y") if row["expense_date"] else "",
                row["payment_method"], row["description"],
            ),
        } for row in app_tables.petty_cash_entries.search()]
        petty_cash.sort(key=lambda item: item["title"].lower(), reverse=True)
        suppliers = [{
            "id": str(row.get_id()),
            "name": row["name"],
            "category": row["category"] or "",
            "products_or_services": row["products_or_services"] or "",
            "quoted_price": _money(row["quoted_price"]),
            "contact_name": row["contact_name"] or "",
            "contact": row["phone"] or row["email"] or "",
            "notes": row["notes"] or "",
            "title": "{} · ${:,.2f}".format(row["name"], _money(row["quoted_price"])),
            "detail": "{} · {} · {}".format(
                row["category"] or "Supplier", row["products_or_services"] or "",
                row["phone"] or row["email"] or "No contact saved",
            ),
        } for row in app_tables.suppliers.search(active=True)]
        suppliers.sort(key=lambda item: str(item["title"]).lower())
        support_services = [{
            "id": str(row.get_id()),
            "service_type": row["service_type"],
            "provider_name": row["provider_name"],
            "contact": row["contact"] or "",
            "request_date": row["request_date"],
            "amount": _money(row["amount"]),
            "status": row["status"],
            "description": row["description"],
            "title": "{} · {} · ${:,.2f}".format(
                row["service_type"], row["provider_name"], _money(row["amount"])
            ),
            "detail": "{} · {} · {}".format(
                row["status"], row["request_date"].strftime("%b %d, %Y") if row["request_date"] else "",
                row["description"],
            ),
        } for row in app_tables.support_services.search()]
        support_services.sort(key=lambda item: str(item["title"]).lower(), reverse=True)
        marketing_messages = [{
            "title": "{} · {} · {}".format(
                row["message_type"], row["channel"].upper(), row["customer_name"]
            ),
            "detail": "{} · {} · {}".format(
                row["subject"] or "No subject", row["sent_at"].strftime("%b %d, %Y %H:%M") if row["sent_at"] else "",
                row["status"],
            ),
        } for row in app_tables.marketing_messages.search()]
        marketing_messages.sort(key=lambda item: item["title"].lower(), reverse=True)

    # Include hidden questions in the editor so staff can republish them.
    consultation_questions = [{
        "id": str(row.get_id()),
        "title": row["question"],
        "detail": "{} · {}".format(
            "Required" if row["required"] else "Optional",
            "Published" if row["active"] else "Hidden",
        ),
        "question": row["question"],
        "required": bool(row["required"]),
        "active": bool(row["active"]),
    } for row in sorted(
        list(app_tables.consultation_questions.search()),
        key=lambda item: (int(item["sort_order"] or 0), str(item["question"] or "").lower()),
    )]

    today_bookings = [item for item in bookings if item["appointment_date"] == today and item["status"] != "cancelled"]
    pending_count = sum(1 for item in bookings if item["status"] == "pending")
    low_stock_count = sum(1 for item in inventory if item["low_stock"])
    low_stock_count += sum(1 for item in bar_products if item["low_stock"])
    stats = {
        "today_bookings": len(today_bookings),
        "pending_bookings": pending_count,
        "team_members": len(staff) if is_manager else 0,
        "low_stock": low_stock_count,
    }
    return {
        "ok": True,
        "role": role,
        "name": user.get("full_name") or user["email"].split("@")[0],
        "email": user["email"],
        "hourly_rate": _money(user.get("pay_rate")),
        "is_manager": is_manager,
        "can_inventory": can_inventory,
        "can_clients": can_clients,
        "can_consultations": is_manager or role == "therapist",
        "can_bills": is_manager,
        "can_invoices": is_manager,
        "can_payments": is_manager,
        "can_petty_cash": is_manager,
        "can_suppliers": is_manager,
        "can_support_services": is_manager,
        "can_marketing": is_manager,
        "can_salary": True,
        "can_bonus": True,
        "can_attendance": True,
        "can_edit_consultation_questions": _has_role(user, QUESTION_EDITOR_ROLES),
        "stats": stats,
        "bookings": bookings,
        "staff": staff,
        "payroll": payroll,
        "inventory": inventory,
        "bar_products": bar_products,
        "therapist_profiles": therapist_profiles,
        "clients": clients,
        "consultations": consultation_records,
        "consultation_questions": consultation_questions,
        "ratings": ratings,
        "services": services,
        "attendance": attendance,
        "bonuses": bonuses,
        "utility_bills": utility_bills,
        "invoices": invoices,
        "payments": payments,
        "petty_cash": petty_cash,
        "suppliers": suppliers,
        "support_services": support_services,
        "marketing_messages": marketing_messages,
    }


@anvil.server.callable(require_user=True)
def update_booking_status(booking_id: str, status: str) -> dict[str, Any]:
    user = _profile()
    if not _has_role(user, BOOKING_ROLES):
        return {"ok": False, "message": "You do not have permission to update bookings."}
    allowed_statuses = BOOKING_STATUSES
    if user["role"] == "therapist":
        allowed_statuses = ("confirmed", "completed")
    if status not in allowed_statuses:
        return {"ok": False, "message": "Choose a valid booking status."}
    if not isinstance(booking_id, str) or not booking_id:
        return {"ok": False, "message": "Choose a booking to update."}
    row = app_tables.bookings.get_by_id(booking_id)
    if row is None:
        return {"ok": False, "message": "Booking not found. Refresh the dashboard."}
    if user["role"] == "therapist":
        therapist = app_tables.therapist_profiles.get(user_email=user["email"])
        if therapist is None or row.get("therapist_profile_id") != therapist.get_id():
            return {"ok": False, "message": "You can only update your assigned bookings."}
    row["status"] = status
    return {"ok": True, "message": "Booking updated."}


@anvil.server.callable(require_user=True)
def update_staff_profile(user_id: str, role: str, full_name: str, pay_rate: float) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ADMIN_ROLES):
        return {"ok": False, "message": "Only an admin or owner can manage team roles and pay rates."}
    if role not in ROLES:
        return {"ok": False, "message": "Choose a valid team role."}
    name = full_name.strip() if isinstance(full_name, str) else ""
    if not name or len(name) > 120:
        return {"ok": False, "message": "Enter a name up to 120 characters."}
    try:
        rate = float(pay_rate)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid hourly rate."}
    if not math.isfinite(rate) or rate < 0 or rate > 1000:
        return {"ok": False, "message": "Hourly rate must be between $0 and $1,000."}
    if not isinstance(user_id, str) or not user_id:
        return {"ok": False, "message": "Choose a team member."}
    target = app_tables.users.get_by_id(user_id)
    if target is None:
        return {"ok": False, "message": "Team member not found. Refresh the dashboard."}
    full_access_count = sum(
        1 for member in app_tables.users.search()
        if member.get("enabled", True) and member.get("role") in ADMIN_ROLES
    )
    if target.get_id() == current.get_id() and role not in ADMIN_ROLES:
        return {"ok": False, "message": "Keep at least one admin or owner account active."}
    if target.get("role") in ADMIN_ROLES and role not in ADMIN_ROLES and full_access_count <= 1:
        return {"ok": False, "message": "The studio needs at least one active admin or owner."}
    target.update(role=role, full_name=name, pay_rate=round(rate, 2))
    return {"ok": True, "message": "Team profile updated."}


@anvil.server.callable(require_user=True)
def add_inventory_item(
    name: str,
    category: str,
    quantity: float,
    unit: str,
    reorder_level: float,
    unit_cost: float,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage inventory."}
    item_name = name.strip() if isinstance(name, str) else ""
    item_category = category.strip() if isinstance(category, str) else "General"
    item_unit = unit.strip() if isinstance(unit, str) else "units"
    if not item_name or len(item_name) > 100:
        return {"ok": False, "message": "Enter an item name up to 100 characters."}
    try:
        qty = float(quantity)
        reorder = float(reorder_level)
        cost = float(unit_cost)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid inventory numbers."}
    if not all(math.isfinite(value) for value in (qty, reorder, cost)) or qty < 0 or reorder < 0 or cost < 0 or max(qty, reorder, cost) > 1_000_000:
        return {"ok": False, "message": "Inventory values must be positive and under 1,000,000."}
    app_tables.inventory_items.add_row(
        name=item_name,
        category=item_category or "General",
        quantity=qty,
        unit=item_unit or "units",
        reorder_level=reorder,
        unit_cost=round(cost, 2),
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Inventory item added."}


@anvil.server.callable(require_user=True)
def update_inventory_item(
    item_id: str,
    name: str,
    category: str,
    quantity: float,
    unit: str,
    reorder_level: float,
    unit_cost: float,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage inventory."}
    if not isinstance(item_id, str) or not item_id:
        return {"ok": False, "message": "Choose an inventory item."}
    row = app_tables.inventory_items.get_by_id(item_id)
    if row is None:
        return {"ok": False, "message": "Inventory item not found. Refresh the dashboard."}
    item_name = name.strip() if isinstance(name, str) else ""
    item_category = category.strip() if isinstance(category, str) else "General"
    item_unit = unit.strip() if isinstance(unit, str) else "units"
    if not item_name or len(item_name) > 100:
        return {"ok": False, "message": "Enter an item name up to 100 characters."}
    try:
        qty, reorder, cost = float(quantity), float(reorder_level), float(unit_cost)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid inventory numbers."}
    if not all(math.isfinite(value) for value in (qty, reorder, cost)) or min(qty, reorder, cost) < 0 or max(qty, reorder, cost) > 1_000_000:
        return {"ok": False, "message": "Inventory values must be positive and under 1,000,000."}
    row.update(
        name=item_name,
        category=item_category[:80] or "General",
        quantity=qty,
        unit=item_unit[:40] or "units",
        reorder_level=reorder,
        unit_cost=round(cost, 2),
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Inventory item updated."}


@anvil.server.callable(require_user=True)
def adjust_inventory(item_id: str, quantity_change: float) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage inventory."}
    try:
        change = float(quantity_change)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid quantity change."}
    if not math.isfinite(change) or change == 0 or abs(change) > 1_000_000:
        return {"ok": False, "message": "Quantity change must be non-zero and under 1,000,000."}
    if not isinstance(item_id, str) or not item_id:
        return {"ok": False, "message": "Choose an inventory item."}
    return _apply_inventory_change(item_id, change)


@in_transaction
def _apply_inventory_change(item_id: str, change: float) -> dict[str, Any]:
    row = app_tables.inventory_items.get_by_id(item_id)
    if row is None:
        return {"ok": False, "message": "Inventory item not found. Refresh the dashboard."}
    updated_quantity = float(row["quantity"] or 0) + change
    if updated_quantity < 0:
        return {"ok": False, "message": "Stock cannot go below zero."}
    row.update(quantity=updated_quantity, updated_at=datetime.now())
    return {"ok": True, "message": "Stock quantity updated.", "quantity": updated_quantity}


@anvil.server.callable(require_user=True)
def add_payroll_record(
    employee_email: str,
    period_start: date,
    hours: float,
    overtime_hours: float = 0,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can create payroll records."}
    if isinstance(period_start, datetime):
        period_start = period_start.date()
    if not isinstance(period_start, date) or period_start > date.today():
        return {"ok": False, "message": "Choose a valid payroll period start date."}
    try:
        worked_hours = float(hours)
        extra_hours = float(overtime_hours)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid regular and overtime hours."}
    if (
        not math.isfinite(worked_hours)
        or not math.isfinite(extra_hours)
        or worked_hours < 0
        or extra_hours < 0
        or worked_hours + extra_hours <= 0
        or worked_hours + extra_hours > 400
    ):
        return {"ok": False, "message": "Combined hours must be greater than zero and at most 400."}
    employee = app_tables.users.get(email=employee_email)
    if employee is None or not employee.get("enabled", True) or employee.get("role") not in ("manager", "therapist", "receptionist"):
        return {"ok": False, "message": "Choose an active team member."}
    hourly_rate = _money(employee.get("pay_rate"))
    if hourly_rate <= 0:
        return {"ok": False, "message": "Set this team member’s hourly rate before running payroll."}
    gross_pay = round(worked_hours * hourly_rate + extra_hours * hourly_rate * 1.5, 2)
    app_tables.payroll_records.add_row(
        employee_email=employee["email"],
        period_start=period_start,
        hours=worked_hours,
        overtime_hours=extra_hours,
        hourly_rate=hourly_rate,
        gross_pay=gross_pay,
        status="draft",
        created_at=datetime.now(),
    )
    return {"ok": True, "message": f"Draft salary record created for ${gross_pay:,.2f} gross pay."}


@anvil.server.callable(require_user=True)
def update_payroll_status(record_id: str, status: str) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can update payroll."}
    if status not in ("draft", "paid"):
        return {"ok": False, "message": "Choose draft or paid."}
    if not isinstance(record_id, str) or not record_id:
        return {"ok": False, "message": "Choose a payroll record."}
    row = app_tables.payroll_records.get_by_id(record_id)
    if row is None:
        return {"ok": False, "message": "Payroll record not found. Refresh the dashboard."}
    row["status"] = status
    return {"ok": True, "message": "Payroll status updated."}


@anvil.server.callable(require_user=True)
def add_attendance_record(
    employee_email: str,
    work_date: date,
    hours: float,
    overtime_hours: float = 0,
    notes: str = "",
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ROLES):
        return {"ok": False, "message": "This account does not have studio access."}
    target_email = employee_email.strip().lower() if isinstance(employee_email, str) else ""
    own_email = str(current["email"]).lower()
    if not _has_role(current, MANAGER_ROLES) and target_email != own_email:
        return {"ok": False, "message": "You can only record your own attendance."}
    if isinstance(work_date, datetime):
        work_date = work_date.date()
    if not isinstance(work_date, date) or work_date > date.today():
        return {"ok": False, "message": "Choose today or a past work date."}
    employee = app_tables.users.get(email=target_email)
    if employee is None or not employee.get("enabled", True) or employee.get("role") not in ("manager", "therapist", "receptionist"):
        return {"ok": False, "message": "Choose an active staff account."}
    try:
        regular_hours = float(hours)
        extra_hours = float(overtime_hours)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid regular and overtime hours."}
    if (
        not math.isfinite(regular_hours)
        or not math.isfinite(extra_hours)
        or regular_hours < 0
        or extra_hours < 0
        or regular_hours + extra_hours <= 0
        or regular_hours + extra_hours > 24
    ):
        return {"ok": False, "message": "Daily hours must total more than zero and no more than 24."}
    note = notes.strip() if isinstance(notes, str) else ""
    if len(note) > 300:
        return {"ok": False, "message": "Keep attendance notes under 300 characters."}
    app_tables.attendance_records.add_row(
        employee_email=employee["email"],
        work_date=work_date,
        hours=regular_hours,
        overtime_hours=extra_hours,
        notes=note,
        recorded_by=current["email"],
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Attendance and overtime recorded."}


@anvil.server.callable(require_user=True)
def add_staff_bonus(
    employee_email: str,
    period_start: date,
    amount: float,
    reason: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can create staff bonuses."}
    if isinstance(period_start, datetime):
        period_start = period_start.date()
    if not isinstance(period_start, date) or period_start > date.today():
        return {"ok": False, "message": "Choose a valid bonus date."}
    employee = app_tables.users.get(email=employee_email) if isinstance(employee_email, str) else None
    if employee is None or not employee.get("enabled", True) or employee.get("role") not in ("manager", "therapist", "receptionist"):
        return {"ok": False, "message": "Choose an active staff account."}
    try:
        bonus_amount = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid bonus amount."}
    if not math.isfinite(bonus_amount) or bonus_amount <= 0 or bonus_amount > 100000:
        return {"ok": False, "message": "Bonus must be between $0.01 and $100,000."}
    bonus_reason = reason.strip() if isinstance(reason, str) else ""
    if not bonus_reason or len(bonus_reason) > 300:
        return {"ok": False, "message": "Enter a bonus reason under 300 characters."}
    app_tables.staff_bonuses.add_row(
        employee_email=employee["email"],
        period_start=period_start,
        amount=round(bonus_amount, 2),
        reason=bonus_reason,
        created_by=current["email"],
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Staff bonus added."}


@anvil.server.callable(require_user=True)
def add_utility_bill(
    category: str,
    vendor: str,
    description: str,
    amount: float,
    bill_date: date,
    due_date: date,
    photo: Media,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can add utility bills."}
    if category not in ("Light / Electricity", "Water", "Trash", "Other"):
        return {"ok": False, "message": "Choose Light / Electricity, Water, Trash, or Other for the bill type."}
    vendor_name = vendor.strip() if isinstance(vendor, str) else ""
    bill_description = description.strip() if isinstance(description, str) else ""
    if not vendor_name or len(vendor_name) > 120 or len(bill_description) > 240:
        return {"ok": False, "message": "Enter a utility provider and a short bill description."}
    if isinstance(bill_date, datetime):
        bill_date = bill_date.date()
    if isinstance(due_date, datetime):
        due_date = due_date.date()
    if not isinstance(bill_date, date) or not isinstance(due_date, date) or due_date < bill_date:
        return {"ok": False, "message": "Enter valid bill and due dates."}
    try:
        bill_amount = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid bill amount."}
    if not math.isfinite(bill_amount) or bill_amount <= 0 or bill_amount > 10000000:
        return {"ok": False, "message": "Bill amount must be between $0.01 and $10,000,000."}
    if not isinstance(photo, Media) or not photo.content_type.startswith("image/"):
        return {"ok": False, "message": "Upload a photo of the utility bill."}
    if photo.length > 10 * 1024 * 1024:
        return {"ok": False, "message": "Choose a bill photo under 10 MB."}
    app_tables.utility_bills.add_row(
        vendor=vendor_name,
        category=category,
        description=bill_description,
        amount=round(bill_amount, 2),
        bill_date=bill_date,
        due_date=due_date,
        photo=photo,
        entered_by=current["email"],
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Utility bill and photo saved."}


@anvil.server.callable(require_user=True)
def add_petty_cash_entry(
    category: str,
    description: str,
    amount: float,
    payment_method: str,
    expense_date: date,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can record petty cash."}
    categories = ("Transport", "Cleaning", "Refreshments", "Office supplies", "Other")
    methods = ("Cash", "Bank transfer", "Visa", "Mastercard")
    if category not in categories or payment_method not in methods:
        return {"ok": False, "message": "Choose a valid petty cash category and payment method."}
    note = description.strip() if isinstance(description, str) else ""
    if not note or len(note) > 240:
        return {"ok": False, "message": "Enter an expense description up to 240 characters."}
    if isinstance(expense_date, datetime):
        expense_date = expense_date.date()
    if not isinstance(expense_date, date) or expense_date > date.today():
        return {"ok": False, "message": "Choose today or a past expense date."}
    try:
        expense_amount = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid petty cash amount."}
    if not math.isfinite(expense_amount) or expense_amount <= 0 or expense_amount > 1000000:
        return {"ok": False, "message": "Petty cash must be between $0.01 and $1,000,000."}
    app_tables.petty_cash_entries.add_row(
        category=category,
        description=note,
        amount=round(expense_amount, 2),
        payment_method=payment_method,
        receipt=None,
        expense_date=expense_date,
        recorded_by=current["email"],
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Petty cash expense recorded."}


@anvil.server.callable(require_user=True)
def add_supplier(
    name: str,
    category: str,
    products_or_services: str,
    quoted_price: float,
    contact_name: str,
    contact: str,
    notes: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage suppliers."}
    supplier_name = name.strip() if isinstance(name, str) else ""
    supplier_category = category.strip() if isinstance(category, str) else ""
    supplied_items = products_or_services.strip() if isinstance(products_or_services, str) else ""
    person = contact_name.strip() if isinstance(contact_name, str) else ""
    contact_text = contact.strip() if isinstance(contact, str) else ""
    note = notes.strip() if isinstance(notes, str) else ""
    if not supplier_name or len(supplier_name) > 120:
        return {"ok": False, "message": "Enter a supplier name up to 120 characters."}
    if any(len(value) > limit for value, limit in ((supplier_category, 80), (supplied_items, 180), (person, 120), (contact_text, 160), (note, 500))):
        return {"ok": False, "message": "Shorten the supplier details and try again."}
    try:
        price = float(quoted_price)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid supplier price."}
    if not math.isfinite(price) or price < 0 or price > 10000000:
        return {"ok": False, "message": "Supplier price must be between $0 and $10,000,000."}
    app_tables.suppliers.add_row(
        name=supplier_name,
        category=supplier_category,
        products_or_services=supplied_items,
        quoted_price=round(price, 2),
        contact_name=person,
        phone=contact_text,
        email="",
        notes=note,
        active=True,
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Supplier saved."}


@anvil.server.callable(require_user=True)
def update_supplier(
    supplier_id: str,
    name: str,
    category: str,
    products_or_services: str,
    quoted_price: float,
    contact_name: str,
    contact: str,
    notes: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage suppliers."}
    supplier = app_tables.suppliers.get_by_id(supplier_id) if isinstance(supplier_id, str) and supplier_id else None
    if supplier is None:
        return {"ok": False, "message": "Choose a supplier to edit."}
    supplier_name = name.strip() if isinstance(name, str) else ""
    supplier_category = category.strip() if isinstance(category, str) else ""
    supplied_items = products_or_services.strip() if isinstance(products_or_services, str) else ""
    person = contact_name.strip() if isinstance(contact_name, str) else ""
    contact_text = contact.strip() if isinstance(contact, str) else ""
    note = notes.strip() if isinstance(notes, str) else ""
    if not supplier_name or len(supplier_name) > 120:
        return {"ok": False, "message": "Enter a supplier name up to 120 characters."}
    if any(len(value) > limit for value, limit in ((supplier_category, 80), (supplied_items, 180), (person, 120), (contact_text, 160), (note, 500))):
        return {"ok": False, "message": "Shorten the supplier details and try again."}
    try:
        price = float(quoted_price)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid supplier price."}
    if not math.isfinite(price) or price < 0 or price > 10000000:
        return {"ok": False, "message": "Supplier price must be between $0 and $10,000,000."}
    supplier.update(
        name=supplier_name,
        category=supplier_category,
        products_or_services=supplied_items,
        quoted_price=round(price, 2),
        contact_name=person,
        phone=contact_text,
        notes=note,
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Supplier changes saved."}


@anvil.server.callable(require_user=True)
def add_support_service(
    service_type: str,
    provider_name: str,
    contact: str,
    request_date: date,
    amount: float,
    status: str,
    description: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage support services."}
    if service_type not in ("Electrician", "IT support", "Air conditioning", "Plumbing", "Other"):
        return {"ok": False, "message": "Choose a supported maintenance service type."}
    if status not in ("Open", "Scheduled", "Resolved"):
        return {"ok": False, "message": "Choose Open, Scheduled, or Resolved for the service status."}
    provider = provider_name.strip() if isinstance(provider_name, str) else ""
    contact_text = contact.strip() if isinstance(contact, str) else ""
    work = description.strip() if isinstance(description, str) else ""
    if not provider or len(provider) > 120 or len(contact_text) > 160 or not work or len(work) > 500:
        return {"ok": False, "message": "Enter a provider, contact details, and a work description within the stated limits."}
    if isinstance(request_date, datetime):
        request_date = request_date.date()
    if not isinstance(request_date, date):
        return {"ok": False, "message": "Choose a valid support request date."}
    try:
        service_cost = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid support service amount."}
    if not math.isfinite(service_cost) or service_cost < 0 or service_cost > 10000000:
        return {"ok": False, "message": "Service amount must be between $0 and $10,000,000."}
    app_tables.support_services.add_row(
        provider_name=provider,
        service_type=service_type,
        description=work,
        status=status,
        amount=round(service_cost, 2),
        request_date=request_date,
        contact=contact_text,
        created_by=current["email"],
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Support service request saved."}


@anvil.server.callable(require_user=True)
def update_support_service(
    request_id: str,
    service_type: str,
    provider_name: str,
    contact: str,
    request_date: date,
    amount: float,
    status: str,
    description: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage support services."}
    request = app_tables.support_services.get_by_id(request_id) if isinstance(request_id, str) and request_id else None
    if request is None:
        return {"ok": False, "message": "Choose a support request to edit."}
    if service_type not in ("Electrician", "IT support", "Air conditioning", "Plumbing", "Other"):
        return {"ok": False, "message": "Choose a supported maintenance service type."}
    if status not in ("Open", "Scheduled", "Resolved"):
        return {"ok": False, "message": "Choose Open, Scheduled, or Resolved for the service status."}
    provider = provider_name.strip() if isinstance(provider_name, str) else ""
    contact_text = contact.strip() if isinstance(contact, str) else ""
    work = description.strip() if isinstance(description, str) else ""
    if not provider or len(provider) > 120 or len(contact_text) > 160 or not work or len(work) > 500:
        return {"ok": False, "message": "Enter a provider, contact details, and a work description within the stated limits."}
    if isinstance(request_date, datetime):
        request_date = request_date.date()
    if not isinstance(request_date, date):
        return {"ok": False, "message": "Choose a valid support request date."}
    try:
        service_cost = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid support service amount."}
    if not math.isfinite(service_cost) or service_cost < 0 or service_cost > 10000000:
        return {"ok": False, "message": "Service amount must be between $0 and $10,000,000."}
    request.update(
        service_type=service_type,
        provider_name=provider,
        contact=contact_text,
        request_date=request_date,
        amount=round(service_cost, 2),
        status=status,
        description=work,
    )
    return {"ok": True, "message": "Support request changes saved."}


def _get_or_create_invoice(booking: Any) -> Any:
    booking_id = str(booking.get_id())
    invoice = app_tables.invoices.get(booking_id=booking_id)
    if invoice is not None:
        return invoice
    reference = str(booking["client_reference"] or booking_id)
    return app_tables.invoices.add_row(
        booking_id=booking_id,
        invoice_number="SS-{}".format(reference[:12].upper()),
        amount=_money(booking["price"]),
        email_sent_at=None,
        sms_sent_at=None,
        created_at=datetime.now(),
    )


@anvil.server.callable(require_user=True)
def record_invoice_payment(
    booking_id: str,
    amount: float,
    method: str,
    reference: str = "",
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can record invoice payments."}
    if method not in ("Bank transfer", "Visa", "Mastercard"):
        return {"ok": False, "message": "Choose Bank transfer, Visa, or Mastercard."}
    if not isinstance(booking_id, str) or not booking_id:
        return {"ok": False, "message": "Choose an invoice to receive payment for."}
    try:
        received = float(amount)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid payment amount."}
    if not math.isfinite(received) or received <= 0 or received > 10000000:
        return {"ok": False, "message": "Payment must be between $0.01 and $10,000,000."}
    payment_reference = reference.strip() if isinstance(reference, str) else ""
    if len(payment_reference) > 120:
        return {"ok": False, "message": "Keep the payment reference under 120 characters."}
    return _record_invoice_payment(booking_id, round(received, 2), method, payment_reference, current["email"])


@in_transaction
def _record_invoice_payment(booking_id: str, received: float, method: str, reference: str, recorded_by: str) -> dict[str, Any]:
    booking = app_tables.bookings.get_by_id(booking_id)
    if booking is None or booking["status"] == "cancelled":
        return {"ok": False, "message": "Choose an active booking invoice."}
    invoice = _get_or_create_invoice(booking)
    paid = sum(_money(row["amount"]) for row in app_tables.invoice_payments.search(booking_id=booking_id))
    balance = max(round(_money(invoice["amount"]) - paid, 2), 0.0)
    if received > balance:
        return {"ok": False, "message": "Payment is higher than the remaining invoice balance of ${:,.2f}.".format(balance)}
    app_tables.invoice_payments.add_row(
        booking_id=booking_id,
        invoice_number=invoice["invoice_number"],
        customer_email=booking["customer_email"],
        amount=received,
        method=method,
        reference=reference,
        recorded_by=recorded_by,
        paid_at=datetime.now(),
    )
    return {"ok": True, "message": "Payment of ${:,.2f} recorded; remaining balance is ${:,.2f}.".format(received, balance - received)}


@anvil.server.callable(require_user=True)
def send_client_marketing_message(
    customer_email: str,
    message_type: str,
    channel: str,
    subject: str,
    content: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can send promotions or wellness tips."}
    email = customer_email.strip().lower() if isinstance(customer_email, str) else ""
    if message_type not in ("Promotion", "Wellness tip") or channel not in ("email", "sms"):
        return {"ok": False, "message": "Choose a message type and email or SMS channel."}
    client = app_tables.crm_clients.get(email=email) if email else None
    if client is None:
        return {"ok": False, "message": "Choose a customer who has opted in to messages."}
    consent_field = "email_marketing_opt_in" if channel == "email" else "sms_marketing_opt_in"
    if not client[consent_field]:
        return {"ok": False, "message": "This customer has not opted in to this message channel."}
    message = content.strip() if isinstance(content, str) else ""
    subject_text = subject.strip() if isinstance(subject, str) else ""
    if not message or len(message) > 2000:
        return {"ok": False, "message": "Enter message text up to 2,000 characters."}
    if channel == "email" and (not subject_text or len(subject_text) > 160):
        return {"ok": False, "message": "Enter an email subject up to 160 characters."}

    sent_at = datetime.now()
    status = "Sent"
    if channel == "email":
        try:
            anvil.email.send(
                to=email,
                from_name=_site_configuration()[0]["brand_title"],
                subject=subject_text,
                text=message,
            )
        except anvil.email.SendFailure:
            status = "Failed"
            app_tables.marketing_messages.add_row(
                customer_email=email,
                customer_name=client["full_name"],
                message_type=message_type,
                channel=channel,
                subject=subject_text,
                content=message,
                sent_at=sent_at,
                sent_by=current["email"],
                status=status,
            )
            return {"ok": False, "message": "The email service could not send this message. Check the app email settings and try again."}
    else:
        phone = "".join(character for character in str(client["phone"] or "") if character.isdigit() or character == "+")
        if not phone.startswith("+") or not phone[1:].isdigit() or len(phone) < 8:
            return {"ok": False, "message": "The customer needs a valid phone number in international format, for example +233..."}
        account_sid = anvil.secrets.get_secret("TWILIO_ACCOUNT_SID")
        auth_token = anvil.secrets.get_secret("TWILIO_AUTH_TOKEN")
        messaging_service_sid = anvil.secrets.get_secret("TWILIO_MESSAGING_SERVICE_SID")
        if not account_sid or not auth_token or not messaging_service_sid:
            return {"ok": False, "message": "Add the three Twilio credentials in App Secrets before sending SMS messages."}
        try:
            form_data = "&".join(
                "{}={}".format(key, anvil.http.url_encode(value))
                for key, value in {
                    "To": phone,
                    "MessagingServiceSid": messaging_service_sid,
                    "Body": message,
                }.items()
            )
            response = anvil.http.request(
                "https://api.twilio.com/2010-04-01/Accounts/{}/Messages.json".format(account_sid),
                method="POST",
                data=form_data,
                headers={"Content-Type": "application/x-www-form-urlencoded"},
                username=account_sid,
                password=auth_token,
                timeout=20,
            )
        except anvil.http.HttpError as error:
            app_tables.marketing_messages.add_row(
                customer_email=email,
                customer_name=client["full_name"],
                message_type=message_type,
                channel=channel,
                subject="",
                content=message,
                sent_at=sent_at,
                sent_by=current["email"],
                status="Failed",
            )
            return {"ok": False, "message": "Twilio rejected the message (HTTP {}). Check the credentials and phone number.".format(error.status)}
        response_data = json.loads(response.get_bytes().decode("utf-8"))
        if not response_data.get("sid"):
            status = "Failed"
            result_message = "Twilio did not confirm the SMS. Check the Messaging Service and try again."
        else:
            result_message = "{} sent to {} by SMS.".format(message_type.lower(), client["full_name"])

    app_tables.marketing_messages.add_row(
        customer_email=email,
        customer_name=client["full_name"],
        message_type=message_type,
        channel=channel,
        subject=subject_text if channel == "email" else "",
        content=message,
        sent_at=sent_at,
        sent_by=current["email"],
        status=status,
    )
    if status == "Failed":
        return {"ok": False, "message": result_message}
    return {"ok": True, "message": result_message if channel == "sms" else "{} sent to {} by email.".format(message_type.lower(), client["full_name"])}


@anvil.server.callable(require_user=True)
def save_consultation_question(
    question_id: str | None,
    question: str,
    required: bool,
    active: bool,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, QUESTION_EDITOR_ROLES):
        return {"ok": False, "message": "You do not have permission to edit consultation questions."}
    question_text = question.strip() if isinstance(question, str) else ""
    if not question_text or len(question_text) > 240:
        return {"ok": False, "message": "Enter a consultation question under 240 characters."}
    if not isinstance(required, bool) or not isinstance(active, bool):
        return {"ok": False, "message": "Choose whether the question is required and published."}
    existing_row = app_tables.consultation_questions.get_by_id(question_id) if question_id else None
    if question_id and existing_row is None:
        return {"ok": False, "message": "Consultation question not found. Refresh the dashboard."}
    if active and (existing_row is None or not existing_row["active"]):
        if len(app_tables.consultation_questions.search(active=True)) >= 30:
            return {"ok": False, "message": "The public consultation form can have up to 30 custom questions."}
    now = datetime.now()
    if question_id:
        if existing_row is None:
            return {"ok": False, "message": "Consultation question not found. Refresh the dashboard."}
        existing_row.update(question=question_text, required=required, active=active, updated_at=now)
        message = "Consultation question updated."
    else:
        rows = list(app_tables.consultation_questions.search())
        next_order = max((int(row["sort_order"] or 0) for row in rows), default=0) + 10
        app_tables.consultation_questions.add_row(
            question=question_text,
            required=required,
            active=active,
            sort_order=next_order,
            created_at=now,
            updated_at=now,
        )
        message = "Consultation question added to the public form."
    return {"ok": True, "message": message}


@anvil.server.callable(require_user=True)
def send_booking_invoice(booking_id: str, channel: str) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can send invoices."}
    if channel not in ("email", "sms"):
        return {"ok": False, "message": "Choose email or SMS for the invoice."}
    booking = app_tables.bookings.get_by_id(booking_id) if isinstance(booking_id, str) and booking_id else None
    if booking is None:
        return {"ok": False, "message": "Booking not found. Refresh the dashboard."}
    if booking["status"] == "cancelled":
        return {"ok": False, "message": "Invoices cannot be sent for cancelled bookings."}
    customer_email = (booking["customer_email"] or "").strip()
    customer_phone = (booking["customer_phone"] or "").strip()
    config, _ = _site_configuration()
    amount = _money(booking["price"])
    reference = str(booking["client_reference"] or booking.get_id())
    invoice_number = "SS-{}".format(reference[:12].upper())
    now = datetime.now()

    invoice = app_tables.invoices.get(booking_id=str(booking.get_id()))
    if invoice is None:
        invoice = app_tables.invoices.add_row(
            booking_id=str(booking.get_id()),
            invoice_number=invoice_number,
            amount=amount,
            email_sent_at=None,
            sms_sent_at=None,
            created_at=now,
        )

    appointment_date = booking["appointment_date"].strftime("%b %d, %Y") if booking["appointment_date"] else "Date to be confirmed"
    invoice_text = (
        "Invoice {} from {}\n"
        "Client: {}\n"
        "Service: {} ({})\n"
        "Appointment: {} at {}\n"
        "Amount due: USD ${:,.2f}\n"
        "Booking reference: {}"
    ).format(
        invoice_number,
        config["brand_title"],
        booking["customer_name"],
        booking["service_name"],
        booking["service_mode"],
        appointment_date,
        booking["time_slot"] or "Time to be confirmed",
        amount,
        reference,
    )

    if channel == "email":
        if not customer_email:
            return {"ok": False, "message": "This booking has no customer email address."}
        try:
            anvil.email.send(
                to=customer_email,
                from_name=config["brand_title"],
                subject="Invoice {} · {}".format(invoice_number, config["brand_title"]),
                text=invoice_text,
            )
        except anvil.email.SendFailure:
            return {"ok": False, "message": "The email service could not send this invoice. Check the app email settings and try again."}
        invoice["email_sent_at"] = now
        return {"ok": True, "message": "Invoice email sent to {}.".format(customer_email)}

    if not customer_phone:
        return {"ok": False, "message": "This booking has no customer phone number."}
    normalized_phone = "".join(character for character in customer_phone if character.isdigit() or character == "+")
    if not normalized_phone.startswith("+") or not normalized_phone[1:].isdigit() or len(normalized_phone) < 8:
        return {"ok": False, "message": "Enter the customer’s phone number in international format, for example +233..."}
    account_sid = anvil.secrets.get_secret("TWILIO_ACCOUNT_SID")
    auth_token = anvil.secrets.get_secret("TWILIO_AUTH_TOKEN")
    messaging_service_sid = anvil.secrets.get_secret("TWILIO_MESSAGING_SERVICE_SID")
    if not account_sid or not auth_token or not messaging_service_sid:
        return {"ok": False, "message": "Add the three Twilio credentials in App Secrets before sending SMS invoices."}
    sms_text = "{} · {} · {} · USD ${:,.2f} · Ref {}".format(
        invoice_number,
        booking["service_name"],
        appointment_date,
        amount,
        reference,
    )
    try:
        form_data = "&".join(
            "{}={}".format(key, anvil.http.url_encode(value))
            for key, value in {
                "To": normalized_phone,
                "MessagingServiceSid": messaging_service_sid,
                "Body": sms_text,
            }.items()
        )
        response = anvil.http.request(
            "https://api.twilio.com/2010-04-01/Accounts/{}/Messages.json".format(account_sid),
            method="POST",
            data=form_data,
            headers={"Content-Type": "application/x-www-form-urlencoded"},
            username=account_sid,
            password=auth_token,
            timeout=20,
        )
    except anvil.http.HttpError as error:
        return {"ok": False, "message": "Twilio rejected the SMS invoice (HTTP {}). Check the Twilio number and credentials.".format(error.status)}
    response_data = json.loads(response.get_bytes().decode("utf-8"))
    if not response_data.get("sid"):
        return {"ok": False, "message": "Twilio did not confirm the SMS. Check the Messaging Service and try again."}
    invoice["sms_sent_at"] = now
    return {"ok": True, "message": "Invoice SMS sent to {}.".format(normalized_phone)}


@anvil.server.callable(require_user=True)
def add_service(
    name: str,
    description: str,
    duration_minutes: int,
    price: float,
    mode: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage services."}
    service_name = name.strip() if isinstance(name, str) else ""
    details = description.strip() if isinstance(description, str) else ""
    try:
        duration = int(duration_minutes)
        amount = float(price)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid duration and price."}
    if not service_name or len(service_name) > 100:
        return {"ok": False, "message": "Enter a service name up to 100 characters."}
    if duration_minutes != duration or duration not in (30, 60, 90, 120) or not math.isfinite(amount) or amount <= 0 or amount > 10000:
        return {"ok": False, "message": "Choose a supported duration and a price between $0 and $10,000."}
    if mode not in ("Both", IN_CALL, OUT_CALL):
        return {"ok": False, "message": "Choose In-Call, Out-Call, or Both."}
    modes = [IN_CALL, OUT_CALL] if mode == "Both" else [mode]
    app_tables.services.add_row(
        name=service_name,
        description=details[:500],
        duration_minutes=duration,
        price=round(amount, 2),
        modes=modes,
        active=True,
    )
    return {"ok": True, "message": "Service added to the booking menu."}


@anvil.server.callable(require_user=True)
def update_service(
    service_id: str,
    name: str,
    description: str,
    duration_minutes: int,
    price: float,
    mode: str,
    active: bool,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can manage services."}
    if not isinstance(service_id, str) or not service_id:
        return {"ok": False, "message": "Choose a service to edit."}
    row = app_tables.services.get_by_id(service_id)
    if row is None:
        return {"ok": False, "message": "Service not found. Refresh the dashboard."}
    service_name = name.strip() if isinstance(name, str) else ""
    details = description.strip() if isinstance(description, str) else ""
    try:
        duration = int(duration_minutes)
        amount = float(price)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid duration and price."}
    if not service_name or len(service_name) > 100:
        return {"ok": False, "message": "Enter a service name up to 100 characters."}
    if duration_minutes != duration or duration not in (30, 60, 90, 120) or not math.isfinite(amount) or amount <= 0 or amount > 10000:
        return {"ok": False, "message": "Choose a supported duration and a price between $0 and $10,000."}
    if mode not in ("Both", IN_CALL, OUT_CALL):
        return {"ok": False, "message": "Choose In-Call, Out-Call, or Both."}
    if not isinstance(active, bool):
        return {"ok": False, "message": "Choose whether the service is available for booking."}
    modes = [IN_CALL, OUT_CALL] if mode == "Both" else [mode]
    row.update(
        name=service_name,
        description=details[:500],
        duration_minutes=duration,
        price=round(amount, 2),
        modes=modes,
        active=active,
    )
    return {"ok": True, "message": "Service updated."}


@anvil.server.callable(require_user=True)
def save_therapist_profile(
    employee_email: str,
    bio: str,
    specialties_text: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ADMIN_ROLES):
        return {"ok": False, "message": "Only an admin or owner can publish therapist profiles."}
    employee_email = employee_email.strip().lower() if isinstance(employee_email, str) else ""
    member = app_tables.users.get(email=employee_email)
    if member is None or not member.get("enabled", True) or member.get("role") != "therapist":
        return {"ok": False, "message": "Choose an active team member with the therapist role."}
    description = bio.strip() if isinstance(bio, str) else ""
    if len(description) > 600:
        return {"ok": False, "message": "Keep the therapist bio under 600 characters."}
    specialties = [
        item.strip()[:60]
        for item in (specialties_text.split(",") if isinstance(specialties_text, str) else [])
        if item.strip()
    ][:8]
    display_name = member.get("full_name") or employee_email.split("@")[0]
    row = app_tables.therapist_profiles.get(user_email=employee_email)
    values = {
        "user_email": employee_email,
        "display_name": display_name,
        "bio": description,
        "specialties": specialties,
        "active": True,
        "updated_at": datetime.now(),
    }
    if row is None:
        app_tables.therapist_profiles.add_row(**values)
    else:
        row.update(**values)
    return {"ok": True, "message": "Therapist profile published for online booking."}


@anvil.server.callable
def submit_consultation(
    client_reference: str,
    goals: str,
    focus_areas: str,
    pressure_preference: str,
    allergies: str,
    health_notes: str,
    consent: bool,
    custom_answers: list[dict[str, Any]] | None = None,
) -> dict[str, Any]:
    reference = client_reference.strip() if isinstance(client_reference, str) else ""
    booking = app_tables.bookings.get(client_reference=reference) if reference else None
    if booking is None:
        return {"ok": False, "message": "That booking reference could not be verified."}
    if app_tables.consultations.get(client_reference=reference) is not None:
        return {"ok": False, "message": "A consultation form is already saved for this booking."}
    if consent is not True:
        return {"ok": False, "message": "Please confirm that the therapist may review this information for your session."}
    values = [
        goals.strip() if isinstance(goals, str) else "",
        focus_areas.strip() if isinstance(focus_areas, str) else "",
        pressure_preference.strip() if isinstance(pressure_preference, str) else "",
        allergies.strip() if isinstance(allergies, str) else "",
        health_notes.strip() if isinstance(health_notes, str) else "",
    ]
    if any(len(value) > 1200 for value in values):
        return {"ok": False, "message": "Keep each consultation answer under 1,200 characters."}
    if custom_answers is None:
        custom_answers = []
    if not isinstance(custom_answers, list) or len(custom_answers) > 30:
        return {"ok": False, "message": "Refresh the consultation form and try again."}
    active_questions = {
        str(row.get_id()): row
        for row in _active_consultation_questions()
    }
    saved_answers = []
    seen_question_ids = set()
    for answer_item in custom_answers:
        if not isinstance(answer_item, dict):
            return {"ok": False, "message": "Refresh the consultation form and try again."}
        question_id = answer_item.get("id")
        question_id = str(question_id) if question_id is not None else ""
        answer = answer_item.get("answer")
        answer_text = answer.strip() if isinstance(answer, str) else ""
        question_row = active_questions.get(question_id)
        if question_row is None or question_id in seen_question_ids:
            return {"ok": False, "message": "The consultation questions changed. Refresh the page and try again."}
        if question_row["required"] and not answer_text:
            return {"ok": False, "message": "Please answer the required question: {}".format(question_row["question"])}
        if len(answer_text) > 1200:
            return {"ok": False, "message": "Keep each consultation answer under 1,200 characters."}
        seen_question_ids.add(question_id)
        saved_answers.append({
            "question_id": question_id,
            "question": question_row["question"],
            "answer": answer_text,
        })
    missing_required = [
        row["question"] for question_id, row in active_questions.items()
        if row["required"] and question_id not in seen_question_ids
    ]
    if missing_required:
        return {"ok": False, "message": "Refresh and answer the required question: {}".format(missing_required[0])}
    app_tables.consultations.add_row(
        client_reference=reference,
        goals=values[0],
        focus_areas=values[1],
        pressure_preference=values[2],
        allergies=values[3],
        health_notes=values[4],
        custom_answers=saved_answers,
        consent=True,
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Your private consultation form has been saved for the therapist."}


@anvil.server.callable
def submit_client_rating(
    client_reference: str,
    rating: int,
    comment: str = "",
) -> dict[str, Any]:
    reference = client_reference.strip() if isinstance(client_reference, str) else ""
    booking = app_tables.bookings.get(client_reference=reference) if reference else None
    if booking is None:
        return {"ok": False, "message": "That booking reference could not be verified."}
    if booking["status"] != "completed":
        return {"ok": False, "message": "You can rate a session after the studio marks it complete."}
    if app_tables.client_ratings.get(client_reference=reference) is not None:
        return {"ok": False, "message": "A rating has already been submitted for this session."}
    try:
        score = int(rating)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Choose a rating from 1 to 5."}
    if score not in (1, 2, 3, 4, 5):
        return {"ok": False, "message": "Choose a rating from 1 to 5."}
    note = comment.strip() if isinstance(comment, str) else ""
    if len(note) > 1000:
        return {"ok": False, "message": "Keep your comment under 1,000 characters."}
    app_tables.client_ratings.add_row(
        client_reference=reference,
        customer_name=booking["customer_name"],
        rating=score,
        comment=note,
        created_at=datetime.now(),
    )
    return {"ok": True, "message": "Thank you for sharing your feedback."}


@anvil.server.callable(require_user=True)
def update_client_profile(email: str, full_name: str, phone: str, notes: str) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can update CRM profiles."}
    client_email = email.strip().lower() if isinstance(email, str) else ""
    row = app_tables.crm_clients.get(email=client_email) if client_email else None
    booking = None
    if row is None:
        booking = next(
            (item for item in app_tables.bookings.search() if str(item["customer_email"] or "").lower() == client_email),
            None,
        )
        if booking is None:
            return {"ok": False, "message": "Choose a client from the CRM list."}
    name = full_name.strip() if isinstance(full_name, str) else ""
    client_phone = phone.strip() if isinstance(phone, str) else ""
    note = notes.strip() if isinstance(notes, str) else ""
    if not name or len(name) > 120:
        return {"ok": False, "message": "Enter a client name up to 120 characters."}
    if len(client_phone) > 40:
        return {"ok": False, "message": "Keep the phone number under 40 characters."}
    if len(note) > 1200:
        return {"ok": False, "message": "Keep CRM notes under 1,200 characters."}
    if row is None:
        app_tables.crm_clients.add_row(
            email=client_email,
            full_name=name,
            phone=client_phone,
            notes=note,
            updated_at=datetime.now(),
        )
    else:
        row.update(full_name=name, phone=client_phone, notes=note, updated_at=datetime.now())
    return {"ok": True, "message": "CRM profile saved."}


@anvil.server.callable(require_user=True)
def add_bar_product(
    name: str,
    category: str,
    price: float,
    quantity: float,
    reorder_level: float,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage the refreshment bar."}
    item_name = name.strip() if isinstance(name, str) else ""
    item_category = category.strip() if isinstance(category, str) else "Refreshments"
    try:
        amount, stock, reorder = float(price), float(quantity), float(reorder_level)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid price and stock values."}
    if not item_name or len(item_name) > 100:
        return {"ok": False, "message": "Enter a product name up to 100 characters."}
    if (
        not all(math.isfinite(value) for value in (amount, stock, reorder))
        or amount <= 0 or stock < 0 or reorder < 0
        or max(amount, stock, reorder) > 1_000_000
    ):
        return {"ok": False, "message": "Price must be positive and stock values cannot be negative."}
    app_tables.bar_products.add_row(
        name=item_name,
        category=item_category[:80] or "Refreshments",
        price=round(amount, 2),
        quantity=stock,
        reorder_level=reorder,
        active=True,
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Refreshment added to bar stock."}


@anvil.server.callable(require_user=True)
def update_bar_product(
    product_id: str,
    name: str,
    category: str,
    price: float,
    quantity: float,
    reorder_level: float,
    active: bool,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage the refreshment bar."}
    if not isinstance(product_id, str) or not product_id:
        return {"ok": False, "message": "Choose a refreshment to edit."}
    product = app_tables.bar_products.get_by_id(product_id)
    if product is None:
        return {"ok": False, "message": "Refreshment not found. Refresh the dashboard."}
    item_name = name.strip() if isinstance(name, str) else ""
    item_category = category.strip() if isinstance(category, str) else "Refreshments"
    try:
        amount, stock, reorder = float(price), float(quantity), float(reorder_level)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid price and stock values."}
    if not item_name or len(item_name) > 100:
        return {"ok": False, "message": "Enter a product name up to 100 characters."}
    if not isinstance(active, bool) or not all(math.isfinite(value) for value in (amount, stock, reorder)) or amount <= 0 or stock < 0 or reorder < 0 or max(amount, stock, reorder) > 1_000_000:
        return {"ok": False, "message": "Price must be positive and stock values cannot be negative."}
    product.update(
        name=item_name,
        category=item_category[:80] or "Refreshments",
        price=round(amount, 2),
        quantity=stock,
        reorder_level=reorder,
        active=active,
        updated_at=datetime.now(),
    )
    return {"ok": True, "message": "Refreshment updated."}


@anvil.server.callable(require_user=True)
def record_bar_sale(product_id: str, quantity: float, customer_email: str = "") -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to record bar sales."}
    try:
        units = float(quantity)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid quantity."}
    if not math.isfinite(units) or units <= 0 or units > 1000:
        return {"ok": False, "message": "Quantity must be greater than zero and at most 1,000."}
    if not isinstance(product_id, str) or not product_id:
        return {"ok": False, "message": "Choose a refreshment."}
    email = customer_email.strip().lower() if isinstance(customer_email, str) else ""
    return _complete_bar_sale(product_id, units, email, current["email"])


@in_transaction
def _complete_bar_sale(
    product_id: str,
    quantity: float,
    customer_email: str,
    sold_by: str,
) -> dict[str, Any]:
    product = app_tables.bar_products.get_by_id(product_id)
    if product is None or not product["active"]:
        return {"ok": False, "message": "That refreshment is no longer available."}
    current_stock = float(product["quantity"] or 0)
    if current_stock < quantity:
        return {"ok": False, "message": "There is not enough stock for that sale."}
    unit_price = _money(product["price"])
    total = round(unit_price * quantity, 2)
    product.update(quantity=current_stock - quantity, updated_at=datetime.now())
    app_tables.bar_sales.add_row(
        product_id=product_id,
        product_name=product["name"],
        quantity=quantity,
        unit_price=unit_price,
        total=total,
        customer_email=customer_email,
        sold_by=sold_by,
        sold_at=datetime.now(),
    )
    return {"ok": True, "message": "Refreshment sale recorded for USD {:,.2f}.".format(total)}


@anvil.server.callable(require_user=True)
def restock_bar_product(product_id: str, quantity: float) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, INVENTORY_ROLES):
        return {"ok": False, "message": "You do not have permission to manage the refreshment bar."}
    try:
        amount = float(quantity)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter a valid restock quantity."}
    if not math.isfinite(amount) or amount <= 0 or amount > 1_000_000:
        return {"ok": False, "message": "Restock quantity must be positive and under 1,000,000."}
    if not isinstance(product_id, str) or not product_id:
        return {"ok": False, "message": "Choose a refreshment to restock."}
    return _apply_bar_restock(product_id, amount)


@in_transaction
def _apply_bar_restock(product_id: str, amount: float) -> dict[str, Any]:
    product = app_tables.bar_products.get_by_id(product_id)
    if product is None or not product["active"]:
        return {"ok": False, "message": "That refreshment is no longer available."}
    updated_quantity = float(product["quantity"] or 0) + amount
    if updated_quantity > 1_000_000:
        return {"ok": False, "message": "Bar stock cannot exceed 1,000,000 units."}
    product.update(quantity=updated_quantity, updated_at=datetime.now())
    return {"ok": True, "message": "Refreshment stock updated."}


def _sales_summary(start_date: date, end_date: date) -> dict[str, Any]:
    massage_revenue = 0.0
    completed_sessions = 0
    for row in app_tables.bookings.search(status="completed"):
        appointment_date = row["appointment_date"]
        if appointment_date and start_date <= appointment_date <= end_date:
            massage_revenue += _money(row["price"])
            completed_sessions += 1
    bar_revenue = 0.0
    bar_transactions = 0
    for row in app_tables.bar_sales.search():
        sold_at = row["sold_at"]
        if sold_at and start_date <= sold_at.date() <= end_date:
            bar_revenue += _money(row["total"])
            bar_transactions += 1
    return {
        "massage_revenue": round(massage_revenue, 2),
        "bar_revenue": round(bar_revenue, 2),
        "total_revenue": round(massage_revenue + bar_revenue, 2),
        "completed_sessions": completed_sessions,
        "bar_transactions": bar_transactions,
    }


@anvil.server.callable(require_user=True)
def get_sales_summary(start_date: date, end_date: date) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, MANAGER_ROLES):
        return {"ok": False, "message": "Only admins, owners, and managers can view sales reports."}
    if isinstance(start_date, datetime):
        start_date = start_date.date()
    if isinstance(end_date, datetime):
        end_date = end_date.date()
    if not isinstance(start_date, date) or not isinstance(end_date, date) or end_date < start_date:
        return {"ok": False, "message": "Choose a valid date range."}
    if (end_date - start_date).days > 3660:
        return {"ok": False, "message": "Choose a date range of ten years or less."}
    result = _sales_summary(start_date, end_date)
    result["ok"] = True
    return result
