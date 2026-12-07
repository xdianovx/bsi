<?php

/**
 * Текстовые секции отеля: описание, расположение, трансфер и т.п.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$sections = $view['sections'] ?? [];

if (!$sections) {
  return;
}
?>

<?php foreach ($sections as $section): ?>
  <section class="hp-section" id="<?= esc_attr($section['id']); ?>">
    <div class="container hp-container">
    <div class="hp-card hp-section__card">
      <h2 class="hp-section__title"><?= esc_html($section['title']); ?></h2>
      <?php /* Длинный текст свёрнут до первых строк — «Читать полностью»
               раскрывает (js/modules/hotel-offers.js, initHotelSections). */ ?>
      <?php $long = mb_strlen(wp_strip_all_tags($section['html'])) > 400; ?>
      <div class="editor-content hp-section__body<?= $long ? ' is-clamped js-hotel-section-body' : ''; ?>"><?= $section['html']; ?></div>
      <?php if ($long): ?>
        <button type="button" class="hp-section__more js-hotel-section-more">Читать полностью</button>
      <?php endif; ?>
    </div>
  </div>
  </section>
<?php endforeach; ?>
