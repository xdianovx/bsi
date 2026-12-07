/**
 * Поиск в шапке на мобилке (макет Figma 2255:21).
 *
 * Форма занимала весь первый экран, поэтому по умолчанию она свёрнута в строку
 * с выбранными параметрами: «Москва → Китай», ниже даты, ночи и туристы.
 * По нажатию форма раскрывается на месте.
 *
 * На всех ширинах поля получают подписи сверху (новый вид формы). Сворачивание —
 * только на мобилке, его делает CSS по классу is-expanded.
 *
 * Логику поиска (gtm-search.js) модуль не трогает: оборачивает поля в подписи
 * и читает их значения. Оборачивать нужно до инициализации Choices, поэтому
 * вызывается раньше gtmSearch().
 */

// Подписи полей по вкладкам, в порядке полей в разметке. half — поле в половину ширины.
const LABELS = {
  tours: [["Откуда"], ["Куда"], ["Даты вылета"], ["Ночей", true], ["Туристы", true]],
  hotels: [["Куда"], ["Даты заезда"], ["Ночей", true], ["Туристы", true]],
  excursions: [["Страна"], ["Тур"], ["Даты"], ["Туристы"]],
};

const TITLES = { tours: "Поиск туров", hotels: "Поиск отелей", excursions: "Экскурсионные туры" };

function wrapFields(section) {
  section.querySelectorAll(".gtm-search__item[data-tab]").forEach((item) => {
    const labels = LABELS[item.dataset.tab];
    const wrap = item.querySelector(".gtm-search__wrap");
    if (!labels || !wrap) return;

    [...wrap.children].forEach((field, i) => {
      const [text, half] = labels[i] || [];
      if (!text) return;

      const box = document.createElement("div");
      box.className = "gtm-search__field" + (half ? " gtm-search__field--half" : "");
      const label = document.createElement("span");
      label.className = "gtm-search__label";
      label.textContent = text;

      wrap.insertBefore(box, field);
      box.append(label, field);
    });
  });
}

function selectedText(root, selector) {
  const select = root.querySelector(selector);
  return select?.selectedOptions?.[0]?.textContent.trim() || "";
}

function shortDates(value) {
  // «09.12.2026 — 16.12.2026» → «09.12 – 16.12»
  const dates = value.match(/\d{2}\.\d{2}/g);
  if (!dates) return value.trim();
  return dates.length > 1 ? `${dates[0]} – ${dates[1]}` : dates[0];
}

function readSummary(section) {
  const item = section.querySelector(".gtm-search__item.active");
  if (!item) return null;

  const tab = item.dataset.tab;
  const from = tab === "tours" ? selectedText(item, ".gtm-town-select") : "";
  const to = selectedText(item, ".gtm-state-select");
  const title = [from, to].filter(Boolean).join(" → ") || TITLES[tab] || "Поиск";

  const nights = (item.querySelector(".gtm-nights-select-value")?.textContent || "").match(/\d+\s*-\s*\d+|\d+/);
  const meta = [
    shortDates(item.querySelector(".gtm-datepicker")?.value || ""),
    nights ? `${nights[0].replace(/\s*-\s*/, "–")} ночей` : "",
    (item.querySelector(".gtm-people-total")?.textContent || "").trim(),
  ].filter(Boolean);

  return { tab, title, meta: meta.join(" · ") };
}

export function initGtmSearchMobile() {
  const section = document.querySelector(".gtm-search__section");
  if (!section) return;

  wrapFields(section);

  const titleEl = section.querySelector(".js-gtm-summary-title");
  const metaEl = section.querySelector(".js-gtm-summary-meta");
  const headEl = section.querySelector(".js-gtm-head-title");

  let frame = 0;
  const render = () => {
    frame = 0;
    const data = readSummary(section);
    if (!data) return;
    titleEl.textContent = data.title;
    if (data.meta) metaEl.textContent = data.meta;
    headEl.textContent = TITLES[data.tab] || "Поиск";
  };
  const schedule = () => {
    if (!frame) frame = requestAnimationFrame(render);
  };

  // Строка видна только на мобилке, но держим её в актуальном виде всегда:
  // при повороте экрана она уже заполнена.
  // Значения подгружаются из SamoTour асинхронно и меняются пользователем:
  // следим за формой и перерисовываем строку.
  const content = section.querySelector(".tab-content");
  new MutationObserver(schedule).observe(content, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ["class", "value"] });
  content.addEventListener("change", schedule);
  content.addEventListener("input", schedule);
  section.querySelectorAll(".gtm-search__tab-btn[data-tab]").forEach((btn) => btn.addEventListener("click", schedule));

  section.querySelector(".js-gtm-summary")?.addEventListener("click", () => section.classList.add("is-expanded"));
  section.querySelector(".js-gtm-collapse")?.addEventListener("click", () => {
    render();
    section.classList.remove("is-expanded");
  });

  schedule();
}
