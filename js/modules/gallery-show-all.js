/**
 * Кнопка «Все N фото» поверх мозаики (template-parts/sections/gallery.php, show_all):
 * открывает альбом с первого снимка.
 */
export const initGalleryShowAll = () => {
  document.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-gallery-all]");
    btn?.closest(".ui-gallery")?.querySelector("[data-fancybox]")?.click();
  });
};
