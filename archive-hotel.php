<?php
/**
 * Страница «Отели» (/hotels/). Макет — Figma, «Отели», 2340:2265.
 *
 * Баннеры — тип записи «Баннеры страницы «Отели»», ряды отелей — подборки хаба
 * BSIHOTELS с местом показа `hotels`, направления — его справочник городов.
 * Данные собирает bsi_hotels_landing_data() (inc/hotels-api/landing.php).
 *
 * Прежний архив CPT `hotel` здесь не выводится: отели WordPress остаются
 * в каталогах стран.
 */

$landing = bsi_hotels_landing_data();

get_header();
?>

<main class="site-main hotels-landing">

  <?php
  if (function_exists('yoast_breadcrumb')) {
    yoast_breadcrumb('<div id="breadcrumbs" class="breadcrumbs"><div class="container"><p>', '</p></div></div>');
  }

  get_template_part('template-parts/promo-banner/slider', null, [
    'post_type' => 'banner_hotels',
    'class' => 'promo-banner__section--flush',
  ]);
  ?>

  <section class="container hotels-hero">
    <h1 class="hotels-hero__title">Отели по всему миру</h1>
    <?php if ($landing['links']): ?>
      <div class="hotels-hero__countries">
        <?php foreach ($landing['links'] as $country): ?>
          <a class="hotels-hero__country" href="<?= esc_url($country['url']); ?>">
            <?php if ($country['flag'] !== ''): ?>
              <img class="hotels-hero__flag" src="<?= esc_url($country['flag']); ?>" alt="">
            <?php endif; ?>
            <?= esc_html($country['name']); ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if (!$landing['rows'] && !$landing['links']): ?>
    <section class="container hotels-landing__empty">
      <p>Не удалось загрузить отели. Обновите страницу через пару минут.</p>
    </section>
  <?php endif; ?>

  <?php
  /* Первый ряд, под ним направления, затем остальные ряды. */
  foreach (array_slice($landing['rows'], 0, 1) as $row) {
    get_template_part('template-parts/hotels/landing-row', null, ['row' => $row]);
  }

  get_template_part('template-parts/hotels/landing-directions', null, ['directions' => $landing['directions']]);

  foreach (array_slice($landing['rows'], 1) as $row) {
    get_template_part('template-parts/hotels/landing-row', null, ['row' => $row]);
  }
  ?>

  <?php
  /* «Отели по направлениям» временно скрыты (2026-12-25). Вернуть — true. */
  $show_links = false;
  ?>
  <?php if ($show_links && $landing['links']): ?>
    <section class="container hotels-links">
      <h2 class="hotels-landing__title">Отели по направлениям</h2>
      <div class="hotels-links__grid">
        <?php foreach ($landing['links'] as $country): ?>
          <div class="hotels-links__group">
            <a class="hotels-links__country" href="<?= esc_url($country['url']); ?>"><?= esc_html($country['name']); ?></a>
            <?php if ($country['cities']): ?>
              <div class="hotels-links__cities">
                <?php foreach ($country['cities'] as $city): ?>
                  <a class="hotels-links__city" href="<?= esc_url($city['url']); ?>"><?= esc_html($city['name']); ?></a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

</main>

<?php get_footer(); ?>
