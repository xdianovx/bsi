<?php
/**
 * Страница тура — /country/{страна}/tours/{тур}/.
 *
 * Содержимое берётся из полей тура (inc/post-types/tour.php); пустое поле — блока нет.
 * Даты и цены подгружает js/modules/tour-prices.js из Самотура.
 * Стили — scss/page/single-tour.scss, макет — Figma «Страна — туры».
 */

$post_id = (int) get_the_ID();
$tour_title = get_the_title($post_id);
$country_id = bsi_get_tour_primary_country_id($post_id);

$tour_field = static fn(string $name): string => trim((string) get_field($name, $post_id));
$tour_html = static fn(string $name): string => bsi_html_has_text($tour_field($name)) ? $tour_field($name) : '';

$tour_booking_url = $tour_field('tour_booking_url');
$tour_duration = $tour_field('tour_duration');
$tour_route = $tour_field('tour_route');
$tour_included = $tour_html('tour_included');
$tour_not_included = $tour_html('tour_not_included');
$tour_extra = $tour_html('tour_extra');
$tour_gallery = array_filter((array) get_field('tour_gallery', $post_id));
$tour_content = trim((string) apply_filters('the_content', get_post_field('post_content', $post_id)));
$tour_excerpt = has_excerpt($post_id) ? get_the_excerpt($post_id) : '';
$tour_include_line = bsi_tour_included_line($post_id);
$checkin = bsi_tour_checkin_dates($post_id);

$tour_program = [];
foreach ((array) get_field('tour_program', $post_id) as $day) {
  $day_title = trim((string) ($day['day_title'] ?? ''));
  $day_text = (string) ($day['day_content'] ?? '');
  $day_text = bsi_html_has_text($day_text) ? $day_text : '';
  if ($day_title !== '' || $day_text !== '') {
    $tour_program[] = ['title' => $day_title, 'text' => $day_text];
  }
}

/* Даты и цены на странице есть только у ссылки на поиск экскурсии нового сайта Само */
$excursion_params = [];
$booking_host = (string) wp_parse_url($tour_booking_url, PHP_URL_HOST);
if (stripos($tour_booking_url, 'search_excursion') !== false && stripos($booking_host, 'past.') !== 0) {
  $excursion_params = parse_excursion_url($tour_booking_url);
}
$has_prices = !empty($excursion_params['TOWNFROMINC'])
  && !empty($excursion_params['STATEINC'])
  && !empty($excursion_params['TOURS']);

/* Цена в виджете до ответа Само. Crosstour-ссылка — мин. цена через свой API. */
$price = bsi_tour_price_plain($post_id);
if (stripos($tour_booking_url, 'search_crosstour') !== false
  && function_exists('bsi_crosstour_ref_from_url')
  && function_exists('bsi_crosstour_quick_price')
) {
  $crosstour_ref = bsi_crosstour_ref_from_url($tour_booking_url);
  $crosstour_price = $crosstour_ref ? (int) bsi_crosstour_quick_price($crosstour_ref) : 0;
  if ($crosstour_price > 0) {
    $price = 'от ' . number_format($crosstour_price, 0, '.', ' ') . ' ₽';
  }
}

/* Строка локации: страна и остальные страны тура, у тура по одной стране — регион и курорт */
$location_parts = [];
foreach (bsi_get_tour_country_entries($post_id) as $entry) {
  if ($entry['id'] !== $country_id) {
    $location_parts[] = ['label' => $entry['title'], 'url' => get_permalink($entry['id'])];
  }
}
if (!$location_parts) {
  foreach (['region', 'resort'] as $taxonomy) {
    $terms = get_the_terms($post_id, $taxonomy);
    if (is_array($terms) && count($terms) === 1) {
      $term_link = get_term_link($terms[0]);
      $location_parts[] = ['label' => $terms[0]->name, 'url' => is_wp_error($term_link) ? '' : $term_link];
    }
  }
}

$facts = [];
if ($tour_duration !== '') {
  $facts['Продолжительность'] = $tour_duration;
}
/* Даты списком — только если ниже нет выбора даты */
if ($checkin['text'] !== '') {
  $facts['Заезды'] = $checkin['text'];
} elseif (!$has_prices && $checkin['dates']) {
  $facts['Даты заездов'] = implode(', ', array_map(static fn($date) => $date->format('d.m.Y'), $checkin['dates']));
}
if ($tour_route !== '') {
  $facts['Маршрут'] = $tour_route;
}

$similar_ids = bsi_similar_tour_ids($post_id, 3);

bsi_enqueue_tour_booking_modal();

get_header();
?>

<main class="site-main tour-page">

  <?php
  if (function_exists('yoast_breadcrumb')) {
    yoast_breadcrumb(
      '<div id="breadcrumbs" class="breadcrumbs"><div class="container"><p>',
      '</p></div></div>'
    );
  }
  ?>

  <div class="container">

    <div class="tour-page__head">
      <h1 class="h1 tour-page__title"><?= esc_html($tour_title); ?></h1>
      <?php get_template_part('template-parts/ui/location-line', null, [
        'country_id' => $country_id,
        'parts' => $location_parts,
      ]); ?>
    </div>

    <?php if ($tour_gallery): ?>
      <div class="tour-page__gallery">
        <?php get_template_part('template-parts/sections/gallery', null, [
          'gallery' => $tour_gallery,
          'id' => 'tour_' . $post_id,
          'show_all' => true,
        ]); ?>
      </div>
    <?php endif; ?>

    <div class="tour-page__layout">

      <div class="tour-page__top">

        <?php if ($facts): ?>
          <dl class="tour-block tour-facts">
            <?php foreach ($facts as $label => $value): ?>
              <div class="tour-facts__item">
                <dt class="tour-facts__label"><?= esc_html($label); ?></dt>
                <dd class="tour-facts__value"><?= esc_html($value); ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        <?php endif; ?>

        <?php if ($has_prices): ?>
          <section class="tour-block tour-booking" id="dates" data-tour-booking
            data-tour-id="<?= $post_id; ?>"
            data-town-from-inc="<?= (int) $excursion_params['TOWNFROMINC']; ?>"
            data-state-inc="<?= (int) $excursion_params['STATEINC']; ?>"
            data-tours="<?= (int) $excursion_params['TOURS']; ?>"
            data-check-in-beg="<?= esc_attr($excursion_params['CHECKIN_BEG'] ?? ''); ?>"
            data-nights-from="<?= esc_attr((string) ($excursion_params['NIGHTS_FROM'] ?? '')); ?>"
            data-nights-till="<?= esc_attr((string) ($excursion_params['NIGHTS_TILL'] ?? '')); ?>">

            <h2 class="tour-block__title">Выберите дату</h2>

            <?php /* До ответа Само — даты из админки, чтобы блок не прыгал */ ?>
            <div class="ui-choices tour-booking__dates" data-dates>
              <?php foreach ($checkin['dates'] as $i => $date): ?>
                <button type="button" class="ui-choice" data-date="<?= esc_attr($date->format('Ymd')); ?>"<?= $i >= 8 ? ' hidden' : ''; ?>>
                  <span class="ui-choice__label"><?= esc_html($date->format('d.m.Y')); ?></span>
                </button>
              <?php endforeach; ?>
            </div>
            <button type="button" class="tour-booking__more" data-dates-more hidden></button>

            <div class="tour-booking__field" data-nights-field hidden>
              <div class="tour-booking__label">Ночей</div>
              <div class="ui-choices" data-nights></div>
            </div>

            <div class="tour-booking__people">
              <?php foreach (['adults' => ['Взрослые', 2], 'children' => ['Дети', 0]] as $kind => [$label, $value]): ?>
                <div class="tour-booking__field">
                  <div class="tour-booking__label"><?= esc_html($label); ?></div>
                  <div class="ui-stepper" data-people="<?= esc_attr($kind); ?>">
                    <button type="button" class="ui-stepper__btn" data-step="-1">−</button>
                    <span class="tour-booking__count" data-count><?= (int) $value; ?></span>
                    <button type="button" class="ui-stepper__btn" data-step="1">+</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="tour-booking__field">
              <div class="tour-booking__label">Проживание</div>
              <div class="tour-booking__options" data-options>
                <div class="tour-booking__skeleton"></div>
              </div>
            </div>
          </section>
        <?php endif; ?>

        <?php if ($tour_excerpt !== '' || $tour_content !== ''): ?>
          <section class="tour-block">
            <h2 class="tour-block__title">О туре</h2>
            <div class="editor-content">
              <?= $tour_excerpt !== '' ? wp_kses_post(wpautop($tour_excerpt)) : ''; ?>
              <?= $tour_content; // уже прошёл the_content ?>
            </div>
          </section>
        <?php endif; ?>

      </div>

      <aside class="tour-page__aside">
        <div class="tour-block tour-widget" data-tour-widget>
          <div class="tour-widget__title"><?= esc_html($tour_title); ?></div>

          <dl class="tour-widget__rows">
            <?php if ($has_prices): ?>
              <div class="tour-widget__row" data-widget-date-row hidden>
                <dt>Заезд</dt>
                <dd data-widget-date></dd>
              </div>
            <?php endif; ?>
            <?php if ($tour_duration !== ''): ?>
              <div class="tour-widget__row">
                <dt>Продолжительность</dt>
                <dd><?= esc_html($tour_duration); ?></dd>
              </div>
            <?php endif; ?>
            <?php if ($has_prices): ?>
              <div class="tour-widget__row">
                <dt>Туристы</dt>
                <dd data-widget-people>2 взрослых</dd>
              </div>
            <?php endif; ?>
            <?php if ($tour_include_line !== ''): ?>
              <div class="tour-widget__row">
                <dt>Включено</dt>
                <dd><?= esc_html($tour_include_line); ?></dd>
              </div>
            <?php endif; ?>
          </dl>

          <div class="tour-widget__price">
            <span class="tour-widget__price-value" data-price-value><?= esc_html($price !== '' ? $price : ($has_prices ? 'Загружаем цену…' : 'Цена по запросу')); ?></span>
            <span class="tour-widget__price-note" data-price-note<?= $price === '' ? ' hidden' : ''; ?>>за человека</span>
          </div>

          <div class="tour-widget__actions">
            <?php if ($tour_booking_url !== ''): ?>
              <a class="btn btn-accent" href="<?= esc_url($tour_booking_url); ?>" target="_blank"
                rel="nofollow noopener" data-book>Забронировать</a>
            <?php endif; ?>
            <button type="button"
              class="btn <?= $tour_booking_url !== '' ? 'btn-gray' : 'btn-accent'; ?> js-tour-booking-btn"
              data-tour-id="<?= $post_id; ?>"
              data-tour-title="<?= esc_attr($tour_title); ?>"
              data-tour-price="<?= esc_attr($price); ?>"><?= $tour_booking_url !== '' ? 'Получить консультацию' : 'Оставить заявку'; ?></button>
          </div>
        </div>
      </aside>

      <div class="tour-page__main">

        <?php if ($tour_program): ?>
          <section class="tour-block accordion tour-days">
            <div class="tour-days__head">
              <h2 class="tour-block__title">Программа тура</h2>
              <?php if (count($tour_program) > 1): ?>
                <button class="tour-days__toggle accordion__toggle-all" type="button">Раскрыть все</button>
              <?php endif; ?>
            </div>

            <div class="tour-days__list">
              <?php foreach ($tour_program as $i => $day): ?>
                <?php $day_title = $day['title'] !== '' ? $day['title'] : 'День ' . ($i + 1); ?>
                <?php if ($day['text'] === ''): ?>
                  <div class="tour-day"><div class="tour-day__name"><?= esc_html($day_title); ?></div></div>
                <?php else: ?>
                  <div class="accordion__item tour-day<?= $i === 0 ? ' is-open' : ''; ?>">
                    <button class="accordion__btn tour-day__btn" type="button">
                      <span><?= esc_html($day_title); ?></span>
                      <svg class="tour-day__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div class="accordion__panel"<?= $i === 0 ? '' : ' hidden'; ?>>
                      <div class="tour-day__text editor-content"><?= wp_kses_post($day['text']); ?></div>
                    </div>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>

        <?php if ($tour_included !== '' || $tour_not_included !== ''): ?>
          <section class="tour-block tour-costs">
            <?php if ($tour_included !== ''): ?>
              <div class="tour-costs__col tour-costs__col--in">
                <h2 class="tour-block__title">В стоимость входит</h2>
                <div class="tour-costs__text editor-content"><?= wp_kses_post($tour_included); ?></div>
              </div>
            <?php endif; ?>
            <?php if ($tour_not_included !== ''): ?>
              <div class="tour-costs__col tour-costs__col--out">
                <h2 class="tour-block__title">Оплачивается отдельно</h2>
                <div class="tour-costs__text editor-content"><?= wp_kses_post($tour_not_included); ?></div>
              </div>
            <?php endif; ?>
          </section>
        <?php endif; ?>

        <?php if ($tour_extra !== ''): ?>
          <section class="tour-block">
            <h2 class="tour-block__title">Важно знать</h2>
            <div class="editor-content"><?= wp_kses_post($tour_extra); ?></div>
          </section>
        <?php endif; ?>

      </div>
    </div>

    <?php if ($similar_ids): ?>
      <section class="tour-similar">
        <h2 class="h2 tour-similar__title">Похожие туры</h2>
        <div class="tour-similar__grid" data-similar-tours>
          <?php foreach ($similar_ids as $similar_id) {
            set_query_var('tour', ['id' => $similar_id, 'lazy_image' => true]);
            get_template_part('template-parts/tour/card');
          } ?>
        </div>
      </section>
    <?php endif; ?>

  </div>

  <?php /* Мобилка: цена и кнопка всегда под рукой */ ?>
  <div class="tour-bar" data-tour-bar>
    <div class="tour-bar__price">
      <span class="tour-bar__value" data-price-value><?= esc_html($price !== '' ? $price : 'Цена по запросу'); ?></span>
      <span class="tour-bar__note" data-price-note<?= $price === '' ? ' hidden' : ''; ?>>за человека</span>
    </div>
    <?php if ($has_prices): ?>
      <a class="btn btn-accent sm" href="#dates">Выбрать дату</a>
    <?php elseif ($tour_booking_url !== ''): ?>
      <a class="btn btn-accent sm" href="<?= esc_url($tour_booking_url); ?>" target="_blank" rel="nofollow noopener">Забронировать</a>
    <?php else: ?>
      <button type="button" class="btn btn-accent sm js-tour-booking-btn" data-tour-id="<?= $post_id; ?>"
        data-tour-title="<?= esc_attr($tour_title); ?>" data-tour-price="<?= esc_attr($price); ?>">Оставить заявку</button>
    <?php endif; ?>
  </div>

</main>

<?php get_footer(); ?>
