<?php

/**
 * Две секции из одного набора фактов: «Расстояния» (до пляжа, центра, аэропорта)
 * и «Важно знать» (заезд, выезд, ограничения).
 *
 * «Расстояния» — колонки по типу объекта, в каждой первые $limit мест,
 * остальные раскрывает и сворачивает кнопка группы. «Важно знать» — плитки.
 *
 * Иконки строк ждём от хаба: как только он начнёт отдавать URL в `icon`,
 * картинка появится сама — своих подстановок здесь нет.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$facts = $view['facts'] ?? [];
$policies = $view['policies'] ?? [];

if (!$facts && !$policies) {
  return;
}

$limit = 5;
$sections = [
  ['id' => 'hotel-distances', 'title' => 'Расстояния', 'items' => bsi_hotel_view_facts_of($facts, 'distance')],
  ['id' => 'hotel-facts', 'title' => 'Важно знать', 'items' => bsi_hotel_view_facts_of($facts, 'note')],
];
?>

<?php foreach ($sections as $section): ?>
  <?php
  $with_policies = $section['id'] === 'hotel-facts' && $policies;

  if (!$section['items'] && !$with_policies) {
    continue;
  }
  ?>

  <section class="hp-section hp-facts" id="<?= esc_attr($section['id']); ?>">
    <div class="container hp-container">
    <div class="hp-card hp-section__card">
      <h2 class="hp-section__title"><?= esc_html($section['title']); ?></h2>

      <?php if ($section['id'] === 'hotel-distances'): ?>
        <div class="hp-distances">
          <?php foreach (bsi_hotel_view_distance_groups($section['items']) as $group):
            // Ради одного места кнопку не показываем — выводим его сразу.
            $rest = $group['title'] !== '' && count($group['items']) > $limit + 1 ? count($group['items']) - $limit : 0; ?>
            <div class="hp-distances__group<?= $group['title'] === '' ? ' hp-distances__group--common' : ''; ?> js-hotel-group">
              <?php if ($group['title'] !== ''): ?>
                <h3 class="hp-distances__title">
                  <?php if ($group['icon'] !== ''): ?>
                    <img class="hp-distances__icon" src="<?= esc_url($group['icon']); ?>" alt="" loading="lazy">
                  <?php endif; ?>
                  <?= esc_html($group['title']); ?> (<?= count($group['items']); ?>)
                </h3>
              <?php endif; ?>

              <ul class="hp-distances__list js-hotel-group-list">
                <?php foreach ($group['items'] as $i => $item):
                  $hidden = $rest && $i >= $limit; ?>
                  <li class="hp-distances__item<?= $hidden ? ' is-hidden' : ''; ?>">
                    <span class="hp-distances__name"><?= esc_html($item['name']); ?></span>
                    <span class="hp-distances__value"><?= esc_html($item['value']); ?></span>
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
        <?php continue; ?>
      <?php endif; ?>

      <?php /* Плитки «подпись сверху — значение снизу». Правила заселения
               (животные, дети и т.п.) — такими же плитками в той же сетке. */ ?>
      <ul class="hp-facts__list">
        <?php foreach ($section['items'] as $fact): ?>
          <li class="hp-facts__item">
            <span class="hp-facts__label"><?= esc_html($fact['label']); ?></span>
            <span class="hp-facts__value"><?= esc_html($fact['value']); ?></span>
          </li>
        <?php endforeach; ?>

        <?php if ($with_policies): ?>
          <?php foreach ($policies as $policy): ?>
            <?php
            $policy_value = $policy['allowed'] === null ? '' : ($policy['allowed'] ? 'Можно' : 'Нельзя');
            if ($policy['text'] !== '') {
              $policy_value = trim($policy_value . ($policy_value !== '' ? '. ' : '') . $policy['text']);
            }
            ?>
            <li class="hp-facts__item<?= $policy['text'] !== '' ? ' hp-facts__item--wide' : ''; ?>">
              <span class="hp-facts__label"><?= esc_html($policy['title']); ?></span>
              <span class="hp-facts__value"><?= esc_html($policy_value); ?></span>
            </li>
          <?php endforeach; ?>
        <?php endif; ?>
      </ul>
    </div>
  </div>
  </section>
<?php endforeach; ?>
