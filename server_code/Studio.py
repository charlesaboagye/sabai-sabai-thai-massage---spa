from datetime import date, datetime, timedelta
import math
import secrets
from typing import Any

import anvil.server
import anvil.users
from anvil.tables import app_tables, in_transaction


IN_CALL = "In-Call"
OUT_CALL = "Out-Call"
BOOKING_SLOTS = ["09:00", "11:00", "13:00", "15:00", "17:00"]
TRAVEL_FEE = 25.0
ROLES = ("owner", "manager", "therapist", "receptionist")
BOOKING_STATUSES = ("pending", "confirmed", "completed", "cancelled")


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
        if len(app_tables.users.search(role="owner")) == 0:
            role = "owner"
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
    if appointment_date > date.today() + timedelta(days=90):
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
        slot for slot in BOOKING_SLOTS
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
) -> dict[str, Any]:
    _seed_services()
    if isinstance(appointment_date, datetime):
        appointment_date = appointment_date.date()
    if not isinstance(appointment_date, date) or appointment_date <= date.today():
        return {"ok": False, "message": "Choose a date starting tomorrow."}
    if appointment_date > date.today() + timedelta(days=90):
        return {"ok": False, "message": "Bookings are available up to 90 days ahead."}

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
        price = round(price + TRAVEL_FEE, 2)
    if time_slot not in BOOKING_SLOTS:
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
    is_manager = role in ("owner", "manager")
    can_bookings = role in ("owner", "manager", "receptionist", "therapist")
    can_inventory = role in ("owner", "manager", "receptionist")
    can_clients = role in ("owner", "manager")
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
        for row in app_tables.bar_products.search(active=True):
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
                "low_stock": low_stock,
                "detail": "{} in stock · USD {:,.2f} · {}".format(
                    quantity, _money(row["price"]), "RESTOCK" if low_stock else row["category"] or "Ready to serve"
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
            "hourly_rate": _money(row["hourly_rate"]),
            "gross_pay": _money(row["gross_pay"]),
            "status": row["status"],
            "payroll_detail": "{} · {} hours at ${:,.2f}/hr · {}".format(
                row["period_start"].strftime("%b %d, %Y") if row["period_start"] else "",
                float(row["hours"] or 0),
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
                ),
            })
        clients.sort(key=lambda item: item["full_name"].lower())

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
                "detail": "Goals: {} | Focus: {} | Pressure: {} | Allergies: {} | Health notes: {}".format(
                    row["goals"] or "Not specified",
                    row["focus_areas"] or "Not specified",
                    row["pressure_preference"] or "Not specified",
                    row["allergies"] or "None reported",
                    row["health_notes"] or "None reported",
                ),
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
                "detail": "Goals: {} | Focus: {} | Pressure: {} | Allergies: {} | Health notes: {}".format(
                    row["goals"] or "Not specified",
                    row["focus_areas"] or "Not specified",
                    row["pressure_preference"] or "Not specified",
                    row["allergies"] or "None reported",
                    row["health_notes"] or "None reported",
                ),
            })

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
        "is_manager": is_manager,
        "can_inventory": can_inventory,
        "can_clients": can_clients,
        "can_consultations": is_manager or role == "therapist",
        "stats": stats,
        "bookings": bookings,
        "staff": staff,
        "payroll": payroll,
        "inventory": inventory,
        "bar_products": bar_products,
        "therapist_profiles": therapist_profiles,
        "clients": clients,
        "consultations": consultation_records,
        "ratings": ratings,
        "services": services,
    }


@anvil.server.callable(require_user=True)
def update_booking_status(booking_id: str, status: str) -> dict[str, Any]:
    user = _profile()
    if not _has_role(user, ("owner", "manager", "receptionist", "therapist")):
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
    if not _has_role(current, ("owner",)):
        return {"ok": False, "message": "Only an owner can manage team roles and pay rates."}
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
    if target.get_id() == current.get_id() and role != "owner":
        return {"ok": False, "message": "Keep at least one owner account active."}
    if target.get("role") == "owner" and role != "owner" and len(app_tables.users.search(role="owner")) <= 1:
        return {"ok": False, "message": "The studio needs at least one owner."}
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
    if not _has_role(current, ("owner", "manager", "receptionist")):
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
def adjust_inventory(item_id: str, quantity_change: float) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager", "receptionist")):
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
def add_payroll_record(employee_email: str, period_start: date, hours: float) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager")):
        return {"ok": False, "message": "Only owners and managers can create payroll records."}
    if isinstance(period_start, datetime):
        period_start = period_start.date()
    if not isinstance(period_start, date) or period_start > date.today():
        return {"ok": False, "message": "Choose a valid payroll period start date."}
    try:
        worked_hours = float(hours)
    except (TypeError, ValueError):
        return {"ok": False, "message": "Enter valid hours worked."}
    if not math.isfinite(worked_hours) or worked_hours <= 0 or worked_hours > 400:
        return {"ok": False, "message": "Hours must be greater than zero and at most 400."}
    employee = app_tables.users.get(email=employee_email)
    if employee is None or not employee.get("enabled", True) or employee.get("role") not in ("manager", "therapist", "receptionist"):
        return {"ok": False, "message": "Choose an active team member."}
    hourly_rate = _money(employee.get("pay_rate"))
    if hourly_rate <= 0:
        return {"ok": False, "message": "Set this team member’s hourly rate before running payroll."}
    gross_pay = round(worked_hours * hourly_rate, 2)
    app_tables.payroll_records.add_row(
        employee_email=employee["email"],
        period_start=period_start,
        hours=worked_hours,
        hourly_rate=hourly_rate,
        gross_pay=gross_pay,
        status="draft",
        created_at=datetime.now(),
    )
    return {"ok": True, "message": f"Draft payroll record created for ${gross_pay:,.2f}."}


@anvil.server.callable(require_user=True)
def update_payroll_status(record_id: str, status: str) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager")):
        return {"ok": False, "message": "Only owners and managers can update payroll."}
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
def add_service(
    name: str,
    description: str,
    duration_minutes: int,
    price: float,
    mode: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager")):
        return {"ok": False, "message": "Only owners and managers can manage services."}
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
def save_therapist_profile(
    employee_email: str,
    bio: str,
    specialties_text: str,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner",)):
        return {"ok": False, "message": "Only an owner can publish therapist profiles."}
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
    app_tables.consultations.add_row(
        client_reference=reference,
        goals=values[0],
        focus_areas=values[1],
        pressure_preference=values[2],
        allergies=values[3],
        health_notes=values[4],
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
def update_client_notes(email: str, notes: str) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager")):
        return {"ok": False, "message": "Only owners and managers can update CRM notes."}
    client_email = email.strip().lower() if isinstance(email, str) else ""
    row = app_tables.crm_clients.get(email=client_email) if client_email else None
    if row is None:
        booking = next(
            (item for item in app_tables.bookings.search() if str(item["customer_email"] or "").lower() == client_email),
            None,
        )
        if booking is None:
            return {"ok": False, "message": "Choose a client from the CRM list."}
    note = notes.strip() if isinstance(notes, str) else ""
    if len(note) > 1200:
        return {"ok": False, "message": "Keep CRM notes under 1,200 characters."}
    if row is None:
        app_tables.crm_clients.add_row(
            email=client_email,
            full_name=booking["customer_name"],
            phone=booking["customer_phone"],
            notes=note,
            updated_at=datetime.now(),
        )
    else:
        row.update(notes=note, updated_at=datetime.now())
    return {"ok": True, "message": "CRM notes saved."}


@anvil.server.callable(require_user=True)
def add_bar_product(
    name: str,
    category: str,
    price: float,
    quantity: float,
    reorder_level: float,
) -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager", "receptionist")):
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
def record_bar_sale(product_id: str, quantity: float, customer_email: str = "") -> dict[str, Any]:
    current = _profile()
    if not _has_role(current, ("owner", "manager", "receptionist")):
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
    if not _has_role(current, ("owner", "manager", "receptionist")):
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
    if not _has_role(current, ("owner", "manager")):
        return {"ok": False, "message": "Only owners and managers can view sales reports."}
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
