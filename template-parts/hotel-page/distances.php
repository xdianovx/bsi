<?php

/**
 * Расстояния: белые плитки по группам хаба («Пляж», «Метро», «Рестораны») прямо
 * на сером, как «Удобства». В плитке места от ближнего к дальнему, видно первые
 * $limit, остальные раскрывает кнопка (js/modules/hotel-offers.js,
 * initHotelGroups). Место одно и без своего названия — в плитке только расстояние.
 *
 * @var array $args ['view' => view-модель]
 */

$groups = bsi_hotel_view_distance_groups(bsi_hotel_view_facts_of($args['view']['facts'] ?? [], 'distance'));

if (!$groups) {
  return;
}

$limit = 4;
$total = count($groups);
$third = in_array($total, [5, 6, 9], true);
?>

<section class="hp-section" id="hotel-distances">
  <div class="container hp-container hp-tiles">
    <h2 class="hp-section__title hp-tiles__title">Расстояния</h2>

    <div class="hp-tiles__list">
      <?php foreach ($groups as $group):
        $items = $group['items'];
        // Ради одного места кнопку не показываем — выводим его сразу.
        $rest = count($items) > $limit + 1 ? count($items) - $limit : 0; ?>
        <div class="hp-tile<?= $third ? ' hp-tile--third' : ''; ?> js-hotel-group">
          <h3 class="hp-tile__title">
            <?php if ($group['icon'] !== ''): ?>
              <img class="hp-tile__icon" src="<?= esc_url($group['icon']); ?>" alt="" width="20" height="20" loading="lazy">
            <?php endif; ?>
            <?= esc_html($group['title']); ?>
          </h3>

          <?php if (count($items) === 1 && $items[0]['name'] === $group['title']): ?>
            <span class="hp-distances__single"><?= esc_html($items[0]['value']); ?></span>
          <?php else: ?>
            <ul class="hp-distances__list js-hotel-group-list">
              <?php foreach ($items as $i => $item): ?>
                <li class="hp-distances__item<?= $rest && $i >= $limit ? ' is-hidden' : ''; ?>">
                  <span class="hp-distances__name"><?= esc_html($item['name']); ?></span>
                  <span class="hp-distances__value"><?= esc_html($item['value']); ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <?php if ($rest): ?>
            <button class="btn-expand hp-group-toggle js-hotel-group-toggle" type="button"
                    data-more="Ещё <?= $rest; ?>" data-less="Свернуть">Ещё <?= $rest; ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
