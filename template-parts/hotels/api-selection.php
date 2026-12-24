<?php
/**
 * «Рекомендованные отели» на главной — подборка `recommended` из хаба BSIHOTELS.
 *
 * Состав, порядок, заголовок и подзаголовок менеджер задаёт в админке хаба:
 * здесь отели не сортируем и не отсеиваем. Хаб молчит или подборка пуста —
 * блока нет.
 */

$client = bsi_hotels_api();
if (!$client) {
  return;
}

try {
  $collection = $client->collection('recommended');
} catch (HotelsApiException $e) {
  return;
}

$hotels = array_filter($collection['items'], 'is_array');
if (!$hotels) {
  return;
}

/* Табы стран: сначала закреплённые, остальные — в порядке подборки. */
$pinned = ['china', 'thailand', 'maldives'];
$countries = [];
foreach ($hotels as $hotel) {
  $slug = (string) ($hotel['country']['slug'] ?? '');
  if ($slug === '' || isset($countries[$slug])) {
    continue;
  }
  $post = bsi_hotels_api_country_post($slug);
  $countries[$slug] = [
    'post' => $post,
    'name' => $post ? get_the_title($post) : (string) ($hotel['country']['name'] ?? ''),
    'flag' => $post ? bsi_get_country_flag_url((int) $post->ID) : '',
  ];
}
$countries = array_replace(array_intersect_key(array_flip($pinned), $countries), $countries);
?>

<section class="container hotels-row hotels-row--home js-hotels-row">
  <div class="hotels-row__head">
    <div class="hotels-row__heading">
      <h2 class="h2"><?= esc_html($collection['title']); ?></h2>
      <?php if ($collection['subtitle'] !== ''): ?>
        <p class="hotels-row__subtitle"><?= esc_html($collection['subtitle']); ?></p>
      <?php endif; ?>
    </div>
    <div class="slider-arrow-wrap slider-arrow-wrap--on-gray hotels-row__arrows">
      <div class="slider-arrow slider-arrow-prev js-hotels-row-prev"></div>
      <div class="slider-arrow slider-arrow-next js-hotels-row-next"></div>
    </div>
  </div>

  <?php if (count($countries) > 1): ?>
    <div class="promo-filter promo-filter--on-gray">
      <button type="button" class="promo-filter__btn --all active js-hotels-row-tab" data-country="">Все</button>
      <?php foreach ($countries as $slug => $item): ?>
        <button type="button" class="promo-filter__btn js-hotels-row-tab" data-country="<?= esc_attr($slug); ?>">
          <?php if ($item['flag'] !== ''): ?>
            <span class="promo-filter__flag-wrap">
              <img class="promo-filter__flag" src="<?= esc_url($item['flag']); ?>" alt="">
            </span>
          <?php endif; ?>
          <span class="promo-filter__title"><?= esc_html($item['name']); ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="swiper hotels-row__slider js-hotels-row-slider">
    <div class="swiper-wrapper">
      <?php foreach ($hotels as $hotel): ?>
        <?php
        $slug = (string) ($hotel['country']['slug'] ?? '');
        $country = $countries[$slug]['post'] ?? null;
        ?>
        <div class="swiper-slide hotels-row__slide" data-country="<?= esc_attr($slug); ?>">
          <?php
          get_template_part('template-parts/hotels/api-tile', null, [
            'hotel' => $hotel,
            'country_url' => $country ? bsi_hotels_api_catalog_url($country) : '',
            'country_id' => $country ? (int) $country->ID : 0,
          ]);
          ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
