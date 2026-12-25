import MicroModal from "micromodal";
import IMask from "imask";
import { submitFormWithRecaptcha } from "./form-ajax.js";

/**
 * Заявки на отель, action `hotel_request`:
 * - общая форма внизу страницы — template-parts/hotel-page/request.php;
 * - модалка заявки на номер — template-parts/hotel-page/request-modal.php.
 *   Открывается кнопкой `.js-hotel-room-request` у номера без ссылки на
 *   бронирование; номер, питание, даты и цена уходят менеджеру в письме.
 */

const MODAL_ID = "modal-hotel-request";

const clearErrors = (form) => {
  form.querySelectorAll(".js-field-error").forEach((el) => {
    el.textContent = "";
  });
  form.querySelectorAll(".input-item.err").forEach((el) => {
    el.classList.remove("err");
  });
};

const showErrors = (form, errors) => {
  Object.entries(errors || {}).forEach(([field, message]) => {
    const errorEl = form.querySelector(`.js-field-error[data-error-for="${field}"]`);
    const input = form.querySelector(`[data-field="${field}"]`);

    if (errorEl) errorEl.textContent = message;
    input?.closest(".input-item")?.classList.add("err");
  });
};

const text = (root, selector) => root?.querySelector(selector)?.textContent.trim() || "";

/** Что выбрано в фильтре номеров. Дат нет — фильтра нет или дата из ссылки прошла. */
const readFilter = () => {
  const nights = text(document, ".js-hotel-nights");
  const flight = text(document, ".js-hotel-flight.is-active");
  const town = document.querySelector(".js-hotel-town-field:not([hidden])") ? text(document, ".js-hotel-town-label") : "";

  return { dates: nights && text(document, ".js-hotel-dates-value"), nights, guests: text(document, ".js-hotel-guests-label"), flight, town };
};

/** Фильтр строкой для письма: «15.02.2027 – 22.02.2027, 7 ночей, 2 взрослых, с перелётом, вылет: Москва». */
const filterText = ({ dates, nights, guests, flight, town }) =>
  [dates, nights, guests, flight.toLowerCase(), town && `вылет: ${town}`].filter(Boolean).join(", ");

/**
 * Общая форма: даты и гости из фильтра — плашками над полями и в письмо.
 * Фильтр меняет hotel-offers.js, здесь только следим за его текстом.
 */
const syncChosen = (form) => {
  const box = form.querySelector(".js-hotel-request-chosen");
  const filter = document.querySelector(".js-hotel-dates-value")?.closest("form");
  if (!box || !filter) return;

  const comment = form.querySelector('[data-field="comment"]');
  const placeholder = comment?.placeholder;

  const render = () => {
    const chosen = readFilter();
    const value = chosen.dates ? filterText(chosen) : "";
    const input = form.querySelector(".js-form-offer-dates");
    if (input.value === value && !box.hidden === Boolean(value)) return;

    input.value = value;
    box.hidden = !value;
    if (comment) comment.placeholder = value ? "Пожелания к номеру" : placeholder;
    box.replaceChildren(
      ...(value ? [chosen.dates, chosen.nights, chosen.guests, chosen.town && `Вылет: ${chosen.town}`] : [])
        .filter(Boolean)
        .map((label) => {
          const chip = document.createElement("span");
          chip.className = "ui-chip ui-chip--gray";
          chip.textContent = label;
          return chip;
        })
    );
  };

  new MutationObserver(render).observe(filter, {
    childList: true,
    characterData: true,
    subtree: true,
    attributes: true,
    attributeFilter: ["class", "hidden"],
  });
  render();
};

/** Номер, питание, даты и цена по кнопке номера. Питание и цена — выбранного тарифа. */
const readRoom = (button) => {
  const room = button.closest(".hp-room");
  const offer = room?.querySelector(".hp-offer.is-active");
  const price = text(offer, ".hp-offer__price");

  /* «Размещение в номере» — заглушка тарифа без питания, в заявке она ничего не говорит. */
  const meal = text(offer, ".hp-offer__meal");

  return {
    room: text(room, ".hp-room__title"),
    meal: meal === "Размещение в номере" ? "" : meal,
    dates: filterText(readFilter()),
    price: price ? [price, text(room, ".js-room-when")].filter(Boolean).join(". ") : "",
  };
};

const fillModal = (modal, data) => {
  const form = modal.querySelector(".js-hotel-request-form");
  const setVal = (selector, value) => {
    const input = form.querySelector(selector);
    if (input) input.value = value;
  };

  setVal(".js-form-room-name", data.room);
  setVal(".js-form-offer-meal", data.meal);
  setVal(".js-form-offer-dates", data.dates);
  setVal(".js-form-offer-price", data.price);

  const list = modal.querySelector(".js-hotel-request-details");
  if (!list) return;

  const items = [
    ["Номер", data.room],
    ["Питание", data.meal],
    ["Даты", data.dates],
    ["Цена", data.price],
  ].filter(([, value]) => value);

  list.replaceChildren(
    ...items.map(([key, value]) => {
      const li = document.createElement("li");
      li.className = "modal-program-booking__details-item";

      const k = document.createElement("span");
      k.className = "modal-program-booking__details-key";
      k.textContent = key;

      const v = document.createElement("span");
      v.className = "modal-program-booking__details-value";
      v.textContent = value;

      li.append(k, v);
      return li;
    })
  );
  list.hidden = items.length === 0;
};

const initForm = (form) => {
  const status = form.querySelector(".js-hotel-request-status");

  /** Меняет только состояние статуса — служебные классы остаются на месте. */
  const setStatus = (state, message) => {
    if (!status) return;
    status.classList.remove("loading", "success", "error");
    if (state) status.classList.add(state);
    status.textContent = message;
  };

  const pageUrl = form.querySelector(".js-form-page-url");
  if (pageUrl) pageUrl.value = window.location.href;

  syncChosen(form);

  /* Есть только у общей формы: после отправки встаёт на место полей. */
  const done = form.parentElement.querySelector(".js-hotel-request-done");

  const phone = form.querySelector(".js-phone-mask");
  if (phone) IMask(phone, { mask: "+{7} (000) 000-00-00" });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    clearErrors(form);

    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    setStatus("loading", "Отправляем…");

    try {
      const result = await submitFormWithRecaptcha(new FormData(form));

      if (result.success) {
        if (done) {
          done.querySelector(".js-hotel-request-done-phone").textContent = phone?.value || "";
          done.hidden = false;
          form.hidden = true;
        }
        setStatus("success", result.data?.message || "Заявка отправлена, мы свяжемся с вами");
        form.reset();
        if (pageUrl) pageUrl.value = window.location.href;
      } else {
        setStatus("error", result.data?.message || "Не удалось отправить заявку");
        showErrors(form, result.data?.errors);
      }
    } catch (error) {
      setStatus("error", "Не удалось отправить заявку, попробуйте позже");
    } finally {
      button.disabled = false;
    }
  });

  return { setStatus };
};

export const initHotelRequestForm = () => {
  const forms = document.querySelectorAll(".js-hotel-request-form");
  if (!forms.length) return;

  const controls = new Map();
  forms.forEach((form) => controls.set(form, initForm(form)));

  const modal = document.getElementById(MODAL_ID);
  if (!modal) return;

  document.addEventListener("click", (event) => {
    const button = event.target.closest(".js-hotel-room-request");
    if (!button) return;

    const form = modal.querySelector(".js-hotel-request-form");
    clearErrors(form);
    controls.get(form)?.setStatus("", "");
    fillModal(modal, readRoom(button));

    MicroModal.show(MODAL_ID, { disableScroll: true, awaitCloseAnimation: true });
  });
};
