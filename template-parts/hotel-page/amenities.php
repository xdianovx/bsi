<?php

/**
 * Удобства отеля по группам хаба. В каждой группе видно первые $limit позиций,
 * остальные раскрывает и сворачивает кнопка группы (js/modules/hotel-offers.js,
 * initHotelGroups). В заголовке группы — сколько в ней всего.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$amenities = $view['amenities'] ?? [];

if (!$amenities) {
  return;
}

$limit = 5;
$groups = bsi_hotel_view_amenity_groups($amenities);
$single = count($groups) === 1;
?>

<section class="hp-section hp-amenities" id="hotel-amenities">
  <div class="container hp-container">
    <div class="hp-card hp-section__card">
    <h2 class="hp-section__title">Удобства</h2>

    <div class="hp-amenities__groups<?= $single ? ' hp-amenities__groups--single' : ''; ?>">
      <?php foreach ($groups as $group => $items):
        $items = array_values($items);
        // Ради одного пункта кнопку не показываем — выводим его сразу.
        $rest = count($items) > $limit + 1 ? count($items) - $limit : 0; ?>
        <div class="hp-amenities__group js-hotel-group">
          <?php if ($group !== ''): ?>
            <h3 class="hp-amenities__group-title"><?= esc_html($group); ?> (<?= count($items); ?>)</h3>
          <?php endif; ?>

          <ul class="hp-amenities__list<?= $single ? ' hp-amenities__list--columns' : ''; ?> js-hotel-group-list">
            <?php foreach ($items as $i => $amenity):
              $hidden = $rest && $i >= $limit; ?>
              <li class="hp-amenities__item<?= $hidden ? ' is-hidden' : ''; ?>">
                <?php if (!empty($amenity['icon'])): ?>
                  <img class="hp-amenities__icon" src="<?= esc_url($amenity['icon']); ?>" alt="" loading="lazy">
                <?php else: ?>
                  <svg class="hp-amenities__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                <?php endif; ?>
                <?= esc_html($amenity['name']); ?>
              </li>
            <?php endforeach; ?>
          </ul>

          <?php if ($rest): ?>
            <button class="btn-expand hp-group-toggle js-hotel-group-toggle" type="button"
                    data-more="Показать все (<?= $rest; ?>)" data-less="Свернуть">Показать все (<?= $rest; ?>)</button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  </div>
</section>
