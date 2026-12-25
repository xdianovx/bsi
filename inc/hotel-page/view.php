<?php

/**
 * View-model страницы отеля.
 *
 * Приводит два источника — карточку из хаба BSIHOTELS и пост WordPress типа
 * hotel — к одной структуре, чтобы шаблоны в template-parts/hotel-page/
 * ничего не знали про источник данных.
 *
 * Структура:
 *   name, stars, place[], address, price_from, booking_url,
 *   photos[], amenities[], facts[], rooms[], sections[], files[], map, back
 */

/**
 * Пустой каркас view-модели. Все шаблоны рассчитывают на эти ключи.
 */
function bsi_hotel_view_defaults(): array
{
  return [
    'source' => '',
    'name' => '',
    'stars' => 0,
    'place' => [],          // [['label' => '', 'url' => ''], ...]
    'flag' => '',           // флаг страны из ACF-поля `flag` у CPT country
    'address' => '',
    'excerpt' => '',
    'id' => 0,              // id отеля в хабе; 0 — отель из WordPress
    'price_from' => null,   // ['amount' => float, 'currency' => 'USD']
    'instant_price_from' => null, // самая дешёвая ночь с мгновенным подтверждением
    'building' => [],       // ['rooms_count' => ?int, 'floors_count' => ?int, ...]
    'booking_url' => '',
    'booking' => [],        // [['label' => '', 'url' => ''], ...] — кнопки брони
    'contacts' => [],       // ['phone' => '', 'address' => '', 'website' => '']
    'photos' => [],         // [['url' => '', 'caption' => ''], ...]
    'amenities' => [],      // теги шапки: [['name' => '', 'icon' => '', 'popular' => bool], ...]
    'amenity_groups' => [], // секция «Удобства»: [['name' => '', 'icon' => '', 'items' => ['Бассейн', ...]], ...]
    'facts' => [],          // [['label' => '', 'value' => ''], ...]
    'highlights' => [],     // [['icon' => '', 'value' => '', 'label' => ''], ...] — плитки в шапке
    'rooms' => [],          // см. bsi_hotel_view_room()
    'sections' => [],       // [['id' => '', 'title' => '', 'html' => ''], ...]
    'files' => [],          // [['title' => '', 'url' => '', 'meta' => ''], ...]
    'map' => null,          // ['lat' => float, 'lng' => float, 'zoom' => int]
    'location_note' => '',  // текст о расположении; выводится в секции с картой
    'policies' => [],       // [['icon' => '', 'title' => '', 'text' => '', 'allowed' => ?bool], ...]
    'pdf_modal' => '',      // id модалки печати, если она есть у источника
  ];
}

/**
 * View-модель по карточке отеля из хаба.
 *
 * @param array   $hotel   ответ /v1/hotels/{id}
 * @param WP_Post $country страна, в разделе которой открыта страница
 */
function bsi_hotel_view_from_api(array $hotel, WP_Post $country): array
{
  $view = bsi_hotel_view_defaults();
  $catalog_url = bsi_hotels_api_catalog_url($country);

  $view['source'] = 'api';
  $view['name'] = (string) ($hotel['name'] ?? '');
  $view['stars'] = (int) ($hotel['stars'] ?? 0);
  $view['address'] = (string) ($hotel['address'] ?? '');
  $view['id'] = (int) ($hotel['id'] ?? 0);
  $view['booking_url'] = bsi_hotel_view_booking_url($hotel['booking'] ?? null);

  if ($view['booking_url'] !== '') {
    $view['booking'][] = ['label' => 'Бронирование отеля', 'url' => $view['booking_url']];
  }

  $view['place'][] = [
    'label' => get_the_title($country),
    'url' => get_permalink($country),
  ];

  /* Флаг берём у страны в WordPress: хаб его не отдаёт, а в админке он уже есть. */
  if (function_exists('bsi_get_country_flag_url')) {
    $view['flag'] = bsi_get_country_flag_url((int) $country->ID);
  }

  $city = (string) ($hotel['city']['name'] ?? '');
  $city_slug = (string) ($hotel['city']['slug'] ?? '');
  if ($city !== '') {
    $view['place'][] = [
      'label' => $city,
      'url' => $city_slug !== '' ? bsi_hotels_api_resort_url($catalog_url, $city_slug) : '',
    ];
  }

  /* Район города («Аль-Барша» в Дубае) — своей страницы у него нет,
     поэтому только подпись в строке расположения. */
  $district = (string) ($hotel['district']['name'] ?? '');
  if ($district !== '') {
    $view['place'][] = ['label' => $district, 'url' => ''];
  }

  foreach ((array) ($hotel['photos'] ?? []) as $photo) {
    $url = (string) ($photo['url'] ?? '');
    if ($url === '') {
      continue;
    }
    $view['photos'][] = [
      'url' => $url,
      'caption' => (string) ($photo['caption'] ?? ''),
    ];
  }

  foreach ((array) ($hotel['amenities'] ?? []) as $amenity) {
    $name = (string) ($amenity['name'] ?? '');
    if ($name === '') {
      continue;
    }

    $view['amenities'][] = [
      'name' => $name,
      'icon' => bsi_hotels_api_amenity_icon($amenity),
      'popular' => !empty($amenity['is_popular']),
    ];
  }

  $view['amenity_groups'] = bsi_hotel_view_api_amenity_groups($hotel);

  $view['facts'] = bsi_hotel_view_api_facts($hotel);
  $view['highlights'] = bsi_hotel_view_api_highlights($hotel);
  $view['policies'] = bsi_hotel_view_api_policies($hotel);

  if (!empty($hotel['description'])) {
    $view['sections'][] = [
      'id' => 'hotel-about',
      'title' => 'Об отеле',
      'html' => wpautop(esc_html((string) $hotel['description'])),
    ];
  }

  if (!empty($hotel['transfer_note'])) {
    $view['sections'][] = [
      'id' => 'hotel-transfer',
      'title' => 'Трансфер',
      'html' => wpautop(esc_html((string) $hotel['transfer_note'])),
    ];
  }

  $view['location_note'] = (string) ($hotel['location_note'] ?? '');

  $lat = $hotel['lat'] ?? null;
  $lng = $hotel['lng'] ?? null;
  if ($lat !== null && $lng !== null && (float) $lat !== 0.0) {
    // 18 — вплотную к зданию отеля.
    $view['map'] = ['lat' => (float) $lat, 'lng' => (float) $lng, 'zoom' => 18];
    $view['map']['nearby'] = bsi_hotel_view_nearby_points((int) ($hotel['id'] ?? 0), $catalog_url);
  }

  $view['rooms'] = bsi_hotel_view_api_rooms($hotel);
  /* Продаётся ли отель с перелётом из Москвы: null — хаб ещё не проверял. */
  $view['no_flights'] = bsi_hotel_view_no_flights($hotel);
  $view['flight_towns'] = bsi_hotel_view_flight_towns($hotel);
  $view['flight_min_nights'] = (int) ($hotel['flight_min_nights'] ?? 0);
  /* Хаб считает минимум по всему отелю сам; свой расчёт по номерам остаётся
     запасным — у отелей без календаря поля нет. */
  $view['price_from'] = bsi_hotel_view_price_value($hotel['price_from'] ?? null)
    ?? bsi_hotel_view_price_from($view['rooms']);

  /* Цена ночей, которые оператор подтверждает сразу. Обычно выше `price_from`:
     дешёвое чаще идёт под запрос. null — гарантированных ночей нет. */
  $view['instant_price_from'] = bsi_hotel_view_price_value($hotel['instant_price_from'] ?? null);

  return $view;
}

/**
 * Города вылета для фильтра: только из ответа хаба, своего списка нет.
 *
 * @return array<string, string> slug => название
 */
function bsi_hotel_view_flight_towns(array $hotel): array
{
  $towns = [];
  foreach ((array) ($hotel['flight_towns'] ?? []) as $town) {
    $slug = (string) ($town['slug'] ?? '');
    $name = (string) ($town['name'] ?? '');
    if ($slug !== '' && $name !== '') {
      $towns[$slug] = $name;
    }
  }

  return $towns;
}

/**
 * Перелёт из Москвы в этот отель точно не продаётся.
 *
 * `flight_towns` — города, откуда есть туры в страну отеля. null в любом из
 * полей значит «ещё не выяснено»: перелёт не гасим, ответит поиск.
 */
function bsi_hotel_view_no_flights(array $hotel): bool
{
  if (($hotel['flights_available'] ?? null) === false) {
    return true;
  }

  $towns = $hotel['flight_towns'] ?? null;

  return is_array($towns) && !in_array('moscow', array_column($towns, 'slug'), true);
}

/**
 * Ссылка на бронирование из хаба.
 *
 * Хаб отдаёт её объектом `{provider, url}` — у карточки отеля (без дат) и у номера.
 * Строку тоже принимаем: так поле выглядело в ранних ответах.
 */
function bsi_hotel_view_booking_url($booking): string
{
  if (is_string($booking)) {
    return trim($booking);
  }

  if (is_array($booking)) {
    return trim((string) ($booking['url'] ?? ''));
  }

  return '';
}

/**
 * Соседние отели для карты страницы отеля — в формате меток каталога
 * (js/modules/hotels-map.js). Хаб молчит — карта остаётся с одним отелем.
 */
function bsi_hotel_view_nearby_points(int $hotel_id, string $catalog_url): array
{
  $client = $hotel_id > 0 ? bsi_hotels_api() : null;
  if (!$client) {
    return [];
  }

  try {
    $items = $client->nearby($hotel_id);
  } catch (HotelsApiException $e) {
    return [];
  }

  $points = [];
  foreach ($items as $item) {
    $lat = (float) ($item['lat'] ?? 0);
    $lng = (float) ($item['lng'] ?? 0);

    if ($lat === 0.0 || $lng === 0.0 || (int) ($item['id'] ?? 0) === $hotel_id) {
      continue;
    }

    $price = bsi_hotels_api_format_price($item['price_from'] ?? null);

    $points[] = [
      'lat' => $lat,
      'lng' => $lng,
      'name' => (string) ($item['name'] ?? ''),
      'stars' => (int) ($item['stars'] ?? 0),
      'city' => (string) ($item['city']['name'] ?? ''),
      'price' => $price !== '' ? 'от ' . $price . ' за ночь' : '',
      'photo' => (string) ($item['photo'] ?? ''),
      'url' => bsi_hotels_api_hotel_url($catalog_url, $item),
    ];
  }

  return $points;
}

/**
 * Факты отеля из хаба: расстояния, время заезда. Линия пляжа — только в шапке
 * (bsi_hotel_view_api_highlights).
 */
function bsi_hotel_view_api_facts(array $hotel): array
{
  $facts = [];

  $labels = [
    'beach_m' => 'До пляжа',
    'center_m' => 'До центра',
    'airport_m' => 'До аэропорта',
  ];

  foreach ((array) ($hotel['nearby'] ?? []) as $point) {
    $meters = (int) ($point['distance_m'] ?? 0);
    $type = is_array($point['type'] ?? null) ? $point['type'] : [];
    $label = trim((string) ($type['name'] ?? ''));

    if ($label === '') {
      continue;
    }

    // Уточнение места («Пляж Кута») дополняет тип объекта.
    $name = trim((string) ($point['name'] ?? ''));
    if ($name !== '') {
      $label .= ', ' . $name;
    }

    $facts[] = [
      'kind' => 'distance',
      'icon' => (string) ($type['icon'] ?? ''),
      'label' => $label,
      'value' => $meters > 0 ? bsi_hotel_view_distance($meters) : 'рядом',
      // Для секции «Расстояния»: тип — заголовок группы, место — строка в ней.
      'group' => trim((string) $type['name']),
      'name' => $name !== '' ? $name : $label,
      'meters' => $meters,
    ];
  }

  // Прежние три расстояния — запасной вариант, пока отель не заполнен через nearby.
  if (!$facts) {
    foreach ((array) ($hotel['distances'] ?? []) as $key => $distance) {
      $meters = is_array($distance)
        ? (int) ($distance['value'] ?? $distance['meters'] ?? 0)
        : (int) $distance;

      if ($meters <= 0) {
        continue;
      }

      $facts[] = [
        'kind' => 'distance',
        'icon' => is_array($distance) ? (string) ($distance['icon'] ?? '') : '',
        'label' => is_array($distance) && !empty($distance['label'])
          ? (string) $distance['label']
          : ($labels[$key] ?? $key),
        'value' => bsi_hotel_view_distance($meters),
      ];
    }
  }

  /* Хаб отдаёт время с секундами («15:00:00»), гостю нужны часы и минуты.
     Времени нет или стоит полночь (не заполнено) — строку не показываем. */
  foreach (['check_in_time' => 'Заезд', 'check_out_time' => 'Выезд'] as $key => $label) {
    $time = substr(trim((string) ($hotel[$key] ?? '')), 0, 5);
    if ($time !== '' && $time !== '00:00') {
      $facts[] = ['kind' => 'note', 'icon' => '', 'label' => $label, 'value' => $time];
    }
  }

  if (!empty($hotel['adults_only'])) {
    $facts[] = ['kind' => 'note', 'icon' => '', 'label' => 'Только для взрослых', 'value' => 'да'];
  }

  /* Факты о здании: хаб отдаёт объект, где каждое поле может быть null. */
  $building_labels = [
    'rooms_count' => 'Номеров в отеле',
    'floors_count' => 'Этажей',
    'built_year' => 'Год постройки',
    'renovated_year' => 'Год реновации',
  ];

  foreach ($building_labels as $key => $label) {
    $value = (int) (($hotel['building'][$key] ?? 0));
    if ($value > 0) {
      $facts[] = ['kind' => 'note', 'icon' => '', 'label' => $label, 'value' => (string) $value];
    }
  }

  return $facts;
}

/**
 * Правила отеля из хаба: заселение с животными, курение, документы.
 * `allowed` отдельно от текста — по нему рисуется отметка «можно / нельзя».
 */
function bsi_hotel_view_api_policies(array $hotel): array
{
  $policies = [];

  foreach ((array) ($hotel['policies'] ?? []) as $policy) {
    $type = is_array($policy['type'] ?? null) ? $policy['type'] : [];
    $title = trim((string) ($policy['title'] ?? '')) ?: trim((string) ($type['name'] ?? ''));
    $text = trim((string) ($policy['text'] ?? ''));

    if ($title === '' && $text === '') {
      continue;
    }

    // С детьми можно почти везде — пишем, только когда нельзя.
    if (($type['slug'] ?? '') === 'children' && ($policy['allowed'] ?? null) !== false) {
      continue;
    }

    $policies[] = [
      'icon' => (string) ($type['icon'] ?? ''),
      'title' => $title,
      'text' => $text,
      'allowed' => array_key_exists('allowed', $policy) && $policy['allowed'] !== null
        ? (bool) $policy['allowed']
        : null,
    ];
  }

  return $policies;
}

/**
 * Расстояние человеческим языком: до километра — метры, дальше километры.
 */
function bsi_hotel_view_distance(int $meters): string
{
  if ($meters < 1000) {
    return number_format($meters, 0, ',', ' ') . ' м';
  }

  $km = $meters / 1000;

  return rtrim(rtrim(number_format($km, 1, ',', ' '), '0'), ',') . ' км';
}

/**
 * Ключевые факты отеля плитками в шапке: пляж, аэропорт, центр, ремонт.
 *
 * Только числа, которые решают выбор, и не больше пяти: первой плиткой
 * в шапке встаёт ещё оценка Tripadvisor (догружается JS).
 */
function bsi_hotel_view_api_highlights(array $hotel): array
{
  $icon = static fn(string $name): string => get_template_directory_uri() . '/img/icons/lucide/' . $name . '.svg';
  $items = [];

  $line = (int) ($hotel['beach_line'] ?? 0);
  if ($line > 0) {
    $items[] = ['icon' => $icon('umbrella'), 'value' => $line . '-я линия', 'label' => 'пляжа'];
  }

  $distances = (array) ($hotel['distances'] ?? []);
  $meters = static function ($distance): int {
    return is_array($distance)
      ? (int) ($distance['value'] ?? $distance['meters'] ?? 0)
      : (int) $distance;
  };

  $rows = [
    'beach_m' => ['waves', 'до пляжа'],
    'airport_m' => ['plane', 'до аэропорта'],
    'center_m' => ['map-pin', 'до центра'],
  ];

  foreach ($rows as $key => [$name, $label]) {
    $value = $meters($distances[$key] ?? 0);
    // Линия пляжа уже сказала больше, чем метры до него.
    if ($value <= 0 || ($key === 'beach_m' && $line > 0)) {
      continue;
    }
    $items[] = ['icon' => $icon($name), 'value' => bsi_hotel_view_distance($value), 'label' => $label];
  }

  $building = (array) ($hotel['building'] ?? []);
  $renovated = (int) ($building['renovated_year'] ?? 0);
  $built = (int) ($building['built_year'] ?? 0);
  if ($renovated > 0) {
    $items[] = ['icon' => $icon('badge-check'), 'value' => $renovated . ' г.', 'label' => 'последний ремонт'];
  } elseif ($built > 0) {
    $items[] = ['icon' => $icon('badge-check'), 'value' => $built . ' г.', 'label' => 'построен'];
  }

  if (!empty($hotel['adults_only'])) {
    $items[] = ['icon' => $icon('users'), 'value' => '18+', 'label' => 'только для взрослых'];
  }

  return array_slice($items, 0, 4);
}

/**
 * Расстояния по группам для секции «Расположение»: тип объекта хаба
 * («Достопримечательность», «Пляж») — заголовок, места — от ближнего к дальнему.
 * Порядок групп — как пришёл. Факт без группы («До пляжа», «До центра») —
 * отдельная группа из одного места.
 *
 * @return array<int, array{title: string, icon: string, items: array}>
 */
function bsi_hotel_view_distance_groups(array $facts): array
{
  $groups = [];

  foreach ($facts as $fact) {
    $title = (string) (($fact['group'] ?? '') ?: $fact['label']);

    $groups[$title] ??= ['title' => $title, 'icon' => '', 'items' => []];
    $groups[$title]['icon'] = $groups[$title]['icon'] ?: (string) ($fact['icon'] ?? '');
    $groups[$title]['items'][] = [
      'name' => (string) ($fact['name'] ?? $fact['label']),
      'value' => (string) $fact['value'],
      'meters' => (int) ($fact['meters'] ?? 0),
    ];
  }

  foreach ($groups as &$group) {
    usort($group['items'], static fn(array $a, array $b) => $a['meters'] <=> $b['meters']);
  }
  unset($group);

  return array_values($groups);
}

/**
 * Группы расстояний для кнопок над картой. Если в каждой группе одно место,
 * кнопки не нужны: все места идут одним списком в порядке хаба.
 *
 * @return array<int, array{title: string, icon: string, items: array}>
 */
function bsi_hotel_view_distance_tabs(array $facts): array
{
  $groups = bsi_hotel_view_distance_groups($facts);

  if (!$groups || max(array_map(static fn(array $group): int => count($group['items']), $groups)) > 1) {
    return $groups;
  }

  return [['title' => '', 'icon' => '', 'items' => array_merge(...array_column($groups, 'items'))]];
}

/**
 * Факты одного вида: 'distance' — расстояния, 'note' — правила заселения.
 */
function bsi_hotel_view_facts_of(array $facts, string $kind): array
{
  return array_values(array_filter(
    $facts,
    static fn(array $fact) => ($fact['kind'] ?? 'note') === $kind
  ));
}

/**
 * Номера отеля из хаба вместе с тарифами.
 */
function bsi_hotel_view_api_rooms(array $hotel): array
{
  $rooms = [];

  foreach ((array) ($hotel['room_types'] ?? []) as $room) {
    $photos = [];
    foreach ((array) ($room['photos'] ?? []) as $photo) {
      $url = (string) ($photo['url'] ?? '');
      if ($url !== '') {
        $photos[] = ['url' => $url, 'caption' => (string) ($photo['caption'] ?? '')];
      }
    }

    $rooms[] = [
      'id' => (string) ($room['id'] ?? ''),
      'name' => (string) ($room['name'] ?? ''),
      'description' => (string) ($room['description'] ?? ''),
      'description_html' => wpautop(esc_html((string) ($room['description'] ?? ''))),
      'area' => ((float) ($room['area_m2'] ?? 0)) > 0 ? $room['area_m2'] : bsi_hotel_view_area_from_text((string) ($room['description'] ?? '')),
      'max_adults' => (int) ($room['max_adults'] ?? 0),
      'max_children' => (int) ($room['max_children'] ?? 0),
      'max_total' => (int) ($room['max_total'] ?? 0),
      /* Раньше вид из окна приходил строкой, теперь объектом {name, slug, icon} —
         как у групп удобств. */
      'view' => is_array($room['view'] ?? null)
        ? (string) ($room['view']['name'] ?? '')
        : (string) ($room['view'] ?? ''),
      'photos' => $photos,
      'amenity_groups' => bsi_hotel_view_api_amenity_groups($room),
      'meals' => bsi_hotel_view_api_room_meals($room),
      'availability' => bsi_hotel_view_api_availability($room),
      'price_from' => bsi_hotel_view_price_value($room['price_from'] ?? null),
      'instant_price_from' => bsi_hotel_view_price_value($room['instant_price_from'] ?? null),
      'booking_url' => bsi_hotel_view_booking_url($room['booking'] ?? null),
    ];
  }

  return $rooms;
}

/**
 * Удобства отеля или номера по категориям хаба (`amenity_groups`). Состав,
 * названия и порядок задают в админке хаба — берём как пришло. Иконка стоит
 * у категории, у самих удобств её чаще нет.
 *
 * @return array<int, array{name: string, icon: string, items: string[]}>
 */
function bsi_hotel_view_api_amenity_groups(array $source): array
{
  $groups = [];

  foreach ((array) ($source['amenity_groups'] ?? []) as $group) {
    $names = array_map(static fn($item): string => trim((string) ($item['name'] ?? '')), (array) ($group['items'] ?? []));
    $names = array_values(array_filter($names, static fn(string $name): bool => $name !== ''));

    if ($names) {
      $groups[] = [
        'name' => trim((string) ($group['name'] ?? '')),
        'icon' => (string) ($group['icon'] ?? ''),
        'items' => $names,
      ];
    }
  }

  return $groups;
}

/**
 * Календарь номера: цена дня и варианты питания на него.
 *
 * Хаб отдаёт по каждой дате `options` — цену за ночь по паре «питание +
 * размещение». Ключ именно пара: у одного BB бывают разные цены для 2ADL и DBL.
 *
 * @return array{days: array, from: string, to: string, min: ?array}
 */
function bsi_hotel_view_api_availability(array $room): array
{
  $days = [];
  $min = null;

  foreach ((array) ($room['availability'] ?? []) as $entry) {
    $date = (string) ($entry['date'] ?? '');
    $stamp = $date !== '' ? strtotime($date) : false;

    if ($stamp === false) {
      continue;
    }

    $options = [];
    foreach ((array) ($entry['options'] ?? []) as $option) {
      $price = (float) ($option['price'] ?? 0);
      if ($price <= 0 || empty($option['available'])) {
        continue;
      }

      $meal = (string) ($option['meal'] ?? '');
      $placement = (string) ($option['placement'] ?? '');

      $options[] = [
        'meal' => $meal,
        'meal_label' => bsi_hotel_view_meal_label($meal),
        'placement' => $placement,
        'placement_label' => bsi_hotel_view_placement_label($placement),
        'price' => $price,
        'currency' => (string) ($entry['currency'] ?? ''),
        /* `instant` — оператор подтверждает бронь сразу, `request` — сначала
           спрашивает отель, и тот может отказать. Большинство ночей — второе. */
        'confirmation' => (string) ($option['confirmation'] ?? ''),
        'early_booking' => !empty($option['early_booking']),
        'offer_until' => (string) ($option['offer_until'] ?? ''),
      ];
    }

    $price = (float) ($entry['price'] ?? 0);
    if ($price <= 0 && !$options) {
      continue;
    }

    $money = [
      'amount' => $price ?: $options[0]['price'],
      'amount_rub' => $price > 0 ? (float) ($entry['price_rub'] ?? 0) : 0.0,
      'currency' => (string) ($entry['currency'] ?? ''),
    ];

    $instant_amount = (float) ($entry['instant_price'] ?? 0);

    $days[] = [
      'date' => $date,
      'label' => bsi_hotel_view_date_label($date),
      'day' => mb_strtolower(rtrim(wp_date('j M', $stamp), '.')),
      'rooms' => (int) ($entry['rooms'] ?? 0),
      'price' => $money,
      /* Цена этой даты с мгновенным подтверждением и сколько номеров её дают.
         Пусто — на дату всё продаётся под запрос. */
      'instant_price' => $instant_amount > 0
        ? [
          'amount' => $instant_amount,
          'amount_rub' => (float) ($entry['instant_price_rub'] ?? 0),
          'currency' => (string) ($entry['currency'] ?? ''),
        ]
        : null,
      'instant_rooms' => (int) ($entry['instant_rooms'] ?? 0),
      'options' => $options,
    ];

    if ($min === null || $money['amount'] < $min['amount']) {
      $min = $money;
    }
  }

  usort($days, static fn(array $a, array $b) => $a['date'] <=> $b['date']);

  return [
    'days' => $days,
    'from' => $days ? $days[0]['date'] : '',
    'to' => $days ? end($days)['date'] : '',
    'min' => $min,
  ];
}

/**
 * Варианты питания номера: готовый переключатель от хаба.
 *
 * `nights` — на скольких датах вариант жив: их меньше, чем дат в календаре,
 * если часть дней по этому питанию закрыта.
 */
function bsi_hotel_view_api_room_meals(array $room): array
{
  $meals = [];

  foreach ((array) ($room['meals'] ?? []) as $meal) {
    $code = (string) ($meal['code'] ?? '');
    if ($code === '') {
      continue;
    }

    $placement = (string) ($meal['placement'] ?? '');

    $meals[] = [
      'code' => $code,
      'label' => bsi_hotel_view_meal_label($code),
      'icon' => (string) ($meal['icon'] ?? ''),
      'placement' => $placement,
      'placement_label' => bsi_hotel_view_placement_label($placement),
      'price_from' => bsi_hotel_view_price_value($meal['price_from'] ?? null),
      'nights' => (int) ($meal['nights'] ?? 0),
      /* Из скольких дат этого питания бронь подтверждается сразу. */
      'instant_nights' => (int) ($meal['instant_nights'] ?? 0),
      /* Расшифровка кода от поставщика: «BB - завтраки». */
      'description' => (string) ($meal['description'] ?? ''),
    ];
  }

  return $meals;
}

/**
 * Денежное поле хаба («{amount, currency}») в форму, понятную шаблонам.
 *
 * @return array{amount: float, currency: string}|null
 */
function bsi_hotel_view_price_value($price): ?array
{
  if (!is_array($price)) {
    return null;
  }

  $amount = (float) ($price['amount'] ?? 0);
  if ($amount <= 0) {
    return null;
  }

  return [
    'amount' => $amount,
    'amount_rub' => (float) ($price['amount_rub'] ?? 0),
    'currency' => (string) ($price['currency'] ?? ''),
  ];
}






/**
 * @return array{amount: float, currency: string}|null
 */
function bsi_hotel_view_price_from(array $rooms): ?array
{
  $min = null;

  foreach ($rooms as $room) {
    $price = $room['price_from'] ?? null;
    if ($price && ($min === null || $price['amount'] < $min['amount'])) {
      $min = $price;
    }
  }

  return $min;
}

function bsi_hotel_view_meal_label(string $code): string
{
  $labels = [
    'RO' => 'Без питания',
    'OB' => 'Без питания',
    'AO' => 'Без питания',
    'BB' => 'Завтраки',
    'HB' => 'Завтрак и ужин',
    'HB+' => 'Завтрак и ужин +',
    'FB' => 'Полный пансион',
    'FB+' => 'Полный пансион +',
    'AI' => 'Всё включено',
    'UAI' => 'Ультра всё включено',
    'AI+' => 'Всё включено +',
  ];

  $original = trim($code);
  if ($original === '') {
    return 'Питание уточняется';
  }

  // Хаб отдаёт коды по-разному: «HB Plus», «hb+», «HB PLUS» — сводим к одному виду.
  $normalized = str_replace([' PLUS', 'PLUS', ' '], ['+', '+', ''], strtoupper($original));

  // Незнакомый код («AI Dine Around») показываем как есть — он читаемее склейки.
  return $labels[$normalized] ?? $original;
}

function bsi_hotel_view_placement_label(string $code): string
{
  $code = strtoupper(trim($code));

  if ($code === '') {
    return '';
  }

  $labels = [
    'SGL' => 'Одноместное',
    'DBL' => 'Двухместное',
    'TWIN' => 'Два раздельных места',
    'TRPL' => 'Трёхместное',
    'QDPL' => 'Четырёхместное',
    'EXB' => 'Дополнительное место',
    'CHD' => 'Место ребёнка',
    'ADL' => 'Место взрослого',
  ];

  if (isset($labels[$code])) {
    return $labels[$code];
  }

  // Поставщики пишут «двое взрослых» и словом: «DOUBLE+CHD(7-13,99)ABF».
  $code = (string) preg_replace('/^(?:DOUBLE|DBL)\+(?=\d*CHD)/', '2ADL+', $code);
  $code = (string) preg_replace('/\+CHD/', '+1CHD', $code);

  // «3 PAX» и составы с возрастом ребёнка: «2+1(6-11.99) NO EX.BED».
  if (preg_match('/^(\d+)\s*PAX$/', $code, $m)) {
    return $m[1] . ' ' . bsi_plural_ru((int) $m[1], 'гость', 'гостя', 'гостей');
  }
  if (preg_match('/^(\d+)(?:ADL)?\+(\d+)(?:CHD)?\s*\(\s*(\d+)(?:[.,]\d+)?\s*-\s*(\d+)(?:[.,]\d+)?\s*\)\s*(NO EX\.?\s*BED|EX\.?\s*BED|ABF)?$/', $code, $m)) {
    $bed = $m[5] ?? '';

    return $m[1] . ' ' . bsi_hotel_view_guest_word((int) $m[1], 'ADL')
      . ' + ' . $m[2] . ' ' . bsi_hotel_view_guest_word((int) $m[2], 'CHD')
      . ' ' . $m[3] . '–' . $m[4] . ' лет'
      . (in_array($bed, ['', 'ABF'], true) ? '' : (str_starts_with($bed, 'NO') ? ', без доп. кровати' : ', с доп. кроватью'));
  }
  if ($code === 'DBL+EXB') {
    return 'Двухместное + доп. место';
  }

  // Коды состава вида 2ADL, 1ADL+1CHD, 3ADL+2CHD.
  $parts = [];
  foreach (explode('+', $code) as $chunk) {
    if (!preg_match('/^(\d+)(ADL|CHD|INF)$/', trim($chunk), $m)) {
      return $code;
    }

    $count = (int) $m[1];
    $parts[] = $count . ' ' . bsi_hotel_view_guest_word($count, $m[2]);
  }

  return implode(' + ', $parts);
}

/**
 * Склонение состава гостей: взрослый / ребёнок / младенец.
 */
function bsi_hotel_view_guest_word(int $count, string $type): string
{
  $forms = [
    'ADL' => ['взрослый', 'взрослых', 'взрослых'],
    'CHD' => ['ребёнок', 'ребёнка', 'детей'],
    'INF' => ['младенец', 'младенца', 'младенцев'],
  ][$type] ?? ['гость', 'гостя', 'гостей'];

  $n = abs($count) % 100;
  $n1 = $n % 10;

  if ($n > 10 && $n < 20) {
    return $forms[2];
  }
  if ($n1 > 1 && $n1 < 5) {
    return $forms[1];
  }
  if ($n1 === 1) {
    return $forms[0];
  }

  return $forms[2];
}

/**
 * Цена для вывода: рубли, если хаб их прислал, иначе валюта контракта.
 */
function bsi_hotel_view_price(array $price): string
{
  return bsi_hotels_api_format_price([
    'amount' => $price['amount'],
    'amount_rub' => $price['amount_rub'] ?? 0,
    'currency' => $price['currency'],
  ]);
}

/**
 * Подпись подтверждения брони.
 *
 * Отмечаем только `instant` — когда оператор подтверждает бронь сразу. `request`
 * (оператор сначала спрашивает отель) не подписываем: так продаётся большинство
 * ночей, и метка на каждом втором номере ничего не различает, а гостя пугает.
 */
function bsi_hotel_view_confirmation_label(string $code): string
{
  return $code === 'instant' ? 'Мгновенное подтверждение' : '';
}

/**
 * Подтверждение уровня номера: сразу, если хоть одна ночь подтверждается сразу.
 *
 * Календарь номера содержит варианты по каждой дате, и внутри одной даты
 * подтверждение у разных питаний разное — гостю важно, есть ли вообще
 * гарантированный вариант.
 */
function bsi_hotel_view_room_confirmation(array $room): string
{
  if (!empty($room['instant_price_from'])) {
    return 'instant';
  }

  $has_request = false;

  foreach ($room['availability']['days'] ?? [] as $day) {
    if (!empty($day['instant_price']) || (int) ($day['instant_rooms'] ?? 0) > 0) {
      return 'instant';
    }

    foreach ($day['options'] ?? [] as $option) {
      if (($option['confirmation'] ?? '') === 'instant') {
        return 'instant';
      }
      if (($option['confirmation'] ?? '') === 'request') {
        $has_request = true;
      }
    }
  }

  return $has_request ? 'request' : '';
}

/**
 * Спецпредложения номера, собранные по всем вариантам его календаря:
 * есть ли цена раннего бронирования и до какой даты она держится.
 *
 * @return array{early_booking: bool, offer_until: string}
 */
function bsi_hotel_view_room_deals(array $room): array
{
  $early = false;
  $until = '';

  foreach ($room['availability']['days'] ?? [] as $day) {
    foreach ($day['options'] ?? [] as $option) {
      if (!empty($option['early_booking'])) {
        $early = true;
      }

      $option_until = (string) ($option['offer_until'] ?? '');
      /* Ближайший срок: предложение заканчивается по самой ранней дате. */
      if ($option_until !== '' && ($until === '' || $option_until < $until)) {
        $until = $option_until;
      }
    }
  }

  return ['early_booking' => $early, 'offer_until' => $until];
}

/**
 * Готовая плашка отеля: иконка Lucide плюс подпись.
 *
 * Вызывается из шапки, карточки номера и карточки каталога — разметка одна,
 * чтобы значок не разъезжался между страницами.
 */
function bsi_hotel_view_badge(string $modifier, string $label, string $icon = '', string $title = ''): string
{
  $svg = $icon !== '' && function_exists('bsi_lucide_icon') ? bsi_lucide_icon($icon) : '';

  return sprintf(
    '<span class="hp-badge hp-badge--%s"%s>%s%s</span>',
    esc_attr($modifier),
    $title !== '' ? ' title="' . esc_attr($title) . '"' : '',
    $svg,
    esc_html($label)
  );
}

/**
 * Что у всех номеров одинаково: подтверждение и срок спецпредложения.
 *
 * Когда отель продаётся целиком под запрос и по одному сроку — а так чаще
 * всего и бывает, — повторять это у каждого из дюжины номеров бессмысленно.
 * Общее выносится в шапку блока, на карточках остаётся только то, чем номер
 * отличается от соседей.
 *
 * @return array{confirmation: string, offer_until: string, early_booking: bool}
 */
function bsi_hotel_view_rooms_common(array $rooms): array
{
  $confirmations = [];
  $untils = [];
  $early = [];

  foreach ($rooms as $room) {
    $confirmations[] = bsi_hotel_view_room_confirmation($room);

    $deals = bsi_hotel_view_room_deals($room);
    $untils[] = $deals['offer_until'];
    $early[] = $deals['early_booking'];
  }

  $same = static fn(array $values) => count(array_unique($values, SORT_REGULAR)) === 1;

  return [
    'confirmation' => ($confirmations && $same($confirmations)) ? $confirmations[0] : '',
    'offer_until' => ($untils && $same($untils)) ? $untils[0] : '',
    'early_booking' => ($early && $same($early)) ? (bool) $early[0] : false,
  ];
}

/**
 * Дата заезда по-русски: «12 сентября, сб».
 */
function bsi_hotel_view_date_label(string $date): string
{
  $ts = strtotime($date);
  if (!$ts) {
    return $date;
  }

  return wp_date('j F, D', $ts);
}

/**
 * Склонение «ночь / ночи / ночей».
 */
function bsi_hotel_view_nights_label(int $nights): string
{
  $forms = ['ночь', 'ночи', 'ночей'];
  $n = abs($nights) % 100;
  $n1 = $n % 10;

  if ($n > 10 && $n < 20) {
    $form = $forms[2];
  } elseif ($n1 > 1 && $n1 < 5) {
    $form = $forms[1];
  } elseif ($n1 === 1) {
    $form = $forms[0];
  } else {
    $form = $forms[2];
  }

  return $nights . ' ' . $form;
}

/**
 * Начало описания для шапки: тот же текст, что в «Об отеле», абзацы — с новой
 * строки. До трёх строк обрезает CSS. Описания нет — краткое из админки.
 *
 * @return array{text: string, more: bool} more — в секции есть что дочитать
 */
function bsi_hotel_view_teaser(array $view): array
{
  $about = array_column($view['sections'] ?? [], 'html', 'id')['hotel-about'] ?? '';
  $text = (string) preg_replace('~<br\s*/?>|</(?:p|h[1-6]|li|div)>~i', "\n", (string) $about);
  $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $text = trim((string) preg_replace('~\s*\n\s*~u', "\n", $text));

  if ($text === '') {
    return ['text' => trim(wp_strip_all_tags((string) ($view['excerpt'] ?? ''))), 'more' => false];
  }

  return [
    'text' => mb_strlen($text) > 500 ? rtrim(mb_substr($text, 0, 500)) . '…' : $text,
    'more' => mb_strlen($text) > 200 || substr_count($text, "\n") > 2,
  ];
}

/**
 * Сведения для секции «Об отеле»: заезд, выезд, здание и правила заселения.
 *
 * @return array<int, array{label: string, value: string, long: bool}>
 */
function bsi_hotel_view_about_facts(array $view): array
{
  $rows = [];

  foreach (bsi_hotel_view_facts_of($view['facts'] ?? [], 'note') as $fact) {
    $rows[] = ['label' => (string) $fact['label'], 'value' => (string) $fact['value'], 'long' => false];
  }

  foreach ($view['policies'] ?? [] as $policy) {
    $allowed = $policy['allowed'] === null ? '' : ($policy['allowed'] ? 'Можно' : 'Нельзя');
    $rows[] = [
      'label' => (string) $policy['title'],
      'value' => implode('. ', array_filter([$allowed, (string) $policy['text']], static fn(string $part): bool => $part !== '')),
      'long' => $policy['text'] !== '',
    ];
  }

  return $rows;
}

/**
 * Текстовые секции страницы. Описания нет, а сведения есть — «Об отеле»
 * всё равно выводим первой, иначе заезд и правила негде показать.
 */
function bsi_hotel_view_sections(array $view): array
{
  $sections = $view['sections'] ?? [];

  if (!in_array('hotel-about', array_column($sections, 'id'), true) && bsi_hotel_view_about_facts($view)) {
    array_unshift($sections, ['id' => 'hotel-about', 'title' => 'Об отеле', 'html' => '']);
  }

  return $sections;
}

/**
 * Секции для тап-навигации: только те, у которых есть содержимое.
 */
function bsi_hotel_view_nav(array $view): array
{
  $nav = [];

  if ($view['rooms']) {
    $nav[] = ['id' => 'hotel-rooms', 'label' => 'Номера и цены'];
  }

  foreach (bsi_hotel_view_sections($view) as $section) {
    $nav[] = ['id' => $section['id'], 'label' => $section['title']];
  }

  if ($view['files']) {
    $nav[] = ['id' => 'hotel-files', 'label' => 'Материалы'];
  }

  if ($view['amenity_groups']) {
    $nav[] = ['id' => 'hotel-amenities', 'label' => 'Удобства'];
  }

  if ($view['map'] || trim((string) $view['location_note']) !== '' || bsi_hotel_view_facts_of($view['facts'], 'distance')) {
    $nav[] = ['id' => 'hotel-location', 'label' => 'Расположение'];
  }

  $nav[] = ['id' => 'hotel-request', 'label' => 'Заявка'];

  return $nav;
}

/**
 * Данные панели подбора: даты из календарей номеров.
 *
 * Даты — это дни, на которые хаб уже знает цену. Остальные дни витрина тоже
 * даёт выбрать: там цену считает `/quote`, поэтому «нет в списке» не значит
 * «занято».
 */
function bsi_hotel_view_offer_filters(array $rooms): array
{
  $dates = [];

  foreach ($rooms as $room) {
    foreach ($room['availability']['days'] as $day) {
      $dates[$day['date']] = true;
    }
  }

  $dates = array_keys($dates);
  sort($dates);

  /* Длительности, на которые хаб точно посчитает цену сам: от трёх ночей он
     складывает свои ставки, короче — спрашивает поставщика и может ответить
     отказом. Полный список всё равно предлагаем: отказ виден сразу. */
  return ['dates' => $dates, 'nights' => [1, 2, 3, 4, 5, 7, 10, 14]];
}

/**
 * View-модель по посту WordPress типа hotel.
 *
 * Поля ACF раскладываются в ту же структуру, что и карточка хаба: текстовые
 * блоки становятся секциями, репитер hotel_rooms — номерами, таксономия
 * amenity — удобствами.
 */
function bsi_hotel_view_from_post(int $post_id): array
{
  $view = bsi_hotel_view_defaults();
  $has_acf = function_exists('get_field');

  $view['source'] = 'wp';
  $view['name'] = get_the_title($post_id);
  $view['stars'] = (int) ($has_acf ? get_field('rating', $post_id) : 0);
  $view['address'] = trim((string) ($has_acf ? get_field('address', $post_id) : ''));
  $view['excerpt'] = get_the_excerpt($post_id);
  $view['pdf_modal'] = 'modal-hotel-pdf';

  $view['place'] = bsi_hotel_view_unique_place(bsi_hotel_view_post_place($post_id));
  $view['photos'] = bsi_hotel_view_post_photos($post_id);
  $view['amenities'] = bsi_hotel_view_post_amenities($post_id);
  if ($view['amenities']) {
    $view['amenity_groups'] = [['name' => '', 'icon' => '', 'items' => array_column($view['amenities'], 'name')]];
  }
  $view['facts'] = bsi_hotel_view_post_facts($post_id);
  $view['sections'] = bsi_hotel_view_post_sections($post_id);
  $view['files'] = bsi_hotel_view_post_files($post_id);
  $view['rooms'] = bsi_hotel_view_post_rooms($post_id);

  $min = $has_acf && function_exists('bsi_hotel_min_room_price')
    ? bsi_hotel_min_room_price($post_id)
    : [];

  if ($min) {
    $view['price_from'] = ['amount' => (float) $min['rub'], 'currency' => 'RUB'];
  } elseif ($has_acf && trim((string) get_field('price', $post_id)) !== '') {
    $view['price_from'] = [
      'amount' => (float) preg_replace('/[^\d.]/', '', (string) get_field('price', $post_id)),
      'currency' => 'RUB',
    ];
  }

  $view['booking'] = [];
  foreach ([
    'booking_url' => 'Тур с перелётом',
    'booking_url_hotel_only' => 'Отель без перелёта',
  ] as $field => $label) {
    $url = $has_acf ? trim((string) get_field($field, $post_id)) : '';
    // Менеджеры иногда вставляют одну ссылку в оба поля — вторая кнопка не нужна
    if ($url !== '' && !in_array($url, array_column($view['booking'], 'url'), true)) {
      $view['booking'][] = ['label' => $label, 'url' => $url];
    }
  }

  $view['booking_url'] = $view['booking'][0]['url'] ?? '';

  $view['contacts'] = array_filter([
    'phone' => $has_acf ? trim((string) get_field('phone', $post_id)) : '',
    'address' => $view['address'],
    'website' => $has_acf ? trim((string) get_field('website', $post_id)) : '',
  ]);

  $view['map'] = bsi_hotel_view_post_map($post_id);

  return $view;
}

/**
 * Убирает повторы в цепочке места: «Мальдивы, Мальдивы, Южный Ари атолл»
 * превращается в «Мальдивы, Южный Ари атолл».
 */
function bsi_hotel_view_unique_place(array $place): array
{
  $seen = [];
  $result = [];

  foreach ($place as $item) {
    $key = mb_strtolower(trim($item['label']));
    if ($key === '' || isset($seen[$key])) {
      continue;
    }

    $seen[$key] = true;
    $result[] = $item;
  }

  return $result;
}

/**
 * Цепочка «страна — регион — курорт — город» со ссылками, где они есть.
 */
function bsi_hotel_view_post_place(int $post_id): array
{
  $place = [];

  $country_id = function_exists('get_field') ? get_field('hotel_country', $post_id) : 0;
  $country_id = is_array($country_id) ? (int) reset($country_id) : (int) $country_id;

  if ($country_id) {
    $place[] = ['label' => get_the_title($country_id), 'url' => get_permalink($country_id)];
  }

  foreach (['region', 'resort'] as $taxonomy) {
    $terms = get_the_terms($post_id, $taxonomy);
    if (empty($terms) || is_wp_error($terms)) {
      continue;
    }

    $link = get_term_link($terms[0]);
    $place[] = [
      'label' => $terms[0]->name,
      'url' => is_wp_error($link) ? '' : $link,
    ];
  }

  $city = function_exists('get_field') ? trim((string) get_field('hotel_city', $post_id)) : '';
  if ($city !== '') {
    $place[] = ['label' => $city, 'url' => ''];
  }

  return $place;
}

function bsi_hotel_view_post_photos(int $post_id): array
{
  $gallery = function_exists('get_field') ? get_field('gallery', $post_id) : [];
  $photos = [];

  foreach ((array) $gallery as $image) {
    $url = is_array($image) ? ($image['url'] ?? '') : (string) $image;
    if ($url === '') {
      continue;
    }

    $photos[] = [
      'url' => $url,
      'caption' => is_array($image) ? (string) ($image['caption'] ?: $image['alt'] ?? '') : '',
    ];
  }

  return $photos;
}

function bsi_hotel_view_post_amenities(int $post_id): array
{
  $terms = get_the_terms($post_id, 'amenity');
  if (empty($terms) || is_wp_error($terms)) {
    return [];
  }

  $amenities = [];
  foreach ($terms as $term) {
    $icon = function_exists('get_field') ? get_field('amenity_icon', 'term_' . $term->term_id) : null;

    $amenities[] = [
      'name' => $term->name,
      'icon' => is_array($icon) && !empty($icon['url']) ? $icon['url'] : '',
      'popular' => false,
    ];
  }

  return $amenities;
}

/**
 * Удобства для шапки: сначала популярные, потом остальные.
 */
function bsi_hotel_view_popular_amenities(array $amenities, int $limit): array
{
  usort($amenities, static fn(array $a, array $b) => (int) !empty($b['popular']) <=> (int) !empty($a['popular']));

  return array_slice($amenities, 0, $limit);
}

/**
 * Факты: время заезда, год постройки и реновации, репитер расстояний.
 */
function bsi_hotel_view_post_facts(int $post_id): array
{
  if (!function_exists('get_field')) {
    return [];
  }

  $facts = [];

  foreach ([
    'check_in_time' => 'Заезд',
    'check_out_time' => 'Выезд',
  ] as $field => $label) {
    $value = trim((string) get_field($field, $post_id));
    if ($value !== '') {
      $facts[] = [
        'kind' => 'note',
        'icon' => '',
        'label' => $label,
        'value' => $value,
      ];
    }
  }

  foreach ([
    'hotel_opened_at' => 'Построен',
    'hotel_renovated_at' => 'Реновация',
  ] as $field => $label) {
    $value = bsi_hotel_legacy_date_to_year(trim((string) get_field($field, $post_id)));
    if ($value !== '') {
      $facts[] = ['kind' => 'note', 'icon' => '', 'label' => $label, 'value' => $value];
    }
  }

  if (function_exists('have_rows') && have_rows('hotel_distances', $post_id)) {
    while (have_rows('hotel_distances', $post_id)) {
      the_row();
      $key = trim((string) get_sub_field('key'));
      $value = trim((string) get_sub_field('value'));

      if ($key !== '' || $value !== '') {
        $facts[] = [
          'kind' => 'distance',
          'icon' => '',
          'label' => $key,
          'value' => $value,
        ];
      }
    }
  }

  return $facts;
}

/**
 * Год постройки/реновации раньше был date_picker и хранился как «20190701».
 * Теперь поле текстовое: старые значения сводим к году, новые отдаём как есть.
 */
function bsi_hotel_legacy_date_to_year(string $value): string
{
  if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m) || preg_match('/^(\d{4})-\d{2}$/', $value, $m)) {
    return $m[1];
  }

  return $value;
}

foreach (['field_hotel_opened_at', 'field_hotel_renovated_at'] as $bsi_hotel_year_field) {
  add_filter('acf/load_value/key=' . $bsi_hotel_year_field, static function ($value) {
    return is_string($value) ? bsi_hotel_legacy_date_to_year(trim($value)) : $value;
  });
}
unset($bsi_hotel_year_field);

/**
 * Контент поста и текстовые блоки ACF как секции страницы.
 */
function bsi_hotel_view_post_sections(int $post_id): array
{
  $sections = [];

  $content = trim((string) apply_filters('the_content', get_post_field('post_content', $post_id)));
  if ($content !== '') {
    $sections[] = ['id' => 'hotel-about', 'title' => 'Об отеле', 'html' => $content];
  }

  if (!function_exists('get_field')) {
    return $sections;
  }

  $blocks = [
    'sec_infrastructure' => 'Инфраструктура',
    'sec_meals' => 'Питание',
    'sec_restaurants' => 'Рестораны и бары',
    'sec_spa' => 'СПА и оздоровление',
    'sec_sport' => 'Спорт и развлечения',
    'sec_kids' => 'Для детей',
    'sec_mice' => 'MICE',
    'sec_beach' => 'Пляж',
  ];

  foreach ($blocks as $field => $title) {
    $html = trim((string) get_field($field, $post_id));
    if ($html === '') {
      continue;
    }

    $sections[] = [
      'id' => 'hotel-' . str_replace('sec_', '', $field),
      'title' => $title,
      'html' => $html,
    ];
  }

  return $sections;
}

/**
 * Прикреплённые файлы отеля с человеческим названием, форматом и размером.
 */
function bsi_hotel_view_post_files(int $post_id): array
{
  if (!function_exists('get_field')) {
    return [];
  }

  $rows = get_field('hotel_files', $post_id);
  $result = [];

  foreach (is_array($rows) ? $rows : [] as $row) {
    $file = is_array($row['file'] ?? null) ? $row['file'] : [];
    $url = trim((string) ($file['url'] ?? ''));

    if ($url === '') {
      continue;
    }

    $title = trim((string) ($row['title'] ?? ''));
    if ($title === '') {
      $title = trim((string) ($file['title'] ?? $file['filename'] ?? 'Файл'));
    }

    $path = (string) parse_url($url, PHP_URL_PATH);
    $extension = strtoupper(pathinfo($path !== '' ? $path : $url, PATHINFO_EXTENSION));
    $size = !empty($file['filesize']) ? size_format((int) $file['filesize']) : '';

    $result[] = [
      'title' => $title,
      'url' => $url,
      'meta' => implode(' · ', array_filter([$extension, $size])),
    ];
  }

  return $result;
}

/**
 * Номера из репитера hotel_rooms. Тарифов по датам у них нет — цена одна,
 * поэтому строка предложения собирается из цены и ссылки на бронирование.
 */
function bsi_hotel_view_post_rooms(int $post_id): array
{
  if (!function_exists('get_field')) {
    return [];
  }

  $rooms = get_field('hotel_rooms', $post_id);
  $rooms = is_array($rooms) ? $rooms : [];

  $booking = trim((string) get_field('booking_url_hotel_only', $post_id));
  if ($booking === '') {
    $booking = trim((string) get_field('booking_url', $post_id));
  }

  $result = [];

  foreach ($rooms as $index => $room) {
    $photos = [];
    foreach ((array) ($room['gallery'] ?? []) as $image) {
      $url = is_array($image) ? ($image['url'] ?? '') : (string) $image;
      if ($url !== '') {
        $photos[] = ['url' => $url, 'caption' => ''];
      }
    }

    $price = null;
    if (!empty($room['price_from'])) {
      $currency = !empty($room['price_currency']) ? strtoupper((string) $room['price_currency']) : 'RUB';
      $rub = function_exists('bsi_education_convert_price_to_rub')
        ? bsi_education_convert_price_to_rub($room['price_from'], $currency)
        : null;

      $price = $rub !== null
        ? ['amount' => (float) $rub, 'currency' => 'RUB']
        : ['amount' => (float) $room['price_from'], 'currency' => $currency];
    }

    /* Площадь бывает диапазоном: «от» в area, «до» в area_to. */
    $area_from = (float) ($room['area'] ?? 0);
    $area_to = (float) ($room['area_to'] ?? 0);
    $area = null;
    if ($area_from > 0 && $area_to > $area_from) {
      $area = $room['area'] . '–' . $room['area_to'];
    } elseif ($area_from > 0) {
      $area = $room['area'];
    } elseif ($area_to > 0) {
      $area = $room['area_to'];
    }

    /* Описание — WYSIWYG; старые записи из textarea приходят без <p>,
       wpautop разобьёт их по переносам строк. */
    $description = trim((string) ($room['description'] ?? ''));

    $result[] = [
      'id' => 'wp-' . $index,
      'name' => (string) ($room['name'] ?? ''),
      'description' => wp_strip_all_tags($description),
      'description_html' => $description !== '' ? wp_kses_post(wpautop($description)) : '',
      'area' => $area,
      'max_adults' => 0,
      'max_children' => 0,
      'max_total' => (int) ($room['guests'] ?? 0),
      'view' => '',
      'photos' => $photos,
      'amenity_groups' => [],
      'meals' => [],
      'availability' => ['days' => [], 'from' => '', 'to' => '', 'min' => null],
      'price_from' => $price,
      'booking_url' => $booking,
    ];
  }

  return $result;
}

/**
 * @return array{lat: float, lng: float, zoom: int}|null
 */
function bsi_hotel_view_post_map(int $post_id): ?array
{
  if (!function_exists('get_field')) {
    return null;
  }

  $coords = function_exists('bsi_parse_map_coordinates')
    ? bsi_parse_map_coordinates(get_field('map_coordinates', $post_id))
    : null;

  $lat = $coords['lat'] ?? get_field('map_lat', $post_id);
  $lng = $coords['lng'] ?? get_field('map_lng', $post_id);

  if (!$lat || !$lng) {
    return null;
  }

  return [
    'lat' => (float) $lat,
    'lng' => (float) $lng,
    'zoom' => max(1, min(19, (int) (get_field('map_zoom', $post_id) ?: 18))),
  ];
}

/**
 * Период заезда для заголовка номеров: «на 7 – 10 декабря», «на 30 декабря – 2 января».
 */
function bsi_hotel_view_period_label(string $date, int $nights): string
{
  $from = strtotime($date);
  if (!$from) {
    return '';
  }

  $to = strtotime('+' . max(1, $nights) . ' days', $from);
  $same_month = wp_date('n', $from) === wp_date('n', $to);

  return 'на ' . ($same_month ? wp_date('j', $from) : wp_date('j F', $from)) . ' – ' . wp_date('j F', $to);
}

/**
 * Площадь номера из описания, когда хаб не дал `area_m2`:
 * «592-sq-foot», «592 sq ft», «55 sqm», «55 м²», «55 кв. м». Футы переводим в м².
 */
function bsi_hotel_view_area_from_text(string $text): ?int
{
  if (preg_match('~(\d{2,4})\s*-?\s*(?:sq\.?\s*-?\s*(?:foot|feet|ft))~iu', $text, $m)) {
    return (int) round((int) $m[1] * 0.0929);
  }

  if (preg_match('~(\d{2,4})\s*-?\s*(?:sq\.?\s*m|sqm|m²|m2|кв\.?\s*м|м²)~iu', $text, $m)) {
    return (int) $m[1];
  }

  return null;
}

