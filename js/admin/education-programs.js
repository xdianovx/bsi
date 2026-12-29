/**
 * Программы школы: кнопки «Свернуть все» и «Развернуть все» над списком.
 * Само сворачивание строк — штатное, из ACF.
 * Подключение — inc/admin/education-programs.php.
 */
(function ($) {
  if (typeof acf === "undefined") return;

  const child = ($row, name) => $row.find(`> .acf-fields > .acf-field[data-name="${name}"]`);

  // Цена записана только в старом поле — в свёрнутой строке показываем его.
  const pickPrice = ($rows) =>
    $rows.each(function () {
      const $row = $(this);
      const old = !child($row, "program_price_per_week_original").find("input").val()
        && Boolean(child($row, "program_price_per_week").find("input").val());
      child($row, "program_price_per_week").toggleClass("-collapsed-target", old);
      child($row, "program_price_per_week_original").toggleClass("-collapsed-target", !old);
      child($row, "program_price_per_week_currency").toggleClass("-collapsed-target", !old);
    });

  acf.addAction("ready_field/key=field_education_programs", (field) => {
    const button = (text, run) => $('<button type="button" class="button"></button>').text(text).on("click", run);

    $('<div class="bsi-programs-toggle"></div>')
      .append(
        button("Свернуть все", () => field.collapse(field.$rows())),
        button("Развернуть все", () => field.expand(field.$rows())),
      )
      .prependTo(field.$el.children(".acf-input"));

    pickPrice(field.$rows());
    field.$el.on("change", "input", () => pickPrice(field.$rows()));
  });
})(jQuery);
