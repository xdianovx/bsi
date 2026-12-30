import Choices from "choices.js";
import flatpickr from "flatpickr";
import { Russian } from "flatpickr/dist/l10n/ru.js";
import { dropdown } from "../forms/dropdown.js";
import { displayTourPrices } from "../services/priceLoader.js";
import { sortLabel } from "../services/sort-label.js";

const CHOICES_RU = {
  itemSelectText: "",

  loadingText: "Загрузка...",
  noResultsText: "Ничего не найдено",
  noChoicesText: "Нет вариантов",

  addItemText: (value) => `Нажмите Enter, чтобы добавить «${value}»`,
  maxItemText: (maxItemCount) => `Можно выбрать максимум: ${maxItemCount}`,

  searchPlaceholderValue: "Поиск...",
};

export const initCountryToursFilters = () => {
  const root = document.querySelector("[data-tours-filter]");
  if (!root) return;

  const list = document.querySelector("[data-tours-list]");
  const count = document.querySelector("[data-tours-count]");
  const pagination = document.querySelector("[data-tours-pagination]");
  if (!list) return;

  const countryId = parseInt(root.getAttribute("data-country-id") || "0", 10);
  if (!countryId) return;

  const ajaxUrl = window.ajax?.url || window.ajaxurl;
  if (!ajaxUrl) return;

  const regionSelect = root.querySelector('select[name="region"]');
  const resortSelect = root.querySelector('select[name="resort"]');
  const typeButtons = [...root.querySelectorAll("[data-tour-type]")];
  const form = root.querySelector("[data-tours-form]");
  const moreBtn = root.querySelector("[data-tours-more]");
  const filtersLabel = root.querySelector("[data-tours-filters-label]");
  const sortContainer = root.querySelector('.country-tours__sort');
  const sortTextEl = sortContainer?.querySelector('.country-tours__sort-text');
  const dateRangeInput = root.querySelector('input[name="date_range"]');
  const dateFromInput = root.querySelector('input[name="date_from"]');
  const dateToInput = root.querySelector('input[name="date_to"]');

  const setLoading = (on) => list.classList.toggle("is-loading", !!on);

  // Загружаем цены для карточек, отрендеренных сервером при начальной загрузке
  displayTourPrices(list);

  let currentPage = 1;
  let currentSortValue = 'price_asc';
  let currentType = "";
  let datePicker = null;
  // Номер последнего запроса: ответ на устаревший фильтр не должен затереть свежий.
  let requestId = 0;

  // Страница, с которой открыли каталог (/tours/page/2/)
  const openedPage = window.location.pathname.match(/\/page\/(\d+)/);
  if (openedPage) currentPage = parseInt(openedPage[1], 10) || 1;

  const setType = (value) => {
    currentType = String(value || "");
    typeButtons.forEach((btn) => btn.classList.toggle("is-active", btn.dataset.tourType === currentType));
  };

  // «Фильтры · 2» на мобильной кнопке
  const updateFiltersLabel = () => {
    if (!filtersLabel) return;
    const active = [regionSelect?.value, resortSelect?.value, currentType, dateFromInput?.value].filter(Boolean).length;
    filtersLabel.textContent = active ? `Фильтры · ${active}` : "Фильтры";
  };

  /**
   * @param {number} page
   * @param {{append?: boolean}} [options] append — «Показать ещё»: карточки добавляются к списку
   */
  const loadTours = async (page = 1, { append = false } = {}) => {
    const current = ++requestId;
    setLoading(true);
    updateFiltersLabel();

    try {
      const body = new URLSearchParams();
      body.set("action", "country_tours_filter");
      body.set("country_id", String(countryId));
      body.set("paged", String(page));
      body.set("sort", currentSortValue);

      const regionId = regionSelect ? regionSelect.value || "" : "";
      if (regionId) body.set("region", regionId);

      const resortVal = resortSelect ? resortSelect.value || "" : "";
      if (resortVal) body.set("resort", resortVal);
      if (currentType) body.set("tour_type", currentType);

      if (dateFromInput?.value) body.set("date_from", dateFromInput.value);
      if (dateToInput?.value) body.set("date_to", dateToInput.value);

      const res = await fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
        credentials: "same-origin",
      });

      const json = await res.json();
      if (!json || !json.success) throw new Error("AJAX error");

      if (current !== requestId) return;

      currentPage = page;
      if (append) list.insertAdjacentHTML("beforeend", json.data.html || "");
      else list.innerHTML = json.data.html || "";

      if (count) count.textContent = json.data.total ? json.data.count_text || "" : "";
      if (moreBtn) {
        moreBtn.textContent = json.data.more_text || "";
        moreBtn.hidden = !json.data.more_text;
      }

      // Обновляем пагинацию
      if (pagination) {
        if (json.data.pagination) {
          pagination.innerHTML = json.data.pagination;
          pagination.style.display = "";
          initPaginationHandlers();
        } else {
          pagination.innerHTML = "";
          pagination.style.display = "none";
        }
      }

      // Загружаем цены для туров после отображения карточек
      await displayTourPrices(list);
      
    } catch (e) {
      // Error handling without console output
    } finally {
      if (current === requestId) setLoading(false);
    }
  };

  const initPaginationHandlers = () => {
    if (!pagination) return;

    const paginationLinks = pagination.querySelectorAll("a");
    paginationLinks.forEach((link) => {
      // Удаляем старые обработчики, если они есть
      const newLink = link.cloneNode(true);
      link.parentNode.replaceChild(newLink, link);

      newLink.addEventListener("click", (e) => {
        e.preventDefault();
        const href = newLink.getAttribute("href");
        if (!href) return;

        let page = 1;
        // Проверяем формат ?paged=2
        const pageMatch = href.match(/[?&]paged=(\d+)/);
        if (pageMatch) {
          page = parseInt(pageMatch[1], 10);
        } else {
          // Проверяем формат /page/2/
          const pageMatch2 = href.match(/\/page\/(\d+)\//);
          if (pageMatch2) {
            page = parseInt(pageMatch2[1], 10);
          }
        }

        if (page > 0) {
          loadTours(page);

          // Прокрутка к началу списка туров
          if (list) {
            list.scrollIntoView({ behavior: "smooth", block: "start" });
          }
        }
      });
    });
  };

  // region (single)
  const regionChoice = regionSelect
    ? new Choices(regionSelect, {
        ...CHOICES_RU,
        searchEnabled: true,
        shouldSort: false,
      })
    : null;

  // resorts (single)
  const resortChoice = resortSelect
    ? new Choices(resortSelect, {
        ...CHOICES_RU,
        searchEnabled: true,
        shouldSort: false,
      })
    : null;

  const loadResorts = async () => {
    if (!resortChoice) return;

    const regionId = regionSelect ? regionSelect.value || "" : "";

    try {
      const body = new URLSearchParams();
      body.set("action", "country_tours_resorts");
      body.set("country_id", String(countryId));
      body.set("region", String(regionId));

      const res = await fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
        credentials: "same-origin",
      });

      const json = await res.json();
      if (!json || !json.success) throw new Error("AJAX error");

      resortChoice.clearStore();
      resortChoice.setChoices(
        [{ value: "", label: "Все курорты", selected: true }].concat(
          (json.data.items || []).map((it) => ({ value: String(it.id), label: it.text }))
        ),
        "value",
        "label",
        true
      );
    } catch (e) {
      // Error handling without console output
    }
  };

  const applyFromUrl = async () => {
    const params = new URLSearchParams(window.location.search);

    const region = params.get("region") ? String(params.get("region")) : "";
    const resort = params.get("resort") ? String(params.get("resort")) : "";
    const type = params.get("tour_type") ? String(params.get("tour_type")) : "";
    const urlPage = params.get("paged") ? parseInt(params.get("paged"), 10) : 1;
    const pageFromUrl = urlPage > 0 ? urlPage : 1;

    if (region && regionChoice) {
      regionChoice.setChoiceByValue(region);
    } else if (region && regionSelect) {
      regionSelect.value = region;
    }

    // если регион есть — сначала обновим список курортов под регион
    if (region) {
      await loadResorts();
    }

    if (resort && resortChoice) {
      resortChoice.setChoiceByValue(resort);
    } else if (resort && resortSelect) {
      resortSelect.value = resort;
    }

    if (type) setType(type);

    // если в URL есть фильтры — применяем их сразу с учетом пагинации
    if (region || resort || type) {
      await loadTours(pageFromUrl);
    }
  };

  // Sort dropdown initialization
  if (sortContainer) {
    const sortDropdown = dropdown(sortContainer);
    sortContainer.querySelectorAll('.country-tours__sort-option').forEach(opt => {
      opt.addEventListener('click', e => {
        e.preventDefault();
        currentSortValue = opt.dataset.value;
        if (sortTextEl) sortTextEl.textContent = sortLabel(opt);
        sortContainer.querySelectorAll('.country-tours__sort-option').forEach(o => o.classList.remove('is-active'));
        opt.classList.add('is-active');
        sortDropdown.close();
        loadTours(1);
      });
    });
  }

  // Helper to convert date to ISO format (local timezone safe)
  const toLocalIso = (d) => {
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  };

  // Flatpickr datepicker initialization
  if (dateRangeInput) {
    datePicker = flatpickr(dateRangeInput, {
      mode: 'range',
      locale: { ...Russian, rangeSeparator: " – " },
      dateFormat: 'd.m.Y',
      disableMobile: true,
      minDate: 'today',
      onChange(selectedDates) {
        if (selectedDates.length === 2) {
          dateFromInput.value = toLocalIso(selectedDates[0]);
          dateToInput.value = toLocalIso(selectedDates[1]);
          loadTours(1);
        }
      },
      // Выбрали один день и закрыли календарь — ищем заезд именно на него.
      onClose(selectedDates, _str, picker) {
        if (selectedDates.length === 1) picker.setDate([selectedDates[0], selectedDates[0]], true);
      },
    });
  }

  if (regionSelect) {
    regionSelect.addEventListener("change", async () => {
      await loadResorts();
      await loadTours(1);
    });
  }
  if (resortSelect) resortSelect.addEventListener("change", () => loadTours(1));
  typeButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      if (btn.classList.contains("is-active")) return;
      setType(btn.dataset.tourType);
      loadTours(1);
    });
  });

  if (moreBtn) {
    moreBtn.addEventListener("click", () => loadTours(currentPage + 1, { append: true }));
  }

  const resetFilters = async () => {
    regionChoice?.setChoiceByValue("");
    setType("");
    datePicker?.clear(false);
    if (dateFromInput) dateFromInput.value = "";
    if (dateToInput) dateToInput.value = "";
    await loadResorts();
    await loadTours(1);
  };

  // Кнопка сброса есть и в панели, и в пустой выдаче, которая приходит AJAX-ом
  root.addEventListener("click", (e) => {
    if (e.target.closest("[data-tours-reset]")) resetFilters();
  });

  // Мобилка: панель фильтров на весь экран
  const togglePanel = (open) => {
    form?.classList.toggle("is-open", open);
    document.documentElement.classList.toggle("tours-panel-open", open);
  };
  root.querySelector("[data-tours-panel-open]")?.addEventListener("click", () => togglePanel(true));
  root.querySelectorAll("[data-tours-panel-close]").forEach((btn) => {
    btn.addEventListener("click", () => togglePanel(false));
  });

  // Инициализируем обработчики пагинации при загрузке страницы
  if (pagination) {
    initPaginationHandlers();
  }

  // Перехват кликов по типам туров в сайдбаре (без перезагрузки страницы)
  const countryAside = document.querySelector('[data-country-aside]');
  if (countryAside) {
    countryAside.addEventListener('click', (e) => {
      const link = e.target.closest('[data-sidebar-tour-type]');
      if (!link) return;

      e.preventDefault();

      const typeId = link.getAttribute('data-sidebar-tour-type');

      setType(typeId);

      countryAside.querySelectorAll('[data-sidebar-tour-type]').forEach((el) => el.classList.remove('active'));
      link.classList.add('active');

      loadTours(1);
    });
  }

  // ✅ самое важное: проставляем значения из URL (например, tour_type)
  applyFromUrl();
};
