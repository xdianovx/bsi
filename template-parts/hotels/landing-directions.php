<?php
/**
 * «Популярные направления» страницы «Отели»: четыре фото в ряд, подпись под фото.
 *
 * @var array $args['directions'] [{name, country, url, photo, hotels, price}]
 */

$directions = $args['directions'] ?? [];
if (count($directions) < 2) {
  return;
}
?>

<section class="container hotels-dirs">
  <h2 class="hotels-landing__title">Популярные направления</h2>
  <div class="hotels-dirs__grid">
    <?php foreach ($directions as $direction): ?>
      <a class="hotels-dir" href="<?= esc_url($direction['url']); ?>">
        <span class="hotels-dir__media">
          <?php if ($direction['photo'] !== ''): ?>
            <img class="hotels-dir__img" src="<?= esc_url($direction['photo']); ?>" alt="<?= esc_attr($direction['name']); ?>" loading="lazy" decoding="async">
          <?php endif; ?>
        </span>
        <span class="hotels-dir__label">
          <b class="hotels-dir__name"><?= esc_html($direction['name']); ?></b>
          <span class="hotels-dir__note">
            <?php if ($direction['country'] !== $direction['name']): ?><span class="hotels-dir__extra"><?= esc_html($direction['country']); ?> · </span><?php endif; ?><?= esc_html($direction['hotels'] . ' ' . bsi_hotels_landing_plural($direction['hotels'])); ?><?php if ($direction['price'] !== ''): ?><span class="hotels-dir__extra"> · от <?= esc_html($direction['price']); ?>/чел</span><?php endif; ?>
          </span>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
