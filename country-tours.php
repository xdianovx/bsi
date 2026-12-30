<?php
global $country_tours_data;

$country = $country_tours_data['country'] ?? null;
$country_slug = $country_tours_data['country_slug'] ?? '';

if (!$country instanceof WP_Post) {
  $country = get_queried_object();
  $country_slug = $country ? $country->post_name : '';
}

$country_id = $country ? (int) $country->ID : 0;
$country_title = $country ? (string) $country->post_title : '';

$country_title_prepositional = '';
if ($country_id && function_exists('get_field')) {
  $country_case_fields = [
    'country_title_prepositional',
    'country_name_prepositional',
    'title_prepositional',
    'name_prepositional',
  ];

  foreach ($country_case_fields as $field_name) {
    $value = trim((string) get_field($field_name, $country_id));
    if ($value !== '') {
      $country_title_prepositional = $value;
      break;
    }
  }
}

if ($country_title_prepositional === '' && $country_title !== '') {
  $country_prepositional_map = [
    'Австрия' => 'Австрию',
    'Азербайджан' => 'Азербайджан',
    'Албания' => 'Албанию',
    'Армения' => 'Армению',
    'Бахрейн' => 'Бахрейн',
    'Белоруссия' => 'Белоруссию',
    'Бельгия' => 'Бельгию',
    'Бруней' => 'Бруней',
    'Бутан' => 'Бутан',
    'Великобритания' => 'Великобританию',
    'Венгрия' => 'Венгрию',
    'Вьетнам' => 'Вьетнам',
    'Испания' => 'Испанию',
    'Италия' => 'Италию',
    'Греция' => 'Грецию',
    'Грузия' => 'Грузию',
    'Индия' => 'Индию',
    'Индонезия' => 'Индонезию',
    'Ирландия' => 'Ирландию',
    'Исландия' => 'Исландию',
    'Казахстан' => 'Казахстан',
    'Камбоджа' => 'Камбоджу',
    'Катар' => 'Катар',
    'Кипр' => 'Кипр',
    'Китай' => 'Китай',
    'Лаос' => 'Лаос',
    'Люксембург' => 'Люксембург',
    'Маврикий' => 'Маврикий',
    'Малайзия' => 'Малайзию',
    'Мальдивы' => 'Мальдивы',
    'Мьянма' => 'Мьянму',
    'Непал' => 'Непал',
    'Нидерланды' => 'Нидерланды',
    'ОАЭ' => 'ОАЭ',
    'Оман' => 'Оман',
    'Португалия' => 'Португалию',
    'Россия' => 'Россию',
    'Саудовская Аравия' => 'Саудовскую Аравию',
    'Сейшелы' => 'Сейшелы',
    'Сербия' => 'Сербию',
    'Сингапур' => 'Сингапур',
    'Словакия' => 'Словакию',
    'Словения' => 'Словению',
    'США' => 'США',
    'Таиланд' => 'Таиланд',
    'Турция' => 'Турцию',
    'Узбекистан' => 'Узбекистан',
    'Филиппины' => 'Филиппины',
    'Франция' => 'Францию',
    'Хорватия' => 'Хорватию',
    'Черногория' => 'Черногорию',
    'Чехия' => 'Чехию',
    'Швейцария' => 'Швейцарию',
    'Шри-Ланка' => 'Шри-Ланку',
    'Южная Корея' => 'Южную Корею',
    'Япония' => 'Японию',
    'Египет' => 'Египет',
  ];

  $country_title_prepositional = $country_prepositional_map[$country_title] ?? $country_title;
}

$country_tours_h1 = $country_title_prepositional !== ''
  ? 'Туры ' . (function_exists('bsi_seo_preposition_v') ? bsi_seo_preposition_v($country_title_prepositional) : 'в') . ' ' . $country_title_prepositional
  : 'Туры';

$paged = max(1, (int) get_query_var('paged'));
$per_page = 12;

$tour_candidates = $country_id > 0 && function_exists('bsi_get_country_tour_candidate_ids_cached')
  ? bsi_get_country_tour_candidate_ids_cached((int) $country_id)
  : [];

$country_tour_ids = function_exists('bsi_schedule_filter_post__in_ids')
  ? bsi_schedule_filter_post__in_ids($tour_candidates)
  : array_values(array_map('intval', $tour_candidates));

// Порядок должен совпадать с подписью сортировки и с AJAX-выдачей
$country_tour_ids = bsi_sort_tour_ids_by_price($country_tour_ids);

$total_country_tours = count($country_tour_ids);
$total_pages = ($total_country_tours > 0 && $per_page > 0)
  ? (int) ceil($total_country_tours / $per_page)
  : 0;

if ($total_pages > 0) {
  $paged = min($paged, $total_pages);
} else {
  $paged = 1;
}

$page_ids = [];
if ($total_country_tours > 0 && $per_page > 0) {
  $page_ids = array_slice($country_tour_ids, ($paged - 1) * $per_page, $per_page);
}

$tours_query = new WP_Query([
  'post_type'              => 'tour',
  'post_status'            => 'publish',
  'posts_per_page'         => $per_page,
  'post__in'               => $page_ids !== [] ? $page_ids : [0],
  'orderby'                => 'post__in',
  'no_found_rows'          => true,
  'bsi_skip_schedule'      => true,
  'update_post_meta_cache' => false,
]);

if (function_exists('bsi_schema_register_catalog')) {
  bsi_schema_register_catalog($page_ids, 'Туры');
}

$tours_query->found_posts = $total_country_tours;
$tours_query->max_num_pages = $total_pages;

/**
 * Туры страны, активные по расписанию — те же ID, что и список карточек и JS-фильтры.
 */
$region_terms = [];
if (!empty($country_tour_ids)) {
  $region_terms = wp_get_object_terms($country_tour_ids, 'region', [
    'orderby' => 'name',
    'order'   => 'ASC',
  ]);
}

/**
 * Типы туров: только те, что есть у туров этой страны (только родительские)
 */
$tour_type_terms = [];
if (!empty($country_tour_ids)) {
  $tour_type_terms = wp_get_object_terms($country_tour_ids, 'tour_type', [
    'orderby' => 'name',
    'order'   => 'ASC',
  ]);
}

$region_terms = is_wp_error($region_terms) ? [] : $region_terms;
$tour_type_terms = is_wp_error($tour_type_terms) ? [] : $tour_type_terms;
$resort_terms = bsi_country_tour_resort_terms($country_tour_ids);

/* Выбор из одного варианта ничего не фильтрует — такое поле не показываем */
$show_types = count($tour_type_terms) > 1;
$show_regions = count($region_terms) > 1;
$show_resorts = count($resort_terms) > 1;

$tours_left = max(0, $total_country_tours - $paged * $per_page);

/* Заявка открывается прямо из каталога: у тура без онлайн-брони и из пустой выдачи */
if (function_exists('bsi_enqueue_tour_booking_modal')) {
  bsi_enqueue_tour_booking_modal();
}

/* Страница виртуальная, своего класса у body нет — нужен для серого фона */
add_filter('body_class', static function (array $classes): array {
  $classes[] = 'page-country-tours';
  return $classes;
});

get_header(); ?>

<main class="site-main">

  <?php
  if (function_exists('yoast_breadcrumb')) {
    yoast_breadcrumb(
      '<div id="breadcrumbs" class="breadcrumbs"><div class="container"><p>',
      '</p></div></div>'
    );
  }
  ?>

  <section>
    <div class="container">
      <div class="coutry-page__wrap">

        <aside class="coutry-page__aside">
          <?php get_template_part('template-parts/pages/country/child-pages-menu'); ?>
        </aside>

        <div class="page-country__content">

          <div class="country-tours"
               data-tours-filter
               data-country-id="<?= (int) $country_id; ?>">

            <h1 class="h1 country-tours__title"><?= esc_html($country_tours_h1); ?></h1>

            <?php if ($total_country_tours > 0): ?>

              <?php /* Мобилка: фильтр открывается панелью на весь экран */ ?>
              <form class="tours-panel ui-filters" data-tours-form>
                <div class="tours-panel__head">
                  <span class="tours-panel__title">Фильтры</span>
                  <button type="button" class="tours-panel__close" data-tours-panel-close>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                  </button>
                </div>

                <div class="tours-panel__body">
                  <?php if ($show_types): ?>
                    <div class="ui-choices tours-panel__types" data-tours-types>
                      <button type="button" class="ui-choice is-active" data-tour-type="">
                        <span class="ui-choice__label">Все туры</span>
                      </button>
                      <?php foreach ($tour_type_terms as $t): ?>
                        <button type="button" class="ui-choice" data-tour-type="<?= (int) $t->term_id; ?>">
                          <span class="ui-choice__label"><?= esc_html($t->name); ?></span>
                        </button>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>

                  <div class="tours-panel__fields">
                    <?php if ($show_regions): ?>
                      <div class="tours-panel__field">
                        <div class="tours-filter__label">Регион</div>
                        <select name="region" data-choice="single">
                          <option value="">Все регионы</option>
                          <?php foreach ($region_terms as $t): ?>
                            <option value="<?= (int) $t->term_id; ?>"><?= esc_html($t->name); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php endif; ?>

                    <?php if ($show_resorts): ?>
                      <div class="tours-panel__field">
                        <div class="tours-filter__label">Город или курорт</div>
                        <select name="resort" data-choice="single">
                          <option value="">Все курорты</option>
                          <?php foreach ($resort_terms as $t): ?>
                            <option value="<?= (int) $t->term_id; ?>"><?= esc_html($t->name); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php endif; ?>

                    <div class="tours-panel__field">
                      <div class="tours-filter__label">Дата заезда</div>
                      <input type="text" name="date_range" placeholder="Любые даты" readonly>
                      <input type="hidden" name="date_from" value="">
                      <input type="hidden" name="date_to" value="">
                    </div>
                  </div>
                </div>

                <div class="tours-panel__foot">
                  <button type="button" class="btn btn-gray sm" data-tours-reset>Сбросить</button>
                  <button type="button" class="btn btn-accent sm" data-tours-panel-close>Показать туры</button>
                </div>
              </form>

              <div class="tours-toolbar">
                <div class="tours-toolbar__count" data-tours-count><?= esc_html(bsi_tours_count_text($total_country_tours)); ?></div>

                <button type="button" class="btn btn-white sm tours-toolbar__filters" data-tours-panel-open>
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M4 8h9M17 8h3M4 16h3M11 16h9"/><circle cx="15" cy="8" r="2"/><circle cx="9" cy="16" r="2"/></svg>
                  <span data-tours-filters-label>Фильтры</span>
                </button>

                <div class="ui-sort country-tours__sort js-dropdown">
                  <button type="button" class="js-dropdown-trigger ui-sort__trigger tours-toolbar__sort">
                    <span class="ui-sort__text country-tours__sort-text">Сначала дешевле</span>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                  </button>
                  <div class="js-dropdown-panel ui-sort__panel">
                    <div class="ui-sort__options">
                      <button type="button" class="ui-sort__option country-tours__sort-option is-active" data-value="price_asc">Сначала дешевле</button>
                      <button type="button" class="ui-sort__option country-tours__sort-option" data-value="price_desc">Сначала дороже</button>
                      <button type="button" class="ui-sort__option country-tours__sort-option" data-value="title_asc">По названию (А–Я)</button>
                      <button type="button" class="ui-sort__option country-tours__sort-option" data-value="title_desc">По названию (Я–А)</button>
                    </div>
                  </div>
                </div>
              </div>

            <?php endif; ?>

            <div class="tour-rows" data-tours-list>
              <?php if ($tours_query->have_posts()): ?>
                <?php while ($tours_query->have_posts()):
                  $tours_query->the_post(); ?>
                  <?php get_template_part('template-parts/tour/card-row', null, ['post_id' => get_the_ID()]); ?>
                <?php endwhile; ?>
              <?php else: ?>
                <div class="tour-empty">
                  <h2 class="tour-empty__title">Сейчас туров нет</h2>
                  <div class="tour-empty__actions">
                    <button type="button" class="btn btn-accent sm js-tour-booking-btn"
                      data-tour-title="<?= esc_attr($country_tours_h1); ?>">Оставить заявку</button>
                  </div>
                </div>
              <?php endif; ?>
              <?php wp_reset_postdata(); ?>
            </div>

            <button type="button" class="btn btn-white tour-rows-more" data-tours-more<?= $tours_left > 0 ? '' : ' hidden'; ?>><?= esc_html(bsi_tours_more_text($tours_left, $per_page)); ?></button>

            <?php bsi_pagination([
              'total'   => $tours_query->max_num_pages,
              'current' => $paged,
            ], [
              'class' => 'country-tours__pagination ui-pagination--on-gray',
              'attrs' => ['data-tours-pagination' => ''],
              'always' => true,
            ]); ?>

          </div>

        </div>
      </div>
    </div>
  </section>

</main>

<?php
get_footer(); ?>