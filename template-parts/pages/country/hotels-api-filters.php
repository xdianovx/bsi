<?php
/**
 * Колонка фильтров каталога (макет — Figma 2312:15415): курорт,
 * тип жилья, расстояние от центра, удобства, особенности, звёзды, пляж.
 * Поиск по названию стоит над карточками (hotels-api-list.php) и входит в эту же форму.
 *
 * Форма настоящая: без JS она отправляется обычным GET и отбор делает сервер.
 * С JS отправка перехватывается и меняются только список с картой.
 *
 * Числа отелей у вариантов не пишем. Удобства — только
 * избранные в хабе, см. bsi_hotels_api_filter_amenities().
 *
 * @var array  $args['filters']     разобранные фильтры текущего запроса
 * @var string $args['action']      адрес каталога с учётом курорта
 * @var string $args['catalog_url'] адрес каталога страны
 * @var array  $args['resorts']     курорты хаба
 * @var string $args['resort']      выбранный курорт
 * @var int    $args['total']       сколько отелей нашлось
 */

$filters = $args['filters'] ?? bsi_hotels_api_catalog_filters();
$action = (string) ($args['action'] ?? '');
$catalog_url = (string) ($args['catalog_url'] ?? $action);
$resorts = is_array($args['resorts'] ?? null) ? $args['resorts'] : [];
$resort = (string) ($args['resort'] ?? '');
$total = (int) ($args['total'] ?? 0);

$types = bsi_hotels_api_hotel_types();
$beach_options = bsi_hotels_api_beach_options();
$flag_options = bsi_hotels_api_flag_options();
$active = bsi_hotels_api_filters_active($filters);

$amenities = bsi_hotels_api_filter_amenities();
$center_km = $filters['max_center_km'] ?: BSI_HOTELS_CENTER_KM_MAX;

usort($resorts, static fn($a, $b) => (int) ($b['hotels'] ?? 0) <=> (int) ($a['hotels'] ?? 0));
$resorts_head = array_slice($resorts, 0, 6);
$resorts_tail = array_slice($resorts, 6);

// Смена курорта сохраняет остальной отбор.
$resort_link = static fn(string $url): string => esc_url(add_query_arg(bsi_hotels_api_filters_to_query($filters), $url));

$render_resort = static function (array $city) use ($resort, $catalog_url, $resort_link) {
  $slug = (string) ($city['slug'] ?? '');
  if ($slug === '') {
    return;
  }
  printf(
    '<a class="hotels-filters__resort%s" href="%s"><span class="hotels-filters__resort-mark"></span>%s</a>',
    $resort === $slug ? ' is-active' : '',
    $resort_link(bsi_hotels_api_resort_url($catalog_url, $slug)),
    esc_html((string) ($city['name'] ?? $slug))
  );
};

$render_checkbox = static function (string $name, string $value, string $label, bool $checked, string $type = 'checkbox') { ?>
  <label class="ui-checkbox">
    <input type="<?= esc_attr($type); ?>" class="ui-checkbox__input" name="<?= esc_attr($name); ?>" value="<?= esc_attr($value); ?>" <?php checked($checked); ?>>
    <span class="ui-checkbox__mark"></span>
    <span class="ui-checkbox__text"><?= esc_html($label); ?></span>
  </label>
<?php };
?>

<aside class="hotels-filters js-hotels-filters-panel">
  <form class="hotels-filters__form js-hotels-filters" id="hotels-filters-form" action="<?= esc_url($action); ?>" method="get">
    <div class="hotels-filters__head">
      <b class="hotels-filters__head-title">Фильтры</b>

      <button class="hotels-filters__close js-hotels-filters-close" type="button" aria-label="Закрыть фильтры">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <?php if (count($resorts) > 1): ?>
      <div class="hotels-filters__group js-hotels-resorts">
        <p class="hotels-filters__group-title">Курорт</p>

        <?php /* Курортов бывает под сотню. Поиск отбирает список на месте, без
                 запроса: курорты уже все в разметке, и выдачу он не меняет —
                 её меняет клик по найденному курорту. Поле не в форме, чтобы
                 не попасть в адрес фильтров, поэтому без name. */ ?>
        <?php if (count($resorts) > 8): ?>
          <label class="hotels-filters__find">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="text" class="js-hotels-resort-find" placeholder="Поиск курорта" autocomplete="off">
          </label>
        <?php endif; ?>

        <div class="hotels-filters__group-body">
          <a class="hotels-filters__resort js-hotels-resort-all<?= $resort === '' ? ' is-active' : ''; ?>"
             href="<?= $resort_link($catalog_url); ?>"><span class="hotels-filters__resort-mark"></span>Любой</a>

          <?php array_map($render_resort, $resorts_head); ?>

          <?php if ($resorts_tail): ?>
            <details class="hotels-filters__more" data-key="resorts">
              <summary>
                <span class="hotels-filters__more-open">Ещё курорты</span>
                <span class="hotels-filters__more-close">Свернуть</span>
              </summary>
              <div class="hotels-filters__group-body">
                <?php array_map($render_resort, $resorts_tail); ?>
              </div>
            </details>
          <?php endif; ?>

          <p class="hotels-filters__empty js-hotels-resorts-empty" hidden>Курорт не найден</p>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($types): ?>
      <div class="hotels-filters__group">
        <p class="hotels-filters__group-title">Тип жилья</p>
        <div class="hotels-filters__group-body">
          <?php /* Виды объектов набором: «вилла или апарт-отель» — обычный запрос,
                   а хаб принимает несколько значений списком. */ ?>
          <?php foreach ($types as $type) {
            $render_checkbox('type[]', $type['slug'], $type['name'], in_array($type['slug'], $filters['type'], true));
          } ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="hotels-filters__group">
      <p class="hotels-filters__group-title">Расстояние от центра</p>
      <label class="ui-range js-ui-range" data-prefix="до " data-suffix=" км" data-max-label="Любое"
             style="--ui-range-fill: <?= round(($center_km - 1) / (BSI_HOTELS_CENTER_KM_MAX - 1) * 100, 2); ?>%">
        <span class="ui-range__value"><?= $filters['max_center_km'] ? 'до ' . $center_km . ' км' : 'Любое'; ?></span>
        <input type="range" class="ui-range__input" name="max_center_km" min="1" max="<?= BSI_HOTELS_CENTER_KM_MAX; ?>" step="1" value="<?= $center_km; ?>">
      </label>
    </div>

    <?php if ($amenities): ?>
      <div class="hotels-filters__group">
        <p class="hotels-filters__group-title">Услуги и удобства</p>
        <div class="hotels-filters__group-body">
          <?php foreach ($amenities as $slug => $name) {
            $render_checkbox('amenities[]', $slug, $name, in_array($slug, $filters['amenities'], true));
          } ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="hotels-filters__group">
      <p class="hotels-filters__group-title">Особенности размещения</p>
      <div class="hotels-filters__group-body">
        <?php foreach ($flag_options as $flag => $label) {
          $render_checkbox($flag, '1', $label, in_array($flag, $filters['flags'], true));
        } ?>
      </div>
    </div>

    <div class="hotels-filters__group">
      <p class="hotels-filters__group-title">Звёздность</p>
      <div class="hotels-filters__group-body">
        <?php /* «Все» — сброс звёзд, а не значение: имени у поля нет, в запрос оно не идёт. */ ?>
        <label class="ui-checkbox">
          <input type="checkbox" class="ui-checkbox__input js-hotels-stars-all" <?php checked(!$filters['stars']); ?>>
          <span class="ui-checkbox__mark"></span>
          <span class="ui-checkbox__text">Все</span>
        </label>
        <?php for ($star = 5; $star >= 1; $star--): ?>
          <label class="ui-checkbox">
            <input type="checkbox" class="ui-checkbox__input" name="stars[]" value="<?= $star; ?>" <?php checked(in_array($star, $filters['stars'], true)); ?>>
            <span class="ui-checkbox__mark"></span>
            <span class="hotels-filters__stars" title="<?= $star . ' ' . bsi_plural_ru($star, 'звезда', 'звезды', 'звёзд'); ?>">
              <?= str_repeat(bsi_lucide_icon('star', ['width' => '18', 'height' => '18', 'fill' => 'currentColor', 'stroke' => 'currentColor']), $star); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- иконка из темы ?>
            </span>
          </label>
        <?php endfor; ?>
      </div>
    </div>

    <?php if ($beach_options): ?>
      <div class="hotels-filters__group">
        <p class="hotels-filters__group-title">Пляж</p>
        <div class="hotels-filters__group-body">
          <?php foreach ([0 => 'Неважно'] + $beach_options as $line => $label) {
            $render_checkbox('beach_line', $line ? (string) $line : '', $label, $filters['beach_line'] === $line, 'radio');
          } ?>
        </div>
      </div>
    <?php endif; ?>

    <?php /* Отбор применяется сразу при выборе; кнопка нужна там, где JS нет. */ ?>
    <noscript>
      <button class="btn btn-accent sm" type="submit">Показать<?= $total ? ' (' . $total . ')' : ''; ?></button>
    </noscript>

    <?php /* Только на телефоне: там панель закрывает выдачу. */ ?>
    <div class="hotels-filters__bar">
      <?php if ($active): ?>
        <a class="btn btn-gray hotels-filters__reset" href="<?= esc_url($action); ?>">Сбросить</a>
      <?php endif; ?>
      <button class="btn btn-accent hotels-filters__show js-hotels-filters-close" type="button">
        <?= $total ? 'Показать ' . $total . ' ' . esc_html(bsi_plural_ru($total, 'отель', 'отеля', 'отелей')) : 'Отелей не нашлось'; ?>
      </button>
    </div>
  </form>
</aside>
