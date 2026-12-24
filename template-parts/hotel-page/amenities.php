<?php

/**
 * Удобства отеля: белые плитки по категориям хаба прямо на сером фоне. В плитке
 * иконка, название и удобства одной строкой через запятую. Видно первые $limit,
 * остальные раскрывает кнопка (js/modules/hotel-offers.js, initHotelGroups).
 * Категория одна — без заголовка плитки.
 *
 * @var array $args ['view' => view-модель]
 */

$groups = $args['view']['amenity_groups'] ?? [];

if (!$groups) {
  return;
}

$single = count($groups) === 1;
$limit = 8;

// Четыре плитки в ряду. Ряд неполный — самая большая категория занимает два места.
$sizes = array_map(static fn(array $group): int => count($group['items']), $groups);
$wide = !$single && count($groups) % 4 !== 0 ? array_search(max($sizes), $sizes, true) : null;

// Внутри строки — со строчной: «Wi-Fi, парковка, лифт». «Wi-Fi» и «СПА» не трогаем.
$lower = static fn(string $name): string => preg_match('/^[А-ЯЁ][а-яё]/u', $name)
  ? mb_strtolower(mb_substr($name, 0, 1)) . mb_substr($name, 1)
  : $name;
?>

<section class="hp-section hp-amenities" id="hotel-amenities">
  <div class="container hp-container hp-tiles">
    <h2 class="hp-section__title hp-tiles__title">Удобства</h2>

    <div class="hp-tiles__list">
      <?php foreach ($groups as $key => $group):
        // Ради одного удобства кнопку не показываем — выводим его сразу.
        $count = count($group['items']);
        $rest = $count > $limit + 1 ? $count - $limit : 0; ?>
        <div class="hp-tile<?= $key === $wide ? ' hp-tile--wide' : ''; ?> js-hotel-group">
          <?php if (!$single && $group['name'] !== ''): ?>
            <h3 class="hp-tile__title">
              <?php if ($group['icon'] !== ''): ?>
                <img class="hp-tile__icon" src="<?= esc_url($group['icon']); ?>" alt="" width="20" height="20" loading="lazy">
              <?php endif; ?>
              <?= esc_html($group['name']); ?>
            </h3>
          <?php endif; ?>

          <?php /* Без пробелов между пунктами: запятую ставит CSS, пробел встал бы перед ней. */ ?>
          <ul class="hp-amenities__list js-hotel-group-list"><?php
            foreach ($group['items'] as $i => $name) {
              printf(
                '<li class="hp-amenities__item%s">%s</li>',
                $rest && $i >= $limit ? ' is-hidden' : '',
                esc_html($i ? $lower($name) : $name)
              );
            }
          ?></ul>

          <?php if ($rest): ?>
            <button class="btn-expand hp-group-toggle js-hotel-group-toggle" type="button"
                    data-more="Ещё <?= $rest; ?>" data-less="Свернуть">Ещё <?= $rest; ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
