<?php

/**
 * Текстовые секции отеля: описание, расположение, трансфер и т.п.
 * В «Об отеле» справа от текста — сведения: заезд, выезд, здание, правила.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$sections = bsi_hotel_view_sections($view);

if (!$sections) {
  return;
}
?>

<?php foreach ($sections as $section): ?>
  <?php
  $facts = $section['id'] === 'hotel-about' ? bsi_hotel_view_about_facts($view) : [];
  /* Длинный текст свёрнут до первых строк — «Читать полностью»
     раскрывает (js/modules/hotel-offers.js, initHotelSections). */
  $long = mb_strlen(wp_strip_all_tags($section['html'])) > 400;
  ?>
  <section class="hp-section" id="<?= esc_attr($section['id']); ?>">
    <div class="container hp-container">
      <div class="hp-card<?= $facts ? ' hp-about' : ''; ?><?= $facts && $section['html'] === '' ? ' hp-about--facts' : ''; ?>">
        <div class="hp-section__card">
          <h2 class="hp-section__title"><?= esc_html($section['title']); ?></h2>
          <?php if ($section['html'] !== ''): ?>
            <div class="editor-content hp-section__body<?= $long ? ' is-clamped js-hotel-section-body' : ''; ?>"><?= $section['html']; ?></div>
          <?php endif; ?>
          <?php if ($long): ?>
            <button type="button" class="hp-section__more js-hotel-section-more">Читать полностью</button>
          <?php endif; ?>
        </div>
        <?php get_template_part('template-parts/hotel-page/facts', null, ['facts' => $facts]); ?>
      </div>
    </div>
  </section>
<?php endforeach; ?>
