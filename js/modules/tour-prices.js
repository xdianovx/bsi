/**
 * Страница тура: выбор даты, туристов и проживания (single-tour.php, [data-tour-booking]).
 *
 * Даты заезда и цены — из Самотура (excursion_all, excursion_nights, excursion_prices).
 * Цена запрашивается на одну выбранную дату: у каждого заезда она своя.
 * Виджет справа и мобильная панель показывают выбранное и ведут на онлайн-бронирование.
 */

const BOOKING_URL = "https://online.bsigroup.ru/search_excursion";
const VISIBLE_DATES = { desktop: 8, mobile: 6 };
const LIMITS = { adults: [1, 3], children: [0, 3] };

const escapeHtml = (value) => {
  const el = document.createElement("div");
  el.textContent = String(value ?? "");
  return el.innerHTML;
};

const plural = (n, one, few, many) => {
  const last2 = n % 100;
  const last = n % 10;
  if (last2 > 10 && last2 < 20) return many;
  if (last === 1) return one;
  if (last > 1 && last < 5) return few;
  return many;
};

/** «20270121» → «21.01.2027» */
const formatDate = (ymd) => `${ymd.slice(6, 8)}.${ymd.slice(4, 6)}.${ymd.slice(0, 4)}`;

const toYmd = (date) =>
  `${date.getFullYear()}${String(date.getMonth() + 1).padStart(2, "0")}${String(date.getDate()).padStart(2, "0")}`;

const fromYmd = (ymd) => new Date(+ymd.slice(0, 4), +ymd.slice(4, 6) - 1, +ymd.slice(6, 8));

const formatRub = (value) => `${Math.round(value).toLocaleString("ru-RU")} ₽`;

/** Маска «0010…» от даты начала → список дат заезда, прошедшие отброшены */
const parseValidDates = (mask, start) => {
  if (!mask || !start) return [];
  const first = fromYmd(start);
  const today = toYmd(new Date());
  return [...mask]
    .map((flag, i) =>
      flag === "1" ? toYmd(new Date(first.getFullYear(), first.getMonth(), first.getDate() + i)) : ""
    )
    .filter((ymd) => ymd && ymd >= today);
};

const priceOf = (item) => {
  const raw = item.convertedPriceNumber || item.convertedPrice || item.price || 0;
  const value = typeof raw === "number" ? raw : parseFloat(String(raw).match(/[\d.]+/)?.[0] || 0);
  return value > 0 ? value : 0;
};

const toList = (value) => (Array.isArray(value) ? value : value ? [value] : []);

const samoAjax = async (method, params) => {
  const res = await fetch(window.ajax?.url || "/wp-admin/admin-ajax.php", {
    method: "POST",
    credentials: "same-origin",
    headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
    body: new URLSearchParams({ action: "bsi_samo", method, ...params }),
  });
  const json = await res.json();
  if (!json.success) throw new Error(json.data?.message || "AJAX error");
  return json.data;
};

const sendEvent = (event, data) => {
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({ event, ...data });
};

export const tourPrices = () => {
  const root = document.querySelector("[data-tour-booking]");
  if (!root) return;

  const { tourId, townFromInc, stateInc, tours, checkInBeg, nightsFrom, nightsTill } = root.dataset;
  const tourParams = { TOWNFROMINC: townFromInc, STATEINC: stateInc, TOURS: tours };

  const datesEl = root.querySelector("[data-dates]");
  const moreEl = root.querySelector("[data-dates-more]");
  const nightsField = root.querySelector("[data-nights-field]");
  const nightsEl = root.querySelector("[data-nights]");
  const optionsEl = root.querySelector("[data-options]");
  const widget = document.querySelector("[data-tour-widget]");
  const bookBtn = widget?.querySelector("[data-book]");

  const state = {
    dates: [],
    date: "",
    showAllDates: false,
    nights: [parseInt(nightsFrom, 10) || 0, parseInt(nightsTill, 10) || 0],
    adults: 2,
    children: 0,
    options: [],
    option: 0,
  };

  // Ответы Само за время визита: возврат к уже просмотренной дате — без запроса
  const cache = new Map();
  let requestId = 0;
  let priceSaved = false;

  const eventData = () => ({
    tour_id: parseInt(tourId, 10),
    nights_from: state.nights[0],
    nights_till: state.nights[1],
    checkin_beg: state.date,
    checkin_end: state.date,
    adult: state.adults,
    child: state.children,
  });

  const peopleText = () => {
    const parts = [`${state.adults} ${plural(state.adults, "взрослый", "взрослых", "взрослых")}`];
    if (state.children) parts.push(`${state.children} ${plural(state.children, "ребёнок", "ребёнка", "детей")}`);
    return parts.join(", ");
  };

  const totalNote = () => {
    const total = state.adults + state.children;
    if (total === 1) return "за одного";
    return total === 2 && !state.children ? "за двоих" : `за ${total} ${plural(total, "туриста", "туристов", "туристов")}`;
  };

  // ── Даты ───────────────────────────────────────────────

  const renderDates = () => {
    const limit = window.innerWidth <= 768 ? VISIBLE_DATES.mobile : VISIBLE_DATES.desktop;
    const selected = state.dates.indexOf(state.date);
    // Выбранная дата не должна прятаться под «Ещё N дат»
    const visible = state.showAllDates || selected >= limit ? state.dates.length : limit;

    datesEl.innerHTML = state.dates
      .slice(0, visible)
      .map(
        (ymd) => `<button type="button" class="ui-choice${ymd === state.date ? " is-active" : ""}" data-date="${ymd}">
          <span class="ui-choice__label">${formatDate(ymd)}</span>
        </button>`
      )
      .join("");

    const hidden = Math.max(0, state.dates.length - visible);
    moreEl.hidden = !hidden;
    moreEl.textContent = hidden ? `Ещё ${hidden} ${plural(hidden, "дата", "даты", "дат")}` : "";
  };

  // ── Проживание ─────────────────────────────────────────

  /** По категории отеля — одно, самое дешёвое предложение */
  const groupOptions = (prices) => {
    const groups = new Map();
    prices.forEach((item) => {
      const price = priceOf(item);
      if (!price) return;
      const key = item.star || item.starAlt || item.starGroup || "";
      if (!groups.has(key) || price < groups.get(key).price) groups.set(key, { key, price, item });
    });
    return [...groups.values()].sort((a, b) => a.price - b.price);
  };

  const optionTitle = ({ key, item }) => {
    const stars = parseInt(key.replace(/\D/g, ""), 10) || 0;
    if (stars) return `Отель ${stars} ${plural(stars, "звезда", "звезды", "звёзд")}`;
    const hotel = item.hotel || "";
    return !hotel || /^по программе/i.test(hotel) ? "Отели по программе" : hotel;
  };

  const optionSub = ({ item }) => {
    // «PP - по программе» → «питание по программе»; код без расшифровки не показываем
    const meal = String(item.mealGroup || "").split(" - ")[1] || "";
    const room = item.room || item.roomAlt || "";
    const nights = parseInt(item.nights || item.hnights, 10) || 0;
    return [
      room ? `номер ${room}` : "",
      meal ? `питание: ${meal.toLowerCase()}` : "",
      nights ? `${nights} ${plural(nights, "ночь", "ночи", "ночей")}` : "",
    ]
      .filter(Boolean)
      .join(", ")
      .replace(/^./, (c) => c.toUpperCase());
  };

  const renderOptions = () => {
    optionsEl.innerHTML = state.options
      .map(
        (option, i) => `<label class="ui-option${i === state.option ? " is-active" : ""}">
          <input type="radio" class="ui-checkbox__input" name="tour-option" value="${i}"${i === state.option ? " checked" : ""}>
          <span class="ui-checkbox__mark ui-checkbox__mark--mono"></span>
          <span class="ui-option__body">
            <span class="ui-option__label">${escapeHtml(optionTitle(option))}</span>
            <span class="ui-option__sub">${escapeHtml(optionSub(option))}</span>
          </span>
          <span class="tour-booking__sum">
            <span class="ui-option__price">${formatRub(option.price)}</span>
            <span class="ui-option__sub">${totalNote()}</span>
          </span>
        </label>`
      )
      .join("");
  };

  const showMessage = (text, retry = false) => {
    optionsEl.innerHTML = `<div class="tour-booking__message">
      <span>${escapeHtml(text)}</span>
      ${retry ? '<button type="button" class="btn btn-gray sm" data-retry>Повторить</button>' : ""}
    </div>`;
  };

  // ── Виджет и мобильная панель ──────────────────────────

  const setPrice = (text, note) => {
    document.querySelectorAll("[data-price-value]").forEach((el) => (el.textContent = text));
    document.querySelectorAll("[data-price-note]").forEach((el) => {
      // В узкой мобильной панели — только «за человека»
      el.textContent = el.closest("[data-tour-bar]") ? note.replace(/ при размещении.*/, "") : note;
      el.hidden = !note;
    });
  };

  const bookingUrl = () => {
    const params = new URLSearchParams({
      TOWNFROMINC: townFromInc,
      STATEINC: stateInc,
      TOURINC: tours,
      CHECKIN_BEG: state.date,
      CHECKIN_END: state.date,
      NIGHTS_FROM: state.nights[0],
      NIGHTS_TILL: state.nights[1],
      ADULT: state.adults,
      CHILD: state.children,
      CURRENCY: 1,
    });
    const option = state.options[state.option];
    const hotel = option?.item.hotelInc || option?.item.hotelId || option?.item.hotelKey;
    if (hotel) params.append("HOTELS", hotel);
    ["MEALS_ANY", "ROOMS_ANY", "FREIGHT", "PRICEPAGE", "DOLOAD"].forEach((key) => params.append(key, "1"));
    return `${BOOKING_URL}?${params}`;
  };

  const updateWidget = () => {
    const dateRow = widget?.querySelector("[data-widget-date-row]");
    if (dateRow && state.date) {
      dateRow.hidden = false;
      dateRow.querySelector("[data-widget-date]").textContent = formatDate(state.date);
    }
    const people = widget?.querySelector("[data-widget-people]");
    if (people) people.textContent = peopleText();

    const option = state.options[state.option];
    if (option) {
      // Цена за человека честная, только когда все платят поровну — взрослые без детей
      if (state.children) setPrice(formatRub(option.price), totalNote());
      else {
        const note = state.adults === 1 ? "за одного" : `за человека при размещении ${state.adults === 2 ? "вдвоём" : "втроём"}`;
        setPrice(formatRub(option.price / state.adults), note);
      }
    }
    if (bookBtn && state.date) bookBtn.href = bookingUrl();
  };

  /** Цена на двоих кладётся в серверный кеш — её показывают карточки каталога */
  const saveMinPrice = () => {
    if (priceSaved || state.adults !== 2 || state.children || !state.options.length) return;
    priceSaved = true;
    fetch(window.ajax?.url || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: new URLSearchParams({
        action: "save_tour_min_price",
        tour_id: tourId,
        min_price: Math.round(state.options[0].price / 2),
      }),
    }).catch(() => {});
  };

  // ── Загрузка ───────────────────────────────────────────

  const fetchPrices = async () => {
    const params = {
      ...tourParams,
      CHECKIN_BEG: state.date,
      CHECKIN_END: state.date,
      NIGHTS_FROM: state.nights[0],
      NIGHTS_TILL: state.nights[1],
      ADULT: state.adults,
      CHILD: state.children,
      CURRENCY: 1,
    };
    const key = JSON.stringify(params);
    if (!cache.has(key)) {
      const data = await samoAjax("excursion_prices", { ...params, _force_refresh: true });
      cache.set(key, toList(data?.SearchExcursion_PRICES?.prices));
    }
    return cache.get(key);
  };

  const loadPrices = async () => {
    if (!state.date) return;
    const current = ++requestId;
    optionsEl.classList.add("is-loading");
    sendEvent("tour_prices_search", eventData());

    try {
      const prices = await fetchPrices();
      if (current !== requestId) return;

      state.options = groupOptions(prices);
      state.option = 0;

      if (state.options.length) {
        renderOptions();
        saveMinPrice();
        sendEvent("tour_prices_viewed", {
          ...eventData(),
          stars_count: state.options.length,
          prices_count: prices.length,
          min_price: state.options[0].price,
        });
      } else {
        showMessage("На эту дату мест нет. Выберите другую или оставьте заявку.");
        setPrice("Цена по запросу", "");
      }
    } catch {
      if (current !== requestId) return;
      state.options = [];
      showMessage("Цены не загрузились.", true);
      setPrice("Цена по запросу", "");
    } finally {
      if (current === requestId) {
        optionsEl.classList.remove("is-loading");
        updateWidget();
      }
    }
  };

  const renderNights = (available) => {
    // Выбирать не из чего — поля нет
    nightsField.hidden = available.length < 2;
    nightsEl.innerHTML = available
      .map(
        (n) =>
          `<button type="button" class="ui-choice${n === state.nights[0] ? " is-active" : ""}" data-night="${n}"><span class="ui-choice__label">${n}</span></button>`
      )
      .join("");
  };

  const loadNights = async () => {
    let available = [];
    try {
      const data = await samoAjax("excursion_nights", tourParams);
      const nights = data?.SearchExcursion_NIGHTS?.nights;
      available = toList(nights?.night ?? nights)
        .map((n) => parseInt(n, 10))
        .filter((n) => n > 0)
        .sort((a, b) => a - b);
    } catch {
      // Без списка ночей работаем с тем, что указано в ссылке тура
    }
    if (!state.nights[0]) {
      state.nights = available.length ? [available[0], available[available.length - 1]] : [7, 7];
    }
    renderNights(available);
  };

  const loadDates = async () => {
    const serverDates = [...datesEl.querySelectorAll("[data-date]")].map((el) => el.dataset.date);
    try {
      const data = await samoAjax("excursion_all", tourParams);
      const checkin = data?.SearchExcursion_ALL?.CHECKIN_BEG;
      state.dates = parseValidDates(checkin?.validDates, checkin?.startDate);
    } catch {
      // Само недоступен — остаются даты из админки
    }
    if (!state.dates.length) state.dates = serverDates;
    state.date = state.dates.includes(checkInBeg) ? checkInBeg : state.dates[0] || "";
    renderDates();
  };

  const init = async () => {
    await Promise.all([loadNights(), loadDates()]);
    updateWidget();
    if (state.date) {
      loadPrices();
      return;
    }
    // Нет ни одной даты: выбирать нечего, остаётся заявка
    root.hidden = true;
    setPrice("Цена по запросу", "");
    const barBtn = document.querySelector('[data-tour-bar] a[href="#dates"]');
    if (barBtn && bookBtn) {
      barBtn.href = bookBtn.href;
      barBtn.textContent = "Забронировать";
    }
  };

  // ── События ────────────────────────────────────────────

  root.addEventListener("click", (e) => {
    const date = e.target.closest("[data-date]");
    if (date && date.dataset.date !== state.date) {
      state.date = date.dataset.date;
      renderDates();
      updateWidget();
      loadPrices();
      return;
    }

    if (e.target.closest("[data-dates-more]")) {
      state.showAllDates = true;
      renderDates();
      return;
    }

    const night = e.target.closest("[data-night]");
    if (night) {
      const value = parseInt(night.dataset.night, 10);
      state.nights = [value, value];
      nightsEl.querySelectorAll("[data-night]").forEach((el) => el.classList.toggle("is-active", el === night));
      loadPrices();
      return;
    }

    if (e.target.closest("[data-retry]")) {
      loadPrices();
      return;
    }

    const step = e.target.closest("[data-step]");
    if (step) {
      const box = step.closest("[data-people]");
      const kind = box.dataset.people;
      const [min, max] = LIMITS[kind];
      const next = Math.min(max, Math.max(min, state[kind] + parseInt(step.dataset.step, 10)));
      if (next === state[kind]) return;
      state[kind] = next;
      box.querySelector("[data-count]").textContent = next;
      updateSteppers();
      updateWidget();
      loadPrices();
    }
  });

  const updateSteppers = () => {
    root.querySelectorAll("[data-people]").forEach((box) => {
      const [min, max] = LIMITS[box.dataset.people];
      const value = state[box.dataset.people];
      box.querySelector('[data-step="-1"]').disabled = value <= min;
      box.querySelector('[data-step="1"]').disabled = value >= max;
    });
  };

  optionsEl.addEventListener("change", (e) => {
    if (e.target.name !== "tour-option") return;
    state.option = parseInt(e.target.value, 10) || 0;
    renderOptions();
    updateWidget();
    sendEvent("tour_star_filter_changed", { ...eventData(), star_filter: state.options[state.option].key || "all" });
  });

  bookBtn?.addEventListener("click", () => {
    sendEvent("tour_booking_clicked", {
      ...eventData(),
      booking_url: bookBtn.href,
      star_filter: state.options[state.option]?.key || "all",
    });
  });

  updateSteppers();
  init();
};
