<?php

/**
 * Расположение отеля: расстояния, текст о месте и карта одним блоком на сером.
 * Группы мест («Пляж», «Рестораны») — кнопки над блоком, слева места выбранной
 * группы от ближнего к дальнему, справа карта (js/modules/hotel-offers.js,
 * initHotelDistances). Карта рисуется только при известных координатах, холст
 * подхватывает общий модуль js/modules/maps.js по data-атрибутам.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$map = $view['map'] ?? null;
$note = trim((string) ($view['location_note'] ?? ''));
$groups = bsi_hotel_view_distance_tabs(bsi_hotel_view_facts_of($view['facts'] ?? [], 'distance'));

if (!$map && $note === '' && !$groups) {
  return;
}
?>

<section class="hp-section hp-location map-section" id="hotel-location">
  <div class="container hp-container hp-tiles js-hotel-distances">
    <h2 class="hp-section__title hp-tiles__title">Расположение</h2>

    <?php if (count($groups) > 1): ?>
      <div class="ui-choices hp-distances__tabs">
        <?php foreach ($groups as $i => $group): ?>
          <button type="button" class="ui-choice ui-choice--icon ui-choice--on-gray js-hotel-distances-tab<?= $i === 0 ? ' is-active' : ''; ?>">
            <?php if ($group['icon'] !== ''): ?>
              <img class="ui-choice__icon" src="<?= esc_url($group['icon']); ?>" alt="" width="20" height="20">
            <?php endif; ?>
            <span class="ui-choice__label"><?= esc_html($group['title']); ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="hp-location__grid">
      <?php if ($note !== '' || $groups): ?>
        <div class="hp-location__info">
          <?php if ($note !== ''): ?>
            <div class="editor-content hp-location__note"><?= wpautop(esc_html($note)); ?></div>
          <?php endif; ?>

          <?php foreach ($groups as $i => $group): ?>
            <ul class="hp-distances__list js-hotel-distances-list"<?= $i ? ' hidden' : ''; ?>>
              <?php foreach ($group['items'] as $item): ?>
                <li class="hp-distances__item">
                  <span class="hp-distances__name"><?= esc_html($item['name']); ?></span>
                  <span class="hp-distances__value"><?= esc_html($item['value']); ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($map): ?>
        <div class="hp-location__canvas hotel-map"
             id="hotel-map-container"
             data-pin="hotel"
             data-lat="<?= esc_attr((string) $map['lat']); ?>"
             data-lng="<?= esc_attr((string) $map['lng']); ?>"
             data-zoom="<?= esc_attr((string) ($map['zoom'] ?? 14)); ?>"
             <?php if (!empty($map['nearby'])): ?>data-nearby="<?= esc_attr(wp_json_encode($map['nearby'])); ?>"<?php endif; ?>></div>
      <?php endif; ?>
    </div>
  </div>
</section>
