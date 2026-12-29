<?php

/**
 * SEO для страниц, которые отдаёт хаб отелей: каталог курорта и карточка отеля.
 * Общий каталог страны уже описан в inc/seo.php как виртуальная подстраница.
 *
 * Фильтры Yoast перехватываются с приоритетом 20 — позже общих правил стран,
 * чтобы заголовок курорта не был затёрт заголовком страны.
 */

/**
 * Данные текущей страницы отеля, если запрос отдаёт хаб.
 *
 * @return array{hotel: array, slug: string, country: WP_Post}|null
 */
function bsi_hotels_api_seo_hotel(): ?array
{
  global $bsi_hotels_api_hotel;

  return is_array($bsi_hotels_api_hotel ?? null) ? $bsi_hotels_api_hotel : null;
}

/**
 * Курорт текущей страницы каталога.
 *
 * @return array{country: WP_Post, resort: array{slug: string, name: string}}|null
 */
function bsi_hotels_api_seo_resort(): ?array
{
  $country_slug = (string) get_query_var('country_hotels');
  if ($country_slug === '' || (string) get_query_var('country_hotel_resort') === '') {
    return null;
  }

  $country = bsi_hotels_api_country_by_path($country_slug);
  if (!$country instanceof WP_Post) {
    return null;
  }

  $resort = bsi_hotels_api_current_resort((int) $country->ID);

  return $resort ? ['country' => $country, 'resort' => $resort] : null;
}

/** Заголовок и описание страницы курорта. */
function bsi_hotels_api_seo_resort_meta(array $data): array
{
  $name = $data['resort']['name'];
  $country = $data['country']->post_title;

  /* Постраничных адресов у каталога нет — приписки «страница N» тоже. */
  $title = "Отели: {$name}, {$country} — цены, фото и бронирование";

  return [
    'title' => $title . ' | ' . get_bloginfo('name'),
    'description' => "Отели курорта {$name} ({$country}): звёздность, расположение и цена за ночь. Подбор отеля под даты и бюджет, бронирование от туроператора BSI Group.",
  ];
}

/**
 * Страна общего каталога отелей (не курорт и не карточка), если его отдаёт хаб.
 */
function bsi_hotels_api_seo_catalog_country(): ?WP_Post
{
  $slug = (string) get_query_var('country_hotels');
  if ($slug === '' || bsi_hotels_api_seo_hotel() || (string) get_query_var('country_hotel_resort') !== '') {
    return null;
  }

  $country = bsi_hotels_api_country_by_path($slug);

  return $country instanceof WP_Post && bsi_hotels_api_country_slug((int) $country->ID) !== '' ? $country : null;
}

/** «Отели в Таиланде — цены, фото и бронирование» — та же фраза, что в H1. */
function bsi_hotels_api_seo_catalog_title(WP_Post $country): string
{
  return bsi_hotels_api_catalog_heading($country) . ' — цены, фото и бронирование | ' . get_bloginfo('name');
}

/**
 * «Отели в Таиланде», «Отели на Мальдивах». Падеж страны неизвестен —
 * «Отели: Танзания», чтобы не вышло «в Танзания».
 */
function bsi_hotels_api_catalog_heading(WP_Post $country): string
{
  $name = (string) $country->post_title;
  $where = bsi_hotels_api_is_virtual_country($country)
    ? (bsi_country_locative_map()[$name] ?? '')
    : trim((string) bsi_country_locative_title((int) $country->ID));
  if ($where === '' || ($where === $name && !isset(bsi_country_locative_map()[$name]))) {
    return 'Отели: ' . $name;
  }

  $islands = ['Мальдивы', 'Филиппины', 'Шри-Ланка', 'Кипр', 'Куба', 'Мальта', 'Маврикий', 'Сейшелы', 'Сейшельские острова', 'Ямайка', 'Мадагаскар'];
  $prep = in_array($name, $islands, true) ? 'на' : bsi_seo_preposition_v($where);

  return "Отели {$prep} {$where}";
}

/** Заголовок и описание карточки отеля. */
function bsi_hotels_api_seo_hotel_meta(array $data): array
{
  $hotel = $data['hotel'];
  $name = (string) $hotel['name'];
  $stars = (int) ($hotel['stars'] ?? 0);
  $city = (string) ($hotel['city']['name'] ?? '');
  $country = (string) ($hotel['country']['name'] ?? $data['country']->post_title);

  $place = $city !== '' ? "{$city}, {$country}" : $country;
  $stars_text = $stars ? " {$stars}*" : '';

  $description = "{$name}{$stars_text} — {$place}.";

  // Та же цена, что на плитках /hotels/: в рублях, на одного человека.
  $price = bsi_hotels_api_person_price($hotel['price_from'] ?? null);
  if ($price !== '') {
    $description .= " Цены от {$price} за ночь на человека.";
  }

  $description .= ' Номера, удобства и условия проживания. Бронирование от туроператора BSI Group.';

  return [
    'title' => "{$name}{$stars_text}, {$place} | " . get_bloginfo('name'),
    'description' => $description,
  ];
}

/** Заголовок и описание текущей страницы хаба; пусто — страница не наша. */
function bsi_hotels_api_seo_meta(): array
{
  $hotel = bsi_hotels_api_seo_hotel();
  if ($hotel) {
    return bsi_hotels_api_seo_hotel_meta($hotel);
  }

  $resort = bsi_hotels_api_seo_resort();
  if ($resort) {
    return bsi_hotels_api_seo_resort_meta($resort);
  }

  $country = bsi_hotels_api_seo_catalog_country();

  if (!$country) {
    return [];
  }

  $meta = ['title' => bsi_hotels_api_seo_catalog_title($country)];
  // У страны без записи WordPress описание из inc/seo.php не собирается.
  if (bsi_hotels_api_is_virtual_country($country)) {
    $meta['description'] = "Отели: {$country->post_title}. Каталог с описаниями, фото и удобствами. Подбор отеля под даты и бюджет, бронирование от туроператора BSI Group.";
  }

  return $meta;
}

/* Превью ссылки в мессенджерах берёт те же тексты, что выдача. */
foreach (['wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title'] as $filter) {
  add_filter($filter, static fn($title) => bsi_hotels_api_seo_meta()['title'] ?? $title, 20);
}
foreach (['wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description'] as $filter) {
  add_filter($filter, static fn($desc) => bsi_hotels_api_seo_meta()['description'] ?? $desc, 20);
}

/** Страница «Отели»: Yoast ставил в превью «Архив Отели». */
add_filter('wpseo_opengraph_title', static function ($title) {
  $custom = is_post_type_archive('hotel') ? (bsi_seo_archive_seo_titles()['hotel'] ?? '') : '';

  return $custom !== '' ? $custom . ' | ' . get_bloginfo('name') : $title;
}, 20);

/** Превью карточки отеля — его первое фото, а не общая картинка сайта. */
add_filter('wpseo_frontend_presentation', static function ($presentation) {
  $hotel = bsi_hotels_api_seo_hotel()['hotel'] ?? null;
  $photo = (string) ($hotel['photos'][0]['url'] ?? $hotel['photo'] ?? '');

  if ($photo !== '' && is_object($presentation)) {
    $presentation->open_graph_images = [['url' => $photo]];
    $presentation->twitter_image = $photo;
  }

  return $presentation;
}, 20);

add_filter('wpseo_canonical', function ($canonical) {
  $url = bsi_hotels_api_seo_current_url();

  return $url !== '' ? $url : $canonical;
}, 20);

add_filter('wpseo_opengraph_url', function ($url) {
  $own = bsi_hotels_api_seo_current_url();

  return $own !== '' ? $own : $url;
}, 20);

/**
 * Канонический адрес страницы из хаба. Пагинация каноникализируется на себя,
 * иначе поисковик не доходит до отелей со второй страницы.
 */
function bsi_hotels_api_seo_current_url(): string
{
  $hotel = bsi_hotels_api_seo_hotel();
  if ($hotel) {
    return trailingslashit(bsi_hotels_api_catalog_url($hotel['country'])) . bsi_hotels_api_hotel_key($hotel['hotel']) . '/';
  }

  $resort = bsi_hotels_api_seo_resort();
  if (!$resort) {
    $country = bsi_hotels_api_seo_catalog_country();

    return $country && bsi_hotels_api_is_virtual_country($country) ? bsi_hotels_api_catalog_url($country) : '';
  }

  $url = bsi_hotels_api_resort_url(
    bsi_hotels_api_catalog_url($resort['country']),
    $resort['resort']['slug']
  );

  return $url;
}

/**
 * Карточку без описания, фото, удобств и цен закрываем от индексации: такая
 * страница ничего не добавляет к каталогу. Ссылки при этом остаются рабочими.
 */
add_filter('wpseo_robots_array', function ($robots) {
  $GLOBALS['bsi_hotels_api_robots_printed'] = true;

  $hotel = bsi_hotels_api_seo_hotel();

  if ($hotel && bsi_hotels_api_hotel_is_thin($hotel['hotel'])) {
    $robots['index'] = 'noindex';
    $robots['follow'] = 'follow';
  }

  return $robots;
}, 20);

add_filter('wpseo_robots', function ($robots) {
  $GLOBALS['bsi_hotels_api_robots_printed'] = true;

  return $robots;
}, 20);

/**
 * Запрет индексации пустой карточки и описание — на случай, когда Yoast
 * выключен или не выводит эти теги на странице, которую отдаёт хаб.
 */
add_action('wp_head', function (): void {
  $hotel = bsi_hotels_api_seo_hotel();
  if (!$hotel) {
    return;
  }

  if (!defined('WPSEO_VERSION')) {
    $meta = bsi_hotels_api_seo_hotel_meta($hotel);
    printf('<meta name="description" content="%s">' . "\n", esc_attr($meta['description']));
  }

  // Yoast на этих страницах свой robots не печатает, хотя фильтр вызывает,
  // поэтому тег ставим сами.
  if (bsi_hotels_api_hotel_is_thin($hotel['hotel']) && empty($GLOBALS['bsi_hotels_api_robots_tag'])) {
    $GLOBALS['bsi_hotels_api_robots_tag'] = true;
    echo '<meta name="robots" content="noindex, follow">' . "\n";
  }
}, 100);

add_filter('document_title_parts', function (array $parts): array {
  $hotel = bsi_hotels_api_seo_hotel();
  if ($hotel) {
    $parts['title'] = bsi_hotels_api_seo_hotel_meta($hotel)['title'];
    unset($parts['site'], $parts['tagline']);
    return $parts;
  }

  $resort = bsi_hotels_api_seo_resort();
  if ($resort) {
    $parts['title'] = bsi_hotels_api_seo_resort_meta($resort)['title'];
    unset($parts['site'], $parts['tagline']);
  }

  return $parts;
}, 20);

/**
 * Страница города на сайте по слагу города хаба: терм `resort` с привязкой
 * `hotels_api_city` или с тем же слагом, в той же стране. Пусто, если терма нет
 * или у него не заполнен регион (адрес тогда служебный, `?resort=…`).
 */
function bsi_hotels_api_city_page_url(WP_Post $country, string $city_slug): string
{
  $query = ['taxonomy' => 'resort', 'hide_empty' => false, 'fields' => 'ids'];
  $linked = get_terms($query + ['meta_key' => 'hotels_api_city', 'meta_value' => $city_slug]);
  $same = get_terms($query + ['slug' => $city_slug]);

  foreach (array_merge(is_array($linked) ? $linked : [], is_array($same) ? $same : []) as $term_id) {
    if ((int) bsi_resort_context((int) $term_id)['country_id'] !== (int) $country->ID) {
      continue;
    }

    $url = bsi_resort_url((int) $term_id);
    if ($url !== '' && !str_contains($url, '?')) {
      return $url;
    }
  }

  return '';
}

/** Хлебные крошки Yoast для карточки отеля и страницы курорта. */
add_filter('wpseo_breadcrumb_links', function (array $links): array {
  $hotel = bsi_hotels_api_seo_hotel();
  $resort = bsi_hotels_api_seo_resort();

  $country = $hotel['country'] ?? $resort['country'] ?? bsi_hotels_api_seo_catalog_country();

  if (!$country || (!$hotel && !$resort && !bsi_hotels_api_is_virtual_country($country))) {
    return $links;
  }

  $trail = [['url' => home_url('/'), 'text' => 'Главная']];

  // Страницы страны ещё нет: «Главная → Отели → Кения → …».
  if (bsi_hotels_api_is_virtual_country($country)) {
    $trail[] = ['url' => home_url('/hotels/'), 'text' => 'Отели'];
    $trail[] = ['url' => bsi_hotels_api_catalog_url($country), 'text' => $country->post_title];
    if ($hotel || $resort) {
      $trail[] = [
        'url' => bsi_hotels_api_seo_current_url(),
        'text' => (string) ($hotel['hotel']['name'] ?? $resort['resort']['name']),
      ];
    }

    return $trail;
  }

  // «Страны» — как в остальных крошках сайта.
  $countries_archive = get_post_type_archive_link('country');
  if ($countries_archive) {
    $trail[] = ['url' => $countries_archive, 'text' => 'Страны'];
  }

  $trail[] = ['url' => get_permalink($country), 'text' => get_the_title($country)];

  if ($hotel) {
    $trail[] = ['url' => bsi_hotels_api_catalog_url($country), 'text' => 'Отели'];
    $trail[] = ['url' => bsi_hotels_api_seo_current_url(), 'text' => (string) $hotel['hotel']['name']];
  } else {
    // Город, потом раздел — как в крошках разделов города («Лондон → Экскурсии»).
    $current = bsi_hotels_api_seo_current_url();
    $city_url = bsi_hotels_api_city_page_url($country, $resort['resort']['slug']);
    $trail[] = ['url' => $city_url !== '' ? $city_url : $current, 'text' => $resort['resort']['name']];
    $trail[] = ['url' => $current, 'text' => 'Отели'];
  }

  return $trail;
}, 20);

/**
 * Крошки для поисковика. На карточке отеля и в каталоге страны Yoast выводит
 * их только на странице, в разметку не кладёт — добавляем сами.
 */
add_filter('wpseo_schema_graph', static function (array $graph): array {
  foreach ($graph as $node) {
    if (in_array('BreadcrumbList', (array) ($node['@type'] ?? []), true)) {
      $GLOBALS['bsi_hotels_api_has_breadcrumbs'] = true;
    }
  }

  return $graph;
}, 99);

add_action('wp_footer', static function (): void {
  $country = bsi_hotels_api_seo_hotel()['country'] ?? bsi_hotels_api_seo_catalog_country();
  if (!$country || !empty($GLOBALS['bsi_hotels_api_has_breadcrumbs'])) {
    return;
  }

  $trail = bsi_hotels_api_is_virtual_country($country) ? [
    ['Главная', home_url('/')],
    ['Отели', home_url('/hotels/')],
    [$country->post_title, bsi_hotels_api_catalog_url($country)],
  ] : array_filter([
    ['Главная', home_url('/')],
    ['Страны', (string) get_post_type_archive_link('country')],
    [get_the_title($country), (string) get_permalink($country)],
    ['Отели', bsi_hotels_api_catalog_url($country)],
  ], static fn($step) => $step[1] !== '');

  $hotel = bsi_hotels_api_seo_hotel();
  if ($hotel) {
    $trail[] = [(string) $hotel['hotel']['name'], bsi_hotels_api_seo_current_url()];
  }

  $items = [];
  foreach (array_values($trail) as $i => [$name, $url]) {
    $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $url];
  }

  bsi_hotels_api_print_schema([
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => $items,
  ]);
});

/**
 * Разметка каталога: ItemList с отелями текущей страницы.
 * Позиции сквозные, чтобы вторая страница продолжала первую.
 */
add_action('wp_footer', 'bsi_hotels_api_seo_itemlist_schema');
function bsi_hotels_api_seo_itemlist_schema(): void
{
  if (!get_query_var('country_hotels') || bsi_hotels_api_seo_hotel()) {
    return;
  }

  $country_slug = (string) get_query_var('country_hotels');
  $country = bsi_hotels_api_country_by_path($country_slug);
  if (!$country instanceof WP_Post) {
    return;
  }

  $catalog = bsi_hotels_api_catalog_query($country);
  $items = $catalog['list']['items'];
  if (!$items) {
    return;
  }

  $catalog_url = bsi_hotels_api_catalog_url($country);
  $paged = max(1, (int) get_query_var('paged'));
  $per_page = (int) $catalog['per_page'];
  $offset = ($paged - 1) * $per_page;

  $list = [];
  foreach (array_values($items) as $i => $hotel) {
    $url = bsi_hotels_api_hotel_url($catalog_url, $hotel);
    if ($url === '') {
      continue;
    }

    $list[] = [
      '@type' => 'ListItem',
      'position' => $offset + $i + 1,
      'url' => $url,
      'name' => (string) ($hotel['name'] ?? ''),
    ];
  }

  if (!$list) {
    return;
  }

  bsi_hotels_api_print_schema([
    '@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'itemListElement' => $list,
    'numberOfItems' => (int) $catalog['list']['total'],
  ]);
}

/**
 * Разметка карточки отеля. Цену не размечаем: ставка хаба — за ночь, в валюте
 * контракта поставщика, без нашего курса и наценки, и по ней нельзя купить.
 */
add_action('wp_footer', 'bsi_hotels_api_seo_hotel_schema');
function bsi_hotels_api_seo_hotel_schema(): void
{
  $data = bsi_hotels_api_seo_hotel();
  if (!$data) {
    return;
  }

  $hotel = $data['hotel'];

  if (bsi_hotels_api_hotel_is_thin($hotel)) {
    return;
  }

  $schema = [
    '@context' => 'https://schema.org',
    '@type' => 'Hotel',
    'name' => (string) $hotel['name'],
    'url' => bsi_hotels_api_seo_current_url(),
    'address' => array_filter([
      '@type' => 'PostalAddress',
      'addressCountry' => (string) ($hotel['country']['name'] ?? ''),
      'addressLocality' => (string) ($hotel['city']['name'] ?? ''),
      'streetAddress' => (string) ($hotel['address'] ?? ''),
    ]),
  ];

  if (!empty($hotel['stars'])) {
    $schema['starRating'] = [
      '@type' => 'Rating',
      'ratingValue' => (int) $hotel['stars'],
      'bestRating' => 5,
    ];
  }

  if (!empty($hotel['description'])) {
    $schema['description'] = (string) $hotel['description'];
  }

  $photos = [];
  foreach ($hotel['photos'] ?? [] as $photo) {
    if (!empty($photo['url'])) {
      $photos[] = (string) $photo['url'];
    }
  }
  if ($photos) {
    $schema['image'] = $photos;
  }

  if (!empty($hotel['lat']) && !empty($hotel['lng'])) {
    $schema['geo'] = [
      '@type' => 'GeoCoordinates',
      'latitude' => (string) $hotel['lat'],
      'longitude' => (string) $hotel['lng'],
    ];
  }

  $amenities = [];
  foreach ($hotel['amenities'] ?? [] as $amenity) {
    if (!empty($amenity['name'])) {
      $amenities[] = [
        '@type' => 'LocationFeatureSpecification',
        'name' => (string) $amenity['name'],
        'value' => true,
      ];
    }
  }
  if ($amenities) {
    $schema['amenityFeature'] = $amenities;
  }

  bsi_hotels_api_print_schema($schema);
}

function bsi_hotels_api_print_schema(array $schema): void
{
  printf(
    '<script type="application/ld+json">%s</script>' . "\n",
    wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
  );
}
