import { Swiper } from "swiper/bundle";
import flatpickr from "flatpickr";
import { Russian } from "flatpickr/dist/l10n/ru.js";

/* Страница «Отели» (/hotels/): ряды-слайдеры и строка поиска.
   Такой же ряд стоит на главной — «Рекомендованные отели». */

const escapeHtml = (value) =>
  String(value).replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);

const iso = (date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;

/** Ряды подборок: Swiper, стрелки прячутся, если всё влезло. */
const initRows = () => {
  document.querySelectorAll(".js-hotels-row").forEach((row) => {
    const slider = row.querySelector(".js-hotels-row-slider");
    const arrows = row.querySelector(".hotels-row__arrows");
    if (!slider) return;

    const swiper = new Swiper(slider, {
      spaceBetween: 8,
      watchOverflow: true,
      slidesPerView: 1.6,
      navigation: {
        prevEl: row.querySelector(".js-hotels-row-prev"),
        nextEl: row.querySelector(".js-hotels-row-next"),
      },
      breakpoints: {
        769: { slidesPerView: 3 },
        1200: { slidesPerView: 4 },
      },
    });

    const sync = () => arrows?.classList.toggle("is-locked", swiper.isLocked);
    swiper.on("lock unlock resize", sync);
    sync();

    // Табы стран: лишние карточки прячем, ряд начинается сначала.
    const tabs = Array.from(row.querySelectorAll(".js-hotels-row-tab"));
    tabs.forEach((tab) =>
      tab.addEventListener("click", () => {
        const { country } = tab.dataset;
        tabs.forEach((item) => item.classList.toggle("active", item === tab));
        slider.querySelectorAll(".hotels-row__slide").forEach((slide) => {
          slide.hidden = country !== "" && slide.dataset.country !== country;
        });
        swiper.update();
        swiper.slideTo(0, 0);
        sync();
      })
    );
  });
};

/**
 * Поиск: подсказки по направлениям (список на странице) и по отелям
 * (сервер, по мере ввода). Выбор отеля ведёт на его страницу с датами,
 * направления — в каталог курорта или страны.
 */
const initSearch = () => {
  const form = document.querySelector(".js-hotels-search");
  if (!form) return;

  const input = form.querySelector(".js-hotels-search-q");
  const box = form.querySelector(".js-hotels-search-suggest");
  const datesInput = form.querySelector(".js-hotels-search-dates");
  const directions = JSON.parse(form.dataset.directions || "[]");

  let options = [];
  let active = -1;
  let picked = null;
  let request = 0;
  let timer = 0;
  let range = [];

  const picker = flatpickr(datesInput, {
    locale: Russian,
    mode: "range",
    minDate: "today",
    showMonths: window.innerWidth > 768 ? 2 : 1,
    dateFormat: "j M",
    onChange: (dates) => {
      range = dates;
    },
  });

  const render = (loading = false) => {
    if (!options.length && !loading) {
      box.innerHTML = input.value.trim().length >= 2 ? '<div class="hotels-search__empty">Ничего не нашли</div>' : "";
      box.hidden = input.value.trim().length < 2;
      return;
    }
    box.innerHTML =
      options
        .map(
          (item, index) => `<button type="button" class="hotels-search__option${index === active ? " is-active" : ""}" data-index="${index}">
            <span>${escapeHtml(item.name)}</span><span class="hotels-search__option-note">${escapeHtml(item.note)}</span>
          </button>`
        )
        .join("") + (loading ? '<div class="hotels-search__empty">Ищем отели…</div>' : "");
    box.hidden = false;
  };

  const choose = (item) => {
    picked = item;
    input.value = item.name;
    box.hidden = true;
  };

  const search = () => {
    const query = input.value.trim().toLowerCase();
    picked = null;
    active = -1;
    if (query.length < 2) {
      options = [];
      box.hidden = true;
      return;
    }

    const local = directions.filter((item) => item.name.toLowerCase().includes(query)).slice(0, 4);
    options = local;
    render(true);

    const id = ++request;
    window.clearTimeout(timer);
    timer = window.setTimeout(async () => {
      try {
        const response = await fetch(`${form.dataset.ajax}?action=bsi_hotels_landing_suggest&q=${encodeURIComponent(query)}`);
        const json = await response.json();
        if (id !== request) return;
        options = local.concat(json?.data?.hotels || []);
      } catch (error) {
        if (id !== request) return;
        options = local;
      }
      render();
    }, 250);
  };

  input.addEventListener("input", search);
  input.addEventListener("keydown", (event) => {
    if (box.hidden || !options.length) return;
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      event.preventDefault();
      active = (active + (event.key === "ArrowDown" ? 1 : -1) + options.length) % options.length;
      render();
    } else if (event.key === "Enter" && active >= 0) {
      event.preventDefault();
      choose(options[active]);
    } else if (event.key === "Escape") {
      box.hidden = true;
    }
  });

  box.addEventListener("mousedown", (event) => {
    const option = event.target.closest(".hotels-search__option");
    if (!option) return;
    event.preventDefault();
    choose(options[Number(option.dataset.index)]);
  });

  input.addEventListener("blur", () => window.setTimeout(() => (box.hidden = true), 100));

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    const target = picked || options[0];
    if (!target) {
      input.focus();
      return;
    }

    const url = new URL(target.url, window.location.href);
    // Даты понимает страница отеля; каталог их пока не принимает.
    if (range.length === 2 && !/\/hotel\/(kurort\/[^/]+\/)?$/.test(url.pathname)) {
      const nights = Math.round((range[1] - range[0]) / 86400000);
      if (nights >= 1 && nights <= 21) {
        url.searchParams.set("checkin", iso(range[0]));
        url.searchParams.set("nights", String(nights));
      }
    }
    window.location.href = url.toString();
  });

  return picker;
};

export const initHotelsLanding = () => {
  initRows();
  initSearch();
};
