/**
 * Подбор тарифов на странице отеля.
 *
 * Цену заезда считает хаб: витрина отправляет дату и число ночей в
 * `bsi_hotels_api_quote`, а тот идёт в `/v1/hotels/{id}/quote`. Оттуда же
 * приходит ссылка брони с датами — у отеля она без них.
 *
 * До ответа хаба и без JS страница показывает то, что уже известно: варианты
 * питания с ценой за ночь из календаря номера.
 */

import flatpickr from "flatpickr";
import { Russian } from "flatpickr/dist/l10n/ru.js";

/** Дата в «2026-09-08» — в этом виде её знают хаб и календарь номера. */
const isoDate = (date) => {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${date.getFullYear()}-${month}-${day}`;
};

/** Дата из «2026-09-08» без сдвига часового пояса. */
const toDate = (iso) => new Date(`${iso}T00:00:00`);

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

/**
 * Строка тарифа: отметка выбора, питание и размещение, сумма.
 * Первый тариф номера выбран; клик выбирает другой (бронь у номера общая,
 * выбор подсказывает, какую цену гость смотрит).
 */
const offerRow = ({ meal, placement, price, sub }, active) => `
  <button type="button" class="hp-offer js-room-offer${active ? " is-active" : ""}">
    <span class="hp-offer__radio"></span>
    <span class="hp-offer__terms">
      <span class="hp-offer__meal">${escapeHtml(meal)}</span>
      ${placement || sub ? `<span class="hp-offer__placement">${escapeHtml([placement, sub].filter(Boolean).join(" · "))}</span>` : ""}
    </span>
    ${price ? `<span class="hp-offer__price">${escapeHtml(price)}</span>` : ""}
  </button>
`;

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
  const NIGHTS_MIN = 1;
  const NIGHTS_MAX = 21;

  const state = {
    date: form.dataset.defaultDate || dateSelect?.value || "",
    nights: Number(form.dataset.defaultNights) || 3,
    meal: "",
  };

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
    if (dateSelect && state.date) dateSelect.value = state.date;

    list.querySelectorAll(".js-room-when").forEach((el) => {
      el.textContent = `${nightsLabel(state.nights)} · с ${dayLabel(state.date)}`;
    });
    list.querySelectorAll(".js-room-day").forEach((day) => {
      day.classList.toggle("is-active", day.dataset.date === state.date);
    });
  };

  /**
   * Нет мест на выбранный заезд: ближайшие две даты из календаря номера
   * и кнопка перейти на первую.
   */
  const renderSoldout = (room, container) => {
    const days = (byRoom.get(String(room.dataset.room))?.days || []).filter((day) => day.date > state.date).slice(0, 2);

    if (!days.length) {
      container.innerHTML = `<div class="hp-room__soldout"><b>Нет мест на ${escapeHtml(dayLabel(state.date))}</b><span>Выберите другую дату или длительность</span></div>`;
      return;
    }

    const when = days.length === 2
      ? `${toDate(days[0].date).getDate()} и ${dayLabel(days[1].date)}`
      : dayLabel(days[0].date);

    container.innerHTML = `
      <div class="hp-room__soldout">
        <b>Нет мест на ${escapeHtml(dayLabel(state.date))}</b>
        <span>Свободно ${escapeHtml(when)}, от ${escapeHtml(days[0].price)} за ночь</span>
      </div>
      <button type="button" class="btn btn-gray hp-room__pick js-room-pick" data-date="${escapeHtml(days[0].date)}">Выбрать ${escapeHtml(dayLabel(days[0].date))}</button>
    `;
  };

  /** Что известно без запроса: цена ночи по каждому питанию. */
  const renderKnown = (room, container) => {
    const meals = (room?.meals || []).filter((meal) => state.meal === "" || meal.code === state.meal);

    if (!meals.length) {
      container.innerHTML = '<p class="hp-room__empty">На выбранное питание тарифов нет</p>';
      return 0;
    }

    container.innerHTML = meals
      .map((meal, index) => offerRow({ meal: meal.label, placement: meal.placement_label, price: meal.price }, index === 0))
      .join("");

    return meals.length;
  };

  /** Ответ хаба: точные суммы за выбранный заезд. */
  const renderQuotes = (quotes, nights, booking) => {
    const byRoomId = new Map();

    quotes
      .filter((quote) => state.meal === "" || quote.meal === state.meal)
      .forEach((quote) => {
        if (!byRoomId.has(quote.room)) byRoomId.set(quote.room, []);
        byRoomId.get(quote.room).push(quote);
      });

    let total = 0;

    list.querySelectorAll(".hp-room").forEach((room) => {
      const rows = byRoomId.get(String(room.dataset.room)) || [];
      const container = room.querySelector(".js-room-offers");

      if (rows.length) {
        container.innerHTML = rows
          .map((row, index) => offerRow({
            meal: row.mealLabel,
            placement: row.placementLabel,
            price: row.price,
            sub: row.confirmation === "instant" ? "мгновенное подтверждение" : "",
          }, index === 0))
          .join("");
        total += rows.length;
      } else {
        renderSoldout(room, container);
      }

      room.classList.toggle("is-soldout", rows.length === 0);

      // Ссылка брони от хаба уже содержит даты выбранного заезда.
      if (booking) {
        const cta = room.querySelector(".hp-room__cta");
        if (cta && cta.tagName === "A") {
          cta.href = booking;
        }
      }
    });

    arrangeRooms();
    return total;
  };

  /* Номера без мест — в конец списка. Пока «Показать ещё» не нажата, видны
     первые четыре: так наверху оказываются номера, которые можно забронировать. */
  const arrangeRooms = () => {
    const rooms = Array.from(list.querySelectorAll(".hp-room"));
    const collapsed = Boolean(document.querySelector(".js-hotel-rooms-more"));
    const sorted = [...rooms.filter((room) => !room.classList.contains("is-soldout")), ...rooms.filter((room) => room.classList.contains("is-soldout"))];

    sorted.forEach((room, index) => {
      list.appendChild(room);
      if (collapsed) room.classList.toggle("is-hidden", index >= ROOMS_VISIBLE);
    });
  };

  const apply = async () => {
    const ticket = ++request;
    const nights = state.nights;

    syncControls();
    list.classList.add("is-loading");
    if (note) {
      note.textContent = "Считаем цены…";
    }

    /* Пока ждём хаб, показываем известные цены за ночь — не пустой список, —
       а спиннер ставим в блок цен каждого номера: у общего списка он уезжает
       за экран, и на длинной странице загрузку видно только по приглушению. */
    list.querySelectorAll(".hp-room").forEach((room) => {
      const offers = room.querySelector(".js-room-offers");
      renderKnown(byRoom.get(String(room.dataset.room)), offers);
      offers.classList.add("is-loading");
      room.classList.remove("is-soldout");
    });

    let payload = null;
    try {
      const body = new URLSearchParams({
        action: "bsi_hotels_api_quote",
        hotel,
        check_in: state.date,
        nights: String(nights),
      });

      const ajaxUrl = window.ajax?.url || window.ajaxurl || "/wp-admin/admin-ajax.php";

      const response = await fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body,
      });

      payload = await response.json();
    } catch (error) {
      payload = null;
    }

    // Пока считали, пользователь выбрал другое — этот ответ уже не нужен.
    if (ticket !== request) return;

    list.classList.remove("is-loading");
    list.querySelectorAll(".js-room-offers").forEach((offers) => offers.classList.remove("is-loading"));

    if (!payload?.success) {
      if (note) {
        note.textContent = payload?.data?.message || "Не удалось получить цены — покажем их по запросу";
      }
      return;
    }

    const total = renderQuotes(payload.data.quotes || [], payload.data.nights || nights, payload.data.booking || "");

    if (note) {
      note.textContent = total
        ? `Нашли ${total} ${plural(total, "вариант", "варианта", "вариантов")}`
        /* Пустой ответ хаба значит «у оператора нет предложений на эти даты»,
           а не сбой. Повторять тот же запрос бесполезно: ответ час не изменится. */
        : "Нет предложений на выбранные даты — выберите другую дату или длительность";
    }
  };

  /** Заезд выбран вне календаря (лента дат, «Выбрать 19 декабря»). */
  const setDate = (iso) => {
    if (!iso || iso === state.date) return;
    state.date = iso;
    calendar?.setDate(toDate(iso), false);
    apply();
  };

  dateSelect?.addEventListener("change", () => setDate(dateSelect.value));

  form.addEventListener("click", (event) => {
    const step = event.target.closest(".js-hotel-nights-step");
    if (step) {
      const next = Math.min(NIGHTS_MAX, Math.max(NIGHTS_MIN, state.nights + Number(step.dataset.step)));
      if (next === state.nights) return;
      state.nights = next;
      apply();
      // Календарь перечитает показанный месяц под новую длительность.
      form.dispatchEvent(new CustomEvent("bsi-hotel-nights"));
      return;
    }

    const meal = event.target.closest(".js-hotel-meal");
    if (meal && meal.dataset.meal !== state.meal) {
      state.meal = meal.dataset.meal;
      apply();
    }
  });

  list.addEventListener("click", (event) => {
    const day = event.target.closest(".js-room-day, .js-room-pick");
    if (day) setDate(day.dataset.date);
  });

  const calendar = initCalendar(form, state, apply);

  initReset(form, { calendar, state, apply });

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

/** Карточка номера: выбор тарифа, «Подробнее о номере», «Ещё N дат». */
const initRoomCards = (list) => {
  list.addEventListener("click", (event) => {
    const offer = event.target.closest(".js-room-offer");
    if (offer) {
      offer.parentElement.querySelectorAll(".js-room-offer").forEach((row) => row.classList.toggle("is-active", row === offer));
      return;
    }

    const toggle = event.target.closest(".js-room-descr-toggle");
    if (toggle) {
      const descr = toggle.closest(".js-room-descr");
      const open = descr.classList.toggle("is-open");
      toggle.textContent = open ? "Свернуть" : "Подробнее о номере";
      return;
    }

    const more = event.target.closest(".js-room-days-more");
    if (more) {
      more.parentElement.querySelectorAll(".js-room-day.is-hidden").forEach((day) => day.classList.remove("is-hidden"));
      more.remove();
    }
  });
};

/**
 * Календарь заезда.
 *
 * Дни подписаны ценой за весь заезд выбранной длительности: показанный месяц
 * целиком спрашивается у хаба (`bsi_hotels_api_search` → `/v1/hotels/{id}/search`),
 * тот идёт к оператору вживую и помнит ответ час. Дни, которых в ответе нет,
 * гасим: у оператора на них предложений нет, и клик по такому дню вернул бы
 * пустой расчёт.
 *
 * Пока месяц не спрошен, день подписан ночной ставкой из `data-prices` — тем,
 * что хаб успел прогреть к рендеру страницы, — и остаётся выбираемым.
 */
const initCalendar = (form, state, apply) => {
  const field = form.querySelector(".js-hotel-range-field");
  const input = form.querySelector(".js-hotel-range");
  const dateField = form.querySelector(".js-hotel-date-field");

  if (!field || !input) {
    return null;
  }

  let prices = {};
  try {
    prices = JSON.parse(form.dataset.prices || "{}");
  } catch (error) {
    prices = {};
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
    `${year}-${String(month + 1).padStart(2, "0")}-${nights}`;

  const loaded = (date) => months.get(monthKey(date.getFullYear(), date.getMonth(), state.nights));

  /* Месяц спрошен, а дня в ответе нет — у оператора на него предложений нет.
     Непрошенный месяц не гасим: про него просто ещё не спрашивали. */
  const isOff = (date) => {
    const answer = loaded(date);
    return Boolean(answer) && !answer[isoDate(date)];
  };

  /* Каждая загрузка получает номер: пока ходим к хабу, гость успевает
     пролистать месяцы, и опоздавший ответ перерисовывать нечего. */
  let request = 0;

  const picker = flatpickr(input, {
    locale: Russian,
    dateFormat: "Y-m-d",
    /* В поле — «7 декабря, пн»; на узком экране месяц сокращён: «7 дек, пн». */
    formatDate: (date, format) => {
      if (format !== "Y-m-d") return flatpickr.formatDate(date, format, Russian);
      const month = window.innerWidth > 768 ? "long" : "short";
      const day = date.toLocaleDateString("ru-RU", { day: "numeric", month }).replace(".", "");
      const weekday = date.toLocaleDateString("ru-RU", { weekday: "short" });
      return `${day}, ${weekday}`;
    },
    parseDate: (value) => toDate(value),
    minDate: "today",
    defaultDate: toDate(state.date),
    showMonths: 1,
    disable: [isOff],
    onDayCreate: (_selected, _str, _instance, dayElem) => {
      /* Прошедшие дни календарь гасит сам, и «нет предложений» про них
         сказать нельзя: хаб мы спрашиваем только про будущее. Проверяем дату,
         а не класс `flatpickr-disabled`: его получают и дни без предложений. */
      if (dayElem.dateObj < today()) return;

      const iso = isoDate(dayElem.dateObj);
      const answer = loaded(dayElem.dateObj);
      const day = answer ? answer[iso] : null;

      if (answer && !day) {
        dayElem.classList.add("is-off");
        return;
      }

      /* Цена за весь заезд, пока месяц не спрошен — ночная ставка из прогрева.
         Подписи разные по смыслу, поэтому за ценой хаба ставим метку. */
      const known = day || prices[iso];
      if (!known) return;

      dayElem.classList.add("is-priced");

      const label = document.createElement("span");
      label.className = "hp-cal__price";
      label.textContent = known.price;
      dayElem.appendChild(label);
    },
    onReady: (_selected, _str, instance) => {
      instance.calendarContainer.classList.add("hp-cal");
      loadVisible(instance);
    },
    onMonthChange: (_selected, _str, instance) => loadVisible(instance),
    onYearChange: (_selected, _str, instance) => loadVisible(instance),
    onChange: (selected) => {
      if (!selected.length) return;

      state.date = isoDate(selected[0]);
      apply();
    },
  });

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
    const ticket = ++request;

    field.classList.add("is-loading");

    let payload = null;
    try {
      const body = new URLSearchParams({
        action: "bsi_hotels_api_search",
        hotel: form.dataset.hotel,
        check_in_from: isoDate(from),
        check_in_to: isoDate(lastDay),
        nights: String(nights),
      });

      const ajaxUrl = window.ajax?.url || window.ajaxurl || "/wp-admin/admin-ajax.php";

      const response = await fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body,
      });

      payload = await response.json();
    } catch (error) {
      payload = null;
    }

    if (ticket === request) {
      field.classList.remove("is-loading");
    }

    /* Хаб не ответил — оставляем месяц неспрошенным: подписи из прогрева
       остаются, и ни один день не гаснет по нашей ошибке. */
    if (!payload?.success || Number(payload.data.nights) !== nights) return;

    months.set(key, payload.data.days || {});
    instance.redraw();
  }

  /* Другая длительность — другие цены и другие свободные дни: ответы прошлой
     длительности лежат под своим ключом, показанный месяц спрашиваем заново. */
  form.addEventListener("bsi-hotel-nights", () => loadVisible(picker));

  return picker;
};

/**
 * Сброс подбора к состоянию, с которым страница открылась: ближайший заезд,
 * три ночи и любое питание. Кнопка видна, только когда отбор отличается.
 */
const initReset = (form, { calendar, state, apply }) => {
  const button = form.querySelector(".js-hotel-reset");
  if (!button) return;

  const initial = { ...state };

  const sync = () => {
    button.hidden = state.date === initial.date && state.nights === initial.nights && state.meal === initial.meal;
  };

  button.addEventListener("click", () => {
    Object.assign(state, initial);
    calendar?.setDate(toDate(initial.date), false);

    apply();
    // Длительность вернулась к исходной — календарю снова нужен свой месяц.
    form.dispatchEvent(new CustomEvent("bsi-hotel-nights"));
  });

  document.addEventListener("click", () => window.setTimeout(sync, 0));
  sync();
};

export const initHotelNav = () => {
  const nav = document.querySelector(".js-hotel-nav");
  if (!nav) return;

  const links = Array.from(nav.querySelectorAll(".hp-nav__link"));
  const sections = links.map((link) => document.querySelector(link.getAttribute("href"))).filter(Boolean);

  if (!sections.length) return;

  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        links.forEach((link) => link.classList.toggle("is-active", link.getAttribute("href") === `#${entry.target.id}`));
      });
    },
    { rootMargin: "-120px 0px -70% 0px" }
  );

  sections.forEach((section) => observer.observe(section));
};

/** Раскрытие полного списка удобств. */
export const initHotelAmenities = () => {
  const button = document.querySelector(".js-hotel-amenities-more");
  const list = document.querySelector(".js-hotel-amenities");

  if (!button || !list) return;

  button.addEventListener("click", () => {
    list.querySelectorAll(".is-hidden").forEach((item) => item.classList.remove("is-hidden"));
    button.remove();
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
