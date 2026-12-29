<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/HotelsApiClient.php';
require_once __DIR__ . '/filters.php';
require_once __DIR__ . '/hotel-page.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/sitemap.php';
require_once __DIR__ . '/landing.php';
require_once __DIR__ . '/virtual-country.php';

/**
 * Срочное обновление: кнопка «Обновить отели» в верхней панели сайта.
 *
 * Описания и фото отелей не кешируются. Ждать приходится список и карту
 * каталога (1 минута), подборки (4), страны и города (1), удобства (10), обложки направлений (30)
 * и карту сайта (час) — кнопка удаляет эти транзиенты (bsi_hotels_*)
 * и возвращает на ту же страницу.
 */
add_action('admin_bar_menu', static function (WP_Admin_Bar $bar): void {
  if (is_admin() || !current_user_can('edit_others_posts')) {
    return;
  }

  $bar->add_node([
    'id' => 'bsi-hotels-refresh',
    'title' => 'Обновить отели',
    'href' => wp_nonce_url(add_query_arg('clear_hotels_cache', '1'), 'bsi_clear_hotels_cache'),
  ]);
}, 82);

add_action('init', static function (): void {
  if (!isset($_GET['clear_hotels_cache']) || !current_user_can('edit_others_posts')) {
    return;
  }
  check_admin_referer('bsi_clear_hotels_cache');

  global $wpdb;
  $names = $wpdb->get_col(
    "SELECT option_name FROM {$wpdb->options}
     WHERE option_name LIKE '\\_transient\\_bsi\\_hotels\\_%'"
  );
  foreach ($names as $name) {
    delete_transient(substr($name, strlen('_transient_')));
  }

  nocache_headers();
  wp_safe_redirect(remove_query_arg(['clear_hotels_cache', '_wpnonce']));
  exit;
});

/**
 * Общий экземпляр клиента. null, если API не настроен.
 */
function bsi_hotels_api(): ?HotelsApiClient
{
  static $client = null;
  static $tried = false;

  if ($tried) {
    return $client;
  }

  $tried = true;

  // Выключатель интеграции: BSI_HOTELS_API_ENABLED=0 — сайт работает так,
  // будто хаба нет (каталоги и карточки из CPT hotel), без отката кода.
  if (!bsi_hotels_api_is_enabled()) {
    return $client;
  }

  try {
    $client = new HotelsApiClient(bsi_hotels_api_config());
  } catch (Throwable $e) {
    $client = null;
    if (defined('WP_DEBUG') && WP_DEBUG) {
      error_log('BSIHOTELS: ' . $e->getMessage());
    }
  }

  return $client;
}

/**
 * Слаг страны в хабе отелей для страны из WordPress.
 *
 * Связь: поле hotels_api_country, а если оно пустое — совпадение по названию
 * («Турция» в WordPress и «Турция» в хабе — одна страна).
 *
 * Хаб отдаёт только опубликованные страны (с 2026-12-07 менеджеры открывают
 * каталог по частям). Поэтому страна идёт в хаб, только пока она есть в
 * /v1/countries: открыли в админке хаба — каталог на сайте из хаба, закрыли —
 * снова из CPT hotel (или пункта «Отели» нет вовсе).
 *
 * Возвращает '', если связи нет или страна в хабе закрыта.
 */
function bsi_hotels_api_country_slug(int $country_id): string
{
  if ($country_id < 0) {
    return bsi_hotels_api_virtual_slug($country_id);
  }
  if ($country_id === 0) {
    return '';
  }

  static $cache = [];
  if (isset($cache[$country_id])) {
    return $cache[$country_id];
  }

  $slug = function_exists('get_field')
    ? trim((string) get_field('hotels_api_country', $country_id))
    : '';

  $published = bsi_hotels_api_published_countries();

  // Хаб недоступен и списка ещё не было — верим полю, как раньше.
  // Подбор по названию без списка стран невозможен.
  if ($published === null) {
    return $cache[$country_id] = $slug;
  }

  if ($slug === '') {
    $slug = bsi_hotels_api_match_country_by_title($country_id, $published);
  }

  return $cache[$country_id] = isset($published[$slug]) ? $slug : '';
}

/**
 * Опубликованные страны хаба: [slug => name]. null — хаб недоступен
 * и сохранённого списка нет.
 *
 * Последний удачный ответ лежит в опции: если хаб упал, берём его, чтобы
 * страны не переключались на CPT. Сбой помним 5 минут, иначе каждая
 * страница страны ждала бы таймаут справочника (10 с).
 */
function bsi_hotels_api_published_countries(): ?array
{
  static $countries = false;
  if ($countries !== false) {
    return $countries;
  }

  $saved = get_option('bsi_hotels_published_countries');
  $saved = is_array($saved) ? $saved : null;

  $client = bsi_hotels_api();
  if (!$client || get_transient('bsi_hotels_countries_down')) {
    return $countries = $saved;
  }

  try {
    $list = [];
    foreach ($client->countries() as $country) {
      $slug = trim((string) ($country['slug'] ?? ''));
      if ($slug !== '') {
        $list[$slug] = trim((string) ($country['name'] ?? ''));
      }
    }
  } catch (Throwable $e) {
    set_transient('bsi_hotels_countries_down', 1, 5 * MINUTE_IN_SECONDS);
    return $countries = $saved;
  }

  if ($list !== $saved) {
    update_option('bsi_hotels_published_countries', $list, false);
  }

  return $countries = $list;
}

/**
 * Совпадение по названию среди опубликованных стран хаба.
 */
function bsi_hotels_api_match_country_by_title(int $country_id, array $published): string
{
  $title = mb_strtolower(trim((string) get_the_title($country_id)));
  if ($title === '') {
    return '';
  }

  foreach ($published as $slug => $name) {
    if ($name !== '' && mb_strtolower($name) === $title) {
      return (string) $slug;
    }
  }

  return '';
}

/**
 * Есть ли у страны каталог в хабе отелей.
 */
function bsi_hotels_api_enabled_for_country(int $country_id): bool
{
  return bsi_hotels_api_country_slug($country_id) !== '';
}

/**
 * Цена из хаба. Рубли (`amount_rub`) считает сам хаб по курсу оператора, свой
 * курс не берём. Рублей в ответе нет — показываем валюту контракта, а не «0 ₽».
 */
function bsi_hotels_api_format_price($price): string
{
  if (!is_array($price) || !isset($price['amount'])) {
    return '';
  }

  $amount = (float) $price['amount'];
  if ($amount <= 0) {
    return '';
  }

  $rub = (float) ($price['amount_rub'] ?? 0);
  if ($rub > 0) {
    return number_format($rub, 0, ',', ' ') . ' ₽';
  }

  $symbols = ['USD' => '$', 'EUR' => '€', 'RUB' => '₽'];
  $currency = (string) ($price['currency'] ?? '');

  return number_format($amount, 0, ',', ' ') . ' ' . ($symbols[$currency] ?? $currency);
}

/**
 * Ссылка на каталог отелей страны: /country/{slug}/hotel/
 */
function bsi_hotels_api_catalog_url(WP_Post $country): string
{
  return home_url('/country/' . $country->post_name . '/hotel/');
}

/**
 * Адрес каталога по курорту: /country/{страна}/hotel/kurort/{курорт}/
 */
function bsi_hotels_api_resort_url(string $catalog_url, string $resort_slug): string
{
  return trailingslashit($catalog_url) . 'kurort/' . $resort_slug . '/';
}

/**
 * Курорт текущего запроса: слаг и название из хаба.
 * Название нужно заголовку и мета-тегам, поэтому берётся из справочника.
 *
 * @return array{slug: string, name: string}|null
 */
function bsi_hotels_api_current_resort(int $country_id): ?array
{
  $slug = sanitize_title((string) get_query_var('country_hotel_resort'));
  if ($slug === '') {
    return null;
  }

  $api_country = bsi_hotels_api_country_slug($country_id);
  $client = bsi_hotels_api();

  if ($api_country === '' || !$client) {
    return null;
  }

  try {
    foreach ($client->cities($api_country) as $city) {
      if (($city['slug'] ?? '') === $slug) {
        return ['slug' => $slug, 'name' => (string) ($city['name'] ?? $slug)];
      }
    }
  } catch (HotelsApiException $e) {
    return null;
  }

  return null;
}

/**
 * Список отелей для текущего запроса каталога. Результат мемоизируется:
 * его читают и шаблон, и мета-теги в wp_head, которые собираются раньше.
 *
 * Страницу и курорт можно передать явно — так их задаёт AJAX-подгрузка каталога,
 * где query vars текущего запроса не относятся к делу.
 *
 * @return array{list: array, resorts: array, error: string, per_page: int, resort: string}
 */
function bsi_hotels_api_catalog_query(
  WP_Post $country,
  ?int $paged = null,
  ?string $resort = null,
  ?array $filters = null,
  bool $with_map = true
): array {
  static $cache = [];

  $paged = max(1, $paged ?? (int) get_query_var('paged'));
  $resort = sanitize_title($resort ?? (string) get_query_var('country_hotel_resort'));
  $filters = $filters ?? bsi_hotels_api_catalog_filters();

  $key = $country->ID . ':' . $paged . ':' . $resort . ':' . md5(serialize($filters));

  if (isset($cache[$key])) {
    return $cache[$key];
  }

  $per_page = 24;
  $result = [
    'list' => ['items' => [], 'total' => 0, 'page' => $paged, 'limit' => $per_page, 'pages' => 0],
    'resorts' => [],
    'error' => '',
    'per_page' => $per_page,
    'resort' => $resort,
    'filters' => $filters,
  ];

  $api_country = bsi_hotels_api_country_slug((int) $country->ID);
  $client = bsi_hotels_api();

  if ($api_country === '' || !$client) {
    return $cache[$key] = $result;
  }

  $list_params = array_filter(array_merge(
    [
      'country' => $api_country,
      'city' => $resort,
      'page' => $paged,
      'limit' => $per_page,
    ],
    bsi_hotels_api_filters_to_params($filters)
  ));

  $client->preload(array_filter([
    ['/v1/hotels', $list_params],
    $with_map ? ['/v1/hotels/map', bsi_hotels_api_map_params($api_country, $resort, $filters)] : null,
    ['/v1/cities', ['country' => $api_country]],
  ]));

  try {
    $result['list'] = $client->hotels($list_params);

    $result['list']['items'] = bsi_hotels_api_filter_items($result['list']['items']);
  } catch (HotelsApiException $e) {
    $result['error'] = $e->getMessage();
  }

  // Курорты просим отдельно: список отелей может отвалиться по таймауту,
  // но фильтр курортов должен остаться — иначе из пустой выдачи не выбраться.
  try {
    $result['resorts'] = $client->cities($api_country);
  } catch (HotelsApiException $e) {
    // Фильтра не будет, каталог из-за этого не ломается.
  }

  return $cache[$key] = $result;
}

/**
 * Старые постраничные адреса каталога отелей — 301 на сам каталог.
 *
 * Пагинации у каталога больше нет: список догружается кнопкой «Показать ещё»,
 * адрес всегда один. Ссылки вида `/hotel/page/2/` остались в индексе и в чужих
 * ссылках, и без этого правила они отдавали бы 404.
 */
add_action('template_redirect', static function (): void {
  $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
  $path = (string) parse_url($uri, PHP_URL_PATH);

  if (!preg_match('~^(.*/hotel(?:/kurort/[^/]+)?)/page/\d+/?$~', $path, $m)) {
    return;
  }

  /* Путь уже содержит подкаталог установки, поэтому home_url() тут не нужен:
     иначе к адресу приклеится второй префикс сайта. */
  $target = trailingslashit($m[1]);

  $query = (string) parse_url($uri, PHP_URL_QUERY);
  if ($query !== '') {
    $target .= '?' . $query;
  }

  wp_safe_redirect($target, 301);
  exit;
}, 1);

/** Параметры карты: та же выборка, что и у списка, только без сортировки. */
function bsi_hotels_api_map_params(string $api_country, string $resort, array $filters): array
{
  return array_filter(array_merge(
    ['country' => $api_country, 'city' => $resort],
    array_diff_key(bsi_hotels_api_filters_to_params($filters), ['sort' => 1, 'order' => 1])
  ));
}

/**
 * Точки для карты каталога: все отели направления с координатами.
 *
 * Пока хаб не отдаёт /v1/hotels/map, карта строится по отелям текущей страницы —
 * тогда она показывает часть направления, о чём честно говорит подпись.
 *
 * @param array $fallback_items выдача текущей страницы каталога
 * @return array{points: array, total: int, returned: int, partial: bool}
 */
function bsi_hotels_api_map_points(WP_Post $country, string $resort, array $fallback_items, ?array $filters = null): array
{
  $catalog_url = bsi_hotels_api_catalog_url($country);
  $api_country = bsi_hotels_api_country_slug((int) $country->ID);
  $client = bsi_hotels_api();

  $result = ['points' => [], 'total' => 0, 'returned' => 0, 'partial' => false, 'unfiltered' => false];

  /* Фото у ручки карты нет — берём его у отелей текущей страницы каталога.
     Остальным метка спросит снимок при наведении: bsi_hotels_api_photo_ajax(). */
  $photos = [];
  foreach ($fallback_items as $item) {
    $item_id = (int) ($item['id'] ?? 0);
    $item_photo = (string) ($item['photo'] ?? '');
    if ($item_id && $item_photo !== '') {
      $photos[$item_id] = $item_photo;
    }
  }

  $to_point = static function (array $hotel) use ($catalog_url, $photos): ?array {
    $lat = (float) ($hotel['lat'] ?? 0);
    $lng = (float) ($hotel['lng'] ?? 0);

    if ($lat === 0.0 || $lng === 0.0) {
      return null;
    }

    $price = bsi_hotels_api_format_price($hotel['price_from'] ?? null);

    return [
      'id' => (int) ($hotel['id'] ?? 0),
      'lat' => $lat,
      'lng' => $lng,
      'name' => (string) ($hotel['name'] ?? ''),
      'stars' => (int) ($hotel['stars'] ?? 0),
      'city' => (string) ($hotel['city']['name'] ?? ''),
      'price' => $price !== '' ? 'от ' . $price . ' за ночь' : '',
      'photo' => (string) ($hotel['photo'] ?? $photos[(int) ($hotel['id'] ?? 0)] ?? ''),
      'url' => bsi_hotels_api_hotel_url($catalog_url, $hotel),
    ];
  };

  if ($api_country !== '' && $client) {
    try {
      $map = $client->hotelsMap(
        bsi_hotels_api_map_params($api_country, $resort, $filters ?? bsi_hotels_api_catalog_filters())
      );

      foreach ($map['items'] as $hotel) {
        $point = $to_point($hotel);
        if ($point) {
          $result['points'][] = $point;
        }
      }

      $result['total'] = $map['total'];
      $result['returned'] = $map['returned'] ?: count($result['points']);

      /* Отбор ничего не нашёл — карту не убираем, иначе макет схлопывается
         и страница прыгает. Показываем все отели направления. */
      if (!$result['points'] && bsi_hotels_api_filters_active($filters ?? bsi_hotels_api_catalog_filters())) {
        $all = $client->hotelsMap(array_filter(['country' => $api_country, 'city' => $resort]));

        foreach ($all['items'] as $hotel) {
          $point = $to_point($hotel);
          if ($point) {
            $result['points'][] = $point;
          }
        }

        $result['unfiltered'] = true;
      }

      return $result;
    } catch (HotelsApiException $e) {
      // Ручки ещё нет или хаб молчит — рисуем то, что уже на странице.
    }
  }

  foreach ($fallback_items as $hotel) {
    $point = $to_point($hotel);
    if ($point) {
      $result['points'][] = $point;
    }
  }

  $result['total'] = count($fallback_items);
  $result['returned'] = count($result['points']);
  $result['partial'] = true;

  return $result;
}

/**
 * Название отеля в едином виде: «AMIANA RESORT CAM RANH» → «Amiana Resort Cam Ranh».
 *
 * Поставщики пишут часть названий капсом. Полностью заглавное название
 * переводим целиком, в обычном правим только длинные слова капсом и «SPA».
 * Сокращения (JW, LXR, IHG, VIP) остаются заглавными.
 */
function bsi_hotels_api_name_case(string $name): string
{
  $all_caps = !preg_match('/\p{Ll}/u', $name);
  $small = ['of', 'the', 'at', 'by', 'and', 'in', 'on', 'an', 'a'];

  return (string) preg_replace_callback(
    "/\p{L}+(?:['’]\p{L}+)*/u",
    static function (array $match) use ($all_caps, $small): string {
      [$word, $offset] = $match[0];
      $length = mb_strlen($word);

      $is_caps = $length > 1 && !preg_match('/\p{Ll}/u', $word);
      if (!$is_caps || (!$all_caps && $length < 4 && $word !== 'SPA')) {
        return $word;
      }

      // Без гласных в два-три знака или VIP — сокращение.
      if ($word === 'VIP' || ($length < 4 && !preg_match('/[AEIOUYАЕЁИОУЫЭЮЯ]/u', $word))) {
        return $word;
      }

      $lower = mb_strtolower($word);
      if ($offset > 0 && in_array($lower, $small, true)) {
        return $lower;
      }

      return mb_strtoupper(mb_substr($lower, 0, 1)) . mb_substr($lower, 1);
    },
    $name,
    -1,
    $count,
    PREG_OFFSET_CAPTURE
  );
}

/**
 * Служебные записи поставщика, приезжающие в хаб под видом отелей:
 * «По программе тура: …», «Отели по программе рекламного тура».
 * Это не объекты размещения, показывать их в каталоге нечем.
 */
function bsi_hotels_api_is_service_record(array $hotel): bool
{
  $name = trim((string) ($hotel['name'] ?? ''));
  if ($name === '') {
    return true;
  }

  $patterns = apply_filters('bsi_hotels_api_service_name_patterns', [
    '~^по\s+программе\s+тура~iu',
    '~^отели\s+по\s+программе~iu',
  ]);

  foreach ($patterns as $pattern) {
    if (preg_match($pattern, $name)) {
      return true;
    }
  }

  return false;
}

/**
 * Отсеивает служебные записи из выборки отелей.
 */
function bsi_hotels_api_filter_items(array $items): array
{
  return array_values(array_filter(
    $items,
    static fn($hotel) => is_array($hotel) && !bsi_hotels_api_is_service_record($hotel)
  ));
}

/**
 * Адресная часть отеля: /country/{страна}/hotel/{ключ}/.
 *
 * 1. Слаг из хаба, если он есть: он стабилен и находится хабом напрямую.
 * 2. Иначе «название-id» (`crowne-plaza-resort-sanya-bay-3913`): слова для
 *    поиска, id — чтобы найти отель, пока хаб не отдаёт слаг.
 * 3. Совсем без названия — голый id.
 *
 * Разбор обратно — bsi_hotels_api_find_hotel().
 */
function bsi_hotels_api_hotel_key(array $hotel): string
{
  $slug = trim((string) ($hotel['slug'] ?? ''));
  if ($slug !== '') {
    return $slug;
  }

  $id = (int) ($hotel['id'] ?? 0);
  if ($id <= 0) {
    return '';
  }

  $name = sanitize_title((string) ($hotel['name'] ?? ''));
  // Кириллица без транслитерации даёт %-последовательности — в адрес их не берём.
  if ($name === '' || str_contains($name, '%')) {
    return (string) $id;
  }

  return $name . '-' . $id;
}

/**
 * Отель по адресной части: слаг хаба, «название-id» или id.
 *
 * @throws HotelsApiException 404 — такого отеля нет; другие коды — сбой хаба
 */
function bsi_hotels_api_find_hotel(HotelsApiClient $client, string $key): array
{
  // «название-id»: сначала по id — так дешевле, чем ждать 404 по слагу.
  if (preg_match('~^[a-z0-9-]+-(\d+)$~', $key, $m)) {
    try {
      $hotel = $client->hotel($m[1]);
      if (bsi_hotels_api_hotel_key($hotel) === $key || bsi_hotels_api_hotel_key_matches($hotel, $key)) {
        return $hotel;
      }
    } catch (HotelsApiException $e) {
      if ($e->getCode() !== 404) {
        throw $e;
      }
    }
  }

  // Слаг хаба или голый id.
  return $client->hotel($key);
}

/**
 * Тот же отель, но адрес устарел: название поменялось или ключ без слова.
 * Совпадает id в конце — значит, это он; страница сама уведёт на верный адрес.
 */
function bsi_hotels_api_hotel_key_matches(array $hotel, string $key): bool
{
  $id = (int) ($hotel['id'] ?? 0);
  return $id > 0
    && trim((string) ($hotel['slug'] ?? '')) === ''
    && preg_match('~-' . $id . '$~', $key) === 1;
}

function bsi_hotels_api_hotel_url(string $catalog_url, array $hotel): string
{
  $key = bsi_hotels_api_hotel_key($hotel);

  return $key !== '' ? trailingslashit($catalog_url) . $key . '/' : '';
}

/**
 * Курорт хаба, привязанный к терму `resort`.
 *
 * @return array{slug: string, name: string, country: array}|null
 */
function bsi_hotels_api_resort_city(int $term_id): ?array
{
  if ($term_id <= 0 || !function_exists('get_field')) {
    return null;
  }

  static $cache = [];
  if (array_key_exists($term_id, $cache)) {
    return $cache[$term_id];
  }

  $slug = trim((string) get_field('hotels_api_city', 'term_' . $term_id));
  if ($slug === '') {
    return $cache[$term_id] = null;
  }

  $client = bsi_hotels_api();
  if (!$client) {
    return $cache[$term_id] = null;
  }

  try {
    foreach ($client->cities() as $city) {
      if (($city['slug'] ?? '') === $slug) {
        return $cache[$term_id] = [
          'slug' => $slug,
          'name' => (string) ($city['name'] ?? $slug),
          'country' => is_array($city['country'] ?? null) ? $city['country'] : [],
        ];
      }
    }
  } catch (HotelsApiException $e) {
    return $cache[$term_id] = null;
  }

  return $cache[$term_id] = null;
}

/**
 * Страна WordPress по слагу страны в хабе — нужна, чтобы построить адреса
 * каталога и карточек от курорта. Записи ещё нет — временная страна
 * (virtual-country.php).
 */
function bsi_hotels_api_country_post(string $api_country_slug): ?WP_Post
{
  if ($api_country_slug === '') {
    return null;
  }

  static $cache = [];
  if (array_key_exists($api_country_slug, $cache)) {
    return $cache[$api_country_slug];
  }

  $countries = get_posts([
    'post_type' => 'country',
    'post_status' => 'publish',
    'post_parent' => 0,
    'posts_per_page' => -1,
    'no_found_rows' => true,
  ]);

  foreach ($countries as $country) {
    if (bsi_hotels_api_country_slug((int) $country->ID) === $api_country_slug) {
      return $cache[$api_country_slug] = $country;
    }
  }

  return $cache[$api_country_slug] = bsi_hotels_api_virtual_country($api_country_slug);
}

/**
 * Отели курорта из хаба для страницы терма.
 *
 * @return array{items: array, total: int, catalog_url: string, city: array}|null
 */
function bsi_hotels_api_resort_hotels(int $term_id, int $limit = 12): ?array
{
  $city = bsi_hotels_api_resort_city($term_id);
  if (!$city) {
    return null;
  }

  $country = bsi_hotels_api_country_post((string) ($city['country']['slug'] ?? ''));
  if (!$country) {
    return null;
  }

  $client = bsi_hotels_api();
  if (!$client) {
    return null;
  }

  try {
    $list = $client->hotels([
      'city' => $city['slug'],
      'limit' => $limit,
      'sort' => 'name',
      'order' => 'asc',
    ]);
  } catch (HotelsApiException $e) {
    return null;
  }

  $catalog_url = bsi_hotels_api_catalog_url($country);

  return [
    'items' => bsi_hotels_api_filter_items($list['items']),
    'total' => (int) $list['total'],
    'catalog_url' => $catalog_url,
    'resort_url' => bsi_hotels_api_resort_url($catalog_url, $city['slug']),
    'city' => $city,
  ];
}
