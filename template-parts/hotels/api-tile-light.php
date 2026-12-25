<?php
/**
 * Карточка отеля хаба без белой подложки — ряды страницы «Отели»
 * (Figma: hotel-card-light, 2340:2254). На главной — api-tile.php.
 *
 * Цена — та же, что везде: без перелёта, в рублях, за ночь на одного человека.
 *
 * @var array $args['hotel'] элемент подборки хаба
 */

$hotel = $args['hotel'] ?? [];
if (!is_array($hotel) || empty($hotel['name'])) {
  return;
}

$country = bsi_hotels_api_country_post((string) ($hotel['country']['slug'] ?? ''));
$url = $country ? bsi_hotels_api_hotel_url(bsi_hotels_api_catalog_url($country), $hotel) : '';
$photo = (string) ($hotel['photo'] ?? '');
$stars = (int) ($hotel['stars'] ?? 0);
$city = (string) ($hotel['city']['name'] ?? '');
$price = bsi_hotels_api_person_price($hotel['price_from'] ?? null);

$tag = $url !== '' ? 'a' : 'div';
?>

<<?= $tag; ?> class="api-tile-light"<?php if ($url !== ''): ?> href="<?= esc_url($url); ?>"<?php endif; ?>>
  <span class="api-tile-light__media">
    <?php if ($photo !== ''): ?>
      <img class="api-tile-light__img" src="<?= esc_url($photo); ?>" alt="<?= esc_attr($hotel['name']); ?>" loading="lazy" decoding="async">
    <?php else: ?>
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.564 14.558a3 3 0 1 1-4.122-4.121"/><path d="m2 2 20 20"/><path d="M20 20H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 .819-.175"/><path d="M9.695 4.024A2 2 0 0 1 10.004 4h3.993a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v7.344"/></svg>
    <?php endif; ?>
  </span>

  <span class="api-tile-light__info">
    <span class="api-tile-light__price">
      <?php if ($price !== ''): ?>
        от <?= esc_html($price); ?><span class="api-tile-light__unit">/чел</span>
      <?php else: ?>
        По запросу
      <?php endif; ?>
    </span>
    <h3 class="api-tile-light__title"><?= esc_html($hotel['name']); ?></h3>
    <?php if ($stars || $city !== ''): ?>
      <span class="api-tile-light__meta">
        <?php if ($stars): ?>
          <svg class="api-tile-light__star" width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="m12 2.5 2.9 6.2 6.6.8-4.9 4.6 1.3 6.7L12 17.5l-5.9 3.3 1.3-6.7L2.5 9.5l6.6-.8z"/></svg>
        <?php endif; ?>
        <span class="api-tile-light__place"><?= esc_html(implode(' · ', array_filter([$stars ?: '', $city]))); ?></span>
      </span>
    <?php endif; ?>
  </span>
</<?= $tag; ?>>
