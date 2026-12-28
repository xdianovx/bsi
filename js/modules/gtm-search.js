import Choices from "choices.js";
import flatpickr from "flatpickr";
import { Russian } from "flatpickr/dist/l10n/ru.js";
import { dropdown } from "./forms/dropdown.js";
import { createDayRange } from "./forms/day-range.js";
import { peopleCounter } from "./gtm-people-counter.js";
import { writeAges } from "./hotel-guests.js";

export const gtmSearch = async () => {
  const section = document.querySelector(".gtm-search__section");
  if (!section) return;
  const tabContent = section.querySelector(".tab-content");
  if (!tabContent) return;

  const SAMO_LOADING_TIMEOUT_MS = 10000;
  const MAX_DATE_RANGE_DAYS = 31;
  let loadingCounter = 0;
  let loadingStuckTimer = null;

  function formatNightsText(startDay, endDay) {
    if (startDay === endDay) {
      return `ночей: ${startDay}`;
    }
    return `ночей: ${startDay}-${endDay}`;
  }

  function parseDateYYYYMMDD(dateStr) {
    if (!dateStr || typeof dateStr !== "string" || dateStr.length !== 8) {
      return null;
    }
    const year = parseInt(dateStr.substring(0, 4), 10);
    const month = parseInt(dateStr.substring(4, 6), 10) - 1;
    const day = parseInt(dateStr.substring(6, 8), 10);
    return new Date(year, month, day);
  }

  function clampDateRangeToMaxDays(selectedDates, instance) {
    if (!selectedDates || selectedDates.length !== 2) {
      return selectedDates;
    }

    const [startDate, endDate] = selectedDates;
    const msInDay = 24 * 60 * 60 * 1000;
    const diffDays = Math.floor((endDate - startDate) / msInDay) + 1;

    if (diffDays <= MAX_DATE_RANGE_DAYS) {
      return selectedDates;
    }

    const limitedEndDate = new Date(startDate);
    limitedEndDate.setDate(limitedEndDate.getDate() + (MAX_DATE_RANGE_DAYS - 1));
    instance.setDate([startDate, limitedEndDate], true);

    return [startDate, limitedEndDate];
  }

  async function samoAjax(method, params = {}) {
    const body = new URLSearchParams({
      action: "bsi_samo",
      method,
      ...params,
    });

    const res = await fetch(ajax.url, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body,
    });

    const json = await res.json();
    if (!json.success) throw new Error(json.data?.message || "AJAX error");
    return json.data;
  }

  const tabButtons = Array.from(section.querySelectorAll(".gtm-search__tab-btn"));
  const tabPanels = Array.from(section.querySelectorAll(".gtm-search__item"));

  const initedTabs = new Set();

  function setSamoLoading(on) {
    if (on) {
      loadingCounter += 1;
      tabContent.classList.add("is-loading");

      if (loadingCounter === 1) {
        if (loadingStuckTimer) {
          clearTimeout(loadingStuckTimer);
        }
        loadingStuckTimer = window.setTimeout(() => {
          if (loadingCounter > 0) {
            section.classList.add("is-samo-loading-stuck");
          }
        }, SAMO_LOADING_TIMEOUT_MS);
      }

      return;
    }

    loadingCounter = Math.max(0, loadingCounter - 1);
    if (loadingCounter === 0) {
      tabContent.classList.remove("is-loading");
      section.classList.remove("is-samo-loading-stuck");
      if (loadingStuckTimer) {
        clearTimeout(loadingStuckTimer);
        loadingStuckTimer = null;
      }
    }
  }

  function setActiveTab(index) {
    const btn = tabButtons[index];

    // Пропускаем элементы <a> - они обрабатываются нативно браузером
    // Это позволяет использовать прямые ссылки для внешних доменов bsigroup.ru
    // и избежать проблем с SSO редиректом через window.open()
    if (btn?.tagName === "A") {
      return;
    }

    const href = btn?.getAttribute("data-href");

    if (href) {
      const target = btn?.getAttribute("data-target");
      if (target === "_blank") {
        window.open(href, "_blank");
      } else {
        window.location.href = href;
      }
      return;
    }

    const tabName = btn?.getAttribute("data-tab");
    const panel = tabName ? section.querySelector(`.gtm-search__item[data-tab="${tabName}"]`) : null;

    if (!panel) return;

    tabButtons.forEach((b) => b.classList.remove("active"));
    tabPanels.forEach((p) => p.classList.remove("active"));

    btn?.classList.add("active");
    panel.classList.add("active");

    initTab(tabName).catch(() => {});
  }

  tabButtons.forEach((btn, idx) => {
    // Пропускаем элементы <a> - они обрабатываются нативно браузером
    if (btn.tagName !== "A") {
      btn.addEventListener("click", () => setActiveTab(idx));
    }
  });

  async function initTab(name) {
    if (initedTabs.has(name)) return;
    setSamoLoading(true);
    try {
      if (name === "tours") await initToursTab();
      if (name === "hotels") await initHotelsTab();
      if (name === "excursions") await initExcursionsTab();

      initedTabs.add(name);
    } finally {
      setSamoLoading(false);
    }
  }

  async function initToursTab() {
    const rootEl = section.querySelector('.gtm-search__item[data-tab="tours"]');
    if (!rootEl) return;
    dropdown('[data-tab="tours"] .gtm-nights-select');
    dropdown('[data-tab="tours"] .gtm-persons-select');

    const townSelectElement = rootEl.querySelector(".gtm-town-select");
    const stateSelectElement = rootEl.querySelector(".gtm-state-select");
    const submitBtn = rootEl.querySelector(".gtm-item__button");

    const searchParams = {
      activeTown: "2",
      activeState: "",
      nightsFrom: 5,
      nightsTill: 10,
      checkInStart: "20251210",
      checkInEnd: "20261002",
      adultsCount: "2",
      childCount: "0",
      childAges: "",
    };

    let tourLink = "";

    function formatDateYYYYMMDD(date) {
      return date.getFullYear() + String(date.getMonth() + 1).padStart(2, "0") + String(date.getDate()).padStart(2, "0");
    }

    function updateLink(params = {}) {
      Object.assign(searchParams, params);

      if (searchParams.checkInStart instanceof Date) {
        searchParams.checkInStart = formatDateYYYYMMDD(searchParams.checkInStart);
      }
      if (searchParams.checkInEnd instanceof Date) {
        searchParams.checkInEnd = formatDateYYYYMMDD(searchParams.checkInEnd);
      }

      tourLink =
        `https://online.bsigroup.ru/default.php?page=search_tour` +
        `&TOWNFROMINC=${searchParams.activeTown}` +
        `&STATEINC=${searchParams.activeState}` +
        `&CHECKIN_BEG=${searchParams.checkInStart}` +
        `&CHECKIN_END=${searchParams.checkInEnd}` +
        `&NIGHTS_FROM=${searchParams.nightsFrom}` +
        `&NIGHTS_TILL=${searchParams.nightsTill}` +
        `&ADULT=${searchParams.adultsCount}` +
        `&CHILD=${searchParams.childCount}` +
        `&AGES=${searchParams.childAges}` +
        `&DOLOAD=1`;
    }

    updateLink();

      const townSelect = new Choices(townSelectElement, {
        searchEnabled: true,
        loadingText: "Загрузка...",
        noResultsText: "Ничего не найдено",
        itemSelectText: "",
        noChoicesText: "",
      });

      const stateSelect = new Choices(stateSelectElement, {
        searchEnabled: false,
        loadingText: "Загрузка...",
        noResultsText: "Ничего не найдено",
        itemSelectText: "",
        noChoicesText: "",
      });

      async function loadTowns() {
        townSelect.clearChoices();
        townSelect.clearStore();

        const resp = await samoAjax("townfroms");
        const towns = resp?.SearchTour_TOWNFROMS || resp;

        townSelect.setChoices(
          (towns || []).map((t) => ({ value: String(t.id), label: t.name })),
          "value",
          "label",
          true
        );

        townSelect.setChoiceByValue(String(searchParams.activeTown));
      }

      async function loadStates(townId) {
        stateSelect.clearChoices();
        stateSelect.clearStore();

        const resp = await samoAjax("states", { TOWNFROMINC: String(townId) });
        const states = resp?.SearchTour_STATES || resp;

        if (states && states.length) {
          const DEFAULT_STATE_ID = "31"; // Китай
          const defaultState =
            states.find((s) => String(s?.id) === DEFAULT_STATE_ID) ||
            states.find((s) => String(s?.stateISO3) === "CHN") ||
            states.find((s) => String(s?.nameAlt).toLowerCase() === "china") ||
            states.find((s) => String(s?.name).toLowerCase() === "китай");

          const fallbackState = states[0];
          const pickedState = defaultState || fallbackState;

          stateSelect.setChoices(
            states.map((s) => ({ value: String(s.id), label: s.name })),
            "value",
            "label",
            true
          );
          stateSelect.setChoiceByValue(String(pickedState.id));
          updateLink({ activeState: String(pickedState.id) });
        }
      }

      townSelect.passedElement.element.addEventListener("choice", async (e) => {
        const townId = e.detail.value;
        updateLink({ activeTown: String(townId), activeState: "" });
        await loadStates(townId);
      });

      stateSelect.passedElement.element.addEventListener("choice", (e) => {
        updateLink({ activeState: String(e.detail.value) });
      });

      submitBtn.addEventListener("click", () => {
        window.open(tourLink, "_blank");
      });

      const dayRange = createDayRange({
        rootEl,
        gridSelector: ".day-grid",
        defaultStartDay: searchParams.nightsFrom,
        defaultEndDay: searchParams.nightsTill,
        onChange: ({ startDay, endDay }) => {
          if (startDay) {
            const nightsTill = endDay || startDay;
            updateLink({ nightsFrom: startDay, nightsTill: nightsTill });
            const nightsValue = rootEl.querySelector(".gtm-nights-select-value");
            if (nightsValue) {
              nightsValue.textContent = formatNightsText(startDay, nightsTill);
            }
          }
        },
      });

      if (dayRange) {
        const state = dayRange.getState();
        if (state.startDay) {
          const nightsTill = state.endDay || state.startDay;
          const nightsValue = rootEl.querySelector(".gtm-nights-select-value");
          if (nightsValue) {
            nightsValue.textContent = formatNightsText(state.startDay, nightsTill);
          }
        }
      }

      peopleCounter({
        rootSelector: '[data-tab="tours"] .gtm-persons-select',
        outputSelector: '[data-tab="tours"] .gtm-people-total',
        maxAdults: 4,
        maxChildren: 3,
        onChange: ({ adults, children, ages }) => {
          const encodedAges = ages.length ? ages.join("%2C") : "";
          updateLink({
            adultsCount: String(adults),
            childCount: String(children),
            childAges: encodedAges,
          });
        },
      });

      const datepick = rootEl.querySelector(".gtm-datepicker");
      if (datepick) {
        const startDate = parseDateYYYYMMDD(searchParams.checkInStart);
        const endDate = parseDateYYYYMMDD(searchParams.checkInEnd);

        let defaultStart, defaultEnd;

        if (startDate) {
          defaultStart = new Date(startDate);
          defaultStart.setDate(defaultStart.getDate() + 2);
        } else {
          defaultStart = new Date();
          defaultStart.setDate(defaultStart.getDate() + 2);
        }

        if (endDate) {
          defaultEnd = new Date(endDate);
          defaultEnd.setDate(defaultEnd.getDate() + 7);
        } else {
          defaultEnd = new Date();
          defaultEnd.setDate(defaultEnd.getDate() + 7);
        }

        if (defaultEnd <= defaultStart) {
          defaultEnd = new Date(defaultStart);
          defaultEnd.setDate(defaultEnd.getDate() + 7);
        }

        const today = new Date();
        today.setHours(0, 0, 0, 0);
        if (defaultStart < today) {
          defaultStart = new Date(today);
          defaultStart.setDate(defaultStart.getDate() + 2);
          defaultEnd = new Date(defaultStart);
          defaultEnd.setDate(defaultEnd.getDate() + 7);
        }

        flatpickr(datepick, {
          mode: "range",
          minDate: "today",
          locale: Russian,
          dateFormat: "d.m",
          defaultDate: [defaultStart, defaultEnd],
          onChange: (selectedDates, dateStr, instance) => {
            const normalizedDates = clampDateRangeToMaxDays(selectedDates, instance);
            if (normalizedDates.length === 2) {
              updateLink({ checkInStart: normalizedDates[0], checkInEnd: normalizedDates[1] });
            }
          },
          onReady: (selectedDates, dateStr, instance) => {
            if (!selectedDates || selectedDates.length !== 2) {
              setTimeout(() => {
                instance.setDate([defaultStart, defaultEnd], true);
              }, 10);
            } else {
              updateLink({ checkInStart: selectedDates[0], checkInEnd: selectedDates[1] });
            }
          },
        });
      }

    await loadTowns();
    await loadStates(searchParams.activeTown);
  }

  async function initHotelsTab() {
    const rootEl = section.querySelector('.gtm-search__item[data-tab="hotels"]');
    if (!rootEl) return;
    dropdown('[data-tab="hotels"] .gtm-nights-select');
    dropdown('[data-tab="hotels"] .gtm-persons-select');

    const stateSelectElement = rootEl.querySelector(".gtm-state-select");
    const submitBtn = rootEl.querySelector(".gtm-item__button");

    const searchParams = {
      STATEFROM: "2",
      activeState: "",
      nightsFrom: 5,
      nightsTill: 10,
      checkInStart: "20251210",
      checkInEnd: "20251219",
      adultsCount: "2",
      childCount: "0",
      childAges: "",
    };

    /* Прошлый поиск в этой вкладке браузера: поиск уводит на другую страницу,
       и форма там должна остаться заполненной. */
    const SAVED_KEY = "bsi-hotels-search";
    let saved = {};
    try {
      saved = JSON.parse(sessionStorage.getItem(SAVED_KEY)) || {};
    } catch (error) {
      saved = {};
    }
    if (saved.dates && saved.dates.checkInStart < formatDateYYYYMMDD(new Date())) saved.dates = null;
    Object.assign(searchParams, saved.dates);

    let hotelLink = "";

    /* Страны, у которых есть наш каталог (bsi_hotels_search_catalogs()).
       Остальные страны поиск открывает в SamoTour. */
    const catalogs = JSON.parse(rootEl.dataset.catalogs || "[]");
    const catalogByValue = new Map();
    const key = (text) => String(text || "").toLowerCase().replace(/ё/g, "е").replace(/[^a-zа-я]/g, "");
    const findCatalog = (state) =>
      catalogs.find(({ slug, names }) =>
        [slug, ...names].some((name) => key(name) === key(state.name) || key(name) === key(state.nameAlt))
      );

    /* Даты в форме стоят всегда. В каталог передаём только выбранные человеком:
       иначе страница отеля откроется на случайный заезд через два дня. */
    let untouched = "";
    const datesKey = () =>
      [searchParams.checkInStart, searchParams.checkInEnd, searchParams.nightsFrom, searchParams.nightsTill].join();

    const catalogLink = ({ url }) => {
      const link = new URL(url);
      if (datesKey() !== untouched) {
        link.searchParams.set("checkin", searchParams.checkInStart.replace(/^(\d{4})(\d{2})(\d{2})$/, "$1-$2-$3"));
        link.searchParams.set("nights", String(searchParams.nightsFrom));
      }
      if (searchParams.adultsCount !== "2") link.searchParams.set("adults", searchParams.adultsCount);
      writeAges(link.searchParams, searchParams.childAges ? searchParams.childAges.split("%2C") : []);
      return link.href;
    };

    function formatDateYYYYMMDD(date) {
      return date.getFullYear() + String(date.getMonth() + 1).padStart(2, "0") + String(date.getDate()).padStart(2, "0");
    }

    function updateLink(params = {}) {
      Object.assign(searchParams, params);

      if (searchParams.checkInStart instanceof Date) {
        searchParams.checkInStart = formatDateYYYYMMDD(searchParams.checkInStart);
      }
      if (searchParams.checkInEnd instanceof Date) {
        searchParams.checkInEnd = formatDateYYYYMMDD(searchParams.checkInEnd);
      }

      hotelLink =
        `https://online.bsigroup.ru/default.php?page=search_hotel` +
        `&STATEFROM=${searchParams.STATEFROM}` +
        `&STATEINC=${searchParams.activeState}` +
        `&CHECKIN_BEG=${searchParams.checkInStart}` +
        `&CHECKIN_END=${searchParams.checkInEnd}` +
        `&NIGHTS_FROM=${searchParams.nightsFrom}` +
        `&NIGHTS_TILL=${searchParams.nightsTill}` +
        `&ADULT=${searchParams.adultsCount}` +
        `&CHILD=${searchParams.childCount}` +
        `&AGES=${searchParams.childAges}` +
        `&DOLOAD=1`;
    }

    updateLink();

    const stateSelect = new Choices(stateSelectElement, {
      searchEnabled: true,
      loadingText: "Загрузка...",
      noResultsText: "Ничего не найдено",
      itemSelectText: "",
      noChoicesText: "",
    });

    async function loadHotelStates() {
      stateSelect.clearChoices();
      stateSelect.clearStore();

      // SamoTour не ответил — остаются страны наших каталогов.
      const resp = await samoAjax("hotel_states", { STATEFROM: searchParams.STATEFROM }).catch(() => null);
      const samoStates = resp?.SearchHotel_STATES || resp;
      const states = (Array.isArray(samoStates) ? samoStates : []).map((state) => ({
        value: String(state.id),
        label: state.name,
        catalog: findCatalog(state),
      }));

      // Каталог есть, а в SamoTour такой страны нет — добавляем её в список.
      catalogs
        .filter((catalog) => !states.some((state) => state.catalog === catalog))
        .forEach((catalog) => states.push({ value: catalog.slug, label: catalog.names[0], catalog }));

      if (!states.length) return;

      states.sort((a, b) => a.label.localeCompare(b.label, "ru"));
      states.forEach(({ value, catalog }) => catalog && catalogByValue.set(value, catalog));

      const findState = (name) =>
        name && states.find(({ label, catalog }) => [label, ...(catalog?.names || [])].some((item) => key(item) === key(name)));
      const picked = findState(rootEl.dataset.country) || findState(saved.country) || findState("Китай") || states[0];
      stateSelect.setChoices(states.map(({ value, label }) => ({ value, label })), "value", "label", true);
      stateSelect.setChoiceByValue(picked.value);
      updateLink({ activeState: picked.value });
    }

    stateSelect.passedElement.element.addEventListener("choice", (e) => {
      updateLink({ activeState: String(e.detail.value) });
    });

    submitBtn.addEventListener("click", () => {
      const { checkInStart, checkInEnd, nightsFrom, nightsTill, adultsCount, childAges } = searchParams;
      try {
        sessionStorage.setItem(
          SAVED_KEY,
          JSON.stringify({
            country: stateSelect.getValue()?.label || "",
            dates: datesKey() !== untouched ? { checkInStart, checkInEnd, nightsFrom, nightsTill } : null,
            adults: Number(adultsCount),
            ages: childAges ? childAges.split("%2C").map(Number) : [],
          })
        );
      } catch (error) {
        // Хранилище закрыто настройками браузера — форма откроется с обычными значениями.
      }

      const catalog = catalogByValue.get(searchParams.activeState);
      window.location.href = catalog ? catalogLink(catalog) : hotelLink;
    });

    const dayRange = createDayRange({
      rootEl,
      gridSelector: ".day-grid",
      defaultStartDay: searchParams.nightsFrom,
      defaultEndDay: searchParams.nightsTill,
      onChange: ({ startDay, endDay }) => {
        if (startDay) {
          const nightsTill = endDay || startDay;
          updateLink({ nightsFrom: startDay, nightsTill: nightsTill });
          const nightsValue = rootEl.querySelector(".gtm-nights-select-value");
          if (nightsValue) {
            nightsValue.textContent = formatNightsText(startDay, nightsTill);
          }
        }
      },
    });

    if (dayRange) {
      const state = dayRange.getState();
      if (state.startDay) {
        const nightsTill = state.endDay || state.startDay;
        const nightsValue = rootEl.querySelector(".gtm-nights-select-value");
        if (nightsValue) {
          nightsValue.textContent = formatNightsText(state.startDay, nightsTill);
        }
      }
    }

    peopleCounter({
      rootSelector: '[data-tab="hotels"] .gtm-persons-select',
      outputSelector: '[data-tab="hotels"] .gtm-people-total',
      maxAdults: 4,
      maxChildren: 3,
      initial: saved.adults ? { adults: saved.adults, children: saved.ages.length, ages: saved.ages } : null,
      onChange: ({ adults, children, ages }) => {
        const encodedAges = ages.length ? ages.join("%2C") : "";
        updateLink({
          adultsCount: String(adults),
          childCount: String(children),
          childAges: encodedAges,
        });
      },
    });

    const datepick = rootEl.querySelector(".gtm-datepicker");
    if (datepick) {
      const startDate = parseDateYYYYMMDD(searchParams.checkInStart);
      const endDate = parseDateYYYYMMDD(searchParams.checkInEnd);

      let defaultStart, defaultEnd;

      if (startDate) {
        defaultStart = new Date(startDate);
        defaultStart.setDate(defaultStart.getDate() + 2);
      } else {
        defaultStart = new Date();
        defaultStart.setDate(defaultStart.getDate() + 2);
      }

      if (endDate) {
        defaultEnd = new Date(endDate);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      } else {
        defaultEnd = new Date();
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      if (defaultEnd <= defaultStart) {
        defaultEnd = new Date(defaultStart);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      const today = new Date();
      today.setHours(0, 0, 0, 0);
      if (defaultStart < today) {
        defaultStart = new Date(today);
        defaultStart.setDate(defaultStart.getDate() + 2);
        defaultEnd = new Date(defaultStart);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      if (saved.dates) {
        defaultStart = startDate;
        defaultEnd = endDate;
      }

      const fp = flatpickr(datepick, {
        mode: "range",
        minDate: "today",
        locale: Russian,
        dateFormat: "d.m",
        defaultDate: [defaultStart, defaultEnd],
        onChange: (selectedDates, dateStr, instance) => {
          const normalizedDates = clampDateRangeToMaxDays(selectedDates, instance);
          if (normalizedDates.length === 2) {
            updateLink({ checkInStart: normalizedDates[0], checkInEnd: normalizedDates[1] });
          }
        },
        onReady: (selectedDates, dateStr, instance) => {
          if (!selectedDates || selectedDates.length !== 2) {
            setTimeout(() => {
              instance.setDate([defaultStart, defaultEnd], true);
            }, 10);
          } else {
            updateLink({ checkInStart: selectedDates[0], checkInEnd: selectedDates[1] });
          }
        },
      });
    }

    untouched = saved.dates ? "" : datesKey();
    await loadHotelStates();
  }

  async function initExcursionsTab() {
    const rootEl = section.querySelector('.gtm-search__item[data-tab="excursions"]');
    if (!rootEl) return;
    dropdown('[data-tab="excursions"] .gtm-persons-select');

    const stateSelectElement = rootEl.querySelector(".gtm-state-select");
    const toursSelectElement = rootEl.querySelector(".gtm-tours-select");
    const submitBtn = rootEl.querySelector(".gtm-item__button");

    const searchParams = {
      activeState: "",
      tours: "",
      checkInStart: "20251210",
      checkInEnd: "20251219",
      adultsCount: "2",
      childCount: "0",
      childAges: "",
    };

    let excursionLink = "";

    function formatDateYYYYMMDD(date) {
      return date.getFullYear() + String(date.getMonth() + 1).padStart(2, "0") + String(date.getDate()).padStart(2, "0");
    }

    function updateLink(params = {}) {
      Object.assign(searchParams, params);

      if (searchParams.checkInStart instanceof Date) {
        searchParams.checkInStart = formatDateYYYYMMDD(searchParams.checkInStart);
      }
      if (searchParams.checkInEnd instanceof Date) {
        searchParams.checkInEnd = formatDateYYYYMMDD(searchParams.checkInEnd);
      }

      const paramsArray = [];
      paramsArray.push(`TOWNFROMINC=1`);
      if (searchParams.activeState) paramsArray.push(`STATEINC=${searchParams.activeState}`);
      if (searchParams.tours) paramsArray.push(`TOURS=${searchParams.tours}`);
      if (searchParams.checkInStart) paramsArray.push(`CHECKIN_BEG=${searchParams.checkInStart}`);
      if (searchParams.checkInEnd) paramsArray.push(`CHECKIN_END=${searchParams.checkInEnd}`);
      if (searchParams.adultsCount) paramsArray.push(`ADULT=${searchParams.adultsCount}`);
      paramsArray.push(`CURRENCY=1`);
      if (searchParams.childCount) paramsArray.push(`CHILD=${searchParams.childCount}`);
      paramsArray.push(`TOWNS_ANY=1`);
      paramsArray.push(`STARS_ANY=1`);
      paramsArray.push(`HOTELS_ANY=1`);
      paramsArray.push(`MEALS_ANY=1`);
      paramsArray.push(`ROOMS_ANY=1`);
      paramsArray.push(`FREIGHT=1`);
      paramsArray.push(`PRICEPAGE=1`);
      paramsArray.push(`DOLOAD=1`);

      excursionLink = `https://online.bsigroup.ru/search_excursion?${paramsArray.join("&")}`;
    }

    updateLink();

    const stateSelect = new Choices(stateSelectElement, {
      searchEnabled: true,
      loadingText: "Загрузка...",
      noResultsText: "Ничего не найдено",
      itemSelectText: "",
      noChoicesText: "",
    });

    const toursSelect = new Choices(toursSelectElement, {
      searchEnabled: true,
      loadingText: "Загрузка...",
      noResultsText: "Ничего не найдено",
      itemSelectText: "",
      noChoicesText: "",
    });

    async function loadStates() {
      stateSelect.clearChoices();
      stateSelect.clearStore();

      const resp = await samoAjax("excursion_states", { TOWNFROMINC: 1 });
      const states = resp?.SearchExcursion_STATES || resp;

      if (states && states.length) {
        const DEFAULT_STATE_ID = "31"; // Китай
        const defaultState =
          states.find((s) => String(s?.id) === DEFAULT_STATE_ID) ||
          states.find((s) => String(s?.stateISO3) === "CHN") ||
          states.find((s) => String(s?.nameAlt).toLowerCase() === "china") ||
          states.find((s) => String(s?.name).toLowerCase() === "китай");

        const fallbackState = states[0];
        const pickedState = defaultState || fallbackState;

        stateSelect.setChoices(
          states.map((s) => ({ value: String(s.id), label: s.name })),
          "value",
          "label",
          true
        );

        stateSelect.setChoiceByValue(String(pickedState.id));
        updateLink({ activeState: String(pickedState.id), tours: "" });
        await loadTours(String(pickedState.id));
      }
    }

    async function loadTours(stateId) {
      toursSelect.clearChoices();
      toursSelect.clearStore();

      if (!stateId) {
        return;
      }

      const resp = await samoAjax("excursion_tours", { TOWNFROMINC: 1, STATEINC: stateId });
      const tours = resp?.SearchExcursion_TOURS || resp || [];

      if (tours.length) {
        toursSelect.setChoices(
          tours.map((t) => ({ value: String(t.id), label: t.name || t.title || String(t.id) })),
          "value",
          "label",
          true
        );
        if (tours.length === 1) {
          toursSelect.setChoiceByValue(String(tours[0].id));
          updateLink({ tours: String(tours[0].id) });
        }
      }
    }

    stateSelect.passedElement.element.addEventListener("choice", async (e) => {
      const stateId = e.detail.value;
      updateLink({ activeState: String(stateId), tours: "" });
      await loadTours(stateId);
    });

    toursSelect.passedElement.element.addEventListener("choice", (e) => {
      updateLink({ tours: String(e.detail.value) });
    });

    submitBtn.addEventListener("click", () => {
      window.open(excursionLink, "_blank");
    });

    peopleCounter({
      rootSelector: '[data-tab="excursions"] .gtm-persons-select',
      outputSelector: '[data-tab="excursions"] .gtm-people-total',
      maxAdults: 4,
      maxChildren: 3,
      onChange: ({ adults, children, ages }) => {
        const encodedAges = ages.length ? ages.join("%2C") : "";
        updateLink({
          adultsCount: String(adults),
          childCount: String(children),
          childAges: encodedAges,
        });
      },
    });

    const datepick = rootEl.querySelector(".gtm-datepicker");
    if (datepick) {
      const startDate = parseDateYYYYMMDD(searchParams.checkInStart);
      const endDate = parseDateYYYYMMDD(searchParams.checkInEnd);

      let defaultStart, defaultEnd;

      if (startDate) {
        defaultStart = new Date(startDate);
        defaultStart.setDate(defaultStart.getDate() + 2);
      } else {
        defaultStart = new Date();
        defaultStart.setDate(defaultStart.getDate() + 2);
      }

      if (endDate) {
        defaultEnd = new Date(endDate);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      } else {
        defaultEnd = new Date();
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      if (defaultEnd <= defaultStart) {
        defaultEnd = new Date(defaultStart);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      const today = new Date();
      today.setHours(0, 0, 0, 0);
      if (defaultStart < today) {
        defaultStart = new Date(today);
        defaultStart.setDate(defaultStart.getDate() + 2);
        defaultEnd = new Date(defaultStart);
        defaultEnd.setDate(defaultEnd.getDate() + 7);
      }

      const fp = flatpickr(datepick, {
        mode: "range",
        minDate: "today",
        locale: Russian,
        dateFormat: "d.m",
        defaultDate: [defaultStart, defaultEnd],
        onChange: (selectedDates, dateStr, instance) => {
          const normalizedDates = clampDateRangeToMaxDays(selectedDates, instance);
          if (normalizedDates.length === 2) {
            updateLink({ checkInStart: normalizedDates[0], checkInEnd: normalizedDates[1] });
          }
        },
        onReady: (selectedDates, dateStr, instance) => {
          if (!selectedDates || selectedDates.length !== 2) {
            setTimeout(() => {
              instance.setDate([defaultStart, defaultEnd], true);
            }, 10);
          } else {
            updateLink({ checkInStart: selectedDates[0], checkInEnd: selectedDates[1] });
          }
        },
      });
    }

    await loadStates();
  }

  const activeIndex = tabPanels.findIndex((p) => p.classList.contains("active"));
  setActiveTab(activeIndex >= 0 ? activeIndex : 0);
};
