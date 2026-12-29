<?php

declare(strict_types=1);

/**
 * Страны хаба, для которых в WordPress ещё нет страницы (Кения, Иордания…).
 *
 * Каталог, курорты и отели такой страны открываются по тем же адресам, что
 * и у остальных: /country/keniya/hotel/. Вместо записи CPT `country` код
 * получает временный WP_Post с отрицательным ID — в базу он не пишется.
 * Страну завели и опубликовали — берётся настоящая запись, а если её слаг
 * другой, прежние адреса ведут на неё 301.
 */

/** Флаги из медиатеки: код страны в хабе бывает неверным, поэтому список свой. */
const BSI_HOTELS_VIRTUAL_FLAGS = [
  'kenya' => 'ke',
  'seychelles' => 'sc',
  'jordan' => 'jo',
  'hong-kong' => 'hk',
  'macau' => 'mo',
];

/** Слаг страны на сайте: та же транслитерация, что у плагина Cyr-To-Lat. */
function bsi_hotels_api_country_path(string $name, string $api_slug): string
{
  $latin = strtr(mb_strtolower($name), [
    'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh',
    'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
    'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'cz',
    'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shh', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
  ]);

  return trim((string) preg_replace('~[^a-z0-9]+~', '-', $latin), '-') ?: $api_slug;
}

/** Отрицательный ID временной страны: с записями WordPress не пересекается. */
function bsi_hotels_api_virtual_id(string $api_slug): int
{
  return -(crc32($api_slug) & 0x7fffffff);
}

function bsi_hotels_api_is_virtual_country(WP_Post $country): bool
{
  return $country->ID < 0;
}

/** Слаг хаба по отрицательному ID; пусто — такой страны в хабе нет. */
function bsi_hotels_api_virtual_slug(int $country_id): string
{
  foreach (array_keys(bsi_hotels_api_published_countries() ?? []) as $slug) {
    if (bsi_hotels_api_virtual_id((string) $slug) === $country_id) {
      return (string) $slug;
    }
  }

  return '';
}

/**
 * Временная страна по слагу хаба. null — страна в хабе закрыта или её адрес
 * уже занят опубликованной записью WordPress.
 */
function bsi_hotels_api_virtual_country(string $api_slug): ?WP_Post
{
  $name = (string) ((bsi_hotels_api_published_countries() ?? [])[$api_slug] ?? '');
  if ($name === '') {
    return null;
  }

  $path = bsi_hotels_api_country_path($name, $api_slug);
  $taken = get_page_by_path($path, OBJECT, 'country');
  if ($taken instanceof WP_Post && $taken->post_status === 'publish') {
    return null;
  }

  return new WP_Post((object) [
    'ID' => bsi_hotels_api_virtual_id($api_slug),
    'post_type' => 'country',
    'post_status' => 'publish',
    'post_title' => $name,
    'post_name' => $path,
    'post_parent' => 0,
    'filter' => 'raw',
  ]);
}

/** Страна из адреса /country/{слаг}/…: запись WordPress или временная из хаба. */
function bsi_hotels_api_country_by_path(string $path): ?WP_Post
{
  static $cache = [];
  if (array_key_exists($path, $cache)) {
    return $cache[$path];
  }

  $post = $path !== '' ? get_page_by_path($path, OBJECT, 'country') : null;
  $post = $post instanceof WP_Post ? $post : null;

  if ($path !== '' && (!$post || $post->post_status !== 'publish')) {
    foreach (bsi_hotels_api_published_countries() ?? [] as $slug => $name) {
      if (bsi_hotels_api_country_path((string) $name, (string) $slug) === $path) {
        $post = bsi_hotels_api_country_post((string) $slug) ?? $post;
        break;
      }
    }
  }

  return $cache[$path] = $post;
}

/** Страна по ID из AJAX-запроса каталога. */
function bsi_hotels_api_country_by_id(int $country_id): ?WP_Post
{
  if ($country_id < 0) {
    return bsi_hotels_api_virtual_country(bsi_hotels_api_virtual_slug($country_id));
  }

  $post = $country_id ? get_post($country_id) : null;

  return $post instanceof WP_Post && $post->post_type === 'country' ? $post : null;
}

/** Страница страны; у временной её нет — ведём в каталог отелей. */
function bsi_hotels_api_country_url(WP_Post $country): string
{
  return bsi_hotels_api_is_virtual_country($country)
    ? bsi_hotels_api_catalog_url($country)
    : (string) get_permalink($country);
}

function bsi_hotels_api_country_flag(WP_Post $country): string
{
  if (!bsi_hotels_api_is_virtual_country($country)) {
    return bsi_get_country_flag_url((int) $country->ID);
  }

  $flag = BSI_HOTELS_VIRTUAL_FLAGS[bsi_hotels_api_virtual_slug((int) $country->ID)] ?? '';

  return $flag !== '' ? content_url('/uploads/2025/11/' . $flag . '.svg') : '';
}

/** WordPress записи не нашёл и поставил 404, но каталог у страны есть. */
add_action('wp', static function (): void {
  $path = (string) get_query_var('country_hotels');
  if ($path === '' || !is_404()) {
    return;
  }

  $country = bsi_hotels_api_country_by_path($path);
  if ($country && bsi_hotels_api_is_virtual_country($country)) {
    $GLOBALS['wp_query']->is_404 = false;
    status_header(200);
  }
});

/** Страну завели с другим слагом — прежние адреса отелей ведут на новые. */
add_action('template_redirect', static function (): void {
  $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
  if (!is_404() || !preg_match('~/country/([^/]+)/hotel(/[^?]*)?(\?.*)?$~', $uri, $m)) {
    return;
  }

  $country = bsi_hotels_api_country_by_path($m[1]);
  if (!$country || $country->post_status !== 'publish' || $country->post_name === $m[1]) {
    return;
  }

  $tail = ltrim($m[2] ?? '', '/');
  wp_safe_redirect(bsi_hotels_api_catalog_url($country) . $tail . ($m[3] ?? ''), 301);
  exit;
}, 1);
