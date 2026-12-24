<?php

/**
 * Рейтинг и отзывы Tripadvisor на странице отеля из хаба.
 *
 * Каждый вызов хаб оплачивает TripAdvisor: рейтинг — 1 единица, отзывы —
 * ещё 1 (сколько бы их ни было, поэтому берём максимум — 5). Поэтому в два шага:
 *   1. без `reviews` при загрузке страницы — виджет под шапкой: оценка,
 *      столбики, категории (1 единица). Грузит JS: роботы его обычно не
 *      выполняют и денег не тратят.
 *   2. `reviews=1` — 5 последних отзывов в секцию #hotel-reviews (2 единицы:
 *      хаб отдаёт отзывы только вместе с рейтингом). JS просит их, когда
 *      секция подъезжает к экрану или по «Читать отзывы». `lang=en` — на
 *      английском, по переключателю языка.
 *
 * Кеша нет: условия TripAdvisor разрешают хранить только ID. С одного IP —
 * не больше BSI_TRIPADVISOR_IP_LIMIT вызовов в час, чтобы admin-ajax нельзя
 * было крутить в цикле за наш счёт.
 *
 * Отель не привязан к TripAdvisor (404) или хаб без ключа (501) — пустой
 * ответ, ничего не показываем. Клиент — js/modules/hotel-tripadvisor.js.
 */

const BSI_TRIPADVISOR_IP_LIMIT = 30;
const BSI_TRIPADVISOR_REVIEWS = 5;

/* Секция с карточками отзывов временно скрыта (24.12.2026). Вернуть — true:
   появятся секция и ссылки на неё в виджете оценки. */
const BSI_HOTEL_REVIEWS_ENABLED = false;

add_action('wp_ajax_bsi_hotels_api_tripadvisor', 'bsi_hotels_api_tripadvisor_ajax');
add_action('wp_ajax_nopriv_bsi_hotels_api_tripadvisor', 'bsi_hotels_api_tripadvisor_ajax');

function bsi_hotels_api_tripadvisor_ajax(): void
{
  $hotel_id = isset($_POST['hotel']) ? absint($_POST['hotel']) : 0;
  if (!$hotel_id) {
    wp_send_json_error(['message' => 'Не передан отель'], 400);
  }

  /* Администратора не ограничиваем: при вёрстке страницу перезагружают
     десятки раз, и блок пропадал на час. */
  if (!current_user_can('manage_options')) {
    $ip = sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $limit_key = 'bsi_ta_ip_' . md5($ip);
    $calls = (int) get_transient($limit_key);
    if ($calls >= BSI_TRIPADVISOR_IP_LIMIT) {
      wp_send_json_error(['message' => 'Слишком много запросов'], 429);
    }
    set_transient($limit_key, $calls + 1, HOUR_IN_SECONDS);
  }

  $client = bsi_hotels_api();
  if (!$client) {
    wp_send_json_success([]);
  }

  $with_reviews = !empty($_POST['reviews']);
  $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'ru';
  $empty = $with_reviews ? ['reviews' => ''] : ['widget' => ''];

  try {
    $data = $client->tripadvisor($hotel_id, $with_reviews ? BSI_TRIPADVISOR_REVIEWS : 0, $lang);
  } catch (HotelsApiException $e) {
    wp_send_json_success($empty);
  }

  $view = bsi_hotels_api_tripadvisor_view($data);
  if (!$view) {
    wp_send_json_success($empty);
  }

  $parts = $with_reviews ? ['reviews'] : ['widget'];
  $result = [];

  foreach ($parts as $part) {
    ob_start();
    get_template_part('template-parts/hotel-page/tripadvisor-content', null, ['tripadvisor' => $view, 'part' => $part, 'lang' => $lang]);
    $result[$part] = trim((string) ob_get_clean());
  }

  wp_send_json_success($result);
}

/**
 * Ответ хаба → данные для шаблона. null — показывать нечего.
 */
function bsi_hotels_api_tripadvisor_view(array $data): ?array
{
  $rating = isset($data['rating']) ? (float) $data['rating'] : 0.0;
  $url = (string) ($data['url'] ?? '');

  // Без оценки и без ссылки на TripAdvisor блок показывать нельзя по их правилам.
  if ($rating <= 0 || $url === '') {
    return null;
  }

  $subratings = [];
  foreach ((array) ($data['subratings'] ?? []) as $row) {
    $name = trim((string) ($row['name'] ?? ''));
    $value = (float) ($row['rating'] ?? 0);
    if ($name !== '' && $value > 0) {
      $subratings[] = ['name' => $name, 'rating' => $value];
    }
  }

  $breakdown = [];
  foreach ((array) ($data['breakdown'] ?? []) as $row) {
    $name = trim((string) ($row['name'] ?? ''));
    if ($name !== '') {
      $breakdown[] = ['name' => $name, 'count' => max(0, (int) ($row['count'] ?? 0))];
    }
  }

  $reviews = [];
  foreach ((array) ($data['reviews'] ?? []) as $row) {
    $text = trim((string) ($row['text'] ?? ''));
    $review_url = (string) ($row['url'] ?? '');
    // Отзыв без ссылки на оригинал показывать нельзя.
    if ($text === '' || $review_url === '') {
      continue;
    }

    $time = strtotime((string) ($row['published'] ?? ''));

    $photos = [];
    foreach ((array) ($row['photos'] ?? []) as $photo) {
      $photo_url = (string) ($photo['url'] ?? '');
      if ($photo_url !== '') {
        $photos[] = $photo_url;
      }
    }

    $reviews[] = [
      'rating' => max(0, min(5, (int) ($row['rating'] ?? 0))),
      'title' => trim((string) ($row['title'] ?? '')),
      'text' => $text,
      'author' => trim((string) ($row['author'] ?? '')),
      'author_location' => trim((string) ($row['author_location'] ?? '')),
      'avatar' => (string) ($row['author_avatar_url'] ?? ''),
      'date' => $time ? wp_date('j F Y', $time) : '',
      'trip' => bsi_hotels_api_tripadvisor_trip(
        (string) ($row['trip_type'] ?? ''),
        (string) ($row['travel_month'] ?? '')
      ),
      // Фото — ссылки на CDN TripAdvisor: показываем как есть, к себе не копируем.
      'photos' => array_slice($photos, 0, 4),
      'url' => $review_url,
    ];
  }

  return [
    'rating' => $rating,
    'rating_image' => bsi_hotels_api_tripadvisor_bubbles((string) ($data['rating_image_url'] ?? '')),
    'count' => (int) ($data['reviews_count'] ?? 0),
    'url' => $url,
    'write_url' => (string) ($data['write_review_url'] ?? ''),
    'subratings' => $subratings,
    'breakdown' => $breakdown,
    'reviews' => $reviews,
  ];
}

/**
 * «4,5» — оценка с запятой, без лишнего нуля.
 */
function bsi_hotels_api_tripadvisor_rating(float $rating): string
{
  return number_format($rating, 1, ',', '');
}


/**
 * «Семьёй, в декабре 2026» — тип и месяц поездки одной строкой.
 */
function bsi_hotels_api_tripadvisor_trip(string $type, string $month): string
{
  $types = [
    'BUSINESS' => 'По работе',
    'COUPLES' => 'Парой',
    'FAMILY' => 'Семьёй',
    'FRIENDS' => 'С друзьями',
    'SOLO' => 'Один',
  ];

  $parts = [];
  if (isset($types[strtoupper($type)])) {
    $parts[] = $types[strtoupper($type)];
  }

  if (preg_match('~^(\d{4})-(\d{2})$~', $month, $m)) {
    $months = ['январе', 'феврале', 'марте', 'апреле', 'мае', 'июне', 'июле', 'августе', 'сентябре', 'октябре', 'ноябре', 'декабре'];
    $index = (int) $m[2] - 1;
    if (isset($months[$index])) {
      $parts[] = 'в ' . $months[$index] . ' ' . $m[1];
    }
  }

  return $parts ? mb_strtoupper(mb_substr(implode(', ', $parts), 0, 1)) . mb_substr(implode(', ', $parts), 1) : '';
}

/**
 * Словесная оценка по шкале TripAdvisor.
 */
function bsi_hotels_api_tripadvisor_grade(float $rating): string
{
  if ($rating >= 4.5) {
    return 'Отлично';
  }
  if ($rating >= 4) {
    return 'Очень хорошо';
  }
  if ($rating >= 3) {
    return 'Неплохо';
  }
  if ($rating >= 2) {
    return 'Плохо';
  }
  return 'Ужасно';
}

/**
 * Картинка-оценка TripAdvisor: PNG 119×20 мылится на ретине, а у того же
 * адреса есть SVG (проверено 2026-12-07). Меняем расширение только для их
 * папки с оценками, остальное отдаём как есть.
 */
function bsi_hotels_api_tripadvisor_bubbles(string $url): string
{
  if (preg_match('~^https://www\.tripadvisor\.[a-z.]+/img/cdsi/img2/ratings/traveler/[^/?#]+\.png$~', $url)) {
    return substr($url, 0, -4) . '.svg';
  }

  return $url;
}
