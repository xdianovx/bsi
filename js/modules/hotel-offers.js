/**
 * Подбор тарифов на странице отеля.
 *
 * Цену заезда считает хаб: витрина отправляет дату, ночи и гостей в
 * `bsi_hotels_api_quote`, а тот идёт в `/v1/hotels/{id}/search`. Ссылка брони у
 * каждого варианта своя, с датами, гостями и питанием; нет ссылки — нет кнопки.
 *
 * Пока хаб считает, в карточках стоят питания с заглушками вместо цен: старая
 * сумма под новыми датами врала бы. Без JS остаётся цена за ночь.
 *
 * Гости и перелёт (город вылета, по умолчанию Москва) уходят тем же запросом. Выбор лежит
 * в адресе страницы, поэтому ссылкой на него можно поделиться.
 */

import { ADULTS, AGE_MAX, CHILDREN_MAX, HOME_TOWN, agesReady, partyParams, readAges, writeAges } from "./hotel-guests.js";
import { isFree, isSoldOut, nightsToAsk } from "./hotel-days.js";

/* Сколько ночей можно выбрать: предел хаба. */
const NIGHTS_MIN = 1;
const NIGHTS_MAX = 30;
/* Месяц с перелётом хаб собирает до 15 секунд, с запасом — 40. */
const TIMEOUT = 45000;

/** Запрос к обработчику темы. Сбой и таймаут — null. */
const post = async (params, abort = new AbortController()) => {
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

/** «08.03» и «08.03.2027». */
const shortDate = (date) => date.toLocaleDateString("ru-RU", { day: "2-digit", month: "2-digit" });
const fullDate = (date) => date.toLocaleDateString("ru-RU", { day: "2-digit", month: "2-digit", year: "numeric" });

const nightsBetween = (from, to) => Math.round((to - from) / 86400000);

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
const plural = (n, one, few, many) => {
  const n10 = n % 10;
  const n100 = n % 100;
  if (n10 === 1 && n100 !== 11) return one;
  if (n10 >= 2 && n10 <= 4 && (n100 < 10 || n100 >= 20)) return few;
  return many;
};

/** «2 взрослых, 1 ребёнок»; в узком поле с детьми — «3 гостя», иначе не влезает. */
const guestsLabel = ({ adults, ages }) => {
  const children = ages.length;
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

/** «за 2 взрослых, 7 ночей» — у цены в панели «О номере»: фильтра под ней не видно. */
const whenLabel = (state) =>
  state.flight
    ? ""
    : `за ${state.adults === 1 ? "1 взрослого" : `${state.adults} взрослых`}${
        state.ages.length ? ` и ${state.ages.length} ${plural(state.ages.length, "ребёнка", "детей", "детей")}` : ""
      }, ${nightsLabel(state.nights)}`;

/** Выбор из адреса: ?checkin=2027-02-15&nights=7&adults=2&children=2&ages=5,14&flight=1 */
const readUrl = (state, canFly, towns) => {
  const query = new URLSearchParams(window.location.search);
  const number = (name, [min, max], fallback) => {
    const value = Number.parseInt(query.get(name) || "", 10);
    return value >= min && value <= max ? value : fallback;
  };
  const date = query.get("checkin") || "";
  let expired = false;
  if (/^\d{4}-\d{2}-\d{2}$/.test(date) && !Number.isNaN(toDate(date).getTime())) {
    expired = date < isoDate(new Date());
    state.date = expired ? "" : date;
  }
  state.nights = number("nights", [NIGHTS_MIN, NIGHTS_MAX], state.nights);
  state.adults = number("adults", ADULTS, state.adults);
  state.ages = readAges(query);
  state.flight = canFly && query.get("flight") === "1";
  if (state.flight && towns.includes(query.get("from"))) state.town = query.get("from");
  return expired;
};

const writeUrl = (state) => {
  const url = new URL(window.location.href);
  const set = (name, value) => (value ? url.searchParams.set(name, value) : url.searchParams.delete(name));
  set("checkin", state.date);
  set("nights", String(state.nights));
  set("adults", state.adults === 2 ? "" : String(state.adults));
  writeAges(url.searchParams, state.ages);
  set("flight", state.flight ? "1" : "");
  set("from", state.flight && state.town !== HOME_TOWN ? state.town : "");
  window.history.replaceState(window.history.state, "", url);
};

/**
 * Строка тарифа: отметка выбора, питание и размещение, сумма.
 * Первый тариф номера выбран; клик выбирает другой (бронь у номера общая,
 * выбор подсказывает, какую цену гость смотрит).
 */
const offerRow = ({ meal, price, booking, waiting, stopped }, active) => `
  <button type="button" class="hp-offer js-room-offer${active ? " is-active" : ""}" data-booking="${escapeHtml(booking)}"${stopped ? " disabled" : ""}>
    <span class="hp-offer__radio"></span>
    <span class="hp-offer__terms">
      <span class="hp-offer__meal">${escapeHtml(meal)}</span>
    </span>
    ${waiting ? '<span class="hp-offer__skeleton"></span>' : ""}
    ${stopped ? '<span class="hp-offer__original">нет мест</span>' : ""}
    ${price && !stopped ? `<span class="hp-offer__price">${escapeHtml(price)}</span>` : ""}
  </button>
`;

/** Мобильная панель: даты фильтра и минимальная цена на них среди номеров с местами. */
const syncBuybar = (list, state, status = "") => {
  const dates = document.querySelector(".js-buybar-dates");
  const price = document.querySelector(".js-buybar-price");
  if (!dates || !price) return;

  dates.textContent = state.date ? `${rangeText(state.date, state.nights)} · ${nightsLabel(state.nights)}` : "Выбрать даты";

  if (status) {
    price.textContent = status;
    return;
  }

  const totals = Array.from(list.querySelectorAll(".hp-room:not(.is-soldout):not(.is-stopped) .js-room-total"))
    .map((el) => ({ text: el.textContent.trim().replace(/^от\s+/, ""), value: parseFloat(el.textContent.replace(/[^\d.,]/g, "").replace(",", ".")) }))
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
  if (total) total.textContent = row?.querySelector(".hp-offer__price")?.textContent || "";

  // Своя ссылка варианта или никакой: общая открыла бы поиск без дат и гостей.
  const cta = room?.querySelector(".js-room-booking");
  if (cta) {
    const booking = row?.dataset.booking || "";
    cta.hidden = !booking;
    if (booking) cta.href = booking;
    else cta.removeAttribute("href");
  }
};

export const initHotelOffers = () => {
  const form = document.querySelector(".js-hotel-search");
  const list = document.querySelector(".js-hotel-rooms");
  const json = document.querySelector(".js-hotel-offers");

  if (!list) {
    return;
  }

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

  const byRoom = new Map(data.map((room) => [String(room.id), room]));

  const state = {
    date: form.dataset.defaultDate || "",
    nights: Number(form.dataset.defaultNights) || 3,
    adults: 2,
    ages: [],
    flight: false,
    town: HOME_TOWN,
  };

  const flightButtons = Array.from(form.querySelectorAll(".js-hotel-flight"));
  const townButtons = Array.from(form.querySelectorAll(".js-hotel-town"));
  const townName = () => townButtons.find((button) => button.dataset.town === state.town)?.textContent.trim() || "Москва";
  const hint = form.querySelector(".js-hotel-hint");
  const canFly = () => flightButtons.some((button) => button.dataset.flight && !button.disabled);
  const expired = readUrl(state, canFly(), townButtons.map((button) => button.dataset.town));

  /* Самый короткий тур с перелётом. Короче выбрать нельзя: поднимаем ночи
     молча (число видно в плашке), а без перелёта возвращаем, что было. */
  // Минимум хаб знает только по Москве, для других городов ответит сам поиск.
  const flightMin = Number(form.dataset.flightMin) || 0;
  const minNights = () => (state.flight && state.town === HOME_TOWN ? flightMin : 0);
  let raisedFrom = 0;
  const fitNights = () => {
    if (state.nights < minNights()) {
      raisedFrom = state.nights;
      state.nights = flightMin;
      return;
    }
    if (!state.flight && raisedFrom) {
      if (state.nights === flightMin) state.nights = raisedFrom;
      raisedFrom = 0;
    }
  };
  /** Строка под фильтром: только когда не указан возраст детей. */
  const setHint = (text = "", error = false) => {
    if (!hint) return;
    hint.classList.toggle("is-error", error);
    hint.textContent = text;
    hint.hidden = !text;
  };

  /* Нажали ссылку на секцию, пока грузятся цены: список номеров потом меняет
     высоту, и прокрутка промахивается. Запоминаем секцию и возвращаемся к ней,
     если человек сам не начал листать. */
  let anchor = null;
  document.addEventListener("click", (event) => {
    const link = event.target.closest('a[href^="#hotel-"]');
    if (link) anchor = list.classList.contains("is-loading") ? document.querySelector(link.hash) : null;
  });
  ["wheel", "touchmove", "keydown"].forEach((type) =>
    window.addEventListener(type, () => { anchor = null; }, { passive: true })
  );
  const returnToAnchor = () => requestAnimationFrame(() => {
    anchor?.scrollIntoView();
    anchor = null;
  });

  /* Каждый расчёт получает номер: пока ходим к хабу, пользователь успевает
     выбрать другую дату, и старый ответ рисовать нельзя. */
  let request = 0;

  /* Дети: строка на каждого с возрастом. Без возраста хаб отдаёт цену младенца. */
  const agesBox = form.querySelector(".js-hotel-ages");
  const addChild = form.querySelector(".js-hotel-child-add");
  const ageLabel = (age) => (age === 0 ? "До 1 года" : `${age} ${plural(age, "год", "года", "лет")}`);
  let openAge = -1; // у какого ребёнка раскрыт список возраста

  const renderAges = () => {
    if (!agesBox) return;
    agesBox.innerHTML = state.ages
      .map((age, index) => `<div class="hp-search__guest">
        <span>${state.ages.length > 1 ? `Ребёнок ${index + 1}` : "Ребёнок"}</span>
        <span class="hp-search__child">
          <span class="hp-search__age js-hotel-age${index === openAge ? " is-open" : ""}" data-index="${index}">
            <button type="button" class="hp-search__age-value js-hotel-age-toggle${age === null ? " is-empty" : ""}">${age === null ? "Возраст" : ageLabel(age)}</button>
            <svg class="hp-search__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
            <span class="hp-search__age-list">${Array.from({ length: AGE_MAX + 1 }, (_, value) =>
              `<button type="button" class="hp-search__option js-hotel-age-option${value === age ? " is-active" : ""}" data-age="${value}">${ageLabel(value)}</button>`
            ).join("")}</span>
          </span>
          <button type="button" class="hp-search__child-remove js-hotel-child-remove" data-index="${index}" title="Убрать ребёнка">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
          </button>
        </span>
      </div>`)
      .join("");
    agesBox.hidden = !state.ages.length;
    if (addChild) addChild.hidden = state.ages.length >= CHILDREN_MAX;

    // Выбранный возраст сразу виден в раскрытом списке.
    const list = agesBox.querySelector(".is-open .hp-search__age-list");
    const active = list?.querySelector(".is-active");
    if (active) list.scrollTop = active.offsetTop - list.clientHeight / 2 + active.offsetHeight / 2;
  };

  /** Контролы фильтра и подписи карточек — по состоянию. */
  const syncControls = () => {
    form.querySelector(".js-hotel-guests-label").textContent = guestsLabel(state);
    renderAges();
    form.querySelector(".js-hotel-adults-value").textContent = String(state.adults);
    form.querySelectorAll(".js-hotel-adults-step").forEach((button) => {
      const next = state.adults + Number(button.dataset.step);
      button.disabled = next < ADULTS[0] || next > ADULTS[1];
    });
    flightButtons.forEach((button) => button.classList.toggle("is-active", Boolean(button.dataset.flight) === state.flight));

    // Город нужен только с перелётом и когда есть из чего выбирать.
    const townField = form.querySelector(".js-hotel-town-field");
    if (townField) {
      townField.hidden = !state.flight || townButtons.length < 2;
      form.querySelector(".js-hotel-town-label").textContent = townName();
      townButtons.forEach((button) => button.classList.toggle("is-active", button.dataset.town === state.town));
    }

    list.dataset.when = whenLabel(state);
    renderChosen();
  };

  /* Плашки «что выбрано»: ночи и взрослые всегда, остальное — если отличается
     от исходного. Крестик возвращает исходным один выбор, «Сбросить всё» — весь фильтр. */
  const chosenBox = form.querySelector(".js-hotel-chosen");
  const initial = {
    date: form.dataset.resetDate || "",
    nights: Number(form.dataset.resetNights) || 3,
    adults: 2,
    ages: [],
    flight: false,
    town: HOME_TOWN,
  };
  let chosen = [];

  const renderChosen = () => {
    if (!chosenBox) return;
    // Ночи, поднятые до самого короткого тура, пользователь не выбирал.
    const nights = Math.max(initial.nights, minNights());
    chosen = [
      // Ночей в поле дат нет, поэтому плашка есть всегда; исходные — без крестика.
      // Заезд и ночи — один выбор в календаре, отменяются вместе.
      state.date && {
        text: nightsText(),
        mark: " js-hotel-nights",
        patch: (state.date !== initial.date || state.nights !== nights) && { date: initial.date, nights: initial.nights },
      },
      state.flight && state.town !== HOME_TOWN && { text: `Вылет: ${townName()}`, patch: { town: HOME_TOWN } },
      {
        text: `${state.adults} ${plural(state.adults, "взрослый", "взрослых", "взрослых")}`,
        patch: state.adults !== initial.adults && { adults: initial.adults },
      },
      ...state.ages.map((age, index) => ({
        text: age === null ? "Ребёнок" : `Ребёнок, ${ageLabel(age).toLowerCase()}`,
        patch: { ages: state.ages.filter((_, i) => i !== index) },
      })),
    ].filter(Boolean);

    // Дата из ссылки прошла: плашек нет, но вернуть ближайший заезд можно.
    const dirty = !state.date || chosen.some(({ patch }) => patch);
    chosenBox.hidden = false;
    chosenBox.innerHTML = chosen
      .map(({ text, patch, mark = "" }, index) => patch
        ? `<button type="button" class="ui-chip js-hotel-chosen-remove${mark}" data-index="${index}" title="Убрать">
            ${escapeHtml(text)}
            <svg class="ui-chip__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
          </button>`
        : `<span class="ui-chip${mark}">${escapeHtml(text)}</span>`)
      .join("") + (dirty ? '<button type="button" class="hp-search__clear js-hotel-reset">Сбросить всё</button>' : "");
  };

  /** Питания номера без цен: пока хаб считает или если он не ответил. */
  const renderKnown = (room, container, waiting) => {
    // У разных кодов хаба бывает одно название — строка на каждое название.
    const meals = Array.from(new Map((room?.meals || []).map((meal) => [meal.label, meal])).values());

    if (!meals.length) {
      container.innerHTML = waiting ? "" : '<p class="hp-room__empty">Цены уточняются</p>';
    } else {
      container.innerHTML = meals
        .map((meal, index) => offerRow({ meal: meal.label, waiting }, index === 0))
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
        button.className = "ui-chip";
        button.textContent = label;
        button.addEventListener("click", run);
        return button;
      })
    );
    holder.hidden = !actions.length;
  };

  /** Пустой ответ: сколько ночей продаётся или какие даты есть рядом. */
  const showEmpty = async ({ soldFromNights }, ticket) => {
    const flight = state.flight ? " с перелётом" : "";
    if (soldFromNights > state.nights && soldFromNights <= NIGHTS_MAX) {
      showMessage(`На эти даты${flight} продаётся от ${soldFromNights} ночей`, "", [
        { label: `Показать ${nightsLabel(soldFromNights)}`, run: () => change({ nights: soldFromNights }) },
      ]);
      return;
    }

    const title = "На эти даты ничего нет, выберите другие";
    showMessage(title);
    const near = await nearestDates(hotel, state);
    if (ticket !== request || !near.length) return;
    showMessage(
      title,
      `Ближайшие даты${flight}:`,
      near.map((iso) => ({ label: fullDate(toDate(iso)), run: () => change({ date: iso }) }))
    );
  };

  let quotes = [];

  /**
   * Ночи тура для плашки. С перелётом — «9+1 ночей»: в отеле и в дороге, когда хаб
   * ответил и у всех вариантов с местами дорога одинаковая.
   */
  const nightsText = () => {
    const stays = new Set(quotes.filter((quote) => quote.available).map((quote) => quote.stayNights));
    const [stay] = stays;
    return state.flight && stays.size === 1 && stay > 0 && stay < state.nights
      ? `${stay}+${state.nights - stay} ночей`
      : nightsLabel(state.nights);
  };

  /**
   * Варианты номера по питанию: рейсы и размещения хаба свёрнуты в одну строку
   * с самой низкой ценой. «От» — если внутри цены разные.
   * Строки приходят по цене, варианты без мест последними.
   */
  const groupByMeal = (rows) => {
    const groups = new Map();
    rows.forEach((row) => {
      const group = groups.get(row.mealLabel) || { best: row, prices: new Set() };
      if (row.available) group.prices.add(row.price);
      groups.set(row.mealLabel, group);
    });
    return Array.from(groups.values());
  };

  /** Ответ хаба: точные суммы за выбранный заезд. */
  const renderQuotes = () => {
    const byRoomId = new Map();

    quotes.forEach((quote) => {
      if (!byRoomId.has(quote.room)) byRoomId.set(quote.room, []);
      byRoomId.get(quote.room).push(quote);
    });
    const shown = [];
    let total = 0;

    list.querySelectorAll(".hp-room").forEach((room) => {
      const id = String(room.dataset.room);
      const rows = byRoomId.get(id) || [];
      const groups = groupByMeal(rows);
      const free = groups.filter((group) => group.best.available);
      // Выбран самый дешёвый с местами, питание меняют в карточке.
      const active = free[0];

      room.querySelector(".js-room-offers").innerHTML = groups
        .map((group) => offerRow({
          meal: group.best.mealLabel,
          price: group.prices.size > 1 ? `от ${group.best.price}` : group.best.price,
          booking: group.best.booking,
          stopped: !group.best.available,
        }, group === active))
        .join("");
      shown.push({
        room,
        rank: Number(!active),
        price: active ? active.best.priceValue : 0,
      });
      room.classList.toggle("is-soldout", !rows.length);
      room.classList.toggle("is-stopped", rows.length > 0 && !free.length);
      syncRoomTotal(room);
      if (active) total += 1;
    });

    // По цене, которая видна в карточке; номера без мест в конце.
    shown
      .sort((a, b) => a.rank - b.rank || a.price - b.price)
      .forEach(({ room }, index) => { room.style.order = String(index); });
    return total;
  };

  /** Номера без цен и без кнопки брони: спросить хаб нельзя или он не ответил. */
  const showUnpriced = () => {
    quotes = [];
    list.querySelectorAll(".hp-room").forEach((room) => {
      renderKnown(byRoom.get(String(room.dataset.room)), room.querySelector(".js-room-offers"), false);
      room.classList.remove("is-soldout", "is-stopped");
    });
  };

  const apply = async () => {
    const ticket = ++request;
    const nights = state.nights;
    quotes = [];

    syncControls();
    showMessage("");
    list.classList.remove("is-stale");
    list.classList.remove("is-loading");
    if (!state.date) return;
    // Возраст не выбран: цена была бы неверной, поэтому не спрашиваем вовсе.
    if (!agesReady(state.ages)) {
      showUnpriced();
      syncBuybar(list, state, "Укажите возраст детей");
      if (note) note.textContent = "";
      setHint("Укажите возраст детей, от него зависит цена", true);
      return;
    }
    list.classList.add("is-loading");
    if (note) {
      note.textContent = state.flight ? "Считаем цены с перелётом…" : "Считаем цены…";
    }

    list.querySelectorAll(".hp-room").forEach((room) => {
      renderKnown(byRoom.get(String(room.dataset.room)), room.querySelector(".js-room-offers"), true);
      room.classList.remove("is-soldout", "is-stopped");
    });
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
    returnToAnchor();

    if (!payload?.success) {
      showUnpriced();
      syncBuybar(list, state, "Цена по запросу");
      if (note) note.textContent = "";
      // Хаб отверг сам запрос (400): повтор даст тот же ответ.
      const retry = payload?.data?.retry !== false;
      showMessage(
        payload?.data?.message || "Не удалось получить цены",
        state.flight ? "Цены без перелёта доступны" : "",
        retry ? [{ label: "Повторить", run: apply }] : []
      );
      return;
    }

    // Список городов — по стране: из этого города в сам отель туров может не быть.
    if (state.flight && state.town !== HOME_TOWN && payload.data.flightsAvailable === false) {
      quotes = [];
      renderQuotes();
      syncBuybar(list, state);
      if (note) note.textContent = "";
      showMessage(`Вылет: ${townName()}. Туров в этот отель нет`, "", [
        { label: "Показать из Москвы", run: () => change({ town: HOME_TOWN }) },
        { label: "Показать без перелёта", run: () => change({ flight: false }) },
      ]);
      return;
    }

    // Отель с перелётом не продаётся вовсе: убираем переключатель и молча считаем без него.
    if (state.flight && payload.data.flightsAvailable === false) {
      flightButtons.forEach((button) => {
        button.disabled = Boolean(button.dataset.flight);
      });
      form.querySelector(".hp-search__flight")?.remove();
      change({ flight: false });
      return;
    }

    quotes = payload.data.quotes || [];
    const total = renderQuotes();
    renderChosen();
    syncBuybar(list, state);

    if (note) {
      note.textContent = total
        ? `Нашли ${total} ${plural(total, "номер", "номера", "номеров")}${state.flight ? " с перелётом" : ""}`
        : "";
    }
    if (!quotes.length) {
      showEmpty(payload.data, ticket);
    } else if (!quotes.some((quote) => quote.available)) {
      showMessage("Мест нет: все номера на стопе", "Выберите другие даты");
    }
  };

  /** Любая смена выбора: адрес, календарь, расчёт. */
  const change = (patch) => {
    Object.assign(state, patch);
    fitNights();
    setHint();
    writeUrl(state);
    calendar?.sync();
    apply();
  };

  form.addEventListener("click", (event) => {
    // Список возраста закрывает любой клик в форме, кроме выбора в нём самом.
    const wasOpen = openAge;
    openAge = -1;

    const adults = event.target.closest(".js-hotel-adults-step");
    if (adults) {
      change({ adults: state.adults + Number(adults.dataset.step) });
      return;
    }

    // Новый ребёнок появляется с раскрытым списком возраста.
    if (event.target.closest(".js-hotel-child-add")) {
      openAge = state.ages.length;
      change({ ages: [...state.ages, null] });
      return;
    }

    const removed = event.target.closest(".js-hotel-child-remove");
    if (removed) {
      change({ ages: state.ages.filter((_, index) => index !== Number(removed.dataset.index)) });
      return;
    }

    const option = event.target.closest(".js-hotel-age-option");
    if (option) {
      const index = Number(option.closest(".js-hotel-age").dataset.index);
      change({ ages: state.ages.map((age, i) => (i === index ? Number(option.dataset.age) : age)) });
      return;
    }

    const ageToggle = event.target.closest(".js-hotel-age-toggle");
    if (ageToggle) {
      const index = Number(ageToggle.closest(".js-hotel-age").dataset.index);
      openAge = index === wasOpen ? -1 : index;
      renderAges();
      return;
    }
    if (wasOpen >= 0) renderAges();

    const drop = event.target.closest(".js-hotel-chosen-remove");
    if (drop) {
      change(chosen[Number(drop.dataset.index)].patch);
      return;
    }
    if (event.target.closest(".js-hotel-reset")) {
      change({ ...initial });
      return;
    }

    const flight = event.target.closest(".js-hotel-flight");
    if (flight) {
      const on = Boolean(flight.dataset.flight);
      if (on !== state.flight) change({ flight: on });
      return;
    }

    const town = event.target.closest(".js-hotel-town");
    if (town) {
      closeSelects();
      if (town.dataset.town !== state.town) change({ town: town.dataset.town });
      return;
    }

    // Город и гости — выпадающие поля.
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
  document.addEventListener("click", (event) => {
    // Путь клика, а не closest: строка ребёнка к этому моменту уже перерисована.
    closeSelects(event.composedPath().find((el) => el.classList?.contains("js-hotel-select")));
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    closeSelects();
    openAge = -1;
    renderAges();
  });

  fitNights();
  setHint();
  const calendar = initCalendar(form, state, {
    change,
    hotel,
    min: minNights,
    // Начало выбрано, конца ещё нет: прошлый итог и цены уже не про эти даты.
    onPick: (picking) => {
      list.classList.toggle("is-stale", picking);
    },
  });

  initBuybar({ form, list, state, calendar });

  if (expired) {
    syncControls();
    syncBuybar(list, state, "Выберите даты");
    showMessage("Эта дата уже прошла, выберите новые");
    calendar?.prefetch();
    return;
  }

  // Цены номеров важнее: даты календаря спрашиваем после них.
  apply().finally(() => calendar?.prefetch());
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
    foot.hidden = !cta || cta.hidden || current.matches(".is-soldout, .is-stopped");
    drawer.querySelector(".js-drawer-sum").textContent = sum ? sum.textContent : "";
    drawer.querySelector(".js-drawer-when").textContent = current.querySelector(".js-room-when")?.textContent || current.closest(".js-hotel-rooms")?.dataset.when || "";
  };

  /** «324 $» → {value: 324, unit: "$"}. */
  const parsePrice = (text) => ({
    value: parseFloat(text.replace(/[^\d.,]/g, "").replace(",", ".")) || 0,
    unit: text.replace(/^от\s+/, "").replace(/[\d\s.,\u00a0\u202f]/g, "").trim(),
  });

  /* Питание в панели: радиокнопки по тарифам карточки, у каждого доплата
     к самому дешёвому. Выбор кликает строку карточки — сумма в карточке
     и внизу панели меняются вместе. */
  const renderMeals = () => {
    const holder = body.querySelector(".js-drawer-meals");
    const rows = Array.from(current?.querySelectorAll(".js-room-offer:not(:disabled)") || []);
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

/** Три ближайших к выбранной дате дня, когда можно заехать на те же ночи. */
const nearestDates = async (hotel, state) => {
  const base = toDate(state.date);
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const from = new Date(Math.max(today, new Date(base).setDate(base.getDate() - 15)));
  const to = new Date(from);
  to.setDate(to.getDate() + 30);

  const payload = await post({
    action: "bsi_hotels_api_search",
    hotel,
    check_in_from: isoDate(from),
    check_in_to: isoDate(to),
    nights: String(state.nights),
    ...partyParams(state),
  });

  return (payload?.data?.days || [])
    .filter((iso) => iso !== state.date)
    .sort((a, b) => Math.abs(toDate(a) - base) - Math.abs(toDate(b) - base))
    .slice(0, 3)
    .sort();
};

/**
 * Календарь дат: открывается по клику на поле, два месяца рядом (на мобилке один).
 *
 * Первый клик — начало, второй — конец, ночи считаются из них. Цен в клетках нет,
 * закрыты только прошедшие дни: пока длительность не выбрана, сказать про день
 * «заехать нельзя» нечем. Ошибку в датах показываем тут же, начало остаётся
 * выбранным, запрос не уходит.
 */
const initCalendar = (form, state, { change, min, onPick, hotel }) => {
  const field = form.querySelector(".js-hotel-dates");
  const box = form.querySelector(".js-hotel-calendar");
  if (!field || !box) return null;

  const value = field.querySelector(".js-hotel-dates-value");
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const firstMonth = new Date(today.getFullYear(), today.getMonth(), 1);
  const lastMonth = new Date(today.getFullYear() + 2, today.getMonth(), 1);

  let start = null; // начало выбрано, ждём конец
  let hover = null;
  let error = "";
  let view = firstMonth;

  const addDays = (date, days) => {
    const next = new Date(date);
    next.setDate(next.getDate() + days);
    return next;
  };
  const range = () => {
    if (start) return [start, hover && hover > start ? hover : null];
    return state.date ? [toDate(state.date), checkOut(state.date, state.nights)] : [null, null];
  };

  /** Почему эту дату нельзя взять концом. Пусто — можно. */
  const problem = (end) => {
    const nights = nightsBetween(start, end);
    const shortest = Math.max(NIGHTS_MIN, min());
    const from = shortDate(addDays(start, shortest));
    if (nights < 1) {
      return state.flight
        ? `День возвращения должен быть позже, чем вылет. Выберите дату с ${from}`
        : `День выезда должен быть позже, чем заезд. Выберите дату с ${from}`;
    }
    if (nights < shortest) return `Туры в этот отель минимум на ${shortest} ночей, выбрано ${nights}. Выберите дату с ${from}`;
    if (nights > NIGHTS_MAX) return `Можно не больше ${NIGHTS_MAX} ночей`;
    return "";
  };

  const month = (first) => {
    const count = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const shift = (first.getDay() + 6) % 7;
    const days = Array.from({ length: count }, (_, i) => {
      const date = new Date(first.getFullYear(), first.getMonth(), i + 1);
      const style = i === 0 ? ` style="grid-column-start: ${shift + 1}"` : "";
      return `<button type="button" class="hp-cal__day js-cal-day" data-date="${isoDate(date)}"${style}${date < today ? " disabled" : ""}>${i + 1}</button>`;
    }).join("");
    const title = first.toLocaleDateString("ru-RU", { month: "long", year: "numeric" }).replace(" г.", "");
    return `<div class="hp-cal__month">
      <b class="hp-cal__title">${title}</b>
      <div class="hp-cal__grid">${["пн", "вт", "ср", "чт", "пт", "сб", "вс"].map((day) => `<span class="hp-cal__weekday">${day}</span>`).join("")}</div>
      <div class="hp-cal__grid">${days}</div>
    </div>`;
  };

  const arrow = (path) => `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="${path}"/></svg>`;

  /* Свободные и занятые дни, по месяцам. Ближайшие месяцы спрашиваем заранее,
     остальные — при листании. Ключ — ночи, гости и перелёт: сменились —
     прежние ответы не подходят. */
  const months = new Map();
  const pending = new Map(); // ключ → AbortController
  let timer = 0;
  const askNights = () => nightsToAsk({
    nights: state.nights,
    chosen: state.date !== form.dataset.resetDate || String(state.nights) !== form.dataset.resetNights,
    min: min(),
  });
  const monthKey = (iso) => [iso.slice(0, 7), askNights(), JSON.stringify(partyParams(state))].join("|");

  /** Месяцы на экране. На телефоне виден один. */
  const visibleMonths = () =>
    (window.innerWidth > 768 ? [0, 1] : [0]).map((step) => new Date(view.getFullYear(), view.getMonth() + step, 1));

  const loadMonth = async (first, key) => {
    const abort = new AbortController();
    pending.set(key, abort);
    const payload = await post({
      action: "bsi_hotels_api_search",
      hotel,
      check_in_from: isoDate(first < today ? today : first),
      check_in_to: isoDate(new Date(first.getFullYear(), first.getMonth() + 1, 0)),
      nights: String(askNights()),
      ...partyParams(state),
    }, abort);
    if (pending.get(key) === abort) pending.delete(key);
    if (payload?.success) months.set(key, payload.data);
    paint();
  };

  const loadMonths = (delay = 300) => {
    window.clearTimeout(timer);
    if (!agesReady(state.ages)) return;
    const wanted = new Map(visibleMonths().map((first) => [monthKey(isoDate(first)), first]));
    // Пролистали или сменили гостей: ненужные ответы не ждём.
    pending.forEach((abort, key) => {
      if (wanted.has(key)) return;
      pending.delete(key);
      abort.abort();
    });
    // Пауза: при быстром листании промежуточные месяцы не спрашиваем.
    timer = window.setTimeout(() => {
      wanted.forEach((first, key) => {
        if (!months.has(key) && !pending.has(key)) loadMonth(first, key);
      });
      paint();
    }, delay);
  };

  const showStart = () => {
    const from = state.date ? toDate(state.date) : today;
    view = new Date(from.getFullYear(), from.getMonth(), 1);
  };

  /** Заранее, пока календарь закрыт: когда человек дошёл до выбора дат. */
  const prefetch = () => {
    const load = () => {
      if (!box.hidden) return;
      showStart();
      loadMonths(0);
    };
    if (!("IntersectionObserver" in window)) return load();
    const observer = new IntersectionObserver((entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) return;
      observer.disconnect();
      load();
    }, { rootMargin: "300px 0px" });
    observer.observe(field);
  };

  /** Отметки дней без перерисовки: мышь водит конец периода. */
  const paint = () => {
    const [from, to] = range();
    const a = from ? isoDate(from) : "";
    const b = to ? isoDate(to) : "";
    // Помечаем дни начала; пока выбирают конец, пометки ни при чём.
    const marks = !start && agesReady(state.ages);
    box.querySelectorAll(".js-cal-day").forEach((day) => {
      const iso = day.dataset.date;
      day.classList.toggle("is-edge", iso === a || iso === b);
      day.classList.toggle("is-range", Boolean(a && b) && iso > a && iso < b);
      const known = marks && !day.disabled ? months.get(monthKey(iso)) : null;
      day.classList.toggle("is-soldout", isSoldOut(iso, known));
      day.classList.toggle("is-free", isFree(iso, known));
    });

    const legend = box.querySelector(".js-cal-legend");
    if (!legend) return;
    const free = marks && Boolean(box.querySelector(".js-cal-day.is-free"));
    legend.classList.toggle("is-free", free);
    // Хаб отдал не все даты: без пометки они выглядели бы занятыми.
    const partial = visibleMonths().some((first) => months.get(monthKey(isoDate(first)))?.complete === false);
    if (free) legend.textContent = partial ? "Есть места, остальные даты не проверены" : "Есть места";
    else legend.textContent = marks && pending.size ? "Проверяем даты…" : "";
  };

  const render = () => {
    const [from] = range();
    const names = state.flight ? ["вылета", "возвращения"] : ["заезда", "выезда"];
    let text = `Выберите день ${names[0]}`;
    if (start) text = `${state.flight ? "Вылет" : "Заезд"} ${shortDate(start)}. Выберите день ${names[1]}`;
    else if (from) text = `${fullDate(from)} – ${fullDate(checkOut(state.date, state.nights))}, ${state.flight ? "тур на " : ""}${nightsLabel(state.nights)}`;

    box.innerHTML = `
      <button type="button" class="hp-cal__nav hp-cal__nav--prev js-cal-nav" data-step="-1"${view <= firstMonth ? " disabled" : ""}>${arrow("m15 18-6-6 6-6")}</button>
      <button type="button" class="hp-cal__nav hp-cal__nav--next js-cal-nav" data-step="1"${view >= lastMonth ? " disabled" : ""}>${arrow("m9 18 6-6-6-6")}</button>
      <div class="hp-cal__months">${month(view)}${month(new Date(view.getFullYear(), view.getMonth() + 1, 1))}</div>
      <div class="hp-cal__foot">
        <span class="${error ? "hp-cal__error" : "hp-cal__text"}">${error || text}</span>
        <span class="hp-cal__legend js-cal-legend"></span>
        ${start && state.date ? `<button type="button" class="hp-search__reset js-cal-back">Вернуть ${shortDate(toDate(state.date))} – ${shortDate(checkOut(state.date, state.nights))}</button>` : ""}
      </div>`;
    paint();
  };

  const showValue = () => {
    value.textContent = state.date
      ? `${fullDate(toDate(state.date))} – ${fullDate(checkOut(state.date, state.nights))}`
      : "Выберите даты";
  };

  /** Сбросить недовыбранное: в силе прежние даты и их итог. */
  const restore = () => {
    start = null;
    hover = null;
    error = "";
    onPick(false);
  };
  const close = () => {
    if (box.hidden) return;
    restore();
    window.clearTimeout(timer);
    box.hidden = true;
  };
  const open = () => {
    if (!box.hidden) return;
    showStart();
    box.hidden = false;
    render();
    loadMonths(0);
  };

  field.querySelector(".js-hotel-dates-toggle").addEventListener("click", () => (box.hidden ? open() : close()));

  box.addEventListener("click", (event) => {
    // Перерисовка убирает нажатую кнопку из страницы, и «клик мимо» закрыл бы календарь.
    event.stopPropagation();

    const nav = event.target.closest(".js-cal-nav");
    if (nav) {
      view = new Date(view.getFullYear(), view.getMonth() + Number(nav.dataset.step), 1);
      render();
      loadMonths();
      return;
    }

    if (event.target.closest(".js-cal-back")) {
      restore();
      render();
      return;
    }

    const day = event.target.closest(".js-cal-day");
    if (!day) return;
    const date = toDate(day.dataset.date);

    // Первый клик или передумал и взял дату раньше начала — это новое начало.
    if (!start || date < start) {
      start = date;
      hover = null;
      error = "";
      onPick(true);
      render();
      return;
    }

    error = problem(date);
    if (error) {
      hover = null;
      render();
      return;
    }

    const next = { date: isoDate(start), nights: nightsBetween(start, date) };
    close();
    change(next);
  });

  box.addEventListener("mouseover", (event) => {
    const day = event.target.closest(".js-cal-day");
    if (!start || !day) return;
    hover = toDate(day.dataset.date);
    paint();
  });

  document.addEventListener("click", (event) => {
    if (!field.contains(event.target)) close();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") close();
  });

  showValue();

  return {
    open,
    prefetch,
    sync: () => {
      showValue();
      if (box.hidden) return;
      render();
      loadMonths();
    },
  };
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
