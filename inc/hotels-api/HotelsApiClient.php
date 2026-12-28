<?php

/**
 * Клиент публичного API BSIHOTELS (хаб отелей).
 *
 * Читает только: список отелей, карточку, справочники стран/городов/удобств.
 * Токена нет.
 *
 * Своего кеша у отелей и цен нет (справочники — исключение, см. CACHE_DICT): кеш держит хаб, его ответ всегда свежее нашей
 * копии. Единственная защита на нашей стороне — время ожидания: на холодных
 * данных хаб уходит в минуты, и страница страны не должна за него висеть.
 * Поэтому при рендере ждём секунды, а каталог догружается запросом, которому
 * ждать не жалко (см. inc/requests/ajax-hotels-api-catalog.php).
 */
class HotelsApiClient
{
  private string $baseUrl;
  private int $timeout;

  /**
   * Список и карта каталога живут минуту: повторный отбор и «назад» отдаются сразу.
   * Дольше нельзя — цены хаб обновляет по спросу. Догрузка цен (`/v1/hotels/prices`)
   * идёт мимо кеша, поэтому отметка `updating` в списке не залипает.
   *
   * Значения меняются фильтром bsi_hotels_api_cache_ttl.
   */
  private const CACHE_LIST = MINUTE_IN_SECONDS;

  /** Карточка отеля без своего кеша: её кеширует хаб. */
  private const CACHE_HOTEL = 0;

  /** Справочник видов объектов меняется редко. */
  private const CACHE_DICT = 6 * HOUR_IN_SECONDS;

  /** Удобства и их категории правят в админке хаба: правка видна на сайте за 10 минут. */
  private const CACHE_AMENITIES = 10 * MINUTE_IN_SECONDS;

  /**
   * Страны и города — тоже справочник, но их состав меняют менеджеры:
   * хаб отдаёт только опубликованные направления. Открытая в хабе страна
   * появляется на сайте за минуту, закрытая — пропадает. Ответ хаба — 0,3 с.
   */
  private const CACHE_DIRECTIONS = MINUTE_IN_SECONDS;

  /**
   * Подборка: состав и порядок правит менеджер в хабе, на сайте правка должна
   * появиться не позже чем через 5 минут — минута оставлена про запас.
   */
  private const CACHE_COLLECTION = 4 * MINUTE_IN_SECONDS;

  /** Подборка весит сотню килобайт и отвечает 1,5 с — общих 2 секунд ей мало. */
  private const TIMEOUT_COLLECTION = 4;

  /** Столько ждём справочник: ответ кешируется, поэтому ждать его не жалко. */
  private const TIMEOUT_DICT = 10;

  /**
   * Расчёт заезда тоже без своего кеша.
   *
   * Свой кеш тут стоял, пока повтор запроса к хабу стоил 3-4 секунды. Хаб это
   * починил 2026-09-11 (не сохранялся пустой ответ оператора, и каждый повтор
   * шёл к нему заново) — теперь повтор отдаётся за 0,003 с, и кешировать нечего.
   *
   * Возвращать свой слой нельзя: хаб сам знает, когда цена устарела, а
   * закешированный `prices_status: updating` никогда не станет `fresh` —
   * догрузка цен будет опрашивать хаб до упора.
   *
   * Откуда пришёл ответ, видно по полю `refreshed`: true — хаб только что
   * спросил оператора, false — отдал из своего кеша.
   */
  private const CACHE_QUOTE = 0;


  /** Версия ключа кеша: поднять, если поменялась форма ответа. */
  private const CACHE_VERSION = 'v1';

  private const HEADERS = [
    'Accept' => 'application/json',
    // Выдача карты по стране сжимается втрое, разжимает сам WordPress.
    'Accept-Encoding' => 'gzip',
  ];

  /** @var array<string, array{0: int, 1: string}> ответы preload(), ещё не разобранные */
  private array $ready = [];

  public function __construct(array $config)
  {
    $this->baseUrl = rtrim((string) ($config['base_url'] ?? ''), '/');
    /**
     * Столько ждём хаб. На странице это секунды — дольше уже висящая страница,
     * а не медленный ответ; в AJAX-догрузке каталога ожидание никого не держит,
     * поэтому там фильтр поднимает предел.
     *
     * @param int $timeout секунды
     */
    $this->timeout = max(1, (int) apply_filters('bsi_hotels_api_timeout', (int) ($config['timeout'] ?? 2)));

    if ($this->baseUrl === '') {
      throw new RuntimeException('BSIHOTELS: не задан BSI_HOTELS_API_URL');
    }
  }

  /**
   * Список отелей. Параметры — как в /v1/hotels: country, city, q, page, limit,
   * sort, order, min_stars, has_photo и т.д.
   *
   * @return array{items: array, total: int, page: int, limit: int, pages: int, next_cursor: ?int}
   * @throws HotelsApiException
   */
  public function hotels(array $params = []): array
  {
    $data = $this->get('/v1/hotels', $params, self::listTtl($params));

    return [
      'items' => is_array($data['items'] ?? null) ? $data['items'] : [],
      'total' => (int) ($data['total'] ?? 0),
      'page' => (int) ($data['page'] ?? 1),
      'limit' => (int) ($data['limit'] ?? 0),
      'pages' => (int) ($data['pages'] ?? 0),
      'next_cursor' => isset($data['next_cursor']) ? (int) $data['next_cursor'] : null,
    ];
  }

  /**
   * Карточка отеля по слагу или числовому id.
   *
   * @throws HotelsApiException 404 приходит как HotelsApiException с кодом 404
   */
  public function hotel(string $idOrSlug): array
  {
    return $this->get('/v1/hotels/' . rawurlencode($idOrSlug), [], self::CACHE_HOTEL);
  }

  /**
   * Отели рядом с данным: хаб ищет в радиусе `radius_km` (по умолчанию 5 км)
   * и отдаёт их с координатами и ценой — для меток на карте страницы отеля.
   *
   * @return array полные записи отелей, без самого отеля
   * @throws HotelsApiException
   */
  public function nearby(int $hotelId): array
  {
    $data = $this->get('/v1/hotels/' . $hotelId . '/nearby', [], self::CACHE_HOTEL);
    return is_array($data['items'] ?? null) ? $data['items'] : [];
  }

  /**
   * Рейтинг и отзывы TripAdvisor для страницы отеля.
   *
   * Хаб спрашивает TripAdvisor вживую и платит за каждый вызов: 1 единица,
   * с отзывами — 2. Поэтому без кеша (условия TripAdvisor разрешают хранить
   * только ID) и только со страницы отеля, не из списков.
   *
   * @throws HotelsApiException 404 — отель не привязан к TripAdvisor,
   *                            501 — в хабе нет ключа, 502 — TripAdvisor молчит
   */
  public function tripadvisor(int $hotelId, int $reviews = 0, string $lang = 'ru'): array
  {
    return $this->get('/v1/hotels/' . $hotelId . '/tripadvisor', [
      'lang' => in_array($lang, ['ru', 'en'], true) ? $lang : 'ru',
      'reviews' => max(0, min(5, $reviews)) ?: null,
    ], 0);
  }

  /**
   * Отели направления с координатами — для карты каталога.
   *
   * Без пагинации и без тяжёлых полей: одна выдача на всю страну или курорт.
   * Фильтры те же, что у /v1/hotels.
   *
   * @return array{items: array, total: int, returned: int, truncated: bool}
   * @throws HotelsApiException
   */
  public function hotelsMap(array $params = []): array
  {
    $data = $this->get('/v1/hotels/map', $params, self::listTtl($params));

    return [
      'items' => is_array($data['items'] ?? null) ? $data['items'] : [],
      'total' => (int) ($data['total'] ?? 0),
      'returned' => (int) ($data['returned'] ?? 0),
      'truncated' => (bool) ($data['truncated'] ?? false),
    ];
  }

  /**
   * Подборка отелей, собранная менеджером в хабе. Отели приходят в том виде,
   * в каком их отдаёт список, поэтому отдельно их не запрашивают.
   *
   * @return array{title: string, subtitle: string, items: array}
   * @throws HotelsApiException
   */
  public function collection(string $slug): array
  {
    $data = $this->get(
      '/v1/collections/' . rawurlencode($slug),
      [],
      self::CACHE_COLLECTION,
      self::TIMEOUT_COLLECTION
    );

    return [
      'title' => trim((string) ($data['title'] ?? '')),
      'subtitle' => trim((string) ($data['subtitle'] ?? '')),
      'items' => is_array($data['items'] ?? null) ? $data['items'] : [],
    ];
  }

  /**
   * Подборки одного места показа (`home`, `hotels`) сразу с отелями,
   * в порядке, который задал менеджер.
   *
   * @return array<int, array{title: string, subtitle: string, items: array}>
   * @throws HotelsApiException
   */
  public function collections(string $place): array
  {
    $data = $this->get(
      '/v1/collections',
      ['place' => $place, 'hotels' => 'true'],
      self::CACHE_COLLECTION,
      self::TIMEOUT_COLLECTION
    );

    return array_map(static fn(array $item): array => [
      'title' => trim((string) ($item['title'] ?? '')),
      'subtitle' => trim((string) ($item['subtitle'] ?? '')),
      'items' => is_array($item['items'] ?? null) ? $item['items'] : [],
    ], array_values(array_filter((array) ($data['items'] ?? []), 'is_array')));
  }

  /** Страны, в которых есть отели. */
  public function countries(): array
  {
    $data = $this->get('/v1/countries', [], self::CACHE_DIRECTIONS, self::TIMEOUT_DICT);
    return is_array($data['items'] ?? null) ? $data['items'] : [];
  }

  /** Удобства отеля по категориям: название и иконка категории, внутри слаги для фильтра. */
  public function amenityGroups(): array
  {
    $data = $this->get('/v1/amenities', ['scope' => 'hotel'], self::CACHE_AMENITIES, self::TIMEOUT_DICT);
    return is_array($data['groups'] ?? null) ? $data['groups'] : [];
  }

  /** Справочник видов объектов: апарт-отель, вилла, курортный отель. */
  public function hotelTypes(): array
  {
    $data = $this->get('/v1/hotel-types', [], self::CACHE_DICT, self::TIMEOUT_DICT);
    return is_array($data['items'] ?? null) ? $data['items'] : [];
  }

  /** Города, в которых есть отели. $country — слаг страны. */
  public function cities(string $country = ''): array
  {
    $params = $country !== '' ? ['country' => $country] : [];
    $data = $this->get('/v1/cities', $params, self::CACHE_DIRECTIONS, self::TIMEOUT_DICT);
    return is_array($data['items'] ?? null) ? $data['items'] : [];
  }

  /**
   * Действующий слаг города. Слаг слитого дубля хаб узнаёт и отвечает новым.
   * '' — такого города нет или хаб не ответил.
   */
  public function citySlug(string $country, string $city): string
  {
    try {
      $data = $this->get(
        '/v1/countries/' . rawurlencode($country) . '/cities/' . rawurlencode($city),
        [],
        self::CACHE_DIRECTIONS,
        self::TIMEOUT_DICT
      );
    } catch (HotelsApiException $e) {
      return '';
    }

    return sanitize_title((string) ($data['slug'] ?? ''));
  }

  /**
   * Цена конкретного заезда: хаб считает её по своим ночным ставкам, а на
   * холодных датах спрашивает поставщика. Здесь же приезжает ссылка брони
   * с датами — той, что лежит у отеля, дат не знает.
   *
   * @return array{quotes: array, booking: array, priced_by: string, nights: int}
   * @throws HotelsApiException 501 — заезд короче трёх ночей у поставщика без тарифов
   */
  public function quote(int $hotelId, string $checkIn, int $nights): array
  {
    return $this->get('/v1/hotels/' . $hotelId . '/quote', [
      'check_in' => $checkIn,
      'nights' => $nights,
    ], self::CACHE_QUOTE);
  }

  /**
   * Свободные заезды отеля на диапазон дат и длительностей.
   *
   * Тот же вопрос, что форма поиска на сайте оператора, только по одному
   * отелю: хаб спрашивает его вживую и помнит ответ час. Первый запрос
   * занимает секунды, повтор отдаётся мгновенно.
   *
   * Кеша тут нет по той же причине, что у `quote()`: час помнит сам хаб,
   * а наш слой только состарил бы цены.
   *
   * @param array{check_in_from: string, check_in_to?: string, nights_from: int,
   *              nights_to?: int, adults?: int, children?: int, flight_from?: string} $params
   * @return array{calendar: array, offers: array, complete: bool, calendar_complete: bool,
   *               refreshed: bool, flights_available: ?bool, sold_from_nights: int}
   * @throws HotelsApiException 400 — диапазон шире 31 дня или 14 длительностей
   */
  public function search(int $hotelId, array $params): array
  {
    $data = $this->get('/v1/hotels/' . $hotelId . '/search', $params, 0);

    return [
      'calendar' => is_array($data['calendar'] ?? null) ? $data['calendar'] : [],
      'offers' => is_array($data['offers'] ?? null) ? $data['offers'] : [],
      'complete' => (bool) ($data['complete'] ?? false),
      'calendar_complete' => (bool) ($data['calendar_complete'] ?? $data['complete'] ?? false),
      'refreshed' => (bool) ($data['refreshed'] ?? false),
      /* Только у запросов с перелётом: продаётся ли отель с ним вообще
         и от скольких ночей, если на эти даты ничего не нашлось. */
      'flights_available' => $data['flights_available'] ?? null,
      'sold_from_nights' => (int) ($data['sold_from_nights'] ?? 0),
    ];
  }

  /**
   * Цены нескольких отелей и ничего больше.
   *
   * Ответ в двести раз легче страницы каталога, поэтому им и догружают цены
   * отелей со статусом `updating`. Хаб здесь только читает уже загруженное —
   * в очередь на обновление отель ставит запрос списка.
   *
   * @param int[] $ids до 100 отелей
   * @param bool  $instant считать цену по ночам мгновенного подтверждения —
   *                       передавать, если тем же фильтром отобран список
   * @return array<int, array{price_from: ?array, instant_price_from: ?array,
   *                          prices_status: string, prices_checked_at: ?string}>
   * @throws HotelsApiException
   */
  public function prices(array $ids, bool $instant = false): array
  {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 100);
    if (!$ids) {
      return [];
    }

    $params = ['id' => implode(',', $ids)];
    if ($instant) {
      $params['instant'] = 'true';
    }

    /* Кеш тут вреден: эндпоинт для того и зовут, чтобы увидеть новую цену. */
    $data = $this->get('/v1/hotels/prices', $params, 0);

    $out = [];
    foreach ((array) ($data['items'] ?? []) as $item) {
      $id = (int) ($item['id'] ?? 0);
      if ($id > 0) {
        $out[$id] = $item;
      }
    }

    return $out;
  }

  /**
   * Список, карту и курорты каталога запрашиваем одновременно: по очереди каждый
   * стоил полсекунды. Ответы забирают обычные hotels(), hotelsMap() и cities().
   *
   * @param array<int, array{0: string, 1: array}> $requests путь и параметры
   */
  public function preload(array $requests): void
  {
    $queue = [];
    foreach ($requests as [$path, $params]) {
      $url = $this->url($path, $params);
      if (get_transient(self::cacheKey($url)) === false) {
        $queue[$url] = ['url' => $url, 'headers' => self::HEADERS];
      }
    }

    if (count($queue) < 2) {
      return;
    }

    try {
      $responses = \WpOrg\Requests\Requests::request_multiple($queue, [
        'timeout' => $this->timeout,
        'connect_timeout' => $this->timeout,
        'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
      ]);
    } catch (Throwable $e) {
      return; // Каждый запрос уйдёт сам по себе.
    }

    foreach ($responses as $url => $response) {
      $this->ready[$url] = $response instanceof \WpOrg\Requests\Response
        ? [(int) $response->status_code, (string) $response->body]
        : [0, $response instanceof Throwable ? $response->getMessage() : 'Хаб не ответил'];
    }
  }

  /** @return array{0: int, 1: string} код ответа и тело; код 0 — ошибка связи */
  private function fetch(string $url, int $timeout): array
  {
    $response = wp_remote_get($url, ['timeout' => $timeout, 'headers' => self::HEADERS]);

    return is_wp_error($response)
      ? [0, $response->get_error_message()]
      : [(int) wp_remote_retrieve_response_code($response), (string) wp_remote_retrieve_body($response)];
  }

  private function url(string $path, array $params): string
  {
    $params = array_filter(
      $params,
      static fn($v) => $v !== null && $v !== '' && $v !== []
    );
    ksort($params);

    return $this->baseUrl . $path . ($params ? '?' . http_build_query($params) : '');
  }

  private static function cacheKey(string $url): string
  {
    return 'bsi_hotels_' . self::CACHE_VERSION . '_' . md5($url);
  }

  /** Поиск по названию не кешируем: вариантов ввода без счёта, базу засорят. */
  private static function listTtl(array $params): int
  {
    return empty($params['q']) ? self::CACHE_LIST : 0;
  }

  /**
   * @throws HotelsApiException
   */
  private function get(string $path, array $params, int $ttl, ?int $timeout = null): array
  {
    $url = $this->url($path, $params);

    /**
     * Время жизни кеша конкретного запроса.
     *
     * @param int $ttl секунды; 0 — не кешировать
     * @param string $path путь запроса
     */
    $ttl = (int) apply_filters('bsi_hotels_api_cache_ttl', $ttl, $path, $params);

    $cacheKey = self::cacheKey($url);

    if ($ttl > 0) {
      $cached = get_transient($cacheKey);
      if (is_array($cached)) {
        return self::withHotelNames($path, $cached);
      }
    }

    [$code, $body] = $this->ready[$url] ?? $this->fetch($url, $timeout ?? $this->timeout);
    unset($this->ready[$url]);

    // Кода нет — до хаба не достучались, в теле текст ошибки.
    if ($code === 0) {
      throw new HotelsApiException($body, 0);
    }

    $data = json_decode($body, true);

    if ($code !== 200) {
      $message = is_array($data) && isset($data['error'])
        ? (string) $data['error']
        : 'HTTP ' . $code;
      throw new HotelsApiException($message, $code);
    }

    if (!is_array($data)) {
      throw new HotelsApiException('Некорректный JSON от API', 0);
    }

    if ($ttl > 0) {
      set_transient($cacheKey, $data, $ttl);
    }

    return self::withHotelNames($path, $data);
  }

  /**
   * Названия отелей в ответе — в едином виде, без капса. Правим на входе,
   * чтобы карточки, карта, страница отеля и SEO показывали одно и то же.
   */
  private static function withHotelNames(string $path, array $data): array
  {
    if (str_starts_with($path, '/v1/hotels')) {
      // Карточка отеля — сам объект, список — внутри items.
      if (isset($data['id'], $data['name'])) {
        $data['name'] = bsi_hotels_api_name_case((string) $data['name']);
      }
    } elseif (!str_starts_with($path, '/v1/collections')) {
      return $data;
    }

    if (is_array($data['items'] ?? null)) {
      foreach ($data['items'] as &$item) {
        if (isset($item['id'], $item['name'])) {
          $item['name'] = bsi_hotels_api_name_case((string) $item['name']);
        } elseif (is_array($item['items'] ?? null)) {
          // Список подборок: отели внутри каждой.
          $item = self::withHotelNames($path, $item);
        }
      }
      unset($item);
    }

    return $data;
  }
}

class HotelsApiException extends RuntimeException
{
}
