<?php

/**
 * Страница отеля из хаба BSIHOTELS: /country/{country}/hotel/{slug}/
 *
 * Тот же URL, что у отелей, заведённых в WordPress. Хаб — источник истины по
 * отелям, поэтому он идёт первым: если отель там есть, показываем его карточку,
 * даже когда в WordPress лежит пост с тем же слагом. Пост остаётся запасным
 * вариантом — для отелей, которых в хабе нет.
 */

add_action('template_redirect', 'bsi_hotels_api_hotel_page', 5);
function bsi_hotels_api_hotel_page(): void
{
  if (!is_404() && !is_singular('hotel')) {
    return;
  }

  $request = bsi_hotels_api_parse_hotel_request();
  if (!$request) {
    return;
  }

  [$country, $hotel_slug] = $request;

  $api_country = bsi_hotels_api_country_slug((int) $country->ID);
  $client = bsi_hotels_api();

  if (!$client) {
    return;
  }

  // Страны нет в списке хаба: у всех её отелей могли пропасть цены, но прямая
  // ссылка на отель обязана открываться. Отель из WordPress при этом главнее.
  if ($api_country === '' && bsi_hotels_api_wp_hotel_exists($hotel_slug)) {
    return;
  }

  try {
    $hotel = bsi_hotels_api_find_hotel($client, $hotel_slug);
  } catch (HotelsApiException $e) {
    // Хаб сказал «такого отеля нет» — отдаём то, что было: пост WordPress,
    // а если его нет, то честный 404.
    if ($e->getCode() === 404 || bsi_hotels_api_wp_hotel_exists($hotel_slug)) {
      return;
    }

    // Хаб не ответил (таймаут, 5xx). 404 тут выкинул бы страницу из индекса
    // из-за минутного сбоя, поэтому 503: поисковик зайдёт позже.
    status_header(503);
    header('Retry-After: 300');
    nocache_headers();
    wp_die(
      'Не удалось загрузить страницу отеля. Обновите её через минуту.',
      'Отель временно недоступен',
      ['response' => 503]
    );
  }

  // Отель другой страны по этому адресу — не наша страница.
  if (!bsi_hotels_api_hotel_belongs_to_country($hotel, $api_country, $country)) {
    return;
  }

  // Один отель — один адрес: /hotel/3913/ и устаревшие варианты ведут 301
  // на канонический /hotel/{название-id}/ (или слаг хаба).
  $canonical_key = bsi_hotels_api_hotel_key($hotel);
  if ($canonical_key !== '' && $canonical_key !== $hotel_slug) {
    $target = trailingslashit(bsi_hotels_api_catalog_url($country)) . $canonical_key . '/';
    $query = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
    wp_safe_redirect($query !== '' ? $target . '?' . $query : $target, 301);
    exit;
  }

  global $wp_query, $bsi_hotels_api_hotel;

  $wp_query->is_404 = false;
  status_header(200);

  $bsi_hotels_api_hotel = [
    'hotel' => $hotel,
    'slug' => $hotel_slug,
    'country' => $country,
  ];

  $template = locate_template('country-hotel-api.php');
  if ($template) {
    include $template;
    exit;
  }
}

/**
 * Адрес отеля в админке хаба — тем, кто правит контент; остальным пусто.
 * Админка живёт на том же домене, что и API: https://host/api → https://host/admin.
 * Вход в неё свой, права проверяет сам хаб.
 */
function bsi_hotels_api_edit_url(int $hotel_id): string
{
  if ($hotel_id <= 0 || !current_user_can('edit_posts')) {
    return '';
  }

  return preg_match('~^https?://[^/]+~', bsi_hotels_api_config()['base_url'], $host)
    ? $host[0] . '/admin#/hotels/' . $hotel_id
    : '';
}

/** Та же ссылка в верхней панели WordPress. */
add_action('admin_bar_menu', 'bsi_hotels_api_admin_bar_edit', 81);
function bsi_hotels_api_admin_bar_edit(WP_Admin_Bar $bar): void
{
  global $bsi_hotels_api_hotel;

  $url = bsi_hotels_api_edit_url((int) ($bsi_hotels_api_hotel['hotel']['id'] ?? 0));
  if ($url === '') {
    return;
  }

  $bar->add_node([
    'id' => 'bsi-hotels-edit',
    'title' => 'Редактировать в BSIHOTELS',
    'href' => $url,
    'meta' => ['target' => '_blank', 'rel' => 'noopener'],
  ]);
}

/**
 * Разбирает адрес вида /country/{country}/hotel/{slug}/.
 *
 * @return array{0: WP_Post, 1: string}|null
 */
function bsi_hotels_api_parse_hotel_request(): ?array
{
  $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
  $home = trim((string) parse_url(home_url(), PHP_URL_PATH), '/');

  if ($home !== '' && str_starts_with($path, $home . '/')) {
    $path = substr($path, strlen($home) + 1);
  }

  $parts = explode('/', $path);

  if (count($parts) !== 4 || $parts[0] !== 'country' || $parts[2] !== 'hotel') {
    return null;
  }

  $country = get_page_by_path($parts[1], OBJECT, 'country');
  if (!$country instanceof WP_Post) {
    return null;
  }

  $slug = sanitize_title($parts[3]);
  if ($slug === '') {
    return null;
  }

  return [$country, $slug];
}

/**
 * Минимальная ставка за ночь по всем номерам отеля.
 *
 * @return array{amount: float, currency: string}|null
 */
function bsi_hotels_api_min_rate(array $hotel): ?array
{
  $min = null;

  foreach ($hotel['room_types'] ?? [] as $room) {
    foreach ($room['rates'] ?? [] as $rate) {
      if ((int) ($rate['available'] ?? 0) <= 0) {
        continue;
      }

      $amount = (float) ($rate['price'] ?? $rate['base_price'] ?? 0);
      if ($amount <= 0) {
        continue;
      }

      $currency = (string) ($rate['base_currency'] ?? '');

      if ($min === null || $amount < $min['amount']) {
        $min = ['amount' => $amount, 'currency' => $currency];
      }
    }
  }

  return $min;
}

/**
 * Есть ли у карточки содержимое, ради которого её стоит отдавать поисковику.
 * Отель без описания, фото и номеров — пустая страница.
 */
function bsi_hotels_api_hotel_is_thin(array $hotel): bool
{
  if (trim((string) ($hotel['description'] ?? '')) !== '') {
    return false;
  }

  if (!empty($hotel['photos'])) {
    return false;
  }

  if (!empty($hotel['amenities'])) {
    return false;
  }

  // Номера — уже содержание: цены к ним подтянутся при первом обращении,
  // хаб держит их pull-through кэшем и наполняет по спросу.
  if (!empty($hotel['room_types'])) {
    return false;
  }

  return bsi_hotels_api_min_rate($hotel) === null;
}

/**
 * Курорт, которого нет в хабе, не должен отдавать пустую страницу с кодом 200 —
 * иначе в индекс попадают адреса вида /hotel/kurort/чтоугодно/.
 */
add_action('template_redirect', 'bsi_hotels_api_validate_resort', 6);
function bsi_hotels_api_validate_resort(): void
{
  $slug = sanitize_title((string) get_query_var('country_hotel_resort'));
  if ($slug === '') {
    return;
  }

  $country_slug = (string) get_query_var('country_hotels');
  $country = $country_slug !== '' ? get_page_by_path($country_slug, OBJECT, 'country') : null;

  if (!$country instanceof WP_Post) {
    return;
  }

  if (bsi_hotels_api_current_resort((int) $country->ID) !== null) {
    return;
  }

  // Город в хабе слили с дублем: старый слаг хаб ещё узнаёт и отвечает новым.
  $api_country = bsi_hotels_api_country_slug((int) $country->ID);
  $client = bsi_hotels_api();
  if ($api_country !== '' && $client) {
    $city_slug = $client->citySlug($api_country, $slug);
    if ($city_slug !== '' && $city_slug !== $slug) {
      $target = bsi_hotels_api_resort_url(bsi_hotels_api_catalog_url($country), $city_slug);
      $query = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
      wp_safe_redirect($query !== '' ? $target . '?' . $query : $target, 301);
      exit;
    }
  }

  global $wp_query;
  $wp_query->set_404();
  status_header(404);
  nocache_headers();

  include get_404_template();
  exit;
}

/**
 * Тот ли это отель, что должен открываться по адресу страны.
 *
 * Обычно хватает слага страны. Но в хабе встречаются задвоенные страны
 * (`italiya` и `italy`), и тогда отель, привязанный ко второй записи,
 * терял бы свою страницу. Поэтому засчитываем и совпадение названия страны
 * с названием страны в WordPress.
 */
function bsi_hotels_api_hotel_belongs_to_country(array $hotel, string $api_country, WP_Post $country): bool
{
  if ($api_country !== '' && ($hotel['country']['slug'] ?? '') === $api_country) {
    return true;
  }

  $hotel_country = trim((string) ($hotel['country']['name'] ?? ''));
  if ($hotel_country === '') {
    return false;
  }

  return mb_strtolower($hotel_country) === mb_strtolower(trim((string) $country->post_title));
}

/**
 * Есть ли по этому адресу отель, заведённый в WordPress. Тогда при сбое хаба
 * показываем его, а не 503.
 */
function bsi_hotels_api_wp_hotel_exists(string $slug): bool
{
  return is_singular('hotel') || (bool) get_page_by_path($slug, OBJECT, 'hotel');
}
