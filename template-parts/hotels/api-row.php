<?php
/**
 * Карточка отеля строкой — для каталога с картой: фото слева, описание в центре,
 * цена и кнопка справа.
 *
 * @var array  $args['hotel']       элемент /v1/hotels
 * @var string $args['country_url'] база каталога страны, /country/{slug}/hotel/
 */

$hotel = $args['hotel'] ?? [];
$country_url = (string) ($args['country_url'] ?? '');

if (!is_array($hotel) || empty($hotel['name'])) {
  return;
}

$url = $country_url !== '' ? bsi_hotels_api_hotel_url($country_url, $hotel) : '';
$photo = (string) ($hotel['photo'] ?? '');
$stars = (int) ($hotel['stars'] ?? 0);
$city = (string) ($hotel['city']['name'] ?? '');
$price = bsi_hotels_api_format_price($hotel['price_from'] ?? null);

$beach_line = (int) ($hotel['beach_line'] ?? 0);
$type = (string) ($hotel['type']['name'] ?? '');
$id = (string) ($hotel['id'] ?? '');

/* Удобства — одними иконками, поэтому только избранные в хабе и только со своей
   иконкой: по иконке категории без подписи не понять, что именно есть. */
$amenities = array_filter(
  is_array($hotel['amenities'] ?? null) ? $hotel['amenities'] : [],
  static fn($a) => !empty($a['is_popular']) && !empty($a['icon']) && !empty($a['name'])
);

$popular = !empty($hotel['is_popular']);

/* Всё, что говорит о месте и формате, — одной строкой под названием. Линия пляжа
   стоит сразу за курортом: это тоже про расположение, плашкой её не выделяем. */
$place = implode(' · ', array_filter([
  $city,
  $beach_line ? $beach_line . '-я линия пляжа' : '',
  $type,
  !empty($hotel['adults_only']) ? 'Только для взрослых' : '',
]));

/* Мгновенное подтверждение хаб считает независимо от фильтра, поэтому значок
   стоит в любой выдаче. */
$instant = bsi_hotels_api_format_price($hotel['instant_price_from'] ?? null) !== '';

/* Ждать цену имеет смысл только при `updating` — отель в очереди на обновление.
   `stale` значит «цены старые и никто их не грузит»: крутилка там врала бы. */
$prices_updating = ($hotel['prices_status'] ?? '') === 'updating';
?>

<article class="api-row"
         data-hotel="<?= esc_attr($id); ?>"
         data-prices-status="<?= esc_attr((string) ($hotel['prices_status'] ?? '')); ?>">
  <div class="api-row__media">
    <?php if ($popular): ?>
      <span class="api-row__badge">Популярный</span>
    <?php endif; ?>

    <?php if ($photo): ?>
      <?php if ($url): ?><a href="<?= esc_url($url); ?>"><?php endif; ?>
        <img src="<?= esc_url($photo); ?>" alt="<?= esc_attr($hotel['name']); ?>" loading="lazy" decoding="async">
      <?php if ($url): ?></a><?php endif; ?>
    <?php else: ?>
      <span class="api-row__media-empty" title="Фото пока нет"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.564 14.558a3 3 0 1 1-4.122-4.121"/><path d="m2 2 20 20"/><path d="M20 20H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 .819-.175"/><path d="M9.695 4.024A2 2 0 0 1 10.004 4h3.993a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v7.344"/></svg></span>
    <?php endif; ?>
  </div>

  <div class="api-row__body">
    <?php /* Звёздность всегда пятью иконками — закрашены свои, остальные серые,
             так «3 из 5» читается без цифры. */ ?>
    <?php if ($stars): ?>
      <span class="api-row__stars" title="<?= (int) $stars; ?> из 5">
        <?php for ($i = 1; $i <= 5; $i++): ?>
        <?= sprintf('<svg class="api-row__star%s" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/></svg>', $i <= $stars ? ' is-on' : ''); ?>
        <?php endfor; ?>
      </span>
    <?php endif; ?>

    <h3 class="api-row__title">
      <?php if ($url): ?>
        <a href="<?= esc_url($url); ?>"><?= esc_html($hotel['name']); ?></a>
      <?php else: ?>
        <?= esc_html($hotel['name']); ?>
      <?php endif; ?>
    </h3>

    <?php if ($place !== ''): ?>
      <p class="api-row__place"><?= esc_html($place); ?></p>
    <?php endif; ?>

    <?php /* Плашка под названием, а не поверх фото: снимок отеля не место для
             служебных меток. */ ?>
    <?php if ($instant): ?>
      <?php /* На узкой карточке полная подпись не помещается в строку. */ ?>
      <p class="api-row__instant">
        <?= bsi_lucide_icon('circle-check', ['stroke' => 'currentColor']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- иконка из темы ?>
        <span class="api-row__instant-full">Мгновенное подтверждение</span>
        <span class="api-row__instant-short">Подтвердим сразу</span>
      </p>
    <?php endif; ?>

    <?php if ($amenities): ?>
      <ul class="api-row__facts">
        <?php foreach ($amenities as $amenity): ?>
          <li class="api-row__amenity" title="<?= esc_attr($amenity['name']); ?>">
            <img src="<?= esc_url($amenity['icon']); ?>" alt="<?= esc_attr($amenity['name']); ?>" loading="lazy" decoding="async">
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="api-row__footer">
      <div class="api-row__price-wrap">
        <?php if ($price !== ''): ?>
          <span class="api-row__price">от <?= esc_html($price); ?></span>
          <span class="api-row__price-label">
            за ночь<?php if ($prices_updating): ?> · уточняется<?php endif; ?>
          </span>
        <?php elseif ($prices_updating): ?>
          <?php /* Хаб пересчитывает этот отель — цена вот-вот приедет, и фронт
                   её подставит (js/modules/ajax/hotels-prices.js). Очередь у
                   хаба одна, ждать может быть долго, поэтому через три минуты
                   опрос сдаётся и показывает «По запросу». */ ?>
          <span class="api-row__price-loading">
            <span class="api-row__price-spinner" aria-hidden="true"></span>
            Считаем
          </span>
        <?php else: ?>
          <span class="api-row__price-empty">По запросу</span>
        <?php endif; ?>
      </div>

      <?php if ($url): ?>
        <a class="btn btn-accent sm api-row__cta" href="<?= esc_url($url); ?>">Забронировать</a>
      <?php endif; ?>
    </div>
  </div>
</article>
