<?php

declare(strict_types=1);

/**
 * Страница «Отели» (/hotels/, archive-hotel.php): подборки, направления
 * и ссылки на каталоги из хаба BSIHOTELS.
 */

/** Место показа подборок в админке хаба. */
const BSI_HOTELS_LANDING_PLACE = 'hotels';

/** Сколько направлений в ряду «Популярные направления». */
const BSI_HOTELS_LANDING_DIRECTIONS = 4;

/**
 * Данные страницы «Отели».
 *
 * @return array{rows: array, directions: array, links: array}
 */
function bsi_hotels_landing_data(): array
{
  $client = bsi_hotels_api();
  if (!$client) {
    return ['rows' => [], 'directions' => [], 'links' => []];
  }

  $links = bsi_hotels_landing_links($client);

  return [
    'rows' => bsi_hotels_landing_rows($client),
    'directions' => bsi_hotels_landing_directions($client, $links),
    'links' => $links,
  ];
}

/**
 * Каталоги для поиска в шапке: страны, где в хабе уже есть отели. Остальные
 * поиск ведёт в SamoTour. Страну заполнили — она появится здесь сама.
 *
 * @return array<int, array{slug: string, names: string[], url: string}>
 */
function bsi_hotels_search_catalogs(): array
{
  $client = bsi_hotels_api();
  // Поиск стоит на каждой странице отелей: лежащий хаб не ждём (метка на 5 минут).
  bsi_hotels_api_published_countries();
  if (!$client || get_transient('bsi_hotels_countries_down')) {
    return [];
  }

  try {
    $countries = $client->countries();
  } catch (HotelsApiException $e) {
    return [];
  }

  $catalogs = [];
  foreach ($countries as $item) {
    $slug = (string) ($item['slug'] ?? '');
    $country = (int) ($item['hotels'] ?? 0) > 0 ? bsi_hotels_api_country_post($slug) : null;
    if ($country) {
      $catalogs[] = [
        'slug' => $slug,
        'names' => array_values(array_unique([get_the_title($country), (string) ($item['name'] ?? '')])),
        'url' => bsi_hotels_api_catalog_url($country),
      ];
    }
  }

  return $catalogs;
}

/** Раздел отелей: /hotels/, каталог страны и курорта, страница отеля, информация об отелях. */
function bsi_is_hotels_section(): bool
{
  return is_post_type_archive('hotel')
    || is_singular(['hotel', 'hotel_info'])
    || bsi_hotels_api_seo_hotel()
    || get_query_var('country_hotels')
    || get_query_var('country_hotels_info');
}

/** Название страны текущей страницы отелей — её поиск выбирает сразу. На /hotels/ пусто. */
function bsi_hotels_section_country(): string
{
  $hotel = bsi_hotels_api_seo_hotel();
  if ($hotel) {
    return get_the_title($hotel['country']);
  }

  $slug = (string) (get_query_var('country_hotels') ?: get_query_var('country_hotels_info'));
  $country = $slug !== '' ? get_page_by_path($slug, OBJECT, 'country') : null;

  if (!$country && is_singular(['hotel', 'hotel_info']) && function_exists('get_field')) {
    $country = get_field(is_singular('hotel') ? 'hotel_country' : 'hotel_info_country', get_queried_object_id(), false);
    $country = is_array($country) ? reset($country) : $country;
  }

  return $country ? get_the_title($country) : '';
}

/**
 * Ряды — подборки хаба с местом показа `hotels`. Состав, порядок и заголовки
 * задаёт менеджер, здесь ничего не сортируем и не отсеиваем. Пока таких
 * подборок нет, стоит «Рекомендованные отели»: она есть в хабе всегда.
 *
 * @return array<int, array{title: string, subtitle: string, url: string, hotels: array}>
 */
function bsi_hotels_landing_rows(HotelsApiClient $client): array
{
  try {
    $collections = $client->collections(BSI_HOTELS_LANDING_PLACE);
    if (!array_filter(array_column($collections, 'items'))) {
      $collections = [$client->collection('recommended')];
    }
  } catch (HotelsApiException $e) {
    return [];
  }

  $rows = [];
  foreach ($collections as $collection) {
    $hotels = array_values(array_filter($collection['items'], 'is_array'));
    if ($hotels) {
      $rows[] = [
        'title' => $collection['title'],
        'subtitle' => $collection['subtitle'],
        'url' => bsi_hotels_landing_all_url($hotels),
        'hotels' => $hotels,
      ];
    }
  }

  return $rows;
}

/**
 * Куда ведёт «Все» у ряда: все отели из одного города — каталог курорта,
 * из одной страны — каталог страны. Разные страны — ссылки нет.
 */
function bsi_hotels_landing_all_url(array $hotels): string
{
  $countries = array_unique(array_map(static fn($h) => (string) ($h['country']['slug'] ?? ''), $hotels));
  $country = count($countries) === 1 ? bsi_hotels_api_country_post((string) reset($countries)) : null;
  if (!$country) {
    return '';
  }

  $url = bsi_hotels_api_catalog_url($country);
  $cities = array_unique(array_map(static fn($h) => (string) ($h['city']['slug'] ?? ''), $hotels));
  $city = count($cities) === 1 ? (string) reset($cities) : '';

  return $city !== '' ? bsi_hotels_api_resort_url($url, $city) : $url;
}

/**
 * Страны хаба с их городами. Города приходят одним запросом сразу по всем
 * странам, оба справочника держит в кеше клиент. Порядок стран задаёт менеджер
 * в хабе — не сортируем.
 *
 * @return array<int, array{name: string, slug: string, url: string, flag: string, hotels: int, cities: array}>
 */
function bsi_hotels_landing_links(HotelsApiClient $client): array
{
  try {
    $countries = $client->countries();
    $cities = $client->cities();
  } catch (HotelsApiException $e) {
    return [];
  }

  $by_country = [];
  usort($cities, static fn($a, $b) => (int) ($b['hotels'] ?? 0) <=> (int) ($a['hotels'] ?? 0));
  foreach ($cities as $city) {
    if (!empty($city['slug']) && (int) ($city['hotels'] ?? 0) > 0) {
      $by_country[(string) ($city['country']['slug'] ?? '')][] = $city;
    }
  }

  $links = [];
  foreach ($countries as $item) {
    $slug = (string) ($item['slug'] ?? '');
    $country = bsi_hotels_api_country_post($slug);
    if (!$country) {
      continue;
    }

    $url = bsi_hotels_api_catalog_url($country);
    $links[] = [
      'name' => get_the_title($country),
      'slug' => $slug,
      'url' => $url,
      'flag' => bsi_get_country_flag_url((int) $country->ID),
      'hotels' => (int) ($item['hotels'] ?? 0),
      'cities' => array_map(static fn($city) => [
        'name' => (string) ($city['name'] ?? ''),
        'slug' => (string) $city['slug'],
        'hotels' => (int) $city['hotels'],
        'url' => bsi_hotels_api_resort_url($url, (string) $city['slug']),
      ], $by_country[$slug] ?? []),
    ];
  }

  return $links;
}

/**
 * «Популярные направления»: самый большой курорт каждой страны, от одной
 * страны — один. Фото и цена — два запроса на курорт, поэтому их держим 30 минут;
 * сбой хаба не запоминаем.
 */
function bsi_hotels_landing_directions(HotelsApiClient $client, array $links): array
{
  $directions = [];
  foreach ($links as $country) {
    if ($country['cities']) {
      $directions[] = $country['cities'][0] + ['country' => $country['name'], 'country_slug' => $country['slug']];
    }
  }
  usort($directions, static fn($a, $b) => $b['hotels'] <=> $a['hotels']);
  $directions = array_slice($directions, 0, BSI_HOTELS_LANDING_DIRECTIONS);

  foreach ($directions as &$direction) {
    $cache_key = 'bsi_hotels_direction_' . md5($direction['slug']);
    $cover = get_transient($cache_key);
    if (!is_array($cover)) {
      try {
        $cover = bsi_hotels_landing_cover($client, $direction['country_slug'], $direction['slug']);
        set_transient($cache_key, $cover, 30 * MINUTE_IN_SECONDS);
      } catch (HotelsApiException $e) {
        $cover = ['photo' => '', 'price' => ''];
      }
    }
    $direction += $cover;
  }
  unset($direction);

  return $directions;
}

/**
 * Обложка курорта: фото самого звёздного отеля и самая низкая цена.
 *
 * Цену берём из ручки карты: там сразу все отели курорта. Список
 * с сортировкой по цене хаб отдаёт дольше, чем сайт готов ждать.
 *
 * @return array{photo: string, price: string}
 * @throws HotelsApiException
 */
function bsi_hotels_landing_cover(HotelsApiClient $client, string $country, string $city): array
{
  $top = $client->hotels(['city' => $city, 'has_photo' => 'true', 'sort' => 'stars', 'order' => 'desc', 'limit' => 1]);
  $map = $client->hotelsMap(['country' => $country, 'city' => $city]);

  $prices = array_filter(
    array_column($map['items'], 'price_from'),
    static fn($price) => is_array($price) && (float) ($price['amount_rub'] ?? 0) > 0
  );
  usort($prices, static fn($a, $b) => (float) $a['amount_rub'] <=> (float) $b['amount_rub']);

  return [
    'photo' => (string) ($top['items'][0]['photo'] ?? ''),
    'price' => bsi_hotels_api_person_price($prices[0] ?? null),
  ];
}

/**
 * Цена «от» в рублях. Рубли считает хаб по курсу оператора (`amount_rub`),
 * свой курс не берём. Рублей в ответе нет — показываем валюту договора.
 */
function bsi_hotels_landing_price($price): string
{
  if (!is_array($price) || empty($price['amount'])) {
    return '';
  }

  $rub = (float) ($price['amount_rub'] ?? 0);

  return $rub > 0 ? number_format($rub, 0, ',', ' ') . ' ₽' : bsi_hotels_api_format_price($price);
}

/**
 * Цена «от» на одного человека за ночь: хаб отдаёт её за двухместное
 * размещение (2ADL, DBL), без перелёта.
 */
function bsi_hotels_api_person_price($price): string
{
  if (!is_array($price) || empty($price['amount'])) {
    return '';
  }

  return bsi_hotels_landing_price([
    'amount' => (float) $price['amount'] / 2,
    'amount_rub' => (float) ($price['amount_rub'] ?? 0) / 2,
  ] + $price);
}

/** «333 м до центра», «1,6 км до центра», «26 км до центра»; расстояния нет — пусто. */
function bsi_hotels_api_center_label($meters): string
{
  $meters = (int) $meters;
  if ($meters <= 0) {
    return '';
  }
  if ($meters < 1000) {
    return $meters . ' м до центра';
  }

  $km = round($meters / 1000, $meters < 10000 ? 1 : 0);

  return str_replace('.', ',', (string) $km) . ' км до центра';
}

/** «отель / отеля / отелей» по числу. */
function bsi_hotels_landing_plural(int $n): string
{
  $mod10 = $n % 10;
  $mod100 = $n % 100;
  if ($mod10 === 1 && $mod100 !== 11) {
    return 'отель';
  }
  if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 10 || $mod100 >= 20)) {
    return 'отеля';
  }
  return 'отелей';
}
