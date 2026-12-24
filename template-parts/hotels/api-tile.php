<?php
/**
 * Карточка отеля хаба столбиком — для рядов главной и страницы «Отели».
 *
 * Ссылка — вся карточка, кнопки нет. Цена «от» — без перелёта, в рублях,
 * за ночь на одного человека (bsi_hotels_api_person_price()).
 *
 * @var array  $args['hotel']       элемент /v1/hotels или подборки хаба
 * @var string $args['country_url'] база каталога страны; пусто — карточка без ссылки
 * @var int    $args['country_id']  страна в WordPress: флаг и название; 0 — название из хаба
 */

$hotel = $args['hotel'] ?? [];
if (!is_array($hotel) || empty($hotel['name'])) {
  return;
}

$country_url = (string) ($args['country_url'] ?? '');
$country_id = (int) ($args['country_id'] ?? 0);

$url = $country_url !== '' ? bsi_hotels_api_hotel_url($country_url, $hotel) : '';
$photo = (string) ($hotel['photo'] ?? '');
$stars = (int) ($hotel['stars'] ?? 0);
$price = bsi_hotels_api_person_price($hotel['price_from'] ?? null);

/* Звёздность не отрывается от последнего слова названия. */
$title = $hotel['name'] . ($stars ? "\u{00A0}" . $stars . '*' : '');

$facts = array_filter([
  bsi_hotels_api_center_label($hotel['distance_center_m'] ?? null),
  (string) ($hotel['type']['name'] ?? ''),
]);

$tag = $url !== '' ? 'a' : 'div';
?>

<<?= $tag; ?> class="api-tile"<?php if ($url !== ''): ?> href="<?= esc_url($url); ?>"<?php endif; ?>>
  <span class="api-tile__media">
    <?php if ($photo !== ''): ?>
      <img class="api-tile__img" src="<?= esc_url($photo); ?>" alt="<?= esc_attr($hotel['name']); ?>" loading="lazy" decoding="async">
    <?php else: ?>
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.564 14.558a3 3 0 1 1-4.122-4.121"/><path d="m2 2 20 20"/><path d="M20 20H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 .819-.175"/><path d="M9.695 4.024A2 2 0 0 1 10.004 4h3.993a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v7.344"/></svg>
    <?php endif; ?>
  </span>

  <div class="api-tile__info">
    <?php get_template_part('template-parts/ui/location-line', null, [
      'country_id' => $country_id,
      'parts' => [
        $country_id ? '' : (string) ($hotel['country']['name'] ?? ''),
        (string) ($hotel['city']['name'] ?? ''),
      ],
      'link' => false,
      'class' => 'api-tile__location',
    ]); ?>
    <h3 class="api-tile__title"><?= esc_html($title); ?></h3>
    <?php if ($facts): ?>
      <p class="api-tile__facts"><?= esc_html(implode(' · ', $facts)); ?></p>
    <?php endif; ?>
  </div>

  <div class="api-tile__price"><?= esc_html($price !== '' ? 'от ' . $price . '/чел' : 'По запросу'); ?></div>
</<?= $tag; ?>>
