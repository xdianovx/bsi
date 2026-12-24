<?php

declare(strict_types=1);

/**
 * Страница «Отели» (/hotels/, archive-hotel.php): поиск, подборки и направления
 * из хаба BSIHOTELS.
 *
 * Подборки не курируются руками — их собирает код из того, что хаб отдал:
 * по курортам, по удобствам, по звёздам. Подборка с одним-двумя отелями или
 * повторяющая уже показанную не выводится, поэтому страница растёт вместе
 * с хабом и не показывает пустых рядов.
 */

/** Сколько отелей нужно, чтобы ряд имел смысл. */
const BSI_HOTELS_LANDING_MIN_ROW = 3;

/**
 * Тематические подборки: заголовок и параметры запроса к /v1/hotels.
 * Порядок — порядок вывода после рядов по курортам.
 */
function bsi_hotels_landing_themes(): array
{
  return [
    ['title' => 'Отели с собственным пляжем', 'params' => ['amenities' => 'sobstvennyy-plyazh']],
    ['title' => 'Где отдохнуть с детьми', 'params' => ['amenities' => 'detskiy-klub']],
    ['title' => 'Отели со спа', 'params' => ['amenities' => 'spa-tsentr']],
    ['title' => 'Только для взрослых', 'params' => ['adults_only' => 'true']],
    ['title' => 'Пятизвёздочные отели', 'params' => ['stars' => '5']],
  ];
}

/**
 * Карточка для ряда: всё, что нужно шаблону, без повторных обращений к хабу.
 *
 * @return array{id: int, name: string, stars: int, city: string, photo: string, price: string, url: string}|null
 */
function bsi_hotels_landing_card(array $hotel): ?array
{
  $country = bsi_hotels_api_country_post((string) ($hotel['country']['slug'] ?? ''));
  if (!$country || empty($hotel['name'])) {
    return null;
  }

  $url = bsi_hotels_api_hotel_url(bsi_hotels_api_catalog_url($country), $hotel);
  if ($url === '') {
    return null;
  }

  return [
    'id' => (int) ($hotel['id'] ?? 0),
    'name' => (string) $hotel['name'],
    'stars' => (int) ($hotel['stars'] ?? 0),
    'city' => (string) ($hotel['city']['name'] ?? ''),
    'photo' => (string) ($hotel['photo'] ?? ''),
    'price' => bsi_hotels_landing_price($hotel['price_from'] ?? null),
    'country_id' => (int) $country->ID,
    'country_url' => bsi_hotels_api_catalog_url($country),
    'url' => $url,
  ];
}

/**
 * Отели запроса карточками. Отели без фото в ряды не берём: ряд — витрина.
 *
 * @return array<int, array>
 */
function bsi_hotels_landing_fetch(HotelsApiClient $client, array $params, int $limit = 12): array
{
  try {
    $list = $client->hotels(array_merge(['limit' => $limit, 'has_photo' => 'true', 'sort' => 'stars', 'order' => 'desc'], $params));
  } catch (HotelsApiException $e) {
    return [];
  }

  $cards = [];
  foreach (bsi_hotels_api_filter_items($list['items']) as $hotel) {
    $card = bsi_hotels_landing_card($hotel);
    if ($card && $card['photo'] !== '') {
      // Ряд рисует карточку api-tile: ей нужен сам отель и база каталога.
      $card['hotel'] = $hotel;
      $cards[] = $card;
    }
  }

  return $cards;
}

/**
 * Данные страницы «Отели». Кеш 30 минут: страница делает десяток запросов
 * к хабу, а меняются подборки редко. Пустой результат не кешируем — иначе
 * сбой хаба держал бы пустую страницу полчаса.
 *
 * @return array{rows: array, directions: array, links: array, hero_photo: string}
 */
function bsi_hotels_landing_data(): array
{
  $cache_key = 'bsi_hotels_landing_v3';
  $cached = get_transient($cache_key);
  if (is_array($cached)) {
    return $cached;
  }

  $data = ['rows' => [], 'directions' => [], 'links' => [], 'hero_photo' => ''];

  $client = bsi_hotels_api();
  if (!$client) {
    return $data;
  }

  $published = bsi_hotels_api_published_countries() ?? [];
  try {
    $countries = $client->countries();
  } catch (HotelsApiException $e) {
    $countries = [];
  }

  $shown = [];
  $add_row = static function (string $title, array $cards, string $all_url = '') use (&$data, &$shown): void {
    if (count($cards) < BSI_HOTELS_LANDING_MIN_ROW) {
      return;
    }

    // Тот же набор отелей уже стоит выше — второй такой ряд только повторяет первый.
    $ids = array_column($cards, 'id');
    sort($ids);
    $signature = implode(',', $ids);
    if (isset($shown[$signature])) {
      return;
    }
    $shown[$signature] = true;

    $data['rows'][] = ['title' => $title, 'cards' => $cards, 'url' => $all_url];
  };

  foreach ($countries as $country_item) {
    $api_slug = (string) ($country_item['slug'] ?? '');
    if ($api_slug === '' || ($published && !isset($published[$api_slug]))) {
      continue;
    }

    $country = bsi_hotels_api_country_post($api_slug);
    if (!$country) {
      continue;
    }

    $catalog_url = bsi_hotels_api_catalog_url($country);
    $country_photo = (string) get_the_post_thumbnail_url($country, 'large');

    try {
      $cities = $client->cities($api_slug);
    } catch (HotelsApiException $e) {
      $cities = [];
    }
    usort($cities, static fn($a, $b) => (int) ($b['hotels'] ?? 0) <=> (int) ($a['hotels'] ?? 0));

    $city_links = [];
    foreach ($cities as $city) {
      $city_slug = (string) ($city['slug'] ?? '');
      if ($city_slug === '' || (int) ($city['hotels'] ?? 0) <= 0) {
        continue;
      }

      $resort_url = bsi_hotels_api_resort_url($catalog_url, $city_slug);
      $cards = bsi_hotels_landing_fetch($client, ['city' => $city_slug]);
      $city_name = (string) ($city['name'] ?? '');

      $add_row('Отели: ' . $city_name, $cards, $resort_url);

      $data['directions'][] = [
        'name' => $city_name,
        'note' => get_the_title($country),
        'url' => $resort_url,
        'photo' => $cards[0]['photo'] ?? $country_photo,
        'hotels' => (int) $city['hotels'],
        'price' => bsi_hotels_landing_min_price($cards),
      ];
      $city_links[] = ['name' => $city_name, 'url' => $resort_url];

      if ($data['hero_photo'] === '' && !empty($cards[0]['photo'])) {
        $data['hero_photo'] = $cards[0]['photo'];
      }
    }

    $data['links'][] = [
      'name' => get_the_title($country),
      'url' => $catalog_url,
      'hotels' => (int) ($country_item['hotels'] ?? 0),
      'cities' => $city_links,
    ];
  }

  // Тематические ряды — по всем странам сразу; «Все» у них нет: каталог у нас по странам.
  foreach (bsi_hotels_landing_themes() as $theme) {
    $add_row($theme['title'], bsi_hotels_landing_fetch($client, $theme['params']));
  }

  usort($data['directions'], static fn($a, $b) => $b['hotels'] <=> $a['hotels']);

  if ($data['rows'] || $data['links']) {
    set_transient($cache_key, $data, 30 * MINUTE_IN_SECONDS);
  }

  return $data;
}

/**
 * Подсказки строки поиска: направления (страна, курорт) и отели по названию.
 * Направления JS ищет сам по списку на странице, здесь — только отели.
 */
add_action('wp_ajax_bsi_hotels_landing_suggest', 'bsi_hotels_landing_suggest_ajax');
add_action('wp_ajax_nopriv_bsi_hotels_landing_suggest', 'bsi_hotels_landing_suggest_ajax');

function bsi_hotels_landing_suggest_ajax(): void
{
  $q = trim(sanitize_text_field(wp_unslash((string) ($_GET['q'] ?? ''))));
  if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
    wp_send_json_success(['hotels' => []]);
  }

  // Подсказка, которая ждёт дольше пары секунд, уже не нужна.
  add_filter('bsi_hotels_api_timeout', static fn() => 8);

  $client = bsi_hotels_api();
  if (!$client) {
    wp_send_json_success(['hotels' => []]);
  }

  try {
    $list = $client->hotels(['q' => $q, 'limit' => 6, 'sort' => 'name', 'order' => 'asc']);
  } catch (HotelsApiException $e) {
    wp_send_json_success(['hotels' => []]);
  }

  $hotels = [];
  foreach (bsi_hotels_api_filter_items($list['items']) as $hotel) {
    $card = bsi_hotels_landing_card($hotel);
    if ($card) {
      $hotels[] = [
        'name' => $card['name'],
        'note' => trim($card['city'] . ($card['stars'] ? ' · ' . $card['stars'] . '*' : '')),
        'url' => $card['url'],
      ];
    }
  }

  wp_send_json_success(['hotels' => $hotels]);
}

/**
 * Цена «от» в рублях по курсу ЦБ с наценкой — как на странице отеля.
 * Курса нет — показываем валюту туроператора.
 */
function bsi_hotels_landing_price($price): string
{
  if (!is_array($price) || empty($price['amount'])) {
    return '';
  }

  $rub = function_exists('bsi_education_convert_price_to_rub')
    ? bsi_education_convert_price_to_rub((float) $price['amount'], (string) ($price['currency'] ?? ''))
    : null;

  return $rub ? number_format($rub, 0, ',', ' ') . ' ₽' : bsi_hotels_api_format_price($price);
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

  return bsi_hotels_landing_price(['amount' => (float) $price['amount'] / 2] + $price);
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

/**
 * Самая низкая цена «от» среди отелей ряда — для плашки направления.
 * Считаем по сырому ответу хаба: валюта у отелей направления одна.
 */
function bsi_hotels_landing_min_price(array $cards): string
{
  $best = null;
  foreach ($cards as $card) {
    $price = $card['hotel']['price_from'] ?? null;
    if (is_array($price) && (float) ($price['amount'] ?? 0) > 0
      && ($best === null || (float) $price['amount'] < (float) $best['amount'])) {
      $best = $price;
    }
  }

  return $best ? bsi_hotels_api_format_price($best) : '';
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
