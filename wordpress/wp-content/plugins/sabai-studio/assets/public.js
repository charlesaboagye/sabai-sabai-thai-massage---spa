(function () {
  'use strict';

  const config = window.SabaiStudioConfig || {};
  const apiUrl = (config.apiUrl || '').replace(/\/$/, '');

  async function api(path, options) {
    const response = await fetch(apiUrl + path, Object.assign({
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' }
    }, options || {}));
    const body = await response.json();
    if (!response.ok) {
      throw new Error(body.message || 'The request could not be completed. Please try again.');
    }
    return body;
  }

  function localDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return year + '-' + month + '-' + day;
  }

  function setFeedback(form, message, kind) {
    const output = form.querySelector('[data-ss-feedback]');
    if (!output) return;
    output.textContent = message || '';
    output.classList.toggle('is-error', kind === 'error');
    output.classList.toggle('is-success', kind === 'success');
  }

  function formData(form) {
    const values = {};
    new FormData(form).forEach(function (value, key) {
      values[key] = value;
    });
    values.consent = form.querySelector('[name="consent"]')
      ? form.querySelector('[name="consent"]').checked
      : false;
    return values;
  }

  function initBooking(page) {
    const form = page.querySelector('[data-ss-form="booking"]');
    if (!form) return;

    const service = form.querySelector('[data-ss-service]');
    const mode = form.querySelector('[data-ss-mode]');
    const therapist = form.querySelector('[data-ss-therapist]');
    const date = form.querySelector('[data-ss-date]');
    const time = form.querySelector('[data-ss-time]');
    const addressWrap = form.querySelector('[data-ss-address-wrap]');
    const address = form.querySelector('[name="customer_address"]');
    const submit = form.querySelector('[type="submit"]');
    let settings = { advance_days: 90 };

    function setAddressVisibility() {
      const required = mode.value === 'Out-Call';
      addressWrap.hidden = !required;
      address.required = required;
    }

    function setModeChoices() {
      const selected = service.options[service.selectedIndex];
      let available = ['In-Call', 'Out-Call'];
      if (selected && selected.dataset.modes) {
        try {
          available = JSON.parse(selected.dataset.modes);
        } catch (error) {
          available = ['In-Call', 'Out-Call'];
        }
      }
      Array.from(mode.options).forEach(function (option) {
        option.hidden = !available.includes(option.value);
        option.disabled = option.hidden;
      });
      if (!available.includes(mode.value)) mode.value = available[0] || '';
      setAddressVisibility();
    }

    async function refreshSlots() {
      time.replaceChildren(new Option('Loading times…', ''));
      time.disabled = true;
      const dateValue = date.value;
      const serviceValue = service.value;
      const therapistValue = therapist.value;
      if (!dateValue || !serviceValue || !therapistValue) {
        time.replaceChildren(new Option('Choose a service, therapist and date', ''));
        return;
      }
      try {
        const query = new URLSearchParams({
          date: dateValue,
          service_id: serviceValue,
          therapist_id: therapistValue
        });
        const result = await api('/availability?' + query.toString());
        time.replaceChildren(new Option(result.slots.length ? 'Choose a time' : 'No times available', ''));
        result.slots.forEach(function (slot) {
          time.add(new Option(slot, slot));
        });
      } catch (error) {
        time.replaceChildren(new Option('Could not load times', ''));
        setFeedback(form, error.message, 'error');
      } finally {
        time.disabled = false;
      }
    }

    api('/public').then(function (data) {
      settings = data.settings || settings;
      const tomorrow = new Date();
      tomorrow.setDate(tomorrow.getDate() + 1);
      const latest = new Date();
      latest.setDate(latest.getDate() + Number(settings.advance_days || 90));
      date.min = localDate(tomorrow);
      date.max = localDate(latest);
      date.value = date.min;
      if (!service.value && service.options.length > 1) service.selectedIndex = 1;
      if (!therapist.value && therapist.options.length > 1) therapist.selectedIndex = 1;
      setModeChoices();
      refreshSlots();
    }).catch(function (error) {
      setFeedback(form, error.message, 'error');
    });

    service.addEventListener('change', function () {
      setModeChoices();
      refreshSlots();
    });
    mode.addEventListener('change', setAddressVisibility);
    date.addEventListener('change', refreshSlots);
    therapist.addEventListener('change', refreshSlots);

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      submit.disabled = true;
      setFeedback(form, 'Sending your request…');
      try {
        const result = await api('/bookings', { method: 'POST', body: JSON.stringify(formData(form)) });
        form.dataset.lastReference = result.reference;
        page.querySelectorAll('[data-ss-form="consultation"] [name="client_reference"], [data-ss-form="rating"] [name="client_reference"]').forEach(function (input) {
          input.value = result.reference;
        });
        if (result.checkout_url) {
          setFeedback(form, 'Booking saved. Redirecting to secure checkout…', 'success');
          window.location.assign(result.checkout_url);
          return;
        }
        setFeedback(form, result.message + ' Booking reference: ' + result.reference, 'success');
      } catch (error) {
        setFeedback(form, error.message, 'error');
      } finally {
        submit.disabled = false;
      }
    });
  }

  function initClientForms(page) {
    const routes = { consultation: '/consultations', rating: '/ratings' };
    Object.keys(routes).forEach(function (kind) {
      const form = page.querySelector('[data-ss-form="' + kind + '"]');
      if (!form) return;
      form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        setFeedback(form, 'Sending…');
        try {
          const result = await api(routes[kind], { method: 'POST', body: JSON.stringify(formData(form)) });
          setFeedback(form, result.message, 'success');
          form.reset();
        } catch (error) {
          setFeedback(form, error.message, 'error');
        } finally {
          button.disabled = false;
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.ss-page').forEach(function (page) {
      initBooking(page);
      initClientForms(page);
    });
  });
}());
