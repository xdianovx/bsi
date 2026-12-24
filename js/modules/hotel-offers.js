/**
 * Подбор тарифов на странице отеля.
 *
 * Цену заезда считает хаб: витрина отправляет дату и число ночей в
 * `bsi_hotels_api_quote`, а тот идёт в `/v1/hotels/{id}/quote`. Оттуда же
 * приходит ссылка брони с датами — у отеля она без них.
 *
 * Пока хаб считает, в карточках стоят питания с заглушками вместо цен: старая
 * сумма под новыми датами врала бы. Без JS остаётся цена за ночь.
 *
 * Гости и перелёт (вылет всегда из Москвы) уходят тем же запросом. Выбор лежит
 * в адресе страницы, поэтому ссылкой на него можно поделиться.
 */

import flatpickr from "flatpickr";
import { Russian } from "flatpickr/dist/l10n/ru.js";

/* Сколько ночей можно выбрать: степпер и календарь. */
const NIGHTS_MIN = 1;
const NIGHTS_MAX = 21;
/* Пределы хаба на гостей. */
const GUESTS = { adults: [1, 6], children: [0, 4] };
/* Месяц с перелётом хаб собирает до 15 секунд, с запасом — 40. */
const TIMEOUT = 45000;

/** Запрос к обработчику темы. Сбой и таймаут — null. */
const post = async (params) => {
  const abort = new AbortController();
  const timer = window.setTimeout(() => abort.abort(), TIMEOUT);
  try {
    const response = await fetch(window.ajax?.url || window.ajaxurl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: new URLSearchParams(params),
      signal: abort.signal,
    });
    return await response.json();
  } catch (error) {
    return null;
  } finally {
    window.clearTimeout(timer);
  }
};

/** Гости и перелёт для запроса. */
const partyParams = (state) => ({
  adults: String(state.adults),
  children: String(state.children),
  flight: state.flight ? "1" : "",
});

/** Дата в «2026-09-08» — в этом виде её знают хаб и календарь номера. */
const isoDate = (date) => {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${date.getFullYear()}-${month}-${day}`;
};

/** Дата из «2026-09-08» без сдвига часового пояса. */
const toDate = (iso) => new Date(`${iso}T00:00:00`);

/** Дата выезда: заезд + ночи. */
const checkOut = (iso, nights) => {
  const date = toDate(iso);
  date.setDate(date.getDate() + nights);
  return date;
};

/** Текст поля дат: «7 – 10 дек» / «30 дек – 2 янв». */
const rangeText = (iso, nights) => {
  const from = toDate(iso);
  const to = checkOut(iso, nights);
  const month = window.innerWidth > 768 ? "long" : "short";
  const fmt = (d) => d.toLocaleDateString("ru-RU", { day: "numeric", month }).replace(".", "");
  return from.getMonth() === to.getMonth() ? `${from.getDate()} – ${fmt(to)}` : `${fmt(from)} – ${fmt(to)}`;
};

const escapeHtml = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (char) => {
    const map = {
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    };
    return map[char];
  });

const nightsLabel = (nights) => {
  const n = Math.abs(nights) % 100;
  const n1 = n % 10;
  if (n > 10 && n < 20) return `${nights} ночей`;
  if (n1 > 1 && n1 < 5) return `${nights} ночи`;
  if (n1 === 1) return `${nights} ночь`;
  return `${nights} ночей`;
};

/** «2026-09-10» → «10 сентября». */
const dayLabel = (iso) => toDate(iso).toLocaleDateString("ru-RU", { day: "numeric", month: "long" });

const plural = (n, one, few, many) => {
  const n10 = n % 10;
  const n100 = n % 100;
  if (n10 === 1 && n100 !== 11) return one;
  if (n10 >= 2 && n10 <= 4 && (n100 < 10 || n100 >= 20)) return few;
  return many;
};

/** «2 взрослых, 1 ребёнок»; на мобилке с детьми — «3 гостя», иначе не влезает. */
const guestsLabel = ({ adults, children }) => {
  if (children && window.innerWidth <= 768) {
    return `${adults + children} ${plural(adults + children, "гость", "гостя", "гостей")}`;
  }
  return [
    `${adults} ${plural(adults, "взрослый", "взрослых", "взрослых")}`,
    children ? `${children} ${plural(children, "ребёнок", "ребёнка", "детей")}` : "",
  ]
    .filter(Boolean)
    .join(", ");
};

/** «за 2 взрослых, 7 ночей, с перелётом». */
const whenLabel = (state) =>
  `за ${state.adults === 1 ? "1 взрослого" : `${state.adults} взрослых`}${
    state.children ? ` и ${state.children} ${plural(state.children, "ребёнка", "детей", "детей")}` : ""
  }, ${nightsLabel(state.nights)}${state.flight ? ", с перелётом" : ""}`;

/** Выбор из адреса: ?checkin=2027-02-15&nights=7&adults=2&children=1&flight=1 */
const readUrl = (state, canFly) => {
  const query = new URLSearchParams(window.location.search);
  const number = (name, [min, max], fallback) => {
    const value = Number.parseInt(query.get(name) || "", 10);
    return value >= min && value <= max ? value : fallback;
  };
  const date = query.get("checkin") || "";
  if (/^\d{4}-\d{2}-\d{2}$/.test(date) && date >= isoDate(new Date()) && !Number.isNaN(toDate(date).getTime())) {
    state.date = date;
  }
  state.nights = number("nights", [NIGHTS_MIN, NIGHTS_MAX], state.nights);
  state.adults = number("adults", GUESTS.adults, state.adults);
  state.children = number("children", GUESTS.children, state.children);
  state.flight = canFly && query.get("flight") === "1";
};

const writeUrl = (state) => {
  const url = new URL(window.location.href);
  const set = (name, value) => (value ? url.searchParams.set(name, value) : url.searchParams.delete(name));
  set("checkin", state.date);
  set("nights", String(state.nights));
  set("adults", state.adults === 2 ? "" : String(state.adults));
  set("children", state.children ? String(state.children) : "");
  set("flight", state.flight ? "1" : "");
  window.history.replaceState(window.history.state, "", url);
};

/**
 * Строка тарифа: отметка выбора, питание и размещение, сумма.
 * Первый тариф номера выбран; клик выбирает другой (бронь у номера общая,
 * выбор подсказывает, какую цену гость смотрит).
 */
const offerRow = ({ meal, placement, price, original, sub, flight, booking, waiting }, active) => `
  <button type="button" class="hp-offer js-room-offer${active ? " is-active" : ""}" data-booking="${escapeHtml(booking)}">
    <span class="hp-offer__radio"></span>
    <span class="hp-offer__terms">
      <span class="hp-offer__meal">${escapeHtml(meal)}</span>
      ${placement || sub ? `<span class="hp-offer__placement">${escapeHtml([placement, sub].filter(Boolean).join(" · "))}</span>` : ""}
      ${flight ? `<span class="hp-offer__placement">${escapeHtml(flight)}</span>` : ""}
    </span>
    ${waiting ? '<span class="hp-offer__skeleton"></span>' : ""}
    ${price ? `<span class="hp-offer__prices"><span class="hp-offer__price">${escapeHtml(price)}</span>${
      original ? `<span class="hp-offer__original">${escapeHtml(original)}</span>` : ""
    }</span>` : ""}
  </button>
`;

/** Мобильная панель: даты фильтра и минимальная цена на них среди номеров с местами. */
const syncBuybar = (list, state, status = "") => {
  const dates = document.querySelector(".js-buybar-dates");
  const price = document.querySelector(".js-buybar-price");
  if (!dates || !price || !state.date) return;

  dates.textContent = `${rangeText(state.date, state.nights)} · ${nightsLabel(state.nights)}`;

  if (status) {
    price.textContent = status;
    return;
  }

  const totals = Array.from(list.querySelectorAll(".hp-room:not(.is-soldout) .js-room-total"))
    .map((el) => ({ text: el.textContent.trim(), value: parseFloat(el.textContent.replace(/[^\d.,]/g, "").replace(",", ".")) }))
    .filter((item) => item.value > 0)
    .sort((a, b) => a.value - b.value);

  price.textContent = totals.length ? `от ${totals[0].text}` : "Нет мест на эти даты";
};

const initBuybar = ({ form, list, state, calendar }) => {
  const bar = document.querySelector(".js-hotel-buybar");
  if (!bar) return;

  // Тап по датам — к фильтру и сразу календарь.
  bar.querySelector(".js-buybar-dates")?.addEventListener("click", () => {
    form.scrollIntoView({ behavior: "smooth", block: "center" });
    window.setTimeout(() => calendar?.open(), 400);
  });

  if ("IntersectionObserver" in window) {
    new IntersectionObserver((entries) => {
      entries.forEach((entry) => bar.classList.toggle("is-away", entry.isIntersecting));
    }).observe(list);
  }
};

/**
 * Крупная сумма над кнопкой и ссылка брони — по выбранному тарифу номера.
 * С перелётом ссылка у каждого тарифа своя: у рейсов разные цены.
 */
const syncRoomTotal = (room) => {
  const row = room?.querySelector(".hp-offer.is-active");
  const total = room?.querySelector(".js-room-total");
  const original = room?.querySelector(".js-room-original");
  if (total) total.textContent = row?.querySelector(".hp-offer__price")?.textContent || "";
  if (original) original.textContent = row?.querySelector(".hp-offer__original")?.textContent || "";

  const cta = room?.querySelector("a.hp-room__cta");
  if (cta) {
    if (!cta.dataset.base) cta.dataset.base = cta.href;
    cta.href = row?.dataset.booking || room.dataset.booking || cta.dataset.base;
  }
};

export const initHotelOffers = () => {
  const form = document.querySelector(".js-hotel-search");
  const list = document.querySelector(".js-hotel-rooms");
  const json = document.querySelector(".js-hotel-offers");

  if (!list) {
    return;
  }

  initRoomsMore(list);
  initRoomCards(list);

  if (!form || !json) {
    return;
  }

  let data;
  try {
    data = JSON.parse(json.textContent || "[]");
  } catch (error) {
    return;
  }

  const hotel = form.dataset.hotel;
  const note = document.querySelector(".js-hotel-search-note");
  const dateSelect = form.querySelector(".js-hotel-date");
  const nightsInput = form.querySelector(".js-hotel-nights");
  const nightsText = form.querySelector(".js-hotel-nights-label");
  const mealButtons = Array.from(form.querySelectorAll(".js-hotel-meal"));

  const byRoom = new Map(data.map((room) => [String(room.id), room]));

  const ROOMS_VISIBLE = 4;

  const state = {
    date: form.dataset.defaultDate || dateSelect?.value || "",
    nights: Number(form.dataset.defaultNights) || 3,
    meal: "",
    adults: 2,
    children: 0,
    flight: false,
  };

  const flightButtons = Array.from(form.querySelectorAll(".js-hotel-flight"));
  const hint = form.querySelector(".js-hotel-hint");
  const canFly = () => flightButtons.some((button) => button.dataset.flight && !button.disabled);
  readUrl(state, canFly());

  /* Самый короткий тур с перелётом. Короче выбрать нельзя: поднимаем ночи и
     говорим почему, а без перелёта возвращаем, что было. */
  const flightMin = Number(form.dataset.flightMin) || 0;
  let raisedFrom = 0;
  const fitNights = () => {
    if (state.flight && flightMin && state.nights < flightMin) {
      raisedFrom = state.nights;
      state.nights = flightMin;
      return `Было ${nightsLabel(raisedFrom)}, поставили ${flightMin}: короче туры с перелётом в этот отель не продаются`;
    }
    if (!state.flight && raisedFrom) {
      if (state.nights === flightMin) state.nights = raisedFrom;
      raisedFrom = 0;
    }
    return "";
  };
  const setHint = (text) => {
    if (!hint) return;
    hint.textContent = text;
    hint.hidden = !text;
  };
  const NO_FLIGHTS = "С перелётом этот отель не продаётся";

  /* Каждый расчёт получает номер: пока ходим к хабу, пользователь успевает
     выбрать другую дату, и старый ответ рисовать нельзя. */
  let request = 0;

  /** Контролы фильтра и подписи карточек — по состоянию. */
  const syncControls = () => {
    if (nightsInput) nightsInput.value = String(state.nights);
    if (nightsText) nightsText.textContent = nightsLabel(state.nights);
    form.querySelectorAll(".js-hotel-nights-step").forEach((button) => {
      const step = Number(button.dataset.step);
      button.disabled = (step < 0 && state.nights <= NIGHTS_MIN) || (step > 0 && state.nights >= NIGHTS_MAX);
    });
    mealButtons.forEach((button) => button.classList.toggle("is-active", button.dataset.meal === state.meal));
    const mealLabel = form.querySelector(".js-hotel-meal-label");
    if (mealLabel) mealLabel.textContent = mealButtons.find((button) => button.dataset.meal === state.meal)?.textContent.trim() || "";

    form.querySelector(".js-hotel-guests-label").textContent = guestsLabel(state);
    form.querySelectorAll(".js-hotel-guest-value").forEach((el) => {
      el.textContent = String(state[el.dataset.guest]);
    });
    form.querySelectorAll(".js-hotel-guest-step").forEach((button) => {
      const [min, max] = GUESTS[button.dataset.guest];
      const next = state[button.dataset.guest] + Number(button.dataset.step);
      button.disabled = next < min || next > max;
    });
    flightButtons.forEach((button) => button.classList.toggle("is-active", Boolean(button.dataset.flight) === state.flight));
    if (dateSelect && state.date) dateSelect.value = state.date;

    list.querySelectorAll(".js-room-when").forEach((el) => {
      el.textContent = whenLabel(state);
    });
  };

  /** Какой тариф выбрать в карточке: питание из фильтра, иначе первый. */
  const activeIndex = (codes) => Math.max(0, codes.indexOf(state.meal));

  /** Питания номера без цен: пока хаб считает или если он не ответил. */
  const renderKnown = (room, container, waiting) => {
    const meals = room?.meals || [];

    if (!meals.length) {
      container.innerHTML = waiting ? "" : '<p class="hp-room__empty">Цены уточняются</p>';
    } else {
      const active = activeIndex(meals.map((meal) => meal.code));
      container.innerHTML = meals
        .map((meal, index) => offerRow({ meal: meal.label, placement: meal.placement_label, waiting }, index === active))
        .join("");
    }
    syncRoomTotal(container.closest(".hp-room"));
  };

  /* Сообщение вместо списка номеров или над ним. */
  const message = document.querySelector(".js-hotel-message");
  const showMessage = (title, text = "", actions = []) => {
    if (!message) return;
    message.hidden = !title;
    message.querySelector(".js-hotel-message-title").textContent = title;
    const textEl = message.querySelector(".js-hotel-message-text");
    textEl.textContent = text;
    textEl.hidden = !text;
    const holder = message.querySelector(".js-hotel-message-actions");
    holder.replaceChildren(
      ...actions.map(({ label, run }) => {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "ui-choice";
        button.textContent = label;
        button.addEventListener("click", run);
        return button;
      })
    );
    holder.hidden = !actions.length;
  };

  /** Пустой ответ: что есть рядом. Даты берём из уже спрошенного календаря. */
  const showEmpty = ({ soldFromNights, soldOut }) => {
    const flight = state.flight ? " с перелётом" : "";
    if (soldFromNights > state.nights && soldFromNights <= NIGHTS_MAX) {
      showMessage(`На эти даты${flight} продаётся от ${soldFromNights} ночей`, "", [
        { label: `Показать ${nightsLabel(soldFromNights)}`, run: () => change({ nights: soldFromNights }) },
      ]);
      return;
    }
    const near = calendar?.nearestDates() || [];
    const title = soldOut
      ? "Мест нет: все номера на эти даты закрыты"
      : state.flight
        ? "На эти даты туров с перелётом нет"
        : "На эти даты предложений нет";
    showMessage(
      title,
      near.length ? `Ближайшие даты${flight}:` : "Выберите другие даты или длительность",
      near.map((iso) => ({ label: dayLabel(iso), run: () => change({ date: iso }) }))
    );
  };

  /** Ответ хаба: точные суммы за выбранный заезд. */
  const renderQuotes = (quotes, nights, booking) => {
    const byRoomId = new Map();

    quotes.forEach((quote) => {
      if (!byRoomId.has(quote.room)) byRoomId.set(quote.room, []);
      byRoomId.get(quote.room).push(quote);
    });

    let total = 0;

    list.querySelectorAll(".hp-room").forEach((room) => {
      const rows = byRoomId.get(String(room.dataset.room)) || [];
      const container = room.querySelector(".js-room-offers");

      if (rows.length) {
        const active = activeIndex(rows.map((row) => row.meal));
        container.innerHTML = rows
          .map((row, index) => offerRow({
            meal: row.mealLabel,
            placement: row.placementLabel,
            price: row.price,
            original: row.priceOriginal,
            sub: [row.stayLabel, row.confirmation === "instant" ? "мгновенное подтверждение" : ""].filter(Boolean).join(" · "),
            flight: row.flight,
            booking: row.booking,
          }, index === active))
          .join("");
        // Ссылка брони от хаба уже содержит даты выбранного заезда.
        room.dataset.booking = booking;
        syncRoomTotal(room);
        // «Нашли N вариантов» — по выбранному питанию, если оно задано.
        total += state.meal === "" ? rows.length : rows.filter((row) => row.meal === state.meal).length;
      } else {
        container.innerHTML = "";
      }

      room.classList.toggle("is-soldout", rows.length === 0);
    });

    arrangeRooms();
    return total;
  };

  /* Номера без мест на выбранные даты не показываем. Из остальных, пока
     «Показать ещё» не нажата, видны первые четыре; счётчик кнопки — по ним. */
  const arrangeRooms = () => {
    const rooms = Array.from(list.querySelectorAll(".hp-room"));
    const available = rooms.filter((room) => !room.classList.contains("is-soldout"));
    const more = document.querySelector(".js-hotel-rooms-more");

    available.forEach((room, index) => room.classList.toggle("is-hidden", Boolean(more) && index >= ROOMS_VISIBLE));

    if (more) {
      const rest = available.length - ROOMS_VISIBLE;
      more.hidden = rest <= 0;
      more.textContent = `Показать ещё ${rest} ${plural(rest, "номер", "номера", "номеров")}`;
    }
  };

  let empty = null;

  const apply = async () => {
    const ticket = ++request;
    const nights = state.nights;

    syncControls();
    empty = null;
    showMessage("");
    list.classList.add("is-loading");
    if (note) {
      note.textContent = state.flight ? "Считаем цены с перелётом…" : "Считаем цены…";
    }

    list.querySelectorAll(".hp-room").forEach((room) => {
      room.dataset.booking = "";
      renderKnown(byRoom.get(String(room.dataset.room)), room.querySelector(".js-room-offers"), true);
      room.classList.remove("is-soldout");
    });
    arrangeRooms();
    syncBuybar(list, state, "Считаем цены…");

    const payload = await post({
      action: "bsi_hotels_api_quote",
      hotel,
      check_in: state.date,
      nights: String(nights),
      ...partyParams(state),
    });

    // Пока считали, пользователь выбрал другое — этот ответ уже не нужен.
    if (ticket !== request) return;

    list.classList.remove("is-loading");

    if (!payload?.success) {
      list.querySelectorAll(".hp-room").forEach((room) => {
        renderKnown(byRoom.get(String(room.dataset.room)), room.querySelector(".js-room-offers"), false);
      });
      syncBuybar(list, state, "Цена по запросу");
      if (note) note.textContent = "";
      showMessage(payload?.data?.message || "Не удалось получить цены", state.flight ? "Цены без перелёта доступны" : "", [
        { label: "Повторить", run: apply },
      ]);
      return;
    }

    // Отель с перелётом не продаётся вовсе: гасим вариант и считаем без него.
    if (state.flight && payload.data.flightsAvailable === false) {
      flightButtons.forEach((button) => {
        button.disabled = Boolean(button.dataset.flight);
      });
      change({ flight: false });
      setHint(NO_FLIGHTS);
      return;
    }

    const total = renderQuotes(payload.data.quotes || [], payload.data.nights || nights, payload.data.booking || "");
    syncBuybar(list, state);

    if (note) {
      note.textContent = total
        ? `Нашли ${total} ${plural(total, "вариант", "варианта", "вариантов")}${state.flight ? " с перелётом из Москвы" : ""}`
        : (payload.data.quotes || []).length
          ? "С выбранным питанием вариантов нет, показываем остальные"
          : "";
    }
    if (!(payload.data.quotes || []).length) {
      empty = payload.data;
      showEmpty(empty);
    }
  };

  /** Любая смена выбора: адрес, календарь, расчёт. */
  const change = (patch) => {
    const before = [state.nights, state.adults, state.children, state.flight].join();
    Object.assign(state, patch);
    const raised = fitNights();
    setHint(raised || (canFly() ? "" : NO_FLIGHTS));
    writeUrl(state);
    calendar?.syncRange();
    apply();
    // Другие ночи, гости или перелёт — другие свободные дни в календаре.
    if (before !== [state.nights, state.adults, state.children, state.flight].join()) {
      form.dispatchEvent(new CustomEvent("bsi-hotel-search"));
    }
  };

  /** Заезд выбран вне календаря (запасной select без JS-календаря). */
  const setDate = (iso) => {
    if (iso && iso !== state.date) change({ date: iso });
  };

  dateSelect?.addEventListener("change", () => setDate(dateSelect.value));

  form.addEventListener("click", (event) => {
    const step = event.target.closest(".js-hotel-nights-step");
    if (step) {
      const min = state.flight && flightMin ? flightMin : NIGHTS_MIN;
      const next = Math.min(NIGHTS_MAX, Math.max(min, state.nights + Number(step.dataset.step)));
      if (next !== state.nights) change({ nights: next });
      return;
    }

    const guest = event.target.closest(".js-hotel-guest-step");
    if (guest) {
      const name = guest.dataset.guest;
      change({ [name]: state[name] + Number(guest.dataset.step) });
      return;
    }

    const flight = event.target.closest(".js-hotel-flight");
    if (flight) {
      const on = Boolean(flight.dataset.flight);
      if (on !== state.flight) change({ flight: on });
      return;
    }

    const meal = event.target.closest(".js-hotel-meal");
    if (meal) {
      closeSelects();
      if (meal.dataset.meal !== state.meal) change({ meal: meal.dataset.meal });
      return;
    }

    // Гости и питание — выпадающие поля.
    const toggle = event.target.closest(".js-hotel-select-toggle");
    if (toggle) {
      const select = toggle.closest(".js-hotel-select");
      closeSelects(select);
      select.classList.toggle("is-open");
    }
  });

  const closeSelects = (except) =>
    form.querySelectorAll(".js-hotel-select.is-open").forEach((select) => {
      if (select !== except) select.classList.remove("is-open");
    });
  document.addEventListener("click", (event) => closeSelects(event.target.closest(".js-hotel-select")));
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeSelects();
  });

  fitNights();
  const calendar = initCalendar(form, state, change);
  // Календарь догрузил месяц — появились ближайшие даты для пустого ответа.
  form.addEventListener("bsi-hotel-month", () => {
    if (empty) showEmpty(empty);
  });

  initBuybar({ form, list, state, calendar });

  initReset(form, { state, change });

  apply();
};

/** Номера сверх первых четырёх — по «Показать ещё N номеров». */
const initRoomsMore = (list) => {
  const button = document.querySelector(".js-hotel-rooms-more");
  if (!button) return;

  button.addEventListener("click", () => {
    list.querySelectorAll(".hp-room.is-hidden").forEach((room) => room.classList.remove("is-hidden"));
    button.remove();
  });
};

/** Карточка номера: выбор тарифа и панель «О номере». */
const initRoomCards = (list) => {
  const drawer = document.querySelector(".js-room-drawer");
  const body = drawer?.querySelector(".js-drawer-body");

  let closing = 0;
  let current = null;

  /* Низ панели повторяет выбранный тариф карточки. Без мест бронировать нечего —
     низ прячем. */
  const syncFoot = () => {
    const foot = drawer?.querySelector(".js-drawer-foot");
    if (!foot || !current) return;
    const sum = current.querySelector(".js-room-total");
    const cta = current.querySelector(".hp-room__cta");
    foot.hidden = !cta || current.classList.contains("is-soldout");
    drawer.querySelector(".js-drawer-sum").textContent = sum ? sum.textContent : "";
    drawer.querySelector(".js-drawer-when").textContent = current.querySelector(".js-room-when")?.textContent || "";
  };

  /** «324 $» → {value: 324, unit: "$"}. */
  const parsePrice = (text) => ({
    value: parseFloat(text.replace(/[^\d.,]/g, "").replace(",", ".")) || 0,
    unit: text.replace(/[\d\s.,\u00a0\u202f]/g, "").trim(),
  });

  /* Питание в панели: радиокнопки по тарифам карточки, у каждого доплата
     к самому дешёвому. Выбор кликает строку карточки — сумма в карточке
     и внизу панели меняются вместе. */
  const renderMeals = () => {
    const holder = body.querySelector(".js-drawer-meals");
    const rows = Array.from(current?.querySelectorAll(".js-room-offer") || []);
    if (!holder || rows.length < 2 || current.classList.contains("is-soldout")) return;

    const items = rows.map((row) => ({
      row,
      meal: row.querySelector(".hp-offer__meal")?.textContent.trim() || "",
      placement: row.querySelector(".hp-offer__placement")?.textContent.trim() || "",
      price: parsePrice(row.querySelector(".hp-offer__price")?.textContent || ""),
      active: row.classList.contains("is-active"),
    }));
    const base = Math.min(...items.map((item) => item.price.value));

    holder.innerHTML = `<div class="hp-drawer__meals">${items
      .map((item, index) => {
        const diff = Math.round(item.price.value - base);
        const extra = diff > 0 ? `<span class="hp-drawer__meal-extra">+ ${diff.toLocaleString("ru-RU")} ${escapeHtml(item.price.unit)}</span>` : "";
        return `<button type="button" class="hp-drawer__meal js-drawer-meal${item.active ? " is-active" : ""}" data-index="${index}">
          <span class="hp-offer__radio"></span>
          <span class="hp-drawer__meal-name">${escapeHtml(item.meal)}${extra}</span>
        </button>`;
      })
      .join("")}</div>`;

    holder.querySelectorAll(".js-drawer-meal").forEach((button) =>
      button.addEventListener("click", () => {
        items[Number(button.dataset.index)].row.click();
        renderMeals();
        syncFoot();
      })
    );
  };

  drawer?.querySelector(".js-drawer-cta")?.addEventListener("click", () => {
    const cta = current?.querySelector(".hp-room__cta");
    close();
    // Ссылка Само или заявка — ровно то же, что кнопка в карточке.
    cta?.click();
  });

  // Закрытие с анимацией: сначала уезжает панель, потом прячем слой.
  const close = () => {
    if (!drawer || drawer.hidden) return;
    drawer.classList.remove("is-open");
    document.documentElement.classList.remove("is-drawer-open");
    closing = window.setTimeout(() => {
      drawer.hidden = true;
      body.innerHTML = "";
    }, 300);
  };

  /** Описание номера: 5 строк и «Читать полностью» с плавной высотой. */
  const initText = () => {
    const text = body.querySelector(".js-drawer-text");
    const more = body.querySelector(".js-drawer-more");
    if (!text || !more) return;

    const clamped = text.clientHeight;
    if (text.scrollHeight <= clamped + 2) return;

    more.hidden = false;
    more.addEventListener("click", () => {
      const open = !text.classList.contains("is-open");
      text.classList.toggle("is-open", open);
      text.style.maxHeight = `${open ? text.scrollHeight : clamped}px`;
      more.textContent = open ? "Свернуть" : "Читать полностью";
    });
  };

  const open = (room) => {
    const content = room.querySelector(".js-room-about-content");
    if (!drawer || !content) return;
    window.clearTimeout(closing);
    current = room;
    syncFoot();
    body.innerHTML = "";
    body.appendChild(content.content.cloneNode(true));
    body.scrollTop = 0;
    drawer.hidden = false;
    document.documentElement.classList.add("is-drawer-open");
    // Два кадра: браузер должен отрисовать стартовое положение, иначе перехода не будет.
    requestAnimationFrame(() => requestAnimationFrame(() => drawer.classList.add("is-open")));
    initText();
    renderMeals();

    // Фото в панели: свайп, стрелки и счётчик.
    const track = body.querySelector(".js-drawer-track");
    const count = body.querySelector(".js-drawer-count");
    if (!track) return;
    const total = track.children.length;
    const go = (step) => track.scrollBy({ left: step * track.clientWidth, behavior: "smooth" });
    body.querySelector(".js-drawer-prev")?.addEventListener("click", () => go(-1));
    body.querySelector(".js-drawer-next")?.addEventListener("click", () => go(1));
    track.addEventListener(
      "scroll",
      () => {
        if (count) count.textContent = `${Math.round(track.scrollLeft / track.clientWidth) + 1} / ${total}`;
      },
      { passive: true }
    );
  };

  drawer?.addEventListener("click", (event) => {
    if (event.target.closest(".js-drawer-close")) close();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && drawer && !drawer.hidden) close();
  });

  list.addEventListener("click", (event) => {
    const offer = event.target.closest(".js-room-offer");
    if (offer) {
      if (list.classList.contains("is-loading")) return;
      offer.parentElement.querySelectorAll(".js-room-offer").forEach((row) => row.classList.toggle("is-active", row === offer));
      syncRoomTotal(offer.closest(".hp-room"));
      return;
    }

    const about = event.target.closest(".js-room-about");
    if (about) open(about.closest(".hp-room"));
  });
};

/**
 * Календарь заезда.
 *
 * Цен под датами нет, календарь показывает только, когда можно заехать.
 * Показанный месяц целиком спрашивается у хаба под выбранную длительность (`bsi_hotels_api_search` → `/v1/hotels/{id}/search`),
 * тот идёт к оператору вживую и помнит ответ час. Дни, которых в ответе нет,
 * гасим: у оператора на них предложений нет, и клик по такому дню вернул бы
 * пустой расчёт.
 *
 * Пока месяц не спрошен, все его дни остаются выбираемыми.
 */
const initCalendar = (form, state, change) => {
  const field = form.querySelector(".js-hotel-range-field");
  const input = form.querySelector(".js-hotel-range");
  const dateField = form.querySelector(".js-hotel-date-field");

  if (!field || !input) {
    return null;
  }

  field.hidden = false;
  if (dateField) dateField.hidden = true;

  /** Сегодняшняя полночь: раньше неё заезда не бывает. */
  const today = () => {
    const now = new Date();
    now.setHours(0, 0, 0, 0);
    return now;
  };

  /* Ответы хаба по месяцам: ключ «2026-10 × 7 ночей». Возврат к уже
     спрошенному месяцу ничего не стоит, а хаб и так помнит его час. */
  const months = new Map();
  const monthKey = (year, month, nights) =>
    `${year}-${String(month + 1).padStart(2, "0")}-${nights}-${state.adults}-${state.children}-${state.flight ? 1 : 0}`;

  const loaded = (date) => months.get(monthKey(date.getFullYear(), date.getMonth(), state.nights));

  /* Месяц спрошен, а дня в ответе нет — у оператора на него предложений нет.
     Непрошенный месяц не гасим: про него просто ещё не спрашивали. */
  const isOff = (date) => {
    const answer = loaded(date);
    return Boolean(answer) && !answer[isoDate(date)];
  };

  /* «Нет предложений» значит «нельзя заехать», но жить в этот день и выехать
     можно. flatpickr же не проводит диапазон через закрытый день и гасит всё,
     что за ним. Поэтому, пока гость выбирает выезд, закрытых дней нет: клик
     раньше заезда или дальше предельного срока начинает выбор заново.
     `free` снимает запрет, когда диапазон ставим мы сами. */
  let start = null;
  let free = false;
  const isClosed = (date) => !free && !start && isOff(date);
  /** Может ли день быть выездом при выбранном заезде. */
  const isOut = (date) => Boolean(start) && date > start && date <= checkOut(isoDate(start), NIGHTS_MAX);

  const setRange = (instance, dates) => {
    start = null;
    free = true;
    instance.setDate(dates, false);
    free = false;
    instance.redraw();
  };
  /* Заезд выбран, ждём выезд. Без setDate: он перелистывает календарь
     на месяц даты, а гость мог выбрать день соседнего месяца. */
  const setStart = (instance, date) => {
    start = date;
    instance.selectedDates = [date];
    instance.redraw();
    // Перерисовка убрала день с фокусом, а без него Esc не закрывает календарь.
    instance.calendarContainer.focus({ preventScroll: true });
  };
  const stateRange = () => (state.date ? [toDate(state.date), checkOut(state.date, state.nights)] : []);

  /* Диапазон: первый клик — заезд, второй — выезд. Длительность идёт
     из диапазона, степпер ночей двигает выезд. */
  const showValue = () => {
    if (state.date) input.value = rangeText(state.date, state.nights);
  };

  const picker = flatpickr(input, {
    locale: Russian,
    mode: "range",
    dateFormat: "Y-m-d",
    minDate: "today",
    defaultDate: state.date ? [toDate(state.date), checkOut(state.date, state.nights)] : [],
    showMonths: 1,
    closeOnSelect: false, // закрываем сами, когда выбран выезд
    disable: [isClosed],
    onDayCreate: (_selected, _str, _instance, dayElem) => {
      /* Прошедшие дни календарь гасит сам, и «нет предложений» про них
         сказать нельзя: хаб мы спрашиваем только про будущее. Проверяем дату,
         а не класс `flatpickr-disabled`: его получают и дни без предложений. */
      if (dayElem.dateObj < today()) return;

      // Выбираем выезд: закрытых для заезда дней сейчас нет.
      if (isOut(dayElem.dateObj)) {
        dayElem.classList.add("is-out");
        return;
      }

      if (isOff(dayElem.dateObj)) dayElem.classList.add("is-off");
    },
    onReady: (_selected, _str, instance) => {
      instance.calendarContainer.classList.add("hp-cal");
      loadVisible(instance);
    },
    onMonthChange: (_selected, _str, instance) => loadVisible(instance),
    onYearChange: (_selected, _str, instance) => loadVisible(instance),
    onValueUpdate: showValue,
    onClose: (selected, _str, instance) => {
      // Закрыли, выбрав только заезд, — возвращаем прежний диапазон.
      if (selected.length < 2) setRange(instance, stateRange());
      showValue();
    },
    onChange: (selected, _str, instance) => {
      if (selected.length === 1) {
        setStart(instance, selected[0]);
        return;
      }
      if (selected.length < 2) return;

      const clicked = instance.latestSelectedDateObj;
      if (start && !isOut(clicked)) {
        setStart(instance, isOff(clicked) ? start : clicked);
        return;
      }
      start = null;

      const nights = Math.min(NIGHTS_MAX, Math.max(NIGHTS_MIN, Math.round((selected[1] - selected[0]) / 86400000)));
      const date = isoDate(selected[0]);
      // Сначала состояние: закрываясь, календарь подписывает поле по нему.
      Object.assign(state, { date });
      const before = state.nights;
      state.nights = nights;
      instance.close();
      state.nights = before;
      change({ nights });
    },
  });

  /** Выставить диапазон из состояния (степпер, «Выбрать N», сброс). */
  picker.syncRange = () => {
    if (!state.date) return;
    setRange(picker, stateRange());
    showValue();
  };
  showValue();

  /** Спрашивает хаб про показанные месяцы: по одному, диапазон шире 31 дня он не берёт. */
  async function loadVisible(instance) {
    const first = new Date(instance.currentYear, instance.currentMonth, 1);
    const shown = instance.config.showMonths || 1;

    for (let i = 0; i < shown; i++) {
      await loadMonth(instance, first.getFullYear(), first.getMonth() + i);
    }
  }

  async function loadMonth(instance, year, month) {
    const nights = state.nights;
    const key = monthKey(year, month, nights);

    if (months.has(key)) return;

    const from0 = today();
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    // Прошлый месяц гостю недоступен, спрашивать про него нечего.
    if (lastDay < from0) return;

    const from = firstDay < from0 ? from0 : firstDay;
    const payload = await post({
      action: "bsi_hotels_api_search",
      hotel: form.dataset.hotel,
      check_in_from: isoDate(from),
      check_in_to: isoDate(lastDay),
      nights: String(nights),
      ...partyParams(state),
    });

    /* Хаб не ответил — оставляем месяц неспрошенным: ни один день
       не гаснет по нашей ошибке. */
    if (!payload?.success || Number(payload.data.nights) !== nights) return;

    /* Ответ неполный — помним его, но дни не гасим: пустой день может
       оказаться просто не попавшим в выдачу. */
    months.set(key, payload.data.complete === false ? null : payload.data.days || {});
    instance.redraw();
    form.dispatchEvent(new CustomEvent("bsi-hotel-month"));
  }

  /** Три ближайших к выбранной дате дня, когда можно заехать. */
  picker.nearestDates = () => {
    const base = toDate(state.date);
    const answer = loaded(base);
    return Object.keys(answer || {})
      .filter((iso) => iso !== state.date)
      .sort((a, b) => Math.abs(toDate(a) - base) - Math.abs(toDate(b) - base))
      .slice(0, 3)
      .sort();
  };

  /* Другие ночи, гости или перелёт — другие свободные дни: прошлые ответы
     лежат под своим ключом, показанный месяц спрашиваем заново. */
  form.addEventListener("bsi-hotel-search", () => loadVisible(picker));

  return picker;
};

/**
 * Сброс подбора к состоянию, с которым страница открылась.
 * Кнопка видна, только когда выбор отличается.
 */
const initReset = (form, { state, change }) => {
  const button = form.querySelector(".js-hotel-reset");
  if (!button) return;

  const initial = { ...state };

  const sync = () => {
    button.hidden = Object.keys(initial).every((key) => state[key] === initial[key]);
  };

  button.addEventListener("click", () => change({ ...initial }));

  document.addEventListener("click", () => window.setTimeout(sync, 0));
  sync();
};

export const initHotelNav = () => {
  const nav = document.querySelector(".js-hotel-nav");
  if (!nav) return;

  const links = Array.from(nav.querySelectorAll(".hp-nav__link"));
  const sections = links.map((link) => document.querySelector(link.getAttribute("href"))).filter(Boolean);

  if (!sections.length) return;

  /* На мобилке шапка сайта липкая — навигация встаёт сразу под неё,
     иначе шапка её перекрывает. Высоту шапки отдаём в CSS-переменную. */
  const header = document.querySelector(".header");
  const syncTop = () => {
    const sticky = header && getComputedStyle(header).position === "sticky";
    const top = sticky ? header.getBoundingClientRect().height + (parseFloat(getComputedStyle(header).top) || 0) : 0;
    document.documentElement.style.setProperty("--hp-nav-top", `${Math.round(top)}px`);
  };
  syncTop();
  window.addEventListener("resize", syncTop);

  const list = nav.querySelector(".hp-nav__list");

  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        links.forEach((link) => {
          const active = link.getAttribute("href") === `#${entry.target.id}`;
          link.classList.toggle("is-active", active);
          // Лента пунктов прокручивается к активному: на мобилке он может быть за краем.
          if (active && list && list.scrollWidth > list.clientWidth) {
            list.scrollTo({ left: link.offsetLeft - 8, behavior: "smooth" });
          }
        });
      });
    },
    { rootMargin: "-120px 0px -70% 0px" }
  );

  sections.forEach((section) => observer.observe(section));
};

/**
 * Группы удобств и расстояний: видно первые пять пунктов, остальные кнопка
 * группы раскрывает и сворачивает. Высота списка меняется плавно.
 */
export const initHotelGroups = () => {
  const DURATION = 250;

  document.querySelectorAll(".js-hotel-group").forEach((group) => {
    const list = group.querySelector(".js-hotel-group-list");
    const button = group.querySelector(".js-hotel-group-toggle");
    if (!list || !button) return;

    const extra = [...list.querySelectorAll(".is-hidden")];
    let open = false;

    // Высота списка, если пункты сверх пяти показаны (true) или скрыты (false).
    const heightWith = (shown) => {
      extra.forEach((item) => item.classList.toggle("is-hidden", !shown));
      const height = list.offsetHeight;
      extra.forEach((item) => item.classList.toggle("is-hidden", !open));
      return height;
    };

    button.addEventListener("click", () => {
      const from = list.offsetHeight;
      const to = heightWith(!open);

      open = !open;
      // Раскрываем сразу, чтобы пункты выезжали; при сворачивании прячем в конце.
      if (open) extra.forEach((item) => item.classList.remove("is-hidden"));

      list.style.overflow = "hidden";
      list.style.height = `${from}px`;
      list.getBoundingClientRect();
      list.style.transition = `height ${DURATION}ms ease`;
      list.style.height = `${to}px`;

      button.textContent = open ? button.dataset.less : button.dataset.more;

      window.setTimeout(() => {
        if (!open) extra.forEach((item) => item.classList.add("is-hidden"));
        list.style.cssText = "";
      }, DURATION);
    });
  });
};

/** «Читать полностью» у длинных текстовых секций («Об отеле»). */
export const initHotelSections = () => {
  document.querySelectorAll(".js-hotel-section-more").forEach((button) => {
    const body = button.parentElement.querySelector(".js-hotel-section-body");
    if (!body) return;

    button.addEventListener("click", () => {
      const open = body.classList.toggle("is-clamped") === false;
      button.textContent = open ? "Свернуть" : "Читать полностью";
    });
  });
};

/** Мобильная лента фото отеля: счётчик «N / всего» по свайпу. */
export const initHotelGallerySwipe = () => {
  document.querySelectorAll(".js-hotel-gallery-swipe").forEach((swipe) => {
    const track = swipe.querySelector(".js-hotel-gallery-track");
    const count = swipe.querySelector(".js-hotel-gallery-count");
    if (!track || !count) return;

    const total = track.children.length;
    let frame = 0;
    track.addEventListener(
      "scroll",
      () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
          const index = Math.round(track.scrollLeft / track.clientWidth) + 1;
          count.textContent = `${Math.min(Math.max(index, 1), total)} / ${total}`;
        });
      },
      { passive: true }
    );
  });
};
