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

/** «на 7 – 10 декабря» / «на 30 декабря – 2 января» — как bsi_hotel_view_period_label(). */
const periodLabel = (iso, nights) => {
  const from = toDate(iso);
  const to = new Date(from);
  to.setDate(to.getDate() + Math.max(1, nights));
  const long = (d) => d.toLocaleDateString("ru-RU", { day: "numeric", month: "long" });
  return `на ${from.getMonth() === to.getMonth() ? from.getDate() : long(from)} – ${long(to)}`;
};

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

/** Мобильная панель: даты фильтра и минимальная цена на них среди номеров с местами. */
const syncBuybar = (list, state) => {
  const dates = document.querySelector(".js-buybar-dates");
  const price = document.querySelector(".js-buybar-price");
  if (!dates || !price || !state.date) return;

  dates.textContent = `${rangeText(state.date, state.nights)} · ${nightsLabel(state.nights)}`;

  const totals = Array.from(list.querySelectorAll(".hp-room:not(.is-soldout) .js-room-total"))
    .map((el) => ({ text: el.textContent.trim(), value: parseFloat(el.textContent.replace(/[^\d.,]/g, "").replace(",", ".")) }))
    .filter((item) => item.value > 0)
    .sort((a, b) => a.value - b.value);

  price.textContent = totals.length ? `от ${totals[0].text}` : "Нет мест на эти даты";
};

const initBuybar = ({ form, list, state, calendar }) => {
  const bar = document.querySelector(".js-hotel-buybar");
  if (!bar) return;

  syncBuybar(list, state);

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

/** Крупная сумма над кнопкой — по выбранному тарифу номера. */
const syncRoomTotal = (room) => {
  const total = room?.querySelector(".js-room-total");
  const price = room?.querySelector(".js-room-offer.is-active .hp-offer__price, .hp-offer.is-active .hp-offer__price");
  if (total && price) total.textContent = price.textContent;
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
      el.textContent = `за ${nightsLabel(state.nights)}`;
    });
    document.querySelectorAll(".js-rooms-period").forEach((el) => {
      if (state.date) el.textContent = periodLabel(state.date, state.nights);
    });
  };

  /** Какой тариф выбрать в карточке: питание из фильтра, иначе первый. */
  const activeIndex = (codes) => Math.max(0, codes.indexOf(state.meal));

  /** Что известно без запроса: цена ночи по каждому питанию. */
  const renderKnown = (room, container) => {
    // Все варианты питания остаются в карточке; фильтр только выбирает нужный.
    const meals = room?.meals || [];

    if (!meals.length) {
      container.innerHTML = '<p class="hp-room__empty">Цены уточняются</p>';
      return 0;
    }

    const active = activeIndex(meals.map((meal) => meal.code));
    container.innerHTML = meals
      .map((meal, index) => offerRow({ meal: meal.label, placement: meal.placement_label, price: meal.price }, index === active))
      .join("");
    syncRoomTotal(container.closest(".hp-room"));

    return meals.length;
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
            sub: row.confirmation === "instant" ? "мгновенное подтверждение" : "",
          }, index === active))
          .join("");
        syncRoomTotal(room);
        // «Нашли N вариантов» — по выбранному питанию, если оно задано.
        total += state.meal === "" ? rows.length : rows.filter((row) => row.meal === state.meal).length;
      } else {
        container.innerHTML = "";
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

    syncBuybar(list, state);
    if (!payload?.success) {
      if (note) {
        note.textContent = payload?.data?.message || "Не удалось получить цены — покажем их по запросу";
      }
      return;
    }

    const total = renderQuotes(payload.data.quotes || [], payload.data.nights || nights, payload.data.booking || "");
    syncBuybar(list, state);

    if (note) {
      note.textContent = total
        ? `Нашли ${total} ${plural(total, "вариант", "варианта", "вариантов")}`
        /* Пустой ответ хаба значит «у оператора нет предложений на эти даты»,
           а не сбой. Повторять тот же запрос бесполезно: ответ час не изменится. */
        : "Нет предложений на выбранные даты — выберите другую дату или длительность";
    }
  };

  /** Заезд выбран вне календаря (запасной select без JS-календаря). */
  const setDate = (iso) => {
    if (!iso || iso === state.date) return;
    state.date = iso;
    calendar?.syncRange();
    apply();
  };

  dateSelect?.addEventListener("change", () => setDate(dateSelect.value));

  form.addEventListener("click", (event) => {
    const step = event.target.closest(".js-hotel-nights-step");
    if (step) {
      const next = Math.min(NIGHTS_MAX, Math.max(NIGHTS_MIN, state.nights + Number(step.dataset.step)));
      if (next === state.nights) return;
      state.nights = next;
      calendar?.syncRange();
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

  const calendar = initCalendar(form, state, apply);

  initBuybar({ form, list, state, calendar });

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
    onValueUpdate: showValue,
    onClose: (selected, _str, instance) => {
      // Закрыли, выбрав только заезд, — возвращаем прежний диапазон.
      if (selected.length < 2) instance.setDate([toDate(state.date), checkOut(state.date, state.nights)], false);
      showValue();
    },
    onChange: (selected) => {
      if (selected.length < 2) return;

      const nights = Math.min(21, Math.max(1, Math.round((selected[1] - selected[0]) / 86400000)));
      const nightsChanged = nights !== state.nights;
      state.date = isoDate(selected[0]);
      state.nights = nights;
      showValue();
      apply();
      // Другая длительность — календарю нужны цены под неё.
      if (nightsChanged) form.dispatchEvent(new CustomEvent("bsi-hotel-nights"));
    },
  });

  /** Выставить диапазон из состояния (степпер, «Выбрать N», сброс). */
  picker.syncRange = () => {
    if (!state.date) return;
    picker.setDate([toDate(state.date), checkOut(state.date, state.nights)], false);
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
    calendar?.syncRange();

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
