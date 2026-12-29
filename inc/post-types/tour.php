<?php

/**
 * Обычные туры: CPT `tour`, таксономия `tour_type` («Типы туров»).
 *
 * Событийные туры — другой CPT: `event` в custom-post-event.php (типы: event_tour_type).
 */

add_filter('region_taxonomy_post_types', function ($types) {
  $types[] = 'tour';
  return array_values(array_unique($types));
}, 5);

add_filter('resort_taxonomy_post_types', function ($types) {
  $types[] = 'tour';
  return array_values(array_unique($types));
}, 5);

add_action('init', function () {

  // Только для CPT `tour`. У CPT `event` своя таксономия event_tour_type (custom-post-event.php).
  register_taxonomy('tour_type', ['tour'], [
    'labels' => [
      'name' => 'Типы туров',
      'singular_name' => 'Тип тура',
      'search_items' => 'Найти тип',
      'all_items' => 'Все типы',
      'edit_item' => 'Редактировать тип',
      'update_item' => 'Обновить тип',
      'add_new_item' => 'Добавить тип',
      'new_item_name' => 'Новый тип',
      'menu_name' => 'Типы туров',
    ],
    'public' => true,
    'show_ui' => true,
    'show_admin_column' => true,
    'show_in_rest' => true,
    'hierarchical' => true,
    'rewrite' => false,
    'query_var' => true,
  ]);

  register_taxonomy('tour_include', ['tour'], [
    'labels' => [
      'name' => 'Включено в тур',
      'singular_name' => 'Пункт включено',
      'search_items' => 'Найти',
      'all_items' => 'Все пункты',
      'edit_item' => 'Редактировать',
      'update_item' => 'Обновить',
      'add_new_item' => 'Добавить пункт',
      'new_item_name' => 'Новый пункт',
      'menu_name' => 'Включено в тур',
    ],
    'public' => true,
    'show_ui' => true,
    'show_admin_column' => true,
    'show_in_rest' => true,

    'hierarchical' => false,

    'rewrite' => false,
    'query_var' => true,
  ]);

}, 9);
add_action('init', function () {

  register_post_type('tour', [
    'labels' => [
      'name' => 'Туры',
      'singular_name' => 'Тур',
      'add_new' => 'Добавить тур',
      'add_new_item' => 'Новый тур',
      'edit_item' => 'Редактировать тур',
      'new_item' => 'Новый тур',
      'view_item' => 'Смотреть тур',
      'search_items' => 'Искать туры',
      'not_found' => 'Не найдено',
      'not_found_in_trash' => 'Не найдено в корзине',
      'menu_name' => 'Туры',
    ],

    'public' => true,
    'publicly_queryable' => true,

    'show_ui' => true,
    'show_in_menu' => true,
    'show_in_rest' => true,
    'menu_position' => 23,
    'menu_icon' => 'dashicons-location-alt',

    'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'page-attributes', 'revisions'],

    'taxonomies' => ['region', 'resort', 'tour_type', 'tour_include'],

    'has_archive' => false,
    'rewrite' => false,
    'query_var' => true,
  ]);

}, 10);

add_action('pre_get_posts', function ($query) {
  if (is_admin() && $query->is_main_query()) {
    $screen = get_current_screen();
    if ($screen && $screen->post_type === 'tour' && $screen->id === 'edit-tour') {
      $query->set('orderby', 'menu_order');
      $query->set('order', 'ASC');
    }
  }
});

add_action('init', function () {
  if (taxonomy_exists('region')) {
    register_taxonomy_for_object_type('region', 'tour');
  }
  if (taxonomy_exists('resort')) {
    register_taxonomy_for_object_type('resort', 'tour');
  }
  if (taxonomy_exists('tour_type')) {
    register_taxonomy_for_object_type('tour_type', 'tour');
  }
  if (taxonomy_exists('tour_include')) {
    register_taxonomy_for_object_type('tour_include', 'tour');
  }
}, 30);

add_action('init', function () {
  if (!taxonomy_exists('tour_include'))
    return;

  $defaults = ['Экскурсии', 'Трансфер', 'Страховка', 'Отель'];

  foreach ($defaults as $name) {
    if (!term_exists($name, 'tour_include')) {
      wp_insert_term($name, 'tour_include');
    }
  }
}, 31);

add_action('acf/init', function () {
  if (!function_exists('acf_add_local_field_group'))
    return;

  acf_add_local_field_group([
    'key' => 'group_tour_include_term',
    'title' => 'Включено в тур — иконка',
    'fields' => [
      [
        'key' => 'field_tour_include_icon',
        'label' => 'Иконка',
        'name' => 'tour_include_icon',
        'type' => 'image',
        'return_format' => 'array',
        'preview_size' => 'thumbnail',
        'library' => 'all',
        'wrapper' => ['width' => '50'],
      ],
    ],
    'location' => [
      [
        [
          'param' => 'taxonomy',
          'operator' => '==',
          'value' => 'tour_include',
        ],
      ],
    ],
  ]);
});

add_filter('query_vars', function ($vars) {
  if (!in_array('country_in_path', $vars, true))
    $vars[] = 'country_in_path';
  if (!in_array('country_tours', $vars, true))
    $vars[] = 'country_tours';
  return $vars;
});

if (!function_exists('bsi_normalize_country_ids')) {
  function bsi_normalize_country_ids($value): array
  {
    if ($value instanceof WP_Post) {
      $id = (int) $value->ID;
      return $id > 0 ? [$id] : [];
    }

    if (is_numeric($value)) {
      $id = (int) $value;
      return $id > 0 ? [$id] : [];
    }

    if (!is_array($value)) {
      return [];
    }

    $ids = [];
    foreach ($value as $item) {
      if ($item instanceof WP_Post) {
        $ids[] = (int) $item->ID;
      } elseif (is_numeric($item)) {
        $ids[] = (int) $item;
      }
    }

    $ids = array_values(array_unique(array_filter($ids, static function ($id) {
      return $id > 0;
    })));

    return $ids;
  }
}

if (!function_exists('bsi_get_tour_country_ids')) {
  function bsi_get_tour_country_ids(int $post_id): array
  {
    if (!function_exists('get_field') || $post_id <= 0) {
      return [];
    }
    return bsi_normalize_country_ids(get_field('tour_country', $post_id));
  }
}

if (!function_exists('bsi_get_tour_primary_country_id')) {
  function bsi_get_tour_primary_country_id(int $post_id): int
  {
    $ids = bsi_get_tour_country_ids($post_id);
    return !empty($ids) ? (int) $ids[0] : 0;
  }
}

if (!function_exists('bsi_get_country_flag_url')) {
  function bsi_get_country_flag_url(int $country_id): string
  {
    if ($country_id <= 0 || !function_exists('get_field')) {
      return '';
    }
    $flag_field = get_field('flag', $country_id);
    if (!$flag_field) {
      return '';
    }
    if (is_array($flag_field) && !empty($flag_field['url'])) {
      return (string) $flag_field['url'];
    }
    if (is_string($flag_field)) {
      return (string) $flag_field;
    }

    return '';
  }
}

if (!function_exists('bsi_get_tour_country_entries')) {
  /**
   * Страны тура по порядку ACF (флаги и строка локации через {@see bsi_format_tour_country_location_line()}).
   *
   * @return array<int, array{id: int, title: string, flag_url: string}>
   */
  function bsi_get_tour_country_entries(int $post_id): array
  {
    $out = [];
    foreach (bsi_get_tour_country_ids($post_id) as $cid) {
      $cid = (int) $cid;
      if ($cid <= 0) {
        continue;
      }
      $out[] = [
        'id'       => $cid,
        'title'    => (string) get_the_title($cid),
        'flag_url' => bsi_get_country_flag_url($cid),
      ];
    }

    return $out;
  }
}

if (!function_exists('bsi_format_tour_country_location_line')) {
  /**
   * Строка локации карточки тура: primary, затем остальные страны через запятую (порядок как в $entries).
   *
   * @param array<int, array{id?: int, title?: string}> $entries
   */
  function bsi_format_tour_country_location_line(int $primary_id, array $entries): string
  {
    $primary_title = $primary_id > 0 ? trim((string) get_the_title($primary_id)) : '';
    $others = [];
    foreach ($entries as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $eid = isset($entry['id']) ? (int) $entry['id'] : 0;
      if ($eid <= 0 || $eid === $primary_id) {
        continue;
      }
      $t = isset($entry['title']) ? trim((string) $entry['title']) : '';
      if ($t !== '') {
        $others[] = $t;
      }
    }
    if ($primary_title !== '' && !empty($others)) {
      return $primary_title . ', ' . implode(', ', $others);
    }
    if ($primary_title !== '') {
      return $primary_title;
    }

    return implode(', ', $others);
  }
}

if (!function_exists('bsi_get_homepage_featured_tour_ids')) {
  /**
   * Туры, выбранные для слайдера на главной (ACF relationship на странице «Главная»).
   * Порядок массива = порядок слайдов. Пустой массив — поле не задано (использовать fallback).
   */
  function bsi_get_homepage_featured_tour_ids(): array
  {
    if (!function_exists('get_field')) {
      return [];
    }
    $front_page_id = (int) get_option('page_on_front');
    if ($front_page_id <= 0) {
      return [];
    }
    $acf_ids = get_field('homepage_tour_items', $front_page_id);
    if (empty($acf_ids) || !is_array($acf_ids)) {
      return [];
    }

    return array_values(array_filter(array_map('intval', $acf_ids)));
  }
}

if (!function_exists('bsi_build_tour_country_meta_query')) {
  function bsi_build_tour_country_meta_query(int $country_id): array
  {
    $country_id = (int) $country_id;
    if ($country_id <= 0) {
      return [];
    }

    return [
      'relation' => 'OR',
      [
        'key'     => 'tour_country',
        'value'   => $country_id,
        'compare' => '=',
      ],
      [
        'key'     => 'tour_country',
        'value'   => '"' . $country_id . '"',
        'compare' => 'LIKE',
      ],
    ];
  }
}

if (!function_exists('bsi_country_tour_candidate_ids_cache_version')) {
  function bsi_country_tour_candidate_ids_cache_version(): int
  {
    return max(1, (int) get_option('bsi_country_tour_ids_cache_ver', 1));
  }
}

if (!function_exists('bsi_country_tour_candidate_ids_cache_bump')) {
  function bsi_country_tour_candidate_ids_cache_bump(): void
  {
    $v = bsi_country_tour_candidate_ids_cache_version();
    update_option('bsi_country_tour_ids_cache_ver', $v + 1, false);
  }
}

if (!function_exists('bsi_country_tour_candidate_ids_transient_key')) {
  function bsi_country_tour_candidate_ids_transient_key(int $country_id): string
  {
    $country_id = (int) $country_id;

    return 'bsi_tour_ids_country_' . $country_id . '_' . bsi_country_tour_candidate_ids_cache_version();
  }
}

if (!function_exists('bsi_get_country_tour_candidate_ids_uncached')) {
  /**
   * ID опубликованных туров с tour_country (без фильтра срока показа; тяжёлый meta_query).
   *
   * @return int[]
   */
  function bsi_get_country_tour_candidate_ids_uncached(int $country_id): array
  {
    $country_id = (int) $country_id;
    if ($country_id <= 0) {
      return [];
    }

    $meta_query = bsi_build_tour_country_meta_query($country_id);
    if ($meta_query === []) {
      return [];
    }

    $q = new WP_Query([
      'post_type'              => 'tour',
      'post_status'            => 'publish',
      'posts_per_page'         => -1,
      'fields'                 => 'ids',
      'meta_query'             => $meta_query,
      'orderby'                => 'title',
      'order'                  => 'ASC',
      'no_found_rows'          => true,
      'bsi_skip_schedule'      => true,
      'update_post_meta_cache' => false,
      'update_post_term_cache' => false,
    ]);

    return array_values(
      array_unique(
        array_filter(
          array_map('intval', is_array($q->posts ?? null) ? $q->posts : [])
        )
      )
    );
  }
}

if (!function_exists('bsi_get_country_tour_candidate_ids_cached')) {
  /**
   * Кандидаты для страницы country/{slug}/tours: кеш на 15 мин + глобальная версия на save_post тура.
   * Расписание применять в PHP: {@see bsi_schedule_filter_post__in_ids()}.
   *
   * @return int[]
   */
  function bsi_get_country_tour_candidate_ids_cached(int $country_id): array
  {
    $country_id = (int) $country_id;
    if ($country_id <= 0) {
      return [];
    }

    if (is_user_logged_in() && current_user_can('edit_posts')) {
      return bsi_get_country_tour_candidate_ids_uncached($country_id);
    }

    $key = bsi_country_tour_candidate_ids_transient_key($country_id);
    $cached = get_transient($key);
    if (is_array($cached)) {
      return array_values(
        array_unique(
          array_filter(array_map('intval', $cached))
        )
      );
    }

    $ids = bsi_get_country_tour_candidate_ids_uncached($country_id);
    set_transient($key, $ids, 15 * MINUTE_IN_SECONDS);

    return $ids;
  }
}

add_action('transition_post_status', static function (
  string $new_status,
  string $old_status,
  WP_Post $post
): void {
  if (($post->post_type ?? '') !== 'tour') {
    return;
  }
  if ($old_status !== 'publish' && $new_status !== 'publish') {
    return;
  }
  bsi_country_tour_candidate_ids_cache_bump();
}, 10, 3);

add_action('save_post_tour', static function (int $post_id, WP_Post $post, bool $update): void {
  if (
    wp_is_post_revision($post_id)
    || (defined('DOING_AUTOSAVE') && constant('DOING_AUTOSAVE'))
    || !$update
    || $post->post_status !== 'publish'
  ) {
    return;
  }
  bsi_country_tour_candidate_ids_cache_bump();
}, 99, 3);

add_action('init', function () {

  add_rewrite_rule(
    '^country/([^/]+)/tours/?$',
    'index.php?country_tours=$matches[1]',
    'top'
  );

  // Пагинация каталога: без этого правила /tours/page/2/ попадал под
  // правило одиночного тура и отдавал 404, из-за чего у направления
  // были доступны только первые 12 туров из списка.
  add_rewrite_rule(
    '^country/([^/]+)/tours/page/([0-9]{1,})/?$',
    'index.php?country_tours=$matches[1]&paged=$matches[2]',
    'top'
  );

  add_rewrite_rule(
    '^country/([^/]+)/tours/([^/]+)/?$',
    'index.php?post_type=tour&name=$matches[2]&country_in_path=$matches[1]',
    'top'
  );

}, 25);

add_filter('post_type_link', function ($post_link, $post) {
  if ($post->post_type !== 'tour')
    return $post_link;

  $country_id = bsi_get_tour_primary_country_id((int) $post->ID);

  if (!$country_id)
    return $post_link;

  $country_slug = get_post_field('post_name', $country_id);
  if (!$country_slug)
    return $post_link;

  return trailingslashit(home_url('/country/' . $country_slug . '/tours/' . $post->post_name));
}, 10, 2);

add_action('template_redirect', function () {
  if (!is_singular('tour'))
    return;

  $country_in_path = get_query_var('country_in_path');
  if (!$country_in_path)
    return;

  $tour_id = get_queried_object_id();
  if (!$tour_id)
    return;

  $country_ids = bsi_get_tour_country_ids((int) $tour_id);
  $country_id = !empty($country_ids) ? (int) $country_ids[0] : 0;

  if (!$country_id)
    return;

  $real_country_slug = get_post_field('post_name', $country_id);

  if ($real_country_slug && $real_country_slug !== $country_in_path) {
    $requested_country = get_page_by_path($country_in_path, OBJECT, 'country');
    $requested_country_id = ($requested_country instanceof WP_Post) ? (int) $requested_country->ID : 0;

    if ($requested_country_id && in_array($requested_country_id, $country_ids, true)) {
      return;
    }

    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    return;
  }
});

add_action('template_redirect', function () {
  $country_slug = get_query_var('country_tours');
  if (empty($country_slug))
    return;

  $country = get_page_by_path($country_slug, OBJECT, 'country');
  if (!$country) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    return;
  }

  // На /tours/page/2/ основной запрос записей не находит, и WordPress
  // успевает пометить его как 404 в handle_404() — до того, как мы
  // подключим шаблон. Контент при этом отдавался верный, но со
  // статусом 404: поисковики такие страницы выбрасывают из индекса.
  global $wp_query;
  $wp_query->is_404 = false;
  status_header(200);

  global $country_tours_data;
  $country_tours_data = [
    'country' => $country,
    'country_slug' => $country_slug,
  ];

  $template = locate_template('country-tours.php');
  if ($template) {
    include $template;
    exit;
  }

  global $wp_query;
  $wp_query->set_404();
  status_header(404);
  exit;
});

add_action('acf/init', function () {
  if (!function_exists('acf_add_local_field_group'))
    return;

  acf_add_local_field_group([
    'key' => 'group_tour_geo',
    'title' => 'Тур — ГЕО',
    'position' => 'acf_after_title',
    'menu_order' => 0,
    'fields' => [
      [
        'key' => 'field_tour_country',
        'label' => 'Страна',
        'name' => 'tour_country',
        'type' => 'post_object',
        'post_type' => ['country'],
        'return_format' => 'id',
        'multiple' => 1,
        'ui' => 1,
        'ajax' => 1,
        'required' => 1,
        'wrapper' => ['width' => '100'],
        'instructions' => 'Выберите одну или несколько стран тура. Первая выбранная страна используется как главная для канонического URL.',
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_tour_main',
    'title' => 'Тур — Основная информация',
    'position' => 'normal',
    'menu_order' => 10,
    'fields' => [
      [
        'key' => 'field_tour_samo_code',
        'label' => 'Код само',
        'name' => 'tour_samo_code',
        'type' => 'text',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 12345',
        'instructions' => 'Код тура в системе SamoTour',
      ],
      [
        'key' => 'field_tour_price_from',
        'label' => 'Цена от',
        'name' => 'price_from',
        'type' => 'text',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 50000 или от 50 000 руб',
        'instructions' => 'Цена в рублях (можно указать текст)',
      ],
      [
        'key' => 'field_tour_show_price_from',
        'label' => 'Показывать "от" перед ценой',
        'name' => 'show_price_from',
        'type' => 'true_false',
        'ui' => 1,
        'default_value' => 0,
        'instructions' => 'Если включено, перед ценой будет добавлен префикс "от"',
        'wrapper' => ['width' => '50'],
      ],
      [
        'key' => 'field_tour_nights',
        'label' => 'Количество ночей',
        'name' => 'tour_nights',
        'type' => 'number',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 7',
        'instructions' => 'Количество ночей в туре',
      ],
      [
        'key' => 'field_tour_checkin_dates',
        'label' => 'Даты заездов',
        'name' => 'tour_checkin_dates',
        'type' => 'text',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 15 марта, 22 марта, 29 марта',
        'instructions' => 'Даты заездов (можно указать несколько через запятую)',
      ],
      [
        'key' => 'field_tour_excursions_count',
        'label' => 'Количество экскурсий',
        'name' => 'tour_excursions_count',
        'type' => 'number',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 5',
        'instructions' => 'Количество экскурсий в туре',
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_tour_booking',
    'title' => 'Тур — Бронирование',
    'position' => 'normal',
    'menu_order' => 20,
    'fields' => [
      [
        'key' => 'field_tour_booking_url',
        'label' => 'Ссылка для бронирования',
        'name' => 'tour_booking_url',
        'type' => 'url',
        'wrapper' => ['width' => '100'],
        'placeholder' => 'https://...',
        'instructions' => 'Обычная ссылка для бронирования или ссылка на поиск экскурсии из Самотура (https://online.bsigroup.ru/search_excursion?TOWNFROMINC=1&STATEINC=32&TOURINC=635). Если это ссылка на поиск экскурсии, будут автоматически загружены цены по звездности отелей.',
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_tour_program',
    'title' => 'Тур — Программа',
    'position' => 'normal',
    'menu_order' => 30,
    'fields' => [
      [
        'key' => 'field_tour_duration',
        'label' => 'Продолжительность',
        'name' => 'tour_duration',
        'type' => 'text',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Например: 7 дней / 6 ночей',
      ],
      [
        'key' => 'field_tour_route',
        'label' => 'Маршрут',
        'name' => 'tour_route',
        'type' => 'text',
        'wrapper' => ['width' => '50'],
        'placeholder' => 'Денпасар – Джимбаран – Убуд – Север Бали – ...',
      ],
      [
        'key' => 'field_tour_program',
        'label' => 'Программа тура (по дням)',
        'name' => 'tour_program',
        'type' => 'repeater',
        'layout' => 'block',
        'button_label' => 'Добавить день',
        'sub_fields' => [
          [
            'key' => 'field_tour_program_day_title',
            'label' => 'Заголовок дня',
            'name' => 'day_title',
            'type' => 'text',
            'wrapper' => ['width' => '30'],
            'placeholder' => 'День 1 / Прилет / ...',
          ],
          [
            'key' => 'field_tour_program_day_content',
            'label' => 'Описание дня',
            'name' => 'day_content',
            'type' => 'wysiwyg',
            'tabs' => 'all',
            'toolbar' => 'full',
            'media_upload' => 0,
            'wrapper' => ['width' => '70'],
          ],
        ],
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_tour_included',
    'title' => 'Тур — Включено/Не включено',
    'position' => 'normal',
    'menu_order' => 40,
    'fields' => [
      [
        'key' => 'field_tour_included',
        'label' => 'В стоимость включено',
        'name' => 'tour_included',
        'type' => 'wysiwyg',
        'tabs' => 'all',
        'toolbar' => 'full',
        'media_upload' => 0,
      ],
      [
        'key' => 'field_tour_not_included',
        'label' => 'В стоимость не включено',
        'name' => 'tour_not_included',
        'type' => 'wysiwyg',
        'tabs' => 'all',
        'toolbar' => 'full',
        'media_upload' => 0,
      ],
      [
        'key' => 'field_tour_extra',
        'label' => 'Дополнительно',
        'name' => 'tour_extra',
        'type' => 'wysiwyg',
        'tabs' => 'all',
        'toolbar' => 'full',
        'media_upload' => 0,
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_tour_media',
    'title' => 'Тур — Медиа',
    'position' => 'normal',
    'menu_order' => 50,
    'fields' => [
      [
        'key' => 'field_tour_gallery',
        'label' => 'Галерея тура',
        'name' => 'tour_gallery',
        'type' => 'gallery',
        'return_format' => 'array',
        'preview_size' => 'medium',
        'insert' => 'append',
        'library' => 'all',
        'min' => 0,
        'max' => 30,
        'wrapper' => ['width' => '100'],
      ],
    ],
    'location' => [
      [
        [
          'param' => 'post_type',
          'operator' => '==',
          'value' => 'tour',
        ],
      ],
    ],
  ]);
});


// Колонка "Страна" в списке туров
add_filter('manage_tour_posts_columns', function ($columns) {
  $new = [];
  foreach ($columns as $key => $value) {
    $new[$key] = $value;
    if ($key === 'title') {
      $new['tour_samo_col']    = 'Код само';
      $new['tour_country_col'] = 'Страна';
    }
  }
  return $new;
});

add_action('manage_tour_posts_custom_column', function ($column, $post_id) {
  if ($column === 'tour_samo_col') {
    $code = get_field('tour_samo_code', $post_id);
    echo $code ? esc_html($code) : '—';
  }
  if ($column === 'tour_country_col') {
    $country_ids = bsi_get_tour_country_ids((int) $post_id);
    if (empty($country_ids)) {
      echo '—';
      return;
    }

    $titles = [];
    foreach ($country_ids as $country_id) {
      $title = get_the_title($country_id);
      if ($title) {
        $titles[] = $title;
      }
    }

    echo !empty($titles) ? esc_html(implode(', ', $titles)) : '—';
  }
}, 10, 2);

add_filter('manage_edit-tour_sortable_columns', function ($columns) {
  $columns['tour_samo_col'] = 'tour_samo_code';
  return $columns;
});

add_action('pre_get_posts', function ($query) {
  if (!is_admin() || !$query->is_main_query()) return;
  $screen = get_current_screen();
  if (!$screen || $screen->id !== 'edit-tour') return;

  if ($query->get('orderby') === 'tour_samo_code') {
    $query->set('meta_key', 'tour_samo_code');
    $query->set('orderby', 'meta_value');
  }
}, 10);

// Фильтр по стране
add_action('restrict_manage_posts', function ($post_type) {
  if ($post_type !== 'tour') return;

  $countries = get_posts([
    'post_type'      => 'country',
    'posts_per_page' => -1,
    'orderby'        => 'title',
    'order'          => 'ASC',
  ]);

  $selected = isset($_GET['tour_country_filter']) ? (int) $_GET['tour_country_filter'] : 0;

  $samo_search    = isset($_GET['tour_samo_search']) ? sanitize_text_field($_GET['tour_samo_search']) : '';
  $no_samo        = !empty($_GET['tour_no_samo']);

  printf(
    '<input type="text" name="tour_samo_search" value="%s" placeholder="Код само..." style="float:none;margin-right:6px;">',
    esc_attr($samo_search)
  );

  printf(
    '<label style="margin-right:10px;"><input type="checkbox" name="tour_no_samo" value="1"%s style="margin-right:4px;">Без кода само</label>',
    checked($no_samo, true, false)
  );

  echo '<select name="tour_country_filter">';
  echo '<option value="">Все страны</option>';
  foreach ($countries as $country) {
    printf(
      '<option value="%d"%s>%s</option>',
      $country->ID,
      selected($selected, $country->ID, false),
      esc_html($country->post_title)
    );
  }
  echo '</select>';
});

add_action('pre_get_posts', function ($query) {
  if (!is_admin() || !$query->is_main_query()) return;
  $screen = get_current_screen();
  if (!$screen || $screen->post_type !== 'tour' || $screen->id !== 'edit-tour') return;

  $country_filter = isset($_GET['tour_country_filter']) ? (int) $_GET['tour_country_filter'] : 0;
  $samo_search    = isset($_GET['tour_samo_search']) ? sanitize_text_field($_GET['tour_samo_search']) : '';

  $meta_query = [];

  if ($country_filter) {
    $meta_query[] = bsi_build_tour_country_meta_query((int) $country_filter);
  }

  if ($samo_search !== '') {
    $meta_query[] = [
      'key'     => 'tour_samo_code',
      'value'   => $samo_search,
      'compare' => 'LIKE',
    ];
  } elseif (!empty($_GET['tour_no_samo'])) {
    $meta_query[] = [
      'relation' => 'OR',
      ['key' => 'tour_samo_code', 'compare' => 'NOT EXISTS'],
      ['key' => 'tour_samo_code', 'value' => '', 'compare' => '='],
    ];
  }

  if (!empty($meta_query)) {
    $meta_query['relation'] = 'AND';
    $query->set('meta_query', $meta_query);
  }
}, 15);

add_filter('acf/fields/post_object/query/key=field_tour_country', function ($args) {
  $args['post_parent'] = 0;
  return $args;
}, 10, 1);

add_filter('wpseo_breadcrumb_links', function ($links) {

  $country_slug = get_query_var('country_tours');
  if (!empty($country_slug)) {
    $country = get_page_by_path($country_slug, OBJECT, 'country');
    if (!$country)
      return $links;

    $countries_page = get_page_by_path('strany');

    $new = [];
    $new[] = ['url' => home_url('/'), 'text' => 'Главная'];

    if ($countries_page) {
      $new[] = ['url' => get_permalink($countries_page->ID), 'text' => $countries_page->post_title ?: 'Страны'];
    } else {
      $new[] = ['url' => get_post_type_archive_link('country'), 'text' => 'Страны'];
    }

    $new[] = ['url' => get_permalink($country->ID), 'text' => $country->post_title];
    $new[] = ['text' => 'Туры'];

    return $new;
  }

  if (is_singular('tour')) {
    $tour_id = get_queried_object_id();
    if (!$tour_id)
      return $links;

    $country_id = bsi_get_tour_primary_country_id((int) $tour_id);

    if (!$country_id)
      return $links;

    $country_slug = get_post_field('post_name', $country_id);
    $country_title = get_the_title($country_id);
    if (!$country_slug || !$country_title)
      return $links;

    $countries_page = get_page_by_path('strany');
    $countries_url = $countries_page ? get_permalink($countries_page->ID) : get_post_type_archive_link('country');

    $tour_list_url = home_url('/country/' . $country_slug . '/tours/');

    $new = [];
    $new[] = ['url' => home_url('/'), 'text' => 'Главная'];

    if ($countries_url) {
      $new[] = ['url' => $countries_url, 'text' => $countries_page ? ($countries_page->post_title ?: 'Страны') : 'Страны'];
    }

    $new[] = ['url' => get_permalink($country_id), 'text' => $country_title];
    $new[] = ['url' => $tour_list_url, 'text' => 'Туры'];
    $new[] = ['text' => get_the_title($tour_id)];

    return $new;
  }

  return $links;
});

add_filter('wpseo_canonical', function ($canonical) {
  if (!is_singular('tour')) {
    return $canonical;
  }

  $tour_id = get_queried_object_id();
  if (!$tour_id) {
    return $canonical;
  }

  $primary_country_id = bsi_get_tour_primary_country_id((int) $tour_id);
  if (!$primary_country_id) {
    return $canonical;
  }

  $country_slug = get_post_field('post_name', $primary_country_id);
  $tour_slug = get_post_field('post_name', $tour_id);
  if (!$country_slug || !$tour_slug) {
    return $canonical;
  }

  return trailingslashit(home_url('/country/' . $country_slug . '/tours/' . $tour_slug));
});

/** Раздел экскурсионных туров: каталог /tury/, туры страны, страница тура. */
function bsi_is_tours_section(): bool
{
  return is_page_template('page-tours.php') || is_singular('tour') || get_query_var('country_tours');
}

/** Название страны текущей страницы туров — её поиск выбирает сразу. На /tury/ пусто. */
function bsi_tours_section_country(): string
{
  $slug = (string) get_query_var('country_tours');
  if ($slug !== '') {
    $country = get_page_by_path($slug, OBJECT, 'country');
    return $country ? get_the_title($country) : '';
  }

  $country_id = is_singular('tour') ? bsi_get_tour_primary_country_id(get_queried_object_id()) : 0;

  return $country_id ? get_the_title($country_id) : '';
}
