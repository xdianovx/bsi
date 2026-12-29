<?php

declare(strict_types=1);

/**
 * AJAX: страница каталога отелей из хаба BSIHOTELS.
 *
 * Переключение страницы и курорта перерисовывает только каталог, без
 * перезагрузки страны целиком. Разметку отдаёт тот же партиал, что и первый
 * заход — template-parts/pages/country/hotels-api-list.php.
 */

add_action('wp_ajax_bsi_hotels_api_catalog', 'bsi_hotels_api_catalog_ajax');
add_action('wp_ajax_nopriv_bsi_hotels_api_catalog', 'bsi_hotels_api_catalog_ajax');

function bsi_hotels_api_catalog_ajax(): void
{
  $country_id = isset($_POST['country_id']) ? absint($_POST['country_id']) : 0;
  $country = $country_id ? get_post($country_id) : null;

  if (!$country instanceof WP_Post || $country->post_type !== 'country') {
    wp_send_json_error(['message' => 'Страна не найдена'], 400);
  }

  $paged = max(1, isset($_POST['page']) ? absint($_POST['page']) : 1);
  $resort = sanitize_title((string) ($_POST['resort'] ?? ''));

  /**
   * Ждать хаб одним длинным запросом нельзя: веб-сервер рвёт соединение
   * на тридцатой секунде и отдаёт 500. Поэтому ждём заведомо меньше лимита,
   * а если хаб не успел — честно говорим об этом клиенту, и тот спрашивает
   * снова. Холодная выдача у хаба доходит до двух минут, за несколько таких
   * подходов она успевает прогреться.
   *
   * Ставим до разбора фильтров: клиент читает таймаут при создании.
   */
  add_filter('bsi_hotels_api_timeout', static fn() => 20);

  // Фильтры едут той же строкой, что стоит в адресе каталога.
  parse_str((string) ($_POST['filters'] ?? ''), $query);
  $filters = bsi_hotels_api_catalog_filters(is_array($query) ? $query : []);

  /* Панель фильтров уже на странице: при отборе шлём только выдачу с картой,
     а для «Показать ещё» — одни карточки. */
  $part = (string) ($_POST['part'] ?? '');
  $part = in_array($part, ['results', 'rows'], true) ? $part : '';

  $catalog = bsi_hotels_api_catalog_query($country, $paged, $resort, $filters, $part !== 'rows');

  ob_start();
  get_template_part('template-parts/pages/country/hotels-api-list', null, [
    'country' => $country,
    'catalog' => $catalog,
    'paged' => $paged,
    'part' => $part,
  ]);
  $html = (string) ob_get_clean();

  // Заголовок и title — как у страницы курорта, открытой по прямой ссылке.
  $names = array_column($catalog['resorts'], 'name', 'slug');
  $heading = isset($names[$resort])
    ? 'Отели: ' . $names[$resort] . ', ' . $country->post_title
    : bsi_hotels_api_catalog_heading($country);

  // Веб-сервер прода ответы не сжимает, а выдача с картой весит под 200 КБ.
  if (!headers_sent() && function_exists('ob_gzhandler') && !ini_get('zlib.output_compression')) {
    ob_start('ob_gzhandler');
  }

  wp_send_json_success([
    'html' => $html,
    'heading' => $heading,
    'title' => $heading . ' — цены, фото и бронирование | ' . get_bloginfo('name'),
    // Хаб не успел — в разметке заглушки, клиент переспросит.
    'pending' => $catalog['error'] !== '',
    'total' => (int) ($catalog['list']['total'] ?? 0),
    'pages' => (int) ($catalog['list']['pages'] ?? 0),
  ], null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * AJAX: снимок отеля для карточки метки на карте.
 *
 * Карта знает только координаты и цену, поэтому фото спрашиваем по одному, при
 * наведении. Адрес снимка храним сутки — «Обновить отели» его сбросит.
 */
add_action('wp_ajax_bsi_hotels_api_photo', 'bsi_hotels_api_photo_ajax');
add_action('wp_ajax_nopriv_bsi_hotels_api_photo', 'bsi_hotels_api_photo_ajax');

function bsi_hotels_api_photo_ajax(): void
{
  $id = absint($_POST['id'] ?? 0);
  $client = bsi_hotels_api();

  if (!$id || !$client) {
    wp_send_json_error([], 400);
  }

  $photo = get_transient('bsi_hotels_photo_' . $id);

  if ($photo === false) {
    try {
      $hotel = $client->hotel((string) $id);
    } catch (HotelsApiException $e) {
      wp_send_json_error([], 502);
    }

    $photo = (string) ($hotel['photo'] ?? $hotel['photos'][0]['url'] ?? '');
    set_transient('bsi_hotels_photo_' . $id, $photo, DAY_IN_SECONDS);
  }

  wp_send_json_success(['photo' => esc_url_raw($photo)]);
}
