<?php

declare(strict_types=1);

/**
 * AJAX: цена конкретного заезда в отеле из хаба BSIHOTELS.
 *
 * Календарь на странице отеля показывает цены только за те дни, которые хаб
 * успел прогреть. Остальные дни не заняты — про них просто ещё не спрашивали,
 * поэтому клик по такому дню приходит сюда, а мы просим хаб посчитать заезд.
 * На холодной дате он ходит к поставщику: это секунды, но не пустой ответ.
 *
 * Браузер не может обратиться к хабу напрямую — он живёт во внутренней сети,
 * а его адрес лежит в конфиге темы.
 */

/**
 * Гости и перелёт из запроса, в пределах хаба: взрослых 1–6, детей 0–4.
 *
 * @return array{adults: int, children: int, flight: bool}
 */
function bsi_hotels_api_request_party(): array
{
  return [
    'adults' => min(6, max(1, absint($_POST['adults'] ?? 2))),
    'children' => min(4, absint($_POST['children'] ?? 0)),
    'flight' => !empty($_POST['flight']),
  ];
}

/** Те же гости и перелёт параметрами `/search`. Вылет всегда из Москвы. */
function bsi_hotels_api_party_params(array $party): array
{
  return [
    'adults' => $party['adults'],
    'children' => $party['children'],
  ] + ($party['flight'] ? ['flight_from' => 'moscow'] : []);
}

/** Строка расчёта или поиска хаба → тариф для витрины. */
function bsi_hotels_api_offer_row(array $row): array
{
  $price = [
    'amount' => (float) ($row['total'] ?? 0),
    'amount_rub' => (float) ($row['total_rub'] ?? 0),
    'currency' => (string) ($row['currency'] ?? ''),
  ];
  $nights = (int) ($row['nights'] ?? 0);
  $stay = (int) ($row['hotel_stay']['nights'] ?? 0);
  $confirmation = (string) ($row['confirmation'] ?? '');

  return [
    'room' => (string) ($row['room_type_id'] ?? ''),
    'meal' => (string) ($row['meal']['code'] ?? ''),
    'mealLabel' => bsi_hotel_view_meal_label((string) ($row['meal']['code'] ?? '')),
    'placementLabel' => bsi_hotel_view_placement_label((string) ($row['placement'] ?? '')),
    'price' => bsi_hotel_view_price($price),
    'priceOriginal' => bsi_hotel_view_price_original($price),
    'priceValue' => $price['amount_rub'] ?: $price['amount'],
    /* Подтверждение считается по самой неуверенной ночи заезда: одна ночь
       под запрос — всё проживание под запрос. */
    'confirmation' => $confirmation,
    'confirmationLabel' => bsi_hotel_view_confirmation_label($confirmation),
    /* С перелётом: рейс, своя ссылка брони и ночи в отеле, если часть в дороге. */
    'flight' => (string) ($row['flight']['name'] ?? ''),
    'booking' => esc_url_raw((string) ($row['booking_url'] ?? ''), ['https', 'http']),
    'stayLabel' => $stay > 0 && $stay < $nights ? 'в отеле ' . str_replace(' ', "\u{00A0}", bsi_hotel_view_nights_label($stay)) : '',
  ];
}

add_action('wp_ajax_bsi_hotels_api_quote', 'bsi_hotels_api_quote_ajax');
add_action('wp_ajax_nopriv_bsi_hotels_api_quote', 'bsi_hotels_api_quote_ajax');

function bsi_hotels_api_quote_ajax(): void
{
  $hotel_id = isset($_POST['hotel']) ? absint($_POST['hotel']) : 0;
  $check_in = sanitize_text_field((string) ($_POST['check_in'] ?? ''));
  $nights = isset($_POST['nights']) ? absint($_POST['nights']) : 0;

  if (!$hotel_id || $nights < 1 || $nights > 30 || !preg_match('~^\d{4}-\d{2}-\d{2}$~', $check_in)) {
    wp_send_json_error(['message' => 'Неверные параметры запроса'], 400);
  }

  /* Холодная дата уходит к поставщику, и ответ занимает секунды. Ждём дольше
     обычного, но с запасом до предела веб-сервера.

     Фильтр стоит до bsi_hotels_api(): таймаут читается в конструкторе клиента,
     а клиент живёт один на запрос — поставленный после него фильтр опоздал бы. */
  $party = bsi_hotels_api_request_party();
  add_filter('bsi_hotels_api_timeout', static fn() => $party['flight'] ? 40 : 20);

  $client = bsi_hotels_api();
  if (!$client) {
    wp_send_json_error(['message' => 'Хаб отелей не настроен'], 503);
  }

  /* `/quote` считает только двоих взрослых и без перелёта. Всё остальное —
     через `/search` на одну дату и одну длительность. */
  if ($party['flight'] || $party['adults'] !== 2 || $party['children'] > 0) {
    bsi_hotels_api_quote_by_search($client, $hotel_id, $check_in, $nights, $party);
  }

  try {
    $quote = $client->quote($hotel_id, $check_in, $nights);
  } catch (HotelsApiException $e) {
    // 501 — у поставщика нет тарифов на такую длительность, это не сбой.
    $code = $e->getCode() === 501 ? 200 : 502;

    wp_send_json_error([
      'message' => $e->getCode() === 501
        ? 'На такую длительность тарифов нет'
        : 'Не удалось получить цены',
    ], $code);
  }

  $rooms = [];
  foreach ((array) ($quote['quotes'] ?? []) as $row) {
    // Неполный расчёт значит «на часть ночей цены нет» — показывать нечего.
    if (empty($row['complete']) || empty($row['available'])) {
      continue;
    }

    $rooms[] = bsi_hotels_api_offer_row($row);
  }

  usort($rooms, static fn(array $a, array $b) => $a['priceValue'] <=> $b['priceValue']);

  wp_send_json_success([
    'quotes' => $rooms,
    'nights' => (int) ($quote['nights'] ?? $nights),
    'checkIn' => (string) ($quote['check_in'] ?? $check_in),
    'booking' => (string) ($quote['booking']['url'] ?? ''),
    'pricedBy' => (string) ($quote['priced_by'] ?? ''),
    /* true — хаб ходил к оператору, false — ответил из своего кеша.
       На экран не идёт, нужно для логов и замеров. */
    'refreshed' => !empty($quote['refreshed']),
  ]);
}

/**
 * Расчёт заезда через поиск: другой состав гостей или перелёт.
 */
function bsi_hotels_api_quote_by_search(HotelsApiClient $client, int $hotel_id, string $check_in, int $nights, array $party): void
{
  try {
    $search = $client->search($hotel_id, [
      'check_in_from' => $check_in,
      'nights_from' => $nights,
    ] + bsi_hotels_api_party_params($party));
  } catch (HotelsApiException $e) {
    wp_send_json_error(['message' => 'Не удалось получить цены'], 502);
  }

  // Стоп-продажу не показываем: забронировать её нельзя.
  $offers = array_filter($search['offers'], static fn($row): bool => !empty($row['available']));
  $rooms = array_values(array_map('bsi_hotels_api_offer_row', $offers));
  usort($rooms, static fn(array $a, array $b) => $a['priceValue'] <=> $b['priceValue']);

  /* Без перелёта своей ссылки у варианта нет: берём ссылку расчёта и меняем
     в ней состав гостей, иначе оператор откроет цену на двоих. */
  $booking = '';
  if (!$party['flight'] && $rooms) {
    try {
      $url = (string) ($client->quote($hotel_id, $check_in, $nights)['booking']['url'] ?? '');
      $booking = $url === '' ? '' : add_query_arg(['ADULT' => $party['adults'], 'CHILD' => $party['children']], $url);
    } catch (HotelsApiException $e) {
      $booking = '';
    }
  }

  wp_send_json_success([
    'quotes' => $rooms,
    'nights' => $nights,
    'checkIn' => $check_in,
    'booking' => $booking,
    'flightsAvailable' => $search['flights_available'],
    'soldFromNights' => $search['sold_from_nights'],
    'soldOut' => !$rooms && (bool) $search['offers'],
    'refreshed' => $search['refreshed'],
  ]);
}
