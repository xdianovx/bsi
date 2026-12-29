<?php

/**
 * Фильтры каталога отелей: разбор адреса, справочники и подписи.
 *
 * Фильтры живут в query-параметрах (`?stars=4,5&amenities=basseyn&sort=price`),
 * чтобы не мешать сегментам `/kurort/{slug}/page/2/` — те остаются за курортом
 * и страницей. Имена параметров совпадают с полями хаба, кроме `stars`:
 * у хаба это пара `min_stars`/`max_stars`, а на сайте — набор галочек.
 */

/** Сортировки, которые понимает и хаб, и каталог. */
function bsi_hotels_api_sort_options(): array
{
  return [
    'name-asc' => ['label' => 'По названию', 'sort' => 'name', 'order' => 'asc'],
    'price-asc' => ['label' => 'Сначала дешёвые', 'sort' => 'price', 'order' => 'asc'],
    'price-desc' => ['label' => 'Сначала дорогие', 'sort' => 'price', 'order' => 'desc'],
    'stars-desc' => ['label' => 'Сначала звёзднее', 'sort' => 'stars', 'order' => 'desc'],
    'stars-asc' => ['label' => 'Сначала проще', 'sort' => 'stars', 'order' => 'asc'],
    'updated_at-desc' => ['label' => 'Недавно обновлённые', 'sort' => 'updated_at', 'order' => 'desc'],
  ];
}

/** Переключатели «да/нет» каталога: ключ запроса => подпись. */
function bsi_hotels_api_flag_options(): array
{
  return [
    /* Оператор подтверждает бронь сразу, без запроса в отель. Таких ночей мало,
       поэтому отбор заметно сужает выдачу — и цена тогда считается по ним. */
    'instant' => 'Мгновенное подтверждение',
    'adults_only' => 'Только для взрослых',
  ];
}

/** Край ползунка «Расстояние от центра», км. На краю отбора по расстоянию нет. */
const BSI_HOTELS_CENTER_KM_MAX = 30;

/**
 * Удобства в фильтре — только избранные в хабе (`is_popular`). Состав меняют
 * менеджеры в админке хаба, на сайте он обновляется за 10 минут.
 *
 * Удобства номера появятся сами, когда хаб начнёт искать по ним: сейчас у всех
 * ноль отелей, а такие пункты bsi_hotels_api_normalize_amenity_groups() пропускает.
 *
 * @return array<string, array<string, string>> подзаголовок => [слаг => название]
 */
function bsi_hotels_api_filter_amenities(): array
{
  $sections = ['В отеле' => [], 'В номере' => []];

  foreach (bsi_hotels_api_amenity_groups() as $group) {
    $title = $group['slug'] === 'in-room' ? 'В номере' : 'В отеле';
    $popular = array_filter($group['items'], static fn(array $item): bool => $item['popular']);
    $sections[$title] += array_column($popular, 'name', 'slug');
  }

  return array_filter($sections);
}

/** Отбор по пляжу скрыт с 28.12.2026: в хабе линия заполнена не у всех отелей. Заполнят — поставить true. */
const BSI_HOTELS_BEACH_FILTER = false;

/** Варианты линии пляжа. Пусто — группы в фильтре нет, `beach_line` из адреса не действует. */
function bsi_hotels_api_beach_options(): array
{
  if (!BSI_HOTELS_BEACH_FILTER) {
    return [];
  }

  return [
    1 => 'Первая линия',
    2 => 'Не дальше второй',
    3 => 'Не дальше третьей',
  ];
}

/**
 * Фильтры текущего запроса. Значения уже нормализованы: в шаблон и в хаб
 * уходит одно и то же представление.
 *
 * @param array|null $source обычно $_GET; в AJAX — разобранная строка запроса
 * @return array{stars: int[], amenities: string[], type: string[], beach_line: int,
 *               max_center_km: int, flags: string[], q: string, sort: string}
 */
function bsi_hotels_api_catalog_filters(?array $source = null): array
{
  $source = $source ?? $_GET;

  /* Форма шлёт наборы массивами (stars[]=4&stars[]=5), адрес — строкой
     (?stars=4,5). Принимаем оба вида: ссылками делятся, форму отправляют. */
  $as_list = static function ($value): array {
    if (is_array($value)) {
      return $value;
    }

    return explode(',', (string) $value);
  };

  $types = [];
  foreach ($as_list($source['type'] ?? '') as $slug) {
    $slug = sanitize_title(trim($slug));
    if ($slug !== '') {
      $types[$slug] = $slug;
    }
  }

  $stars = [];
  foreach ($as_list($source['stars'] ?? '') as $star) {
    $star = (int) trim($star);
    if ($star >= 1 && $star <= 5) {
      $stars[$star] = $star;
    }
  }
  sort($stars);

  $amenities = [];
  foreach ($as_list($source['amenities'] ?? '') as $slug) {
    $slug = sanitize_title(trim($slug));
    if ($slug !== '') {
      $amenities[$slug] = $slug;
    }
  }

  $flags = [];
  foreach (array_keys(bsi_hotels_api_flag_options()) as $flag) {
    if (!empty($source[$flag])) {
      $flags[] = $flag;
    }
  }

  $sort = (string) ($source['sort'] ?? '');
  if (!isset(bsi_hotels_api_sort_options()[$sort])) {
    $sort = 'name-asc';
  }

  $beach = (int) ($source['beach_line'] ?? 0);
  $center = (int) ($source['max_center_km'] ?? 0);

  return [
    'stars' => array_values($stars),
    'amenities' => $amenities ? bsi_hotels_api_known_amenities(array_values($amenities)) : [],
    'type' => array_values($types),
    'beach_line' => isset(bsi_hotels_api_beach_options()[$beach]) ? $beach : 0,
    'max_center_km' => $center > 0 && $center < BSI_HOTELS_CENTER_KM_MAX ? $center : 0,
    'flags' => $flags,
    'q' => trim(wp_strip_all_tags((string) ($source['q'] ?? ''))),
    'sort' => $sort,
  ];
}

/**
 * Фильтры в виде параметров запроса к хабу.
 */
function bsi_hotels_api_filters_to_params(array $filters): array
{
  $params = [];

  if ($filters['stars']) {
    // Хаб принимает список: «5 и 3 звезды» — это две категории, а не диапазон.
    $params['stars'] = implode(',', $filters['stars']);
  }

  if ($filters['amenities']) {
    $params['amenities'] = implode(',', $filters['amenities']);
  }

  if ($filters['type']) {
    // Несколько видов — это «или»: подойдёт вилла ИЛИ апарт-отель.
    $params['type'] = implode(',', $filters['type']);
  }

  if ($filters['beach_line'] > 0) {
    $params['beach_line'] = $filters['beach_line'];
  }

  if ($filters['max_center_km'] > 0) {
    $params['max_center_km'] = $filters['max_center_km'];
  }

  foreach ($filters['flags'] as $flag) {
    $params[$flag] = 'true';
  }

  if ($filters['q'] !== '') {
    $params['q'] = $filters['q'];
  }

  $sort = bsi_hotels_api_sort_options()[$filters['sort']];
  $params['sort'] = $sort['sort'];
  $params['order'] = $sort['order'];

  return $params;
}

/** Фильтры в виде query-строки для адреса каталога. */
function bsi_hotels_api_filters_to_query(array $filters): array
{
  $query = [];

  if ($filters['stars']) {
    $query['stars'] = implode(',', $filters['stars']);
  }

  if ($filters['amenities']) {
    $query['amenities'] = implode(',', $filters['amenities']);
  }

  if ($filters['type']) {
    $query['type'] = implode(',', $filters['type']);
  }

  if ($filters['beach_line'] > 0) {
    $query['beach_line'] = $filters['beach_line'];
  }

  if ($filters['max_center_km'] > 0) {
    $query['max_center_km'] = $filters['max_center_km'];
  }

  foreach ($filters['flags'] as $flag) {
    $query[$flag] = '1';
  }

  if ($filters['q'] !== '') {
    $query['q'] = $filters['q'];
  }

  if ($filters['sort'] !== 'name-asc') {
    $query['sort'] = $filters['sort'];
  }

  return $query;
}

/** Выбран ли хоть один фильтр — от этого зависят подписи и мета-теги. */
function bsi_hotels_api_filters_active(array $filters): bool
{
  return (bool) bsi_hotels_api_filters_to_query(array_merge($filters, ['sort' => 'name-asc']));
}

/** Иконка удобства: своя, иначе — категории; нет обеих — пусто. */
function bsi_hotels_api_amenity_icon(array $amenity): string
{
  $group = $amenity['group'] ?? null;

  return (string) (($amenity['icon'] ?? '') ?: (is_array($group) ? ($group['icon'] ?? '') : ''));
}

/**
 * Категории удобств для панели фильтров. Удобства без отелей и без слага
 * пропускаем: по ним ничего не найти.
 *
 * @return array<int, array{name: string, slug: string, icon: string, items: array}>
 */
function bsi_hotels_api_amenity_groups(): array
{
  static $groups = null;
  if ($groups !== null) {
    return $groups;
  }

  $client = bsi_hotels_api();

  try {
    return $groups = $client ? bsi_hotels_api_normalize_amenity_groups($client->amenityGroups()) : [];
  } catch (HotelsApiException $e) {
    return $groups = [];
  }
}

function bsi_hotels_api_normalize_amenity_groups(array $raw): array
{
  $groups = [];

  foreach ($raw as $group) {
    $items = [];

    foreach ((array) ($group['items'] ?? []) as $amenity) {
      if (empty($amenity['slug']) || empty($amenity['hotels'])) {
        continue;
      }

      $items[] = [
        'slug' => (string) $amenity['slug'],
        'name' => (string) ($amenity['name'] ?? $amenity['slug']),
        'hotels' => (int) $amenity['hotels'],
        'popular' => !empty($amenity['is_popular']),
      ];
    }

    if ($items) {
      $groups[] = [
        'name' => (string) ($group['name'] ?? ''),
        'slug' => (string) ($group['slug'] ?? ''),
        'icon' => (string) ($group['icon'] ?? ''),
        'items' => $items,
      ];
    }
  }

  return $groups;
}

/**
 * Слаги из адреса, по которым есть фильтр. Прочие отбрасываем: снять их в панели
 * было бы нечем. Справочник не пришёл — оставляем как есть.
 */
function bsi_hotels_api_known_amenities(array $slugs): array
{
  return bsi_hotels_api_amenity_groups()
    ? array_values(array_intersect($slugs, array_keys(array_merge(...array_values(bsi_hotels_api_filter_amenities())))))
    : $slugs;
}

/**
 * Виды объектов размещения из хаба: апарт-отель, вилла, курортный отель.
 */
function bsi_hotels_api_hotel_types(): array
{
  static $types = null;
  if ($types !== null) {
    return $types;
  }

  $types = [];
  $client = bsi_hotels_api();

  if (!$client) {
    return $types;
  }

  try {
    foreach ($client->hotelTypes() as $type) {
      if (empty($type['slug'])) {
        continue;
      }

      $types[] = [
        'slug' => (string) $type['slug'],
        'name' => (string) ($type['name'] ?? $type['slug']),
        'icon' => (string) ($type['icon'] ?? ''),
        'hotels' => (int) ($type['hotels'] ?? 0),
      ];
    }
  } catch (HotelsApiException $e) {
    return $types = [];
  }

  return $types;
}
