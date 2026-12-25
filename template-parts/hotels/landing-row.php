<?php
/**
 * Ряд подборки на странице «Отели».
 *
 * @var array $args['row'] {title, subtitle, url, hotels} из bsi_hotels_landing_rows()
 */

$row = $args['row'] ?? [];
if (empty($row['hotels'])) {
  return;
}
?>

<section class="container hotels-row hotels-row--compact js-hotels-row" data-compact>
  <div class="hotels-row__head">
    <div class="hotels-row__heading">
      <h2 class="hotels-landing__title"><?= esc_html($row['title']); ?></h2>
      <?php if ($row['subtitle'] !== ''): ?>
        <p class="hotels-row__subtitle"><?= esc_html($row['subtitle']); ?></p>
      <?php endif; ?>
    </div>
    <div class="hotels-row__tools">
      <?php if ($row['url'] !== ''): ?>
        <a class="hotels-row__all" href="<?= esc_url($row['url']); ?>">Все</a>
      <?php endif; ?>
      <div class="slider-arrow-wrap slider-arrow-wrap--on-gray hotels-row__arrows">
        <div class="slider-arrow slider-arrow-prev js-hotels-row-prev"></div>
        <div class="slider-arrow slider-arrow-next js-hotels-row-next"></div>
      </div>
    </div>
  </div>

  <div class="swiper hotels-row__slider js-hotels-row-slider">
    <div class="swiper-wrapper">
      <?php foreach ($row['hotels'] as $hotel): ?>
        <div class="swiper-slide hotels-row__slide">
          <?php get_template_part('template-parts/hotels/api-tile-light', null, ['hotel' => $hotel]); ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
