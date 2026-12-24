/**
 * Рейтинг и отзывы Tripadvisor на странице отеля из хаба.
 *
 * Каждый вызов TripAdvisor хаб оплачивает: рейтинг — 1 единица, отзывы —
 * ещё 1 (сколько бы их ни было). Поэтому:
 *   1. при загрузке — только виджет в шапке под ценой (1 единица): оценка,
 *      столбики, категории;
 *   2. отзывы (5 последних) — когда секция #hotel-reviews подъезжает
 *      к экрану или по «Читать отзывы» в виджете (2 единицы);
 *   3. переключатель языка ru ↔ en. Загруженное запоминаем: второй раз
 *      за тот же язык не платим.
 *
 * Пока ждём ответа — скелетоны из разметки. Пустой ответ — отель не привязан
 * к TripAdvisor: виджет, секцию и пункт навигации убираем.
 * Сервер — inc/requests/ajax-hotels-api-tripadvisor.php.
 */

const ajaxUrl = () => window.ajax?.url || window.ajaxurl || "/wp-admin/admin-ajax.php";

const request = async (hotel, withReviews, lang = "ru") => {
  const body = new FormData();
  body.append("action", "bsi_hotels_api_tripadvisor");
  body.append("hotel", hotel);
  body.append("lang", lang);
  if (withReviews) {
    body.append("reviews", "1");
  }

  try {
    const response = await fetch(ajaxUrl(), { method: "POST", body, credentials: "same-origin" });
    const json = await response.json();
    return json?.success ? json.data || {} : {};
  } catch (e) {
    // Блок необязательный: без него страница отеля полная.
    return {};
  }
};

const initReviews = (section, hotel) => {
  const body = section.querySelector(".js-hotel-tripadvisor-reviews");
  const langs = [...section.querySelectorAll(".js-hotel-tripadvisor-lang")];
  if (!body) {
    return () => {};
  }

  const cache = {};
  let current = "";
  let busy = false;

  const show = async (lang) => {
    if (busy || lang === current) {
      return;
    }

    langs.forEach((button) => button.classList.toggle("is-active", button.dataset.lang === lang));

    if (cache[lang]) {
      body.innerHTML = cache[lang];
      current = lang;
      return;
    }

    busy = true;
    // Первую загрузку показывает скелетон из разметки, спиннер нужен только при смене языка.
    if (current) body.classList.add("is-loading");

    const data = await request(hotel, true, lang);
    const html = (data.reviews || "").trim();

    busy = false;
    body.classList.remove("is-loading");

    if (html) {
      cache[lang] = html;
      body.innerHTML = html;
      current = lang;
    } else if (!current) {
      body.innerHTML = '<p class="hp-reviews__empty">Не удалось загрузить отзывы. Обновите страницу.</p>';
    }
  };

  langs.forEach((button) => button.addEventListener("click", () => show(button.dataset.lang || "ru")));

  // «Читать полностью»: длинный отзыв раскрываем на месте.
  body.addEventListener("click", (event) => {
    const button = event.target.closest(".js-hotel-review-expand");
    if (!button) {
      return;
    }
    button.closest(".hp-review")?.querySelector(".js-hotel-review-text")?.classList.add("is-open");
    button.remove();
  });

  // Отзывы — когда секция подъезжает к экрану: до неё долистывают не все.
  if ("IntersectionObserver" in window) {
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          observer.disconnect();
          show("ru");
        }
      },
      { rootMargin: "400px 0px" }
    );
    observer.observe(section);
  }

  return () => show(current || "ru");
};

export const initHotelTripadvisor = async () => {
  const section = document.querySelector(".js-hotel-tripadvisor");
  const widget = document.querySelector(".js-hotel-tripadvisor-widget");
  if (!widget) {
    return;
  }

  const hotel = widget.dataset.hotel || "";
  const data = await request(hotel, false);
  const html = (data.widget || "").trim();

  // Отель не привязан к Tripadvisor — убираем скелетоны вместе с блоками.
  if (!html) {
    widget.remove();
    section?.remove();
    document.querySelector('.hp-nav a[href="#hotel-reviews"]')?.closest("li")?.remove();
    return;
  }

  widget.innerHTML = html;

  // Секция отзывов может быть скрыта (BSI_HOTEL_REVIEWS_ENABLED) — тогда только оценка.
  if (!section) return;

  const loadReviews = initReviews(section, hotel);

  widget.querySelectorAll(".js-hotel-tripadvisor-read").forEach((link) =>
    link.addEventListener("click", (event) => {
      event.preventDefault();
      section.scrollIntoView({ behavior: "smooth", block: "start" });
      loadReviews();
    })
  );
};
