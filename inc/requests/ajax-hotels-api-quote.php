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
 * Гости и перелёт из запроса: взрослых 1–6, до трёх детей с возрастом 0–15.
 *
 * Дети без возраста или с неверным возрастом — ошибка, а не запрос: хаб смешал
 * бы тарифы всех возрастов и отдал правдоподобную, но чужую цену.
 *
 * @return array{adults: int, ages: int[], flight: bool, town: string}|null null — гости заданы неверно
 */
function bsi_hotels_api_request_party(): ?array
{
  $ages = [];
  $raw = sanitize_text_field(wp_unslash((string) ($_POST['child_ages'] ?? '')));

  if ($raw !== '') {
    foreach (explode(',', $raw) as $age) {
      if (!preg_match('~^\d{1,2}$~', $age) || (int) $age > 15) {
        return null;
      }
      $ages[] = (int) $age;
    }
  }

  $children = absint($_POST['children'] ?? 0);
  if (count($ages) > 3 || ($children && $children !== count($ages))) {
    return null;
  }

  $town = sanitize_text_field(wp_unslash((string) ($_POST['flight_from'] ?? '')));
  if ($town === '') {
    $town = 'moscow';
  }
  if (!preg_match('~^[a-z][a-z-]{1,39}$~', $town)) {
    return null;
  }

  return [
    'adults' => min(6, max(1, absint($_POST['adults'] ?? 2))),
    'ages' => $ages,
    'flight' => !empty($_POST['flight']),
    'town' => $town,
  ];
}

/** Те же гости, перелёт и город вылета параметрами `/search`. */
function bsi_hotels_api_party_params(array $party): array
{
  return ['adults' => $party['adults']]
    + ($party['ages'] ? ['child_ages' => implode(',', $party['ages'])] : [])
    + ($party['flight'] ? ['flight_from' => $party['town']] : []);
}

/**
 * Ответ витрине на сбой хаба. 400 — ошибка сайта, а не хаба: пишем в лог
 * и повторить не предлагаем.
 */
function bsi_hotels_api_send_failure(HotelsApiException $e, string $message = 'Не удалось получить цены'): void
{
  $rejected = $e->getCode() === 400;
  error_log('BSIHOTELS: ' . ($rejected ? 'хаб отверг запрос: ' : 'хаб не ответил: ') . $e->getMessage());
  wp_send_json_error(['message' => $message, 'retry' => !$rejected], $rejected ? 400 : 502);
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
    'priceValue' => $price['amount_rub'] ?: $price['amount'],
    /* Подтверждение считается по самой неуверенной ночи заезда: одна ночь
       под запрос — всё проживание под запрос. */
    'confirmation' => $confirmation,
    'confirmationLabel' => bsi_hotel_view_confirmation_label($confirmation),
    /* Рейс (только с перелётом) и ссылка на этот вариант у оператора. */
    'flight' => (string) ($row['flight']['name'] ?? ''),
    'booking' => esc_url_raw((string) ($row['booking_url'] ?? ''), ['https', 'http']),
    /* false — стоп-продажа: строка стоит в конце с пометкой, выбрать её нельзя. */
    'available' => !empty($row['available']),
    /* Даты проживания: с перелётом заселение бывает на день позже вылета. */
    'stayFrom' => (string) ($row['hotel_stay']['check_in'] ?? ''),
    'stayTo' => (string) ($row['hotel_stay']['check_out'] ?? ''),
    'stayNights' => $stay,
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
  if (!$party) {
    wp_send_json_error(['message' => 'Укажите возраст детей', 'retry' => false], 400);
  }
  add_filter('bsi_hotels_api_timeout', static fn() => 40);

  $client = bsi_hotels_api();
  if (!$client) {
    wp_send_json_error(['message' => 'Хаб отелей не настроен'], 503);
  }

  bsi_hotels_api_quote_by_search($client, $hotel_id, $check_in, $nights, $party);
}

/**
 * Расчёт заезда через `/search` на одну дату и одну длительность.
 *
 * `/quote` складывает ночные ставки и расходится с ценой оператора на странице
 * брони. Ссылка брони у каждого варианта своя, готовой строкой: её не дописываем.
 */
function bsi_hotels_api_quote_by_search(HotelsApiClient $client, int $hotel_id, string $check_in, int $nights, array $party): void
{
  try {
    $search = $client->search($hotel_id, [
      'check_in_from' => $check_in,
      'nights_from' => $nights,
    ] + bsi_hotels_api_party_params($party));
  } catch (HotelsApiException $e) {
    bsi_hotels_api_send_failure($e);
  }

  $rooms = array_map('bsi_hotels_api_offer_row', $search['offers']);
  usort($rooms, static fn(array $a, array $b) => [!$a['available'], $a['priceValue']] <=> [!$b['available'], $b['priceValue']]);

  wp_send_json_success([
    'quotes' => $rooms,
    'nights' => $nights,
    'checkIn' => $check_in,
    'flightsAvailable' => $search['flights_available'],
    'soldFromNights' => $search['sold_from_nights'],
    'refreshed' => $search['refreshed'],
  ]);
}
