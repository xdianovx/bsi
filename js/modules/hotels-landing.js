import { Swiper } from "swiper/bundle";

/* Ряды отелей хаба: страница «Отели» (/hotels/) и «Рекомендованные отели»
   на главной. */

/** Ряды подборок: Swiper, стрелки прячутся, если всё влезло. */
const initRows = () => {
  document.querySelectorAll(".js-hotels-row").forEach((row) => {
    const slider = row.querySelector(".js-hotels-row-slider");
    const arrows = row.querySelector(".hotels-row__arrows");
    if (!slider) return;

    // Страница «Отели»: ширину карточки задаёт CSS, шесть в ряд.
    const layout =
      "compact" in row.dataset
        ? { slidesPerView: "auto", spaceBetween: 16, breakpoints: { 769: { spaceBetween: 24 } } }
        : { slidesPerView: 1.6, spaceBetween: 8, breakpoints: { 769: { slidesPerView: 3 }, 1200: { slidesPerView: 4 } } };

    const swiper = new Swiper(slider, {
      ...layout,
      watchOverflow: true,
      navigation: {
        prevEl: row.querySelector(".js-hotels-row-prev"),
        nextEl: row.querySelector(".js-hotels-row-next"),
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

export const initHotelsLanding = () => {
  initRows();
};
